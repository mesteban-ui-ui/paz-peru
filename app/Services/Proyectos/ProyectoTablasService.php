<?php

namespace App\Services\Proyectos;

use App\Models\Proyecto;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ProyectoTablasService
{
    /**
     * Caracteres permitidos en identificadores de tablas dinámicas (letras
     * Unicode, números y guion bajo). Fuente única de validación para todo el
     * sistema, de modo que proyectos con nombres acentuados funcionen igual en
     * cualquier endpoint.
     */
    public const IDENTIFIER_PATTERN = '/^[\pL\pN_]+$/u';

    /**
     * ¿Es un identificador de tabla seguro? Evita inyección SQL en
     * Schema::* / DB::table() cuando el nombre llega por ruta o request.
     */
    public static function isValidIdentifier(mixed $identifier): bool
    {
        return is_string($identifier) && preg_match(self::IDENTIFIER_PATTERN, $identifier) === 1;
    }

    /**
     * ¿Es un identificador seguro que además empieza con el prefijo indicado?
     * Útil para restringir, por ejemplo, solo tablas de inventario.
     */
    public static function isValidProjectTable(mixed $tabla, string $prefix): bool
    {
        return self::isValidIdentifier($tabla) && str_starts_with($tabla, $prefix);
    }

    public static function suffix(string $nombre): string
    {
        return (string) Str::of($nombre)->lower()->replace(' ', '_');
    }

    /**
     * Sufijo único para un proyecto nuevo. Si el sufijo base ya está en uso por
     * otro proyecto, agrega un contador, de modo que dos nombres que normalizan
     * igual no compartan tablas.
     */
    public static function uniqueSuffix(string $nombre): string
    {
        $base = self::suffix($nombre);

        if ($base === '') {
            $base = 'proyecto';
        }

        $candidate = $base;
        $i = 2;

        while (DB::table('proyectos')->where('table_suffix', $candidate)->exists()) {
            $candidate = $base.'_'.$i;
            $i++;
        }

        return $candidate;
    }

    public static function ensure(Proyecto|string $proyecto): void
    {
        $suffix = $proyecto instanceof Proyecto
            ? ($proyecto->table_suffix ?: self::suffix($proyecto->nombre))
            : self::suffix($proyecto);

        self::ensureSuffix($suffix);
    }

    public static function ensureSuffix(string $suffix): void
    {
        // Defensa en profundidad: nunca ejecutar DDL con un identificador no seguro,
        // aunque el sufijo haya entrado por una vía que omita la validación
        // (import SQL, seed, etc.). Falla cerrado.
        if (! self::isValidIdentifier($suffix)) {
            throw new InvalidArgumentException(
                'Sufijo de proyecto no válido para generar tablas.'
            );
        }

        self::ensureInventario($suffix);
        self::ensureSalidas($suffix);
        self::ensureCaja($suffix);
        self::ensureBanco($suffix);
        self::ensureEasy($suffix);
    }

    /**
     * Crea la tabla sólo si no existe. Tolera la condición de carrera (TOCTOU)
     * en la que dos peticiones simultáneas intentan crearla a la vez.
     */
    protected static function createIfMissing(string $table, Closure $callback): void
    {
        if (Schema::hasTable($table)) {
            return;
        }

        try {
            Schema::create($table, $callback);
        } catch (QueryException $e) {
            // Si otra petición concurrente ya la creó entre el hasTable y el create,
            // la tabla existe ahora: el error es esperable y se ignora.
            if (! Schema::hasTable($table)) {
                throw $e;
            }
        }
    }

    protected static function ensureInventario(string $suffix): void
    {
        self::createIfMissing('inventario_proyecto_'.$suffix, function (Blueprint $table) {
            $table->id();
            $table->string('codigo')->unique();
            $table->date('fecha');
            $table->string('descripcion');
            $table->string('categoria');
            $table->string('unidad_medida');
            $table->integer('entradas')->default(0);
            $table->integer('salidas')->default(0);
            $table->integer('stock')->default(0);
            $table->decimal('precio', 10, 2)->default(0);
            $table->string('solicitado_por')->nullable();
            $table->text('comentario')->nullable();
            $table->timestamps();
        });
    }

    protected static function ensureSalidas(string $suffix): void
    {
        $tabla = 'salidas_proyecto_'.$suffix;

        self::createIfMissing($tabla, function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('salida_id')->nullable()->index();
            $table->string('n_acta')->index();
            $table->string('nombre_encargado', 100);
            $table->unsignedBigInteger('persona_id')->nullable()->index();
            $table->string('nombre')->nullable();
            $table->string('nombres')->nullable();
            $table->string('apellidos')->nullable();
            $table->string('lugar')->nullable();
            $table->string('distrito')->nullable();
            $table->date('fecha')->nullable();
            $table->time('hora')->nullable();
            $table->string('dni', 15)->nullable();
            $table->string('tipo_uso', 30)->nullable();
            $table->string('producto')->nullable()->index();
            $table->string('producto_code', 120)->nullable()->index();
            $table->string('producto_label', 255)->nullable();
            $table->string('um', 50)->nullable();
            $table->decimal('cantidad', 20, 4)->default(0);
            $table->string('estado', 50)->default('pendiente')->index();
            $table->timestamps();
            $table->index(['producto_code', 'fecha']);

            if (Schema::hasTable('salidas')) {
                $table->foreign('salida_id')->references('id')->on('salidas')->restrictOnDelete();
            }
        });

        if (Schema::hasTable($tabla) && ! Schema::hasColumn($tabla, 'salida_id')) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->unsignedBigInteger('salida_id')->nullable()->index();
            });
        }

        if (Schema::hasTable($tabla) && ! Schema::hasColumn($tabla, 'hora')) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->time('hora')->nullable();
            });
        }

        if (Schema::hasTable($tabla) && ! Schema::hasColumn($tabla, 'dni')) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->string('dni', 15)->nullable();
            });
        }

        if (Schema::hasTable($tabla) && ! Schema::hasColumn($tabla, 'tipo_uso')) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->string('tipo_uso', 30)->nullable();
            });
        }

        if (Schema::hasTable($tabla) && ! Schema::hasColumn($tabla, 'nombres')) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->string('nombres')->nullable();
            });
        }

        if (Schema::hasTable($tabla) && ! Schema::hasColumn($tabla, 'apellidos')) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->string('apellidos')->nullable();
            });
        }
    }

    protected static function ensureCaja(string $suffix): void
    {
        self::createIfMissing('am_caja_proyecto_'.$suffix, function (Blueprint $table) {
            $table->id();
            $table->integer('orden')->default(0);
            $table->string('n_acta')->nullable()->index();
            $table->date('fecha');
            $table->string('descripcion', 64);
            $table->string('presupuestario')->nullable();
            $table->string('actividad')->nullable();
            $table->decimal('ingresos', 15, 2)->default(0);
            $table->decimal('egresos', 15, 2)->default(0);
            $table->decimal('saldo', 15, 2)->default(0);
            $table->timestamps();
        });
    }

    protected static function ensureBanco(string $suffix): void
    {
        self::createIfMissing('am_banco_proyecto_'.$suffix, function (Blueprint $table) {
            $table->id();
            $table->integer('orden')->default(0);
            $table->string('n_acta')->nullable()->index();
            $table->date('fecha');
            $table->string('descripcion');
            $table->string('presupuestario')->nullable();
            $table->string('actividad')->nullable();
            $table->decimal('ingresos', 15, 2)->default(0);
            $table->decimal('egresos', 15, 2)->default(0);
            $table->decimal('saldo', 15, 2)->default(0);
            $table->timestamps();
        });
    }

    protected static function ensureEasy(string $suffix): void
    {
        $tabla = 'easy_proyecto_'.$suffix;

        self::createIfMissing($tabla, function (Blueprint $table) {
            $table->id();
            $table->string('Cuenta_general')->nullable();
            $table->decimal('gasto_moneda_local', 15, 2)->default(0);
            $table->decimal('ingreso_moneda_local', 15, 2)->default(0);
            $table->string('moneda_facturacion')->nullable();
            $table->decimal('debito_moneda_gestion', 15, 2)->default(0);
            $table->decimal('credito_moneda_gestion', 15, 2)->default(0);
            $table->string('moneda_gestion')->nullable();
            $table->string('numero_descripcion_pieza')->nullable();
            $table->string('codigo_presupuestario')->nullable();
            $table->string('naturaleza_presupuesto')->nullable();
            $table->string('contrato')->nullable();
            $table->string('bailleur_fondos')->nullable();
            $table->decimal('tipo_cambio', 18, 6)->nullable();
            $table->date('fecha');
            $table->timestamps();
        });

        // Tablas EASY creadas antes de que existiera tipo_cambio: la agregamos.
        if (Schema::hasTable($tabla) && ! Schema::hasColumn($tabla, 'tipo_cambio')) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->decimal('tipo_cambio', 18, 6)->nullable();
            });
        }
    }
}
