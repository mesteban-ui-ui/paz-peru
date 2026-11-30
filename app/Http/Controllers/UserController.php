<?php

namespace App\Http\Controllers;

use App\Models\Salida;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Rap2hpoutre\FastExcel\FastExcel;

class UserController extends Controller
{
    public function exportarUsuarios()
    {
        $users = User::all();

        $carpeta = storage_path('app/excel_consulta');
        if (! is_dir($carpeta)) {
            mkdir($carpeta, 0755, true);
        }
        $filePath = $carpeta.'/usuarios.xlsx';

        (new FastExcel($users))->export($filePath);

        return response()->download($filePath, 'usuarios.xlsx')->deleteFileAfterSend(true);
    }

    public function exportarPdf()
    {
        $Salidas = Salida::all();

        $pdf = Pdf::loadView('pdf.Salida', compact('Salidas'));

        return $pdf->stream('Salidas.pdf');

    }
}
