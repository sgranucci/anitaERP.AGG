<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color: #17202A; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data thead { display: table-header-group; }
        table.data th, table.data td { border: 1px solid #cccccc; padding: 3px 4px; vertical-align: top; }
        table.data thead tr.columnas > th { background: #85C1E9; color: #17202A; font-weight: bold; }
        table.data tbody tr:nth-child(even) { background: #f5f5f5; }
        .cab-asiento { background: #D6EAF8; font-weight: bold; }
        .tot-asiento { background: #EAF2F8; font-weight: bold; }
        .text-right { text-align: right; }
        .muted { color: #555; font-size: 7px; }
    </style>
</head>
<body>
<table class="data">
    <thead>
        @include('includes.reportes.pdf_thead_cabecera', [
            'titulo' => $titulo,
            'subtitulo' => $subtitulo ?? '',
            'colspan' => 6,
            'logosCabecera' => $logosCabecera ?? [],
            'totalFilas' => $totalFilas ?? 0,
        ])
        <tr class="columnas">
            <th style="width:12%">Nro. Cta.</th>
            <th style="width:24%">Descripción</th>
            <th style="width:12%">Debe</th>
            <th style="width:12%">Haber</th>
            <th style="width:26%">Descripción movimiento</th>
            <th style="width:14%">Comprobante</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($bloques as $bloque)
            @if (($bloque['tipo'] ?? '') === 'header_empresa')
                <tr style="background:#2471A3;color:#fff;font-weight:bold;">
                    <td colspan="6">{{ $bloque['nombreempresa'] ?? 'Empresa' }}</td>
                </tr>
            @else
                @php
                    $nro = (int) ($bloque['nro_visual'] ?? 0);
                    $fisico = (int) ($bloque['numero_fisico'] ?? 0);
                    $nroTxt = ! empty($bloque['mostrar_fisico_entre_parentesis'])
                        ? $nro.' ('.$fisico.')'
                        : (string) $nro;
                    $fechaTxt = \Carbon\Carbon::parse((string) ($bloque['fecha'] ?? 'now'))->format('d/m/Y');
                    $extra = trim((string) ($bloque['titulo_extra'] ?? ''));
                @endphp
                <tr class="cab-asiento">
                    <td colspan="6">
                        Asiento Nro.: {{ $nroTxt }} — Fecha: {{ $fechaTxt }}
                        @if ($extra !== '')
                            — {{ $extra }}
                        @endif
                        @if (! empty($bloque['virtual']))
                            <span class="muted">
                                ({{ count($bloque['numeros_fisicos'] ?? []) }} asientos físicos)
                            </span>
                        @endif
                    </td>
                </tr>
                @foreach ($bloque['lineas'] ?? [] as $linea)
                    <tr>
                        <td>{{ $linea['codigo_cuenta'] ?? '' }}</td>
                        <td>{{ $linea['nombre_cuenta'] ?? '' }}</td>
                        <td class="text-right">
                            @if ((float) ($linea['debe'] ?? 0) > 0)
                                {{ number_format((float) $linea['debe'], 2, ',', '.') }}
                            @endif
                        </td>
                        <td class="text-right">
                            @if ((float) ($linea['haber'] ?? 0) > 0)
                                {{ number_format((float) $linea['haber'], 2, ',', '.') }}
                            @endif
                        </td>
                        <td>{{ $linea['descripcion'] ?? '' }}</td>
                        <td>{{ $linea['comprobante'] ?? '' }}</td>
                    </tr>
                @endforeach
                <tr class="tot-asiento">
                    <td colspan="2">
                        Total asiento: {{ $nro }}
                        @if (! empty($bloque['abreviatura_moneda']))
                            · {{ $bloque['abreviatura_moneda'] }}
                            · Cot. {{ number_format((float) ($bloque['cotizacion'] ?? 1), 4, ',', '.') }}
                        @endif
                    </td>
                    <td class="text-right">{{ number_format((float) ($bloque['total_debe'] ?? 0), 2, ',', '.') }}</td>
                    <td class="text-right">{{ number_format((float) ($bloque['total_haber'] ?? 0), 2, ',', '.') }}</td>
                    <td colspan="2"></td>
                </tr>
            @endif
        @endforeach
        @if (! empty($totales))
            <tr class="tot-asiento">
                <td colspan="2">Total general</td>
                <td class="text-right">{{ number_format((float) ($totales['debe'] ?? 0), 2, ',', '.') }}</td>
                <td class="text-right">{{ number_format((float) ($totales['haber'] ?? 0), 2, ',', '.') }}</td>
                <td colspan="2"></td>
            </tr>
        @endif
    </tbody>
</table>
</body>
</html>
