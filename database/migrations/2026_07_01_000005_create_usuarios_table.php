<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * usuarios — personal de la plataforma: superadmin / admin_restaurante / staff. §3, §5.1.
 * NOTA: la columna se llama `password_hash` (spec). El modelo Authenticatable debe
 *       sobreescribir getAuthPassword() para devolver $this->password_hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usuarios', function (Blueprint $table) {
            $table->id();
            // NULL = superadmin (plataforma); resto pertenece a un tenant.
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->enum('rol', ['superadmin', 'admin_restaurante', 'staff']);
            $table->string('nombre');
            $table->string('email')->unique();
            $table->string('password_hash');                 // argon2/bcrypt
            $table->enum('estado', ['activo', 'inactivo'])->default('activo');
            $table->rememberToken();
            $table->timestamps();

            $table->index(['tenant_id', 'rol']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usuarios');
    }
};
