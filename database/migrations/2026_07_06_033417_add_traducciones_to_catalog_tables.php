<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('categorias', function (Blueprint $table) {
            $table->json('traducciones')->nullable()->after('orden');
        });
        Schema::table('menu_items', function (Blueprint $table) {
            $table->json('traducciones')->nullable()->after('alergenos');
        });
        Schema::table('modificador_grupos', function (Blueprint $table) {
            $table->json('traducciones')->nullable()->after('tipo');
        });
        Schema::table('modificador_opciones', function (Blueprint $table) {
            $table->json('traducciones')->nullable()->after('precio_extra');
        });
    }

    public function down(): void
    {
        Schema::table('categorias', function (Blueprint $table) {
            $table->dropColumn('traducciones');
        });
        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn('traducciones');
        });
        Schema::table('modificador_grupos', function (Blueprint $table) {
            $table->dropColumn('traducciones');
        });
        Schema::table('modificador_opciones', function (Blueprint $table) {
            $table->dropColumn('traducciones');
        });
    }
};
