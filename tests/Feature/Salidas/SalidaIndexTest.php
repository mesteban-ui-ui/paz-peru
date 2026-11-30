<?php

namespace Tests\Feature\Salidas;

use App\Enums\UserRole;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\Proyectos\ProyectoTablasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SalidaIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_index_de_salidas_rende_la_pagina_correspondiente(): void
    {
        $proyecto = Proyecto::create([
            'nombre' => 'Proyecto de pruebas',
            'fecha_inicio' => '2026-01-01',
        ]);

        ProyectoTablasService::ensure($proyecto);

        DB::table('salidas_proyecto_'.$proyecto->tablaSuffix())->insert([
            'n_acta' => 'A-1',
            'nombre_encargado' => 'Juan Pérez',
            'producto' => 'Producto de prueba',
            'cantidad' => 2,
        ]);

        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $page = $this->actingAs($admin)
            ->get("/proyectos/{$proyecto->id}/salidas")
            ->assertOk()
            ->viewData('page');

        $this->assertSame('Salidas/Index', $page['component']);
        $this->assertCount(1, $page['props']['salidas']);
    }
}
