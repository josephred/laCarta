<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Abriendo Webpay</title>
    <style>
        body { font: 15px/22px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #F7F7F5; color: #5C5A55; display: grid; place-items: center; min-height: 100vh; min-height: 100dvh; margin: 0; text-align: center; }
        .giro { width: 28px; height: 28px; margin: 0 auto 16px; border-radius: 50%; border: 2px solid rgba(27, 26, 24, .12); border-top-color: #7B1E3A; animation: giro .7s linear infinite; }
        button { font: inherit; font-weight: 600; min-height: 48px; padding: 0 20px; border: 0; border-radius: 10px; background: #7B1E3A; color: #fff; }
        @keyframes giro { to { transform: rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) { .giro { animation-duration: 1.6s; } }
    </style>
</head>
<body>
    <main>
        <div class="giro" aria-hidden="true"></div>
        <p>Abriendo el formulario de pago seguro…</p>
        <form id="webpayForm" method="POST" action="{{ $url }}">
            <input type="hidden" name="token_ws" value="{{ $token }}">
            <noscript><button type="submit">Continuar a Webpay</button></noscript>
        </form>
    </main>
    <script>document.getElementById('webpayForm').submit();</script>
</body>
</html>
