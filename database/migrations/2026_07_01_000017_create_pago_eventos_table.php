<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * pago_eventos — log de webhooks de la pasarela (auditoría y conciliación). §5.5, §11.
 * firma_valida: resultado de verificar la firma del webhook antes de actuar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pago_eventos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('pago_id')->constrained('pagos')->cascadeOnDelete();
            $table->string('proveedor');                     // mercadopago | webpay
            $table->string('tipo_evento');
            $table->json('payload')->nullable();
            $table->boolean('firma_valida')->default(false);
            $table->timestamp('recibido_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'pago_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pago_eventos');
    }
};
