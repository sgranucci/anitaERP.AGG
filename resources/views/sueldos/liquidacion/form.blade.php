@php
    use App\Models\Sueldos\Liquidacion_Sueldos;
    $d = $data ?? null;
    $esEdicion = $d !== null;
    $periodoInput = old('periodo');
    if (! $periodoInput && $d && $d->periodo && strlen((string) $d->periodo) === 6) {
        $periodoInput = substr($d->periodo, 0, 4).'-'.substr($d->periodo, 4, 2);
    }
    $fecha = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('Y-m-d') : '';
@endphp

@if ($esEdicion)
<div class="form-group row">
    <label class="col-lg-3 control-label text-right pr-2 requerido">Empresa</label>
    <div class="col-lg-6">
        <input type="hidden" name="empresa_id" id="empresa_id" value="{{ $d->empresa_id }}">
        <input type="text" class="form-control" value="{{ optional($d->empresa)->nombre }}" readonly>
        <small class="text-muted">La empresa no se modifica una vez creada la corrida.</small>
    </div>
</div>
@else
@php
    $empresasAlta = collect($empresas ?? $empresa_query ?? []);
    $presetEmpresa = (int) ($empresaActualId ?? 0);
@endphp
@include('includes.form-empresa-asignada', [
    'empresa_query' => $empresasAlta,
    'empresa_id' => old('empresa_id', $presetEmpresa > 0 ? $presetEmpresa : null),
    'label' => $empresasAlta->count() > 1 ? 'Empresa actual' : 'Empresa',
    'col_label' => 'col-lg-3 control-label text-right pr-2',
    'col_input' => 'col-lg-6',
    'required' => true,
])
@if ($empresasAlta->count() > 1)
@php
    $modoDestino = old('destino_corrida', 'actual');
    $elegidasReplica = array_map('intval', (array) old('replica_empresa_ids', []));
    $empresaPresetReplica = (int) old('empresa_id', $presetEmpresa);
    $etiquetaEmpresaReplica = function ($emp) {
        $codigo = trim((string) ($emp->codigo ?? ''));
        $nombre = (string) ($emp->nombre ?? '');

        return $codigo !== '' ? $codigo.' — '.$nombre : $nombre;
    };
@endphp
<div class="form-group row" id="bloque-replica-empresas">
    <label class="col-lg-3 col-form-label text-right">Replicar a</label>
    <div class="col-lg-6">
        <div class="custom-control custom-radio">
            <input type="radio" id="destino_corrida_actual" name="destino_corrida" value="actual" class="custom-control-input"
                   {{ $modoDestino !== 'elegir' ? 'checked' : '' }}>
            <label class="custom-control-label" for="destino_corrida_actual">Solo la empresa actual</label>
        </div>
        <div class="custom-control custom-radio mt-1">
            <input type="radio" id="destino_corrida_elegir" name="destino_corrida" value="elegir" class="custom-control-input"
                   {{ $modoDestino === 'elegir' ? 'checked' : '' }}>
            <label class="custom-control-label" for="destino_corrida_elegir">Elegir empresas del grupo</label>
        </div>
        <div id="panel-replica-empresas" class="border rounded p-2 mt-2" style="{{ $modoDestino === 'elegir' ? '' : 'display:none' }}">
            <div class="mb-2">
                <button type="button" class="btn btn-xs btn-outline-secondary" id="btn-replica-todas">Todas</button>
                <button type="button" class="btn btn-xs btn-outline-secondary" id="btn-replica-ninguna">Ninguna</button>
            </div>
            <div style="max-height: 180px; overflow: auto;">
                @foreach ($empresasAlta as $emp)
                    <div class="custom-control custom-checkbox replica-empresa-item" data-empresa="{{ (int) $emp->id }}">
                        <input type="checkbox" class="custom-control-input replica-empresa-check"
                               id="replica_empresa_{{ (int) $emp->id }}"
                               name="replica_empresa_ids[]"
                               value="{{ (int) $emp->id }}"
                               {{ in_array((int) $emp->id, $elegidasReplica, true) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="replica_empresa_{{ (int) $emp->id }}">
                            {{ $emp->nombre }}
                            @if (! empty($emp->codigo))
                                <span class="text-muted">({{ $emp->codigo }})</span>
                            @endif
                        </label>
                    </div>
                @endforeach
            </div>
        </div>
        <small class="form-text text-muted">
            La corrida se crea en la empresa de arriba.
            Si eleg&iacute;s otras, se copia el mismo per&iacute;odo y tipo (el c&oacute;digo Anita se mantiene si est&aacute; libre).
        </small>
        @error('replica_empresa_ids')
            <div class="text-danger small">{{ $message }}</div>
        @enderror

        <div class="d-flex flex-wrap align-items-start justify-content-end mt-3" id="bloque-replica-novedades">
            <input type="hidden" name="novedad_empresas_elegidas" value="1">
            <div class="text-right">
                <button type="submit" class="btn btn-outline-primary btn-sm" name="replicar_novedades" value="1"
                        title="Copia solo novedades de vacaciones (420/422/423/430) al mismo legajo activo en otras empresas">
                    <i class="fa fa-copy"></i> Replicar vacaciones a otras empresas
                </button>
                <div class="text-muted small mt-1" id="novedades-multiempresa-destino">
                    Tambi&eacute;n en: <span id="novedades-destino-texto">{{ $empresasAlta->filter(fn ($emp) => (int) $emp->id !== $empresaPresetReplica)->map($etiquetaEmpresaReplica)->implode(', ') }}</span>
                </div>
            </div>
            <div class="d-none" id="novedades-destino-ids">
                @foreach ($empresasAlta as $emp)
                    <input type="hidden" class="novedad-empresa-check" name="novedad_empresa_ids[]"
                           data-empresa="{{ (int) $emp->id }}" data-etiqueta="{{ $etiquetaEmpresaReplica($emp) }}"
                           value="{{ (int) $emp->id }}">
                @endforeach
            </div>
            @error('novedad_empresa_ids')
                <div class="text-danger small w-100 text-right">{{ $message }}</div>
            @enderror
        </div>
    </div>
</div>
<script>
(function () {
    var actual = document.getElementById('destino_corrida_actual');
    var elegir = document.getElementById('destino_corrida_elegir');
    var panel = document.getElementById('panel-replica-empresas');
    var empresa = document.getElementById('empresa_id');
    if (!actual || !elegir || !panel) return;

    function sync() {
        var modoElegir = elegir.checked;
        panel.style.display = modoElegir ? '' : 'none';
        var empresaActual = empresa ? String(empresa.value || '') : '';
        document.querySelectorAll('.replica-empresa-item').forEach(function (item) {
            var id = item.getAttribute('data-empresa');
            var input = item.querySelector('input');
            var esActual = id === empresaActual;
            item.style.display = esActual ? 'none' : '';
            if (!input) return;
            if (esActual) input.checked = false;
            input.disabled = esActual || !modoElegir;
        });
        var destinoTexto = document.getElementById('novedades-destino-texto');
        var etiquetas = [];
        document.querySelectorAll('.novedad-empresa-check').forEach(function (input) {
            var esActual = String(input.getAttribute('data-empresa') || '') === empresaActual;
            input.disabled = esActual;
            if (!esActual) etiquetas.push(input.getAttribute('data-etiqueta') || '');
        });
        if (destinoTexto) destinoTexto.textContent = etiquetas.filter(Boolean).join(', ');
    }

    actual.addEventListener('change', sync);
    elegir.addEventListener('change', sync);
    if (empresa) empresa.addEventListener('change', sync);

    var todas = document.getElementById('btn-replica-todas');
    var ninguna = document.getElementById('btn-replica-ninguna');
    if (todas) todas.addEventListener('click', function () {
        document.querySelectorAll('.replica-empresa-check').forEach(function (input) {
            if (!input.disabled) input.checked = true;
        });
    });
    if (ninguna) ninguna.addEventListener('click', function () {
        document.querySelectorAll('.replica-empresa-check').forEach(function (input) {
            input.checked = false;
        });
    });
    sync();
})();
</script>
@endif
@endif

{{-- Código Anita (mael_liquidacion). El id de la corrida es el PK automático del ERP. --}}
<div class="form-group row">
    <label for="numero" class="col-lg-3 col-form-label text-right">C&oacute;digo Anita @if($esEdicion)<span class="text-danger">*</span>@endif</label>
    <div class="col-lg-3">
        <input type="number" name="numero" id="numero" class="form-control" min="1"
               value="{{ old('numero', $d->numero ?? ($numeroSugerido ?? '')) }}"
               placeholder="Autom&aacute;tico si se deja vac&iacute;o"
               @if($esEdicion) required @endif
               data-url-proximo="{{ route('proximo_numero_liquidacion_sueldos') }}">
        <small class="form-text text-muted">
            N&deg; de corrida operativo (Anita). El ID interno del ERP es autom&aacute;tico.
            @if(! $esEdicion) Si lo dej&aacute;s vac&iacute;o se asigna el pr&oacute;ximo disponible. @endif
        </small>
    </div>
</div>

{{-- Espejo help_4 l-recibolargo: Todos / Empresa actual / Multiempresa --}}
<div class="form-group row">
    <label for="alcance" class="col-lg-3 col-form-label text-right">Alcance empresas</label>
    <div class="col-lg-6">
        <select name="alcance" id="alcance" class="form-control" @if($esEdicion && !($d->esEditable() ?? true)) disabled @endif>
            @foreach (Liquidacion_Sueldos::ALCANCES as $val => $label)
                <option value="{{ $val }}" {{ old('alcance', $d->alcance ?? 'todos') === $val ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
        <small class="form-text text-muted">
            Como Anita: <em>Todos</em> liquida/emite la empresa elegida;
            <em>Empresa actual</em> solo legajos mono-empresa;
            <em>Multiempresa</em> solo legajos en varias empresas y al emitir el recibo incluye las otras empresas del mismo per&iacute;odo/tipo.
        </small>
    </div>
</div>

<div class="form-group row">
    <label class="col-lg-3 col-form-label text-right">Descripci&oacute;n <span class="text-danger">*</span></label>
    <div class="col-lg-6">
        <input type="text" name="descripcion" class="form-control" maxlength="60" required
               value="{{ old('descripcion', $d->descripcion ?? '') }}" placeholder="Ej: Sueldos julio 2026">
    </div>
</div>

<div class="form-group row">
    <label class="col-lg-3 col-form-label text-right">Tipo <span class="text-danger">*</span></label>
    <div class="col-lg-6">
        <select name="tipo" id="tipo_liquidacion" class="form-control" required>
            @foreach(Liquidacion_Sueldos::TIPOS as $k => $v)
                <option value="{{ $k }}" {{ old('tipo', $d->tipo ?? 'mensual') === $k ? 'selected' : '' }}>{{ $v }}</option>
            @endforeach
        </select>
    </div>
</div>

@php
    $tipoActual = old('tipo', $d->tipo ?? 'mensual');
    $tipoVacActual = (int) old('tipo_vacaciones', $d->tipo_vacaciones ?? Liquidacion_Sueldos::TIPO_VACACIONES_AMBOS);
@endphp
<div class="form-group row" id="bloque-tipo-vacaciones" style="{{ $tipoActual === 'vacaciones' ? '' : 'display:none' }}">
    <label for="tipo_vacaciones" class="col-lg-3 col-form-label text-right">Vacaciones (LVAC) <span class="text-danger">*</span></label>
    <div class="col-lg-6">
        <select name="tipo_vacaciones" id="tipo_vacaciones" class="form-control">
            @foreach (Liquidacion_Sueldos::TIPOS_VACACIONES as $cod => $label)
                <option value="{{ $cod }}" {{ $tipoVacActual === (int) $cod ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
        <small class="form-text text-muted">
            Por defecto <em>Plus y adelanto</em> liquida el 422 y el 420 juntos.
            «Solo…» restringe a un concepto. El 430 (descuento) va en la corrida mensual.
        </small>
    </div>
</div>

@php
    $motLiqId = (int) old('motivoegreso_id', $d->motivoegreso_id ?? 0);
    $motLiq = $motLiqId > 0
        ? (isset($d) && optional($d->motivoegreso)->id === $motLiqId
            ? $d->motivoegreso
            : \App\Models\Sueldos\Motivoegreso_Sueldos::query()->find($motLiqId))
        : null;
@endphp
<div id="bloque-motivo-egreso" style="{{ $tipoActual === 'final' ? '' : 'display:none' }}">
    @include('sueldos.partials.campo_consulta_maestro_sueldos', [
        'maestro' => 'motivoegreso',
        'registroId' => $motLiq->id ?? '',
        'codigo' => $motLiq->codigo ?? '',
        'descripcion' => $motLiq->descripcion ?? '',
        'label' => 'Motivo de egreso',
        'inputName' => 'motivoegreso_id',
        'inputId' => 'motivoegreso_id',
        'col_label' => 'col-lg-3',
        'col_input' => 'col-lg-6',
    ])
    <div class="form-group row">
        <div class="col-lg-3"></div>
        <div class="col-lg-6">
            <small class="form-text text-muted mt-n2">
                Vac&iacute;o = todos los motivos (bajas del per&iacute;odo). Solo aplica a corridas tipo
                <em>Liquidaci&oacute;n final</em>. Las f&oacute;rmulas usan
                <code>empleado.motivo_egreso_clase</code> de cada legajo.
            </small>
        </div>
    </div>
</div>
<script>
(function () {
    var sel = document.getElementById('tipo_liquidacion');
    var bloqueFinal = document.getElementById('bloque-motivo-egreso');
    var bloqueVac = document.getElementById('bloque-tipo-vacaciones');
    var selVac = document.getElementById('tipo_vacaciones');
    if (!sel) return;
    function sync() {
        if (bloqueFinal) bloqueFinal.style.display = sel.value === 'final' ? '' : 'none';
        if (bloqueVac) bloqueVac.style.display = sel.value === 'vacaciones' ? '' : 'none';
        if (selVac) selVac.required = sel.value === 'vacaciones';
        sugerirVentanaDevengado();
    }
    sel.addEventListener('change', sync);
    sync();
})();

/**
 * 1ra quincena → 01–15; 2da → 16–último día; resto → mes completo.
 * Vacaciones: si la descripción dice 1RA/2DA QUINC, usa esa ventana.
 */
function sugerirVentanaDevengado(forzar) {
    var periodo = document.querySelector('input[name="periodo"]');
    var desde = document.querySelector('input[name="periodo_desde"]');
    var hasta = document.querySelector('input[name="periodo_hasta"]');
    var tipo = document.getElementById('tipo_liquidacion');
    var desc = document.querySelector('input[name="descripcion"]');
    if (!periodo || !desde || !hasta || !tipo || !periodo.value) return;
    if (!forzar && desde.value && hasta.value) return;

    var parts = periodo.value.split('-');
    if (parts.length < 2) return;
    var y = parseInt(parts[0], 10);
    var m = parseInt(parts[1], 10);
    if (!y || !m) return;
    var pad = function (n) { return (n < 10 ? '0' : '') + n; };
    var ultimo = new Date(y, m, 0).getDate();
    var t = tipo.value;
    var dtxt = ((desc && desc.value) || '').toUpperCase();
    var ventana = 'mes';
    if (t === 'quincena_1' || (t === 'vacaciones' && /1\s*RA|1RA|PRIMERA/.test(dtxt))) {
        ventana = '1q';
    } else if (t === 'quincena_2' || (t === 'vacaciones' && /2\s*DA|2DA|SEGUNDA/.test(dtxt))) {
        ventana = '2q';
    }
    if (ventana === '1q') {
        desde.value = y + '-' + pad(m) + '-01';
        hasta.value = y + '-' + pad(m) + '-15';
    } else if (ventana === '2q') {
        desde.value = y + '-' + pad(m) + '-16';
        hasta.value = y + '-' + pad(m) + '-' + pad(ultimo);
    } else {
        desde.value = y + '-' + pad(m) + '-01';
        hasta.value = y + '-' + pad(m) + '-' + pad(ultimo);
    }
}
document.addEventListener('DOMContentLoaded', function () {
    var periodo = document.querySelector('input[name="periodo"]');
    var tipo = document.getElementById('tipo_liquidacion');
    var desc = document.querySelector('input[name="descripcion"]');
    if (periodo) periodo.addEventListener('change', function () { sugerirVentanaDevengado(true); });
    if (tipo) tipo.addEventListener('change', function () { sugerirVentanaDevengado(true); });
    if (desc) desc.addEventListener('change', function () { sugerirVentanaDevengado(true); });
});
</script>

<div class="form-group row">
    <label class="col-lg-3 col-form-label text-right">Per&iacute;odo <span class="text-danger">*</span></label>
    <div class="col-lg-3">
        <input type="month" name="periodo" class="form-control" required value="{{ $periodoInput }}">
    </div>
    <label class="col-lg-2 col-form-label text-right">Devengado</label>
    <div class="col-lg-2">
        <input type="date" name="periodo_desde" class="form-control" value="{{ old('periodo_desde', $fecha($d->periodo_desde ?? null)) }}" title="Desde">
    </div>
    <div class="col-lg-2">
        <input type="date" name="periodo_hasta" class="form-control" value="{{ old('periodo_hasta', $fecha($d->periodo_hasta ?? null)) }}" title="Hasta">
    </div>
    <div class="col-lg-9 offset-lg-3">
        <small class="form-text text-muted">
            Quincenas: 1ra = 01 al 15 del mes; 2da = 16 al &uacute;ltimo d&iacute;a. En vacaciones us&aacute; la misma ventana seg&uacute;n la quincena que liquid&aacute;s.
        </small>
    </div>
</div>

<div class="form-group row">
    <label class="col-lg-3 col-form-label text-right">Fecha liquidaci&oacute;n</label>
    <div class="col-lg-3">
        <input type="date" name="fecha_liquidacion" class="form-control" value="{{ old('fecha_liquidacion', $fecha($d->fecha_liquidacion ?? null)) }}">
    </div>
    <label class="col-lg-2 col-form-label text-right">Fecha pago</label>
    <div class="col-lg-3">
        <input type="date" name="fecha_pago" class="form-control" value="{{ old('fecha_pago', $fecha($d->fecha_pago ?? null)) }}">
    </div>
</div>

<div class="form-group row">
    <label class="col-lg-3 col-form-label text-right">Lugar de pago</label>
    <div class="col-lg-6">
        <input type="text" name="lugar_pago" class="form-control" maxlength="60" value="{{ old('lugar_pago', $d->lugar_pago ?? '') }}">
    </div>
</div>

<div class="form-group row">
    <label class="col-lg-3 col-form-label text-right">Opciones</label>
    <div class="col-lg-6">
        <div class="custom-control custom-checkbox">
            <input type="checkbox" class="custom-control-input" id="simulacion" name="simulacion" value="1"
                   {{ old('simulacion', $d->simulacion ?? false) ? 'checked' : '' }}>
            <label class="custom-control-label" for="simulacion">Simulaci&oacute;n (no impacta acumuladores)</label>
        </div>
        <div class="custom-control custom-checkbox mt-1">
            <input type="checkbox" class="custom-control-input" id="acumula_novedades" name="acumula_novedades" value="1"
                   {{ old('acumula_novedades', $d->acumula_novedades ?? true) ? 'checked' : '' }}>
            <label class="custom-control-label" for="acumula_novedades">Acumula novedades del per&iacute;odo</label>
        </div>
    </div>
</div>

@include('sueldos.liquidacion.partials.seleccion_empleados')

<div class="card card-outline card-secondary mt-2">
    <div class="card-header py-1"><h3 class="card-title">Dep&oacute;sito bancario (opcional)</h3></div>
    <div class="card-body">
        <div class="form-group row mb-1">
            <label class="col-lg-3 col-form-label text-right">Banco</label>
            <div class="col-lg-6">
                <input type="text" name="banco_deposito" class="form-control" maxlength="60" value="{{ old('banco_deposito', $d->banco_deposito ?? '') }}">
            </div>
        </div>
        <div class="form-group row mb-1">
            <label class="col-lg-3 col-form-label text-right">Per&iacute;odo dep&oacute;sito</label>
            <div class="col-lg-3">
                <input type="text" name="periodo_deposito" class="form-control" maxlength="15" value="{{ old('periodo_deposito', $d->periodo_deposito ?? '') }}">
            </div>
            <label class="col-lg-2 col-form-label text-right">&Uacute;lt. dep&oacute;sito</label>
            <div class="col-lg-3">
                <input type="date" name="fecha_ultimo_deposito" class="form-control" value="{{ old('fecha_ultimo_deposito', $fecha($d->fecha_ultimo_deposito ?? null)) }}">
            </div>
        </div>
    </div>
</div>

<div class="form-group row mt-2">
    <label class="col-lg-3 col-form-label text-right">Observaci&oacute;n</label>
    <div class="col-lg-6">
        <textarea name="observacion" class="form-control" rows="2" maxlength="2000">{{ old('observacion', $d->observacion ?? '') }}</textarea>
    </div>
</div>
