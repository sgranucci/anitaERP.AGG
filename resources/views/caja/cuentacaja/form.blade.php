<div class="form-group row">
    <label for="nombre" class="col-lg-3 col-form-label requerido">Nombre</label>
    <div class="col-lg-8">
    <input type="text" name="nombre" id="nombre" class="form-control" value="{{old('nombre', $data->nombre ?? '')}}" required/>
    </div>
</div>
<div class="form-group row">
    <label for="descripcion_operaciones" class="col-lg-3 col-form-label">Descripci&oacute;n operaciones</label>
    <div class="col-lg-8">
        <input type="text" name="descripcion_operaciones" id="descripcion_operaciones" class="form-control"
               maxlength="60"
               value="{{ old('descripcion_operaciones', $data->descripcion_operaciones ?? '') }}"
               placeholder="Etiqueta corta en rendiciones y pantallas operativas"/>
        <small class="form-text text-muted">Se muestra en rendici&oacute;n de m&aacute;quinas (origen Anita valormae).</small>
    </div>
</div>
<div class="form-group row">
    <label for="orden" class="col-lg-3 col-form-label text-right">Orden pos. financiera</label>
    <div class="col-lg-2">
        <input type="number" name="orden" id="orden" class="form-control" min="0" max="9999" step="1"
               value="{{ old('orden', $data->orden ?? 0) }}"/>
        <small class="form-text text-muted">Respaldo. El orden por uso (gastronom&iacute;a, m&aacute;quinas, etc.) se configura en Posici&oacute;n financiera &rarr; Orden de conceptos.</small>
    </div>
</div>
<div class="form-group row">
    <label for="codigo" class="col-lg-3 col-form-label requerido">Código</label>
    <div class="col-lg-2">
    <input type="text" name="codigo" id="codigo" class="form-control" value="{{old('codigo', $data->codigo ?? '')}}" required/>
    </div>
</div>
<div class="form-group row">
	<label for="tipocuenta" class="col-lg-3 col-form-label requerido">Tipo de cuenta</label>
	<div class="col-lg-4">
		<select id="tipocuenta" name="tipocuenta" class="form-control" required>
	    	<option value="">-- Elija tipo de cuenta --</option>
	       	@foreach($tipocuenta_enum as $tipocuenta)
				@if ($tipocuenta['valor'] == old('tipocuenta',$data->tipocuenta??''))
	       			<option value="{{ $tipocuenta['valor'] }}" selected>{{ $tipocuenta['nombre'] }}</option>
				@else
				    <option value="{{ $tipocuenta['valor'] }}">{{ $tipocuenta['nombre'] }}</option>
				@endif
	    	@endforeach
		</select>
	</div>
</div>
@php
	$esTarjetaForm = (bool) old('es_tarjeta', $data->es_tarjeta ?? false);
@endphp
<div class="form-group row">
	<label for="es_tarjeta" class="col-lg-3 col-form-label">Tarjeta / cup&oacute;n</label>
	<div class="col-lg-8">
		<div class="form-check mt-2">
			<input type="checkbox" class="form-check-input" name="es_tarjeta" id="es_tarjeta" value="1"
				{{ $esTarjetaForm ? 'checked' : '' }}>
			<label class="form-check-label" for="es_tarjeta">
				Es tarjeta (pide n&uacute;mero de cup&oacute;n / transacci&oacute;n en POS)
			</label>
		</div>
		<small class="form-text text-muted">Visa, Mastercard, MEP, Go Cuotas, etc. No aplica a efectivo, transferencia ni Mercado Pago billetera.</small>
	</div>
</div>
@php
	$visibleCierreDefault = ! empty($data->exists)
		? (bool) ($data->visible_cierre_caja ?? false)
		: ! \App\Support\Configuracion\EntornoEmpresaSupport::esFerli();
	if (session()->hasOldInput()) {
		$visibleCierreForm = (bool) old('visible_cierre_caja');
	} else {
		$visibleCierreForm = $visibleCierreDefault;
	}
@endphp
<div class="form-group row">
	<label for="visible_cierre_caja" class="col-lg-3 col-form-label text-right">Cierre de caja</label>
	<div class="col-lg-8">
		<div class="form-check mt-2">
			<input type="checkbox" class="form-check-input" name="visible_cierre_caja" id="visible_cierre_caja" value="1"
				{{ $visibleCierreForm ? 'checked' : '' }}>
			<label class="form-check-label" for="visible_cierre_caja">
				Mostrar en el cierre de caja
			</label>
		</div>
		<small class="form-text text-muted">El cierre de caja lista solo las cuentas marcadas.</small>
	</div>
</div>
@php
	$operativaDefault = ! empty($data->exists)
		? (bool) ($data->operativa ?? true)
		: true;
	if (session()->hasOldInput()) {
		$operativaForm = (bool) old('operativa');
	} else {
		$operativaForm = $operativaDefault;
	}
@endphp
<div class="form-group row">
	<label for="operativa" class="col-lg-3 col-form-label text-right">Operativa</label>
	<div class="col-lg-8">
		<div class="form-check mt-2">
			<input type="checkbox" class="form-check-input" name="operativa" id="operativa" value="1"
				{{ $operativaForm ? 'checked' : '' }}>
			<label class="form-check-label" for="operativa">
				Se puede elegir en movimientos nuevos
			</label>
		</div>
		<small class="form-text text-muted">Sin el tilde no aparece en la lupa ni se acepta el c&oacute;digo. El saldo y los comprobantes ya grabados siguen vi&eacute;ndola. Anita no se modifica.</small>
	</div>
</div>
@php
	$sinRetencionesForm = (bool) old('sin_retenciones', $data->sin_retenciones ?? false);
@endphp
<div class="form-group row">
	<label for="sin_retenciones" class="col-lg-3 col-form-label text-right">Pago a proveedores</label>
	<div class="col-lg-8">
		<div class="form-check mt-2">
			<input type="checkbox" class="form-check-input" name="sin_retenciones" id="sin_retenciones" value="1"
				{{ $sinRetencionesForm ? 'checked' : '' }}>
			<label class="form-check-label" for="sin_retenciones">
				Pago sin retenciones (no genera Ganancias / IIBB / IVA / SUSS)
			</label>
		</div>
		<small class="form-text text-muted">Una orden de pago con esta cuenta no calcula retenciones y no admite otras cuentas de caja ni cheques: el pago es solo con esta cuenta.</small>
	</div>
</div>
@php
	$bancoIdForm = old('banco_id', $data->banco_id ?? '');
	$bancoModelForm = null;
	if ((int) $bancoIdForm > 0) {
		if (($data->bancos?->id ?? null) == (int) $bancoIdForm) {
			$bancoModelForm = $data->bancos;
		} else {
			$bancoModelForm = \App\Models\Caja\Banco::query()->find((int) $bancoIdForm);
		}
	}
@endphp
@include('caja.partials.campo_consulta_banco', [
	'bancoId' => $bancoIdForm,
	'codigo' => $bancoModelForm->codigo ?? '',
	'descripcion' => $bancoModelForm->nombre ?? '',
	'label' => 'Banco',
	'inputName' => 'banco_id',
	'inputId' => 'banco_id',
	'layout' => 'form_row',
	'required' => false,
	'col_label' => 'col-lg-3',
	'col_input' => 'col-lg-8',
])
@include('includes.form-empresa-asignada', [
    'empresa_query' => $empresa_query,
    'empresa_id' => $data->empresa_id ?? null,
    'required' => false,
    'permite_vacio' => true,
    'opcion_vacia' => '-- Para todas las empresas --',
    'col_input' => 'col-lg-8',
])
<div class="form-group row" id="cuenta">
	<label for="cuentacontable_id" class="col-lg-3 col-form-label requerido">Cuenta contable</label>
	<input type="hidden" class="cuentacontable_id" id="cuentacontable_id" name="cuentacontable_id" value="{{ old('cuentacontable_id', $data->cuentacontable_id ?? '') }}">
	<div class="col-lg-2">
		<input type="text" class="codigocuentacontable form-control" id="codigocuentacontable" name="codigocuentacontable" value="{{ old('codigocuentacontable', $data->cuentacontables->codigo ?? '') }}">
	</div>
	<div class="col-lg-1">
		<button type="button" title="Consulta cuentas" class="btn-accion-tabla consultacuentacontable tooltipsC">
			<i class="fa fa-search text-primary"></i>
		</button>
	</div>
	<div class="col-lg-5">
		<input type="text" class="nombrecuentacontable form-control" id="nombrecuentacontable" name="nombrecuentacontable" value="{{ old('nombrecuentacontable', $data->cuentacontables->nombre ?? '') }}">
	</div>
</div>
<div class="form-group row">
	<label for="moneda_id" class="col-lg-3 col-form-label">Moneda</label>
	<div class="col-lg-4">
		<select name="moneda_id" id="moneda_id" data-placeholder="Moneda" class="form-control" data-fouc>
			<option value=""></option>
			@foreach($moneda_query as $key => $value)
				@if( (int) $value->id == (int) old('moneda_id', $data->moneda_id ?? ''))
					<option value="{{ $value->id }}" selected="select">{{ $value->abreviatura }}</option>
				@else
					<option value="{{ $value->id }}">{{ $value->abreviatura }}</option>
				@endif
			@endforeach
		</select>
	</div>
</div>
<div class="form-group row">
    <label for="cbu" id="cbu_label" class="col-lg-3 col-form-label">Nro. de CBU</label>
    <div class="col-lg-8">
    <input type="text" name="cbu" id="cbu" class="form-control" value="{{old('cbu', $data->cbu ?? '')}}"/>
    </div>
</div>
<div class="form-group row">
    <label for="cuenta_interbanking" class="col-lg-3 col-form-label">Cuenta Interbanking</label>
    <div class="col-lg-8">
    <input type="text" name="cuenta_interbanking" id="cuenta_interbanking" class="form-control" value="{{old('cuenta_interbanking', $data->cuenta_interbanking ?? '')}}" maxlength="255"/>
    </div>
</div>
<div class="form-group row">
	<label for="usocuentacaja_ids" class="col-lg-3 col-form-label">Usos</label>
	<div class="col-lg-8">
		<select name="usocuentacaja_ids[]" id="usocuentacaja_ids" data-placeholder="Usos de la cuenta de caja" class="form-control" data-fouc multiple>
			@php
				$selectedUsos = old('usocuentacaja_ids', ($data->exists ?? false) ? $data->usocuentacajas->pluck('id')->all() : []);
			@endphp
			@foreach($usocuentacaja_query as $value)
				@if(in_array((int) $value->id, array_map('intval', (array) $selectedUsos), true))
					<option value="{{ $value->id }}" selected="selected">{{ $value->nombre }}</option>
				@else
					<option value="{{ $value->id }}">{{ $value->nombre }}</option>
				@endif
			@endforeach
		</select>
	</div>
</div>
