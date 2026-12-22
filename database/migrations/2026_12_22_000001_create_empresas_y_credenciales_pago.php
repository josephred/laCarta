<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * empresas — dueño de uno o varios locales (tenants).
 *   usuarios.empresa_id NOT NULL ⇒ es dueño: entra a todos los locales de esa empresa.
 * credenciales_pago — cuenta de cobro propia de cada local, cifrada con la APP_KEY.
 *   No van en tenants.config porque ese JSON se envía al navegador del comensal.
 * tenants.pais — define moneda, impuesto y pasarelas disponibles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empresas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->timestamps();
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable()->after('id')->constrained('empresas')->nullOnDelete();
            $table->char('pais', 2)->default('CL')->after('slug');   // clave de config/paises.php
        });
        DB::table('tenants')->where('moneda', 'ARS')->update(['pais' => 'AR']);

        Schema::table('usuarios', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable()->after('tenant_id')->constrained('empresas')->nullOnDelete();
        });

        Schema::create('credenciales_pago', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->enum('pasarela', ['mercadopago', 'webpay']);
            $table->text('datos');                           // JSON cifrado; nunca se devuelve por la API
            $table->timestamps();

            $table->unique(['tenant_id', 'pasarela']);
        });

        // Locales existentes: cada uno pasa a ser su propia empresa y su primer administrador, el dueño.
        foreach (DB::table('tenants')->orderBy('id')->get(['id', 'nombre']) as $tenant) {
            $empresaId = DB::table('empresas')->insertGetId([
                'nombre' => $tenant->nombre, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('tenants')->where('id', $tenant->id)->update(['empresa_id' => $empresaId]);

            $dueno = DB::table('usuarios')->where('tenant_id', $tenant->id)
                ->where('rol', 'admin_restaurante')->where('estado', 'activo')->orderBy('id')->value('id');
            if ($dueno) {
                DB::table('usuarios')->where('id', $dueno)->update(['empresa_id' => $empresaId]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('credenciales_pago');
        Schema::table('usuarios', fn (Blueprint $table) => $table->dropConstrainedForeignId('empresa_id'));
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('empresa_id');
            $table->dropColumn('pais');
        });
        Schema::dropIfExists('empresas');
    }
};
