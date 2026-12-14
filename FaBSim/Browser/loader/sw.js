// Service worker: sends the game's PHP requests to the PHP worker running in the loader page,
// lets static files load from the site as normal, and fetches card art from the official card images.
const BASE = new URL('./', self.location).pathname;          // e.g. /TCGEngine/
const APP = BASE + '__app/';
const STATIC = /\.(png|jpe?g|gif|webp|svg|ico|css|js|mjs|map|woff2?|ttf|otf|mp3|ogg|wav|mp4|webm|json|txt|wasm|zip)$/i;
let cardArt = null;

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

// The loader tab that runs PHP. Only one tab owns the engine (index.html takes a lock), and only
// that tab answers a ping, so other open loader tabs are never sent requests.
let ownerId = null;
async function loaderClient() {
    if (ownerId) {
        const owner = await self.clients.get(ownerId);
        if (owner) return owner;
        ownerId = null;
    }
    const all = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const loaders = all.filter(client => {
        const path = new URL(client.url).pathname;
        return path === BASE || path === BASE + 'index.html';
    });
    const answers = loaders.map(client => new Promise(resolve => {
        const channel = new MessageChannel();
        channel.port1.onmessage = () => resolve(client);
        client.postMessage({ type: 'php-ping' }, [channel.port2]);
    }));
    const found = await Promise.race([...answers, new Promise(resolve => setTimeout(() => resolve(null), 1500))]);
    if (found) ownerId = found.id;
    return found;
}

async function art(url) {
    // Card images aren't shipped with the site; use the official card image for the card id.
    const match = url.pathname.match(/\/FaBSim\/(?:WebpImages|concat|crops)\/([^/]+)\.webp$/);
    if (!match) return null;
    const id = decodeURIComponent(match[1]);
    if (id === 'CardBack') return fetch(APP + 'cardback.svg');
    cardArt ??= await fetch(APP + 'cardart.json').then(r => r.json()).catch(() => ({}));
    if (cardArt[id]) return fetch(cardArt[id], { mode: 'no-cors' });
    return fetch(url.href);
}

async function toPHP(event, url) {
    const client = await loaderClient();
    if (!client) {
        // The PHP engine lives in the loader page; send the visitor there first.
        return Response.redirect(BASE + '?next=' + encodeURIComponent(url.pathname + url.search), 302);
    }
    const request = event.request;
    const body = ['GET', 'HEAD'].includes(request.method) ? null : await request.arrayBuffer();
    const headers = {};
    request.headers.forEach((value, key) => { headers[key] = value; });
    const channel = new MessageChannel();
    const reply = new Promise(resolve => { channel.port1.onmessage = (message) => resolve(message.data); });
    client.postMessage({ type: 'php-request', request: { url: url.href, method: request.method, headers, body } },
        [channel.port2, ...(body ? [body] : [])]);
    const result = await reply;
    if (!result.ok) return new Response(result.message, { status: 500, headers: { 'content-type': 'text/plain' } });
    const responseHeaders = new Headers();
    for (const [key, values] of Object.entries(result.headers ?? {})) {
        for (const value of [].concat(values)) responseHeaders.append(key, value);
    }
    return new Response([204, 304].includes(result.status) ? null : result.body, { status: result.status, headers: responseHeaders });
}

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);
    if (url.origin !== self.location.origin || !url.pathname.startsWith(BASE)) return;
    const path = url.pathname;
    if (path === BASE || path === BASE + 'index.html' || path === BASE + 'sw.js' || path.startsWith(APP)) return;
    if (/\.webp$/i.test(path) && /\/FaBSim\/(WebpImages|concat|crops)\//.test(path)) {
        event.respondWith(art(url).then(r => r ?? fetch(event.request)));
        return;
    }
    // Scripts and styles change with each build, so check for a newer copy instead of using a cached one.
    if (/\.(js|mjs|css)$/i.test(path)) { event.respondWith(fetch(event.request, { cache: 'no-cache' })); return; }
    if (STATIC.test(path)) return;   // served by the static site
    event.respondWith(toPHP(event, url));
});
