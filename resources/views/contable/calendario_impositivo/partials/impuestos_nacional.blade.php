@php
    $g = $data['dj']['ganancias'];
    $bp = $data['dj']['bp'];
    $esp = $data['especifico'];
    $iva = $data['iva'];
    $dyc = $data['dyc'];
    $pf = (int) ($g['periodo_fiscal'] ?? ($anio - 1));
@endphp

<div class="imp-expl">
    <b>Año de gestión {{ $anio }}:</b> Ganancias y Bienes Personales muestran la DJ del
    <b>período {{ $pf }}</b>, presentada en {{ $anio }}. IVA, Específico y débitos y créditos muestran los meses de {{ $anio }}.
</div>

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

{{-- Ganancias --}}
<div class="imp-card">
    <h3>Ganancias · período {{ $pf }}</h3>
    <div class="src">DJ F.713 presentada en {{ $anio }} · carga anual manual</div>
    <div class="imp-dos">
        <div>
            <h4>Determinación y saldo a favor</h4>
            <table class="imp-tbl">
                <tr><td>Resultado impositivo</td><td class="n">{{ $fmt($g['resultado_impositivo']) }}</td></tr>
                <tr><td>Impuesto determinado</td><td class="n">{{ $fmt($g['impuesto_determinado']) }}</td></tr>
                <tr><td>Retenciones y percepciones</td><td class="n">{{ $fmt($g['retenciones_percepciones']) }}</td></tr>
                <tr><td>Saldo a favor período anterior</td><td class="n">{{ $fmt($g['saldo_favor_anterior']) }}</td></tr>
                <tr class="sep"><td>Saldo a favor según DJ</td><td class="n">{{ $fmt($g['saldo_favor_dj']) }}</td></tr>
                <tr><td>Compensaciones</td><td class="n">{{ $fmt(-1 * abs($g['compensaciones_total'])) }}</td></tr>
                <tr class="tot">
                    <td>Saldo a favor disponible real <span class="imp-badge imp-bf">a favor</span></td>
                    <td class="n imp-neg">{{ $fmt($g['saldo_favor_disponible']) }}</td>
                </tr>
            </table>
        </div>
        <div>
            <h4>Quebrantos acumulados <small>· se trasladan 5 años</small></h4>
            <table class="imp-tbl m">
                <tr>
                    <th>Año</th>
                    <th class="n">Generado</th>
                    <th class="n">Utilizado</th>
                    <th class="n">Remanente</th>
                    <th class="n">Vence</th>
                </tr>
                @forelse ($g['quebrantos'] as $q)
                    <tr>
                        <td>{{ $q['anio_origen'] }}</td>
                        <td class="n">
                            @if (($q['tipo'] ?? '') === 'ganancia')
                                <i>ganancia</i>
                            @elseif (($q['tipo'] ?? '') === 'absorbido')
                                <i>absorbido</i>
                            @else
                                {{ $fmt($q['generado']) }}
                            @endif
                        </td>
                        <td class="n">{{ abs($q['utilizado'] ?? 0) > 0.005 ? $fmt($q['utilizado']) : '—' }}</td>
                        <td class="n">{{ abs($q['remanente'] ?? 0) > 0.005 ? $fmt($q['remanente']) : '—' }}</td>
                        <td class="n">{{ abs($q['remanente'] ?? 0) > 0.005 ? ((int)$q['anio_origen'] + 5) : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="imp-gris">Sin quebrantos cargados. Usá Carga anual DJ.</td></tr>
                @endforelse
                @if (count($g['quebrantos']))
                    <tr class="tot">
                        <td>Total</td><td></td><td></td>
                        <td class="n">{{ $fmt(array_sum(array_column($g['quebrantos'], 'remanente'))) }}</td>
                        <td></td>
                    </tr>
                @endif
            </table>
        </div>
    </div>
</div>

{{-- Bienes Personales --}}
<div class="imp-card">
    <h3>Bienes Personales – Acciones y participaciones · período {{ $pf }}</h3>
    <div class="src">DJ F.899 · responsable sustituto · carga anual manual</div>
    <div class="imp-dos">
        <div>
            <table class="imp-tbl">
                <tr><td>Impuesto determinado (0,5 % del PN)</td><td class="n">{{ $fmt($bp['impuesto_determinado']) }}</td></tr>
                <tr><td>Compensado con saldo a favor Ganancias</td><td class="n">{{ $fmt(-1 * abs($bp['compensado_ganancias'])) }}</td></tr>
                <tr><td>Compensado con saldo a favor IVA</td><td class="n">{{ $fmt(-1 * abs($bp['compensado_iva'])) }}</td></tr>
                <tr class="tot">
                    <td>Pagado en efectivo <span class="imp-badge imp-bp">pagado</span></td>
                    <td class="n imp-pos">{{ $fmt($bp['pagado_efectivo']) }}</td>
                </tr>
            </table>
        </div>
        <div>
            <h4>Variación</h4>
            <table class="imp-tbl">
                <tr><td>Período {{ $pf - 1 }}</td><td class="n">{{ $fmt($bp['periodo_anterior']) }}</td></tr>
                <tr><td>Período {{ $pf }}</td><td class="n">{{ $fmt($bp['impuesto_determinado']) }}</td></tr>
            </table>
            @if (abs($bp['periodo_anterior']) > 0.005)
                <div class="imp-nota">
                    Variación interanual
                    {{ number_format((((float)$bp['impuesto_determinado'] / (float)$bp['periodo_anterior']) - 1) * 100, 0, ',', '') }} %.
                </div>
            @endif
        </div>
    </div>
</div>

{{-- Específico --}}
<div class="imp-card">
    <h3>Impuesto Específico (apuestas) · {{ $anio }}</h3>
    <div class="src">Cuenta 521120-010 · Pagado = Debe · A cargo = Debe − Haber</div>
    <div class="imp-dos">
        <div>
            <table class="imp-tbl m">
                <tr><th>Mes</th><th class="n">Pagado</th><th class="n">A cargo cía</th><th class="n">%</th></tr>
                @for ($i = 0; $i < $nMes; $i++)
                    <tr>
                        <td>{{ $meses[$i] }}</td>
                        <td class="n">{{ $fmt($esp['pagado'][$i] ?? 0) }}</td>
                        <td class="n">{{ $fmt($esp['a_cargo'][$i] ?? 0) }}</td>
                        <td class="n">{{ $pct($esp['a_cargo'][$i] ?? 0, $esp['pagado'][$i] ?? 0) }}</td>
                    </tr>
                @endfor
                <tr class="tot">
                    <td>Total</td>
                    <td class="n">{{ $fmt($esp['total_pagado']) }}</td>
                    <td class="n">{{ $fmt($esp['total_a_cargo']) }}</td>
                    <td class="n">{{ number_format($esp['pct_a_cargo'], 2, ',', '') }} %</td>
                </tr>
            </table>
        </div>
        <div>
            <h4>% a cargo de la compañía</h4>
            <div class="imp-big">{{ number_format($esp['pct_a_cargo'], 2, ',', '') }} %</div>
            <div class="imp-nota">
                Del total pagado ({{ $fmt($esp['total_pagado']) }}),
                {{ $fmt($esp['total_pagado'] - $esp['total_a_cargo']) }} se retiene en el slot;
                {{ $fmt($esp['total_a_cargo']) }} es costo de la compañía.
            </div>
            <h4 style="margin-top:16px">Pagado por mes</h4>
            @php $mx = max(1, ...array_map('abs', $esp['pagado'] ?: [1])); @endphp
            <div class="imp-bars">
                @for ($i = 0; $i < 12; $i++)
                    @if ($i < $nMes)
                        <div style="height:{{ max(2, abs($esp['pagado'][$i] ?? 0) / $mx * 100) }}%"></div>
                    @else
                        <div class="vac" style="height:4%"></div>
                    @endif
                @endfor
            </div>
            <div class="imp-lbl">@foreach ($meses as $m)<span>{{ $m }}</span>@endforeach</div>
        </div>
    </div>
</div>

{{-- IVA --}}
<div class="imp-card">
    <h3>IVA · {{ $anio }}</h3>
    <div class="src">Saldo final de mes · a favor = cierre 114010-004 · a pagar = Haber 214010-010 sin asiento de apertura · en millones</div>
    <table class="imp-tbl m">
        <tr>
            <th>En millones</th>
            @for ($i = 0; $i < $nMes; $i++)
                <th class="n">{{ $meses[$i] }}</th>
            @endfor
            <th class="n">A pagar</th>
        </tr>
        <tr>
            <td>Saldo final de mes <span class="imp-gris">(+ a pagar / − a favor)</span></td>
            @for ($i = 0; $i < $nMes; $i++)
                @php $v = (float)($iva['saldo_final'][$i] ?? 0); @endphp
                <td class="n {{ $v > 0.5 ? 'imp-pos' : ($v < -0.5 ? 'imp-neg' : '') }}">{{ $fmtM($v) }}</td>
            @endfor
            <td class="n"><b>{{ $fmtM($iva['a_pagar_anio'] ?? 0) }}</b></td>
        </tr>
    </table>
    <div class="imp-nota">
        El débito fiscal no se muestra: la 214010-009 solo tiene lo facturado y la provisión la cancela todos los meses.
        A pagar en el año: {{ $fmt($iva['a_pagar_anio'] ?? 0) }}.
        Saldo a favor al último cierre: {{ $fmt($iva['saf_ultimo'] ?? 0) }}.
    </div>
</div>

{{-- Débitos y créditos --}}
<div class="imp-card">
    <h3>Impuesto a los débitos y créditos (Ley 25.413) · {{ $anio }}</h3>
    <div class="src">Cuenta 214010-005 · computable aproximado del mayor</div>
    <div class="imp-dos">
        <div>
            <h4>Computable por mes</h4>
            @php $dmx = max(1, ...array_map('abs', $dyc['mensual'] ?: [1])); @endphp
            <div class="imp-bars">
                @for ($i = 0; $i < 12; $i++)
                    @if ($i < $nMes)
                        <div style="height:{{ max(2, abs($dyc['mensual'][$i] ?? 0) / $dmx * 100) }}%"></div>
                    @else
                        <div class="vac" style="height:4%"></div>
                    @endif
                @endfor
            </div>
            <div class="imp-lbl">@foreach ($meses as $m)<span>{{ $m }}</span>@endforeach</div>
            <table class="imp-tbl" style="margin-top:10px">
                <tr><td>Computable {{ $anio }}</td><td class="n">{{ $fmt($dyc['total']) }}</td></tr>
                <tr><td>Promedio mensual</td><td class="n">{{ $fmt($dyc['promedio']) }}</td></tr>
            </table>
        </div>
        <div>
            <h4>Saldo disponible contra Ganancias</h4>
            <div class="imp-big imp-neg">{{ $fmt($dyc['disponible']) }}</div>
            <div class="imp-nota">Saldo ejercicio de la 214010-005. Con quebranto el crédito se acumula sin aplicar.</div>
        </div>
    </div>
</div>
