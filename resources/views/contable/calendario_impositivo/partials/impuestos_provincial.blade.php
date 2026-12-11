<div class="imp-franja">
    @foreach ($data['tiles'] as $t)
        <div class="imp-tile">
            <div class="l">{{ $t['label'] }}</div>
            <div class="v {{ !empty($t['neg']) ? 'imp-neg' : '' }}">
                @if (!empty($t['valor_txt']))
                    {{ $t['valor_txt'] }}
                @else
                    {{ $fmt($t['valor'] ?? 0) }}
                @endif
            </div>
            <div class="d">{{ $t['detalle'] ?? '' }}</div>
        </div>
    @endforeach
</div>

@php
    $iibb = $data['iibb'];
    $saf = $data['saf_caba'];
@endphp

<div class="imp-card">
    <h3>Ingresos Brutos · Convenio Multilateral · {{ $anio }}</h3>
    <div class="src">Devengado = 521120-007 · a pagar = Haber del mes de 214010-016 (sin asiento de apertura) · pagos a cuenta = devengado − a pagar</div>
    <table class="imp-tbl m">
        <tr>
            <th>En millones</th>
            @for ($i = 0; $i < $nMes; $i++)
                <th class="n">{{ $meses[$i] }}</th>
            @endfor
            <th class="n">Total</th>
        </tr>
        @foreach ([
            ['Ventas', $iibb['ventas']],
            ['IIBB devengado', $iibb['devengado']],
            ['Pagos a cuenta aplicados', $iibb['pagos_cuenta']],
            ['A pagar Bs As', $iibb['a_pagar_ba']],
        ] as [$lab, $serie])
            <tr>
                <td>{{ $lab }}</td>
                @for ($i = 0; $i < $nMes; $i++)
                    <td class="n">{{ $fmtM($serie[$i] ?? 0) }}</td>
                @endfor
                <td class="n"><b>{{ $fmtM(array_sum($serie)) }}</b></td>
            </tr>
        @endforeach
        <tr>
            <td>Alícuota efectiva</td>
            @for ($i = 0; $i < $nMes; $i++)
                <td class="n">{{ $pct($iibb['devengado'][$i] ?? 0, $iibb['ventas'][$i] ?? 0) }}</td>
            @endfor
            <td class="n"><b>{{ number_format($iibb['alicuota'], 2, ',', '') }} %</b></td>
        </tr>
    </table>
    <div class="imp-dos" style="margin-top:12px">
        <div>
            <h4>Devengado por mes</h4>
            @php $mx = max(1, ...array_map('abs', $iibb['devengado'] ?: [1])); @endphp
            <div class="imp-bars">
                @for ($i = 0; $i < 12; $i++)
                    @if ($i < $nMes)
                        <div style="height:{{ max(2, abs($iibb['devengado'][$i] ?? 0) / $mx * 100) }}%"></div>
                    @else
                        <div class="vac" style="height:4%"></div>
                    @endif
                @endfor
            </div>
            <div class="imp-lbl">@foreach ($meses as $m)<span>{{ $m }}</span>@endforeach</div>
        </div>
        <div>
            <h4>Resumen</h4>
            <table class="imp-tbl">
                <tr><td>Devengado</td><td class="n">{{ $fmt($iibb['total_devengado']) }}</td></tr>
                <tr><td>Pagos a cuenta aplicados</td><td class="n">{{ $fmt($iibb['total_devengado'] - $iibb['total_pagar']) }}</td></tr>
                <tr><td>Pagado a ARBA (DJ)</td><td class="n">{{ $fmt($iibb['total_pagar']) }}</td></tr>
            </table>
            <div class="imp-nota">
                Los pagos a cuenta cubrieron el {{ $pct($iibb['total_devengado'] - $iibb['total_pagar'], $iibb['total_devengado']) }} del impuesto.
            </div>
        </div>
    </div>
</div>

<div class="imp-card">
    <h3>Saldo a favor IIBB CABA</h3>
    <div class="src">Cuentas 214010-023 (KSA, RSA) y 214010-024 (BSA) · saldo al cierre</div>
    <div class="imp-dos">
        <div>
            <div class="imp-big imp-neg">{{ $fmt($nMes ? $saf[$nMes-1] : 0) }}</div>
            <div class="imp-nota">Saldo al último mes cerrado.</div>
        </div>
        <div>
            <h4>Evolución</h4>
            @php $cx = max(1, ...array_map('abs', $saf ?: [1])); @endphp
            <div class="imp-bars">
                @for ($i = 0; $i < 12; $i++)
                    @if ($i < $nMes)
                        <div style="height:{{ max(2, abs($saf[$i] ?? 0) / $cx * 100) }}%"></div>
                    @else
                        <div class="vac" style="height:4%"></div>
                    @endif
                @endfor
            </div>
            <div class="imp-lbl">@foreach ($meses as $m)<span>{{ $m }}</span>@endforeach</div>
        </div>
    </div>
</div>

<div class="imp-card">
    <h3>Inmobiliario y patentes · {{ $anio }}</h3>
    <div class="src">Solicitudes de pago por concepto (ARBA - Inmobiliario / ARBA - Patentes) · mes de emisión</div>
    <table class="imp-tbl m">
        <tr>
            <th>En millones</th>
            @for ($i = 0; $i < $nMes; $i++)
                <th class="n">{{ $meses[$i] }}</th>
            @endfor
            <th class="n">Total</th>
        </tr>
        @foreach ([
            ['Inmobiliario — SP concepto Inmobiliario', $data['inmobiliario']],
            ['Patentes — SP concepto Patentes', $data['patentes']],
        ] as [$lab, $serie])
            <tr>
                <td>{{ $lab }}</td>
                @for ($i = 0; $i < $nMes; $i++)
                    <td class="n">{{ $fmtM($serie[$i] ?? 0) }}</td>
                @endfor
                <td class="n"><b>{{ $fmtM(array_sum($serie)) }}</b></td>
            </tr>
        @endforeach
        @php
            $tt = [];
            for ($i = 0; $i < $nMes; $i++) {
                $tt[$i] = ($data['inmobiliario'][$i] ?? 0) + ($data['patentes'][$i] ?? 0);
            }
        @endphp
        <tr class="tot">
            <td>Total</td>
            @for ($i = 0; $i < $nMes; $i++)
                <td class="n">{{ $fmtM($tt[$i]) }}</td>
            @endfor
            <td class="n">{{ $fmtM(array_sum($tt)) }}</td>
        </tr>
    </table>
</div>

<div class="imp-card">
    <h3>Cánones provinciales · lotería y entidades · {{ $anio }}</h3>
    <div class="src">Solicitudes de pago por concepto · mes de emisión</div>
    @php $can = $data['canones']; @endphp
    <table class="imp-tbl m">
        <tr>
            <th>En millones</th>
            @for ($i = 0; $i < $nMes; $i++)
                <th class="n">{{ $meses[$i] }}</th>
            @endfor
            <th class="n">Total</th>
        </tr>
        @foreach ([
            ['Licencia CFA (IPLyC, art. 11 Res. 456)', $can['licencia_cfa']],
            ['Canon entidades benéficas · máquinas', $can['canon_ent_maq']],
            ['Canon entidades benéficas · bingo', $can['canon_ent_bingo']],
        ] as [$lab, $serie])
            @if (abs(array_sum($serie)) < 0.005) @continue @endif
            <tr>
                <td>{{ $lab }}</td>
                @for ($i = 0; $i < $nMes; $i++)
                    <td class="n">{{ $fmtM($serie[$i] ?? 0) }}</td>
                @endfor
                <td class="n"><b>{{ $fmtM(array_sum($serie)) }}</b></td>
            </tr>
        @endforeach
    </table>
</div>

@if (!empty($data['conceptos_sin_mapear']))
    <div class="alert alert-warning">
        Conceptos SP sin clasificar: {{ implode(', ', $data['conceptos_sin_mapear']) }}
    </div>
@endif
