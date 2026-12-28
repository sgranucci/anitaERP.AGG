@php
    $modoConsulta = request()->input('vista') === 'consulta';
    $modoEmbed = request()->boolean('embed');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $modoConsulta ? '[Consulta] ' : '' }}{{ $modoEmbed ? '[Solapa] ' : '' }}@yield('titulo', 'Anita ERP') | Anita ERP</title>
    <!-- Tell the browser to be responsive to screen width -->
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0c3b52">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Aprobaciones">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('assets/pwa/icon-192.png') }}">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="{{asset("assets/$theme/plugins/fontawesome-free/css/all.min.css")}}">
    <link rel="stylesheet" href="{{asset("assets/$theme/plugins/fontawesome-free/css/v4-shims.min.css")}}">
  	<!-- DataTables -->
  	<link rel="stylesheet" href="{{asset("assets/$theme/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css")}}">
  	<link rel="stylesheet" href="{{asset("assets/$theme/plugins/datatables-responsive/css/responsive.bootstrap4.min.css")}}">
  	<link rel="stylesheet" href="{{asset("assets/$theme/plugins/datatables-buttons/css/buttons.bootstrap4.min.css")}}">
	<link rel="stylesheet" href="{{asset("assets/css/datatable.css")}}">
    <!-- Theme style -->
    <link rel="stylesheet" href="{{asset("assets/$theme/dist/css/adminlte.min.css")}}">
    @include('includes.assets_externos_head', [
        'incluirIonicons' => true,
        'incluirFuentes' => true,
        'incluirToastr' => true,
        'incluirIeShims' => true,
    ])

    @yield("styles")

    <link rel="stylesheet" href="{{ asset('assets/css/custom.css') }}?v={{ @filemtime(public_path('assets/css/custom.css')) ?: time() }}">
    <link rel="stylesheet" href="{{ asset('assets/css/sidebar.css') }}?v={{ @filemtime(public_path('assets/css/sidebar.css')) ?: time() }}">
    @if (! $modoEmbed)
        <link rel="stylesheet" href="{{ asset('assets/css/barra-tareas.css') }}?v={{ @filemtime(public_path('assets/css/barra-tareas.css')) ?: time() }}">
    @endif
    @auth
        @if (! $modoEmbed && ! $modoConsulta)
            <link rel="stylesheet" href="{{ asset('assets/css/buscador-global.css') }}?v={{ @filemtime(public_path('assets/css/buscador-global.css')) ?: time() }}">
        @endif
    @endauth
    <link rel="stylesheet" href="{{ asset('assets/css/erp-workspace-panel.css') }}?v={{ @filemtime(public_path('assets/css/erp-workspace-panel.css')) ?: time() }}">
    @auth
        @if (!$modoConsulta && !$modoEmbed && can('ejecutar-consulta-ia', false) && filter_var(config('ai.habilitado', false), FILTER_VALIDATE_BOOLEAN) && filter_var(config('ai.skills.consultar_contexto_operativo.habilitada', false), FILTER_VALIDATE_BOOLEAN))
            <link rel="stylesheet" href="{{ asset('assets/css/ai-consulta-operativa.css') }}?v={{ @filemtime(public_path('assets/css/ai-consulta-operativa.css')) ?: time() }}">
        @endif
    @endauth

    {{-- El mapa de rutas no se publica a visitantes sin sesión. --}}
    @auth
        {!! \App\Support\Http\ZiggyRutasScript::html() !!}
    @endauth
</head>

<body class="hold-transition sidebar-mini layout-fixed{{ $modoConsulta ? ' modo-consulta sidebar-collapse' : '' }}{{ $modoEmbed ? ' modo-embed' : '' }}">
    <script>
        try {
            if (!document.body.classList.contains('modo-embed')
                && !document.body.classList.contains('modo-consulta')
                && localStorage.getItem('anita_sidebar_collapse') === '1') {
                document.body.classList.add('sidebar-collapse');
            }
        } catch (e) {}
    </script>
    <!-- Site wrapper -->
    <div class="wrapper">
        @if ($modoEmbed)
            <div class="erp-embed-bar">
                <div class="erp-embed-bar-txt">
                    Solapa de trabajo
                    <small>Sin menú · al cerrar volvés al listado</small>
                </div>
                <button type="button" class="erp-embed-cerrar" id="erp-embed-cerrar">
                    <i class="fa fa-times"></i> Cerrar solapa
                </button>
            </div>
        @else
            <!-- Inicio Header -->
            @include("theme/$theme/header")
            <!-- Fin Header -->
            @if (!$modoConsulta)
                <!-- Inicio Aside -->
                @include("theme/$theme/aside")
                <!-- Fin Aside -->
            @endif
        @endif
        <div class="content-wrapper">
            <!-- Content Header (Page header) -->
            <section class="content-header">

            </section>
            <section class="content">
                <div class="container-fluid">
                    @yield('contenido')
                </div>
            </section>
        </div>
        @if (! $modoEmbed)
            <!--Inicio Footer -->
            @include("theme/$theme/footer")
            <!-- Fin Footer -->
            <!-- Control Sidebar -->
            <aside class="control-sidebar control-sidebar-dark">
              <!-- Control sidebar content goes here -->
            </aside>
            <!-- /.control-sidebar -->
        @endif
        <!--Inicio de ventana modal para login con más de un rol -->
		@if(! $modoEmbed && session()->get("roles") && count(session()->get("roles")) > 1)
            @csrf
            <div class="modal fade" id="modal-seleccionar-rol" data-rol-set="{{empty(session()->get("rol_id")) ? 'NO' : 'SI'}}" tabindex="-1" data-backdrop="static" data-keyboard="false">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h4 class="modal-title">Roles de Usuario</h4>
                        </div>
                        <div class="modal-body">
                            <p>Cuentas con mas de un Rol en la plataforma, a continuación seleccione con cual de ellos desea trabajar</p>
                            @foreach(session()->get("roles") as $key => $rol)
                                <li>
                                    <a href="#" class="asignar-rol" data-rolid="{{$rol['id']}}" data-rolnombre="{{$rol["nombre"]}}">
                                        {{$rol["nombre"]}}
                                    </a>
                                </li>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
    @include('includes.proceso_overlay_aviso', [
        'overlayId' => 'grabacion-overlay-global',
        'titulo' => 'Grabando…',
        'subtitulo' => 'No cierre ni recargue la pantalla y no vuelva a apretar el botón: cada envío extra genera un registro duplicado.',
    ])
    <script>
        @php
            $laravelUsuario = null;
            if (auth()->check()) {
                $u = auth()->user()->loadMissing(['centrocostos', 'sectorLegajocompra', 'oficinacompras', 'vendedores']);
                $cc = $u->centrocostos;
                $laravelUsuario = [
                    'id' => $u->id,
                    'usuario' => $u->usuario,
                    'nombre' => $u->nombre,
                    'email' => $u->email,
                    'centrocosto_id' => $u->centrocosto_id,
                    'centrocosto_codigo' => $cc?->codigo,
                    'centrocosto_nombre' => $cc?->nombre,
                    'sector_legajocompra_id' => $u->sector_legajocompra_id,
                    'sector_legajocompra_nombre' => $u->sectorLegajocompra?->nombre,
                    'vendedor_id' => $u->vendedor_id,
                    'vendedor_nombre' => $u->vendedores?->nombre,
                    'oficinacompra_id' => $u->oficinacompra_id,
                    'oficinacompra_nombre' => $u->oficinacompras?->nombre,
                ];
            }
        @endphp
        window.Laravel = {
            baseUrl: '{{ url('/') }}',
            usuario: @json($laravelUsuario),
        };
        var carpetaBaseConfig = @json(rtrim((string) config('app.app_carpeta', ''), '/'));
        var carpetaBase = carpetaBaseConfig;
        function resolverCarpetaBaseApp() {
            var loc = window.location.pathname || '';
            // Prefijos de módulo del ERP (alineado con routes/web.php). Incluye produccion:
            // sin él, en dominio raíz APP_CARPETA stale (/anitaERP/public) rompe los AJAX
            // de modales (ej. consultacliente en liquidación de tareas).
            var mods = 'ventas|caja|stock|compras|contable|seguridad|presupuesto|ticket|admin|uif|configuracion|sueldos|produccion|sala|graficos|solicitudpago|ordenventa|arca|ayuda|receptivo|notificaciones|finanzas';
            // Preferir el prefijo real de la URL (evita APP_CARPETA stale tipo /anitaERP/public en dominio raíz).
            var mPublic = loc.match(/^(.*\/public)(?:\/|$)/);
            if (mPublic && mPublic[1]) {
                return mPublic[1];
            }
            var mModulo = loc.match(new RegExp('^(.+)/(' + mods + ')/'));
            if (mModulo && mModulo[1] && mModulo[1] !== '') {
                return mModulo[1];
            }
            // App en raíz del dominio: /ventas/... o /produccion/... → carpeta vacía.
            if (new RegExp('^/(' + mods + ')(/|$)').test(loc)) {
                return '';
            }
            var configured = (carpetaBaseConfig != null) ? String(carpetaBaseConfig).replace(/\/$/, '').trim() : '';
            return configured;
        }
        carpetaBase = resolverCarpetaBaseApp();
        window.carpetaBase = carpetaBase;
        window.resolverCarpetaBaseApp = resolverCarpetaBaseApp;
    </script>
    <script src="{{asset("assets/$theme/plugins/jquery/jquery.min.js")}}"></script>
    <!-- Bootstrap 4 -->
    <script src="{{asset("assets/$theme/plugins/bootstrap/js/bootstrap.bundle.min.js")}}"></script>
    <!-- AdminLTE App -->
    <script src="{{asset("assets/$theme/dist/js/adminlte.min.js")}}"></script>
	<!-- DataTables  & Plugins -->
	<script src="{{asset("assets/$theme/plugins/datatables/jquery.dataTables.min.js")}}"></script>
	<script src="{{asset("assets/$theme/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js")}}"></script>
	<script src="{{asset("assets/$theme/plugins/datatables-responsive/js/dataTables.responsive.min.js")}}"></script>
	<script src="{{asset("assets/$theme/plugins/datatables-responsive/js/responsive.bootstrap4.min.js")}}"></script>
	<script src="{{asset("assets/$theme/plugins/datatables-buttons/js/dataTables.buttons.js")}}"></script>
	<script src="{{asset("assets/$theme/plugins/datatables-buttons/js/dataTables.buttons.min.js")}}"></script>
	<script src="{{asset("assets/$theme/plugins/datatables-buttons/js/buttons.bootstrap4.min.js")}}"></script>
    <script src="{{asset("assets/$theme/plugins/jszip/jszip.min.js")}}"></script>
	<script src="{{asset("assets/$theme/plugins/pdfmake/pdfmake.min.js")}}"></script>
	<script src="{{asset("assets/$theme/plugins/pdfmake/vfs_fonts.js")}}"></script>
	<script src="{{asset("assets/$theme/plugins/datatables-buttons/js/buttons.html5.min.js")}}"></script>
	<script src="{{asset("assets/$theme/plugins/datatables-buttons/js/buttons.print.min.js")}}"></script>
	<script src="{{asset("assets/$theme/plugins/datatables-buttons/js/buttons.colVis.min.js")}}"></script>
    <!-- AdminLTE for demo purposes -->
    @yield("scriptsPlugins")
    <script src="{{asset("assets/js/jquery-validation/jquery.validate.min.js")}}"></script>
    <script src="{{asset("assets/js/jquery-validation/localization/messages_es.min.js")}}"></script>
    @include('includes.assets_externos_scripts')
    <script src="{{ asset('assets/js/scripts.js') }}?v={{ @filemtime(public_path('assets/js/scripts.js')) ?: time() }}"></script>
    <script src="{{ asset('assets/js/funciones.js') }}?v={{ @filemtime(public_path('assets/js/funciones.js')) ?: time() }}"></script>
    <script src="{{ asset('assets/pages/scripts/ventas/cliente/politica-comercial.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/politica-comercial.js')) ?: time() }}"></script>
    <script src="{{asset('assets/js/modo-consulta.js')}}"></script>
    <script src="{{ asset('assets/js/grabacion-bloqueo-submit.js') }}?v={{ @filemtime(public_path('assets/js/grabacion-bloqueo-submit.js')) ?: time() }}"></script>
    @if ($modoEmbed)
    <script>
        (function () {
            var btn = document.getElementById('erp-embed-cerrar');
            if (!btn) {
                return;
            }
            btn.addEventListener('click', function () {
                if (window.parent && window.parent !== window) {
                    window.parent.postMessage({ type: 'erp-workspace-close' }, '*');
                    return;
                }
                if (window.history.length > 1) {
                    window.history.back();
                    return;
                }
                window.close();
            });
        })();
    </script>
    @endif
    @auth
        @if (! $modoEmbed)
            <script src="{{ asset('assets/js/barra-tareas.js') }}?v={{ @filemtime(public_path('assets/js/barra-tareas.js')) ?: time() }}"></script>
            @if (!$modoConsulta)
                <script src="{{ asset('assets/js/buscador-global.js') }}?v={{ @filemtime(public_path('assets/js/buscador-global.js')) ?: time() }}"></script>
                <script>
                    window.navContadoresUrl = @json(urlAppCarpeta('nav/contadores'));
                </script>
                <script src="{{ asset('assets/js/nav-contadores.js') }}?v={{ @filemtime(public_path('assets/js/nav-contadores.js')) ?: time() }}"></script>
                <script src="{{ asset('assets/js/anita-notificaciones.js') }}?v={{ @filemtime(public_path('assets/js/anita-notificaciones.js')) ?: time() }}"></script>
                <script>
                (function () {
                    if (!('serviceWorker' in navigator)) return;
                    var swUrl = @json(asset('sw-anita.js')).replace(/\/$/, '') + '?v={{ @filemtime(public_path('sw-anita.js')) ?: time() }}';
                    window.addEventListener('load', function () {
                        navigator.serviceWorker.register(swUrl).catch(function () {});
                    });
                })();
                </script>
            @endif
            <script src="{{ asset('assets/pages/scripts/ventas/gastronomia/articulos_vendidos_procesando.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/gastronomia/articulos_vendidos_procesando.js')) ?: time() }}" type="text/javascript"></script>
            @if (!$modoConsulta && can('ejecutar-consulta-ia', false) && filter_var(config('ai.habilitado', false), FILTER_VALIDATE_BOOLEAN) && filter_var(config('ai.skills.consultar_contexto_operativo.habilitada', false), FILTER_VALIDATE_BOOLEAN))
                @include('includes.ai.panel_consulta_operativa')
                <script>
                    window.AnitaAiConsulta = {
                        urlIntents: @json(route('ai_consulta_intents')),
                        urlConsultar: @json(route('ai_consulta_contexto')),
                        urlExportar: @json(route('ai_consulta_exportar', ['formato' => 'EXCEL'])),
                        urlConfirmarPedido: @json(route('ai_consulta_confirmar_pedido_consumo')),
                        urlHitlEvento: @json(route('ai_consulta_hitl_evento')),
                        urlHitlDepositar: @json(route('ai_consulta_hitl_depositar_cheques')),
                        urlHitlCaucionar: @json(route('ai_consulta_hitl_caucionar_cheques')),
                        urlHitlConfirmarRecepciones: @json(route('ai_consulta_hitl_confirmar_recepciones')),
                        urlHitlEliminarRecepciones: @json(route('ai_consulta_hitl_eliminar_recepciones_borrador')),
                        urlHitlConfirmarTransferencias: @json(route('ai_consulta_hitl_confirmar_transferencias')),
                        urlHitlCrearBorradorPropuesta: @json(route('ai_consulta_hitl_crear_borrador_propuesta')),
                        urlHitlEnviarAprobacionPropuesta: @json(route('ai_consulta_hitl_enviar_aprobacion_propuesta')),
                        urlBriefPdf: @json(route('ai_consulta_brief_dia_pdf')),
                        urlPreferencias: @json(route('ai_consulta_preferencias')),
                    };
                </script>
                <script src="{{ asset('assets/pages/scripts/configuracion/ai/consulta_operativa.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/configuracion/ai/consulta_operativa.js')) ?: time() }}" type="text/javascript"></script>
            @endif
        @endif
    @endauth
    <script src="{{ asset('assets/js/enter-campos.js') }}?v={{ @filemtime(public_path('assets/js/enter-campos.js')) ?: time() }}"></script>
    <script src="{{ asset('assets/js/consulta-modal-ux.js') }}?v={{ @filemtime(public_path('assets/js/consulta-modal-ux.js')) ?: time() }}"></script>
    @yield("scripts")
</body>

</html>
