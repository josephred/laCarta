<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * cliente_identidades — login social (un cliente puede tener varias). §7.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cliente_identidades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->enum('proveedor', ['google', 'facebook', 'instagram', 'tiktok', 'email']);
            $table->string('proveedor_uid');                 // id del usuario en el proveedor
            $table->boolean('email_verificado')->default(false);
            $table->timestamps();

            $table->unique(['proveedor', 'proveedor_uid']);  // evita identidades duplicadas
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cliente_identidades');
    }
};
