<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * menu_items — platos/bebidas/postres. §5.2.
 * precio: entero en la unidad mínima ISO-4217 del tenant (CLP=peso, ARS=centavo). Nunca flotante.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('categoria_id')->constrained('categorias')->cascadeOnDelete();
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->unsignedBigInteger('precio');
            $table->string('imagen_url')->nullable();
            $table->boolean('disponible')->default(true);    // corte rápido de disponibilidad
            $table->integer('stock')->nullable();            // NULL = sin control de stock
            $table->json('alergenos')->nullable();
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('activo')->default(true);        // baja lógica (preserva historial de pedidos)
            $table->timestamps();

            $table->index(['tenant_id', 'categoria_id']);
            $table->index(['tenant_id', 'activo', 'disponible']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
