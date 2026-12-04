@extends("theme.$theme.layout")

@section('titulo')
    Buscar combinación por foto
@endsection

@section('styles')
<style>
    .cbf-camara-overlay {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 2100;
        flex-direction: column;
        background: #111;
    }
    .cbf-camara-overlay.cbf-camara-visible { display: flex; }
    .cbf-camara-toolbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: .75rem 1rem;
        background: #1a1a1a;
        color: #fff;
    }
    .cbf-camara-reader-wrap {
        flex: 1;
        position: relative;
        background: #000;
        min-height: 240px;
    }
    .cbf-camara-reader,
    .cbf-camara-reader video {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .cbf-camara-footer {
        padding: .75rem;
        background: #1a1a1a;
    }
    .cbf-camara-footer .btn { min-height: 2.75rem; }
    .cbf-resultado-card img {
        width: 100%;
        height: 160px;
        object-fit: contain;
        background: #f4f6f9;
    }
    .cbf-score {
        font-weight: 600;
        color: #1B4F72;
    }
    .cbf-preview-query {
        max-height: 220px;
        object-fit: contain;
        background: #f8f9fa;
        border: 1px solid #dee2e6;
        border-radius: .25rem;
        width: 100%;
    }
</style>
@endsection

@section('scripts')
@php
    $cbfUrlComboTpl = str_replace(
        '999999001',
        '__ID__',
        urlAppDesdeRoute('combinacion.edit', ['id' => 999999001, 'tipo' => 'tecnica'])
    );
    $cbfUrlArtTpl = str_replace(
        '999999001',
        '__ID__',
        urlAppDesdeRoute('product.edit', ['id' => 999999001])
    );
@endphp
<script>
window.CBF_URLS = {
    buscar: @json(urlAppDesdeRoute('combinacion_busqueda_foto_buscar')),
    estado: @json(urlAppDesdeRoute('combinacion_busqueda_foto_estado')),
    editarCombinacion: @json($cbfUrlComboTpl),
    editarArticulo: @json($cbfUrlArtTpl),
};
window.CBF_CFG = {
    topK: @json($topK),
    scoreMinimo: @json($scoreMinimo),
};
</script>
<script src="{{ asset('assets/pages/scripts/stock/combinacion/busqueda-foto.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/combinacion/busqueda-foto.js')) ?: time() }}"></script>
@endsection

@section('contenido')
@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'cbf-proceso-overlay',
    'tituloId' => 'cbf-proceso-titulo',
    'subtituloId' => 'cbf-proceso-subtitulo',
    'titulo' => 'Buscando combinaciones…',
    'subtitulo' => 'Comparando la foto con el catálogo. Puede demorar unos segundos.',
])

<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0">
                    <i class="fa fa-camera mr-1"></i> Buscar combinación por foto
                </h3>
                <div class="card-tools ml-auto">
                    <a href="{{ route('products.index') }}" class="btn btn-outline-light btn-sm">
                        <i class="fa fa-fw fa-reply-all"></i> Volver a artículos
                    </a>
                </div>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3">
                    Sacá una foto con la cámara de la PC o del celular, o subí una imagen.
                    El sistema compara contra las fotos de <strong>combinaciones</strong> indexadas
                    (color + forma aproximada). Mejor resultado con buena luz y el calzado centrado.
                </p>

                <div class="alert alert-secondary py-2" id="cbf-estado-indice">
                    @if (($estado['cantidad'] ?? 0) > 0)
                        Índice: <strong>{{ number_format((int) $estado['cantidad'], 0, ',', '.') }}</strong> combinaciones
                        @if (! empty($estado['generado_en']))
                            · generado {{ $estado['generado_en'] }}
                        @endif
                    @else
                        <strong>Sin índice.</strong>
                        Ejecutá en el servidor:
                        <code>php artisan stock:indexar-combinacion-fotos</code>
                    @endif
                </div>

                <div class="form-group row">
                    <label class="col-lg-3 control-label text-right pr-2">Foto</label>
                    <div class="col-lg-7">
                        <div class="d-flex flex-wrap align-items-stretch" style="gap:.4rem;">
                            <button type="button" id="cbf_btn_camara" class="btn btn-success">
                                <i class="fa fa-camera"></i> Cámara
                            </button>
                            <button type="button" id="cbf_btn_archivo" class="btn btn-outline-primary">
                                <i class="fa fa-folder-open"></i> Archivo
                            </button>
                            <input type="file" id="cbf_foto_input" accept="image/*" capture="environment"
                                   class="d-none" tabindex="-1">
                            <button type="button" id="cbf_btn_buscar" class="btn btn-primary" disabled>
                                <i class="fa fa-search"></i> Buscar
                            </button>
                        </div>
                        <small class="text-muted d-block mt-1">
                            HTTPS o localhost para cámara en vivo. Si el navegador no da permiso, usá Archivo.
                        </small>
                    </div>
                </div>

                <div class="form-group row d-none" id="cbf_preview_wrap">
                    <label class="col-lg-3 control-label text-right pr-2">Vista previa</label>
                    <div class="col-lg-4">
                        <img id="cbf_preview" class="cbf-preview-query" alt="Vista previa de la consulta">
                    </div>
                </div>

                <div id="cbf_feedback" class="text-muted small mb-2"></div>

                <div id="cbf_resultados" class="row"></div>
                <div id="cbf_vacio" class="alert alert-warning d-none mb-0">
                    No hubo coincidencias por encima del umbral.
                    Probá otra foto, más cerca, o reindexá el catálogo.
                </div>
            </div>
        </div>
    </div>
</div>

<div id="cbf_camara_overlay" class="cbf-camara-overlay" aria-modal="true" aria-labelledby="cbf_camara_titulo">
    <div class="cbf-camara-toolbar">
        <strong id="cbf_camara_titulo">Foto para buscar combinación</strong>
        <button type="button" id="cbf_camara_cerrar" class="btn btn-outline-light btn-sm">Cerrar</button>
    </div>
    <div class="cbf-camara-reader-wrap">
        <div id="cbf_camara_reader" class="cbf-camara-reader"></div>
    </div>
    <div class="cbf-camara-footer">
        <button type="button" id="cbf_camara_capturar" class="btn btn-success btn-block">
            <i class="fa fa-camera"></i> Capturar y buscar
        </button>
        <p id="cbf_camara_feedback" class="text-white-50 small mb-0 mt-2"></p>
    </div>
</div>
@endsection
