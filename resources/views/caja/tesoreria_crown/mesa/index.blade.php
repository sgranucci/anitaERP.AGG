@extends("theme.$theme.layout")

@section('titulo')
    Mesas
@endsection

@section('scripts')
    <script src="{{ asset('assets/pages/scripts/caja/tesoreria_crown/mesa_revertir.js') }}?v={{ filemtime(public_path('assets/pages/scripts/caja/tesoreria_crown/mesa_revertir.js')) }}"></script>
@endsection

@section('contenido')
@include('includes.mensaje')
@php
    $queryMesa = array_filter([
        'mesa_codigo' => $mesa->codigo ?? null,
    ], fn ($v) => $v !== null && $v !== '');
@endphp
<div class="row">
    <div class="col-lg-12">
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">
                    Mesas
                    @if ($jornada)
                        · {{ $jornada->fecha->format('d/m/Y') }}
                    @endif
                    @if ($mesa)
                        · {{ $mesa->codigo }}
                    @endif
                </h3>
                <div class="card-tools">
                    @if ($jornada && $mesa && \App\Support\Caja\TesoreriaCrownMesaSupport::permiteCarga($jornada) && can('crear-tesoreria-crown-mesa', false))
                        <a href="{{ route('nueva_tesoreria_crown_mesa', ['jornada_id' => $jornada->id, 'deposito_id' => $mesa->id]) }}" class="btn btn-primary btn-sm mr-1">
                            <i class="fa fa-plus-circle"></i> Nuevo movimiento
                        </a>
                    @endif
                    @if ($jornada)
                        <a href="{{ route('ver_tesoreria_crown_jornada', $jornada->id) }}?panel=mesas{{ $mesa ? '&mesa='.urlencode($mesa->codigo) : '' }}#{{ $mesa ? 'detalle' : 'piso' }}" class="btn btn-outline-info btn-sm">
                            <i class="fa fa-reply-all"></i> Escritorio
                        </a>
                    @endif
                </div>
            </div>
            @include('caja.tesoreria_crown.partials.sala_chips', ['ruta' => 'tesoreria_crown_mesa'])
            @include('caja.tesoreria_crown.partials.jornada_selector', [
                'ruta' => 'tesoreria_crown_mesa',
                'queryExtra' => $queryMesa,
            ])
            <div class="card-body">
                <p class="text-muted">
                    El stock usa la banca que regía en la fecha de la jornada. Una banca cargada hoy no cambia el drop ni las fichas de un día anterior.
                </p>
                @if (! $sala)
                    <p class="mb-0">Elegí una sala.</p>
                @elseif (! $jornada)
                    <p class="mb-2">
                        @if (trim((string) ($fechaPedida ?? '')) !== '')
                            No hay jornada el {{ \Illuminate\Support\Carbon::parse($fechaPedida)->format('d/m/Y') }} en esta sala.
                        @else
                            Esta sala no tiene jornada.
                        @endif
                    </p>
                    @if (can('crear-tesoreria-crown-jornada', false))
                        <a href="{{ route('tesoreria_crown_jornada', ['sala_id' => $sala->id]) }}" class="btn btn-primary btn-sm">
                            <i class="fa fa-plus-circle"></i> Ir a abrir jornada
                        </a>
                    @endif
                @elseif ($mesas->isEmpty())
                    <p>Esta sala no tiene mesas. Se cargan como depósitos de tipo Mesa.</p>
                @else
                    <div class="mb-3">
                        <span class="text-muted small mr-2"><i class="fa fa-th"></i> Mesa:</span>
                        <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Mesa">
                            <a href="{{ route('tesoreria_crown_mesa', ['sala_id' => $sala->id, 'jornada_id' => $jornada->id]) }}"
                               class="btn {{ ! $mesa ? 'btn-info' : 'btn-outline-info' }} mb-1">
                                Elegir…
                            </a>
                            @foreach ($mesas as $opcion)
                                <a href="{{ route('tesoreria_crown_mesa', ['sala_id' => $sala->id, 'jornada_id' => $jornada->id, 'mesa_codigo' => $opcion->codigo]) }}"
                                   class="btn {{ $mesa && (int) $mesa->id === (int) $opcion->id ? 'btn-info' : 'btn-outline-info' }} mb-1"
                                   title="{{ $opcion->nombre }}">
                                    {{ $opcion->codigo }}
                                </a>
                            @endforeach
                        </div>
                    </div>

                    @if (! $mesa)
                        <p class="text-muted mb-0">Elegí una mesa para ver stock, drop y movimientos del día.</p>
                    @else
                        <h5>{{ $mesa->codigo }} — {{ $mesa->nombre }}</h5>
                        @if ($stock && $stock['banca'])
                            <p>Banca {{ $stock['banca']->codigo }} {{ $stock['banca']->nombre }}, vigente desde {{ $stock['banca']->vigencia_desde->format('d/m/Y') }}.</p>
                        @else
                            <p class="text-muted">Esta mesa no tiene una banca vigente para esta fecha.</p>
                        @endif

                        @include('caja.tesoreria_crown.mesa.partials.cantidades', ['titulo' => 'Apertura', 'filas' => $apertura])
                        @include('caja.tesoreria_crown.mesa.partials.cantidades', ['titulo' => 'Stock según movimientos', 'filas' => $saldo])
                        @include('caja.tesoreria_crown.mesa.partials.cantidades', ['titulo' => 'Estado final contado', 'filas' => $estadoFinal])
                        @include('caja.tesoreria_crown.mesa.partials.cantidades', ['titulo' => 'Drop', 'filas' => $drop])
                        @if (($dropTotal ?? 0) > 0.001)
                            <p class="small text-muted mb-3">
                                Drop total {{ number_format((float) $dropTotal, 2, ',', '.') }}
                                (efectivo {{ number_format((float) ($dropEfectivo ?? 0), 2, ',', '.') }}
                                · vouchers {{ number_format((float) ($dropVoucher ?? 0), 2, ',', '.') }})
                            </p>
                        @endif

                        <h5 class="mt-4">Movimientos de la mesa</h5>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0">
                                <thead style="background:#85C1E9;color:#17202A;">
                                    <tr>
                                        <th>Número</th>
                                        <th>Tipo</th>
                                        <th>Cajero</th>
                                        <th>Banca</th>
                                        <th>Estado</th>
                                        <th class="text-left" style="width:90px;">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($movimientos as $mov)
                                        <tr>
                                            <td><a class="text-primary" href="{{ route('editar_tesoreria_crown_mesa', $mov->id) }}">{{ \App\Support\Caja\TesoreriaCrownNumeradorSupport::visible($mov->numero) }}</a></td>
                                            <td>
                                                {{ \App\Support\Caja\TesoreriaCrownMesaSupport::tipo($mov->tipo) }}
                                                @if ($mov->esReversa())
                                                    (reversa)
                                                @endif
                                                @if ($mov->tipo === 'D')
                                                    <span class="d-block small text-muted">
                                                        Ef. {{ number_format(\App\Support\Caja\TesoreriaCrownMesaSupport::efectivoDrop($mov), 2, ',', '.') }}
                                                        · Vou. {{ number_format(\App\Support\Caja\TesoreriaCrownMesaSupport::voucherDrop($mov), 2, ',', '.') }}
                                                    </span>
                                                @endif
                                            </td>
                                            <td>{{ $mov->cajero->nombre ?? '' }}</td>
                                            <td>{{ $mov->banca ? $mov->banca->nombre.' desde '.$mov->banca->vigencia_desde->format('d/m/Y') : '' }}</td>
                                            <td>
                                                {{ \App\Support\Caja\TesoreriaCrownMesaSupport::estado($mov->estado) }}
                                                @if ($mov->reversa)
                                                    · reversado
                                                @endif
                                            </td>
                                            <td class="text-left text-nowrap">
                                                @include('caja.tesoreria_crown.mesa.partials.accion_fila', ['mov' => $mov, 'jornada' => $jornada])
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="text-center text-muted py-3">No hay movimientos.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        @if (can('editar-tesoreria-crown-mesa', false) && $juego)
                            <h5 class="mt-4">Nueva vigencia de la banca {{ $juego->banca_codigo }}</h5>
                            <p class="text-muted small">Rige desde la fecha que indiques, de hoy en adelante. No reescribe la banca de los días ya jugados.</p>
                            <form method="POST" action="{{ route('guardar_banca_tesoreria_crown_mesa') }}" data-enter-campos="1">
                                @csrf
                                <input type="hidden" name="sala_id" value="{{ $sala->id }}">
                                <input type="hidden" name="codigo" value="{{ $juego->banca_codigo }}">
                                <div class="form-row">
                                    <div class="form-group col-md-4">
                                        <label for="nombre" class="control-label text-right pr-2 d-block">Nombre</label>
                                        <input type="text" name="nombre" id="nombre" class="form-control" maxlength="40" required value="{{ old('nombre', $stock && $stock['banca'] ? $stock['banca']->nombre : '') }}">
                                    </div>
                                    <div class="form-group col-md-3">
                                        <label for="vigencia_desde" class="control-label text-right pr-2 d-block">Desde</label>
                                        <input type="date" name="vigencia_desde" id="vigencia_desde" class="form-control" required value="{{ old('vigencia_desde', now()->toDateString()) }}" min="{{ now()->toDateString() }}">
                                    </div>
                                </div>
                                @foreach ($gruposFichas as $grupo)
                                    <h6>{{ $grupo['titulo'] }}</h6>
                                    <div class="table-responsive mb-3">
                                        <table class="table table-sm table-bordered">
                                            <thead style="background:#85C1E9;color:#17202A;"><tr><th>Ficha</th><th style="width:120px;">Cantidad</th></tr></thead>
                                            <tbody>
                                                @foreach ($grupo['filas'] as $valor)
                                                    <tr>
                                                        <td>{{ $valor->descripcion }}</td>
                                                        <td><input type="number" name="cantidad[{{ $valor->id }}]" class="form-control form-control-sm text-right" min="0" step="1" inputmode="numeric"></td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endforeach
                                <button type="submit" class="btn btn-outline-primary">Guardar vigencia</button>
                            </form>
                        @endif
                    @endif
                @endif
            </div>
        </div>
    </div>
</div>
@include('caja.tesoreria_crown.mesa.partials.modal_revertir')
@endsection
