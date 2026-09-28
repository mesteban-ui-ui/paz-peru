<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Actas como documento guardado (no solo un borrador en el navegador).
 *
 * Una acta guarda una "foto" de lo entregado (producto, unidad, cantidad),
 * así se puede reimprimir igual aunque el inventario cambie después.
 * Son tablas ÚNICAS con proyecto_id: no se crean tablas por proyecto.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('actas')) {
            Schema::create('actas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('proyecto_id')->constrained('proyectos')->cascadeOnDelete();

                $table->unsignedSmallInteger('anio');
                $table->unsignedInteger('numero');
                $table->string('n_acta', 50);          // Ej.: "AE - 12 - 2026"

                $table->date('fecha');
                $table->time('hora')->nullable();

                $table->string('nombre', 150);         // Quien recibe
                $table->string('dni', 15)->nullable();
                $table->string('lugar', 150);
                $table->string('distrito', 150);

                // personal | comunidad | capacitacion | operativo
                $table->string('tipo_uso', 20)->nullable();

                $table->string('estado', 15)->default('emitida'); // emitida | anulada
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                // Numeración atómica: no se repite número por proyecto y año.
                $table->unique(['proyecto_id', 'anio', 'numero']);
                $table->unique(['proyecto_id', 'n_acta']);
            });
        }

        if (! Schema::hasTable('acta_items')) {
            Schema::create('acta_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('acta_id')->constrained('actas')->cascadeOnDelete();
                $table->unsignedSmallInteger('orden')->default(0);
                $table->string('producto', 255);
                $table->string('um', 30)->nullable();
                $table->decimal('cantidad', 12, 2);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('acta_items');
        Schema::dropIfExists('actas');
    }
};
