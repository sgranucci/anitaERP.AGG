@extends("theme.$theme.layout")

@section('titulo')
    Calendario impositivo · Impuestos
@endsection

@section('styles')
<style>
.imp-sub{display:flex;gap:6px;margin-bottom:12px;flex-wrap:wrap}
.imp-sub a{padding:6px 14px;border-radius:14px;font-size:12px;background:#e4e8ee;color:#556;text-decoration:none}
.imp-sub a.on{background:#1f6fb2;color:#fff;font-weight:600}
.imp-filtros{display:flex;gap:10px;align-items:center;margin-bottom:12px;font-size:13px;flex-wrap:wrap}
.imp-filtros .badge-ok{margin-left:auto;background:#dff3e6;color:#1e8449;padding:4px 10px;border-radius:4px;font-size:12px}
.imp-expl{background:#eaf2fb;border-left:4px solid #1f6fb2;padding:8px 12px;font-size:12px;margin-bottom:14px}
.imp-franja{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-bottom:16px}
.imp-tile{background:#fff;border-radius:6px;padding:12px 14px;box-shadow:0 1px 2px rgba(0,0,0,.06);border:1px solid #eef}
.imp-tile .l{font-size:12px;color:#667}.imp-tile .v{font-size:19px;font-weight:600;margin-top:4px;font-variant-numeric:tabular-nums}
.imp-tile .d{font-size:11px;color:#889;margin-top:2px}
.imp-card{background:#fff;border-radius:6px;padding:14px 16px;box-shadow:0 1px 2px rgba(0,0,0,.06);border:1px solid #eef;margin-bottom:14px}
.imp-card h3{margin:0 0 2px;font-size:15px}.imp-card .src{font-size:11px;color:#889;margin-bottom:10px}
.imp-dos{display:grid;grid-template-columns:1fr 1fr;gap:22px}
@media(max-width:900px){.imp-dos{grid-template-columns:1fr}}
.imp-card h4{margin:0 0 6px;font-size:12px;color:#1f6fb2;text-transform:uppercase;letter-spacing:.3px}
.imp-card h4 small{text-transform:none;color:#889;font-weight:400;letter-spacing:0}
.imp-tbl{width:100%;border-collapse:collapse;font-size:13px}
.imp-tbl td,.imp-tbl th{padding:5px 4px;border-bottom:1px solid #eef}
.imp-tbl td.n,.imp-tbl th.n{text-align:right;font-variant-numeric:tabular-nums}
.imp-tbl th{font-size:11px;color:#667;font-weight:600;text-align:left;border-bottom:2px solid #dde}
.imp-tbl tr.tot td{font-weight:700;border-top:2px solid #ccd;border-bottom:none}
.imp-tbl tr.sep td{border-top:2px solid #ccd}
.imp-tbl.m td,.imp-tbl.m th{font-size:12px;padding:4px 3px}
.imp-pos{color:#b03a2e}.imp-neg{color:#1e8449}.imp-gris{color:#aab}
.imp-badge{font-size:11px;padding:2px 8px;border-radius:10px;font-weight:600}
.imp-bp{background:#fde2e0;color:#b03a2e}.imp-bf{background:#dff3e6;color:#1e8449}
.imp-bars{display:flex;align-items:flex-end;gap:6px;height:90px;margin-top:6px}
.imp-bars div{flex:1;background:#1f6fb2;border-radius:2px 2px 0 0;min-height:2px}
.imp-bars div.vac{background:#e4e8ee}
.imp-lbl{display:flex;gap:6px;font-size:10px;color:#889}.imp-lbl span{flex:1;text-align:center}
.imp-nota{font-size:11px;color:#889;margin-top:8px}
.imp-big{font-size:26px;font-weight:700;color:#1f6fb2;font-variant-numeric:tabular-nums}
</style>
@endsection

@section('contenido')
@php
    use App\Support\Contable\CalendarioImpositivoImpuestosSupport as Imp;
    $fmt = function ($v) {
        if ($v === null) return '—';
        $n = (float) $v;
        $sign = $n < 0 ? '− ' : '';
        return $sign.'$ '.number_format(abs($n), 0, ',', '.');
    };
    $fmtM = function ($v) {
        if ($v === null) return '—';
        $n = (float) $v;
        $sign = $n < 0 ? '−' : '';
        return $sign.number_format(abs($n) / 1e6, 1, ',', '.');
    };
    $pct = function ($a, $b) {
        $b = (float) $b;
        if (abs($b) < 0.00001) return '—';
        return number_format(((float)$a / $b) * 100, 2, ',', '').' %';
    };
    $meses = Imp::MESES_CORTO;
    $nMes = (int) ($data['meses_cerrados'] ?? 0);
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        @include('contable.calendario_impositivo.partials.nav')

        <div class="imp-sub">
            @foreach (['nacional'=>'Nacional','provincial'=>'Provincial','municipal'=>'Municipal'] as $k=>$lab)
                <a class="{{ $nivel === $k ? 'on' : '' }}"
                   href="{{ route('calendario_impositivo_impuestos_nivel', ['nivel'=>$k,'empresa'=>$empresa,'anio'=>$anio]) }}">{{ $lab }}</a>
            @endforeach
            <a href="{{ route('calendario_impositivo_impuestos_carga', ['empresa'=>$empresa === 'Consolidado' ? 'BIYEMAS' : $empresa]) }}"
               style="margin-left:auto;background:#fff;border:1px solid #ccd">Carga anual DJ</a>
        </div>

        <form method="get" action="{{ route('calendario_impositivo_impuestos_nivel', ['nivel'=>$nivel]) }}" class="imp-filtros">
            <label>Empresa
                <select name="empresa" class="form-control form-control-sm d-inline-block" style="width:auto" onchange="this.form.submit()">
                    @foreach ($data['empresas'] as $e)
                        <option value="{{ $e }}" @selected($empresa === $e)>{{ $e }}</option>
                    @endforeach
                </select>
            </label>
            <label>Año
                <select name="anio" class="form-control form-control-sm d-inline-block" style="width:auto" onchange="this.form.submit()">
                    @foreach ($anios as $a)
                        <option value="{{ $a }}" @selected($anio === $a)>{{ $a }}</option>
                    @endforeach
                </select>
            </label>
            <span class="badge-ok">Datos ERP · ene{{ $nMes ? '–'.$meses[$nMes-1] : '' }} {{ $anio }}</span>
        </form>

        @if ($nivel === 'nacional')
            @include('contable.calendario_impositivo.partials.impuestos_nacional')
        @elseif ($nivel === 'provincial')
            @include('contable.calendario_impositivo.partials.impuestos_provincial')
        @else
            @include('contable.calendario_impositivo.partials.impuestos_municipal')
        @endif
    </div>
</div>
@endsection
