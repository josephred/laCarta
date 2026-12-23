<?php

use App\Http\Controllers\Auth\AuthSocialController;
use App\Http\Controllers\Cliente\MesaController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// Redirección de cortesía a la vista del panel.
Route::get('/', fn () => redirect('/panel'));

// Fallback para archivos públicos en hostings sin symlinks (`storage:link`).
Route::get('/storage/{path}', function (string $path) {
    abort_if(str_contains($path, '..'), 404);
    $disk = Storage::disk('public');
    abort_unless($disk->exists($path), 404);

    return $disk->response($path);
})->where('path', '.*');

// Login social del cliente (OAuth, §7). Rutas web (usan sesión para el round-trip).
Route::get('/auth/{proveedor}/redirect', [AuthSocialController::class, 'redirect'])->name('social.redirect');
Route::get('/auth/{proveedor}/callback', [AuthSocialController::class, 'callback'])->name('social.callback');

// Vista del cliente (móvil). El JS usa el token para llamar a /api/v1/m/{token}.
Route::get('/m/{token}', [MesaController::class, 'vista'])
    ->where('token', '[A-Za-z0-9\-]+');

// Página de pago simulado (solo desarrollo / MP_SANDBOX / WEBPAY_SANDBOX).
Route::get('/pago-simulado/{pago}', function (int $pagoId) {
    $pago = \App\Models\Pago::findOrFail($pagoId);
    return view('pago-simulado', ['pago' => $pago]);
});

// Redirecciones y callbacks de Transbank Webpay
Route::get('/webpay/redirect/{token}', [App\Http\Controllers\Webhook\WebpayController::class, 'redirect'])->name('webpay.redirect');
Route::match(['get', 'post'], '/webpay/callback', [App\Http\Controllers\Webhook\WebpayController::class, 'handleCallback'])->name('webpay.callback');

// Panel gestor (SPA simple servida por Blade).
Route::get('/panel/{any?}', fn () => view('admin.panel'))->where('any', '.*');
