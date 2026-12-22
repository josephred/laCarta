<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * sesiones_mesa — participación de un dispositivo/cliente en una cuenta. §5.3, §8.
 * El `token` opaco autoriza pedir SOLO sobre su cuenta (evita pedir en otra mesa).
 * cliente_id NULL = comensal invitado (sin login social).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sesiones_mesa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('cuenta_id')->constrained('cuentas')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('token', 64)->unique();           // opaco, entregado al dispositivo
            $table->string('nombre_display')->nullable();    // "Aarón", para diferenciar comensales
            $table->enum('estado', ['activa', 'expirada', 'cerrada'])->default('activa');
            $table->timestamp('expira_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'cuenta_id']);
            $table->index(['estado', 'expira_at']);           // barrido de expiración
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sesiones_mesa');
    }
};
