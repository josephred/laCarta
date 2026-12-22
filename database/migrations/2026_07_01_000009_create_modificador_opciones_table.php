<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * modificador_opciones — opciones concretas de un grupo (p. ej. "Grande +$500"). §5.2.
 * precio_extra: entero en unidad mínima de la moneda del tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modificador_opciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('grupo_id')->constrained('modificador_grupos')->cascadeOnDelete();
            $table->string('nombre');
            $table->unsignedBigInteger('precio_extra')->default(0);
            $table->boolean('disponible')->default(true);
            $table->unsignedInteger('orden')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'grupo_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modificador_opciones');
    }
};
