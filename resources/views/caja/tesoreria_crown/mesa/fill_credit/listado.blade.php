@php
    use App\Support\Configuracion\EmpresaLogoArchivo;
    $informe = $informe ?? [];
    $operativo = $informe['operativo'] ?? [];
    $teorico = $informe['teorico'] ?? [];
    $avisos = $informe['avisos'] ?? [];
    $jornada = $jornada ?? null;
    $coleccionLogos = collect([(object) [
        'nombreempresa' => (string) ($jornada->empresa->nombre ?? ''),
    ]]);
    $logosCabecera = EmpresaLogoArchivo::logosCabeceraDesdeColeccion($coleccionLogos);
    $maxMesas = max(
        count($operativo['fill']['mesas'] ?? []),
        count($operativo['credit']['mesas'] ?? []),
        count($teorico['fill']['mesas'] ?? []),
        count($teorico['credit']['mesas'] ?? []),
        1
    );
    $colspan = 4 + $maxMesas;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $titulo ?? 'Control FILL / CREDIT' }}</title>
    <style>
        @page { size: legal landscape; margin: 12mm 8mm 16mm 8mm; }
        body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 7px; color: #1a1a1a; margin: 0; padding: 0; }
        table.data {
            font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
            border-collapse: collapse;
            width: 100%;
            margin-bottom: 8px;
        }
        table.data td, table.data th {
            border: 1px solid #cccccc;
            text-align: left;
            padding: 2px 3px;
            vertical-align: top;
            word-wrap: break-word;
        }
        table.data thead { display: table-header-group; }
        table.data tbody { display: table-row-group; }
        table.data tbody tr:nth-child(even):not(.fc-total) { background-color: #f5f5f5; }
        table.data thead tr.columnas th {
            background-color: #85C1E9;
            font-size: 6.5px;
            font-weight: bold;
            color: #17202A;
            text-align: center;
        }
        table.data tr.fc-total td { background-color: #AED6F1; font-weight: bold; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .fc-bloque { font-size: 9px; font-weight: bold; margin: 10px 0 4px; }
        .fc-subtitulo { font-size: 8px; font-weight: bold; margin: 6px 0 3px; }
        .fc-aviso { font-size: 7px; margin: 4px 0 8px; }
        .fc-firmas { margin-top: 28px; width: 100%; border-collapse: collapse; }
        .fc-firmas td { width: 50%; text-align: center; padding-top: 36px; border: none; font-size: 8px; }
        .fc-firmas .linea { border-top: 1px solid #333; width: 70%; margin: 0 auto 4px; }
    </style>
</head>
<body>
    <table class="data">
        <thead>
            @include('includes.reportes.pdf_thead_cabecera', [
                'titulo' => $titulo ?? 'Control FILL / CREDIT',
                'subtitulo' => $subtitulo ?? '',
                'colspan' => $colspan,
                'logosCabecera' => $logosCabecera,
                'totalFilas' => null,
            ])
        </thead>
        <tbody>
            <tr>
                <td colspan="{{ $colspan }}" style="border:none;padding:0;">
                    @if (!empty($avisos['sin_estado_final']) || !empty($avisos['sin_banca']) || !empty($avisos['banca_sin_lineas']))
                        <div class="fc-aviso">
                            @if (!empty($avisos['sin_estado_final']))
                                <div><strong>Sin estado final:</strong> {{ implode(', ', $avisos['sin_estado_final']) }}</div>
                            @endif
                            @if (!empty($avisos['sin_banca']))
                                <div><strong>Sin banca vigente:</strong> {{ implode(', ', $avisos['sin_banca']) }}</div>
                            @endif
                            @if (!empty($avisos['banca_sin_lineas']))
                                <div><strong>Banca sin composición:</strong> {{ implode(', ', $avisos['banca_sin_lineas']) }}</div>
                            @endif
                        </div>
                    @endif

                    <div class="fc-bloque">A. Operativo (cargado)</div>
                    @include('caja.tesoreria_crown.mesa.partials.matriz_fill_credit', [
                        'tituloSeccion' => 'FILL — Reposición',
                        'seccion' => $operativo['fill'] ?? [],
                        'modo' => 'pdf',
                    ])
                    @include('caja.tesoreria_crown.mesa.partials.matriz_fill_credit', [
                        'tituloSeccion' => 'CREDIT — Crédito',
                        'seccion' => $operativo['credit'] ?? [],
                        'modo' => 'pdf',
                    ])

                    <div class="fc-bloque">B. Teórico (banca − estado final)</div>
                    @include('caja.tesoreria_crown.mesa.partials.matriz_fill_credit', [
                        'tituloSeccion' => 'FILL — A reponer',
                        'seccion' => $teorico['fill'] ?? [],
                        'modo' => 'pdf',
                    ])
                    @include('caja.tesoreria_crown.mesa.partials.matriz_fill_credit', [
                        'tituloSeccion' => 'CREDIT — A retirar',
                        'seccion' => $teorico['credit'] ?? [],
                        'modo' => 'pdf',
                    ])

                    <table class="fc-firmas">
                        <tr>
                            <td>
                                <div class="linea"></div>
                                Jefe de sala
                            </td>
                            <td>
                                <div class="linea"></div>
                                Tesorero
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </tbody>
    </table>
</body>
</html>
