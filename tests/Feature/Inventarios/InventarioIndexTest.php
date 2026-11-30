<?php

namespace Tests\Feature\Inventarios;

use App\Enums\UserRole;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\Proyectos\ProyectoTablasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventarioIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_index_de_inventario_rende_la_pagina_correspondiente(): void
    {
        $proyecto = Proyecto::create([
            'nombre' => 'Proyecto de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        ProyectoTablasService::ensure($proyecto);

        DB::table('inventario_proyecto_'.$proyecto->tablaSuffix())->insert([
            'codigo' => 'P-001',
            'fecha' => '2026-02-01',
            'descripcion' => 'Producto de prueba',
            'categoria' => 'General',
            'unidad_medida' => 'UND',
            'stock' => 10,
        ]);

        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $page = $this->actingAs($admin)
            ->get("/proyectos/{$proyecto->id}/inventarios")
            ->assertOk()
            ->viewData('page');

        $this->assertSame('Inventarios/Index', $page['component']);
        $this->assertCount(1, $page['props']['inventarios']);
    }
}
