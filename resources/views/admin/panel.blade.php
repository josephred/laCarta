<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>lacarta · Panel</title>
    @include('partials.theme')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pusher/8.3.0/pusher.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/laravel-echo@1.16.0/dist/echo.iife.js" defer></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js" defer></script>
</head>
<body>
<div id="app"></div>

<!-- Cajón único del panel -->
<div class="lc-modal lc-modal--lado" id="modalGen">
    <div class="lc-sheet" role="dialog" aria-modal="true" aria-labelledby="mgTitulo" tabindex="-1">
        <div class="lc-sheet__head">
            <h2 id="mgTitulo"></h2>
            <button class="lc-iconbtn" type="button" aria-label="Cerrar" data-cerrar><svg class="lc-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        </div>
        <div class="lc-sheet__body" id="mgCuerpo"></div>
        <div class="lc-sheet__foot" id="mgPie"></div>
    </div>
</div>

<script>
const API='/api/v1/admin';
const PUSHER_KEY = @json(config('broadcasting.connections.pusher.key'));
const PUSHER_CLUSTER = @json(config('broadcasting.connections.pusher.options.cluster') ?? 'mt1');
const PAISES = @json(collect(config('paises'))->map(fn ($p) => ['nombre' => $p['nombre'], 'moneda' => $p['moneda']]));
const { esc, ico, iniciales, toast, ocupado, vacio, dialogo } = LC;
const $ = (id) => document.getElementById(id);
let jwt=localStorage.getItem('lc_jwt')||null, perfil=null, moneda='CLP', decimales=0, cursor=0, timer=null, tab='tablero', maxLlamadaId=0, echo=null;

function fmt(n){ return LC.moneda(n, moneda, decimales); }
const opcionesPais=(actual)=>Object.entries(PAISES).map(([k,p])=>`<option value="${k}" ${k===actual?'selected':''}>${p.nombre} (${p.moneda})</option>`).join('');
function plural(n, uno, varios){ return `${n} ${n===1?uno:varios}`; }
function rolNombre(r){ return r==='staff' ? 'Garzón' : (r==='admin_restaurante' ? 'Administrador' : (r||'')); }
const fallo = (e) => toast(e.message, 'error');

/* Repinta solo si algo cambió y devuelve el foco al mismo control (los sondeos no interrumpen el teclado). */
function pintar(el, html){
    if(el._h===html) return;
    const k = el.contains(document.activeElement) ? document.activeElement.dataset.k : null;
    el.innerHTML=html; el._h=html;
    if(k) el.querySelector(`[data-k="${k}"]`)?.focus({preventScroll:true});
}

async function api(path,opts={}){
    // Con FormData el navegador pone el Content-Type con su separador.
    opts.headers=Object.assign({'Accept':'application/json'},opts.body instanceof FormData?{}:{'Content-Type':'application/json'},opts.headers||{});
    if(jwt)opts.headers['Authorization']='Bearer '+jwt;
    let r;
    try{ r=await fetch(API+path,opts); }catch(e){ throw new Error('Sin conexión con el servidor. Inténtalo de nuevo.'); }
    if(r.status===401 && jwt){logout();throw new Error('Tu sesión expiró. Vuelve a entrar.');}
    if(!r.ok){const e=await r.json().catch(()=>({}));throw new Error(e.message||('Error '+r.status));}
    return r.json();
}
function logout(){
    if(echo){ try{ echo.disconnect(); }catch(e){} echo=null; }
    jwt=null;localStorage.removeItem('lc_jwt');clearInterval(timer);cerrarModal();vistaLogin();
}

/* ---------- Acceso ---------- */
function vistaLogin(){
    $('app').innerHTML=`
    <main class="lc-auth"><form class="lc-auth__in" onsubmit="login(event)">
        <h1 class="lc-auth__logo">lacarta</h1>
        <p class="lc-auth__sub">Entra al panel de tu restaurante.</p>
        <div class="lc-field"><label class="lc-label" for="email">Email</label><input id="email" type="email" class="lc-input" autocomplete="username" required></div>
        <div class="lc-field"><label class="lc-label" for="pass">Contraseña</label><input id="pass" type="password" class="lc-input" autocomplete="current-password" required></div>
        <p id="err" class="lc-error" role="alert"></p>
        <button class="lc-btn lc-btn--lg lc-btn--block" type="submit" id="btnEntrar">Entrar</button>
        <p class="lc-auth__alt">¿Tu restaurante aún no está en lacarta? <button type="button" class="lc-linkbtn" onclick="vistaRegistro()">Crear cuenta</button></p>
    </form></main>`;
}
function vistaRegistro(){
    $('app').innerHTML=`
    <main class="lc-auth"><form class="lc-auth__in" onsubmit="registro(event)">
        <h1 class="lc-auth__logo">Crea tu cuenta</h1>
        <p class="lc-auth__sub">Registra tu restaurante y empieza a recibir pedidos por QR.</p>
        <div class="lc-field"><label class="lc-label" for="r_resto">Nombre del restaurante</label><input id="r_resto" class="lc-input" autocomplete="organization" required></div>
        <div class="lc-field"><label class="lc-label" for="r_pais">País</label>
          <select id="r_pais" class="lc-select">
            ${opcionesPais('CL')}
          </select></div>
        <div class="lc-field"><label class="lc-label" for="r_mesas">Número de mesas</label><input id="r_mesas" type="number" inputmode="numeric" class="lc-input" value="4" min="1" max="100" required></div>
        <div class="lc-field"><label class="lc-label" for="r_nombre">Tu nombre</label><input id="r_nombre" class="lc-input" autocomplete="name" required></div>
        <div class="lc-field"><label class="lc-label" for="r_email">Email</label><input id="r_email" type="email" class="lc-input" autocomplete="username" required></div>
        <div class="lc-field"><label class="lc-label" for="r_pass">Contraseña (mínimo 8 caracteres)</label><input id="r_pass" type="password" class="lc-input" autocomplete="new-password" minlength="8" required></div>
        <div class="lc-field"><label class="lc-label" for="r_pass2">Repite la contraseña</label><input id="r_pass2" type="password" class="lc-input" autocomplete="new-password" required></div>
        <p id="rerr" class="lc-error" role="alert"></p>
        <button class="lc-btn lc-btn--lg lc-btn--block" type="submit" id="btnCrear">Crear cuenta y entrar</button>
        <p class="lc-auth__alt">¿Ya tienes cuenta? <button type="button" class="lc-linkbtn" onclick="vistaLogin()">Inicia sesión</button></p>
    </form></main>`;
    scrollTo(0,0);
}
function entrarCon(d){ jwt=d.access_token;localStorage.setItem('lc_jwt',jwt);perfil=d.usuario;aplicarPerfil();vistaApp(); }
async function registro(ev){
    ev.preventDefault(); $('rerr').textContent='';
    await ocupado($('btnCrear'), async()=>{
        try{
            entrarCon(await api('/registro',{method:'POST',body:JSON.stringify({
                restaurante:$('r_resto').value, pais:$('r_pais').value, num_mesas:+$('r_mesas').value,
                nombre:$('r_nombre').value, email:$('r_email').value,
                password:$('r_pass').value, password_confirmation:$('r_pass2').value,
            })}));
        }catch(e){ if($('rerr')) $('rerr').textContent=e.message; else fallo(e); }
    });
}
async function login(ev){
    ev.preventDefault(); $('err').textContent='';
    await ocupado($('btnEntrar'), async()=>{
        try{ entrarCon(await api('/login',{method:'POST',body:JSON.stringify({email:$('email').value,password:$('pass').value})})); }
        catch(e){ if($('err')) $('err').textContent=e.message; else fallo(e); }
    });
}
function aplicarPerfil(){if(perfil?.restaurante){moneda=perfil.restaurante.moneda;decimales=perfil.restaurante.decimales;}}

/* ---------- Estructura ---------- */
// Menú según rol: el garzón (staff) ve su módulo; el admin ve todo.
function tabsParaRol(){
    if(perfil?.rol==='staff') return { mismesas:'Mis mesas', cocina:'Cocina', tablero:'Tablero' };
    return { tablero:'Tablero', mismesas:'Mis mesas', cocina:'Cocina', carta:'Carta', mesas:'Mesas', garzones:'Garzones', administracion:'Sectores', reportes:'Reportes', ...(perfil?.dueno?{negocio:'Negocio'}:{}) };
}
const VISTAS={tablero:vTablero, mismesas:vMisMesas, cocina:vCocina, carta:vCarta, mesas:vMesas, garzones:vGarzones, administracion:vAdministracion, reportes:vReportes, negocio:vNegocio};
function navMarca(){
    const r=perfil?.restaurante;
    return (r?.logo?`<img class="lc-logo" src="${esc(r.logo)}" alt="" onerror="this.remove()">`:'')+(perfil?.locales?.length>1
        ? `<select class="lc-select lc-nav__local" aria-label="Local" onchange="entrarLocal(+this.value)">${perfil.locales.map(l=>`<option value="${l.id}" ${l.id===r?.id?'selected':''}>${esc(l.nombre)}</option>`).join('')}</select>`
        : `<span class="lc-brand">${esc(r?.nombre||'lacarta')}</span>`);
}
function vistaApp(){
    const tabs=tabsParaRol();
    $('app').innerHTML=`
      <header class="lc-nav">
        <div class="lc-nav__brand" id="navMarca">${navMarca()}</div>
        <nav class="lc-nav__links" aria-label="Panel">
          ${Object.entries(tabs).map(([k,v])=>`<button type="button" class="lc-nav__link" data-tab="${k}" onclick="ir('${k}')">${v}</button>`).join('')}
        </nav>
        <button type="button" class="lc-profile" onclick="verPerfil()" aria-label="Mi perfil, ${esc(perfil?.nombre||'')}">
          <span class="lc-profile__name">${esc(perfil?.nombre||'')}</span><span class="lc-avatar" aria-hidden="true">${iniciales(perfil?.nombre)}</span>
        </button>
      </header>
      <main class="lc-container" id="vista"></main>`;

    // Tiempo real con Laravel Echo; sin él, cada vista sondea.
    if (PUSHER_KEY && perfil?.restaurante?.id && !echo) {
        try {
            window.Pusher = Pusher;
            echo = new Echo({ broadcaster:'pusher', key:PUSHER_KEY, cluster:PUSHER_CLUSTER, forceTLS:true });
            echo.channel('tenant.' + perfil.restaurante.id).listen('.DomainEvent', async () => {
                if (tab === 'tablero') await refrescarMesas();
                else if (tab === 'cocina') await refrescarCocina();
                else if (tab === 'mismesas') { await refrescarLlamadas(false); await refrescarMisMesas(); }
            });
        } catch(err) { console.error('Echo no disponible, se usa sondeo:', err); echo=null; }
    }
    ir(Object.keys(tabs)[0]);   // entrada según rol (admin → tablero, staff → mis mesas)
}

function esqueleto(t){
    const cab=`<div class="lc-head"><div class="lc-sk" style="width:160px;height:26px"></div></div>`;
    if(['tablero','mismesas','garzones','cocina'].includes(t))
        return cab+`<div class="lc-grid" aria-hidden="true">${'<div class="lc-sk" style="height:136px;border-radius:14px"></div>'.repeat(8)}</div>`;
    return cab+`<div class="lc-stack" aria-hidden="true">${'<div class="lc-sk" style="height:64px;border-radius:14px"></div>'.repeat(6)}</div>`;
}
let turno=0;
async function ir(t){
    if(!VISTAS[t]) t='tablero';
    tab=t; clearInterval(timer); const n=++turno;
    $('vista')._h=null;                // la vista anterior ya no cuenta como pintada
    document.querySelectorAll('.lc-nav__link').forEach(a=>{
        const on=a.dataset.tab===t; a.classList.toggle('is-active',on);
        if(!on) return a.removeAttribute('aria-current');
        a.setAttribute('aria-current','page');
        const nav=a.parentElement; nav.scrollTo({left:a.offsetLeft-nav.offsetLeft-nav.clientWidth/2+a.offsetWidth/2});
    });
    scrollTo(0,0);
    // El esqueleto solo aparece si la vista tarda: en local los cambios de pestaña son inmediatos.
    const espera=setTimeout(()=>{ if(n===turno&&$('vista')){ $('vista').innerHTML=esqueleto(t); $('vista').setAttribute('aria-busy','true'); } }, 120);
    try{ await VISTAS[t](); }
    catch(e){
        if(n===turno && jwt && $('vista')) $('vista').innerHTML=vacio('alerta','No se pudo cargar esta vista',e.message,`<button type="button" class="lc-btn" onclick="ir('${t}')">Reintentar</button>`);
    }finally{ clearTimeout(espera); if(n===turno) $('vista')?.removeAttribute('aria-busy'); }
}
function cabecera(titulo, sub='', acciones=''){
    return `<div class="lc-head"><div><h1 class="lc-title">${titulo}</h1>${sub?`<p class="lc-muted">${sub}</p>`:''}</div>${acciones}</div>`;
}

/* ---------- Mi perfil ---------- */
function verPerfil(){
    const p=perfil||{}, fila=(a,b)=>`<div class="lc-meta"><span>${a}</span><span>${esc(b)}</span></div>`;
    modal('Mi perfil', `
      <div class="lc-perfil__head"><span class="lc-avatar lc-avatar--lg" aria-hidden="true">${iniciales(p.nombre)}</span>
        <div><p class="lc-subtitle">${esc(p.nombre||'')}</p><p class="lc-muted">${esc(rolNombre(p.rol))}</p></div></div>
      ${fila('Email',p.email||'Sin email')}${fila('Restaurante',p.restaurante?.nombre||'Sin restaurante')}
      ${fila('Permisos',p.rol==='staff'?'Sala y cocina: Mis mesas, Cocina y Tablero':'Acceso total al panel')}
      ${fila('Moneda',p.restaurante?.moneda||moneda)}`,
      `<button type="button" class="lc-btn lc-btn--danger" onclick="logout()">Cerrar sesión</button>`);
}

/* ---------- Tablero ---------- */
let cacheMesas=[], filtroBuscar='', filtroEstado='todas';
const FILTROS_MESA={todas:'Todas', libre:'Libres', ocupada:'Ocupadas', con_cuenta:'Con cuenta'};

async function vTablero(){
    const n=turno;
    await refrescarMesas(true);
    if(n!==turno) return;
    $('vista').innerHTML=cabecera('Tablero')+`
      <div class="lc-tools">
        <div class="lc-inputicon">${ico('buscar')}<input type="search" id="filtro_buscar" class="lc-input" placeholder="Buscar mesa" aria-label="Buscar mesa" oninput="filtroBuscar=this.value;pintarMesas()" value="${esc(filtroBuscar)}"></div>
        <div class="lc-pills" role="group" aria-label="Filtrar por estado">${Object.entries(FILTROS_MESA).map(([k,v])=>`<button type="button" class="lc-pill" data-estado="${k}" aria-pressed="${k===filtroEstado}" onclick="filtrarEstado('${k}')">${v}</button>`).join('')}</div>
      </div>
      <div id="mesas"></div>`;
    pintarMesas();
    if (!echo) timer=setInterval(async()=>{
        try{const d=await api('/eventos?since='+cursor);if(d.eventos.length){cursor=d.cursor;await refrescarMesas();}}catch(e){}
    },3000);
}
async function refrescarMesas(primera=false){
    let d;
    try{ d=await api('/mesas'); }catch(e){ if(primera) throw e; return; }
    cacheMesas=d.mesas;
    // Aviso sonoro para llamadas nuevas
    const maxId=Math.max(0,...d.mesas.flatMap(m=>m.llamadas||[]).map(l=>l.id));
    if(maxId>maxLlamadaId){
        if(maxLlamadaId>0) new Audio('https://assets.mixkit.co/active_storage/sfx/2869/2869-84.wav').play().catch(()=>{});
        maxLlamadaId=maxId;
    }
    pintarMesas();
}
function filtrarEstado(k){
    filtroEstado=k;
    document.querySelectorAll('[data-estado]').forEach(b=>b.setAttribute('aria-pressed',b.dataset.estado===k));
    pintarMesas();
}
function limpiarFiltros(){ filtroBuscar=''; $('filtro_buscar').value=''; filtrarEstado('todas'); }
function tarjetaMesa(m, llamadas){
    const pie = llamadas ? `<span class="lc-mesa__llama">${ico('campana','lc-icon--sm')} Llama al mozo${llamadas>1?` (${llamadas})`:''}</span>`
        : m.cuenta?.estado==='solicita_pago' ? LC.estado('solicita_pago') : '';
    return `<button type="button" class="lc-mesa ${esc(m.estado)}${llamadas?' tiene-llamadas':''}" data-k="mesa${m.id}" onclick="verCuenta(${m.id})">
        <span class="lc-mesa__name">${esc(m.nombre)}</span>
        ${m.garzon?`<span class="lc-mesa__garzon">${esc(m.garzon.nombre)}</span>`:''}
        ${m.cuenta?`<span class="lc-mesa__total">${fmt(m.cuenta.total)}</span>`:`<span class="lc-muted" style="margin-top:auto">${LC.ESTADOS[m.estado]||esc(m.estado)}</span>`}
        ${pie}</button>`;
}
function pintarMesas(){
    const cont=$('mesas'); if(!cont) return;
    if(!cacheMesas.length) return pintar(cont, vacio('mesa','Aún no hay mesas','Crea la primera en la pestaña Mesas para empezar a recibir pedidos.', perfil?.rol==='staff'?'':`<button type="button" class="lc-btn" onclick="ir('mesas')">Ir a Mesas</button>`));
    const q=filtroBuscar.toLowerCase().trim();
    const filtradas=cacheMesas.filter(m=>(!q||m.nombre.toLowerCase().includes(q)) &&
        (filtroEstado==='todas' || (filtroEstado==='con_cuenta' ? m.cuenta!==null : m.estado===filtroEstado)));
    if(!filtradas.length) return pintar(cont, vacio('buscar','Ninguna mesa coincide','Cambia la búsqueda o el filtro.',`<button type="button" class="lc-btn lc-btn--ghost" onclick="limpiarFiltros()">Ver todas</button>`));
    const grupos={};
    filtradas.forEach(m=>(grupos[m.sector||'Salón Principal']??=[]).push(m));
    pintar(cont, Object.entries(grupos).map(([sec,ms])=>`<section class="lc-sector"><h2 class="lc-sector__h">${esc(sec)}</h2>
        <div class="lc-grid">${ms.map(m=>tarjetaMesa(m,m.llamadas?.length||0)).join('')}</div></section>`).join(''));
}

const ESTADOS_PEDIDO=['recibido','en_preparacion','listo','servido','cancelado'];
function accionesCocina(it,mesaId){
    const b=(e,t,c)=>`<button type="button" class="lc-btn lc-btn--sm ${c}" data-k="it${it.id}${e}" onclick="kds(${it.id},'${e}',${mesaId})">${t}</button>`;
    if(it.estado_cocina==='pendiente') return b('preparando','Preparar','lc-btn--quiet')+b('listo','Listo','lc-btn--ghost');
    if(it.estado_cocina==='preparando') return b('listo','Listo','lc-btn--ghost');
    return b('preparando','Volver a preparar','lc-btn--quiet');
}
async function verCuenta(mesaId){
    let d;
    try{ d=await api('/mesas/'+mesaId+'/cuenta'); }catch(e){ return fallo(e); }
    const nombre=d.mesa_nombre||'Mesa', hay=d.llamadas?.length>0;
    if(!d.cuenta && !hay){
        if(cajon.abierta()) cerrarModal(); else toast(nombre+' no tiene cuenta abierta');
        return;
    }
    const llamadas = hay ? `<div class="lc-stack" style="margin-bottom:24px">${d.llamadas.map(ll=>`
        <div class="lc-llamada">${ico(ll.tipo==='timbre'?'campana':'mensaje')}
          <div class="lc-grow"><b>${ll.tipo==='timbre'?'Llama al mozo':'Mensaje de la mesa'}</b>${ll.mensaje?`<p class="lc-llamada__msg">${esc(ll.mensaje)}</p>`:''}</div>
          <button type="button" class="lc-btn lc-btn--sm lc-btn--ghost" onclick="ocupado(this,()=>atenderLlamada(${ll.id},${mesaId}))">Atendida</button></div>`).join('')}</div>` : '';
    if(!d.cuenta){ modal(esc(nombre), llamadas+'<p class="lc-muted">Esta mesa no tiene cuenta abierta.</p>'); return; }

    const c=d.cuenta;
    const pedidos=c.pedidos.map(p=>`
      <section class="lc-pedido">
        <div class="lc-pedido__head"><h3 class="lc-subtitle">Pedido ${p.id}</h3>
          <select class="lc-select" data-k="ped${p.id}" aria-label="Estado del pedido ${p.id}" onchange="estadoPedido(${p.id},this.value,${mesaId})">
            ${ESTADOS_PEDIDO.map(s=>`<option value="${s}" ${s===p.estado?'selected':''}>${LC.ESTADOS[s]}</option>`).join('')}
          </select></div>
        ${p.items.map(it=>`<div class="lc-pedido__line">
          <div>${it.cantidad}× ${esc(it.nombre)}${it.notas?`<div class="lc-muted">${esc(it.notas)}</div>`:''}</div><span class="lc-price is-num" style="text-align:right">${fmt(it.precio_total)}</span>
          ${LC.estado(it.estado_cocina)}<div class="lc-pedido__acc">${p.estado==='cancelado'?'':accionesCocina(it,mesaId)}</div></div>`).join('')}
      </section>`).join('') || vacio('recibo','Cuenta sin pedidos','Lo que pida la mesa aparecerá aquí.');
    const menor=(t,v)=>`<div class="lc-total lc-total--menor"><span>${t}</span><span>${fmt(v)}</span></div>`;
    modal(`${esc(nombre)} · ${esc(c.codigo)}`, llamadas+pedidos+`
      <div class="lc-bloque">${menor('Subtotal',c.subtotal)}${menor((perfil?.restaurante?.impuesto||'IVA')+' incluido',c.impuestos)}${c.propina?menor('Propina',c.propina):''}
        <div class="lc-total"><span>Total</span><span>${fmt(c.total)}</span></div>
        ${c.pagado>0?menor('Pagado',c.pagado)+`<div class="lc-total"><span>Falta pagar</span><span>${fmt(c.saldo_pendiente)}</span></div>`:''}</div>`,
      `<button type="button" class="lc-btn lc-btn--danger" data-k="cerrar" data-mesa="${esc(nombre)}" onclick="cerrar(${c.id},${c.saldo_pendiente},this)">Cerrar cuenta</button>
       <button type="button" class="lc-btn lc-grow" onclick="ocupado(this,()=>cobrar(${c.id}))">Cobrar en efectivo</button>`);
}
const refrescarSala=()=> tab==='mismesas' ? refrescarMisMesas() : refrescarMesas();
async function atenderLlamada(id,mesaId){
    try{ await api('/llamadas/'+id+'/atender',{method:'POST'}); await refrescarSala(); if(tab==='mismesas') await refrescarLlamadas(true); await verCuenta(mesaId); }catch(e){ fallo(e); }
}
async function estadoPedido(id,estado,mesaId){ try{ await api('/pedidos/'+id,{method:'PATCH',body:JSON.stringify({estado})}); }catch(e){ fallo(e); } verCuenta(mesaId); }
async function kds(id,estado,mesaId){ try{ await api('/items-pedido/'+id,{method:'PATCH',body:JSON.stringify({estado_cocina:estado})}); }catch(e){ fallo(e); } verCuenta(mesaId); }
async function cobrar(id){ try{ await api('/cuentas/'+id+'/cobrar-efectivo',{method:'POST'}); cerrarModal(); toast('Cuenta cobrada'); refrescarSala(); }catch(e){ fallo(e); } }
async function cerrar(id,saldo,btn){
    const texto=saldo>0 ? `Faltan ${fmt(saldo)} por pagar. La mesa quedará libre y ese cobro no se registrará.` : 'La mesa quedará libre.';
    if(!await dialogo({titulo:`¿Cerrar la cuenta de ${btn.dataset.mesa}?`, texto, accion:'Cerrar cuenta', peligro:true})) return;
    await ocupado(btn, async()=>{ try{ await api('/cuentas/'+id+'/cerrar',{method:'POST'}); cerrarModal(); toast('Cuenta cerrada'); refrescarSala(); }catch(e){ fallo(e); } });
}

/* ---------- Carta ---------- */
let cartaCats=[], cartaItems=[];
// Secciones típicas de restaurante para el alta rápida (un clic las crea).
const SECCIONES_SUGERIDAS = ['Entradas','Carnes','Pastas','Acompañamientos','Postres','Bebidas','Cócteles'];

async function vCarta(){
    const [cats,items]=await Promise.all([api('/categorias'),api('/menu-items')]);
    cartaCats=cats.categorias; cartaItems=items.items;
    if(tab==='carta') renderCarta();
}
function filasItems(items){
    return `<div class="lc-list">${items.map(i=>`<button type="button" class="lc-list__row" data-k="plato${i.id}" onclick="editorItem(${i.id})">
        <span class="lc-foto">${i.imagenes?.length?`<img src="${esc(i.imagenes[0].url)}" alt="" loading="lazy">`:ico('imagen')}</span>
        <span><b>${esc(i.nombre)}</b>${i.descripcion?`<span class="lc-muted">${esc(i.descripcion)}</span>`:''}</span>
        <span class="lc-list__fin"><span class="lc-price">${fmt(i.precio)}</span>${i.disponible?'':`<br>${LC.estado('agotado')}`}</span></button>`).join('')}</div>`;
}
function renderCarta(){
    const existentes=new Set(cartaCats.map(c=>c.nombre.toLowerCase().trim()));
    const faltantes=SECCIONES_SUGERIDAS.filter(s=>!existentes.has(s.toLowerCase()));
    const porCat=new Map(cartaCats.map(c=>[c.id,[]])), huerfanos=[];
    cartaItems.forEach(it=>(porCat.get(it.categoria_id)||huerfanos).push(it));
    const b=(k,icono,txt,js,off)=>`<button type="button" class="lc-iconbtn" data-k="${k}" aria-label="${txt}" title="${txt}" onclick="${js}" ${off?'disabled':''}>${ico(icono)}</button>`;

    pintar($('vista'), cabecera('Carta', `${plural(cartaItems.length,'plato','platos')} en ${plural(cartaCats.length,'sección','secciones')}`,
        `<div class="lc-head__acc"><button type="button" class="lc-btn lc-btn--ghost" onclick="editorCategoria(null)">Nueva sección</button>${cartaCats.length?`<button type="button" class="lc-btn" onclick="editorItem(null)">Nuevo plato</button>`:''}</div>`)
      + (cartaCats.length ? '' : vacio('cubiertos','Tu carta está vacía','Crea la primera sección y después agrega sus platos.'))
      + cartaCats.map((c,i)=>{
        const items=porCat.get(c.id), n=esc(c.nombre);
        return `<section class="lc-secgroup"><div class="lc-secgroup__h"><h2 class="lc-subtitle">${n}</h2>
            <span class="lc-muted">${c.activa?plural(items.length,'plato','platos'):'Oculta en la carta'}</span>
            <div class="lc-secgroup__acc">${b('sube'+c.id,'subir','Subir '+n,`moverCategoria(${i},-1)`,i===0)}${b('baja'+c.id,'bajar','Bajar '+n,`moverCategoria(${i},1)`,i===cartaCats.length-1)}${b('edita'+c.id,'lapiz','Editar la sección '+n,`editorCategoria(${c.id})`)}${b('suma'+c.id,'mas','Agregar un plato a '+n,`editorItemEnCat(${c.id})`)}</div></div>
          ${items.length?filasItems(items):`<div class="lc-list"><p class="lc-list__vacia">Aún sin platos. <button type="button" class="lc-linkbtn" onclick="editorItemEnCat(${c.id})">Agregar el primero</button></p></div>`}</section>`;
      }).join('')
      + (huerfanos.length?`<section class="lc-secgroup"><div class="lc-secgroup__h"><h2 class="lc-subtitle">Sin sección</h2></div>${filasItems(huerfanos)}</section>`:'')
      + (faltantes.length?`<section class="lc-secgroup"><h2 class="lc-label" style="margin-bottom:12px">Agregar una sección habitual</h2><div class="lc-pills" style="flex-wrap:wrap">${faltantes.map(s=>`<button type="button" class="lc-pill" onclick="ocupado(this,()=>crearCategoriaRapida('${s}'))">${ico('mas','lc-icon--sm')} ${esc(s)}</button>`).join('')}</div></section>`:''));
}

/* Editor de sección (categoría) */
function editorCategoria(id){
    const c=id?cartaCats.find(x=>x.id===id):null;
    const k=window._cat=c?{...c}:{nuevo:true,nombre:'',activa:true,items_count:0};
    modal(k.nuevo?'Nueva sección':'Editar sección', `
      <div class="lc-field"><label class="lc-label" for="cat_nom">Nombre de la sección</label>
        <input id="cat_nom" class="lc-input" value="${esc(k.nombre||'')}" list="secciones_sugeridas" autocomplete="off">
        <datalist id="secciones_sugeridas">${SECCIONES_SUGERIDAS.map(s=>`<option value="${esc(s)}">`).join('')}</datalist></div>
      <label class="lc-check lc-mt"><input type="checkbox" id="cat_act" ${k.activa?'checked':''}> Visible en la carta del cliente</label>
      ${(!k.nuevo && k.items_count>0)?`<p class="lc-muted lc-mt">Tiene ${plural(k.items_count,'plato','platos')}. Para eliminarla, primero muévelos a otra sección o bórralos.</p>`:''}
      <p id="cat_err" class="lc-error" role="alert"></p>`,
      `${k.nuevo?'':`<button type="button" class="lc-btn lc-btn--danger" onclick="eliminarCategoria(${k.id})" ${k.items_count>0?'disabled':''}>Eliminar</button>`}
      <button type="button" class="lc-btn lc-grow" onclick="ocupado(this,guardarCategoria)">Guardar</button>`);
}
async function guardarCategoria(){
    const k=window._cat, err=$('cat_err'); err.textContent='';
    const payload={ nombre:$('cat_nom').value.trim(), activa:$('cat_act').checked };
    if(!payload.nombre){ err.textContent='Escribe un nombre para la sección.'; $('cat_nom').focus(); return; }
    try{
        if(k.nuevo) await api('/categorias',{method:'POST',body:JSON.stringify(payload)});
        else await api('/categorias/'+k.id,{method:'PUT',body:JSON.stringify(payload)});
        cerrarModal(); toast('Sección guardada'); await vCarta();
    }catch(e){ err.textContent=e.message; }
}
async function crearCategoriaRapida(nombre){
    try{ await api('/categorias',{method:'POST',body:JSON.stringify({nombre})}); toast(`Sección ${nombre} creada`); await vCarta(); }catch(e){ fallo(e); }
}
async function eliminarCategoria(id){
    const c=cartaCats.find(x=>x.id===id); if(!c) return;
    if(!await dialogo({titulo:`¿Eliminar la sección ${c.nombre}?`, texto:'Dejará de aparecer en la carta. No se puede deshacer.', accion:'Eliminar', peligro:true})) return;
    try{ await api('/categorias/'+id,{method:'DELETE'}); cerrarModal(); toast('Sección eliminada'); await vCarta(); }catch(e){ fallo(e); }
}
async function moverCategoria(i,dir){
    const j=i+dir; if(j<0||j>=cartaCats.length) return;
    const orden=cartaCats.map(c=>c.id);
    [orden[i],orden[j]]=[orden[j],orden[i]];
    try{ const d=await api('/categorias/reordenar',{method:'POST',body:JSON.stringify({orden})}); cartaCats=d.categorias; if(tab==='carta') renderCarta(); }catch(e){ fallo(e); }
}

/* Editor de plato (crear/editar + imágenes). id null = nuevo. */
const platoNuevo=(cat)=>({ nuevo:true, imagenes:[], disponible:true, categoria_id:cat, nombre:'', precio:'', descripcion:'', descripcion_detallada:'' });
function editorItemEnCat(catId){ window._edit=platoNuevo(catId); renderEditor(); }
function editorItem(id){
    const base=id?cartaItems.find(i=>i.id===id):null;
    window._edit=base?JSON.parse(JSON.stringify(base)):platoNuevo(cartaCats[0]?.id);
    renderEditor();
}
const etiquetasDiet=()=>perfil.restaurante?.config?.dietary_tags||[];
// Las del restaurante más las que el plato ya traía sin estar configuradas (p. ej. gluten): guardar no las borra.
function etiquetasDelPlato(it){
    const conf=etiquetasDiet(), ids=conf.map(t=>t.id);
    it._propias??=(it.alergenos||[]).filter(a=>!ids.includes(a));
    return [...conf, ...it._propias.map(a=>({id:a, icon:'', label:a.charAt(0).toUpperCase()+a.slice(1)}))];
}
function capturarCampos(){
    const it=window._edit;
    it.categoria_id=+$('ed_cat').value;
    it.nombre=$('ed_nom').value;
    it.precio=+$('ed_pre').value;
    it.descripcion=$('ed_desc').value;
    it.descripcion_detallada=$('ed_det').value;
    it.disponible=$('ed_disp').checked;
    it.alergenos=[...document.querySelectorAll('[name=ed_tag]:checked')].map(c=>c.value);

    // Un campo en inglés vacío se quita (la carta vuelve al español); el resto de traducciones se conserva.
    const tr={...(it.traducciones||{})}, en={...(tr.en||{})};
    for(const [campo,id] of [['nombre','ed_tr_en_nom'],['descripcion','ed_tr_en_desc']]){
        const v=$(id).value.trim(); if(v) en[campo]=v; else delete en[campo];
    }
    if(Object.keys(en).length) tr.en=en; else delete tr.en;
    it.traducciones=Object.keys(tr).length?tr:null;
}
function renderEditor(){
    const it=window._edit;
    const campo=(id,et,val,extra='')=>`<div class="lc-field"><label class="lc-label" for="${id}">${et}</label><input id="${id}" class="lc-input" value="${esc(val??'')}" ${extra}></div>`;
    modal(it.nuevo?'Nuevo plato':esc(it.nombre), `
      ${campo('ed_nom','Nombre',it.nombre)}
      ${campo('ed_pre',decimales===0?'Precio':'Precio en centavos',it.precio,'type="number" inputmode="numeric" min="0"')}
      <div class="lc-field"><label class="lc-label" for="ed_cat">Sección</label>
        <select id="ed_cat" class="lc-select">${cartaCats.map(c=>`<option value="${c.id}" ${c.id===it.categoria_id?'selected':''}>${esc(c.nombre)}</option>`).join('')}</select></div>
      ${campo('ed_desc','Descripción breve',it.descripcion,'placeholder="Con papas fritas y huevo"')}
      <div class="lc-field"><label class="lc-label" for="ed_det">Descripción al abrir el plato</label><textarea id="ed_det" class="lc-input" rows="4" placeholder="Ingredientes, origen, maridaje">${esc(it.descripcion_detallada||'')}</textarea></div>
      <label class="lc-check lc-mt"><input type="checkbox" id="ed_disp" ${it.disponible?'checked':''}> Disponible para pedir</label>
      <div class="lc-bloque" role="group" aria-labelledby="ed_l_tags"><h3 class="lc-label" id="ed_l_tags">Etiquetas dietéticas y alérgenos</h3>
        ${etiquetasDelPlato(it).map(t=>`<label class="lc-check"><input type="checkbox" name="ed_tag" value="${esc(t.id)}" ${(it.alergenos||[]).includes(t.id)?'checked':''}> <span>${esc(t.icon)} ${esc(t.label)}</span></label>`).join('')||'<p class="lc-muted">Créalas en la pestaña Sectores.</p>'}</div>
      <div class="lc-bloque">${campo('ed_tr_en_nom','Nombre en inglés',it.traducciones?.en?.nombre)}${campo('ed_tr_en_desc','Descripción en inglés',it.traducciones?.en?.descripcion)}</div>
      ${it.nuevo?'<p class="lc-muted lc-bloque">Guarda el plato para poder agregarle fotos.</p>':renderImagenes(it)}
      <p id="ed_err" class="lc-error" role="alert"></p>`,
      `<button type="button" class="lc-btn lc-btn--ghost" data-cerrar>Cancelar</button><button type="button" class="lc-btn lc-grow" data-k="guardar" onclick="ocupado(this,guardarItem)">Guardar plato</button>`);
}
function renderImagenes(it){
    return `<div class="lc-bloque"><h3 class="lc-label">Fotos</h3>
      <div class="lc-thumbs">${(it.imagenes||[]).map((im,i)=>`<div><div class="lc-foto"><img src="${esc(im.url)}" alt="Foto ${i+1} de ${esc(it.nombre)}"></div><button type="button" class="lc-iconbtn" aria-label="Eliminar la foto ${i+1}" onclick="borrarImagen(${im.id})">${ico('cerrar','lc-icon--sm')}</button></div>`).join('')||'<p class="lc-muted">Todavía no hay fotos. La primera es la que se ve en la carta.</p>'}</div>
      <div class="lc-field lc-mt"><label class="lc-label" for="ed_file">Subir desde el dispositivo</label>
        <input type="file" id="ed_file" accept="image/png,image/jpeg,image/webp" class="lc-input" onchange="subirArchivo()"></div>
      <div class="lc-field"><label class="lc-label" for="ed_imgurl">O pega el enlace de una imagen</label>
        <div class="lc-flex"><input id="ed_imgurl" type="url" class="lc-input" placeholder="https://"><button type="button" class="lc-btn lc-btn--ghost" onclick="ocupado(this,agregarUrl)">Agregar</button></div></div>
      <p id="ed_imgerr" class="lc-error" role="alert"></p></div>`;
}
async function guardarItem(){
    capturarCampos();
    const it=window._edit;
    if(!it.nombre.trim()){ $('ed_err').textContent='Escribe el nombre del plato.'; $('ed_nom').focus(); return; }
    const payload={categoria_id:it.categoria_id,nombre:it.nombre,precio:it.precio,descripcion:it.descripcion,descripcion_detallada:it.descripcion_detallada,disponible:it.disponible,
        alergenos:it.alergenos,traducciones:it.traducciones};
    try{
        const d=it.nuevo
            ? await api('/menu-items',{method:'POST',body:JSON.stringify(payload)})
            : await api('/menu-items/'+it.id,{method:'PUT',body:JSON.stringify(payload)});
        window._edit=d.item;             // ahora tiene id → habilita las fotos
        toast(it.nuevo?'Plato creado. Ya puedes agregar fotos.':'Plato guardado');
        await vCarta();
        if(cajon.abierta()) renderEditor();
    }catch(e){ $('ed_err').textContent=e.message; $('ed_err').scrollIntoView({block:'nearest'}); }
}
async function subirArchivo(){
    const f=$('ed_file').files[0]; if(!f) return;
    const fd=new FormData(); fd.append('file',f);
    $('ed_file').disabled=true;
    await enviarImagen(fd);
    if($('ed_file')) $('ed_file').disabled=false;
}
async function agregarUrl(){
    const u=$('ed_imgurl').value.trim();
    if(!u){ $('ed_imgurl').focus(); return; }
    await enviarImagen(JSON.stringify({url:u}));
}
async function enviarImagen(cuerpo){
    const err=$('ed_imgerr'); err.textContent='';
    try{
        const esForm=cuerpo instanceof FormData;
        const r=await fetch(API+'/menu-items/'+window._edit.id+'/imagenes',{
            method:'POST',
            headers:Object.assign({'Accept':'application/json'}, esForm?{}:{'Content-Type':'application/json'}, jwt?{'Authorization':'Bearer '+jwt}:{}),
            body:cuerpo,
        });
        if(!r.ok){const e=await r.json().catch(()=>({}));throw new Error(e.message||('Error '+r.status));}
        const d=await r.json();
        capturarCampos();                // conserva lo escrito y aún no guardado
        window._edit.imagenes.push(d.imagen);
        renderEditor(); toast('Foto agregada'); await vCarta();
    }catch(e){ err.textContent=e.message; }
}
async function borrarImagen(imgId){
    if(!await dialogo({titulo:'¿Eliminar esta foto?', texto:'No se puede deshacer.', accion:'Eliminar', peligro:true})) return;
    try{
        await api('/menu-items/'+window._edit.id+'/imagenes/'+imgId,{method:'DELETE'});
        capturarCampos();
        window._edit.imagenes=window._edit.imagenes.filter(im=>im.id!==imgId);
        renderEditor(); await vCarta();
    }catch(e){ fallo(e); }
}

/* ---------- Mesas y QR ---------- */
let cacheMesasAdmin=[], cacheGarzones=[];
async function vMesas(){
    const [d,gar]=await Promise.all([api('/mesas-admin'),api('/garzones')]);
    cacheMesasAdmin=d.mesas; cacheGarzones=gar.garzones;
    if(tab!=='mesas') return;
    const b=(icono,txt,js)=>`<button type="button" class="lc-iconbtn" aria-label="${txt}" title="${txt}" onclick="${js}">${ico(icono)}</button>`;
    pintar($('vista'), cabecera('Mesas', plural(cacheMesasAdmin.length,'mesa','mesas')+' con su código QR',
        `<div class="lc-head__acc">${cacheMesasAdmin.length?`<button type="button" class="lc-btn lc-btn--ghost" onclick="imprimirQr()">Imprimir todos</button>`:''}<button type="button" class="lc-btn" onclick="abrirCrearMesaModal()">Nueva mesa</button></div>`)
      + (!cacheMesasAdmin.length ? vacio('mesa','Aún no hay mesas','Crea la primera y lacarta genera su código QR.') : `
      <table class="lc-table lc-table--mesas">
        <thead><tr><th>Mesa</th><th>Sector</th><th class="is-num">Capacidad</th><th>Estado</th><th>Código QR</th><th><span class="lc-sr">Acciones</span></th></tr></thead>
        <tbody>${cacheMesasAdmin.map(m=>{ const n=esc(m.nombre), llevar=m.tipo==='takeaway'; return `<tr>
          <td><b>${n}</b></td>
          <td class="c-sector">${llevar?'Para llevar':esc(m.sector||'Salón Principal')}</td>
          <td class="c-cap is-num">${m.capacidad||''}</td>
          <td class="c-estado">${LC.estado(m.estado)}</td>
          <td class="c-qr"><div class="lc-qrcell">${llevar
              ? `<button type="button" class="lc-btn lc-btn--ghost lc-btn--sm" onclick="copiarEnlace(${m.id})">${ico('enlace','lc-icon--sm')} Copiar enlace</button>`
              : `<button type="button" class="lc-qrthumb" title="Imprimir QR de ${n}" aria-label="Imprimir QR de ${n}" onclick="imprimirQr(${m.id})">${qrSvg(m.qr_url)||ico('impresora')}</button>`}
              <a href="${esc(m.qr_url)}" target="_blank" rel="noopener" aria-label="Abrir la carta de ${n}">Abrir carta</a></div></td>
          <td class="c-acc"><div class="lc-table__acc">${b('lapiz','Editar '+n,`editorMesa(${m.id})`)}${b('refrescar',`Regenerar el QR de ${n} (invalida el impreso)`,`regenQr(${m.id})`)}${b('impresora','Imprimir el QR de '+n,`imprimirQr(${m.id})`)}${b('papelera','Eliminar '+n,`eliminarMesa(${m.id})`)}</div></td>
        </tr>`; }).join('')}</tbody></table>`));
}
async function copiarEnlace(id){
    try{ await navigator.clipboard.writeText(cacheMesasAdmin.find(m=>m.id===id).qr_url); toast('Enlace copiado'); }
    catch(e){ toast('No se pudo copiar. Abre la carta y copia la dirección.', 'error'); }
}
function camposMesa(p,m){
    const sectores=[...new Set(cacheMesasAdmin.map(x=>x.sector).filter(Boolean))];
    return {
        base:`<div class="lc-field"><label class="lc-label" for="${p}_nom">Nombre</label><input id="${p}_nom" class="lc-input" value="${esc(m.nombre||'')}" placeholder="Mesa 7"></div>
          <div class="lc-field"><label class="lc-label" for="${p}_sec">Sector</label><input id="${p}_sec" class="lc-input" value="${esc(m.sector||'')}" placeholder="Salón Principal" list="${p}_sectores"><datalist id="${p}_sectores">${sectores.map(s=>`<option value="${esc(s)}">`).join('')}</datalist></div>
          <div class="lc-field"><label class="lc-label" for="${p}_cap">Capacidad</label><input id="${p}_cap" type="number" inputmode="numeric" min="1" class="lc-input" value="${m.capacidad||''}" placeholder="4"></div>`,
        garzon:`<div class="lc-field"><label class="lc-label" for="${p}_gar">Garzón</label><select id="${p}_gar" class="lc-select">${optGarzones(cacheGarzones,m.usuario_id)}</select></div>`,
        error:`<p id="${p}_err" class="lc-error" role="alert"></p>`,
    };
}
const optGarzones=(lista,sel)=>`<option value="">Sin asignar</option>`+lista.map(g=>`<option value="${g.id}" ${sel===g.id?'selected':''}>${esc(g.nombre)}</option>`).join('');
function abrirCrearMesaModal(){
    const c=camposMesa('nm',{});
    modal('Nueva mesa', c.base+c.garzon+`<label class="lc-check lc-mt"><input type="checkbox" id="nm_takeaway"> Es para llevar (mesa virtual, sin lugar en la sala)</label>`+c.error,
      `<button type="button" class="lc-btn lc-btn--ghost" data-cerrar>Cancelar</button><button type="button" class="lc-btn lc-grow" onclick="ocupado(this,nuevaMesa)">Crear mesa y QR</button>`);
}
async function nuevaMesa(){
    const g=$('nm_gar').value;
    try{
        await api('/mesas-admin',{method:'POST',body:JSON.stringify({
            nombre:$('nm_nom').value, sector:$('nm_sec').value||null, capacidad:$('nm_cap').value?+$('nm_cap').value:null,
            usuario_id:g?+g:null, tipo:$('nm_takeaway').checked?'takeaway':'local' })});
        cerrarModal(); toast('Mesa creada'); await vMesas();
    }catch(e){ if($('nm_err')&&cajon.abierta()) $('nm_err').textContent=e.message; else fallo(e); }
}
async function regenQr(id){
    const m=cacheMesasAdmin.find(x=>x.id===id); if(!m) return;
    if(!await dialogo({titulo:`¿Regenerar el QR de ${m.nombre}?`, texto:'El QR impreso dejará de funcionar. Tendrás que imprimir el nuevo y reemplazarlo.', accion:'Regenerar QR', peligro:true})) return;
    try{ await api('/mesas-admin/'+id+'/regenerar-qr',{method:'POST'}); toast('QR nuevo. Imprime y reemplaza el anterior.'); await vMesas(); }catch(e){ fallo(e); }
}
async function eliminarMesa(id){
    const m=cacheMesasAdmin.find(x=>x.id===id); if(!m) return;
    if(!await dialogo({titulo:`¿Eliminar ${m.nombre}?`, texto:'Su código QR dejará de funcionar.', accion:'Eliminar', peligro:true})) return;
    try{ const d=await api('/mesas-admin/'+id,{method:'DELETE'}); toast(d.mensaje||'Mesa eliminada'); await vMesas(); }catch(e){ fallo(e); }
}
function editorMesa(id){
    const m=cacheMesasAdmin.find(x=>x.id===id); if(!m) return;
    const c=camposMesa('edm',m);
    modal('Editar '+esc(m.nombre), c.base+`<div class="lc-field"><label class="lc-label" for="edm_est">Estado</label><select id="edm_est" class="lc-select">${['libre','ocupada','inactiva'].map(s=>`<option value="${s}" ${m.estado===s?'selected':''}>${LC.ESTADOS[s]}</option>`).join('')}</select></div>`+c.garzon+c.error,
      `<button type="button" class="lc-btn lc-btn--ghost" data-cerrar>Cancelar</button><button type="button" class="lc-btn lc-grow" onclick="ocupado(this,()=>guardarMesa(${m.id}))">Guardar</button>`);
}
async function guardarMesa(id){
    const g=$('edm_gar').value;
    try{
        await api('/mesas-admin/'+id,{method:'PUT',body:JSON.stringify({
            nombre:$('edm_nom').value, sector:$('edm_sec').value||null, capacidad:$('edm_cap').value?+$('edm_cap').value:null,
            estado:$('edm_est').value, usuario_id:g?+g:null })});
        cerrarModal(); toast('Mesa guardada'); await vMesas();
    }catch(e){ if($('edm_err')&&cajon.abierta()) $('edm_err').textContent=e.message; else fallo(e); }
}

/* QR: miniatura e impresión */
function qrSvg(url, cellSize=3){
    if(typeof qrcode==='undefined') return '';
    try{ const qr=qrcode(0,'M'); qr.addData(url); qr.make(); return qr.createSvgTag({cellSize, margin:2, scalable:true}); }catch(e){ return ''; }
}
/* Sin id imprime todas las mesas activas (una por página). */
function imprimirQr(id){
    const mesas=id?cacheMesasAdmin.filter(m=>m.id===id):cacheMesasAdmin.filter(m=>m.estado!=='inactiva');
    if(!mesas.length) return toast('No hay mesas activas para imprimir.','error');
    if(typeof qrcode==='undefined') return toast('No se pudo cargar el generador de QR. Revisa la conexión y recarga el panel.','error');
    const resto=esc(perfil?.restaurante?.nombre||'lacarta'), logo=perfil?.restaurante?.logo;
    const paginas=mesas.map(m=>`
      <section>
        ${logo?`<img class="logo" src="${esc(logo)}" alt="" onerror="this.remove()">`:''}<div class="marca">${resto}</div>
        <h1>${esc(m.nombre)}</h1>
        ${m.sector?`<p class="sector">${esc(m.sector)}</p>`:''}
        <div class="qr">${qrSvg(m.qr_url, 8)}</div>
        <p class="hint">Escanea con la cámara para ver la carta y pedir</p>
        <code>${esc(m.qr_url)}</code>
      </section>`).join('');
    const w=window.open('','_blank');
    if(!w) return toast('El navegador bloqueó la ventana de impresión. Permite las ventanas emergentes para este sitio.','error');
    w.document.write(`<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>Códigos QR · ${resto}</title>
      <style>
        body{font-family:system-ui,-apple-system,'Segoe UI',sans-serif;margin:0;color:#1B1A18}
        section{display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:100vh;page-break-after:always;text-align:center}
        section:last-child{page-break-after:auto}
        .logo{width:24mm;height:24mm;object-fit:contain;margin-bottom:4mm}
        .marca{font:500 30px/34px Georgia,'Times New Roman',serif;letter-spacing:-.02em}
        h1{font-size:18px;font-weight:600;margin:10px 0 0}
        .sector{font-size:14px;color:#5C5A55;margin:2px 0 0}
        .qr{width:64mm;height:64mm;margin-top:10mm}
        .qr svg{width:100%;height:100%;display:block}
        .hint{font-size:15px;margin:8mm 0 0}
        code{font-size:10px;color:#5C5A55;word-break:break-all;max-width:80mm;margin-top:8px}
      </style></head><body>${paginas}</body></html>`);
    w.document.close(); w.focus();
    const listas=[...w.document.images].map(i=>i.complete||new Promise(r=>{ i.addEventListener('load',r); i.addEventListener('error',r); }));
    Promise.all(listas).then(()=>setTimeout(()=>w.print(),300));
}

/* ---------- Reportes ---------- */
async function vReportes(){
    const [d,v]=await Promise.all([api('/reportes'), perfil?.locales?.length>1?api('/locales/ventas'):null]);
    if(tab!=='reportes') return;
    $('vista').innerHTML=cabecera('Reportes')+`
      <dl class="lc-stats"><div><dt>Ventas</dt><dd>${fmt(d.ventas)}</dd></div><div><dt>Cuentas pagadas</dt><dd>${d.cuentas_pagadas}</dd></div><div><dt>Ticket medio</dt><dd>${fmt(d.ticket_medio)}</dd></div></dl>
      <h2 class="lc-sector__h">Lo más vendido</h2>
      ${d.top_items.length?`<table class="lc-table"><thead><tr><th>Plato</th><th class="is-num">Unidades</th><th class="is-num">Importe</th></tr></thead>
      <tbody>${d.top_items.map(i=>`<tr><td>${esc(i.nombre_snapshot)}</td><td class="is-num">${i.unidades}</td><td class="is-num">${fmt(i.importe)}</td></tr>`).join('')}</tbody></table>`
      :vacio('recibo','Aún no hay ventas','Cuando se pague la primera cuenta verás aquí los platos más pedidos.')}
      ${v?`<h2 class="lc-sector__h" style="margin-top:48px">Hoy en todos tus locales</h2>
      <table class="lc-table"><thead><tr><th>Local</th><th class="is-num">Cuentas</th><th class="is-num">Ventas</th></tr></thead>
      <tbody>${v.locales.map(l=>`<tr><td>${esc(l.nombre)}</td><td class="is-num">${l.cuentas_pagadas}</td><td class="is-num">${LC.moneda(l.ventas,l.moneda,l.decimales)}</td></tr>`).join('')}</tbody></table>`:''}`;
}

/* ---------- Cocina (KDS): comandas de todo el local ---------- */
async function vCocina(){
    const n=turno, d=await api('/cocina');
    if(n!==turno) return;
    $('vista').innerHTML=cabecera('Cocina','<span id="kds_resumen" role="status"></span>','<span class="lc-live">En vivo</span>')+`<div id="kds_grid" class="lc-kds-grid"></div>`;
    pintarCocina(d);
    if(!echo) timer=setInterval(refrescarCocina,4000);
}
async function refrescarCocina(){ try{ pintarCocina(await api('/cocina')); }catch(e){} }
function pintarCocina(d){
    const grid=$('kds_grid'); if(!grid) return;
    const res=d.comandas.length?`${plural(d.comandas.length,'comanda','comandas')}, ${plural(d.total_lineas,'plato','platos')} por preparar`:'Todo al día';
    if($('kds_resumen').textContent!==res) $('kds_resumen').textContent=res;
    pintar(grid, d.comandas.map(c=>`
      <article class="lc-ticket ${c.minutos>=10?'urgente':(c.minutos>=5?'demora':'')}">
        <div class="lc-ticket__head"><div><h2 class="lc-subtitle">${esc(c.mesa||'Mesa')}</h2>${c.sector?`<p class="lc-muted">${esc(c.sector)}</p>`:''}</div>
          <span class="lc-ticket__time">${ico('reloj','lc-icon--sm')} ${c.minutos} min</span></div>
        ${c.items.map(it=>`<div class="lc-ticket__item">
          <div class="lc-ticket__line"><span class="lc-ticket__qty">${it.cantidad}×</span><div class="lc-grow">${esc(it.nombre)}
            ${it.modificadores.length?`<div class="lc-muted">${it.modificadores.map(esc).join(', ')}</div>`:''}
            ${it.notas?`<div class="lc-ticket__nota">${esc(it.notas)}</div>`:''}</div></div>
          <div class="lc-ticket__acc">${LC.estado(it.estado_cocina)}<div class="lc-flex">
            ${it.estado_cocina==='pendiente'?`<button type="button" class="lc-btn lc-btn--ghost lc-btn--sm" data-k="k${it.id}p" onclick="ocupado(this,()=>kdsItem(${it.id},'preparando'))">Preparar</button>`:''}
            <button type="button" class="lc-btn lc-btn--sm ${it.estado_cocina==='pendiente'?'lc-btn--quiet':''}" data-k="k${it.id}l" onclick="ocupado(this,()=>kdsItem(${it.id},'listo'))">Listo</button></div></div>
        </div>`).join('')}
      </article>`).join('') || vacio('cubiertos','No hay platos pendientes','Los pedidos nuevos aparecen aquí solos.'));
}
async function kdsItem(id,estado){
    try{ await api('/items-pedido/'+id,{method:'PATCH',body:JSON.stringify({estado_cocina:estado})}); await refrescarCocina(); }catch(e){ fallo(e); }
}

/* ---------- Garzones y personal ---------- */
let garzonesList=[];
async function vGarzones(){
    garzonesList=(await api('/usuarios')).usuarios;
    if(tab!=='garzones') return;
    pintar($('vista'), cabecera('Garzones y personal', plural(garzonesList.length,'persona con acceso','personas con acceso')+' al panel',
        `<div class="lc-head__acc"><button type="button" class="lc-btn" onclick="editorGarzon(null)">Nuevo garzón</button></div>`)
      + `<div class="lc-grid lc-grid--personas">${garzonesList.map(u=>`
        <button type="button" class="lc-card lc-persona ${u.estado==='inactivo'?'is-off':''}" data-k="u${u.id}" onclick="editorGarzon(${u.id})">
          <span class="lc-avatar" aria-hidden="true">${iniciales(u.nombre)}</span>
          <span class="lc-grow"><b>${esc(u.nombre)}</b><span class="lc-muted">${esc(rolNombre(u.rol))}${u.estado==='inactivo'?', inactivo':''}</span><span class="lc-muted">${esc(u.email)}</span></span></button>`).join('')}</div>`);
}
function editorGarzon(id){
    const g=id?garzonesList.find(x=>x.id===id):null;
    const u=window._garzon=g?{...g}:{nuevo:true,rol:'staff',estado:'activo',nombre:'',email:''};
    const op=(v,t,a)=>`<option value="${v}" ${a===v?'selected':''}>${t}</option>`;
    modal(u.nuevo?'Nuevo garzón':esc(u.nombre), `
      <div class="lc-field"><label class="lc-label" for="g_nom">Nombre y apellido</label><input id="g_nom" class="lc-input" value="${esc(u.nombre||'')}" autocomplete="off"></div>
      <div class="lc-field"><label class="lc-label" for="g_email">Email para entrar al panel</label>
        <input id="g_email" type="email" class="lc-input" value="${esc(u.email||'')}" autocomplete="off" ${u.nuevo?'':'disabled aria-describedby="g_email_n"'}>
        ${u.nuevo?'':'<p class="lc-muted" id="g_email_n" style="margin-top:6px">El email no se puede cambiar.</p>'}</div>
      <div class="lc-field"><label class="lc-label" for="g_rol">Rol</label><select id="g_rol" class="lc-select">${op('staff','Garzón (sala y cocina)',u.rol)}${op('admin_restaurante','Administrador',u.rol)}</select></div>
      <div class="lc-field"><label class="lc-label" for="g_pass">${u.nuevo?'Contraseña (mínimo 8 caracteres)':'Contraseña nueva (vacía para no cambiarla)'}</label><input id="g_pass" type="password" class="lc-input" autocomplete="new-password"></div>
      ${u.nuevo?'':`<div class="lc-field"><label class="lc-label" for="g_estado">Estado</label><select id="g_estado" class="lc-select">${op('activo','Activo',u.estado)}${op('inactivo','Inactivo',u.estado)}</select></div>`}
      <p id="g_err" class="lc-error" role="alert"></p>`,
      `${u.nuevo?'<button type="button" class="lc-btn lc-btn--ghost" data-cerrar>Cancelar</button>':u.dueno?'<button type="button" class="lc-btn lc-btn--ghost" data-cerrar>Cancelar</button>':'<button type="button" class="lc-btn lc-btn--danger" onclick="desactivarGarzon()">Desactivar</button>'}
      <button type="button" class="lc-btn lc-grow" onclick="ocupado(this,guardarGarzon)">Guardar</button>`);
}
async function guardarGarzon(){
    const u=window._garzon, err=$('g_err'), pass=$('g_pass').value; err.textContent='';
    try{
        if(u.nuevo) await api('/usuarios',{method:'POST',body:JSON.stringify({nombre:$('g_nom').value,email:$('g_email').value,rol:$('g_rol').value,password:pass})});
        else{
            const body={nombre:$('g_nom').value, rol:$('g_rol').value, estado:$('g_estado').value};
            if(pass) body.password=pass;
            await api('/usuarios/'+u.id,{method:'PUT',body:JSON.stringify(body)});
        }
        cerrarModal(); toast('Cambios guardados'); await vGarzones();
    }catch(e){ if(cajon.abierta()) err.textContent=e.message; else fallo(e); }
}
async function desactivarGarzon(){
    if(!await dialogo({titulo:`¿Desactivar a ${window._garzon.nombre}?`, texto:'Dejará de tener acceso al panel.', accion:'Desactivar', peligro:true})) return;
    try{ await api('/usuarios/'+window._garzon.id,{method:'DELETE'}); cerrarModal(); toast('Acceso desactivado'); await vGarzones(); }catch(e){ fallo(e); }
}

/* ---------- Sectores, asignación y etiquetas dietéticas ---------- */
async function vAdministracion(){
    const [sec,gar]=await Promise.all([api('/sectores'),api('/garzones')]);
    window._sectores=sec.sectores; window._garzones=gar.garzones;
    if(tab!=='administracion') return;
    $('vista').innerHTML=cabecera('Sectores','Quién atiende cada mesa.')
      + (sec.sectores.length?sec.sectores.map((s,i)=>`
        <section class="lc-secgroup">
          <div class="lc-secgroup__h"><h2 class="lc-subtitle">${esc(s.nombre)}</h2><span class="lc-muted">${plural(s.num_mesas,'mesa','mesas')}</span>
            <div class="lc-secgroup__acc"><button type="button" class="lc-btn lc-btn--quiet" onclick="renombrarSector(${i})">Renombrar</button></div></div>
          <table class="lc-table lc-table--asigna"><tbody>
            <tr><td><label for="secg_${i}">Todas</label></td><td><div class="lc-asigna"><select class="lc-select" id="secg_${i}">${optGarzones(gar.garzones)}</select><button type="button" class="lc-btn lc-btn--ghost" onclick="ocupado(this,()=>asignarSector(${i}))">Aplicar</button></div></td></tr>
            ${s.mesas.map(m=>`<tr><td><label for="asig_${m.id}"><b>${esc(m.nombre)}</b></label></td><td><select id="asig_${m.id}" class="lc-select lc-asignada" onchange="asignarMesa(${m.id},this.value)">${optGarzones(gar.garzones,m.garzon?.id)}</select></td></tr>`).join('')}
          </tbody></table></section>`).join(''):vacio('mesa','Aún no hay sectores','Escribe un sector al crear o editar una mesa y aparecerá aquí.',`<button type="button" class="lc-btn lc-btn--ghost" onclick="ir('mesas')">Ir a Mesas</button>`))
      + `<section class="lc-secgroup" style="margin-top:48px"><h2 class="lc-title">Etiquetas dietéticas y alérgenos</h2>
          <p class="lc-muted" style="margin:4px 0 16px">El cliente las usa para filtrar la carta. Cada una lleva un símbolo y un nombre.</p>
          <div class="lc-card"><div class="lc-card__body"><div id="cfg_tags" class="lc-stack"></div>
            <div class="lc-flex lc-mt" style="flex-wrap:wrap"><button type="button" class="lc-btn lc-btn--ghost" onclick="agregarFiltroDietetico()">Agregar etiqueta</button><button type="button" class="lc-btn" onclick="ocupado(this,guardarFiltrosDieteticos)">Guardar etiquetas</button></div></div></div></section>`;
    renderFiltrosDieteticos();
}
function renderFiltrosDieteticos(){
    const cont=$('cfg_tags'); if(!cont) return;
    cont.innerHTML=etiquetasDiet().map((t,i)=>`<div class="lc-flex">
        <input type="text" class="lc-input" style="width:60px;flex:none;text-align:center;padding:10px 4px" aria-label="Símbolo de la etiqueta ${i+1}" id="tag_icon_${i}" value="${esc(t.icon)}" maxlength="10">
        <input type="text" class="lc-input" aria-label="Nombre de la etiqueta ${i+1}" id="tag_label_${i}" value="${esc(t.label)}" maxlength="50">
        <button type="button" class="lc-iconbtn" onclick="eliminarFiltroDietetico(${i})" aria-label="Eliminar ${esc(t.label)}">${ico('papelera')}</button></div>`).join('')
      || '<p class="lc-muted">Todavía no hay etiquetas. Por ejemplo: vegano, sin gluten, picante.</p>';
}
function capturarEtiquetas(){ etiquetasDiet().forEach((t,i)=>{ if($('tag_icon_'+i)){ t.icon=$('tag_icon_'+i).value.trim(); t.label=$('tag_label_'+i).value.trim(); } }); }
function agregarFiltroDietetico(){
    capturarEtiquetas();
    if(!perfil.restaurante.config) perfil.restaurante.config={};
    (perfil.restaurante.config.dietary_tags??=[]).push({id:'t_'+Date.now(), icon:'🏷️', label:'Nueva etiqueta'});
    renderFiltrosDieteticos();
    $('tag_label_'+(etiquetasDiet().length-1)).select();
}
function eliminarFiltroDietetico(i){ capturarEtiquetas(); perfil.restaurante.config.dietary_tags.splice(i,1); renderFiltrosDieteticos(); }
async function guardarFiltrosDieteticos(){
    capturarEtiquetas();
    try{
        const res=await api('/config/dietary-tags',{method:'POST',body:JSON.stringify({tags:etiquetasDiet()})});
        perfil.restaurante.config=res.config; toast('Etiquetas guardadas'); renderFiltrosDieteticos();
    }catch(e){ fallo(e); }
}
async function asignarSector(i){
    const s=window._sectores[i], uid=$('secg_'+i).value;
    try{ await api('/sectores/asignar-garzon',{method:'POST',body:JSON.stringify({sector:s.nombre,usuario_id:uid?+uid:null})}); toast(`${s.nombre}: sector actualizado`); await vAdministracion(); }catch(e){ fallo(e); }
}
async function asignarMesa(mesaId,uid){
    try{ await api('/mesas-admin/'+mesaId+'/asignar-garzon',{method:'POST',body:JSON.stringify({usuario_id:uid?+uid:null})}); toast('Asignación guardada'); }catch(e){ fallo(e); }
}
async function renombrarSector(i){
    const nombre=window._sectores[i].nombre;
    const nuevo=await dialogo({titulo:'Renombrar sector', accion:'Guardar', campo:{etiqueta:'Nombre del sector', valor:nombre}});
    if(!nuevo||nuevo===nombre) return;
    try{ await api('/sectores/renombrar',{method:'POST',body:JSON.stringify({sector:nombre,nuevo})}); toast('Sector renombrado'); await vAdministracion(); }catch(e){ fallo(e); }
}

/* ---------- Negocio: perfil, cobros en línea, impuesto y locales (solo el dueño) ---------- */
let cobros=null;
async function vNegocio(){
    const [c,l,m]=await Promise.all([api('/cobros'),api('/locales'),api('/marca')]);
    if(tab!=='negocio') return;
    cobros=c; marca=m.marca;
    $('vista').innerHTML=cabecera('Negocio','Perfil, cobros e impuesto de este local, y la lista de todos los tuyos.')+`
      <section class="lc-secgroup"><h2 class="lc-title">Perfil del local</h2>
        <p class="lc-muted" style="margin:4px 0 16px">Lo que ven tus clientes al escanear el QR. Solo el nombre es obligatorio.</p>${formMarca(m.nombre)}</section>
      <section class="lc-secgroup" style="margin-top:48px"><h2 class="lc-title">Pagos en línea</h2><div id="neg_cobros"></div></section>
      <section class="lc-secgroup" style="margin-top:48px"><h2 class="lc-title">Impuesto</h2>
        <p class="lc-muted" style="margin:4px 0 16px">Ya va incluido en los precios de la carta; solo se detalla en la cuenta. Confirma con tu contador la tasa que te corresponde.</p>
        <div class="lc-card"><div class="lc-card__body"><label class="lc-label" for="neg_imp">${esc(c.impuesto.nombre)} (%)</label>
          <div class="lc-flex"><input id="neg_imp" type="number" inputmode="decimal" min="0" max="50" step="0.1" class="lc-input lc-num" style="max-width:120px" value="${c.impuesto.porcentaje}">
          <button type="button" class="lc-btn" onclick="ocupado(this,guardarImpuesto)">Guardar</button></div></div></div></section>
      <section class="lc-secgroup" style="margin-top:48px">
        <div class="lc-secgroup__h"><h2 class="lc-title">Locales</h2><div style="margin-left:auto"><button type="button" class="lc-btn" onclick="editorLocal()">Nuevo local</button></div></div>
        <table class="lc-table"><tbody>${l.locales.map(x=>`<tr><td><b ${x.actual?'id="neg_actual"':''}>${esc(x.nombre)}</b><div class="lc-muted">${esc(x.pais)}, ${plural(x.mesas,'mesa','mesas')}</div></td>
          <td class="is-num">${x.actual?'<span class="lc-muted">Estás aquí</span>':`<button type="button" class="lc-btn lc-btn--ghost lc-btn--sm" onclick="ocupado(this,()=>entrarLocal(${x.id}))">Entrar</button>`}</td></tr>`).join('')}</tbody></table></section>`;
    pintarCobros(); pintarMarca();
}

/* Perfil del local. Las imágenes se guardan al elegirlas; los textos, con el botón. */
let marca={};
const IMAGENES_MARCA={
    logo:{nombre:'Logo', ayuda:'Aparece en la carta, en los QR impresos y al compartir el enlace.', max:512},
    portada:{nombre:'Foto de portada', ayuda:'Una foto horizontal del local o de tu mejor plato.', max:1600},
};
function formMarca(nombre){
    const campo=(k,et,extra='')=>`<div class="lc-field"><label class="lc-label" for="mk_${k}">${et}</label><input id="mk_${k}" data-marca="${k}" class="lc-input" value="${esc(k==='nombre'?nombre:marca[k])}" autocomplete="off" ${extra}></div>`;
    return `<div class="lc-marca"><form class="lc-card lc-card__body" onsubmit="guardarMarca(event)" oninput="pintarVistaPrevia()" novalidate>
        ${Object.entries(IMAGENES_MARCA).map(([t,i])=>`<div class="lc-marca__img"><span class="lc-foto ${t==='portada'?'lc-foto--ancha':''}" id="mk_ver_${t}"></span>
          <div class="lc-grow"><b>${i.nombre}</b><p class="lc-muted">${i.ayuda}</p>
          <div class="lc-flex"><button type="button" class="lc-btn lc-btn--ghost lc-btn--sm" id="mk_sube_${t}" onclick="$('mk_file_${t}').click()"></button>
            <button type="button" class="lc-btn lc-btn--quiet lc-btn--sm" id="mk_quita_${t}" onclick="quitarImagenMarca('${t}')">Quitar</button></div></div>
          <input type="file" id="mk_file_${t}" accept="image/png,image/jpeg,image/webp" aria-label="${i.nombre}" hidden onchange="subirImagenMarca('${t}',this)"></div>`).join('')}
        ${campo('nombre','Nombre del local','maxlength="120" required')}
        ${campo('frase','Frase de presentación','maxlength="140" placeholder="Cocina de mar, con la pesca del día"')}
        <div class="lc-field"><label class="lc-label" for="mk_horario">Horario</label><textarea id="mk_horario" data-marca="horario" class="lc-input" rows="2" maxlength="300" placeholder="Martes a domingo, de 12:30 a 23:00">${esc(marca.horario)}</textarea></div>
        ${campo('direccion','Dirección','maxlength="160"')}
        <div class="lc-marca__dos">
          ${campo('whatsapp','WhatsApp, con código de país','type="tel" maxlength="25" placeholder="+56 9 1234 5678"')}
          ${campo('instagram','Instagram','maxlength="100" placeholder="@mirestaurante" autocapitalize="none" spellcheck="false"')}
          ${campo('wifi_red','Red wifi para clientes','maxlength="32" autocapitalize="none" spellcheck="false"')}
          ${campo('wifi_clave','Clave del wifi','maxlength="63" autocapitalize="none" spellcheck="false"')}
        </div>
        ${campo('web','Página web','type="url" maxlength="200" placeholder="https://" autocapitalize="none" spellcheck="false"')}
        <p class="lc-muted lc-mt">El wifi lo ve cualquiera que abra la carta: usa la red de clientes, no la del local.</p>
        <p id="mk_err" class="lc-error" role="alert"></p>
        <button type="submit" class="lc-btn lc-mt" id="mk_guardar">Guardar perfil</button></form>
      <div><p class="lc-label" id="mk_l_vista">Así se ve en la carta</p><div class="lc-vista" id="mk_vista" role="group" aria-labelledby="mk_l_vista"></div></div></div>`;
}
const camposMarca=()=>Object.fromEntries([...document.querySelectorAll('[data-marca]')].map(i=>[i.dataset.marca,i.value.trim()]));
function pintarMarca(){
    for(const t in IMAGENES_MARCA){
        $('mk_ver_'+t).innerHTML=marca[t]?`<img src="${esc(marca[t])}" alt="${IMAGENES_MARCA[t].nombre} actual">`:ico('imagen');
        $('mk_sube_'+t).textContent=marca[t]?'Cambiar':'Subir imagen';
        $('mk_quita_'+t).hidden=!marca[t];
    }
    perfil.restaurante.logo=marca.logo;
    $('navMarca').innerHTML=navMarca();
    pintarVistaPrevia();
}
function pintarVistaPrevia(){
    const c=camposMarca(), hay=['horario','direccion','whatsapp','instagram','web','wifi_red'].some(k=>c[k]);
    $('mk_vista').innerHTML=`<div class="lc-header__row">${marca.logo?`<img class="lc-logo" src="${esc(marca.logo)}" alt="">`:''}<div class="lc-grow"><p class="lc-header__title${c.nombre.length>18?' lc-header__title--largo':''}">${esc(c.nombre)||'&nbsp;'}</p><p class="lc-header__sub">Mesa 1</p></div></div>
      ${marca.portada?`<div class="lc-portada"><img src="${esc(marca.portada)}" alt=""></div>`:''}
      ${c.frase||hay?`<div class="lc-presenta">${c.frase?`<p class="lc-presenta__frase">${esc(c.frase)}</p>`:''}${hay?`<span class="lc-btn lc-btn--ghost lc-btn--sm" style="pointer-events:none">${c.wifi_red?'Wifi y datos del local':'Datos del local'}</span>`:''}</div>`:''}`;
}
async function guardarMarca(ev){
    ev.preventDefault(); $('mk_err').textContent='';
    await ocupado($('mk_guardar'), async()=>{
        try{
            const d=await api('/marca',{method:'PUT',body:JSON.stringify(camposMarca())});
            marca=d.marca; perfil.restaurante.nombre=d.nombre;
            const l=perfil.locales.find(x=>x.id===perfil.restaurante.id); if(l) l.nombre=d.nombre;
            if(!$('mk_err')) return;
            document.querySelectorAll('[data-marca]').forEach(i=>{ i.value=i.dataset.marca==='nombre'?d.nombre:(marca[i.dataset.marca]??''); });   // como quedó guardado
            $('neg_actual').textContent=d.nombre;
            pintarMarca(); toast('Perfil guardado');
        }catch(e){ if($('mk_err')) $('mk_err').textContent=e.message; else fallo(e); }
    });
}
/* La foto del teléfono pesa varios MB: se achica antes de subirla para que la carta abra rápido. */
async function achicar(archivo,max){
    try{
        const b=await createImageBitmap(archivo), k=Math.min(1,max/Math.max(b.width,b.height));
        const c=document.createElement('canvas'); c.width=Math.round(b.width*k); c.height=Math.round(b.height*k);
        const x=c.getContext('2d'); x.imageSmoothingQuality='high'; x.drawImage(b,0,0,c.width,c.height);
        const s=await new Promise(r=>c.toBlob(r,'image/webp',.88));
        return s && s.size<archivo.size ? new File([s],'imagen.'+s.type.split('/')[1],{type:s.type}) : archivo;
    }catch(e){ return archivo; }
}
async function subirImagenMarca(tipo,input){
    const f=input.files[0]; input.value=''; if(!f) return;
    $('mk_err').textContent='';
    await ocupado($('mk_sube_'+tipo), async()=>{
        try{
            const fd=new FormData(); fd.append('file',await achicar(f,IMAGENES_MARCA[tipo].max));
            aplicarImagenMarca(await api('/marca/'+tipo,{method:'POST',body:fd}), IMAGENES_MARCA[tipo].nombre+': imagen guardada');
        }catch(e){ fallo(e); }
    });
}
async function quitarImagenMarca(tipo){
    const n=IMAGENES_MARCA[tipo].nombre.toLowerCase();
    if(!await dialogo({titulo:`¿Quitar ${tipo==='logo'?'el':'la'} ${n}?`, texto:'Dejará de aparecer en la carta. Puedes subir otra imagen cuando quieras.', accion:'Quitar', peligro:true})) return;
    try{ aplicarImagenMarca(await api('/marca/'+tipo,{method:'DELETE'}), 'Imagen quitada'); }catch(e){ fallo(e); }
}
function aplicarImagenMarca(d,aviso){
    marca=d.marca;
    if($('mk_vista')) pintarMarca();
    toast(aviso);
}
function pintarCobros(){
    const c=cobros, cont=$('neg_cobros'); if(!cont) return;
    if(!c.pasarelas.length){
        cont.innerHTML=`<p class="lc-muted" style="margin-top:4px">Todavía no hay una pasarela disponible en ${esc(c.pais)}. Tus clientes piden la cuenta desde la mesa y tú cobras en el local.</p>`; return;
    }
    const estado=(p)=>p.simulada?'Modo de prueba: los pagos se simulan y no llega dinero'
        :!p.termina_en?'Faltan tus credenciales'
        :`${p.pruebas?'Credenciales de prueba, no cobra dinero real':'Conectado'}, clave terminada en ${esc(p.termina_en)}`;
    cont.innerHTML=`<p class="lc-muted" style="margin:4px 0 16px">El dinero llega a la cuenta de las credenciales que cargues aquí. Cada local tiene las suyas.</p>
      ${c.cobra_en_linea?'':'<p class="lc-error" style="margin-bottom:16px">Este local aún no puede cobrar en línea: tus clientes solo podrán pedir la cuenta.</p>'}
      <table class="lc-table"><tbody>${c.pasarelas.map(p=>`<tr><td><b>${p.nombre}</b>${p.id===c.pasarela?' <span class="lc-muted">(en uso)</span>':''}<div class="lc-muted">${estado(p)}</div></td>
        <td><div class="lc-table__acc" style="gap:8px;flex-wrap:wrap">${p.id===c.pasarela?'':`<button type="button" class="lc-btn lc-btn--ghost lc-btn--sm" onclick="ocupado(this,()=>usarPasarela('${p.id}'))">Usar</button>`}
          <button type="button" class="lc-btn lc-btn--ghost lc-btn--sm" onclick="editorCredenciales('${p.id}')">Credenciales</button></div></td></tr>`).join('')}</tbody></table>`;
}
async function usarPasarela(id){
    try{ cobros=await api('/cobros',{method:'PUT',body:JSON.stringify({pasarela:id})}); pintarCobros(); toast('Pasarela cambiada'); }catch(e){ fallo(e); }
}
async function guardarImpuesto(){
    try{ cobros=await api('/cobros',{method:'PUT',body:JSON.stringify({impuesto:$('neg_imp').value})}); toast('Impuesto guardado. Se aplica a los próximos pedidos.'); }catch(e){ fallo(e); }
}
const AYUDA_CRED={
    mercadopago:'Está en Mercado Pago Developers, en Tus integraciones, dentro de las credenciales de producción de tu aplicación.',
    webpay:'Transbank te los entrega al afiliar tu comercio a Webpay Plus.',
};
function editorCredenciales(id){
    const p=cobros.pasarelas.find(x=>x.id===id);
    modal('Credenciales de '+p.nombre, `<p class="lc-muted" style="margin-bottom:16px">${AYUDA_CRED[id]}</p>
      ${Object.entries(p.campos).map(([k,c])=>`<div class="lc-field"><label class="lc-label" for="cr_${k}">${esc(c.etiqueta)}</label><input id="cr_${k}" data-cred="${k}" class="lc-input" type="${c.secreto?'password':'text'}" autocomplete="off" spellcheck="false"></div>`).join('')}
      <p class="lc-muted lc-mt">Se guardan cifradas y no se vuelven a mostrar${p.termina_en?'. Las nuevas reemplazan a las actuales':''}.</p>
      <p id="cr_err" class="lc-error" role="alert"></p>`,
      `${p.termina_en?`<button type="button" class="lc-btn lc-btn--danger" onclick="quitarCredenciales('${id}')">Quitar</button>`:'<button type="button" class="lc-btn lc-btn--ghost" data-cerrar>Cancelar</button>'}
      <button type="button" class="lc-btn lc-grow" onclick="ocupado(this,()=>guardarCredenciales('${id}'))">Guardar</button>`);
}
async function guardarCredenciales(id){
    const body={}; document.querySelectorAll('[data-cred]').forEach(i=>body[i.dataset.cred]=i.value.trim());
    $('cr_err').textContent='';
    try{ cobros=await api('/cobros/'+id,{method:'PUT',body:JSON.stringify(body)}); cerrarModal(); pintarCobros(); toast('Credenciales guardadas'); }
    catch(e){ $('cr_err').textContent=e.message; }
}
async function quitarCredenciales(id){
    if(!await dialogo({titulo:'¿Quitar estas credenciales?', texto:'Este local dejará de cobrar en línea con ellas.', accion:'Quitar', peligro:true})) return;
    try{ cobros=await api('/cobros/'+id,{method:'DELETE'}); cerrarModal(); pintarCobros(); toast('Credenciales quitadas'); }catch(e){ fallo(e); }
}
function editorLocal(){
    const actual=esc(perfil.restaurante.nombre), pais=perfil.restaurante.pais;
    modal('Nuevo local', `
      <div class="lc-field"><label class="lc-label" for="lo_nom">Nombre</label><input id="lo_nom" class="lc-input" maxlength="120" autocomplete="off"></div>
      <div class="lc-field"><label class="lc-label" for="lo_pais">País</label><select id="lo_pais" class="lc-select" onchange="$('lo_copias').hidden=this.value!=='${pais}'">${opcionesPais(pais)}</select></div>
      <div class="lc-field"><label class="lc-label" for="lo_mesas">Número de mesas</label><input id="lo_mesas" type="number" inputmode="numeric" class="lc-input" value="4" min="1" max="100"></div>
      <div id="lo_copias" class="lc-mt">
        <label class="lc-check"><input type="checkbox" id="lo_carta" checked> Copiar la carta de ${actual}</label>
        <label class="lc-check"><input type="checkbox" id="lo_pagos"> Cobrar con la misma cuenta que ${actual}</label></div>
      <label class="lc-check"><input type="checkbox" id="lo_marca" checked> Usar el mismo logo, portada y frase que ${actual}</label>
      <p id="lo_err" class="lc-error" role="alert"></p>`,
      `<button type="button" class="lc-btn lc-btn--ghost" data-cerrar>Cancelar</button><button type="button" class="lc-btn lc-grow" onclick="ocupado(this,crearLocal)">Crear local</button>`);
}
async function crearLocal(){
    const copias=!$('lo_copias').hidden; $('lo_err').textContent='';
    try{
        const d=await api('/locales',{method:'POST',body:JSON.stringify({nombre:$('lo_nom').value.trim(),pais:$('lo_pais').value,num_mesas:+$('lo_mesas').value,
            copiar_carta:copias&&$('lo_carta').checked,copiar_pagos:copias&&$('lo_pagos').checked,copiar_marca:$('lo_marca').checked})});
        await entrarLocal(d.local.id);
    }catch(e){ if($('lo_err')) $('lo_err').textContent=e.message; else fallo(e); }
}
// Recarga la página: así ningún dato ni canal en tiempo real del local anterior queda en memoria.
async function entrarLocal(id){
    try{ const d=await api('/locales/'+id+'/entrar',{method:'POST'}); localStorage.setItem('lc_jwt',d.access_token); location.reload(); }catch(e){ fallo(e); }
}

/* ---------- Módulo del garzón: mis mesas y llamadas ---------- */
let llamadasVistas=new Set();
async function vMisMesas(){
    const n=turno; llamadasVistas=new Set();
    const [ms,ll]=await Promise.all([api('/mis-mesas'),api('/llamadas')]);
    if(n!==turno) return;
    $('vista').innerHTML=cabecera('Mis mesas','','<span class="lc-live">Escuchando llamadas</span>')+`
      <section class="lc-sector"><h2 class="lc-sector__h">Llamadas</h2><div id="mm_llamadas" class="lc-stack" aria-live="polite"></div></section>
      <section class="lc-sector"><h2 class="lc-sector__h">Asignadas a mí</h2><div id="mm_mesas" class="lc-grid"></div></section>`;
    pintarMisMesas(ms); pintarLlamadas(ll,true);   // primera carga: no suena
    if(!echo) timer=setInterval(async()=>{ await refrescarLlamadas(false); await refrescarMisMesas(); },3000);
}
async function refrescarMisMesas(){ try{ pintarMisMesas(await api('/mis-mesas')); }catch(e){} }
async function refrescarLlamadas(primera){ try{ pintarLlamadas(await api('/llamadas'),primera); }catch(e){} }
function pintarMisMesas(d){
    const cont=$('mm_mesas'); if(!cont) return;
    pintar(cont, d.mesas.map(m=>tarjetaMesa(m,m.llamadas_pendientes||0)).join('')||vacio('mesa','No tienes mesas asignadas','Un administrador puede asignártelas en Sectores.'));
}
function pintarLlamadas(d,primera){
    const cont=$('mm_llamadas'); if(!cont) return;
    let nueva=false;
    d.llamadas.forEach(l=>{ if(!llamadasVistas.has(l.id)){ if(!primera) nueva=true; llamadasVistas.add(l.id); } });
    if(nueva) zumbido();
    pintar(cont, d.llamadas.map(l=>`<div class="lc-llamada">${ico(l.tipo==='timbre'?'campana':'mensaje','lc-icon--lg')}
        <div class="lc-grow"><b>${esc(l.mesa||'Mesa')}</b>${l.mensaje?`<p class="lc-llamada__msg">${esc(l.mensaje)}</p>`:'<p>Llama al mozo</p>'}</div>
        <button type="button" class="lc-btn" onclick="ocupado(this,()=>atender(${l.id}))">Atender</button></div>`).join('')||'<p class="lc-muted">Sin llamadas pendientes.</p>');
}
async function atender(id){
    try{ await api('/llamadas/'+id+'/atender',{method:'POST'}); llamadasVistas.delete(id); await refrescarLlamadas(true); await refrescarMisMesas(); }catch(e){ fallo(e); }
}
// Alerta sonora sin archivos (Web Audio) + vibración si el dispositivo lo permite.
function zumbido(){
    try{
        const ctx=new (window.AudioContext||window.webkitAudioContext)();
        const o=ctx.createOscillator(), g=ctx.createGain();
        o.connect(g); g.connect(ctx.destination); o.type='sine'; o.frequency.value=880;
        g.gain.setValueAtTime(0.0001,ctx.currentTime);
        g.gain.exponentialRampToValueAtTime(0.3,ctx.currentTime+0.02);
        g.gain.exponentialRampToValueAtTime(0.0001,ctx.currentTime+0.5);
        o.start(); o.stop(ctx.currentTime+0.55);
    }catch(e){}
    try{ if(navigator.vibrate) navigator.vibrate(220); }catch(e){}
}

/* ---------- Cajón ---------- */
const cajon=LC.hoja($('modalGen'));
function modal(titulo,cuerpo,pie=''){
    const c=$('mgCuerpo'), estaba=cajon.abierta(), y=estaba?c.scrollTop:0;
    const foco=estaba && $('modalGen').contains(document.activeElement);
    $('mgTitulo').innerHTML=titulo;
    c._h=$('mgPie')._h=null;
    pintar(c,cuerpo); pintar($('mgPie'),pie); c.scrollTop=y;
    cajon.abrir();
    if(foco && !$('modalGen').contains(document.activeElement)) $('modalGen').querySelector('.lc-sheet').focus({preventScroll:true});
}
function cerrarModal(){ cajon.cerrar(); }

/* ---------- Arranque ---------- */
document.addEventListener('DOMContentLoaded', async()=>{
    if(jwt){try{const d=await api('/me');perfil=d.usuario;aplicarPerfil();vistaApp();return;}catch(e){}}
    if(!$('app').firstElementChild) vistaLogin();
});
</script>
</body>
</html>
