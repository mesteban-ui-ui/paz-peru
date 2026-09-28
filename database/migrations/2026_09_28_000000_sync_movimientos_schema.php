<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sincroniza la tabla `movimientos` con lo que el modelo Movimiento ya usa
 * (comentario, pendientes y su vinculación). Esas columnas existen en tu base
 * actual (datospazperu.sql) pero NO estaban en ninguna migración, así que una
 * instalación limpia con `php artisan migrate` fallaba al guardar movimientos.
 *
 * Es idempotente: si la columna ya existe, no hace nada. Se puede ejecutar
 * tanto en tu base actual como en una base nueva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimientos', function (Blueprint $table) {
            if (! Schema::hasColumn('movimientos', 'comentario')) {
                $table->text('comentario')->nullable()->after('descripcion');
            }

            if (! Schema::hasColumn('movimientos', 'es_pendiente')) {
                $table->boolean('es_pendiente')->default(false);
            }

            if (! Schema::hasColumn('movimientos', 'pendiente_saldado')) {
                $table->boolean('pendiente_saldado')->default(false);
            }

            if (! Schema::hasColumn('movimientos', 'movimiento_saldante_id')) {
                $table->foreignId('movimiento_saldante_id')
                    ->nullable()
                    ->constrained('movimientos')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('movimientos', 'movimiento_pendiente_id')) {
                $table->foreignId('movimiento_pendiente_id')
                    ->nullable()
                    ->constrained('movimientos')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        // Intencionalmente vacío: estas columnas pertenecen al esquema real
        // en producción y no deben borrarse al revertir.
    }
};
