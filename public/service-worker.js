/* CredX Service Worker - Cache apenas de recursos estáticos seguros (NUNCA dados financeiros) */
const CACHE_NAME = 'credx-static-v1.0.0';
const STATIC_ASSETS = [
  './assets/css/credx.css',
  './assets/js/credx.js',
  './assets/images/icon-192.png',
  './assets/images/icon-512.png',
  './assets/images/icon.svg',
  './offline.html'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => cache.addAll(STATIC_ASSETS)).catch(() => {})
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k)))
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'SKIP_WAITING') {
    self.skipWaiting();
  }
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;

  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Cache-first APENAS para arquivos estáticos em /assets/ e offline.html
  if (url.pathname.includes('/assets/') || url.pathname.endsWith('/offline.html')) {
    event.respondWith(
      caches.match(req).then((cached) => {
        if (cached) return cached;
        return fetch(req).then((resp) => {
          if (resp.ok) {
            const copy = resp.clone();
            caches.open(CACHE_NAME).then((c) => c.put(req, copy));
          }
          return resp;
        });
      })
    );
    return;
  }

  // Para páginas HTML/PHP/APIs: sempre network-only para nunca expor dados financeiros em cache offline
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).catch(() => caches.match('./offline.html'))
    );
  }
});
