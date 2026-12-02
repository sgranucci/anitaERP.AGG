@php
    $meta = $meta ?? [];
    $resumen = $resumen ?? [];
    $filasNota = $filas_nota ?? [];
    $identidad = $identidad ?? [];
    $nombreEmpresa = (string) ($identidad['nombre'] ?? '');
    $titulo = (string) ($meta['titulo'] ?? 'ENTIDAD');
    $etiqCorta = (string) ($meta['etiqueta_corta'] ?? 'ENT.');
    $etiqBingoLarga = (string) ($meta['etiqueta_bingo_larga'] ?? $etiqCorta);
    $cheque = (string) ($meta['cheque_a_la_orden'] ?? '');
    $mostrarCheque = ! empty($meta['mostrar_cheque']);
    $escalonado = ! empty($resumen['bingo_escalonado']);
    $mostrarDetalleBingo = $escalonado && ! empty($meta['mostrar_detalle_bingo_escalonado']);

    $fmtEntero = static function (float $n): string {
        return number_format($n, 0, '.', ',');
    };
    $fmtDec = static function (float $n): string {
        return number_format($n, 2, '.', ',');
    };
    $fmtBingoDia = static function (float $n) use ($fmtEntero): string {
        if (abs($n) < 0.005) {
            return '0';
        }
        if (abs($n - round($n)) < 0.005) {
            return $fmtEntero($n);
        }

        return number_format($n, 2, '.', ',');
    };
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Liquidación {{ $titulo }} — {{ $nombreEmpresa }}</title>
    <style>
        @page { margin: 10mm 12mm 12mm 12mm; }
        body {
            font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
            font-size: 9px;
            color: #111;
            line-height: 1.25;
        }
        .titulo-entidad {
            text-align: center;
            font-size: 16px;
            font-weight: bold;
            letter-spacing: 1px;
            margin: 0 0 4px;
            text-transform: uppercase;
        }
        .subtitulo {
            text-align: center;
            font-size: 11px;
            font-weight: bold;
            margin: 0 0 12px;
            text-transform: uppercase;
        }
        .empresa {
            font-size: 11px;
            font-weight: bold;
            text-decoration: underline;
            margin-bottom: 8px;
        }
        table.liq {
            width: 78%;
            margin: 0 auto 10px;
            border-collapse: collapse;
        }
        table.liq th, table.liq td {
            border: 1px solid #222;
            padding: 2px 5px;
        }
        table.liq th {
            background: #f2f2f2;
            text-align: center;
            font-size: 8.5px;
            font-weight: bold;
        }
        table.liq td.fecha { text-align: center; width: 22%; }
        table.liq td.num { text-align: right; }
        table.liq td.neg {
            border: none;
            text-align: right;
            color: #333;
            font-size: 8px;
            width: 14%;
            padding-right: 4px;
        }
        table.liq tr.total td {
            font-weight: bold;
            background: #f7f7f7;
        }
        .bloque-pago {
            width: 78%;
            margin: 8px auto 6px;
        }
        table.pago {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }
        table.pago th, table.pago td {
            border: 1px solid #222;
            padding: 3px 6px;
        }
        table.pago th {
            background: #f2f2f2;
            text-align: center;
            font-size: 8.5px;
        }
        table.pago td.num { text-align: right; }
        table.pago td.lbl { text-align: left; }
        table.pago tr.destacado td {
            font-weight: bold;
            background: #e8f0ff;
        }
        .bingo-box {
            width: 55%;
            margin: 14px auto 0;
        }
        .bingo-box h3 {
            text-align: center;
            font-size: 11px;
            margin: 0 0 4px;
            letter-spacing: 1px;
        }
        table.bingo {
            width: 100%;
            border-collapse: collapse;
        }
        table.bingo th, table.bingo td {
            border: 1px solid #222;
            padding: 3px 5px;
        }
        table.bingo th {
            background: #f2f2f2;
            text-align: center;
            font-size: 8px;
        }
        table.bingo td.num { text-align: right; }
        table.bingo tr.total td { font-weight: bold; background: #f7f7f7; }
        .cheque {
            margin-top: 22px;
            width: 78%;
            margin-left: auto;
            margin-right: auto;
            font-size: 10px;
        }
        .cheque .lbl { display: inline-block; min-width: 130px; }
        .cheque .val {
            display: inline-block;
            border-bottom: 1px solid #222;
            min-width: 280px;
            padding: 0 4px 1px;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="titulo-entidad">{{ $titulo }}</div>
    <div class="subtitulo">Liquidación Bingo / Variante de Bingo</div>
    <div class="empresa">{{ $nombreEmpresa }}</div>

    <table class="liq">
        <thead>
            <tr>
                <th style="border:none;background:transparent;width:14%;"></th>
                <th>DIA</th>
                <th>MAQUINAS</th>
                <th>BINGO</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($filasNota as $fila)
                <tr>
                    <td class="neg">
                        @if ($fila['win_negativo'] !== null)
                            {{ $fmtEntero((float) $fila['win_negativo']) }}
                        @endif
                    </td>
                    <td class="fecha">{{ $fila['fecha'] }}</td>
                    <td class="num">{{ $fmtEntero((float) $fila['maquinas']) }}</td>
                    <td class="num">{{ $fmtBingoDia((float) $fila['bingo']) }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td class="neg"></td>
                <td class="fecha">TOTAL</td>
                <td class="num">{{ $fmtEntero((float) ($resumen['base_maq'] ?? 0)) }}</td>
                <td class="num">{{ $fmtDec((float) ($resumen['base_bingo'] ?? 0)) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="bloque-pago">
        <table class="pago">
            <thead>
                <tr>
                    <th style="width:34%;"></th>
                    <th>{{ $etiqCorta }} 1%</th>
                    <th>
                        @if ($escalonado)
                            {{ $etiqBingoLarga }} {{ $resumen['alicuota_tramo1_pct'] ?? '2' }}%
                        @else
                            {{ $etiqBingoLarga }} 1%
                        @endif
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="lbl"></td>
                    <td class="num">{{ $fmtDec((float) ($resumen['canon_maq'] ?? 0)) }}</td>
                    <td class="num">
                        @if ($escalonado)
                            {{ $fmtDec((float) ($resumen['bingo_2pct_plano'] ?? 0)) }}
                        @else
                            {{ $fmtDec((float) ($resumen['canon_bin'] ?? 0)) }}
                        @endif
                    </td>
                </tr>
                @if ($escalonado)
                    <tr>
                        <td class="lbl">Diferencia Rollovers</td>
                        <td class="num"></td>
                        <td class="num">{{ $fmtDec((float) ($resumen['diferencia_rollovers'] ?? 0)) }}</td>
                    </tr>
                @endif
                <tr class="destacado">
                    <td class="lbl">Total a Pagar</td>
                    <td class="num">{{ $fmtDec((float) ($resumen['canon_maq'] ?? 0)) }}</td>
                    <td class="num">{{ $fmtDec((float) ($resumen['canon_bin'] ?? 0)) }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    @if ($mostrarDetalleBingo)
        <div class="bingo-box">
            <h3>BINGO</h3>
            <table class="bingo">
                <thead>
                    <tr>
                        <th>Recaudación</th>
                        <th>Base Imponible</th>
                        <th>Importe a abonar</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="num">{{ $fmtDec((float) ($resumen['tramo1_base'] ?? 0)) }}</td>
                        <td class="num">{{ $resumen['alicuota_tramo1_pct'] ?? '2' }}</td>
                        <td class="num">{{ $fmtDec((float) ($resumen['tramo1_importe'] ?? 0)) }}</td>
                    </tr>
                    <tr>
                        <td class="num">{{ $fmtDec((float) ($resumen['tramo2_base'] ?? 0)) }}</td>
                        <td class="num">{{ $resumen['alicuota_tramo2_pct'] ?? '3.25' }}</td>
                        <td class="num">{{ $fmtDec((float) ($resumen['tramo2_importe'] ?? 0)) }}</td>
                    </tr>
                    <tr class="total">
                        <td class="num">{{ $fmtDec((float) ($resumen['base_bingo'] ?? 0)) }}</td>
                        <td></td>
                        <td class="num">{{ $fmtDec((float) ($resumen['canon_bin'] ?? 0)) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif

    @if ($mostrarCheque)
        <div class="cheque">
            <span class="lbl">Cheque a la orden de:</span>
            <span class="val">{{ $cheque }}</span>
        </div>
    @endif
</body>
</html>
