@extends("theme.$theme.layout")

@section('titulo')
    Control FILL / CREDIT
@endsection

@section('scripts')
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<script src="{{ asset('assets/pages/scripts/caja/tesoreria_crown/listado.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/tesoreria_crown/listado.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}" type="text/javascript"></script>
@endsection

@section('contenido')
@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'proceso-overlay-aviso',
    'tituloId' => 'proceso-overlay-titulo',
    'subtituloId' => 'proceso-overlay-subtitulo',
    'titulo' => 'Generando archivo…',
    'subtitulo' => 'Puede demorar según el volumen. No cierre la página.',
])
@php
    $informe = $informe ?? [];
    $operativo = $informe['operativo'] ?? ['fill' => [], 'credit' => []];
    $teorico = $informe['teorico'] ?? ['fill' => [], 'credit' => []];
    $avisos = $informe['avisos'] ?? [];
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header d-flex flex-wrap align-items-center">
                <h3 class="card-title mb-0 mr-auto">{{ $titulo ?? 'Control FILL / CREDIT' }}</h3>
                <a href="{{ route('ver_tesoreria_crown_jornada', ['id' => $jornada->id, 'panel' => 'mesas']) }}"
                   class="btn btn-outline-info btn-sm">
                    <i class="fa fa-reply-all"></i> Volver a Mesas
                </a>
            </div>
            @include('caja.tesoreria_crown.partials.sala_chips', [
                'salas' => collect(),
                'sala' => null,
                'ruta' => 'fill_credit_tesoreria_crown_jornada',
                'queryExtra' => ['id' => $jornada->id],
                'exportRuta' => 'listar_fill_credit_tesoreria_crown_jornada',
                'exportQueryparams' => $filtrosQuery ?? ['id' => $jornada->id],
            ])
            <div class="card-body">
                <p class="mb-2">
                    <strong>{{ $subtitulo ?? '' }}</strong>
                </p>
                <p class="small text-muted mb-3">
                    Bloque A: reposición (FILL) y crédito (CREDIT) confirmados del día.
                    Bloque B: teórico para recomponer la banca tipificada desde el estado final
                    (FILL = falta; CREDIT = sobra).
                </p>

                @if (!empty($avisos['sin_estado_final']) || !empty($avisos['sin_banca']) || !empty($avisos['banca_sin_lineas']))
                    <div class="alert alert-warning py-2 small">
                        @if (!empty($avisos['sin_estado_final']))
                            <div><strong>Sin estado final:</strong> {{ implode(', ', $avisos['sin_estado_final']) }}</div>
                        @endif
                        @if (!empty($avisos['sin_banca']))
                            <div><strong>Sin banca vigente:</strong> {{ implode(', ', $avisos['sin_banca']) }}</div>
                        @endif
                        @if (!empty($avisos['banca_sin_lineas']))
                            <div><strong>Banca sin composición:</strong> {{ implode(', ', $avisos['banca_sin_lineas']) }}</div>
                        @endif
                    </div>
                @endif

                <h4 class="mb-2">A. Operativo (cargado)</h4>
                @include('caja.tesoreria_crown.mesa.partials.matriz_fill_credit', [
                    'tituloSeccion' => 'FILL — Reposición',
                    'seccion' => $operativo['fill'] ?? [],
                    'modo' => 'pantalla',
                ])
                @include('caja.tesoreria_crown.mesa.partials.matriz_fill_credit', [
                    'tituloSeccion' => 'CREDIT — Crédito',
                    'seccion' => $operativo['credit'] ?? [],
                    'modo' => 'pantalla',
                ])

                <hr>
                <h4 class="mb-2">B. Teórico (banca − estado final)</h4>
                @include('caja.tesoreria_crown.mesa.partials.matriz_fill_credit', [
                    'tituloSeccion' => 'FILL — A reponer',
                    'seccion' => $teorico['fill'] ?? [],
                    'modo' => 'pantalla',
                ])
                @include('caja.tesoreria_crown.mesa.partials.matriz_fill_credit', [
                    'tituloSeccion' => 'CREDIT — A retirar',
                    'seccion' => $teorico['credit'] ?? [],
                    'modo' => 'pantalla',
                ])
            </div>
        </div>
    </div>
</div>
@endsection
