<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * mesas — mesas físicas con token QR opaco. §5.3, §8.
 * token_qr: UUID v4 no enumerable; es lo que codifica el QR (no el id secuencial).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mesas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('nombre');                        // "Mesa 5", "Terraza 2"
            $table->uuid('token_qr')->unique();              // opaco, rotable
            $table->unsignedInteger('capacidad')->nullable();
            $table->enum('estado', ['libre', 'ocupada', 'inactiva'])->default('libre');
            $table->timestamps();

            $table->index('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mesas');
    }
};
