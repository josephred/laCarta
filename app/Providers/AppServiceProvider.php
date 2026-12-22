<?php

namespace App\Providers;

use App\Services\Pagos\MercadoPagoGateway;
use App\Services\Pagos\PasarelaPago;
use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Contexto de tenant por petición (§6).
        $this->app->singleton(TenantContext::class);

        // Pasarela de pago: dinámica según configuración del tenant (§11).
        $this->app->bind(PasarelaPago::class, function ($app) {
            $context = $app->make(TenantContext::class);
            $tenant = $context->get();
            if ($tenant && ($tenant->config['pasarela'] ?? '') === 'webpay') {
                return $app->make(\App\Services\Pagos\WebpayGateway::class);
            }
            return $app->make(MercadoPagoGateway::class);
        });
    }

    public function boot(): void
    {
        // Compatibilidad con índices utf8mb4 en MySQL/MariaDB de hostings compartidos.
        Schema::defaultStringLength(191);

        if (! $this->app->runningUnitTests() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Límite de peticiones para la API (§8, seguridad).
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        // Providers sociales de la comunidad (Instagram/TikTok). Google/Facebook son nativos (§7).
        Event::listen(function (SocialiteWasCalled $event) {
            $event->extendSocialite('instagram', \SocialiteProviders\Instagram\Provider::class);
            $event->extendSocialite('tiktok', \SocialiteProviders\TikTok\Provider::class);
        });
    }
}
