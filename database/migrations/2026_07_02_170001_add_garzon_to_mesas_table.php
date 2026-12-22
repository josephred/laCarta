<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Asignación de garzón (mesero) a la mesa. usuario_id → usuarios (rol staff).
 * Se puede asignar por mesa o en bloque por sector/salón (§3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mesas', function (Blueprint $table) {
            $table->foreignId('usuario_id')->nullable()->after('sector')
                  ->constrained('usuarios')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('mesas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('usuario_id');
        });
    }
};
