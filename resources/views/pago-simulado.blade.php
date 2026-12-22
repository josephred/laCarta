<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pago simulado</title>
    @include('partials.theme')
</head>
<body>
    <main class="lc-auth">
        <div class="lc-auth__in">
            <h1 class="lc-auth__logo">Pago simulado</h1>
            <p class="lc-auth__sub">Entorno de desarrollo (sandbox). Pago {{ $pago->id }}, {{ $pago->metodo === 'webpay' ? 'Webpay' : 'Mercado Pago' }}.</p>
            <button class="lc-btn lc-btn--lg lc-btn--block" id="btn" style="margin-top:0" onclick="confirmar()">Simular pago aprobado</button>
            @if ($pago->metodo === 'webpay')
                <a class="lc-btn lc-btn--lg lc-btn--block lc-btn--ghost" href="/webpay/callback?TBK_TOKEN=SANDBOX-WEBPAY-{{ $pago->id }}">Simular pago anulado</a>
            @endif
            <p id="msg" class="lc-mt" role="status"></p>
        </div>
    </main>
    <script>
    async function confirmar(){
        const msg = document.getElementById('msg'), btn = document.getElementById('btn');
        if (@json($pago->metodo) === 'webpay') {
            window.location.href = '/webpay/callback?token_ws=SANDBOX-WEBPAY-' + @json($pago->id);
            return;
        }
        let ok = false;
        await LC.ocupado(btn, async () => {
            try {
                const r = await fetch('/api/v1/webhooks/mercadopago', {
                    method:'POST', headers:{'Content-Type':'application/json'},
                    body: JSON.stringify({ type:'payment', external_reference: String(@json($pago->id)), data:{ id:'SANDBOX' } })
                });
                ok = r.ok;
            } catch(e) {}
        });
        btn.hidden = ok;
        msg.className = ok ? '' : 'lc-error';
        msg.textContent = ok ? 'Pago aprobado. Ya puedes volver a la mesa.' : 'No se pudo confirmar el pago. Inténtalo de nuevo.';
    }
    </script>
</body>
</html>
