<?php

namespace Tests\Feature\Exportaciones;

use App\Enums\UserRole;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\Proyectos\ProyectoTablasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExportacionPrivadaTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_exportacion_no_escribe_en_public(): void
    {
        $proyecto = Proyecto::create([
            'nombre' => 'Proyecto exportación',
            'fecha_inicio' => '2026-01-01',
        ]);

        ProyectoTablasService::ensure($proyecto);

        $publicDir = public_path('excel_consulta');
        $antes = is_dir($publicDir) ? glob($publicDir.'/*.xlsx') : [];

        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $response = $this->actingAs($admin)
            ->get("/proyectos/{$proyecto->id}/inventarios/exportar")
            ->assertOk();

        $this->assertStringContainsString(
            'attachment; filename=',
            (string) $response->headers->get('Content-Disposition')
        );

        $despues = is_dir($publicDir) ? glob($publicDir.'/*.xlsx') : [];
        $this->assertSame($antes, $despues);
        $this->assertDirectoryExists(storage_path('app/excel_consulta'));
    }
}
