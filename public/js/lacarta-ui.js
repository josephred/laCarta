/* lacarta · piezas de interfaz compartidas por la carta y el panel (sin dependencias). */
(function () {
    'use strict';

    const TRAZOS = {
        campana: '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        mas: '<path d="M12 5v14M5 12h14"/>',
        menos: '<path d="M5 12h14"/>',
        cerrar: '<path d="M18 6 6 18M6 6l12 12"/>',
        check: '<path d="M20 6 9 17l-5-5"/>',
        buscar: '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        reloj: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        mensaje: '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        papelera: '<path d="M4 6h16M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M10 11v6M14 11v6"/>',
        lapiz: '<path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>',
        refrescar: '<path d="M21 4v6h-6"/><path d="M20.5 15a9 9 0 1 1-2.1-9.4L21 10"/>',
        impresora: '<path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v8H6z"/>',
        enlace: '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7L12 5"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7L12 19"/>',
        subir: '<path d="M12 19V5M5 12l7-7 7 7"/>',
        bajar: '<path d="M12 5v14M19 12l-7 7-7-7"/>',
        imagen: '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/>',
        cubiertos: '<path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2M7 2v20M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/>',
        recibo: '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 8h8M8 12h8"/>',
        mesa: '<path d="M3 9h18M5 9l-1 11M19 9l1 11M4 5h16l1 4H3z"/>',
        alerta: '<circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/>',
    };

    const ESTADOS = {
        recibido: 'Recibido', en_preparacion: 'En preparación', listo: 'Listo', servido: 'Servido', cancelado: 'Cancelado',
        pendiente: 'Pendiente', preparando: 'En preparación',
        abierta: 'Abierta', solicita_pago: 'Pide la cuenta', cerrada: 'Cerrada', pagada: 'Pagada', cancelada: 'Cancelada',
        libre: 'Libre', ocupada: 'Ocupada', inactiva: 'Inactiva', activo: 'Activo', inactivo: 'Inactivo', agotado: 'Agotado',
    };
    const LOCALES = { CLP: 'es-CL', ARS: 'es-AR', PEN: 'es-PE', COP: 'es-CO', BOB: 'es-BO', VES: 'es-VE' };

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const ico = (n, cls) => `<svg class="lc-icon${cls ? ' ' + cls : ''}" viewBox="0 0 24 24" aria-hidden="true">${TRAZOS[n] || ''}</svg>`;
    const estado = (e) => `<span class="lc-badge lc-badge--${esc(e)}">${esc(ESTADOS[e] || e)}</span>`;
    const iniciales = (n) => esc((n || '?').trim().split(/\s+/).slice(0, 2).map((p) => p[0]).join('').toUpperCase());

    /** Importe en unidades mínimas → texto local ($12.900). */
    function moneda(n, codigo, decimales) {
        return new Intl.NumberFormat(LOCALES[codigo] || 'es', {
            style: 'currency', currency: codigo, minimumFractionDigits: decimales, maximumFractionDigits: decimales,
        }).format(decimales === 0 ? n : n / 100);
    }

    /* ---------- Hojas y diálogos: foco, Escape, fondo inerte y arrastre ---------- */
    const pila = [];
    function aplicarInerte() {
        const tope = pila[pila.length - 1]?.el;
        for (const n of document.body.children) {
            if (n.tagName === 'SCRIPT' || n.classList.contains('lc-toast')) continue;
            n.inert = !!tope && n !== tope;
        }
        const raiz = document.documentElement;
        if (tope && !raiz.classList.contains('lc-bloqueado')) raiz.style.setProperty('--lc-barra', innerWidth - raiz.clientWidth + 'px');
        raiz.classList.toggle('lc-bloqueado', !!tope);
    }
    function abrir(el, alCerrar) {
        if (pila.some((p) => p.el === el)) return;
        pila.push({ el, alCerrar, foco: document.activeElement });
        el.classList.add('is-open');
        aplicarInerte();
        el.querySelector('.lc-sheet').focus({ preventScroll: true });
    }
    function cerrar(el) {
        const i = pila.findIndex((p) => p.el === el);
        if (i < 0) return;
        const [p] = pila.splice(i, 1);
        el.classList.remove('is-open');
        el.querySelector('.lc-sheet').style.transform = '';
        aplicarInerte();
        // Si la vista se repintó mientras tanto, busca el mismo control por su clave.
        const k = p.foco?.dataset?.k;
        const foco = p.foco?.isConnected ? p.foco : k && document.querySelector(`[data-k="${k}"]`);
        if (foco) foco.focus({ preventScroll: true });
        p.alCerrar?.();
    }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && pila.length) { e.preventDefault(); cerrar(pila[pila.length - 1].el); }
    });

    /** Prepara un .lc-modal: cierre al tocar fuera y arrastre hacia abajo desde la cabecera. */
    function hoja(el) {
        const sheet = el.querySelector('.lc-sheet');
        el.addEventListener('click', (e) => { if (e.target === el || e.target.closest('[data-cerrar]')) cerrar(el); });
        let y0 = null, t0 = 0, dy = 0;
        sheet.addEventListener('pointerdown', (e) => {
            if (!e.target.closest('.lc-sheet__head') || e.target.closest('button') || !matchMedia('(max-width: 699px)').matches) return;
            y0 = e.clientY; t0 = e.timeStamp; dy = 0;
            sheet.setPointerCapture(e.pointerId); sheet.classList.add('is-dragging');
        });
        sheet.addEventListener('pointermove', (e) => {
            if (y0 === null) return;
            dy = Math.max(0, e.clientY - y0);
            sheet.style.transform = `translateY(${dy}px)`;
        });
        const soltar = (e) => {
            if (y0 === null) return;
            const v = dy / Math.max(1, e.timeStamp - t0);
            y0 = null; sheet.classList.remove('is-dragging');
            if (e.type === 'pointerup' && (dy > 120 || (dy > 24 && v > .5))) cerrar(el);
            else sheet.style.transform = '';
        };
        sheet.addEventListener('pointerup', soltar);
        sheet.addEventListener('pointercancel', soltar);
        return { abrir: (cb) => abrir(el, cb), cerrar: () => cerrar(el), abierta: () => pila.some((p) => p.el === el) };
    }

    /** Diálogo breve. Devuelve true/false o, con `campo`, el texto (null si se cancela). */
    function dialogo({ titulo, texto = '', accion = 'Aceptar', peligro = false, campo = null }) {
        return new Promise((resolver) => {
            const el = document.createElement('div');
            el.className = 'lc-modal lc-modal--dialogo';
            el.innerHTML = `<form class="lc-sheet" role="alertdialog" aria-modal="true" aria-labelledby="lcDlgT" aria-describedby="lcDlgP" tabindex="-1">
                <div class="lc-sheet__body"><h2 id="lcDlgT">${esc(titulo)}</h2><p id="lcDlgP" class="lc-dlg__p">${esc(texto)}</p>
                ${campo ? `<div class="lc-mt"><label class="lc-label" for="lcDlgI">${esc(campo.etiqueta)}</label><input id="lcDlgI" class="lc-input" value="${esc(campo.valor || '')}" maxlength="80" required></div>` : ''}</div>
                <div class="lc-sheet__foot"><button type="button" class="lc-btn lc-btn--ghost" data-cerrar>Cancelar</button>
                <button type="submit" class="lc-btn${peligro ? ' lc-btn--danger' : ''}">${esc(accion)}</button></div></form>`;
            document.body.appendChild(el);
            let valor = campo ? null : false;
            const h = hoja(el);
            el.querySelector('form').addEventListener('submit', (e) => {
                e.preventDefault();
                valor = campo ? el.querySelector('#lcDlgI').value.trim() : true;
                h.cerrar();
            });
            el.offsetWidth;   // fija el estado inicial para que la entrada tenga transición
            h.abrir(() => { resolver(valor); setTimeout(() => el.remove(), 260); });
            el.querySelector(campo ? '#lcDlgI' : '[data-cerrar]').focus();
        });
    }

    /* ---------- Avisos ---------- */
    let tToast = null;
    function toast(msg, tipo) {
        let el = document.getElementById('lcToast');
        if (!el) {
            el = document.createElement('div');
            el.id = 'lcToast'; el.setAttribute('role', 'status'); el.className = 'lc-toast';
            document.body.appendChild(el); el.offsetWidth;
        }
        el.className = 'lc-toast' + (tipo === 'error' ? ' lc-toast--error' : '');
        el.textContent = msg; el.offsetWidth; el.classList.add('is-on');
        clearTimeout(tToast);
        tToast = setTimeout(() => el.classList.remove('is-on'), tipo === 'error' ? 5000 : 2800);
    }

    /** Bloquea un botón mientras dura la promesa y muestra su progreso. */
    async function ocupado(btn, fn) {
        if (!btn) return fn();
        if (btn.getAttribute('aria-busy') === 'true') return;
        btn.setAttribute('aria-busy', 'true'); btn.disabled = true;
        try { return await fn(); } finally { btn.removeAttribute('aria-busy'); btn.disabled = false; }
    }

    const vacio = (icono, titulo, texto = '', extra = '') => `<div class="lc-empty">${ico(icono)}<b>${esc(titulo)}</b>${texto ? `<p>${esc(texto)}</p>` : ''}${extra}</div>`;

    window.LC = { esc, ico, estado, iniciales, moneda, hoja, dialogo, toast, ocupado, vacio, ESTADOS };
})();
