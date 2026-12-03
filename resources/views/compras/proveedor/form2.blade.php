<div id="tab2" class="form2 tab-content" style="display: none" data-arca-constancia-url="{{ route('arca_constancia_inscripcion') }}" data-retencion-sin-codigo='@json(\App\Support\Compras\ProveedorImpuestosRetencionRules::idsSinCodigo())'>
	<h3>Datos de impuestos</h3>
	<div class="row">
		<div class="col-sm-6">
			<div class="form-group row">
				<label for="nroinscripcion" class="col-lg-4 col-form-label requerido">C.U.I.T.</label>
				<div class="col-lg-3">
					<input type="text" id="nroinscripcion" name="nroinscripcion" class="form-control" placeholder="XX-XXXXXXXX-X" maxlength="13" oninput="formatarCUIT(this)" value="{{old('nroinscripcion', $data->nroinscripcion ?? request('nroinscripcion'))}}" required>
				</div>
				<button type="button" id="btn-consulta-arca-proveedor" title="Consultar padrón ARCA" class="btn-accion-tabla tooltipsC" style="padding:1px;" onclick="return window.consultaArcaProveedor?.(event)">
					<i class="fa fa-search text-primary"></i>
				</button>
				<span id="arca-loading-proveedor" style="display:none; margin-left:8px; color:#6c757d; font-size: 0.95em;">
					<i class="fa fa-spinner fa-spin" aria-hidden="true"></i> Consultando a ARCA...
				</span>
			</div>
			<div class="form-group row">
				<label for="nroIIBB" class="col-lg-4 col-form-label">Nro.IIBB</label>
				<div class="col-lg-3">
					<input type="text" name="nroIIBB" id="nroIIBB" class="form-control" value="{{old('nroIIBB', $data->nroIIBB ?? '')}}"/>
				</div>
			</div>
			<div class="form-group row">
				<label for="condicioniva_id" class="col-lg-4 col-form-label requerido">Condicion de iva.</label>
				<div class="col-lg-8">
					<select name="condicioniva_id" id="condicioniva_id" data-placeholder="Condicion de iva" class="col-lg-5 form-control" required data-fouc>
						<option value="">-- Seleccionar --</option>
						@foreach($condicioniva_query as $key => $value)
							@if( (int) $value->id == (int) old('condicioniva_id', $data->condicioniva_id ?? ''))
								<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
							@else
								<option value="{{ $value->id }}">{{ $value->nombre }}</option>    
							@endif
						@endforeach
					</select>
				</div>
				<input type="hidden" id="condicioniva_query" value="{{$condicioniva_query}}">
			</div>
			<div class="form-group row">
				<label for="letra" class="col-lg-4 col-form-label">Letra </label>
				<div class="col-lg-1">
					<input type="text" name="letra" id="letra" class="form-control" value="" readonly>
				</div>
					<label for="regimenfacturacion" class="col-lg-2 col-form-label requerido">Régimen</label>
					<select name="regimenfacturacion" class="col-lg-3 form-control" required>
						<option value="">-- Elija régimen --</option>
						@foreach ($regimenfacturacion_enum as $value => $regimenfacturacion)
							<option value="{{ $regimenfacturacion }}"
								@if (old('regimenfacturacion', $data->regimenfacturacion ?? '') == $regimenfacturacion) selected @endif
								>{{ $regimenfacturacion }}</option>
						@endforeach
					</select>
			</div>
			<div class="form-group row">
				@if ($tipoalta != 'P')
					<label for="retieneiva" class="col-lg-4 col-form-label requerido">Retiene iva</label>
				@else
					<label for="retieneiva" class="col-lg-4 col-form-label">Retiene iva</label>
				@endif
				<div class="col-lg-8">
					<select name="retieneiva" id="retieneiva" class="col-lg-5 form-control" required>
						<option value="">-- Elija retiene iva --</option>
						@foreach ($retieneiva_enum as $value => $retieneiva)
							<option value="{{ $value }}"
								@if (old('retieneiva', $data->retieneiva ?? '') == $value) selected @endif
								>{{ $retieneiva }}</option>
						@endforeach
					</select>
				</div>
			</div>
			<div class="form-group row">
				<label for="retencioniva" class="col-lg-4 col-form-label">Codigo de retención de iva</label>
				<div class="col-lg-8">
					<select name="retencioniva_id" id="retencioniva_id" data-placeholder="Codigo de retención de iva" class="col-lg-7 form-control" data-fouc>
						<option value="">-- Seleccionar Código --</option>
						@foreach($retencioniva_query as $key => $value)
							@if( (int) $value->id == (int) old('retencioniva_id', $data->retencioniva_id ?? ''))
								<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
							@else
								<option value="{{ $value->id }}">{{ $value->nombre }}</option>    
							@endif
						@endforeach
					</select>
				</div>
			</div>
			<div class="form-group row">
				@if ($tipoalta != 'P')
					<label for="agentepercepcioniva" class="col-lg-4 col-form-label requerido">Agente de perc. iva</label>
				@else
					<label for="agentepercepcioniva" class="col-lg-4 col-form-label">Agente de perc. iva</label>
				@endif
				<div class="col-lg-8">
					<select name="agentepercepcioniva" class="col-lg-7 form-control">
						<option value="">-- Elija Agente de perc. iva --</option>
						@foreach ($agentepercepcioniva_enum as $value => $agentepercepcioniva)
							<option value="{{ $value }}"
								@if (old('agentepercepcioniva', $data->agentepercepcioniva ?? '') == $value) selected @endif
								>{{ $agentepercepcioniva }}</option>
						@endforeach
					</select>
				</div>
			</div>
		</div>
		<div class="col-sm-6">
			<div class="form-group row">
				@if ($tipoalta != 'P')
					<label for="retieneganancia" class="col-lg-4 col-form-label requerido">Retiene Ganancias</label>
				@else
					<label for="retieneganancia" class="col-lg-4 col-form-label">Retiene Ganancias</label>
				@endif
				<select name="retieneganancia" id="retieneganancia" class="col-lg-3 form-control" @if ($tipoalta != 'P') required @endif>
					<option value="">-- Elija retiene ganancias --</option>
					@foreach ($retieneganancia_enum as $value => $retieneganancia)
						<option value="{{ $value }}"
							@if (old('retieneganancia', $data->retieneganancia ?? '') == $value) selected @endif
							>{{ $retieneganancia }}</option>
					@endforeach
				</select>
			</div>
			<div class="form-group row">
				@if ($tipoalta != 'P')
					<label for="condicionganancia" class="col-lg-4 col-form-label requerido">Condición de Ganancias</label>
				@else
					<label for="condicionganancia" class="col-lg-4 col-form-label">Condición de Ganancias</label>
				@endif
				<select name="condicionganancia" id="condicionganancia" class="col-lg-3 form-control" @if ($tipoalta != 'P') required @endif>
					<option value="">-- Elija condicion de ganancias --</option>
					@foreach ($condicionganancia_enum as $value => $condicionganancia)
						<option value="{{ $value }}"
							@if (old('condicionganancia', $data->condicionganancia ?? '') == $value) selected @endif
							>{{ $condicionganancia }}</option>
					@endforeach
				</select>
			</div>
			<div class="form-group row">
				<label for="retencionganancia" class="col-lg-4 col-form-label">Codigo de retención de ganancias</label>
				<select name="retencionganancia_id" id="retencionganancia_id" data-placeholder="Codigo de retención de ganancias" class="col-lg-5 form-control" data-fouc>
					<option value="">-- Seleccionar Código --</option>
					@foreach($retencionganancia_query as $key => $value)
						@if( (int) $value->id == (int) old('retencionganancia_id', $data->retencionganancia_id ?? ''))
							<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
						@else
							<option value="{{ $value->id }}">{{ $value->nombre }}</option>    
						@endif
					@endforeach
				</select>
			</div>
			@php
				$retencionFacturaALeyenda = (bool) old(
					'retencion_factura_a_leyenda',
					isset($data) ? ($data->retencion_factura_a_leyenda ?? false) : false
				);
				$codigoLeyenda = (string) config('compras_control_ganancias.retencion_factura_a_leyenda_codigo', '12');
				$retencionLeyendaId = collect($retencionganancia_query)
					->first(static fn ($row) => trim((string) ($row->codigo ?? '')) === $codigoLeyenda)
					?->id;
			@endphp
			<div class="form-group row">
				<label class="col-lg-4 col-form-label">Factura A con leyenda</label>
				<div class="col-lg-8">
					<div class="custom-control custom-checkbox">
						<input type="hidden" name="retencion_factura_a_leyenda" value="0">
						<input type="checkbox"
							class="custom-control-input"
							id="retencion_factura_a_leyenda"
							name="retencion_factura_a_leyenda"
							value="1"
							data-retencion-id="{{ $retencionLeyendaId }}"
							@if ($retencionFacturaALeyenda) checked @endif>
						<label class="custom-control-label" for="retencion_factura_a_leyenda">
							Operación sujeta a retención (tipifica el proveedor; fija código FACTURA A CON LEYENDA)
						</label>
					</div>
				</div>
			</div>
			<div class="form-group row">
				@if ($tipoalta != 'P')
					<label for="retienesuss" class="col-lg-4 col-form-label requerido">Retiene SUSS</label>
				@else
					<label for="retienesuss" class="col-lg-4 col-form-label">Retiene SUSS</label>
				@endif
				<select name="retienesuss" id="retienesuss" class="col-lg-3 form-control" @if ($tipoalta != 'P') required @endif>
					<option value="">-- Elija retiene suss --</option>
					@foreach ($retienesuss_enum as $value => $retienesuss)
						<option value="{{ $value }}"
							@if (old('retienesuss', $data->retienesuss ?? '') == $value) selected @endif
							>{{ $retienesuss }}</option>
					@endforeach
				</select>
			</div>
			<div class="form-group row">
				<label for="retencionsuss" class="col-lg-4 col-form-label">Codigo de retención de suss</label>
				<select name="retencionsuss_id" id="retencionsuss_id" data-placeholder="Codigo de retención de suss" class="col-lg-5 form-control" data-fouc>
					<option value="">-- Seleccionar Código --</option>
					@foreach($retencionsuss_query as $key => $value)
						@if( (int) $value->id == (int) old('retencionsuss_id', $data->retencionsuss_id ?? ''))
							<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
						@else
							<option value="{{ $value->id }}">{{ $value->nombre }}</option>    
						@endif
					@endforeach
				</select>
			</div>
			<div class="form-group row">
				<label for="condicionIIBB" class="col-lg-4 col-form-label">Condición de IIBB</label>
				<select name="condicionIIBB_id" id="condicionIIBB_id" data-placeholder="Condicion de retencion de ingresos brutos" class="col-lg-5 form-control" data-fouc>
					<option value="">-- Seleccionar Código --</option>
					@foreach($condicionIIBB_query as $key => $value)
						@if( (int) $value->id == (int) old('condicionIIBB_id', $data->condicionIIBB_id ?? ''))
							<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
						@else
							<option value="{{ $value->id }}">{{ $value->nombre }}</option>    
						@endif
					@endforeach
				</select>
			</div>
			<div class="form-group row">
				@if ($tipoalta != 'P')
					<label for="agentepercepcionIIBB" class="col-lg-4 col-form-label requerido">Agente de perc. IIBB</label>
				@else
					<label for="agentepercepcionIIBB" class="col-lg-4 col-form-label">Agente de perc. IIBB</label>
				@endif
				<select name="agentepercepcionIIBB" class="col-lg-3 form-control">
					<option value="">-- Elija Agente de perc. IIBB --</option>
					@foreach ($agentepercepcionIIBB_enum as $value => $agentepercepcionIIBB)
						<option value="{{ $value }}"
							@if (old('agentepercepcionIIBB', $data->agentepercepcionIIBB ?? '') == $value) selected @endif
							>{{ $agentepercepcionIIBB }}</option>
					@endforeach
				</select>
			</div>
		</div>
	</div>
	<h3>Exclusiones</h3>
	<div class="card-body">
    	<table class="table" id="exclusion-table">
    		<thead>
    			<tr>
					<th style="width: 4%;"></th>
    				<th style="width: 12%;">Desde fecha</th>
    				<th style="width: 12%;">Hasta fecha</th>
					<th>Tipo de retención</th>
    				<th style="width: 10%;">Porc.Excl.</th>
    				<th style="width: 30%;">Comentario</th>
    				<th></th>
				</tr>
    		</thead>
    		<tbody id="tbody-exclusion-table">
			@if ($data->proveedor_exclusiones ?? '') 
				@foreach (old('exclusiones', $data->proveedor_exclusiones->count() ? $data->proveedor_exclusiones : ['']) as $exclusion)
					<tr class="item-exclusion">
						<td>
							<input type="text" name="exclusiones[]" class="form-control iiexclusion" readonly value="{{ $loop->index+1 }}" />
						</td>
						<td>
							<input type="date" name="desdefechas[]" class="form-control"
								value="{{ (old('desdefechas.' . $loop->index) ?? optional($exclusion)->desdefecha) ?? '' }}" />
						</td>
						<td>
							<input type="date" name="hastafechas[]" class="form-control"
								value="{{ (old('hastafechas.' . $loop->index) ?? optional($exclusion)->hastafecha) ?? '' }}" />
						</td>
						<td>
							<select name="tiporetenciones[]" class="form-control" data-fouc>
								<option value="">-- Elija tipo de retención --</option>
								@foreach ($tiporetencion_enum as $value => $tiporetencion)
									<option value="{{ $value }}"
										@if ((string) old('tiporetenciones.'.$loop->index, optional($exclusion)->tiporetencion ?? '') === (string) $value) selected @endif
										>{{ $tiporetencion }}</option>
								@endforeach
							</select>
						</td>
						<td>
							<input type="number" name="porcentajeexclusiones[]" class="form-control"
								value="{{ (old('porcentajeexclusiones.' . $loop->index) ?? optional($exclusion)->porcentajeexclusion) ?? '' }}" />
						</td>
						<td>
							<input type="text" name="comentarios[]" class="form-control"
								value="{{ (old('comentarios.' . $loop->index) ?? optional($exclusion)->comentario) ?? '' }}" />
						</td>
						<td>
							<button style="width: 7%;" type="button" title="Elimina esta linea" class="btn-accion-tabla eliminar_exclusion tooltipsC">
								<i class="fa fa-times-circle text-danger"></i>
							</button>
						</td>
					</tr>
				@endforeach
			@endif
			</tbody>
		</table>
		@include('compras.proveedor.template2')
        <div class="row">
        	<div class="col-md-12">
        		<button id="agrega_renglon_exclusion" class="pull-right btn btn-danger">+ Agrega rengl&oacute;n</button>
        	</div>
        </div>
	</div>
	@include('compras.proveedor.partials.integrantes_ganancia', ['soloLectura' => false])
</div>

@include('compras.proveedor.arca-padron-modals')
