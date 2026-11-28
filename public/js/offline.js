/* SCIEM · Modo sin conexión (TIS 23/11).
 *
 * Qué hace:
 *  - Si NO hay internet cuando el personal registra una expulsión o una situación excepcional, la operación se guarda en el
 *    celular (localStorage) y se reenvía sola cuando vuelve la conexión.
 *  - Muestra una franja arriba: "Sin conexión", "N pendientes de enviar" o "Tu sesión venció".
 *  - Si la sesión venció mientras estaba sin conexión, las operaciones pendientes NO se pierden: al volver a iniciar sesión
 *    (la misma cuenta) se envían.
 *
 * Qué NO hace (a propósito): registrar INGRESOS sin conexión. El ingreso necesita validar en el servidor que el estudiante
 * esté habilitado, que no haya ingresado antes y que la foto sea válida; hacerlo a ciegas rompería esas garantías.
 *
 * La hora oficial siempre es la del servidor. La hora del celular viaja aparte (hora_dispositivo), solo como dato informativo.
 */
(function () {
    'use strict';

    const meta = (n) => (document.querySelector('meta[name="' + n + '"]') || {}).content || '';
    const USUARIO = meta('sciem-user');
    if (!USUARIO) return;                       // sin sesión de personal: nada que hacer
    const CLAVE = 'sciem.cola.' + USUARIO;

    // ---------- cola en localStorage ----------
    function leer() {
        try { return JSON.parse(localStorage.getItem(CLAVE) || '[]'); } catch (e) { return []; }
    }
    function guardar(lista) {
        try { localStorage.setItem(CLAVE, JSON.stringify(lista)); } catch (e) { /* almacenamiento lleno o bloqueado */ }
    }

    // ---------- franja de estado ----------
    let franja = null;
    let descartadas = [];
    let sesionVencida = false;

    function pintar() {
        if (!franja) {
            franja = document.createElement('div');
            franja.id = 'sciem-offline';
            franja.setAttribute('role', 'status');
            franja.style.cssText = 'position:fixed;left:0;right:0;bottom:0;z-index:9999;padding:10px 14px;font:600 14px Arial,sans-serif;text-align:center;display:none';
            document.body.appendChild(franja);
        }
        const n = leer().length;
        const sinRed = !navigator.onLine;
        let texto = '';
        let fondo = '#b45309';

        if (sesionVencida && n > 0) {
            texto = 'Tu sesión venció. Inicia sesión otra vez con la misma cuenta: ' + n + ' operación(es) pendiente(s) se enviarán solas.';
            fondo = '#b91c1c';
        } else if (sinRed) {
            texto = 'Sin conexión. Puedes seguir trabajando: las expulsiones y situaciones se guardan en este celular'
                + (n ? ' (' + n + ' pendiente(s))' : '') + ' y se envían solas al volver internet. Los ingresos necesitan conexión.';
        } else if (n > 0) {
            texto = 'Enviando ' + n + ' operación(es) pendiente(s)…';
            fondo = '#1e3a8a';
        } else if (descartadas.length) {
            texto = descartadas[0];
            fondo = '#b91c1c';
        }

        franja.style.background = fondo;
        franja.style.color = '#fff';
        franja.textContent = texto;
        franja.style.display = texto ? 'block' : 'none';
    }

    // ---------- envío ----------
    function cabeceras() {
        return { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': meta('csrf-token') };
    }

    /**
     * Envía un POST JSON. Si no hay red, lo guarda en la cola.
     * @returns {Promise<{res: Response|null, json: object, encolado: boolean}>}
     */
    async function enviarJson(url, cuerpo, etiqueta) {
        const encolar = () => {
            const lista = leer();
            lista.push({ id: Date.now() + '-' + Math.random().toString(36).slice(2, 8), url, cuerpo, etiqueta: etiqueta || 'Operación', hora: new Date().toISOString() });
            guardar(lista);
            pintar();
            return { res: null, json: {}, encolado: true };
        };

        if (!navigator.onLine) return encolar();

        try {
            const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: cabeceras(), body: JSON.stringify(cuerpo) });
            let json = {};
            try { json = await res.json(); } catch (e) { /* sin cuerpo */ }
            return { res, json, encolado: false };
        } catch (e) {
            return encolar();                    // error de red
        }
    }

    let sincronizando = false;
    async function sincronizar() {
        if (sincronizando || !navigator.onLine) { pintar(); return; }
        sincronizando = true;
        let huboCambios = false;

        try {
            let lista = leer();
            while (lista.length) {
                const item = lista[0];
                let res;
                try {
                    res = await fetch(item.url, {
                        method: 'POST', credentials: 'same-origin', headers: cabeceras(),
                        body: JSON.stringify(Object.assign({}, item.cuerpo, { hora_dispositivo: item.hora })),
                    });
                } catch (e) { break; }           // sigue sin red: se reintenta luego

                if (res.status === 401 || res.status === 419) {   // sesión vencida o token viejo: se conserva todo
                    sesionVencida = true;
                    break;
                }
                sesionVencida = false;

                if (!res.ok) {                   // el servidor la rechazó (ej.: ya estaba expulsado): se descarta y se avisa
                    let msg = '';
                    try { const j = await res.json(); msg = j.mensaje || j.message || ''; } catch (e) { /* sin cuerpo */ }
                    descartadas.unshift('No se pudo enviar "' + item.etiqueta + '": ' + (msg || ('error ' + res.status)));
                    descartadas = descartadas.slice(0, 3);
                }
                lista = leer().filter((x) => x.id !== item.id);
                guardar(lista);
                huboCambios = true;
            }
        } finally {
            sincronizando = false;
            pintar();
            if (huboCambios) document.dispatchEvent(new CustomEvent('sciem:sincronizado'));
        }
    }

    window.SciemOffline = { enviarJson, sincronizar, pendientes: () => leer().length };

    // ---------- arranque ----------
    window.addEventListener('online', sincronizar);
    window.addEventListener('offline', pintar);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) sincronizar(); });
    setInterval(sincronizar, 15000);
    document.addEventListener('DOMContentLoaded', () => { pintar(); sincronizar(); });

    // Al cerrar sesión se borran las copias guardadas por el service worker (el celular puede ser compartido).
    document.addEventListener('submit', (ev) => {
        const accion = (ev.target && ev.target.action) || '';
        if (/\/logout$/.test(accion) && navigator.serviceWorker && navigator.serviceWorker.controller) {
            navigator.serviceWorker.controller.postMessage('limpiar');
        }
    });

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register(meta('sciem-sw')).catch(() => { /* sin HTTPS: se ignora */ });
        });
    }
})();
