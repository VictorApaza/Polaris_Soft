/**
 * Actualización en vivo de las pantallas (edición en concurrencia).
 *
 * Uso en una vista:
 *   <div data-live-region="tabla"> ...contenido que se vuelve a dibujar... </div>
 *   <script> SciemLive.iniciar({ scope: 'examen', id: 5 }); </script>
 *
 * Cada pocos segundos pregunta al servidor por una "huella" de los datos. Si cambió, vuelve a pedir la misma página
 * y reemplaza solo las regiones [data-live-region]. No molesta si el usuario tiene un cuadro de diálogo abierto o
 * está escribiendo en un campo dentro de la región (en ese caso lo intenta en el siguiente ciclo).
 * Al terminar lanza el evento "live:actualizado" para que la pantalla vuelva a aplicar sus filtros.
 */
(function () {
    const SciemLive = {
        intervalo: 3000,
        _huella: null,
        _ocupado: false,
        _timer: null,

        iniciar(opciones) {
            this.opciones = opciones || {};
            this.intervalo = this.opciones.intervalo || 3000;
            this._ciclo(true);
            document.addEventListener('visibilitychange', () => { if (!document.hidden) this._ciclo(false); });
        },

        _url() {
            const p = new URLSearchParams({ scope: this.opciones.scope });
            if (this.opciones.id) p.set('id', this.opciones.id);
            return (this.opciones.base || '/live/huella') + '?' + p.toString();
        },

        async _consultar() {
            const r = await fetch(this._url(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (!r.ok) throw new Error('huella ' + r.status);
            return (await r.json()).huella;
        },

        _programar() {
            clearTimeout(this._timer);
            this._timer = setTimeout(() => this._ciclo(false), this.intervalo);
        },

        _hayDialogoAbierto() {
            return !!document.querySelector('dialog[open]');
        },

        _escribiendoEnRegion() {
            const a = document.activeElement;
            if (!a || !['INPUT', 'TEXTAREA', 'SELECT'].includes(a.tagName)) return false;
            if (a.type === 'checkbox' || a.type === 'radio' || a.type === 'button' || a.type === 'submit') return false;
            return !!a.closest('[data-live-region]');
        },

        async _ciclo(primera) {
            if (this._ocupado) return this._programar();
            this._ocupado = true;
            try {
                if (document.hidden && !primera) return;
                const huella = await this._consultar();
                if (this._huella === null) {
                    this._huella = huella;
                } else if (huella !== this._huella) {
                    if (this._hayDialogoAbierto() || this._escribiendoEnRegion()) return; // se reintenta en el siguiente ciclo
                    await this._recargarRegiones();
                    this._huella = huella;
                }
            } catch (e) {
                /* sin conexión o sesión vencida: se reintenta solo */
            } finally {
                this._ocupado = false;
                this._programar();
            }
        },

        async _recargarRegiones() {
            const r = await fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (!r.ok) return;
            const html = await r.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');

            const marcadas = new Set(Array.from(document.querySelectorAll('.chk-estudiante:checked')).map(c => c.value));

            document.querySelectorAll('[data-live-region]').forEach(actual => {
                const nombre = actual.getAttribute('data-live-region');
                const nuevo = doc.querySelector('[data-live-region="' + nombre + '"]');
                if (nuevo) actual.innerHTML = nuevo.innerHTML;
            });

            // Conserva las casillas que el usuario ya había marcado.
            document.querySelectorAll('.chk-estudiante').forEach(c => { if (marcadas.has(c.value)) c.checked = true; });

            document.dispatchEvent(new CustomEvent('live:actualizado'));
            this._avisar();
        },

        _avisar() {
            let cinta = document.getElementById('live-cinta');
            if (!cinta) {
                cinta = document.createElement('div');
                cinta.id = 'live-cinta';
                cinta.setAttribute('role', 'status');
                cinta.style.cssText = 'position:fixed;right:16px;bottom:16px;background:#0a2350;color:#fff;padding:8px 14px;border-radius:999px;font-size:12px;font-weight:600;box-shadow:0 4px 14px rgba(0,0,0,.2);opacity:0;transition:opacity .25s;z-index:50;pointer-events:none';
                document.body.appendChild(cinta);
            }
            cinta.textContent = 'Lista actualizada';
            cinta.style.opacity = '1';
            clearTimeout(this._tc);
            this._tc = setTimeout(() => { cinta.style.opacity = '0'; }, 2200);
        },
    };

    window.SciemLive = SciemLive;
})();
