<?php

/*
|--------------------------------------------------------------------------
| Países habilitados
|--------------------------------------------------------------------------
| Fuente única de moneda, zona horaria, impuesto y pasarelas por país. Para sumar un país
| basta con agregarlo aquí (y su formato de moneda en public/js/lacarta-ui.js).
|
| impuesto.tasa: valor inicial; cada local la puede cambiar en el panel (config.iva), porque
|   hay regímenes especiales (p. ej. IGV reducido de restaurantes MYPE en Perú).
| impuesto.sobre_total: la tasa se aplica al precio final y no al neto (IVA de Bolivia).
|   La Ley 1733 lo separa del precio, pero a dic-2026 faltaba el decreto que fija desde cuándo.
| pasarelas: vacío = solo efectivo. Mercado Pago no opera en Bolivia ni Venezuela; Webpay, solo en Chile.
*/

return [
    'CL' => ['nombre' => 'Chile', 'moneda' => 'CLP', 'zona' => 'America/Santiago',
        'impuesto' => ['nombre' => 'IVA', 'tasa' => 0.19], 'pasarelas' => ['mercadopago', 'webpay']],
    'AR' => ['nombre' => 'Argentina', 'moneda' => 'ARS', 'zona' => 'America/Argentina/Buenos_Aires',
        'impuesto' => ['nombre' => 'IVA', 'tasa' => 0.21], 'pasarelas' => ['mercadopago']],
    'PE' => ['nombre' => 'Perú', 'moneda' => 'PEN', 'zona' => 'America/Lima',
        'impuesto' => ['nombre' => 'IGV', 'tasa' => 0.18], 'pasarelas' => ['mercadopago']],
    'CO' => ['nombre' => 'Colombia', 'moneda' => 'COP', 'zona' => 'America/Bogota',
        'impuesto' => ['nombre' => 'Impuesto al consumo', 'tasa' => 0.08], 'pasarelas' => ['mercadopago']],
    'BO' => ['nombre' => 'Bolivia', 'moneda' => 'BOB', 'zona' => 'America/La_Paz',
        'impuesto' => ['nombre' => 'IVA', 'tasa' => 0.13, 'sobre_total' => true], 'pasarelas' => []],
    'VE' => ['nombre' => 'Venezuela', 'moneda' => 'VES', 'zona' => 'America/Caracas',
        'impuesto' => ['nombre' => 'IVA', 'tasa' => 0.16], 'pasarelas' => []],
];
