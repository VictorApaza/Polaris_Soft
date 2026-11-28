/* SCIEM · Service worker (TIS 23/11: la aplicación sigue "viva" sin conexión).
 *
 *  - Guarda los archivos estáticos (CSS/JS) para que las pantallas de control abran sin internet.
 *  - Las pantallas de control (verificación y control en vivo) se guardan la última vez que se abrieron con conexión,
 *    y se muestran si se cae la red. El resto de páginas muestran offline.html.
 *  - Solo funciona en HTTPS (o localhost). Sin HTTPS el navegador lo ignora y la app funciona como siempre.
 *  - Las operaciones (expulsiones, situaciones) hechas sin conexión las guarda y reenvía public/js/offline.js.
 */
const VERSION = 'sciem-v1';
const BASE = self.registration.scope;
const ESTATICOS = ['css/sciem.css', 'js/sciem.js', 'js/offline.js', 'js/vendor/html5-qrcode.min.js', 'offline.html'].map((p) => new URL(p, BASE).href);
const PANTALLAS_CONTROL = ['/verificacion', '/control-ingreso'];

self.addEventListener('install', (e) => {
    e.waitUntil(
        caches.open(VERSION).then((c) => Promise.all(ESTATICOS.map((u) => c.add(u).catch(() => null))))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (e) => {
    e.waitUntil(
        caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

// Al cerrar sesión se borra lo guardado (el celular puede ser compartido).
self.addEventListener('message', (e) => {
    if (e.data === 'limpiar') {
        e.waitUntil(caches.delete(VERSION));
    }
});

self.addEventListener('fetch', (e) => {
    const req = e.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    // Archivos estáticos: primero lo guardado, y se actualiza en segundo plano.
    if (/\/(css|js)\/.+\.(css|js)$/.test(url.pathname)) {
        e.respondWith(
            caches.open(VERSION).then((c) => c.match(req).then((hit) => {
                const red = fetch(req).then((r) => { if (r.ok) c.put(req, r.clone()); return r; }).catch(() => hit);
                return hit || red;
            }))
        );
        return;
    }

    // Pantallas: primero la red; si no hay red, la última copia o la página sin conexión.
    if (req.mode === 'navigate') {
        const esControl = PANTALLAS_CONTROL.some((p) => url.pathname.includes(p));
        e.respondWith(
            fetch(req).then((r) => {
                if (esControl && r.ok && !r.redirected) {
                    const copia = r.clone();
                    caches.open(VERSION).then((c) => c.put(req, copia));
                }
                return r;
            }).catch(() => caches.match(req).then((hit) => hit || caches.match(new URL('offline.html', BASE).href)))
        );
    }
});
