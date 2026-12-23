@php
    $estado = $pago?->estado;
    $cuenta = $pago?->cuenta;
    $saldada = $cuenta?->estado === 'pagada';
    [$titulo, $texto] = match (true) {
        ! $pago => ['No encontramos este pago', 'Vuelve a escanear el QR de tu mesa y revisa la cuenta.'],
        $estado === 'aprobado' && $saldada => ['Pago aprobado', 'La cuenta quedó pagada. ¡Gracias por tu visita!'],
        $estado === 'aprobado' => ['Pago aprobado', 'Tu parte quedó pagada. La mesa todavía tiene un saldo pendiente.'],
        $estado === 'rechazado' => ['El pago no se realizó', 'No se hizo ningún cobro. Puedes intentarlo otra vez o pedirle al mozo que te cobre.'],
        default => ['Estamos confirmando tu pago', 'Todavía no recibimos la respuesta de Webpay. Recarga esta página en un momento y no pagues de nuevo hasta verla.'],
    };
    $d = $pago?->payload ?? [];
    $datos = $estado === 'aprobado' ? array_filter([
        'Comercio' => $pago->tenant->nombre,
        'Monto' => '$'.number_format($pago->monto, 0, ',', '.').' CLP',
        'Orden' => $d['buy_order'] ?? null,
        'Autorización' => $d['authorization_code'] ?? null,
        'Tarjeta' => isset($d['card_detail']['card_number']) ? 'Terminada en '.$d['card_detail']['card_number'] : null,
        'Tipo' => match ($d['payment_type_code'] ?? null) { null => null, 'VD' => 'Débito', 'VP' => 'Prepago', default => 'Crédito' },
        'Cuotas' => ($d['installments_number'] ?? 0) > 0 ? $d['installments_number'] : null,
        'Fecha' => $pago->updated_at->timezone($pago->tenant->zona_horaria)->format('d-m-Y H:i'),
    ]) : [];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $titulo }}</title>
    @include('partials.theme')
</head>
<body>
    <main class="lc-auth">
        <div class="lc-auth__in">
            @if ($logo = $pago?->tenant->marca()['logo'])
                <img class="lc-logo lc-logo--lg" src="{{ $logo }}" alt="{{ $pago->tenant->nombre }}" style="margin-bottom:24px" onerror="this.remove()">
            @endif
            <h1 class="lc-auth__logo">{{ $titulo }}</h1>
            <p class="lc-auth__sub">{{ $texto }}</p>
            @foreach ($datos as $nombre => $valor)
                <div class="lc-meta"><span>{{ $nombre }}</span><span>{{ $valor }}</span></div>
            @endforeach
            @if ($pago && ! in_array($estado, ['aprobado', 'rechazado']))
                <button type="button" class="lc-btn lc-btn--lg lc-btn--block" onclick="location.reload()">Recargar</button>
            @elseif ($cuenta && ! $saldada)
                <a class="lc-btn lc-btn--lg lc-btn--block" href="{{ url('/m/'.$cuenta->mesa->token_qr) }}">Volver a la mesa</a>
            @endif
        </div>
    </main>
</body>
</html>
