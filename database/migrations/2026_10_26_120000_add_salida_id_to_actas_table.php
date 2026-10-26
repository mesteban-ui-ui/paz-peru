<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('actas') && ! Schema::hasColumn('actas', 'salida_id')) {
            Schema::table('actas', function (Blueprint $table) {
                $table->unsignedBigInteger('salida_id')->nullable();
                $table->index('salida_id');
                $table->unique(['proyecto_id', 'salida_id'], 'actas_proyecto_salida_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('actas') && Schema::hasColumn('actas', 'salida_id')) {
            Schema::table('actas', function (Blueprint $table) {
                $table->dropUnique('actas_proyecto_salida_unique');
                $table->dropIndex(['salida_id']);
                $table->dropColumn('salida_id');
            });
        }
    }
};
