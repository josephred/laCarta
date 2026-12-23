<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Cliente;
use App\Http\Controllers\Webhook;
use App\Models\Tenant;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 (prefijo api/v1 definido en bootstrap/app.php)
|--------------------------------------------------------------------------
*/

// --- Cliente: apertura de mesa por token QR (público) (§8, §9.1) ---
Route::get('/m/{token}', [Cliente\MesaController::class, 'abrir']);

// --- Cliente: requiere token de sesión de mesa (X-Sesion-Mesa) ---
Route::middleware('sesion.mesa')->group(function () {
    Route::get('/carta', [Cliente\CartaController::class, 'index']);
    Route::get('/cuenta', [Cliente\CuentaController::class, 'show']);
    Route::post('/cuenta/solicitar-pago', [Cliente\CuentaController::class, 'solicitarPago']);
    Route::post('/pedidos', [Cliente\PedidoController::class, 'store']);
    Route::post('/pagos', [Cliente\PagoController::class, 'store']);
    Route::get('/eventos', [Cliente\EventoController::class, 'index']);
    // Timbre / mensaje directo al mozo (§13).
    Route::post('/llamadas', [Cliente\LlamadaController::class, 'store']);
});

// --- Webhooks de pasarela (público; firma verificada en producción) (§11) ---
Route::post('/webhooks/mercadopago/{pago?}', [Webhook\MercadoPagoController::class, 'handle']);

// --- Panel gestor (JWT) (§9.2) ---
Route::prefix('admin')->group(function () {
    Route::post('/login', [Admin\AuthController::class, 'login']);

    // Alta self-service de un restaurante (público). Throttle estricto por abuso (§8).
    Route::post('/registro', [Admin\RegistroController::class, 'store'])->middleware('throttle:10,1');

    Route::middleware('admin.jwt')->group(function () {
        Route::get('/me', [Admin\AuthController::class, 'me']);

        // Operación de sala/cocina: admin_restaurante + staff.
        Route::middleware('rol:admin_restaurante,staff')->group(function () {
            Route::get('/mesas', [Admin\TableroController::class, 'mesas']);
            Route::get('/mesas/{mesaId}/cuenta', [Admin\TableroController::class, 'cuenta']);
            Route::patch('/pedidos/{id}', [Admin\PedidoController::class, 'update']);
            Route::patch('/items-pedido/{id}', [Admin\ItemPedidoController::class, 'update']);
            Route::get('/cocina', [Admin\CocinaController::class, 'index']);   // KDS (§13)
            Route::post('/cuentas/{id}/cerrar', [Admin\CuentaController::class, 'cerrar']);
            Route::post('/cuentas/{id}/cobrar-efectivo', [Admin\CuentaController::class, 'cobrarEfectivo']);
            Route::get('/eventos', [Admin\EventoController::class, 'index']);

            // Módulo del garzón: mis mesas + llamadas/mensajes en tiempo real (§13).
            Route::get('/mis-mesas', [Admin\MozoController::class, 'misMesas']);
            Route::get('/llamadas', [Admin\MozoController::class, 'llamadas']);
            Route::post('/llamadas/{id}/atender', [Admin\MozoController::class, 'atender']);
        });

        // Configuración: solo admin_restaurante.
        Route::middleware('rol:admin_restaurante')->group(function () {
            Route::get('/categorias', [Admin\CategoriaController::class, 'index']);
            Route::post('/categorias', [Admin\CategoriaController::class, 'store']);
            Route::post('/categorias/reordenar', [Admin\CategoriaController::class, 'reordenar']);
            Route::put('/categorias/{id}', [Admin\CategoriaController::class, 'update']);
            Route::delete('/categorias/{id}', [Admin\CategoriaController::class, 'destroy']);

            Route::get('/menu-items', [Admin\MenuItemController::class, 'index']);
            Route::post('/menu-items', [Admin\MenuItemController::class, 'store']);
            Route::put('/menu-items/{id}', [Admin\MenuItemController::class, 'update']);
            Route::delete('/menu-items/{id}', [Admin\MenuItemController::class, 'destroy']);
            Route::post('/menu-items/{id}/imagenes', [Admin\MenuItemController::class, 'subirImagen']);
            Route::delete('/menu-items/{id}/imagenes/{imagenId}', [Admin\MenuItemController::class, 'eliminarImagen']);

            Route::get('/mesas-admin', [Admin\MesaAdminController::class, 'index']);
            Route::post('/mesas-admin', [Admin\MesaAdminController::class, 'store']);
            Route::put('/mesas-admin/{id}', [Admin\MesaAdminController::class, 'update']);
            Route::delete('/mesas-admin/{id}', [Admin\MesaAdminController::class, 'destroy']);
            Route::post('/mesas-admin/{id}/regenerar-qr', [Admin\MesaAdminController::class, 'regenerarQr']);

            Route::get('/usuarios', [Admin\UsuarioController::class, 'index']);
            Route::post('/usuarios', [Admin\UsuarioController::class, 'store']);
            Route::put('/usuarios/{id}', [Admin\UsuarioController::class, 'update']);
            Route::delete('/usuarios/{id}', [Admin\UsuarioController::class, 'destroy']);

            // Administración de sectores/salones y asignación de garzones (§3).
            Route::get('/sectores', [Admin\SectorController::class, 'index']);
            Route::get('/garzones', [Admin\SectorController::class, 'garzones']);
            Route::post('/sectores/asignar-garzon', [Admin\SectorController::class, 'asignarGarzonSector']);
            Route::post('/sectores/renombrar', [Admin\SectorController::class, 'renombrar']);
            Route::post('/mesas-admin/{id}/asignar-garzon', [Admin\SectorController::class, 'asignarGarzonMesa']);

            Route::get('/reportes', [Admin\ReporteController::class, 'index']);

            Route::post('/config/dietary-tags', [Admin\ConfigController::class, 'updateDietaryTags']);

            // Empresa: personalización, cobros en línea y locales. Solo el dueño.
            Route::middleware('dueno')->group(function () {
                Route::get('/marca', [Admin\MarcaController::class, 'show']);
                Route::put('/marca', [Admin\MarcaController::class, 'update']);
                Route::post('/marca/{tipo}', [Admin\MarcaController::class, 'subirImagen'])->whereIn('tipo', Tenant::MARCA_IMAGENES);
                Route::delete('/marca/{tipo}', [Admin\MarcaController::class, 'eliminarImagen'])->whereIn('tipo', Tenant::MARCA_IMAGENES);

                Route::get('/cobros', [Admin\CobroController::class, 'show']);
                Route::put('/cobros', [Admin\CobroController::class, 'update']);
                Route::put('/cobros/{pasarela}', [Admin\CobroController::class, 'guardarCredenciales']);
                Route::delete('/cobros/{pasarela}', [Admin\CobroController::class, 'eliminarCredenciales']);

                Route::get('/locales', [Admin\LocalController::class, 'index']);
                Route::post('/locales', [Admin\LocalController::class, 'store']);
                Route::get('/locales/ventas', [Admin\LocalController::class, 'ventas']);
                Route::post('/locales/{id}/entrar', [Admin\LocalController::class, 'entrar']);
            });
        });
    });
});
