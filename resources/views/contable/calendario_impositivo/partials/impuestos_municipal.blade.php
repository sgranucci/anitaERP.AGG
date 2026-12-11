<div class="imp-franja">
    @foreach ($data['tiles'] as $t)
        <div class="imp-tile">
            <div class="l">{{ $t['label'] }}</div>
            <div class="v">{{ $fmt($t['valor'] ?? 0) }}</div>
            <div class="d">{{ $t['detalle'] ?? '' }}</div>
        </div>
    @endforeach
</div>

<div class="imp-card">
    <h3>Tasas, donación y cánones municipales · {{ $anio }}</h3>
    <div class="src">
        Solicitudes de pago por concepto (sin rechazadas ni suspendidas) · {{ $data['municipio'] }} ·
        las filas en cero no se muestran
    </div>
    <table class="imp-tbl m">
        <tr>
            <th>En millones</th>
            @for ($i = 0; $i < $nMes; $i++)
                <th class="n">{{ $meses[$i] }}</th>
            @endfor
            <th class="n">Total</th>
        </tr>
        @forelse ($data['rows'] as $row)
            <tr>
                <td>{{ $row['label'] }}</td>
                @for ($i = 0; $i < $nMes; $i++)
                    <td class="n">{{ $fmtM($row['valores'][$i] ?? 0) }}</td>
                @endfor
                <td class="n"><b>{{ $fmtM($row['total']) }}</b></td>
            </tr>
        @empty
            <tr><td colspan="{{ $nMes + 2 }}" class="imp-gris">Sin movimientos SP municipales en el período.</td></tr>
        @endforelse
        @if (count($data['rows']))
            <tr class="tot">
                <td>Total municipal</td>
                @for ($i = 0; $i < $nMes; $i++)
                    <td class="n">{{ $fmtM($data['totales_mes'][$i] ?? 0) }}</td>
                @endfor
                <td class="n">{{ $fmtM($data['total']) }}</td>
            </tr>
        @endif
    </table>
    <div class="imp-nota">
        Se asigna al mes de emisión de la SP. Estructuras publicitarias se toman por concepto aunque el sector no sea Impuestos.
        En REBISCO la publicidad incluida en S e H de Florencio Varela se separa con el Debe − Haber de la cuenta 521120-003.
    </div>
</div>

<div class="imp-card">
    <h3>Seguridad e Higiene</h3>
    <div class="src">SP MDA tasa general + slots · MDFV</div>
    <div class="imp-dos">
        <div>
            <h4>Pagado por mes</h4>
            @php $seh = $data['seguridad_higiene']; $mx = max(1, ...array_map('abs', $seh ?: [1])); @endphp
            <div class="imp-bars">
                @for ($i = 0; $i < 12; $i++)
                    @if ($i < $nMes)
                        <div style="height:{{ max(2, abs($seh[$i] ?? 0) / $mx * 100) }}%"></div>
                    @else
                        <div class="vac" style="height:4%"></div>
                    @endif
                @endfor
            </div>
            <div class="imp-lbl">@foreach ($meses as $m)<span>{{ $m }}</span>@endforeach</div>
        </div>
        <div>
            <h4>S e H sobre ventas por mes</h4>
            <table class="imp-tbl m">
                @for ($i = 0; $i < $nMes; $i++)
                    <tr>
                        <td>{{ $meses[$i] }}</td>
                        <td class="n">{{ $fmtM($seh[$i] ?? 0) }}</td>
                        <td class="n">{{ $pct($seh[$i] ?? 0, $data['ventas'][$i] ?? 0) }}</td>
                    </tr>
                @endfor
            </table>
        </div>
    </div>
</div>

@if (!empty($data['conceptos_sin_mapear']))
    <div class="alert alert-warning">
        Conceptos SP sin clasificar: {{ implode(', ', $data['conceptos_sin_mapear']) }}
    </div>
@endif
