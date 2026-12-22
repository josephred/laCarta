<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Carta enriquecida (§5.2 extendido):
 * - descripcion_detallada: texto largo del ítem, mostrado en el modal de detalle del cliente.
 *   (`descripcion` sigue siendo la descripción breve visible en el listado.)
 * - menu_item_imagenes: varias imágenes por ítem, ordenadas. `url` apunta a un archivo subido
 *   (disco public) o a una URL externa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->text('descripcion_detallada')->nullable()->after('descripcion');
        });

        Schema::create('menu_item_imagenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained('menu_items')->cascadeOnDelete();
            $table->string('url');
            $table->string('ruta')->nullable();      // path en el disco si es archivo subido (para borrarlo)
            $table->unsignedInteger('orden')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'menu_item_id', 'orden']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_item_imagenes');

        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn('descripcion_detallada');
        });
    }
};
