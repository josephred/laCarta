<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * cuentas — sesión de consumo de una mesa. Una mesa tiene muchas cuentas en el tiempo. §5.3, §12.
 * Importes en entero (unidad mínima de la moneda). total = subtotal + impuestos + propina - descuento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cuentas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('mesa_id')->constrained('mesas')->cascadeOnDelete();
            $table->string('codigo');                        // código público corto del ticket
            $table->enum('estado', ['abierta', 'solicita_pago', 'cerrada', 'pagada', 'cancelada'])
                  ->default('abierta');
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('impuestos')->default(0);
            $table->unsignedBigInteger('propina')->default(0);
            $table->unsignedBigInteger('descuento')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->char('moneda', 3);                       // copiada del tenant al abrir
            $table->timestamp('abierta_at')->nullable();
            $table->timestamp('cerrada_at')->nullable();
            $table->timestamps();

            // Regla de negocio: máximo UNA cuenta 'abierta' por mesa.
            // Se garantiza en CuentaService::obtenerOAbrir() con SELECT ... FOR UPDATE dentro de
            // una transacción (§12). No se usa columna generada + índice único parcial porque MySQL
            // (incl. cPanel compartido) no admite un FK con ON DELETE CASCADE sobre la columna base
            // de una columna generada (error 1215); el candado a nivel de servicio es portable.
            $table->index(['tenant_id', 'estado']);
            $table->index(['tenant_id', 'mesa_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cuentas');
    }
};
