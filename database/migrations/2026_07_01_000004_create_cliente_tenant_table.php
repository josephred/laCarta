<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * cliente_tenant — relación cliente↔restaurante (visitas / fidelización). §5.1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cliente_tenant', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->timestamp('primera_visita')->nullable();
            $table->unsignedInteger('num_visitas')->default(0);
            $table->timestamps();

            $table->unique(['cliente_id', 'tenant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cliente_tenant');
    }
};
