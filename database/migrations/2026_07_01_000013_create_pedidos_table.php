<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * pedidos — cada envío de pedido queda asociado a la cuenta de la mesa. §5.4, §12.
 * idempotency_key: evita duplicar pedidos ante reintentos de red (§12). Único por tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('cuenta_id')->constrained('cuentas')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('sesion_mesa_id')->nullable()->constrained('sesiones_mesa')->nullOnDelete();
            $table->enum('estado', ['recibido', 'en_preparacion', 'listo', 'servido', 'cancelado'])
                  ->default('recibido');
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->text('notas')->nullable();
            $table->string('idempotency_key')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'idempotency_key']);
            $table->index(['tenant_id', 'cuenta_id']);
            $table->index(['tenant_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pedidos');
    }
};
