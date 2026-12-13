// Builds a static, serverless FaBSim roguelike into ./dist, ready for GitHub Pages.
//
//   cd FaBSim/Browser && npm install && npm run build
//
// Run it after the FaBSim generators (card, game and turn), because the bundle ships the
// generated code, including GeneratedMacroCode.php, which needs the card ability database.
// The site expects to be served from /TCGEngine/ (a GitHub Pages project site for a repo
// named TCGEngine); pass --base=/OtherName/ for another path.
import * as esbuild from 'esbuild';
import { zipSync } from 'fflate';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const dist = path.join(here, 'dist');
const base = (process.argv.find(a => a.startsWith('--base=')) ?? '--base=/TCGEngine/').slice(7);

const PHP_DIRS = ['Core', 'SharedUI', 'APIs', 'Database', 'CardEditor', 'AppCore', 'AccountFiles', 'FaBSim'];
const STATIC_DIRS = ['Core', 'SharedUI', 'Assets', 'FaBSim'];
const ENGINE_EXT = /\.(php|json|txt|js|css|html|sql|inc)$/i;
const STATIC_EXT = /\.(png|jpe?g|gif|webp|svg|ico|css|js|mjs|woff2?|ttf|otf|mp3|ogg|wav|mp4|webm|json|txt)$/i;
const SKIP = [
    /(^|\/)node_modules(\/|$)/, /(^|\/)\.git(\/|$)/, /^FaBSim\/Games(\/|$)/, /^FaBSim\/Browser\/(dist|node_modules)(\/|$)/,
    /^FaBSim\/GeneratedCode\/cardArrayCache\.json$/, /(^|\/)Tests?(\/|$)/,
    /^SharedUI\/Sites\/(?!FaBSim)[^/]+\//,          // other games' sites
];
const MAX_STATIC_FILE = 8 * 1024 * 1024;

function walk(dir, out = []) {
    const full = path.join(repo, dir);
    if (!fs.existsSync(full)) return out;
    for (const entry of fs.readdirSync(full, { withFileTypes: true })) {
        const rel = dir ? `${dir}/${entry.name}` : entry.name;
        if (SKIP.some(re => re.test(rel))) continue;
        if (entry.isDirectory()) walk(rel, out);
        else if (entry.isFile()) out.push(rel);
    }
    return out;
}

function mb(bytes) { return (bytes / 1048576).toFixed(1) + ' MB'; }

fs.rmSync(dist, { recursive: true, force: true });
fs.mkdirSync(path.join(dist, '__app/8_3_33'), { recursive: true });

// 1. The engine: PHP and the data files it reads, unpacked into PHP's in-memory filesystem.
if (!fs.existsSync(path.join(repo, 'FaBSim/GeneratedCode/GeneratedMacroCode.php'))) {
    throw new Error('FaBSim/GeneratedCode/GeneratedMacroCode.php is missing: run the FaBSim generators first.');
}
const engine = {};
const rootPhp = fs.readdirSync(repo).filter(name => name.endsWith('.php') && !name.startsWith('zz'));
for (const rel of [...rootPhp, ...PHP_DIRS.flatMap(dir => walk(dir))]) {
    if (!ENGINE_EXT.test(rel)) continue;
    let bytes = fs.readFileSync(path.join(repo, rel));
    if (rel === 'FaBSim/GetNextTurn.php') {
        // The browser worker waits for changes itself, so PHP shouldn't spin in a long poll.
        bytes = Buffer.from(bytes.toString('utf8').replace('&& $count < 100)', '&& $count < 1)'));
    }
    engine[rel] = [new Uint8Array(bytes), { level: 6 }];
}
// No secrets in a public site: ship the blank key template in place of the real keys file.
engine['APIKeys/APIKeys.php'] = [new Uint8Array(fs.readFileSync(path.join(repo, 'APIKeys/APIKeys.php.template'))), { level: 6 }];
const zip = zipSync(engine);
fs.writeFileSync(path.join(dist, '__app/engine.zip'), zip);
console.log(`engine.zip: ${Object.keys(engine).length} files, ${mb(zip.length)}`);

// 2. Static files the browser loads directly (art, styles, scripts, sounds).
let staticBytes = 0, staticCount = 0;
for (const rel of STATIC_DIRS.flatMap(dir => walk(dir))) {
    if (!STATIC_EXT.test(rel)) continue;
    const size = fs.statSync(path.join(repo, rel)).size;
    if (size > MAX_STATIC_FILE) continue;
    fs.mkdirSync(path.join(dist, path.dirname(rel)), { recursive: true });
    fs.copyFileSync(path.join(repo, rel), path.join(dist, rel));
    staticBytes += size; staticCount++;
}
console.log(`static files: ${staticCount}, ${mb(staticBytes)}`);

// 3. Card art: official images by card id, since the site doesn't ship the full art set.
function phpArray(source, variable) {
    const start = source.indexOf(`$${variable} = array (`);
    const end = source.indexOf(');', start);
    const out = {};
    const re = /^\s*'((?:[^'\\]|\\.)*)' => '((?:[^'\\]|\\.)*)',$/gm;
    re.lastIndex = start;
    let m;
    while ((m = re.exec(source)) && m.index < end) out[m[1].replace(/\\'/g, "'")] = m[2].replace(/\\'/g, "'");
    return out;
}
const dictionary = fs.readFileSync(path.join(repo, 'FaBSim/GeneratedCode/GeneratedCardDictionaries.php'), 'utf8');
const names = phpArray(dictionary, 'nameData');
const colors = phpArray(dictionary, 'colorData');
const byNameColor = new Map(Object.entries(names).map(([id, name]) => [`${name}|${colors[id] ?? ''}`, id]));
const cardArt = {};
const cachePath = path.join(repo, 'FaBSim/GeneratedCode/cardArrayCache.json');
if (fs.existsSync(cachePath)) {
    for (const card of JSON.parse(fs.readFileSync(cachePath, 'utf8')).cardArray ?? []) {
        const id = byNameColor.get(`${card.name}|${card.color ?? ''}`);
        if (!id) continue;
        // Skip History Pack reprints (1HP, HP1...) in favour of the original printing.
        const historyPack = url => /\/(\dHP|HP\d)[^/]*$/.test(url ?? '');
        // Prefer the plain printing over foil and alternate-art variants (file names like HER008-RF).
        const urls = [card.image_url, ...(card.printings ?? []).map(p => p.image_url)].filter(u => u && !historyPack(u));
        const front = urls.filter(u => !/_BACK\.webp$/.test(u));
        const url = front.find(u => /\/[A-Z0-9]+\.webp$/.test(u)) ?? front[0] ?? card.image_url;
        if (url) cardArt[id] = url;
    }
}
// Monsters borrow the art of a real card.
const world = JSON.parse(fs.readFileSync(path.join(repo, 'FaBSim/Roguelike/World.json'), 'utf8'));
for (const [id, opponent] of Object.entries(world.opponents)) {
    if (opponent.art && cardArt[opponent.art]) cardArt[id] = cardArt[opponent.art];
}
// Cards with art shipped in the repo (the custom heroes, for one) use it instead.
const shipped = new Set(fs.readdirSync(path.join(repo, 'FaBSim/WebpImages')).map(name => name.replace(/\.webp$/, '')));
for (const id of shipped) delete cardArt[id];
fs.writeFileSync(path.join(dist, '__app/cardart.json'), JSON.stringify(cardArt));
fs.copyFileSync(path.join(here, 'loader/cardback.svg'), path.join(dist, '__app/cardback.svg'));
console.log(`card art links: ${Object.keys(cardArt).length} of ${Object.keys(names).length} cards`);

// 4. The PHP worker, bundled for the browser, and the PHP WebAssembly binary.
const browserOnly = {
    name: 'browser-only',
    setup(build) {
        build.onResolve({ filter: /(\?url|\.dat|\.so)$/ }, a => ({ path: a.path, namespace: 'stub' }));
        build.onResolve({ filter: /^wasm-feature-detect$/ }, a => ({ path: a.path, namespace: 'asyncify' }));
        build.onLoad({ filter: /.*/, namespace: 'stub' }, () => ({ contents: 'export default ""', loader: 'js' }));
        // Always use the asyncify build: one binary, supported by every browser.
        build.onLoad({ filter: /.*/, namespace: 'asyncify' }, () => ({ contents: 'export const jspi = async () => false;', loader: 'js' }));
    },
};
await esbuild.build({
    entryPoints: { worker: path.join(here, 'loader/worker.mjs') },
    bundle: true, format: 'esm', splitting: true, minify: true, target: 'es2022', platform: 'browser',
    outdir: path.join(dist, '__app'), plugins: [browserOnly], logLevel: 'warning',
    external: ['fs', 'path', 'crypto', 'os', 'url', 'module', 'worker_threads', 'child_process', 'net', 'tls', 'http', 'https', 'stream'],
});
const wasm = path.join(here, 'node_modules/@php-wasm/web-8-3/asyncify/8_3_33/php_8_3.wasm');
fs.copyFileSync(wasm, path.join(dist, '__app/8_3_33/php_8_3.wasm'));
console.log(`php wasm: ${mb(fs.statSync(wasm).size)}`);

// 5. The loader page and the service worker.
// Stamp the worker URL with this build so a new deploy starts the new worker, not a cached one.
const stamp = Date.now().toString(36);
fs.writeFileSync(path.join(dist, 'index.html'),
    fs.readFileSync(path.join(here, 'loader/index.html'), 'utf8').replace("'__app/worker.js'", `'__app/worker.js?v=${stamp}'`));
fs.copyFileSync(path.join(here, 'loader/sw.js'), path.join(dist, 'sw.js'));
fs.writeFileSync(path.join(dist, '.nojekyll'), '');
fs.writeFileSync(path.join(dist, '404.html'),
    `<!doctype html><meta charset="utf-8"><script>location.replace(${JSON.stringify(base)} + '?next=' + encodeURIComponent(location.pathname + location.search));</script>`);
console.log(`built ${dist} for ${base}`);
