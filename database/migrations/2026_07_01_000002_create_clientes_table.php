<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * clientes — identidad GLOBAL de comensal (SIN tenant_id).
 * Un cliente registrado se reconoce en cualquier restaurante (§6 punto 7, §7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('email')->nullable()->unique();   // puede faltar según proveedor social
            $table->string('avatar_url')->nullable();
            $table->string('telefono')->nullable();
            $table->enum('estado', ['activo', 'bloqueado'])->default('activo');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clientes');
    }
};
