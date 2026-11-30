<?php

use App\Services\Proyectos\ProyectoTablasService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Amplía la columna `descripcion` de las tablas de caja por proyecto de
 * VARCHAR(64) a VARCHAR(80), para que coincida con el nuevo límite del
 * formulario de "Agregar" (47 -> 80 caracteres).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->changeDescripcionLength(80);
    }

    public function down(): void
    {
        $this->changeDescripcionLength(64);
    }

    private function changeDescripcionLength(int $length): void
    {
        foreach ($this->cajaTables() as $tabla) {
            if (! Schema::hasColumn($tabla, 'descripcion')) {
                continue;
            }

            if (DB::connection()->getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE `{$tabla}` MODIFY `descripcion` VARCHAR({$length}) NOT NULL");

                continue;
            }

            Schema::table($tabla, function (Blueprint $table) use ($length): void {
                $table->string('descripcion', $length)->nullable(false)->change();
            });
        }
    }

    /**
     * @return array<int, string>
     */
    private function cajaTables(): array
    {
        $tables = [];

        foreach (Schema::getTableListing(null, false) as $tabla) {
            if (ProyectoTablasService::isValidProjectTable($tabla, 'am_caja_proyecto_')) {
                $tables[] = $tabla;
            }
        }

        return $tables;
    }
};
