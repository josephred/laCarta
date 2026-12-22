<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * pagos — cobros de una cuenta. §5.5, §11.
 * MVP: metodo = mercadopago | efectivo. 'webpay' queda reservado para fase 2 sin migrar esquema.
 * NUNCA se almacenan datos de tarjeta (checkout hospedado, PCI). Solo referencias.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('cuenta_id')->constrained('cuentas')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->enum('metodo', ['mercadopago', 'webpay', 'efectivo']);
            $table->string('proveedor_pago_id')->nullable(); // id de la transacción en la pasarela
            $table->unsignedBigInteger('monto');
            $table->char('moneda', 3);
            $table->enum('estado', ['pendiente', 'aprobado', 'rechazado', 'reembolsado'])
                  ->default('pendiente');
            $table->json('payload')->nullable();             // respuesta cruda de la pasarela
            $table->timestamps();

            $table->index(['tenant_id', 'cuenta_id']);
            $table->index('proveedor_pago_id');              // conciliación por id de pasarela
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos');
    }
};
