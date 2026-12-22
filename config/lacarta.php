<?php

/*
|--------------------------------------------------------------------------
| Configuración de negocio de lacarta
|--------------------------------------------------------------------------
| Valores por defecto de plataforma. Cada tenant puede sobreescribir
| impuestos/propina en tenants.config (JSON). Ver Objetivo.md §11, §12, §14.
*/

return [

    // IVA por defecto si el tenant no define uno propio (Chile 19%, Argentina 21%).
    'iva_por_defecto' => (float) env('LACARTA_IVA', 0.19),

    // Opciones de propina sugerida (porcentajes) mostradas al pagar.
    'propina_opciones' => [0, 0.10, 0.15],

    // Vigencia del token de sesión de mesa (horas). Al cerrar la cuenta también caduca.
    'sesion_mesa_horas' => (int) env('LACARTA_SESION_HORAS', 3),

    // Cadencia de polling sugerida al frontend (segundos). §10.
    'polling' => [
        'activo' => 3,
        'inactivo' => 10,
    ],

    // Vigencia del JWT del panel gestor (minutos).
    'jwt_ttl_min' => (int) env('LACARTA_JWT_TTL', 480),
];
