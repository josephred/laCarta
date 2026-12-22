<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CredencialPago;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Cobro en línea e impuesto del local. Solo el dueño: cambiar estas credenciales cambia
 * a qué cuenta llega el dinero. Las claves guardadas nunca se devuelven, solo su final.
 */
class CobroController extends Controller
{
    /** Campos que pide cada pasarela; `secreto` no se muestra al escribirlo. */
    public const PASARELAS = [
        'mercadopago' => ['nombre' => 'Mercado Pago', 'campos' => [
            'access_token' => ['etiqueta' => 'Access Token de producción', 'secreto' => true],
        ]],
        'webpay' => ['nombre' => 'Webpay', 'campos' => [
            'commerce_code' => ['etiqueta' => 'Código de comercio', 'secreto' => false],
            'api_key' => ['etiqueta' => 'Llave secreta (Api Key Secret)', 'secreto' => true],
        ]],
    ];

    public function __construct(protected TenantContext $ctx) {}

    public function show(): JsonResponse
    {
        return response()->json($this->estado($this->ctx->get()));
    }

    public function update(Request $request): JsonResponse
    {
        $local = $this->ctx->get();
        $data = $request->validate([
            'pasarela' => ['sometimes', Rule::in($local->pasarelas())],
            'impuesto' => ['sometimes', 'numeric', 'min:0', 'max:50'],   // porcentaje
        ]);

        $config = $local->config ?? [];
        if (isset($data['pasarela'])) {
            $config['pasarela'] = $data['pasarela'];
        }
        if (isset($data['impuesto'])) {
            $config['iva'] = round($data['impuesto'] / 100, 4);
        }
        $local->update(['config' => $config]);

        return response()->json($this->estado($local));
    }

    public function guardarCredenciales(Request $request, string $pasarela): JsonResponse
    {
        $local = $this->ctx->get();
        abort_unless(in_array($pasarela, $local->pasarelas(), true), 422, 'Esta pasarela no está disponible en tu país.');

        $datos = $request->validate($pasarela === 'webpay' ? [
            'commerce_code' => ['required', 'string', 'regex:/^\d{12}$/'],
            'api_key' => ['required', 'string', 'regex:/^[A-Za-z0-9]{32,128}$/'],
        ] : [
            'access_token' => ['required', 'string', 'max:255', 'regex:/^(APP_USR|TEST)-[A-Za-z0-9_-]+$/'],
        ], [
            'commerce_code.regex' => 'El código de comercio tiene 12 números.',
            'api_key.regex' => 'La llave secreta no tiene el formato que entrega Transbank.',
            'access_token.regex' => 'El Access Token de Mercado Pago empieza con APP_USR- o TEST-.',
        ]);

        CredencialPago::updateOrCreate(['tenant_id' => $local->id, 'pasarela' => $pasarela], ['datos' => $datos]);

        return response()->json($this->estado($local));
    }

    public function eliminarCredenciales(string $pasarela): JsonResponse
    {
        CredencialPago::where('pasarela', $pasarela)->delete();

        return response()->json($this->estado($this->ctx->get()));
    }

    private function estado(Tenant $local): array
    {
        $impuesto = config("paises.{$local->pais}.impuesto");

        return [
            'pasarela' => $local->pasarela(),
            'cobra_en_linea' => $local->cobraEnLinea(),
            'pais' => config("paises.{$local->pais}.nombre"),
            'impuesto' => ['nombre' => $impuesto['nombre'], 'porcentaje' => round($local->ivaRate() * 100, 2)],
            'pasarelas' => array_map(function (string $id) use ($local) {
                $datos = $local->credencial($id);

                return [
                    'id' => $id,
                    'nombre' => self::PASARELAS[$id]['nombre'],
                    'campos' => self::PASARELAS[$id]['campos'],
                    'termina_en' => $datos ? substr((string) end($datos), -4) : null,
                    'simulada' => (bool) config("services.$id.sandbox"),
                    'pruebas' => $datos !== null && ($id === 'webpay'
                        ? $datos['commerce_code'] === \App\Services\Pagos\WebpayGateway::COMERCIO_PRUEBAS
                        : str_starts_with($datos['access_token'], 'TEST-')),
                ];
            }, $local->pasarelas()),
        ];
    }
}
