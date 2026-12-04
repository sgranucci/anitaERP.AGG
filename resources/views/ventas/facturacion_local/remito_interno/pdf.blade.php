<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Remito {{ $remito->tipo ?? 'RIN' }} {{ $remito->numero ?? '' }}</title>
    <style type="text/css">
        @include('includes.reportes.estilos_pdf_pagina', [
            'pdf_size' => 'a4 portrait',
            'pdf_lateral' => '12mm',
            'pdf_vertical' => '10mm',
        ])
        body {
            font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
            font-size: 11px;
            color: #1a1a1a;
        }
        table.ri-header {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            table-layout: fixed;
        }
        table.ri-header td { border: none; vertical-align: top; padding: 0 4px 0 0; word-wrap: break-word; }
        .ri-logo { width: 42%; }
        .ri-meta {
            width: 58%;
            font-size: 11px;
            text-align: right;
            line-height: 1.4;
            word-wrap: break-word;
        }
        .ri-titulo {
            font-size: 14px;
            font-weight: bold;
            margin: 0 0 4px 0;
            color: #17202A;
        }
        .ri-bloque {
            margin-top: 8px;
            font-size: 12px;
            line-height: 1.4;
        }
        table.ri-items {
            border-collapse: collapse;
            width: 100%;
            font-size: 10px;
            margin-top: 12px;
            table-layout: fixed;
        }
        table.ri-items td,
        table.ri-items th {
            border: 1px solid #cccccc;
            padding: 4px 3px;
            vertical-align: middle;
            word-wrap: break-word;
        }
        table.ri-items thead tr {
            background-color: #85C1E9;
            color: #17202A;
        }
        table.ri-items tbody tr:nth-child(even) { background-color: #f5f5f5; }
        table.tabla-medidas-remito-ferli {
            border-collapse: collapse;
            width: 100%;
            font-size: 10px;
        }
        table.tabla-medidas-remito-ferli th,
        table.tabla-medidas-remito-ferli td {
            border: 1px solid #999;
            padding: 2px 3px;
            text-align: center;
        }
        table.tabla-medidas-remito-ferli th {
            background: #eaf2f8;
            font-weight: bold;
        }
        .ri-leyenda { margin-top: 12px; font-size: 12px; }
        .ri-totales { margin-top: 8px; text-align: right; font-size: 13px; font-weight: bold; }
        .ri-footer { margin-top: 24px; font-size: 11px; color: #555; }
    </style>
</head>
<body>
<table class="marco-pdf"><tr>
    <td class="marco-lat"></td>
    <td class="marco-centro">
@php
    use App\Support\Configuracion\EmpresaLogoArchivo;
    use App\Support\Ventas\FacturacionLocal\RemitoInternoNumeracionSupport;
    use App\Support\Ventas\FacturacionLocal\RemitoInternoTiposSupport;

    $nombreEmpresa = $remito->empresa->nombre
        ?? ($remito->localVenta->empresa->nombre ?? null)
        ?? config('app.empresa');
    $logoDat = EmpresaLogoArchivo::dataUriDesdeNombre($nombreEmpresa);
    $logoUri = $logoDat['uri'] ?? null;
    $localTxt = trim(($remito->localVenta->codigo ?? '').' — '.($remito->localVenta->nombre ?? ''));
    $depTxt = trim(($remito->deposito->codigo ?? '').' — '.($remito->deposito->nombre ?? ''));
    $items = $items ?? [];
    $totalPares = (float) ($totalPares ?? 0);
    $tipoPdf = RemitoInternoTiposSupport::normalizar((string) ($remito->tipo ?? RemitoInternoTiposSupport::RIN));
    $tituloPdf = RemitoInternoTiposSupport::tituloDocumento($tipoPdf);
    $subtituloPdf = $tipoPdf === RemitoInternoTiposSupport::REX
        ? 'Remito externo de mercadería (con cobro en caja)'
        : 'Remito interno de mercadería';
    $esRexPdf = $tipoPdf === RemitoInternoTiposSupport::REX;
    $totalImportePdf = round((float) ($remito->total ?? 0), 2);
@endphp

<table class="ri-header">
    <tr>
        <td class="ri-logo">
            @if ($logoUri)
                <img style="margin: 4px 0; max-height: 70px; max-width: 180px;" src="{{ $logoUri }}" alt="">
            @endif
            <div class="ri-bloque">
                <strong>{{ $nombreEmpresa }}</strong><br>
                {{ $subtituloPdf }}
            </div>
        </td>
        <td class="ri-meta">
            <div class="ri-titulo">{{ $tituloPdf }} N° {{ $remito->numero }}</div>
            <strong>Tipo:</strong> {{ $tipoPdf }}
            {{ RemitoInternoNumeracionSupport::LETRA_ANITA }}
            @php
                $sucPdf = '';
                if ($remito->localVenta) {
                    $sucPdf = RemitoInternoNumeracionSupport::sucursalDesdeLocal($remito->localVenta);
                }
            @endphp
            @if ($sucPdf !== '')
                — suc. {{ $sucPdf }}
            @endif
            <br>
            <strong>Fecha:</strong> {{ optional($remito->fecha)->format('d/m/Y') }}<br>
            <strong>Local origen:</strong> {{ $localTxt }}<br>
            <strong>Depósito:</strong> {{ $depTxt }}<br>
            @if ($remito->destinatario)
                <strong>Destinatario:</strong> {{ $remito->destinatario }}<br>
            @endif
            @if ($remito->leyenda)
                <strong>Leyenda:</strong> {{ $remito->leyenda }}
            @endif
        </td>
    </tr>
</table>

<table class="ri-items">
    <thead>
        <tr>
            <th style="width:16%;">ARTÍCULO</th>
            <th style="width:28%;">DESCRIPCIÓN / COLOR</th>
            <th style="width:40%;">MEDIDAS</th>
            <th style="width:16%;">TOTAL PARES</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($items as $item)
            @php
                $detalle = trim((string) ($item['detalle'] ?? ''));
                $color = trim((string) ($item['color'] ?? ''));
                if ($color !== '' && $detalle !== '' && ! str_contains(mb_strtoupper($detalle), mb_strtoupper($color))) {
                    $detalle .= ' '.$color;
                } elseif ($detalle === '' && $color !== '') {
                    $detalle = $color;
                }
                $medidas = is_array($item['medidas'] ?? null) ? $item['medidas'] : [];
                $pares = (float) ($item['cantidad'] ?? 0);
            @endphp
            <tr>
                <td>{{ $item['sku'] ?? '' }}</td>
                <td>{{ $detalle }}</td>
                <td>
                    @if ($medidas !== [])
                        <table class="tabla-medidas-remito-ferli">
                            <tr>
                                @foreach ($medidas as $m)
                                    <th>{{ $m['medida'] ?? '' }}</th>
                                @endforeach
                            </tr>
                            <tr>
                                @foreach ($medidas as $m)
                                    <td>{{ number_format((float) ($m['cantidad'] ?? 0), 0, ',', '.') }}</td>
                                @endforeach
                            </tr>
                        </table>
                    @else
                        —
                    @endif
                </td>
                <td style="text-align:center;"><strong>{{ number_format($pares, 0, ',', '.') }}</strong></td>
            </tr>
        @empty
            <tr>
                <td colspan="4" style="text-align:center;">Sin ítems</td>
            </tr>
        @endforelse
        <tr>
            <td colspan="3" style="text-align:right;"><strong>TOTAL DE PARES</strong></td>
            <td style="text-align:center;"><strong>{{ number_format($totalPares, 0, ',', '.') }}</strong></td>
        </tr>
        @if ($esRexPdf)
            <tr>
                <td colspan="3" style="text-align:right;"><strong>TOTAL COBRADO</strong></td>
                <td style="text-align:center;"><strong>$ {{ number_format($totalImportePdf, 2, ',', '.') }}</strong></td>
            </tr>
        @endif
    </tbody>
</table>

@if ($esRexPdf && $remito->relationLoaded('medios') && $remito->medios->isNotEmpty())
    <div class="ri-leyenda">
        <strong>Medios de pago:</strong>
        @foreach ($remito->medios as $medioPdf)
            {{ $medioPdf->cuentacaja->codigo ?? '' }}
            {{ $medioPdf->cuentacaja->nombre ?? '' }}
            $ {{ number_format((float) $medioPdf->monto, 2, ',', '.') }}{{ ! $loop->last ? '; ' : '' }}
        @endforeach
    </div>
@endif

@if ($remito->observacion)
    <div class="ri-leyenda">
        <strong>Observación:</strong> {{ $remito->observacion }}
    </div>
@endif

<div class="ri-footer">
    Generado {{ date('d/m/Y H:i') }} — Documento interno (no fiscal){{ $esRexPdf ? '; cobro en caja sin venta ni contabilidad' : '' }}.
</div>
    </td>
    <td class="marco-lat"></td>
</tr></table>
</body>
</html>
