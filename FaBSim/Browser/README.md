# FaBSim in the browser

A static build of the FaBSim roguelike that runs the PHP engine in the browser with
[php-wasm](https://github.com/WordPress/wordpress-playground), so it can be hosted on GitHub Pages
with no server.

## How it works

- `loader/index.html` is the entry page. It starts `loader/worker.mjs` (PHP 8.3 compiled to
  WebAssembly), which downloads `engine.zip` (the repo's PHP and data files) into PHP's in-memory
  filesystem, then shows the roguelike in a frame.
- `loader/sw.js` is a service worker. It sends every `.php` request to the PHP worker, lets static
  files load from the site, and maps card images to the official card images by card id
  (`cardart.json`).
- `loader/prepend.php` replaces the APCu and shmop extensions with file-based versions.
- Saved games and caches are kept in the browser's IndexedDB (the 6 most recent games).

## Build

Run the FaBSim generators first (the bundle includes `GeneratedCode/GeneratedMacroCode.php`), then:

```
cd FaBSim/Browser
npm install
npm run build          # writes dist/ for https://<user>.github.io/TCGEngine/
```

`node build.mjs --base=/OtherName/` builds for a different path. Publish `dist/` as the root of a
`gh-pages` branch and set Pages to deploy from that branch.
