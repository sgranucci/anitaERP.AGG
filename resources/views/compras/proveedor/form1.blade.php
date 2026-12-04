<div id="tab1" class="form1 tab-content">
		<div class="row">
			<div class="col-sm-6">
				<div class="form-group row">
    				<label for="nombre" class="col-lg-2 col-form-label requerido">Nombre</label>
    				<div class="col-lg-8">
    					<input type="text" name="nombre" id="nombre" class="form-control" value="{{old('nombre', $data->nombre ?? request('nombre'))}}" required/>
    				</div>
				</div>
				<div class="form-group row">
    				<label for="fantasia" class="col-lg-2 col-form-label">Fantas&iacute;a</label>
    				<div class="col-lg-8">
    					<input type="text" name="fantasia" id="fantasia" class="form-control" value="{{old('fantasia', $data->fantasia ?? '')}}">
    				</div>
				</div>
				<div class="form-group row">
    				<label for="contacto" class="col-lg-2 col-form-label">Contacto</label>
    				<div class="col-lg-8">
    					<input type="text" name="contacto" id="contacto" class="form-control" value="{{old('contacto', $data->contacto ?? '')}}">
    				</div>
				</div>
				<div class="form-group row">
    				<label for="telefono" class="col-lg-2 col-form-label">Telefono</label>
                    <span class="input-group-text"><i class="fas fa-phone"></i></span>
    				<div class="col-lg-5">
    					<input type="text" name="telefono" id="telefono" class="form-control" value="{{old('telefono', $data->telefono ?? '')}}"/>
    				</div>
					<label for="tiposervicio_proveedor" class="col-lg-2 col-form-label">Tipo de Servicio</label>
					<select name="tiposervicio_proveedor_id" id="tiposervicio_proveedor_id" data-placeholder="Tipo de servicio" class="col-lg-2 form-control" data-fouc>
						<option value="">-- Seleccionar --</option>
						@foreach($tiposervicio_proveedor_query as $key => $value)
							@if( (int) $value->id == (int) old('tiposervicio_proveedor_id', $data->tiposervicio_proveedor_id ?? ''))
								<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
							@else
								<option value="{{ $value->id }}">{{ $value->nombre }}</option>    
							@endif
						@endforeach
					</select>

				</div>
			</div>
			<div class="col-sm-6">
				@if (\App\Support\Compras\ProveedorListadoFiltros::filtroEmpresaActivo())
					@include('includes.form-empresa-asignada', [
						'empresa_query' => $empresa_query ?? collect(),
						'empresa_id' => old('empresa_id', $data->empresa_id ?? null),
						'required' => false,
						'permite_vacio' => true,
						'opcion_vacia' => '-- Para todas las empresas --',
						'col_label' => 'col-lg-3',
						'col_input' => 'col-lg-8',
					])
				@else
					{{-- Sin selector de empresa: consulta de cuentas asume empresa_id=1. --}}
					<input type="hidden" id="empresa_id" name="empresa_consulta_cuentacontable" value="1">
				@endif
				<div class="form-group row">
   					<label for="email" class="col-lg-3 col-form-label">Email</label>
   					<span class="input-group-text"><i class="fas fa-envelope"></i></span>
   					<div class="col-lg-8">
   						<input type="text" name="email" id="email" class="form-control" value="{{old('email', $data->email ?? '')}}" placeholder="{{ \App\Support\Mail\EmailsMultiplesSupport::PLACEHOLDER }}" title="{{ \App\Support\Mail\EmailsMultiplesSupport::TITLE }}" autocomplete="off" maxlength="255">
   					</div>
				</div>
				<div class="form-group row">
   					<label for="emailoc" class="col-lg-3 col-form-label">Email OC</label>
   					<span class="input-group-text"><i class="fas fa-envelope"></i></span>
   					<div class="col-lg-8">
   						<input type="text" name="emailoc" id="emailoc" class="form-control" value="{{old('emailoc', $data->emailoc ?? '')}}" placeholder="{{ \App\Support\Mail\EmailsMultiplesSupport::PLACEHOLDER }}" title="{{ \App\Support\Mail\EmailsMultiplesSupport::TITLE }}" autocomplete="off" maxlength="255">
   					</div>
				</div>				
				<div class="form-group row">
    				<label for="urlweb" class="col-lg-3 col-form-label">URL Web</label>
                    <span class="input-group-text"><i class="fas fa-laptop"></i></span>
    				<div class="col-lg-7">
    					<input type="text" name="urlweb" id="urlweb" class="form-control" value="{{old('urlweb', $data->urlweb ?? '')}}">
    				</div>
    			</div>
				<div class="form-group row">
					<label for="tipoe" class="col-lg-3 col-form-label requerido">Tipo de Empresa</label>
					<select name="tipoempresa_id" id="tipoempresa_id" data-placeholder="Tipo de empresa" class="col-lg-3 form-control" required data-fouc>
						<option value="">-- Seleccionar --</option>
						@foreach($tipoempresa_query as $key => $value)
							@if( (int) $value->id == (int) old('tipoempresa_id', $data->tipoempresa_id ?? ''))
								<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
							@else
								<option value="{{ $value->id }}">{{ $value->nombre }}</option>    
							@endif
						@endforeach
					</select>
					<label for="estado" class="col-lg-2 col-form-label requerido">Estado</label>
					<select id="estado" name="estado" class="col-lg-3 form-control" required>
						<option value="">-- Elija estado --</option>
						@foreach ($estado_enum as $value => $estado)
							<option value="{{ $estado }}"
								@if (old('estado', $data->estado ?? 'Alta Pendiente') == $estado) selected @endif
								>{{ $estado }}</option>
						@endforeach
					</select>
				</div>
			</div>
		</div>
		<div class='col-md-12'>
        	<div class="row mt-0">
				<div class="col-md-3">
					<div class="form-group">
						<label class="requerido" >Condici&oacute;n de pago</label>
						<select name="condicionpago_id" id="condicionpago_id" data-placeholder="Condición de pago" class="form-control" required data-fouc>
							<option value="">-- Seleccionar Cond. Pago --</option>
							@foreach($condicionpago_query as $key => $value)
								@if( (int) $value->id == (int) old('condicionpago_id', $data->condicionpago_id ?? ''))
									<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
								@else
									<option value="{{ $value->id }}">{{ $value->nombre }}</option>    
								@endif
							@endforeach
						</select>
					</div>
				</div>
        		<div class="col-md-3">
					<div class="form-group">
						<label>Condici&oacute;n de compra</label>
						<select name="condicioncompra_id" id="condicioncompra_id" data-placeholder="Condición de compra" class="form-control" data-fouc>
							<option value="">-- Seleccionar Cond. Compra --</option>
							@foreach($condicioncompra_query as $key => $value)
								@if( (int) $value->id == (int) old('condicioncompra_id', $data->condicioncompra_id ?? ''))
									<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
								@else
									<option value="{{ $value->id }}">{{ $value->nombre }}</option>    
								@endif
							@endforeach
						</select>
					</div>
				</div>
				<div class="col-md-3">
					<div class="form-group">
						<label>Condici&oacute;n de entrega</label>
						<select name="condicionentrega_id" id="condicionentrega_id" data-placeholder="Condición de entrega" class="form-control" data-fouc>
							<option value="">-- Seleccionar Cond. Entrega --</option>
							@foreach($condicionentrega_query as $key => $value)
								@if( (int) $value->id == (int) old('condicionentrega_id', $data->condicionentrega_id ?? ''))
									<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
								@else
									<option value="{{ $value->id }}">{{ $value->nombre }}</option>    
								@endif
							@endforeach
						</select>
					</div>
				</div>
				<div class="semaforo-horizontal">
					<div class="luz red" id="rojo"></div>
					<div class="luz yellow" id="amarillo"></div>
					<div class="luz green" id="verde"></div>
				</div>
			</div>
		</div>
		<div class="col-md-12">
			@php
				$proveedorForm = $data ?? null;
				$cuentaProveedorDefaultId = (int) ($cuentacontableDefaultId ?? 0);
				$cuentaContableIdSel = (int) old('cuentacontable_id', $proveedorForm->cuentacontable_id ?? $cuentaProveedorDefaultId);
				$cuentaContableMeIdSel = (int) old('cuentacontableme_id', $proveedorForm->cuentacontableme_id ?? $cuentaProveedorDefaultId);
				$cuentaContableCompraIdSel = (int) old('cuentacontablecompra_id', $proveedorForm->cuentacontablecompra_id ?? 0);

				$resolverCuentaProveedor = static function (int $id, $relacion = null) use ($cuentacontable_query) {
					if ($id <= 0) {
						return ['id' => '', 'codigo' => '', 'nombre' => ''];
					}
					if ($relacion && (int) ($relacion->id ?? 0) === $id) {
						return [
							'id' => $id,
							'codigo' => (string) ($relacion->codigo ?? ''),
							'nombre' => (string) ($relacion->nombre ?? ''),
						];
					}
					$enQuery = ($cuentacontable_query ?? collect())->firstWhere('id', $id);
					if ($enQuery) {
						return [
							'id' => $id,
							'codigo' => (string) ($enQuery->codigo ?? ''),
							'nombre' => (string) ($enQuery->nombre ?? ''),
						];
					}
					$cuenta = \App\Models\Contable\Cuentacontable::query()->find($id);

					return [
						'id' => $id,
						'codigo' => (string) ($cuenta->codigo ?? ''),
						'nombre' => (string) ($cuenta->nombre ?? ''),
					];
				};

				$cuentaMn = $resolverCuentaProveedor($cuentaContableIdSel, optional($proveedorForm)->cuentascontables);
				$cuentaMe = $resolverCuentaProveedor($cuentaContableMeIdSel, optional($proveedorForm)->cuentascontablesme);
				$cuentaCompra = $resolverCuentaProveedor($cuentaContableCompraIdSel, optional($proveedorForm)->cuentascontablescompra);
			@endphp
			@include('sueldos.partials.campo_consulta_cuentacontable', [
				'label' => 'Cuenta contable',
				'cuentaId' => $cuentaMn['id'],
				'codigo' => $cuentaMn['codigo'],
				'descripcion' => $cuentaMn['nombre'],
				'inputName' => 'cuentacontable_id',
				'inputId' => 'cuentacontable_id',
				'required' => true,
				'col_label' => 'col-lg-2 col-form-label text-right pr-2',
				'col_input' => 'col-lg-8',
			])
			@include('sueldos.partials.campo_consulta_cuentacontable', [
				'label' => 'Cuenta contable m/e',
				'cuentaId' => $cuentaMe['id'],
				'codigo' => $cuentaMe['codigo'],
				'descripcion' => $cuentaMe['nombre'],
				'inputName' => 'cuentacontableme_id',
				'inputId' => 'cuentacontableme_id',
				'required' => true,
				'col_label' => 'col-lg-2 col-form-label text-right pr-2',
				'col_input' => 'col-lg-8',
			])
			@include('sueldos.partials.campo_consulta_cuentacontable', [
				'label' => 'Cuenta contable compras',
				'cuentaId' => $cuentaCompra['id'],
				'codigo' => $cuentaCompra['codigo'],
				'descripcion' => $cuentaCompra['nombre'],
				'inputName' => 'cuentacontablecompra_id',
				'inputId' => 'cuentacontablecompra_id',
				'required' => false,
				'col_label' => 'col-lg-2 col-form-label text-right pr-2',
				'col_input' => 'col-lg-8',
			])
		</div>
		<div class="row">
			<div class="col-lg-12">
				<div class="form-group row">
				<div class="col-md-3">
				<div class="form-group">
					<label for="centrocostocompra" class="col-form-label">Centro de costo compras</label>
					<select name="centrocostocompra_id" id="centrocostocompra_id" data-placeholder="Centro de costo para compras" class="form-control" data-fouc>
						<option value="">-- Seleccionar Centro de Costo --</option>
						@foreach($centrocosto_query as $key => $value)
							@if( (int) $value->id == (int) old('centrocostocompra_id', $data->centrocostocompra_id ?? ''))
								<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
							@else
								<option value="{{ $value->id }}">{{ $value->nombre }}</option>    
							@endif
						@endforeach
					</select>
				</div></div>
				<div class="col-md-3">
				<div class="form-group">
					<label for="conceptogasto" class="col-form-label">Concepto de gasto</label>
					<select name="conceptogasto_id" id="conceptogasto_id" data-placeholder="Condición de entrega" class="form-control" data-fouc>
						<option value="">-- Seleccionar Concepto de Gasto --</option>
						@foreach($conceptogasto_query as $key => $value)
							@if( (int) $value->id == (int) old('conceptogasto_id', $data->conceptogasto_id ?? ''))
								<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
							@else
								<option value="{{ $value->id }}">{{ $value->nombre }}</option>    
							@endif
						@endforeach
					</select>
				</div>
				</div></div>
			</div>
		</div>
		<h3>Domicilio</h3>
        <div class='col-md-12'>
        	<div class="row mt-0">
        		<div class="col-md-3">
        			<div class="form-group">
        				<label class="requerido">País</label>
        				<select name="pais_id" id="pais_id" data-placeholder="País" class="form-control" required data-fouc>
        					<option value="">-- Seleccionar --</option>
        					@foreach($pais_query as $key => $value)
        						@if( (int) $value->id == (int) old('pais_id', $data->pais_id ?? ''))
        							<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
        						@else
        							<option value="{{ $value->id }}">{{ $value->nombre }}</option>    
        						@endif
        					@endforeach
        				</select>
        			</div>
        		</div>
        		<div class="col-md-3" id='prov'>
        			<div class="form-group">
        				<label class="requerido">Provincia</label>
        				<select name="provincia_id" id="provincia_id" data-placeholder="Provincia" class="form-control" required data-fouc>
        					<option value="">-- Seleccionar --</option>
        					@foreach($provincia_query as $key => $value)
        						@if( (int) $value->id == (int) old('provincia_id', $data->provincia_id ?? ''))
        							<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
        						@else
        							<option value="{{ $value->id }}">{{ $value->nombre }}</option>    
        						@endif
        					@endforeach
        				</select>
        				<input type="hidden" id="desc_provincia" name="desc_provincia" value="{{old('desc_provincia', $data->desc_provincia ?? '')}}" >
        			</div>
        		</div>
        		<div class="col-md-3" id="loc">
        			<div class="form-group">
        				<label>Localidad</label>
        				@include('configuracion.partials.campo_consulta_localidad', [
        				    'layout' => 'inline',
        				    'con_ids' => true,
        				    'localidadId' => optional($data ?? null)->localidad_id ?? '',
        				    'codigo' => optional(optional($data ?? null)->localidades)->codigo ?? '',
        				    'nombre' => optional(optional($data ?? null)->localidades)->nombre
        				        ?: (optional($data ?? null)->desc_localidad ?? ''),
        				    'provinciaSource' => '#provincia_id',
        				    'extra_class' => 'w-100',
        				])
        			</div>
        		</div>
        		<div class="col-md-3">
        			<div class="form-group">
        				<label>Código Postal</label>
        				<input type="text" name="codigopostal" id="codigopostal" value="{{old('codigopostal', $data['codigopostal'] ?? '')}}" class="form-control" placeholder="Codigo Postal">
        			</div>
        		</div>
			</div>
		</div>
		<div class="row">
			<div class="col-lg-12">
				<div class="form-group row">
    				<label for="domicilio" class="col-lg-2 col-form-label requerido">Direcci&oacuten</label>
    				<div class="col-lg-4">
    					<input type="text" name="domicilio" id="domicilio" class="form-control" value="{{old('domicilio', $data->domicilio ?? '')}}" required/>
    				</div>
    				<div class="col-lg-4">
					@if ($tasaarba != '')
    					<label for="Tasaarba" style="padding: 0px;" class="col-form-label">Tasa ret. ARBA: {{$tasaarba}}</label>
					@endif
					@if ($tasacaba != '')
    					<label for="Tasacaba" style="padding: 0px;" class="col-form-label">Tasa ret. CABA: {{$tasacaba}}</label>
					@endif
                    @if (!empty($data->facturas_apocrifas))
                        <span id="proveedor-apoc-estado-badge" class="badge badge-danger ml-1">Facturas ap&oacute;crifas (ARCA)</span>
                    @elseif (!empty($data->facturas_apocrifas_consulta_at))
                        <span id="proveedor-apoc-estado-badge" class="badge badge-success ml-1">Sin registro APOC ({{ $data->facturas_apocrifas_consulta_at->format('d/m/Y H:i') }})</span>
                    @else
                        <span id="proveedor-apoc-estado-badge" class="badge badge-secondary ml-1" style="display: none;"></span>
                    @endif
    				</div>
					<div class="col-lg-2">
						<label for="Tiposuspension" id="nombretiposuspension" style="padding: 0px;" class="col-form-label text-danger"></label>
					</div>
				</div>
			</div>
		</div>
		<input type="hidden" id="tipoalta" name="tipoalta" value="{{$tipoalta ?? ''}}" >
		<input type="hidden" id="tipoconsulta" name="tipoconsulta" value="{{$tipoconsulta ?? ''}}" >
		<input type="hidden" id="tiposuspension_id" name="tiposuspension_id" value="{{$data->tiposuspension_id ?? ''}}" >
		<input type="hidden" id="tiposuspensionproveedor_query" value="{{$tiposuspensionproveedor_query ?? ''}}" >
		<input type="hidden" id="semaforo" name="semaforo" value="{{$data->semaforo ?? 'Verde'}}" >
		<input type="hidden" id="codigo" name="codigo" value="{{$data->codigo ?? ''}}" >
</div>
