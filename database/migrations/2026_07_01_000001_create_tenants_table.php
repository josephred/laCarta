<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * tenants — restaurantes de la plataforma (entidad global).
 * Ver Objetivo.md §5.1 y §6 (multi-tenant).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('slug')->unique();               // identificador público para routing por path (§6.1)
            $table->char('moneda', 3)->default('CLP');       // ISO-4217; CLP=0 decimales, ARS=2 (§5)
            $table->string('zona_horaria')->default('America/Santiago'); // IANA
            $table->string('dominio')->nullable();           // fase 2: dominio propio del restaurante
            $table->json('config')->nullable();              // impuestos, propina sugerida, branding
            $table->enum('estado', ['activo', 'suspendido'])->default('activo');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
