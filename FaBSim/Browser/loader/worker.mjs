// Runs the TCGEngine PHP code in the browser with php-wasm.
// The page relays each request the service worker intercepts to this worker, which answers it
// with PHP exactly as a web server would. Saved games live in IndexedDB between visits.
import { loadWebRuntime } from '@php-wasm/web';
import { PHP, PHPRequestHandler, setPhpIniEntries } from '@php-wasm/universal';
import { unzipSync } from 'fflate';

const ROOT = '/www/TCGEngine';
const SAVED = [ROOT + '/FaBSim/Games', '/tmp/apcu', '/tmp/shmop'];
const KEEP_GAMES = 6;
let engine = null;

function progress(stage, fraction = null) {
    self.postMessage({ type: 'progress', stage, fraction });
}

async function download(url, stage) {
    // Always check for a newer build: GitHub Pages lets browsers cache files for 10 minutes.
    const response = await fetch(url, { cache: 'no-cache' });
    if (!response.ok) throw new Error(`Could not download ${url} (${response.status})`);
    const total = Number(response.headers.get('content-length')) || 0;
    const reader = response.body.getReader();
    const parts = [];
    let received = 0;
    for (;;) {
        const { done, value } = await reader.read();
        if (done) break;
        parts.push(value);
        received += value.length;
        progress(stage, total ? received / total : null);
    }
    const bytes = new Uint8Array(received);
    let offset = 0;
    for (const part of parts) { bytes.set(part, offset); offset += part.length; }
    return bytes;
}

// ---------- saved games (IndexedDB) ----------
function openStore() {
    return new Promise((resolve, reject) => {
        // Version 2 also repairs a database that exists without its store.
        const request = indexedDB.open('fabsim-browser', 2);
        request.onupgradeneeded = () => { if (!request.result.objectStoreNames.contains('files')) request.result.createObjectStore('files'); };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

async function storeFiles(entries, removed = []) {
    const db = await openStore();
    await new Promise((resolve, reject) => {
        const tx = db.transaction('files', 'readwrite');
        const store = tx.objectStore('files');
        for (const [path, bytes] of entries) store.put(bytes, path);
        for (const path of removed) store.delete(IDBKeyRange.bound(path, path + '￿'));
        tx.oncomplete = resolve;
        tx.onerror = () => reject(tx.error);
    });
    db.close();
}

async function restoreFiles(php) {
    const db = await openStore();
    const entries = await new Promise((resolve, reject) => {
        const out = [];
        const request = db.transaction('files').objectStore('files').openCursor();
        request.onsuccess = () => {
            const cursor = request.result;
            if (!cursor) return resolve(out);
            out.push([cursor.key, cursor.value]);
            cursor.continue();
        };
        request.onerror = () => reject(request.error);
    });
    db.close();
    for (const [path, bytes] of entries) {
        php.mkdir(path.slice(0, path.lastIndexOf('/')));
        php.writeFile(path, bytes);
    }
    return entries.length;
}

function readTree(php, dir) {
    const out = [];
    if (!php.fileExists(dir)) return out;
    for (const name of php.listFiles(dir)) {
        const path = dir + '/' + name;
        if (php.isDir(path)) out.push(...readTree(php, path));
        else out.push([path, php.readFileAsBuffer(path)]);
    }
    return out;
}

// Save what a request may have changed: the touched game, the game counter and the small caches.
async function persist(php, gameName) {
    const entries = [...readTree(php, '/tmp/apcu'), ...readTree(php, '/tmp/shmop')];
    const counter = ROOT + '/FaBSim/Games/GameIDCounter.txt';
    if (php.fileExists(counter)) entries.push([counter, php.readFileAsBuffer(counter)]);
    const removed = [];
    if (gameName) {
        entries.push(...readTree(php, `${ROOT}/FaBSim/Games/${gameName}`));
        // Keep only the most recent games; each fight is its own game.
        const games = php.listFiles(ROOT + '/FaBSim/Games').filter(name => /^\d+$/.test(name)).map(Number).sort((a, b) => b - a);
        for (const old of games.slice(KEEP_GAMES)) {
            const path = `${ROOT}/FaBSim/Games/${old}`;
            php.rmdir(path, { recursive: true });
            removed.push(path + '/');
        }
    }
    await storeFiles(entries, removed);
}

// ---------- boot ----------
async function boot(base) {
    progress('Starting PHP');
    const php = new PHP(await loadWebRuntime('8.3'));
    const zip = await download(base + '__app/engine.zip', 'Downloading the game');
    progress('Unpacking the game');
    const files = unzipSync(zip);
    for (const [name, bytes] of Object.entries(files)) {
        if (name.endsWith('/')) continue;
        const path = ROOT + '/' + name;
        php.mkdir(path.slice(0, path.lastIndexOf('/')));
        php.writeFile(path, bytes);
    }
    for (const dir of ['/tmp/apcu', '/tmp/shmop', '/tmp/opcache', ROOT + '/FaBSim/Games']) php.mkdir(dir);
    progress('Loading saved games');
    await restoreFiles(php);
    await setPhpIniEntries(php, {
        auto_prepend_file: ROOT + '/FaBSim/Browser/loader/prepend.php',
        memory_limit: '768M',
        display_errors: '0',
        log_errors: '1',
        error_log: '/tmp/php-errors.log',
        'opcache.enable': '1',
        'opcache.enable_cli': '1',
        'opcache.file_cache': '/tmp/opcache',
        'opcache.file_cache_only': '1',
        'opcache.validate_timestamps': '0',
    });
    const handler = new PHPRequestHandler({ phpFactory: async () => php, documentRoot: '/www', absoluteUrl: self.location.origin });
    progress('Ready', 1);
    return { php, handler };
}

// ---------- requests ----------
// Each game gets a version that moves whenever a request other than a poll touches it.
// Polls for an unchanged game wait here, without running PHP, instead of spinning in PHP.
const versions = new Map();
const served = new Map();
const waiters = new Map();
let queue = Promise.resolve();

function bump(gameName) {
    if (!gameName) return;
    versions.set(gameName, (versions.get(gameName) ?? 0) + 1);
    for (const wake of waiters.get(gameName) ?? []) wake();
    waiters.delete(gameName);
}

function waitForChange(gameName, ms) {
    return new Promise(resolve => {
        const timer = setTimeout(resolve, ms);
        const list = waiters.get(gameName) ?? [];
        list.push(() => { clearTimeout(timer); resolve(); });
        waiters.set(gameName, list);
    });
}

function runExclusive(task) {
    const next = queue.then(task, task);
    queue = next.catch(() => {});
    return next;
}

// PHP errors go to a log instead of the page; show new ones in the console.
function reportErrors(php, path) {
    const log = '/tmp/php-errors.log';
    if (!php.fileExists(log)) return;
    console.error(`PHP error in ${path}:\n` + php.readFileAsText(log).slice(-4000));
    php.writeFile(log, '');
}

async function handle(request) {
    const { php, handler } = await engine;
    const url = new URL(request.url);
    const path = url.pathname;
    let gameName = url.searchParams.get('gameName');
    const poll = /\/GetNextTurn\.php$/.test(path);

    if (poll && gameName && url.searchParams.get('lastUpdate') !== '0') {
        const version = versions.get(gameName) ?? 0;
        if (served.get(gameName) === version) {
            await waitForChange(gameName, 2500);
            if ((versions.get(gameName) ?? 0) === version) {
                return { status: 200, headers: { 'content-type': ['text/html; charset=utf-8'] }, body: new TextEncoder().encode('KEEPALIVE') };
            }
        }
    }

    const response = await runExclusive(() => handler.request({
        url: path + url.search,
        method: request.method,
        headers: request.headers,
        body: request.body ? new Uint8Array(request.body) : undefined,
    }));

    if (!gameName && path.endsWith('/Roguelike/api.php') && request.method === 'POST') {
        try { gameName = JSON.parse(response.text).gameName ?? null; } catch { /* not a start */ }
    }
    if (poll && gameName) served.set(gameName, versions.get(gameName) ?? 0);
    else if (gameName || request.method !== 'GET') {
        bump(gameName);
        await runExclusive(() => persist(php, gameName)).catch(error => console.warn('Could not save the game', error));
        if (gameName) served.set(gameName, -1);
    }
    if (response.httpStatusCode >= 500) reportErrors(php, path);
    return { status: response.httpStatusCode, headers: response.headers, body: response.bytes };
}

self.onmessage = async (event) => {
    const { type } = event.data;
    if (type === 'boot') {
        engine = boot(event.data.base);
        engine.catch(error => self.postMessage({ type: 'error', message: String(error?.stack ?? error) }));
        return;
    }
    if (type === 'request') {
        const port = event.ports[0];
        try {
            const result = await handle(event.data.request);
            port.postMessage({ ok: true, ...result }, [result.body.buffer]);
        } catch (error) {
            port.postMessage({ ok: false, message: String(error?.stack ?? error) });
        }
    }
};
