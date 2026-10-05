<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acta de Entrega - Recepción {{ $acta->n_acta }}</title>
    <style>
        html, body { margin: 0; padding: 0; background: #f2f2f2; }
        body { font-family: Arial, Helvetica, sans-serif; color: #222; }

        .barra { position: sticky; top: 0; z-index: 5; display: flex; gap: 10px; justify-content: center;
                 padding: 10px; background: #1e4ea8; }
        .barra button, .barra a { font: 600 14px Arial, sans-serif; padding: 8px 16px; border: 0; border-radius: 6px;
                                  cursor: pointer; text-decoration: none; background: #fff; color: #1e4ea8; }

        .paper { width: 210mm; min-height: 297mm; margin: 10mm auto; background: #fff; padding: 18mm;
                 box-sizing: border-box; border: 1px solid #e2e6ef; box-shadow: 0 6px 18px rgba(0,0,0,.08); }

        header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 6px; }
        .left-meta { display: flex; gap: 12px; align-items: flex-start; }
        .logo { width: 60px; height: 60px; flex-shrink: 0; }
        .logo img { width: 100%; height: 100%; object-fit: contain; }
        .org-title { font-weight: bold; font-size: 14px; margin-bottom: 4px; }
        .org-line { font-size: 12px; color: #444; }
        .right-meta { text-align: right; font-size: 12px; color: #555; }

        h1 { text-align: center; color: #1e4ea8; margin: 10px 0 12px; font-size: 18px; letter-spacing: .4px; }
        .intro, .texto { font-size: 12px; line-height: 1.5; margin-bottom: 8px; }

        .marca { font-size: 12px; margin: 10px 0; }
        .marca-fila { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 8px; }
        .caja { width: 18px; height: 18px; border: 2px solid #2a4d9b; display: flex; align-items: center;
                justify-content: center; font-weight: bold; font-size: 13px; flex-shrink: 0; }

        table.doc { width: 100%; border-collapse: collapse; margin: 8px 0 10px; font-size: 12px; table-layout: fixed; }
        table.doc th, table.doc td { border: 1px solid #333; padding: 6px 8px; vertical-align: top; word-break: break-word; }
        table.doc th { background: #e6eefc; text-align: left; }
        .centro { text-align: center; width: 90px; }
        tr { page-break-inside: avoid; }

        .nota { font-size: 11px; color: #555; margin-top: 6px; }

        .firmas { display: flex; gap: 18px; justify-content: space-between; margin-top: 80px; }
        .firma { flex: 1; padding: 0 8px; }
        .firma-linea { width: 60%; margin: 0 auto 6px; border-top: 1.25px solid #000; }
        .firma-titulo { text-align: center; font-size: 12px; font-weight: 700; letter-spacing: .6px; margin-bottom: 8px; }
        .campo { display: flex; align-items: center; gap: 10px; margin: 8px 0; font-size: 12px; }
        .campo b { width: 36%; }
        .campo span { flex: 1; min-height: 18px; border-bottom: 1px solid #000; padding: 2px 4px; }

        .anulada { color: #b00020; text-align: center; font-weight: bold; margin-bottom: 8px; }

        @media print {
            html, body { background: #fff; }
            .barra { display: none; }
            .paper { margin: 0; border: 0; box-shadow: none; padding: 0; width: auto; min-height: 0; }
            @page { size: A4; margin: 12mm; }
            table.doc { font-size: 11px; }
        }
    </style>
</head>
<body>
    <div class="barra">
        <button type="button" onclick="window.print()">Imprimir / Guardar PDF</button>
        <a href="javascript:window.close()">Cerrar</a>
    </div>

    <div class="paper">
        <header>
            <div class="left-meta">
                @if (!empty($org['logo']) && file_exists(public_path($org['logo'])))
                    <div class="logo"><img src="{{ asset($org['logo']) }}" alt="Logo"></div>
                @endif
                <div>
                    <div class="org-title">{{ $org['nombre'] }}</div>
                    <div class="org-line">RUC: <strong>{{ $org['ruc'] }}</strong></div>
                    <div class="org-line">{{ $org['tipo'] }}</div>
                    <div class="org-line">{{ $org['direccion'] }}</div>
                </div>
            </div>
            <div class="right-meta">
                <div><strong>Número:</strong> {{ $acta->n_acta }}</div>
                <div><strong>Proyecto:</strong> {{ $proyecto->nombre }}</div>
            </div>
        </header>

        <h1>ACTA DE ENTREGA - RECEPCIÓN</h1>

        @if ($acta->estado === 'anulada')
            <div class="anulada">ACTA ANULADA</div>
        @endif

        <div class="intro">
            En la localidad de <strong>{{ $acta->lugar }}</strong>,
            distrito de <strong>{{ $acta->distrito }}</strong>,
            siendo las
            <strong>{{ $acta->hora ? \Illuminate\Support\Str::of($acta->hora)->substr(0, 5) : '.............' }}</strong>
            horas del día
            <strong>{{ $acta->fecha->locale('es')->translatedFormat('d \d\e F \d\e Y') }}</strong>,
            se procede a la entrega y recepción de materiales/implementos al Sr (a)
            <strong>{{ $acta->nombre }}</strong>@if ($acta->dni), con DNI <strong>{{ $acta->dni }}</strong>@endif,
            los cuales se detallan en la siguiente relación, en el marco de las actividades del proyecto
            <strong>{{ $proyecto->nombre }}</strong>.
        </div>

        <div class="texto">
            Los bienes entregados serán utilizados únicamente para los fines y actividades del proyecto, bajo
            responsabilidad del receptor, quien se compromete a hacer un uso adecuado y responsable de los mismos.
        </div>
        <div class="texto">
            Asimismo, el material podrá ser empleado en acciones de promotoría, asesoría, capacitación,
            actividades comunitarias y para actividades operativas del personal, según corresponda.
        </div>

        <div class="marca">
            <p>Marque con una "X" la opción correspondiente:</p>
            @foreach ($tiposUso as $clave => $texto)
                <div class="marca-fila">
                    <div>{{ $texto }}</div>
                    <div class="caja">{{ $acta->tipo_uso === $clave ? 'X' : '' }}</div>
                </div>
            @endforeach
        </div>

        <table class="doc">
            <thead>
                <tr>
                    <th>DETALLE DE LA ENTREGA-RECEPCIÓN</th>
                    <th class="centro">UNIDAD DE MEDIDA</th>
                    <th class="centro">CANTIDAD</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($acta->items as $item)
                    <tr>
                        <td>{{ $item->producto }}</td>
                        <td class="centro">{{ $item->um ?: '—' }}</td>
                        <td class="centro">{{ rtrim(rtrim(number_format((float) $item->cantidad, 2, '.', ''), '0'), '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" style="text-align:center;color:#666">Sin ítems</td></tr>
                @endforelse
            </tbody>
        </table>

        <div class="nota">
            En señal de conformidad con la entrega y recepción de los bienes antes descritos, firman los presentes:
        </div>

        <div class="firmas">
            <div class="firma">
                <div class="firma-linea"></div>
                <div class="firma-titulo">ENTREGÓ CONFORME</div>
                <div class="campo"><b>NOMBRES:</b><span></span></div>
                <div class="campo"><b>APELLIDOS:</b><span></span></div>
                <div class="campo"><b>DNI:</b><span></span></div>
            </div>
            <div class="firma">
                <div class="firma-linea"></div>
                <div class="firma-titulo">RECIBIÓ CONFORME</div>
                <div class="campo"><b>NOMBRES:</b><span>{{ $acta->nombre }}</span></div>
                <div class="campo"><b>APELLIDOS:</b><span></span></div>
                <div class="campo"><b>DNI:</b><span>{{ $acta->dni }}</span></div>
            </div>
        </div>
    </div>

    @if (request()->boolean('auto'))
        <script>
            window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
        </script>
    @endif
</body>
</html>
