<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEGACY_SALIDAS = 'salidas_legacy_20261026';

    public function up(): void
    {
        $this->moverTablaSalidasAntigua();
        $this->crearTablaSalidasCentral();
        $this->prepararActas();
        $this->prepararTablasDinamicas();

        $this->migrarDatos();

        $this->agregarLlavesForaneas();
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            $this->quitarLlavesForaneas();
        }

        if (Schema::hasTable('actas')) {
            Schema::table('actas', function (Blueprint $table) {
                if (Schema::hasColumn('actas', 'acta_canonica_id')) {
                    $table->dropColumn('acta_canonica_id');
                }
                if (Schema::hasColumn('actas', 'motivo_anulacion')) {
                    $table->dropColumn('motivo_anulacion');
                }
                if (Schema::hasColumn('actas', 'vinculo_confirmado')) {
                    $table->dropColumn('vinculo_confirmado');
                }
                if (Schema::hasColumn('actas', 'vinculo_origen')) {
                    $table->dropColumn('vinculo_origen');
                }
            });
        }

        foreach ($this->tablasDinamicas() as $tabla) {
            if (Schema::hasColumn($tabla, 'salida_id')) {
                Schema::table($tabla, fn (Blueprint $table) => $table->dropColumn('salida_id'));
            }
        }

        Schema::dropIfExists('salidas');

        if (Schema::hasTable(self::LEGACY_SALIDAS)) {
            Schema::rename(self::LEGACY_SALIDAS, 'salidas');
        }
    }

    private function moverTablaSalidasAntigua(): void
    {
        if (! Schema::hasTable('salidas') || Schema::hasColumn('salidas', 'n_acta')) {
            return;
        }

        if (Schema::hasTable(self::LEGACY_SALIDAS)) {
            Schema::drop(self::LEGACY_SALIDAS);
        }

        Schema::rename('salidas', self::LEGACY_SALIDAS);
    }

    private function crearTablaSalidasCentral(): void
    {
        if (Schema::hasTable('salidas')) {
            return;
        }

        Schema::create('salidas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('proyecto_id');
            $table->string('n_acta', 50);
            $table->unsignedBigInteger('persona_id')->nullable();
            $table->string('nombre_encargado', 100)->nullable();
            $table->string('nombre', 150)->nullable();
            $table->string('nombres', 150)->nullable();
            $table->string('apellidos', 150)->nullable();
            $table->string('dni', 15)->nullable();
            $table->string('lugar', 150)->nullable();
            $table->string('distrito', 150)->nullable();
            $table->date('fecha')->nullable();
            $table->time('hora')->nullable();
            $table->string('tipo_uso', 30)->nullable();
            $table->string('estado', 30)->default('pendiente');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['proyecto_id', 'n_acta'], 'salidas_proyecto_nacta_unique');
            $table->index(['proyecto_id', 'fecha'], 'salidas_proyecto_fecha_index');
            $table->index(['proyecto_id', 'estado'], 'salidas_proyecto_estado_index');

            $table->foreign('proyecto_id', 'salidas_central_proyecto_id_foreign')
                ->references('id')->on('proyectos')->cascadeOnDelete();
            $table->foreign('persona_id', 'salidas_central_persona_id_foreign')
                ->references('id')->on('personas')->nullOnDelete();
            $table->foreign('created_by', 'salidas_central_created_by_foreign')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    private function prepararActas(): void
    {
        if (! Schema::hasTable('actas')) {
            return;
        }

        $indexes = collect(Schema::getIndexes('actas'))->pluck('name');

        if ($indexes->contains('actas_proyecto_salida_unique')) {
            Schema::table('actas', fn (Blueprint $table) => $table->dropUnique('actas_proyecto_salida_unique'));
        }

        Schema::table('actas', function (Blueprint $table) {
            if (! Schema::hasColumn('actas', 'vinculo_origen')) {
                $table->string('vinculo_origen', 20)->nullable();
            }
            if (! Schema::hasColumn('actas', 'vinculo_confirmado')) {
                $table->boolean('vinculo_confirmado')->default(false);
            }
            if (! Schema::hasColumn('actas', 'motivo_anulacion')) {
                $table->string('motivo_anulacion', 255)->nullable();
            }
            if (! Schema::hasColumn('actas', 'acta_canonica_id')) {
                $table->unsignedBigInteger('acta_canonica_id')->nullable();
            }
        });
    }

    private function prepararTablasDinamicas(): void
    {
        foreach ($this->tablasDinamicas() as $tabla) {
            if (! Schema::hasColumn($tabla, 'salida_id')) {
                Schema::table($tabla, function (Blueprint $table) {
                    $table->unsignedBigInteger('salida_id')->nullable()->index();
                });
            }
        }
    }

    private function migrarDatos(): void
    {
        if (! Schema::hasTable('actas') || ! Schema::hasTable('salidas')) {
            return;
        }

        $actasConVinculoPrevio = DB::table('actas')
            ->whereNotNull('salida_id')
            ->pluck('id');

        DB::table('actas')->update(['salida_id' => null]);

        foreach (DB::table('proyectos')->get(['id', 'nombre', 'table_suffix']) as $proyecto) {
            $suffix = $proyecto->table_suffix ?: \App\Services\Proyectos\ProyectoTablasService::suffix($proyecto->nombre);
            $tabla = 'salidas_proyecto_'.$suffix;

            if (! Schema::hasTable($tabla) || ! Schema::hasColumn($tabla, 'n_acta')) {
                continue;
            }

            $filas = DB::table($tabla)
                ->whereNotNull('n_acta')
                ->where('n_acta', '!=', '')
                ->orderBy('id')
                ->get();

            foreach ($filas->groupBy(fn ($fila) => trim((string) $fila->n_acta)) as $nActa => $items) {
                if ($nActa === '') {
                    continue;
                }

                $primero = $items->first();
                $salidaId = DB::table('salidas')
                    ->where('proyecto_id', $proyecto->id)
                    ->where('n_acta', $nActa)
                    ->value('id');

                if (! $salidaId) {
                    $salidaId = DB::table('salidas')->insertGetId([
                        'proyecto_id' => $proyecto->id,
                        'n_acta' => $nActa,
                        'persona_id' => $primero->persona_id ?? null,
                        'nombre_encargado' => $primero->nombre_encargado ?? null,
                        'nombre' => $primero->nombre ?? null,
                        'nombres' => $primero->nombres ?? null,
                        'apellidos' => $primero->apellidos ?? null,
                        'dni' => $primero->dni ?? null,
                        'lugar' => $primero->lugar ?? null,
                        'distrito' => $primero->distrito ?? null,
                        'fecha' => $primero->fecha ?? null,
                        'hora' => $primero->hora ?? null,
                        'tipo_uso' => $primero->tipo_uso ?? null,
                        'estado' => $items->every(fn ($i) => ($i->estado ?? 'pendiente') === 'aceptado') ? 'aceptado' : 'pendiente',
                        'created_at' => $primero->created_at ?? now(),
                        'updated_at' => $items->max('updated_at') ?? now(),
                    ]);
                }

                DB::table($tabla)
                    ->whereIn('id', $items->pluck('id'))
                    ->update(['salida_id' => $salidaId]);

                $partes = $this->partesActa($nActa);
                if (! $partes) {
                    continue;
                }

                $acta = DB::table('actas')
                    ->where('proyecto_id', $proyecto->id)
                    ->where('n_acta', $nActa)
                    ->first();

                if (! $acta) {
                    $actaId = DB::table('actas')->insertGetId([
                        'proyecto_id' => $proyecto->id,
                        'anio' => $partes['anio'],
                        'numero' => $partes['numero'],
                        'n_acta' => $nActa,
                        'fecha' => $primero->fecha ?? now()->toDateString(),
                        'hora' => $primero->hora ?? null,
                        'nombre' => $primero->nombre ?? ($primero->nombres ?? '').' '.($primero->apellidos ?? ''),
                        'dni' => $primero->dni ?? null,
                        'lugar' => $primero->lugar ?? '',
                        'distrito' => $primero->distrito ?? '',
                        'tipo_uso' => $primero->tipo_uso ?? null,
                        'estado' => 'emitida',
                        'salida_id' => $salidaId,
                        'vinculo_origen' => 'migracion',
                        'vinculo_confirmado' => true,
                        'created_by' => null,
                        'created_at' => $primero->created_at ?? now(),
                        'updated_at' => $items->max('updated_at') ?? now(),
                    ]);

                    foreach ($items->values() as $orden => $item) {
                        DB::table('acta_items')->insert([
                            'acta_id' => $actaId,
                            'orden' => $orden + 1,
                            'producto' => $item->producto_label ?? $item->producto ?? $item->producto_code ?? 'Producto',
                            'um' => $item->um ?? null,
                            'cantidad' => $item->cantidad ?? 0,
                            'created_at' => $item->created_at ?? now(),
                            'updated_at' => $item->updated_at ?? now(),
                        ]);
                    }
                } else {
                    DB::table('actas')->where('id', $acta->id)->update([
                        'salida_id' => $salidaId,
                        'vinculo_origen' => $acta->vinculo_origen ?: 'migracion',
                        'vinculo_confirmado' => true,
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        $this->vincularActasPrevias($actasConVinculoPrevio);
        $this->marcarActasDuplicadas();
    }

    private function vincularActasPrevias($actaIds): void
    {
        foreach ($actaIds as $actaId) {
            $acta = DB::table('actas')->where('id', $actaId)->first();
            if (! $acta) {
                continue;
            }

            $salida = DB::table('salidas')
                ->where('proyecto_id', $acta->proyecto_id)
                ->where('n_acta', $acta->n_acta)
                ->first();

            if (! $salida) {
                $salida = DB::table('salidas')
                    ->where('proyecto_id', $acta->proyecto_id)
                    ->where('fecha', $acta->fecha)
                    ->where(function ($query) use ($acta) {
                        $query->where('nombre', $acta->nombre)
                            ->orWhere('nombres', $acta->nombre)
                            ->orWhere('apellidos', $acta->nombre);
                    })
                    ->where('created_at', '<=', $acta->created_at ?? now())
                    ->orderByDesc('created_at')
                    ->first();
            }

            if ($salida) {
                DB::table('actas')->where('id', $acta->id)->update([
                    'salida_id' => $salida->id,
                    'vinculo_origen' => 'migracion',
                    'vinculo_confirmado' => false,
                ]);
            }
        }
    }

    private function marcarActasDuplicadas(): void
    {
        $actas = DB::table('actas')
            ->whereNotNull('salida_id')
            ->orderBy('id')
            ->get();

        foreach ($actas as $acta) {
            $salida = DB::table('salidas')->where('id', $acta->salida_id)->first();
            if (! $salida) {
                continue;
            }

            $canonica = DB::table('actas')
                ->where('proyecto_id', $acta->proyecto_id)
                ->where('salida_id', $acta->salida_id)
                ->where('n_acta', $salida->n_acta)
                ->where('id', '!=', $acta->id)
                ->first();

            if ($canonica) {
                DB::table('actas')->where('id', $acta->id)->update([
                    'estado' => 'anulada',
                    'acta_canonica_id' => $canonica->id,
                    'motivo_anulacion' => 'Duplicado de '.$canonica->n_acta,
                    'vinculo_confirmado' => false,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function agregarLlavesForaneas(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        if (Schema::hasTable('actas') && Schema::hasColumn('actas', 'salida_id')) {
            Schema::table('actas', function (Blueprint $table) {
                $table->foreign('salida_id', 'actas_salida_id_foreign')
                    ->references('id')->on('salidas')
                    ->restrictOnDelete();
            });
        }

        if (Schema::hasTable('actas') && Schema::hasColumn('actas', 'acta_canonica_id')) {
            Schema::table('actas', function (Blueprint $table) {
                $table->foreign('acta_canonica_id', 'actas_acta_canonica_id_foreign')
                    ->references('id')->on('actas')
                    ->nullOnDelete();
            });
        }

        foreach ($this->tablasDinamicas() as $tabla) {
            if (! Schema::hasColumn($tabla, 'salida_id')) {
                continue;
            }

            Schema::table($tabla, function (Blueprint $table) use ($tabla) {
                $table->foreign('salida_id', $tabla.'_salida_id_foreign')
                    ->references('id')->on('salidas')
                    ->restrictOnDelete();
            });
        }
    }

    private function quitarLlavesForaneas(): void
    {
        if (Schema::hasTable('actas')) {
            try {
                Schema::table('actas', fn (Blueprint $table) => $table->dropForeign('actas_salida_id_foreign'));
            } catch (\Throwable $e) {
            }
            try {
                Schema::table('actas', fn (Blueprint $table) => $table->dropForeign('actas_acta_canonica_id_foreign'));
            } catch (\Throwable $e) {
            }
        }

        foreach ($this->tablasDinamicas() as $tabla) {
            try {
                Schema::table($tabla, fn (Blueprint $table) => $table->dropForeign($tabla.'_salida_id_foreign'));
            } catch (\Throwable $e) {
            }
        }
    }

    private function tablasDinamicas(): array
    {
        if (DB::getDriverName() === 'sqlite') {
            return collect(DB::select("select name from sqlite_master where type = 'table' and name like 'salidas_proyecto_%'"))
                ->pluck('name')
                ->all();
        }

        return collect(DB::select('SHOW TABLES'))
            ->map(fn ($fila) => array_values((array) $fila)[0])
            ->filter(fn ($tabla) => str_starts_with($tabla, 'salidas_proyecto_'))
            ->values()
            ->all();
    }

    private function partesActa(string $nActa): ?array
    {
        if (! preg_match('/^AE\s*-\s*(\d+)\s*-\s*(\d{4})$/', trim($nActa), $m)) {
            return null;
        }

        return [
            'anio' => (int) $m[2],
            'numero' => (int) $m[1],
        ];
    }
};
