<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * eventos — cola append-only para tiempo real por POLLING con cursor. §5.6, §10.
 * El panel consulta `WHERE tenant_id = ? AND id > :cursor`. Sin updated_at (no se modifican).
 * La misma tabla alimenta la migración futura a Pusher/Echo sin cambiar la lógica.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eventos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('mesa_id')->nullable()->constrained('mesas')->nullOnDelete();
            $table->foreignId('cuenta_id')->nullable()->constrained('cuentas')->nullOnDelete();
            $table->string('tipo');                          // pedido.creado, pedido.estado, cuenta.cerrada, pago.aprobado
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index(['tenant_id', 'id']);              // cursor por tenant (panel)
            $table->index(['tenant_id', 'cuenta_id', 'id']); // cursor por cuenta (cliente)
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eventos');
    }
};
