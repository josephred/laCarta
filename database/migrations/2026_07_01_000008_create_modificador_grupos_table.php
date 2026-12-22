<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * modificador_grupos — grupos de opciones de un ítem (p. ej. "Tamaño", "Sin ingredientes"). §5.2.
 * tipo: unico = elige 1; multiple = elige varios (acotado por min/max).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modificador_grupos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained('menu_items')->cascadeOnDelete();
            $table->string('nombre');
            $table->enum('tipo', ['unico', 'multiple'])->default('unico');
            $table->unsignedInteger('min')->default(0);
            $table->unsignedInteger('max')->nullable();
            $table->boolean('obligatorio')->default(false);
            $table->unsignedInteger('orden')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'menu_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modificador_grupos');
    }
};
