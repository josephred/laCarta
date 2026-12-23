<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $local->nombre ?? 'lacarta' }}</title>
    @include('partials.theme')
    @if ($local)
        <meta property="og:title" content="{{ $local->nombre }}">
        <meta property="og:description" content="{{ $marca['frase'] ?? 'Mira la carta y pide desde tu teléfono.' }}">
        @if ($imagen = $marca['portada'] ?? $marca['logo'])
            <meta property="og:image" content="{{ $imagen }}">
        @endif
        @if ($marca['logo'])
            <link rel="icon" href="{{ $marca['logo'] }}">
            <link rel="apple-touch-icon" href="{{ $marca['logo'] }}">
        @endif
    @endif
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pusher/8.3.0/pusher.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/laravel-echo@1.16.0/dist/echo.iife.js" defer></script>
</head>
<body>
    <header class="lc-header">
        <div class="lc-header__in">
            <div class="lc-header__row">
                @if ($marca['logo'] ?? null)
                    <img class="lc-logo" src="{{ $marca['logo'] }}" alt="" onerror="this.remove()">
                @endif
                <div class="lc-grow">
                    <h1 class="lc-header__title{{ mb_strlen($local->nombre ?? '') > 18 ? ' lc-header__title--largo' : '' }}" id="resto">{{ $local->nombre ?? "\u{A0}" }}</h1>
                    <p class="lc-header__sub" id="mesa"></p>
                </div>
                <select id="langSelect" class="lc-lang" aria-label="Idioma de la carta" onchange="cambiarIdioma(this.value)">
                    <option value="">ES</option>
                    <option value="en">EN</option>
                </select>
                <button class="lc-iconbtn" id="btnLlamar" type="button" aria-label="Llamar al mozo" title="Llamar al mozo" onclick="abrirLlamar()">
                    <svg class="lc-icon lc-icon--lg" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                </button>
            </div>
            <nav class="lc-secnav" id="secnav" aria-label="Secciones de la carta"></nav>
        </div>
    </header>

    @php
        $datos = array_filter(Arr::except($marca ?? [], ['logo', 'portada', 'frase']));
    @endphp
    <main class="lc-carta">
        @if ($marca['portada'] ?? null)
            <div class="lc-portada"><img src="{{ $marca['portada'] }}" alt="" onerror="this.parentElement.remove()"></div>
        @endif
        @if ($datos || ($marca['frase'] ?? null))
            <div class="lc-presenta">
                @if ($marca['frase'])
                    <p class="lc-presenta__frase">{{ $marca['frase'] }}</p>
                @endif
                @if ($datos)
                    <button class="lc-btn lc-btn--ghost lc-btn--sm" type="button" onclick="verLocal()">{{ isset($datos['wifi_red']) ? 'Wifi y datos del local' : 'Datos del local' }}</button>
                @endif
            </div>
        @endif
        <div id="filtrosDieteticos" class="lc-filtros" role="group" aria-label="Filtrar platos"></div>
        <div id="carta" aria-busy="true">
            <div class="lc-catsec" aria-hidden="true">
                <div class="lc-sk" style="width:128px;height:26px;margin:36px 0 16px"></div>
                <div class="lc-sk" style="aspect-ratio:16/10;border-radius:14px"></div>
                <div class="lc-sk" style="width:55%;height:18px;margin-top:16px"></div>
                <div class="lc-sk" style="width:75%;height:14px;margin:10px 0 28px"></div>
                @foreach ([48, 62, 40] as $ancho)
                    <div class="lc-dish">
                        <div class="lc-grow">
                            <div class="lc-sk" style="width:{{ $ancho }}%;height:18px"></div>
                            <div class="lc-sk" style="width:80%;height:14px;margin-top:10px"></div>
                            <div class="lc-sk" style="width:64px;height:14px;margin-top:10px"></div>
                        </div>
                        <div class="lc-sk" style="width:104px;height:104px;border-radius:14px"></div>
                    </div>
                @endforeach
            </div>
        </div>
    </main>

    <div class="lc-bar" id="barra" hidden>
        <div class="lc-bar__in" id="barraIn"></div>
    </div>

    <!-- Hoja única: plato, pedido, cuenta y llamada -->
    <div class="lc-modal" id="modal">
        <div class="lc-sheet" role="dialog" aria-modal="true" aria-labelledby="hojaTitulo" tabindex="-1">
            <div class="lc-sheet__head">
                <h2 id="hojaTitulo"></h2>
                <button class="lc-iconbtn" type="button" aria-label="Cerrar" data-cerrar>
                    <svg class="lc-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="lc-sheet__body" id="hojaCuerpo"></div>
            <div class="lc-sheet__foot" id="hojaPie"></div>
        </div>
    </div>

    <script>
    const TOKEN = @json($token);
    const LOCAL = @json($local ? ['nombre' => $local->nombre] + $datos : null);
    const API = '/api/v1';
    const PUSHER_KEY = @json(config('broadcasting.connections.pusher.key'));
    const PUSHER_CLUSTER = @json(config('broadcasting.connections.pusher.options.cluster') ?? 'mt1');
    const { esc, ico, toast, ocupado, vacio } = LC;
    const $ = (id) => document.getElementById(id);

    let sesion = null, estado = null, cliente = null, carrito = [], cursor = 0, moneda = 'CLP', decimales = 0;
    let totalCuenta = null, hojaActual = null;
    let currentLang = leer('lc_lang') || '';
    let filtroActivo = null;

    function leer(k){ try { return localStorage.getItem(k); } catch(e){ return null; } }
    function guardar(k,v){ try { v === null ? localStorage.removeItem(k) : localStorage.setItem(k,v); } catch(e){} }
    function fmt(n){ return LC.moneda(n, moneda, decimales); }

    async function api(path, opts={}){
        opts.headers = Object.assign({'Content-Type':'application/json','Accept':'application/json'}, opts.headers||{});
        if (sesion) opts.headers['X-Sesion-Mesa'] = sesion;
        let r;
        try { r = await fetch(API+path, opts); }
        catch(e){ throw new Error('Sin conexión. Revisa tu internet e inténtalo de nuevo.'); }
        if (!r.ok) { const e = await r.json().catch(()=>({})); throw new Error(e.message||('Error '+r.status)); }
        return r.json();
    }

    /* ---------- Arranque ---------- */
    async function iniciar(){
        $('langSelect').value = currentLang;
        try {
            // Reutiliza la sesión guardada (estabilidad + login social).
            sesion = leer('lc_sesion_'+TOKEN);
            const d = await api('/m/'+TOKEN + (currentLang ? '?lang='+currentLang : ''));
            sesion = d.sesion_mesa; estado = d; cliente = d.cliente;
            moneda = d.restaurante.moneda; decimales = d.restaurante.decimales;
            guardar('lc_sesion_'+TOKEN, sesion);
            document.title = d.restaurante.nombre + ' · ' + d.mesa.nombre;
            $('resto').textContent = d.restaurante.nombre;
            $('mesa').textContent = d.mesa.nombre + (cliente?.nombre ? ' · Hola, ' + cliente.nombre.split(' ')[0] : '');
            recuperarCarrito();
            pintarFiltros();
            pintarCarta(d.carta);
            pintarTotal(d.cuenta);
            tiempoReal(d);
            volverDeLogin();
        } catch(e){
            $('carta').removeAttribute('aria-busy');
            $('btnLlamar').hidden = true; $('langSelect').hidden = true;
            if (!LOCAL) $('resto').textContent = 'lacarta';
            $('carta').innerHTML = vacio('alerta', 'No se pudo abrir la mesa', e.message,
                `<button class="lc-btn" type="button" onclick="location.reload()">Reintentar</button>`);
        }
    }

    // WebSockets vía Laravel Echo + Pusher; si no está configurado o falla, sondeo.
    function tiempoReal(d){
        const sondear = () => setInterval(poll, (d.polling?.activo||3)*1000);
        if (!PUSHER_KEY || !d.restaurante?.id) return sondear();
        try {
            const echo = new Echo({ broadcaster:'pusher', key:PUSHER_KEY, cluster:PUSHER_CLUSTER, forceTLS:true });
            echo.channel('tenant.' + d.restaurante.id).listen('.DomainEvent', async (e) => {
                if (e.evento && e.evento.cuenta_id === d.cuenta?.id) refrescarCuenta();
            });
        } catch(err) { console.error('Echo no disponible, se usa sondeo:', err); sondear(); }
    }
    async function poll(){
        try {
            const d = await api('/eventos?since='+cursor);
            if (d.eventos.length){ cursor = d.cursor; await refrescarCuenta(); }
        } catch(e){}
    }
    async function refrescarCuenta(){
        try { const c = (await api('/cuenta')).cuenta; pintarTotal(c); if (hojaActual === 'cuenta') pintarLineasCuenta(c); } catch(e){}
    }

    async function cambiarIdioma(lang) {
        currentLang = lang; guardar('lc_lang', lang);
        try {
            const d = await api('/carta' + (lang ? '?lang='+lang : ''));
            estado.carta = d.carta;
            pintarCarta(d.carta);
        } catch(e) { toast(e.message, 'error'); }
    }

    /* ---------- Filtros ---------- */
    const etiquetas = () => estado.restaurante?.config?.dietary_tags || [];
    function pintarFiltros() {
        const tags = etiquetas();
        $('filtrosDieteticos').innerHTML = !tags.length ? '' : `<div class="lc-pills">` +
            [{ id:null, label:'Todos' }, ...tags].map(t => `<button type="button" class="lc-pill" data-filtro="${esc(t.id ?? '')}" aria-pressed="${filtroActivo === t.id}">${t.icon ? esc(t.icon)+' ' : ''}${esc(t.label)}</button>`).join('') + `</div>`;
    }
    $('filtrosDieteticos').addEventListener('click', (e) => {
        const b = e.target.closest('[data-filtro]'); if (!b) return;
        filtroActivo = b.dataset.filtro || null;
        document.querySelectorAll('[data-filtro]').forEach(x => x.setAttribute('aria-pressed', x === b));
        pintarCarta(estado.carta);
    });

    /* ---------- Carta ---------- */
    const platos = new Map();
    const fotoDe = (it) => (it.imagenes && it.imagenes[0]) || it.imagen_url;
    const agotado = (it) => !it.disponible || it.stock === 0;
    function rasgos(it){
        const dic = etiquetas();
        const txt = (it.alergenos||[]).map(a => esc(dic.find(t => t.id === a)?.label || a)).join(' · ');
        return txt.charAt(0).toUpperCase() + txt.slice(1);
    }

    function platoHtml(it, portada){
        const off = agotado(it), foto = fotoDe(it), info = rasgos(it);
        const quedan = !off && it.stock !== null && it.stock <= 5 ? `<b>Quedan ${it.stock}</b>` : '';
        const mas = off ? '' : `<button class="lc-add" type="button" data-plato="${it.id}" aria-label="Agregar ${esc(it.nombre)}">${ico('mas')}</button>`;
        const meta = [off ? 'Agotado' : '', quedan, info].filter(Boolean).join(' · ');
        const texto = `<div class="lc-grow">
                <h3 style="font:inherit"><button class="lc-dish__open" type="button" data-plato="${it.id}" ${off?'disabled':''}>${esc(it.nombre)}</button></h3>
                ${it.descripcion?`<p class="lc-dish__desc">${esc(it.descripcion)}</p>`:''}
                ${meta?`<p class="lc-dish__meta">${meta}</p>`:''}
                ${portada?'':`<p class="lc-price">${fmt(it.precio)}</p>`}
            </div>`;
        const media = foto ? `<div class="lc-dish__media"><div class="lc-foto"><img src="${esc(foto)}" alt="" ${portada?'':'loading="lazy"'} decoding="async"></div>${mas}</div>` : mas;
        return `<article class="lc-dish${portada?' lc-dish--portada':''}${off?' is-off':''}">${portada ? media+texto+`<p class="lc-price">${fmt(it.precio)}</p>` : texto+media}</article>`;
    }

    function pintarCarta(cats){
        const c = $('carta'); c.removeAttribute('aria-busy');
        platos.clear();
        const visibles = [];   // secciones con al menos un plato → alimentan la barra de secciones
        c.innerHTML = cats.map(cat => {
            const items = cat.items.filter(it => !filtroActivo || (it.alergenos||[]).includes(filtroActivo));
            if (!items.length) return '';
            visibles.push(cat);
            items.forEach(it => platos.set(it.id, it));
            return `<section class="lc-catsec" id="sec-${cat.id}" aria-labelledby="sech-${cat.id}">
                <h2 class="lc-catsec__h" id="sech-${cat.id}">${esc(cat.nombre)}</h2>
                ${items.map((it,i) => platoHtml(it, i === 0 && !!fotoDe(it) && !agotado(it))).join('')}
            </section>`;
        }).join('');
        if (!visibles.length) c.innerHTML = filtroActivo
            ? vacio('buscar', 'Ningún plato con este filtro', 'Prueba con otro o vuelve a ver la carta completa.', `<button class="lc-btn lc-btn--ghost" type="button" onclick="document.querySelector('[data-filtro=\\'\\']').click()">Ver toda la carta</button>`)
            : vacio('cubiertos', 'La carta está en preparación', 'Consulta al mozo por los platos de hoy.');
        // Una foto rota no deja un hueco: el plato pasa a ser solo texto.
        c.querySelectorAll('.lc-foto img').forEach(img => img.addEventListener('error', () => {
            const art = img.closest('.lc-dish'), it = platos.get(+art.querySelector('[data-plato]').dataset.plato);
            it.imagenes = []; it.imagen_url = null;
            const tmp = document.createElement('div'); tmp.innerHTML = platoHtml(it, false); art.replaceWith(tmp.firstElementChild);
        }, { once:true }));
        pintarNavSecciones(visibles);
        medirHeader();
        _activeSec = null; actualizarSpy();
    }
    $('carta').addEventListener('click', (e) => {
        const b = e.target.closest('[data-plato]'); if (b) abrirItem(platos.get(+b.dataset.plato));
    });

    /* ---------- Navegación entre secciones ---------- */
    let _spyRaf = null, _activeSec = null, _saltando = null;
    function medirHeader(){ document.documentElement.style.setProperty('--lc-header-h', altoHeader() + 'px'); }
    function altoHeader(){ return document.querySelector('.lc-header').offsetHeight; }
    function pintarNavSecciones(cats){
        const nav = $('secnav');
        nav.hidden = cats.length < 2;   // una sola sección no necesita índice
        nav.innerHTML = cats.map(c=>`<button type="button" class="lc-secnav__tab" data-sec="sec-${c.id}">${esc(c.nombre)}</button>`).join('') + '<span class="lc-secnav__ind" aria-hidden="true"></span>';
    }
    $('secnav').addEventListener('click', (e) => {
        const t = e.target.closest('[data-sec]'); if (!t) return;
        const y = $(t.dataset.sec).getBoundingClientRect().top + scrollY - altoHeader();
        marcarSeccion(t.dataset.sec);
        _saltando = t.dataset.sec;      // durante el salto el subrayado no recorre las secciones intermedias
        clearTimeout(irA._t); irA._t = setTimeout(finSalto, 'onscrollend' in window ? 2000 : 900);
        irA(y);
    });
    function finSalto(){ clearTimeout(irA._t); if (_saltando){ _saltando = null; actualizarSpy(); } }
    addEventListener('scrollend', finSalto);
    function irA(y){ scrollTo({ top: y, behavior: menosMov() ? 'auto' : 'smooth' }); }
    const menosMov = () => matchMedia('(prefers-reduced-motion: reduce)').matches;
    function marcarSeccion(id){
        if (id === _activeSec) return;
        const primera = _activeSec === null; _activeSec = id;
        const nav = $('secnav');
        nav.querySelectorAll('.lc-secnav__tab').forEach(t => {
            const on = t.dataset.sec === id;
            t.classList.toggle('is-active', on);
            on ? t.setAttribute('aria-current','true') : t.removeAttribute('aria-current');
            if (!on) return;
            const ind = nav.querySelector('.lc-secnav__ind');
            if (primera) ind.style.transition = 'none';
            ind.style.transform = `translateX(${t.offsetLeft}px) scaleX(${t.offsetWidth/100})`;
            if (primera){ ind.offsetWidth; ind.style.transition = ''; }
            nav.scrollTo({ left: t.offsetLeft - nav.clientWidth/2 + t.offsetWidth/2, behavior: primera || menosMov() ? 'auto' : 'smooth' });
        });
    }
    function actualizarSpy(){
        if (_saltando) return;
        const secs = [...document.querySelectorAll('.lc-catsec[id]')]; if (!secs.length) return;
        const lim = altoHeader() + 24;
        let act = secs[0].id;
        for (const s of secs){ if (s.getBoundingClientRect().top <= lim) act = s.id; }
        if (innerHeight + scrollY >= document.documentElement.scrollHeight - 2) act = secs[secs.length-1].id;
        marcarSeccion(act);
    }
    addEventListener('scroll', ()=>{ if (_spyRaf) return; _spyRaf = requestAnimationFrame(()=>{ _spyRaf=null; actualizarSpy(); }); }, { passive:true });
    addEventListener('resize', ()=>{ medirHeader(); _activeSec = null; actualizarSpy(); });
    document.fonts?.ready.then(()=>{ medirHeader(); _activeSec = null; actualizarSpy(); });

    /* ---------- Hoja ---------- */
    const hoja = LC.hoja($('modal'));
    function mostrar(tipo, titulo, cuerpo, pie='', serif=false){
        hojaActual = tipo;
        $('hojaTitulo').textContent = titulo;
        $('hojaTitulo').className = serif ? 'lc-detail__name' : '';
        $('hojaCuerpo').innerHTML = cuerpo; $('hojaCuerpo').scrollTop = 0;
        $('hojaPie').innerHTML = pie;
        hoja.abrir(()=>{ hojaActual = null; });
    }

    /* ---------- Plato ---------- */
    let _item = null, _q = 1;
    function abrirItem(it){
        if (!it || agotado(it)) return;
        _item = it; _q = 1;
        const imgs = (it.imagenes && it.imagenes.length) ? it.imagenes : (it.imagen_url ? [it.imagen_url] : []);
        let html = '';
        if (imgs.length) html += `<div class="lc-gallery${imgs.length===1?' lc-gallery--single':''}"${imgs.length>1?' tabindex="0" role="group" aria-label="Fotos del plato"':''}>` +
            imgs.map((u,i)=>`<div class="lc-foto"><img src="${esc(u)}" alt="${esc(it.nombre)}${imgs.length>1?`, foto ${i+1} de ${imgs.length}`:''}" decoding="async"></div>`).join('') + `</div>`;
        if (it.descripcion) html += `<p>${esc(it.descripcion)}</p>`;
        if (it.descripcion_detallada) html += `<p class="lc-detail__desc">${esc(it.descripcion_detallada)}</p>`;
        const info = rasgos(it);
        if (info) html += `<p class="lc-dish__meta" style="margin-top:8px">${info}</p>`;
        (it.grupos||[]).forEach(g=>{
            html += `<fieldset class="lc-grupo" data-grupo="${g.id}" data-obligatorio="${g.obligatorio?1:''}"><legend>${esc(g.nombre)}${g.obligatorio?'<span>Obligatorio</span>':''}</legend>
                <p class="lc-error" role="alert"></p>` +
                g.opciones.map(o=>`<label><input type="${g.tipo==='unico'?'radio':'checkbox'}" name="g${g.id}" value="${o.id}" ${o.disponible?'':'disabled'}><span class="lc-grow">${esc(o.nombre)}${o.disponible?'':' (agotado)'}</span>${o.precio_extra?`<span class="lc-price">+${fmt(o.precio_extra)}</span>`:''}</label>`).join('') + `</fieldset>`;
        });
        html += `<div class="lc-bloque"><label class="lc-label" for="notas">Notas para la cocina</label><input id="notas" class="lc-input" maxlength="255" placeholder="Sin cebolla, por favor" autocomplete="off"></div>`;
        const pie = `<div class="lc-qty"><button class="lc-iconbtn" type="button" id="qMenos" aria-label="Quitar uno" onclick="cant(-1)">${ico('menos')}</button><output id="q" aria-live="polite">1</output><button class="lc-iconbtn" type="button" id="qMas" aria-label="Agregar uno" onclick="cant(1)">${ico('mas')}</button></div>
            <button class="lc-btn lc-btn--lg lc-btn--split lc-grow" type="button" onclick="agregar()"><span>Agregar</span><span class="lc-num" id="precioLinea"></span></button>`;
        mostrar('plato', it.nombre, html, pie, true);
        cant(0);
    }
    function elegidas(){
        const ids = [...document.querySelectorAll('.lc-grupo input:checked')].map(i=>+i.value);
        return (_item.grupos||[]).flatMap(g=>g.opciones).filter(o=>ids.includes(o.id));
    }
    function cant(d){
        const max = Math.min(99, _item.stock ?? 99);
        _q = Math.max(1, Math.min(max, _q + d));
        $('q').textContent = _q; $('qMenos').disabled = _q <= 1; $('qMas').disabled = _q >= max;
        $('precioLinea').textContent = fmt((_item.precio + elegidas().reduce((s,o)=>s+(o.precio_extra||0),0)) * _q);
    }
    $('hojaCuerpo').addEventListener('change', (e) => {
        const g = e.target.closest('.lc-grupo'); if (!g) return;
        g.querySelector('.lc-error').textContent = ''; cant(0);
    });
    function agregar(){
        const falta = [...document.querySelectorAll('.lc-grupo[data-obligatorio="1"]')].find(g => !g.querySelector('input:checked') && g.querySelector('input:not(:disabled)'));
        if (falta){
            falta.querySelector('.lc-error').textContent = 'Elige una opción para continuar.';
            falta.scrollIntoView({ block:'center', behavior: menosMov() ? 'auto' : 'smooth' });
            falta.querySelector('input:not(:disabled)').focus({ preventScroll:true });
            return;
        }
        const ops = elegidas();
        carrito.push({ menu_item_id:_item.id, cantidad:_q, notas:$('notas').value.trim()||null, modificadores:ops.map(o=>o.id),
            _nombre:_item.nombre, _ops:ops.map(o=>o.nombre), _precio:_item.precio + ops.reduce((s,o)=>s+(o.precio_extra||0),0) });
        guardarCarrito(); hoja.cerrar(); pintarBarra(true);
    }

    /* ---------- Pedido ---------- */
    const claveCarrito = 'lc_carrito_'+TOKEN;
    function guardarCarrito(){ guardar(claveCarrito, carrito.length ? JSON.stringify({ t:Date.now(), s:sesion, c:carrito }) : null); }
    // El pedido sin enviar sobrevive a una recarga y al paso por el login social (misma sesión de mesa, 3 h).
    function recuperarCarrito(){
        try {
            const g = JSON.parse(leer(claveCarrito) || 'null');
            const ids = new Set(estado.carta.flatMap(c=>c.items).filter(i=>!agotado(i)).map(i=>i.id));
            carrito = g && g.s === sesion && Date.now()-g.t < 3*3600e3 ? g.c.filter(l=>ids.has(l.menu_item_id)) : [];
        } catch(e){ carrito = []; }
    }
    const nPlatos = () => carrito.reduce((s,l)=>s+l.cantidad,0);
    const totalCarrito = () => carrito.reduce((s,l)=>s+l._precio*l.cantidad,0);

    function pintarTotal(c){ totalCuenta = c.saldo_pendiente ?? c.total; pintarBarra(); }
    function pintarBarra(recien=false){
        $('barra').hidden = totalCuenta === null;
        const n = nPlatos();
        const cuenta = `<button class="lc-bar__cuenta" type="button" onclick="verCuenta(this)" aria-label="Ver cuenta de la mesa, ${fmt(totalCuenta||0)}"><span>Cuenta</span><b>${fmt(totalCuenta||0)}</b></button>`;
        const accion = n
            ? `<button class="lc-btn lc-btn--lg lc-btn--split" type="button" id="btnPedido" onclick="verCarrito()"><span>Ver pedido <span class="lc-bar__n">(${n})</span></span><span class="lc-num">${fmt(totalCarrito())}</span></button>`
            : `<button class="lc-btn lc-btn--lg lc-btn--ghost" type="button" id="btnCuenta" onclick="verCuenta(this)">Ver cuenta</button>`;
        // No se repinta si nada cambió: evita perder el foco o repetir la entrada en cada sondeo.
        if (pintarBarra._h === cuenta+accion) return;
        const foco = $('barraIn').contains(document.activeElement);
        const mismo = !!$('btnPedido') && n > 0;
        if (mismo){
            $('barraIn').querySelector('.lc-bar__cuenta').outerHTML = cuenta;
            $('btnPedido').innerHTML = `<span>Ver pedido <span class="lc-bar__n">(${n})</span></span><span class="lc-num">${fmt(totalCarrito())}</span>`;
        } else {
            $('barraIn').innerHTML = cuenta+accion;
            if (foco) $('barraIn').querySelector('.lc-btn').focus({ preventScroll:true });
        }
        pintarBarra._h = cuenta+accion;
        if (recien && mismo && !menosMov()) $('btnPedido').animate([{ transform:'scale(1)' }, { transform:'scale(1.025)' }, { transform:'scale(1)' }], { duration:260, easing:'cubic-bezier(.23,1,.32,1)' });
    }

    const PROVEEDORES = {google:'Google', facebook:'Facebook', instagram:'Instagram', tiktok:'TikTok'};
    function verCarrito(){
        if (!carrito.length){
            mostrar('pedido', 'Tu pedido', vacio('cubiertos', 'Aún no agregaste nada', 'Elige un plato de la carta y aparecerá aquí.'), `<button class="lc-btn lc-btn--lg lc-btn--block" type="button" data-cerrar>Ver la carta</button>`);
            return;
        }
        let html = `<div>` + carrito.map((l,i)=>`<div class="lc-linea"><span class="lc-linea__q">${l.cantidad}×</span>
            <div><div class="lc-linea__n">${esc(l._nombre)}</div>${[...(l._ops||[]), l.notas].filter(Boolean).map(t=>`<div class="lc-muted">${esc(t)}</div>`).join('')}</div>
            <div class="lc-linea__fin"><span class="lc-price">${fmt(l._precio*l.cantidad)}</span><button class="lc-iconbtn" type="button" aria-label="Quitar ${esc(l._nombre)}" onclick="quitar(${i})">${ico('papelera')}</button></div></div>`).join('') +
            `</div><div class="lc-total"><span>Total del pedido</span><span>${fmt(totalCarrito())}</span></div>`;
        if (!cliente) html += `<div class="lc-social"><p>Identifícate si quieres que el restaurante te reconozca la próxima vez. Es opcional.</p>
            <div class="lc-social__btns">${Object.entries(PROVEEDORES).map(([p,n])=>`<button class="lc-btn lc-btn--ghost" type="button" onclick="entrar('${p}')">${n}</button>`).join('')}</div></div>`;
        mostrar('pedido', 'Tu pedido', html, `<button class="lc-btn lc-btn--lg lc-btn--ghost" type="button" data-cerrar>Seguir pidiendo</button><button class="lc-btn lc-btn--lg lc-grow" type="button" onclick="enviar(this)">Enviar pedido</button>`);
    }
    function quitar(i){ carrito.splice(i,1); guardarCarrito(); pintarBarra(); verCarrito(); $('hojaTitulo').parentElement.parentElement.focus({ preventScroll:true }); }
    function entrar(prov){
        // El token de sesión de mesa viaja en la sesión PHP del servidor (no en la URL final).
        guardarCarrito();
        location.href = '/auth/'+prov+'/redirect?sesion='+encodeURIComponent(sesion);
    }
    function volverDeLogin(){
        if (new URLSearchParams(location.search).get('login') !== 'ok') return;
        history.replaceState(null, '', location.pathname);
        if (cliente) toast('Hola, ' + (cliente.nombre||'').split(' ')[0]);
        if (carrito.length) verCarrito();
    }
    async function enviar(btn){
        await ocupado(btn, async () => {
            try {
                const items = carrito.map(l=>({menu_item_id:l.menu_item_id, cantidad:l.cantidad, notas:l.notas, modificadores:l.modificadores}));
                const d = await api('/pedidos', { method:'POST', headers:{'Idempotency-Key':crypto.randomUUID()}, body: JSON.stringify({items}) });
                carrito = []; guardarCarrito(); pintarTotal(d.cuenta);
                toast('Pedido enviado a la cocina');
                await verCuenta();
            } catch(e){ toast(e.message, 'error'); }
        });
    }

    /* ---------- Cuenta y pago ---------- */
    let _cuenta = null, _propina = 0, _parte = 1;
    async function verCuenta(btn){
        await ocupado(btn?.classList?.contains('lc-btn') ? btn : null, async () => {
            try {
                const d = await api('/cuenta');
                _propina = d.cuenta.propina || 0; _parte = 1;
                pintarTotal(d.cuenta); pintarCuenta(d.cuenta);
            } catch(e){ toast(e.message, 'error'); }
        });
    }
    const pagable = (c) => c.saldo_pendiente > 0 && (c.estado==='abierta' || c.estado==='solicita_pago');
    // Saldo con la propina elegida ahora (la cuenta ya puede traer una de antes).
    const porPagar = () => _cuenta.saldo_pendiente - (_cuenta.propina||0) + _propina;

    function lineasCuenta(c){
        const items = c.pedidos.filter(p=>p.estado!=='cancelado').flatMap(p=>p.items);
        return items.map(it=>`<div class="lc-linea"><span class="lc-linea__q">${it.cantidad}×</span>
            <div><div class="lc-linea__n">${esc(it.nombre)}</div>${LC.estado(it.estado_cocina)}</div>
            <span class="lc-price">${fmt(it.precio_total)}</span></div>`).join('');
    }
    function pintarLineasCuenta(c){
        if (c.total !== _cuenta.total || c.saldo_pendiente !== _cuenta.saldo_pendiente || c.estado !== _cuenta.estado) return pintarCuenta(c);
        const l = $('cuentaLineas'); if (l) l.innerHTML = lineasCuenta(c);
    }
    function pintarCuenta(c){
        _cuenta = c;
        const lineas = lineasCuenta(c);
        if (!lineas){ mostrar('cuenta', 'Cuenta de la mesa', vacio('recibo', 'La cuenta está en cero', 'Lo que pida la mesa aparecerá aquí con su estado en cocina.'), ''); return; }
        let html = `<div id="cuentaLineas">${lineas}</div>
            ${c.propina>0?`<div class="lc-total lc-total--menor"><span>Propina</span><span>${fmt(c.propina)}</span></div>`:''}
            <div class="lc-total"><span>Total</span><span>${fmt(c.total)}</span></div>`;
        if (c.pagado > 0) html += `<div class="lc-total lc-total--menor"><span>Pagado</span><span>−${fmt(c.pagado)}</span></div>
            <div class="lc-total"><span>Falta pagar</span><span>${fmt(c.saldo_pendiente)}</span></div>`;
        if (!pagable(c)) { mostrar('cuenta', 'Cuenta '+c.codigo, html); return; }
        const diez = Math.round(c.subtotal*.1);
        html += `<div class="lc-bloque"><span class="lc-label" id="lblProp">Propina</span><div class="lc-pills lc-pills--fila" role="group" aria-labelledby="lblProp">
                <button type="button" class="lc-pill" data-propina="0">Sin propina</button>
                <button type="button" class="lc-pill" data-propina="${diez}">10 %, ${fmt(diez)}</button></div></div>
            <div class="lc-bloque"><span class="lc-label" id="lblParte">¿Cuánto quieres pagar?</span><div class="lc-pills lc-pills--fila" role="group" aria-labelledby="lblParte">
                <button type="button" class="lc-pill" data-parte="1">Todo</button>
                <button type="button" class="lc-pill" data-parte="2">La mitad</button>
                <button type="button" class="lc-pill" data-parte="3">Un tercio</button></div>
                <div class="lc-mt"><label class="lc-label" for="monto_pago">Otro monto</label><input id="monto_pago" type="number" inputmode="decimal" min="0" class="lc-input lc-num"></div>
                <p class="lc-error" id="pagoErr" role="alert"></p></div>`;
        mostrar('cuenta', 'Cuenta '+c.codigo, html, `<button class="lc-btn lc-btn--lg lc-btn--split lc-grow" type="button" id="btnPagar" onclick="pagar(this)"><span>${estado.restaurante.pago_en_linea ? 'Ir a pagar' : 'Pedir la cuenta'}</span><span class="lc-num" id="montoBtn"></span></button>`);
        aplicarParte();
    }
    function aplicarParte(){
        if (_parte){ const m = Math.round(porPagar()/_parte); $('monto_pago').value = decimales===0 ? m : (m/100).toFixed(decimales); }
        document.querySelectorAll('[data-propina]').forEach(b=>b.setAttribute('aria-pressed', +b.dataset.propina === _propina));
        document.querySelectorAll('[data-parte]').forEach(b=>b.setAttribute('aria-pressed', +b.dataset.parte === _parte));
        const m = montoElegido(); $('montoBtn').textContent = m > 0 ? fmt(m) : ''; $('pagoErr').textContent = '';
    }
    function montoElegido(){ const v = parseFloat($('monto_pago').value); return isNaN(v) ? 0 : Math.round(decimales===0 ? v : v*100); }
    $('hojaCuerpo').addEventListener('click', (e) => {
        const p = e.target.closest('[data-propina]'), t = e.target.closest('[data-parte]');
        if (p) _propina = +p.dataset.propina; else if (t) _parte = +t.dataset.parte; else return;
        aplicarParte();
    });
    $('hojaCuerpo').addEventListener('input', (e) => { if (e.target.id === 'monto_pago'){ _parte = 0; aplicarParte(); } });

    async function pagar(btn){
        const monto = montoElegido();
        if (monto <= 0){ $('pagoErr').textContent = 'Escribe un monto mayor que cero.'; $('monto_pago').focus(); return; }
        if (monto > porPagar()){ $('pagoErr').textContent = `El máximo es ${fmt(porPagar())}.`; $('monto_pago').focus(); return; }
        await ocupado(btn, async () => {
            try {
                // Avisa al garzón y deja la propina sumada a la cuenta; después se cobra la parte elegida.
                await api('/cuenta/solicitar-pago', { method:'POST', body: JSON.stringify({propina:_propina}) });
                if (!estado.restaurante.pago_en_linea){ hoja.cerrar(); toast('El mozo ya fue avisado para cobrarte'); return; }
                const p = await api('/pagos', { method:'POST', body: JSON.stringify({monto}) });
                if (p.checkout_url) location.href = p.checkout_url;
            } catch(e){ $('pagoErr').textContent = e.message; }
        });
    }

    /* ---------- Datos del local ---------- */
    function verLocal(){
        const l = LOCAL, fila = (t, html) => `<div class="lc-meta"><span>${t}</span><span>${html}</span></div>`;
        const enlace = (url, txt) => `<a href="${esc(url)}" target="_blank" rel="noopener">${esc(txt)}</a>`;
        mostrar('local', l.nombre, [
            l.wifi_red && fila('Red wifi', esc(l.wifi_red)),
            l.wifi_clave && fila('Clave wifi', `<span class="lc-between"><b>${esc(l.wifi_clave)}</b><button class="lc-btn lc-btn--ghost lc-btn--sm" type="button" onclick="copiarClave()">Copiar</button></span>`),
            l.horario && fila('Horario', `<span style="white-space:pre-line">${esc(l.horario)}</span>`),
            l.direccion && fila('Dirección', enlace('https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(l.nombre + ', ' + l.direccion), l.direccion)),
            l.whatsapp && fila('WhatsApp', enlace('https://wa.me/' + l.whatsapp.replace(/\D/g, ''), l.whatsapp)),
            l.instagram && fila('Instagram', enlace('https://www.instagram.com/' + l.instagram, '@' + l.instagram)),
            l.web && fila('Página web', enlace(l.web, l.web.replace(/^https?:\/\/|\/$/g, ''))),
        ].filter(Boolean).join(''), '', true);
    }
    async function copiarClave(){
        try { await navigator.clipboard.writeText(LOCAL.wifi_clave); toast('Clave copiada'); }
        catch(e){ toast('No se pudo copiar. Mantén presionada la clave para seleccionarla.', 'error'); }
    }

    /* ---------- Llamar al mozo: timbre o mensaje ---------- */
    function abrirLlamar(){
        mostrar('llamar', 'Llamar al mozo', `<p class="lc-muted" style="font:inherit">Le avisamos al mozo que atiende tu mesa.</p>
            <button class="lc-btn lc-btn--lg lc-btn--block lc-mt" type="button" onclick="llamar('timbre', this)">${ico('campana')} Que venga a la mesa</button>
            <div class="lc-bloque"><label class="lc-label" for="lc_msg">O envíale un mensaje</label>
            <textarea id="lc_msg" class="lc-input" rows="3" maxlength="255" placeholder="¿Nos traes más pan, por favor?"></textarea>
            <p class="lc-error" id="msgErr" role="alert"></p>
            <button class="lc-btn lc-btn--lg lc-btn--ghost lc-btn--block lc-mt" type="button" onclick="llamar('mensaje', this)">Enviar mensaje</button></div>`);
    }
    async function llamar(tipo, btn){
        const body = { tipo };
        if (tipo === 'mensaje'){
            body.mensaje = $('lc_msg').value.trim();
            if (!body.mensaje){ $('msgErr').textContent = 'Escribe el mensaje antes de enviarlo.'; $('lc_msg').focus(); return; }
        }
        await ocupado(btn, async () => {
            try {
                await api('/llamadas', { method:'POST', body: JSON.stringify(body) });
                hoja.cerrar();
                toast(tipo === 'timbre' ? 'El mozo ya fue avisado' : 'Mensaje enviado al mozo');
            } catch(e){ toast(e.message, 'error'); }
        });
    }

    // Echo y Pusher se cargan en diferido: arranca cuando el documento está listo.
    document.addEventListener('DOMContentLoaded', iniciar);
    </script>
</body>
</html>
