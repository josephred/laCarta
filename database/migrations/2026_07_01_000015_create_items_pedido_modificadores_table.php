<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * items_pedido_modificadores — modificadores aplicados a una línea de pedido, con snapshot. §5.4.
 * Se añade tenant_id por defensa en profundidad (§6: tenant_id en todas las tablas de negocio).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items_pedido_modificadores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('item_pedido_id')->constrained('items_pedido')->cascadeOnDelete();
            $table->foreignId('modificador_opcion_id')->nullable()
                  ->constrained('modificador_opciones')->nullOnDelete();
            $table->string('nombre_snapshot');
            $table->unsignedBigInteger('precio_extra')->default(0); // snapshot
            $table->timestamps();

            $table->index(['tenant_id', 'item_pedido_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items_pedido_modificadores');
    }
};
