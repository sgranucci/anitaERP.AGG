@include('caja.ingresoegreso.partials.workbench_modales', [
    'rutaGuardarColumnas' => 'guardar_columnas_listado_compensacion',
    'rutaGuardarVista' => 'guardar_vista_listado_compensacion',
    'rutaEliminarVista' => 'eliminar_vista_listado_compensacion',
    'rutaPreview' => 'preview_workbench_compensacion',
    'rutaGuardarEtiquetas' => 'guardar_etiquetas_listado_compensacion',
    'claseFiltrosListado' => \App\Support\Caja\CompensacionListadoFiltros::class,
    'permiteAtajoMenu' => \App\Support\Listado\ListadoVistaMenuSupport::soportaRecurso(
        \App\Support\Caja\CompensacionListadoColumnas::RECURSO
    ),
    'textoAtajoMenu' => 'Compensaciones',
])
