<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * llamadas_mesa — el comensal llama al mozo (timbre) o le envía un mensaje directo desde la mesa.
 * El mozo asignado (usuario_id, si lo hay) las ve en su módulo con alerta sonora. §3, §13.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('llamadas_mesa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('mesa_id')->constrained('mesas')->cascadeOnDelete();
            $table->foreignId('cuenta_id')->nullable()->constrained('cuentas')->nullOnDelete();
            $table->foreignId('sesion_mesa_id')->nullable()->constrained('sesiones_mesa')->nullOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete(); // garzón objetivo
            $table->enum('tipo', ['timbre', 'mensaje'])->default('timbre');
            $table->text('mensaje')->nullable();
            $table->enum('estado', ['pendiente', 'atendida'])->default('pendiente');
            $table->timestamp('atendida_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'estado']);
            $table->index(['tenant_id', 'mesa_id']);
            $table->index(['tenant_id', 'usuario_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('llamadas_mesa');
    }
};
