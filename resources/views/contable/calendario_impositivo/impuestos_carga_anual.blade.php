@extends("theme.$theme.layout")

@section('titulo')
    Calendario impositivo · Carga anual DJ
@endsection

@section('contenido')
@php
    use App\Support\Contable\CalendarioImpositivoAccessSupport as Access;
    $gan = $payload['ganancias'];
    $bp = $payload['bienes_personales'];
    $comps = $gan?->compensaciones ?? collect();
    $quebs = $gan?->quebrantos ?? collect();
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        @include('contable.calendario_impositivo.partials.nav')

        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap:12px">
            <div>
                <h3 class="mb-0">Carga anual · Ganancias y Bienes Personales</h3>
                <div class="text-muted small">Alta y modificación por empresa y período fiscal. Queda registrado quién y cuándo.</div>
            </div>
            <a class="btn btn-outline-secondary" href="{{ route('calendario_impositivo_impuestos') }}">Volver al tablero</a>
        </div>

        <form method="get" class="form-inline mb-3" style="gap:10px">
            <label class="mr-2">Empresa
                <select name="empresa" class="form-control form-control-sm" onchange="this.form.submit()">
                    @foreach ($empresas as $e)
                        <option value="{{ $e }}" @selected($empresa === $e)>{{ $e }}</option>
                    @endforeach
                </select>
            </label>
            <label>Período fiscal
                <select name="periodo_fiscal" class="form-control form-control-sm" onchange="this.form.submit()">
                    @foreach ($periodosFiscales as $pf)
                        <option value="{{ $pf }}" @selected($periodoFiscal === $pf)>{{ $pf }}</option>
                    @endforeach
                </select>
            </label>
        </form>

        @if ($gan?->usuario)
            <div class="text-muted small mb-2">
                Última modificación: {{ Access::nombreUsuario($gan->usuario) }} · {{ $gan->updated_at?->format('d/m/Y H:i') }}
            </div>
        @endif

        <form method="post" action="{{ route('calendario_impositivo_impuestos_carga_guardar') }}">
            @csrf
            <input type="hidden" name="empresa" value="{{ $empresa }}">
            <input type="hidden" name="periodo_fiscal" value="{{ $periodoFiscal }}">

            <div class="card mb-3">
                <div class="card-header"><b>Ganancias F.713 · período {{ $periodoFiscal }}</b></div>
                <div class="card-body">
                    <div class="row">
                        @foreach ([
                            'resultado_impositivo' => 'Resultado impositivo',
                            'impuesto_determinado' => 'Impuesto determinado',
                            'retenciones_percepciones' => 'Retenciones y percepciones',
                            'anticipos' => 'Anticipos',
                            'saldo_favor_anterior' => 'Saldo a favor período anterior',
                            'saldo_favor_dj' => 'Saldo a favor según DJ (F.713)',
                        ] as $field => $label)
                            <div class="col-md-4 mb-2">
                                <label>{{ $label }}</label>
                                <input type="number" step="0.01" name="{{ $field }}" class="form-control"
                                       value="{{ old($field, $gan?->{$field} ?? 0) }}">
                            </div>
                        @endforeach
                    </div>

                    <h5 class="mt-3">Compensaciones</h5>
                    <table class="table table-sm" id="tbl-comp">
                        <thead>
                            <tr><th>Impuesto destino</th><th>Importe</th><th>Fecha</th><th></th></tr>
                        </thead>
                        <tbody>
                            @forelse ($comps as $i => $c)
                                <tr>
                                    <td><input name="compensaciones[{{ $i }}][impuesto_destino]" class="form-control form-control-sm" value="{{ $c->impuesto_destino }}"></td>
                                    <td><input type="number" step="0.01" name="compensaciones[{{ $i }}][importe]" class="form-control form-control-sm" value="{{ $c->importe }}"></td>
                                    <td><input type="date" name="compensaciones[{{ $i }}][fecha]" class="form-control form-control-sm" value="{{ optional($c->fecha)->format('Y-m-d') }}"></td>
                                    <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()">×</button></td>
                                </tr>
                            @empty
                                <tr>
                                    <td><input name="compensaciones[0][impuesto_destino]" class="form-control form-control-sm" placeholder="Bienes Personales"></td>
                                    <td><input type="number" step="0.01" name="compensaciones[0][importe]" class="form-control form-control-sm" value="0"></td>
                                    <td><input type="date" name="compensaciones[0][fecha]" class="form-control form-control-sm"></td>
                                    <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()">×</button></td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="addComp()">+ Compensación</button>

                    <h5 class="mt-3">Quebrantos</h5>
                    <table class="table table-sm" id="tbl-queb">
                        <thead>
                            <tr>
                                <th>Año origen</th>
                                <th>Tipo</th>
                                <th>Generado</th>
                                <th>Utilizado</th>
                                <th>Remanente</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($quebs as $i => $q)
                                <tr>
                                    <td><input type="number" name="quebrantos[{{ $i }}][anio_origen]" class="form-control form-control-sm" value="{{ $q->anio_origen }}"></td>
                                    <td>
                                        <select name="quebrantos[{{ $i }}][tipo]" class="form-control form-control-sm">
                                            @foreach (['quebranto','ganancia','absorbido'] as $t)
                                                <option value="{{ $t }}" @selected($q->tipo === $t)>{{ $t }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td><input type="number" step="0.01" name="quebrantos[{{ $i }}][generado]" class="form-control form-control-sm" value="{{ $q->generado }}"></td>
                                    <td><input type="number" step="0.01" name="quebrantos[{{ $i }}][utilizado]" class="form-control form-control-sm" value="{{ $q->utilizado }}"></td>
                                    <td><input type="number" step="0.01" name="quebrantos[{{ $i }}][remanente]" class="form-control form-control-sm" value="{{ $q->remanente }}"></td>
                                    <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()">×</button></td>
                                </tr>
                            @empty
                                <tr>
                                    <td><input type="number" name="quebrantos[0][anio_origen]" class="form-control form-control-sm" value="{{ $periodoFiscal }}"></td>
                                    <td>
                                        <select name="quebrantos[0][tipo]" class="form-control form-control-sm">
                                            <option value="quebranto">quebranto</option>
                                            <option value="ganancia">ganancia</option>
                                            <option value="absorbido">absorbido</option>
                                        </select>
                                    </td>
                                    <td><input type="number" step="0.01" name="quebrantos[0][generado]" class="form-control form-control-sm" value="0"></td>
                                    <td><input type="number" step="0.01" name="quebrantos[0][utilizado]" class="form-control form-control-sm" value="0"></td>
                                    <td><input type="number" step="0.01" name="quebrantos[0][remanente]" class="form-control form-control-sm" value="0"></td>
                                    <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()">×</button></td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="addQueb()">+ Quebranto</button>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header"><b>Bienes Personales F.899 · período {{ $periodoFiscal }}</b></div>
                <div class="card-body">
                    <div class="row">
                        @foreach ([
                            'bp_impuesto_determinado' => ['Impuesto determinado', $bp?->impuesto_determinado],
                            'bp_compensado_ganancias' => ['Compensado con Ganancias', $bp?->compensado_ganancias],
                            'bp_compensado_iva' => ['Compensado con IVA', $bp?->compensado_iva],
                            'bp_pagado_efectivo' => ['Pagado en efectivo', $bp?->pagado_efectivo],
                            'bp_periodo_anterior' => ['Impuesto período anterior', $bp?->periodo_anterior],
                        ] as $field => [$label, $val])
                            <div class="col-md-4 mb-2">
                                <label>{{ $label }}</label>
                                <input type="number" step="0.01" name="{{ $field }}" class="form-control"
                                       value="{{ old($field, $val ?? 0) }}">
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Guardar declaración</button>
        </form>

        <hr class="my-4">

        <h4>Mapa de conceptos SP → línea del tablero</h4>
        <p class="text-muted small">Configurable sin tocar código. Conceptos no mapeados van a «Sin clasificar».</p>

        <form method="post" action="{{ route('calendario_impositivo_impuestos_concepto_guardar') }}" class="mb-3">
            @csrf
            <div class="form-row align-items-end">
                <div class="col-md-3">
                    <label>Patrón concepto</label>
                    <input name="concepto_patron" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-2">
                    <label>Línea</label>
                    <input name="linea" class="form-control form-control-sm" required placeholder="seguridad_higiene">
                </div>
                <div class="col-md-2">
                    <label>Nivel</label>
                    <select name="nivel" class="form-control form-control-sm">
                        <option value="provincial">provincial</option>
                        <option value="municipal">municipal</option>
                    </select>
                </div>
                <div class="col-md-1">
                    <label>Orden</label>
                    <input type="number" name="orden" class="form-control form-control-sm" value="100">
                </div>
                <div class="col-md-2">
                    <button class="btn btn-sm btn-primary">Agregar</button>
                </div>
            </div>
        </form>

        <table class="table table-sm table-striped">
            <thead>
                <tr><th>Patrón</th><th>Línea</th><th>Nivel</th><th>Orden</th><th>Activo</th><th></th></tr>
            </thead>
            <tbody>
                @foreach ($conceptos as $c)
                    <tr>
                        <td>{{ $c->concepto_patron }}</td>
                        <td><code>{{ $c->linea }}</code></td>
                        <td>{{ $c->nivel }}</td>
                        <td>{{ $c->orden }}</td>
                        <td>{{ $c->activo ? 'sí' : 'no' }}</td>
                        <td>
                            <form method="post" action="{{ route('calendario_impositivo_impuestos_concepto_eliminar', $c->id) }}"
                                  onsubmit="return confirm('¿Eliminar?')">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

@section('scripts')
<script>
let compIdx = {{ max(1, $comps->count()) }};
let quebIdx = {{ max(1, $quebs->count()) }};
function addComp(){
  const tb=document.querySelector('#tbl-comp tbody');
  const i=compIdx++;
  const tr=document.createElement('tr');
  tr.innerHTML=`<td><input name="compensaciones[${i}][impuesto_destino]" class="form-control form-control-sm"></td>
    <td><input type="number" step="0.01" name="compensaciones[${i}][importe]" class="form-control form-control-sm" value="0"></td>
    <td><input type="date" name="compensaciones[${i}][fecha]" class="form-control form-control-sm"></td>
    <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()">×</button></td>`;
  tb.appendChild(tr);
}
function addQueb(){
  const tb=document.querySelector('#tbl-queb tbody');
  const i=quebIdx++;
  const tr=document.createElement('tr');
  tr.innerHTML=`<td><input type="number" name="quebrantos[${i}][anio_origen]" class="form-control form-control-sm"></td>
    <td><select name="quebrantos[${i}][tipo]" class="form-control form-control-sm">
      <option value="quebranto">quebranto</option><option value="ganancia">ganancia</option><option value="absorbido">absorbido</option>
    </select></td>
    <td><input type="number" step="0.01" name="quebrantos[${i}][generado]" class="form-control form-control-sm" value="0"></td>
    <td><input type="number" step="0.01" name="quebrantos[${i}][utilizado]" class="form-control form-control-sm" value="0"></td>
    <td><input type="number" step="0.01" name="quebrantos[${i}][remanente]" class="form-control form-control-sm" value="0"></td>
    <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()">×</button></td>`;
  tb.appendChild(tr);
}
</script>
@endsection
