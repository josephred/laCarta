<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * items_pedido — líneas de un pedido con SNAPSHOT de nombre y precio. §5.4, §12.
 * Los snapshots preservan el precio histórico aunque cambie la carta.
 * menu_item_id con restrictOnDelete: no se borra un ítem con historial (usar activo=false).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items_pedido', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained('menu_items')->restrictOnDelete();
            $table->string('nombre_snapshot');
            $table->unsignedInteger('cantidad');
            $table->unsignedBigInteger('precio_unitario');   // snapshot
            $table->unsignedBigInteger('precio_total');      // precio_unitario * cantidad + modificadores
            $table->text('notas')->nullable();
            $table->enum('estado_cocina', ['pendiente', 'preparando', 'listo', 'servido'])
                  ->default('pendiente');                    // KDS (§13)
            $table->timestamps();

            $table->index(['tenant_id', 'pedido_id']);
            $table->index(['tenant_id', 'estado_cocina']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items_pedido');
    }
};
