@extends("theme.$theme.layout")

@section('titulo')
    Configuración de compensación cliente-proveedor
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/admin/usuario/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/usuario/consulta.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/caja/compensacion/configuracion.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/compensacion/configuracion.js')) ?: time() }}"></script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">Configuración de compensación</h3>
                <div class="card-tools">
                    @if (can('listar-compensacion-cliente-proveedor', false))
                        <a href="{{ route('compensacion_cliente_proveedor') }}" class="btn btn-outline-light btn-sm">
                            <i class="fa fa-reply-all"></i> Volver
                        </a>
                    @endif
                </div>
            </div>
            <form action="{{ route('actualizar_configuracion_compensacion') }}" id="form-general" class="form-horizontal form--label-right" method="POST" autocomplete="off" data-enter-campos="1">
                @csrf
                @method('PUT')
                <div class="card-body">
                    @include('includes.form-empresa-asignada', [
                        'empresa_query' => $empresa_query,
                        'empresa_id' => $empresa_id,
                        'solo_lectura' => false,
                    ])

                    @if (! $empresa_id)
                        <div class="alert alert-warning">
                            Seleccione una empresa para editar la configuración.
                        </div>
                    @else
                        <div class="form-group row">
                            <label for="modo_asiento_default" class="col-lg-4 control-label text-right pr-2">Modo de asiento</label>
                            <div class="col-lg-4">
                                @php $modo = old('modo_asiento_default', $config->modo_asiento_default ?? 'PUENTE'); @endphp
                                <select class="form-control" name="modo_asiento_default" id="modo_asiento_default" required>
                                    <option value="PUENTE" @selected($modo === 'PUENTE')>PUENTE (recomendado)</option>
                                    <option value="DIRECTO" @selected($modo === 'DIRECTO')>DIRECTO</option>
                                </select>
                                <small class="form-text text-muted">
                                    PUENTE usa la cuenta automática <code>{{ $clave_puente }}</code>
                                    (cargar en Cuentas automáticas).
                                    @if ($cuenta_puente_id)
                                        Cuenta asignada id {{ $cuenta_puente_id }}.
                                    @else
                                        <span class="text-warning">Sin cuenta puente: al postear se usa DIRECTO (deudores ↔ proveedores).</span>
                                    @endif
                                </small>
                            </div>
                        </div>

                        <div class="form-group row">
                            <label for="tipo_asiento_abreviatura" class="col-lg-4 control-label text-right pr-2">Tipo de asiento</label>
                            <div class="col-lg-2">
                                <input type="text" class="form-control" name="tipo_asiento_abreviatura" id="tipo_asiento_abreviatura"
                                       value="{{ old('tipo_asiento_abreviatura', $config->tipo_asiento_abreviatura ?? 'COMP') }}" maxlength="8" required>
                            </div>
                        </div>

                        <div class="form-group row">
                            <label for="permite_no_vencidas_default" class="col-lg-4 control-label text-right pr-2">Comprobantes no vencidos</label>
                            <div class="col-lg-4">
                                @php $nv = old('permite_no_vencidas_default', ($config->permite_no_vencidas_default ?? true) ? '1' : '0'); @endphp
                                <select class="form-control" name="permite_no_vencidas_default" id="permite_no_vencidas_default" required>
                                    <option value="1" @selected($nv === '1')>Permitir con aviso</option>
                                    <option value="0" @selected($nv === '0')>Solo vencidos</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group row">
                            <label for="bloquea_si_retencion" class="col-lg-4 control-label text-right pr-2">Retenciones</label>
                            <div class="col-lg-4">
                                @php $br = old('bloquea_si_retencion', ($config->bloquea_si_retencion ?? false) ? '1' : '0'); @endphp
                                <select class="form-control" name="bloquea_si_retencion" id="bloquea_si_retencion" required>
                                    <option value="0" @selected($br === '0')>No recalcula / no bloquea</option>
                                    <option value="1" @selected($br === '1')>Bloquear si el proveedor está sujeto a retención</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group row">
                            <label for="permite_anulacion_fisica" class="col-lg-4 control-label text-right pr-2">Anulación física</label>
                            <div class="col-lg-4">
                                @php $af = old('permite_anulacion_fisica', ($config->permite_anulacion_fisica ?? true) ? '1' : '0'); @endphp
                                <select class="form-control" name="permite_anulacion_fisica" id="permite_anulacion_fisica" required>
                                    <option value="1" @selected($af === '1')>Permitida (mes abierto / sin cierre)</option>
                                    <option value="0" @selected($af === '0')>Solo reverso</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group row">
                            <label for="anita_reintentos_max" class="col-lg-4 control-label text-right pr-2">Reintentos Anita</label>
                            <div class="col-lg-2">
                                <input type="number" class="form-control" name="anita_reintentos_max" id="anita_reintentos_max"
                                       value="{{ old('anita_reintentos_max', $config->anita_reintentos_max ?? 3) }}" min="1" max="20" step="1" required>
                            </div>
                        </div>

                        <div class="form-group row">
                            <label for="anita_rollback_duro" class="col-lg-4 control-label text-right pr-2">Fallo Anita al postear</label>
                            <div class="col-lg-4">
                                @php $rd = old('anita_rollback_duro', ($config->anita_rollback_duro ?? false) ? '1' : '0'); @endphp
                                <select class="form-control" name="anita_rollback_duro" id="anita_rollback_duro" required>
                                    <option value="0" @selected($rd === '0')>ERP queda posteado + reintento (recomendado)</option>
                                    <option value="1" @selected($rd === '1')>Rollback duro: deshace el posteo ERP</option>
                                </select>
                                <small class="form-text text-muted">
                                    Rollback duro solo si el bridge Anita es crítico en el mismo paso; por defecto se reintenta sin deshacer CC/asiento.
                                </small>
                            </div>
                        </div>

                        <div class="form-group row">
                            <label for="mail_activo" class="col-lg-4 control-label text-right pr-2">Mail al postear</label>
                            <div class="col-lg-4">
                                @php $ma = old('mail_activo', ($config->mail_activo ?? true) ? '1' : '0'); @endphp
                                <select class="form-control" name="mail_activo" id="mail_activo" required>
                                    <option value="1" @selected($ma === '1')>Activo (config + maestros)</option>
                                    <option value="0" @selected($ma === '0')>Desactivado</option>
                                </select>
                            </div>
                        </div>

                        <hr>
                        <h5 class="mb-3">Umbrales de aprobación (árbol)</h5>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered">
                                <thead style="background:#85C1E9;color:#17202A;">
                                    <tr>
                                        <th>Moneda</th>
                                        <th class="text-right">Monto desde</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($umbrales as $i => $u)
                                        <tr>
                                            <td>
                                                {{ $u->moneda->abreviatura ?? $u->moneda_id }}
                                                — {{ $u->moneda->nombre ?? '' }}
                                                <input type="hidden" name="umbrales[{{ $i }}][moneda_id]" value="{{ $u->moneda_id }}">
                                            </td>
                                            <td>
                                                <input type="number" step="0.0001" min="0" class="form-control text-right"
                                                       name="umbrales[{{ $i }}][monto_desde]"
                                                       value="{{ old('umbrales.'.$i.'.monto_desde', $u->monto_desde) }}">
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="2" class="text-muted">Sin umbrales (se crean al elegir empresa).</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <small class="form-text text-muted mb-3">Partida: ARS 10.000.000 / USD 10.000. Importe ≥ umbral → árbol.</small>

                        <h5 class="mb-3">Firmantes del árbol</h5>
                        <div class="table-responsive mb-2">
                            <table class="table table-sm table-bordered" id="tabla-firmantes">
                                <thead style="background:#85C1E9;color:#17202A;">
                                    <tr>
                                        <th>Usuario</th>
                                        <th style="width:12%">Orden</th>
                                        <th style="width:12%">Activo</th>
                                        <th style="width:8%">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody id="tbody-firmantes-cmp">
                                    @php
                                        $firmantesForm = old('firmantes');
                                        if (! is_array($firmantesForm)) {
                                            $firmantesForm = $firmantes->map(fn ($f) => [
                                                'usuario_id' => $f->usuario_id,
                                                'usuario_codigo' => $f->usuario->usuario ?? '',
                                                'usuario_nombre' => $f->usuario->nombre ?? '',
                                                'orden' => $f->orden,
                                                'activo' => $f->activo ? '1' : '0',
                                            ])->values()->all();
                                        }
                                        if ($firmantesForm === []) {
                                            $firmantesForm = [[
                                                'usuario_id' => '',
                                                'usuario_codigo' => '',
                                                'usuario_nombre' => '',
                                                'orden' => 1,
                                                'activo' => '1',
                                            ]];
                                        }
                                    @endphp
                                    @foreach ($firmantesForm as $i => $f)
                                        <tr class="fila-firmante-cmp">
                                            <td>
                                                <div class="tm-usuario-campo d-flex flex-nowrap align-items-center" style="gap:4px;">
                                                    <input type="hidden" class="usuario_id_arbol" name="firmantes[{{ $i }}][usuario_id]"
                                                           value="{{ $f['usuario_id'] ?? '' }}">
                                                    <input type="text" class="usuario_codigo_arbol form-control form-control-sm"
                                                           value="{{ $f['usuario_codigo'] ?? '' }}"
                                                           placeholder="C&oacute;d." autocomplete="off"
                                                           style="width:8rem;flex-shrink:0;"
                                                           title="Login o ID; Enter valida; F1 consulta">
                                                    <button type="button" title="Consulta usuarios (F1)"
                                                            class="btn-accion-tabla consultausuario tooltipsC flex-shrink-0">
                                                        <i class="fa fa-search text-primary"></i>
                                                    </button>
                                                    <input type="text" class="nombreusuario form-control form-control-sm"
                                                           value="{{ $f['usuario_nombre'] ?? '' }}" readonly
                                                           placeholder="Nombre" style="min-width:0;flex:1 1 auto;">
                                                </div>
                                            </td>
                                            <td>
                                                <input type="number" class="form-control form-control-sm" name="firmantes[{{ $i }}][orden]"
                                                       value="{{ $f['orden'] ?? ($i + 1) }}" min="1" step="1">
                                            </td>
                                            <td>
                                                <select class="form-control form-control-sm" name="firmantes[{{ $i }}][activo]">
                                                    <option value="1" @selected(($f['activo'] ?? '1') === '1')>Sí</option>
                                                    <option value="0" @selected(($f['activo'] ?? '1') === '0')>No</option>
                                                </select>
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="btn-accion-tabla js-quitar-firmante-cmp" title="Quitar">
                                                    <i class="fa fa-times-circle text-danger"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <button type="button" class="btn btn-outline-primary btn-sm mb-3" id="btn-agregar-firmante-cmp">
                            <i class="fa fa-plus"></i> Agregar firmante
                        </button>
                        <small class="form-text text-muted mb-3 d-block">
                            Usuarios operativos (F1 / lupa). Orden = nivel del árbol de aprobación de la CMP.
                        </small>
                        <template id="template-firmante-cmp">
                            <tr class="fila-firmante-cmp">
                                <td>
                                    <div class="tm-usuario-campo d-flex flex-nowrap align-items-center" style="gap:4px;">
                                        <input type="hidden" class="usuario_id_arbol" name="firmantes[__IDX__][usuario_id]" value="">
                                        <input type="text" class="usuario_codigo_arbol form-control form-control-sm" value=""
                                               placeholder="C&oacute;d." autocomplete="off" style="width:8rem;flex-shrink:0;"
                                               title="Login o ID; Enter valida; F1 consulta">
                                        <button type="button" title="Consulta usuarios (F1)"
                                                class="btn-accion-tabla consultausuario tooltipsC flex-shrink-0">
                                            <i class="fa fa-search text-primary"></i>
                                        </button>
                                        <input type="text" class="nombreusuario form-control form-control-sm" value="" readonly
                                               placeholder="Nombre" style="min-width:0;flex:1 1 auto;">
                                    </div>
                                </td>
                                <td>
                                    <input type="number" class="form-control form-control-sm" name="firmantes[__IDX__][orden]"
                                           value="__ORDEN__" min="1" step="1">
                                </td>
                                <td>
                                    <select class="form-control form-control-sm" name="firmantes[__IDX__][activo]">
                                        <option value="1" selected>Sí</option>
                                        <option value="0">No</option>
                                    </select>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn-accion-tabla js-quitar-firmante-cmp" title="Quitar">
                                        <i class="fa fa-times-circle text-danger"></i>
                                    </button>
                                </td>
                            </tr>
                        </template>

                        <h5 class="mb-3">Destinatarios de mail (config)</h5>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered">
                                <thead style="background:#85C1E9;color:#17202A;">
                                    <tr>
                                        <th>Email</th>
                                        <th style="width:20%">Activo</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @php $mailsForm = old('mails', $mails->map(fn ($m) => [
                                        'email' => $m->email,
                                        'activo' => $m->activo ? '1' : '0',
                                    ])->values()->all()); @endphp
                                    @forelse ($mailsForm as $i => $m)
                                        <tr>
                                            <td>
                                                <input type="email" class="form-control" name="mails[{{ $i }}][email]"
                                                       value="{{ $m['email'] ?? '' }}">
                                            </td>
                                            <td>
                                                <select class="form-control" name="mails[{{ $i }}][activo]">
                                                    <option value="1" @selected(($m['activo'] ?? '1') === '1')>Sí</option>
                                                    <option value="0" @selected(($m['activo'] ?? '1') === '0')>No</option>
                                                </select>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td>
                                                <input type="email" class="form-control" name="mails[0][email]" placeholder="mail@empresa.com">
                                            </td>
                                            <td>
                                                <select class="form-control" name="mails[0][activo]">
                                                    <option value="1" selected>Sí</option>
                                                    <option value="0">No</option>
                                                </select>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <small class="form-text text-muted">Además se usan los mails del cliente y del proveedor al postear.</small>
                    @endif
                </div>
                <div class="card-footer">
                    <div class="row">
                        <div class="col-lg-4"></div>
                        <div class="col-lg-6">
                            @if ($empresa_id && can('actualizar-configuracion-compensacion', false))
                                @include('includes.boton-form-editar')
                            @endif
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@include('includes.admin.modalconsultausuario')
@endsection
