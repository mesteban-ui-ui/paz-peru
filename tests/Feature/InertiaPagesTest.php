<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class InertiaPagesTest extends TestCase
{
    public function test_todas_las_vistas_inertia_tienen_su_archivo_vue(): void
    {
        $faltantes = [];

        foreach (File::allFiles(app_path('Http/Controllers')) as $archivo) {
            $contenido = File::get($archivo->getPathname());

            preg_match_all('/Inertia::render\(\s*[\'"]([^\'"]+)[\'"]/', $contenido, $coincidencias);

            foreach ($coincidencias[1] as $vista) {
                $ruta = resource_path('js/Pages/'.str_replace('/', DIRECTORY_SEPARATOR, $vista).'.vue');

                if (! File::exists($ruta)) {
                    $faltantes[] = $vista.' ('.$archivo->getFilename().')';
                }
            }
        }

        $this->assertSame([], array_values(array_unique($faltantes)));
    }
}
