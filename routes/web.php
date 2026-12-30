<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('password/reset', 'Auth\ForgotPasswordController@showLinkRequestForm')->name('password.request');
Route::post('password/email', 'Auth\ForgotPasswordController@sendResetLinkEmail')->name('password.email');
Route::get('password/reset/{token}', 'Auth\ResetPasswordController@showResetForm')->name('password.reset');
Route::post('password/reset', 'Auth\ResetPasswordController@reset')->name('password.update');

Route::get('/', 'InicioController@index')->name('inicio');
Route::get('home', 'CompatRedirectController@home');
Route::get('seguridad/login', 'Seguridad\LoginController@index')->name('login');
Route::get('seguridad/cambia_password', 'Seguridad\HomeController@cambiaPassword')->middleware('auth')->name('cambia_password');
Route::post('seguridad/graba_password', 'Seguridad\HomeController@grabaPassword')->middleware('auth')->name('graba_password');
Route::post('seguridad/login', 'Seguridad\LoginController@login')->name('login_post');
Route::get('seguridad/logout', 'Seguridad\LoginController@logout')->name('logout');
Route::post('ajax-sesion', 'AjaxController@setSession')->name('ajax')->middleware('auth');

// Mercado Libre — notificaciones (sin auth; CSRF except en VerifyCsrfToken)
Route::post('ventas/mercadolibre-webhook', 'Ventas\Mercadolibre\MercadolibreWebhookController')
    ->name('mercadolibre_webhook');

Route::middleware('auth')->group(function () {
    Route::get('seguridad/buscador', 'Seguridad\BuscadorGlobalController@index')->name('buscador_global');
    Route::post('seguridad/buscador/eleccion', 'Seguridad\BuscadorGlobalController@eleccion')->name('buscador_global_eleccion');
    Route::get('seguridad/barra-tareas', 'Seguridad\BarraTareasController@index')->name('barra_tareas_index');
    Route::get('seguridad/barra-tareas/menus', 'Seguridad\BarraTareasController@menusDisponibles')->name('barra_tareas_menus');
    Route::post('seguridad/barra-tareas/anclar', 'Seguridad\BarraTareasController@anclar')->name('barra_tareas_anclar');
    Route::post('seguridad/barra-tareas/desanclar', 'Seguridad\BarraTareasController@desanclar')->name('barra_tareas_desanclar');
    Route::post('seguridad/barra-tareas/reordenar', 'Seguridad\BarraTareasController@reordenar')->name('barra_tareas_reordenar');
});

Route::get('csrf-token', 'AjaxController@csrfToken')->middleware('auth')->name('csrf_token_refresh');

// ARCA - Padrón (Constancia de Inscripción)
Route::post('arca/constancia-inscripcion', 'Arca\ConstanciaInscripcionController@consultar')
    ->name('arca_constancia_inscripcion')
    ->middleware('auth');

/* Carga masiva de usuarios: auth + permiso (roles sistemas CC 92), fuera de superadmin */
Route::group(['prefix' => 'admin', 'namespace' => 'Admin', 'middleware' => ['auth']], function () {
    Route::get('usuario/importar', 'UsuarioImportController@crear')->name('crear_importacion_usuario');
    Route::post('usuario/importar/preview', 'UsuarioImportController@preview')->name('usuario_import_preview');
    Route::post('usuario/importar', 'UsuarioImportController@importar')->name('importar_usuario');
});

Route::group(['prefix' => 'admin', 'namespace' => 'Admin', 'middleware' => ['auth', 'superadmin']], function () {
    Route::get('', 'AdminController@index');
    /* RUTAS DE USUARIO */
    Route::get('usuario', 'UsuarioController@index')->name('usuario');
    Route::get('usuario/crear', 'UsuarioController@crear')->name('crear_usuario');
    Route::post('usuario', 'UsuarioController@guardar')->name('guardar_usuario');
    Route::get('usuario/{id}/editar', 'UsuarioController@editar')->name('editar_usuario');
    Route::put('usuario/{id}', 'UsuarioController@actualizar')->name('actualizar_usuario');
    Route::delete('usuario/{id}', 'UsuarioController@eliminar')->name('eliminar_usuario');

    /* RUTAS DE PERMISO */
    Route::get('permiso', 'PermisoController@index')->name('permiso');
    Route::get('permiso/crear', 'PermisoController@crear')->name('crear_permiso');
    Route::post('permiso', 'PermisoController@guardar')->name('guardar_permiso');
    Route::get('permiso/{id}/editar', 'PermisoController@editar')->name('editar_permiso');
    Route::put('permiso/{id}', 'PermisoController@actualizar')->name('actualizar_permiso');
    Route::delete('permiso/{id}', 'PermisoController@eliminar')->name('eliminar_permiso');
    /* RUTAS DEL MENU */
    Route::get('menu', 'MenuController@index')->name('menu');
    Route::get('menu/crear', 'MenuController@crear')->name('crear_menu');
    Route::post('menu', 'MenuController@guardar')->name('guardar_menu');
    Route::post('menu/eliminar-varios', 'MenuController@eliminarVarios')->name('eliminar_varios_menu');
    Route::get('menu/{id}/editar', 'MenuController@editar')->name('editar_menu');
    Route::put('menu/{id}', 'MenuController@actualizar')->name('actualizar_menu');
    Route::get('menu/{id}/eliminar', 'MenuController@eliminar')->name('eliminar_menu');
    Route::post('menu/guardar-orden', 'MenuController@guardarOrden')->name('guardar_orden');
    /* RUTAS ROL */
    Route::get('rol', 'RolController@index')->name('rol');
    Route::get('rol/crear', 'RolController@crear')->name('crear_rol');
    Route::post('rol', 'RolController@guardar')->name('guardar_rol');
    Route::get('rol/{id}/editar', 'RolController@editar')->name('editar_rol');
    Route::put('rol/{id}', 'RolController@actualizar')->name('actualizar_rol');
    Route::delete('rol/{id}', 'RolController@eliminar')->name('eliminar_rol');
    /* RUTAS MENU_ROL */
    Route::get('menu-rol/permisos', 'MenuRolController@permisosPorMenu')->name('menu_rol_permisos');
    Route::get('menu-rol/usuarios', 'MenuRolController@usuariosPorRol')->name('menu_rol_usuarios');
    Route::get('menu-rol', 'MenuRolController@index')->name('menu_rol');
    Route::post('menu-rol', 'MenuRolController@guardar')->name('guardar_menu_rol');
    /* RUTAS PERMISO_ROL */
    Route::get('permiso-rol', 'PermisoRolController@index')->name('permiso_rol');
    Route::post('permiso-rol', 'PermisoRolController@guardar')->name('guardar_permiso_rol');
});

/* Rutas de configuracion */

Route::post('configuracion/crearusuarioremoto', 'Admin\UsuarioController@crearUsuarioRemoto')->name('crear_usuario_remoto');
Route::get('configuracion/leerusuario', 'Admin\UsuarioController@leerUsuario')->name('leer_usuario');
Route::post('configuracion/consultausuario', 'Admin\UsuarioController@consultaUsuario')->name('consultar_usuario');
Route::get('configuracion/leerunusuario/{usuario_id}', 'Admin\UsuarioController@leeUnUsuario')->name('leer_un_usuario');
Route::get('configuracion/resolverusuario', 'Admin\UsuarioController@resolverUsuario')->name('resolver_usuario');

/*
 * Salidas
 */

Route::get('configuracion/salida', 'Configuracion\SalidaController@index')->name('salida');
Route::get('configuracion/salida/crear', 'Configuracion\SalidaController@crear')->name('crear_salida');
Route::post('configuracion/salida', 'Configuracion\SalidaController@guardar')->name('guardar_salida');
Route::post('configuracion/consultasalida', 'Configuracion\SalidaController@consultaSalida')->name('consultar_salida_modal');
Route::get('configuracion/resolversalida', 'Configuracion\SalidaController@resolverSalida')->name('resolver_salida');
Route::get('configuracion/salida/{id}/editar', 'Configuracion\SalidaController@editar')->name('editar_salida')->middleware('modo.consulta');
Route::put('configuracion/salida/{id}', 'Configuracion\SalidaController@actualizar')->name('actualizar_salida')->middleware('modo.consulta');
Route::delete('configuracion/salida/{id}', 'Configuracion\SalidaController@eliminar')->name('eliminar_salida');
Route::get('configuracion/ubicacion-impresora', 'Configuracion\UbicacionImpresoraController@index')->name('ubicacion_impresora');
Route::get('configuracion/lista-ubicacion-impresora/{formato?}/{busqueda?}', 'Configuracion\UbicacionImpresoraController@listar')->name('lista_ubicacion_impresora');
Route::get('configuracion/ubicacion-impresora/crear', 'Configuracion\UbicacionImpresoraController@crear')->name('crear_ubicacion_impresora');
Route::post('configuracion/ubicacion-impresora', 'Configuracion\UbicacionImpresoraController@guardar')->name('guardar_ubicacion_impresora');
Route::get('configuracion/ubicacion-impresora/{id}/editar', 'Configuracion\UbicacionImpresoraController@editar')->name('editar_ubicacion_impresora');
Route::put('configuracion/ubicacion-impresora/{id}', 'Configuracion\UbicacionImpresoraController@actualizar')->name('actualizar_ubicacion_impresora');
Route::delete('configuracion/ubicacion-impresora/{id}', 'Configuracion\UbicacionImpresoraController@eliminar')->name('eliminar_ubicacion_impresora');

Route::get('configuracion/sistema-numerador', 'Configuracion\SistemaNumeradorController@index')->name('sistema_numerador');
Route::get('configuracion/lista-sistema-numerador/{formato?}/{busqueda?}', 'Configuracion\SistemaNumeradorController@listar')->name('lista_sistema_numerador');
Route::get('configuracion/sistema-numerador/crear', 'Configuracion\SistemaNumeradorController@crear')->name('crear_sistema_numerador');
Route::post('configuracion/sistema-numerador', 'Configuracion\SistemaNumeradorController@guardar')->name('guardar_sistema_numerador');
Route::get('configuracion/sistema-numerador/{id}/editar', 'Configuracion\SistemaNumeradorController@editar')->name('editar_sistema_numerador');
Route::put('configuracion/sistema-numerador/{id}', 'Configuracion\SistemaNumeradorController@actualizar')->name('actualizar_sistema_numerador');
Route::delete('configuracion/sistema-numerador/{id}', 'Configuracion\SistemaNumeradorController@eliminar')->name('eliminar_sistema_numerador');
Route::post('configuracion/sistema-numerador/{id}/sincronizar-anita', 'Configuracion\SistemaNumeradorController@sincronizarAnita')->name('sincronizar_sistema_numerador');
Route::get('configuracion/uso-salida-impresora', 'Configuracion\UsoSalidaImpresoraController@index')->name('uso_salida_impresora');
Route::get('configuracion/lista-uso-salida-impresora/{formato?}/{busqueda?}', 'Configuracion\UsoSalidaImpresoraController@listar')->name('lista_uso_salida_impresora');
Route::get('configuracion/uso-salida-impresora/crear', 'Configuracion\UsoSalidaImpresoraController@crear')->name('crear_uso_salida_impresora');
Route::post('configuracion/uso-salida-impresora', 'Configuracion\UsoSalidaImpresoraController@guardar')->name('guardar_uso_salida_impresora');
Route::get('configuracion/uso-salida-impresora/{id}/editar', 'Configuracion\UsoSalidaImpresoraController@editar')->name('editar_uso_salida_impresora');
Route::put('configuracion/uso-salida-impresora/{id}', 'Configuracion\UsoSalidaImpresoraController@actualizar')->name('actualizar_uso_salida_impresora');
Route::delete('configuracion/uso-salida-impresora/{id}', 'Configuracion\UsoSalidaImpresoraController@eliminar')->name('eliminar_uso_salida_impresora');
Route::get('configuracion/configurarsalida/{programa?}', 'Configuracion\SalidaController@configurarSalida')->name('configurar_salida')->middleware('modo.consulta');
Route::get('configuracion/setearsalida/{programa}/{salida}', 'Configuracion\SalidaController@setearSalida')->name('setear_salida');
Route::get('configuracion/buscarsalida/{programa?}', 'Configuracion\SalidaController@buscarSalida')->name('buscar_salida');

/*
 * Monedas
 */

Route::get('configuracion/moneda', 'Configuracion\MonedaController@index')->name('moneda');
Route::get('configuracion/moneda/crear', 'Configuracion\MonedaController@crear')->name('crear_moneda');
Route::post('configuracion/moneda', 'Configuracion\MonedaController@guardar')->name('guardar_moneda');
Route::post('configuracion/moneda/consulta', 'Configuracion\MonedaController@consultaMoneda')->name('consulta_moneda');
Route::get('configuracion/moneda/leer/{codigo}', 'Configuracion\MonedaController@leeUnaMonedaPorCodigo')->name('leer_moneda_codigo');
Route::get('configuracion/moneda/{id}/editar', 'Configuracion\MonedaController@editar')->name('editar_moneda')->middleware('modo.consulta');
Route::put('configuracion/moneda/{id}', 'Configuracion\MonedaController@actualizar')->name('actualizar_moneda')->middleware('modo.consulta');
Route::delete('configuracion/moneda/{id}', 'Configuracion\MonedaController@eliminar')->name('eliminar_moneda');
Route::get('configuracion/leermoneda', 'Configuracion\MonedaController@leerMoneda')->name('leer_moneda');

/*
 * Cotizacion
 */

Route::get('configuracion/cotizacion', 'Configuracion\CotizacionController@index')->name('cotizacion');
Route::get('configuracion/cotizacion/crear', 'Configuracion\CotizacionController@crear')->name('crear_cotizacion');
Route::post('configuracion/cotizacion', 'Configuracion\CotizacionController@guardar')->name('guardar_cotizacion');
Route::get('configuracion/cotizacion/{id}/editar', 'Configuracion\CotizacionController@editar')->name('editar_cotizacion');
Route::put('configuracion/cotizacion/{id}', 'Configuracion\CotizacionController@actualizar')->name('actualizar_cotizacion');
Route::delete('configuracion/cotizacion/{id}', 'Configuracion\CotizacionController@eliminar')->name('eliminar_cotizacion');
Route::get('configuracion/cotizacion/{formato?}/{busqueda?}', 'Configuracion\CotizacionController@listar')->name('lista_cotizacion');
Route::get('configuracion/leercotizacion/{fecha}/{moneda_id}', 'Configuracion\CotizacionController@leeCotizacionDiaria')->name('leer_cotizacion');
/*
 * Paises
 */

Route::get('configuracion/pais', 'Configuracion\PaisController@index')->name('pais');
Route::get('configuracion/pais/crear', 'Configuracion\PaisController@crear')->name('crear_pais');
Route::post('configuracion/pais', 'Configuracion\PaisController@guardar')->name('guardar_pais');
Route::post('configuracion/pais/consulta', 'Configuracion\PaisController@consultaPais')->name('consulta_pais');
Route::get('configuracion/pais/leer-por-codigo/{codigo}', 'Configuracion\PaisController@leerPorCodigo')->name('leer_pais_codigo');
Route::get('configuracion/pais/{id}/editar', 'Configuracion\PaisController@editar')->name('editar_pais');
Route::put('configuracion/pais/{id}', 'Configuracion\PaisController@actualizar')->name('actualizar_pais');
Route::delete('configuracion/pais/{id}', 'Configuracion\PaisController@eliminar')->name('eliminar_pais');

/*
 * Provincias
 */

Route::get('configuracion/provincia', 'Configuracion\ProvinciaController@index')->name('provincia');
Route::get('configuracion/provincia/crear', 'Configuracion\ProvinciaController@crear')->name('crear_provincia');
Route::get('configuracion/provincia/preview-tasas-iibb', 'Configuracion\ProvinciaController@previewTasasIibb')->name('preview_provincia_tasas_iibb');
Route::post('configuracion/provincia', 'Configuracion\ProvinciaController@guardar')->name('guardar_provincia');
Route::get('configuracion/provincia/{id}/editar', 'Configuracion\ProvinciaController@editar')->name('editar_provincia');
Route::put('configuracion/provincia/{id}', 'Configuracion\ProvinciaController@actualizar')->name('actualizar_provincia');
Route::delete('configuracion/provincia/{id}', 'Configuracion\ProvinciaController@eliminar')->name('eliminar_provincia');

Route::get('configuracion/listaprovincia/{formato?}/{busqueda?}', 'Configuracion\ProvinciaController@listar')->name('lista_provincia');
Route::get('configuracion/lista-provincias/{formato?}/{busqueda?}', 'Configuracion\ProvinciaController@listarIndex')->name('lista_provincias');
Route::post('configuracion/provincia/consultaprovincia', 'Configuracion\ProvinciaController@consultaProvincia')->name('consulta_provincia');
Route::get('configuracion/leerunaprovincia/{provincia_id}', 'Configuracion\ProvinciaController@leeUnaProvincia')->name('leer_una_provincia');

/*
 * Localidades
 */

Route::get('configuracion/localidad', 'Configuracion\LocalidadController@index')->name('localidad');
Route::get('configuracion/localidad/crear', 'Configuracion\LocalidadController@crear')->name('crear_localidad');
Route::post('configuracion/localidad', 'Configuracion\LocalidadController@guardar')->name('guardar_localidad');
Route::get('configuracion/localidad/{id}/editar', 'Configuracion\LocalidadController@editar')->name('editar_localidad');
Route::put('configuracion/localidad/{id}', 'Configuracion\LocalidadController@actualizar')->name('actualizar_localidad');
Route::delete('configuracion/localidad/{id}', 'Configuracion\LocalidadController@eliminar')->name('eliminar_localidad');
Route::get('configuracion/leerlocalidades/{id}', 'Configuracion\LocalidadController@leerLocalidades')->name('leer_localidad');
Route::get('configuracion/leercodigopostal/{id}', 'Configuracion\LocalidadController@leerCodigoPostal')->name('leer_codigo_postal');

Route::get('configuracion/listalocalidad/{formato?}/{busqueda?}', 'Configuracion\LocalidadController@listar')->name('lista_localidad');
Route::post('configuracion/localidad/consultalocalidad', 'Configuracion\LocalidadController@consultaLocalidad')->name('consulta_localidad');
Route::get('configuracion/leerlocalidad/{localidad_id}', 'Configuracion\LocalidadController@leeUnaLocalidad')->name('leer_una_localidad');

/*
 * Condiciones de iva
 */

Route::get('configuracion/condicioniva', 'Configuracion\CondicionivaController@index')->name('condicioniva');
Route::get('configuracion/condicioniva/crear', 'Configuracion\CondicionivaController@crear')->name('crear_condicioniva');
Route::post('configuracion/condicioniva', 'Configuracion\CondicionivaController@guardar')->name('guardar_condicioniva');
Route::get('configuracion/condicioniva/{id}/editar', 'Configuracion\CondicionivaController@editar')->name('editar_condicioniva');
Route::put('configuracion/condicioniva/{id}', 'Configuracion\CondicionivaController@actualizar')->name('actualizar_condicioniva');
Route::delete('configuracion/condicioniva/{id}', 'Configuracion\CondicionivaController@eliminar')->name('eliminar_condicioniva');

/*
 * Condiciones de IIBB
 */

Route::get('configuracion/condicionIIBB', 'Configuracion\CondicionIIBBController@index')->name('condicionIIBB');
Route::get('configuracion/condicionIIBB/crear', 'Configuracion\CondicionIIBBController@crear')->name('crear_condicionIIBB');
Route::post('configuracion/condicionIIBB', 'Configuracion\CondicionIIBBController@guardar')->name('guardar_condicionIIBB');
Route::get('configuracion/condicionIIBB/{id}/editar', 'Configuracion\CondicionIIBBController@editar')->name('editar_condicionIIBB');
Route::put('configuracion/condicionIIBB/{id}', 'Configuracion\CondicionIIBBController@actualizar')->name('actualizar_condicionIIBB');
Route::delete('configuracion/condicionIIBB/{id}', 'Configuracion\CondicionIIBBController@eliminar')->name('eliminar_condicionIIBB');

/*
 * Tipos de documentos de personas fisicas y juridicas
 */

Route::get('configuracion/tipodocumento', 'Configuracion\TipodocumentoController@index')->name('tipodocumento');
Route::get('configuracion/tipodocumento/crear', 'Configuracion\TipodocumentoController@crear')->name('crear_tipodocumento');
Route::post('configuracion/tipodocumento', 'Configuracion\TipodocumentoController@guardar')->name('guardar_tipodocumento');
Route::get('configuracion/tipodocumento/{id}/editar', 'Configuracion\TipodocumentoController@editar')->name('editar_tipodocumento');
Route::put('configuracion/tipodocumento/{id}', 'Configuracion\TipodocumentoController@actualizar')->name('actualizar_tipodocumento');
Route::delete('configuracion/tipodocumento/{id}', 'Configuracion\TipodocumentoController@eliminar')->name('eliminar_tipodocumento');

/*
 * Actividades ARCA (compras y ventas)
 */

Route::get('configuracion/actividad_arca', 'Configuracion\Actividad_ArcaController@index')->name('consultar_actividad_arca');
Route::get('configuracion/actividad_arca/crear', 'Configuracion\Actividad_ArcaController@crear')->name('crear_actividad_arca');
Route::post('configuracion/actividad_arca', 'Configuracion\Actividad_ArcaController@guardar')->name('guardar_actividad_arca');
Route::get('configuracion/actividad_arca/{id}/editar', 'Configuracion\Actividad_ArcaController@editar')->name('editar_actividad_arca');
Route::put('configuracion/actividad_arca/{id}', 'Configuracion\Actividad_ArcaController@actualizar')->name('actualizar_actividad_arca');
Route::delete('configuracion/actividad_arca/{id}', 'Configuracion\Actividad_ArcaController@eliminar')->name('eliminar_actividad_arca');

/*
 * Feriados
 */

Route::get('configuracion/feriado', 'Configuracion\FeriadoController@index')->name('feriado');
Route::get('configuracion/lista-feriado/{formato?}/{busqueda?}', 'Configuracion\FeriadoController@listar')->name('lista_feriado');
Route::post('configuracion/feriado/importar', 'Configuracion\FeriadoController@importar')->name('importar_feriado');
Route::get('configuracion/feriado/crear', 'Configuracion\FeriadoController@crear')->name('crear_feriado');
Route::post('configuracion/feriado', 'Configuracion\FeriadoController@guardar')->name('guardar_feriado');
Route::get('configuracion/feriado/{id}/editar', 'Configuracion\FeriadoController@editar')->name('editar_feriado');
Route::put('configuracion/feriado/{id}', 'Configuracion\FeriadoController@actualizar')->name('actualizar_feriado');
Route::delete('configuracion/feriado/{id}', 'Configuracion\FeriadoController@eliminar')->name('eliminar_feriado');

/*
 * Gobernanza IA (ai_decision) — KPIs y auditoría de sugerencias
 */
Route::get('configuracion/ai-decisiones', 'Configuracion\AiDecisionController@index')->name('ai_decision');
Route::get('configuracion/ai-decisiones/facturas-canal', 'Configuracion\AiDecisionController@facturasCanal')->name('ai_decision_facturas_canal');
Route::get('configuracion/ai-decisiones/facturas-canal/detalle', 'Configuracion\AiDecisionController@facturasCanalDetalle')->name('ai_decision_facturas_canal_detalle');
Route::get('configuracion/listar-ai-decisiones/{formato?}', 'Configuracion\AiDecisionController@listar')->name('listar_ai_decision');
Route::post('configuracion/ai-decisiones/descartar', 'Configuracion\AiDecisionController@descartar')->name('descartar_ai_decision');
Route::get('configuracion/ai-agente-eventos', 'Configuracion\AiAgenteEventoController@index')->name('ai_agente_evento');
Route::post('configuracion/ai-agente-eventos/{id}/visto', 'Configuracion\AiAgenteEventoController@marcarVisto')->name('ai_agente_evento_visto');
Route::post('configuracion/ai-agente-eventos/{id}/descartar', 'Configuracion\AiAgenteEventoController@descartar')->name('ai_agente_evento_descartar');
Route::post('configuracion/ai-agente-eventos/{id}/resolver', 'Configuracion\AiAgenteEventoController@resolver')->name('ai_agente_evento_resolver');
Route::get('configuracion/manual-ia', 'Configuracion\ManualIaController@index')->name('manual_ia');
Route::get('configuracion/manual-ia/descargar-pdf', 'Configuracion\ManualIaController@descargarPdf')->name('manual_ia_pdf');
Route::get('configuracion/manual-ia/descargar-word', 'Configuracion\ManualIaController@descargarWord')->name('manual_ia_word');
Route::get('configuracion/ai/intents-consulta', 'Configuracion\AiConsultaController@intents')->name('ai_consulta_intents');
Route::post('configuracion/ai/consultar-contexto', 'Configuracion\AiConsultaController@consultar')->name('ai_consulta_contexto');
Route::post('configuracion/ai/confirmar-pedido-consumo', 'Configuracion\AiConsultaController@confirmarPedidoConsumo')->name('ai_consulta_confirmar_pedido_consumo');
Route::post('configuracion/ai/hitl-evento', 'Configuracion\AiConsultaController@hitlEvento')->name('ai_consulta_hitl_evento');
Route::post('configuracion/ai/hitl-depositar-cheques', 'Configuracion\AiConsultaController@hitlDepositarCheques')->name('ai_consulta_hitl_depositar_cheques');
Route::post('configuracion/ai/hitl-caucionar-cheques', 'Configuracion\AiConsultaController@hitlCaucionarCheques')->name('ai_consulta_hitl_caucionar_cheques');
Route::post('configuracion/ai/hitl-confirmar-recepciones', 'Configuracion\AiConsultaController@hitlConfirmarRecepciones')->name('ai_consulta_hitl_confirmar_recepciones');
Route::post('configuracion/ai/hitl-eliminar-recepciones-borrador', 'Configuracion\AiConsultaController@hitlEliminarRecepcionesBorrador')->name('ai_consulta_hitl_eliminar_recepciones_borrador');
Route::post('configuracion/ai/hitl-confirmar-transferencias', 'Configuracion\AiConsultaController@hitlConfirmarTransferencias')->name('ai_consulta_hitl_confirmar_transferencias');
Route::post('configuracion/ai/hitl-crear-borrador-propuesta', 'Configuracion\AiConsultaController@hitlCrearBorradorPropuesta')->name('ai_consulta_hitl_crear_borrador_propuesta');
Route::post('configuracion/ai/hitl-enviar-aprobacion-propuesta', 'Configuracion\AiConsultaController@hitlEnviarAprobacionPropuesta')->name('ai_consulta_hitl_enviar_aprobacion_propuesta');
Route::post('configuracion/ai/preferencias', 'Configuracion\AiConsultaController@guardarPreferencias')->name('ai_consulta_preferencias');
Route::post('configuracion/ai/exportar-consulta/{formato?}', 'Configuracion\AiConsultaController@exportar')->name('ai_consulta_exportar');
Route::get('configuracion/ai/brief-dia/pdf', 'Configuracion\AiConsultaController@exportarBriefPdf')->name('ai_consulta_brief_dia_pdf');

/*
 * Auditoría de sesiones (bitácora navegación) + logs de archivo
 */
Route::get('configuracion/auditoria-sesiones', 'Configuracion\AuditoriaSesionController@index')->name('auditoria_sesion');
Route::get('configuracion/auditoria-sesiones/favoritos', 'Configuracion\AuditoriaSesionController@listarFavoritos')->name('auditoria_sesion_favoritos');
Route::post('configuracion/auditoria-sesiones/favoritos/anclar', 'Configuracion\AuditoriaSesionController@anclarFavorito')->name('auditoria_sesion_favorito_anclar');
Route::post('configuracion/auditoria-sesiones/favoritos/desanclar', 'Configuracion\AuditoriaSesionController@desanclarFavorito')->name('auditoria_sesion_favorito_desanclar');
Route::get('configuracion/auditoria-sesiones/buscar-registro', 'Configuracion\AuditoriaSesionController@buscarRegistro')->name('auditoria_sesion_buscar_registro');

/*
 * Retenciones de cobranza
 */

Route::get('configuracion/retencion_cobranza', 'Configuracion\Retencion_CobranzaController@index')->name('retencion_cobranza');
Route::get('configuracion/retencion_cobranza/crear', 'Configuracion\Retencion_CobranzaController@crear')->name('crear_retencion_cobranza');
Route::post('configuracion/retencion_cobranza', 'Configuracion\Retencion_CobranzaController@guardar')->name('guardar_retencion_cobranza');
Route::get('configuracion/retencion_cobranza/{id}/editar', 'Configuracion\Retencion_CobranzaController@editar')->name('editar_retencion_cobranza');
Route::put('configuracion/retencion_cobranza/{id}', 'Configuracion\Retencion_CobranzaController@actualizar')->name('actualizar_retencion_cobranza');
Route::delete('configuracion/retencion_cobranza/{id}', 'Configuracion\Retencion_CobranzaController@eliminar')->name('eliminar_retencion_cobranza');

Route::get('contable/sicore-config', 'Contable\SicoreConfigController@index')->name('sicore_config');
Route::get('contable/sicore-config/crear', 'Contable\SicoreConfigController@crear')->name('crear_sicore_config');
Route::post('contable/sicore-config', 'Contable\SicoreConfigController@guardar')->name('guardar_sicore_config');
Route::get('contable/sicore-config/{id}/editar', 'Contable\SicoreConfigController@editar')->name('editar_sicore_config');
Route::put('contable/sicore-config/{id}', 'Contable\SicoreConfigController@actualizar')->name('actualizar_sicore_config');
Route::delete('contable/sicore-config/{id}', 'Contable\SicoreConfigController@eliminar')->name('eliminar_sicore_config');

/*
 * Control de Retenciones impositivas ARCA
 */

Route::get('contable/control-retencion', 'Contable\ControlRetencionController@index')->name('retencion_impositiva_arca');
Route::get('contable/control-retencion/crear', 'Contable\ControlRetencionController@crear')->name('crear_retencion_impositiva_arca');
Route::post('contable/control-retencion', 'Contable\ControlRetencionController@guardar')->name('guardar_retencion_impositiva_arca');
Route::get('contable/control-retencion/importacion/crear', 'Contable\ControlRetencionController@crearImportacionRetencionimpositiva_Arca')->name('crear_importacion_retencion_impositiva_arca');
Route::post('contable/control-retencion/importacion', 'Contable\ControlRetencionController@importarRetencionimpositiva_Arca')->name('importar_retencion_impositiva_arca');
Route::get('contable/control-retencion/conciliar', 'Contable\ControlRetencionController@conciliarRetencionimpositiva_Arca')->name('conciliar_retencion_impositiva_arca');
Route::post('contable/control-retencion/conciliar', 'Contable\ControlRetencionController@procesarConciliacionRetencionimpositiva_Arca')->name('procesar_conciliacion_retencion_impositiva_arca');
Route::get('contable/control-retencion/{id}/editar', 'Contable\ControlRetencionController@editar')->name('editar_retencion_impositiva_arca');
Route::put('contable/control-retencion/{id}', 'Contable\ControlRetencionController@actualizar')->name('actualizar_retencion_impositiva_arca');
Route::delete('contable/control-retencion/{id}', 'Contable\ControlRetencionController@eliminar')->name('eliminar_retencion_impositiva_arca');

Route::get('contable/listar-control-retencion/{formato?}/{busqueda?}', 'Contable\ControlRetencionController@listar')->name('lista_retencion_impositiva_arca');

/*
 * Padron Mipyme
 */

Route::get('configuracion/padron_mipyme', 'Configuracion\Padron_MipymeController@index')->name('padron_mipyme');
Route::get('configuracion/padron_mipyme/crear', 'Configuracion\Padron_MipymeController@crear')->name('crear_padron_mipyme');
Route::post('configuracion/padron_mipyme', 'Configuracion\Padron_MipymeController@guardar')->name('guardar_padron_mipyme');
Route::get('configuracion/padron_mipyme/{id}/editar', 'Configuracion\Padron_MipymeController@editar')->name('editar_padron_mipyme');
Route::put('configuracion/padron_mipyme/{id}', 'Configuracion\Padron_MipymeController@actualizar')->name('actualizar_padron_mipyme');
Route::delete('configuracion/padron_mipyme/{id}', 'Configuracion\Padron_MipymeController@eliminar')->name('eliminar_padron_mipyme');

Route::get('configuracion/listapadron_mipyme/{formato?}/{busqueda?}', 'Configuracion\Padron_MipymeController@listar')->name('lista_padron_mipyme');

Route::get('configuracion/crea_importacion_padron_mipyme', 'Configuracion\Padron_MipymeController@crearImportacionPadron_Mipyme')->name('crear_importacion_padron_mipyme');
Route::post('configuracion/preanaliza_padron_mipyme', 'Configuracion\Padron_MipymeController@preanalizarPadron_Mipyme')->name('preanalizar_padron_mipyme');
Route::post('configuracion/importa_padron_mipyme', 'Configuracion\Padron_MipymeController@importarPadron_Mipyme')->name('importar_padron_mipyme');

/*
 * Padron Exclusion Percepcion Iva
 */

Route::get('configuracion/padron_exclusionpercepcioniva', 'Configuracion\Padron_ExclusionpercepcionivaController@index')->name('padron_exclusionpercepcioniva');
Route::get('configuracion/padron_exclusionpercepcioniva/crear', 'Configuracion\Padron_ExclusionpercepcionivaController@crear')->name('crear_padron_exclusionpercepcioniva');
Route::post('configuracion/padron_exclusionpercepcioniva', 'Configuracion\Padron_ExclusionpercepcionivaController@guardar')->name('guardar_padron_exclusionpercepcioniva');
Route::get('configuracion/padron_exclusionpercepcioniva/{id}/editar', 'Configuracion\Padron_ExclusionpercepcionivaController@editar')->name('editar_padron_exclusionpercepcioniva');
Route::put('configuracion/padron_exclusionpercepcioniva/{id}', 'Configuracion\Padron_ExclusionpercepcionivaController@actualizar')->name('actualizar_padron_exclusionpercepcioniva');
Route::delete('configuracion/padron_exclusionpercepcioniva/{id}', 'Configuracion\Padron_ExclusionpercepcionivaController@eliminar')->name('eliminar_padron_exclusionpercepcioniva');

Route::get('configuracion/listapadron_exclusionpercepcioniva/{formato?}/{busqueda?}', 'Configuracion\Padron_ExclusionpercepcionivaController@listar')->name('lista_padron_exclusionpercepcioniva');

Route::get('configuracion/crea_importacion_padron_exclusionpercepcioniva', 'Configuracion\Padron_ExclusionpercepcionivaController@crearImportacionPadron_Exclusionpercepcioniva')->name('crear_importacion_padron_exclusionpercepcioniva');
Route::post('configuracion/importa_padron_exclusionpercepcioniva', 'Configuracion\Padron_ExclusionpercepcionivaController@importarPadron_Exclusionpercepcioniva')->name('importar_padron_exclusionpercepcioniva');

/*
 * Padron Tasas IIBB
 */

Route::get('configuracion/padron_iibb', 'Configuracion\Padron_IibbController@index')->name('padron_iibb');
Route::get('configuracion/padron_iibb/crear', 'Configuracion\Padron_IibbController@crear')->name('crear_padron_iibb');
Route::post('configuracion/padron_iibb', 'Configuracion\Padron_IibbController@guardar')->name('guardar_padron_iibb');
Route::get('configuracion/padron_iibb/{id}/editar', 'Configuracion\Padron_IibbController@editar')->name('editar_padron_iibb');
Route::put('configuracion/padron_iibb/{id}', 'Configuracion\Padron_IibbController@actualizar')->name('actualizar_padron_iibb');
Route::delete('configuracion/padron_iibb/{id}', 'Configuracion\Padron_IibbController@eliminar')->name('eliminar_padron_iibb');

Route::get('configuracion/listapadron_iibb/{formato?}/{busqueda?}', 'Configuracion\Padron_IibbController@listar')->name('lista_padron_iibb');

Route::get('configuracion/crea_importacion_padron_iibb', 'Configuracion\Padron_IibbController@crearImportacionPadron_Iibb')->name('crear_importacion_padron_iibb');
Route::post('configuracion/importa_padron_iibb', 'Configuracion\Padron_IibbController@importarPadron_Iibb')->name('importar_padron_iibb');

/*
 * Fondos
 */

Route::get('stock/fondo', 'Stock\FondoController@index')->name('fondo');
Route::get('stock/fondo/crear', 'Stock\FondoController@crear')->name('crear_fondo');
Route::post('stock/fondo', 'Stock\FondoController@guardar')->name('guardar_fondo');
Route::get('stock/fondo/{id}/editar', 'Stock\FondoController@editar')->name('editar_fondo');
Route::put('stock/fondo/{id}', 'Stock\FondoController@actualizar')->name('actualizar_fondo');
Route::delete('stock/fondo/{id}', 'Stock\FondoController@eliminar')->name('eliminar_fondo');

/*
 * Forro
 */

Route::get('stock/forro', 'Stock\ForroController@index')->name('forro');
Route::get('stock/forro/crear', 'Stock\ForroController@crear')->name('crear_forro');
Route::post('stock/forro', 'Stock\ForroController@guardar')->name('guardar_forro');
Route::get('stock/forro/{id}/editar', 'Stock\ForroController@editar')->name('editar_forro');
Route::put('stock/forro/{id}', 'Stock\ForroController@actualizar')->name('actualizar_forro');
Route::delete('stock/forro/{id}', 'Stock\ForroController@eliminar')->name('eliminar_forro');

/*
 * Subcategorias
 */

Route::get('stock/subcategoria', 'Stock\SubcategoriaController@index')->name('subcategoria');
Route::get('stock/subcategoria/crear', 'Stock\SubcategoriaController@crear')->name('crear_subcategoria');
Route::post('stock/subcategoria', 'Stock\SubcategoriaController@guardar')->name('guardar_subcategoria');
Route::post('stock/subcategoria/consultasubcategoria', 'Stock\SubcategoriaController@consultaSubcategoria')->name('consulta_subcategoria');
Route::get('stock/leersubcategoria/{codigo}', 'Stock\SubcategoriaController@leeUnaSubcategoriaPorCodigo')->name('leer_subcategoria');
Route::get('stock/subcategoria/{id}/editar', 'Stock\SubcategoriaController@editar')->name('editar_subcategoria');
Route::put('stock/subcategoria/{id}', 'Stock\SubcategoriaController@actualizar')->name('actualizar_subcategoria');
Route::delete('stock/subcategoria/{id}', 'Stock\SubcategoriaController@eliminar')->name('eliminar_subcategoria');

/*
 * Marcas de venta
 */

Route::get('stock/mventa', 'Stock\MventaController@index')->name('mventa');
Route::get('stock/mventa/crear', 'Stock\MventaController@crear')->name('crear_mventa');
Route::post('stock/mventa', 'Stock\MventaController@guardar')->name('guardar_mventa');
Route::post('stock/mventa/consultamventa', 'Stock\MventaController@consultaMventa')->name('consulta_mventa');
Route::get('stock/leermventa/{codigo}', 'Stock\MventaController@leeUnaMventaPorCodigo')->name('leer_mventa');
Route::get('stock/mventa/{id}/editar', 'Stock\MventaController@editar')->name('editar_mventa');
Route::put('stock/mventa/{id}', 'Stock\MventaController@actualizar')->name('actualizar_mventa');
Route::delete('stock/mventa/{id}', 'Stock\MventaController@eliminar')->name('eliminar_mventa');

/*
 * Maestros SIFAB compra (INTERFORMING)
 */
Route::get('stock/rubro', 'Stock\RubroController@index')->name('rubro');
Route::get('stock/rubro/crear', 'Stock\RubroController@crear')->name('crear_rubro');
Route::post('stock/rubro', 'Stock\RubroController@guardar')->name('guardar_rubro');
Route::get('stock/rubro/{id}/editar', 'Stock\RubroController@editar')->name('editar_rubro');
Route::put('stock/rubro/{id}', 'Stock\RubroController@actualizar')->name('actualizar_rubro');
Route::delete('stock/rubro/{id}', 'Stock\RubroController@eliminar')->name('eliminar_rubro');

Route::get('stock/subrubro', 'Stock\SubrubroController@index')->name('subrubro');
Route::get('stock/subrubro/crear', 'Stock\SubrubroController@crear')->name('crear_subrubro');
Route::post('stock/subrubro', 'Stock\SubrubroController@guardar')->name('guardar_subrubro');
Route::get('stock/subrubro/{id}/editar', 'Stock\SubrubroController@editar')->name('editar_subrubro');
Route::put('stock/subrubro/{id}', 'Stock\SubrubroController@actualizar')->name('actualizar_subrubro');
Route::delete('stock/subrubro/{id}', 'Stock\SubrubroController@eliminar')->name('eliminar_subrubro');

Route::get('stock/grupoproducto', 'Stock\GrupoproductoController@index')->name('grupoproducto');
Route::get('stock/grupoproducto/crear', 'Stock\GrupoproductoController@crear')->name('crear_grupoproducto');
Route::post('stock/grupoproducto', 'Stock\GrupoproductoController@guardar')->name('guardar_grupoproducto');
Route::get('stock/grupoproducto/{id}/editar', 'Stock\GrupoproductoController@editar')->name('editar_grupoproducto');
Route::put('stock/grupoproducto/{id}', 'Stock\GrupoproductoController@actualizar')->name('actualizar_grupoproducto');
Route::delete('stock/grupoproducto/{id}', 'Stock\GrupoproductoController@eliminar')->name('eliminar_grupoproducto');

Route::get('stock/centroemisor', 'Stock\CentroemisorController@index')->name('centroemisor');
Route::get('stock/centroemisor/crear', 'Stock\CentroemisorController@crear')->name('crear_centroemisor');
Route::post('stock/centroemisor', 'Stock\CentroemisorController@guardar')->name('guardar_centroemisor');
Route::get('stock/centroemisor/{id}/editar', 'Stock\CentroemisorController@editar')->name('editar_centroemisor');
Route::put('stock/centroemisor/{id}', 'Stock\CentroemisorController@actualizar')->name('actualizar_centroemisor');
Route::delete('stock/centroemisor/{id}', 'Stock\CentroemisorController@eliminar')->name('eliminar_centroemisor');

Route::get('stock/clasematerial', 'Stock\ClasematerialController@index')->name('clasematerial');
Route::get('stock/listaclasematerial/{formato?}/{busqueda?}', 'Stock\ClasematerialController@listar')->name('lista_clasematerial');
Route::get('stock/clasematerial/crear', 'Stock\ClasematerialController@crear')->name('crear_clasematerial');
Route::post('stock/clasematerial', 'Stock\ClasematerialController@guardar')->name('guardar_clasematerial');
Route::get('stock/clasematerial/{id}/editar', 'Stock\ClasematerialController@editar')->name('editar_clasematerial');
Route::put('stock/clasematerial/{id}', 'Stock\ClasematerialController@actualizar')->name('actualizar_clasematerial');
Route::delete('stock/clasematerial/{id}', 'Stock\ClasematerialController@eliminar')->name('eliminar_clasematerial');

Route::get('stock/lineamaterial', 'Stock\LineamaterialController@index')->name('lineamaterial');
Route::get('stock/listalineamaterial/{formato?}/{busqueda?}', 'Stock\LineamaterialController@listar')->name('lista_lineamaterial');
Route::get('stock/lineamaterial/crear', 'Stock\LineamaterialController@crear')->name('crear_lineamaterial');
Route::post('stock/lineamaterial', 'Stock\LineamaterialController@guardar')->name('guardar_lineamaterial');
Route::get('stock/lineamaterial/{id}/editar', 'Stock\LineamaterialController@editar')->name('editar_lineamaterial');
Route::put('stock/lineamaterial/{id}', 'Stock\LineamaterialController@actualizar')->name('actualizar_lineamaterial');
Route::delete('stock/lineamaterial/{id}', 'Stock\LineamaterialController@eliminar')->name('eliminar_lineamaterial');

Route::get('stock/gestioncompra', 'Stock\GestioncompraController@index')->name('gestioncompra');
Route::get('stock/listagestioncompra/{formato?}/{busqueda?}', 'Stock\GestioncompraController@listar')->name('lista_gestioncompra');
Route::get('stock/gestioncompra/crear', 'Stock\GestioncompraController@crear')->name('crear_gestioncompra');
Route::post('stock/gestioncompra', 'Stock\GestioncompraController@guardar')->name('guardar_gestioncompra');
Route::get('stock/gestioncompra/{id}/editar', 'Stock\GestioncompraController@editar')->name('editar_gestioncompra');
Route::put('stock/gestioncompra/{id}', 'Stock\GestioncompraController@actualizar')->name('actualizar_gestioncompra');
Route::delete('stock/gestioncompra/{id}', 'Stock\GestioncompraController@eliminar')->name('eliminar_gestioncompra');

Route::post('stock/sifab-maestro/{recurso}/consulta', 'Stock\SifabMaestroConsultaController@consulta')->name('consulta_sifab_maestro');
Route::get('stock/sifab-maestro/{recurso}/resolver/{codigo}', 'Stock\SifabMaestroConsultaController@resolver')->name('resolver_sifab_maestro')->where('codigo', '.*');

/*
 * Ubicaciones de stock (INTERFORMING / Anita ubicacion)
 */
Route::get('stock/ubicacion', 'Stock\UbicacionController@index')->name('ubicacion');
Route::post('stock/ubicacion/sincronizar', 'Stock\UbicacionController@sincronizar')->name('sincronizar_ubicacion');
Route::get('stock/ubicacion/crear', 'Stock\UbicacionController@crear')->name('crear_ubicacion');
Route::post('stock/ubicacion', 'Stock\UbicacionController@guardar')->name('guardar_ubicacion');
Route::get('stock/ubicacion/{id}/editar', 'Stock\UbicacionController@editar')->name('editar_ubicacion');
Route::put('stock/ubicacion/{id}', 'Stock\UbicacionController@actualizar')->name('actualizar_ubicacion');
Route::delete('stock/ubicacion/{id}', 'Stock\UbicacionController@eliminar')->name('eliminar_ubicacion');

/*
 * Depositos
 */

Route::get('stock/depmae', 'Stock\DepmaeController@index')->name('depmae');
Route::get('stock/listadepmae/{formato?}/{busqueda?}', 'Stock\DepmaeController@listar')->name('lista_depmae');
Route::get('stock/depmae/crear', 'Stock\DepmaeController@crear')->name('crear_depmae');
Route::post('stock/depmae/consultadeposito', 'Stock\DepmaeController@consultaDeposito')->name('consulta_depmae');
Route::get('stock/depmae/leer/{codigo}', 'Stock\DepmaeController@leeUnDepositoPorCodigo')->name('leer_depmae');
Route::post('stock/depmae', 'Stock\DepmaeController@guardar')->name('guardar_depmae');
Route::get('stock/depmae/{id}/editar', 'Stock\DepmaeController@editar')->name('editar_depmae')->middleware('modo.consulta');
Route::put('stock/depmae/{id}', 'Stock\DepmaeController@actualizar')->name('actualizar_depmae')->middleware('modo.consulta');
Route::delete('stock/depmae/{id}', 'Stock\DepmaeController@eliminar')->name('eliminar_depmae');

/*
 * Numeracion
 */

Route::get('stock/numeracion', 'Stock\NumeracionController@index')->name('numeracion');
Route::get('stock/numeracion/crear', 'Stock\NumeracionController@crear')->name('crear_numeracion');
Route::post('stock/numeracion', 'Stock\NumeracionController@guardar')->name('guardar_numeracion');
Route::get('stock/numeracion/{id}/editar', 'Stock\NumeracionController@editar')->name('editar_numeracion');
Route::put('stock/numeracion/{id}', 'Stock\NumeracionController@actualizar')->name('actualizar_numeracion');
Route::delete('stock/numeracion/{id}', 'Stock\NumeracionController@eliminar')->name('eliminar_numeracion');

/*
 * Hormas
 */

Route::get('stock/horma', 'Stock\HormaController@index')->name('horma');
Route::get('stock/horma/crear', 'Stock\HormaController@crear')->name('crear_horma');
Route::post('stock/horma', 'Stock\HormaController@guardar')->name('guardar_horma');
Route::get('stock/horma/{id}/editar', 'Stock\HormaController@editar')->name('editar_horma');
Route::put('stock/horma/{id}', 'Stock\HormaController@actualizar')->name('actualizar_horma');
Route::delete('stock/horma/{id}', 'Stock\HormaController@eliminar')->name('eliminar_horma');

/*
 * Plantillas de armado
 */

Route::get('stock/plarmado', 'Stock\PlarmadoController@index')->name('plarmado');
Route::get('stock/plarmado/crear', 'Stock\PlarmadoController@crear')->name('crear_plarmado');
Route::post('stock/plarmado', 'Stock\PlarmadoController@guardar')->name('guardar_plarmado');
Route::get('stock/plarmado/{id}/editar', 'Stock\PlarmadoController@editar')->name('editar_plarmado');
Route::put('stock/plarmado/{id}', 'Stock\PlarmadoController@actualizar')->name('actualizar_plarmado');
Route::delete('stock/plarmado/{id}', 'Stock\PlarmadoController@eliminar')->name('eliminar_plarmado');

/*
 * Colores
 */

Route::get('stock/color', 'Stock\ColorController@index')->name('color');
Route::get('stock/color/crear', 'Stock\ColorController@crear')->name('crear_color');
Route::post('stock/color', 'Stock\ColorController@guardar')->name('guardar_color');
Route::post('stock/color/consultacolor', 'Stock\ColorController@consultaColor')->name('consulta_color');
Route::get('stock/color/resolvercolor', 'Stock\ColorController@resolverColor')->name('resolver_color');
Route::get('stock/color/{id}/editar', 'Stock\ColorController@editar')->name('editar_color');
Route::put('stock/color/{id}', 'Stock\ColorController@actualizar')->name('actualizar_color');
Route::delete('stock/color/{id}', 'Stock\ColorController@eliminar')->name('eliminar_color');

/*
 * Composicion de fondos
 */

Route::get('stock/compfondo', 'Stock\CompfondoController@index')->name('compfondo');
Route::get('stock/compfondo/crear', 'Stock\CompfondoController@crear')->name('crear_compfondo');
Route::post('stock/compfondo', 'Stock\CompfondoController@guardar')->name('guardar_compfondo');
Route::get('stock/compfondo/{id}/editar', 'Stock\CompfondoController@editar')->name('editar_compfondo');
Route::put('stock/compfondo/{id}', 'Stock\CompfondoController@actualizar')->name('actualizar_compfondo');
Route::delete('stock/compfondo/{id}', 'Stock\CompfondoController@eliminar')->name('eliminar_compfondo');

/*
 * Tipo de cortes
 */

Route::get('stock/tipocorte', 'Stock\TipocorteController@index')->name('tipocorte');
Route::get('stock/tipocorte/crear', 'Stock\TipocorteController@crear')->name('crear_tipocorte');
Route::post('stock/tipocorte', 'Stock\TipocorteController@guardar')->name('guardar_tipocorte');
Route::get('stock/tipocorte/{id}/editar', 'Stock\TipocorteController@editar')->name('editar_tipocorte');
Route::put('stock/tipocorte/{id}', 'Stock\TipocorteController@actualizar')->name('actualizar_tipocorte');
Route::delete('stock/tipocorte/{id}', 'Stock\TipocorteController@eliminar')->name('eliminar_tipocorte');

/*
 * Tipo de producto
 */

Route::get('stock/tipoproducto', 'Stock\TipoproductoController@index')->name('consultar_tipoproducto');
Route::get('stock/tipoproducto/crear', 'Stock\TipoproductoController@crear')->name('crear_tipoproducto');
Route::post('stock/tipoproducto', 'Stock\TipoproductoController@guardar')->name('guardar_tipoproducto');
Route::get('stock/tipoproducto/{id}/editar', 'Stock\TipoproductoController@editar')->name('editar_tipoproducto');
Route::put('stock/tipoproducto/{id}', 'Stock\TipoproductoController@actualizar')->name('actualizar_tipoproducto');
Route::delete('stock/tipoproducto/{id}', 'Stock\TipoproductoController@eliminar')->name('eliminar_tipoproducto');

/*
 * Capacidad
 */

Route::get('stock/capacidad', 'Stock\CapacidadController@index')->name('consultar_capacidad');
Route::get('stock/capacidad/crear', 'Stock\CapacidadController@crear')->name('crear_capacidad');
Route::post('stock/capacidad', 'Stock\CapacidadController@guardar')->name('guardar_capacidad');
Route::get('stock/capacidad/{id}/editar', 'Stock\CapacidadController@editar')->name('editar_capacidad');
Route::put('stock/capacidad/{id}', 'Stock\CapacidadController@actualizar')->name('actualizar_capacidad');
Route::delete('stock/capacidad/{id}', 'Stock\CapacidadController@eliminar')->name('eliminar_capacidad');

/*
 * Tipo líquido de freno
 */

Route::get('stock/tipoliquido', 'Stock\TipoliquidoController@index')->name('consultar_tipoliquido');
Route::get('stock/tipoliquido/crear', 'Stock\TipoliquidoController@crear')->name('crear_tipoliquido');
Route::post('stock/tipoliquido', 'Stock\TipoliquidoController@guardar')->name('guardar_tipoliquido');
Route::get('stock/tipoliquido/{id}/editar', 'Stock\TipoliquidoController@editar')->name('editar_tipoliquido');
Route::put('stock/tipoliquido/{id}', 'Stock\TipoliquidoController@actualizar')->name('actualizar_tipoliquido');
Route::delete('stock/tipoliquido/{id}', 'Stock\TipoliquidoController@eliminar')->name('eliminar_tipoliquido');

/*
 * Materiales
 */

Route::get('stock/material', 'Stock\MaterialController@index')->name('material');
Route::get('stock/material/crear', 'Stock\MaterialController@crear')->name('crear_material');
Route::post('stock/material', 'Stock\MaterialController@guardar')->name('guardar_material');
Route::get('stock/material/{id}/editar', 'Stock\MaterialController@editar')->name('editar_material');
Route::put('stock/material/{id}', 'Stock\MaterialController@actualizar')->name('actualizar_material');
Route::delete('stock/material/{id}', 'Stock\MaterialController@eliminar')->name('eliminar_material');

/*
 * Serigrafias
 */

Route::get('stock/serigrafia', 'Stock\SerigrafiaController@index')->name('serigrafia');
Route::get('stock/serigrafia/crear', 'Stock\SerigrafiaController@crear')->name('crear_serigrafia');
Route::post('stock/serigrafia', 'Stock\SerigrafiaController@guardar')->name('guardar_serigrafia');
Route::get('stock/serigrafia/{id}/editar', 'Stock\SerigrafiaController@editar')->name('editar_serigrafia');
Route::put('stock/serigrafia/{id}', 'Stock\SerigrafiaController@actualizar')->name('actualizar_serigrafia');
Route::delete('stock/serigrafia/{id}', 'Stock\SerigrafiaController@eliminar')->name('eliminar_serigrafia');

/*
 * Materiales de capelladas
 */

Route::get('stock/materialcapellada', 'Stock\MaterialcapelladaController@index')->name('materialcapellada');
Route::get('stock/materialcapellada/crear', 'Stock\MaterialcapelladaController@crear')->name('crear_materialcapellada');
Route::post('stock/materialcapellada', 'Stock\MaterialcapelladaController@guardar')->name('guardar_materialcapellada');
Route::get('stock/materialcapellada/{id}/editar', 'Stock\MaterialcapelladaController@editar')->name('editar_materialcapellada');
Route::put('stock/materialcapellada/{id}', 'Stock\MaterialcapelladaController@actualizar')->name('actualizar_materialcapellada');
Route::delete('stock/materialcapellada/{id}', 'Stock\MaterialcapelladaController@eliminar')->name('eliminar_materialcapellada');

/*
 * Materiales de avios
 */

Route::get('stock/materialavio', 'Stock\MaterialavioController@index')->name('materialavio');
Route::get('stock/materialavio/crear', 'Stock\MaterialavioController@crear')->name('crear_materialavio');
Route::post('stock/materialavio', 'Stock\MaterialavioController@guardar')->name('guardar_materialavio');
Route::get('stock/materialavio/{id}/editar', 'Stock\MaterialavioController@editar')->name('editar_materialavio');
Route::put('stock/materialavio/{id}', 'Stock\MaterialavioController@actualizar')->name('actualizar_materialavio');
Route::delete('stock/materialavio/{id}', 'Stock\MaterialavioController@eliminar')->name('eliminar_materialavio');

/*
 * Talles
 */

Route::get('stock/talle', 'Stock\TalleController@index')->name('talle');
Route::get('stock/talle/crear', 'Stock\TalleController@crear')->name('crear_talle');
Route::post('stock/talle', 'Stock\TalleController@guardar')->name('guardar_talle');
Route::post('stock/talle/consultatalle', 'Stock\TalleController@consultaTalle')->name('consulta_talle');
Route::get('stock/talle/resolvertalles', 'Stock\TalleController@resolverTalle')->name('resolver_talle');
Route::get('stock/talle/{id}/editar', 'Stock\TalleController@editar')->name('editar_talle');
Route::put('stock/talle/{id}', 'Stock\TalleController@actualizar')->name('actualizar_talle');
Route::delete('stock/talle/{id}', 'Stock\TalleController@eliminar')->name('eliminar_talle');

/*
 * Modulos
 */

Route::get('stock/modulo', 'Stock\ModuloController@index')->name('modulo');
Route::get('stock/modulo/crear', 'Stock\ModuloController@crear')->name('crear_modulo');
Route::post('stock/modulo', 'Stock\ModuloController@guardar')->name('guardar_modulo');
Route::get('stock/modulo/{id}/editar', 'Stock\ModuloController@editar')->name('editar_modulo');
Route::put('stock/modulo/{id}', 'Stock\ModuloController@actualizar')->name('actualizar_modulo');
Route::delete('stock/modulo/{id}', 'Stock\ModuloController@eliminar')->name('eliminar_modulo');

/*
 * Tipo de articulos
 */

Route::get('stock/tipoarticulo', 'Stock\TipoarticuloController@index')->name('tipoarticulo');
Route::get('stock/tipoarticulo/crear', 'Stock\TipoarticuloController@crear')->name('crear_tipoarticulo');
Route::post('stock/tipoarticulo', 'Stock\TipoarticuloController@guardar')->name('guardar_tipoarticulo');
Route::get('stock/tipoarticulo/{id}/editar', 'Stock\TipoarticuloController@editar')->name('editar_tipoarticulo')->middleware('modo.consulta');
Route::put('stock/tipoarticulo/{id}', 'Stock\TipoarticuloController@actualizar')->name('actualizar_tipoarticulo')->middleware('modo.consulta');
Route::delete('stock/tipoarticulo/{id}', 'Stock\TipoarticuloController@eliminar')->name('eliminar_tipoarticulo');
Route::post('stock/tipoarticulo/consultatipoarticulo', 'Stock\TipoarticuloController@consultaTipoarticulo')->name('consulta_tipoarticulo');
Route::get('stock/leertipoarticulo/{codigo}', 'Stock\TipoarticuloController@leeUnTipoarticuloPorCodigo')->name('leer_tipoarticulo');

/*
 * Categorias
 */

Route::get('stock/categoria', 'Stock\CategoriaController@index')->name('categoria');
Route::get('stock/categoria/crear', 'Stock\CategoriaController@crear')->name('crear_categoria');
Route::post('stock/categoria', 'Stock\CategoriaController@guardar')->name('guardar_categoria');
Route::post('stock/categoria/consultacategoria', 'Stock\CategoriaController@consultaCategoria')->name('consulta_categoria');
Route::get('stock/leercategoria/{codigo}', 'Stock\CategoriaController@leeUnaCategoriaPorCodigo')->name('leer_categoria');
Route::get('stock/categoria/{id}/editar', 'Stock\CategoriaController@editar')->name('editar_categoria');
Route::put('stock/categoria/{id}', 'Stock\CategoriaController@actualizar')->name('actualizar_categoria');
Route::delete('stock/categoria/{id}', 'Stock\CategoriaController@eliminar')->name('eliminar_categoria');

/*
 * Listas de precio
 */

Route::get('stock/listaprecio', 'Stock\ListaprecioController@index')->name('listaprecio');
Route::get('stock/listar-listaprecio/{formato?}/{busqueda?}', 'Stock\ListaprecioController@listar')->name('lista_listaprecio');
Route::get('stock/listaprecio/crear', 'Stock\ListaprecioController@crear')->name('crear_listaprecio');
Route::post('stock/listaprecio', 'Stock\ListaprecioController@guardar')->name('guardar_listaprecio');
Route::get('stock/listaprecio/{id}/editar', 'Stock\ListaprecioController@editar')->name('editar_listaprecio')->middleware('modo.consulta');
Route::put('stock/listaprecio/{id}', 'Stock\ListaprecioController@actualizar')->name('actualizar_listaprecio')->middleware('modo.consulta');
Route::delete('stock/listaprecio/{id}', 'Stock\ListaprecioController@eliminar')->name('eliminar_listaprecio');
Route::post('stock/listaprecio/consultalistaprecio', 'Stock\ListaprecioController@consultaListaprecio')->name('consulta_listaprecio');
Route::get('stock/leerlistaprecio/{codigo}', 'Stock\ListaprecioController@leeUnListaprecioPorCodigo')->name('leer_listaprecio');

/*
 * Tipos de numeracion
 */

Route::get('stock/tiponumeracion', 'Stock\TiponumeracionController@index')->name('tiponumeracion');
Route::get('stock/tiponumeracion/crear', 'Stock\TiponumeracionController@crear')->name('crear_tiponumeracion');
Route::post('stock/tiponumeracion', 'Stock\TiponumeracionController@guardar')->name('guardar_tiponumeracion');
Route::get('stock/tiponumeracion/{id}/editar', 'Stock\TiponumeracionController@editar')->name('editar_tiponumeracion');
Route::put('stock/tiponumeracion/{id}', 'Stock\TiponumeracionController@actualizar')->name('actualizar_tiponumeracion');
Route::delete('stock/tiponumeracion/{id}', 'Stock\TiponumeracionController@eliminar')->name('eliminar_tiponumeracion');

/*
 * Lineas
 */

Route::get('stock/linea', 'Stock\LineaController@index')->name('linea');
Route::get('stock/linea/crear', 'Stock\LineaController@crear')->name('crear_linea');
Route::post('stock/linea', 'Stock\LineaController@guardar')->name('guardar_linea');
Route::post('stock/linea/consultalinea', 'Stock\LineaController@consultaLinea')->name('consulta_linea');
Route::get('stock/leerlinea/{codigo}', 'Stock\LineaController@leeUnaLineaPorCodigo')->name('leer_linea');
Route::get('stock/linea/{id}/editar', 'Stock\LineaController@editar')->name('editar_linea')->middleware('modo.consulta');
Route::put('stock/linea/{id}', 'Stock\LineaController@actualizar')->name('actualizar_linea')->middleware('modo.consulta');
Route::delete('stock/linea/{id}', 'Stock\LineaController@eliminar')->name('eliminar_linea');

/*
 * Precios
 */

Route::get('stock/precio', 'Stock\PrecioController@index')->name('precio');
if ((string) config('app.empresa') === 'Calzados Ferli') {
    Route::get('stock/precio/datatable', 'Stock\PrecioController@datatableFerli')->name('precio.datatable');
}
Route::get('stock/listar_precio/{formato?}', 'Stock\PrecioController@listar')->name('listar_precio');
Route::get('stock/precio/lista-ferli', 'Stock\PrecioListaFerliController@index')->name('precio_lista_ferli');
Route::get('stock/listar-precio-lista-ferli/{formato}', 'Stock\PrecioListaFerliController@exportar')->name('listar_precio_lista_ferli');
Route::get('stock/precio/crear', 'Stock\PrecioController@crear')->name('crear_precio');
Route::post('stock/precio', 'Stock\PrecioController@guardar')->name('guardar_precio');
Route::get('stock/precio/{id}/editar', 'Stock\PrecioController@editar')->name('editar_precio');
Route::put('stock/precio/{id}', 'Stock\PrecioController@actualizar')->name('actualizar_precio');
Route::delete('stock/precio/{id}', 'Stock\PrecioController@eliminar')->name('eliminar_precio');
Route::get('stock/asignaprecio/{id}/{talle?}/{combinacion?}', 'Stock\PrecioController@asignaPrecio')->name('asigna_precio');
Route::get('stock/asignapreciocliente/{articulo_id}/{cliente_id}', 'Stock\PrecioController@asignaPrecioPorCliente')->name('asigna_precio_cliente');
Route::get('stock/precio/crearimportacionprecio', 'Stock\PrecioController@crearImportacion')->name('crear_importacion_precio');
Route::post('stock/importarprecio', 'Stock\PrecioController@importar')->name('importar_precio');
Route::post('stock/precio/importar-precio/preview', 'Stock\PrecioController@previewImportacion')->name('precio_import_preview');
Route::post('stock/precio/limpiafiltro', 'Stock\PrecioController@limpiafiltro')->name('precio.limpiafiltro');
Route::get('stock/precio/actualizar-por-categoria', 'Stock\PrecioController@actualizarPorCategoria')->name('precio_actualizar_categoria');
Route::post('stock/precio/actualizar-por-categoria/preview', 'Stock\PrecioController@previewActualizacionCategoria')->name('precio_actualizar_categoria_preview');
Route::post('stock/precio/actualizar-por-categoria', 'Stock\PrecioController@aplicarActualizacionCategoria')->name('precio_actualizar_categoria_aplicar');
Route::get('stock/precio/consulta-por-articulo', 'Stock\PrecioController@consultaPreciosArticulo')->name('consulta_precios_articulo');

// INTERFORMING: importador lista estándar PDF/DOCX — el controller aborta 404 fuera de ese entorno
Route::get('stock/precio/importar-lista-archivo', 'Stock\ListaPrecioArchivoImportController@crear')->name('precio_importar_lista_archivo');
Route::post('stock/precio/importar-lista-archivo/preview', 'Stock\ListaPrecioArchivoImportController@preview')->name('precio_importar_lista_archivo_preview');
Route::post('stock/precio/importar-lista-archivo', 'Stock\ListaPrecioArchivoImportController@importar')->name('precio_importar_lista_archivo_ejecutar');
// Alias legacy Bagnara → formato estándar
Route::get('stock/precio/importar-lista-bagnara', 'CompatRedirectController@importarListaBagnara');

/*
 * Tienda nube
 */

if ((string) config('app.empresa') === 'Calzados Ferli') {
    Route::get('stock/crearimportaciontiendanube', 'CompatRedirectController@crearImportacionTiendanube')->name('crear_importacion_tiendanube');
    Route::post('stock/importartiendanube', 'CompatRedirectController@importarTiendanube')->name('importar_tiendanube');
    Route::get('ventas/crearimportacionfacturastiendanube', 'Ventas\FacturanteControllerFerli@crearImportacion')->name('crear_importacion_facturas_tiendanube');
    Route::post('ventas/listarfacturastiendanube', 'Ventas\FacturanteControllerFerli@listarComprobanteFull')->name('listar_facturas_tiendanube');
    Route::post('ventas/generarfacturastiendanube', 'Ventas\FacturanteControllerFerli@generarFacturasTiendaNube')->name('generar_facturas_tiendanube');
    Route::post('ventas/recuperarstockfacturante', 'Ventas\FacturanteControllerFerli@recuperarStockLocal')->name('recuperar_stock_facturante');
    Route::post('ventas/verificarimportacionfacturante', 'Ventas\FacturanteControllerFerli@verificarImportacionFacturante')->name('verificar_importacion_facturante');

    /*
     * Facturación Local (mostrador multi-local) — aislado de gastronomía POS / mostrador Bierzo
     */
    Route::get('ventas/facturacion-local', 'Ventas\FacturacionLocal\FacturacionLocalProcesoController@index')->name('facturacion_local_pos');
    Route::get('ventas/facturacion-local/api/buscar-articulo', 'Ventas\FacturacionLocal\FacturacionLocalProcesoController@apiBuscarArticulo')->name('facturacion_local_api_buscar');
    Route::get('ventas/facturacion-local/api/variantes/{articuloId}', 'Ventas\FacturacionLocal\FacturacionLocalProcesoController@apiVariantesArticulo')->name('facturacion_local_api_variantes');
    Route::get('ventas/facturacion-local/api/precio', 'Ventas\FacturacionLocal\FacturacionLocalProcesoController@apiPrecio')->name('facturacion_local_api_precio');
    Route::post('ventas/facturacion-local/api/emitir', 'Ventas\FacturacionLocal\FacturacionLocalProcesoController@apiEmitir')->name('facturacion_local_api_emitir');
    Route::post('ventas/facturacion-local/api/preview-totales', 'Ventas\FacturacionLocal\FacturacionLocalProcesoController@apiPreviewTotales')->name('facturacion_local_api_preview');
    Route::get('ventas/facturacion-local/api/cliente', 'Ventas\FacturacionLocal\FacturacionLocalProcesoController@apiCliente')->name('facturacion_local_api_cliente');
    Route::get('ventas/facturacion-local/api/vales', 'Ventas\FacturacionLocal\FacturacionLocalProcesoController@apiVales')->name('facturacion_local_api_vales');
    Route::get('ventas/facturacion-local/api/contexto-pos', 'Ventas\FacturacionLocal\FacturacionLocalProcesoController@apiContextoPos')->name('facturacion_local_api_contexto_pos');
    Route::get('ventas/facturacion-local/api/consulta-stock-precios', 'Ventas\FacturacionLocal\FacturacionLocalProcesoController@apiConsultaStockPrecios')->name('facturacion_local_api_consulta_stock_precios');

    Route::get('ventas/facturacion-local/nota-credito-factura-vieja', 'Ventas\FacturacionLocal\FacturacionLocalNotaCreditoFacturaViejaController@index')->name('facturacion_local_nc_factura_vieja');
    Route::post('ventas/facturacion-local/nota-credito-factura-vieja', 'Ventas\FacturacionLocal\FacturacionLocalNotaCreditoFacturaViejaController@emitir')->name('facturacion_local_nc_factura_vieja_emitir');

    Route::get('ventas/facturacion-local/locales', 'Ventas\FacturacionLocal\LocalVentaController@index')->name('facturacion_local_locales');
    Route::get('ventas/facturacion-local/locales/lista/{formato?}/{busqueda?}', 'Ventas\FacturacionLocal\LocalVentaController@listar')->name('lista_local_venta');
    Route::get('ventas/facturacion-local/locales/crear', 'Ventas\FacturacionLocal\LocalVentaController@crear')->name('crear_local_venta');
    Route::post('ventas/facturacion-local/locales', 'Ventas\FacturacionLocal\LocalVentaController@guardar')->name('guardar_local_venta');
    Route::post('ventas/facturacion-local/locales/sync-depositos-anita', 'Ventas\FacturacionLocal\LocalVentaController@syncDepositosAnita')->name('sync_depositos_anita_local_venta');
    Route::post('ventas/facturacion-local/locales/{id}/sync-depositos-anita', 'Ventas\FacturacionLocal\LocalVentaController@syncDepositosAnita')->name('sync_depositos_anita_local_venta_id');
    Route::get('ventas/facturacion-local/locales/{id}/editar', 'Ventas\FacturacionLocal\LocalVentaController@editar')->name('editar_local_venta');
    Route::put('ventas/facturacion-local/locales/{id}', 'Ventas\FacturacionLocal\LocalVentaController@actualizar')->name('actualizar_local_venta');
    Route::delete('ventas/facturacion-local/locales/{id}', 'Ventas\FacturacionLocal\LocalVentaController@eliminar')->name('eliminar_local_venta');

    Route::get('ventas/facturacion-local/turnos', 'Ventas\FacturacionLocal\TurnoLocalController@index')->name('facturacion_local_turno');
    Route::get('ventas/facturacion-local/turnos/lista/{formato?}/{busqueda?}', 'Ventas\FacturacionLocal\TurnoLocalController@listar')->name('lista_turno_local');
    Route::get('ventas/facturacion-local/turnos/crear', 'Ventas\FacturacionLocal\TurnoLocalController@crear')->name('crear_turno_local');
    Route::post('ventas/facturacion-local/turnos', 'Ventas\FacturacionLocal\TurnoLocalController@guardar')->name('guardar_turno_local');
    Route::get('ventas/facturacion-local/turnos/{id}/editar', 'Ventas\FacturacionLocal\TurnoLocalController@editar')->name('editar_turno_local');
    Route::put('ventas/facturacion-local/turnos/{id}', 'Ventas\FacturacionLocal\TurnoLocalController@actualizar')->name('actualizar_turno_local');
    Route::delete('ventas/facturacion-local/turnos/{id}', 'Ventas\FacturacionLocal\TurnoLocalController@eliminar')->name('eliminar_turno_local');

    Route::get('ventas/facturacion-local/turno', 'CompatRedirectController@facturacionLocalTurnoIndex');
    Route::get('ventas/facturacion-local/turno/crear', 'CompatRedirectController@facturacionLocalTurnoCrear');
    Route::get('ventas/facturacion-local/turno/{id}/editar', 'CompatRedirectController@facturacionLocalTurnoEditar');

    Route::get('ventas/facturacion-local/cierres-turno', 'Ventas\FacturacionLocal\FacturacionLocalTurnoController@index')->name('facturacion_local_turnos');
    Route::get('ventas/facturacion-local/cierres-turno/{id}', 'Ventas\FacturacionLocal\FacturacionLocalTurnoController@ver')->name('facturacion_local_turno_ver');
    Route::get('ventas/facturacion-local/cierres-turno/{id}/facturas-medio', 'Ventas\FacturacionLocal\FacturacionLocalTurnoController@facturasMedio')->name('facturacion_local_turno_facturas_medio');
    Route::get('ventas/facturacion-local/cierres-turno/{id}/rex-medio', 'Ventas\FacturacionLocal\FacturacionLocalTurnoController@rexMedio')->name('facturacion_local_turno_rex_medio');
    Route::post('ventas/facturacion-local/turnos/abrir', 'Ventas\FacturacionLocal\FacturacionLocalTurnoController@abrir')->name('facturacion_local_turno_abrir');
    Route::post('ventas/facturacion-local/turnos/{id}/cerrar', 'Ventas\FacturacionLocal\FacturacionLocalTurnoController@cerrar')->name('facturacion_local_turno_cerrar');
    Route::get('ventas/facturacion-local/turnos/{id}/pdf', 'Ventas\FacturacionLocal\FacturacionLocalTurnoController@pdf')->name('facturacion_local_turno_pdf');

    Route::get('ventas/facturacion-local/reportes', 'Ventas\FacturacionLocal\FacturacionLocalReporteController@index')->name('facturacion_local_reportes');
    Route::get('ventas/facturacion-local/listar-reportes/{formato}', 'Ventas\FacturacionLocal\FacturacionLocalReporteController@exportar')->name('listar_facturacion_local');

    Route::get('ventas/facturacion-local/reporte-costos', 'Ventas\FacturacionLocal\FacturacionLocalCostosLocalReporteController@index')->name('facturacion_local_reporte_costos');
    Route::get('ventas/facturacion-local/listar-reporte-costos/{formato}', 'Ventas\FacturacionLocal\FacturacionLocalCostosLocalReporteController@exportar')->name('listar_facturacion_local_costos');

    Route::get('ventas/facturacion-local/parametros', 'Ventas\FacturacionLocal\FacturacionLocalParametroController@index')->name('facturacion_local_parametros');
    Route::put('ventas/facturacion-local/parametros', 'Ventas\FacturacionLocal\FacturacionLocalParametroController@actualizar')->name('actualizar_facturacion_local_parametros');

    Route::get('ventas/facturacion-local/shopping-caballito', 'Ventas\FacturacionLocal\FacturacionLocalShoppingEnvioController@index')->name('facturacion_local_shopping_caballito');
    Route::post('ventas/facturacion-local/shopping-caballito/enviar', 'Ventas\FacturacionLocal\FacturacionLocalShoppingEnvioController@enviar')->name('facturacion_local_shopping_enviar');
    Route::get('ventas/facturacion-local/shopping-caballito/{id}/archivo', 'Ventas\FacturacionLocal\FacturacionLocalShoppingEnvioController@descargar')->name('facturacion_local_shopping_descargar');

    Route::get('ventas/facturacion-local/marketplaces', 'Ventas\FacturacionLocal\MarketplaceController@index')->name('facturacion_local_marketplaces');
    Route::get('ventas/facturacion-local/marketplaces/lista/{formato?}', 'Ventas\FacturacionLocal\MarketplaceController@listar')->name('lista_marketplace');
    Route::post('ventas/facturacion-local/marketplaces/consulta', 'Ventas\FacturacionLocal\MarketplaceController@consulta')->name('consulta_marketplace');
    Route::get('ventas/facturacion-local/marketplaces/resolver', 'Ventas\FacturacionLocal\MarketplaceController@resolver')->name('resolver_marketplace');
    Route::get('ventas/facturacion-local/marketplaces/crear', 'Ventas\FacturacionLocal\MarketplaceController@crear')->name('crear_marketplace');
    Route::post('ventas/facturacion-local/marketplaces', 'Ventas\FacturacionLocal\MarketplaceController@guardar')->name('guardar_marketplace');
    Route::get('ventas/facturacion-local/marketplaces/{id}/editar', 'Ventas\FacturacionLocal\MarketplaceController@editar')->name('editar_marketplace')->middleware('modo.consulta');
    Route::put('ventas/facturacion-local/marketplaces/{id}', 'Ventas\FacturacionLocal\MarketplaceController@actualizar')->name('actualizar_marketplace')->middleware('modo.consulta');
    Route::delete('ventas/facturacion-local/marketplaces/{id}', 'Ventas\FacturacionLocal\MarketplaceController@eliminar')->name('eliminar_marketplace');

    Route::get('ventas/facturacion-local/historial-devoluciones', 'Ventas\FacturacionLocal\HistorialDevolucionController@index')->name('facturacion_local_historial_devoluciones');
    Route::get('ventas/facturacion-local/listar-historial-devoluciones/{formato}', 'Ventas\FacturacionLocal\HistorialDevolucionController@exportar')->name('listar_historial_devolucion');

    // Facturas Local (admin post-emisión)
    Route::get('ventas/facturacion-local/facturas', 'Ventas\FacturacionLocal\FacturacionLocalFacturasController@index')->name('facturacion_local_facturas')->middleware('modo.consulta');
    Route::get('ventas/facturacion-local/listar-facturas/{formato}', 'Ventas\FacturacionLocal\FacturacionLocalFacturasController@exportar')->name('listar_facturacion_local_facturas');
    Route::get('ventas/facturacion-local/facturas/{ventaId}/ver', 'Ventas\FacturacionLocal\FacturacionLocalFacturasController@ver')->name('facturacion_local_facturas_ver')->middleware('modo.consulta');
    Route::post('ventas/facturacion-local/facturas/{ventaId}/generar-nota-credito', 'Ventas\FacturacionLocal\FacturacionLocalFacturasController@generarNotaCredito')->name('facturacion_local_facturas_generar_nota_credito');
    Route::post('ventas/facturacion-local/facturas/{ventaId}/reimprimir', 'Ventas\FacturacionLocal\FacturacionLocalFacturasController@reimprimir')->name('facturacion_local_facturas_reimprimir');
    Route::get('ventas/facturacion-local/facturas/{ventaId}/medios-pago', 'Ventas\FacturacionLocal\FacturacionLocalFacturasController@apiMediosPagoCambio')->name('facturacion_local_facturas_medios_pago');
    Route::get('ventas/facturacion-local/facturas/{ventaId}/cuentacaja-por-codigo/{codigo}', 'Ventas\FacturacionLocal\FacturacionLocalFacturasController@apiCuentacajaPorCodigo')->name('facturacion_local_facturas_cuentacaja_por_codigo');
    Route::put('ventas/facturacion-local/facturas/{ventaId}/medios-pago', 'Ventas\FacturacionLocal\FacturacionLocalFacturasController@actualizarMediosPago')->name('facturacion_local_facturas_actualizar_medios_pago');

    // Cambios / devoluciones marketplace (legajo RMA Ferli — no gastronomía AGG)
    Route::get('ventas/facturacion-local/cambios-devolucion', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@index')->name('facturacion_local_cambios_devolucion')->middleware('modo.consulta');
    Route::get('ventas/facturacion-local/listar-cambios-devolucion/{formato}', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@listar')->name('lista_cambio_devolucion_marketplace');
    Route::get('ventas/facturacion-local/cambios-devolucion/crear', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@crear')->name('crear_cambio_devolucion_marketplace');
    Route::get('ventas/facturacion-local/cambios-devolucion/api/buscar-venta', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@apiBuscarVenta')->name('api_buscar_venta_cambio_devolucion_marketplace');
    Route::get('ventas/facturacion-local/cambios-devolucion/api/variantes/{articuloId}', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@apiVariantesArticulo')->name('api_variantes_cambio_devolucion_marketplace');
    Route::get('ventas/facturacion-local/cambios-devolucion/api/precio', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@apiPrecio')->name('api_precio_cambio_devolucion_marketplace');
    Route::get('ventas/facturacion-local/cambios-devolucion/api/articulos-factura/{ventaId}', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@apiArticulosFactura')->name('api_articulos_factura_cambio_devolucion_marketplace');
    Route::post('ventas/facturacion-local/cambios-devolucion', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@guardar')->name('guardar_cambio_devolucion_marketplace');
    Route::get('ventas/facturacion-local/cambios-devolucion/{id}/editar', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@editar')->name('editar_cambio_devolucion_marketplace')->middleware('modo.consulta');
    Route::put('ventas/facturacion-local/cambios-devolucion/{id}', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@actualizar')->name('actualizar_cambio_devolucion_marketplace');
    Route::post('ventas/facturacion-local/cambios-devolucion/{id}/confirmar', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@confirmar')->name('confirmar_cambio_devolucion_marketplace');
    Route::post('ventas/facturacion-local/cambios-devolucion/{id}/emitir-fac', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@emitirFac')->name('emitir_fac_cambio_devolucion_marketplace');
    Route::post('ventas/facturacion-local/cambios-devolucion/{id}/emitir-nc-reemplazo', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@emitirNcReemplazo')->name('emitir_nc_reemplazo_cambio_devolucion_marketplace');
    Route::post('ventas/facturacion-local/cambios-devolucion/{id}/agregar-devoluciones', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@agregarDevoluciones')->name('agregar_devoluciones_cambio_devolucion_marketplace');
    Route::match(['put', 'post'], 'ventas/facturacion-local/cambios-devolucion/{id}/reemplazos', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@actualizarReemplazos')->name('actualizar_reemplazos_cambio_devolucion_marketplace');
    Route::post('ventas/facturacion-local/cambios-devolucion/{id}/continuar-solo-devolucion', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@continuarSoloDevolucion')->name('continuar_solo_devolucion_cambio_devolucion_marketplace');
    Route::post('ventas/facturacion-local/cambios-devolucion/{id}/registrar-recepcion', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@registrarRecepcion')->name('registrar_recepcion_cambio_devolucion_marketplace');
    Route::post('ventas/facturacion-local/cambios-devolucion/{id}/emitir-nc', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@emitirNc')->name('emitir_nc_cambio_devolucion_marketplace');
    Route::post('ventas/facturacion-local/cambios-devolucion/{id}/registrar-compensacion', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@registrarCompensacion')->name('registrar_compensacion_cambio_devolucion_marketplace');
    Route::post('ventas/facturacion-local/cambios-devolucion/{id}/cerrar-con-opp', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@cerrarConOpp')->name('cerrar_con_opp_cambio_devolucion_marketplace');
    Route::get('ventas/facturacion-local/cambios-devolucion/{id}/imprimir-opp', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@imprimirOpp')->name('imprimir_opp_cambio_devolucion_marketplace');
    Route::post('ventas/facturacion-local/cambios-devolucion/{id}/anular', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@anular')->name('anular_cambio_devolucion_marketplace');
    Route::get('ventas/facturacion-local/cambios-devolucion/{id}/archivo/{archivoId}', 'Ventas\FacturacionLocal\CambioDevolucionMarketplaceController@descargarArchivo')->name('descargar_archivo_cambio_devolucion_marketplace');

    // Remitos internos (salida stock local)
    Route::get('ventas/facturacion-local/remitos-internos', 'Ventas\FacturacionLocal\RemitoInternoController@index')->name('facturacion_local_remitos_internos')->middleware('modo.consulta');
    Route::get('ventas/facturacion-local/listar-remitos-internos/{formato}', 'Ventas\FacturacionLocal\RemitoInternoController@listar')->name('lista_remito_interno');
    Route::get('ventas/facturacion-local/remitos-internos/crear', 'Ventas\FacturacionLocal\RemitoInternoController@crear')->name('crear_remito_interno');
    Route::get('ventas/facturacion-local/remitos-internos/api/buscar-articulo', 'Ventas\FacturacionLocal\RemitoInternoController@apiBuscarArticulo')->name('api_buscar_articulo_remito_interno');
    Route::get('ventas/facturacion-local/remitos-internos/api/precio', 'Ventas\FacturacionLocal\RemitoInternoController@apiPrecio')->name('api_precio_remito_interno');
    Route::get('ventas/facturacion-local/remitos-internos/api/variantes/{articuloId}', 'Ventas\FacturacionLocal\RemitoInternoController@apiVariantesArticulo')->name('api_variantes_remito_interno');
    Route::post('ventas/facturacion-local/remitos-internos', 'Ventas\FacturacionLocal\RemitoInternoController@guardar')->name('guardar_remito_interno');
    Route::get('ventas/facturacion-local/remitos-internos/{id}/editar', 'Ventas\FacturacionLocal\RemitoInternoController@editar')->name('editar_remito_interno')->middleware('modo.consulta');
    Route::put('ventas/facturacion-local/remitos-internos/{id}', 'Ventas\FacturacionLocal\RemitoInternoController@actualizar')->name('actualizar_remito_interno');
    Route::post('ventas/facturacion-local/remitos-internos/{id}/confirmar', 'Ventas\FacturacionLocal\RemitoInternoController@confirmar')->name('confirmar_remito_interno');
    Route::post('ventas/facturacion-local/remitos-internos/{id}/anular', 'Ventas\FacturacionLocal\RemitoInternoController@anular')->name('anular_remito_interno');
    Route::get('ventas/facturacion-local/remitos-internos/{id}/pdf', 'Ventas\FacturacionLocal\RemitoInternoController@pdf')->name('pdf_remito_interno');
    Route::get('ventas/facturacion-local/remitos-internos/{id}/medios-pago', 'Ventas\FacturacionLocal\RemitoInternoController@apiMediosPagoCambio')->name('remito_interno_medios_pago');
    Route::get('ventas/facturacion-local/remitos-internos/{id}/cuentacaja-por-codigo/{codigo}', 'Ventas\FacturacionLocal\RemitoInternoController@apiCuentacajaPorCodigo')->name('remito_interno_cuentacaja_por_codigo');
    Route::put('ventas/facturacion-local/remitos-internos/{id}/medios-pago', 'Ventas\FacturacionLocal\RemitoInternoController@actualizarMediosPago')->name('remito_interno_actualizar_medios_pago');

    // Remitos internos estilo POS (opción nueva / prueba — no reemplaza la actual)
    Route::get('ventas/facturacion-local/remitos-internos-nuevo', 'Ventas\FacturacionLocal\RemitoInternoPosController@index')->name('facturacion_local_remito_interno_pos');
    Route::get('ventas/facturacion-local/remitos-internos-nuevo/api/buscar-articulo', 'Ventas\FacturacionLocal\RemitoInternoPosController@apiBuscarArticulo')->name('api_buscar_articulo_remito_interno_pos');
    Route::get('ventas/facturacion-local/remitos-internos-nuevo/api/variantes/{articuloId}', 'Ventas\FacturacionLocal\RemitoInternoPosController@apiVariantesArticulo')->name('api_variantes_remito_interno_pos');
    Route::get('ventas/facturacion-local/remitos-internos-nuevo/api/precio', 'Ventas\FacturacionLocal\RemitoInternoPosController@apiPrecio')->name('api_precio_remito_interno_pos');
    Route::get('ventas/facturacion-local/remitos-internos-nuevo/api/contexto', 'Ventas\FacturacionLocal\RemitoInternoPosController@apiContexto')->name('api_contexto_remito_interno_pos');
    Route::post('ventas/facturacion-local/remitos-internos-nuevo/api/emitir', 'Ventas\FacturacionLocal\RemitoInternoPosController@apiEmitir')->name('api_emitir_remito_interno_pos');

    // Consultas c-stocklocal / c-articulo
    Route::get('ventas/facturacion-local/stock', 'Ventas\FacturacionLocal\FacturacionLocalStockController@stockIndex')->name('facturacion_local_stock');
    Route::get('ventas/facturacion-local/stock/api', 'Ventas\FacturacionLocal\FacturacionLocalStockController@apiStock')->name('facturacion_local_api_stock');
    Route::get('ventas/facturacion-local/consulta-precios', 'Ventas\FacturacionLocal\FacturacionLocalStockController@preciosIndex')->name('facturacion_local_consulta_precios');
    Route::get('ventas/facturacion-local/consulta-precios/api', 'Ventas\FacturacionLocal\FacturacionLocalStockController@apiPrecios')->name('facturacion_local_api_precios');
    Route::get('ventas/facturacion-local/consulta/api/buscar-articulo', 'Ventas\FacturacionLocal\FacturacionLocalStockController@apiBuscarArticulo')->name('facturacion_local_api_stock_buscar');

    // Informe l-stocklocal.c
    Route::get('ventas/facturacion-local/informe-stock', 'Ventas\FacturacionLocal\StockLocalInformeController@index')->name('facturacion_local_informe_stock');
    Route::get('ventas/facturacion-local/listar-informe-stock-local/{formato}', 'Ventas\FacturacionLocal\StockLocalInformeController@exportar')->name('listar_informe_stock_local');

    /*
     * Facturación pedidos Tiendanube (reemplazo gradual de Facturante)
     */
    Route::get('ventas/tiendanube-pedidos', 'Ventas\Tiendanube\TiendanubePedidoController@index')->name('tiendanube_pedidos');
    Route::post('ventas/tiendanube-pedidos/sincronizar', 'Ventas\Tiendanube\TiendanubePedidoController@sincronizar')->name('tiendanube_pedidos_sincronizar');
    Route::post('ventas/tiendanube-pedidos/facturar-masivo', 'Ventas\Tiendanube\TiendanubePedidoController@facturarMasivo')->name('tiendanube_pedidos_facturar_masivo');
    Route::get('ventas/tiendanube-pedidos/factura-pdf/{ventaId}', 'Ventas\Tiendanube\TiendanubePedidoController@facturaPdf')->name('tiendanube_factura_pdf');
    Route::get('ventas/tiendanube-pedidos/{id}', 'Ventas\Tiendanube\TiendanubePedidoController@show')->name('tiendanube_pedido_show');
    Route::post('ventas/tiendanube-pedidos/{id}/refrescar', 'Ventas\Tiendanube\TiendanubePedidoController@refrescar')->name('tiendanube_pedido_refrescar');
    Route::post('ventas/tiendanube-pedidos/{id}/facturar', 'Ventas\Tiendanube\TiendanubePedidoController@facturar')->name('tiendanube_pedido_facturar');

    Route::get('ventas/configuracion-tiendanube', 'Ventas\Tiendanube\TiendanubeConfiguracionController@editar')->name('editar_configuracion_tiendanube');
    Route::put('ventas/configuracion-tiendanube', 'Ventas\Tiendanube\TiendanubeConfiguracionController@actualizar')->name('actualizar_configuracion_tiendanube');

    Route::get('ventas/tiendanube-stock', 'Ventas\Tiendanube\TiendanubeStockSubidaController@index')->name('tiendanube_stock_subidas');
    Route::post('ventas/tiendanube-stock/subir', 'Ventas\Tiendanube\TiendanubeStockSubidaController@subir')->name('subir_tiendanube_stock');
    Route::post('ventas/tiendanube-stock/subir-precios', 'Ventas\Tiendanube\TiendanubeStockSubidaController@subirPrecios')->name('subir_tiendanube_precios');
    Route::post('ventas/tiendanube-stock/feriados', 'Ventas\Tiendanube\TiendanubeStockSubidaController@guardarFeriados')->name('guardar_feriados_tiendanube_stock');
    Route::post('ventas/tiendanube-stock/previsualizar', 'Ventas\Tiendanube\TiendanubeStockSubidaController@previsualizar')->name('previsualizar_tiendanube_stock');
    Route::get('ventas/tiendanube-stock/{id}/listar/{formato}', 'Ventas\Tiendanube\TiendanubeStockSubidaController@exportar')
        ->name('listar_tiendanube_stock_subida')
        ->where(['id' => '[0-9]+', 'formato' => 'PDF|EXCEL|CSV']);
    Route::get('ventas/tiendanube-stock/{id}', 'Ventas\Tiendanube\TiendanubeStockSubidaController@ver')->name('ver_tiendanube_stock_subida')->where('id', '[0-9]+');
    Route::delete('ventas/tiendanube-stock/{id}', 'Ventas\Tiendanube\TiendanubeStockSubidaController@eliminar')->name('eliminar_tiendanube_stock_subida')->where('id', '[0-9]+');

    /*
     * Facturación pedidos Mercado Libre
     */
    Route::get('ventas/mercadolibre-pedidos', 'Ventas\Mercadolibre\MercadolibrePedidoController@index')->name('mercadolibre_pedidos');
    Route::post('ventas/mercadolibre-pedidos/sincronizar', 'Ventas\Mercadolibre\MercadolibrePedidoController@sincronizar')->name('mercadolibre_pedidos_sincronizar');
    Route::post('ventas/mercadolibre-pedidos/facturar-masivo', 'Ventas\Mercadolibre\MercadolibrePedidoController@facturarMasivo')->name('mercadolibre_pedidos_facturar_masivo');
    Route::get('ventas/mercadolibre-pedidos/{id}', 'Ventas\Mercadolibre\MercadolibrePedidoController@show')->name('mercadolibre_pedido_show')->where('id', '[0-9]+');
    Route::post('ventas/mercadolibre-pedidos/{id}/refrescar', 'Ventas\Mercadolibre\MercadolibrePedidoController@refrescar')->name('mercadolibre_pedido_refrescar')->where('id', '[0-9]+');
    Route::post('ventas/mercadolibre-pedidos/{id}/facturar', 'Ventas\Mercadolibre\MercadolibrePedidoController@facturar')->name('mercadolibre_pedido_facturar')->where('id', '[0-9]+');

    Route::get('ventas/configuracion-mercadolibre', 'Ventas\Mercadolibre\MercadolibreConfiguracionController@editar')->name('editar_configuracion_mercadolibre');
    Route::get('ventas/mercadolibre-oauth/autorizar', 'Ventas\Mercadolibre\MercadolibreOauthController@autorizar')->name('mercadolibre_oauth_autorizar');
    Route::get('ventas/mercadolibre-oauth/callback', 'Ventas\Mercadolibre\MercadolibreOauthController@callback')->name('mercadolibre_oauth_callback');
} else {
    Route::get('stock/crearimportaciontiendanube', 'Stock\TiendaNubeController@crearImportacion')->name('crear_importacion_tiendanube');
    Route::post('stock/importartiendanube', 'Stock\TiendaNubeController@importar')->name('importar_tiendanube');
    Route::get('ventas/crearimportacionfacturastiendanube', 'Ventas\FacturanteController@crearImportacion')->name('crear_importacion_facturas_tiendanube');
    Route::post('ventas/listarfacturastiendanube', 'Ventas\FacturanteController@listarComprobanteFull')->name('listar_facturas_tiendanube');
    Route::post('ventas/generarfacturastiendanube', 'Ventas\FacturanteController@generarFacturasTiendaNube')->name('generar_facturas_tiendanube');
}

/*
 * Motivos de devolución (NC mostrador / catálogo estándar — no exclusivo Ferli)
 */
Route::middleware('auth')->group(function () {
    Route::get('ventas/facturacion-local/motivos-devolucion', 'Ventas\FacturacionLocal\MotivoDevolucionController@index')->name('facturacion_local_motivos_devolucion');
    Route::get('ventas/facturacion-local/motivos-devolucion/lista/{formato?}', 'Ventas\FacturacionLocal\MotivoDevolucionController@listar')->name('lista_motivo_devolucion');
    Route::get('ventas/facturacion-local/motivos-devolucion/crear', 'Ventas\FacturacionLocal\MotivoDevolucionController@crear')->name('crear_motivo_devolucion');
    Route::post('ventas/facturacion-local/motivos-devolucion', 'Ventas\FacturacionLocal\MotivoDevolucionController@guardar')->name('guardar_motivo_devolucion');
    Route::get('ventas/facturacion-local/motivos-devolucion/{id}/editar', 'Ventas\FacturacionLocal\MotivoDevolucionController@editar')->name('editar_motivo_devolucion');
    Route::put('ventas/facturacion-local/motivos-devolucion/{id}', 'Ventas\FacturacionLocal\MotivoDevolucionController@actualizar')->name('actualizar_motivo_devolucion');
    Route::delete('ventas/facturacion-local/motivos-devolucion/{id}', 'Ventas\FacturacionLocal\MotivoDevolucionController@eliminar')->name('eliminar_motivo_devolucion');
});

/*
 * Unidades de medida
 */

Route::get('stock/unidadmedida', 'Stock\UnidadmedidaController@index')->name('unidadmedida');
Route::get('stock/unidadmedida/crear', 'Stock\UnidadmedidaController@crear')->name('crear_unidadmedida');
Route::post('stock/unidadmedida', 'Stock\UnidadmedidaController@guardar')->name('guardar_unidadmedida');
Route::get('stock/unidadmedida/{id}/editar', 'Stock\UnidadmedidaController@editar')->name('editar_unidadmedida');
Route::put('stock/unidadmedida/{id}', 'Stock\UnidadmedidaController@actualizar')->name('actualizar_unidadmedida');
Route::delete('stock/unidadmedida/{id}', 'Stock\UnidadmedidaController@eliminar')->name('eliminar_unidadmedida');

/*
 * Uso de articulos
 */

Route::get('stock/usoarticulo', 'Stock\UsoarticuloController@index')->name('usoarticulo');
Route::get('stock/usoarticulo/crear', 'Stock\UsoarticuloController@crear')->name('crear_usoarticulo');
Route::post('stock/usoarticulo', 'Stock\UsoarticuloController@guardar')->name('guardar_usoarticulo');
Route::get('stock/usoarticulo/{id}/editar', 'Stock\UsoarticuloController@editar')->name('editar_usoarticulo')->middleware('modo.consulta');
Route::put('stock/usoarticulo/{id}', 'Stock\UsoarticuloController@actualizar')->name('actualizar_usoarticulo')->middleware('modo.consulta');
Route::delete('stock/usoarticulo/{id}', 'Stock\UsoarticuloController@eliminar')->name('eliminar_usoarticulo');
Route::post('stock/usoarticulo/consultausoarticulo', 'Stock\UsoarticuloController@consultaUsoarticulo')->name('consulta_usoarticulo');
Route::get('stock/leerusoarticulo/{codigo}', 'Stock\UsoarticuloController@leeUnUsoarticuloPorCodigo')->name('leer_usoarticulo');

/*
 * Punteras
 */

Route::get('stock/puntera', 'Stock\PunteraController@index')->name('puntera');
Route::get('stock/puntera/crear', 'Stock\PunteraController@crear')->name('crear_puntera');
Route::post('stock/puntera', 'Stock\PunteraController@guardar')->name('guardar_puntera');
Route::get('stock/puntera/{id}/editar', 'Stock\PunteraController@editar')->name('editar_puntera');
Route::put('stock/puntera/{id}', 'Stock\PunteraController@actualizar')->name('actualizar_puntera');
Route::delete('stock/puntera/{id}', 'Stock\PunteraController@eliminar')->name('eliminar_puntera');

/*
 * Contrafuertes
 */

Route::get('stock/contrafuerte', 'Stock\ContrafuerteController@index')->name('contrafuerte');
Route::get('stock/contrafuerte/crear', 'Stock\ContrafuerteController@crear')->name('crear_contrafuerte');
Route::post('stock/contrafuerte', 'Stock\ContrafuerteController@guardar')->name('guardar_contrafuerte');
Route::get('stock/contrafuerte/{id}/editar', 'Stock\ContrafuerteController@editar')->name('editar_contrafuerte');
Route::put('stock/contrafuerte/{id}', 'Stock\ContrafuerteController@actualizar')->name('actualizar_contrafuerte');
Route::delete('stock/contrafuerte/{id}', 'Stock\ContrafuerteController@eliminar')->name('eliminar_contrafuerte');

/*
 * Plantillas a la vista
 */

Route::get('stock/plvista', 'Stock\PlvistaController@index')->name('plvista');
Route::get('stock/plvista/crear', 'Stock\PlvistaController@crear')->name('crear_plvista');
Route::post('stock/plvista', 'Stock\PlvistaController@guardar')->name('guardar_plvista');
Route::get('stock/plvista/{id}/editar', 'Stock\PlvistaController@editar')->name('editar_plvista');
Route::put('stock/plvista/{id}', 'Stock\PlvistaController@actualizar')->name('actualizar_plvista');
Route::delete('stock/plvista/{id}', 'Stock\PlvistaController@eliminar')->name('eliminar_plvista');

/*
 * Caja
 */

Route::get('stock/caja', 'Stock\CajaController@index')->name('caja');
Route::get('stock/caja/crear', 'Stock\CajaController@crear')->name('crear_caja');
Route::post('stock/caja', 'Stock\CajaController@guardar')->name('guardar_caja');
Route::get('stock/caja/{id}/editar', 'Stock\CajaController@editar')->name('editar_caja');
Route::put('stock/caja/{id}', 'Stock\CajaController@actualizar')->name('actualizar_caja');
Route::delete('stock/caja/{id}', 'Stock\CajaController@eliminar')->name('eliminar_caja');

/*
 * Lotes de stock
 */

Route::get('stock/lote', 'Stock\LoteController@index')->name('lote');
Route::get('stock/lote/crear', 'Stock\LoteController@crear')->name('crear_lote');
Route::post('stock/lote', 'Stock\LoteController@guardar')->name('guardar_lote');
Route::get('stock/lote/{id}/editar', 'Stock\LoteController@editar')->name('editar_lote');
Route::put('stock/lote/{id}', 'Stock\LoteController@actualizar')->name('actualizar_lote');
Route::delete('stock/lote/{id}', 'Stock\LoteController@eliminar')->name('eliminar_lote');

// Reportes de stock

// Catalogo de productos
Route::get('stock/catalogo', 'Stock\CombinacionController@catalogo')->name('catalogo');
Route::post('stock/crearCatalogo', 'Stock\CombinacionController@crearCatalogo')->name('crear_catalogo');

// Combinaciones
Route::get('stock/repcombinacion', 'Stock\RepCombinacionController@index')->name('rep_combinacion');
Route::post('stock/crearrepcombinacion', 'Stock\RepCombinacionController@crearReporteCombinacion')->name('crear_repcombinacion');

// Stock OT
Route::get('stock/repstockot', 'Stock\RepStockOtController@index')->name('rep_stockot');
Route::get('stock/repstockot/listar/{formato}', 'Stock\RepStockOtController@exportar')->name('listar_repstockot');
Route::post('stock/crearrepstockot', 'Stock\RepStockOtController@crearReporteStockOt')->name('crear_repstockot');

// Stock Listas de Precio
Route::get('stock/replistaprecio', 'Stock\RepListaPrecioController@index')->name('rep_listaprecio');
Route::post('stock/crearreplistaprecio', 'Stock\RepListaPrecioController@crearReporteListaPrecio')->name('crear_replistaprecio');

/*
 * Impuestos
 */

Route::get('configuracion/regimen-percepcion', 'Configuracion\RegimenPercepcionController@index')->name('regimen_percepcion');
Route::get('configuracion/lista-regimen-percepcion/{formato?}/{busqueda?}', 'Configuracion\RegimenPercepcionController@listar')->name('lista_regimen_percepcion');
Route::get('configuracion/regimen-percepcion/crear', 'Configuracion\RegimenPercepcionController@crear')->name('crear_regimen_percepcion');
Route::post('configuracion/regimen-percepcion', 'Configuracion\RegimenPercepcionController@guardar')->name('guardar_regimen_percepcion');
Route::get('configuracion/regimen-percepcion/{id}/editar', 'Configuracion\RegimenPercepcionController@editar')->name('editar_regimen_percepcion');
Route::put('configuracion/regimen-percepcion/{id}', 'Configuracion\RegimenPercepcionController@actualizar')->name('actualizar_regimen_percepcion');
Route::delete('configuracion/regimen-percepcion/{id}', 'Configuracion\RegimenPercepcionController@eliminar')->name('eliminar_regimen_percepcion');

Route::get('configuracion/impuesto', 'Configuracion\ImpuestoController@index')->name('impuesto');
Route::get('configuracion/impuesto/crear', 'Configuracion\ImpuestoController@crear')->name('crear_impuesto');
Route::post('configuracion/impuesto', 'Configuracion\ImpuestoController@guardar')->name('guardar_impuesto');
Route::get('configuracion/impuesto/{id}/editar', 'Configuracion\ImpuestoController@editar')->name('editar_impuesto');
Route::put('configuracion/impuesto/{id}', 'Configuracion\ImpuestoController@actualizar')->name('actualizar_impuesto');
Route::delete('configuracion/impuesto/{id}', 'Configuracion\ImpuestoController@eliminar')->name('eliminar_impuesto');

Route::get('contable/libro-iva-digital', 'Contable\LibroIvaDigitalController@index')->name('libro_iva_digital');
Route::get('contable/libro-iva-digital/exportar', 'Contable\LibroIvaDigitalController@exportar')->name('exportar_libro_iva_digital');
Route::get('contable/libro-iva-digital/exportar-iva-simple', 'Contable\LibroIvaDigitalController@exportarIvaSimple')->name('exportar_iva_simple_libro_iva_digital');
Route::post('contable/libro-iva-digital/borrador/corregir', 'Contable\LibroIvaDigitalBorradorController@corregir')->name('libro_iva_borrador_corregir');
Route::post('contable/libro-iva-digital/borrador/aprobar-alerta', 'Contable\LibroIvaDigitalBorradorController@aprobarAlerta')->name('libro_iva_borrador_aprobar_alerta');
Route::post('contable/libro-iva-digital/borrador/confirmar', 'Contable\LibroIvaDigitalBorradorController@confirmar')->name('libro_iva_borrador_confirmar');
Route::post('contable/libro-iva-digital/borrador/reabrir', 'Contable\LibroIvaDigitalBorradorController@reabrir')->name('libro_iva_borrador_reabrir');
Route::post('contable/libro-iva-digital/borrador/presentado', 'Contable\LibroIvaDigitalBorradorController@marcarPresentado')->name('libro_iva_borrador_presentado');
Route::post('contable/libro-iva-digital/borrador/vincular', 'Contable\LibroIvaDigitalBorradorController@vincular')->name('libro_iva_borrador_vincular');
Route::get('contable/libro-iva-digital/borrador/zip', 'Contable\LibroIvaDigitalBorradorController@descargarZip')->name('libro_iva_borrador_zip');
Route::get('contable/libro-iva-digital/borrador/archivo', 'Contable\LibroIvaDigitalBorradorController@descargarArchivo')->name('libro_iva_borrador_archivo');
Route::get('contable/sircip-ddjj', 'Contable\SircipDdjjController@index')->name('sircip_ddjj');
Route::get('contable/sircip-ddjj/exportar', 'Contable\SircipDdjjController@exportar')->name('exportar_sircip_ddjj');

/*
 * Empresas
 */

Route::get('configuracion/empresa', 'Configuracion\EmpresaController@index')->name('empresa');
Route::get('configuracion/empresa/crear', 'Configuracion\EmpresaController@crear')->name('crear_empresa');
Route::post('configuracion/empresa', 'Configuracion\EmpresaController@guardar')->name('guardar_empresa');
Route::get('configuracion/empresa/{id}/editar', 'Configuracion\EmpresaController@editar')->name('editar_empresa');
Route::put('configuracion/empresa/{id}', 'Configuracion\EmpresaController@actualizar')->name('actualizar_empresa');
Route::delete('configuracion/empresa/{id}', 'Configuracion\EmpresaController@eliminar')->name('eliminar_empresa');

Route::get('configuracion/general', 'Configuracion\ConfiguracionGeneralController@index')->name('configuracion_general');
Route::put('configuracion/general', 'Configuracion\ConfiguracionGeneralController@actualizar')->name('actualizar_configuracion_general');
Route::put('configuracion/general/agentes-iibb', 'Configuracion\ConfiguracionGeneralController@actualizarAgentesIibb')->name('actualizar_agentes_iibb');

/*
 * Avisos configurables por módulo
 */
Route::get('configuracion/modulo-aviso', 'Configuracion\ModuloAvisoController@index')->name('consultar_modulo_aviso');
Route::get('configuracion/modulo-aviso/historial', 'Configuracion\ModuloAvisoController@historial')
    ->name('historial_modulo_aviso_programado');
Route::get('configuracion/modulo-aviso/{id}/editar', 'Configuracion\ModuloAvisoController@editar')->name('editar_modulo_aviso');
Route::put('configuracion/modulo-aviso/{id}', 'Configuracion\ModuloAvisoController@actualizar')->name('actualizar_modulo_aviso');
Route::post('configuracion/modulo-aviso/{id}/ejecutar-ahora', 'Configuracion\ModuloAvisoController@ejecutarAhora')
    ->name('ejecutar_ahora_modulo_aviso');
Route::get('configuracion/modulo-aviso/{id}/impacto', 'Configuracion\ModuloAvisoController@impacto')
    ->name('impacto_modulo_aviso_programado');
Route::get('configuracion/modulo-aviso/{id}/impacto-json', 'Configuracion\ModuloAvisoController@impactoJson')
    ->name('impacto_json_modulo_aviso_programado');
Route::get('configuracion/modulo-aviso/{id}/dry-run', 'Configuracion\ModuloAvisoController@dryRunSchedule')
    ->name('dry_run_modulo_aviso_programado');
Route::post('configuracion/modulo-aviso/hermano/{id}/toggle', 'Configuracion\ModuloAvisoController@toggleHermano')
    ->name('toggle_hermano_modulo_aviso')
    ->whereNumber('id');
Route::post('configuracion/modulo-aviso/hermano/{id}/frecuencia', 'Configuracion\ModuloAvisoController@frecuenciaHermano')
    ->name('frecuencia_hermano_modulo_aviso')
    ->whereNumber('id');
Route::post('configuracion/modulo-aviso/suscripcion/{familia}/{id}/toggle', 'Configuracion\ModuloAvisoController@toggleSuscripcionHermana')
    ->name('toggle_suscripcion_hermana_modulo_aviso')
    ->whereNumber('id');
Route::get('configuracion/modulo-aviso/suscripcion/opciones-alta', 'Configuracion\ModuloAvisoController@opcionesAltaSuscripcionHermana')
    ->name('opciones_alta_suscripcion_hermana_modulo_aviso');
Route::post('configuracion/modulo-aviso/suscripcion', 'Configuracion\ModuloAvisoController@crearSuscripcionHermana')
    ->name('crear_suscripcion_hermana_modulo_aviso');
Route::get('configuracion/modulo-aviso/suscripcion/{familia}/{id}', 'Configuracion\ModuloAvisoController@detalleSuscripcionHermana')
    ->name('detalle_suscripcion_hermana_modulo_aviso')
    ->whereNumber('id');
Route::post('configuracion/modulo-aviso/suscripcion/{familia}/{id}', 'Configuracion\ModuloAvisoController@actualizarSuscripcionHermana')
    ->name('actualizar_suscripcion_hermana_modulo_aviso')
    ->whereNumber('id');

Route::get('configuracion/empresa-whatsapp', 'Configuracion\EmpresaWhatsappController@index')->name('consultar_empresa_whatsapp');
Route::get('configuracion/empresa-whatsapp/{empresaId}/editar', 'Configuracion\EmpresaWhatsappController@editar')->name('editar_empresa_whatsapp');
Route::put('configuracion/empresa-whatsapp/{empresaId}', 'Configuracion\EmpresaWhatsappController@actualizar')->name('actualizar_empresa_whatsapp');
Route::post('configuracion/empresa-whatsapp/{empresaId}/prueba', 'Configuracion\EmpresaWhatsappController@enviarPrueba')->name('prueba_empresa_whatsapp');

Route::get('configuracion/mis-preferencias-aviso', 'Configuracion\MisPreferenciasAvisoController@editar')
    ->name('editar_mis_preferencias_aviso');
Route::put('configuracion/mis-preferencias-aviso', 'Configuracion\MisPreferenciasAvisoController@actualizar')
    ->name('actualizar_mis_preferencias_aviso');

Route::get('configuracion/modulo-aviso-evento', 'Configuracion\ModuloAvisoEventoController@index')
    ->name('consultar_modulo_aviso_evento');
Route::post('configuracion/modulo-aviso-evento', 'Configuracion\ModuloAvisoEventoController@guardar')
    ->name('guardar_modulo_aviso_evento');
Route::delete('configuracion/modulo-aviso-evento/{id}', 'Configuracion\ModuloAvisoEventoController@eliminar')
    ->name('eliminar_modulo_aviso_evento');

Route::get('configuracion/aviso-regla', 'Configuracion\AvisoReglaController@index')->name('consultar_aviso_regla');
Route::get('configuracion/aviso-regla/crear', 'Configuracion\AvisoReglaController@crear')->name('crear_aviso_regla');
Route::post('configuracion/aviso-regla', 'Configuracion\AvisoReglaController@guardar')->name('guardar_aviso_regla');
Route::get('configuracion/aviso-regla/{id}/editar', 'Configuracion\AvisoReglaController@editar')->name('editar_aviso_regla');
Route::put('configuracion/aviso-regla/{id}', 'Configuracion\AvisoReglaController@actualizar')->name('actualizar_aviso_regla');
Route::delete('configuracion/aviso-regla/{id}', 'Configuracion\AvisoReglaController@eliminar')->name('eliminar_aviso_regla');
Route::put('configuracion/aviso-regla-motor', 'Configuracion\AvisoReglaController@actualizarMotor')->name('actualizar_aviso_regla_motor');
Route::post('configuracion/aviso-regla/{id}/probar', 'Configuracion\AvisoReglaController@probar')->name('probar_aviso_regla');

Route::get('configuracion/regla-negocio', 'Configuracion\ReglaNegocioController@index')->name('consultar_regla_negocio');
Route::get('configuracion/regla-negocio/crear', 'Configuracion\ReglaNegocioController@crear')->name('crear_regla_negocio');
Route::post('configuracion/regla-negocio', 'Configuracion\ReglaNegocioController@guardar')->name('guardar_regla_negocio');
Route::get('configuracion/regla-negocio/{id}/editar', 'Configuracion\ReglaNegocioController@editar')->name('editar_regla_negocio');
Route::put('configuracion/regla-negocio/{id}', 'Configuracion\ReglaNegocioController@actualizar')->name('actualizar_regla_negocio');
Route::delete('configuracion/regla-negocio/{id}', 'Configuracion\ReglaNegocioController@eliminar')->name('eliminar_regla_negocio');
Route::put('configuracion/regla-negocio-motor', 'Configuracion\ReglaNegocioController@actualizarMotor')->name('actualizar_regla_negocio_motor');
Route::post('configuracion/regla-negocio/{id}/probar', 'Configuracion\ReglaNegocioController@probar')->name('probar_regla_negocio');
Route::post('configuracion/regla-negocio/{id}/toggle-activo', 'Configuracion\ReglaNegocioController@togglearActivo')->name('toggle_regla_negocio_activo');
Route::post('configuracion/regla-negocio/{id}/restaurar/{versionId}', 'Configuracion\ReglaNegocioController@restaurarVersion')->name('restaurar_regla_negocio_version');



Route::get('configuracion/user-task-sla', 'Configuracion\UserTaskSlaController@editar')
    ->name('editar_user_task_sla');
Route::put('configuracion/user-task-sla', 'Configuracion\UserTaskSlaController@actualizar')
    ->name('actualizar_user_task_sla');
Route::delete('configuracion/user-task-sla/escalador/{id}', 'Configuracion\UserTaskSlaController@quitarEscalador')
    ->name('quitar_user_task_escalador');

Route::get('configuracion/whatsapp-envio-log', 'Configuracion\WhatsappEnvioLogController@index')
    ->name('consultar_whatsapp_envio_log');

Route::get('configuracion/usuarios-celular-masivo', 'Configuracion\UsuariosCelularMasivoController@editar')
    ->name('editar_usuarios_celular_masivo');
Route::put('configuracion/usuarios-celular-masivo', 'Configuracion\UsuariosCelularMasivoController@actualizar')
    ->name('actualizar_usuarios_celular_masivo');

Route::get('configuracion/user-task-sla-kpi', 'Configuracion\UserTaskSlaKpiController@index')
    ->name('consultar_user_task_sla_kpi');
Route::get('configuracion/user-task-sla-kpi/csv', 'Configuracion\UserTaskSlaKpiController@exportarCsv')
    ->name('exportar_user_task_sla_kpi');

Route::get('configuracion/user-task-reasignacion-masiva', 'Configuracion\UserTaskReasignacionMasivaController@editar')
    ->name('editar_user_task_reasignacion_masiva');
Route::post('configuracion/user-task-reasignacion-masiva', 'Configuracion\UserTaskReasignacionMasivaController@ejecutar')
    ->name('ejecutar_user_task_reasignacion_masiva');

Route::get('configuracion/web-push/public-key', 'Configuracion\WebPushController@publicKey')
    ->name('web_push_public_key');
Route::post('configuracion/web-push/suscribir', 'Configuracion\WebPushController@suscribir')
    ->name('web_push_suscribir');
Route::post('configuracion/web-push/desuscribir', 'Configuracion\WebPushController@desuscribir')
    ->name('web_push_desuscribir');


/*
 * Reemplazo de destinatario en avisos (vacaciones / suplencia con vencimiento)
 */
Route::get('configuracion/reemplazo-destinatario-aviso', 'Configuracion\ModuloAvisoReemplazoDestinatarioController@index')->name('consultar_reemplazo_destinatario_aviso');
Route::post('configuracion/reemplazo-destinatario-aviso/previsualizar', 'Configuracion\ModuloAvisoReemplazoDestinatarioController@previsualizar')->name('previsualizar_reemplazo_destinatario_aviso');
Route::post('configuracion/reemplazo-destinatario-aviso/aplicar', 'Configuracion\ModuloAvisoReemplazoDestinatarioController@aplicar')->name('aplicar_reemplazo_destinatario_aviso');

/*
 * Arbol de aprobacion
 */

Route::get('configuracion/arbolaprobacion', 'Configuracion\ArbolaprobacionController@index')->name('consulta_arbolaprobacion');
Route::get('configuracion/lista-arbolaprobacion/{formato?}', 'Configuracion\ArbolaprobacionController@listar')->name('lista_arbolaprobacion');
Route::get('configuracion/arbolaprobacion/crear', 'Configuracion\ArbolaprobacionController@crear')->name('crea_arbolaprobacion');
Route::post('configuracion/arbolaprobacion', 'Configuracion\ArbolaprobacionController@guardar')->name('guarda_arbolaprobacion');
Route::get('configuracion/arbolaprobacion/{id}/editar', 'Configuracion\ArbolaprobacionController@editar')->name('edita_arbolaprobacion');
Route::get('configuracion/arbolaprobacion/{id}/disenador', 'Configuracion\ArbolaprobacionDisenoController@show')->name('disenador_arbolaprobacion');
Route::post('configuracion/arbolaprobacion/{id}/disenador/layout', 'Configuracion\ArbolaprobacionDisenoController@guardarLayout')->name('guardar_layout_arbolaprobacion');
Route::put('configuracion/arbolaprobacion/{id}/disenador/nodo/{nivelId}', 'Configuracion\ArbolaprobacionDisenoController@actualizarNodo')->name('actualizar_nodo_arbolaprobacion');
Route::put('configuracion/arbolaprobacion/{id}', 'Configuracion\ArbolaprobacionController@actualizar')->name('actualiza_arbolaprobacion');
Route::delete('configuracion/arbolaprobacion/{id}', 'Configuracion\ArbolaprobacionController@eliminar')->name('elimina_arbolaprobacion');

/*
 * Mis aprobaciones (bandeja unificada del árbol — sesión autenticada)
 * Ruta canónica corta (navbar). Alias bajo configuracion/ por compatibilidad de menú viejo.
 * middleware auth: conserva url.intended al pedir login desde el CTA del mail.
 */
Route::middleware('auth')->group(function () {
    Route::get('mis-aprobaciones', 'Configuracion\MisAprobacionesArbolController@index')->name('mis_aprobaciones_arbol');
    Route::get('mis-aprobaciones/contador', 'Configuracion\MisAprobacionesArbolController@contador')->name('contador_mis_aprobaciones');
    Route::post('mis-aprobaciones/bulk-aprobar', 'Configuracion\MisAprobacionesArbolController@bulkAprobar')->name('bulk_aprobar_mis_aprobaciones');
    Route::get('mis-aprobaciones/detalle/{fuente}/{id}', 'Configuracion\MisAprobacionesArbolController@detalle')->name('detalle_mis_aprobacion');
    Route::post('mis-aprobaciones/limpiar-huerfanos', 'Configuracion\MisAprobacionesArbolController@limpiarHuerfanos')->name('limpiar_huerfanos_mis_aprobaciones_arbol');

    // Un poll del navbar (notificaciones + aprobaciones + tickets). Los /contador sueltos quedan por compat.
    Route::get('nav/contadores', 'Configuracion\NavContadoresController')->name('nav_contadores');

    Route::get('notificaciones/feed', 'Configuracion\AnitaNotificacionController@feed')->name('notificaciones_feed');
    Route::get('notificaciones/contador', 'Configuracion\AnitaNotificacionController@contador')->name('notificaciones_contador');
    Route::post('notificaciones/leer-todas', 'Configuracion\AnitaNotificacionController@leerTodas')->name('notificaciones_leer_todas');
    Route::post('notificaciones/{id}/leer', 'Configuracion\AnitaNotificacionController@leer')->name('notificaciones_leer');
    Route::post('mis-aprobaciones/requisicion-sala/{id}/aprobar', 'Configuracion\MisAprobacionesArbolController@aprobarRequisicionSala')->name('aprobar_requisicion_sala_bandeja');
    Route::post('mis-aprobaciones/requisicion-sala/{id}/rechazar', 'Configuracion\MisAprobacionesArbolController@rechazarRequisicionSala')->name('rechazar_requisicion_sala_bandeja');
    Route::post('mis-aprobaciones/{id}/aprobar', 'Configuracion\MisAprobacionesArbolController@aprobar')->name('aprobar_mis_aprobacion_arbol');
    Route::post('mis-aprobaciones/{id}/pasar-compras', 'Configuracion\MisAprobacionesArbolController@pasarLegajoACompras')->name('pasar_compras_mis_aprobacion_arbol');
    Route::post('mis-aprobaciones/{id}/rechazar', 'Configuracion\MisAprobacionesArbolController@rechazar')->name('rechazar_mis_aprobacion_arbol');
    Route::post('mis-aprobaciones/{id}/descartar-huerfano', 'Configuracion\MisAprobacionesArbolController@descartarHuerfano')->name('descartar_huerfano_mis_aprobacion_arbol');
    Route::post('mis-aprobaciones/{id}/reenviar', 'Configuracion\MisAprobacionesArbolController@reenviar')->name('reenviar_mis_aprobacion_arbol');
    Route::post('mis-aprobaciones/indumentaria/{id}/aprobar', 'Configuracion\MisAprobacionesArbolController@aprobarIndumentaria')->name('aprobar_indumentaria_mis_aprobaciones');
    Route::post('mis-aprobaciones/indumentaria/{id}/rechazar', 'Configuracion\MisAprobacionesArbolController@rechazarIndumentaria')->name('rechazar_indumentaria_mis_aprobaciones');
    Route::post('mis-aprobaciones/salida-bienes/{id}/aprobar', 'Configuracion\MisAprobacionesArbolController@aprobarSalidaBienes')->name('aprobar_salida_bienes_mis_aprobaciones');
    Route::post('mis-aprobaciones/salida-bienes/{id}/rechazar', 'Configuracion\MisAprobacionesArbolController@rechazarSalidaBienes')->name('rechazar_salida_bienes_mis_aprobaciones');
    Route::post('mis-aprobaciones/asiento/{id}/aprobar', 'Configuracion\MisAprobacionesArbolController@aprobarAsiento')->name('aprobar_asiento_mis_aprobaciones');
    Route::post('mis-aprobaciones/asiento/{id}/rechazar', 'Configuracion\MisAprobacionesArbolController@rechazarAsiento')->name('rechazar_asiento_mis_aprobaciones');
    Route::get('mis-aprobaciones/diferencia-cambio-factura/{id}', 'Configuracion\MisAprobacionesArbolController@verDiferenciaCambioFactura')->name('ver_difcambio_factura_mis_aprobaciones');
    Route::post('mis-aprobaciones/diferencia-cambio-factura/{id}/aprobar', 'Configuracion\MisAprobacionesArbolController@aprobarDiferenciaCambioFactura')->name('aprobar_difcambio_factura_mis_aprobaciones');
    Route::post('mis-aprobaciones/diferencia-cambio-factura/{id}/rechazar', 'Configuracion\MisAprobacionesArbolController@rechazarDiferenciaCambioFactura')->name('rechazar_difcambio_factura_mis_aprobaciones');
    Route::get('mis-aprobaciones/anticipo-desvio-factura/{id}', 'Configuracion\MisAprobacionesArbolController@verAnticipoDesvioFactura')->name('ver_anticipo_desvio_factura_mis_aprobaciones');
    Route::post('mis-aprobaciones/anticipo-desvio-factura/{id}/aprobar', 'Configuracion\MisAprobacionesArbolController@aprobarAnticipoDesvioFactura')->name('aprobar_anticipo_desvio_factura_mis_aprobaciones');
    Route::post('mis-aprobaciones/anticipo-desvio-factura/{id}/rechazar', 'Configuracion\MisAprobacionesArbolController@rechazarAnticipoDesvioFactura')->name('rechazar_anticipo_desvio_factura_mis_aprobaciones');
    Route::post('mis-aprobaciones/transferencia/{id}/aprobar', 'Configuracion\MisAprobacionesArbolController@aprobarTransferencia')->name('aprobar_transferencia_mis_aprobaciones');
    Route::post('mis-aprobaciones/transferencia/{id}/rechazar', 'Configuracion\MisAprobacionesArbolController@rechazarTransferencia')->name('rechazar_transferencia_mis_aprobaciones');
    Route::post('mis-aprobaciones/ingreso-proveedor/{id}/aprobar', 'Configuracion\MisAprobacionesArbolController@aprobarIngresoProveedor')->name('aprobar_ingreso_proveedor_mis_aprobaciones');
    Route::post('mis-aprobaciones/ingreso-proveedor/{id}/rechazar', 'Configuracion\MisAprobacionesArbolController@rechazarIngresoProveedor')->name('rechazar_ingreso_proveedor_mis_aprobaciones');
    Route::post('mis-aprobaciones/user-task/{id}/reasignar', 'Configuracion\MisAprobacionesArbolController@reasignarUserTask')
        ->name('reasignar_user_task_mis_aprobaciones');
    Route::get('configuracion/mis-aprobaciones', 'Configuracion\MisAprobacionesArbolController@index');
    Route::post('configuracion/mis-aprobaciones/limpiar-huerfanos', 'Configuracion\MisAprobacionesArbolController@limpiarHuerfanos');
    Route::post('configuracion/mis-aprobaciones/{id}/aprobar', 'Configuracion\MisAprobacionesArbolController@aprobar');
    Route::post('configuracion/mis-aprobaciones/{id}/pasar-compras', 'Configuracion\MisAprobacionesArbolController@pasarLegajoACompras');
    Route::post('configuracion/mis-aprobaciones/{id}/rechazar', 'Configuracion\MisAprobacionesArbolController@rechazar');
    Route::post('configuracion/mis-aprobaciones/{id}/descartar-huerfano', 'Configuracion\MisAprobacionesArbolController@descartarHuerfano');
    Route::post('configuracion/mis-aprobaciones/{id}/reenviar', 'Configuracion\MisAprobacionesArbolController@reenviar');
});

Route::get('arbolaprobacion/aprobar/{tipocomprobante}/{comprobante_id}/{hash}', 'Configuracion\ArbolaprobacionController@aprobar');
Route::post('arbolaprobacion/aprobar-requisicion', 'Configuracion\ArbolaprobacionController@confirmarAprobacionRequisicion')->name('aprobar_requisicion_externo');
Route::post('arbolaprobacion/aprobar-requisicion-sala', 'Configuracion\ArbolaprobacionController@confirmarAprobacionRequisicionSala')->name('aprobar_requisicion_sala_externo');
Route::post('arbolaprobacion/aprobar-ordencompra', 'Configuracion\ArbolaprobacionController@confirmarAprobacionOrdencompra')->name('aprobar_ordencompra_externo');
Route::post('arbolaprobacion/aprobar-comprobante', 'Configuracion\ArbolaprobacionController@confirmarAprobacionComprobante')->name('aprobar_comprobante_externo');
Route::get('arbolaprobacion/buscarechazo/{tipocomprobante}/{comprobante_id}/{hash}', 'Configuracion\ArbolaprobacionController@buscaRechazo')->name('busca_rechazo');
Route::put('arbolaprobacion/rechazar', 'Configuracion\ArbolaprobacionController@rechazar')->name('rechazar');

Route::get('arbolaprobacion/leer_movimiento_aprobacion/{tipocomprobante}/{ordenventa_id}', 'Configuracion\ArbolaprobacionController@leerMovimientoAprobacion')->name('lee_movimiento_aprobacion');

/*
 * Reemplazo de firmante en árboles (global + conceptos SP + pendientes)
 */
Route::get('configuracion/reemplazo-firmante-arbol', 'Configuracion\ArbolReemplazoFirmanteController@index')->name('consultar_reemplazo_firmante_arbol');
Route::post('configuracion/reemplazo-firmante-arbol/previsualizar', 'Configuracion\ArbolReemplazoFirmanteController@previsualizar')->name('previsualizar_reemplazo_firmante_arbol');
Route::post('configuracion/reemplazo-firmante-arbol/aplicar', 'Configuracion\ArbolReemplazoFirmanteController@aplicar')->name('aplicar_reemplazo_firmante_arbol');
/*
 * Rubros contables
 */

Route::get('contable/rubrocontable', 'Contable\RubrocontableController@index')->name('rubrocontable');
Route::get('contable/rubrocontable/crear', 'Contable\RubrocontableController@crear')->name('crear_rubrocontable');
Route::post('contable/rubrocontable', 'Contable\RubrocontableController@guardar')->name('guardar_rubrocontable');
Route::get('contable/rubrocontable/{id}/editar', 'Contable\RubrocontableController@editar')->name('editar_rubrocontable');
Route::put('contable/rubrocontable/{id}', 'Contable\RubrocontableController@actualizar')->name('actualizar_rubrocontable');
Route::delete('contable/rubrocontable/{id}', 'Contable\RubrocontableController@eliminar')->name('eliminar_rubrocontable');

/*
 * Centros de costo
 */

Route::get('contable/centrocosto', 'Contable\CentrocostoController@index')->name('centrocosto');
Route::get('contable/centrocosto/crear', 'Contable\CentrocostoController@crear')->name('crear_centrocosto');
Route::post('contable/centrocosto', 'Contable\CentrocostoController@guardar')->name('guardar_centrocosto');
Route::get('contable/centrocosto/{id}/editar', 'Contable\CentrocostoController@editar')->name('editar_centrocosto');
Route::post('contable/centrocosto/consultacentrocosto', 'Contable\CentrocostoController@consultaCentrocosto')->name('consulta_centrocosto');
Route::get('contable/centrocosto/resolvercentrocosto', 'Contable\CentrocostoController@resolverCentrocosto')->name('resolver_centrocosto');
Route::put('contable/centrocosto/{id}', 'Contable\CentrocostoController@actualizar')->name('actualizar_centrocosto');
Route::delete('contable/centrocosto/{id}', 'Contable\CentrocostoController@eliminar')->name('eliminar_centrocosto');

Route::get('contable/centrocosto-grupo', 'Contable\CentrocostoGrupoController@index')->name('centrocosto_grupo');
Route::get('contable/lista-centrocosto-grupo/{formato?}/{busqueda?}', 'Contable\CentrocostoGrupoController@listar')->name('lista_centrocosto_grupo');
Route::get('contable/centrocosto-grupo/crear', 'Contable\CentrocostoGrupoController@crear')->name('crear_centrocosto_grupo');
Route::post('contable/centrocosto-grupo', 'Contable\CentrocostoGrupoController@guardar')->name('guardar_centrocosto_grupo');
Route::get('contable/centrocosto-grupo/{id}/editar', 'Contable\CentrocostoGrupoController@editar')->name('editar_centrocosto_grupo')->middleware('modo.consulta');
Route::put('contable/centrocosto-grupo/{id}', 'Contable\CentrocostoGrupoController@actualizar')->name('actualizar_centrocosto_grupo')->middleware('modo.consulta');
Route::delete('contable/centrocosto-grupo/{id}', 'Contable\CentrocostoGrupoController@eliminar')->name('eliminar_centrocosto_grupo');

Route::get('contable/bien-uso', 'Contable\BienUsoController@index')->name('bien_uso');
Route::post('contable/bien-uso/workbench/vista', 'Contable\BienUsoController@guardarVistaListado')->name('guardar_vista_listado_bien_uso');
Route::delete('contable/bien-uso/workbench/vista/{id}', 'Contable\BienUsoController@eliminarVistaListado')->name('eliminar_vista_listado_bien_uso');
Route::post('contable/bien-uso/workbench/columnas', 'Contable\BienUsoController@guardarColumnasListado')->name('guardar_columnas_listado_bien_uso');
Route::post('contable/bien-uso/workbench/etiquetas', 'Contable\BienUsoController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_bien_uso');
Route::post('contable/bien-uso/workbench/preview', 'Contable\BienUsoController@previewWorkbench')->name('preview_workbench_bien_uso');
Route::get('contable/listabienuso/{formato?}/{busqueda?}', 'Contable\BienUsoController@listar')->name('lista_bien_uso');
Route::get('contable/bien-uso/crear', 'Contable\BienUsoController@crear')->name('crear_bien_uso');
Route::post('contable/bien-uso', 'Contable\BienUsoController@guardar')->name('guardar_bien_uso');
Route::post('contable/bien-uso/consulta', 'Contable\BienUsoController@consulta')->name('consulta_bien_uso');
Route::get('contable/bien-uso/resolver', 'Contable\BienUsoController@resolver')->name('resolver_bien_uso');
Route::get('contable/bien-uso/{id}/editar', 'Contable\BienUsoController@editar')->name('editar_bien_uso')->middleware('modo.consulta');
Route::put('contable/bien-uso/{id}', 'Contable\BienUsoController@actualizar')->name('actualizar_bien_uso')->middleware('modo.consulta');
Route::delete('contable/bien-uso/{id}', 'Contable\BienUsoController@eliminar')->name('eliminar_bien_uso');

Route::get('contable/bien-uso-rubro', 'Contable\BienUsoRubroController@index')->name('bien_uso_rubro');
Route::get('contable/bien-uso-rubro/crear', 'Contable\BienUsoRubroController@crear')->name('crear_bien_uso_rubro');
Route::post('contable/bien-uso-rubro', 'Contable\BienUsoRubroController@guardar')->name('guardar_bien_uso_rubro');
Route::post('contable/bien-uso-rubro/consulta', 'Contable\BienUsoRubroController@consulta')->name('consulta_bien_uso_rubro');
Route::get('contable/bien-uso-rubro/resolver', 'Contable\BienUsoRubroController@resolver')->name('resolver_bien_uso_rubro');
Route::get('contable/bien-uso-rubro/{id}/editar', 'Contable\BienUsoRubroController@editar')->name('editar_bien_uso_rubro')->middleware('modo.consulta');
Route::put('contable/bien-uso-rubro/{id}', 'Contable\BienUsoRubroController@actualizar')->name('actualizar_bien_uso_rubro')->middleware('modo.consulta');
Route::delete('contable/bien-uso-rubro/{id}', 'Contable\BienUsoRubroController@eliminar')->name('eliminar_bien_uso_rubro');

Route::get('contable/bien-uso-subrubro', 'Contable\BienUsoSubrubroController@index')->name('bien_uso_subrubro');
Route::get('contable/bien-uso-subrubro/crear', 'Contable\BienUsoSubrubroController@crear')->name('crear_bien_uso_subrubro');
Route::post('contable/bien-uso-subrubro', 'Contable\BienUsoSubrubroController@guardar')->name('guardar_bien_uso_subrubro');
Route::post('contable/bien-uso-subrubro/consulta', 'Contable\BienUsoSubrubroController@consulta')->name('consulta_bien_uso_subrubro');
Route::get('contable/bien-uso-subrubro/resolver', 'Contable\BienUsoSubrubroController@resolver')->name('resolver_bien_uso_subrubro');
Route::get('contable/bien-uso-subrubro/{id}/editar', 'Contable\BienUsoSubrubroController@editar')->name('editar_bien_uso_subrubro')->middleware('modo.consulta');
Route::put('contable/bien-uso-subrubro/{id}', 'Contable\BienUsoSubrubroController@actualizar')->name('actualizar_bien_uso_subrubro')->middleware('modo.consulta');
Route::delete('contable/bien-uso-subrubro/{id}', 'Contable\BienUsoSubrubroController@eliminar')->name('eliminar_bien_uso_subrubro');

Route::get('contable/bien-uso-indice', 'Contable\BienUsoIndiceController@index')->name('bien_uso_indice');
Route::get('contable/bien-uso-indice/crear', 'Contable\BienUsoIndiceController@crear')->name('crear_bien_uso_indice');
Route::post('contable/bien-uso-indice', 'Contable\BienUsoIndiceController@guardar')->name('guardar_bien_uso_indice');
Route::post('contable/bien-uso-indice/consulta', 'Contable\BienUsoIndiceController@consulta')->name('consulta_bien_uso_indice');
Route::get('contable/bien-uso-indice/resolver', 'Contable\BienUsoIndiceController@resolver')->name('resolver_bien_uso_indice');
Route::get('contable/bien-uso-indice/{id}/editar', 'Contable\BienUsoIndiceController@editar')->name('editar_bien_uso_indice')->middleware('modo.consulta');
Route::post('contable/bien-uso-indice/{id}/coeficientes', 'Contable\BienUsoIndiceController@guardarCoeficientes')->name('guardar_coeficientes_bien_uso_indice');
Route::delete('contable/bien-uso-indice/{id}/coeficientes/{mes}', 'Contable\BienUsoIndiceController@quitarCoeficiente')->name('quitar_coeficiente_bien_uso_indice');
Route::put('contable/bien-uso-indice/{id}', 'Contable\BienUsoIndiceController@actualizar')->name('actualizar_bien_uso_indice')->middleware('modo.consulta');
Route::delete('contable/bien-uso-indice/{id}', 'Contable\BienUsoIndiceController@eliminar')->name('eliminar_bien_uso_indice');

Route::get('contable/bien-uso-revaluo', 'Contable\BienUsoRevaluoReporteController@index')->name('bien_uso_revaluo');
Route::get('contable/listar-bien-uso-revaluo/{formato?}', 'Contable\BienUsoRevaluoReporteController@exportar')->name('listar_bien_uso_revaluo');

Route::get('contable/bien-uso-asiento', 'Contable\BienUsoAsientoController@index')->name('bien_uso_asiento');
Route::post('contable/bien-uso-asiento/confirmar', 'Contable\BienUsoAsientoController@confirmar')->name('confirmar_bien_uso_asiento');

Route::get('contable/ajuste-costo-tito', 'Contable\AjusteCostoTitoController@index')->name('ajuste_costo_tito');
Route::get('contable/ajuste-costo-tito/crear', 'Contable\AjusteCostoTitoController@crear')->name('crear_ajuste_costo_tito');
Route::get('contable/ajuste-costo-tito/{id}', 'Contable\AjusteCostoTitoController@ver')->name('ver_ajuste_costo_tito')->whereNumber('id');
Route::get('contable/ajuste-costo-tito/{id}/editar', 'Contable\AjusteCostoTitoController@editar')->name('editar_ajuste_costo_tito')->whereNumber('id');
Route::put('contable/ajuste-costo-tito/{id}', 'Contable\AjusteCostoTitoController@actualizar')->name('actualizar_ajuste_costo_tito')->whereNumber('id');
Route::post('contable/ajuste-costo-tito/preview', 'Contable\AjusteCostoTitoController@preview')->name('preview_ajuste_costo_tito');
Route::post('contable/ajuste-costo-tito/sugerir-cuentas', 'Contable\AjusteCostoTitoController@sugerirCuentas')->name('sugerir_cuentas_ajuste_costo_tito');
Route::post('contable/ajuste-costo-tito/aplicar', 'Contable\AjusteCostoTitoController@aplicar')->name('aplicar_ajuste_costo_tito');
Route::post('contable/ajuste-costo-tito/{id}/anular', 'Contable\AjusteCostoTitoController@anular')->name('anular_ajuste_costo_tito')->whereNumber('id');
Route::delete('contable/ajuste-costo-tito/{id}', 'Contable\AjusteCostoTitoController@eliminar')->name('eliminar_ajuste_costo_tito')->whereNumber('id');

/*
 * Cuentas contables
 */

Route::get('contable/cuentacontable', 'Contable\CuentacontableController@index')->name('cuentacontable');
Route::get('contable/listacuentacontable/{formato?}/{busqueda?}', 'Contable\CuentacontableController@listar')->name('lista_cuentacontable');
Route::get('contable/cuentacontable/crear', 'Contable\CuentacontableController@crear')->name('crear_cuentacontable');
Route::post('contable/cuentacontable', 'Contable\CuentacontableController@guardar')->name('guardar_cuentacontable');
Route::get('contable/cuentacontable/{id}/editar', 'Contable\CuentacontableController@editar')->name('editar_cuentacontable')->middleware('modo.consulta');
Route::put('contable/cuentacontable/{id}', 'Contable\CuentacontableController@actualizar')->name('actualizar_cuentacontable')->middleware('modo.consulta');
Route::put('contable/cuentacontable/{id}/inspector', 'Contable\CuentacontableController@actualizarInspector')->name('actualizar_inspector_cuentacontable')->middleware('modo.consulta');
Route::get('contable/cuentacontable/{id}/eliminar', 'Contable\CuentacontableController@eliminar')->name('eliminar_cuentacontable');
Route::post('contable/cuentacontable/guardarorden', 'Contable\CuentacontableController@guardarOrden')->name('guardar_orden_contable');

// Rutas de consulta de cuentas contables
Route::post('contable/cuentacontable/consultacuentacontable', 'Contable\CuentacontableController@consultaCuentaContable')->name('consulta_cuentacontable');
Route::get('contable/cuentacontable/leercuentacontableporcodigo/{empresa_id}/{codigo}', 'Contable\CuentacontableController@leerCuentaContablePorCodigo')->name('leer_cuentacontable_por_codigo');
Route::get('contable/cuentacontable/leercuentacontablecentrocosto/{cuentacontable_id}', 'Contable\CuentacontableController@leerCuentaContableCentroCosto')->name('leer_cuentacontable_centrocosto');

/*
 * Tipos de asiento
 */

Route::get('contable/tipoasiento', 'Contable\TipoasientoController@index')->name('tipoasiento');
Route::get('contable/tipoasiento/crear', 'Contable\TipoasientoController@crear')->name('crear_tipoasiento');
Route::post('contable/tipoasiento', 'Contable\TipoasientoController@guardar')->name('guardar_tipoasiento');
Route::get('contable/tipoasiento/{id}/editar', 'Contable\TipoasientoController@editar')->name('editar_tipoasiento');
Route::put('contable/tipoasiento/{id}', 'Contable\TipoasientoController@actualizar')->name('actualizar_tipoasiento');
Route::delete('contable/tipoasiento/{id}', 'Contable\TipoasientoController@eliminar')->name('eliminar_tipoasiento');

/*
 * Asientos contables
 */

Route::get('contable/asiento', 'Contable\AsientoController@index')->name('asiento');
Route::get('contable/asiento/crear', 'Contable\AsientoController@crear')->name('crear_asiento');
Route::get('contable/asiento/crearimportacion', 'Contable\AsientoImportController@crear')->name('crear_importacion_asiento');
Route::post('contable/asiento/importar/preview', 'Contable\AsientoImportController@preview')->name('asiento_import_preview');
Route::post('contable/asiento/importar', 'Contable\AsientoImportController@importar')->name('importar_asiento');
Route::post('contable/asiento/pegar-excel', 'Contable\AsientoImportController@pegar')->name('asiento_pegar_excel');
Route::post('contable/asiento', 'Contable\AsientoController@guardar')->name('guardar_asiento')->middleware(\App\Http\Middleware\LibroIvaDigitalControlGrabacion::class.':asiento');
Route::get('contable/asiento/{id}/editar', 'Contable\AsientoController@editar')->name('editar_asiento')->middleware('modo.consulta');
Route::put('contable/actualizarasiento/{id}', 'Contable\AsientoController@actualizar')->name('actualizar_asiento')->middleware(['modo.consulta', \App\Http\Middleware\LibroIvaDigitalControlGrabacion::class.':asiento']);
Route::delete('contable/asiento/{id}', 'Contable\AsientoController@eliminar')->name('eliminar_asiento')->middleware(\App\Http\Middleware\LibroIvaDigitalControlGrabacion::class.':asiento_eliminar');
Route::get('contable/listaasiento/{formato?}/{busqueda?}', 'Contable\AsientoController@listar')->name('lista_asiento');
Route::get('contable/asiento/{id}/imprimir-pdf', 'Contable\AsientoController@imprimirPdf')->name('imprimir_pdf_asiento');
Route::get('contable/asiento/{id}/imprimir-excel', 'Contable\AsientoController@imprimirExcel')->name('imprimir_excel_asiento');
Route::post('contable/copiar_asiento', 'Contable\AsientoController@copiarAsiento')->name('copiar_asiento')->middleware(\App\Http\Middleware\LibroIvaDigitalControlGrabacion::class.':asiento_copiar');
Route::post('contable/revertir_asiento', 'Contable\AsientoController@revertirAsiento')->name('revertir_asiento')->middleware(\App\Http\Middleware\LibroIvaDigitalControlGrabacion::class.':asiento_copiar');
Route::post('contable/asiento/consulta-ordencompra', 'Contable\AsientoReferenciaConsultaController@consultaOrdencompra')->name('asiento_consulta_ordencompra');
Route::get('contable/asiento/resolver-ordencompra', 'Contable\AsientoReferenciaConsultaController@resolverOrdencompra')->name('asiento_resolver_ordencompra');
Route::post('contable/asiento/consulta-comprobante-proveedor', 'Contable\AsientoReferenciaConsultaController@consultaComprobanteProveedor')->name('asiento_consulta_comprobante_proveedor');
Route::get('contable/asiento/resolver-comprobante-proveedor', 'Contable\AsientoReferenciaConsultaController@resolverComprobanteProveedor')->name('asiento_resolver_comprobante_proveedor');
Route::post('contable/asiento/consulta-venta', 'Contable\AsientoReferenciaConsultaController@consultaVenta')->name('asiento_consulta_venta');
Route::get('contable/asiento/resolver-venta', 'Contable\AsientoReferenciaConsultaController@resolverVenta')->name('asiento_resolver_venta');

Route::get('contable/mayor-concepto', 'Contable\MayorConceptoController@index')->name('mayor_concepto');
Route::get('contable/diferencia-cambio-factura', 'Contable\DiferenciaCambioFacturaController@index')->name('diferencia_cambio_factura');
Route::get('contable/listar-diferencia-cambio-factura/{formato}', 'Contable\DiferenciaCambioFacturaController@exportar')->name('listar_diferencia_cambio_factura');
Route::get('contable/mayor-concepto/progreso', 'Contable\MayorConceptoController@progreso')->name('mayor_concepto_progreso');
Route::post('contable/mayor-concepto/consultar', 'Contable\MayorConceptoController@consultar')->name('mayor_concepto_consultar');
Route::get('contable/listar-mayor-concepto/{formato}', 'Contable\MayorConceptoController@exportar')->name('listar_mayor_concepto');

Route::get('contable/sicore', 'Contable\SicoreReporteController@index')->name('sicore');
Route::get('contable/exportar-sicore', 'Contable\SicoreReporteController@exportar')->name('exportar_sicore');
Route::get('contable/listar-sicore/{formato?}', 'Contable\SicoreReporteController@listar')->name('listar_sicore');
Route::get('contable/liquidacion-sicore', 'Contable\SicoreReporteController@liquidacion')->name('liquidacion_sicore');
Route::get('contable/sicore/solicitud-pago/preview', 'Contable\SicoreReporteController@previewSolicitudPago')->name('preview_sicore_solicitudpago');
Route::post('contable/sicore/solicitud-pago', 'Contable\SicoreReporteController@generarSolicitudPago')->name('generar_sicore_solicitudpago');

Route::get('contable/sifere', 'Contable\PercepcionSufridaController@sifere')->name('sifere');
Route::get('contable/exportar-sifere', 'Contable\PercepcionSufridaController@exportarSifere')->name('exportar_sifere');
Route::get('contable/listar-sifere/{formato?}', 'Contable\PercepcionSufridaController@listarSifere')->name('listar_sifere');
Route::get('contable/exportar-sifere-reporte', 'Contable\PercepcionSufridaController@exportarReporteSifere')->name('exportar_sifere_reporte');

Route::get('contable/percepciones-iva', 'Contable\PercepcionSufridaController@percepcionIva')->name('percepciones_iva');
Route::get('contable/exportar-percepciones-iva', 'Contable\PercepcionSufridaController@exportarPercepcionIva')->name('exportar_percepciones_iva');
Route::get('contable/listar-percepciones-iva/{formato?}', 'Contable\PercepcionSufridaController@listarPercepcionIva')->name('listar_percepciones_iva');
Route::get('contable/exportar-percepciones-iva-reporte', 'Contable\PercepcionSufridaController@exportarReportePercepcionIva')->name('exportar_percepciones_iva_reporte');

Route::get('contable/ingresos-brutos', 'Contable\IngresosBrutosReporteController@index')->name('ingresos_brutos');
Route::get('contable/exportar-ingresos-brutos', 'Contable\IngresosBrutosReporteController@exportar')->name('exportar_ingresos_brutos');
Route::get('contable/listar-ingresos-brutos/{formato?}', 'Contable\IngresosBrutosReporteController@listar')->name('listar_ingresos_brutos');
Route::post('contable/ingresos-brutos/arba/recalcular', 'Contable\IngresosBrutosArbaController@recalcular')->name('ingresos_brutos_arba_recalcular');
Route::post('contable/ingresos-brutos/arba/liquidacion', 'Contable\IngresosBrutosArbaController@liquidar')->name('ingresos_brutos_arba_liquidar');
Route::post('contable/ingresos-brutos/arba/solicitud-pago', 'Contable\IngresosBrutosArbaController@solicitudPago')->name('ingresos_brutos_arba_solicitud_pago');
Route::get('contable/iibb-arba-config', 'Contable\IibbArbaConfigController@index')->name('iibb_arba_config');
Route::get('contable/iibb-arba-config/crear', 'Contable\IibbArbaConfigController@crear')->name('crear_iibb_arba_config');
Route::post('contable/iibb-arba-config', 'Contable\IibbArbaConfigController@guardar')->name('guardar_iibb_arba_config');
Route::get('contable/iibb-arba-config/{id}/editar', 'Contable\IibbArbaConfigController@editar')->name('editar_iibb_arba_config');
Route::put('contable/iibb-arba-config/{id}', 'Contable\IibbArbaConfigController@actualizar')->name('actualizar_iibb_arba_config');
Route::delete('contable/iibb-arba-config/{id}', 'Contable\IibbArbaConfigController@eliminar')->name('eliminar_iibb_arba_config');

Route::get('contable/ingresos-brutos-config', 'Contable\IngresosBrutosConfigController@index')->name('ingresos_brutos_config');
Route::get('contable/ingresos-brutos-config/crear', 'Contable\IngresosBrutosConfigController@crear')->name('crear_ingresos_brutos_config');
Route::post('contable/ingresos-brutos-config', 'Contable\IngresosBrutosConfigController@guardar')->name('guardar_ingresos_brutos_config');
Route::get('contable/ingresos-brutos-config/{id}/editar', 'Contable\IngresosBrutosConfigController@editar')->name('editar_ingresos_brutos_config');
Route::put('contable/ingresos-brutos-config/{id}', 'Contable\IngresosBrutosConfigController@actualizar')->name('actualizar_ingresos_brutos_config');
Route::delete('contable/ingresos-brutos-config/{id}', 'Contable\IngresosBrutosConfigController@eliminar')->name('eliminar_ingresos_brutos_config');

Route::get('contable/suss', 'Contable\SussReporteController@index')->name('suss');
Route::get('contable/exportar-suss', 'Contable\SussReporteController@exportar')->name('exportar_suss');
Route::get('contable/listar-suss/{formato?}', 'Contable\SussReporteController@listar')->name('listar_suss');
Route::get('contable/liquidacion-suss', 'Contable\SussLiquidacionController@liquidacion')->name('liquidacion_suss');
Route::get('contable/suss/solicitud-pago/preview', 'Contable\SussLiquidacionController@previewSolicitudPago')->name('preview_suss_solicitudpago');
Route::post('contable/suss/solicitud-pago', 'Contable\SussLiquidacionController@generarSolicitudPago')->name('generar_suss_solicitudpago');

Route::get('contable/suss-config', 'Contable\SussConfigController@index')->name('suss_config');
Route::get('contable/suss-config/crear', 'Contable\SussConfigController@crear')->name('crear_suss_config');
Route::post('contable/suss-config', 'Contable\SussConfigController@guardar')->name('guardar_suss_config');
Route::get('contable/suss-config/empresas', 'Contable\SussConfigController@empresas')->name('suss_config_empresas');
Route::put('contable/suss-config/empresas', 'Contable\SussConfigController@guardarEmpresas')->name('guardar_suss_config_empresas');
Route::get('contable/suss-config/{id}/editar', 'Contable\SussConfigController@editar')->name('editar_suss_config');
Route::put('contable/suss-config/{id}', 'Contable\SussConfigController@actualizar')->name('actualizar_suss_config');
Route::delete('contable/suss-config/{id}', 'Contable\SussConfigController@eliminar')->name('eliminar_suss_config');

Route::get('contable/canon-municipal', 'Contable\CanonMunicipalReporteController@index')->name('canon_municipal');
Route::get('contable/canon-municipal/liquidaciones', 'Contable\CanonMunicipalReporteController@liquidaciones')->name('canon_municipal_liquidaciones');
Route::get('contable/canon-municipal/solicitud-pago/preview', 'Contable\CanonMunicipalReporteController@previewSolicitudPago')->name('preview_canon_municipal_solicitudpago');
Route::post('contable/canon-municipal/solicitud-pago', 'Contable\CanonMunicipalReporteController@generarSolicitudPago')->name('generar_canon_municipal_solicitudpago');
Route::get('contable/exportar-canon-municipal-nota', 'Contable\CanonMunicipalReporteController@exportarNota')->name('exportar_canon_municipal_nota');
Route::get('contable/listar-canon-municipal/{formato?}', 'Contable\CanonMunicipalReporteController@listar')->name('listar_canon_municipal');

Route::get('contable/canon-municipal-config', 'Contable\CanonMunicipalConfigController@index')->name('canon_municipal_config');
Route::get('contable/canon-municipal-config/crear', 'Contable\CanonMunicipalConfigController@crear')->name('crear_canon_municipal_config');
Route::post('contable/canon-municipal-config', 'Contable\CanonMunicipalConfigController@guardar')->name('guardar_canon_municipal_config');
Route::get('contable/canon-municipal-config/{id}/editar', 'Contable\CanonMunicipalConfigController@editar')->name('editar_canon_municipal_config');
Route::put('contable/canon-municipal-config/{id}', 'Contable\CanonMunicipalConfigController@actualizar')->name('actualizar_canon_municipal_config');
Route::delete('contable/canon-municipal-config/{id}', 'Contable\CanonMunicipalConfigController@eliminar')->name('eliminar_canon_municipal_config');

Route::get('contable/canon-entidades', 'Contable\CanonEntidadesReporteController@index')->name('canon_entidades');
Route::get('contable/canon-entidades/solicitud-pago/preview', 'Contable\CanonEntidadesReporteController@previewSolicitudPago')->name('preview_canon_entidades_solicitudpago');
Route::post('contable/canon-entidades/solicitud-pago', 'Contable\CanonEntidadesReporteController@generarSolicitudPago')->name('generar_canon_entidades_solicitudpago');
Route::get('contable/canon-entidades-config', 'Contable\CanonEntidadesConfigController@index')->name('canon_entidades_config');
Route::get('contable/canon-entidades-config/crear', 'Contable\CanonEntidadesConfigController@crear')->name('crear_canon_entidades_config');
Route::post('contable/canon-entidades-config', 'Contable\CanonEntidadesConfigController@guardar')->name('guardar_canon_entidades_config');
Route::get('contable/canon-entidades-config/{id}/editar', 'Contable\CanonEntidadesConfigController@editar')->name('editar_canon_entidades_config');
Route::put('contable/canon-entidades-config/{id}', 'Contable\CanonEntidadesConfigController@actualizar')->name('actualizar_canon_entidades_config');
Route::delete('contable/canon-entidades-config/{id}', 'Contable\CanonEntidadesConfigController@eliminar')->name('eliminar_canon_entidades_config');
Route::get('contable/exportar-canon-entidades-formulario', 'Contable\CanonEntidadesReporteController@exportarFormulario')->name('exportar_canon_entidades_formulario');
Route::get('contable/exportar-canon-entidades-nota', 'Contable\CanonEntidadesReporteController@exportarNota')->name('exportar_canon_entidades_nota');
Route::get('contable/listar-canon-entidades/{formato?}', 'Contable\CanonEntidadesReporteController@listar')->name('listar_canon_entidades');

Route::get('contable/efe-mensual', 'Contable\EfeMensualController@index')->name('efe_mensual');
Route::get('contable/listar-efe-mensual/{formato}', 'Contable\EfeMensualController@exportar')->name('listar_efe_mensual');

Route::get('contable/flash-contable', 'Contable\FlashContableController@index')->name('flash_contable');
Route::get('contable/listar-flash-contable/{formato?}', 'Contable\FlashContableController@exportar')->name('listar_flash_contable');

Route::get('contable/calendario-impositivo', 'Contable\CalendarioImpositivoController@index')->name('calendario_impositivo');
Route::get('contable/calendario-impositivo/mis-tareas', 'Contable\CalendarioImpositivoController@misTareas')->name('calendario_impositivo_mis_tareas');
Route::post('contable/calendario-impositivo/tareas/{id}/cerrar', 'Contable\CalendarioImpositivoController@cerrarTarea')->name('calendario_impositivo_cerrar_tarea');
Route::post('contable/calendario-impositivo/tareas/{id}/reabrir', 'Contable\CalendarioImpositivoController@reabrirTarea')->name('calendario_impositivo_reabrir_tarea');
Route::post('contable/calendario-impositivo/tareas/{id}/aprobar-demora', 'Contable\CalendarioImpositivoController@aprobarDemora')->name('calendario_impositivo_aprobar_demora');
Route::post('contable/calendario-impositivo/tareas/{id}/rechazar-demora', 'Contable\CalendarioImpositivoController@rechazarDemora')->name('calendario_impositivo_rechazar_demora');
Route::post('contable/calendario-impositivo/tareas/{id}/anular', 'Contable\CalendarioImpositivoController@anularTarea')->name('calendario_impositivo_anular_tarea');
Route::post('contable/calendario-impositivo/tareas', 'Contable\CalendarioImpositivoController@guardarTarea')->name('calendario_impositivo_guardar_tarea');
Route::get('contable/calendario-impositivo/cargar', 'Contable\CalendarioImpositivoController@cargar')->name('calendario_impositivo_cargar');
Route::post('contable/calendario-impositivo/importar', 'Contable\CalendarioImpositivoController@importar')->name('calendario_impositivo_importar');
Route::post('contable/calendario-impositivo/confirmar-actualizar', 'Contable\CalendarioImpositivoController@confirmarActualizar')->name('calendario_impositivo_confirmar_actualizar');
Route::delete('contable/calendario-impositivo/cargas/{id}', 'Contable\CalendarioImpositivoController@borrarCarga')->name('calendario_impositivo_borrar_carga');
Route::post('contable/calendario-impositivo/dias', 'Contable\CalendarioImpositivoController@guardarDias')->name('calendario_impositivo_guardar_dias');
Route::post('contable/calendario-impositivo/sp-parametro', 'Contable\CalendarioImpositivoController@guardarSpParametro')->name('calendario_impositivo_guardar_sp');
Route::delete('contable/calendario-impositivo/sp-parametro/{id}', 'Contable\CalendarioImpositivoController@eliminarSpParametro')->name('calendario_impositivo_eliminar_sp');
Route::post('contable/calendario-impositivo/colaboradora', 'Contable\CalendarioImpositivoController@guardarColaboradora')->name('calendario_impositivo_guardar_colaboradora');
Route::get('contable/calendario-impositivo/tablero', 'Contable\CalendarioImpositivoController@tablero')->name('calendario_impositivo_tablero');
Route::get('contable/calendario-impositivo/presencialidad', 'Contable\CalendarioImpositivoController@presencialidad')->name('calendario_impositivo_presencialidad');
Route::post('contable/calendario-impositivo/presencialidad/rangos', 'Contable\CalendarioImpositivoController@guardarPresencialidadRangos')->name('calendario_impositivo_guardar_presencialidad');
Route::get('contable/calendario-impositivo/impuestos', 'Contable\CalendarioImpositivoController@impuestos')->name('calendario_impositivo_impuestos');
Route::get('contable/calendario-impositivo/impuestos/carga-anual', 'Contable\CalendarioImpositivoController@impuestosCargaAnual')->name('calendario_impositivo_impuestos_carga');
Route::post('contable/calendario-impositivo/impuestos/carga-anual', 'Contable\CalendarioImpositivoController@guardarImpuestosCargaAnual')->name('calendario_impositivo_impuestos_carga_guardar');
Route::post('contable/calendario-impositivo/impuestos/concepto', 'Contable\CalendarioImpositivoController@guardarImpuestoConcepto')->name('calendario_impositivo_impuestos_concepto_guardar');
Route::delete('contable/calendario-impositivo/impuestos/concepto/{id}', 'Contable\CalendarioImpositivoController@eliminarImpuestoConcepto')->name('calendario_impositivo_impuestos_concepto_eliminar');
Route::get('contable/calendario-impositivo/impuestos/{nivel}', 'Contable\CalendarioImpositivoController@impuestos')->name('calendario_impositivo_impuestos_nivel')->where('nivel', 'nacional|provincial|municipal');
Route::post('contable/calendario-impositivo/motivo', 'Contable\CalendarioImpositivoController@guardarMotivo')->name('calendario_impositivo_guardar_motivo');
Route::get('contable/calendario-impositivo/exportar', 'Contable\CalendarioImpositivoController@exportar')->name('calendario_impositivo_exportar');

Route::get('contable/mayor-plano-cuenta', 'Contable\MayorPlanoCuentaController@index')->name('mayor_plano_cuenta')->middleware('modo.consulta');
Route::get('contable/listar-mayor-plano-cuenta/{formato}', 'Contable\MayorPlanoCuentaController@exportar')->name('listar_mayor_plano_cuenta')->middleware('modo.consulta');
Route::get('contable/cc-vs-mayor-anita', 'Contable\CcVsMayorAnitaController@index')->name('cc_vs_mayor_anita');
Route::get('contable/listar-cc-vs-mayor-anita/{formato}', 'Contable\CcVsMayorAnitaController@exportar')->name('listar_cc_vs_mayor_anita');
Route::get('contable/sumas-saldos', 'Contable\SumasSaldosController@index')->name('sumas_saldos');
Route::get('contable/listar-sumas-saldos/{formato}', 'Contable\SumasSaldosController@exportar')->name('listar_sumas_saldos');
Route::get('contable/libro-diario', 'Contable\LibroDiarioController@index')->name('libro_diario');
Route::get('contable/listar-libro-diario/{formato}', 'Contable\LibroDiarioController@exportar')->name('listar_libro_diario');
Route::get('contable/libro-diario-agrupacion', 'Contable\LibroDiarioAgrupacionConfigController@index')->name('libro_diario_agrupacion');
Route::put('contable/libro-diario-agrupacion', 'Contable\LibroDiarioAgrupacionConfigController@actualizar')->name('actualizar_libro_diario_agrupacion');
Route::get('contable/movimientos-centro-costo', 'Contable\MovCcostoController@index')->name('movccosto');
Route::get('contable/listar-movimientos-centro-costo/{formato}', 'Contable\MovCcostoController@exportar')->name('listar_movccosto');
Route::get('contable/movimientos-centro-costo/conciliacion', 'Contable\MovCcostoController@conciliacion')->name('movccosto_conciliacion');
Route::get('contable/listar-movimientos-centro-costo-sin-cc/{formato}', 'Contable\MovCcostoController@exportarConciliacion')->name('listar_movccosto_conciliacion');
Route::post('contable/centrocosto/consultagrupocentrocosto', 'Contable\CentrocostoController@consultaGrupoCentrocosto')->name('consulta_grupo_centrocosto');
Route::get('contable/centrocosto/resolvergrupocentrocosto', 'Contable\CentrocostoController@resolverGrupoCentrocosto')->name('resolver_grupo_centrocosto');

Route::get('contable/ajuste-inflacion', 'Contable\AjusteInflacionController@index')->name('ajuste_inflacion');
Route::post('contable/ajuste-inflacion/inicializar', 'Contable\AjusteInflacionController@inicializar')->name('inicializar_ajuste_inflacion');
Route::post('contable/ajuste-inflacion/configuracion', 'Contable\AjusteInflacionController@guardarConfiguracion')->name('configurar_ajuste_inflacion');
Route::post('contable/ajuste-inflacion/cuentas', 'Contable\AjusteInflacionController@agregarCuenta')->name('agregar_cuenta_ajuste_inflacion');
Route::delete('contable/ajuste-inflacion/cuentas/{id}', 'Contable\AjusteInflacionController@quitarCuenta')->name('quitar_cuenta_ajuste_inflacion');
Route::post('contable/ajuste-inflacion/indices', 'Contable\AjusteInflacionController@guardarIndice')->name('guardar_indice_ajuste_inflacion');
Route::post('contable/ajuste-inflacion/indices/importar', 'Contable\AjusteInflacionController@importarIndices')->name('importar_indices_ajuste_inflacion');
Route::post('contable/ajuste-inflacion/simular', 'Contable\AjusteInflacionController@simular')->name('simular_ajuste_inflacion');
Route::post('contable/ajuste-inflacion/{id}/confirmar', 'Contable\AjusteInflacionController@confirmar')->name('confirmar_ajuste_inflacion');
Route::post('contable/ajuste-inflacion/{id}/anular', 'Contable\AjusteInflacionController@anular')->name('anular_ajuste_inflacion');
Route::get('contable/ajuste-inflacion/{id}/papel-trabajo.pdf', 'Contable\AjusteInflacionController@exportarPdf')->name('exportar_pdf_ajuste_inflacion');
Route::get('contable/ajuste-inflacion/{id}/papel-trabajo.csv', 'Contable\AjusteInflacionController@exportarCsv')->name('exportar_csv_ajuste_inflacion');

Route::get('contable/reporte-definible', 'Contable\ReporteDefinibleController@index')->name('reporte_definible');
Route::get('contable/lista-reporte-definible/{formato?}/{busqueda?}', 'Contable\ReporteDefinibleController@listar')->name('lista_reporte_definible');
Route::get('contable/reporte-definible/crear', 'Contable\ReporteDefinibleController@crear')->name('crear_reporte_definible');
Route::post('contable/reporte-definible', 'Contable\ReporteDefinibleController@guardar')->name('guardar_reporte_definible');
Route::post('contable/reporte-definible/importar-anita', 'Contable\ReporteDefinibleController@importarAnita')->name('importar_reporte_definible_anita');
Route::get('contable/reporte-definible/ejecutar/{id?}', 'Contable\ReporteDefinibleController@ejecutar')->name('ejecutar_reporte_definible');
Route::post('contable/reporte-definible/consulta-grupo-ccosto', 'Contable\ReporteDefinibleController@consultaGrupoCcosto')->name('consulta_grupo_ccosto_reporte_definible');
Route::get('contable/reporte-definible/resolver-grupo-ccosto', 'Contable\ReporteDefinibleController@resolverGrupoCcosto')->name('resolver_grupo_ccosto_reporte_definible');
Route::get('contable/listar-reporte-definible/{id}/{formato}', 'Contable\ReporteDefinibleController@exportar')->name('listar_reporte_definible');
Route::get('contable/reporte-definible-conjunto', 'Contable\ReporteDefinibleConjuntoController@index')->name('reporte_definible_conjunto');
Route::get('contable/reporte-definible-conjunto/crear', 'Contable\ReporteDefinibleConjuntoController@crear')->name('crear_reporte_definible_conjunto');
Route::post('contable/reporte-definible-conjunto', 'Contable\ReporteDefinibleConjuntoController@guardar')->name('guardar_reporte_definible_conjunto');
Route::get('contable/reporte-definible-conjunto/{id}/editar', 'Contable\ReporteDefinibleConjuntoController@editar')->name('editar_reporte_definible_conjunto');
Route::put('contable/reporte-definible-conjunto/{id}', 'Contable\ReporteDefinibleConjuntoController@actualizar')->name('actualizar_reporte_definible_conjunto');
Route::delete('contable/reporte-definible-conjunto/{id}', 'Contable\ReporteDefinibleConjuntoController@eliminar')->name('eliminar_reporte_definible_conjunto');
Route::post('contable/reporte-definible-conjunto/{id}/cuentas', 'Contable\ReporteDefinibleConjuntoController@guardarCuenta')->name('guardar_cuenta_reporte_definible_conjunto');
Route::delete('contable/reporte-definible-conjunto/{id}/cuentas/{cuentaId}', 'Contable\ReporteDefinibleConjuntoController@eliminarCuenta')->name('eliminar_cuenta_reporte_definible_conjunto');
Route::get('contable/reporte-definible/{id}/preview', 'Contable\ReporteDefinibleController@preview')->name('preview_reporte_definible');
Route::get('contable/reporte-definible/{id}/paridad-anita', 'Contable\ReporteDefinibleController@paridadAnita')->name('paridad_anita_reporte_definible')->middleware('modo.consulta');
Route::get('contable/listar-paridad-reporte-definible/{id}/{formato?}', 'Contable\ReporteDefinibleController@exportarParidadAnita')->name('listar_paridad_reporte_definible');
Route::get('contable/reporte-definible/{id}/drill', 'Contable\ReporteDefinibleController@drillJson')->name('drill_reporte_definible');
Route::post('contable/reporte-definible/{id}/publicar-resultado', 'Contable\ReporteDefinibleController@publicarResultado')->name('publicar_resultado_reporte_definible');
Route::get('contable/reporte-definible/{id}/publicaciones', 'Contable\ReporteDefinibleController@publicaciones')->name('publicaciones_reporte_definible')->middleware('modo.consulta');
Route::get('contable/reporte-definible/{id}/publicaciones/{publicacionId}', 'Contable\ReporteDefinibleController@verPublicacion')->name('ver_publicacion_reporte_definible')->middleware('modo.consulta');
Route::post('contable/reporte-definible/{id}/publicar-version', 'Contable\ReporteDefinibleController@publicarVersion')->name('publicar_version_reporte_definible');
Route::post('contable/reporte-definible/{id}/restaurar-version/{versionId}', 'Contable\ReporteDefinibleController@restaurarVersion')->name('restaurar_version_reporte_definible');
Route::post('contable/reporte-definible/desde-plantilla', 'Contable\ReporteDefinibleController@crearDesdePlantilla')->name('crear_desde_plantilla_reporte_definible');
Route::get('contable/reporte-definible/{id}/editar', 'Contable\ReporteDefinibleController@editar')->name('editar_reporte_definible')->middleware('modo.consulta');
Route::put('contable/reporte-definible/{id}', 'Contable\ReporteDefinibleController@actualizar')->name('actualizar_reporte_definible');
Route::delete('contable/reporte-definible/{id}', 'Contable\ReporteDefinibleController@eliminar')->name('eliminar_reporte_definible');
Route::post('contable/reporte-definible/{id}/copiar', 'Contable\ReporteDefinibleController@copiar')->name('copiar_reporte_definible');
Route::post('contable/reporte-definible/{id}/rubros', 'Contable\ReporteDefinibleController@guardarRubro')->name('guardar_rubro_reporte_definible');
Route::put('contable/reporte-definible/{id}/rubros/{rubroId}', 'Contable\ReporteDefinibleController@actualizarRubro')->name('actualizar_rubro_reporte_definible');
Route::delete('contable/reporte-definible/{id}/rubros/{rubroId}', 'Contable\ReporteDefinibleController@eliminarRubro')->name('eliminar_rubro_reporte_definible');
Route::post('contable/reporte-definible/{id}/rubros/{rubroId}/cuentas', 'Contable\ReporteDefinibleController@guardarCuenta')->name('guardar_cuenta_reporte_definible');
Route::delete('contable/reporte-definible/{id}/cuentas/{cuentaId}', 'Contable\ReporteDefinibleController@eliminarCuenta')->name('eliminar_cuenta_reporte_definible');
Route::get('contable/reporte-definible/{id}/estructura', 'Contable\ReporteDefinibleController@estructuraJson')->name('estructura_reporte_definible');
Route::get('contable/reporte-definible/{id}/rubros/{rubroId}/cuentas', 'Contable\ReporteDefinibleController@cuentasRubroJson')->name('cuentas_rubro_reporte_definible');
Route::get('contable/reporte-definible/{id}/layouts', 'Contable\ReporteDefinibleController@layoutsJson')->name('layouts_reporte_definible');
Route::post('contable/reporte-definible/{id}/layouts/clonar', 'Contable\ReporteDefinibleController@clonarLayout')->name('clonar_layout_reporte_definible');
Route::post('contable/reporte-definible/{id}/layouts', 'Contable\ReporteDefinibleController@crearLayout')->name('crear_layout_reporte_definible');
Route::put('contable/reporte-definible/{id}/layouts/{layoutId}', 'Contable\ReporteDefinibleController@actualizarLayout')->name('actualizar_layout_reporte_definible');
Route::delete('contable/reporte-definible/{id}/layouts/{layoutId}', 'Contable\ReporteDefinibleController@eliminarLayout')->name('eliminar_layout_reporte_definible');
Route::post('contable/reporte-definible/{id}/layouts/{layoutId}/default', 'Contable\ReporteDefinibleController@marcarLayoutDefault')->name('default_layout_reporte_definible');
Route::post('contable/reporte-definible/{id}/layouts/{layoutId}/columnas', 'Contable\ReporteDefinibleController@agregarColumnaLayout')->name('guardar_columna_layout_reporte_definible');
Route::put('contable/reporte-definible/{id}/layouts/{layoutId}/columnas/{columnaId}', 'Contable\ReporteDefinibleController@actualizarColumnaLayout')->name('actualizar_columna_layout_reporte_definible');
Route::delete('contable/reporte-definible/{id}/layouts/{layoutId}/columnas/{columnaId}', 'Contable\ReporteDefinibleController@eliminarColumnaLayout')->name('eliminar_columna_layout_reporte_definible');
Route::post('contable/reporte-definible/{id}/layouts/{layoutId}/reordenar', 'Contable\ReporteDefinibleController@reordenarColumnasLayout')->name('reordenar_columnas_layout_reporte_definible');
Route::get('contable/reporte-definible/{id}/eli-reglas', 'Contable\ReporteDefinibleController@eliReglasJson')->name('eli_reglas_reporte_definible');
Route::post('contable/reporte-definible/{id}/eli-reglas', 'Contable\ReporteDefinibleController@guardarEliRegla')->name('guardar_eli_regla_reporte_definible');
Route::put('contable/reporte-definible/{id}/eli-reglas/{reglaId}', 'Contable\ReporteDefinibleController@actualizarEliRegla')->name('actualizar_eli_regla_reporte_definible');
Route::delete('contable/reporte-definible/{id}/eli-reglas/{reglaId}', 'Contable\ReporteDefinibleController@eliminarEliRegla')->name('eliminar_eli_regla_reporte_definible');
Route::post('contable/reporte-definible/{id}/participaciones', 'Contable\ReporteDefinibleController@guardarParticipacion')->name('guardar_participacion_reporte_definible');
Route::delete('contable/reporte-definible/{id}/participaciones/{partId}', 'Contable\ReporteDefinibleController@eliminarParticipacion')->name('eliminar_participacion_reporte_definible');
Route::get('contable/reporte-definible/{id}/diff-version', 'Contable\ReporteDefinibleController@diffVersion')->name('diff_version_reporte_definible');
Route::post('contable/reporte-definible/{id}/accesos', 'Contable\ReporteDefinibleController@syncAccesos')->name('sync_accesos_reporte_definible');
Route::get('contable/reporte-definible/{id}/variantes', 'Contable\ReporteDefinibleController@variantesJson')->name('variantes_reporte_definible');
Route::post('contable/reporte-definible/{id}/variantes', 'Contable\ReporteDefinibleController@guardarVariante')->name('guardar_variante_reporte_definible');
Route::delete('contable/reporte-definible/{id}/variantes/{varianteId}', 'Contable\ReporteDefinibleController@eliminarVariante')->name('eliminar_variante_reporte_definible');
Route::get('contable/reporte-definible/{id}/suscripciones', 'Contable\ReporteDefinibleController@suscripcionesJson')->name('suscripciones_reporte_definible');
Route::post('contable/reporte-definible/{id}/suscripciones', 'Contable\ReporteDefinibleController@guardarSuscripcion')->name('guardar_suscripcion_reporte_definible');
Route::put('contable/reporte-definible/{id}/suscripciones/{suscripcionId}', 'Contable\ReporteDefinibleController@actualizarSuscripcion')->name('actualizar_suscripcion_reporte_definible');
Route::delete('contable/reporte-definible/{id}/suscripciones/{suscripcionId}', 'Contable\ReporteDefinibleController@eliminarSuscripcion')->name('eliminar_suscripcion_reporte_definible');
Route::post('contable/reporte-definible/{id}/suscripciones/{suscripcionId}/probar', 'Contable\ReporteDefinibleController@probarSuscripcion')->name('probar_suscripcion_reporte_definible');
Route::get('contable/reporte-definible/{id}/alertas', 'Contable\ReporteDefinibleController@alertasJson')->name('alertas_reporte_definible');
Route::post('contable/reporte-definible/{id}/alertas', 'Contable\ReporteDefinibleController@guardarAlerta')->name('guardar_alerta_reporte_definible');
Route::put('contable/reporte-definible/{id}/alertas/{alertaId}', 'Contable\ReporteDefinibleController@actualizarAlerta')->name('actualizar_alerta_reporte_definible');
Route::delete('contable/reporte-definible/{id}/alertas/{alertaId}', 'Contable\ReporteDefinibleController@eliminarAlerta')->name('eliminar_alerta_reporte_definible');
Route::get('contable/reporte-definible/{id}/notas', 'Contable\ReporteDefinibleController@notasJson')->name('notas_reporte_definible');
Route::post('contable/reporte-definible/{id}/notas', 'Contable\ReporteDefinibleController@guardarNota')->name('guardar_nota_reporte_definible');
Route::put('contable/reporte-definible/{id}/notas/{notaId}', 'Contable\ReporteDefinibleController@actualizarNota')->name('actualizar_nota_reporte_definible');
Route::delete('contable/reporte-definible/{id}/notas/{notaId}', 'Contable\ReporteDefinibleController@eliminarNota')->name('eliminar_nota_reporte_definible');
Route::get('contable/reporte-definible/{id}/notas/{notaId}/historial', 'Contable\ReporteDefinibleController@historialNota')->name('historial_nota_reporte_definible');
Route::get('contable/reporte-definible/{id}/validar', 'Contable\ReporteDefinibleController@validarJson')->name('validar_reporte_definible');
Route::post('contable/reporte-definible/{id}/cobertura/agregar-cuentas', 'Contable\ReporteDefinibleController@agregarCuentasCobertura')->name('agregar_cuentas_cobertura_reporte_definible');

Route::get('contable/cuentas-automaticas', 'Contable\ContabilidadCuentaAutomaticaController@index')->name('cuentas_automaticas_contables');
Route::put('contable/cuentas-automaticas', 'Contable\ContabilidadCuentaAutomaticaController@actualizar')->name('actualizar_cuentas_automaticas_contables');

Route::get('contable/conciliacion-bancaria', 'Contable\ConciliacionBancariaController@index')->name('conciliacion_bancaria');
Route::get('contable/conciliacion-bancaria/manual', 'Contable\ConciliacionBancariaController@manual')->name('conciliacion_bancaria_manual');
Route::get('contable/conciliacion-bancaria/manual/exportar', 'Contable\ConciliacionBancariaController@exportarManual')->name('conciliacion_bancaria_manual_exportar');
Route::get('contable/conciliacion-bancaria/manual/exportar-conciliado', 'Contable\ConciliacionBancariaController@exportarConciliado')->name('conciliacion_bancaria_manual_exportar_conciliado');
Route::get('contable/conciliacion-bancaria-tablero', 'Contable\ConciliacionBancariaTableroController@index')->name('conciliacion_bancaria_tablero');
Route::get('contable/listar-conciliacion-bancaria-tablero/{formato}', 'Contable\ConciliacionBancariaTableroController@exportar')->name('listar_conciliacion_bancaria_tablero');
Route::get('contable/conciliacion-bancaria-aging', 'Contable\ConciliacionBancariaAgingController@index')->name('conciliacion_bancaria_aging');
Route::get('contable/listar-conciliacion-bancaria-aging/{formato}', 'Contable\ConciliacionBancariaAgingController@exportar')->name('listar_conciliacion_bancaria_aging');
Route::get('contable/conciliacion-bancaria-sin-conciliar', 'Contable\ConciliacionBancariaSinConciliarController@index')->name('conciliacion_bancaria_sin_conciliar');
Route::get('contable/listar-conciliacion-bancaria-sin-conciliar/{formato}', 'Contable\ConciliacionBancariaSinConciliarController@exportar')->name('listar_conciliacion_bancaria_sin_conciliar');
Route::get('contable/conciliacion-bancaria-excepciones', 'Contable\ConciliacionBancariaExcepcionController@index')->name('conciliacion_bancaria_excepciones');
Route::post('contable/conciliacion-bancaria-excepciones/asignar', 'Contable\ConciliacionBancariaExcepcionController@asignar')->name('conciliacion_bancaria_excepciones_asignar');
Route::post('contable/conciliacion-bancaria-excepciones/resolver', 'Contable\ConciliacionBancariaExcepcionController@resolver')->name('conciliacion_bancaria_excepciones_resolver');
Route::get('contable/configuracion-conciliacion-bancaria', 'Contable\ConfiguracionConciliacionBancariaController@editar')->name('configuracion_conciliacion_bancaria');
Route::put('contable/configuracion-conciliacion-bancaria', 'Contable\ConfiguracionConciliacionBancariaController@actualizar')->name('actualizar_configuracion_conciliacion_bancaria');
Route::get('contable/conciliacion-bancaria/api/enganche-cuentacaja', 'Contable\ConciliacionBancariaController@apiEngancheCuentacaja')->name('conciliacion_bancaria_api_enganche');
Route::get('contable/conciliacion-bancaria/api/cuentacaja-por-codigo/{codigo}', 'Contable\ConciliacionBancariaController@apiCuentacajaPorCodigo')->name('conciliacion_bancaria_api_cuentacaja_por_codigo');
Route::get('contable/conciliacion-bancaria/api/tablero', 'Contable\ConciliacionBancariaController@apiTablero')->name('conciliacion_bancaria_api_tablero');
Route::post('contable/conciliacion-bancaria/api/sincronizar-dia', 'Contable\ConciliacionBancariaController@apiSincronizarDia')->name('conciliacion_bancaria_api_sincronizar_dia');
Route::post('contable/conciliacion-bancaria/api/conciliar', 'Contable\ConciliacionBancariaController@apiConciliar')->name('conciliacion_bancaria_api_conciliar');
Route::post('contable/conciliacion-bancaria/api/desconciliar', 'Contable\ConciliacionBancariaController@apiDesconciliar')->name('conciliacion_bancaria_api_desconciliar');
Route::post('contable/conciliacion-bancaria/api/guardar-modo', 'Contable\ConciliacionBancariaController@apiGuardarModo')->name('conciliacion_bancaria_api_guardar_modo');
Route::post('contable/conciliacion-bancaria/api/importar-extracto', 'Contable\ConciliacionBancariaController@apiImportarExtracto')->name('conciliacion_bancaria_api_importar_extracto');
Route::post('contable/conciliacion-bancaria/api/alinear-excel', 'Contable\ConciliacionBancariaController@apiAlinearExcel')->name('conciliacion_bancaria_api_alinear_excel');
Route::post('contable/conciliacion-bancaria/api/cerrar-periodo', 'Contable\ConciliacionBancariaController@apiCerrarPeriodo')->name('conciliacion_bancaria_api_cerrar_periodo');
Route::post('contable/conciliacion-bancaria/api/reabrir-periodo', 'Contable\ConciliacionBancariaController@apiReabrirPeriodo')->name('conciliacion_bancaria_api_reabrir_periodo');
Route::post('contable/conciliacion-bancaria/api/aprobar-periodo', 'Contable\ConciliacionBancariaController@apiAprobarPeriodo')->name('conciliacion_bancaria_api_aprobar_periodo');
Route::post('contable/conciliacion-bancaria/api/adjuntar-evidencia', 'Contable\ConciliacionBancariaController@apiAdjuntarEvidencia')->name('conciliacion_bancaria_api_adjuntar_evidencia');
Route::get('contable/conciliacion-bancaria/api/listar-evidencia', 'Contable\ConciliacionBancariaController@apiListarEvidencia')->name('conciliacion_bancaria_api_listar_evidencia');
Route::get('contable/conciliacion-bancaria/api/descargar-evidencia/{archivoId}', 'Contable\ConciliacionBancariaController@apiDescargarEvidencia')->name('conciliacion_bancaria_api_descargar_evidencia');
Route::get('contable/conciliacion-bancaria/api/forecast', 'Contable\ConciliacionBancariaController@apiForecast')->name('conciliacion_bancaria_api_forecast');
Route::post('contable/conciliacion-bancaria/api/generar-gastos', 'Contable\ConciliacionBancariaController@apiGenerarGastos')->name('conciliacion_bancaria_api_generar_gastos');
Route::get('contable/exportar-conciliacion-bancaria/{formato}', 'Contable\ConciliacionBancariaController@exportar')->name('exportar_conciliacion_bancaria');

Route::get('contable/cierre-rendiciones-estacionamiento', 'Contable\CierreRendicionEstacionamientoController@index')->name('cierre_rendicion_estacionamiento_contable');
Route::get('contable/cierre-rendiciones-estacionamiento/conciliacion-flash', 'Contable\CierreRendicionEstacionamientoController@conciliacionFlash')->name('cierre_rendicion_estacionamiento_conciliacion_flash');
Route::get('contable/cierre-rendiciones-estacionamiento/diario-puntoventa', 'Contable\CierreRendicionEstacionamientoController@diarioPuntoventa')->name('cierre_rendicion_estacionamiento_diario_puntoventa');
Route::get('contable/listar-cierre-rendiciones-estacionamiento-conciliacion-flash/{formato?}', 'Contable\CierreRendicionEstacionamientoController@listarConciliacionFlash')->name('listar_cierre_rendicion_estacionamiento_conciliacion_flash');
Route::get('contable/listar-cierre-rendiciones-estacionamiento-diario-puntoventa/{formato?}', 'Contable\CierreRendicionEstacionamientoController@listarDiarioPuntoventa')->name('listar_cierre_rendicion_estacionamiento_diario_puntoventa');
Route::get('contable/listar-cierre-rendiciones-estacionamiento/{formato?}/{busqueda?}', 'Contable\CierreRendicionEstacionamientoController@listar')->name('listar_cierre_rendicion_estacionamiento_contable');
Route::post('contable/cierre-rendiciones-estacionamiento/api/preview-asiento', 'Contable\CierreRendicionEstacionamientoController@apiPreviewAsiento')->name('api_cierre_rendicion_estacionamiento_preview');
Route::get('contable/cierre-rendiciones-estacionamiento/api/pendientes-cierre', 'Contable\CierreRendicionEstacionamientoController@apiPendientesCierre')->name('api_cierre_rendicion_estacionamiento_pendientes');
Route::post('contable/cierre-rendiciones-estacionamiento/api/preview-cierre-rango', 'Contable\CierreRendicionEstacionamientoController@apiPreviewCierreRango')->name('api_cierre_rendicion_estacionamiento_preview_rango');
Route::post('contable/cierre-rendiciones-estacionamiento/api/ejecutar-cierre', 'Contable\CierreRendicionEstacionamientoController@apiEjecutarCierre')->name('api_cierre_rendicion_estacionamiento_ejecutar');
Route::post('contable/cierre-rendiciones-estacionamiento/api/ejecutar-cierre-rango', 'Contable\CierreRendicionEstacionamientoController@apiEjecutarCierreRango')->name('api_cierre_rendicion_estacionamiento_ejecutar_rango');
Route::post('contable/cierre-rendiciones-estacionamiento/api/ejecutar-cierre-jornada', 'Contable\CierreRendicionEstacionamientoController@apiEjecutarCierreJornada')->name('api_cierre_rendicion_estacionamiento_ejecutar_jornada');
Route::post('contable/cierre-rendiciones-estacionamiento/api/anular-cierre', 'Contable\CierreRendicionEstacionamientoController@apiAnularCierre')->name('api_cierre_rendicion_estacionamiento_anular');

Route::get('contable/cierres-turno-gastronomia', 'Contable\CierreTurnoGastronomiaContableController@index')->name('cierres_turno_gastronomia_contable');
Route::get('contable/cierres-turno-gastronomia/conciliacion', 'Contable\CierreTurnoGastronomiaContableController@conciliacion')->name('cierres_turno_gastronomia_contable_conciliacion');
Route::get('contable/cierres-turno-gastronomia/diario-puntoventa', 'Contable\CierreTurnoGastronomiaContableController@diarioPuntoventa')->name('cierres_turno_gastronomia_contable_diario_puntoventa');
Route::get('contable/listar-cierres-turno-gastronomia-conciliacion/{formato?}', 'Contable\CierreTurnoGastronomiaContableController@listarConciliacion')->name('listar_cierres_turno_gastronomia_contable_conciliacion');
Route::get('contable/listar-cierres-turno-gastronomia-diario-puntoventa/{formato?}', 'Contable\CierreTurnoGastronomiaContableController@listarDiarioPuntoventa')->name('listar_cierres_turno_gastronomia_contable_diario_puntoventa');
Route::get('contable/listar-cierres-turno-gastronomia/{formato?}/{busqueda?}', 'Contable\CierreTurnoGastronomiaContableController@listar')->name('listar_cierres_turno_gastronomia_contable');
Route::get('contable/cierres-turno-gastronomia/cierre/{id}/comprobante', 'Contable\CierreTurnoGastronomiaContableController@comprobanteCierre')->name('cierres_turno_gastronomia_contable_comprobante_cierre');
Route::get('contable/cierres-turno-gastronomia/parcial/{id}/comprobante', 'Contable\CierreTurnoGastronomiaContableController@comprobanteParcial')->name('cierres_turno_gastronomia_contable_comprobante_parcial');

Route::get('contable/cierre-rendiciones-bingo', 'Contable\CierreRendicionBingoController@index')->name('cierre_rendicion_bingo_contable');
Route::get('contable/cierre-rendiciones-bingo/conciliacion-flash', 'Contable\CierreRendicionBingoController@conciliacionFlash')->name('cierre_rendicion_bingo_conciliacion_flash');
Route::get('contable/listar-cierre-rendiciones-bingo-conciliacion-flash/{formato?}', 'Contable\CierreRendicionBingoController@listarConciliacionFlash')->name('listar_cierre_rendicion_bingo_conciliacion_flash');
Route::get('contable/listar-cierre-rendiciones-bingo/{formato?}/{busqueda?}', 'Contable\CierreRendicionBingoController@listar')->name('listar_cierre_rendicion_bingo_contable');
Route::get('contable/cierre-rendiciones-bingo/api/pendientes-cierre', 'Contable\CierreRendicionBingoController@apiPendientesCierre')->name('api_cierre_rendicion_bingo_pendientes');
Route::post('contable/cierre-rendiciones-bingo/api/preview-asiento', 'Contable\CierreRendicionBingoController@apiPreviewAsiento')->name('api_cierre_rendicion_bingo_preview');
Route::post('contable/cierre-rendiciones-bingo/api/preview-cierre-rango', 'Contable\CierreRendicionBingoController@apiPreviewCierreRango')->name('api_cierre_rendicion_bingo_preview_rango');
Route::post('contable/cierre-rendiciones-bingo/api/ejecutar-cierre', 'Contable\CierreRendicionBingoController@apiEjecutarCierre')->name('api_cierre_rendicion_bingo_ejecutar');
Route::post('contable/cierre-rendiciones-bingo/api/ejecutar-cierre-rango', 'Contable\CierreRendicionBingoController@apiEjecutarCierreRango')->name('api_cierre_rendicion_bingo_ejecutar_rango');
Route::post('contable/cierre-rendiciones-bingo/api/anular-cierre', 'Contable\CierreRendicionBingoController@apiAnularCierre')->name('api_cierre_rendicion_bingo_anular');
Route::post('contable/cierre-rendiciones-bingo/api/preview-anular-rango', 'Contable\CierreRendicionBingoController@apiPreviewAnularCierreRango')->name('api_cierre_rendicion_bingo_preview_anular_rango');
Route::post('contable/cierre-rendiciones-bingo/api/anular-cierre-rango', 'Contable\CierreRendicionBingoController@apiAnularCierreRango')->name('api_cierre_rendicion_bingo_anular_rango');

Route::get('contable/cierre-rendiciones-maquina', 'Contable\CierreRendicionMaquinaController@index')->name('cierre_rendicion_maquina_contable');
Route::get('contable/cierre-rendiciones-maquina/conciliacion-flash', 'Contable\CierreRendicionMaquinaController@conciliacionFlash')->name('cierre_rendicion_maquina_conciliacion_flash');
Route::get('contable/cierre-rendiciones-maquina/venta-listado', 'Contable\CierreRendicionMaquinaController@ventaListado')->name('cierre_rendicion_maquina_venta_listado');
Route::get('contable/cierre-rendiciones-maquina/asientos-mes', 'Contable\CierreRendicionMaquinaController@asientosMes')->name('cierre_rendicion_maquina_asientos_mes');
Route::get('contable/listar-cierre-rendiciones-maquina-conciliacion-flash/{formato?}', 'Contable\CierreRendicionMaquinaController@listarConciliacionFlash')->name('listar_cierre_rendicion_maquina_conciliacion_flash');
Route::get('contable/listar-cierre-rendiciones-maquina-venta-listado/{formato?}', 'Contable\CierreRendicionMaquinaController@listarVentaListado')->name('listar_cierre_rendicion_maquina_venta_listado');
Route::get('contable/listar-cierre-rendiciones-maquina-asientos-mes/{formato?}', 'Contable\CierreRendicionMaquinaController@listarAsientosMes')->name('listar_cierre_rendicion_maquina_asientos_mes');
Route::get('contable/listar-cierre-rendiciones-maquina/{formato?}/{busqueda?}', 'Contable\CierreRendicionMaquinaController@listar')->name('listar_cierre_rendicion_maquina_contable');
Route::get('contable/cierre-rendiciones-maquina/api/pendientes-cierre', 'Contable\CierreRendicionMaquinaController@apiPendientesCierre')->name('api_cierre_rendicion_maquina_pendientes');
Route::post('contable/cierre-rendiciones-maquina/api/preview-asiento', 'Contable\CierreRendicionMaquinaController@apiPreviewAsiento')->name('api_cierre_rendicion_maquina_preview');
Route::post('contable/cierre-rendiciones-maquina/api/preview-cierre-rango', 'Contable\CierreRendicionMaquinaController@apiPreviewCierreRango')->name('api_cierre_rendicion_maquina_preview_rango');
Route::post('contable/cierre-rendiciones-maquina/api/ejecutar-cierre', 'Contable\CierreRendicionMaquinaController@apiEjecutarCierre')->name('api_cierre_rendicion_maquina_ejecutar');
Route::post('contable/cierre-rendiciones-maquina/api/ejecutar-cierre-rango', 'Contable\CierreRendicionMaquinaController@apiEjecutarCierreRango')->name('api_cierre_rendicion_maquina_ejecutar_rango');
Route::post('contable/cierre-rendiciones-maquina/api/anular-cierre', 'Contable\CierreRendicionMaquinaController@apiAnularCierre')->name('api_cierre_rendicion_maquina_anular');

Route::get('contable/cierre-rendiciones-maquinavending', 'Contable\CierreRendicionMaquinavendingController@index')->name('cierre_rendicion_maquinavending_contable');
Route::get('contable/cierre-rendiciones-maquinavending/conciliacion-flash', 'Contable\CierreRendicionMaquinavendingController@conciliacionFlash')->name('cierre_rendicion_maquinavending_conciliacion_flash');
Route::get('contable/cierre-rendiciones-maquinavending/diario-puntoventa', 'Contable\CierreRendicionMaquinavendingController@diarioPuntoventa')->name('cierre_rendicion_maquinavending_diario_puntoventa');
Route::get('contable/listar-cierre-rendiciones-maquinavending-conciliacion-flash/{formato?}', 'Contable\CierreRendicionMaquinavendingController@listarConciliacionFlash')->name('listar_cierre_rendicion_maquinavending_conciliacion_flash');
Route::get('contable/listar-cierre-rendiciones-maquinavending-diario-puntoventa/{formato?}', 'Contable\CierreRendicionMaquinavendingController@listarDiarioPuntoventa')->name('listar_cierre_rendicion_maquinavending_diario_puntoventa');
Route::get('contable/listar-cierre-rendiciones-maquinavending/{formato?}/{busqueda?}', 'Contable\CierreRendicionMaquinavendingController@listar')->name('listar_cierre_rendicion_maquinavending_contable');
Route::post('contable/cierre-rendiciones-maquinavending/api/preview-asiento', 'Contable\CierreRendicionMaquinavendingController@apiPreviewAsiento')->name('api_cierre_rendicion_maquinavending_preview');
Route::get('contable/cierre-rendiciones-maquinavending/api/pendientes-cierre', 'Contable\CierreRendicionMaquinavendingController@apiPendientesCierre')->name('api_cierre_rendicion_maquinavending_pendientes');
Route::post('contable/cierre-rendiciones-maquinavending/api/preview-cierre-rango', 'Contable\CierreRendicionMaquinavendingController@apiPreviewCierreRango')->name('api_cierre_rendicion_maquinavending_preview_rango');
Route::post('contable/cierre-rendiciones-maquinavending/api/ejecutar-cierre', 'Contable\CierreRendicionMaquinavendingController@apiEjecutarCierre')->name('api_cierre_rendicion_maquinavending_ejecutar');
Route::post('contable/cierre-rendiciones-maquinavending/api/ejecutar-cierre-rango', 'Contable\CierreRendicionMaquinavendingController@apiEjecutarCierreRango')->name('api_cierre_rendicion_maquinavending_ejecutar_rango');
Route::post('contable/cierre-rendiciones-maquinavending/api/ejecutar-cierre-jornada', 'Contable\CierreRendicionMaquinavendingController@apiEjecutarCierreJornada')->name('api_cierre_rendicion_maquinavending_ejecutar_jornada');
Route::post('contable/cierre-rendiciones-maquinavending/api/anular-cierre', 'Contable\CierreRendicionMaquinavendingController@apiAnularCierre')->name('api_cierre_rendicion_maquinavending_anular');

Route::get('contable/cierre-periodo', 'Contable\PeriodoCierreContableController@index')->name('cierre_periodo_contable');
Route::get('contable/cierre-periodo/validar-fecha', 'Contable\PeriodoCierreContableController@validarFecha')->name('validar_fecha_cierre_periodo_contable');
Route::post('contable/cierre-periodo/cerrar', 'Contable\PeriodoCierreContableController@cerrar')->name('ejecutar_cierre_periodo_contable');
Route::post('contable/cierre-periodo/cerrar-todos', 'Contable\PeriodoCierreContableController@cerrarTodosAhora')->name('cerrar_todos_cierre_periodo_contable');
Route::post('contable/cierre-periodo/borrar-ultimo', 'Contable\PeriodoCierreContableController@borrarUltimo')->name('borrar_ultimo_cierre_periodo_contable');
Route::post('contable/cierre-periodo/programar', 'Contable\PeriodoCierreContableController@programar')->name('programar_cierre_periodo_contable');
Route::post('contable/cierre-periodo/programar-todos', 'Contable\PeriodoCierreContableController@programarTodos')->name('programar_todos_cierre_periodo_contable');
Route::post('contable/cierre-periodo/ejecutar-pendientes', 'Contable\PeriodoCierreContableController@ejecutarPendientesMes')->name('ejecutar_pendientes_cierre_periodo_contable');
Route::post('contable/cierre-periodo/programado/{id}/ejecutar', 'Contable\PeriodoCierreContableController@ejecutarProgramado')->name('ejecutar_programado_cierre_periodo_contable');
Route::post('contable/cierre-periodo/programado/{id}/cancelar', 'Contable\PeriodoCierreContableController@cancelarProgramado')->name('cancelar_programado_cierre_periodo_contable');

Route::get('contable/manual-cuentas', 'Contable\ManualCuentasProcedimientoController@index')
    ->middleware('auth')
    ->name('manual_cuentas_procedimiento');

Route::get('contable/manual', 'Contable\ManualContableController@index')->name('manual_contable');
Route::get('contable/manual/descargar-pdf', 'Contable\ManualContableController@descargarPdf')->name('manual_contable_pdf');
Route::get('contable/manual/descargar-word', 'Contable\ManualContableController@descargarWord')->name('manual_contable_word');

Route::get('contable/manual-conciliacion-bancaria', 'Contable\ManualConciliacionBancariaController@index')->name('manual_conciliacion_bancaria');
Route::get('contable/manual-conciliacion-bancaria/descargar-pdf', 'Contable\ManualConciliacionBancariaController@descargarPdf')->name('manual_conciliacion_bancaria_pdf');
Route::get('contable/manual-conciliacion-bancaria/descargar-word', 'Contable\ManualConciliacionBancariaController@descargarWord')->name('manual_conciliacion_bancaria_word');

Route::get('contable/manual-cierres-rendiciones', 'Contable\ManualCierresRendicionesController@index')->name('manual_cierres_rendiciones');
Route::get('contable/manual-cierres-rendiciones/descargar-pdf', 'Contable\ManualCierresRendicionesController@descargarPdf')->name('manual_cierres_rendiciones_pdf');
Route::get('contable/manual-cierres-rendiciones/descargar-word', 'Contable\ManualCierresRendicionesController@descargarWord')->name('manual_cierres_rendiciones_word');

Route::get('contable/reporte-definible/manual', 'Contable\ManualReporteDefinibleController@index')->name('manual_reporte_definible');
Route::get('contable/reporte-definible/manual/descargar-pdf', 'Contable\ManualReporteDefinibleController@descargarPdf')->name('manual_reporte_definible_pdf');
Route::get('contable/reporte-definible/manual/descargar-word', 'Contable\ManualReporteDefinibleController@descargarWord')->name('manual_reporte_definible_word');

Route::get('contable/apertura-periodo', 'Contable\AperturaPeriodoContableController@index')->name('apertura_periodo_contable');
Route::post('contable/apertura-periodo/solicitar', 'Contable\AperturaPeriodoContableController@solicitar')->name('solicitar_apertura_periodo_contable');
Route::post('contable/apertura-periodo/{id}/aprobar', 'Contable\AperturaPeriodoContableController@aprobar')->name('aprobar_apertura_periodo_contable');
Route::get('contable/apertura-periodo/{id}/habilitar', 'Contable\AperturaPeriodoContableController@habilitarDesdeAviso')->name('habilitar_apertura_periodo_contable_desde_aviso');
Route::post('contable/apertura-periodo/{id}/rechazar', 'Contable\AperturaPeriodoContableController@rechazar')->name('rechazar_apertura_periodo_contable');
Route::post('contable/apertura-periodo/{id}/revocar', 'Contable\AperturaPeriodoContableController@revocar')->name('revocar_apertura_periodo_contable');

/*
* Aprobación de asientos contables (cuentas no autorizadas)
*/
Route::get('contable/aprobacion-asientos', 'Contable\AsientoAprobacionController@index')->name('aprobacion_asientos');
Route::get('contable/aprobacion-asientos/{id}', 'Contable\AsientoAprobacionController@ver')->name('ver_aprobacion_asiento');
Route::post('contable/aprobacion-asientos/{id}/aprobar', 'Contable\AsientoAprobacionController@aprobar')->name('aprobar_asiento_pendiente');
Route::post('contable/aprobacion-asientos/{id}/rechazar', 'Contable\AsientoAprobacionController@rechazar')->name('rechazar_asiento_pendiente');
Route::get('contable/configuracion-asiento', 'Contable\ConfiguracionAsientoContableController@index')->name('configuracion_asiento_contable');
Route::put('contable/configuracion-asiento', 'Contable\ConfiguracionAsientoContableController@actualizar')->name('actualizar_configuracion_asiento_contable');
Route::post('contable/asiento/validar-cuentas-usuario', 'Contable\AsientoController@validarCuentasUsuario')->name('validar_cuentas_asiento_usuario');

Route::get('contable/asiento/publico/{token}/aprobar', 'Contable\AsientoAprobacionController@aprobarPublico')->name('asiento_aprobar_publico');
Route::match(['get', 'post'], 'contable/asiento/publico/{token}/rechazar', 'Contable\AsientoAprobacionController@rechazarPublico')->name('asiento_rechazar_publico');
Route::get('contable/asiento/publico/{token}/ver', 'Contable\AsientoAprobacionController@verPublico')->name('asiento_ver_publico');

/*
* Cuentas contables por usuario
*/

Route::get('contable/usuario_cuentacontable', 'Contable\Usuario_CuentacontableController@index')->name('usuario_cuentacontable');
Route::get('contable/usuario_cuentacontable/{id}/editar', 'Contable\Usuario_CuentacontableController@editar')->name('editar_usuario_cuentacontable');
Route::put('contable/actualizar_usuario_cuentacontable', 'Contable\Usuario_CuentacontableController@actualizar')->name('actualizar_usuario_cuentacontable');
Route::delete('contable/usuario_cuentacontable/{id}', 'Contable\Usuario_CuentacontableController@eliminar')->name('eliminar_usuario_cuentacontable');

/*
 * Productos
 */

Route::get('stock/producto/{id}', 'Stock\ArticuloFerliController@consultaProducto')->name('consultar_producto');

Route::get('stock/products', 'Stock\ArticuloFerliController@index')->name('products.index');
Route::post('stock/products/workbench/vista', 'Stock\ArticuloFerliController@guardarVistaListado')->name('guardar_vista_listado_producto_ferli');
Route::delete('stock/products/workbench/vista/{id}', 'Stock\ArticuloFerliController@eliminarVistaListado')->name('eliminar_vista_listado_producto_ferli');
Route::post('stock/products/workbench/columnas', 'Stock\ArticuloFerliController@guardarColumnasListado')->name('guardar_columnas_listado_producto_ferli');
Route::post('stock/products/workbench/etiquetas', 'Stock\ArticuloFerliController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_producto_ferli');
Route::post('stock/products/workbench/preview', 'Stock\ArticuloFerliController@previewWorkbench')->name('preview_workbench_producto_ferli');
Route::get('stock/products/list', 'Stock\ArticuloFerliController@list')->name('products.list');
Route::get('stock/lista-producto-ferli/{formato?}/{busqueda?}', 'Stock\ArticuloFerliController@listar')->name('lista_producto_ferli');
Route::get('stock/product/{sku}/{codigo}', 'Stock\ArticuloFerliController@download')->name('product.download');
Route::get('stock/products/create', 'Stock\ArticuloFerliController@create')->name('product.create');
Route::put('stock/product/save', 'Stock\ArticuloFerliController@save')->name('product.save');
Route::get('stock/product/edit/{id}/{tipo?}/{filtros?}', 'Stock\ArticuloFerliController@edit')->name('product.edit');
Route::get('stock/product/datos-tecnicos/edit/{id}', 'Stock\ArticuloFerliController@edit')->name('product.edittecnica');
Route::put('stock/product/update/{id}/{filtros?}', 'Stock\ArticuloFerliController@actualizar')->name('product.update');
Route::delete('stock/product/delete/{id}', 'Stock\ArticuloFerliController@delete')->name('product.delete');
Route::post('stock/product/limpiafiltro', 'Stock\ArticuloFerliController@limpiafiltro')->name('product.limpiafiltro');
Route::post('stock/product/consultaarticulo', 'Stock\ArticuloFerliController@consultaArticulo')->name('consulta_articulo_ferli');

// Articulos
Route::get('stock/articulo', 'Stock\ArticuloController@index')->name('articulo');
Route::post('stock/articulo/workbench/vista', 'Stock\ArticuloController@guardarVistaListado')->name('guardar_vista_listado_articulo');
Route::delete('stock/articulo/workbench/vista/{id}', 'Stock\ArticuloController@eliminarVistaListado')->name('eliminar_vista_listado_articulo');
Route::post('stock/articulo/workbench/columnas', 'Stock\ArticuloController@guardarColumnasListado')->name('guardar_columnas_listado_articulo');
Route::post('stock/articulo/workbench/etiquetas', 'Stock\ArticuloController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_articulo');
Route::post('stock/articulo/workbench/preview', 'Stock\ArticuloController@previewWorkbench')->name('preview_workbench_articulo');
Route::get('stock/articulo/crear', 'Stock\ArticuloController@crear')->name('crear_articulo');
Route::post('stock/articulo/sincronizar-anita', 'Stock\ArticuloController@sincronizarDesdeAnita')->name('sincronizar_articulo_anita');
Route::post('stock/articulo', 'Stock\ArticuloController@guardar')->name('guardar_articulo');
Route::get('stock/articulo/{articulo_id}/precio-proveedor/{proveedor_id}', 'Stock\ArticuloController@precioProveedorArticulo')->name('precio_proveedor_articulo');
Route::get('stock/articulo-proveedor/codigos-en-uso', 'Stock\ArticuloController@codigosProveedorEnUso')->name('codigos_articulo_proveedor_en_uso');
Route::get('stock/articulo/resolver-proveedor/{proveedor_id}', 'Stock\ArticuloController@resolverArticuloProveedor')->name('resolver_articulo_proveedor');
Route::get('stock/articulo/{articulo_id}/proveedores-compra', 'Stock\ArticuloController@proveedoresCompraArticulo')->name('proveedores_compra_articulo');
Route::get('stock/articulo/{articulo_id}/cuenta-compra-gasto', 'Stock\ArticuloController@cuentaCompraGastoArticulo')->name('cuenta_compra_gasto_articulo');
Route::get('stock/articulo/{id}/editar', 'Stock\ArticuloController@editar')->name('editar_articulo')->middleware('modo.consulta');
Route::get('stock/articulo/{id}/partes-unicas', 'Stock\ArticuloParteUnicaController@index')->name('articulo_partes_unicas');
Route::post('stock/articulo/{id}/partes-unicas', 'Stock\ArticuloParteUnicaController@guardar')->name('crear_articulo_parte_unica');
Route::delete('stock/articulo/parte-unica/{id}', 'Stock\ArticuloParteUnicaController@eliminar')->name('eliminar_articulo_parte_unica');
Route::put('stock/articulo/{id}', 'Stock\ArticuloController@actualizar')->name('actualizar_articulo')->middleware('modo.consulta');
Route::delete('stock/articulo/{id}', 'Stock\ArticuloController@eliminar')->name('eliminar_articulo');
Route::get('stock/download_articulo/{sku}', 'Stock\ArticuloController@download')->name('download_articulo');
Route::get('stock/articulo/{id}/consultar-npu-etiqueta', 'Stock\ArticuloController@consultarNpuEtiqueta')->name('consultar_npu_etiqueta_articulo');
Route::get('stock/listar_etiqueta_articulo/{id}', 'Stock\ArticuloController@download')->name('listar_etiqueta_articulo');

Route::get('stock/leer_historia_articulo/{articulo_id}', 'Stock\ArticuloController@leerHistoriaArticulo')->name('leer_historia_articulo');
Route::get('stock/leerunarticulo/{articulo_id}', 'Stock\ArticuloController@leeUnArticulo')->name('leer_un_articulo');
Route::get('stock/leerunarticuloporsku/{sku}', 'Stock\ArticuloController@leeUnArticuloPorSku')->name('leer_un_articulo_por_sku');

Route::post('stock/articulo/consultaarticulo', 'Stock\ArticuloController@consultaArticulo')->name('consulta_articulo');
Route::post('stock/articulo/buscar-similares-descripcion', 'Stock\ArticuloController@buscarSimilaresDescripcion')->name('buscar_similares_descripcion_articulo');
Route::get('stock/articulo/api/saldos-deposito', 'Stock\ArticuloController@apiSaldosDeposito')->name('articulo_saldos_deposito');
Route::get('stock/articulo/api/kardex-combinacion', 'Stock\ArticuloController@apiKardexCombinacion')->name('articulo_kardex_combinacion');
Route::get('stock/articulo/{id}/api/datos-etiqueta-ferli', 'Stock\ArticuloController@apiDatosEtiquetaFerli')->name('articulo_datos_etiqueta_ferli');
Route::get('stock/articulo/{id}/api/preview-recalcular-transferencias-formula', 'Stock\ArticuloController@apiPreviewRecalcularTransferenciasFormula')->name('articulo_preview_recalcular_transferencias_formula');
Route::post('stock/articulo/{id}/api/aplicar-recalcular-transferencias-formula', 'Stock\ArticuloController@apiAplicarRecalcularTransferenciasFormula')->name('articulo_aplicar_recalcular_transferencias_formula');
Route::post('stock/articulo/{id}/waitry/marcas', 'Stock\ArticuloWaitryController@guardarMarcas')->name('articulo_waitry_marcas');
Route::post('stock/articulo/{id}/waitry/alta', 'Stock\ArticuloWaitryController@alta')->name('articulo_waitry_alta');
Route::post('stock/articulo/{id}/waitry/baja', 'Stock\ArticuloWaitryController@baja')->name('articulo_waitry_baja');
Route::get('stock/listaarticulo/{formato?}/{busqueda?}', 'Stock\ArticuloController@listar')->name('lista_articulo');

Route::get('stock/formula-articulo', 'Stock\FormulaArticuloController@index')->name('consultar_formula_articulo');
Route::post('stock/formula-articulo/workbench/vista', 'Stock\FormulaArticuloController@guardarVistaListado')->name('guardar_vista_listado_formula_articulo');
Route::delete('stock/formula-articulo/workbench/vista/{id}', 'Stock\FormulaArticuloController@eliminarVistaListado')->name('eliminar_vista_listado_formula_articulo')->whereNumber('id');
Route::post('stock/formula-articulo/workbench/columnas', 'Stock\FormulaArticuloController@guardarColumnasListado')->name('guardar_columnas_listado_formula_articulo');
Route::post('stock/formula-articulo/workbench/etiquetas', 'Stock\FormulaArticuloController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_formula_articulo');
Route::post('stock/formula-articulo/workbench/preview', 'Stock\FormulaArticuloController@previewWorkbench')->name('preview_workbench_formula_articulo');
Route::get('stock/formula-articulo/crear', 'Stock\FormulaArticuloController@crear')->name('crear_formula_articulo');
Route::post('stock/formula-articulo', 'Stock\FormulaArticuloController@guardar')->name('guardar_formula_articulo');
Route::get('stock/formula-articulo/buscar', 'Stock\FormulaArticuloController@buscarJson')->name('buscar_formula_articulo');
Route::get('stock/formula-articulo/costos-ultima-compra', 'Stock\FormulaArticuloController@costosUltimaCompra')->name('costos_ultima_compra_formula_articulo');
Route::get('stock/formula-articulo/{id}/costo-total', 'Stock\FormulaArticuloController@costoTotal')->name('costo_total_formula_articulo');
Route::get('stock/formula-articulo/resolver-por-articulo/{articulo_id}', 'Stock\FormulaArticuloController@resolverPorArticulo')->name('resolver_formula_articulo_por_articulo');
Route::post('stock/formula-articulo/sincronizar-anita', 'Stock\FormulaArticuloController@sincronizarDesdeAnita')->name('sincronizar_formula_articulo_anita');
Route::post('stock/formula-articulo/vincular-articulos-por-codigo', 'Stock\FormulaArticuloController@vincularArticulosPorCodigo')->name('vincular_formula_articulo_por_codigo');
Route::get('stock/formula-articulo/{id}/editar', 'Stock\FormulaArticuloController@editar')->name('editar_formula_articulo');
Route::put('stock/formula-articulo/{id}', 'Stock\FormulaArticuloController@actualizar')->name('actualizar_formula_articulo');
Route::delete('stock/formula-articulo/{id}', 'Stock\FormulaArticuloController@eliminar')->name('eliminar_formula_articulo');
Route::get('stock/lista-formula-articulo/{formato?}/{busqueda?}', 'Stock\FormulaArticuloController@listar')->name('listar_formula_articulo');
Route::get('stock/reporte-formulas', 'Stock\RecetasReporteController@index')->name('stock_recetas_reporte')->middleware('modo.consulta');
Route::get('stock/listar-reporte-formulas/{formato}', 'Stock\RecetasReporteController@exportar')->name('listar_stock_recetas_reporte');
Route::get('stock/formula-articulo/{id}/archivo/{archivo}', 'Stock\FormulaArticuloController@descargarArchivo')->name('formula_articulo_archivo');
Route::get('stock/leer_historia_formula_articulo/{formula_articulo_id}', 'Stock\FormulaArticuloController@leerHistoria')->name('leer_historia_formula_articulo');
Route::get('stock/formula-articulo/articulos-compra-por-insumo/{articulo_id}', 'Stock\FormulaArticuloController@articulosCompraPorInsumo')->name('articulos_compra_por_insumo_formula');
Route::get('stock/formula-articulo/formulas-por-articulo/{articulo_id}', 'Stock\FormulaArticuloController@formulasPorArticulo')->name('formulas_por_articulo');
Route::get('stock/formula-articulo/{id}/articulos-asociados', 'Stock\FormulaArticuloController@articulosAsociados')->name('articulos_asociados_formula_articulo');
Route::get('stock/formula-articulo/{id}/modal', 'Stock\FormulaArticuloController@modal')->name('formula_articulo_modal');

Route::get('stock/replicar_cuentacontable_articulo/{empresa_id}/{tipoimputacion}/{cuentacontable_id}', 'Stock\ArticuloController@replicarCuentaContableArticulo')->name('replicar_cuentacontable_articulo');

// Actualiza estado articulo desde programas externos
Route::get('stock/actualizaestadoarticulo/{estadoarticulo}/{articulo_id}', 'Stock\ArticuloController@actualizaEstadoArticulo')->name('actualiza_estado_articulo');

Route::get('stock/leercombinaciones/{id}', 'Stock\CombinacionController@leerCombinaciones')->name('leer_combinaciones');
Route::get('stock/leercombinacionesactivas/{id}', 'Stock\CombinacionController@leerCombinacionesActivas')->name('leer_combinaciones_activas');
Route::get('stock/leermodulos/{id}/{modulo?}', 'Stock\LineaController@leerModulos')->name('leer_modulos');
Route::get('stock/leertalles/{id}', 'Stock\ModuloController@leerTalles')->name('leer_talles');

Route::put('stock/product/contaduria/update/{id}', 'Stock\ArticuloFerliController@updateContaduria')->name('product.contaduria.update');
Route::put('stock/product/tecnica/update/{id}', 'Stock\ArticuloFerliController@updateTecnica')->name('product.tecnica.update');

Route::get('stock/combinacion/buscar-foto', 'Stock\CombinacionBusquedaFotoController@index')->name('combinacion_busqueda_foto');
Route::get('stock/combinacion/buscar-foto/estado', 'Stock\CombinacionBusquedaFotoController@estado')->name('combinacion_busqueda_foto_estado');
Route::post('stock/combinacion/buscar-foto', 'Stock\CombinacionBusquedaFotoController@buscar')->name('combinacion_busqueda_foto_buscar');
Route::post('stock/combinacion/buscar-foto/confirmar', 'Stock\CombinacionBusquedaFotoController@confirmar')->name('combinacion_busqueda_foto_confirmar');
Route::get('stock/combinacion/buscar-foto/referencia/{combinacion}/{token}', 'Stock\CombinacionBusquedaFotoController@referencia')
    ->where(['combinacion' => '[0-9]+', 'token' => '[a-f0-9]{24}'])
    ->name('combinacion_busqueda_foto_referencia');

Route::get('stock/combinacion/list', 'Stock\CombinacionController@list')->name('combinacion.list');
Route::get('stock/combinacion/index/{id?}', 'Stock\CombinacionController@index')->name('combinacion.index');

Route::post('stock/combinacion/updateState', 'Stock\CombinacionController@updateState')->name('combinacion.updateState');
Route::post('stock/combinacion/updateStateAll', 'Stock\CombinacionController@updateStateAll')->name('combinacion.updateStateAll');
Route::get('stock/combinacion/edit/{id}/{tipo?}', 'Stock\CombinacionController@edit')->name('combinacion.edit');
Route::put('stock/combinacion/update/{id}', 'Stock\CombinacionController@update')->name('combinacion.update');
Route::put('stock/combinacion/updateTecnica', 'Stock\CombinacionController@updateTecnica')->name('combinacion.tecnica.update');
Route::get('stock/combinacion/create/{id}', 'Stock\CombinacionController@create')->name('combinacion.create');
Route::put('stock/combinacion/save', 'Stock\CombinacionController@save')->name('combinacion.save');
Route::delete('stock/combinacion/delete/{id}', 'Stock\CombinacionController@delete')->name('eliminar_combinacion');
Route::get('stock/combinacion/product/{sku}', 'Stock\CombinacionController@create')->name('combinacion.product');

/*
 * Movimientos de stock
 */

Route::get('stock/movimientostock', 'Stock\MovimientoStockController@index')->name('movimientostock');
Route::get('stock/movimientostock/transferencia/{id}/consultar', 'Stock\MovimientoStockController@consultarTransferencia')->name('consultar_transferencia_movimientostock');
Route::get('stock/movimientostock/transferencia/{id}/com-pdf', 'Stock\MovimientoStockController@imprimirTransferenciaCom')->name('transferencia_movimientostock_com_pdf');
Route::get('stock/movimientostock/crear', 'Stock\MovimientoStockController@crear')->name('crear_movimientostock');
Route::get('stock/movimientostock/alta-masiva', 'Stock\MovimientoStockAltaMasivaController@crear')->name('alta_masiva_movimientostock');
Route::post('stock/movimientostock/alta-masiva/preview', 'Stock\MovimientoStockAltaMasivaController@preview')->name('alta_masiva_movimientostock_preview');
Route::post('stock/movimientostock/alta-masiva', 'Stock\MovimientoStockAltaMasivaController@grabar')->name('alta_masiva_movimientostock_grabar');
Route::post('stock/movimientostock', 'Stock\MovimientoStockController@guardar')->name('guardar_movimientostock');
Route::get('stock/movimientostock/{id}/com-pdf', 'Stock\MovimientoStockController@imprimirCom')->name('movimientostock_com_pdf');
Route::get('stock/movimientostock/{id}/editar', 'Stock\MovimientoStockController@editar')->name('editar_movimientostock');
Route::match(['get', 'post'], 'stock/movimientostock/preview-asiento', 'Stock\MovimientoStockController@previewAsientoContable')->name('preview_asiento_movimientostock_nuevo');
Route::match(['get', 'post'], 'stock/movimientostock/preview-conversion-formula', 'Stock\MovimientoStockController@previewConversionFormula')->name('preview_conversion_formula_movimientostock');
Route::get('stock/movimientostock/api/saldo-articulo', 'Stock\MovimientoStockController@saldoArticuloDeposito')->name('movimientostock_saldo_articulo');
Route::post('stock/movimientostock/api/aviso-consumo-ot', 'Stock\MovimientoStockController@avisoConsumoOt')->name('movimientostock_aviso_consumo_ot');
Route::get('stock/movimientostock/api/sugerir-tipo-transferencia-contable', 'Stock\MovimientoStockController@sugerirTipoTransferenciaContable')->name('movimientostock_sugerir_tipo_transferencia_contable');
Route::get('stock/movimientostock/api/precio-linea', 'Stock\MovimientoStockController@precioLineaArticulo')->name('movimientostock_precio_linea');
Route::get('stock/movimientostock/api/catalogo-articulos', 'Stock\MovimientoStockController@catalogoArticulosPorDeposito')->name('movimientostock_catalogo_articulos');
Route::post('stock/movimientostock/api/resolver-etiqueta-surmar', 'Stock\MovimientoStockController@resolverEtiquetaSurmar')->name('movimientostock_resolver_etiqueta_surmar');
Route::post('stock/movimientostock/api/preferencia-imprimir-etiquetas-surmar', 'Stock\MovimientoStockController@guardarPreferenciaImprimirEtiquetasSurmar')->name('movimientostock_preferencia_imprimir_etiquetas_surmar');
Route::post('stock/movimientostock/api/imprimir-etiquetas-surmar', 'Stock\MovimientoStockController@imprimirEtiquetasSurmarSalida')->name('movimientostock_imprimir_etiquetas_surmar');
Route::post('stock/movimientostock/api/anular-etiqueta-ap-surmar', 'Stock\MovimientoStockController@anularEtiquetaApSurmar')->name('movimientostock_anular_etiqueta_ap_surmar');
Route::get('stock/movimientostock/etiqueta-surmar/{etiquetaId}/zpl', 'Stock\MovimientoStockController@imprimirEtiquetaSurmar')->name('movimientostock_etiqueta_surmar_zpl');
Route::get('stock/movimientostock/api/resolver-npu-baja', 'Stock\MovimientoStockController@resolverNpuBaja')->name('movimientostock_resolver_npu_baja');
Route::post('stock/movimientostock/consulta-npu-baja', 'Stock\MovimientoStockController@consultaNpuBaja')->name('movimientostock_consulta_npu_baja');
Route::match(['get', 'post'], 'stock/movimientostock/{id}/preview-asiento', 'Stock\MovimientoStockController@previewAsientoContable')->name('preview_asiento_movimientostock');
Route::put('stock/movimientostock/{id}', 'Stock\MovimientoStockController@actualizar')->name('actualizar_movimientostock');
Route::delete('stock/movimientostock/{id}', 'Stock\MovimientoStockController@eliminar')->name('eliminar_movimientostock');
Route::post('stock/movimientostock/{id}/revertir', 'Stock\MovimientoStockController@revertirMovimiento')->name('revertir_movimientostock');
Route::post('stock/movimientostock/transferencia/{id}/revertir', 'Stock\MovimientoStockController@revertirTransferencia')->name('revertir_transferencia_movimientostock');
Route::get('stock/listamovimientostock/{formato?}/{busqueda?}', 'Stock\MovimientoStockController@listar')->name('lista_movimientostock');
Route::get('stock/listarmovimientostock/{id}', 'Stock\MovimientoStockController@listarMovimientoStock')->name('listar_movimientostock');

/*
 * Tipos de transacciones de stock
 */
Route::get('stock/tipotransaccion_stock', 'Stock\Tipotransaccion_StockController@index')->name('tipotransaccion_stock');
Route::get('stock/tipotransaccion_stock/crear', 'Stock\Tipotransaccion_StockController@crear')->name('crear_tipotransaccion_stock');
Route::post('stock/tipotransaccion_stock', 'Stock\Tipotransaccion_StockController@guardar')->name('guardar_tipotransaccion_stock');
Route::get('stock/tipotransaccion_stock/{id}/editar', 'Stock\Tipotransaccion_StockController@editar')->name('editar_tipotransaccion_stock');
Route::put('stock/tipotransaccion_stock/{id}', 'Stock\Tipotransaccion_StockController@actualizar')->name('actualizar_tipotransaccion_stock');
Route::delete('stock/tipotransaccion_stock/{id}', 'Stock\Tipotransaccion_StockController@eliminar')->name('eliminar_tipotransaccion_stock');
Route::get('stock/leertipotransaccion_stock/{id}', 'Stock\Tipotransaccion_StockController@leer')->name('leer_tipotransaccion_stock');
Route::post('stock/tipotransaccion_stock/consultatipotransaccion', 'Stock\Tipotransaccion_StockController@consultaTipotransaccionStock')->name('consulta_tipotransaccion_stock');
Route::get('stock/tipotransaccion_stock/leer/{abreviatura}', 'Stock\Tipotransaccion_StockController@leeUnTipotransaccionPorAbreviatura')->name('leer_tipotransaccion_stock_abreviatura');

/*
 * Transferencia ágil de mercadería (móvil / tablet)
 */
Route::get('stock/transferencia-mercaderia', 'Stock\TransferenciaMercaderiaController@index')->name('transferencia_mercaderia');
Route::get('stock/transferencia-mercaderia/pendientes', 'Stock\TransferenciaMercaderiaController@pendientes')->name('transferencia_mercaderia_pendientes');
Route::get('stock/transferencia-mercaderia/destinatarios', 'Stock\TransferenciaMercaderiaController@destinatarios')->name('transferencia_mercaderia_destinatarios');
Route::get('stock/transferencia-mercaderia/validar-destinatario', 'Stock\TransferenciaMercaderiaController@validarDestinatario')->name('transferencia_mercaderia_validar_destinatario');
Route::post('stock/transferencia-mercaderia/preferencias', 'Stock\TransferenciaMercaderiaController@preferencias')->name('transferencia_mercaderia_preferencias');
Route::get('stock/transferencia-mercaderia/inventario', 'Stock\TransferenciaMercaderiaController@inventario')->name('transferencia_mercaderia_inventario');
Route::get('stock/transferencia-mercaderia/resolver-articulo', 'Stock\TransferenciaMercaderiaController@resolverArticulo')->name('transferencia_mercaderia_resolver_articulo');
Route::post('stock/transferencia-mercaderia/decodificar-foto', 'Stock\TransferenciaMercaderiaController@decodificarFoto')->name('transferencia_mercaderia_decodificar_foto');
Route::get('stock/transferencia-mercaderia/saldo-articulo', 'Stock\TransferenciaMercaderiaController@saldoArticulo')->name('transferencia_mercaderia_saldo_articulo');
Route::get('stock/transferencia-mercaderia/validar-linea-contable', 'Stock\TransferenciaMercaderiaController@validarLineaContable')->name('transferencia_mercaderia_validar_linea_contable');
Route::post('stock/transferencia-mercaderia', 'Stock\TransferenciaMercaderiaController@guardar')->name('transferencia_mercaderia_guardar');
Route::post('stock/transferencia-mercaderia/{id}/aprobar', 'Stock\TransferenciaMercaderiaController@aprobar')->name('transferencia_mercaderia_aprobar');
Route::post('stock/transferencia-mercaderia/{id}/rechazar', 'Stock\TransferenciaMercaderiaController@rechazar')->name('transferencia_mercaderia_rechazar');
Route::get('stock/transferencia-mercaderia/publico/{token}/aprobar', 'Stock\TransferenciaMercaderiaController@aprobarPublico')->name('transferencia_mercaderia_aprobar_publico');
Route::match(['get', 'post'], 'stock/transferencia-mercaderia/publico/{token}/rechazar', 'Stock\TransferenciaMercaderiaController@rechazarPublico')->name('transferencia_mercaderia_rechazar_publico');
Route::get('stock/transferencia-mercaderia/publico/{token}/ver', 'Stock\TransferenciaMercaderiaController@verPublico')->name('transferencia_mercaderia_ver_publico');

/*
 * Asignación de código de barras (cámara) — artículos sin barra con saldo en depósito
 */
Route::get('stock/asignacion-codigobarra', 'Stock\AsignacionCodigobarraController@index')->name('asignacion_codigobarra');
Route::get('stock/asignacion-codigobarra/pendientes', 'Stock\AsignacionCodigobarraController@pendientes')->name('asignacion_codigobarra_pendientes');
Route::get('stock/asignacion-codigobarra/catalogo-com', 'Stock\AsignacionCodigobarraController@catalogoCom')->name('asignacion_codigobarra_catalogo_com');
Route::get('stock/asignacion-codigobarra/traer-abm', 'Stock\AsignacionCodigobarraController@traerAbm')->name('asignacion_codigobarra_traer_abm');
Route::get('stock/asignacion-codigobarra/proveedores', 'Stock\AsignacionCodigobarraController@proveedores')->name('asignacion_codigobarra_proveedores');
Route::post('stock/asignacion-codigobarra/guardar', 'Stock\AsignacionCodigobarraController@guardar')->name('asignacion_codigobarra_guardar');
Route::post('stock/asignacion-codigobarra/decodificar-foto', 'Stock\AsignacionCodigobarraController@decodificarFoto')->name('asignacion_codigobarra_decodificar_foto');

Route::get('stock/reporte-movimientos-bien-uso', 'Stock\BienUsoMovimientoReporteController@index')->name('reporte_movimientos_bien_uso');
Route::get('stock/listar-reporte-movimientos-bien-uso/{formato?}', 'Stock\BienUsoMovimientoReporteController@exportar')->name('listar_reporte_movimientos_bien_uso');
Route::get('stock/reporte-baja-npu', 'Stock\ParteUnicaBajaReporteController@index')->name('reporte_baja_npu');
Route::get('stock/listar-reporte-baja-npu/{formato?}', 'Stock\ParteUnicaBajaReporteController@exportar')->name('listar_reporte_baja_npu');
Route::get('stock/reporte-transferencias-pendientes', 'Stock\TransferenciaPendienteReporteController@index')->name('reporte_transferencias_pendientes');
Route::get('stock/listar-reporte-transferencias-pendientes/{formato?}', 'Stock\TransferenciaPendienteReporteController@exportar')->name('listar_reporte_transferencias_pendientes');
Route::get('stock/informes-de-stock/existencias-por-deposito', 'Stock\ExistenciasDepositoReporteController@index')->name('reporte_existencias_deposito');
Route::get('stock/listar-reporte-existencias-deposito/{formato?}', 'Stock\ExistenciasDepositoReporteController@exportar')->name('listar_reporte_existencias_deposito');
Route::get('stock/informes-de-stock/movimientos-por-articulo', 'Stock\MovimientoStockArticuloReporteController@index')->name('reporte_movimientos_stock_articulo');
Route::get('stock/listar-reporte-movimientos-stock-articulo/{formato?}', 'Stock\MovimientoStockArticuloReporteController@exportar')->name('listar_reporte_movimientos_stock_articulo');
Route::get('stock/informes-de-stock/movimientos-por-agrupacion', 'Stock\StkmovAgrupacionReporteController@index')->name('reporte_stkmov_agrupacion');
Route::get('stock/listar-reporte-stkmov-agrupacion/{formato?}', 'Stock\StkmovAgrupacionReporteController@exportar')->name('listar_reporte_stkmov_agrupacion');
Route::get('stock/informes-de-stock/kilos-vendidos-totales', 'Stock\StkmovIntAgrupacionReporteController@index')->name('reporte_stkmov_int_agrupacion');
Route::get('stock/listar-reporte-stkmov-int-agrupacion/{formato?}', 'Stock\StkmovIntAgrupacionReporteController@exportar')->name('listar_reporte_stkmov_int_agrupacion');
Route::get('stock/configuracion-stkmov-agrupacion', 'Stock\StkmovAgrupacionComprobanteController@index')->name('configuracion_stkmov_agrupacion');
Route::post('stock/configuracion-stkmov-agrupacion', 'Stock\StkmovAgrupacionComprobanteController@guardar')->name('guardar_stkmov_agrupacion_comprobante');
Route::delete('stock/configuracion-stkmov-agrupacion/{id}', 'Stock\StkmovAgrupacionComprobanteController@borrar')->name('borrar_stkmov_agrupacion_comprobante');
Route::get('stock/reporte-recepcion-proveedor', 'Stock\RecepcionProveedorReporteController@index')->name('reporte_recepcion_proveedor');
Route::get('stock/listar-reporte-recepcion-proveedor/{formato?}', 'Stock\RecepcionProveedorReporteController@exportar')->name('listar_reporte_recepcion_proveedor');
Route::get('stock/reporte-control-conversion-recepcion', 'Stock\RecepcionConversionControlController@index')->name('reporte_control_conversion_recepcion');
Route::get('stock/listar-reporte-control-conversion-recepcion/{formato?}', 'Stock\RecepcionConversionControlController@exportar')->name('listar_reporte_control_conversion_recepcion');
Route::get('stock/informes-de-stock/control-inventario-items', 'Stock\ControlInventarioItemsReporteController@index')->name('reporte_control_inventario_items');
Route::get('stock/listar-reporte-control-inventario-items/{formato?}', 'Stock\ControlInventarioItemsReporteController@exportar')->name('listar_reporte_control_inventario_items');
Route::get('stock/informes-de-stock/diferencias-costo', 'Stock\DiferenciasCostoReporteController@index')->name('reporte_diferencias_costo');
Route::get('stock/listar-reporte-diferencias-costo/{formato?}', 'Stock\DiferenciasCostoReporteController@exportar')->name('listar_reporte_diferencias_costo');
Route::get('stock/informes-de-stock/incidencia-mercaderia-mercado', 'Stock\IncidenciaMercaderiaMercadoReporteController@index')->name('reporte_incidencia_mercaderia_mercado');
Route::get('stock/listar-reporte-incidencia-mercaderia-mercado/{formato?}', 'Stock\IncidenciaMercaderiaMercadoReporteController@exportar')->name('listar_reporte_incidencia_mercaderia_mercado');

if ((string) config('app.empresa') === 'Calzados Ferli') {
    Route::get('stock/picking-pedido', 'Stock\PickingPedidoFerliController@index')->name('picking_pedido');
    Route::get('stock/picking-pedido/exportar', 'Stock\PickingPedidoFerliController@exportarExcel')->name('exportar_picking_pedido');
    Route::get('stock/picking-pedido/prefactura', 'Stock\PickingPedidoFerliController@prefactura')->name('prefactura_picking_pedido');
    Route::post('stock/picking-pedido/payload-factura', 'Stock\PickingPedidoFerliController@payloadFactura')->name('payload_factura_picking_pedido');
    Route::post('stock/picking-pedido/preview-totales', 'Stock\PickingPedidoFerliController@previewTotalesFactura')->name('preview_totales_picking_pedido');
    Route::post('stock/picking-pedido/consulta-lotes-stock', 'Stock\PickingPedidoFerliController@consultaLotesStock')->name('consulta_lotes_stock_picking_pedido');
    Route::post('stock/picking-pedido/consulta-pickings-dia', 'Stock\PickingPedidoFerliController@consultaPickingsDia')->name('consulta_pickings_dia_picking_pedido');
    Route::post('stock/picking-pedido/abiertos', 'Stock\PickingPedidoFerliController@abiertosParaAsignar')->name('abiertos_picking_pedido');
    Route::post('stock/picking-pedido/cambiar', 'Stock\PickingPedidoFerliController@cambiarPicking')->name('cambiar_picking_pedido');
    Route::post('stock/picking-pedido/crear', 'Stock\PickingPedidoFerliController@crearPicking')->name('crear_picking_pedido');
    Route::post('stock/picking-pedido/marcar', 'Stock\PickingPedidoFerliController@marcar')->name('marcar_picking_pedido');
    Route::post('stock/picking-pedido/desmarcar', 'Stock\PickingPedidoFerliController@desmarcar')->name('desmarcar_picking_pedido');
    Route::post('stock/picking-pedido/borrar', 'Stock\PickingPedidoFerliController@borrar')->name('borrar_picking_pedido');
}

/*
 * Salida de bienes (evolución de préstamos)
 */
Route::get('stock/salida-bienes', 'Stock\PrestamoController@index')->name('salida_bienes');
Route::get('stock/salida-bienes/crear', 'Stock\PrestamoController@crear')->name('crear_salida_bienes');
Route::post('stock/salida-bienes', 'Stock\PrestamoController@guardar')->name('guardar_salida_bienes');
Route::get('stock/salida-bienes/api/saldo-articulo', 'Stock\PrestamoController@saldoArticulo')->name('salida_bienes_saldo_articulo');
Route::get('stock/salida-bienes/{id}/editar', 'Stock\PrestamoController@editar')->name('editar_salida_bienes');
Route::put('stock/salida-bienes/{id}', 'Stock\PrestamoController@actualizar')->name('actualizar_salida_bienes');
Route::delete('stock/salida-bienes/{id}', 'Stock\PrestamoController@eliminar')->name('eliminar_salida_bienes');
Route::get('stock/salida-bienes/{id}/ver', 'Stock\PrestamoController@ver')->name('ver_salida_bienes');
Route::get('stock/salida-bienes/{id}/pdf', 'Stock\PrestamoController@pdf')->name('pdf_salida_bienes');
Route::post('stock/salida-bienes/{id}/confirmar-envio', 'Stock\PrestamoController@confirmarEnvio')->name('confirmar_envio_salida_bienes');
Route::post('stock/salida-bienes/{id}/aprobar', 'Stock\PrestamoController@aprobar')->name('aprobar_salida_bienes');
Route::post('stock/salida-bienes/{id}/rechazar', 'Stock\PrestamoController@rechazar')->name('rechazar_salida_bienes');
Route::post('stock/salida-bienes/{id}/devolver', 'Stock\PrestamoController@devolver')->name('devolver_salida_bienes');
Route::post('stock/salida-bienes/{id}/cerrar', 'Stock\PrestamoController@cerrar')->name('cerrar_salida_bienes');
Route::post('stock/salida-bienes/{id}/cancelar', 'Stock\PrestamoController@cancelar')->name('cancelar_salida_bienes');
Route::post('stock/salida-bienes/{id}/reenviar-correo', 'Stock\PrestamoController@reenviarCorreo')->name('reenviar_correo_salida_bienes');

/*
 * Recepción y devolución a proveedores
 */
Route::get('stock/recepcion-proveedor', 'Stock\RecepcionProveedorController@index')->name('recepcion_proveedor');
Route::post('stock/recepcion-proveedor/workbench/vista', 'Stock\RecepcionProveedorController@guardarVistaListado')->name('guardar_vista_listado_recepcion_proveedor');
Route::delete('stock/recepcion-proveedor/workbench/vista/{id}', 'Stock\RecepcionProveedorController@eliminarVistaListado')->name('eliminar_vista_listado_recepcion_proveedor')->whereNumber('id');
Route::post('stock/recepcion-proveedor/workbench/columnas', 'Stock\RecepcionProveedorController@guardarColumnasListado')->name('guardar_columnas_listado_recepcion_proveedor');
Route::post('stock/recepcion-proveedor/workbench/etiquetas', 'Stock\RecepcionProveedorController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_recepcion_proveedor');
Route::post('stock/recepcion-proveedor/workbench/preview', 'Stock\RecepcionProveedorController@previewWorkbench')->name('preview_workbench_recepcion_proveedor');
Route::get('stock/recepcion-proveedor/crear', 'Stock\RecepcionProveedorController@crear')->name('crear_recepcion_proveedor');
Route::post('stock/recepcion-proveedor', 'Stock\RecepcionProveedorController@guardar')->name('guardar_recepcion_proveedor');
Route::get('stock/recepcion-proveedor/consulta-por-articulo', 'Stock\RecepcionProveedorArticuloConsultaController@index')->name('recepcion_proveedor_consulta_articulo')->middleware('modo.consulta');
Route::get('stock/listar-recepcion-proveedor-articulo/{formato?}', 'Stock\RecepcionProveedorArticuloConsultaController@listar')->name('lista_recepcion_proveedor_articulo')->middleware('modo.consulta');
Route::get('stock/recepcion-proveedor/{id}/editar', 'Stock\RecepcionProveedorController@editar')->name('editar_recepcion_proveedor')->middleware('modo.consulta');
Route::put('stock/recepcion-proveedor/{id}', 'Stock\RecepcionProveedorController@actualizar')->name('actualizar_recepcion_proveedor');
Route::post('stock/recepcion-proveedor/{id}/confirmar', 'Stock\RecepcionProveedorController@confirmar')->name('confirmar_recepcion_proveedor');
Route::get('stock/recepcion-proveedor/{id}/validacion-abono', 'Compras\ContratoValidacionAbonoController@editarRecepcion')->name('editar_validacion_abono_recepcion');
Route::post('stock/recepcion-proveedor/{id}/validacion-abono', 'Compras\ContratoValidacionAbonoController@guardarRecepcion')->name('guardar_validacion_abono_recepcion');
Route::post('stock/recepcion-proveedor/{id}/cambiar-cotizacion', 'Stock\RecepcionProveedorController@cambiarCotizacion')->name('cambiar_cotizacion_recepcion_proveedor');
Route::get('stock/recepcion-proveedor/{id}/api/preview-recalcular-tra-tito', 'Stock\RecepcionProveedorController@apiPreviewRecalcularTraTito')->name('recepcion_proveedor_preview_recalcular_tra_tito');
Route::post('stock/recepcion-proveedor/{id}/api/aplicar-recalcular-tra-tito', 'Stock\RecepcionProveedorController@apiAplicarRecalcularTraTito')->name('recepcion_proveedor_aplicar_recalcular_tra_tito');
Route::post('stock/recepcion-proveedor/api/preview-articulo-proveedor', 'Stock\RecepcionProveedorController@apiPreviewArticuloProveedor')->name('recepcion_proveedor_preview_articulo_proveedor');
Route::get('stock/recepcion-proveedor/api/precarga-oc', 'Stock\RecepcionProveedorController@apiPrecargaOc')->name('recepcion_proveedor_precarga_oc');
Route::get('stock/recepcion-proveedor/api/remito-carne', 'Stock\RecepcionProveedorRemitoCarneController@consultar')->name('recepcion_proveedor_remito_carne');
Route::post('stock/recepcion-proveedor/api/remito-carne/entregado', 'Stock\RecepcionProveedorRemitoCarneController@marcarEntregado')->name('recepcion_proveedor_remito_carne_entregado');
Route::get('stock/recepcion-proveedor/api/cotizacion-moneda-fecha', 'Stock\RecepcionProveedorController@apiCotizacionMonedaFecha')->name('recepcion_proveedor_cotizacion_moneda_fecha');
Route::get('stock/recepcion-proveedor/api/buscar-oc-pendientes', 'Stock\RecepcionProveedorController@apiBuscarOcPendientes')->name('recepcion_proveedor_buscar_oc_pendientes');
Route::get('stock/listarecepcionproveedor/{formato?}/{busqueda?}', 'Stock\RecepcionProveedorController@listar')->name('lista_recepcion_proveedor');
Route::get('stock/recepcion-proveedor/{id}/com-pdf', 'Stock\RecepcionProveedorController@imprimirCom')->name('recepcion_proveedor_com_pdf');
Route::get('stock/recepcion-proveedor/{id}/documentos-relacionados', 'Stock\RecepcionProveedorController@documentosRelacionados')->name('recepcion_proveedor_documentos_relacionados');
Route::get('stock/recepcion-proveedor/{id}/devolucion', 'Stock\RecepcionProveedorController@crearDevolucion')->name('crear_devolucion_recepcion_proveedor');
Route::post('stock/recepcion-proveedor/{id}/devolucion', 'Stock\RecepcionProveedorController@guardarDevolucion')->name('guardar_devolucion_recepcion_proveedor');
Route::post('stock/recepcion-proveedor/{id}/anular', 'Stock\RecepcionProveedorController@anular')->name('anular_recepcion_proveedor');
Route::delete('stock/recepcion-proveedor/{id}', 'Stock\RecepcionProveedorController@eliminar')->name('eliminar_recepcion_proveedor');
Route::post('stock/recepcion-proveedor/ocr-preview', 'Stock\RecepcionProveedorController@procesarOcrPreview')->name('recepcion_proveedor_ocr_preview');
Route::post('stock/recepcion-proveedor/{id}/ocr', 'Stock\RecepcionProveedorController@subirOcr')->name('recepcion_proveedor_ocr');
Route::get('stock/recepcion-proveedor/{id}/archivo/{archivo}', 'Stock\RecepcionProveedorController@descargarArchivo')->name('recepcion_proveedor_archivo');
Route::get('stock/recepcion-proveedor/publico/{token}/ver', 'Stock\RecepcionProveedorController@verPublico')->name('recepcion_proveedor_ver_publico');
Route::get('stock/recepcion-proveedor/publico/{token}/com-pdf', 'Stock\RecepcionProveedorController@imprimirComPublico')->name('recepcion_proveedor_com_pdf_publico');
Route::get('configuracion/recepcion-proveedor', 'Configuracion\ConfiguracionRecepcionProveedorController@index')->name('configuracion_recepcion_proveedor');
Route::put('configuracion/recepcion-proveedor', 'Configuracion\ConfiguracionRecepcionProveedorController@actualizar')->name('actualizar_configuracion_recepcion_proveedor');
Route::post('configuracion/recepcion-proveedor/tolerancias', 'Configuracion\ConfiguracionRecepcionProveedorController@guardarTolerancias')->name('guardar_tolerancias_recepcion_proveedor');

/*
 * Kilos por artículo Surmar (remito, alta de producción y recepción, para SENASA)
 */
Route::get('stock/kilos-articulo-surmar', 'Stock\KilosArticuloSurmarController@index')->name('kilos_articulo_surmar');
Route::get('stock/listar-kilos-articulo-surmar/{formato?}', 'Stock\KilosArticuloSurmarController@exportar')->name('listar_kilos_articulo_surmar');

/*
 * Movimientos Surmar (entrada de menú; reutiliza ABM movimientos + piqueo etiquetas)
 */
Route::get('stock/movimiento-surmar', 'Stock\MovimientoSurmarController@index')->name('movimiento_surmar');
Route::get('stock/lista-movimiento-surmar/{formato?}/{busqueda?}', 'Stock\MovimientoSurmarController@listar')->name('lista_movimiento_surmar');
Route::get('stock/movimiento-surmar/crear', 'Stock\MovimientoSurmarController@crear')->name('crear_movimiento_surmar');
Route::post('stock/movimiento-surmar', 'Stock\MovimientoSurmarController@guardar')->name('guardar_movimiento_surmar');
Route::get('stock/movimiento-surmar/{id}/editar', 'Stock\MovimientoSurmarController@editar')->name('editar_movimiento_surmar');
Route::put('stock/movimiento-surmar/{id}', 'Stock\MovimientoSurmarController@actualizar')->name('actualizar_movimiento_surmar');

/*
 * Recepción proveedores Surmar (proceso aparte; grabado provisorio por ítem)
 */
Route::get('stock/recepcion-proveedor-surmar', 'Stock\RecepcionProveedorSurmarController@index')->name('recepcion_proveedor_surmar');
Route::get('stock/lista-recepcion-proveedor-surmar/{formato?}/{busqueda?}', 'Stock\RecepcionProveedorSurmarController@listar')->name('lista_recepcion_proveedor_surmar');
Route::get('stock/recepcion-proveedor-surmar/crear', 'Stock\RecepcionProveedorSurmarController@crear')->name('crear_recepcion_proveedor_surmar');
Route::post('stock/recepcion-proveedor-surmar', 'Stock\RecepcionProveedorSurmarController@guardar')->name('guardar_recepcion_proveedor_surmar');
Route::get('stock/recepcion-proveedor-surmar/api/buscar-oc-pendientes', 'Stock\RecepcionProveedorSurmarController@apiBuscarOcPendientes')->name('recepcion_proveedor_surmar_buscar_oc_pendientes');
Route::get('stock/recepcion-proveedor-surmar/api/precarga-oc', 'Stock\RecepcionProveedorSurmarController@apiPrecargaOc')->name('recepcion_proveedor_surmar_precarga_oc');
Route::get('stock/recepcion-proveedor-surmar/{id}/cargar', 'Stock\RecepcionProveedorSurmarController@cargar')->name('cargar_recepcion_proveedor_surmar');
Route::put('stock/recepcion-proveedor-surmar/{id}/encabezado', 'Stock\RecepcionProveedorSurmarController@actualizarEncabezado')->name('actualizar_encabezado_recepcion_proveedor_surmar');
Route::post('stock/recepcion-proveedor-surmar/{id}/linea', 'Stock\RecepcionProveedorSurmarController@apiGuardarLinea')->name('api_guardar_linea_recepcion_proveedor_surmar');
Route::put('stock/recepcion-proveedor-surmar/{id}/linea/{lineaId}', 'Stock\RecepcionProveedorSurmarController@apiActualizarLinea')->name('api_actualizar_linea_recepcion_proveedor_surmar');
Route::get('stock/recepcion-proveedor-surmar/{id}/etiqueta/{etiquetaId}/preview', 'Stock\RecepcionProveedorSurmarController@apiPreviewEtiqueta')->name('api_preview_etiqueta_recepcion_proveedor_surmar');
Route::delete('stock/recepcion-proveedor-surmar/{id}/linea/{lineaId}', 'Stock\RecepcionProveedorSurmarController@apiEliminarLinea')->name('api_eliminar_linea_recepcion_proveedor_surmar');
Route::post('stock/recepcion-proveedor-surmar/{id}/confirmar', 'Stock\RecepcionProveedorSurmarController@confirmar')->name('confirmar_recepcion_proveedor_surmar');
Route::post('stock/recepcion-proveedor-surmar/{id}/cerrar-oc', 'Stock\RecepcionProveedorSurmarController@cerrarOrdencompra')->name('cerrar_oc_recepcion_proveedor_surmar');
Route::post('stock/recepcion-proveedor-surmar/{id}/anular', 'Stock\RecepcionProveedorSurmarController@anular')->name('anular_recepcion_proveedor_surmar');
Route::delete('stock/recepcion-proveedor-surmar/{id}', 'Stock\RecepcionProveedorSurmarController@eliminar')->name('eliminar_recepcion_proveedor_surmar');
Route::get('stock/etiqueta-surmar/{etiquetaId}/zpl', 'Stock\RecepcionProveedorSurmarController@imprimirEtiqueta')->name('imprimir_etiqueta_surmar');
Route::get('stock/etiqueta-surmar/{etiquetaId}/pdf', 'Stock\RecepcionProveedorSurmarController@pdfEtiqueta')->name('pdf_etiqueta_surmar');
Route::post('stock/etiqueta-surmar/imprimir-salida', 'Stock\RecepcionProveedorSurmarController@apiImprimirEtiquetaSalida')->name('imprimir_salida_etiqueta_surmar');
Route::get('stock/etiqueta-surmar/estado-salida', 'Stock\RecepcionProveedorSurmarController@apiEstadoSalidaEtiqueta')->name('estado_salida_etiqueta_surmar');

/*
 * Trazabilidad Surmar (por etiqueta ID o artículo+lote)
 */
Route::get('stock/trazabilidad-surmar', 'Stock\TrazabilidadSurmarController@index')->name('trazabilidad_surmar');

Route::get('stock/certificado-senasa-surmar', 'Stock\CertificadoSenasaSurmarController@index')->name('certificado_senasa_surmar');
Route::get('stock/lista-certificado-senasa-surmar/{formato?}/{busqueda?}', 'Stock\CertificadoSenasaSurmarController@listar')->name('lista_certificado_senasa_surmar');
Route::get('stock/certificado-senasa-surmar/crear', 'Stock\CertificadoSenasaSurmarController@crear')->name('crear_certificado_senasa_surmar');
Route::post('stock/certificado-senasa-surmar', 'Stock\CertificadoSenasaSurmarController@guardar')->name('guardar_certificado_senasa_surmar');
Route::get('stock/certificado-senasa-surmar/{id}/cargar', 'Stock\CertificadoSenasaSurmarController@cargar')->name('cargar_certificado_senasa_surmar');
Route::post('stock/certificado-senasa-surmar/{id}/linea', 'Stock\CertificadoSenasaSurmarController@apiGuardarLinea')->name('api_guardar_linea_certificado_senasa_surmar');
Route::delete('stock/certificado-senasa-surmar/{id}/linea/{lineaId}', 'Stock\CertificadoSenasaSurmarController@apiEliminarLinea')->name('api_eliminar_linea_certificado_senasa_surmar');
Route::post('stock/certificado-senasa-surmar/resolver-etiqueta', 'Stock\CertificadoSenasaSurmarController@apiResolverEtiqueta')->name('api_resolver_etiqueta_certificado_senasa_surmar');
Route::post('stock/certificado-senasa-surmar/{id}/confirmar', 'Stock\CertificadoSenasaSurmarController@confirmar')->name('confirmar_certificado_senasa_surmar');
Route::post('stock/certificado-senasa-surmar/{id}/anular', 'Stock\CertificadoSenasaSurmarController@anular')->name('anular_certificado_senasa_surmar');
Route::get('stock/certificado-senasa-surmar/{id}/xml', 'Stock\CertificadoSenasaSurmarController@descargarXml')->name('descargar_xml_certificado_senasa_surmar');

/*
 * Recuento de inventario por depósito
 */
Route::get('stock/recuento', 'Stock\RecuentoController@index')->name('recuento');
Route::get('stock/listarecuento/{formato?}/{busqueda?}', 'Stock\RecuentoController@listar')->name('lista_recuento');
Route::get('stock/recuento/crear', 'Stock\RecuentoController@crear')->name('crear_recuento');
Route::post('stock/recuento', 'Stock\RecuentoController@guardar')->name('guardar_recuento');
Route::get('stock/recuento/{id}/editar', 'Stock\RecuentoController@editar')->name('editar_recuento');
Route::put('stock/recuento/{id}', 'Stock\RecuentoController@actualizar')->name('actualizar_recuento');
Route::delete('stock/recuento/{id}', 'Stock\RecuentoController@eliminar')->name('eliminar_recuento');
Route::get('stock/recuento/{id}/ver', 'Stock\RecuentoController@ver')->name('ver_recuento');
Route::post('stock/recuento/{id}/suspender', 'Stock\RecuentoController@suspender')->name('suspender_recuento');
Route::post('stock/recuento/{id}/reactivar', 'Stock\RecuentoController@reactivar')->name('reactivar_recuento');
Route::post('stock/recuento/{id}/anular', 'Stock\RecuentoController@anular')->name('anular_recuento');
Route::post('stock/recuento/{id}/cerrar-parcial', 'Stock\RecuentoController@cerrarParcial')->name('cerrar_recuento_parcial');
Route::post('stock/recuento/{id}/cerrar-total', 'Stock\RecuentoController@cerrarTotal')->name('cerrar_recuento_total');
Route::post('stock/recuento/{id}/anular-cierre', 'Stock\RecuentoController@anularCierre')->name('anular_cierre_recuento');
Route::get('stock/recuento/{id}/pdf', 'Stock\RecuentoController@pdf')->name('imprimir_pdf_recuento');
Route::get('stock/recuento/{id}/excel', 'Stock\RecuentoController@excel')->name('exportar_excel_recuento');
Route::get('stock/recuento/api/saldo-articulo', 'Stock\RecuentoController@saldoArticulo')->name('recuento_saldo_articulo');
Route::get('stock/recuento/movimientos-articulo', 'Stock\RecuentoMovimientosArticuloController@index')->name('recuento_movimientos_articulo')->middleware('modo.consulta');
Route::get('stock/listarecuento-movimientos-articulo/{formato?}', 'Stock\RecuentoMovimientosArticuloController@listar')->name('lista_recuento_movimientos_articulo')->middleware('modo.consulta');
Route::post('stock/recuento/api/aleatorio', 'Stock\RecuentoController@aleatorio')->name('recuento_aleatorio');
Route::post('stock/recuento/api/importar-preview', 'Stock\RecuentoController@importarPreview')->name('importar_recuento_preview');
Route::get('stock/recuento/{id}/importar', 'Stock\RecuentoController@importarForm')->name('importar_recuento_form');
Route::post('stock/recuento/{id}/importar', 'Stock\RecuentoController@importar')->name('importar_recuento');
Route::get('stock/recuento/{id}/archivo/{nombre}', 'Stock\RecuentoController@descargarArchivo')->name('descargar_archivo_recuento');

/*
 * Endpoints públicos por token (sin login) — salida de bienes.
 */
Route::get('stock/salida-bienes/publico/{token}/aprobar', 'Stock\PrestamoController@aprobarPublico')->name('salida_bienes_aprobar_publico');
Route::match(['get', 'post'], 'stock/salida-bienes/publico/{token}/rechazar', 'Stock\PrestamoController@rechazarPublico')->name('salida_bienes_rechazar_publico');
Route::get('stock/salida-bienes/publico/{token}/ver', 'Stock\PrestamoController@verPublico')->name('salida_bienes_ver_publico');

/*
 * Configuración de salida de bienes
 */
Route::get('stock/configuracion-salida-bienes', 'Stock\ConfiguracionPrestamoController@index')->name('configuracion_salida_bienes');
Route::put('stock/configuracion-salida-bienes', 'Stock\ConfiguracionPrestamoController@actualizar')->name('actualizar_configuracion_salida_bienes');

/*
 * Administradores de depósito
 */
Route::get('stock/deposito-administrador', 'Stock\DepositoAdministradorController@index')->name('deposito_administrador');
Route::get('stock/deposito-administrador/crear', 'Stock\DepositoAdministradorController@crear')->name('crear_deposito_administrador');
Route::post('stock/deposito-administrador', 'Stock\DepositoAdministradorController@guardar')->name('guardar_deposito_administrador');
Route::get('stock/deposito-administrador/{id}/editar', 'Stock\DepositoAdministradorController@editar')->name('editar_deposito_administrador');
Route::put('stock/deposito-administrador/{id}', 'Stock\DepositoAdministradorController@actualizar')->name('actualizar_deposito_administrador');
Route::delete('stock/deposito-administrador/{id}', 'Stock\DepositoAdministradorController@eliminar')->name('eliminar_deposito_administrador');

// Modulo de ventas
// Reportes de ventas

// Percepciones de IIBB
Route::get('ventas/reppercepcioniibb', 'Ventas\ReppercepcioniibbController@index')->name('listar_percepcioniibb');
Route::post('ventas/crearreppercepcioniibb', 'Ventas\ReppercepcioniibbController@crearReporteControlPercepcionesIIBB')->name('crear_reppercepcioniibb');

// Pedidos
if ((string) config('app.empresa') === 'Calzados Ferli') {
    Route::get('ventas/reppedido', 'Ventas\PedidoFerliController@indexReportePedido')->name('rep_pedido');
    Route::post('ventas/crearreppedido', 'Ventas\PedidoFerliController@crearReportePedido')->name('crear_reppedido');
} else {
    Route::get('ventas/reppedido', 'Ventas\PedidoController@indexReportePedido')->name('rep_pedido');
    Route::post('ventas/crearreppedido', 'Ventas\PedidoController@crearReportePedido')->name('crear_reppedido');
}

// Kilos Pedidos
Route::get('ventas/repkilopedido', 'Ventas\PedidoController@indexReporteKiloPedido')->name('rep_kilopedido');
Route::get('ventas/listar-repkilopedido/{formato}', 'Ventas\PedidoController@listarReporteKiloPedido')->name('listar_rep_kilopedido');
Route::post('ventas/crearrepkilopedido', 'Ventas\PedidoController@crearReporteKiloPedido')->name('crear_rep_kilopedido');
Route::get('ventas/repkilocategoria', 'Ventas\PedidoController@indexReporteKiloCategoria')->name('rep_kilocategoria');
Route::get('ventas/listar-repkilocategoria/{formato}', 'Ventas\PedidoController@listarReporteKiloCategoria')->name('listar_rep_kilocategoria');
Route::get('direccion/tablero', 'Direccion\TableroController@index')->name('tablero_direccion');
Route::get('direccion/tablero/detalle', 'Direccion\TableroController@detalle')->name('tablero_direccion_detalle');
Route::get('direccion/consulta-inteligente', 'Direccion\ConsultaInteligenteController@index')->name('consulta_inteligente');
Route::get('direccion/consulta-inteligente/tablero', 'Direccion\ConsultaInteligenteController@tablero')->name('tablero_consulta_inteligente');
Route::get('direccion/consulta-inteligente/cruzar', 'Direccion\ConsultaInteligenteController@cruzar')->name('cruzar_consulta_inteligente');
Route::get('direccion/consulta-inteligente/unir', 'Direccion\ConsultaInteligenteController@unir')->name('unir_consulta_inteligente');
Route::get('direccion/consulta-inteligente/unir/listar/{formato}', 'Direccion\ConsultaInteligenteController@exportarUnir')->name('listar_unir_consulta_inteligente');
Route::get('direccion/consulta-inteligente/diccionario', 'Direccion\ConsultaInteligenteController@diccionarioNl')->name('diccionario_consulta_inteligente');
Route::post('direccion/consulta-inteligente/diccionario', 'Direccion\ConsultaInteligenteController@guardarDiccionarioNl')->name('guardar_diccionario_consulta_inteligente');
Route::delete('direccion/consulta-inteligente/diccionario/{id}', 'Direccion\ConsultaInteligenteController@eliminarDiccionarioNl')->name('eliminar_diccionario_consulta_inteligente');
Route::get('direccion/consulta-inteligente/snapshots', 'Direccion\ConsultaInteligenteController@snapshots')->name('snapshots_consulta_inteligente');
Route::get('direccion/consulta-inteligente/snapshots/comparar', 'Direccion\ConsultaInteligenteController@compararSnapshots')->name('comparar_snapshots_consulta_inteligente');
Route::get('direccion/consulta-inteligente/snapshots/{id}', 'Direccion\ConsultaInteligenteController@verSnapshot')->name('ver_snapshot_consulta_inteligente');
Route::delete('direccion/consulta-inteligente/snapshots/{id}', 'Direccion\ConsultaInteligenteController@eliminarSnapshot')->name('eliminar_snapshot_consulta_inteligente');
Route::get('direccion/consulta-inteligente/auditoria', 'Direccion\ConsultaInteligenteController@auditoria')->name('auditoria_consulta_inteligente');
Route::get('direccion/consulta-inteligente/configuracion', 'Direccion\ConsultaInteligenteController@configuracion')->name('configuracion_consulta_inteligente');
Route::post('direccion/consulta-inteligente/configuracion', 'Direccion\ConsultaInteligenteController@guardarConfiguracion')->name('guardar_configuracion_consulta_inteligente');
    Route::post('direccion/consulta-inteligente/preguntar', 'Direccion\ConsultaInteligenteController@preguntar')->name('preguntar_consulta_inteligente');
    Route::get('direccion/consulta-inteligente/sugerencias', 'Direccion\ConsultaInteligenteController@sugerenciasNl')->name('sugerencias_consulta_inteligente');
    Route::post('direccion/consulta-inteligente/enlace', 'Direccion\ConsultaInteligenteController@crearEnlaceNl')->name('crear_enlace_consulta_inteligente');
    Route::get('direccion/consulta-inteligente/c/{token}', 'Direccion\ConsultaInteligenteController@abrirEnlaceNl')->name('enlace_consulta_inteligente');
    Route::post('direccion/consulta-inteligente/pregunta/pdf', 'Direccion\ConsultaInteligenteController@exportarPreguntaPdf')->name('pdf_pregunta_consulta_inteligente');
    Route::post('direccion/consulta-inteligente/favorito', 'Direccion\ConsultaInteligenteController@guardarFavoritoNl')->name('guardar_favorito_consulta_inteligente');
    Route::delete('direccion/consulta-inteligente/favorito/{id}', 'Direccion\ConsultaInteligenteController@eliminarFavoritoNl')->name('eliminar_favorito_consulta_inteligente');
    Route::get('direccion/consulta-inteligente/contexto/limpiar', 'Direccion\ConsultaInteligenteController@limpiarContextoNl')->name('limpiar_contexto_consulta_inteligente');
    Route::get('direccion/consulta-inteligente/contexto/deshacer', 'Direccion\ConsultaInteligenteController@deshacerContextoNl')->name('deshacer_contexto_consulta_inteligente');
    Route::post('direccion/consulta-inteligente/tablero/{widgetId}/quitar', 'Direccion\ConsultaInteligenteController@unpinTablero')->name('unpin_tablero_consulta_inteligente');
Route::get('direccion/consulta-inteligente/explorar/{entidad}', 'Direccion\ConsultaInteligenteController@explorar')->name('explorar_consulta_inteligente');
Route::get('direccion/consulta-inteligente/listar/{formato}', 'Direccion\ConsultaInteligenteController@exportar')->name('listar_consulta_inteligente');
Route::post('direccion/consulta-inteligente/explorar/{entidad}/vista', 'Direccion\ConsultaInteligenteController@guardarVista')->name('guardar_vista_consulta_inteligente');
Route::delete('direccion/consulta-inteligente/explorar/{entidad}/vista/{id}', 'Direccion\ConsultaInteligenteController@eliminarVista')->name('eliminar_vista_consulta_inteligente');
Route::post('direccion/consulta-inteligente/explorar/{entidad}/envio', 'Direccion\ConsultaInteligenteController@programarEnvio')->name('programar_envio_consulta_inteligente');
Route::post('direccion/consulta-inteligente/explorar/{entidad}/pin', 'Direccion\ConsultaInteligenteController@pinTablero')->name('pin_tablero_consulta_inteligente');
Route::post('direccion/consulta-inteligente/explorar/{entidad}/snapshot', 'Direccion\ConsultaInteligenteController@guardarSnapshot')->name('guardar_snapshot_consulta_inteligente');

Route::get('ventas/iva-ventas', 'Ventas\IvaVentasReporteController@index')->name('iva_ventas');
Route::get('ventas/listar-iva-ventas/{formato}', 'Ventas\IvaVentasReporteController@exportar')->name('listar_iva_ventas');
Route::get('ventas/comprobantes-nas', 'Ventas\ComprobantesNasBusquedaController@index')->name('comprobantes_nas');
Route::get('ventas/comprobantes-nas/pdf', 'Ventas\ComprobantesNasBusquedaController@verPdf')->name('comprobantes_nas_pdf');
Route::get('ventas/cliente-cuentacorriente-reporte', 'Ventas\ClienteCuentacorrienteReporteController@index')->name('cliente_cuentacorriente_reporte');
Route::get('ventas/listar-cliente-cuentacorriente-reporte/{formato}', 'Ventas\ClienteCuentacorrienteReporteController@exportar')->name('listar_cliente_cuentacorriente_reporte');
Route::get('ventas/ventas-por-concepto', 'Ventas\VentasPorConceptoReporteController@index')->name('ventas_por_concepto');
Route::get('ventas/listar-ventas-por-concepto/{formato}', 'Ventas\VentasPorConceptoReporteController@exportar')->name('listar_ventas_por_concepto');
Route::get('ventas/facturacion-cobranzas', 'Ventas\FacturacionCobranzasReporteController@index')->name('facturacion_cobranzas');
Route::get('ventas/listar-facturacion-cobranzas/{formato}', 'Ventas\FacturacionCobranzasReporteController@exportar')->name('listar_facturacion_cobranzas');
Route::get('ventas/libro-viajantes', 'Ventas\LibroViajantesReporteController@index')->name('libro_viajantes');
Route::get('ventas/listar-libro-viajantes/{formato}', 'Ventas\LibroViajantesReporteController@exportar')->name('listar_libro_viajantes');
Route::get('ventas/comision-vendedor-detalle', 'Ventas\ComisionVendedorReporteController@indexDetalle')->name('comision_vendedor_detalle');
Route::get('ventas/listar-comision-vendedor-detalle/{formato}', 'Ventas\ComisionVendedorReporteController@exportarDetalle')->name('listar_comision_vendedor_detalle');
Route::get('ventas/comision-vendedor', 'Ventas\ComisionVendedorReporteController@indexResumen')->name('comision_vendedor');
Route::get('ventas/listar-comision-vendedor/{formato}', 'Ventas\ComisionVendedorReporteController@exportarResumen')->name('listar_comision_vendedor');
Route::get('ventas/cot-electronico', 'Ventas\CotElectronicoController@index')->name('cot_electronico');
Route::post('ventas/cot-electronico/probar-conexion', 'Ventas\CotElectronicoController@probarConexion')->name('cot_electronico_probar_conexion');
Route::post('ventas/cot-electronico/guia/guardar', 'Ventas\CotElectronicoController@guardarGuia')->name('cot_electronico_guia_guardar');
Route::post('ventas/cot-electronico/guia/enviar', 'Ventas\CotElectronicoController@enviarGuia')->name('cot_electronico_guia_enviar');
Route::post('ventas/cot-electronico/guia/resolver-factura', 'Ventas\CotElectronicoController@resolverFacturaGuia')->name('cot_electronico_guia_resolver_factura');
Route::post('ventas/cot-electronico/guia/pendientes', 'Ventas\CotElectronicoController@pendientesGuia')->name('cot_electronico_guia_pendientes');
Route::post('ventas/cot-electronico/guia/consultar', 'Ventas\CotElectronicoController@consultarGuias')->name('cot_electronico_guia_consultar');
Route::get('ventas/listar-cot-electronico/{formato?}', 'Ventas\CotElectronicoController@exportar')->name('listar_cot_electronico');
Route::get('ventas/listar-cot-electronico-sesion/{id}/{formato?}', 'Ventas\CotElectronicoController@exportarSesion')->name('listar_cot_electronico_sesion')->where('id', '[0-9]+');
Route::get('ventas/cot-electronico/guia/{id}/suburbano-excel', 'Ventas\CotElectronicoController@exportarGuiaSuburbano')->name('cot_electronico_guia_suburbano_excel')->where('id', '[0-9]+');
Route::get('ventas/cot-configuracion', 'Ventas\CotConfiguracionController@index')->name('cot_configuracion');
Route::put('ventas/cot-configuracion', 'Ventas\CotConfiguracionController@actualizar')->name('actualizar_cot_configuracion');

// Totales de Pedidos
if ((string) config('app.empresa') === 'Calzados Ferli') {
    Route::get('ventas/reptotalpedido', 'Ventas\PedidoFerliController@indexReporteTotalPedido')->name('rep_totalpedido');
    Route::post('ventas/crearreptotalpedido', 'Ventas\PedidoFerliController@crearReporteTotalPedido')->name('crear_reptotalpedido');
    Route::get('ventas/repgeneralpedido', 'Ventas\PedidoFerliController@indexReporteGeneralPedido')->name('rep_generalpedido');
    Route::post('ventas/crearrepgeneralpedido', 'Ventas\PedidoFerliController@crearReporteGeneralPedido')->name('crear_repgeneralpedido');
    Route::get('ventas/repconsumomaterial', 'Ventas\PedidoFerliController@indexReporteConsumoMaterial')->name('rep_consumomaterial');
    Route::post('ventas/crearrepconsumomaterial', 'Ventas\PedidoFerliController@crearReporteConsumoMaterial')->name('crear_repconsumomaterial');
} else {
    Route::get('ventas/reptotalpedido', 'Ventas\PedidoController@indexReporteTotalPedido')->name('rep_totalpedido');
    Route::post('ventas/crearreptotalpedido', 'Ventas\PedidoController@crearReporteTotalPedido')->name('crear_reptotalpedido');
    Route::get('ventas/repgeneralpedido', 'Ventas\PedidoController@indexReporteGeneralPedido')->name('rep_generalpedido');
    Route::post('ventas/crearrepgeneralpedido', 'Ventas\PedidoController@crearReporteGeneralPedido')->name('crear_repgeneralpedido');
    Route::get('ventas/repconsumomaterial', 'Ventas\PedidoController@indexReporteConsumoMaterial')->name('rep_consumomaterial');
    Route::post('ventas/crearrepconsumomaterial', 'Ventas\PedidoController@crearReporteConsumoMaterial')->name('crear_repconsumomaterial');
}

// Etiquetas de OT
Route::get('ventas/repetiquetaot', 'Ventas\OrdentrabajoController@indexEtiqueta')->name('repetiquetaot');
Route::post('ventas/crearetiquetaot', 'Ventas\OrdentrabajoController@crearEtiquetaOt')->name('crear_repetiquetaot');
Route::get('ventas/generazpl', 'Ventas\OrdentrabajoController@generaZPL')->name('genera_zpl');
Route::get('ventas/generaetiquetaprueba', 'Ventas\OrdentrabajoController@generaEtiquetaPruebaOt')->name('generaetiquetaprueba');
Route::post('ventas/crearetiquetapruebaot', 'Ventas\OrdentrabajoController@crearEtiquetaPruebaOt')->name('crear_repetiquetapruebaot');

// Emision de OT
Route::get('ventas/repemisionot', 'Ventas\OrdentrabajoController@indexEmisionOT')->name('repemisionot');
Route::post('ventas/crearemisionot', 'Ventas\OrdentrabajoController@crearEmisionOt')->name('crearemisionot');
Route::post('ventas/crearemisionotpdf', 'Ventas\OrdentrabajoController@crearEmisionOtPdf')->name('crearemisionot_pdf');
Route::get('ventas/emisionot-impresora/{codigo}', 'Ventas\OrdentrabajoController@emisionOtImpresoraCodigo')->name('emisionot_impresora');
Route::get('ventas/emisionot-pdf/{codigo}', 'Ventas\OrdentrabajoController@emisionOtPdfCodigo')->name('emisionot_pdf');

// Clientes
Route::get('ventas/repcliente', 'Ventas\ClienteController@indexReporteCliente')->name('rep_cliente');
Route::post('ventas/crearrepcliente', 'Ventas\ClienteController@crearReporteCliente')->name('crear_repcliente');

// Articulos vendidos (Ferli: combinaciones / importado vs nacional)
Route::get('ventas/reparticulovendido', 'Ventas\RepArticuloVendidoController@index')->name('rep_articulovendido');
Route::post('ventas/crearreparticulovendido', 'Ventas\RepArticuloVendidoController@crearReporteArticuloVendido')->name('crear_reparticulovendido');

// Estadística de ventas por línea y artículos (Ferli: fábrica / locales / tiendas)
Route::get('ventas/estadistica-ventas-linea-articulos', 'Ventas\EstadisticaVentasLineaArticulosController@index')
    ->name('estadistica_ventas_linea_articulos');
Route::get('ventas/listar-estadistica-ventas-linea-articulos/{formato}', 'Ventas\EstadisticaVentasLineaArticulosController@exportar')
    ->name('listar_estadistica_ventas_linea_articulos');

/*
 * Vendedores
 */

Route::get('ventas/vendedor', 'Ventas\VendedorController@index')->name('vendedor');
Route::get('ventas/vendedor/crear', 'Ventas\VendedorController@crear')->name('crear_vendedor');
Route::post('ventas/vendedor', 'Ventas\VendedorController@guardar')->name('guardar_vendedor');
Route::get('ventas/vendedor/{id}/editar', 'Ventas\VendedorController@editar')->name('editar_vendedor');
Route::put('ventas/vendedor/{id}', 'Ventas\VendedorController@actualizar')->name('actualizar_vendedor');
Route::delete('ventas/vendedor/{id}', 'Ventas\VendedorController@eliminar')->name('eliminar_vendedor');

Route::get('ventas/listavendedor/{formato?}/{busqueda?}', 'Ventas\VendedorController@listar')->name('lista_vendedor');
Route::post('ventas/vendedor/workbench/preview', 'Ventas\VendedorController@previewWorkbench')->name('preview_workbench_vendedor');
Route::post('ventas/vendedor/workbench/vista', 'Ventas\VendedorController@guardarVistaListado')->name('guardar_vista_listado_vendedor');
Route::delete('ventas/vendedor/workbench/vista/{id}', 'Ventas\VendedorController@eliminarVistaListado')->name('eliminar_vista_listado_vendedor');
Route::post('ventas/vendedor/workbench/columnas', 'Ventas\VendedorController@guardarColumnasListado')->name('guardar_columnas_listado_vendedor');
Route::post('ventas/vendedor/workbench/etiquetas', 'Ventas\VendedorController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_vendedor');
Route::post('ventas/vendedor/consultavendedor', 'Ventas\VendedorController@consultavendedor')->name('consulta_vendedor');
Route::get('ventas/leervendedor/{vendedor_id}', 'Ventas\VendedorController@leeUnVendedor')->name('leer_vendedor');
Route::get('ventas/vendedor/{id}/editarremoto', 'Ventas\VendedorController@editarRemoto')->name('editar_vendedor_remoto');

/*
 * Zonas de venta
 */

Route::get('ventas/zonavta', 'Ventas\ZonavtaController@index')->name('zonavta');
Route::get('ventas/zonavta/crear', 'Ventas\ZonavtaController@crear')->name('crear_zonavta');
Route::post('ventas/zonavta', 'Ventas\ZonavtaController@guardar')->name('guardar_zonavta');
Route::get('ventas/zonavta/{id}/editar', 'Ventas\ZonavtaController@editar')->name('editar_zonavta');
Route::put('ventas/zonavta/{id}', 'Ventas\ZonavtaController@actualizar')->name('actualizar_zonavta');
Route::delete('ventas/zonavta/{id}', 'Ventas\ZonavtaController@eliminar')->name('eliminar_zonavta');

Route::get('ventas/listazonavta/{formato?}/{busqueda?}', 'Ventas\ZonavtaController@listar')->name('lista_zonavta');
Route::post('ventas/zonavta/consultazonavta', 'Ventas\ZonavtaController@consultazonavta')->name('consulta_zonavta');
Route::get('ventas/leerzonavta/{zonavta_id}', 'Ventas\ZonavtaController@leeUnaZonavta')->name('leer_zonavta');
Route::get('ventas/leerzonavtaporid/{zonavta_id}', 'Ventas\ZonavtaController@leeUnaZonavtaPorId')->name('leer_zonavta_por_id');

/*
 * Subzonas de venta
 */

Route::get('ventas/subzonavta', 'Ventas\SubzonavtaController@index')->name('subzonavta');
Route::get('ventas/subzonavta/crear', 'Ventas\SubzonavtaController@crear')->name('crear_subzonavta');
Route::post('ventas/subzonavta', 'Ventas\SubzonavtaController@guardar')->name('guardar_subzonavta');
Route::get('ventas/subzonavta/{id}/editar', 'Ventas\SubzonavtaController@editar')->name('editar_subzonavta');
Route::put('ventas/subzonavta/{id}', 'Ventas\SubzonavtaController@actualizar')->name('actualizar_subzonavta');
Route::delete('ventas/subzonavta/{id}', 'Ventas\SubzonavtaController@eliminar')->name('eliminar_subzonavta');

/*
 * Condiciones de venta
 */

Route::get('ventas/condicionventa', 'Ventas\CondicionventaController@index')->name('condicionventa');
Route::get('ventas/condicionventa/crear', 'Ventas\CondicionventaController@crear')->name('crear_condicionventa');
Route::post('ventas/condicionventa', 'Ventas\CondicionventaController@guardar')->name('guardar_condicionventa');
Route::post('ventas/condicionventa/consulta', 'Ventas\CondicionventaController@consultaCondicionventa')->name('consulta_condicionventa');
Route::get('ventas/condicionventa/leer-por-codigo/{codigo}', 'Ventas\CondicionventaController@leerPorCodigo')->name('leer_condicionventa_codigo');
Route::get('ventas/condicionventa/leer/{id}', 'Ventas\CondicionventaController@leerPorId')->name('leer_condicionventa');
Route::get('ventas/condicionventa/{id}/editar', 'Ventas\CondicionventaController@editar')->name('editar_condicionventa');
Route::put('ventas/condicionventa/{id}', 'Ventas\CondicionventaController@actualizar')->name('actualizar_condicionventa');
Route::delete('ventas/condicionventa/{id}', 'Ventas\CondicionventaController@eliminar')->name('eliminar_condicionventa');
Route::get('ventas/facturacion-mostrador-configuracion', 'Ventas\FacturacionMostradorConfiguracionController@index')->name('facturacion_mostrador_configuracion');
Route::put('ventas/facturacion-mostrador-configuracion', 'Ventas\FacturacionMostradorConfiguracionController@actualizar')->name('actualizar_facturacion_mostrador_configuracion');
Route::get('ventas/factura/api/cobranza-contado-config', 'Ventas\FacturacionController@apiCobranzaContadoConfig')->name('factura_api_cobranza_contado_config');

/*
 * Transportes
 */

Route::get('ventas/transporte', 'Ventas\TransporteController@index')->name('transporte');
Route::get('ventas/transporte/crear', 'Ventas\TransporteController@crear')->name('crear_transporte');
Route::post('ventas/transporte', 'Ventas\TransporteController@guardar')->name('guardar_transporte');
Route::get('ventas/transporte/{id}/editar', 'Ventas\TransporteController@editar')->name('editar_transporte');
Route::put('ventas/transporte/{id}', 'Ventas\TransporteController@actualizar')->name('actualizar_transporte');
Route::delete('ventas/transporte/{id}', 'Ventas\TransporteController@eliminar')->name('eliminar_transporte');

Route::post('ventas/transporte/consultatransporte', 'Ventas\TransporteController@consultaTransporte')->name('consulta_transporte');
Route::get('ventas/leertransporte/{transporte_id}', 'Ventas\TransporteController@leeTransporte')->name('leer_transporte');

/*
 * Motivos de cierre de pedido
 */

Route::get('ventas/motivocierrepedido', 'Ventas\MotivocierrepedidoController@index')->name('motivocierrepedido');
Route::get('ventas/motivocierrepedido/crear', 'Ventas\MotivocierrepedidoController@crear')->name('crear_motivocierrepedido');
Route::post('ventas/motivocierrepedido', 'Ventas\MotivocierrepedidoController@guardar')->name('guardar_motivocierrepedido');
Route::get('ventas/motivocierrepedido/{id}/editar', 'Ventas\MotivocierrepedidoController@editar')->name('editar_motivocierrepedido');
Route::put('ventas/motivocierrepedido/{id}', 'Ventas\MotivocierrepedidoController@actualizar')->name('actualizar_motivocierrepedido');
Route::delete('ventas/motivocierrepedido/{id}', 'Ventas\MotivocierrepedidoController@eliminar')->name('eliminar_motivocierrepedido');

/*
 * Tipos de empresa (clientes / ventas)
 */

Route::get('ventas/tipoempresa-cliente', 'Ventas\TipoempresaClienteController@index')->name('tipoempresa_cliente');
Route::get('ventas/tipoempresa-cliente/crear', 'Ventas\TipoempresaClienteController@crear')->name('tipoempresa_cliente_crear');
Route::post('ventas/tipoempresa-cliente', 'Ventas\TipoempresaClienteController@guardar')->name('tipoempresa_cliente_guardar');
Route::get('ventas/tipoempresa-cliente/{id}/editar', 'Ventas\TipoempresaClienteController@editar')->name('tipoempresa_cliente_editar');
Route::put('ventas/tipoempresa-cliente/{id}', 'Ventas\TipoempresaClienteController@actualizar')->name('tipoempresa_cliente_actualizar');
Route::delete('ventas/tipoempresa-cliente/{id}', 'Ventas\TipoempresaClienteController@eliminar')->name('tipoempresa_cliente_eliminar');

/*
 * Tipos suspension de clientes
 */

Route::get('ventas/tiposuspensioncliente', 'Ventas\TiposuspensionclienteController@index')->name('tiposuspensioncliente');
Route::get('ventas/tiposuspensioncliente/crear', 'Ventas\TiposuspensionclienteController@crear')->name('crear_tiposuspensioncliente');
Route::post('ventas/tiposuspensioncliente', 'Ventas\TiposuspensionclienteController@guardar')->name('guardar_tiposuspensioncliente');
Route::get('ventas/tiposuspensioncliente/{id}/editar', 'Ventas\TiposuspensionclienteController@editar')->name('editar_tiposuspensioncliente');
Route::put('ventas/tiposuspensioncliente/{id}', 'Ventas\TiposuspensionclienteController@actualizar')->name('actualizar_tiposuspensioncliente');
Route::delete('ventas/tiposuspensioncliente/{id}', 'Ventas\TiposuspensionclienteController@eliminar')->name('eliminar_tiposuspensioncliente');

/*
 * Incoterms
 */

Route::get('ventas/incoterm', 'Ventas\IncotermController@index')->name('incoterm');
Route::get('ventas/incoterm/crear', 'Ventas\IncotermController@crear')->name('crear_incoterm');
Route::post('ventas/incoterm', 'Ventas\IncotermController@guardar')->name('guardar_incoterm');
Route::post('ventas/incoterm/consulta', 'Ventas\IncotermController@consultaIncoterm')->name('consulta_incoterm');
Route::get('ventas/incoterm/leer-por-abreviatura/{abreviatura}', 'Ventas\IncotermController@leerPorAbreviatura')->name('leer_incoterm_abreviatura');
Route::get('ventas/incoterm/{id}/editar', 'Ventas\IncotermController@editar')->name('editar_incoterm');
Route::put('ventas/incoterm/{id}', 'Ventas\IncotermController@actualizar')->name('actualizar_incoterm');
Route::delete('ventas/incoterm/{id}', 'Ventas\IncotermController@eliminar')->name('eliminar_incoterm');

/*
 * Forma de pago
 */

Route::get('ventas/formapago', 'Ventas\FormapagoController@index')->name('formapago');
Route::get('ventas/formapago/crear', 'Ventas\FormapagoController@crear')->name('crear_formapago');
Route::post('ventas/formapago', 'Ventas\FormapagoController@guardar')->name('guardar_formapago');
Route::get('ventas/formapago/{id}/editar', 'Ventas\FormapagoController@editar')->name('editar_formapago');
Route::put('ventas/formapago/{id}', 'Ventas\FormapagoController@actualizar')->name('actualizar_formapago');
Route::delete('ventas/formapago/{id}', 'Ventas\FormapagoController@eliminar')->name('eliminar_formapago');

/*
 * Tipos de transacciones de ventas
 */

Route::get('ventas/tipotransaccion', 'Ventas\TipotransaccionController@index')->name('tipotransaccion');
Route::get('ventas/tipotransaccion/arca-tipos-cbte', 'Ventas\TipotransaccionController@tiposCbteArca')->name('tipotransaccion_arca_tipos_cbte');
Route::post('ventas/tipotransaccion/consultatipotransaccion', 'Ventas\TipotransaccionController@consultaTipotransaccion')->name('consulta_tipotransaccion');
Route::get('ventas/tipotransaccion/resolvertipotransaccion', 'Ventas\TipotransaccionController@resolverTipotransaccion')->name('resolver_tipotransaccion');
Route::get('ventas/leertipotransaccion/{abreviatura}', 'Ventas\TipotransaccionController@leerUnTipotransaccion')->name('leer_tipotransaccion');
Route::get('ventas/tipotransaccion/crear', 'Ventas\TipotransaccionController@crear')->name('crear_tipotransaccion');
Route::post('ventas/tipotransaccion', 'Ventas\TipotransaccionController@guardar')->name('guardar_tipotransaccion');
Route::get('ventas/tipotransaccion/{id}/editar', 'Ventas\TipotransaccionController@editar')->name('editar_tipotransaccion')->middleware('modo.consulta');
Route::put('ventas/tipotransaccion/{id}', 'Ventas\TipotransaccionController@actualizar')->name('actualizar_tipotransaccion');
Route::delete('ventas/tipotransaccion/{id}', 'Ventas\TipotransaccionController@eliminar')->name('eliminar_tipotransaccion');

/*
 * Conceptos de venta (mostrador, ítems sin artículo)
 */
Route::get('ventas/concepto-venta', 'Ventas\ConceptoVentaController@index')->name('concepto_venta');
Route::get('ventas/lista-concepto-venta/{formato?}/{busqueda?}', 'Ventas\ConceptoVentaController@listar')->name('lista_concepto_venta');
Route::get('ventas/concepto-venta/crear', 'Ventas\ConceptoVentaController@crear')->name('crear_concepto_venta');
Route::post('ventas/concepto-venta', 'Ventas\ConceptoVentaController@guardar')->name('guardar_concepto_venta');
Route::get('ventas/concepto-venta/{id}/editar', 'Ventas\ConceptoVentaController@editar')->name('editar_concepto_venta')->middleware('modo.consulta');
Route::put('ventas/concepto-venta/{id}', 'Ventas\ConceptoVentaController@actualizar')->name('actualizar_concepto_venta');
Route::delete('ventas/concepto-venta/{id}', 'Ventas\ConceptoVentaController@eliminar')->name('eliminar_concepto_venta');
Route::post('ventas/concepto-venta/consulta', 'Ventas\ConceptoVentaController@consultaConceptoVenta')->name('consulta_concepto_venta');
Route::get('ventas/concepto-venta/por-codigo/{codigo}', 'Ventas\ConceptoVentaController@leeUnConceptoPorCodigo')->name('leer_concepto_venta_codigo');

Route::get('ventas/contrato-venta', 'Ventas\ContratoVentaController@index')->name('contrato_venta');
Route::get('ventas/lista-contrato-venta/{formato?}/{busqueda?}', 'Ventas\ContratoVentaController@listar')->name('lista_contrato_venta');
Route::get('ventas/contrato-venta/crear', 'Ventas\ContratoVentaController@crear')->name('crear_contrato_venta');
Route::post('ventas/contrato-venta', 'Ventas\ContratoVentaController@guardar')->name('guardar_contrato_venta');
Route::get('ventas/contrato-venta/prefill', 'Ventas\ContratoVentaController@prefillFactura')->name('prefill_contrato_venta');
Route::post('ventas/contrato-venta/consulta', 'Ventas\ContratoVentaController@consultaContratoVenta')->name('consulta_contrato_venta');
Route::get('ventas/contrato-venta/por-codigo/{codigo}', 'Ventas\ContratoVentaController@leeUnContratoPorCodigo')->name('leer_contrato_venta_codigo');
Route::get('ventas/contrato-venta/{id}/editar', 'Ventas\ContratoVentaController@editar')->name('editar_contrato_venta')->middleware('modo.consulta');
Route::put('ventas/contrato-venta/{id}', 'Ventas\ContratoVentaController@actualizar')->name('actualizar_contrato_venta');
Route::delete('ventas/contrato-venta/{id}', 'Ventas\ContratoVentaController@eliminar')->name('eliminar_contrato_venta');

Route::get('ventas/contrato-venta-cola', 'Ventas\ContratoVentaColaController@index')->name('contrato_venta_cola');
Route::post('ventas/contrato-venta-cola/prefill-batch', 'Ventas\ContratoVentaColaController@prefillBatch')->name('prefill_batch_contrato_venta_cola');

/*
 * Puntos de venta
 */

/*
 * Configuración punto de venta gastronomía
 */
Route::get('ventas/configuracion-puntoventa-gastronomia/mesas-waitry', 'Ventas\WaitryMesaGastronomiaController@index')->name('consultar_waitry_mesa_gastronomia');
Route::get('ventas/configuracion-puntoventa-gastronomia/mesas-waitry/crear', 'Ventas\WaitryMesaGastronomiaController@crear')->name('crear_waitry_mesa_gastronomia');
Route::post('ventas/configuracion-puntoventa-gastronomia/mesas-waitry', 'Ventas\WaitryMesaGastronomiaController@guardar')->name('guardar_waitry_mesa_gastronomia');
Route::get('ventas/configuracion-puntoventa-gastronomia/mesas-waitry/{id}/editar', 'Ventas\WaitryMesaGastronomiaController@editar')->name('editar_waitry_mesa_gastronomia');
Route::put('ventas/configuracion-puntoventa-gastronomia/mesas-waitry/{id}', 'Ventas\WaitryMesaGastronomiaController@actualizar')->name('actualizar_waitry_mesa_gastronomia');
Route::delete('ventas/configuracion-puntoventa-gastronomia/mesas-waitry/{id}', 'Ventas\WaitryMesaGastronomiaController@eliminar')->name('eliminar_waitry_mesa_gastronomia');
Route::get('ventas/configuracion-puntoventa-gastronomia', 'Ventas\ConfiguracionPuntoventaGastronomiaController@index')->name('consultar_configuracion_puntoventa_gastronomia');
Route::get('ventas/configuracion-puntoventa-gastronomia/crear', 'Ventas\ConfiguracionPuntoventaGastronomiaController@crear')->name('crear_configuracion_puntoventa_gastronomia');
Route::post('ventas/configuracion-puntoventa-gastronomia', 'Ventas\ConfiguracionPuntoventaGastronomiaController@guardar')->name('guardar_configuracion_puntoventa_gastronomia');
Route::get('ventas/configuracion-puntoventa-gastronomia/{id}/editar', 'Ventas\ConfiguracionPuntoventaGastronomiaController@editar')->name('editar_configuracion_puntoventa_gastronomia');
Route::put('ventas/configuracion-puntoventa-gastronomia/{id}', 'Ventas\ConfiguracionPuntoventaGastronomiaController@actualizar')->name('actualizar_configuracion_puntoventa_gastronomia');
Route::delete('ventas/configuracion-puntoventa-gastronomia/{id}', 'Ventas\ConfiguracionPuntoventaGastronomiaController@eliminar')->name('eliminar_configuracion_puntoventa_gastronomia');
Route::get('ventas/configuracion-puntoventa-gastronomia/api/selects-por-empresa/{empresaId}', 'Ventas\ConfiguracionPuntoventaGastronomiaController@apiSelectsPorEmpresa')->name('configuracion_puntoventa_gastronomia_api_selects');

/*
 * Gastronomía — ABM y proceso
 */
Route::get('ventas/mesa-gastronomia', 'Ventas\MesaGastronomiaController@index')->name('consultar_mesa_gastronomia');
Route::get('ventas/listamesagastronomia/{formato?}/{busqueda?}', 'Ventas\MesaGastronomiaController@listar')->name('lista_mesa_gastronomia');
Route::get('ventas/mesa-gastronomia/crear', 'Ventas\MesaGastronomiaController@crear')->name('crear_mesa_gastronomia');
Route::post('ventas/mesa-gastronomia', 'Ventas\MesaGastronomiaController@guardar')->name('guardar_mesa_gastronomia');
Route::post('ventas/mesa-gastronomia/sincronizar-anita', 'Ventas\MesaGastronomiaController@sincronizarDesdeAnita')->name('sincronizar_mesa_gastronomia_anita');
Route::get('ventas/mesa-gastronomia/{id}/editar', 'Ventas\MesaGastronomiaController@editar')->name('editar_mesa_gastronomia');
Route::put('ventas/mesa-gastronomia/{id}', 'Ventas\MesaGastronomiaController@actualizar')->name('actualizar_mesa_gastronomia');
Route::delete('ventas/mesa-gastronomia/{id}', 'Ventas\MesaGastronomiaController@eliminar')->name('eliminar_mesa_gastronomia');

Route::get('ventas/ubicaciones-gastronomia', 'Ventas\UbicacionGastronomiaController@index')->name('consultar_ubicaciones_gastronomia');
Route::get('ventas/ubicaciones-gastronomia/crear', 'Ventas\UbicacionGastronomiaController@crear')->name('crear_ubicaciones_gastronomia');
Route::post('ventas/ubicaciones-gastronomia', 'Ventas\UbicacionGastronomiaController@guardar')->name('guardar_ubicaciones_gastronomia');
Route::get('ventas/ubicaciones-gastronomia/{id}/editar', 'Ventas\UbicacionGastronomiaController@editar')->name('editar_ubicaciones_gastronomia');
Route::put('ventas/ubicaciones-gastronomia/{id}', 'Ventas\UbicacionGastronomiaController@actualizar')->name('actualizar_ubicaciones_gastronomia');
Route::delete('ventas/ubicaciones-gastronomia/{id}', 'Ventas\UbicacionGastronomiaController@eliminar')->name('eliminar_ubicaciones_gastronomia');

Route::get('ventas/descuento-gastronomia', 'Ventas\DescuentoGastronomiaController@index')->name('consultar_descuento_gastronomia');
Route::get('ventas/descuento-gastronomia/crear', 'Ventas\DescuentoGastronomiaController@crear')->name('crear_descuento_gastronomia');
Route::post('ventas/descuento-gastronomia', 'Ventas\DescuentoGastronomiaController@guardar')->name('guardar_descuento_gastronomia');
Route::post('ventas/descuento-gastronomia/consultadescuento', 'Ventas\DescuentoGastronomiaController@consultaDescuento')->name('consulta_descuento_gastronomia');
Route::get('ventas/descuento-gastronomia/leer/{codigo}', 'Ventas\DescuentoGastronomiaController@leeUnDescuentoPorCodigo')->name('leer_descuento_gastronomia');
Route::post('ventas/descuento-gastronomia/sincronizar-anita', 'Ventas\DescuentoGastronomiaController@sincronizarDesdeAnita')->name('sincronizar_descuento_gastronomia_anita');
Route::get('ventas/descuento-gastronomia/{id}/editar', 'Ventas\DescuentoGastronomiaController@editar')->name('editar_descuento_gastronomia');
Route::put('ventas/descuento-gastronomia/{id}', 'Ventas\DescuentoGastronomiaController@actualizar')->name('actualizar_descuento_gastronomia');
Route::delete('ventas/descuento-gastronomia/{id}', 'Ventas\DescuentoGastronomiaController@eliminar')->name('eliminar_descuento_gastronomia');

Route::get('ventas/area-comanda-gastronomia', 'Ventas\AreaComandaGastronomiaController@index')->name('consultar_area_comanda_gastronomia');
Route::get('ventas/area-comanda-gastronomia/crear', 'Ventas\AreaComandaGastronomiaController@crear')->name('crear_area_comanda_gastronomia');
Route::post('ventas/area-comanda-gastronomia', 'Ventas\AreaComandaGastronomiaController@guardar')->name('guardar_area_comanda_gastronomia');
Route::get('ventas/area-comanda-gastronomia/{id}/editar', 'Ventas\AreaComandaGastronomiaController@editar')->name('editar_area_comanda_gastronomia');
Route::put('ventas/area-comanda-gastronomia/{id}', 'Ventas\AreaComandaGastronomiaController@actualizar')->name('actualizar_area_comanda_gastronomia');
Route::delete('ventas/area-comanda-gastronomia/{id}', 'Ventas\AreaComandaGastronomiaController@eliminar')->name('eliminar_area_comanda_gastronomia');

Route::get('ventas/totem-waitry-gastronomia', 'Ventas\TotemWaitryGastronomiaController@index')->name('consultar_totem_waitry_gastronomia');
Route::get('ventas/totem-waitry-gastronomia/crear', 'Ventas\TotemWaitryGastronomiaController@crear')->name('crear_totem_waitry_gastronomia');
Route::post('ventas/totem-waitry-gastronomia', 'Ventas\TotemWaitryGastronomiaController@guardar')->name('guardar_totem_waitry_gastronomia');
Route::get('ventas/totem-waitry-gastronomia/api/ubicaciones-por-empresa/{empresaId}', 'Ventas\TotemWaitryGastronomiaController@ubicacionesPorEmpresa')->name('totem_waitry_gastronomia_ubicaciones_por_empresa');
Route::get('ventas/totem-waitry-gastronomia/{id}/editar', 'Ventas\TotemWaitryGastronomiaController@editar')->name('editar_totem_waitry_gastronomia');
Route::put('ventas/totem-waitry-gastronomia/{id}', 'Ventas\TotemWaitryGastronomiaController@actualizar')->name('actualizar_totem_waitry_gastronomia');
Route::delete('ventas/totem-waitry-gastronomia/{id}', 'Ventas\TotemWaitryGastronomiaController@eliminar')->name('eliminar_totem_waitry_gastronomia');

Route::get('ventas/transferencia-gastronomia', 'Ventas\TransferenciaVentaGastronomiaController@index')->name('transferencia_gastronomia_crown');
Route::post('ventas/transferencia-gastronomia/preview', 'Ventas\TransferenciaVentaGastronomiaController@previsualizar')->name('previsualizar_transferencia_gastronomia_crown');
Route::post('ventas/transferencia-gastronomia', 'Ventas\TransferenciaVentaGastronomiaController@confirmar')->name('confirmar_transferencia_gastronomia_crown');

Route::get('ventas/transferencia-pxsol', 'Ventas\TransferenciaPxsolController@index')->name('transferencia_pxsol_crown');
Route::post('ventas/transferencia-pxsol/preview', 'Ventas\TransferenciaPxsolController@previsualizar')->name('previsualizar_transferencia_pxsol_crown');
Route::post('ventas/transferencia-pxsol', 'Ventas\TransferenciaPxsolController@confirmar')->name('confirmar_transferencia_pxsol_crown');

Route::get('ventas/transferencia-pxsol-api', 'Ventas\TransferenciaPxsolApiController@index')->name('transferencia_pxsol_api_crown');
Route::post('ventas/transferencia-pxsol-api/preview', 'Ventas\TransferenciaPxsolApiController@previsualizar')->name('previsualizar_transferencia_pxsol_api_crown');
Route::post('ventas/transferencia-pxsol-api/precargar-clientes', 'Ventas\TransferenciaPxsolApiController@precargarClientes')->name('precargar_clientes_transferencia_pxsol_api_crown');
Route::post('ventas/transferencia-pxsol-api', 'Ventas\TransferenciaPxsolApiController@confirmar')->name('confirmar_transferencia_pxsol_api_crown');

Route::get('ventas/transferencia-control', 'Ventas\TransferenciaCrownControlController@index')->name('transferencia_control_crown');
Route::get('ventas/listar-transferencia-control/{formato}', 'Ventas\TransferenciaCrownControlController@exportar')->name('listar_transferencia_control_crown');

Route::get('ventas/gastronomia/maquinas-vending', 'Ventas\MaquinavendingController@index')->name('consultar_maquinavending_gastronomia');
Route::get('ventas/gastronomia/maquinas-vending/crear', 'Ventas\MaquinavendingController@crear')->name('crear_maquinavending_gastronomia');
Route::post('ventas/gastronomia/maquinas-vending', 'Ventas\MaquinavendingController@guardar')->name('guardar_maquinavending_gastronomia');
Route::post('ventas/gastronomia/maquinas-vending/sincronizar-anita', 'Ventas\MaquinavendingController@sincronizarDesdeAnita')->name('sincronizar_maquinavending_gastronomia_anita');
Route::get('ventas/gastronomia/maquinas-vending/api/selects-por-empresa/{empresaId}', 'Ventas\MaquinavendingController@selectsPorEmpresa')->name('maquinavending_gastronomia_selects_por_empresa');
Route::get('ventas/gastronomia/maquinas-vending/{id}/editar', 'Ventas\MaquinavendingController@editar')->name('editar_maquinavending_gastronomia');
Route::put('ventas/gastronomia/maquinas-vending/{id}', 'Ventas\MaquinavendingController@actualizar')->name('actualizar_maquinavending_gastronomia');
Route::delete('ventas/gastronomia/maquinas-vending/{id}', 'Ventas\MaquinavendingController@eliminar')->name('eliminar_maquinavending_gastronomia');

Route::get('ventas/gastronomia/viandas/tipos-menu', 'Ventas\ViandaTipoMenuController@index')->name('consultar_vianda_tipo_menu_gastronomia');
Route::get('ventas/gastronomia/viandas/tipos-menu/crear', 'Ventas\ViandaTipoMenuController@crear')->name('crear_vianda_tipo_menu_gastronomia');
Route::post('ventas/gastronomia/viandas/tipos-menu', 'Ventas\ViandaTipoMenuController@guardar')->name('guardar_vianda_tipo_menu_gastronomia');
Route::get('ventas/gastronomia/viandas/tipos-menu/{id}/editar', 'Ventas\ViandaTipoMenuController@editar')->name('editar_vianda_tipo_menu_gastronomia');
Route::put('ventas/gastronomia/viandas/tipos-menu/{id}', 'Ventas\ViandaTipoMenuController@actualizar')->name('actualizar_vianda_tipo_menu_gastronomia');
Route::post('ventas/gastronomia/viandas/tipos-menu/{id}/replicar', 'Ventas\ViandaTipoMenuController@replicar')->name('replicar_vianda_tipo_menu_gastronomia');
Route::delete('ventas/gastronomia/viandas/tipos-menu/{id}', 'Ventas\ViandaTipoMenuController@eliminar')->name('eliminar_vianda_tipo_menu_gastronomia');

Route::get('ventas/gastronomia/viandas/usuarios', 'Ventas\ViandaUsuarioController@index')->name('consultar_vianda_usuario_gastronomia');
Route::get('ventas/gastronomia/viandas/usuarios-listado/{formato?}/{busqueda?}', 'Ventas\ViandaUsuarioController@listar')->name('lista_vianda_usuario');
Route::get('ventas/gastronomia/viandas/usuarios/crear', 'Ventas\ViandaUsuarioController@crear')->name('crear_vianda_usuario_gastronomia');
Route::post('ventas/gastronomia/viandas/usuarios', 'Ventas\ViandaUsuarioController@guardar')->name('guardar_vianda_usuario_gastronomia');
Route::get('ventas/gastronomia/viandas/usuarios/{id}/editar', 'Ventas\ViandaUsuarioController@editar')->name('editar_vianda_usuario_gastronomia')->middleware('modo.consulta');
Route::put('ventas/gastronomia/viandas/usuarios/{id}', 'Ventas\ViandaUsuarioController@actualizar')->name('actualizar_vianda_usuario_gastronomia')->middleware('modo.consulta');
Route::delete('ventas/gastronomia/viandas/usuarios/{id}', 'Ventas\ViandaUsuarioController@eliminar')->name('eliminar_vianda_usuario_gastronomia');

Route::get('ventas/gastronomia/viandas/configuracion-terminal', 'Ventas\ConfiguracionTerminalViandaController@index')->name('consultar_configuracion_terminal_vianda');
Route::get('ventas/gastronomia/viandas/configuracion-terminal/crear', 'Ventas\ConfiguracionTerminalViandaController@crear')->name('crear_configuracion_terminal_vianda');
Route::post('ventas/gastronomia/viandas/configuracion-terminal', 'Ventas\ConfiguracionTerminalViandaController@guardar')->name('guardar_configuracion_terminal_vianda');
Route::get('ventas/gastronomia/viandas/configuracion-terminal/api/depositos/{empresaId}', 'Ventas\ConfiguracionTerminalViandaController@apiDepositosPorEmpresa')->name('configuracion_terminal_vianda_api_depositos');
Route::get('ventas/gastronomia/viandas/configuracion-terminal/{id}/editar', 'Ventas\ConfiguracionTerminalViandaController@editar')->name('editar_configuracion_terminal_vianda');
Route::put('ventas/gastronomia/viandas/configuracion-terminal/{id}', 'Ventas\ConfiguracionTerminalViandaController@actualizar')->name('actualizar_configuracion_terminal_vianda');
Route::delete('ventas/gastronomia/viandas/configuracion-terminal/{id}', 'Ventas\ConfiguracionTerminalViandaController@eliminar')->name('eliminar_configuracion_terminal_vianda');

Route::get('ventas/gastronomia/viandas/proceso', 'Ventas\ViandaProcesoController@index')->name('proceso_vianda_gastronomia');
Route::get('ventas/gastronomia/viandas/proceso/api/estado', 'Ventas\ViandaProcesoController@apiEstado')->name('proceso_vianda_api_estado');
Route::post('ventas/gastronomia/viandas/proceso/api/login', 'Ventas\ViandaProcesoController@apiLogin')->name('proceso_vianda_api_login');
Route::post('ventas/gastronomia/viandas/proceso/api/marchar', 'Ventas\ViandaProcesoController@apiMarchar')->name('proceso_vianda_api_marchar');
Route::post('ventas/gastronomia/viandas/proceso/api/reimprimir', 'Ventas\ViandaProcesoController@apiReimprimir')->name('proceso_vianda_api_reimprimir');
Route::post('ventas/gastronomia/viandas/proceso/api/logout', 'Ventas\ViandaProcesoController@apiLogout')->name('proceso_vianda_api_logout');

Route::get('ventas/gastronomia/viandas/reporte', 'Ventas\ViandaReporteController@index')->name('consultar_reporte_vianda_gastronomia');
Route::get('ventas/gastronomia/viandas/listar-reporte/{formato}', 'Ventas\ViandaReporteController@exportar')->name('listar_reporte_vianda_gastronomia');

Route::get('ventas/gastronomia/viandas/dia', 'Ventas\ViandaDiaController@index')->name('viandas_dia_gastronomia')->middleware('modo.consulta');
Route::get('ventas/gastronomia/viandas/dia/{consumoId}/ver', 'Ventas\ViandaDiaController@ver')->name('viandas_dia_ver')->whereNumber('consumoId')->middleware('modo.consulta');
Route::post('ventas/gastronomia/viandas/dia/{consumoId}/reimprimir', 'Ventas\ViandaDiaController@reimprimir')->name('viandas_dia_reimprimir')->whereNumber('consumoId');
Route::post('ventas/gastronomia/viandas/dia/{consumoId}/borrar', 'Ventas\ViandaDiaController@borrar')->name('viandas_dia_borrar')->whereNumber('consumoId');

Route::get('ventas/gastronomia/maquinas-vending/rendiciones', 'Ventas\MaquinavendingRendicionController@index')->name('consultar_maquinavending_rendicion_gastronomia');
Route::get('ventas/listar-maquinavending-rendicion/{formato?}/{busqueda?}', 'Ventas\MaquinavendingRendicionController@listar')->name('lista_maquinavending_rendicion');
Route::get('ventas/gastronomia/maquinas-vending/rendiciones/crear', 'Ventas\MaquinavendingRendicionController@crear')->name('crear_maquinavending_rendicion_gastronomia');
Route::post('ventas/gastronomia/maquinas-vending/rendiciones', 'Ventas\MaquinavendingRendicionController@guardar')->name('guardar_maquinavending_rendicion_gastronomia');
Route::get('ventas/gastronomia/maquinas-vending/rendiciones/{id}/editar', 'Ventas\MaquinavendingRendicionController@editar')->name('editar_maquinavending_rendicion_gastronomia');
Route::put('ventas/gastronomia/maquinas-vending/rendiciones/{id}', 'Ventas\MaquinavendingRendicionController@actualizar')->name('actualizar_maquinavending_rendicion_gastronomia');
Route::delete('ventas/gastronomia/maquinas-vending/rendiciones/{id}', 'Ventas\MaquinavendingRendicionController@eliminar')->name('eliminar_maquinavending_rendicion_gastronomia');
Route::get('ventas/gastronomia/maquinas-vending/rendiciones/{id}/comprobante', 'Ventas\MaquinavendingRendicionController@comprobante')->name('maquinavending_rendicion_comprobante');
Route::get('ventas/gastronomia/maquinas-vending/rendiciones/api/empresa/{empresaId}/maquinas', 'Ventas\MaquinavendingRendicionController@apiMaquinasPorEmpresa')->name('maquinavending_rendicion_api_maquinas');
Route::get('ventas/gastronomia/maquinas-vending/rendiciones/api/maquina/{maquinavendingId}/articulos', 'Ventas\MaquinavendingRendicionController@apiArticulosMaquina')->name('maquinavending_rendicion_api_articulos');
Route::get('ventas/gastronomia/maquinas-vending/rendiciones/api/cuentas-caja', 'Ventas\MaquinavendingRendicionController@apiCuentasCaja')->name('maquinavending_rendicion_api_cuentas_caja');

Route::get('ventas/mozo-gastronomia', 'Ventas\MozoGastronomiaController@index')->name('consultar_mozo_gastronomia');
Route::get('ventas/listamozogastronomia/{formato?}/{busqueda?}', 'Ventas\MozoGastronomiaController@listar')->name('lista_mozo_gastronomia');
Route::get('ventas/mozo-gastronomia/crear', 'Ventas\MozoGastronomiaController@crear')->name('crear_mozo_gastronomia');
Route::get('ventas/mozo-gastronomia/proximo-codigo', 'Ventas\MozoGastronomiaController@proximoCodigo')->name('proximo_codigo_mozo_gastronomia');
Route::post('ventas/mozo-gastronomia', 'Ventas\MozoGastronomiaController@guardar')->name('guardar_mozo_gastronomia');
Route::post('ventas/mozo-gastronomia/consultamozo', 'Ventas\MozoGastronomiaController@consultaMozo')->name('consulta_mozo_gastronomia');
Route::get('ventas/mozo-gastronomia/leer/{codigo}', 'Ventas\MozoGastronomiaController@leeUnMozoPorCodigo')->name('leer_mozo_gastronomia');
Route::post('ventas/mozo-gastronomia/sincronizar-anita', 'Ventas\MozoGastronomiaController@sincronizarDesdeAnita')->name('sincronizar_mozo_gastronomia_anita');
Route::get('ventas/mozo-gastronomia/{id}/editar', 'Ventas\MozoGastronomiaController@editar')->name('editar_mozo_gastronomia');
Route::put('ventas/mozo-gastronomia/{id}', 'Ventas\MozoGastronomiaController@actualizar')->name('actualizar_mozo_gastronomia');
Route::delete('ventas/mozo-gastronomia/{id}', 'Ventas\MozoGastronomiaController@eliminar')->name('eliminar_mozo_gastronomia');

Route::get('ventas/gastronomia/canjes/cliente-vip', 'Ventas\ClienteVipGastronomiaController@index')->name('consultar_cliente_vip_gastronomia');
Route::get('ventas/listaclientevipgastronomia/{formato?}/{busqueda?}', 'Ventas\ClienteVipGastronomiaController@listar')->name('lista_cliente_vip_gastronomia');
Route::get('ventas/gastronomia/canjes/cliente-vip/crear', 'Ventas\ClienteVipGastronomiaController@crear')->name('crear_cliente_vip_gastronomia');
Route::post('ventas/gastronomia/canjes/cliente-vip', 'Ventas\ClienteVipGastronomiaController@guardar')->name('guardar_cliente_vip_gastronomia');
Route::post('ventas/gastronomia/canjes/cliente-vip/sincronizar-anita', 'Ventas\ClienteVipGastronomiaController@sincronizarDesdeAnita')->name('sincronizar_cliente_vip_gastronomia_anita');
Route::get('ventas/gastronomia/canjes/cliente-vip/{id}/editar', 'Ventas\ClienteVipGastronomiaController@editar')->name('editar_cliente_vip_gastronomia');
Route::put('ventas/gastronomia/canjes/cliente-vip/{id}', 'Ventas\ClienteVipGastronomiaController@actualizar')->name('actualizar_cliente_vip_gastronomia');
Route::delete('ventas/gastronomia/canjes/cliente-vip/{id}', 'Ventas\ClienteVipGastronomiaController@eliminar')->name('eliminar_cliente_vip_gastronomia');

Route::get('ventas/gastronomia/canjes/cliente-vip-emita', 'Ventas\ClienteVipEmitaConsultaController@index')
    ->name('consultar_cliente_vip_emita');
Route::get('ventas/gastronomia/canjes/cliente-vip-emita/{modo}', 'Ventas\ClienteVipEmitaConsultaController@redirigirModo')
    ->where('modo', 'nombre|alias');
Route::get('ventas/gastronomia/canjes/lista-cliente-vip-emita/{formato}', 'Ventas\ClienteVipEmitaConsultaController@exportar')
    ->name('lista_cliente_vip_emita');
Route::get('ventas/gastronomia/canjes/lista-cliente-vip-emita-nombre/{formato}', 'Ventas\ClienteVipEmitaConsultaController@redirigirExportacion');
Route::get('ventas/gastronomia/canjes/lista-cliente-vip-emita-alias/{formato}', 'Ventas\ClienteVipEmitaConsultaController@redirigirExportacion');

Route::get('ventas/gastronomia/canjes/listado-marketing', 'Ventas\CanjeMarketingListadoController@index')->name('canje_marketing_listado')->middleware('modo.consulta');
Route::get('ventas/lista-canje-marketing-gastronomia/{formato}', 'Ventas\CanjeMarketingListadoController@exportar')->name('lista_canje_marketing_gastronomia');

Route::get('ventas/gastronomia/canjes/proceso-facturacion', 'Ventas\CanjeMarketingProcesoFacturacionController@index')->name('canje_marketing_proceso_facturacion');
Route::prefix('ventas/gastronomia/canjes/api')->group(function () {
    Route::get('config', 'Ventas\CanjeMarketingProcesoFacturacionController@apiConfig')->name('canje_marketing_api_config');
    Route::post('autenticar-mozo', 'Ventas\CanjeMarketingProcesoFacturacionController@apiAutenticarMozo')->name('canje_marketing_api_autenticar_mozo');
    Route::get('cuentas-activas', 'Ventas\CanjeMarketingProcesoFacturacionController@apiCuentasActivas')->name('canje_marketing_api_cuentas_activas');
    Route::post('abrir-cuenta', 'Ventas\CanjeMarketingProcesoFacturacionController@apiAbrirCuenta')->name('canje_marketing_api_abrir_cuenta');
    Route::get('cuenta/{id}', 'Ventas\CanjeMarketingProcesoFacturacionController@apiCuentaVer')->name('canje_marketing_api_cuenta_ver');
    Route::patch('cuenta/{id}', 'Ventas\CanjeMarketingProcesoFacturacionController@apiActualizarCuenta')->name('canje_marketing_api_cuenta_actualizar');
    Route::post('cuenta/{id}/cerrar', 'Ventas\CanjeMarketingProcesoFacturacionController@apiCerrarCuenta')->name('canje_marketing_api_cerrar_cuenta');
    Route::post('cuentas-activas/cerrar-todas', 'Ventas\CanjeMarketingProcesoFacturacionController@apiCerrarTodasCuentas')->name('canje_marketing_api_cerrar_todas_cuentas');
    Route::post('cuenta/{id}/linea', 'Ventas\CanjeMarketingProcesoFacturacionController@apiAgregarLinea')->name('canje_marketing_api_agregar_linea');
    Route::patch('cuenta/{cuentaId}/linea/{lineaId}', 'Ventas\CanjeMarketingProcesoFacturacionController@apiActualizarCantidadLinea')->name('canje_marketing_api_actualizar_linea');
    Route::delete('cuenta/{cuentaId}/linea/{lineaId}', 'Ventas\CanjeMarketingProcesoFacturacionController@apiEliminarLinea')->name('canje_marketing_api_eliminar_linea');
    Route::get('articulo-catalogo-por-sku', 'Ventas\CanjeMarketingProcesoFacturacionController@apiArticuloCatalogoPorSku')->name('canje_marketing_api_articulo_sku');
    Route::get('articulos-catalogo', 'Ventas\CanjeMarketingProcesoFacturacionController@apiArticulosCatalogo')->name('canje_marketing_api_articulos_catalogo');
    Route::get('opcionales-articulo/{articuloId}', 'Ventas\CanjeMarketingProcesoFacturacionController@apiOpcionalesArticulo')->name('canje_marketing_api_opcionales');
    Route::post('validar-emision', 'Ventas\CanjeMarketingProcesoFacturacionController@apiValidarEmision')->name('canje_marketing_api_validar_emision');
    Route::post('emitir-factura', 'Ventas\CanjeMarketingProcesoFacturacionController@apiEmitirFactura')->name('canje_marketing_api_emitir_factura');
    Route::get('descuento-prefijado', 'Ventas\CanjeMarketingProcesoFacturacionController@apiDescuentoPrefijado')->name('canje_marketing_api_descuento_prefijado');
    Route::post('consulta-mozo', 'Ventas\CanjeMarketingProcesoFacturacionController@apiConsultaMozo')->name('canje_marketing_api_consulta_mozo');
    Route::get('mozo/leer-codigo/{codigo}', 'Ventas\CanjeMarketingProcesoFacturacionController@apiMozoPorCodigo')->name('canje_marketing_api_mozo_codigo');
    Route::get('mozo/leer-id/{id}', 'Ventas\CanjeMarketingProcesoFacturacionController@apiMozoPorId')->name('canje_marketing_api_mozo_id');
    Route::post('consulta-cliente-vip', 'Ventas\CanjeMarketingProcesoFacturacionController@apiConsultaClienteVip')->name('canje_marketing_api_consulta_cliente_vip');
    Route::post('consulta-cliente-vip-emita', 'Ventas\CanjeMarketingProcesoFacturacionController@apiConsultaClienteVipEmita')->name('canje_marketing_api_consulta_cliente_vip_emita');
    Route::post('cliente-vip/desde-emita', 'Ventas\CanjeMarketingProcesoFacturacionController@apiElegirClienteVipEmita')->name('canje_marketing_api_cliente_vip_desde_emita');
    Route::get('cliente-vip/leer/{codigo}', 'Ventas\CanjeMarketingProcesoFacturacionController@apiClienteVipPorCodigo')->name('canje_marketing_api_cliente_vip_codigo');
    Route::post('cliente-vip/wigos', 'Ventas\CanjeMarketingProcesoFacturacionController@apiClienteVipWigos')->name('canje_marketing_api_cliente_vip_wigos');
});

Route::get('ventas/turno-gastronomia', 'Ventas\TurnoGastronomiaController@index')->name('consultar_turno_gastronomia');
Route::get('ventas/turno-gastronomia/crear', 'Ventas\TurnoGastronomiaController@crear')->name('crear_turno_gastronomia');
Route::post('ventas/turno-gastronomia', 'Ventas\TurnoGastronomiaController@guardar')->name('guardar_turno_gastronomia');
Route::get('ventas/turno-gastronomia/{id}/editar', 'Ventas\TurnoGastronomiaController@editar')->name('editar_turno_gastronomia');
Route::put('ventas/turno-gastronomia/{id}', 'Ventas\TurnoGastronomiaController@actualizar')->name('actualizar_turno_gastronomia');
Route::delete('ventas/turno-gastronomia/{id}', 'Ventas\TurnoGastronomiaController@eliminar')->name('eliminar_turno_gastronomia');

Route::get('ventas/categoria-fidelidad-gastronomia', 'Ventas\CategoriafidelidadGastronomiaController@index')->name('consultar_categoria_fidelidad_gastronomia');
Route::get('ventas/categoria-fidelidad-gastronomia/crear', 'Ventas\CategoriafidelidadGastronomiaController@crear')->name('crear_categoria_fidelidad_gastronomia');
Route::post('ventas/categoria-fidelidad-gastronomia', 'Ventas\CategoriafidelidadGastronomiaController@guardar')->name('guardar_categoria_fidelidad_gastronomia');
Route::post('ventas/categoria-fidelidad-gastronomia/sincronizar-anita', 'Ventas\CategoriafidelidadGastronomiaController@sincronizarDesdeAnita')->name('sincronizar_categoria_fidelidad_gastronomia_anita');
Route::get('ventas/categoria-fidelidad-gastronomia/{id}/editar', 'Ventas\CategoriafidelidadGastronomiaController@editar')->name('editar_categoria_fidelidad_gastronomia');
Route::put('ventas/categoria-fidelidad-gastronomia/{id}', 'Ventas\CategoriafidelidadGastronomiaController@actualizar')->name('actualizar_categoria_fidelidad_gastronomia');
Route::delete('ventas/categoria-fidelidad-gastronomia/{id}', 'Ventas\CategoriafidelidadGastronomiaController@eliminar')->name('eliminar_categoria_fidelidad_gastronomia');

Route::get('ventas/gastronomia/proceso-facturacion', 'Ventas\GastronomiaProcesoFacturacionController@index')->name('gastronomia_proceso_facturacion');

// POS Crown (módulo aislado; no usa Waitry)
Route::get('ventas/gastronomia-crown/pos', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@index')->name('gastronomia_crown_pos');
Route::get('ventas/gastronomia-crown/api/config', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiConfig')->name('gastronomia_crown_api_config');
Route::post('ventas/gastronomia-crown/api/mozo/login', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiLoginMozo')->name('gastronomia_crown_api_mozo_login');
Route::post('ventas/gastronomia-crown/api/mozo/logout', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiLogoutMozo')->name('gastronomia_crown_api_mozo_logout');
Route::get('ventas/gastronomia-crown/api/mesas', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiMesas')->name('gastronomia_crown_api_mesas');
Route::get('ventas/gastronomia-crown/api/cuentas', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiCuentasActivas')->name('gastronomia_crown_api_cuentas');
Route::post('ventas/gastronomia-crown/api/abrir-mesa', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiAbrirMesa')->name('gastronomia_crown_api_abrir_mesa');
Route::post('ventas/gastronomia-crown/api/abrir-cuenta', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiAbrirCuenta')->name('gastronomia_crown_api_abrir_cuenta');
Route::get('ventas/gastronomia-crown/api/cuenta/{id}', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiCuentaVer')->name('gastronomia_crown_api_cuenta_ver');
Route::post('ventas/gastronomia-crown/api/cuenta/{id}/linea', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiAgregarLinea')->name('gastronomia_crown_api_agregar_linea');
Route::post('ventas/gastronomia-crown/api/cuenta/{cuentaId}/linea/{lineaId}/marcar', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiMarcarLinea')->name('gastronomia_crown_api_marcar_linea');
Route::post('ventas/gastronomia-crown/api/cuenta/{cuentaId}/linea/{lineaId}/cantidad', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiCantidadLinea')->name('gastronomia_crown_api_cantidad_linea');
Route::post('ventas/gastronomia-crown/api/cuenta/{cuentaId}/linea/{lineaId}/observacion', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiObservacionLinea')->name('gastronomia_crown_api_obs_linea');
Route::post('ventas/gastronomia-crown/api/cuenta/{cuentaId}/linea/{lineaId}/void', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiVoidLinea')->name('gastronomia_crown_api_void_linea');
Route::post('ventas/gastronomia-crown/api/cuenta/{id}/separador', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiSeparador')->name('gastronomia_crown_api_separador');
Route::post('ventas/gastronomia-crown/api/cuenta/{id}/anular', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiAnularCuenta')->name('gastronomia_crown_api_anular');
Route::post('ventas/gastronomia-crown/api/cuenta/{id}/cerrar', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiCerrarCuenta')->name('gastronomia_crown_api_cerrar_cuenta');
Route::post('ventas/gastronomia-crown/api/cuentas/cerrar-todas', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiCerrarTodasCuentas')->name('gastronomia_crown_api_cerrar_todas_cuentas');
Route::post('ventas/gastronomia-crown/api/cuenta/{id}/marcha', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiMarcha')->name('gastronomia_crown_api_marcha');
Route::post('ventas/gastronomia-crown/api/cuenta/{id}/obs-mesa', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiObsMesa')->name('gastronomia_crown_api_obs_mesa');
Route::get('ventas/gastronomia-crown/api/articulo', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiArticulo')->name('gastronomia_crown_api_articulo');
Route::post('ventas/gastronomia-crown/api/cuenta/{id}/descuento', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiDescuento')->name('gastronomia_crown_api_descuento');
Route::post('ventas/gastronomia-crown/api/cuenta/{id}/cliente', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiCliente')->name('gastronomia_crown_api_cliente');
Route::post('ventas/gastronomia-crown/api/cuenta/{id}/transferir', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiTransferir')->name('gastronomia_crown_api_transferir');
Route::post('ventas/gastronomia-crown/api/cuenta/{id}/cobrar', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiCobrar')->name('gastronomia_crown_api_cobrar');
Route::get('ventas/gastronomia-crown/api/cuentas-caja', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiCuentasCaja')->name('gastronomia_crown_api_cuentas_caja');
Route::get('ventas/gastronomia-crown/api/resolver-descuento', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiResolverDescuento')->name('gastronomia_crown_api_resolver_descuento');
Route::get('ventas/gastronomia-crown/api/areas-kds', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiAreasKds')->name('gastronomia_crown_api_areas_kds');
Route::post('ventas/gastronomia-crown/api/cuenta/{cuentaId}/linea/{lineaId}/destino', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiDestinoLinea')->name('gastronomia_crown_api_destino_linea');
Route::post('ventas/gastronomia-crown/api/cuenta/{id}/lista-precio', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiListaPrecio')->name('gastronomia_crown_api_lista_precio');
Route::get('ventas/gastronomia-crown/api/opcionales-articulo/{articuloId}', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiOpcionalesArticulo')->name('gastronomia_crown_api_opcionales_articulo');
Route::post('ventas/gastronomia-crown/api/cuenta/{cuentaId}/linea/{lineaId}/opcionales', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiOpcionalesLinea')->name('gastronomia_crown_api_opcionales_linea');
Route::get('ventas/gastronomia-crown/api/articulo/{articuloId}/receta', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiRecetaArticulo')->name('gastronomia_crown_api_receta_articulo');

// Configuración de PC del POS Crown (mismo ítem de menú que Config. terminales gastronomía en AGG)
Route::get('ventas/gastronomia-crown/configuracion-pc', 'Ventas\GastronomiaCrown\ConfiguracionPcGastronomiaCrownController@index')->name('consultar_configuracion_pc_gastronomia_crown');
Route::get('ventas/gastronomia-crown/configuracion-pc/crear', 'Ventas\GastronomiaCrown\ConfiguracionPcGastronomiaCrownController@crear')->name('crear_configuracion_pc_gastronomia_crown');
Route::post('ventas/gastronomia-crown/configuracion-pc', 'Ventas\GastronomiaCrown\ConfiguracionPcGastronomiaCrownController@guardar')->name('guardar_configuracion_pc_gastronomia_crown');
Route::get('ventas/gastronomia-crown/configuracion-pc/{id}/editar', 'Ventas\GastronomiaCrown\ConfiguracionPcGastronomiaCrownController@editar')->name('editar_configuracion_pc_gastronomia_crown');
Route::put('ventas/gastronomia-crown/configuracion-pc/{id}', 'Ventas\GastronomiaCrown\ConfiguracionPcGastronomiaCrownController@actualizar')->name('actualizar_configuracion_pc_gastronomia_crown');
Route::delete('ventas/gastronomia-crown/configuracion-pc/{id}', 'Ventas\GastronomiaCrown\ConfiguracionPcGastronomiaCrownController@eliminar')->name('eliminar_configuracion_pc_gastronomia_crown');

Route::get('ventas/gastronomia-crown/configuracion-cuentacaja-sala', 'Ventas\GastronomiaCrown\GastronomiaCrownSalaCuentacajaController@index')->name('consultar_gastro_crown_sala_cuentacaja');
Route::put('ventas/gastronomia-crown/configuracion-cuentacaja-sala', 'Ventas\GastronomiaCrown\GastronomiaCrownSalaCuentacajaController@actualizar')->name('actualizar_gastro_crown_sala_cuentacaja');

// KDS visual por sala (cocina)
Route::get('ventas/gastronomia-crown/kds', 'Ventas\GastronomiaCrown\GastronomiaCrownKdsController@index')->name('gastronomia_crown_kds');
Route::get('ventas/gastronomia-crown/kds/api/estado', 'Ventas\GastronomiaCrown\GastronomiaCrownKdsController@apiEstado')->name('gastronomia_crown_kds_api_estado');
Route::post('ventas/gastronomia-crown/kds/api/comanda/{comandaId}/estado', 'Ventas\GastronomiaCrown\GastronomiaCrownKdsController@apiCambiarEstado')->name('gastronomia_crown_kds_api_cambiar_estado');
Route::post('ventas/gastronomia-crown/kds/api/estacion', 'Ventas\GastronomiaCrown\GastronomiaCrownKdsController@apiGuardarEstacion')->name('gastronomia_crown_kds_api_estacion');

// Planos de mesas (ABM con editor gráfico Konva) + estado de planos para el POS
Route::get('ventas/gastronomia-crown/plano-mesa', 'Ventas\GastronomiaCrown\GastronomiaCrownPlanoMesaController@index')->name('consultar_plano_mesa_gastronomia_crown');
Route::get('ventas/gastronomia-crown/plano-mesa/crear', 'Ventas\GastronomiaCrown\GastronomiaCrownPlanoMesaController@crear')->name('crear_plano_mesa_gastronomia_crown');
Route::get('ventas/gastronomia-crown/listaplanomesa/{formato?}/{busqueda?}', 'Ventas\GastronomiaCrown\GastronomiaCrownPlanoMesaController@listar')->name('lista_plano_mesa_gastronomia_crown');
Route::post('ventas/gastronomia-crown/plano-mesa', 'Ventas\GastronomiaCrown\GastronomiaCrownPlanoMesaController@guardar')->name('guardar_plano_mesa_gastronomia_crown');
Route::get('ventas/gastronomia-crown/plano-mesa/api/mesas-sala', 'Ventas\GastronomiaCrown\GastronomiaCrownPlanoMesaController@apiMesasSala')->name('gastronomia_crown_plano_api_mesas_sala');
Route::get('ventas/gastronomia-crown/plano-mesa/{id}/editar', 'Ventas\GastronomiaCrown\GastronomiaCrownPlanoMesaController@editar')->name('editar_plano_mesa_gastronomia_crown');
Route::put('ventas/gastronomia-crown/plano-mesa/{id}', 'Ventas\GastronomiaCrown\GastronomiaCrownPlanoMesaController@actualizar')->name('actualizar_plano_mesa_gastronomia_crown');
Route::delete('ventas/gastronomia-crown/plano-mesa/{id}', 'Ventas\GastronomiaCrown\GastronomiaCrownPlanoMesaController@eliminar')->name('eliminar_plano_mesa_gastronomia_crown');
Route::post('ventas/gastronomia-crown/plano-mesa/{id}/layout', 'Ventas\GastronomiaCrown\GastronomiaCrownPlanoMesaController@apiGuardarLayout')->name('gastronomia_crown_plano_api_guardar_layout');
Route::get('ventas/gastronomia-crown/api/planos-estado', 'Ventas\GastronomiaCrown\GastronomiaCrownPosController@apiPlanosEstado')->name('gastronomia_crown_api_planos_estado');

// Cierre X por mozo → rendición de tesorería (Crown)
Route::get('ventas/gastronomia-crown/cierre-x', 'Ventas\GastronomiaCrown\GastronomiaCrownCierreXController@index')->name('gastronomia_crown_cierre_x');
Route::post('ventas/gastronomia-crown/cierre-x/rendicion', 'Ventas\GastronomiaCrown\GastronomiaCrownCierreXController@crearRendicion')->name('gastronomia_crown_cierre_x_crear_rendicion');

Route::get('ventas/gastronomia-crown/saneamiento', 'Ventas\GastronomiaCrown\GastronomiaCrownSaneamientoController@index')->name('gastronomia_crown_saneamiento');
Route::post('ventas/gastronomia-crown/saneamiento/api/cerrar-cuentas', 'Ventas\GastronomiaCrown\GastronomiaCrownSaneamientoController@apiCerrarCuentas')->name('gastronomia_crown_saneamiento_api_cerrar');

// Cierre fiscal Z (p-cierrefact) desde venta ERP (Crown)
Route::get('ventas/gastronomia-crown/cierre-fiscal', 'Ventas\GastronomiaCrown\GastronomiaCrownCierreFiscalController@index')->name('gastronomia_crown_cierre_fiscal');
Route::post('ventas/gastronomia-crown/cierre-fiscal', 'Ventas\GastronomiaCrown\GastronomiaCrownCierreFiscalController@procesar')->name('gastronomia_crown_cierre_fiscal_procesar');

Route::get('ventas/gastronomia/api/config', 'Ventas\GastronomiaProcesoFacturacionController@apiConfig')->name('gastronomia_api_config');
Route::get('ventas/gastronomia/api/turno-estado', 'Ventas\GastronomiaProcesoFacturacionController@apiTurnoEstado')->name('gastronomia_api_turno_estado');
Route::post('ventas/gastronomia/api/cierre-parcial-turno', 'Ventas\GastronomiaProcesoFacturacionController@apiCierreParcialTurno')->name('gastronomia_api_cierre_parcial_turno');
Route::post('ventas/gastronomia/api/cerrar-turno', 'Ventas\GastronomiaProcesoFacturacionController@apiCerrarTurno')->name('gastronomia_api_cerrar_turno');
Route::post('ventas/gastronomia/api/preferencia-modo-seleccion', 'Ventas\GastronomiaProcesoFacturacionController@apiGuardarPreferenciaModoSeleccion')->name('gastronomia_api_preferencia_modo_seleccion');
Route::get('ventas/gastronomia/api/waitry-ordenes-pendientes', 'Ventas\GastronomiaProcesoFacturacionController@apiWaitryOrdenesPendientes')->name('gastronomia_api_waitry_ordenes_pendientes');
Route::post('ventas/gastronomia/api/waitry-importar-orden', 'Ventas\GastronomiaProcesoFacturacionController@apiWaitryImportarOrden')->name('gastronomia_api_waitry_importar_orden');
Route::get('ventas/gastronomia/api/mesas', 'Ventas\GastronomiaProcesoFacturacionController@apiMesas')->name('gastronomia_api_mesas');
Route::get('ventas/gastronomia/api/cuentas-activas', 'Ventas\GastronomiaProcesoFacturacionController@apiCuentasActivas')->name('gastronomia_api_cuentas_activas');
Route::get('ventas/gastronomia/api/cuenta/{id}', 'Ventas\GastronomiaProcesoFacturacionController@apiCuentaVer')->name('gastronomia_api_cuenta_ver');
Route::post('ventas/gastronomia/api/abrir-mesa', 'Ventas\GastronomiaProcesoFacturacionController@apiAbrirMesa')->name('gastronomia_api_abrir_mesa');
Route::post('ventas/gastronomia/api/abrir-cuenta', 'Ventas\GastronomiaProcesoFacturacionController@apiAbrirCuenta')->name('gastronomia_api_abrir_cuenta');
Route::patch('ventas/gastronomia/api/cuenta/{id}', 'Ventas\GastronomiaProcesoFacturacionController@apiActualizarCuenta')->name('gastronomia_api_actualizar_cuenta');
Route::post('ventas/gastronomia/api/cuenta/{id}/linea', 'Ventas\GastronomiaProcesoFacturacionController@apiAgregarLinea')->name('gastronomia_api_agregar_linea');
Route::delete('ventas/gastronomia/api/cuenta/{cuentaId}/linea/{lineaId}', 'Ventas\GastronomiaProcesoFacturacionController@apiEliminarLinea')->name('gastronomia_api_eliminar_linea');
Route::patch('ventas/gastronomia/api/cuenta/{cuentaId}/linea/{lineaId}', 'Ventas\GastronomiaProcesoFacturacionController@apiActualizarCantidadLinea')->name('gastronomia_api_actualizar_cantidad_linea');
Route::get('ventas/gastronomia/api/articulo-catalogo-por-sku', 'Ventas\GastronomiaProcesoFacturacionController@apiArticuloCatalogoPorSku')->name('gastronomia_api_articulo_catalogo_por_sku');
Route::post('ventas/gastronomia/api/cuenta/{id}/cerrar', 'Ventas\GastronomiaProcesoFacturacionController@apiCerrarCuenta')->name('gastronomia_api_cerrar_cuenta');
Route::get('ventas/gastronomia/api/articulos-catalogo', 'Ventas\GastronomiaProcesoFacturacionController@apiArticulosCatalogo')->name('gastronomia_api_articulos_catalogo');
Route::get('ventas/gastronomia/api/opcionales-articulo/{articuloId}', 'Ventas\GastronomiaProcesoFacturacionController@apiOpcionalesArticulo')->name('gastronomia_api_opcionales_articulo');
Route::get('ventas/gastronomia/api/mozos', 'Ventas\GastronomiaProcesoFacturacionController@apiMozos')->name('gastronomia_api_mozos');
Route::get('ventas/gastronomia/api/descuentos-gastronomia', 'Ventas\GastronomiaProcesoFacturacionController@apiDescuentos')->name('gastronomia_api_descuentos');
Route::get('ventas/gastronomia/api/monedas', 'Ventas\GastronomiaProcesoFacturacionController@apiMonedas')->name('gastronomia_api_monedas');
Route::get('ventas/gastronomia/api/usos-cuentacaja', 'Ventas\GastronomiaProcesoFacturacionController@apiUsosCuentacaja')->name('gastronomia_api_usos_cuentacaja');
Route::get('ventas/gastronomia/api/cuentas-caja', 'Ventas\GastronomiaProcesoFacturacionController@apiCuentasCaja')->name('gastronomia_api_cuentas_caja');
Route::get('ventas/gastronomia/api/cuentacaja-por-codigo/{codigo}', 'Ventas\GastronomiaProcesoFacturacionController@apiCuentacajaPorCodigo')->name('gastronomia_api_cuentacaja_por_codigo');
Route::get('ventas/gastronomia/api/cotizacion', 'Ventas\GastronomiaProcesoFacturacionController@apiCotizacion')->name('gastronomia_api_cotizacion');
Route::post('ventas/gastronomia/api/validar-emision', 'Ventas\GastronomiaProcesoFacturacionController@apiValidarEmision')->name('gastronomia_api_validar_emision');
Route::post('ventas/gastronomia/api/validar-ticket-tarjeta', 'Ventas\GastronomiaProcesoFacturacionController@apiValidarTicketTarjeta')->name('gastronomia_api_validar_ticket_tarjeta');
Route::post('ventas/gastronomia/api/validar-ticket-canje-premio', 'Ventas\GastronomiaProcesoFacturacionController@apiValidarTicketCanjePremio')->name('gastronomia_api_validar_ticket_canje_premio');
Route::post('ventas/gastronomia/api/aplicar-ticket-canje-premio', 'Ventas\GastronomiaProcesoFacturacionController@apiAplicarTicketCanjePremio')->name('gastronomia_api_aplicar_ticket_canje_premio');
Route::post('ventas/gastronomia/api/validar-canje-fidelidad', 'Ventas\GastronomiaProcesoFacturacionController@apiValidarCanjeFidelidad')->name('gastronomia_api_validar_canje_fidelidad');
Route::post('ventas/gastronomia/api/aplicar-canje-fidelidad', 'Ventas\GastronomiaProcesoFacturacionController@apiAplicarCanjeFidelidad')->name('gastronomia_api_aplicar_canje_fidelidad');
Route::get('ventas/gastronomia/api/canjes-premio-turno', 'Ventas\GastronomiaProcesoFacturacionController@apiListarCanjesPremioTurno')->name('gastronomia_api_canjes_premio_turno');
Route::get('ventas/gastronomia/api/tickets-tarjeta-turno', 'Ventas\GastronomiaProcesoFacturacionController@apiListarTicketsTarjetaTurno')->name('gastronomia_api_tickets_tarjeta_turno');
Route::get('ventas/gastronomia/api/invitaciones-turno', 'Ventas\GastronomiaProcesoFacturacionController@apiListarInvitacionesTurno')->name('gastronomia_api_invitaciones_turno');
Route::get('ventas/gastronomia/api/diagnostico-emision', 'Ventas\GastronomiaProcesoFacturacionController@apiDiagnosticoEmision')->name('gastronomia_api_diagnostico_emision');
Route::get('ventas/gastronomia/api/proximo-comprobante-arca', 'Ventas\GastronomiaProcesoFacturacionController@apiProximoComprobanteArca')->name('gastronomia_api_proximo_comprobante_arca');
Route::get('ventas/gastronomia/api/diagnostico-ticket', 'Ventas\GastronomiaProcesoFacturacionController@apiDiagnosticoTicket')->name('gastronomia_api_diagnostico_ticket');
Route::post('ventas/gastronomia/api/emitir-factura', 'Ventas\GastronomiaProcesoFacturacionController@apiEmitirFactura')->name('gastronomia_api_emitir_factura');

Route::get('ventas/gastronomia/cierres-turno', 'Ventas\CierreTurnoGastronomiaController@index')->name('gastronomia_cierres_turno')->middleware('modo.consulta');
Route::get('ventas/lista-gastronomia-cierres-turno/{formato}', 'Ventas\CierreTurnoGastronomiaController@exportar')->name('listar_gastronomia_cierres_turno');
Route::get('ventas/gastronomia/cierres-turno/parcial/{id}/comprobante', 'Ventas\CierreTurnoGastronomiaController@comprobanteParcial')->name('gastronomia_cierre_turno_comprobante_parcial');
Route::get('ventas/gastronomia/cierres-turno/cierre/{id}/comprobante', 'Ventas\CierreTurnoGastronomiaController@comprobanteCierre')->name('gastronomia_cierre_turno_comprobante_cierre');
Route::get('ventas/gastronomia/cierres-turno/cierre/{id}/ver', 'Ventas\CierreTurnoGastronomiaController@verCierre')->name('gastronomia_cierre_turno_ver')->middleware('modo.consulta');
Route::get('ventas/gastronomia/cierres-turno/api/comprobantes', 'Ventas\CierreTurnoGastronomiaController@apiComprobantes')->name('gastronomia_cierres_turno_api_comprobantes');
Route::get('ventas/gastronomia/cierres-turno/api/canjes-premio', 'Ventas\CierreTurnoGastronomiaController@apiCanjesPremio')->name('gastronomia_cierres_turno_api_canjes_premio');
Route::get('ventas/gastronomia/cierres-turno/api/canjes-fidelidad', 'Ventas\CierreTurnoGastronomiaController@apiCanjesFidelidad')->name('gastronomia_cierres_turno_api_canjes_fidelidad');
Route::get('ventas/gastronomia/cierres-turno/api/tickets-tarjeta', 'Ventas\CierreTurnoGastronomiaController@apiTicketsTarjeta')->name('gastronomia_cierres_turno_api_tickets_tarjeta');
Route::get('ventas/gastronomia/cierres-turno/api/arqueo-cierre', 'Ventas\CierreTurnoGastronomiaController@apiArqueoCierre')->name('gastronomia_cierres_turno_api_arqueo_cierre');
Route::post('ventas/gastronomia/cierres-turno/api/corregir-arqueo-cierre', 'Ventas\CierreTurnoGastronomiaController@apiCorregirArqueoCierre')->name('gastronomia_cierres_turno_api_corregir_arqueo_cierre');

Route::get('ventas/gastronomia/habilitacion-turno', 'Ventas\HabilitacionTurnoGastronomiaController@index')->name('gastronomia_habilitacion_turno');
Route::get('ventas/gastronomia/habilitacion-turno/api/estado', 'Ventas\HabilitacionTurnoGastronomiaController@apiEstado')->name('gastronomia_habilitacion_turno_api_estado');
Route::post('ventas/gastronomia/habilitacion-turno/api/habilitar', 'Ventas\HabilitacionTurnoGastronomiaController@apiHabilitar')->name('gastronomia_habilitacion_turno_api_habilitar');
Route::post('ventas/gastronomia/habilitacion-turno/api/actualizar-monto-habilitacion', 'Ventas\HabilitacionTurnoGastronomiaController@apiActualizarMontoHabilitacion')->name('gastronomia_habilitacion_turno_api_actualizar_monto_habilitacion');
Route::post('ventas/gastronomia/habilitacion-turno/api/cierre-parcial', 'Ventas\HabilitacionTurnoGastronomiaController@apiCierreParcial')->name('gastronomia_habilitacion_turno_api_cierre_parcial');
Route::post('ventas/gastronomia/habilitacion-turno/api/cerrar', 'Ventas\HabilitacionTurnoGastronomiaController@apiCerrar')->name('gastronomia_habilitacion_turno_api_cerrar');
Route::post('ventas/gastronomia/habilitacion-turno/api/diagnosticar-huecos-arca', 'Ventas\HabilitacionTurnoGastronomiaController@apiDiagnosticarHuecosArca')->name('gastronomia_habilitacion_turno_api_diagnosticar_huecos_arca');
Route::post('ventas/gastronomia/habilitacion-turno/api/ejecutar-saneamiento-huecos-arca', 'Ventas\HabilitacionTurnoGastronomiaController@apiEjecutarSaneamientoHuecosArca')->name('gastronomia_habilitacion_turno_api_ejecutar_saneamiento_huecos_arca');
Route::post('ventas/gastronomia/habilitacion-turno/api/anular-cierre', 'Ventas\HabilitacionTurnoGastronomiaController@apiAnularCierre')->name('gastronomia_habilitacion_turno_api_anular_cierre');
Route::get('ventas/gastronomia/habilitacion-turno/api/conciliacion-turno', 'Ventas\HabilitacionTurnoGastronomiaController@apiConciliacionTurno')->name('gastronomia_habilitacion_turno_api_conciliacion_turno');
Route::get('ventas/gastronomia/habilitacion-turno/api/explicar-diferencias-conciliacion', 'Ventas\HabilitacionTurnoGastronomiaController@apiExplicarDiferenciasConciliacion')->name('gastronomia_habilitacion_turno_api_explicar_diferencias');
Route::get('ventas/gastronomia/habilitacion-turno/api/conciliacion-medio', 'Ventas\HabilitacionTurnoGastronomiaController@apiConciliacionMedio')->name('gastronomia_habilitacion_turno_api_conciliacion_medio');
Route::get('ventas/gastronomia/habilitacion-turno/api/conciliacion-notas-credito', 'Ventas\HabilitacionTurnoGastronomiaController@apiConciliacionNotasCredito')->name('gastronomia_habilitacion_turno_api_conciliacion_notas_credito');
Route::get('ventas/gastronomia/habilitacion-turno/api/conciliacion-invitaciones', 'Ventas\HabilitacionTurnoGastronomiaController@apiConciliacionInvitaciones')->name('gastronomia_habilitacion_turno_api_conciliacion_invitaciones');
Route::get('ventas/gastronomia/habilitacion-turno/informe-mozo-pdf', 'Ventas\HabilitacionTurnoGastronomiaController@informeMozoPdf')->name('gastronomia_habilitacion_turno_informe_mozo_pdf');

Route::get('ventas/gastronomia/jornada', 'Ventas\JornadaGastronomiaController@index')->name('gastronomia_jornada');
Route::get('ventas/gastronomia/jornada/api/estado/{empresaId}', 'Ventas\JornadaGastronomiaController@apiEstado')->name('gastronomia_jornada_api_estado');
Route::get('ventas/gastronomia/jornada/api/preview-cierre-totem/{empresaId}', 'Ventas\JornadaGastronomiaController@apiPreviewCierreTotem')->name('gastronomia_jornada_api_preview_cierre_totem');
Route::post('ventas/gastronomia/jornada/api/abrir', 'Ventas\JornadaGastronomiaController@apiAbrir')->name('gastronomia_jornada_api_abrir');
Route::post('ventas/gastronomia/jornada/api/cerrar', 'Ventas\JornadaGastronomiaController@apiCerrar')->name('gastronomia_jornada_api_cerrar');
Route::post('ventas/gastronomia/jornada/api/eliminar', 'Ventas\JornadaGastronomiaController@apiEliminar')->name('gastronomia_jornada_api_eliminar');
Route::post('ventas/gastronomia/jornada/api/anular-cierre', 'Ventas\JornadaGastronomiaController@apiAnularCierre')->name('gastronomia_jornada_api_anular_cierre');
Route::get('ventas/gastronomia/jornada/{jornadaId}/comprobante-cierre-totem', 'Ventas\JornadaGastronomiaController@comprobanteCierreTotem')->name('gastronomia_jornada_comprobante_cierre_totem');
Route::get('ventas/gastronomia/jornada/api/informe-z/{jornadaId}', 'Ventas\JornadaGastronomiaController@apiInformeZDatos')->name('gastronomia_jornada_api_informe_z_datos');
Route::post('ventas/gastronomia/jornada/api/informe-z', 'Ventas\JornadaGastronomiaController@apiInformeZGuardar')->name('gastronomia_jornada_api_informe_z_guardar');
Route::post('ventas/gastronomia/jornada/api/informe-z-borrador', 'Ventas\JornadaGastronomiaController@apiInformeZBorradorGuardar')->name('gastronomia_jornada_api_informe_z_borrador_guardar');

Route::get('ventas/gastronomia/saneamiento-turno', 'Ventas\GastronomiaSaneamientoTurnoController@index')->name('gastronomia_saneamiento_turno');
Route::get('ventas/gastronomia/saneamiento-turno/api/diagnostico', 'Ventas\GastronomiaSaneamientoTurnoController@apiDiagnostico')->name('gastronomia_saneamiento_turno_api_diagnostico');
Route::post('ventas/gastronomia/saneamiento-turno/api/extender-cierre', 'Ventas\GastronomiaSaneamientoTurnoController@apiExtenderCierre')->name('gastronomia_saneamiento_turno_api_extender_cierre');
Route::post('ventas/gastronomia/saneamiento-turno/api/crear-retroactivo', 'Ventas\GastronomiaSaneamientoTurnoController@apiCrearRetroactivo')->name('gastronomia_saneamiento_turno_api_crear_retroactivo');
Route::post('ventas/gastronomia/saneamiento-turno/api/cerrar-turno-remoto', 'Ventas\GastronomiaSaneamientoTurnoController@apiCerrarTurnoRemoto')->name('gastronomia_saneamiento_turno_api_cerrar_turno_remoto');
Route::post('ventas/gastronomia/saneamiento-turno/api/recalcular-totales', 'Ventas\GastronomiaSaneamientoTurnoController@apiRecalcularTotales')->name('gastronomia_saneamiento_turno_api_recalcular_totales');
Route::post('ventas/gastronomia/saneamiento-turno/api/cerrar-cuentas-pendientes', 'Ventas\GastronomiaSaneamientoTurnoController@apiCerrarCuentasPendientes')->name('gastronomia_saneamiento_turno_api_cerrar_cuentas');
Route::get('ventas/gastronomia/saneamiento-turno/informe-pdf', 'Ventas\GastronomiaSaneamientoTurnoController@informePdf')->name('gastronomia_saneamiento_turno_informe_pdf');

Route::get('ventas/gastronomia/cierre-turno-central', 'Ventas\CierreTurnoCentralGastronomiaController@index')->name('gastronomia_cierre_turno_central')->middleware('modo.consulta');
Route::get('ventas/gastronomia/cierre-turno-central/api/turnos', 'Ventas\CierreTurnoCentralGastronomiaController@apiListarTurnos')->name('gastronomia_cierre_turno_central_api_turnos');
Route::get('ventas/gastronomia/cierre-turno-central/api/estado-turno', 'Ventas\CierreTurnoCentralGastronomiaController@apiEstadoTurno')->name('gastronomia_cierre_turno_central_api_estado_turno');
Route::get('ventas/gastronomia/cierre-turno-central/api/conciliacion-turno', 'Ventas\CierreTurnoCentralGastronomiaController@apiConciliacionTurno')->name('gastronomia_cierre_turno_central_api_conciliacion_turno');
Route::get('ventas/gastronomia/cierre-turno-central/api/conciliacion-medio', 'Ventas\CierreTurnoCentralGastronomiaController@apiConciliacionMedio')->name('gastronomia_cierre_turno_central_api_conciliacion_medio');
Route::get('ventas/gastronomia/cierre-turno-central/api/conciliacion-notas-credito', 'Ventas\CierreTurnoCentralGastronomiaController@apiConciliacionNotasCredito')->name('gastronomia_cierre_turno_central_api_conciliacion_notas_credito');
Route::get('ventas/gastronomia/cierre-turno-central/api/conciliacion-invitaciones', 'Ventas\CierreTurnoCentralGastronomiaController@apiConciliacionInvitaciones')->name('gastronomia_cierre_turno_central_api_conciliacion_invitaciones');
Route::post('ventas/gastronomia/cierre-turno-central/api/cerrar', 'Ventas\CierreTurnoCentralGastronomiaController@apiCerrar')->name('gastronomia_cierre_turno_central_api_cerrar');

Route::get('ventas/gastronomia/facturas-dia', 'Ventas\GastronomiaFacturasDiaController@index')->name('gastronomia_facturas_dia')->middleware('modo.consulta');
Route::get('ventas/lista-gastronomia-facturas-dia/{formato}', 'Ventas\GastronomiaFacturasDiaController@exportar')->name('listar_gastronomia_facturas_dia');
Route::get('ventas/gastronomia/facturas-dia/{ventaId}/ver', 'Ventas\GastronomiaFacturasDiaController@ver')->name('gastronomia_facturas_dia_ver')->middleware('modo.consulta');
Route::get('ventas/gastronomia/facturas-dia/{ventaId}/tickets-tarjeta', 'Ventas\GastronomiaFacturasDiaController@apiTicketsTarjeta')->name('gastronomia_facturas_dia_tickets_tarjeta');
Route::get('ventas/gastronomia/facturas-dia/{ventaId}/canjes-premio', 'Ventas\GastronomiaFacturasDiaController@apiTicketsCanjePremio')->name('gastronomia_facturas_dia_canjes_premio');
Route::get('ventas/gastronomia/facturas-dia/{ventaId}/canjes-fidelidad', 'Ventas\GastronomiaFacturasDiaController@apiCanjesFidelidad')->name('gastronomia_facturas_dia_canjes_fidelidad');
Route::post('ventas/gastronomia/facturas-dia/{ventaId}/reimprimir-ticket', 'Ventas\GastronomiaFacturasDiaController@reimprimirTicket')->name('gastronomia_facturas_dia_reimprimir_ticket');
Route::post('ventas/gastronomia/facturas-dia/{ventaId}/generar-nota-credito', 'Ventas\GastronomiaFacturasDiaController@generarNotaCredito')->name('gastronomia_facturas_dia_generar_nota_credito');
Route::get('ventas/gastronomia/facturas-dia/{ventaId}/medios-pago', 'Ventas\GastronomiaFacturasDiaController@apiMediosPagoCambio')->name('gastronomia_facturas_dia_medios_pago');
Route::get('ventas/gastronomia/facturas-dia/{ventaId}/cuentacaja-por-codigo/{codigo}', 'Ventas\GastronomiaFacturasDiaController@apiCuentacajaPorCodigo')->name('gastronomia_facturas_dia_cuentacaja_por_codigo');
Route::put('ventas/gastronomia/facturas-dia/{ventaId}/medios-pago', 'Ventas\GastronomiaFacturasDiaController@actualizarMediosPago')->name('gastronomia_facturas_dia_actualizar_medios_pago');

Route::get('ventas/gastronomia/informe-gerente', 'Ventas\GastronomiaInformeGerenteController@index')->name('gastronomia_informe_gerente')->middleware('modo.consulta');
Route::get('ventas/listar-gastronomia-informe-gerente/{formato}', 'Ventas\GastronomiaInformeGerenteController@exportar')->name('listar_gastronomia_informe_gerente');
Route::get('ventas/gastronomia/articulos-vendidos', 'Ventas\GastronomiaArticulosVendidosController@index')->name('gastronomia_articulos_vendidos')->middleware('modo.consulta');
Route::get('ventas/gastronomia/insumos-tipoarticulo-reporte', 'Ventas\GastronomiaInsumosTipoarticuloReporteController@index')->name('gastronomia_insumos_tipoarticulo_reporte')->middleware('modo.consulta');
Route::get('ventas/listar-gastronomia-insumos-tipoarticulo/{formato}', 'Ventas\GastronomiaInsumosTipoarticuloReporteController@exportar')->name('listar_gastronomia_insumos_tipoarticulo');
Route::get('ventas/listar-gastronomia-control-contable-cigarrillos/{formato}', 'Ventas\GastronomiaInsumosTipoarticuloReporteController@exportarControlContable')->name('listar_gastronomia_control_contable_cigarrillos');
Route::get('ventas/gastronomia/reporte-contaduria', 'Ventas\ContaduriaGastronomiaReporteController@index')->name('gastronomia_reporte_contaduria')->middleware('modo.consulta');
Route::get('ventas/gastronomia/reporte-contaduria/descuentos', 'Ventas\ContaduriaGastronomiaReporteController@descargarDescuentos')->name('gastronomia_reporte_contaduria_descuentos');
Route::get('ventas/gastronomia/reporte-contaduria/inventario', 'Ventas\ContaduriaGastronomiaReporteController@descargarInventario')->name('gastronomia_reporte_contaduria_inventario');
Route::get('ventas/gastronomia/reporte-contaduria/ventas-articulos', 'Ventas\ContaduriaGastronomiaReporteController@descargarVentasArticulos')->name('gastronomia_reporte_contaduria_ventas');
Route::get('ventas/gastronomia/descuento-reporte', 'Ventas\GastronomiaDescuentoReporteController@index')->name('gastronomia_descuento_reporte')->middleware('modo.consulta');
Route::post('ventas/gastronomia/descuento-reporte/consulta-facturas', 'Ventas\GastronomiaDescuentoReporteController@consultaFacturasBloque')->name('gastronomia_descuento_reporte_consulta_facturas');
Route::post('ventas/gastronomia/descuento-reporte/consulta-mozo', 'Ventas\GastronomiaDescuentoReporteController@consultaMozo')->name('gastronomia_descuento_reporte_consulta_mozo');
Route::get('ventas/gastronomia/descuento-reporte/leer-mozo/{codigo}', 'Ventas\GastronomiaDescuentoReporteController@leerMozoPorCodigo')->name('gastronomia_descuento_reporte_leer_mozo');
Route::post('ventas/gastronomia/descuento-reporte/consulta-clientevip', 'Ventas\GastronomiaDescuentoReporteController@consultaClienteVip')->name('gastronomia_descuento_reporte_consulta_clientevip');
Route::get('ventas/gastronomia/descuento-reporte/leer-clientevip/{codigo}', 'Ventas\GastronomiaDescuentoReporteController@leerClienteVipPorCodigo')->name('gastronomia_descuento_reporte_leer_clientevip');
Route::get('ventas/listar-gastronomia-descuento-reporte/{formato}', 'Ventas\GastronomiaDescuentoReporteController@exportar')->name('listar_gastronomia_descuento_reporte');
Route::get('ventas/gastronomia/ventas-articulos-reporte', 'Ventas\GastronomiaVentasArticulosReporteController@index')->name('gastronomia_ventas_articulos_reporte')->middleware('modo.consulta');
Route::get('ventas/gastronomia/ventas-articulos-reporte/conciliacion', 'Ventas\GastronomiaVentasArticulosReporteController@conciliacion')->name('gastronomia_ventas_articulos_conciliacion')->middleware('modo.consulta');
Route::get('ventas/listar-gastronomia-ventas-articulos-reporte/{formato}', 'Ventas\GastronomiaVentasArticulosReporteController@exportar')->name('listar_gastronomia_ventas_articulos_reporte');
Route::get('ventas/gastronomia/venta-hora-reporte', 'Ventas\GastronomiaVentaHoraReporteController@index')->name('gastronomia_venta_hora_reporte')->middleware('modo.consulta');
Route::get('ventas/listar-gastronomia-venta-hora-reporte/{formato}', 'Ventas\GastronomiaVentaHoraReporteController@exportar')->name('listar_gastronomia_venta_hora_reporte');
Route::get('ventas/gastronomia/reportes', 'Ventas\GastronomiaAnaliticoReporteController@index')->name('gastronomia_analitico_reporte')->middleware('modo.consulta');
Route::get('ventas/listar-gastronomia-analitico-reporte/{formato}', 'Ventas\GastronomiaAnaliticoReporteController@exportar')->name('listar_gastronomia_analitico_reporte');
Route::get('ventas/lista-gastronomia-articulos-vendidos/{formato}', 'Ventas\GastronomiaArticulosVendidosController@exportar')->name('listar_gastronomia_articulos_vendidos');
Route::get('ventas/gastronomia/articulos-vendidos/api/{articuloId}/facturas', 'Ventas\GastronomiaArticulosVendidosController@apiFacturas')->name('gastronomia_articulos_vendidos_api_facturas');
Route::get('ventas/gastronomia/articulos-vendidos/api/{articuloId}/movimientos', 'Ventas\GastronomiaArticulosVendidosController@apiMovimientos')->name('gastronomia_articulos_vendidos_api_movimientos');

Route::get('ventas/certificados-arca', 'Ventas\CertificadoArcaController@index')->name('certificados_arca');
Route::post('ventas/certificados-arca/generar-csr', 'Ventas\CertificadoArcaController@generarCsr')->name('generar_csr_certificado_arca');
Route::get('ventas/certificados-arca/csr', 'Ventas\CertificadoArcaController@descargarCsr')->name('descargar_csr_certificado_arca');
Route::get('ventas/certificados-arca/exportar-par', 'Ventas\CertificadoArcaController@exportarPar')->name('exportar_par_certificado_arca');
Route::post('ventas/certificados-arca/instalar', 'Ventas\CertificadoArcaController@instalar')->name('instalar_certificado_arca');
Route::post('ventas/certificados-arca/webservices', 'Ventas\CertificadoArcaController@guardarWebservices')->name('guardar_webservices_certificado_arca');
Route::post('ventas/certificados-arca/confirmar-reemplazo', 'Ventas\CertificadoArcaController@confirmarReemplazo')->name('confirmar_reemplazo_certificado_arca');
Route::post('ventas/certificados-arca/cancelar-reemplazo', 'Ventas\CertificadoArcaController@cancelarReemplazo')->name('cancelar_reemplazo_certificado_arca');
Route::post('ventas/certificados-arca/probar', 'Ventas\CertificadoArcaController@probar')->name('probar_certificado_arca');

Route::get('ventas/factura-pdf-parametro', 'Ventas\FacturaPdfParametroController@index')->name('factura_pdf_parametro');
Route::put('ventas/factura-pdf-parametro', 'Ventas\FacturaPdfParametroController@actualizar')->name('actualizar_factura_pdf_parametro');

Route::get('ventas/factura-mail-configuracion', 'Ventas\FacturaMailConfiguracionController@index')->name('factura_mail_configuracion');
Route::put('ventas/factura-mail-configuracion', 'Ventas\FacturaMailConfiguracionController@actualizar')->name('actualizar_factura_mail_configuracion');
Route::post('ventas/factura/{id}/enviar-mail', 'Ventas\FacturaMailConfiguracionController@enviar')->name('enviar_factura_mail');

Route::get('ventas/arca-caea', 'Ventas\ArcaCaeaController@index')->name('arca_caea');
Route::get('ventas/arca-caea/{id}/estado-informe', 'Ventas\ArcaCaeaController@estadoInforme')->name('arca_caea_estado_informe');
Route::get('ventas/arca-caea/{id}/acta', 'Ventas\ArcaCaeaController@acta')->name('arca_caea_acta');
Route::get('ventas/arca-caea/{id}/proximos-manual', 'Ventas\ArcaCaeaController@proximosManual')->name('arca_caea_proximos_manual');
Route::post('ventas/arca-caea/{id}/previsualizar-manual', 'Ventas\ArcaCaeaController@previsualizarManual')->name('arca_caea_previsualizar_manual');
Route::post('ventas/arca-caea/{id}/informar-uno-manual', 'Ventas\ArcaCaeaController@informarUnoManual')->name('arca_caea_informar_uno_manual');
Route::get('ventas/arca-caea/{id}', 'Ventas\ArcaCaeaController@show')->name('arca_caea_ver');
Route::post('ventas/arca-caea/solicitar', 'Ventas\ArcaCaeaController@solicitar')->name('arca_caea_solicitar');
Route::post('ventas/arca-caea/{id}/reintentar', 'Ventas\ArcaCaeaController@reintentar')->name('arca_caea_reintentar');
Route::post('ventas/arca-caea/{id}/informar', 'Ventas\ArcaCaeaController@informar')->name('arca_caea_informar');
Route::post('ventas/arca-caea/{id}/actualizar-resumen', 'Ventas\ArcaCaeaController@actualizarResumen')->name('arca_caea_actualizar_resumen');
Route::post('ventas/arca-caea/{id}/grabar-anita', 'Ventas\ArcaCaeaController@grabarAnita')->name('arca_caea_grabar_anita');

Route::get('ventas/numerador-fiscal', 'Ventas\VentaSerieNumeradorController@index')->name('venta_serie_numerador');
Route::get('ventas/lista-numerador-fiscal/{formato?}/{busqueda?}', 'Ventas\VentaSerieNumeradorController@listar')->name('lista_venta_serie_numerador');
Route::post('ventas/numerador-fiscal/sembrar', 'Ventas\VentaSerieNumeradorController@sembrar')->name('sembrar_venta_serie_numerador');

Route::get('ventas/puntoventa', 'Ventas\PuntoventaController@index')->name('puntoventa');
Route::get('ventas/listar-puntoventa/{formato?}/{busqueda?}', 'Ventas\PuntoventaController@listar')->name('lista_puntoventa');
Route::get('ventas/puntoventa/arca-puntos-venta', 'Ventas\PuntoventaController@puntosVentaArca')->name('puntoventa_arca_puntos_venta');
Route::get('ventas/puntoventa/arca-domicilio-fiscal', 'Ventas\PuntoventaController@domicilioFiscalArca')->name('puntoventa_arca_domicilio_fiscal');
Route::post('ventas/puntoventa/sincronizar-anita', 'Ventas\PuntoventaController@sincronizarDesdeAnita')->name('sincronizar_puntoventa_anita');
Route::post('ventas/puntoventa/consultapuntoventa', 'Ventas\PuntoventaController@consultaPuntoventa')->name('consulta_puntoventa');
Route::get('ventas/puntoventa/resolverpuntoventa', 'Ventas\PuntoventaController@resolverPuntoventa')->name('resolver_puntoventa');
Route::get('ventas/leerpuntoventaporcodigo/{codigo}', 'Ventas\PuntoventaController@leerUnPuntoventaPorCodigo')->name('leer_puntoventa_por_codigo');
Route::get('ventas/puntoventa/crear', 'Ventas\PuntoventaController@crear')->name('crear_puntoventa');
Route::post('ventas/puntoventa', 'Ventas\PuntoventaController@guardar')->name('guardar_puntoventa');
Route::get('ventas/puntoventa/{id}/editar', 'Ventas\PuntoventaController@editar')->name('editar_puntoventa')->middleware('modo.consulta');
Route::put('ventas/puntoventa/{id}', 'Ventas\PuntoventaController@actualizar')->name('actualizar_puntoventa');
Route::delete('ventas/puntoventa/{id}', 'Ventas\PuntoventaController@eliminar')->name('eliminar_puntoventa');

// Llamada desde jquery
Route::get('ventas/chequeapuntoventa/{id}', 'Ventas\PuntoventaController@chequeapuntoventa')->name('chequea_puntoventa');
Route::get('ventas/leeunpuntoventa/{id}', 'Ventas\PuntoventaController@leeUnPuntoventa')->name('lee_un_puntoventa');

/*
 * Clientes
 */

Route::get('ventas/cliente', 'Ventas\ClienteController@index')->name('cliente');
Route::get('ventas/cliente/crear/{tipoalta?}', 'Ventas\ClienteController@crear')->name('crear_cliente');
Route::post('ventas/cliente', 'Ventas\ClienteController@guardar')->name('guardar_cliente');
Route::post('ventas/clienteprovisorio', 'Ventas\ClienteController@guardarClienteProvisorio')->name('guardar_cliente_provisorio');
Route::get('ventas/cliente/{id}/editar', 'Ventas\ClienteController@editar')->name('editar_cliente')->middleware('modo.consulta');
Route::post('ventas/cliente/verificar-documento', 'Ventas\ClienteController@verificarDocumentoAlta')->name('verificar_cliente_documento_alta');
Route::post('ventas/cliente/{id}/validar-arca-padron', 'Ventas\ClienteController@validarArcaPadron')->name('validar_cliente_arca_padron');
Route::post('ventas/cliente/{id}/validar-arca-apoc', 'Ventas\ClienteController@validarArcaApoc')->name('validar_cliente_arca_apoc');
Route::post('ventas/cliente/{id}/validar-padron-operacion', 'Ventas\ClienteController@validarPadronOperacion')->name('validar_cliente_padron_operacion');
Route::post('ventas/cliente/{id}/validar-apoc-operacion', 'Ventas\ClienteController@validarApocOperacion')->name('validar_cliente_apoc_operacion');
Route::get('ventas/cliente/{cliente_id}/suitecrm-cuenta', 'Ventas\ClienteSuitecrmCuentaController@show')->name('cliente_suitecrm_cuenta');
Route::post('ventas/cliente/{cliente_id}/suitecrm-cuenta/sincronizar', 'Ventas\ClienteSuitecrmCuentaController@sincronizar')->name('sincronizar_cliente_suitecrm_cuenta');
Route::get('ventas/cliente/{cliente_id}/suitecrm-notas', 'Ventas\ClienteSuitecrmNotaController@index')->name('cliente_suitecrm_notas');
Route::post('ventas/cliente/{cliente_id}/suitecrm-notas', 'Ventas\ClienteSuitecrmNotaController@store')->name('guardar_cliente_suitecrm_nota');
Route::put('ventas/cliente/{cliente_id}/suitecrm-notas/{nota_id}', 'Ventas\ClienteSuitecrmNotaController@update')->name('actualizar_cliente_suitecrm_nota');
Route::delete('ventas/cliente/{cliente_id}/suitecrm-notas/{nota_id}', 'Ventas\ClienteSuitecrmNotaController@destroy')->name('eliminar_cliente_suitecrm_nota');
Route::get('ventas/auditoria-notas-suitecrm', 'Ventas\SuitecrmNotaAuditoriaController@index')->name('auditoria_notas_suitecrm')->middleware('modo.consulta');
Route::get('ventas/listar-auditoria-notas-suitecrm/{formato?}', 'Ventas\SuitecrmNotaAuditoriaController@exportar')->name('listar_auditoria_notas_suitecrm');
Route::put('ventas/cliente/{id}', 'Ventas\ClienteController@actualizar')->name('actualizar_cliente')->middleware('modo.consulta');
Route::post('ventas/cliente/{id}/recodificar', 'Ventas\ClienteController@recodificar')->name('recodificar_cliente');
Route::delete('ventas/cliente/{id}', 'Ventas\ClienteController@eliminar')->name('eliminar_cliente');
Route::get('ventas/leercliente_entrega/{cliente_id}', 'Ventas\ClienteController@leerCliente_Entrega')->name('leer_cliente_entrega');
Route::get('ventas/leercliente/{cliente_id}', 'Ventas\ClienteController@leerCliente')->name('leer_cliente');

Route::post('ventas/cliente/workbench/vista', 'Ventas\ClienteController@guardarVistaListado')->name('guardar_vista_listado_cliente');
Route::delete('ventas/cliente/workbench/vista/{id}', 'Ventas\ClienteController@eliminarVistaListado')->name('eliminar_vista_listado_cliente');
Route::post('ventas/cliente/workbench/columnas', 'Ventas\ClienteController@guardarColumnasListado')->name('guardar_columnas_listado_cliente');
Route::post('ventas/cliente/workbench/etiquetas', 'Ventas\ClienteController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_cliente');
Route::post('ventas/cliente/workbench/preview', 'Ventas\ClienteController@previewWorkbench')->name('preview_workbench_cliente');

Route::get('ventas/listacliente/{formato?}/{busqueda?}', 'Ventas\ClienteController@listar')->name('lista_cliente');
Route::post('ventas/consultacliente', 'Ventas\ClienteController@consultaCliente')->name('consultar_cliente');
Route::get('ventas/leeruncliente/{cliente_id}', 'Ventas\ClienteController@leeUnCliente')->name('leer_un_cliente');
Route::get('ventas/leerunclienteporcodigo/{codigo}', 'Ventas\ClienteController@leeUnClientePorCodigo')->name('leer_un_cliente_por_codigo');

Route::get('ventas/cliente/crearremoto/{id}', 'Ventas\ClienteController@crearRemoto')->name('crear_cliente_remoto');
Route::get('ventas/cliente/emitenc/{cliente_id}', 'Ventas\ClienteController@emiteNc')->name('emite_nc');
Route::get('ventas/cliente/{id}/etiqueta', 'Ventas\ClienteController@imprimirEtiqueta')->name('imprimir_etiqueta_cliente');

Route::get('ventas/cliente/listacuentacorriente/{id}', 'Ventas\ClienteController@listarCuentaCorriente')->name('listar_cuentacorriente_cliente');
Route::get('ventas/cliente/consultadeuda/{cliente_id}/{empresa_id}/{venta_id?}', 'Ventas\ClienteController@consultarDeuda')->name('consultar_deuda_cliente');
Route::get('ventas/cliente/editacuentacorriente/{id}', 'Ventas\ClienteController@editarCuentaCorriente')->name('editar_cuentacorriente_cliente');
Route::get('ventas/cliente/leercuentacorrienteaplicacion/{id}', 'Ventas\ClienteController@leerCuentaCorrienteAplicacion')->name('leer_cuentacorriente_aplicacion');

Route::get('ventas/aplicacion-cuentacorriente', 'Ventas\AplicacionCcClienteComprobanteController@index')->name('aplicacion_cc_cliente');
Route::get('ventas/aplicacion-cuentacorriente/listado/{formato?}', 'Ventas\AplicacionCcClienteComprobanteController@listar')->name('lista_aplicacion_cc_cliente');
Route::post('ventas/aplicacion-cuentacorriente/workbench/vista', 'Ventas\AplicacionCcClienteComprobanteController@guardarVistaListado')->name('guardar_vista_listado_aplicacion_cc_cliente');
Route::delete('ventas/aplicacion-cuentacorriente/workbench/vista/{id}', 'Ventas\AplicacionCcClienteComprobanteController@eliminarVistaListado')->name('eliminar_vista_listado_aplicacion_cc_cliente');
Route::post('ventas/aplicacion-cuentacorriente/workbench/columnas', 'Ventas\AplicacionCcClienteComprobanteController@guardarColumnasListado')->name('guardar_columnas_listado_aplicacion_cc_cliente');
Route::post('ventas/aplicacion-cuentacorriente/workbench/etiquetas', 'Ventas\AplicacionCcClienteComprobanteController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_aplicacion_cc_cliente');
Route::post('ventas/aplicacion-cuentacorriente/workbench/preview', 'Ventas\AplicacionCcClienteComprobanteController@previewWorkbench')->name('preview_workbench_aplicacion_cc_cliente');
Route::get('ventas/aplicacion-cuentacorriente/comprobante/{id}/imprimir', 'Ventas\AplicacionCcClienteComprobanteController@imprimir')->name('imprimir_aplicacion_cc_cliente')->where('id', '[0-9]+');
Route::post('ventas/aplicacion-cuentacorriente/comprobante/{id}/anular', 'Ventas\AplicacionCcClienteComprobanteController@anular')->name('anular_aplicacion_cc_cliente')->where('id', '[0-9]+');
Route::get('ventas/aplicacion-cuentacorriente/nueva', 'Ventas\ClienteCuentacorrienteAplicacionController@index')->name('aplicacion_cuentacorriente_cliente')->middleware('modo.consulta');
Route::get('ventas/aplicacion-cuentacorriente/api/pendientes', 'Ventas\ClienteCuentacorrienteAplicacionController@apiPendientes')->name('api_pendientes_aplicacion_cuentacorriente_cliente');
Route::get('ventas/aplicacion-cuentacorriente/api/sugerir', 'Ventas\ClienteCuentacorrienteAplicacionController@apiSugerir')->name('api_sugerir_aplicacion_cuentacorriente_cliente');
Route::get('ventas/aplicacion-cuentacorriente/api/cotizacion-moneda-fecha', 'Ventas\ClienteCuentacorrienteAplicacionController@apiCotizacionMonedaFecha')->name('api_cotizacion_aplicacion_cuentacorriente_cliente');
Route::post('ventas/aplicacion-cuentacorriente/aplicar', 'Ventas\ClienteCuentacorrienteAplicacionController@aplicar')->name('aplicar_cuentacorriente_cliente');
Route::post('ventas/aplicacion-cuentacorriente/{id}/desaplicar', 'Ventas\ClienteCuentacorrienteAplicacionController@desaplicar')->name('desaplicar_cuentacorriente_cliente');
/*
 * Pedidos — CRUD:
 * Calzados Ferli usa PedidoFerliController (combinaciones / módulos / talles).
 * INTERFORMING usa PedidoInterformingController (vistas pedido.interforming).
 * Bierzo/AGG mantienen PedidoController. Reportes kilos siguen en PedidoController.
 */
if ((string) config('app.empresa') === 'Calzados Ferli') {
    Route::get('ventas/pedido', 'Ventas\PedidoFerliController@indexp')->name('pedido');
    Route::get('ventas/pedido/crear', 'Ventas\PedidoFerliController@crear')->name('crear_pedido');
    Route::post('ventas/pedido', 'Ventas\PedidoFerliController@guardar')->name('guardar_pedido');
    Route::get('ventas/pedido/{id}/editar', 'Ventas\PedidoFerliController@editar')->name('editar_pedido')->middleware('modo.consulta');
    Route::put('ventas/pedido/{id}', 'Ventas\PedidoFerliController@actualizar')->name('actualizar_pedido')->middleware('modo.consulta');
    Route::delete('ventas/pedido/{id}', 'Ventas\PedidoFerliController@eliminar')->name('eliminar_pedido');
    Route::post('ventas/pedido/limpiafiltro', 'Ventas\PedidoFerliController@limpiafiltro')->name('pedido.limpiafiltro');
    Route::get('ventas/listarpedidopdf/{id}/{cliente_id?}', 'Ventas\PedidoFerliController@listarPedidoPdf')->name('listar_pedido_pdf');
    Route::get('ventas/listapedido/{formato?}/{busqueda?}', 'Ventas\PedidoFerliController@listar')->name('lista_pedido');
    Route::get('ventas/listarpedido/{id}/{cliente_id?}', 'Ventas\PedidoFerliController@listarPedido')->name('listar_pedido');
    Route::get('ventas/listarprefactura/{id}/{itemid}/{descuentolinea?}', 'Ventas\PedidoFerliController@listarPreFactura')->name('listar_prefactura');
    Route::get('ventas/anularitempedido/{id}/{codigoot}/{motivocierrepedido_id}/{cliente_id?}', 'Ventas\PedidoFerliController@anularItemPedido')->name('anular_item_pedido');
    Route::get('ventas/pedido/cerrar', 'Ventas\PedidoFerliController@cerrarPedido')->name('cerrar_pedido');
    Route::post('ventas/pedido/ejecutacierre', 'Ventas\PedidoFerliController@ejecutaCierre')->name('ejecuta_cierre_pedido');
    // Importación temporal L8 → L12 (hasta que producción use L12)
    Route::post('ventas/pedido/{id}/importar-tareas-l8', 'Ventas\PedidoImportarL8Controller@importarTareasPedido')->name('pedido_importar_tareas_l8');
    Route::post('ventas/pedido/importar-l8', 'Ventas\PedidoImportarL8Controller@importarPedidosIndex')->name('pedido_importar_l8_index');
    Route::post('produccion/repliquidaciontarea/importar-tareas-l8', 'Ventas\PedidoImportarL8Controller@importarTareasLiquidacion')->name('repliquidaciontarea_importar_tareas_l8');
    // Bridge de solo lectura (token). Activar en L8 con FERLI_L8_EXPORT_ENABLED=true.
    Route::get('api/l8-sync/tareas-ot', 'Ventas\L8SyncExportController@tareasOt')->name('api_l8_sync_tareas_ot');
    Route::get('api/l8-sync/tareas-faltantes-rango', 'Ventas\L8SyncExportController@tareasFaltantesRango')->name('api_l8_sync_tareas_faltantes_rango');
    Route::get('api/l8-sync/pedidos-faltantes', 'Ventas\L8SyncExportController@pedidosFaltantes')->name('api_l8_sync_pedidos_faltantes');
} elseif (strtoupper((string) config('app.empresa')) === 'INTERFORMING') {
    Route::get('ventas/pedido', 'Ventas\PedidoInterformingController@index')->name('pedido');
    Route::get('ventas/pedidos-venta', 'Ventas\PedidoInterformingController@pedidosVenta')->name('pedidos_venta');
    Route::get('ventas/pedidos-exportacion', 'Ventas\PedidoInterformingController@pedidosExportacion')->name('pedidos_exportacion');
    Route::get('ventas/pedido/crear', 'Ventas\PedidoInterformingController@crear')->name('crear_pedido');
    Route::post('ventas/pedido/workbench/preview', 'Ventas\PedidoInterformingController@previewWorkbench')->name('preview_workbench_pedido');
    Route::post('ventas/pedido/workbench/vista', 'Ventas\PedidoInterformingController@guardarVistaListado')->name('guardar_vista_listado_pedido');
    Route::delete('ventas/pedido/workbench/vista/{id}', 'Ventas\PedidoInterformingController@eliminarVistaListado')->name('eliminar_vista_listado_pedido');
    Route::post('ventas/pedido/workbench/columnas', 'Ventas\PedidoInterformingController@guardarColumnasListado')->name('guardar_columnas_listado_pedido');
    Route::post('ventas/pedido/workbench/etiquetas', 'Ventas\PedidoInterformingController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_pedido');
    Route::post('ventas/pedido', 'Ventas\PedidoInterformingController@guardar')->name('guardar_pedido');
    Route::get('ventas/pedido/precio-fason/{articulo_id}', 'Ventas\PedidoInterformingController@precioFason')->name('precio_fason_pedido');
    Route::get('ventas/pedido/{id}/contexto-facturacion', 'Ventas\PedidoInterformingController@contextoFacturacion')->name('contexto_facturacion_pedido');
    Route::get('ventas/pedido/{id}/editar', 'Ventas\PedidoInterformingController@editar')->name('editar_pedido')->middleware('modo.consulta');
    Route::put('ventas/pedido/{id}', 'Ventas\PedidoInterformingController@actualizar')->name('actualizar_pedido')->middleware('modo.consulta');
    Route::delete('ventas/pedido/{id}', 'Ventas\PedidoInterformingController@eliminar')->name('eliminar_pedido');
    Route::post('ventas/pedido/limpiafiltro', 'Ventas\PedidoInterformingController@limpiafiltro')->name('pedido.limpiafiltro');
    Route::get('ventas/listarpedidopdf/{id}/{cliente_id?}', 'Ventas\PedidoInterformingController@listarPedidoPdf')->name('listar_pedido_pdf');
    Route::get('ventas/listapedido/{formato?}/{busqueda?}', 'Ventas\PedidoInterformingController@listar')->name('lista_pedido');
    Route::get('ventas/analisis-entregas', 'Ventas\AnalisisEntregasController@index')->name('analisis_entregas');
    Route::get('ventas/listar-analisis-entregas/{formato}', 'Ventas\AnalisisEntregasController@exportar')->name('listar_analisis_entregas');
} else {
    Route::get('ventas/pedido', 'Ventas\PedidoController@indexp')->name('pedido');
    Route::get('ventas/pedido/crear', 'Ventas\PedidoController@crear')->name('crear_pedido');
    Route::post('ventas/pedido', 'Ventas\PedidoController@guardar')->name('guardar_pedido');
    Route::get('ventas/pedido/{id}/contexto-facturacion', 'Ventas\PedidoController@contextoFacturacion')->name('contexto_facturacion_pedido');
    Route::get('ventas/pedido/reparto/{transporteId}/contexto-facturacion', 'Ventas\PedidoController@contextoFacturacionReparto')->name('contexto_facturacion_reparto_pedido');
    Route::post('ventas/pedido/reparto/{transporteId}/facturar', 'Ventas\PedidoController@facturarReparto')->name('facturar_reparto_pedido');
    Route::get('ventas/pedido/{id}/editar', 'Ventas\PedidoController@editar')->name('editar_pedido')->middleware('modo.consulta');
    Route::post('ventas/pedido/{id}/transferir-despacho', 'Ventas\PedidoController@transferirAlDespacho')->name('transferir_pedido_despacho');
    Route::put('ventas/pedido/{id}', 'Ventas\PedidoController@actualizar')->name('actualizar_pedido')->middleware('modo.consulta');
    Route::delete('ventas/pedido/{id}', 'Ventas\PedidoController@eliminar')->name('eliminar_pedido');
    Route::post('ventas/pedido/limpiafiltro', 'Ventas\PedidoController@limpiafiltro')->name('pedido.limpiafiltro');
    Route::get('ventas/listarpedidopdf/{id}/{cliente_id?}', 'Ventas\PedidoController@listarPedidoPdf')->name('listar_pedido_pdf');
    Route::get('ventas/listapedido/{formato?}/{busqueda?}', 'Ventas\PedidoController@listar')->name('lista_pedido');
}

if ((string) config('app.empresa') !== 'Calzados Ferli') {
    Route::get('ventas/listarpedido/{id}/{cliente_id?}', 'Ventas\PedidoController@listarPedido')->name('listar_pedido');
    Route::get('ventas/listarprefactura/{id}/{itemid}/{descuentolinea?}', 'Ventas\PedidoController@listarPreFactura')->name('listar_prefactura');
    Route::get('ventas/anularitempedido/{id}/{codigoot}/{motivocierrepedido_id}/{cliente_id?}', 'Ventas\PedidoController@anularItemPedido')->name('anular_item_pedido');
    Route::get('ventas/pedido/cerrar', 'Ventas\PedidoController@cerrarPedido')->name('cerrar_pedido');
    Route::post('ventas/pedido/ejecutacierre', 'Ventas\PedidoController@ejecutaCierre')->name('ejecuta_cierre_pedido');
}

// Remitos ERP: habilitado en AGG / Bierzo / Ferli. Interforming no usa este ABM.
if (strtoupper((string) config('app.empresa')) !== 'INTERFORMING') {
    Route::get('ventas/remito', 'Ventas\RemitoController@index')->name('remito');
    Route::get('ventas/remito/crear', 'Ventas\RemitoController@crear')->name('crear_remito');
    Route::post('ventas/remito', 'Ventas\RemitoController@guardar')->name('guardar_remito');
    Route::get('ventas/remito/{id}/editar', 'Ventas\RemitoController@editar')->name('editar_remito')->middleware('modo.consulta');
    Route::put('ventas/remito/{id}', 'Ventas\RemitoController@actualizar')->name('actualizar_remito')->middleware('modo.consulta');
    Route::delete('ventas/remito/{id}', 'Ventas\RemitoController@eliminar')->name('eliminar_remito');
    Route::post('ventas/remito/limpiafiltro', 'Ventas\RemitoController@limpiafiltro')->name('remito.limpiafiltro');
    Route::get('ventas/listarremito/{id}', 'Ventas\RemitoController@listarRemito')->name('listar_remito');
    Route::get('ventas/listarremitopdf/{id}', 'Ventas\RemitoController@listarRemitoPdf')->name('listar_remito_pdf');
    Route::get('ventas/listaremito/{formato?}/{busqueda?}', 'Ventas\RemitoController@listar')->name('lista_remito');
}
Route::get('ventas/estadoitempedido/{pedido_articulo_id?}', 'Ventas\PedidoController@estadoItemPedido')->name('estado_item_pedido');
Route::post('ventas/calculafacturaporpedido', 'Ventas\FacturacionController@calculaFacturaPorPedido')->name('calcula_factura_por_pedido');
Route::post('ventas/pedido/preview-flete', 'Ventas\FacturacionController@previewFletePedido')->name('preview_flete_pedido');
Route::post('ventas/facturarporpedido', 'Ventas\FacturacionController@facturarPorPedido')->name('facturar_por_pedido');
Route::post('ventas/calculafacturaporremito', 'Ventas\FacturacionController@calculaFacturaPorRemito')->name('calcula_factura_por_remito');
Route::post('ventas/facturarporremito', 'Ventas\FacturacionController@facturarPorRemito')->name('facturar_por_remito');
Route::post('ventas/generaremmitodesdepedido', 'Ventas\RemitoController@generarDesdePedido')->name('generar_remito_desde_pedido');
Route::post('ventas/remito/asignarkilos', 'Ventas\RemitoController@asignarKilos')->name('asignar_kilos_remito');

Route::get('ventas/asignacion-remito-factura', 'Ventas\AsignacionRemitoFacturaController@index')->name('asignacion_remito_factura');
Route::get('ventas/asignacion-remito-factura/consultar', 'Ventas\AsignacionRemitoFacturaController@consultar')->name('consultar_asignacion_remito_factura');
Route::post('ventas/asignacion-remito-factura/confirmar', 'Ventas\AsignacionRemitoFacturaController@confirmar')->name('confirmar_asignacion_remito_factura');

// Actualiza pedido desde otras aplicaciones fuera del ABM
Route::get('ventas/actualizasolopedido/{estadopedido}/{pedido_id}', 'Ventas\PedidoController@actualizaSoloPedido')->name('actualiza_solo_pedido');
Route::get('ventas/leerhistoriaitempedido/{pedido_articulo_id}', 'Ventas\PedidoController@leerHistoriaItemPedido')->name('leer_historia_item_pedido');

/*
 * Ordenes de trabajo
 * Calzados Ferli: OrdentrabajoFerliController (transporte L8, cache de PV).
 * AGG / Bierzo / Interforming: OrdentrabajoController.
 */
$ordentrabajoCtrl = ((string) config('app.empresa') === 'Calzados Ferli')
    ? 'Ventas\OrdentrabajoFerliController'
    : 'Ventas\OrdentrabajoController';

Route::get('ventas/ordenestrabajo', $ordentrabajoCtrl.'@indexp')->name('ordentrabajo');
// Route::get('ventas/ordenestrabajop', 'Ventas\OrdentrabajoController@indexp')->name('ordentrabajop');
Route::get('ventas/consultaordenestrabajo', $ordentrabajoCtrl.'@indexp')->name('consulta_ordentrabajo');
Route::get('ventas/ordenestrabajo/crear', $ordentrabajoCtrl.'@crear')->name('crear_ordentrabajo');
Route::get('ventas/ordenestrabajo/{id}/editar', $ordentrabajoCtrl.'@editar')->name('editar_ordentrabajo')->middleware('modo.consulta');
Route::put('ventas/ordenestrabajo/{id}', $ordentrabajoCtrl.'@actualizar')->name('actualizar_ordentrabajo')->middleware('modo.consulta');
Route::delete('ventas/ordenestrabajo/{id}', $ordentrabajoCtrl.'@eliminar')->name('eliminar_ordentrabajo');
if ((string) config('app.empresa') === 'Calzados Ferli') {
    Route::post('ventas/pedido/consultapendientesot', 'Ventas\PedidoFerliController@consultarPendienteOT')->name('consultar_pendiente_ot');
} else {
    Route::post('ventas/pedido/consultapendientesot', 'Ventas\PedidoController@consultarPendienteOt')->name('consultar_pendiente_ot');
}
Route::post('ventas/ordenestrabajo/generar', $ordentrabajoCtrl.'@generar')->name('generar_ordentrabajo');
Route::get('ventas/guardaordenestrabajo/{origen}/{ids}/{checkotstock}/{ordentrabajo_stock_codigo}/{deposito_id}/{leyenda?}',
    $ordentrabajoCtrl.'@guardar')->name('guardar_ordentrabajo');
Route::get('ventas/listaordenestrabajo/{id}', $ordentrabajoCtrl.'@listar')->name('listar_ordentrabajo');
Route::get('ventas/estadoot/{id}/{pedido_combinacion_id?}', $ordentrabajoCtrl.'@estadoOt')->name('estado_ot');
Route::get('ventas/controlaordentrabajostock/{id}/{articulo_id}/{combinacion_id}', $ordentrabajoCtrl.'@controlaOtStock')->name('controla_ordetrabajo_stock');
Route::post('ventas/ordenestrabajo/limpiafiltro', $ordentrabajoCtrl.'@limpiafiltro')->name('ordentrabajo.limpiafiltro');
Route::get('ventas/listaordentrabajo/{formato?}/{busqueda?}', $ordentrabajoCtrl.'@lista')->name('lista_ordentrabajo');
Route::post('ventas/ordenestrabajo/borrarOt', $ordentrabajoCtrl.'@borrarOt')->name('borrar_ot');
if ((string) config('app.empresa') === 'Calzados Ferli') {
    Route::post('ventas/ordenestrabajo/{id}/quitar-terminada-stock', $ordentrabajoCtrl.'@quitarTerminadaStock')
        ->name('quitar_terminada_stock_ordentrabajo')
        ->middleware('modo.consulta');
}

/*
 * Comprobantes de venta
 */

/*
 * Facturación juego Crown (p-resultado.c)
 */
Route::get('ventas/facturacion-juego', 'Ventas\FacturacionJuegoController@index')->name('facturacion_juego');
Route::post('ventas/facturacion-juego/ejecutar', 'Ventas\FacturacionJuegoController@ejecutar')->name('ejecutar_facturacion_juego');
Route::post('ventas/facturacion-juego/revertir', 'Ventas\FacturacionJuegoController@revertir')->name('revertir_facturacion_juego');
Route::get('ventas/facturacion-juego/conciliacion', 'Ventas\FacturacionJuegoController@conciliacion')->name('facturacion_juego_conciliacion');
Route::get('ventas/facturacion-juego/listar-conciliacion/{formato}', 'Ventas\FacturacionJuegoController@exportarConciliacion')->name('listar_facturacion_juego_conciliacion');
Route::get('ventas/facturacion-juego/configuracion', 'Ventas\FacturacionJuegoController@configuracion')->name('facturacion_juego_configuracion');
Route::post('ventas/facturacion-juego/configuracion', 'Ventas\FacturacionJuegoController@guardarConfiguracion')->name('guardar_facturacion_juego_configuracion');
Route::post('ventas/facturacion-juego/configuracion/sembrar-anita', 'Ventas\FacturacionJuegoController@sembrarDesdeAnita')->name('sembrar_facturacion_juego_anita');
Route::get('ventas/facturacion-juego/api/preview', 'Ventas\FacturacionJuegoController@apiPreview')->name('api_facturacion_juego_preview');

Route::get('ventas/factura', 'Ventas\FacturacionController@index')->name('factura');
Route::post('ventas/factura/workbench/columnas', 'Ventas\FacturacionController@guardarColumnasListado')->name('guardar_columnas_listado_factura');
Route::get('ventas/factura/crear', 'Ventas\FacturacionController@crear')->name('crear_factura');
Route::get('ventas/factura/ots-pedido', 'Ventas\FacturacionController@consultaOtPedido')->name('consulta_factura_ot_pedido');
Route::get('ventas/factura/pickings-pedido', 'Ventas\FacturacionController@consultaPickingPedido')->name('consulta_factura_picking_pedido');
Route::post('ventas/factura/lotes-stock', 'Ventas\FacturacionController@consultaLotesStockMostrador')->name('consulta_factura_lotes_stock');
Route::post('ventas/factura/curva-lote-stock', 'Ventas\FacturacionController@curvaLoteStockMostrador')->name('consulta_factura_curva_lote_stock');
Route::post('ventas/factura/preferencias', 'Ventas\FacturacionController@preferencias')->name('factura_preferencias');
Route::post('ventas/factura', 'Ventas\FacturacionController@guardar')->name('guardar_factura');
Route::get('ventas/factura/{id}/editar', 'Ventas\FacturacionController@editar')->name('editar_factura');
Route::put('ventas/factura/grabacomprobante', 'Ventas\FacturacionController@grabaComprobante')->name('grabar_comprobante');
Route::put('ventas/factura/{id}/asiento', 'Ventas\FacturacionController@actualizarAsiento')->name('actualizar_asiento_factura');
Route::put('ventas/factura/{id}', 'Ventas\FacturacionController@actualizar')->name('actualizar_factura');
Route::delete('ventas/factura/{id}', 'Ventas\FacturacionController@eliminar')->name('eliminar_factura');
Route::get('ventas/listafactura/{formato?}/{busqueda?}', 'Ventas\FacturacionController@listar')->name('listar_factura');
Route::get('ventas/listaunafactura/{id}', 'Ventas\FacturacionController@listaUnaFactura')->name('lista_una_factura');
Route::get('ventas/listaunafacturapdf/{id}', 'Ventas\FacturacionController@listaUnaFacturaPdf')->name('lista_una_factura_pdf');
Route::get('ventas/listaunafacturacopias/{id}', 'Ventas\FacturacionController@listaUnaFacturaCopias')->name('lista_una_factura_copias');
Route::get('ventas/impresion-sesion/cerrar-solapa', 'Ventas\ComprobanteImpresionSesionController@cerrarSolapaEmbed')->name('cerrar_solapa_impresion_embed');
Route::get('ventas/impresion-sesion/factura/{id}', 'Ventas\ComprobanteImpresionSesionController@factura')->name('sesion_impresion_factura');
Route::get('ventas/impresion-sesion/reparto/{transporteId}', 'Ventas\ComprobanteImpresionSesionController@reparto')->name('sesion_impresion_reparto');
Route::get('ventas/impresion-sesion/reparto-pedidos/{transporteId}', 'Ventas\ComprobanteImpresionSesionController@repartoPedidos')->name('sesion_impresion_reparto_pedidos');
Route::get('ventas/impresion-sesion/reparto-comprobantes-pedido/{transporteId}', 'Ventas\ComprobanteImpresionSesionController@repartoComprobantesPedido')->name('sesion_impresion_reparto_comprobantes_pedido');
Route::get('ventas/impresion-sesion/pedido/{id}', 'Ventas\ComprobanteImpresionSesionController@pedido')->name('sesion_impresion_pedido');
Route::get('ventas/impresion-sesion/pedido-facturas/{pedidoId}', 'Ventas\ComprobanteImpresionSesionController@pedidoFacturas')->name('sesion_impresion_pedido_facturas')->where('pedidoId', '[0-9]+');
Route::get('ventas/impresion-sesion/remito/{id}', 'Ventas\ComprobanteImpresionSesionController@remito')->name('sesion_impresion_remito');
Route::get('ventas/impresion-sesion/cot/{id}', 'Ventas\ComprobanteImpresionSesionController@cot')->name('sesion_impresion_cot')->where('id', '[0-9]+');
Route::post('ventas/impresion-sesion/ejecutar', 'Ventas\ComprobanteImpresionSesionController@ejecutar')->name('ejecutar_impresion_sesion');
Route::get('ventas/impresion-sesion/descargar', 'Ventas\ComprobanteImpresionSesionController@descargar')->name('descargar_impresion_sesion');
Route::get('ventas/factura/generanotadecredito/{id}', 'Ventas\FacturacionController@generaNotaDeCredito')->name('generar_notadecredito');
Route::get('ventas/factura/generanotadebito/{id}', 'Ventas\FacturacionController@generaNotaDeDebito')->name('generar_notadebito');
Route::get('ventas/factura/ajuste-percepcion/{id}', 'Ventas\FacturacionController@ajustePercepcion')->name('ajuste_percepcion_factura')->whereNumber('id');
Route::post('ventas/factura/ajuste-percepcion/{id}', 'Ventas\FacturacionController@emitirAjustePercepcion')->name('emitir_ajuste_percepcion_factura')->whereNumber('id');
Route::post('ventas/factura/consulta-referencia', 'Ventas\FacturacionController@consultaComprobanteReferencia')->name('consulta_factura_referencia');
Route::get('ventas/factura/resolver-referencia', 'Ventas\FacturacionController@resolverComprobanteReferencia')->name('resolver_factura_referencia');
Route::get('ventas/factura/copiar-items/comprobantes', 'Ventas\FacturacionController@copiarItemsListar')->name('factura_copiar_items_listar');
Route::get('ventas/factura/copiar-items/{id}/renglones', 'Ventas\FacturacionController@copiarItemsRenglones')->whereNumber('id')->name('factura_copiar_items_renglones');
Route::post('ventas/factura/importar-anita-para-nc', 'Ventas\FacturacionController@importarFacturaAnitaParaNc')->name('importar_factura_anita_para_nc');
Route::post('ventas/factura/consulta-facturas-por-articulo', 'Ventas\FacturacionController@consultaFacturasPorArticulo')->name('consulta_facturas_por_articulo');
Route::post('ventas/calcula_factura_general', 'Ventas\FacturacionController@calculaFacturaGeneral')->name('calcula_factura_general');

/* PRODUCCION */

/*
 * Tareas
 */

Route::get('produccion/planificacion', 'Produccion\PlanProduccionController@index')->name('plan_produccion');
Route::post('produccion/planificacion', 'Produccion\PlanProduccionController@crear')->name('crear_plan_produccion');
Route::get('produccion/planificacion/{id}/organizacion', 'Produccion\PlanProduccionController@organizacion')->name('plan_produccion_organizacion')->whereNumber('id');
Route::post('produccion/planificacion/{id}/organizacion', 'Produccion\PlanProduccionController@guardarOrganizacion')->name('guardar_plan_produccion_organizacion')->whereNumber('id');
Route::post('produccion/planificacion/{id}/anita', 'Produccion\PlanProduccionController@actualizarAnita')->name('actualizar_anita_plan_produccion')->whereNumber('id');
Route::get('produccion/planificacion/{id}/propuesta', 'Produccion\PlanProduccionController@propuesta')->name('plan_produccion_propuesta')->whereNumber('id');
Route::post('produccion/planificacion/{id}/propuesta', 'Produccion\PlanProduccionController@guardarPropuesta')->name('guardar_plan_produccion_propuesta')->whereNumber('id');
Route::get('produccion/planificacion/{id}/calculo', 'Produccion\PlanProduccionController@calculo')->name('plan_produccion_calculo')->whereNumber('id');
Route::post('produccion/planificacion/{id}/calculo', 'Produccion\PlanProduccionController@guardarCalculo')->name('guardar_plan_produccion_calculo')->whereNumber('id');
Route::get('produccion/planificacion/{id}/secos', 'Produccion\PlanProduccionController@secos')->name('plan_produccion_secos')->whereNumber('id');
Route::post('produccion/planificacion/{id}/secos', 'Produccion\PlanProduccionController@guardarSecos')->name('guardar_plan_produccion_secos')->whereNumber('id');
Route::post('produccion/planificacion/{id}/secos/anita', 'Produccion\PlanProduccionController@actualizarVentaSecos')->name('actualizar_venta_secos_plan_produccion')->whereNumber('id');
Route::post('produccion/planificacion/{id}/confirmar', 'Produccion\PlanProduccionController@confirmar')->name('confirmar_plan_produccion')->whereNumber('id');
Route::post('produccion/planificacion/{id}/reabrir', 'Produccion\PlanProduccionController@reabrir')->name('reabrir_plan_produccion')->whereNumber('id');
Route::get('produccion/planificacion/{id}/pdf/{hoja}', 'Produccion\PlanProduccionController@pdf')->name('plan_produccion_pdf')->whereNumber('id');
Route::get('produccion/configuracion-planificacion', 'Produccion\PlanProduccionConfigController@index')->name('plan_produccion_config');
Route::post('produccion/configuracion-planificacion', 'Produccion\PlanProduccionConfigController@guardar')->name('guardar_plan_produccion_config');

Route::get('produccion/tarea', 'Produccion\TareaController@index')->name('tarea');
Route::get('produccion/tarea/crear', 'Produccion\TareaController@crear')->name('crear_tarea');
Route::post('produccion/tarea/consultatarea', 'Produccion\TareaController@consultaTarea')->name('consulta_tarea');
Route::get('produccion/leertarea/{id}', 'Produccion\TareaController@leeTarea')->name('leer_tarea');
Route::post('produccion/tarea', 'Produccion\TareaController@guardar')->name('guardar_tarea');
Route::get('produccion/tarea/{id}/editar', 'Produccion\TareaController@editar')->name('editar_tarea');
Route::put('produccion/tarea/{id}', 'Produccion\TareaController@actualizar')->name('actualizar_tarea');
Route::delete('produccion/tarea/{id}', 'Produccion\TareaController@eliminar')->name('eliminar_tarea');

/*
 * Empleados
 */

Route::get('produccion/empleado', 'Produccion\EmpleadoController@index')->name('empleado');
Route::get('produccion/empleado/crear', 'Produccion\EmpleadoController@crear')->name('crear_empleado');
Route::post('produccion/empleado/consultaempleado', 'Produccion\EmpleadoController@consultaEmpleado')->name('consulta_empleado_produccion');
Route::get('produccion/leerempleado/{id}', 'Produccion\EmpleadoController@leeEmpleado')->name('leer_empleado_produccion');
Route::post('produccion/empleado', 'Produccion\EmpleadoController@guardar')->name('guardar_empleado');
Route::get('produccion/empleado/{id}/editar', 'Produccion\EmpleadoController@editar')->name('editar_empleado');
Route::put('produccion/empleado/{id}', 'Produccion\EmpleadoController@actualizar')->name('actualizar_empleado');
Route::delete('produccion/empleado/{id}', 'Produccion\EmpleadoController@eliminar')->name('eliminar_empleado');

/*
 * Operaciones
 */

Route::get('produccion/operacion', 'Produccion\OperacionController@index')->name('operacion');
Route::get('produccion/operacion/crear', 'Produccion\OperacionController@crear')->name('crear_operacion');
Route::post('produccion/operacion', 'Produccion\OperacionController@guardar')->name('guardar_operacion');
Route::get('produccion/operacion/{id}/editar', 'Produccion\OperacionController@editar')->name('editar_operacion');
Route::put('produccion/operacion/{id}', 'Produccion\OperacionController@actualizar')->name('actualizar_operacion');
Route::delete('produccion/operacion/{id}', 'Produccion\OperacionController@eliminar')->name('eliminar_operacion');

/*
 * Movimientos de OT
 */

Route::get('produccion/movimientoordentrabajo', 'Produccion\MovimientoOrdentrabajoController@index')->name('movimientoordentrabajo');
Route::get('produccion/movimientoordentrabajo/listar/{formato?}', 'Produccion\MovimientoOrdentrabajoController@listar')->name('listar_movimientoordentrabajo');
Route::post('produccion/movimientoordentrabajo/workbench/vista', 'Produccion\MovimientoOrdentrabajoController@guardarVistaListado')->name('guardar_vista_listado_movimientoordentrabajo');
Route::post('produccion/movimientoordentrabajo/workbench/preview', 'Produccion\MovimientoOrdentrabajoController@previewWorkbench')->name('preview_workbench_movimientoordentrabajo');
Route::delete('produccion/movimientoordentrabajo/workbench/vista/{id}', 'Produccion\MovimientoOrdentrabajoController@eliminarVistaListado')->name('eliminar_vista_listado_movimientoordentrabajo')->whereNumber('id');
Route::post('produccion/movimientoordentrabajo/workbench/columnas', 'Produccion\MovimientoOrdentrabajoController@guardarColumnasListado')->name('guardar_columnas_listado_movimientoordentrabajo');
Route::post('produccion/movimientoordentrabajo/workbench/etiquetas', 'Produccion\MovimientoOrdentrabajoController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_movimientoordentrabajo');
Route::get('produccion/movimientoordentrabajo/crear', 'Produccion\MovimientoOrdentrabajoController@crear')->name('crear_movimientoordentrabajo');
Route::post('produccion/movimientoordentrabajo', 'Produccion\MovimientoOrdentrabajoController@guardar')->name('guardar_movimientoordentrabajo');
Route::get('produccion/movimientoordentrabajo/{id}/editar', 'Produccion\MovimientoOrdentrabajoController@editar')->name('editar_movimientoordentrabajo');
Route::put('produccion/movimientoordentrabajo/{id}', 'Produccion\MovimientoOrdentrabajoController@actualizar')->name('actualizar_movimientoordentrabajo');
Route::delete('produccion/movimientoordentrabajo/{id}', 'Produccion\MovimientoOrdentrabajoController@eliminar')->name('eliminar_movimientoordentrabajo');
Route::get('produccion/consultamovimientoordentrabajo/{id}', 'Produccion\MovimientoOrdentrabajoController@index')->name('consultamovimientoordentrabajo');

// Llamadas desde movimientos de OT
Route::get('produccion/controlsecuencia/{ots}/{operacion}/{tarea}', 'Produccion\MovimientoOrdentrabajoController@controlSecuencia')->name('control_secuencia');
Route::get('produccion/ctrlsecuencia/{ots}/{operacion}/{tarea}/{pedido}', 'Produccion\MovimientoOrdentrabajoController@ctrlSecuencia')->name('ctrl_secuencia');

// Llamadas desde consulta de OT
Route::post('produccion/empacarTarea', 'Produccion\MovimientoOrdentrabajoController@empacarTarea')->name('empacar_tarea');
if ((string) config('app.empresa') === 'Calzados Ferli') {
    Route::post('ventas/actualizarpedido', 'Ventas\PedidoFerliController@actualizaItemPedido')->name('actualizar_pedido_desdeoc');
} else {
    Route::post('ventas/actualizarpedido', 'Ventas\PedidoController@actualizaItemPedido')->name('actualizar_pedido_desdeoc');
}
Route::get('produccion/leerTareas/{ot_id}', 'Produccion\MovimientoOrdentrabajoController@leerTareas')->name('leer_tareas');
Route::post('ventas/facturarItemOt', 'Ventas\FacturacionController@facturarItemOt')->name('facturar_item_ot');

// Reportes de produccion

// Estado de OT
Route::get('produccion/repestadoot', 'Produccion\RepEstadoOtController@index')->name('rep_estadoot');
Route::post('produccion/crearrepestadoot', 'Produccion\RepEstadoOtController@crearReporteEstadoOt')->name('crear_repestadoot');

// Total de pares
Route::get('produccion/reptotalpares', 'Produccion\RepTotalParesController@index')->name('rep_totalpares');
Route::post('produccion/crearreptotlapares', 'Produccion\RepTotalParesController@crearReporteTotalPares')->name('crear_reptotalpares');

// Liquidacion de tareas
Route::get('produccion/repliquidaciontarea', 'Produccion\RepLiquidacionTareaController@index')->name('rep_liquidaciontarea');
Route::post('produccion/crearrepliquidaciotarea', 'Produccion\RepLiquidacionTareaController@crearReporteLiquidacionTarea')->name('crear_repliquidaciontarea');

// Consumo de OT
Route::get('produccion/repconsumoot', 'Produccion\RepConsumoOtController@index')->name('rep_consumoot');
Route::post('produccion/crearrepconsumoot', 'Produccion\RepConsumoOtController@crearReporteConsumoOt')->name('crear_repconsumoot');

// Consumo de Cajas
Route::get('produccion/repconsumocaja', 'Produccion\RepConsumoCajaController@index')->name('rep_consumocaja');
Route::post('produccion/crearrepconsumocaja', 'Produccion\RepConsumoCajaController@crearReporteConsumoCaja')->name('crear_repconsumocaja');

// Programacion de Armado
Route::get('produccion/repprogarmado', 'Produccion\RepProgArmadoController@index')->name('rep_progarmado');
Route::post('produccion/crearrepprogarmado', 'Produccion\RepProgArmadoController@crearReporteProgArmado')->name('crear_repprogarmado');

// Graficos
Route::get('graficos/velas', 'Graficos\GraficosController@index')->name('grafico_vela');
Route::get('graficos/reporte', 'Graficos\GraficosController@indexReporteLecturas')->name('reporte_lecturas');
Route::post('graficos/crearreplecturas', 'Graficos\GraficosController@crearReporteLecturas')->name('crear_replecturas');
Route::get('graficos/leerDatosLecturas/{fecha}/{dias}', 'Graficos\GraficosController@leerDatosLecturas')->name('leer_datos_lecturas');
Route::get('graficos/reporteindicadores', 'Graficos\GraficosController@indexReporteIndicadores')->name('reporte_indicadores');
Route::post('graficos/crearindicadores', 'Graficos\GraficosController@crearReporteIndicadores')->name('crear_repindicadores');
Route::get('graficos/ordenes', 'Graficos\GraficosController@indexGeneraOrdenes')->name('ordenes');
Route::post('graficos/generaordenes', 'Graficos\GraficosController@generaOrdenes')->name('genera_ordenes');

// Modulo de caja

/*
 * Cuentas de caja
 */

Route::get('caja/cuentacaja', 'Caja\CuentacajaController@index')->name('cuentacaja');
Route::get('caja/listacuentacaja/{formato?}/{busqueda?}', 'Caja\CuentacajaController@listar')->name('lista_cuentacaja');
Route::get('caja/cuentacaja/crear', 'Caja\CuentacajaController@crear')->name('crear_cuentacaja');
Route::post('caja/cuentacaja', 'Caja\CuentacajaController@guardar')->name('guardar_cuentacaja');
Route::get('caja/cuentacaja/{id}/movimientos', 'Caja\CuentacajaMovimientosController@index')->name('movimientos_cuentacaja')->middleware('modo.consulta');
Route::get('caja/cuentacaja/{id}/movimientos/exportar/{formato}', 'Caja\CuentacajaMovimientosController@exportar')->name('listar_movimientos_cuentacaja')->middleware('modo.consulta');
Route::get('caja/cuentacaja/{id}/editar', 'Caja\CuentacajaController@editar')->name('editar_cuentacaja')->middleware('modo.consulta');
Route::put('caja/cuentacaja/{id}', 'Caja\CuentacajaController@actualizar')->name('actualizar_cuentacaja')->middleware('modo.consulta');
Route::delete('caja/cuentacaja/{id}', 'Caja\CuentacajaController@eliminar')->name('eliminar_cuentacaja');

// Rutas de consulta de cuentas de caja
Route::post('caja/cuentacaja/consultacuentacaja', 'Caja\CuentacajaController@consultaCuentaCaja')->name('consulta_cuentacaja');
Route::get('caja/cuentacaja/leercuentacajaporcodigo/{codigo}', 'Caja\CuentacajaController@leerCuentaCajaPorCodigo')->name('leer_cuentacaja_por_codigo');
Route::get('caja/cuentacaja/api/cheque-emision/{codigo?}', 'Caja\CuentacajaController@apiChequeEmision')->name('api_cuentacaja_cheque_emision');

/*
 * Chequeras
 */

Route::get('caja/chequera', 'Caja\ChequeraController@index')->name('chequera');
Route::get('caja/chequera/crear', 'Caja\ChequeraController@crear')->name('crear_chequera');
Route::post('caja/chequera', 'Caja\ChequeraController@guardar')->name('guardar_chequera');
Route::post('caja/chequera/consulta', 'Caja\ChequeraController@consultaChequera')->name('consulta_chequera');
Route::post('caja/chequera/sincronizar-anita', 'Caja\ChequeraController@sincronizarDesdeAnita')->name('sincronizar_chequera_anita');
Route::get('caja/chequera/{id}/editar', 'Caja\ChequeraController@editar')->name('editar_chequera');
Route::put('caja/chequera/{id}', 'Caja\ChequeraController@actualizar')->name('actualizar_chequera');
Route::delete('caja/chequera/{id}', 'Caja\ChequeraController@eliminar')->name('eliminar_chequera');

/*
 * Conceptos de gastos
 */

Route::get('caja/conceptogasto', 'Caja\ConceptogastoController@index')->name('conceptogasto');
Route::get('caja/conceptogasto/crear', 'Caja\ConceptogastoController@crear')->name('crear_conceptogasto');
Route::post('caja/conceptogasto', 'Caja\ConceptogastoController@guardar')->name('guardar_conceptogasto');
Route::get('caja/conceptogasto/{id}/editar', 'Caja\ConceptogastoController@editar')->name('editar_conceptogasto');
Route::put('caja/actualizar_conceptogasto/{id}', 'Caja\ConceptogastoController@actualizar')->name('actualizar_conceptogasto');
Route::delete('caja/conceptogasto/{id}', 'Caja\ConceptogastoController@eliminar')->name('eliminar_conceptogasto');

Route::post('caja/conceptogasto/consultaconceptogasto', 'Caja\ConceptogastoController@consultaConceptogasto')->name('consulta_conceptogasto');
Route::get('caja/leerconceptogasto/{conceptogasto_id}', 'Caja\ConceptogastoController@leeconceptogasto')->name('leer_conceptogasto');

/*
 * Estado de cheques para el banco
 */

Route::get('caja/estadocheque_banco', 'Caja\Estadocheque_BancoController@index')->name('estadocheque_banco');
Route::get('caja/estadocheque_banco/crear', 'Caja\Estadocheque_BancoController@crear')->name('crear_estadocheque_banco');
Route::post('caja/estadocheque_banco', 'Caja\Estadocheque_BancoController@guardar')->name('guardar_estadocheque_banco');
Route::get('caja/estadocheque_banco/{id}/editar', 'Caja\Estadocheque_BancoController@editar')->name('editar_estadocheque_banco');
Route::put('caja/estadocheque_banco/{id}', 'Caja\Estadocheque_BancoController@actualizar')->name('actualizar_estadocheque_banco');
Route::delete('caja/estadocheque_banco/{id}', 'Caja\Estadocheque_BancoController@eliminar')->name('eliminar_estadocheque_banco');

/*
 * Cheques
 */

Route::get('caja/cheque', 'Caja\ChequeController@index')->name('cheque');
Route::post('caja/cheque/workbench/vista', 'Caja\ChequeController@guardarVistaListado')->name('guardar_vista_listado_cheque');
Route::delete('caja/cheque/workbench/vista/{id}', 'Caja\ChequeController@eliminarVistaListado')->name('eliminar_vista_listado_cheque');
Route::post('caja/cheque/workbench/columnas', 'Caja\ChequeController@guardarColumnasListado')->name('guardar_columnas_listado_cheque');
Route::post('caja/cheque/workbench/etiquetas', 'Caja\ChequeController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_cheque');
Route::post('caja/cheque/workbench/preview', 'Caja\ChequeController@previewWorkbench')->name('preview_workbench_cheque');
Route::get('caja/listacheque/{formato?}/{busqueda?}', 'Caja\ChequeController@listar')->name('lista_cheque');
Route::get('caja/listaagingcheque/{formato?}', 'Caja\ChequeController@listarAging')->name('lista_aging_cheque');
Route::get('caja/listaconciliaciondepositocheque/{formato?}', 'Caja\ChequeController@listarConciliacionDeposito')->name('lista_conciliacion_deposito_cheque');
Route::get('caja/listahistorialdepositocheque/{formato?}', 'Caja\ChequeController@listarHistorialDepositos')->name('lista_historial_deposito_cheque');
Route::get('caja/cheque/aging-cartera', 'Caja\ChequeController@agingCartera')->name('aging_cheque_cartera');
Route::get('caja/cheque/conciliacion-deposito', 'Caja\ChequeController@conciliacionDeposito')->name('conciliacion_deposito_cheque');
Route::get('caja/cheque/historial-depositos', 'Caja\ChequeController@historialDepositos')->name('historial_deposito_cheque');
Route::get('caja/cheque/cashflow-semanal', 'Caja\ChequeController@cashflowSemanal')->name('cashflow_cheque');
Route::get('caja/cheque/reporte', 'Caja\ChequeController@reporte')->name('reporte_cheque');
Route::get('caja/listareportecheque/{formato?}', 'Caja\ChequeController@listarReporte')->name('lista_reporte_cheque');
Route::get('caja/cheque/echeq', 'Caja\ChequeController@echeqIndex')->name('echeq_cheque');
Route::post('caja/cheque/{id}/echeq-sync', 'Caja\ChequeController@echeqSync')->name('echeq_sync_cheque');
Route::get('caja/cheque/importar', 'Caja\ChequeController@formImportar')->name('importar_cheque');
Route::post('caja/cheque/importar/preview', 'Caja\ChequeController@previewImportacion')->name('preview_importar_cheque');
Route::post('caja/cheque/importar', 'Caja\ChequeController@importar')->name('guardar_importar_cheque');
Route::post('caja/cheque/traer-anita', 'Caja\ChequeController@traerDesdeAnita')->name('traer_cheque_anita');
Route::get('caja/cheque/crear', 'Caja\ChequeController@crear')->name('crear_cheque');
Route::post('caja/cheque', 'Caja\ChequeController@guardar')->name('guardar_cheque');
Route::post('caja/cheque/emitido/asiento', 'Caja\ChequeController@asientoEmitido')->name('asiento_cheque_emitido');
Route::post('caja/cheque/consulta-cartera', 'Caja\ChequeController@consultaCartera')->name('consulta_cheque_cartera');
Route::post('caja/cheque/resolver-cartera', 'Caja\ChequeController@resolverCartera')->name('resolver_cheque_cartera');
Route::post('caja/cheque/depositar-masivo', 'Caja\ChequeController@depositarMasivo')->name('depositar_masivo_cheque');
Route::post('caja/cheque/deposito/anular', 'Caja\ChequeController@anularDepositoBoleta')->name('anular_deposito_cheque');
Route::post('caja/cheque/deposito/revertir', 'Caja\ChequeController@revertirDepositoBoleta')->name('revertir_deposito_cheque');
Route::get('caja/cheque/comprobante-deposito', 'Caja\ChequeController@comprobanteDeposito')->name('comprobante_deposito_cheque');
Route::get('caja/cheque/{id}/aviso-rechazo', 'Caja\ChequeController@avisoRechazo')->name('aviso_rechazo_cheque');
Route::post('caja/cheque/acreditar-masivo', 'Caja\ChequeController@acreditarMasivo')->name('acreditar_masivo_cheque');
Route::post('caja/cheque/caucionar-masivo', 'Caja\ChequeController@caucionarMasivo')->name('caucionar_masivo_cheque');
Route::get('caja/cheque/{id}/rechazo-nd', 'Caja\ChequeController@datosRechazoNd')->name('datos_rechazo_nd_cheque');
Route::post('caja/cheque/{id}/rechazo-nd/preview', 'Caja\ChequeController@previewRechazoNd')->name('preview_rechazo_nd_cheque');
Route::post('caja/cheque/{id}/rechazar-nd', 'Caja\ChequeController@rechazarConNd')->name('rechazar_nd_cheque');
Route::post('caja/cheque/{id}/depositar', 'Caja\ChequeController@depositar')->name('depositar_cheque');
Route::post('caja/cheque/{id}/acreditar', 'Caja\ChequeController@acreditar')->name('acreditar_cheque');
Route::post('caja/cheque/{id}/caucionar', 'Caja\ChequeController@caucionar')->name('caucionar_cheque');
Route::post('caja/cheque/{id}/liberar-caucion', 'Caja\ChequeController@liberarCaucion')->name('liberar_caucion_cheque');
Route::get('caja/Cheque/{id}/editar', 'Caja\ChequeController@editar')->name('editar_cheque')->middleware('modo.consulta');
Route::put('caja/cheque/{id}', 'Caja\ChequeController@actualizar')->name('actualizar_cheque')->middleware('modo.consulta');
Route::delete('caja/cheque/{id}', 'Caja\ChequeController@eliminar')->name('eliminar_cheque');

/*
 * Origen de vouchers
 */

Route::get('caja/origenvoucher', 'Caja\OrigenvoucherController@index')->name('origenvoucher');
Route::get('caja/origenvoucher/crear', 'Caja\OrigenvoucherController@crear')->name('crear_origenvoucher');
Route::post('caja/origenvoucher', 'Caja\OrigenvoucherController@guardar')->name('guardar_origenvoucher');
Route::get('caja/origenvoucher/{id}/editar', 'Caja\OrigenvoucherController@editar')->name('editar_origenvoucher');
Route::put('caja/origenvoucher/{id}', 'Caja\OrigenvoucherController@actualizar')->name('actualizar_origenvoucher');
Route::delete('caja/origenvoucher/{id}', 'Caja\OrigenvoucherController@eliminar')->name('eliminar_origenvoucher');

/*
 * Talonarios de vouchers
 */

Route::get('caja/talonariovoucher', 'Caja\TalonariovoucherController@index')->name('talonariovoucher');
Route::get('caja/talonariovoucher/crear', 'Caja\TalonariovoucherController@crear')->name('crear_talonariovoucher');
Route::post('caja/talonariovoucher', 'Caja\TalonariovoucherController@guardar')->name('guardar_talonariovoucher');
Route::get('caja/talonariovoucher/{id}/editar', 'Caja\TalonariovoucherController@editar')->name('editar_talonariovoucher');
Route::put('caja/talonariovoucher/{id}', 'Caja\TalonariovoucherController@actualizar')->name('actualizar_talonariovoucher');
Route::delete('caja/talonariovoucher/{id}', 'Caja\TalonariovoucherController@eliminar')->name('eliminar_talonariovoucher');

/*
 * Talonarios de rendiciones
 */

Route::get('caja/talonariorendicion', 'Caja\TalonariorendicionController@index')->name('talonariorendicion');
Route::get('caja/talonariorendicion/crear', 'Caja\TalonariorendicionController@crear')->name('crear_talonariorendicion');
Route::post('caja/talonariorendicion', 'Caja\TalonariorendicionController@guardar')->name('guardar_talonariorendicion');
Route::get('caja/talonariorendicion/{id}/editar', 'Caja\TalonariorendicionController@editar')->name('editar_talonariorendicion');
Route::put('caja/talonariorendicion/{id}', 'Caja\TalonariorendicionController@actualizar')->name('actualizar_talonariorendicion');
Route::delete('caja/talonariorendicion/{id}', 'Caja\TalonariorendicionController@eliminar')->name('eliminar_talonariorendicion');

/*
 * Bancos
 */

Route::get('caja/banco', 'Caja\BancoController@index')->name('banco');
Route::get('caja/banco/crear', 'Caja\BancoController@crear')->name('crear_banco');
Route::post('caja/banco', 'Caja\BancoController@guardar')->name('guardar_banco');
Route::get('caja/banco/{id}/editar', 'Caja\BancoController@editar')->name('editar_banco');
Route::put('caja/banco/{id}', 'Caja\BancoController@actualizar')->name('actualizar_banco');
Route::delete('caja/banco/{id}', 'Caja\BancoController@eliminar')->name('eliminar_banco');

Route::post('caja/banco/consultabanco', 'Caja\BancoController@consultaBanco')->name('consulta_banco');
Route::get('caja/leerbanco/{banco_id}', 'Caja\BancoController@leebanco')->name('leer_banco');
Route::get('caja/leerbancoporcodigo/{codigobanco}', 'Caja\BancoController@leerBancoPorCodigo')->name('leer_banco_por_codigo');

/*
 * Tipo de cuenta de caja
 */

Route::get('caja/tipocuentacaja', 'Caja\TipocuentacajaController@index')->name('tipocuentacaja');
Route::get('caja/tipocuentacaja/crear', 'Caja\TipocuentacajaController@crear')->name('crear_tipocuentacaja');
Route::post('caja/tipocuentacaja', 'Caja\TipocuentacajaController@guardar')->name('guardar_tipocuentacaja');
Route::get('caja/tipocuentacaja/{id}/editar', 'Caja\TipocuentacajaController@editar')->name('editar_tipocuentacaja');
Route::put('caja/tipocuentacaja/{id}', 'Caja\TipocuentacajaController@actualizar')->name('actualizar_tipocuentacaja');
Route::delete('caja/tipocuentacaja/{id}', 'Caja\TipocuentacajaController@eliminar')->name('eliminar_tipocuentacaja');

/*
 * Tesorería Crown: valores, depósitos y cotización por jornada.
 */
Route::get('caja/tesoreria-crown/valor', 'Caja\TesoreriaCrownValorController@index')->name('tesoreria_crown_valor');
Route::get('caja/tesoreria-crown/valor/crear', 'Caja\TesoreriaCrownValorController@crear')->name('crear_tesoreria_crown_valor');
Route::post('caja/tesoreria-crown/valor', 'Caja\TesoreriaCrownValorController@guardar')->name('guardar_tesoreria_crown_valor');
Route::get('caja/tesoreria-crown/valor/listar/{formato?}/{busqueda?}', 'Caja\TesoreriaCrownValorController@listar')->name('listar_tesoreria_crown_valor');
Route::get('caja/tesoreria-crown/valor/conversion', 'Caja\TesoreriaCrownValorController@conversion')->name('conversion_tesoreria_crown_valor');
Route::post('caja/tesoreria-crown/valor/conversion', 'Caja\TesoreriaCrownValorController@guardarConversion')->name('guardar_conversion_tesoreria_crown_valor');
// Alias legacy del ABM Fichas retirado → conversión bajo Valores
Route::redirect('caja/tesoreria-crown/ficha', 'caja/tesoreria-crown/valor/conversion');
Route::redirect('caja/tesoreria-crown/ficha/conversion', 'caja/tesoreria-crown/valor/conversion');
Route::get('caja/tesoreria-crown/valor/tipos', 'Caja\TesoreriaCrownValorController@indexTipos')->name('tesoreria_crown_tipo_valor');
Route::get('caja/tesoreria-crown/valor/tipo/crear', 'Caja\TesoreriaCrownValorController@crearTipo')->name('crear_tesoreria_crown_tipo_valor');
Route::post('caja/tesoreria-crown/valor/tipo', 'Caja\TesoreriaCrownValorController@guardarTipo')->name('guardar_tesoreria_crown_tipo_valor');
Route::get('caja/tesoreria-crown/valor/tipo/{id}/editar', 'Caja\TesoreriaCrownValorController@editarTipo')->name('editar_tesoreria_crown_tipo_valor');
Route::put('caja/tesoreria-crown/valor/tipo/{id}', 'Caja\TesoreriaCrownValorController@actualizarTipo')->name('actualizar_tesoreria_crown_tipo_valor');
Route::delete('caja/tesoreria-crown/valor/tipo/{id}', 'Caja\TesoreriaCrownValorController@eliminarTipo')->name('eliminar_tesoreria_crown_tipo_valor');
Route::get('caja/tesoreria-crown/valor/{id}/editar', 'Caja\TesoreriaCrownValorController@editar')->name('editar_tesoreria_crown_valor');
Route::put('caja/tesoreria-crown/valor/{id}', 'Caja\TesoreriaCrownValorController@actualizar')->name('actualizar_tesoreria_crown_valor');
Route::delete('caja/tesoreria-crown/valor/{id}', 'Caja\TesoreriaCrownValorController@eliminar')->name('eliminar_tesoreria_crown_valor');

Route::get('caja/tesoreria-crown/deposito', 'Caja\TesoreriaCrownDepositoController@index')->name('tesoreria_crown_deposito');
Route::get('caja/tesoreria-crown/deposito/crear', 'Caja\TesoreriaCrownDepositoController@crear')->name('crear_tesoreria_crown_deposito');
Route::post('caja/tesoreria-crown/deposito', 'Caja\TesoreriaCrownDepositoController@guardar')->name('guardar_tesoreria_crown_deposito');
Route::get('caja/tesoreria-crown/deposito/listar/{formato?}/{busqueda?}', 'Caja\TesoreriaCrownDepositoController@listar')->name('listar_tesoreria_crown_deposito');
Route::get('caja/tesoreria-crown/deposito/tipos', 'Caja\TesoreriaCrownDepositoController@indexTipos')->name('tesoreria_crown_tipo_deposito');
Route::get('caja/tesoreria-crown/deposito/tipo/crear', 'Caja\TesoreriaCrownDepositoController@crearTipo')->name('crear_tesoreria_crown_tipo_deposito');
Route::post('caja/tesoreria-crown/deposito/tipo', 'Caja\TesoreriaCrownDepositoController@guardarTipo')->name('guardar_tesoreria_crown_tipo_deposito');
Route::get('caja/tesoreria-crown/deposito/tipo/{id}/editar', 'Caja\TesoreriaCrownDepositoController@editarTipo')->name('editar_tesoreria_crown_tipo_deposito');
Route::put('caja/tesoreria-crown/deposito/tipo/{id}', 'Caja\TesoreriaCrownDepositoController@actualizarTipo')->name('actualizar_tesoreria_crown_tipo_deposito');
Route::delete('caja/tesoreria-crown/deposito/tipo/{id}', 'Caja\TesoreriaCrownDepositoController@eliminarTipo')->name('eliminar_tesoreria_crown_tipo_deposito');
Route::get('caja/tesoreria-crown/deposito/{id}/editar', 'Caja\TesoreriaCrownDepositoController@editar')->name('editar_tesoreria_crown_deposito');
Route::put('caja/tesoreria-crown/deposito/{id}', 'Caja\TesoreriaCrownDepositoController@actualizar')->name('actualizar_tesoreria_crown_deposito');
Route::delete('caja/tesoreria-crown/deposito/{id}', 'Caja\TesoreriaCrownDepositoController@eliminar')->name('eliminar_tesoreria_crown_deposito');

Route::get('caja/tesoreria-crown/aviso', 'Caja\TesoreriaCrownAvisoController@index')->name('tesoreria_crown_aviso');
Route::get('caja/tesoreria-crown/aviso/listar/{formato?}', 'Caja\TesoreriaCrownAvisoController@listar')->name('listar_tesoreria_crown_aviso');
Route::post('caja/tesoreria-crown/aviso/{id}/resolver', 'Caja\TesoreriaCrownAvisoController@resolver')->name('resolver_tesoreria_crown_aviso');
Route::get('caja/tesoreria-crown/propina-casino', 'Caja\TesoreriaCrownPropinaCasinoController@index')->name('tesoreria_crown_propina_casino');
Route::get('caja/listar-tesoreria-crown-propina-casino/{formato}', 'Caja\TesoreriaCrownPropinaCasinoController@exportar')
    ->name('listar_tesoreria_crown_propina_casino');
Route::get('caja/tesoreria-crown/cajero', 'Caja\TesoreriaCrownCajeroController@index')->name('tesoreria_crown_cajero');
Route::get('caja/tesoreria-crown/cajero/crear', 'Caja\TesoreriaCrownCajeroController@crear')->name('crear_tesoreria_crown_cajero');
Route::post('caja/tesoreria-crown/cajero', 'Caja\TesoreriaCrownCajeroController@guardar')->name('guardar_tesoreria_crown_cajero');
Route::get('caja/tesoreria-crown/cajero/listar/{formato?}/{busqueda?}', 'Caja\TesoreriaCrownCajeroController@listar')->name('listar_tesoreria_crown_cajero');
Route::post('caja/tesoreria-crown/cajero/workbench/vista', 'Caja\TesoreriaCrownCajeroController@guardarVistaListado')->name('guardar_vista_tesoreria_crown_cajero');
Route::delete('caja/tesoreria-crown/cajero/workbench/vista/{id}', 'Caja\TesoreriaCrownCajeroController@eliminarVistaListado')->name('eliminar_vista_tesoreria_crown_cajero');
Route::post('caja/tesoreria-crown/cajero/workbench/columnas', 'Caja\TesoreriaCrownCajeroController@guardarColumnasListado')->name('guardar_columnas_tesoreria_crown_cajero');
Route::post('caja/tesoreria-crown/cajero/workbench/etiquetas', 'Caja\TesoreriaCrownCajeroController@guardarEtiquetasListado')->name('guardar_etiquetas_tesoreria_crown_cajero');
Route::post('caja/tesoreria-crown/cajero/workbench/preview', 'Caja\TesoreriaCrownCajeroController@previewWorkbench')->name('preview_tesoreria_crown_cajero');
Route::get('caja/tesoreria-crown/cajero/{id}/editar', 'Caja\TesoreriaCrownCajeroController@editar')->name('editar_tesoreria_crown_cajero');
Route::put('caja/tesoreria-crown/cajero/{id}', 'Caja\TesoreriaCrownCajeroController@actualizar')->name('actualizar_tesoreria_crown_cajero');
Route::delete('caja/tesoreria-crown/cajero/{id}', 'Caja\TesoreriaCrownCajeroController@eliminar')->name('eliminar_tesoreria_crown_cajero');

Route::get('caja/tesoreria-crown/cotizacion', 'Caja\TesoreriaCrownCotizacionController@index')->name('tesoreria_crown_cotizacion');
Route::get('caja/tesoreria-crown/cotizacion/crear', 'Caja\TesoreriaCrownCotizacionController@crear')->name('crear_tesoreria_crown_cotizacion');
Route::get('caja/tesoreria-crown/cotizacion/editar', 'Caja\TesoreriaCrownCotizacionController@editar')->name('editar_tesoreria_crown_cotizacion');
Route::get('caja/tesoreria-crown/cotizacion/listar/{formato?}/{busqueda?}', 'Caja\TesoreriaCrownCotizacionController@listar')->name('listar_tesoreria_crown_cotizacion');
Route::post('caja/tesoreria-crown/cotizacion', 'Caja\TesoreriaCrownCotizacionController@guardar')->name('guardar_tesoreria_crown_cotizacion');

Route::get('caja/tesoreria-crown/resultado-online', 'Caja\TesoreriaCrownResultadoOnlineController@index')->name('tesoreria_crown_resultado_online');
Route::get('caja/tesoreria-crown/resultado-online/crear', 'Caja\TesoreriaCrownResultadoOnlineController@crear')->name('crear_tesoreria_crown_resultado_online');
Route::get('caja/tesoreria-crown/resultado-online/editar', 'Caja\TesoreriaCrownResultadoOnlineController@editar')->name('editar_tesoreria_crown_resultado_online');
Route::get('caja/tesoreria-crown/resultado-online/listar/{formato?}/{busqueda?}', 'Caja\TesoreriaCrownResultadoOnlineController@listar')->name('listar_tesoreria_crown_resultado_online');
Route::post('caja/tesoreria-crown/resultado-online', 'Caja\TesoreriaCrownResultadoOnlineController@guardar')->name('guardar_tesoreria_crown_resultado_online');
Route::delete('caja/tesoreria-crown/resultado-online/{id}', 'Caja\TesoreriaCrownResultadoOnlineController@eliminar')->name('eliminar_tesoreria_crown_resultado_online');

Route::get('caja/tesoreria-crown/casino-online', 'Caja\TesoreriaCrownCasinoOnlineController@index')->name('tesoreria_crown_casino_online');
Route::get('caja/tesoreria-crown/casino-online/crear', 'Caja\TesoreriaCrownCasinoOnlineController@crear')->name('crear_tesoreria_crown_casino_online');
Route::get('caja/tesoreria-crown/casino-online/editar', 'Caja\TesoreriaCrownCasinoOnlineController@editar')->name('editar_tesoreria_crown_casino_online');
Route::post('caja/tesoreria-crown/casino-online', 'Caja\TesoreriaCrownCasinoOnlineController@guardar')->name('guardar_tesoreria_crown_casino_online');
Route::delete('caja/tesoreria-crown/casino-online/{id}', 'Caja\TesoreriaCrownCasinoOnlineController@eliminar')->name('eliminar_tesoreria_crown_casino_online');
Route::get('caja/tesoreria-crown/bingo', 'Caja\TesoreriaCrownBingoController@index')->name('tesoreria_crown_bingo');
Route::get('caja/tesoreria-crown/bingo/crear', 'Caja\TesoreriaCrownBingoController@crear')->name('crear_tesoreria_crown_bingo');
Route::get('caja/tesoreria-crown/bingo/editar', 'Caja\TesoreriaCrownBingoController@editar')->name('editar_tesoreria_crown_bingo');
Route::get('caja/tesoreria-crown/bingo/listar/{formato?}', 'Caja\TesoreriaCrownBingoController@listar')->name('listar_tesoreria_crown_bingo');
Route::post('caja/tesoreria-crown/bingo', 'Caja\TesoreriaCrownBingoController@guardar')->name('guardar_tesoreria_crown_bingo');
Route::delete('caja/tesoreria-crown/bingo/{id}', 'Caja\TesoreriaCrownBingoController@eliminar')->name('eliminar_tesoreria_crown_bingo');
Route::post('caja/tesoreria-crown/resultado-online/workbench/vista', 'Caja\TesoreriaCrownResultadoOnlineController@guardarVistaListado')->name('guardar_vista_tesoreria_crown_resultado_online');
Route::delete('caja/tesoreria-crown/resultado-online/workbench/vista/{id}', 'Caja\TesoreriaCrownResultadoOnlineController@eliminarVistaListado')->name('eliminar_vista_tesoreria_crown_resultado_online');
Route::post('caja/tesoreria-crown/resultado-online/workbench/columnas', 'Caja\TesoreriaCrownResultadoOnlineController@guardarColumnasListado')->name('guardar_columnas_tesoreria_crown_resultado_online');
Route::post('caja/tesoreria-crown/resultado-online/workbench/etiquetas', 'Caja\TesoreriaCrownResultadoOnlineController@guardarEtiquetasListado')->name('guardar_etiquetas_tesoreria_crown_resultado_online');
Route::post('caja/tesoreria-crown/resultado-online/workbench/preview', 'Caja\TesoreriaCrownResultadoOnlineController@previewWorkbench')->name('preview_tesoreria_crown_resultado_online');

Route::get('caja/tesoreria-crown/jornada', 'Caja\TesoreriaCrownJornadaController@index')->name('tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/listar/{formato?}/{busqueda?}', 'Caja\TesoreriaCrownJornadaController@listar')->name('listar_tesoreria_crown_jornada');
Route::post('caja/tesoreria-crown/jornada', 'Caja\TesoreriaCrownJornadaController@abrir')->name('abrir_tesoreria_crown_jornada');
Route::post('caja/tesoreria-crown/jornada/{id}/cerrar', 'Caja\TesoreriaCrownJornadaController@cerrar')->name('cerrar_tesoreria_crown_jornada');
Route::post('caja/tesoreria-crown/jornada/{id}/sanear-auditorias', 'Caja\TesoreriaCrownJornadaController@sanearAuditorias')->name('sanear_auditorias_tesoreria_crown_jornada');
Route::post('caja/tesoreria-crown/jornada/{id}/datos-anexo', 'Caja\TesoreriaCrownJornadaController@actualizarDatosAnexo')->name('datos_anexo_tesoreria_crown_jornada');
Route::delete('caja/tesoreria-crown/jornada/{id}', 'Caja\TesoreriaCrownJornadaController@eliminar')->name('eliminar_tesoreria_crown_jornada');
// Asignación caja–cajero deprecada: el día del cajero arranca con HAB/REN.
// Route::post('caja/tesoreria-crown/jornada/{id}/asignar', 'Caja\TesoreriaCrownJornadaController@asignar')->name('asignar_tesoreria_crown_jornada');
// Route::delete('caja/tesoreria-crown/jornada/asignacion/{id}', 'Caja\TesoreriaCrownJornadaController@quitar')->name('quitar_tesoreria_crown_asignacion');
// Route::delete('caja/tesoreria-crown/jornada/asignacion/{id}/vaciar', 'Caja\TesoreriaCrownJornadaController@vaciar')->name('vaciar_tesoreria_crown_asignacion');
Route::get('caja/tesoreria-crown/jornada/resolver-deposito', 'Caja\TesoreriaCrownJornadaController@resolverDeposito')->name('resolver_deposito_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/consulta-deposito', 'Caja\TesoreriaCrownJornadaController@consultaDeposito')->name('consulta_deposito_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/resolver-cajero', 'Caja\TesoreriaCrownJornadaController@resolverCajero')->name('resolver_cajero_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/consulta-cajero', 'Caja\TesoreriaCrownJornadaController@consultaCajero')->name('consulta_cajero_tesoreria_crown_jornada');
Route::post('caja/tesoreria-crown/jornada/workbench/vista', 'Caja\TesoreriaCrownJornadaController@guardarVistaListado')->name('guardar_vista_tesoreria_crown_jornada');
Route::delete('caja/tesoreria-crown/jornada/workbench/vista/{id}', 'Caja\TesoreriaCrownJornadaController@eliminarVistaListado')->name('eliminar_vista_tesoreria_crown_jornada');
Route::post('caja/tesoreria-crown/jornada/workbench/columnas', 'Caja\TesoreriaCrownJornadaController@guardarColumnasListado')->name('guardar_columnas_tesoreria_crown_jornada');
Route::post('caja/tesoreria-crown/jornada/workbench/etiquetas', 'Caja\TesoreriaCrownJornadaController@guardarEtiquetasListado')->name('guardar_etiquetas_tesoreria_crown_jornada');
Route::post('caja/tesoreria-crown/jornada/workbench/preview', 'Caja\TesoreriaCrownJornadaController@previewWorkbench')->name('preview_tesoreria_crown_jornada');
Route::post('caja/tesoreria-crown/jornada/cajeros/workbench/vista', 'Caja\TesoreriaCrownJornadaController@guardarVistaCajeros')->name('guardar_vista_tesoreria_crown_jornada_cajeros');
Route::delete('caja/tesoreria-crown/jornada/cajeros/workbench/vista/{id}', 'Caja\TesoreriaCrownJornadaController@eliminarVistaCajeros')->name('eliminar_vista_tesoreria_crown_jornada_cajeros');
Route::post('caja/tesoreria-crown/jornada/cajeros/workbench/columnas', 'Caja\TesoreriaCrownJornadaController@guardarColumnasCajeros')->name('guardar_columnas_tesoreria_crown_jornada_cajeros');
Route::post('caja/tesoreria-crown/jornada/cajeros/workbench/etiquetas', 'Caja\TesoreriaCrownJornadaController@guardarEtiquetasCajeros')->name('guardar_etiquetas_tesoreria_crown_jornada_cajeros');
Route::post('caja/tesoreria-crown/jornada/cajeros/workbench/preview', 'Caja\TesoreriaCrownJornadaController@previewCajeros')->name('preview_tesoreria_crown_jornada_cajeros');
Route::get('caja/tesoreria-crown/mesa', 'Caja\TesoreriaCrownMesaController@index')->name('tesoreria_crown_mesa');
Route::get('caja/tesoreria-crown/mesa/crear', 'Caja\TesoreriaCrownMesaController@formulario')->name('nueva_tesoreria_crown_mesa');
Route::post('caja/tesoreria-crown/mesa', 'Caja\TesoreriaCrownMesaController@crear')->name('crear_tesoreria_crown_mesa');
Route::post('caja/tesoreria-crown/mesa/banca', 'Caja\TesoreriaCrownMesaController@guardarBanca')->name('guardar_banca_tesoreria_crown_mesa');
Route::get('caja/tesoreria-crown/mesa/{id}', 'Caja\TesoreriaCrownMesaController@editar')->name('editar_tesoreria_crown_mesa');
Route::post('caja/tesoreria-crown/mesa/{id}', 'Caja\TesoreriaCrownMesaController@guardar')->name('guardar_tesoreria_crown_mesa');
Route::post('caja/tesoreria-crown/mesa/{id}/confirmar', 'Caja\TesoreriaCrownMesaController@confirmar')->name('confirmar_tesoreria_crown_mesa');
Route::post('caja/tesoreria-crown/mesa/{id}/anular', 'Caja\TesoreriaCrownMesaController@anular')->name('anular_tesoreria_crown_mesa');
Route::post('caja/tesoreria-crown/mesa/{id}/revertir', 'Caja\TesoreriaCrownMesaController@revertir')->name('revertir_tesoreria_crown_mesa');
Route::post('caja/tesoreria-crown/mesa/{id}/revertir-borrador', 'Caja\TesoreriaCrownMesaController@revertirBorrador')->name('revertir_borrador_tesoreria_crown_mesa');
Route::delete('caja/tesoreria-crown/mesa/{id}', 'Caja\TesoreriaCrownMesaController@eliminar')->name('eliminar_tesoreria_crown_mesa');
Route::get('caja/tesoreria-crown/boveda', 'Caja\TesoreriaCrownBovedaController@index')->name('tesoreria_crown_boveda');
Route::get('caja/tesoreria-crown/kardex-valores', 'Caja\TesoreriaCrownKardexValoresController@index')->name('tesoreria_crown_kardex_valores');
Route::get('caja/tesoreria-crown/kardex-valores/listar/{formato}', 'Caja\TesoreriaCrownKardexValoresController@exportar')->name('listar_tesoreria_crown_kardex_valores');
Route::get('caja/tesoreria-crown/kardex-valores/subtipos', 'Caja\TesoreriaCrownKardexValoresController@subtipos')->name('subtipos_tesoreria_crown_kardex_valores');
Route::post('caja/tesoreria-crown/kardex-valores/consulta-deposito', 'Caja\TesoreriaCrownKardexValoresController@consultaDeposito')->name('consulta_deposito_tesoreria_crown_kardex_valores');
Route::get('caja/tesoreria-crown/kardex-valores/resolver-deposito', 'Caja\TesoreriaCrownKardexValoresController@resolverDeposito')->name('resolver_deposito_tesoreria_crown_kardex_valores');
Route::post('caja/tesoreria-crown/kardex-valores/consulta-valor', 'Caja\TesoreriaCrownKardexValoresController@consultaValor')->name('consulta_valor_tesoreria_crown_kardex_valores');
Route::get('caja/tesoreria-crown/kardex-valores/resolver-valor', 'Caja\TesoreriaCrownKardexValoresController@resolverValor')->name('resolver_valor_tesoreria_crown_kardex_valores');
Route::post('caja/tesoreria-crown/kardex-valores/consulta-subtipo', 'Caja\TesoreriaCrownKardexValoresController@consultaSubtipo')->name('consulta_subtipo_tesoreria_crown_kardex_valores');
Route::get('caja/tesoreria-crown/kardex-valores/resolver-subtipo', 'Caja\TesoreriaCrownKardexValoresController@resolverSubtipo')->name('resolver_subtipo_tesoreria_crown_kardex_valores');
Route::post('caja/tesoreria-crown/kardex-valores/workbench/vista', 'Caja\TesoreriaCrownKardexValoresController@guardarVistaListado')->name('guardar_vista_tesoreria_crown_kardex_valores');
Route::delete('caja/tesoreria-crown/kardex-valores/workbench/vista/{id}', 'Caja\TesoreriaCrownKardexValoresController@eliminarVistaListado')->name('eliminar_vista_tesoreria_crown_kardex_valores');
Route::post('caja/tesoreria-crown/kardex-valores/workbench/columnas', 'Caja\TesoreriaCrownKardexValoresController@guardarColumnasListado')->name('guardar_columnas_tesoreria_crown_kardex_valores');
Route::post('caja/tesoreria-crown/kardex-valores/workbench/etiquetas', 'Caja\TesoreriaCrownKardexValoresController@guardarEtiquetasListado')->name('guardar_etiquetas_tesoreria_crown_kardex_valores');
Route::post('caja/tesoreria-crown/kardex-valores/workbench/preview', 'Caja\TesoreriaCrownKardexValoresController@previewWorkbench')->name('preview_tesoreria_crown_kardex_valores');
Route::get('caja/tesoreria-crown/boveda/arqueo', 'Caja\TesoreriaCrownBovedaArqueoController@index')->name('tesoreria_crown_boveda_arqueo');
Route::get('caja/tesoreria-crown/boveda/arqueo/crear', 'Caja\TesoreriaCrownBovedaArqueoController@crear')->name('nueva_tesoreria_crown_boveda_arqueo');
Route::post('caja/tesoreria-crown/boveda/arqueo', 'Caja\TesoreriaCrownBovedaArqueoController@guardar')->name('crear_tesoreria_crown_boveda_arqueo');
Route::get('caja/tesoreria-crown/boveda/arqueo/{id}/pdf', 'Caja\TesoreriaCrownBovedaArqueoController@imprimir')->name('pdf_tesoreria_crown_boveda_arqueo');
Route::get('caja/tesoreria-crown/boveda/arqueo/{id}', 'Caja\TesoreriaCrownBovedaArqueoController@editar')->name('editar_tesoreria_crown_boveda_arqueo');
Route::post('caja/tesoreria-crown/boveda/arqueo/{id}/pedir-firmas', 'Caja\TesoreriaCrownBovedaArqueoController@pedirFirmas')->name('pedir_firmas_tesoreria_crown_boveda_arqueo');
Route::post('caja/tesoreria-crown/boveda/arqueo/{id}/firmar', 'Caja\TesoreriaCrownBovedaArqueoController@firmar')->name('firmar_tesoreria_crown_boveda_arqueo');
Route::delete('caja/tesoreria-crown/boveda/arqueo/{id}', 'Caja\TesoreriaCrownBovedaArqueoController@eliminar')->name('eliminar_tesoreria_crown_boveda_arqueo');
Route::get('caja/tesoreria-crown/boveda/tipos', 'Caja\TesoreriaCrownBovedaTipoController@index')->name('tesoreria_crown_boveda_tipo');
Route::get('caja/tesoreria-crown/boveda/tipos/listar/{formato}', 'Caja\TesoreriaCrownBovedaTipoController@listar')->name('listar_tesoreria_crown_boveda_tipo');
Route::get('caja/tesoreria-crown/boveda/tipo/crear', 'Caja\TesoreriaCrownBovedaTipoController@crear')->name('crear_tesoreria_crown_boveda_tipo');
Route::post('caja/tesoreria-crown/boveda/tipo', 'Caja\TesoreriaCrownBovedaTipoController@guardar')->name('guardar_tesoreria_crown_boveda_tipo');
Route::get('caja/tesoreria-crown/boveda/tipo/{id}/editar', 'Caja\TesoreriaCrownBovedaTipoController@editar')->name('editar_tesoreria_crown_boveda_tipo');
Route::put('caja/tesoreria-crown/boveda/tipo/{id}', 'Caja\TesoreriaCrownBovedaTipoController@actualizar')->name('actualizar_tesoreria_crown_boveda_tipo');
Route::delete('caja/tesoreria-crown/boveda/tipo/{id}', 'Caja\TesoreriaCrownBovedaTipoController@eliminar')->name('eliminar_tesoreria_crown_boveda_tipo');
Route::get('caja/tesoreria-crown/boveda/subtipos', 'Caja\TesoreriaCrownBovedaSubtipoController@index')->name('tesoreria_crown_boveda_subtipo');
Route::get('caja/tesoreria-crown/boveda/subtipos/listar/{formato}', 'Caja\TesoreriaCrownBovedaSubtipoController@listar')->name('listar_tesoreria_crown_boveda_subtipo');
Route::get('caja/tesoreria-crown/boveda/subtipo/crear', 'Caja\TesoreriaCrownBovedaSubtipoController@crear')->name('crear_tesoreria_crown_boveda_subtipo');
Route::post('caja/tesoreria-crown/boveda/subtipo', 'Caja\TesoreriaCrownBovedaSubtipoController@guardar')->name('guardar_tesoreria_crown_boveda_subtipo');
Route::get('caja/tesoreria-crown/boveda/subtipo/{id}/editar', 'Caja\TesoreriaCrownBovedaSubtipoController@editar')->name('editar_tesoreria_crown_boveda_subtipo');
Route::put('caja/tesoreria-crown/boveda/subtipo/{id}', 'Caja\TesoreriaCrownBovedaSubtipoController@actualizar')->name('actualizar_tesoreria_crown_boveda_subtipo');
Route::delete('caja/tesoreria-crown/boveda/subtipo/{id}', 'Caja\TesoreriaCrownBovedaSubtipoController@eliminar')->name('eliminar_tesoreria_crown_boveda_subtipo');
Route::get('caja/tesoreria-crown/boveda/crear', 'Caja\TesoreriaCrownBovedaController@formulario')->name('nueva_tesoreria_crown_boveda');
Route::post('caja/tesoreria-crown/boveda/consulta-tipo', 'Caja\TesoreriaCrownBovedaController@consultaTipo')->name('consulta_tipo_tesoreria_crown_boveda');
Route::get('caja/tesoreria-crown/boveda/resolver-tipo', 'Caja\TesoreriaCrownBovedaController@resolverTipoCodigo')->name('resolver_tipo_tesoreria_crown_boveda');
Route::post('caja/tesoreria-crown/boveda', 'Caja\TesoreriaCrownBovedaController@crear')->name('crear_tesoreria_crown_boveda');
Route::post('caja/tesoreria-crown/boveda/workbench/vista', 'Caja\TesoreriaCrownBovedaController@guardarVistaListado')->name('guardar_vista_tesoreria_crown_boveda');
Route::delete('caja/tesoreria-crown/boveda/workbench/vista/{id}', 'Caja\TesoreriaCrownBovedaController@eliminarVistaListado')->name('eliminar_vista_tesoreria_crown_boveda');
Route::post('caja/tesoreria-crown/boveda/workbench/columnas', 'Caja\TesoreriaCrownBovedaController@guardarColumnasListado')->name('guardar_columnas_tesoreria_crown_boveda');
Route::post('caja/tesoreria-crown/boveda/workbench/etiquetas', 'Caja\TesoreriaCrownBovedaController@guardarEtiquetasListado')->name('guardar_etiquetas_tesoreria_crown_boveda');
Route::post('caja/tesoreria-crown/boveda/workbench/preview', 'Caja\TesoreriaCrownBovedaController@previewWorkbench')->name('preview_tesoreria_crown_boveda');
Route::get('caja/tesoreria-crown/boveda/listar/{formato?}', 'Caja\TesoreriaCrownBovedaController@listar')->name('listar_tesoreria_crown_boveda');
Route::get('caja/tesoreria-crown/boveda/composicion-billete', 'Caja\TesoreriaCrownBovedaController@composicionBillete')->name('composicion_billete_tesoreria_crown_boveda');
Route::get('caja/tesoreria-crown/boveda/{id}/pdf', 'Caja\TesoreriaCrownBovedaController@imprimir')->name('pdf_tesoreria_crown_boveda');
Route::get('caja/tesoreria-crown/boveda/{id}', 'Caja\TesoreriaCrownBovedaController@editar')->name('editar_tesoreria_crown_boveda')->middleware('modo.consulta');
Route::post('caja/tesoreria-crown/boveda/{id}', 'Caja\TesoreriaCrownBovedaController@guardar')->name('guardar_tesoreria_crown_boveda');
Route::post('caja/tesoreria-crown/boveda/{id}/confirmar', 'Caja\TesoreriaCrownBovedaController@confirmar')->name('confirmar_tesoreria_crown_boveda');
Route::post('caja/tesoreria-crown/boveda/{id}/revertir', 'Caja\TesoreriaCrownBovedaController@revertir')->name('revertir_tesoreria_crown_boveda');
Route::post('caja/tesoreria-crown/boveda/{id}/revertir-borrador', 'Caja\TesoreriaCrownBovedaController@revertirBorrador')->name('revertir_borrador_tesoreria_crown_boveda');
Route::delete('caja/tesoreria-crown/boveda/{id}', 'Caja\TesoreriaCrownBovedaController@eliminar')->name('eliminar_tesoreria_crown_boveda');
Route::get('caja/tesoreria-crown/jornada/{jornada}/cajero/{cajero}/cierre', 'Caja\TesoreriaCrownCierreController@ver')->name('ver_tesoreria_crown_cierre');
Route::post('caja/tesoreria-crown/jornada/{jornada}/cajero/{cajero}/cierre', 'Caja\TesoreriaCrownCierreController@cerrar')->name('cerrar_tesoreria_crown_cierre');
Route::post('caja/tesoreria-crown/jornada/{jornada}/cajero/{cajero}/cierre/revisar', 'Caja\TesoreriaCrownCierreController@revisar')->name('revisar_tesoreria_crown_cierre');
Route::post('caja/tesoreria-crown/jornada/{jornada}/cajero/{cajero}/cierre/auditar', 'Caja\TesoreriaCrownCierreController@auditar')->name('auditar_tesoreria_crown_cierre');
Route::post('caja/tesoreria-crown/jornada/{jornada}/cajero/{cajero}/cierre/auditoria', 'Caja\TesoreriaCrownCierreController@firmarAuditoria')->name('firmar_auditoria_tesoreria_crown_cierre');
Route::post('caja/tesoreria-crown/jornada/{jornada}/cajero/{cajero}/cierre/reabrir', 'Caja\TesoreriaCrownCierreController@reabrir')->name('reabrir_tesoreria_crown_cierre');
Route::post('caja/tesoreria-crown/jornada/{jornada}/cajero/{cajero}/cierre/ajustar', 'Caja\TesoreriaCrownCierreController@ajustar')->name('ajustar_tesoreria_crown_cierre');
Route::get('caja/tesoreria-crown/jornada/cajeros/listar/{formato?}', 'Caja\TesoreriaCrownJornadaController@listarCajeros')->name('listar_cajeros_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/mesas/listar/{formato?}', 'Caja\TesoreriaCrownJornadaController@listarMesas')->name('listar_mesas_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/{id}/fill-credit', 'Caja\TesoreriaCrownJornadaController@fillCredit')->name('fill_credit_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/fill-credit/listar/{formato?}', 'Caja\TesoreriaCrownJornadaController@listarFillCredit')->name('listar_fill_credit_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/slot', 'Caja\TesoreriaCrownSlotController@index')->name('tesoreria_crown_slot');
Route::get('caja/tesoreria-crown/slot/listar/{formato?}', 'Caja\TesoreriaCrownSlotController@listar')->name('listar_tesoreria_crown_slot');
Route::get('caja/tesoreria-crown/slot/crear', 'Caja\TesoreriaCrownSlotController@formulario')->name('nueva_tesoreria_crown_slot');
Route::post('caja/tesoreria-crown/slot', 'Caja\TesoreriaCrownSlotController@crear')->name('crear_tesoreria_crown_slot');
Route::get('caja/tesoreria-crown/slot/{id}', 'Caja\TesoreriaCrownSlotController@editar')->name('editar_tesoreria_crown_slot');
Route::post('caja/tesoreria-crown/slot/{id}', 'Caja\TesoreriaCrownSlotController@guardar')->name('guardar_tesoreria_crown_slot');
Route::post('caja/tesoreria-crown/slot/{id}/confirmar', 'Caja\TesoreriaCrownSlotController@confirmar')->name('confirmar_tesoreria_crown_slot');
Route::post('caja/tesoreria-crown/slot/{id}/revertir-borrador', 'Caja\TesoreriaCrownSlotController@revertirBorrador')->name('revertir_borrador_tesoreria_crown_slot');
Route::delete('caja/tesoreria-crown/slot/{id}', 'Caja\TesoreriaCrownSlotController@eliminar')->name('eliminar_tesoreria_crown_slot');
Route::get('caja/tesoreria-crown/jornada/slots/listar/{formato?}', 'Caja\TesoreriaCrownJornadaController@listarSlots')->name('listar_slots_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/bingo/listar/{formato?}', 'Caja\TesoreriaCrownJornadaController@listarBingo')->name('listar_bingo_tesoreria_crown_jornada');
Route::post('caja/tesoreria-crown/jornada/{id}/bingo', 'Caja\TesoreriaCrownJornadaController@guardarBingo')->name('guardar_bingo_tesoreria_crown_jornada');
Route::post('caja/tesoreria-crown/jornada/{id}/bingo/eliminar', 'Caja\TesoreriaCrownJornadaController@eliminarBingo')->name('eliminar_bingo_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/poder', 'Caja\TesoreriaCrownPoderPublicoController@index')->name('tesoreria_crown_poder_publico');
Route::get('caja/tesoreria-crown/jornada/poder-publico/listar/{formato?}', 'Caja\TesoreriaCrownJornadaController@listarPoderPublico')->name('listar_poder_publico_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/anexo', 'Caja\TesoreriaCrownAnexo1Controller@index')->name('tesoreria_crown_anexo1');
Route::get('caja/tesoreria-crown/jornada/anexo/listar/{formato?}', 'Caja\TesoreriaCrownJornadaController@listarAnexo1')->name('listar_anexo1_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/anexo2/listar/{formato?}', 'Caja\TesoreriaCrownAnexoController@listarAnexo2')->name('listar_anexo2_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/rescajero/listar/{formato?}', 'Caja\TesoreriaCrownAnexoController@listarRescajero')->name('listar_rescajero_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/anexo3/listar/{formato?}', 'Caja\TesoreriaCrownAnexoController@listarAnexo3')->name('listar_anexo3_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/{id}/anexo3/auditoria', 'Caja\TesoreriaCrownAnexoController@auditoriaAnexo3')->name('auditoria_anexo3_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/{id}/rescajero/auditoria', 'Caja\TesoreriaCrownAnexoController@auditoriaRescajero')->name('auditoria_rescajero_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/anexo7/listar/{formato?}', 'Caja\TesoreriaCrownAnexoController@listarAnexo7')->name('listar_anexo7_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/anexo8/listar/{formato?}', 'Caja\TesoreriaCrownAnexoController@listarAnexo8')->name('listar_anexo8_tesoreria_crown_jornada');
Route::get('caja/tesoreria-crown/jornada/{id}', 'Caja\TesoreriaCrownJornadaController@ver')->name('ver_tesoreria_crown_jornada');

Route::get('caja/tesoreria-crown/movimiento', 'Caja\TesoreriaCrownComprobanteController@index')->name('tesoreria_crown_movimiento');
Route::post('caja/tesoreria-crown/movimiento/crear', 'Caja\TesoreriaCrownComprobanteController@crear')->name('crear_tesoreria_crown_movimiento');
Route::get('caja/tesoreria-crown/movimiento/listar/{formato?}', 'Caja\TesoreriaCrownComprobanteController@listar')->name('listar_tesoreria_crown_movimiento');
Route::post('caja/tesoreria-crown/movimiento/workbench/vista', 'Caja\TesoreriaCrownComprobanteController@guardarVistaListado')->name('guardar_vista_tesoreria_crown_movimiento');
Route::delete('caja/tesoreria-crown/movimiento/workbench/vista/{id}', 'Caja\TesoreriaCrownComprobanteController@eliminarVistaListado')->name('eliminar_vista_tesoreria_crown_movimiento');
Route::post('caja/tesoreria-crown/movimiento/workbench/columnas', 'Caja\TesoreriaCrownComprobanteController@guardarColumnasListado')->name('guardar_columnas_tesoreria_crown_movimiento');
Route::post('caja/tesoreria-crown/movimiento/workbench/etiquetas', 'Caja\TesoreriaCrownComprobanteController@guardarEtiquetasListado')->name('guardar_etiquetas_tesoreria_crown_movimiento');
Route::post('caja/tesoreria-crown/movimiento/workbench/preview', 'Caja\TesoreriaCrownComprobanteController@previewWorkbench')->name('preview_tesoreria_crown_movimiento');
Route::get('caja/tesoreria-crown/movimiento/{id}/pdf', 'Caja\TesoreriaCrownComprobanteController@imprimir')->name('pdf_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::post('caja/tesoreria-crown/movimiento/{id}/pxsol', 'Caja\TesoreriaCrownComprobanteController@traerPxsol')->name('pxsol_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::get('caja/tesoreria-crown/movimiento/{id}', 'Caja\TesoreriaCrownComprobanteController@editar')->name('editar_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::post('caja/tesoreria-crown/movimiento/{id}', 'Caja\TesoreriaCrownComprobanteController@guardar')->name('guardar_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::post('caja/tesoreria-crown/movimiento/{id}/pedir-firma', 'Caja\TesoreriaCrownComprobanteController@pasarAFirma')->name('firmar_pedir_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::post('caja/tesoreria-crown/movimiento/{id}/firmar', 'Caja\TesoreriaCrownComprobanteController@firmar')->name('firmar_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::post('caja/tesoreria-crown/movimiento/{id}/firmar-cajero', 'Caja\TesoreriaCrownComprobanteController@firmarCajero')->name('firmar_cajero_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::post('caja/tesoreria-crown/movimiento/{id}/firmar-ambas', 'Caja\TesoreriaCrownComprobanteController@firmarAmbas')->name('firmar_ambas_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::post('caja/tesoreria-crown/movimiento/{id}/blanquear-pin-cajero', 'Caja\TesoreriaCrownComprobanteController@blanquearPinCajero')->name('blanquear_pin_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::post('caja/tesoreria-crown/movimiento/{id}/cierre-fiscal-manual', 'Caja\TesoreriaCrownComprobanteController@cierreFiscalManual')->name('cierre_fiscal_manual_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::post('caja/tesoreria-crown/movimiento/{id}/volver-borrador', 'Caja\TesoreriaCrownComprobanteController@volverABorrador')->name('volver_borrador_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::post('caja/tesoreria-crown/movimiento/{id}/revertir-borrador', 'Caja\TesoreriaCrownComprobanteController@revertirBorrador')->name('revertir_borrador_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::delete('caja/tesoreria-crown/movimiento/{id}', 'Caja\TesoreriaCrownComprobanteController@eliminar')->name('eliminar_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::post('caja/tesoreria-crown/movimiento/{id}/vincular-cajero', 'Caja\TesoreriaCrownComprobanteController@vincularCajero')->name('vincular_cajero_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::post('caja/tesoreria-crown/movimiento/{id}/no-conforme', 'Caja\TesoreriaCrownComprobanteController@noConforme')->name('noconforme_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::post('caja/tesoreria-crown/movimiento/{id}/resolver-no-conforme', 'Caja\TesoreriaCrownComprobanteController@resolverNoConforme')->name('resolver_noconforme_tesoreria_crown_movimiento')->middleware('modo.consulta');
Route::post('caja/tesoreria-crown/movimiento/{id}/revertir', 'Caja\TesoreriaCrownComprobanteController@revertir')->name('revertir_tesoreria_crown_movimiento')->middleware('modo.consulta');

/*
 * Medio de pago (CRUD retirado): bookmarks / menú huérfano → usos de cuenta de caja
 */
Route::redirect('caja/mediopago', 'caja/usocuentacaja')->name('mediopago');

/*
 * Uso de medio de pago
 */
Route::get('caja/usocuentacaja', 'Caja\UsocuentacajaController@index')->name('consultar_usocuentacaja');
Route::get('caja/usocuentacaja/crear', 'Caja\UsocuentacajaController@crear')->name('crear_usocuentacaja');
Route::post('caja/usocuentacaja', 'Caja\UsocuentacajaController@guardar')->name('guardar_usocuentacaja');
Route::get('caja/usocuentacaja/{id}/editar', 'Caja\UsocuentacajaController@editar')->name('editar_usocuentacaja');
Route::put('caja/usocuentacaja/{id}', 'Caja\UsocuentacajaController@actualizar')->name('actualizar_usocuentacaja');
Route::delete('caja/usocuentacaja/{id}', 'Caja\UsocuentacajaController@eliminar')->name('eliminar_usocuentacaja');

/*
 * Canjes caja — generación de tickets + clientes VIP
 */
Route::get('caja/canjes/generacion', 'Caja\TicketCanjeCajaController@index')->name('ticket_canje_caja');
Route::get('caja/canjes/generacion/api/contexto', 'Caja\TicketCanjeCajaController@apiContexto')->name('api_ticket_canje_caja_contexto');
Route::post('caja/canjes/generacion/api/resolver-cliente', 'Caja\TicketCanjeCajaController@apiResolverCliente')->name('api_ticket_canje_caja_resolver_cliente');
Route::post('caja/canjes/generacion/api/preview', 'Caja\TicketCanjeCajaController@apiPreview')->name('api_ticket_canje_caja_preview');
Route::post('caja/canjes/generacion/api/emitir', 'Caja\TicketCanjeCajaController@apiEmitir')->name('api_ticket_canje_caja_emitir');
Route::post('caja/canjes/generacion/api/consulta-cliente-vip', 'Caja\TicketCanjeCajaController@consultaClienteVip')->name('api_ticket_canje_caja_consulta_vip');
Route::post('caja/canjes/generacion/{id}/reimprimir', 'Caja\TicketCanjeCajaController@apiReimprimir')->name('api_ticket_canje_caja_reimprimir');
Route::post('caja/canjes/generacion/{id}/anular', 'Caja\TicketCanjeCajaController@apiAnular')->name('api_ticket_canje_caja_anular');

Route::get('caja/canjes/informe', 'Caja\TicketCanjeCajaReporteController@index')->name('informe_ticket_canje_caja');
Route::get('caja/listar-informe-ticket-canje-caja/{formato}', 'Caja\TicketCanjeCajaReporteController@exportar')->name('listar_informe_ticket_canje_caja');

Route::get('caja/canjes/cliente-vip', 'Caja\ClienteVipCajaController@index')->name('consultar_cliente_vip_caja');
Route::get('caja/listaclientevipcaja/{formato?}/{busqueda?}', 'Caja\ClienteVipCajaController@listar')->name('lista_cliente_vip_caja');
Route::get('caja/canjes/cliente-vip/crear', 'Caja\ClienteVipCajaController@crear')->name('crear_cliente_vip_caja');
Route::post('caja/canjes/cliente-vip', 'Caja\ClienteVipCajaController@guardar')->name('guardar_cliente_vip_caja');
Route::post('caja/canjes/cliente-vip/sincronizar-anita', 'Caja\ClienteVipCajaController@sincronizarDesdeAnita')->name('sincronizar_cliente_vip_caja_anita');
Route::get('caja/canjes/cliente-vip/{id}/editar', 'Caja\ClienteVipCajaController@editar')->name('editar_cliente_vip_caja');
Route::put('caja/canjes/cliente-vip/{id}', 'Caja\ClienteVipCajaController@actualizar')->name('actualizar_cliente_vip_caja');
Route::delete('caja/canjes/cliente-vip/{id}', 'Caja\ClienteVipCajaController@eliminar')->name('eliminar_cliente_vip_caja');

/*
 * Estacionamiento — categorías (solo entorno AGG)
 */
Route::middleware('estacionamiento.habilitado')->group(function () {
    Route::get('caja/estacionamiento/categoria-automovil', 'Caja\Estacionamiento\CategoriaAutomovilController@index')->name('estacionamiento_categoria_automovil');
    Route::get('caja/lista-estacionamiento-categoria-automovil/{formato?}/{busqueda?}', 'Caja\Estacionamiento\CategoriaAutomovilController@listar')->name('lista_estacionamiento_categoria_automovil');
    Route::get('caja/estacionamiento/categoria-automovil/crear', 'Caja\Estacionamiento\CategoriaAutomovilController@crear')->name('crear_estacionamiento_categoria_automovil');
    Route::post('caja/estacionamiento/categoria-automovil', 'Caja\Estacionamiento\CategoriaAutomovilController@guardar')->name('guardar_estacionamiento_categoria_automovil');
    Route::get('caja/estacionamiento/categoria-automovil/{id}/editar', 'Caja\Estacionamiento\CategoriaAutomovilController@editar')->name('editar_estacionamiento_categoria_automovil');
    Route::put('caja/estacionamiento/categoria-automovil/{id}', 'Caja\Estacionamiento\CategoriaAutomovilController@actualizar')->name('actualizar_estacionamiento_categoria_automovil');
    Route::delete('caja/estacionamiento/categoria-automovil/{id}', 'Caja\Estacionamiento\CategoriaAutomovilController@eliminar')->name('eliminar_estacionamiento_categoria_automovil');

    Route::get('caja/estacionamiento/item', 'Caja\Estacionamiento\ItemEstacionamientoController@index')->name('estacionamiento_item');
    Route::get('caja/lista-estacionamiento-item/{formato?}/{busqueda?}', 'Caja\Estacionamiento\ItemEstacionamientoController@listar')->name('lista_estacionamiento_item');
    Route::get('caja/estacionamiento/item/crear', 'Caja\Estacionamiento\ItemEstacionamientoController@crear')->name('crear_estacionamiento_item');
    Route::post('caja/estacionamiento/item', 'Caja\Estacionamiento\ItemEstacionamientoController@guardar')->name('guardar_estacionamiento_item');
    Route::get('caja/estacionamiento/item/{id}/editar', 'Caja\Estacionamiento\ItemEstacionamientoController@editar')->name('editar_estacionamiento_item');
    Route::put('caja/estacionamiento/item/{id}', 'Caja\Estacionamiento\ItemEstacionamientoController@actualizar')->name('actualizar_estacionamiento_item');
    Route::delete('caja/estacionamiento/item/{id}', 'Caja\Estacionamiento\ItemEstacionamientoController@eliminar')->name('eliminar_estacionamiento_item');

    Route::get('caja/estacionamiento/lista-precio', 'Caja\Estacionamiento\ListaPrecioEstacionamientoController@index')->name('estacionamiento_lista_precio');
    Route::get('caja/lista-estacionamiento-lista-precio/{formato?}/{busqueda?}', 'Caja\Estacionamiento\ListaPrecioEstacionamientoController@listar')->name('lista_estacionamiento_lista_precio');
    Route::get('caja/estacionamiento/lista-precio/crear', 'Caja\Estacionamiento\ListaPrecioEstacionamientoController@crear')->name('crear_estacionamiento_lista_precio');
    Route::get('caja/estacionamiento/lista-precio/validar-cabecera', 'Caja\Estacionamiento\ListaPrecioEstacionamientoController@validarCabecera')->name('estacionamiento_lista_precio_validar_cabecera');
    Route::post('caja/estacionamiento/lista-precio', 'Caja\Estacionamiento\ListaPrecioEstacionamientoController@guardar')->name('guardar_estacionamiento_lista_precio');
    Route::get('caja/estacionamiento/lista-precio/{id}/editar', 'Caja\Estacionamiento\ListaPrecioEstacionamientoController@editar')->name('editar_estacionamiento_lista_precio');
    Route::put('caja/estacionamiento/lista-precio/{id}', 'Caja\Estacionamiento\ListaPrecioEstacionamientoController@actualizar')->name('actualizar_estacionamiento_lista_precio');
    Route::delete('caja/estacionamiento/lista-precio/{id}', 'Caja\Estacionamiento\ListaPrecioEstacionamientoController@eliminar')->name('eliminar_estacionamiento_lista_precio');
    Route::get('caja/estacionamiento/lista-precio/items-empresa/{empresaId}', 'Caja\Estacionamiento\ListaPrecioEstacionamientoController@itemsPorEmpresa')->name('estacionamiento_lista_precio_items_empresa');
    Route::get('caja/estacionamiento/lista-precio/{id}/historia-item/{itemId}', 'Caja\Estacionamiento\ListaPrecioEstacionamientoController@historiaItem')->name('estacionamiento_lista_precio_historia_item');

    Route::get('caja/estacionamiento/jornada', 'Caja\Estacionamiento\JornadaEstacionamientoController@index')->name('estacionamiento_jornada');
    Route::get('caja/estacionamiento/jornada/api/estado/{empresaId}', 'Caja\Estacionamiento\JornadaEstacionamientoController@apiEstado')->name('estacionamiento_jornada_api_estado');
    Route::post('caja/estacionamiento/jornada/api/abrir', 'Caja\Estacionamiento\JornadaEstacionamientoController@apiAbrir')->name('estacionamiento_jornada_api_abrir');
    Route::post('caja/estacionamiento/jornada/api/cerrar', 'Caja\Estacionamiento\JornadaEstacionamientoController@apiCerrar')->name('estacionamiento_jornada_api_cerrar');
    Route::post('caja/estacionamiento/jornada/api/eliminar', 'Caja\Estacionamiento\JornadaEstacionamientoController@apiEliminar')->name('estacionamiento_jornada_api_eliminar');
    Route::post('caja/estacionamiento/jornada/api/anular-cierre', 'Caja\Estacionamiento\JornadaEstacionamientoController@apiAnularCierre')->name('estacionamiento_jornada_api_anular_cierre');
    Route::get('caja/estacionamiento/jornada/{jornadaId}/comprobante-totales-z', 'Caja\Estacionamiento\JornadaEstacionamientoController@comprobanteTotalesZ')->name('estacionamiento_jornada_comprobante_totales_z');

    Route::get('caja/estacionamiento/turno', 'Caja\Estacionamiento\TurnoEstacionamientoController@index')->name('estacionamiento_turno');
    Route::get('caja/estacionamiento/turno/crear', 'Caja\Estacionamiento\TurnoEstacionamientoController@crear')->name('crear_estacionamiento_turno');
    Route::post('caja/estacionamiento/turno', 'Caja\Estacionamiento\TurnoEstacionamientoController@guardar')->name('guardar_estacionamiento_turno');
    Route::get('caja/estacionamiento/turno/{id}/editar', 'Caja\Estacionamiento\TurnoEstacionamientoController@editar')->name('editar_estacionamiento_turno');
    Route::put('caja/estacionamiento/turno/{id}', 'Caja\Estacionamiento\TurnoEstacionamientoController@actualizar')->name('actualizar_estacionamiento_turno');
    Route::delete('caja/estacionamiento/turno/{id}', 'Caja\Estacionamiento\TurnoEstacionamientoController@eliminar')->name('eliminar_estacionamiento_turno');

    Route::get('caja/estacionamiento/descuento', 'Caja\Estacionamiento\DescuentoEstacionamientoController@index')->name('estacionamiento_descuento');
    Route::get('caja/estacionamiento/descuento/crear', 'Caja\Estacionamiento\DescuentoEstacionamientoController@crear')->name('crear_estacionamiento_descuento');
    Route::post('caja/estacionamiento/descuento', 'Caja\Estacionamiento\DescuentoEstacionamientoController@guardar')->name('guardar_estacionamiento_descuento');
    Route::get('caja/estacionamiento/descuento/{id}/editar', 'Caja\Estacionamiento\DescuentoEstacionamientoController@editar')->name('editar_estacionamiento_descuento');
    Route::put('caja/estacionamiento/descuento/{id}', 'Caja\Estacionamiento\DescuentoEstacionamientoController@actualizar')->name('actualizar_estacionamiento_descuento');
    Route::delete('caja/estacionamiento/descuento/{id}', 'Caja\Estacionamiento\DescuentoEstacionamientoController@eliminar')->name('eliminar_estacionamiento_descuento');

    Route::get('caja/estacionamiento/configuracion-puntoventa', 'Caja\Estacionamiento\ConfiguracionPuntoventaEstacionamientoController@index')->name('consultar_configuracion_puntoventa_estacionamiento');
    Route::get('caja/estacionamiento/configuracion-puntoventa/crear', 'Caja\Estacionamiento\ConfiguracionPuntoventaEstacionamientoController@crear')->name('crear_configuracion_puntoventa_estacionamiento');
    Route::post('caja/estacionamiento/configuracion-puntoventa', 'Caja\Estacionamiento\ConfiguracionPuntoventaEstacionamientoController@guardar')->name('guardar_configuracion_puntoventa_estacionamiento');
    Route::get('caja/estacionamiento/configuracion-puntoventa/{id}/editar', 'Caja\Estacionamiento\ConfiguracionPuntoventaEstacionamientoController@editar')->name('editar_configuracion_puntoventa_estacionamiento');
    Route::put('caja/estacionamiento/configuracion-puntoventa/{id}', 'Caja\Estacionamiento\ConfiguracionPuntoventaEstacionamientoController@actualizar')->name('actualizar_configuracion_puntoventa_estacionamiento');
    Route::delete('caja/estacionamiento/configuracion-puntoventa/{id}', 'Caja\Estacionamiento\ConfiguracionPuntoventaEstacionamientoController@eliminar')->name('eliminar_configuracion_puntoventa_estacionamiento');
    Route::get('caja/estacionamiento/configuracion-puntoventa/api/selects-por-empresa/{empresaId}', 'Caja\Estacionamiento\ConfiguracionPuntoventaEstacionamientoController@apiSelectsPorEmpresa')->name('configuracion_puntoventa_estacionamiento_api_selects');

    Route::get('caja/estacionamiento/habilitacion-turno', 'Caja\Estacionamiento\HabilitacionTurnoEstacionamientoController@index')->name('estacionamiento_habilitacion_turno');
    Route::get('caja/estacionamiento/habilitacion-turno/api/estado', 'Caja\Estacionamiento\HabilitacionTurnoEstacionamientoController@apiEstado')->name('estacionamiento_habilitacion_turno_api_estado');
    Route::post('caja/estacionamiento/habilitacion-turno/api/habilitar', 'Caja\Estacionamiento\HabilitacionTurnoEstacionamientoController@apiHabilitar')->name('estacionamiento_habilitacion_turno_api_habilitar');
    Route::post('caja/estacionamiento/habilitacion-turno/api/actualizar-monto-habilitacion', 'Caja\Estacionamiento\HabilitacionTurnoEstacionamientoController@apiActualizarMontoHabilitacion')->name('estacionamiento_habilitacion_turno_api_actualizar_monto_habilitacion');
    Route::post('caja/estacionamiento/habilitacion-turno/api/cierre-parcial', 'Caja\Estacionamiento\HabilitacionTurnoEstacionamientoController@apiCierreParcial')->name('estacionamiento_habilitacion_turno_api_cierre_parcial');
    Route::post('caja/estacionamiento/habilitacion-turno/api/cerrar', 'Caja\Estacionamiento\HabilitacionTurnoEstacionamientoController@apiCerrar')->name('estacionamiento_habilitacion_turno_api_cerrar');
    Route::post('caja/estacionamiento/habilitacion-turno/api/anular-cierre', 'Caja\Estacionamiento\HabilitacionTurnoEstacionamientoController@apiAnularCierre')->name('estacionamiento_habilitacion_turno_api_anular_cierre');
    Route::get('caja/estacionamiento/habilitacion-turno/api/conciliacion-turno', 'Caja\Estacionamiento\HabilitacionTurnoEstacionamientoController@apiConciliacionTurno')->name('estacionamiento_habilitacion_turno_api_conciliacion_turno');
    Route::get('caja/estacionamiento/habilitacion-turno/api/conciliacion-medio', 'Caja\Estacionamiento\HabilitacionTurnoEstacionamientoController@apiConciliacionMedio')->name('estacionamiento_habilitacion_turno_api_conciliacion_medio');
    Route::get('caja/estacionamiento/habilitacion-turno/api/conciliacion-notas-credito', 'Caja\Estacionamiento\HabilitacionTurnoEstacionamientoController@apiConciliacionNotasCredito')->name('estacionamiento_habilitacion_turno_api_conciliacion_notas_credito');
    Route::get('caja/estacionamiento/habilitacion-turno/api/conciliacion-invitaciones', 'Caja\Estacionamiento\HabilitacionTurnoEstacionamientoController@apiConciliacionInvitaciones')->name('estacionamiento_habilitacion_turno_api_conciliacion_invitaciones');

    Route::get('caja/estacionamiento/saneamiento-turno', 'Caja\Estacionamiento\EstacionamientoSaneamientoTurnoController@index')->name('estacionamiento_saneamiento_turno');
    Route::get('caja/estacionamiento/saneamiento-turno/api/diagnostico', 'Caja\Estacionamiento\EstacionamientoSaneamientoTurnoController@apiDiagnostico')->name('estacionamiento_saneamiento_turno_api_diagnostico');
    Route::post('caja/estacionamiento/saneamiento-turno/api/extender-cierre', 'Caja\Estacionamiento\EstacionamientoSaneamientoTurnoController@apiExtenderCierre')->name('estacionamiento_saneamiento_turno_api_extender_cierre');
    Route::post('caja/estacionamiento/saneamiento-turno/api/crear-retroactivo', 'Caja\Estacionamiento\EstacionamientoSaneamientoTurnoController@apiCrearRetroactivo')->name('estacionamiento_saneamiento_turno_api_crear_retroactivo');
    Route::post('caja/estacionamiento/saneamiento-turno/api/cerrar-turno-remoto', 'Caja\Estacionamiento\EstacionamientoSaneamientoTurnoController@apiCerrarTurnoRemoto')->name('estacionamiento_saneamiento_turno_api_cerrar_turno_remoto');
    Route::post('caja/estacionamiento/saneamiento-turno/api/recalcular-totales', 'Caja\Estacionamiento\EstacionamientoSaneamientoTurnoController@apiRecalcularTotales')->name('estacionamiento_saneamiento_turno_api_recalcular_totales');
    Route::post('caja/estacionamiento/saneamiento-turno/api/cerrar-cuentas-pendientes', 'Caja\Estacionamiento\EstacionamientoSaneamientoTurnoController@apiCerrarCuentasPendientes')->name('estacionamiento_saneamiento_turno_api_cerrar_cuentas');
    Route::post('caja/estacionamiento/saneamiento-turno/api/anular-tickets-pendientes', 'Caja\Estacionamiento\EstacionamientoSaneamientoTurnoController@apiAnularTicketsPendientes')->name('estacionamiento_saneamiento_turno_api_anular_tickets');
    Route::get('caja/estacionamiento/saneamiento-turno/informe-pdf', 'Caja\Estacionamiento\EstacionamientoSaneamientoTurnoController@informePdf')->name('estacionamiento_saneamiento_turno_informe_pdf');

    Route::get('caja/estacionamiento/cierres-turno', 'Caja\Estacionamiento\CierreTurnoEstacionamientoController@index')->name('estacionamiento_cierres_turno')->middleware('modo.consulta');
    Route::get('caja/lista-estacionamiento-cierres-turno/{formato}', 'Caja\Estacionamiento\CierreTurnoEstacionamientoController@exportar')->name('listar_estacionamiento_cierres_turno');
    Route::get('caja/estacionamiento/cierres-turno/parcial/{id}/comprobante', 'Caja\Estacionamiento\CierreTurnoEstacionamientoController@comprobanteParcial')->name('estacionamiento_cierre_turno_comprobante_parcial');
    Route::get('caja/estacionamiento/cierres-turno/cierre/{id}/comprobante', 'Caja\Estacionamiento\CierreTurnoEstacionamientoController@comprobanteCierre')->name('estacionamiento_cierre_turno_comprobante_cierre');
    Route::get('caja/estacionamiento/cierres-turno/cierre/{id}/ver', 'Caja\Estacionamiento\CierreTurnoEstacionamientoController@verCierre')->name('estacionamiento_cierre_turno_ver')->middleware('modo.consulta');
    Route::get('caja/estacionamiento/cierres-turno/api/comprobantes', 'Caja\Estacionamiento\CierreTurnoEstacionamientoController@apiComprobantes')->name('estacionamiento_cierres_turno_api_comprobantes');

    Route::get('caja/estacionamiento/facturas-dia', 'Caja\Estacionamiento\EstacionamientoFacturasDiaController@index')->name('estacionamiento_facturas_dia')->middleware('modo.consulta');
    Route::get('caja/lista-estacionamiento-facturas-dia/{formato}', 'Caja\Estacionamiento\EstacionamientoFacturasDiaController@exportar')->name('listar_estacionamiento_facturas_dia');
    Route::get('caja/estacionamiento/facturas-dia/{ventaId}/ver', 'Caja\Estacionamiento\EstacionamientoFacturasDiaController@ver')->name('estacionamiento_facturas_dia_ver')->middleware('modo.consulta');
    Route::post('caja/estacionamiento/facturas-dia/{ventaId}/generar-nota-credito', 'Caja\Estacionamiento\EstacionamientoFacturasDiaController@generarNotaCredito')->name('estacionamiento_facturas_dia_generar_nota_credito');
    Route::post('caja/estacionamiento/facturas-dia/{ventaId}/reimprimir-ticket', 'Caja\Estacionamiento\EstacionamientoFacturasDiaController@reimprimirTicket')->name('estacionamiento_facturas_dia_reimprimir_ticket');
    Route::get('caja/estacionamiento/facturas-dia/{ventaId}/medios-pago', 'Caja\Estacionamiento\EstacionamientoFacturasDiaController@apiMediosPagoCambio')->name('estacionamiento_facturas_dia_medios_pago');
    Route::get('caja/estacionamiento/facturas-dia/{ventaId}/cuentacaja-por-codigo/{codigo}', 'Caja\Estacionamiento\EstacionamientoFacturasDiaController@apiCuentacajaPorCodigo')->name('estacionamiento_facturas_dia_cuentacaja_por_codigo');
    Route::put('caja/estacionamiento/facturas-dia/{ventaId}/medios-pago', 'Caja\Estacionamiento\EstacionamientoFacturasDiaController@actualizarMediosPago')->name('estacionamiento_facturas_dia_actualizar_medios_pago');

    Route::get('caja/estacionamiento/proceso-facturacion', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@index')->name('estacionamiento_proceso_facturacion');
    Route::get('caja/estacionamiento/descuento/leer/{codigo}', 'Caja\Estacionamiento\DescuentoEstacionamientoController@leeUnDescuentoPorCodigo')->name('leer_descuento_estacionamiento');
    Route::post('caja/estacionamiento/descuento/consultadescuento', 'Caja\Estacionamiento\DescuentoEstacionamientoController@consultaDescuento')->name('consulta_descuento_estacionamiento');

    Route::prefix('caja/estacionamiento/api')->group(function () {
        Route::get('config', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiConfig')->name('estacionamiento_api_config');
        Route::get('cuenta-activa', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiCuentaActiva')->name('estacionamiento_api_cuenta_activa');
        Route::get('categorias', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiCategorias')->name('estacionamiento_api_categorias');
        Route::get('items-catalogo', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiItemsCatalogo')->name('estacionamiento_api_items_catalogo');
        Route::get('item/{id}', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiItemPorId')->name('estacionamiento_api_item');
        Route::get('descuentos', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiDescuentos')->name('estacionamiento_api_descuentos');
        Route::get('descuento-por-codigo/{codigo}', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiDescuentoPorCodigo')->name('estacionamiento_api_descuento_por_codigo');
        Route::get('cuentas-caja', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiCuentasCaja')->name('estacionamiento_api_cuentas_caja');
        Route::get('cuentacaja-por-codigo/{codigo}', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiCuentacajaPorCodigo')->name('estacionamiento_api_cuentacaja_por_codigo');
        Route::get('monedas', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiMonedas')->name('estacionamiento_api_monedas');
        Route::get('cotizacion', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiCotizacion')->name('estacionamiento_api_cotizacion');
        Route::patch('cuenta/{id}', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiActualizarCuenta')->name('estacionamiento_api_actualizar_cuenta');
        Route::post('cuenta/{id}/linea', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiAgregarLinea')->name('estacionamiento_api_agregar_linea');
        Route::patch('cuenta/{cuentaId}/linea/{lineaId}', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiActualizarCantidadLinea')->name('estacionamiento_api_actualizar_cantidad_linea');
        Route::delete('cuenta/{cuentaId}/linea/{lineaId}', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiEliminarLinea')->name('estacionamiento_api_eliminar_linea');
        Route::post('validar-emision', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiValidarEmision')->name('estacionamiento_api_validar_emision');
        Route::post('emitir-factura', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiEmitirFactura')->name('estacionamiento_api_emitir_factura');
        Route::post('cerrar-cuenta/{id}', 'Caja\Estacionamiento\EstacionamientoProcesoFacturacionController@apiCerrarCuenta')->name('estacionamiento_api_cerrar_cuenta');
    });
});

/*
 * Bingo — cartones, conceptos de rendición (módulo Caja)
 */
Route::middleware('bingo.habilitado')->group(function () {
    Route::get('caja/bingo/carton', 'Caja\Bingo\BingoCartonController@index')->name('bingo_carton');
    Route::get('caja/lista-bingo-carton/{formato?}/{busqueda?}', 'Caja\Bingo\BingoCartonController@listar')->name('lista_bingo_carton');
    Route::get('caja/bingo/carton/crear', 'Caja\Bingo\BingoCartonController@crear')->name('crear_bingo_carton');
    Route::post('caja/bingo/carton', 'Caja\Bingo\BingoCartonController@guardar')->name('guardar_bingo_carton');
    Route::get('caja/bingo/carton/{id}/editar', 'Caja\Bingo\BingoCartonController@editar')->name('editar_bingo_carton');
    Route::put('caja/bingo/carton/{id}', 'Caja\Bingo\BingoCartonController@actualizar')->name('actualizar_bingo_carton');
    Route::delete('caja/bingo/carton/{id}', 'Caja\Bingo\BingoCartonController@eliminar')->name('eliminar_bingo_carton');

    // Flash Crown (directivos) — solo útil en EMPRESA=CROWN
    Route::get('caja/flash-crown', 'Caja\Flash\FlashCrownController@index')->name('flash_crown');
    Route::get('caja/lista-flash-crown/{formato?}', 'Caja\Flash\FlashCrownController@listar')->name('lista_flash_crown');
    Route::get('caja/flash-crown/reporte', 'Caja\Flash\FlashCrownReporteController@index')->name('flash_reporte_crown');
    Route::post('caja/flash-crown/reporte/enviar', 'Caja\Flash\FlashCrownReporteController@enviar')->name('enviar_flash_reporte_crown');
    Route::post('caja/flash-crown/reporte/destinatarios', 'Caja\Flash\FlashCrownReporteController@guardarDestinatarios')->name('guardar_destinatarios_flash_reporte_crown');
    Route::get('caja/flash-crown/reporte/excel', 'Caja\Flash\FlashCrownReporteController@exportarInforme')->name('exportar_informe_flash_reporte_crown');
    Route::get('caja/flash-crown/reporte/exportar', 'Caja\Flash\FlashCrownReporteController@exportar')->name('exportar_flash_reporte_crown');
    Route::post('caja/flash-crown/reporte/suscripciones', 'Caja\Flash\FlashCrownReporteController@guardarSuscripcion')->name('guardar_suscripcion_flash_reporte_crown');
    Route::put('caja/flash-crown/reporte/suscripciones/{id}', 'Caja\Flash\FlashCrownReporteController@actualizarSuscripcion')->name('actualizar_suscripcion_flash_reporte_crown');
    Route::delete('caja/flash-crown/reporte/suscripciones/{id}', 'Caja\Flash\FlashCrownReporteController@eliminarSuscripcion')->name('eliminar_suscripcion_flash_reporte_crown');
    Route::post('caja/flash-crown/reporte/suscripciones/{id}/probar', 'Caja\Flash\FlashCrownReporteController@probarSuscripcion')->name('probar_suscripcion_flash_reporte_crown');
    Route::get('caja/flash-crown/{id}/editar', 'Caja\Flash\FlashCrownController@editar')->name('editar_flash_crown');
    Route::put('caja/flash-crown/{id}', 'Caja\Flash\FlashCrownController@actualizar')->name('actualizar_flash_crown');
    Route::post('caja/flash-crown/{id}/recalcular', 'Caja\Flash\FlashCrownController@recalcular')->name('recalcular_flash_crown');
    Route::post('caja/flash-crown/{id}/validar', 'Caja\Flash\FlashCrownController@validar')->name('validar_flash_crown');
    Route::post('caja/flash-crown/{id}/quitar-validacion', 'Caja\Flash\FlashCrownController@quitarValidacion')->name('quitar_validacion_flash_crown');

    Route::get('caja/flash', 'Caja\Flash\FlashCajaController@index')->name('flash_caja');
    Route::get('caja/lista-flash-caja/{formato?}/{busqueda?}', 'Caja\Flash\FlashCajaController@listar')->name('lista_flash_caja');
    Route::get('caja/flash/reporte-historico', 'Caja\Flash\FlashCajaController@reporteHistorico')->name('flash_caja_reporte_historico');
    Route::get('caja/flash/listar-reporte-historico/{formato?}', 'Caja\Flash\FlashCajaController@exportarReporteHistorico')->name('listar_flash_caja_reporte_historico');

    Route::get('caja/flash/reporte', 'Caja\Flash\FlashReporteAggController@index')->name('flash_reporte_agg');
    Route::get('caja/flash/reporte/exportar', 'Caja\Flash\FlashReporteAggController@exportar')->name('exportar_flash_reporte_agg');
    Route::post('caja/flash/reporte/suscripciones', 'Caja\Flash\FlashReporteAggController@guardarSuscripcion')->name('guardar_suscripcion_flash_reporte_agg');
    Route::put('caja/flash/reporte/suscripciones/{id}', 'Caja\Flash\FlashReporteAggController@actualizarSuscripcion')->name('actualizar_suscripcion_flash_reporte_agg');
    Route::delete('caja/flash/reporte/suscripciones/{id}', 'Caja\Flash\FlashReporteAggController@eliminarSuscripcion')->name('eliminar_suscripcion_flash_reporte_agg');
    Route::post('caja/flash/reporte/suscripciones/{id}/probar', 'Caja\Flash\FlashReporteAggController@probarSuscripcion')->name('probar_suscripcion_flash_reporte_agg');

    Route::get('caja/flash/parametro', 'Caja\Flash\FlashParametroController@index')->name('flash_parametro');
    Route::get('caja/lista-flash-parametro/{formato?}/{busqueda?}', 'Caja\Flash\FlashParametroController@listar')->name('lista_flash_parametro');
    Route::get('caja/flash/parametro/crear', 'Caja\Flash\FlashParametroController@crear')->name('crear_flash_parametro');
    Route::post('caja/flash/parametro', 'Caja\Flash\FlashParametroController@guardar')->name('guardar_flash_parametro');
    Route::get('caja/flash/parametro/api/dias-periodo', 'Caja\Flash\FlashParametroController@apiDiasPeriodo')->name('flash_parametro_api_dias');
    Route::get('caja/flash/parametro/{id}/editar', 'Caja\Flash\FlashParametroController@editar')->name('editar_flash_parametro');
    Route::put('caja/flash/parametro/{id}', 'Caja\Flash\FlashParametroController@actualizar')->name('actualizar_flash_parametro');
    Route::delete('caja/flash/parametro/{id}', 'Caja\Flash\FlashParametroController@eliminar')->name('eliminar_flash_parametro');

    Route::get('caja/flash/crear', 'Caja\Flash\FlashCajaController@crear')->name('crear_flash_caja');
    Route::post('caja/flash', 'Caja\Flash\FlashCajaController@guardar')->name('guardar_flash_caja');
    Route::post('caja/flash/api/calcular', 'Caja\Flash\FlashCajaController@apiCalcular')->name('flash_caja_api_calcular');
    Route::post('caja/flash/api/origen-total', 'Caja\Flash\FlashCajaController@apiOrigenTotal')->name('flash_caja_api_origen_total');
    Route::post('caja/flash/api/estado-ayb-waitry', 'Caja\Flash\FlashCajaController@apiEstadoAybWaitry')->name('flash_caja_api_estado_ayb_waitry');
    Route::get('caja/flash/api/desglose-wigos-excel', 'Caja\Flash\FlashCajaController@exportarDesgloseWigos')->name('flash_caja_desglose_wigos_excel');
    Route::get('caja/flash/{id}/editar', 'Caja\Flash\FlashCajaController@editar')->name('editar_flash_caja');
    Route::post('caja/flash/{id}/validar', 'Caja\Flash\FlashCajaController@validar')->name('validar_flash_caja');
    Route::post('caja/flash/{id}/quitar-validacion', 'Caja\Flash\FlashCajaController@quitarValidacion')->name('quitar_validacion_flash_caja');
    Route::post('caja/flash/{id}/solicitar-modificacion', 'Caja\Flash\FlashCajaController@solicitarModificacion')->name('solicitar_modificacion_flash_caja');
    Route::get('caja/flash/modificacion/{id}/habilitar', 'Caja\Flash\FlashCajaController@habilitarModificacion')
        ->middleware('auth')
        ->name('habilitar_flash_caja_modificacion');
    Route::put('caja/flash/{id}', 'Caja\Flash\FlashCajaController@actualizar')->name('actualizar_flash_caja');
    Route::delete('caja/flash/{id}', 'Caja\Flash\FlashCajaController@eliminar')->name('eliminar_flash_caja');
    Route::get('caja/flash/{id}/reporte/{formato?}', 'Caja\Flash\FlashCajaController@reporte')->name('flash_caja_reporte');

    Route::get('caja/apertura-gasto', 'Caja\AperturaGastoController@index')->name('apertura_gasto');
    Route::get('caja/lista-apertura-gasto/{formato?}/{busqueda?}', 'Caja\AperturaGastoController@listar')->name('lista_apertura_gasto');
    Route::get('caja/apertura-gasto/crear', 'Caja\AperturaGastoController@crear')->name('crear_apertura_gasto');
    Route::post('caja/apertura-gasto', 'Caja\AperturaGastoController@guardar')->name('guardar_apertura_gasto');
    Route::get('caja/apertura-gasto/replicar-cuentas/{empresa_id}/{cuentacontable_id}', 'Caja\AperturaGastoController@replicarCuentasPorEmpresa')
        ->name('replicar_cuentas_apertura_gasto');
    Route::get('caja/apertura-gasto/{id}/editar', 'Caja\AperturaGastoController@editar')->name('editar_apertura_gasto');
    Route::put('caja/apertura-gasto/{id}', 'Caja\AperturaGastoController@actualizar')->name('actualizar_apertura_gasto');
    Route::delete('caja/apertura-gasto/{id}', 'Caja\AperturaGastoController@eliminar')->name('eliminar_apertura_gasto');

    Route::get('caja/concepto-perdida', 'Caja\ConceptoPerdidaController@index')->name('concepto_perdida');
    Route::get('caja/lista-concepto-perdida/{formato?}/{busqueda?}', 'Caja\ConceptoPerdidaController@listar')->name('lista_concepto_perdida');
    Route::get('caja/concepto-perdida/crear', 'Caja\ConceptoPerdidaController@crear')->name('crear_concepto_perdida');
    Route::post('caja/concepto-perdida', 'Caja\ConceptoPerdidaController@guardar')->name('guardar_concepto_perdida');
    Route::get('caja/concepto-perdida/{id}/editar', 'Caja\ConceptoPerdidaController@editar')->name('editar_concepto_perdida');
    Route::put('caja/concepto-perdida/{id}', 'Caja\ConceptoPerdidaController@actualizar')->name('actualizar_concepto_perdida');
    Route::delete('caja/concepto-perdida/{id}', 'Caja\ConceptoPerdidaController@eliminar')->name('eliminar_concepto_perdida');

    Route::get('caja/imputacion-perdida', 'Caja\ImputacionPerdidaController@index')->name('imputacion_perdida');
    Route::get('caja/lista-imputacion-perdida/{formato?}/{busqueda?}', 'Caja\ImputacionPerdidaController@listar')->name('lista_imputacion_perdida');
    Route::get('caja/imputacion-perdida/crear', 'Caja\ImputacionPerdidaController@crear')->name('crear_imputacion_perdida');
    Route::post('caja/imputacion-perdida', 'Caja\ImputacionPerdidaController@guardar')->name('guardar_imputacion_perdida');
    Route::get('caja/imputacion-perdida/replicar-cuentas/{empresa_id}/{cuentacontable_id}', 'Caja\ImputacionPerdidaController@replicarCuentasPorEmpresa')
        ->name('replicar_cuentas_imputacion_perdida');
    Route::get('caja/imputacion-perdida/{id}/editar', 'Caja\ImputacionPerdidaController@editar')->name('editar_imputacion_perdida');
    Route::put('caja/imputacion-perdida/{id}', 'Caja\ImputacionPerdidaController@actualizar')->name('actualizar_imputacion_perdida');
    Route::delete('caja/imputacion-perdida/{id}', 'Caja\ImputacionPerdidaController@eliminar')->name('eliminar_imputacion_perdida');

    Route::get('caja/perdida-personal', 'Caja\PerdidaPersonalController@index')->name('perdida_personal');
    Route::get('caja/lista-perdida-personal/{formato?}/{busqueda?}', 'Caja\PerdidaPersonalController@listar')->name('lista_perdida_personal');
    Route::get('caja/perdida-personal/crear', 'Caja\PerdidaPersonalController@crear')->name('crear_perdida_personal');
    Route::post('caja/perdida-personal', 'Caja\PerdidaPersonalController@guardar')->name('guardar_perdida_personal');
    Route::get('caja/perdida-personal/catalogos/consulta', 'Caja\PerdidaPersonalController@consultarCatalogo')
        ->name('consultar_catalogo_perdida_personal');
    Route::get('caja/perdida-personal/catalogos/resolver', 'Caja\PerdidaPersonalController@resolverCatalogo')
        ->name('resolver_catalogo_perdida_personal');
    Route::get('caja/perdida-personal/{id}/editar', 'Caja\PerdidaPersonalController@editar')->name('editar_perdida_personal');
    Route::get('caja/perdida-personal/{id}/imprimir-pdf', 'Caja\PerdidaPersonalController@imprimirPdf')
        ->name('imprimir_pdf_perdida_personal');
    Route::put('caja/perdida-personal/{id}', 'Caja\PerdidaPersonalController@actualizar')->name('actualizar_perdida_personal');
    Route::delete('caja/perdida-personal/{id}', 'Caja\PerdidaPersonalController@eliminar')->name('eliminar_perdida_personal');

    Route::get('caja/perdida-personal-reporte', 'Caja\PerdidaPersonalReporteController@index')->name('perdida_personal_reporte');
    Route::get('caja/listar-perdida-personal-reporte/{formato}', 'Caja\PerdidaPersonalReporteController@exportar')
        ->name('listar_perdida_personal_reporte');

    Route::get('caja/rendicion-maquina', 'Caja\RendicionMaquinaController@index')->name('rendicion_maquina');
    Route::get('caja/lista-rendicion-maquina/{formato?}/{busqueda?}', 'Caja\RendicionMaquinaController@listar')->name('lista_rendicion_maquina');
    Route::get('caja/rendicion-maquina/crear', 'Caja\RendicionMaquinaController@crear')->name('crear_rendicion_maquina');
    Route::get('caja/rendicion-maquina/{id}/imprimir', 'Caja\RendicionMaquinaController@imprimir')->name('imprimir_rendicion_maquina');
    Route::get('caja/rendicion-maquina/{id}/excel', 'Caja\RendicionMaquinaController@excel')->name('excel_rendicion_maquina');
    Route::get('caja/rendicion-maquina/{id}/editar', 'Caja\RendicionMaquinaController@editar')->name('editar_rendicion_maquina')->middleware('modo.consulta');
    Route::post('caja/rendicion-maquina/api/calcular', 'Caja\RendicionMaquinaController@apiCalcular')->name('rendicion_maquina_api_calcular');
    Route::post('caja/rendicion-maquina/api/guardar', 'Caja\RendicionMaquinaController@apiGuardar')->name('rendicion_maquina_api_guardar');
    Route::post('caja/rendicion-maquina/api/traer-wigos', 'Caja\RendicionMaquinaController@apiTraerWigos')->name('rendicion_maquina_api_traer_wigos');
    Route::post('caja/rendicion-maquina/api/lineas-empresa', 'Caja\RendicionMaquinaController@apiLineasEmpresa')->name('rendicion_maquina_api_lineas_empresa');
    Route::post('caja/rendicion-maquina/api/win-online', 'Caja\RendicionMaquinaController@apiWinOnline')->name('rendicion_maquina_api_win_online');
    Route::match(['get', 'post'], 'caja/rendicion-maquina/api/ajustes', 'Caja\RendicionMaquinaController@apiAjustes')->name('rendicion_maquina_api_ajustes');
    Route::delete('caja/rendicion-maquina/{id}', 'Caja\RendicionMaquinaController@eliminar')->name('eliminar_rendicion_maquina');

    Route::get('caja/posicion-financiera', 'Caja\PosicionFinancieraController@index')->name('posicion_financiera');
    Route::get('caja/listar-posicion-financiera/{formato}', 'Caja\PosicionFinancieraController@exportar')->name('listar_posicion_financiera');
    Route::get('caja/posicion-financiera/auditoria', 'Caja\PosicionFinancieraController@auditoria')->name('posicion_financiera_auditoria');
    Route::get('caja/posicion-financiera/orden-conceptos', 'Caja\PosicionFinancieraController@ordenConceptos')->name('posicion_financiera_orden_conceptos');
    Route::post('caja/posicion-financiera/orden-conceptos', 'Caja\PosicionFinancieraController@guardarOrdenConceptos')->name('posicion_financiera_guardar_orden_conceptos');
    Route::post('caja/posicion-financiera/orden-conceptos/biyemas', 'Caja\PosicionFinancieraController@aplicarOrdenBiyemas')->name('posicion_financiera_aplicar_orden_biyemas');
    Route::post('caja/posicion-financiera/confirmar-saldo', 'Caja\PosicionFinancieraController@confirmarSaldo')->name('posicion_financiera_confirmar_saldo');
    Route::delete('caja/posicion-financiera/saldo/{id}', 'Caja\PosicionFinancieraController@anularSaldo')->name('posicion_financiera_anular_saldo');

    Route::get('caja/posicion-bancaria-diaria', 'Caja\PosicionBancariaDiariaController@index')->name('posicion_bancaria_diaria');
    Route::get('caja/posicion-bancaria-diaria/exportar', 'Caja\PosicionBancariaDiariaController@exportar')->name('posicion_bancaria_diaria_exportar');

    Route::get('finanzas/movimiento-precarga', 'Finanzas\MovimientoPrecargaController@index')->name('finanza_movimiento_precarga');
    Route::get('finanzas/lista-movimiento-precarga/{formato}', 'Finanzas\MovimientoPrecargaController@listar')->name('lista_finanza_movimiento_precarga');
    Route::get('finanzas/movimiento-precarga/crear', 'Finanzas\MovimientoPrecargaController@crear')->name('crear_finanza_movimiento_precarga');
    Route::post('finanzas/movimiento-precarga', 'Finanzas\MovimientoPrecargaController@guardar')->name('guardar_finanza_movimiento_precarga');
    Route::get('finanzas/movimiento-precarga/impacto', 'Finanzas\MovimientoPrecargaController@impacto')->name('impacto_finanza_movimiento_precarga');
    Route::get('finanzas/movimiento-precarga/cuenta/{id}', 'Finanzas\MovimientoPrecargaController@cuenta')->name('cuenta_finanza_movimiento_precarga');
    Route::get('finanzas/movimiento-precarga/{id}/editar', 'Finanzas\MovimientoPrecargaController@editar')->name('editar_finanza_movimiento_precarga')->middleware('modo.consulta');
    Route::put('finanzas/movimiento-precarga/{id}', 'Finanzas\MovimientoPrecargaController@actualizar')->name('actualizar_finanza_movimiento_precarga')->middleware('modo.consulta');
    Route::delete('finanzas/movimiento-precarga/{id}', 'Finanzas\MovimientoPrecargaController@eliminar')->name('eliminar_finanza_movimiento_precarga');
    Route::get('finanzas/movimiento-precarga/{id}/contabilizar', 'Finanzas\MovimientoPrecargaController@contabilizar')->name('contabilizar_finanza_movimiento_precarga');
    Route::post('finanzas/movimiento-precarga/{id}/convertir', 'Finanzas\MovimientoPrecargaController@convertir')->name('convertir_finanza_movimiento_precarga');

    Route::get('caja/cotizacion-tesoreria', 'Caja\CotizacionTesoreriaController@index')->name('cotizacion_tesoreria');
    Route::get('caja/lista-cotizacion-tesoreria/{formato?}/{busqueda?}', 'Caja\CotizacionTesoreriaController@listar')->name('lista_cotizacion_tesoreria');
    Route::get('caja/cotizacion-tesoreria/crear', 'Caja\CotizacionTesoreriaController@crear')->name('crear_cotizacion_tesoreria');
    Route::post('caja/cotizacion-tesoreria/sincronizar-anita', 'Caja\CotizacionTesoreriaController@sincronizarDesdeAnita')->name('sincronizar_cotizacion_tesoreria_anita');
    Route::post('caja/cotizacion-tesoreria', 'Caja\CotizacionTesoreriaController@guardar')->name('guardar_cotizacion_tesoreria');
    Route::get('caja/cotizacion-tesoreria/{id}/editar', 'Caja\CotizacionTesoreriaController@editar')->name('editar_cotizacion_tesoreria');
    Route::put('caja/cotizacion-tesoreria/{id}', 'Caja\CotizacionTesoreriaController@actualizar')->name('actualizar_cotizacion_tesoreria');
    Route::delete('caja/cotizacion-tesoreria/{id}', 'Caja\CotizacionTesoreriaController@eliminar')->name('eliminar_cotizacion_tesoreria');

    Route::get('caja/bingo/concepto-rendicion', 'Caja\Bingo\BingoConceptoRendicionController@index')->name('bingo_concepto_rendicion');
    Route::get('caja/lista-bingo-concepto-rendicion/{formato?}/{busqueda?}', 'Caja\Bingo\BingoConceptoRendicionController@listar')->name('lista_bingo_concepto_rendicion');
    Route::get('caja/bingo/concepto-rendicion/crear', 'Caja\Bingo\BingoConceptoRendicionController@crear')->name('crear_bingo_concepto_rendicion');
    Route::post('caja/bingo/concepto-rendicion', 'Caja\Bingo\BingoConceptoRendicionController@guardar')->name('guardar_bingo_concepto_rendicion');
    Route::get('caja/bingo/concepto-rendicion/{id}/editar', 'Caja\Bingo\BingoConceptoRendicionController@editar')->name('editar_bingo_concepto_rendicion');
    Route::put('caja/bingo/concepto-rendicion/{id}', 'Caja\Bingo\BingoConceptoRendicionController@actualizar')->name('actualizar_bingo_concepto_rendicion');
    Route::delete('caja/bingo/concepto-rendicion/{id}', 'Caja\Bingo\BingoConceptoRendicionController@eliminar')->name('eliminar_bingo_concepto_rendicion');

    Route::get('caja/bingo/jornada', 'Caja\Bingo\JornadaBingoController@index')->name('bingo_jornada');
    Route::get('caja/bingo/jornada/api/estado/{empresaId}', 'Caja\Bingo\JornadaBingoController@apiEstado')->name('bingo_jornada_api_estado');
    Route::post('caja/bingo/jornada/api/abrir', 'Caja\Bingo\JornadaBingoController@apiAbrir')->name('bingo_jornada_api_abrir');
    Route::post('caja/bingo/jornada/api/cerrar', 'Caja\Bingo\JornadaBingoController@apiCerrar')->name('bingo_jornada_api_cerrar');
    Route::post('caja/bingo/jornada/api/eliminar', 'Caja\Bingo\JornadaBingoController@apiEliminar')->name('bingo_jornada_api_eliminar');
    Route::post('caja/bingo/jornada/api/anular-cierre', 'Caja\Bingo\JornadaBingoController@apiAnularCierre')->name('bingo_jornada_api_anular_cierre');

    Route::get('caja/bingo/turno', 'Caja\Bingo\TurnoBingoController@index')->name('bingo_turno');
    Route::get('caja/bingo/turno/crear', 'Caja\Bingo\TurnoBingoController@crear')->name('crear_bingo_turno');
    Route::post('caja/bingo/turno', 'Caja\Bingo\TurnoBingoController@guardar')->name('guardar_bingo_turno');
    Route::get('caja/bingo/turno/{id}/editar', 'Caja\Bingo\TurnoBingoController@editar')->name('editar_bingo_turno');
    Route::put('caja/bingo/turno/{id}', 'Caja\Bingo\TurnoBingoController@actualizar')->name('actualizar_bingo_turno');
    Route::delete('caja/bingo/turno/{id}', 'Caja\Bingo\TurnoBingoController@eliminar')->name('eliminar_bingo_turno');

    Route::get('caja/bingo/configuracion-puntoventa', 'Caja\Bingo\ConfiguracionPuntoventaBingoController@index')->name('bingo_configuracion_puntoventa');
    Route::get('caja/bingo/configuracion-puntoventa/crear', 'Caja\Bingo\ConfiguracionPuntoventaBingoController@crear')->name('crear_bingo_configuracion_puntoventa');
    Route::post('caja/bingo/configuracion-puntoventa', 'Caja\Bingo\ConfiguracionPuntoventaBingoController@guardar')->name('guardar_bingo_configuracion_puntoventa');
    Route::get('caja/bingo/configuracion-puntoventa/{id}/editar', 'Caja\Bingo\ConfiguracionPuntoventaBingoController@editar')->name('editar_bingo_configuracion_puntoventa');
    Route::put('caja/bingo/configuracion-puntoventa/{id}', 'Caja\Bingo\ConfiguracionPuntoventaBingoController@actualizar')->name('actualizar_bingo_configuracion_puntoventa');
    Route::delete('caja/bingo/configuracion-puntoventa/{id}', 'Caja\Bingo\ConfiguracionPuntoventaBingoController@eliminar')->name('eliminar_bingo_configuracion_puntoventa');

    Route::get('caja/bingo/habilitacion-turno', 'Caja\Bingo\HabilitacionTurnoBingoController@index')->name('bingo_habilitacion_turno');
    Route::get('caja/bingo/habilitacion-turno/api/estado', 'Caja\Bingo\HabilitacionTurnoBingoController@apiEstado')->name('bingo_habilitacion_turno_api_estado');
    Route::post('caja/bingo/habilitacion-turno/api/habilitar', 'Caja\Bingo\HabilitacionTurnoBingoController@apiHabilitar')->name('bingo_habilitacion_turno_api_habilitar');
    Route::post('caja/bingo/habilitacion-turno/api/cierre-parcial', 'Caja\Bingo\HabilitacionTurnoBingoController@apiCierreParcial')->name('bingo_habilitacion_turno_api_cierre_parcial');
    Route::post('caja/bingo/habilitacion-turno/api/cerrar', 'Caja\Bingo\HabilitacionTurnoBingoController@apiCerrar')->name('bingo_habilitacion_turno_api_cerrar');

    Route::get('caja/bingo/rendicion/cargar', 'Caja\Bingo\RendicionBingoTerminalController@cargar')->name('bingo_rendicion_cargar');
    Route::get('caja/bingo/rendicion/editar/{turno}', 'Caja\Bingo\RendicionBingoTerminalController@editar')->name('bingo_rendicion_editar');
    Route::post('caja/bingo/rendicion/api/calcular', 'Caja\Bingo\RendicionBingoTerminalController@apiCalcular')->name('bingo_rendicion_api_calcular');
    Route::post('caja/bingo/rendicion/api/guardar-borrador', 'Caja\Bingo\RendicionBingoTerminalController@apiGuardarBorrador')->name('bingo_rendicion_api_guardar_borrador');
    Route::post('caja/bingo/rendicion/api/guardar', 'Caja\Bingo\RendicionBingoTerminalController@apiGuardar')->name('bingo_rendicion_api_guardar');

    Route::get('caja/bingo/cierres-turno', 'Caja\Bingo\CierreTurnoBingoController@index')->name('bingo_cierres_turno')->middleware('modo.consulta');
    Route::get('caja/bingo/cierres-turno/cierre/{id}/comprobante', 'Caja\Bingo\CierreTurnoBingoController@comprobanteCierre')->name('bingo_cierre_turno_comprobante_cierre');
    Route::get('caja/bingo/cierres-turno/parcial/{id}/comprobante', 'Caja\Bingo\CierreTurnoBingoController@comprobanteParcial')->name('bingo_cierre_turno_comprobante_parcial');
});

/*
 * Remesas (tesorería — no dependen del módulo Bingo)
 */
Route::get('caja/remesa', 'Caja\RemesaController@index')->name('remesa');
Route::get('caja/lista-remesa/{formato?}/{busqueda?}', 'Caja\RemesaController@listar')->name('lista_remesa');
Route::get('caja/remesa/crear', 'Caja\RemesaController@crear')->name('crear_remesa');
Route::post('caja/remesa', 'Caja\RemesaController@guardar')->name('guardar_remesa');
Route::get('caja/remesa/configurar', 'Caja\RemesaController@configurar')->name('configurar_remesa');
Route::post('caja/remesa/configurar/agregar', 'Caja\RemesaController@configurarAgregar')->name('configurar_remesa_agregar');
Route::post('caja/remesa/configurar/quitar', 'Caja\RemesaController@configurarQuitar')->name('configurar_remesa_quitar');
Route::get('caja/remesa/{id}/editar', 'Caja\RemesaController@editar')->name('editar_remesa');
Route::put('caja/remesa/{id}', 'Caja\RemesaController@actualizar')->name('actualizar_remesa');
Route::post('caja/remesa/{id}/revertir', 'Caja\RemesaController@revertir')->name('revertir_remesa');
Route::delete('caja/remesa/{id}', 'Caja\RemesaController@anular')->name('anular_remesa');
Route::post('caja/remesa/api/lineas-empresa', 'Caja\RemesaController@apiLineasEmpresa')->name('remesa_api_lineas_empresa');

Route::get('caja/remesa-reporte', 'Caja\RemesaReporteController@index')->name('remesa_reporte');
Route::get('caja/listar-remesa-reporte/{formato}', 'Caja\RemesaReporteController@exportar')->name('listar_remesa_reporte');

Route::get('caja/movimientos-caja-reporte', 'Caja\MovimientosCajaReporteController@index')->name('movimientos_caja_reporte');
Route::get('caja/listar-movimientos-caja-reporte/{formato}', 'Caja\MovimientosCajaReporteController@exportar')
    ->name('listar_movimientos_caja_reporte');

Route::get('caja/cierre-caja-reporte', 'Caja\CierreCajaReporteController@index')->name('cierre_caja_reporte');
Route::get('caja/listar-cierre-caja-reporte/{formato}', 'Caja\CierreCajaReporteController@exportar')
    ->name('listar_cierre_caja_reporte');

/*
 * Voucher
 */

Route::get('caja/voucher', 'Caja\VoucherController@index')->name('voucher');
Route::get('caja/voucher/crear', 'Caja\VoucherController@crear')->name('crear_voucher');
Route::post('caja/voucher', 'Caja\VoucherController@guardar')->name('guardar_voucher');
Route::get('caja/voucher/{id}/editar', 'Caja\VoucherController@editar')->name('editar_voucher');
Route::put('caja/voucher/{id}', 'Caja\VoucherController@actualizar')->name('actualizar_voucher');
Route::delete('caja/voucher/{id}', 'Caja\VoucherController@eliminar')->name('eliminar_voucher');
Route::get('caja/listavoucher/{formato?}/{busqueda?}', 'Caja\VoucherController@listar')->name('lista_voucher');
Route::get('caja/listarvoucher/{id}', 'Caja\VoucherController@listarVoucher')->name('listar_voucher');
/*
 * Rendicion de receptivo
 */

Route::get('caja/rendicionreceptivo', 'Caja\RendicionreceptivoController@index')->name('rendicionreceptivo');
Route::get('caja/rendicionreceptivo/crear/{caja?}', 'Caja\RendicionreceptivoController@crear')->name('crear_rendicionreceptivo');
Route::post('caja/rendicionreceptivo', 'Caja\RendicionreceptivoController@guardar')->name('guardar_rendicionreceptivo');
Route::get('caja/rendicionreceptivo/{id}/{origen?}/editar', 'Caja\RendicionreceptivoController@editar')->name('editar_rendicionreceptivo');
Route::put('caja/actualizarrendicionreceptivo/{id}', 'Caja\RendicionreceptivoController@actualizar')->name('actualizar_rendicionreceptivo');
Route::delete('caja/rendicionreceptivo/{id}/{origen?}', 'Caja\RendicionreceptivoController@eliminar')->name('eliminar_rendicionreceptivo');
Route::get('caja/listarendicionreceptivo/{formato?}/{busqueda?}', 'Caja\RendicionreceptivoController@listar')->name('lista_rendicionreceptivo');

Route::post('caja/rendicionreceptivo/leegastoanterior', 'Caja\RendicionreceptivoController@leeGastoAnterior')->name('leer_gasto_anterior');
Route::post('caja/rendicionreceptivo/leevoucher', 'Caja\RendicionreceptivoController@leeVoucher')->name('leer_voucher');
/*
 * Rendición gastronomía caja
 */
Route::get('caja/rendiciongastronomia', 'Caja\RendicionGastronomiaController@index')->name('rendiciongastronomia');
Route::get('caja/listarendiciongastronomia/{formato?}/{busqueda?}', 'Caja\RendicionGastronomiaController@listar')->name('listar_rendiciongastronomia');
Route::get('caja/rendiciongastronomia/crear/{caja?}', 'Caja\RendicionGastronomiaController@crear')->name('crear_rendiciongastronomia');
Route::post('caja/rendiciongastronomia', 'Caja\RendicionGastronomiaController@guardar')->name('guardar_rendiciongastronomia');
Route::get('caja/rendiciongastronomia/{id}/imprimir', 'Caja\RendicionGastronomiaController@imprimir')->name('imprimir_rendicion_gastronomia');
Route::get('caja/rendiciongastronomia/{id}/editar', 'Caja\RendicionGastronomiaController@editar')->name('editar_rendiciongastronomia')->middleware('modo.consulta');
Route::put('caja/rendiciongastronomia/{id}', 'Caja\RendicionGastronomiaController@actualizar')->name('actualizar_rendiciongastronomia');
Route::delete('caja/rendiciongastronomia/{id}', 'Caja\RendicionGastronomiaController@eliminar')->name('eliminar_rendiciongastronomia');
Route::post('caja/rendiciongastronomia/api/datos-turno', 'Caja\RendicionGastronomiaController@apiDatosTurno')->name('api_rendicion_gastronomia_datos_turno');
Route::post('caja/rendiciongastronomia/api/datos-jornada', 'Caja\RendicionGastronomiaController@apiDatosJornada')->name('api_rendicion_gastronomia_datos_jornada');
Route::get('caja/rendiciongastronomia/api/jornada/{numero}', 'Caja\RendicionGastronomiaController@apiJornadaPorNumero')->name('api_rendicion_gastronomia_jornada_numero');
Route::get('caja/rendiciongastronomia/api/proponer-codigo', 'Caja\RendicionGastronomiaController@apiProponerCodigo')->name('api_rendicion_gastronomia_proponer_codigo');
Route::post('caja/rendiciongastronomia/api/consulta-cierre', 'Caja\RendicionGastronomiaController@apiConsultaCierre')->name('api_rendicion_gastronomia_consulta_cierre');
Route::get('caja/rendiciongastronomia/api/turno/{numero}', 'Caja\RendicionGastronomiaController@apiTurnoPorNumero')->name('api_rendicion_gastronomia_turno_numero');
Route::get('caja/rendicionmaquinavending', 'Caja\RendicionMaquinavendingController@index')->name('rendicionmaquinavending');
Route::get('caja/listarrendicionmaquinavending/{formato?}/{busqueda?}', 'Caja\RendicionMaquinavendingController@listar')->name('listar_rendicionmaquinavending');
Route::get('caja/rendicionmaquinavending/crear/{caja?}', 'Caja\RendicionMaquinavendingController@crear')->name('crear_rendicionmaquinavending');
Route::post('caja/rendicionmaquinavending', 'Caja\RendicionMaquinavendingController@guardar')->name('guardar_rendicionmaquinavending');
Route::get('caja/rendicionmaquinavending/{id}/imprimir', 'Caja\RendicionMaquinavendingController@imprimir')->name('imprimir_rendicion_maquinavending');
Route::get('caja/rendicionmaquinavending/{id}/editar', 'Caja\RendicionMaquinavendingController@editar')->name('editar_rendicionmaquinavending')->middleware('modo.consulta');
Route::put('caja/rendicionmaquinavending/{id}', 'Caja\RendicionMaquinavendingController@actualizar')->name('actualizar_rendicionmaquinavending');
Route::delete('caja/rendicionmaquinavending/{id}', 'Caja\RendicionMaquinavendingController@eliminar')->name('eliminar_rendicionmaquinavending');
Route::post('caja/rendicionmaquinavending/api/consulta-rendicion', 'Caja\RendicionMaquinavendingController@apiConsultaRendicionVentas')->name('api_rendicion_maquinavending_consulta_rendicion');
Route::post('caja/rendicionmaquinavending/api/datos-rendicion', 'Caja\RendicionMaquinavendingController@apiDatosRendicionVentas')->name('api_rendicion_maquinavending_datos_rendicion');
Route::get('caja/rendicionbingo', 'Caja\RendicionBingoController@index')->name('rendicionbingo');
Route::get('caja/listarendicionbingo/{formato?}/{busqueda?}', 'Caja\RendicionBingoController@listar')->name('listar_rendicionbingo');
Route::get('caja/rendicionbingo/crear/{caja?}', 'Caja\RendicionBingoController@crear')->name('crear_rendicionbingo');
Route::post('caja/rendicionbingo', 'Caja\RendicionBingoController@guardar')->name('guardar_rendicionbingo');
Route::get('caja/rendicionbingo/{id}/imprimir', 'Caja\RendicionBingoController@imprimir')->name('imprimir_rendicion_bingo');
Route::delete('caja/rendicionbingo/{id}', 'Caja\RendicionBingoController@eliminar')->name('eliminar_rendicionbingo');
Route::post('caja/rendicionbingo/api/consulta-cierre', 'Caja\RendicionBingoController@apiConsultaCierre')->name('api_rendicion_bingo_consulta_cierre');
Route::post('caja/rendicionbingo/api/datos-turno', 'Caja\RendicionBingoController@apiDatosTurno')->name('api_rendicion_bingo_datos_turno');
Route::redirect('caja/bingo/rendicion', '/caja/rendicionbingo', 301);
Route::get('caja/rendicionestacionamiento', 'Caja\RendicionEstacionamientoController@index')->name('rendicionestacionamiento');
Route::get('caja/listarendicionestacionamiento/{formato?}/{busqueda?}', 'Caja\RendicionEstacionamientoController@listar')->name('listar_rendicionestacionamiento');
Route::get('caja/rendicionestacionamiento/crear/{caja?}', 'Caja\RendicionEstacionamientoController@crear')->name('crear_rendicionestacionamiento');
Route::post('caja/rendicionestacionamiento', 'Caja\RendicionEstacionamientoController@guardar')->name('guardar_rendicionestacionamiento');
Route::get('caja/rendicionestacionamiento/{id}/imprimir', 'Caja\RendicionEstacionamientoController@imprimir')->name('imprimir_rendicion_estacionamiento');
Route::get('caja/rendicionestacionamiento/{id}/editar', 'Caja\RendicionEstacionamientoController@editar')->name('editar_rendicionestacionamiento')->middleware('modo.consulta');
Route::put('caja/rendicionestacionamiento/{id}', 'Caja\RendicionEstacionamientoController@actualizar')->name('actualizar_rendicionestacionamiento');
Route::delete('caja/rendicionestacionamiento/{id}', 'Caja\RendicionEstacionamientoController@eliminar')->name('eliminar_rendicionestacionamiento');
Route::post('caja/rendicionestacionamiento/api/datos-turno', 'Caja\RendicionEstacionamientoController@apiDatosTurno')->name('api_rendicion_estacionamiento_datos_turno');
Route::post('caja/rendicionestacionamiento/api/datos-jornada', 'Caja\RendicionEstacionamientoController@apiDatosJornada')->name('api_rendicion_estacionamiento_datos_jornada');
Route::get('caja/rendicionestacionamiento/api/jornada/{numero}', 'Caja\RendicionEstacionamientoController@apiJornadaPorNumero')->name('api_rendicion_estacionamiento_jornada_numero');
Route::get('caja/rendicionestacionamiento/api/proponer-codigo', 'Caja\RendicionEstacionamientoController@apiProponerCodigo')->name('api_rendicion_estacionamiento_proponer_codigo');
Route::post('caja/rendicionestacionamiento/api/consulta-cierre', 'Caja\RendicionEstacionamientoController@apiConsultaCierre')->name('api_rendicion_estacionamiento_consulta_cierre');
Route::get('caja/rendicionestacionamiento/api/turno/{numero}', 'Caja\RendicionEstacionamientoController@apiTurnoPorNumero')->name('api_rendicion_estacionamiento_turno_numero');
Route::get('caja/waitry-cierre-jornada', 'Caja\WaitryCierreJornadaController@index')->name('waitry_cierre_jornada');
Route::get('caja/listarwaitrycierrejornada/{formato?}', 'Caja\WaitryCierreJornadaController@listar')->name('listar_waitry_cierre_jornada');
Route::get('caja/waitry-cierre-jornada/api/proceso/analizar', 'Caja\WaitryCierreJornadaController@apiProcesoAnalizar')->name('waitry_cierre_jornada_api_proceso_analizar');
Route::post('caja/waitry-cierre-jornada/api/proceso/recalcular', 'Caja\WaitryCierreJornadaController@apiProcesoRecalcular')->name('waitry_cierre_jornada_api_proceso_recalcular');
Route::get('caja/waitry-cierre-jornada/api/proceso/preview-factura', 'Caja\WaitryCierreJornadaController@apiProcesoPreviewFactura')->name('waitry_cierre_jornada_api_proceso_preview_factura');
Route::get('caja/waitry-cierre-jornada/api/proceso/preview-lotes-factura', 'Caja\WaitryCierreJornadaController@apiProcesoPreviewLotesFactura')->name('waitry_cierre_jornada_api_proceso_preview_lotes_factura');
Route::post('caja/waitry-cierre-jornada/api/proceso/emitir-factura', 'Caja\WaitryCierreJornadaController@apiProcesoEmitirFactura')->name('waitry_cierre_jornada_api_proceso_emitir_factura');
Route::post('caja/waitry-cierre-jornada/api/proceso/ejecutar-automatico', 'Caja\WaitryCierreJornadaController@apiProcesoEjecutarAutomatico')->name('waitry_cierre_jornada_api_proceso_ejecutar_automatico');
Route::post('caja/waitry-cierre-jornada/api/proceso/grabar-asientos', 'Caja\WaitryCierreJornadaController@apiProcesoGrabarAsientos')->name('waitry_cierre_jornada_api_proceso_grabar_asientos');
Route::post('caja/waitry-cierre-jornada/api/proceso/revertir', 'Caja\WaitryCierreJornadaController@apiProcesoRevertir')->name('waitry_cierre_jornada_api_proceso_revertir');
Route::get('caja/waitry-cierre-jornada/api/proceso/opciones-emitir', 'Caja\WaitryCierreJornadaController@apiProcesoOpcionesEmitir')->name('waitry_cierre_jornada_api_proceso_opciones_emitir');
Route::get('caja/waitry-cierre-jornada/api/proceso/movimientos/{grupo}', 'Caja\WaitryCierreJornadaController@apiProcesoMovimientosGrupo')->name('waitry_cierre_jornada_api_proceso_movimientos');
Route::get('caja/waitry-cierre-jornada/api/proceso/cuadro-detalle/{fila}/{medio}', 'Caja\WaitryCierreJornadaController@apiProcesoCuadroDetalle')->name('waitry_cierre_jornada_api_proceso_cuadro_detalle');
Route::get('caja/waitry-cierre-jornada/api/proceso/config/{empresaId}', 'Caja\WaitryCierreJornadaController@apiProcesoConfig')->name('waitry_cierre_jornada_api_proceso_config');
Route::post('caja/waitry-cierre-jornada/api/proceso/config/{empresaId}', 'Caja\WaitryCierreJornadaController@apiProcesoGuardarConfig')->name('waitry_cierre_jornada_api_proceso_config_guardar');
/*
 * Tipos de transacciones de caja
 */

Route::get('caja/tipotransaccion_caja', 'Caja\Tipotransaccion_CajaController@index')->name('tipotransaccion_caja');
Route::get('caja/listatipotransaccion_caja/{formato?}/{busqueda?}', 'Caja\Tipotransaccion_CajaController@listar')->name('lista_tipotransaccion_caja');
Route::get('caja/tipotransaccion_caja/crear', 'Caja\Tipotransaccion_CajaController@crear')->name('crear_tipotransaccion_caja');
Route::post('caja/tipotransaccion_caja', 'Caja\Tipotransaccion_CajaController@guardar')->name('guardar_tipotransaccion_caja');
Route::get('caja/tipotransaccion_caja/{id}/editar', 'Caja\Tipotransaccion_CajaController@editar')->name('editar_tipotransaccion_caja');
Route::put('caja/tipotransaccion_caja/{id}', 'Caja\Tipotransaccion_CajaController@actualizar')->name('actualizar_tipotransaccion_caja');
Route::delete('caja/tipotransaccion_caja/{id}', 'Caja\Tipotransaccion_CajaController@eliminar')->name('eliminar_tipotransaccion_caja');

Route::get('caja/leertipotransaccion_caja/{id}', 'Caja\Tipotransaccion_CajaController@leeTipotransaccion_caja')->name('leer_tipotransaccion_caja');
/*
 * Cajas
 */

Route::get('caja/caja', 'Caja\CajaController@index')->name('consulta_caja');
Route::get('caja/listacaja/{formato?}/{busqueda?}', 'Caja\CajaController@listar')->name('lista_caja');
Route::get('caja/caja/crear', 'Caja\CajaController@crear')->name('crea_caja');
Route::post('caja/caja', 'Caja\CajaController@guardar')->name('guarda_caja');
Route::get('caja/caja/{id}/editar', 'Caja\CajaController@editar')->name('edita_caja');
Route::put('caja/caja/{id}', 'Caja\CajaController@actualizar')->name('actualiza_caja');
Route::delete('caja/caja/{id}', 'Caja\CajaController@eliminar')->name('elimina_caja');

/*
 * Asignacion de Cajas
 */

Route::get('caja/cajaasignacion', 'Caja\CajaAsignacionController@index')->name('consulta_cajaasignacion');
Route::get('caja/cajasignacion/crear', 'Caja\CajaAsignacionController@crear')->name('crea_cajaasignacion');
Route::post('caja/cajasignacion', 'Caja\CajaAsignacionController@guardar')->name('guarda_cajaasignacion');
Route::get('caja/cajasignacion/{id}/editar', 'Caja\CajaAsignacionController@editar')->name('edita_cajaasignacion');
Route::put('caja/cajasignacion/{id}', 'Caja\CajaAsignacionController@actualizar')->name('actualiza_cajaasignacion');
Route::delete('caja/cajasignacion/{id}', 'Caja\CajaAsignacionController@eliminar')->name('elimina_cajaasignacion');

/*
 * Movimiento de Cajas
 */

Route::get('caja/movimientocaja', 'Caja\MovimientoCajaController@index')->name('consulta_movimiento_caja');

/*
 * Ingresos y Egresos de Caja
 */

Route::get('caja/ingresoegreso', 'Caja\IngresoEgresoController@index')->name('ingresoegreso');
Route::get('caja/ingresoegreso/configuracion', 'Caja\IngresoEgresoConfiguracionController@editar')->name('editar_configuracion_ingresoegreso');
Route::put('caja/ingresoegreso/configuracion', 'Caja\IngresoEgresoConfiguracionController@actualizar')->name('actualizar_configuracion_ingresoegreso');
Route::get('caja/multicheque/saldo', 'Caja\MultichequeSaldoController@index')->name('saldo_multicheque');
Route::get('caja/multicheque/listar-saldo/{formato}', 'Caja\MultichequeSaldoController@exportar')->name('listar_saldo_multicheque');

/*
 * Compensación cliente-proveedor (E0/E1; workbench posteo E2)
 */
Route::get('caja/compensacion', 'Caja\CompensacionController@index')->name('compensacion_cliente_proveedor');
Route::get('caja/compensacion/listar/{formato?}', 'Caja\CompensacionController@listar')->name('listar_compensacion');
Route::post('caja/compensacion/workbench/preview', 'Caja\CompensacionController@previewWorkbench')->name('preview_workbench_compensacion');
Route::post('caja/compensacion/workbench/vista', 'Caja\CompensacionController@guardarVistaListado')->name('guardar_vista_listado_compensacion');
Route::delete('caja/compensacion/workbench/vista/{id}', 'Caja\CompensacionController@eliminarVistaListado')->name('eliminar_vista_listado_compensacion')->whereNumber('id');
Route::post('caja/compensacion/workbench/columnas', 'Caja\CompensacionController@guardarColumnasListado')->name('guardar_columnas_listado_compensacion');
Route::post('caja/compensacion/workbench/etiquetas', 'Caja\CompensacionController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_compensacion');
Route::get('caja/compensacion/crear', 'Caja\CompensacionController@crear')->name('crear_compensacion');
Route::post('caja/compensacion', 'Caja\CompensacionController@guardar')->name('guardar_compensacion');
Route::get('caja/compensacion/abiertos', 'Caja\CompensacionController@abiertos')->name('abiertos_compensacion');
Route::post('caja/compensacion/preview', 'Caja\CompensacionController@preview')->name('preview_compensacion');
Route::post('caja/compensacion/cc/{tipo}/{id}/litigio', 'Caja\CompensacionController@toggleLitigio')
    ->name('toggle_litigio_compensacion')
    ->where('tipo', 'cliente|proveedor')
    ->whereNumber('id');
Route::get('caja/compensacion/{id}', 'Caja\CompensacionController@consultar')->name('consultar_compensacion')->whereNumber('id');
Route::get('caja/compensacion/{id}/pdf', 'Caja\CompensacionController@pdf')->name('pdf_compensacion')->whereNumber('id');
Route::post('caja/compensacion/{id}/postear', 'Caja\CompensacionController@postear')->name('postear_compensacion')->whereNumber('id');
Route::post('caja/compensacion/{id}/aprobar', 'Caja\CompensacionController@aprobar')->name('aprobar_compensacion')->whereNumber('id');
Route::post('caja/compensacion/{id}/revertir', 'Caja\CompensacionController@revertir')->name('revertir_compensacion')->whereNumber('id');
Route::post('caja/compensacion/{id}/anular', 'Caja\CompensacionController@anular')->name('anular_compensacion')->whereNumber('id');
Route::post('caja/compensacion/{id}/borrador-residual', 'Caja\CompensacionController@borradorResidual')->name('borrador_residual_compensacion')->whereNumber('id');
Route::post('caja/compensacion/{id}/reintentar-anita', 'Caja\CompensacionController@reintentarAnita')->name('reintentar_anita_compensacion')->whereNumber('id');
Route::get('caja/compensacion/{id}/archivos/{archivoId}', 'Caja\CompensacionController@descargarArchivo')->name('descargar_compensacion_archivo')->whereNumber(['id', 'archivoId']);
Route::get('caja/compensacion/configuracion', 'Caja\CompensacionConfigController@editar')->name('editar_configuracion_compensacion');
Route::put('caja/compensacion/configuracion', 'Caja\CompensacionConfigController@actualizar')->name('actualizar_configuracion_compensacion');
Route::get('caja/compensacion/vinculos', 'Caja\CompensacionVinculoController@index')->name('compensacion_vinculos');
Route::get('caja/compensacion/vinculos/crear', 'Caja\CompensacionVinculoController@crear')->name('crear_compensacion_vinculo');
Route::post('caja/compensacion/vinculos', 'Caja\CompensacionVinculoController@guardar')->name('guardar_compensacion_vinculo');
Route::get('caja/compensacion/vinculos/{id}/editar', 'Caja\CompensacionVinculoController@editar')->name('editar_compensacion_vinculo')->whereNumber('id');
Route::put('caja/compensacion/vinculos/{id}', 'Caja\CompensacionVinculoController@actualizar')->name('actualizar_compensacion_vinculo')->whereNumber('id');
Route::post('caja/compensacion/vinculos/{id}/acuerdos', 'Caja\CompensacionVinculoController@guardarAcuerdo')->name('guardar_compensacion_acuerdo')->whereNumber('id');
Route::post('caja/compensacion/vinculos/{vinculoId}/acuerdos/{acuerdoId}/activar', 'Caja\CompensacionVinculoController@activarAcuerdo')->name('activar_compensacion_acuerdo')->whereNumber(['vinculoId', 'acuerdoId']);
Route::post('caja/compensacion/vinculos/{vinculoId}/acuerdos/{acuerdoId}/suspender', 'Caja\CompensacionVinculoController@suspenderAcuerdo')->name('suspender_compensacion_acuerdo')->whereNumber(['vinculoId', 'acuerdoId']);
Route::get('caja/compensacion/vinculos/{vinculoId}/acuerdos/{acuerdoId}/archivos/{archivoId}', 'Caja\CompensacionVinculoController@descargarArchivoAcuerdo')->name('descargar_compensacion_acuerdo_archivo')->whereNumber(['vinculoId', 'acuerdoId', 'archivoId']);
Route::get('caja/compensacion/vinculos/sugerir-cuit', 'Caja\CompensacionVinculoController@sugerirCuit')->name('sugerir_cuit_compensacion_vinculo');
Route::get('caja/ingresoegreso/crear/{caja?}', 'Caja\IngresoEgresoController@crear')->name('crear_ingresoegreso');
Route::post('caja/ingresoegreso/workbench/preview', 'Caja\IngresoEgresoController@previewWorkbench')->name('preview_workbench_ingresoegreso');
Route::post('caja/ingresoegreso/workbench/vista', 'Caja\IngresoEgresoController@guardarVistaListado')->name('guardar_vista_listado_ingresoegreso');
Route::delete('caja/ingresoegreso/workbench/vista/{id}', 'Caja\IngresoEgresoController@eliminarVistaListado')->name('eliminar_vista_listado_ingresoegreso')->whereNumber('id');
Route::post('caja/ingresoegreso/workbench/columnas', 'Caja\IngresoEgresoController@guardarColumnasListado')->name('guardar_columnas_listado_ingresoegreso');
Route::post('caja/ingresoegreso/workbench/etiquetas', 'Caja\IngresoEgresoController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_ingresoegreso');
Route::post('caja/ingresoegreso/workbench/enviar', 'Caja\IngresoEgresoController@enviarListado')->name('enviar_listado_ingresoegreso');
Route::post('caja/ingresoegreso/workbench/envio/{id}/baja', 'Caja\IngresoEgresoController@bajaEnvioProgramado')->name('baja_envio_ingresoegreso')->whereNumber('id');
Route::post('caja/ingresoegreso', 'Caja\IngresoEgresoController@guardar')->name('guardar_ingresoegreso')->middleware(\App\Http\Middleware\LibroIvaDigitalControlGrabacion::class.':ingresoegreso');
Route::get('caja/ingresoegreso/{id}/imprimir-pdf', 'Caja\IngresoEgresoController@imprimir')->name('imprimir_ingresoegreso');
Route::get('caja/ingresoegreso/{id}/{origen?}/editar', 'Caja\IngresoEgresoController@editar')->name('editar_ingresoegreso');
Route::put('caja/actualizaringresoegreso/{id}', 'Caja\IngresoEgresoController@actualizar')->name('actualizar_ingresoegreso')->middleware(\App\Http\Middleware\LibroIvaDigitalControlGrabacion::class.':ingresoegreso');
Route::delete('caja/ingresoegreso/{id}/{origen?}', 'Caja\IngresoEgresoController@eliminar')->name('eliminar_ingresoegreso');
Route::post('caja/ingresoegreso/{id}/anular-fisicamente', 'Caja\IngresoEgresoController@anularFisicamente')->name('anular_fisicamente_ingresoegreso');
Route::get('caja/listaingresoegreso/{formato?}/{busqueda?}', 'Caja\IngresoEgresoController@listar')->name('lista_ingresoegreso');
Route::post('caja/copiar_ingresoegreso', 'Caja\IngresoEgresoController@copiarIngresoEgreso')->name('copiar_ingresoegreso');
Route::post('caja/revertir_ingresoegreso', 'Caja\IngresoEgresoController@revertirIngresoEgreso')->name('revertir_ingresoegreso');
Route::post('caja/ingresoegreso/{id}/revertir', 'Caja\IngresoEgresoController@revertirIngresoEgreso')->name('revertir_ingresoegreso_id');
Route::post('caja/generaasientocontable_ingresoegreso', 'Caja\IngresoEgresoController@generaAsientoContable')->name('generaasientocontable_ingresoegreso');
Route::post('caja/ingresoegreso/comprobante-iva/preview-asiento', 'Caja\IngresoEgresoController@previewAsientoComprobanteIva')->name('ingresoegreso_comprobante_iva_preview_asiento');
Route::post('caja/ingresoegreso/comprobante-iva/pdf-ia-preview', 'Caja\IngresoEgresoController@previewPdfComprobanteIva')->name('ingresoegreso_comprobante_iva_pdf_ia_preview');
Route::post('caja/ingresoegreso/comprobante-iva/validar-totales', 'Caja\IngresoEgresoController@validarTotalesComprobantesIva')->name('ingresoegreso_comprobante_iva_validar_totales');
Route::post('caja/ingresoegreso/comprobante-iva/validar-duplicado', 'Caja\IngresoEgresoController@validarDuplicadoComprobanteIva')->name('ingresoegreso_comprobante_iva_validar_duplicado');
Route::post('caja/ingresoegreso/comprobante-iva/banco-cuenta', 'Caja\IngresoEgresoController@resolverBancoGastoComprobanteIva')->name('ingresoegreso_comprobante_iva_banco_cuenta');
Route::post('caja/ingresoegreso/comprobante-iva/excel-preview', 'Caja\IngresoEgresoController@previewExcelComprobanteIva')->name('ingresoegreso_comprobante_iva_excel_preview');
Route::post('caja/ingresoegreso/buscar-cheque', 'Caja\IngresoEgresoController@buscarCheque')->name('ingresoegreso_buscar_cheque');
Route::post('caja/ingresoegreso/sugerir-detalle-canje-cheque', 'Caja\IngresoEgresoController@sugerirDetalleCanjeCheque')->name('ingresoegreso_sugerir_detalle_canje_cheque');

/*
 * Cobranzas
 */

Route::get('caja/cobranza/configuracion', 'Caja\CobranzaConfiguracionController@editar')->name('editar_configuracion_cobranza');
Route::put('caja/cobranza/configuracion', 'Caja\CobranzaConfiguracionController@actualizar')->name('actualizar_configuracion_cobranza');
Route::get('caja/cobranza', 'Caja\CobranzaController@index')->name('cobranza');
Route::post('caja/cobranza/workbench/preview', 'Caja\CobranzaController@previewWorkbench')->name('preview_workbench_cobranza');
Route::post('caja/cobranza/workbench/vista', 'Caja\CobranzaController@guardarVistaListado')->name('guardar_vista_listado_cobranza');
Route::delete('caja/cobranza/workbench/vista/{id}', 'Caja\CobranzaController@eliminarVistaListado')->name('eliminar_vista_listado_cobranza')->whereNumber('id');
Route::post('caja/cobranza/workbench/columnas', 'Caja\CobranzaController@guardarColumnasListado')->name('guardar_columnas_listado_cobranza');
Route::post('caja/cobranza/workbench/etiquetas', 'Caja\CobranzaController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_cobranza');
Route::get('caja/cobranza/crear/{venta_id?}/{caja?}', 'Caja\CobranzaController@crear')->name('crear_cobranza');
Route::post('caja/cobranza/api/importar-deuda-anita', 'Caja\CobranzaController@apiImportarDeudaAnita')->name('api_importar_deuda_anita_cobranza');
Route::post('caja/cobranza', 'Caja\CobranzaController@guardar')->name('guardar_cobranza');
Route::get('caja/cobranza/{id}/{origen?}/editar', 'Caja\CobranzaController@editar')->name('editar_cobranza');
Route::put('caja/actualizarcobranza/{id}', 'Caja\CobranzaController@actualizar')->name('actualizar_cobranza');
Route::delete('caja/cobranza/{id}/{origen?}', 'Caja\CobranzaController@eliminar')->name('eliminar_cobranza');
Route::get('caja/listacobranza/{formato?}/{busqueda?}', 'Caja\CobranzaController@listar')->name('lista_cobranza');
Route::post('caja/generaasientocontable_cobranza', 'Caja\CobranzaController@generaAsientoContable')->name('generaasientocontable_cobranza');
Route::post('caja/copiar_cobranza', 'Caja\CobranzaController@revertir')->name('copiar_cobranza');

Route::get('caja/leer_historia_cobranza/{cobranza_id}', 'Caja\CobranzaController@leerHistoriaCobranza')->name('leer_historia_cobranza');
Route::get('caja/listar_una_cobranza/{id}', 'Caja\CobranzaController@listarUnaCobranza')->name('listar_una_cobranza');

/*
 * Interface con Interbanking
 */

Route::get('caja/interbanking', 'Caja\InterbankingController@index')->name('interbanking');
// Movimientos Interbanking (JSON): GET .../caja/interbanking/movimientos?empresa_id=&account_number=&bank_number=011&movement_type=dia — ver PHPDoc en InterbankingController::movimientos y config/interbanking.php
Route::get('caja/interbanking/movimientos', 'Caja\InterbankingController@movimientos')->name('interbanking_movimientos');
Route::get('caja/interbanking/transferencias', 'Caja\InterbankingController@transferencias')->name('interbanking_transferencias');
Route::post('caja/interbanking/transferencias/detalle', 'Caja\InterbankingController@detalleTransferenciaApi')->name('interbanking_transferencia_detalle_api');
Route::post('caja/interbanking/transferencias-persistidas/sincronizar', 'Caja\InterbankingTransferenciaHistoricoController@sincronizar')->name('interbanking_transferencias_sincronizar');
Route::get('caja/interbanking/transferencias-persistidas/{id}/comprobante', 'Caja\InterbankingTransferenciaHistoricoController@comprobante')->name('interbanking_transferencia_comprobante');
Route::get('caja/interbanking/transferencias-persistidas/{id}/detalle', 'Caja\InterbankingTransferenciaHistoricoController@detalle')->name('interbanking_transferencia_detalle');
Route::get('caja/interbanking/transferencias-persistidas/{formato}', 'Caja\InterbankingTransferenciaHistoricoController@exportar')->name('lista_interbanking_transferencias_historicas');
Route::get('caja/interbanking/transferencias-persistidas', 'Caja\InterbankingTransferenciaHistoricoController@index')->name('interbanking_transferencias_persistidas');
Route::post('caja/interbanking/movimientos-persistidos/sincronizar', 'Caja\InterbankingMovimientoHistoricoController@sincronizar')->name('interbanking_movimientos_sincronizar');
Route::get('caja/interbanking/movimientos-persistidos/{formato}', 'Caja\InterbankingMovimientoHistoricoController@exportar')->name('lista_interbanking_movimientos_historicos');
Route::get('caja/interbanking/movimientos-persistidos', 'Caja\InterbankingMovimientoHistoricoController@index')->name('interbanking_movimientos_persistidos');
Route::get('caja/interbanking/saldos-historicos/{formato}', 'Caja\InterbankingSaldoHistoricoController@exportar')->name('lista_interbanking_saldos_historicos');
Route::get('caja/interbanking/saldos-historicos', 'Caja\InterbankingSaldoHistoricoController@index')->name('interbanking_saldos_historicos');
Route::get('caja/interbanking/archivo-pago', 'Caja\InterbankingArchivoPagoController@index')->name('interbanking_archivo_pago');
Route::get('caja/interbanking/archivo-pago/descargar', 'Caja\InterbankingArchivoPagoController@descargar')->name('descargar_interbanking_archivo_pago');
Route::get('caja/interbanking/archivo-pago/{formato}', 'Caja\InterbankingArchivoPagoController@exportar')
    ->name('lista_interbanking_archivo_pago')
    ->where('formato', 'PDF|EXCEL|CSV');

Route::get('caja/interbanking/envio-transferencias', 'Caja\InterbankingEnvioTransferenciaController@index')
    ->name('interbanking_envio_transferencias');
Route::post('caja/interbanking/envio-transferencias/preview-retiro', 'Caja\InterbankingEnvioTransferenciaController@previewRetiro')
    ->name('interbanking_envio_transferencias_preview_retiro');
Route::post('caja/interbanking/envio-transferencias/enviar', 'Caja\InterbankingEnvioTransferenciaController@enviar')
    ->name('interbanking_envio_transferencias_enviar');

// Banco Macro — exportación pagos por archivo (diskette); WS premium vía config macro.canal
Route::get('caja/frances/archivo-pago', 'Caja\FrancesArchivoPagoController@index')->name('frances_archivo_pago');
Route::get('caja/frances/archivo-pago/descargar', 'Caja\FrancesArchivoPagoController@descargar')->name('descargar_frances_archivo_pago');

Route::get('caja/macro/archivo-pago', 'Caja\MacroArchivoPagoController@index')->name('macro_archivo_pago');
Route::get('caja/macro/archivo-pago/descargar', 'Caja\MacroArchivoPagoController@descargar')->name('descargar_macro_archivo_pago');
Route::get('caja/macro/archivo-pago/{formato}', 'Caja\MacroArchivoPagoController@exportar')
    ->name('lista_macro_archivo_pago')
    ->where('formato', 'PDF|EXCEL|CSV');

// Modulo de compras

/*
 * Condiciones de pago
 */

Route::get('compras/condicionpago', 'Compras\CondicionpagoController@index')->name('condicionpago');
Route::get('compras/condicionpago/crear', 'Compras\CondicionpagoController@crear')->name('crear_condicionpago');
Route::post('compras/condicionpago', 'Compras\CondicionpagoController@guardar')->name('guardar_condicionpago');
Route::get('compras/condicionpago/{id}/editar', 'Compras\CondicionpagoController@editar')->name('editar_condicionpago');
Route::put('compras/condicionpago/{id}', 'Compras\CondicionpagoController@actualizar')->name('actualizar_condicionpago');
Route::delete('compras/condicionpago/{id}', 'Compras\CondicionpagoController@eliminar')->name('eliminar_condicionpago');

/*
 * Condiciones de compra
 */

Route::get('compras/condicioncompra', 'Compras\CondicioncompraController@index')->name('condicioncompra');
Route::get('compras/condicioncompra/crear', 'Compras\CondicioncompraController@crear')->name('crear_condicioncompra');
Route::post('compras/condicioncompra', 'Compras\CondicioncompraController@guardar')->name('guardar_condicioncompra');
Route::get('compras/condicioncompra/{id}/editar', 'Compras\CondicioncompraController@editar')->name('editar_condicioncompra');
Route::put('compras/condicioncompra/{id}', 'Compras\CondicioncompraController@actualizar')->name('actualizar_condicioncompra');
Route::delete('compras/condicioncompra/{id}', 'Compras\CondicioncompraController@eliminar')->name('eliminar_condicioncompra');

/*
 * Condiciones de entrega
 */

Route::get('compras/condicionentrega', 'Compras\CondicionentregaController@index')->name('condicionentrega');
Route::get('compras/condicionentrega/crear', 'Compras\CondicionentregaController@crear')->name('crear_condicionentrega');
Route::post('compras/condicionentrega', 'Compras\CondicionentregaController@guardar')->name('guardar_condicionentrega');
Route::get('compras/condicionentrega/{id}/editar', 'Compras\CondicionentregaController@editar')->name('editar_condicionentrega');
Route::put('compras/condicionentrega/{id}', 'Compras\CondicionentregaController@actualizar')->name('actualizar_condicionentrega');
Route::delete('compras/condicionentrega/{id}', 'Compras\CondicionentregaController@eliminar')->name('eliminar_condicionentrega');

/*
 * Tipos de ahorro (KPI de ahorro en requisición y OC)
 */
Route::get('compras/tipoahorro', 'Compras\TipoAhorroController@index')->name('tipoahorro');
Route::get('compras/tipoahorro/crear', 'Compras\TipoAhorroController@crear')->name('crear_tipoahorro');
Route::post('compras/tipoahorro', 'Compras\TipoAhorroController@guardar')->name('guardar_tipoahorro');
Route::get('compras/tipoahorro/{id}/editar', 'Compras\TipoAhorroController@editar')->name('editar_tipoahorro');
Route::put('compras/tipoahorro/{id}', 'Compras\TipoAhorroController@actualizar')->name('actualizar_tipoahorro');
Route::delete('compras/tipoahorro/{id}', 'Compras\TipoAhorroController@eliminar')->name('eliminar_tipoahorro');

/*
 * Tipos de empresa
 */

Route::get('compras/tipoempresa', 'Compras\TipoempresaController@index')->name('tipoempresa');
Route::get('compras/tipoempresa/crear', 'Compras\TipoempresaController@crear')->name('crear_tipoempresa');
Route::post('compras/tipoempresa', 'Compras\TipoempresaController@guardar')->name('guardar_tipoempresa');
Route::get('compras/tipoempresa/{id}/editar', 'Compras\TipoempresaController@editar')->name('editar_tipoempresa');
Route::put('compras/tipoempresa/{id}', 'Compras\TipoempresaController@actualizar')->name('actualizar_tipoempresa');
Route::delete('compras/tipoempresa/{id}', 'Compras\TipoempresaController@eliminar')->name('eliminar_tipoempresa');

/*
 * Tipos de servicio de proveedor
 */

Route::get('compras/tiposervicio_proveedor', 'Compras\Tiposervicio_ProveedorController@index')->name('tiposervicio_proveedor');
Route::get('compras/tiposervicio_proveedor/crear', 'Compras\Tiposervicio_ProveedorController@crear')->name('crear_tiposervicio_proveedor');
Route::post('compras/tiposervicio_proveedor', 'Compras\Tiposervicio_ProveedorController@guardar')->name('guardar_tiposervicio_proveedor');
Route::get('compras/tiposervicio_proveedor/{id}/editar', 'Compras\Tiposervicio_ProveedorController@editar')->name('editar_tiposervicio_proveedor');
Route::put('compras/tiposervicio_proveedor/{id}', 'Compras\Tiposervicio_ProveedorController@actualizar')->name('actualizar_tiposervicio_proveedor');
Route::delete('compras/tiposervicio_proveedor/{id}', 'Compras\Tiposervicio_ProveedorController@eliminar')->name('eliminar_tiposervicio_proveedor');

/*
* Retenciones de ganancia
*/

Route::get('compras/retencionganancia', 'Compras\RetenciongananciaController@index')->name('retencionganancia');
Route::get('compras/retencionganancia/crear', 'Compras\RetenciongananciaController@crear')->name('crear_retencionganancia');
Route::post('compras/retencionganancia', 'Compras\RetenciongananciaController@guardar')->name('guardar_retencionganancia');
Route::get('compras/retencionganancia/{id}/editar', 'Compras\RetenciongananciaController@editar')->name('editar_retencionganancia');
Route::put('compras/retencionganancia/{id}', 'Compras\RetenciongananciaController@actualizar')->name('actualizar_retencionganancia');
Route::delete('compras/retencionganancia/{id}', 'Compras\RetenciongananciaController@eliminar')->name('eliminar_retencionganancia');

/*
 * Retenciones de iva
 */

Route::get('compras/retencioniva', 'Compras\RetencionivaController@index')->name('retencioniva');
Route::get('compras/retencioniva/crear', 'Compras\RetencionivaController@crear')->name('crear_retencioniva');
Route::post('compras/retencioniva', 'Compras\RetencionivaController@guardar')->name('guardar_retencioniva');
Route::get('compras/retencioniva/{id}/editar', 'Compras\RetencionivaController@editar')->name('editar_retencioniva');
Route::put('compras/retencioniva/{id}', 'Compras\RetencionivaController@actualizar')->name('actualizar_retencioniva');
Route::delete('compras/retencioniva/{id}', 'Compras\RetencionivaController@eliminar')->name('eliminar_retencioniva');

/*
 * Retenciones de suss
 */

Route::get('compras/retencionsuss', 'Compras\RetencionsussController@index')->name('retencionsuss');
Route::get('compras/retencionsuss/crear', 'Compras\RetencionsussController@crear')->name('crear_retencionsuss');
Route::post('compras/retencionsuss', 'Compras\RetencionsussController@guardar')->name('guardar_retencionsuss');
Route::get('compras/retencionsuss/{id}/editar', 'Compras\RetencionsussController@editar')->name('editar_retencionsuss');
Route::put('compras/retencionsuss/{id}', 'Compras\RetencionsussController@actualizar')->name('actualizar_retencionsuss');
Route::delete('compras/retencionsuss/{id}', 'Compras\RetencionsussController@eliminar')->name('eliminar_retencionsuss');

/*
 * Retenciones de IIBB
 */

Route::get('compras/retencionIIBB', 'Compras\RetencionIIBBController@index')->name('retencionIIBB');
Route::get('compras/retencionIIBB/crear', 'Compras\RetencionIIBBController@crear')->name('crear_retencionIIBB');
Route::post('compras/retencionIIBB', 'Compras\RetencionIIBBController@guardar')->name('guardar_retencionIIBB');
Route::get('compras/retencionIIBB/{id}/editar', 'Compras\RetencionIIBBController@editar')->name('editar_retencionIIBB');
Route::put('compras/retencionIIBB/{id}', 'Compras\RetencionIIBBController@actualizar')->name('actualizar_retencionIIBB');
Route::delete('compras/retencionIIBB/{id}', 'Compras\RetencionIIBBController@eliminar')->name('eliminar_retencionIIBB');

/*
 * Tipo de suspension de proveedores
 */

Route::get('compras/tiposuspensionproveedor', 'Compras\TiposuspensionproveedorController@index')->name('tiposuspensionproveedor');
Route::get('compras/tiposuspensionproveedor/crear', 'Compras\TiposuspensionproveedorController@crear')->name('crear_tiposuspensionproveedor');
Route::post('compras/tiposuspensionproveedor', 'Compras\TiposuspensionproveedorController@guardar')->name('guardar_tiposuspensionproveedor');
Route::get('compras/tiposuspensionproveedor/{id}/editar', 'Compras\TiposuspensionproveedorController@editar')->name('editar_tiposuspensionproveedor');
Route::put('compras/tiposuspensionproveedor/{id}', 'Compras\TiposuspensionproveedorController@actualizar')->name('actualizar_tiposuspensionproveedor');
Route::delete('compras/tiposuspensionproveedor/{id}', 'Compras\TiposuspensionproveedorController@eliminar')->name('eliminar_tiposuspensionproveedor');

/*
 * Sector legajo compra
 */

Route::get('compras/sector_legajocompra', 'Compras\SectorLegajocompraController@index')->name('consultar_sector_legajocompra');
Route::get('compras/sector_legajocompra/crear', 'Compras\SectorLegajocompraController@crear')->name('crear_sector_legajocompra');
Route::post('compras/sector_legajocompra', 'Compras\SectorLegajocompraController@guardar')->name('guardar_sector_legajocompra');
Route::get('compras/sector_legajocompra/{id}/editar', 'Compras\SectorLegajocompraController@editar')->name('editar_sector_legajocompra');
Route::put('compras/sector_legajocompra/{id}', 'Compras\SectorLegajocompraController@actualizar')->name('actualizar_sector_legajocompra');
Route::delete('compras/sector_legajocompra/{id}', 'Compras\SectorLegajocompraController@eliminar')->name('eliminar_sector_legajocompra');

/*
 * Columnas de iva compras
 */

Route::get('compras/columna_ivacompra', 'Compras\Columna_IvacompraController@index')->name('columna_ivacompra');
Route::get('compras/columna_ivacompra/crear', 'Compras\Columna_IvacompraController@crear')->name('crear_columna_ivacompra');
Route::post('compras/columna_ivacompra', 'Compras\Columna_IvacompraController@guardar')->name('guardar_columna_ivacompra');
Route::get('compras/columna_ivacompra/{id}/editar', 'Compras\Columna_IvacompraController@editar')->name('editar_columna_ivacompra');
Route::put('compras/columna_ivacompra/{id}', 'Compras\Columna_IvacompraController@actualizar')->name('actualizar_columna_ivacompra');
Route::delete('compras/columna_ivacompra/{id}', 'Compras\Columna_IvacompraController@eliminar')->name('eliminar_columna_ivacompra');

/*
 * Conceptos de iva compras
 */

Route::get('compras/concepto_ivacompra', 'Compras\Concepto_IvacompraController@index')->name('concepto_ivacompra');
Route::get('compras/lista-concepto-ivacompra/{formato?}/{busqueda?}', 'Compras\Concepto_IvacompraController@listar')->name('lista_concepto_ivacompra');
Route::get('compras/concepto_ivacompra/replicar-cuentas/{empresa_id}/{cuentacontabledebe_id}', 'Compras\Concepto_IvacompraController@replicarCuentasPorEmpresa')
    ->name('replicar_cuentas_concepto_ivacompra');
Route::post('compras/concepto_ivacompra/consulta', 'Compras\Concepto_IvacompraController@consultaConceptoIvacompra')->name('consulta_concepto_ivacompra');
Route::match(['get', 'post'], 'compras/concepto_ivacompra/resolver', 'Compras\Concepto_IvacompraController@resolverConceptoIvacompra')->name('resolver_concepto_ivacompra');
Route::get('compras/concepto_ivacompra/crear', 'Compras\Concepto_IvacompraController@crear')->name('crear_concepto_ivacompra');
Route::post('compras/concepto_ivacompra', 'Compras\Concepto_IvacompraController@guardar')->name('guardar_concepto_ivacompra');
Route::get('compras/concepto_ivacompra/{id}/editar', 'Compras\Concepto_IvacompraController@editar')->name('editar_concepto_ivacompra');
Route::put('compras/concepto_ivacompra/{id}', 'Compras\Concepto_IvacompraController@actualizar')->name('actualizar_concepto_ivacompra');
Route::delete('compras/concepto_ivacompra/{id}', 'Compras\Concepto_IvacompraController@eliminar')->name('eliminar_concepto_ivacompra');

/*
 * Tipo de transaccion de compras
 */

Route::get('compras/tipotransaccion_compra', 'Compras\Tipotransaccion_CompraController@index')->name('tipotransaccion_compra');
Route::get('compras/lista-tipotransaccion-compra/{formato?}/{busqueda?}', 'Compras\Tipotransaccion_CompraController@listar')->name('lista_tipotransaccion_compra');
Route::get('compras/tipotransaccion_compra/crear', 'Compras\Tipotransaccion_CompraController@crear')->name('crear_tipotransaccion_compra');
Route::get('compras/tipotransaccion_compra/arca-tipos-cbte', 'Compras\Tipotransaccion_CompraController@tiposCbteArca')->name('tipotransaccion_compra_arca_tipos_cbte');
Route::post('compras/tipotransaccion_compra', 'Compras\Tipotransaccion_CompraController@guardar')->name('guardar_tipotransaccion_compra');
Route::post('compras/tipotransaccion_compra/consultatipotransaccion', 'Compras\Tipotransaccion_CompraController@consultaTipotransaccionCompra')->name('consulta_tipotransaccion_compra');
Route::get('compras/tipotransaccion_compra/leer/{abreviatura}', 'Compras\Tipotransaccion_CompraController@leeUnTipotransaccionPorAbreviatura')->name('leer_tipotransaccion_compra_abreviatura');
Route::get('compras/tipotransaccion_compra/{id}/conceptos-iva', 'Compras\Tipotransaccion_CompraController@conceptosIvaPorTipo')->name('conceptos_iva_tipotransaccion_compra');
Route::get('compras/tipotransaccion_compra/{id}/editar', 'Compras\Tipotransaccion_CompraController@editar')->name('editar_tipotransaccion_compra');
Route::put('compras/tipotransaccion_compra/{id}', 'Compras\Tipotransaccion_CompraController@actualizar')->name('actualizar_tipotransaccion_compra');
Route::delete('compras/tipotransaccion_compra/{id}', 'Compras\Tipotransaccion_CompraController@eliminar')->name('eliminar_tipotransaccion_compra');

/*
 * Proveedores
 */

Route::get('compras/proveedor', 'Compras\ProveedorController@index')->name('proveedor');
Route::get('compras/proveedor/crear/{tipoalta?}', 'Compras\ProveedorController@crear')->name('crear_proveedor');
Route::post('compras/proveedor', 'Compras\ProveedorController@guardar')->name('guardar_proveedor');
Route::post('compras/proveedorprovisorio', 'Compras\ProveedorController@guardarClienteProvisorio')->name('guardar_proveedor_provisorio');
Route::get('compras/proveedor/{id}/editar', 'Compras\ProveedorController@editar')->name('editar_proveedor');
Route::post('compras/proveedor/{id}/validar-arca-padron', 'Compras\ProveedorController@validarArcaPadron')->name('validar_proveedor_arca_padron');
Route::post('compras/proveedor/{id}/validar-arca-apoc', 'Compras\ProveedorController@validarArcaApoc')->name('validar_proveedor_arca_apoc');
Route::put('compras/proveedor/{id}', 'Compras\ProveedorController@actualizar')->name('actualizar_proveedor');
Route::delete('compras/proveedor/{id}', 'Compras\ProveedorController@eliminar')->name('eliminar_proveedor');

Route::post('compras/proveedor/workbench/vista', 'Compras\ProveedorController@guardarVistaListado')->name('guardar_vista_listado_proveedor');
Route::delete('compras/proveedor/workbench/vista/{id}', 'Compras\ProveedorController@eliminarVistaListado')->name('eliminar_vista_listado_proveedor');
Route::post('compras/proveedor/workbench/columnas', 'Compras\ProveedorController@guardarColumnasListado')->name('guardar_columnas_listado_proveedor');
Route::post('compras/proveedor/workbench/etiquetas', 'Compras\ProveedorController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_proveedor');
Route::post('compras/proveedor/workbench/preview', 'Compras\ProveedorController@previewWorkbench')->name('preview_workbench_proveedor');
Route::post('compras/proveedor/consultaproveedor', 'Compras\ProveedorController@consultaProveedor')->name('consulta_proveedor');
Route::get('compras/proveedor/{id}/cbus-pago', 'Compras\ProveedorController@cbusPago')->name('cbus_pago_proveedor');
Route::get('compras/leerproveedor/{proveedor_id}', 'Compras\ProveedorController@leeProveedor')->name('leer_proveedor');
Route::get('compras/leerproveedorporcodigo/{codigo}', 'Compras\ProveedorController@leeProveedorPorCodigo')->name('leer_proveedor_por_codigo');
Route::get('compras/listaproveedor/{formato?}/{busqueda?}', 'Compras\ProveedorController@listar')->name('lista_proveedor');

Route::get('compras/listarcuentacorrienteproveedor/{id}', 'Compras\ProveedorController@listarCuentaCorriente')->name('listar_cuentacorriente_proveedor');
Route::get('compras/proveedor/editacuentacorriente/{id}', 'Compras\ProveedorController@editarCuentaCorriente')->name('editar_cuentacorriente_proveedor');
Route::get('compras/listarencuestaproveedor/{id}', 'Compras\ProveedorController@listarEncuesta')->name('listar_encuesta_proveedor');
Route::get('compras/listarrequisicionproveedor/{id}', 'Compras\ProveedorController@listarRequisicion')->name('listar_requisicion_proveedor');
Route::get('compras/listar_ordencompra_proveedor/{id}', 'Compras\ProveedorController@listarOrdencompra')->name('listar_ordencompra_proveedor');

Route::get('compras/genera_proveedor_encuesta/{proveedor_id}/{encuesta_id}/{origen}/{hash}', 'Compras\ProveedorController@generarEncuesta')->name('generar_proveedor_encuesta');
Route::post('compras/guardar_proveedor_encuesta', 'Compras\ProveedorController@guardarEncuesta')->name('guardar_proveedor_encuesta');

/*
 * Cuenta corriente de proveedores
 */

Route::get('compras/proveedor/leercuentacorrienteaplicacion/{id}', 'Compras\ProveedorController@leerCuentaCorrienteAplicacion')->name('leer_cuentacorriente_aplicacion_proveedor');

Route::get('compras/aplicacion-cuentacorriente', 'Compras\AplicacionCcProveedorComprobanteController@index')->name('aplicacion_cc_proveedor');
Route::get('compras/aplicacion-cuentacorriente/listado/{formato?}', 'Compras\AplicacionCcProveedorComprobanteController@listar')->name('lista_aplicacion_cc_proveedor');
Route::post('compras/aplicacion-cuentacorriente/workbench/vista', 'Compras\AplicacionCcProveedorComprobanteController@guardarVistaListado')->name('guardar_vista_listado_aplicacion_cc_proveedor');
Route::delete('compras/aplicacion-cuentacorriente/workbench/vista/{id}', 'Compras\AplicacionCcProveedorComprobanteController@eliminarVistaListado')->name('eliminar_vista_listado_aplicacion_cc_proveedor');
Route::post('compras/aplicacion-cuentacorriente/workbench/columnas', 'Compras\AplicacionCcProveedorComprobanteController@guardarColumnasListado')->name('guardar_columnas_listado_aplicacion_cc_proveedor');
Route::post('compras/aplicacion-cuentacorriente/workbench/etiquetas', 'Compras\AplicacionCcProveedorComprobanteController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_aplicacion_cc_proveedor');
Route::post('compras/aplicacion-cuentacorriente/workbench/preview', 'Compras\AplicacionCcProveedorComprobanteController@previewWorkbench')->name('preview_workbench_aplicacion_cc_proveedor');
Route::get('compras/aplicacion-cuentacorriente/comprobante/{id}/imprimir', 'Compras\AplicacionCcProveedorComprobanteController@imprimir')->name('imprimir_aplicacion_cc_proveedor')->where('id', '[0-9]+');
Route::post('compras/aplicacion-cuentacorriente/comprobante/{id}/anular', 'Compras\AplicacionCcProveedorComprobanteController@anular')->name('anular_aplicacion_cc_proveedor')->where('id', '[0-9]+');
Route::get('compras/aplicacion-cuentacorriente/nueva', 'Compras\ProveedorCuentacorrienteAplicacionController@index')->name('aplicacion_cuentacorriente_proveedor')->middleware('modo.consulta');
Route::get('compras/aplicacion-cuentacorriente/api/pendientes', 'Compras\ProveedorCuentacorrienteAplicacionController@apiPendientes')->name('api_pendientes_aplicacion_cuentacorriente_proveedor');
Route::get('compras/aplicacion-cuentacorriente/api/sugerir', 'Compras\ProveedorCuentacorrienteAplicacionController@apiSugerir')->name('api_sugerir_aplicacion_cuentacorriente_proveedor');
Route::post('compras/aplicacion-cuentacorriente/aplicar', 'Compras\ProveedorCuentacorrienteAplicacionController@aplicar')->name('aplicar_cuentacorriente_proveedor');
Route::post('compras/aplicacion-cuentacorriente/{id}/desaplicar', 'Compras\ProveedorCuentacorrienteAplicacionController@desaplicar')->name('desaplicar_cuentacorriente_proveedor');

/*
 * Precarga de comprobantes de proveedores
 */

Route::get('compras/portal-proveedores', 'Compras\PortalProveedorController@index')->name('portal_proveedores');
Route::post('compras/portal-proveedores/pdf-ia/preview', 'Compras\PortalProveedorController@preview')->name('portal_proveedores_pdf_ia_preview');
Route::post('compras/portal-proveedores/pdf-ia/resolver-oc', 'Compras\PortalProveedorController@resolverOc')->name('portal_proveedores_pdf_ia_resolver_oc');
Route::post('compras/portal-proveedores/pdf-ia/resolver-sin-oc', 'Compras\PortalProveedorController@resolverSinOc')->name('portal_proveedores_pdf_ia_resolver_sin_oc');
Route::post('compras/portal-proveedores/pdf-ia/confirmar', 'Compras\PortalProveedorController@confirmar')->name('portal_proveedores_pdf_ia_confirmar');
Route::get('compras/portal-proveedores/facturas/{id}', 'Compras\PortalProveedorController@verFactura')->name('portal_proveedores_factura');

Route::get('compras/portal-proveedores/ordenes', 'Compras\PortalProveedorOrdencompraController@index')->name('portal_proveedores_ordenes');
Route::get('compras/portal-proveedores/ordenes/listar/{formato}', 'Compras\PortalProveedorOrdencompraController@exportar')->name('listar_portal_proveedores_ordenes');
Route::get('compras/portal-proveedores/ordenes/{id}', 'Compras\PortalProveedorOrdencompraController@show')->name('portal_proveedores_orden');

Route::get('compras/portal-proveedores/documentos', 'Compras\PortalProveedorDocumentoController@index')->name('portal_proveedores_documentos');
Route::post('compras/portal-proveedores/documentos', 'Compras\PortalProveedorDocumentoController@guardar')->name('guardar_portal_proveedores_documentos');
Route::get('compras/portal-proveedores/documentos/{id}/archivo', 'Compras\PortalProveedorDocumentoController@ver')->name('portal_proveedores_documento_archivo');

Route::get('compras/portal-proveedores/pagos', 'Compras\PortalProveedorPagoController@index')->name('portal_proveedores_pagos');
Route::get('compras/portal-proveedores/pagos/listar/{formato}', 'Compras\PortalProveedorPagoController@exportar')->name('listar_portal_proveedores_pagos');
Route::get('compras/portal-proveedores/pagos/{id}', 'Compras\PortalProveedorPagoController@show')->name('portal_proveedores_pago');
Route::get('compras/portal-proveedores/pagos/{id}/pdf', 'Compras\PortalProveedorPagoController@imprimir')->name('portal_proveedores_pago_pdf');
Route::get('compras/portal-proveedores/pagos/{id}/retencion/{retencionId}/pdf', 'Compras\PortalProveedorPagoController@imprimirRetencion')->name('portal_proveedores_retencion_pdf');
Route::get('compras/portal-proveedores/retenciones', 'Compras\PortalProveedorPagoController@retenciones')->name('portal_proveedores_retenciones');
Route::get('compras/portal-proveedores/retenciones/listar/{formato}', 'Compras\PortalProveedorPagoController@exportarRetenciones')->name('listar_portal_proveedores_retenciones');

Route::get('compras/precarga_comprobante_proveedor', 'Compras\Precarga_Comprobante_ProveedorController@index')->name('precarga_comprobante_proveedor');
Route::get('compras/precarga_comprobante_recepcion_error', 'Compras\Precarga_Comprobante_Recepcion_ErrorController@index')->name('precarga_comprobante_recepcion_error');
Route::get('compras/lista_precarga_comprobante_recepcion_error/{formato?}/{busqueda?}', 'Compras\Precarga_Comprobante_Recepcion_ErrorController@listar')->name('lista_precarga_comprobante_recepcion_error');
Route::post('compras/precarga_comprobante_proveedor/pdf-ia/preview', 'Compras\Precarga_Comprobante_ProveedorController@previewPdfIa')->name('precarga_comprobante_proveedor_pdf_ia_preview');
Route::post('compras/precarga_comprobante_proveedor/pdf-ia/resolver-oc', 'Compras\Precarga_Comprobante_ProveedorController@resolverOcPdfIa')->name('precarga_comprobante_proveedor_pdf_ia_resolver_oc');
Route::post('compras/precarga_comprobante_proveedor/pdf-ia/resolver-sin-oc', 'Compras\Precarga_Comprobante_ProveedorController@resolverSinOcPdfIa')->name('precarga_comprobante_proveedor_pdf_ia_resolver_sin_oc');
Route::post('compras/precarga_comprobante_proveedor/pdf-ia/confirmar', 'Compras\Precarga_Comprobante_ProveedorController@confirmarPdfIa')->name('precarga_comprobante_proveedor_pdf_ia_confirmar');
Route::get('compras/precarga_comprobante_proveedor/{id}/factura-pdf', 'Compras\Precarga_Comprobante_ProveedorController@verFacturaPdf')->name('precarga_comprobante_proveedor_factura_pdf');
Route::post('compras/precarga_comprobante_proveedor/detectar-cargadas-anita', 'Compras\Precarga_Comprobante_ProveedorController@detectarCargadasEnAnita')->name('detectar_precargas_comprobante_proveedor_cargadas_anita');
Route::post('compras/precarga_comprobante_proveedor/{id}/marcar-cargada-anita', 'Compras\Precarga_Comprobante_ProveedorController@marcarCargadaEnAnita')->name('marcar_precarga_comprobante_proveedor_cargada_anita');
Route::post('compras/precarga_comprobante_proveedor/{id}/generar-comprobante', 'Compras\Comprobante_ProveedorController@generarDesdePrecarga')->name('generar_comprobante_desde_precarga');
Route::get('compras/precarga_comprobante_proveedor/crear', 'Compras\Precarga_Comprobante_ProveedorController@crear')->name('crear_precarga_comprobante_proveedor');
Route::post('compras/precarga_comprobante_proveedor', 'Compras\Precarga_Comprobante_ProveedorController@guardar')->name('guardar_precarga_comprobante_proveedor');
Route::get('compras/precarga_comprobante_proveedor/{id}/editar', 'Compras\Precarga_Comprobante_ProveedorController@editar')->name('editar_precarga_comprobante_proveedor')->middleware('auth');
Route::put('compras/precarga_comprobante_proveedor/{id}', 'Compras\Precarga_Comprobante_ProveedorController@actualizar')->name('actualizar_precarga_comprobante_proveedor');
Route::delete('compras/precarga_comprobante_proveedor/{id}', 'Compras\Precarga_Comprobante_ProveedorController@eliminar')->name('eliminar_precarga_comprobante_proveedor');

Route::get('compras/lista_precarga_comprobante_proveedor/{formato?}/{busqueda?}', 'Compras\Precarga_Comprobante_ProveedorController@listar')->name('lista_precarga_comprobante_proveedor');

// Tracking de facturas: consulta transversal de comprobantes + acceso al PDF.
Route::get('compras/tracking-facturas', 'Compras\TrackingFacturasController@index')->name('tracking_facturas');
Route::get('compras/tracking-facturas/{id}/pdf', 'Compras\TrackingFacturasController@verPdf')->name('tracking_facturas_pdf');
Route::post('compras/tracking-facturas/sincronizar-pagina', 'Compras\TrackingFacturasController@sincronizarPagina')->name('tracking_facturas_sincronizar_pagina');
Route::get('compras/lista_tracking_facturas/{formato?}/{busqueda?}', 'Compras\TrackingFacturasController@listar')->name('lista_tracking_facturas');

// Crown: solicitudes de retiro (p-cargasolret) → Interbanking + CVU (Francés o Macro).
Route::get('compras/solicitud-retiro', 'Compras\SolicitudRetiroCrownController@index')->name('solicitud_retiro_crown');
Route::post('compras/solicitud-retiro', 'Compras\SolicitudRetiroCrownController@generar')->name('generar_solicitud_retiro_crown');
Route::get('compras/solicitud-retiro/descargar/{tipo}', 'Compras\SolicitudRetiroCrownController@descargar')
    ->name('descargar_solicitud_retiro_crown')
    ->where('tipo', 'interbanking|cvu|frances|zip');

Route::get('compras/comprobante-proveedor', 'Compras\Comprobante_ProveedorController@index')->name('comprobante_proveedor');
Route::post('compras/comprobante-proveedor/workbench/vista', 'Compras\Comprobante_ProveedorController@guardarVistaListado')->name('guardar_vista_listado_comprobante_proveedor');
Route::delete('compras/comprobante-proveedor/workbench/vista/{id}', 'Compras\Comprobante_ProveedorController@eliminarVistaListado')->name('eliminar_vista_listado_comprobante_proveedor')->whereNumber('id');
Route::post('compras/comprobante-proveedor/workbench/columnas', 'Compras\Comprobante_ProveedorController@guardarColumnasListado')->name('guardar_columnas_listado_comprobante_proveedor');
Route::post('compras/comprobante-proveedor/workbench/etiquetas', 'Compras\Comprobante_ProveedorController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_comprobante_proveedor');
Route::post('compras/comprobante-proveedor/workbench/preview', 'Compras\Comprobante_ProveedorController@previewWorkbench')->name('preview_workbench_comprobante_proveedor');
Route::get('compras/comprobante-proveedor/opciones-carga', 'Compras\Comprobante_ProveedorController@opcionesCarga')->name('comprobante_proveedor_opciones_carga');
Route::get('compras/comprobante-proveedor/tipo-carga', 'Compras\Comprobante_ProveedorController@recordarTipoCarga')->name('comprobante_proveedor_tipo_carga');
Route::get('compras/comprobante-proveedor/resolver-oc', 'Compras\Comprobante_ProveedorController@resolverOrdencompraParaAlta')->name('comprobante_proveedor_resolver_oc');
Route::get('compras/lista_comprobante_proveedor/{formato?}/{busqueda?}', 'Compras\Comprobante_ProveedorController@listar')->name('lista_comprobante_proveedor');
Route::get('compras/comprobante-proveedor/plan-cuotas', 'Compras\ComprobanteProveedorPlanCuotasController@index')->name('plan_cuotas_comprobante_proveedor');
Route::get('compras/comprobante-proveedor/plan-cuotas/{id}', 'Compras\ComprobanteProveedorPlanCuotasController@editar')->name('editar_plan_cuotas_comprobante_proveedor')->whereNumber('id');
Route::post('compras/comprobante-proveedor/plan-cuotas/{id}', 'Compras\ComprobanteProveedorPlanCuotasController@actualizar')->name('actualizar_plan_cuotas_comprobante_proveedor')->whereNumber('id');
Route::get('compras/comprobante-proveedor/crear', 'Compras\Comprobante_ProveedorController@crear')->name('crear_comprobante_proveedor');
Route::get('compras/comprobante-proveedor/api/cotizacion-moneda-fecha', 'Compras\Comprobante_ProveedorController@apiCotizacionMonedaFecha')->name('comprobante_proveedor_cotizacion_moneda_fecha');
Route::get('compras/comprobante-proveedor/api/aviso-factura-anita', 'Compras\Comprobante_ProveedorController@apiAvisoFacturaYaEnAnita')->name('comprobante_proveedor_aviso_factura_anita');
Route::get('compras/comprobante-proveedor/api/verificar-duplicado-cabecera', 'Compras\Comprobante_ProveedorController@apiVerificarDuplicadoCabecera')->name('comprobante_proveedor_verificar_duplicado_cabecera');
Route::post('compras/comprobante-proveedor/api/constatar-wscdc', 'Compras\Comprobante_ProveedorController@apiConstatarWscdc')->name('comprobante_proveedor_constatar_wscdc');
Route::get('compras/comprobante-proveedor/api/sincronizar-oc-com', 'Compras\Comprobante_ProveedorController@apiSincronizarOcComAlta')->name('comprobante_proveedor_sincronizar_oc_com');
Route::get('compras/comprobante-proveedor/api/sugerir-leyenda-oc', 'Compras\Comprobante_ProveedorController@apiSugerirLeyendaOc')->name('comprobante_proveedor_sugerir_leyenda_oc');
Route::post('compras/comprobante-proveedor', 'Compras\Comprobante_ProveedorController@guardar')->name('guardar_comprobante_proveedor')->middleware(\App\Http\Middleware\LibroIvaDigitalControlGrabacion::class.':comprobante_proveedor');
Route::get('compras/comprobante-proveedor/{id}/editar', 'Compras\Comprobante_ProveedorController@editar')->name('editar_comprobante_proveedor')->middleware('modo.consulta');
Route::put('compras/comprobante-proveedor/{id}', 'Compras\Comprobante_ProveedorController@actualizar')->name('actualizar_comprobante_proveedor')->middleware(\App\Http\Middleware\LibroIvaDigitalControlGrabacion::class.':comprobante_proveedor');
Route::delete('compras/comprobante-proveedor/{id}', 'Compras\Comprobante_ProveedorController@eliminar')->name('eliminar_comprobante_proveedor')->middleware(\App\Http\Middleware\LibroIvaDigitalControlGrabacion::class.':comprobante_proveedor_eliminar');
Route::delete('compras/comprobante-proveedor/{id}/con-precarga', 'Compras\Comprobante_ProveedorController@eliminarConPrecarga')->name('eliminar_comprobante_proveedor_con_precarga')->middleware(\App\Http\Middleware\LibroIvaDigitalControlGrabacion::class.':comprobante_proveedor_eliminar');
// put/patch: el form de edición spoofea `_method`, y el preview serializa el form completo.
Route::match(['get', 'post', 'put', 'patch'], 'compras/comprobante-proveedor/preview-asiento', 'Compras\Comprobante_ProveedorController@previewAsientoContable')->name('preview_asiento_comprobante_proveedor_nuevo');
Route::match(['get', 'post', 'put', 'patch'], 'compras/comprobante-proveedor/{id}/preview-asiento', 'Compras\Comprobante_ProveedorController@previewAsientoContable')->name('preview_asiento_comprobante_proveedor');
Route::post('compras/comprobante-proveedor/{id}/contabilizar', 'Compras\Comprobante_ProveedorController@contabilizar')->name('contabilizar_comprobante_proveedor');
Route::get('compras/comprobante-proveedor/{id}/reverso-contable/preview', 'Compras\Comprobante_ProveedorController@previsualizarReversoContable')->name('preview_reverso_contable_comprobante_proveedor')->whereNumber('id');
Route::post('compras/comprobante-proveedor/{id}/reverso-contable', 'Compras\Comprobante_ProveedorController@revertirContable')->name('revertir_contable_comprobante_proveedor')->whereNumber('id');
Route::post('compras/comprobante-proveedor/{id}/bienes-uso-provisorios', 'Compras\Comprobante_ProveedorController@guardarBienesUsoProvisorios')->name('guardar_bienes_uso_provisorios_comprobante_proveedor');
Route::post('compras/comprobante-proveedor/{id}/liberar-bloqueo-pago', 'Compras\Comprobante_ProveedorController@liberarBloqueoPago')->name('liberar_bloqueo_pago_comprobante_proveedor');
Route::post('compras/comprobante-proveedor/{id}/excluir-circuito-pago', 'Compras\Comprobante_ProveedorController@excluirCircuitoPago')->name('excluir_circuito_pago_comprobante_proveedor');
Route::get('compras/comprobante-proveedor/{id}/validacion-abono', 'Compras\ContratoValidacionAbonoController@editarComprobante')->name('editar_validacion_abono_comprobante');
Route::post('compras/comprobante-proveedor/{id}/validacion-abono', 'Compras\ContratoValidacionAbonoController@guardarComprobante')->name('guardar_validacion_abono_comprobante');
Route::post('compras/comprobante-proveedor/validar-proveedor-arca', 'Compras\Comprobante_ProveedorController@validarProveedorArcaPadron')->name('comprobante_proveedor_validar_proveedor_arca');
Route::post('compras/comprobante-proveedor/validar-proveedor-arca-apoc', 'Compras\Comprobante_ProveedorController@validarProveedorArcaApoc')->name('comprobante_proveedor_validar_proveedor_arca_apoc');
Route::get('compras/comprobante-proveedor/{id}/factura-pdf', 'Compras\Comprobante_ProveedorController@verFacturaPdf')->name('comprobante_proveedor_factura_pdf');
Route::get('compras/comprobante-proveedor/{id}/documentos-relacionados', 'Compras\Comprobante_ProveedorController@documentosRelacionados')->name('comprobante_proveedor_documentos_relacionados');
Route::get('compras/comprobante-proveedor/{id}/archivo/{archivo}', 'Compras\Comprobante_ProveedorController@descargarArchivo')->name('comprobante_proveedor_archivo');

Route::get('compras/configuracion-comprobante-proveedor', 'Compras\ConfiguracionComprobanteProveedorController@index')->name('configuracion_comprobante_proveedor');
Route::put('compras/configuracion-comprobante-proveedor', 'Compras\ConfiguracionComprobanteProveedorController@actualizar')->name('actualizar_configuracion_comprobante_proveedor');
Route::post('compras/configuracion-comprobante-proveedor/tolerancias', 'Compras\ConfiguracionComprobanteProveedorController@guardarTolerancias')->name('guardar_tolerancias_comprobante_proveedor');
Route::post('compras/configuracion-comprobante-proveedor/tolerancia-tc', 'Compras\ConfiguracionComprobanteProveedorController@guardarToleranciaTc')->name('guardar_tolerancia_tc_comprobante_proveedor');
Route::post('compras/configuracion-comprobante-proveedor/destinatarios-tc', 'Compras\ConfiguracionComprobanteProveedorController@guardarDestinatariosTc')->name('guardar_destinatarios_tc_comprobante_proveedor');
Route::post('compras/configuracion-comprobante-proveedor/tolerancia-anticipo', 'Compras\ConfiguracionComprobanteProveedorController@guardarToleranciaAnticipo')->name('guardar_tolerancia_anticipo_comprobante_proveedor');
Route::post('compras/configuracion-comprobante-proveedor/destinatarios-anticipo', 'Compras\ConfiguracionComprobanteProveedorController@guardarDestinatariosAnticipo')->name('guardar_destinatarios_anticipo_comprobante_proveedor');

Route::get('compras/pagoproveedor', 'Compras\PagoproveedorController@index')->name('pagoproveedor');
Route::get('compras/listapagoproveedor/{formato?}/{busqueda?}', 'Compras\PagoproveedorController@listar')->name('lista_pagoproveedor');
Route::post('compras/pagoproveedor/workbench/preview', 'Compras\PagoproveedorController@previewWorkbench')->name('preview_workbench_pagoproveedor');
Route::post('compras/pagoproveedor/workbench/vista', 'Compras\PagoproveedorController@guardarVistaListado')->name('guardar_vista_listado_pagoproveedor');
Route::delete('compras/pagoproveedor/workbench/vista/{id}', 'Compras\PagoproveedorController@eliminarVistaListado')->name('eliminar_vista_listado_pagoproveedor')->whereNumber('id');
Route::post('compras/pagoproveedor/workbench/columnas', 'Compras\PagoproveedorController@guardarColumnasListado')->name('guardar_columnas_listado_pagoproveedor');
Route::post('compras/pagoproveedor/workbench/etiquetas', 'Compras\PagoproveedorController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_pagoproveedor');
Route::post('compras/pagoproveedor/workbench/enviar', 'Compras\PagoproveedorController@enviarListado')->name('enviar_listado_pagoproveedor');
Route::post('compras/pagoproveedor/workbench/quitar-grafico', 'Compras\PagoproveedorController@quitarGraficoListado')->name('quitar_grafico_pagoproveedor');
Route::post('compras/pagoproveedor/workbench/envio/{id}/baja', 'Compras\PagoproveedorController@bajaEnvioProgramado')->name('baja_envio_pagoproveedor')->whereNumber('id');
Route::post('listado/workbench/quitar-grafico', 'Listado\ListadoVisualController@quitarGrafico')->name('quitar_grafico_listado');
Route::get('compras/pagoproveedor/crear', 'Compras\PagoproveedorController@crear')->name('crear_pagoproveedor');
Route::post('compras/pagoproveedor', 'Compras\PagoproveedorController@guardar')->name('guardar_pagoproveedor');
Route::get('compras/pagoproveedor/{id}/editar', 'Compras\PagoproveedorController@editar')->name('editar_pagoproveedor')->middleware('modo.consulta');
Route::put('compras/pagoproveedor/{id}', 'Compras\PagoproveedorController@actualizar')->name('actualizar_pagoproveedor')->middleware('modo.consulta');
Route::post('compras/pagoproveedor/{id}/confirmar', 'Compras\PagoproveedorController@confirmar')->name('confirmar_pagoproveedor');
Route::delete('compras/pagoproveedor/{id}', 'Compras\PagoproveedorController@eliminar')->name('eliminar_pagoproveedor');
Route::post('compras/pagoproveedor/{id}/anular', 'Compras\PagoproveedorController@anularFisicamente')->name('anular_pagoproveedor');
Route::post('compras/pagoproveedor/opp-ingreso/{id}/anular', 'Compras\PagoproveedorController@anularOppIngresoEgreso')->name('anular_opp_ingreso_pagoproveedor')->whereNumber('id');
Route::post('compras/pagoproveedor/{id}/revertir', 'Compras\PagoproveedorController@revertir')->name('revertir_pagoproveedor');
Route::get('compras/pagoproveedor/{id}/deshacer-aop/plan', 'Compras\PagoproveedorController@planDeshacerAop')->name('plan_deshacer_aop_pagoproveedor');
Route::post('compras/pagoproveedor/{id}/deshacer-aop', 'Compras\PagoproveedorController@deshacerAop')->name('deshacer_aop_pagoproveedor');
Route::get('compras/pagoproveedor/{id}/devolver-retenciones/datos', 'Compras\PagoproveedorController@datosDevolverRetenciones')->name('datos_devolver_retenciones_pagoproveedor');
Route::post('compras/pagoproveedor/{id}/devolver-retenciones', 'Compras\PagoproveedorController@devolverRetenciones')->name('devolver_retenciones_pagoproveedor');
Route::post('compras/pagoproveedor/{id}/marcar-pagada', 'Compras\PagoproveedorController@marcarPagada')->name('marcar_pagada_pagoproveedor');
Route::post('compras/pagoproveedor/{id}/marcar-conciliada', 'Compras\PagoproveedorController@marcarConciliada')->name('marcar_conciliada_pagoproveedor');
Route::get('compras/pagoproveedor/api/deuda-proveedor', 'Compras\PagoproveedorController@apiDeudaProveedor')->name('api_deuda_pagoproveedor');
Route::post('compras/pagoproveedor/api/importar-deuda-anita', 'Compras\PagoproveedorController@apiImportarDeudaAnita')->name('api_importar_deuda_anita_pagoproveedor');
Route::post('compras/pagoproveedor/api/calcular-retenciones', 'Compras\PagoproveedorController@apiCalcularRetenciones')->name('api_calcular_retenciones_pagoproveedor');
Route::post('compras/pagoproveedor/api/genera-asiento', 'Compras\PagoproveedorController@generaAsientoContable')->name('api_genera_asiento_pagoproveedor');
Route::get('compras/pagoproveedor/{id}/imprimir', 'Compras\PagoproveedorController@imprimir')->name('imprimir_pagoproveedor');
Route::get('compras/pagoproveedor/{id}/documentos-relacionados', 'Compras\PagoproveedorController@documentosRelacionados')->name('pagoproveedor_documentos_relacionados');
Route::get('compras/pagoproveedor/{id}/retencion/{retencionId}/imprimir', 'Compras\PagoproveedorController@imprimirRetencion')->name('imprimir_retencion_pagoproveedor');
Route::get('compras/pagoproveedor/envio-masivo', 'Compras\PagoproveedorEnvioMasivoController@index')->name('pagoproveedor_envio_masivo');
Route::post('compras/pagoproveedor/envio-masivo', 'Compras\PagoproveedorEnvioMasivoController@enviar')->name('pagoproveedor_envio_masivo_enviar');
Route::get('compras/pagoproveedor/{id}/datos-envio-proveedor', 'Compras\PagoproveedorController@datosEnvioProveedor')->name('pagoproveedor_datos_envio_proveedor');
Route::post('compras/pagoproveedor/{id}/enviar-proveedor', 'Compras\PagoproveedorController@enviarProveedor')->name('pagoproveedor_enviar_proveedor');

/*
 * Propuesta de pagos (lote / proyección) + cash position
 */
Route::get('compras/configuracion-propuesta-pago', 'Compras\ConfiguracionPropuestaPagoController@index')->name('configuracion_propuesta_pago');
Route::put('compras/configuracion-propuesta-pago', 'Compras\ConfiguracionPropuestaPagoController@actualizar')->name('actualizar_configuracion_propuesta_pago');

Route::get('compras/propuesta-pago', 'Compras\PropuestaPagoController@index')->name('propuesta_pago');
Route::get('compras/listar-propuesta-pago/{formato?}', 'Compras\PropuestaPagoController@listar')->name('listar_propuesta_pago');
Route::get('compras/propuesta-pago/crear', 'Compras\PropuestaPagoController@crear')->name('crear_propuesta_pago');
Route::post('compras/propuesta-pago', 'Compras\PropuestaPagoController@guardar')->name('guardar_propuesta_pago');
Route::get('compras/propuesta-pago/{id}/editar', 'Compras\PropuestaPagoController@editar')->name('editar_propuesta_pago');
Route::put('compras/propuesta-pago/{id}', 'Compras\PropuestaPagoController@actualizar')->name('actualizar_propuesta_pago');
Route::post('compras/propuesta-pago/{id}/agregar-lineas', 'Compras\PropuestaPagoController@agregarLineas')->name('agregar_lineas_propuesta_pago');
Route::delete('compras/propuesta-pago/{id}', 'Compras\PropuestaPagoController@eliminar')->name('eliminar_propuesta_pago');

Route::get('compras/programa-pago', 'Compras\ProgramaPagoController@index')->name('programa_pago');
Route::get('compras/listar-programa-pago/{formato?}', 'Compras\ProgramaPagoController@listar')->name('listar_programa_pago');
Route::get('compras/programa-pago/configuracion', 'Compras\ProgramaPagoController@configuracion')->name('configuracion_programa_pago');
Route::put('compras/programa-pago/configuracion', 'Compras\ProgramaPagoController@actualizarConfiguracion')->name('actualizar_configuracion_programa_pago');
Route::get('compras/programa-pago/crear', 'Compras\ProgramaPagoController@crear')->name('crear_programa_pago');
Route::post('compras/programa-pago', 'Compras\ProgramaPagoController@guardar')->name('guardar_programa_pago');
Route::get('compras/programa-pago/{id}/editar', 'Compras\ProgramaPagoController@editar')->name('editar_programa_pago');
Route::put('compras/programa-pago/{id}', 'Compras\ProgramaPagoController@actualizar')->name('actualizar_programa_pago');
Route::delete('compras/programa-pago/{id}', 'Compras\ProgramaPagoController@eliminar')->name('eliminar_programa_pago');
Route::post('compras/programa-pago/{id}/refrescar-saldos', 'Compras\ProgramaPagoController@refrescarSaldos')->name('refrescar_saldos_programa_pago');
Route::post('compras/programa-pago/{id}/refrescar-cheques', 'Compras\ProgramaPagoController@refrescarCheques')->name('refrescar_cheques_programa_pago');
Route::post('compras/programa-pago/{id}/agregar-proveedor', 'Compras\ProgramaPagoController@agregarProveedor')->name('agregar_proveedor_programa_pago');
Route::post('compras/programa-pago/{id}/cerrar', 'Compras\ProgramaPagoController@cerrar')->name('cerrar_programa_pago');
Route::post('compras/programa-pago/{id}/reabrir', 'Compras\ProgramaPagoController@reabrir')->name('reabrir_programa_pago');
Route::post('compras/programa-pago/{id}/asignar-cheques', 'Compras\ProgramaPagoController@asignarCheques')->name('asignar_cheques_programa_pago');
Route::post('compras/programa-pago/{id}/desasignar-cheques', 'Compras\ProgramaPagoController@desasignarCheques')->name('desasignar_cheques_programa_pago');
Route::post('compras/programa-pago/{id}/aceptar-cheques-adelantados', 'Compras\ProgramaPagoController@aceptarChequesAdelantados')->name('aceptar_cheques_adelantados_programa_pago');
Route::post('compras/programa-pago/{id}/descartar-cheques-adelantados', 'Compras\ProgramaPagoController@descartarChequesAdelantados')->name('descartar_cheques_adelantados_programa_pago');
Route::post('compras/programa-pago/{id}/preparar-op', 'Compras\ProgramaPagoController@prepararGenerarOp')->name('preparar_op_programa_pago');
Route::post('compras/programa-pago/{id}/generar-op', 'Compras\ProgramaPagoController@generarOp')->name('generar_op_programa_pago');
Route::get('compras/programa-pago/{id}/ordenes-generadas', 'Compras\ProgramaPagoController@resultadoGenerarOp')->name('resultado_op_programa_pago');
Route::get('compras/programa-pago/{id}/exportar/{formato?}', 'Compras\ProgramaPagoController@exportarMatriz')->name('exportar_matriz_programa_pago');
Route::post('compras/propuesta-pago/{id}/enviar-aprobacion', 'Compras\PropuestaPagoController@enviarAprobacion')->name('enviar_aprobacion_propuesta_pago');
Route::post('compras/propuesta-pago/{id}/ejecutar', 'Compras\PropuestaPagoController@ejecutar')->name('ejecutar_propuesta_pago');
Route::post('compras/propuesta-pago/{id}/reabrir', 'Compras\PropuestaPagoController@reabrir')->name('reabrir_propuesta_pago');
Route::post('compras/propuesta-pago/{id}/reabrir-parcial', 'Compras\PropuestaPagoController@reabrirParcial')->name('reabrir_parcial_propuesta_pago');
Route::post('compras/propuesta-pago/{id}/clonar-delta', 'Compras\PropuestaPagoController@clonarDelta')->name('clonar_delta_propuesta_pago');
Route::post('compras/propuesta-pago/{id}/conciliar-bridge', 'Compras\PropuestaPagoController@conciliarBridge')->name('conciliar_bridge_propuesta_pago');
Route::post('compras/propuesta-pago/{id}/lote-bancario', 'Compras\PropuestaPagoController@generarLoteBancario')->name('generar_lote_bancario_propuesta_pago');
Route::get('compras/propuesta-pago/{id}/lote-bancario/exportar', 'Compras\PropuestaPagoController@exportarLoteBancario')->name('exportar_lote_bancario_propuesta_pago');
Route::post('compras/propuesta-pago/{id}/lote-bancario/marcar-enviado', 'Compras\PropuestaPagoController@marcarLoteEnviado')->name('marcar_lote_enviado_propuesta_pago');
Route::get('compras/propuesta-pago/{id}/auditoria', 'Compras\PropuestaPagoController@auditoria')->name('auditoria_propuesta_pago');
Route::get('compras/propuesta-pago/{id}/auditoria/pdf', 'Compras\PropuestaPagoController@exportarAuditoria')->name('exportar_auditoria_propuesta_pago');
Route::get('compras/propuesta-pago/{id}/imprimir', 'Compras\PropuestaPagoController@imprimir')->name('imprimir_propuesta_pago');
Route::get('compras/cash-position', 'Compras\CashPositionController@index')->name('cash_position');
Route::get('compras/tesoreria', 'Compras\TesoreriaCockpitController@index')->name('tesoreria_cockpit');
Route::get('compras/manual-propuesta-pago', 'Compras\ManualPropuestaPagoController@index')->name('manual_propuesta_pago');
Route::get('compras/manual-propuesta-pago/descargar-pdf', 'Compras\ManualPropuestaPagoController@descargarPdf')->name('manual_propuesta_pago_pdf');
Route::get('compras/manual-propuesta-pago/descargar-word', 'Compras\ManualPropuestaPagoController@descargarWord')->name('manual_propuesta_pago_word');
Route::get('compras/clearing-bancario', 'Compras\ClearingBancarioController@index')->name('clearing_bancario');
Route::post('compras/clearing-bancario/procesar', 'Compras\ClearingBancarioController@procesar')->name('procesar_clearing_bancario');
Route::post('compras/clearing-bancario/{id}/confirmar', 'Compras\ClearingBancarioController@confirmar')->name('confirmar_clearing_bancario');
Route::post('compras/clearing-bancario/{id}/rechazar', 'Compras\ClearingBancarioController@rechazar')->name('rechazar_clearing_bancario');
Route::post('compras/clearing-bancario/forzar', 'Compras\ClearingBancarioController@forzar')->name('forzar_clearing_bancario');

/*
 * Tabla de encuestas
 */

Route::get('compras/encuesta', 'Compras\EncuestaController@index')->name('consultar_encuesta');
Route::get('compras/encuesta/crear', 'Compras\EncuestaController@crear')->name('crear_encuesta');
Route::post('compras/encuesta', 'Compras\EncuestaController@guardar')->name('guardar_encuesta');
Route::get('compras/encuesta/{id}/editar', 'Compras\EncuestaController@editar')->name('editar_encuesta');
Route::put('compras/encuesta/{id}', 'Compras\EncuestaController@actualizar')->name('actualizar_encuesta');
Route::delete('compras/encuesta/{id}', 'Compras\EncuestaController@eliminar')->name('eliminar_encuesta');

/*
 * Requisiciones
 */

Route::post('compras/requisicion/{id}/confirmar', 'Compras\RequisicionController@confirmar')->name('confirmar_requisicion');
Route::get('compras/requisicion/{id}/centros-costo-arbol', 'Compras\RequisicionController@previewCentrocostoArbol')->name('centros_costo_arbol_requisicion');
Route::delete('compras/requisicion/{id}/provisorio', 'Compras\RequisicionController@eliminarProvisorio')->name('eliminar_requisicion_provisorio');
Route::get('compras/requisicion', 'Compras\RequisicionController@index')->name('consultar_requisicion');
Route::get('compras/requisicion/seguimiento-aprobacion', 'Compras\RequisicionController@seguimientoAprobacion')->name('seguimiento_aprobacion_requisicion');
Route::get('compras/requisicion-reporte', 'Compras\RequisicionReporteController@index')->name('reporte_requisicion_compras');
Route::get('compras/listar-requisicion-reporte/{formato?}', 'Compras\RequisicionReporteController@exportar')->name('listar_reporte_requisicion_compras');
Route::get('compras/proyeccion-pagos', 'Compras\ProyeccionPagosReporteController@index')->name('reporte_proyeccion_pagos');
Route::get('compras/listar-proyeccion-pagos/{formato?}', 'Compras\ProyeccionPagosReporteController@exportar')->name('listar_reporte_proyeccion_pagos');
Route::get('compras/programar-pagos', 'Compras\ProyeccionPagosProgramacionController@index')->name('programar_pagos_proveedor');
Route::post('compras/programar-pagos', 'Compras\ProyeccionPagosProgramacionController@grabar')->name('grabar_programar_pagos_proveedor');
Route::get('compras/listar-programar-pagos/{formato?}', 'Compras\ProyeccionPagosProgramacionController@exportar')->name('listar_programar_pagos_proveedor');
Route::get('compras/proveedor-cuentacorriente-reporte', 'Compras\ProveedorCuentacorrienteReporteController@index')->name('proveedor_cuentacorriente_reporte');
Route::get('compras/listar-proveedor-cuentacorriente-reporte/{formato}', 'Compras\ProveedorCuentacorrienteReporteController@exportar')->name('listar_proveedor_cuentacorriente_reporte');
Route::get('compras/pagos-sabana', 'Compras\PagosSabanaReporteController@index')->name('reporte_pagos_sabana');
Route::get('compras/listar-pagos-sabana/{formato?}', 'Compras\PagosSabanaReporteController@exportar')->name('listar_reporte_pagos_sabana');
Route::get('compras/requisicion/crear', 'Compras\RequisicionController@crear')->name('crear_requisicion');
Route::post('compras/requisicion', 'Compras\RequisicionController@guardar')->name('guardar_requisicion');
Route::get('compras/requisicion/{id}/editar', 'Compras\RequisicionController@editar')->name('editar_requisicion')->middleware('modo.consulta');
Route::get('compras/requisicion/{id}/imprimir-pdf', 'Compras\RequisicionController@imprimirPdf')->name('imprimir_pdf_requisicion');
Route::get('compras/requisicion/{id}/comprobantes-asociados', 'Compras\RequisicionController@comprobantesAsociados')->name('requisicion_comprobantes_asociados');
Route::get('compras/requisicion/{id}/documentos-relacionados', 'Compras\RequisicionController@documentosRelacionados')->name('requisicion_documentos_relacionados');
Route::get('compras/requisicion/{id}/archivo/{archivo}', 'Compras\RequisicionController@descargarArchivo')->name('requisicion_archivo');
Route::get('compras/requisicion/{requisicion}/presupuestos/{presupuesto}/pdf', 'Compras\RequisicionPresupuestoController@pdfPresupuesto')->name('requisicion_presupuesto_pdf');
Route::get('compras/requisicion/{requisicion}/presupuestos/{presupuesto}/imprimir', 'Compras\RequisicionPresupuestoController@formularioImpresionPresupuesto')->name('requisicion_presupuesto_impresion');
Route::get('compras/requisicion/{requisicion}/presupuestos/{presupuesto}/archivo/{archivo}/ver', 'Compras\RequisicionPresupuestoController@verArchivo')->name('requisicion_presupuesto_archivo_ver');
Route::get('compras/requisicion/{requisicion}/presupuestos/{presupuesto}', 'Compras\RequisicionPresupuestoController@show')->name('requisicion_presupuesto_show');
Route::post('compras/requisicion/{requisicion}/presupuestos', 'Compras\RequisicionPresupuestoController@store')->name('requisicion_presupuesto_store');
Route::put('compras/requisicion/{requisicion}/presupuestos/{presupuesto}', 'Compras\RequisicionPresupuestoController@update')->name('requisicion_presupuesto_update');
Route::delete('compras/requisicion/{requisicion}/presupuestos/{presupuesto}', 'Compras\RequisicionPresupuestoController@destroy')->name('requisicion_presupuesto_destroy');
Route::get('compras/requisicion/{requisicion}/presupuestos', 'Compras\RequisicionPresupuestoController@index')->name('requisicion_presupuestos_index');
Route::get('compras/requisicion/{id}/firmantes-retome-arbol', 'Compras\RequisicionController@firmantesRetomeArbol')->name('firmantes_retome_arbol_requisicion');
Route::post('compras/requisicion/{id}/enviar-arbol-aprobacion', 'Compras\RequisicionController@enviarArbolAprobacion')->name('enviar_arbol_requisicion');
Route::post('compras/requisicion/{id}/volver-compras', 'Compras\RequisicionController@volverCompras')->name('volver_compras_requisicion');
Route::post('compras/requisicion/{id}/marcar-cumplida', 'Compras\RequisicionController@marcarCumplida')->name('marcar_cumplida_requisicion');
Route::put('compras/requisicion/{id}', 'Compras\RequisicionController@actualizar')->name('actualizar_requisicion');
Route::delete('compras/requisicion/{id}', 'Compras\RequisicionController@eliminar')->name('eliminar_requisicion');
Route::get('compras/listarequisicion/{formato?}/{busqueda?}', 'Compras\RequisicionController@listar')->name('listar_requisicion');
Route::get('compras/leer_historia_requisicion/{requisicion_id}', 'Compras\RequisicionController@leerHistoriaRequisicion')->name('lee_historia_requisicion');
Route::get('compras/requisicion/aviso-arbol-grabacion', 'Compras\RequisicionController@avisoArbolGrabacion')->name('requisicion_aviso_arbol_grabacion');
Route::get('compras/requisicion/consulta-listas-precio-articulo', 'Compras\RequisicionController@consultaListasPrecioArticulo')->name('requisicion_consulta_listas_precio_articulo');
Route::get('compras/requisicion/precio-ultima-compra-articulo', 'Compras\RequisicionController@precioUltimaCompraArticulo')->name('requisicion_precio_ultima_compra_articulo');
Route::post('compras/requisicion/calcular-totales', 'Compras\RequisicionController@calcularTotales')->name('requisicion_calcular_totales');
Route::post('compras/requisicion/ahorro-calcular', 'Compras\RequisicionAhorroController@calcular')->name('requisicion_ahorro_calcular');
Route::get('compras/requisicion/ahorro-precio-anterior', 'Compras\RequisicionAhorroController@precioAnterior')->name('requisicion_ahorro_precio_anterior');
Route::post('compras/requisicion/{id}/guardar-ahorro', 'Compras\RequisicionAhorroController@guardar')->name('requisicion_guardar_ahorro')->where('id', '[0-9]+');
Route::post('compras/requisicion/consulta_partidagasto', 'Compras\RequisicionController@consultaPartidagastoRequisicion')->name('consulta_partidagasto_requisicion');
Route::get('compras/requisicion/leer_partidagasto/{partidagasto_id}', 'Compras\RequisicionController@leerPartidagastoRequisicionPorId')->name('leer_partidagasto_requisicion');
Route::get('compras/requisicion/visualizar/{id}/{hash}', 'Compras\RequisicionController@visualizar')->name('visualizar_requisicion');
Route::get('compras/requisicion/soloconsulta/{id}', 'Compras\RequisicionController@soloConsulta')->name('solo_consulta_requisicion');
Route::get('compras/requisicion/{id}/wizard-multiples-oc', 'Compras\OrdencompraController@wizardMultiplesDesdeRequisicion')->name('requisicion_wizard_multiples_oc');
Route::post('compras/requisicion/{id}/generar-multiples-oc', 'Compras\OrdencompraController@generarMultiplesOcDesdeRequisicion')->name('requisicion_generar_multiples_oc');

/*
 * Cumplimiento de requisiciones de compra (genera transferencia de mercadería)
 */
Route::get('compras/cumplir-requisicion-compra', 'Compras\CumplirRequisicionCompraController@index')->name('cumplir_requisicion_compra');
Route::get('compras/cumplir-requisicion-compra/crear', 'Compras\CumplirRequisicionCompraController@crear')->name('crear_cumplir_requisicion_compra');
Route::get('compras/cumplir-requisicion-compra/consulta', 'Compras\CumplirRequisicionCompraController@consultaRequisicion')->name('consulta_requisicion_compra_cumple');
Route::get('compras/cumplir-requisicion-compra/datos/{id}', 'Compras\CumplirRequisicionCompraController@datosRequisicion')->name('datos_requisicion_compra_cumple');
Route::get('compras/cumplir-requisicion-compra/saldo-articulo', 'Compras\CumplirRequisicionCompraController@saldoArticuloDeposito')->name('cumplir_requisicion_compra_saldo_articulo');
Route::get('compras/cumplir-requisicion-compra/pdf/{token?}', 'Compras\CumplirRequisicionCompraController@imprimirPdf')->name('pdf_cumplir_requisicion_compra');
Route::get('compras/lista-cumplir-requisicion-compra/{formato?}', 'Compras\CumplirRequisicionCompraController@listar')->name('lista_cumplir_requisicion_compra');
Route::post('compras/cumplir-requisicion-compra', 'Compras\CumplirRequisicionCompraController@grabar')->name('grabar_cumplir_requisicion_compra');
Route::get('compras/cumplir-requisicion-compra/{id}/imprimir-pdf', 'Compras\CumplirRequisicionCompraController@imprimirCumplimientoPdf')->name('imprimir_pdf_cumplir_requisicion_compra');
Route::put('compras/cumplir-requisicion-compra/{id}', 'Compras\CumplirRequisicionCompraController@actualizar')->name('actualizar_cumplir_requisicion_compra');
Route::post('compras/cumplir-requisicion-compra/{id}/revertir', 'Compras\CumplirRequisicionCompraController@revertir')->name('revertir_cumplir_requisicion_compra');
Route::get('compras/cumplir-requisicion-compra/{id}', 'Compras\CumplirRequisicionCompraController@consultar')->name('consultar_cumplir_requisicion_compra');

/*
 * Listas de precio proveedor
 */
Route::get('compras/listaprecio_proveedor', 'Compras\Listaprecio_ProveedorController@index')->name('consultar_listaprecio_proveedor');
Route::get('compras/listar_listaprecio_proveedor/{formato?}/{busqueda?}', 'Compras\Listaprecio_ProveedorController@listar')->name('listar_listaprecio_proveedor');
Route::get('compras/listaprecio_proveedor/crear', 'Compras\Listaprecio_ProveedorController@crear')->name('crear_listaprecio_proveedor');
Route::post('compras/listaprecio_proveedor/api/importar-preview', 'Compras\Listaprecio_ProveedorController@previewImportacion')->name('importar_preview_listaprecio_proveedor');
Route::post('compras/listaprecio_proveedor', 'Compras\Listaprecio_ProveedorController@guardar')->name('guardar_listaprecio_proveedor');
Route::get('compras/listaprecio_proveedor/{id}/exportar/{formato}', 'Compras\Listaprecio_ProveedorController@exportar')->name('exportar_listaprecio_proveedor');
Route::get('compras/listaprecio_proveedor/{id}/editar', 'Compras\Listaprecio_ProveedorController@editar')->name('editar_listaprecio_proveedor')->middleware('modo.consulta');
Route::put('compras/listaprecio_proveedor/{id}', 'Compras\Listaprecio_ProveedorController@actualizar')->name('actualizar_listaprecio_proveedor')->middleware('modo.consulta');
Route::delete('compras/listaprecio_proveedor/{id}', 'Compras\Listaprecio_ProveedorController@eliminar')->name('eliminar_listaprecio_proveedor');
Route::post('compras/listaprecio_proveedor/{id}/cambiar_estado', 'Compras\Listaprecio_ProveedorController@cambiarEstado')->name('cambiar_estado_listaprecio_proveedor');
Route::get('compras/leer_historia_listaprecio_proveedor/{listaprecio_proveedor_id}', 'Compras\Listaprecio_ProveedorController@leerHistoria')->name('lee_historia_listaprecio_proveedor');
Route::post('compras/listaprecio_proveedor/{id}/importar_excel', 'Compras\Listaprecio_ProveedorController@importarExcel')->name('importar_excel_listaprecio_proveedor');

/*
 * Ordenes de Compra
 */

Route::get('compras/ordencompra-reporte', 'Compras\OrdencompraReporteController@index')->name('reporte_ordencompra');
Route::get('compras/listar-ordencompra-reporte/{formato?}', 'Compras\OrdencompraReporteController@exportar')->name('listar_reporte_ordencompra');
Route::get('compras/contrato-vencimiento-reporte', 'Compras\ContratoVencimientoReporteController@index')->name('reporte_contrato_vencimiento');
Route::get('compras/listar-contrato-vencimiento-reporte/{formato?}', 'Compras\ContratoVencimientoReporteController@exportar')->name('listar_reporte_contrato_vencimiento');
Route::get('compras/historial-precios-articulo', 'Compras\HistorialPreciosArticuloController@index')->name('reporte_historial_precios_articulo');
Route::get('compras/listar-historial-precios-articulo/{formato?}', 'Compras\HistorialPreciosArticuloController@exportar')->name('listar_reporte_historial_precios_articulo');
Route::get('compras/ahorro-reporte', 'Compras\AhorroReporteController@index')->name('reporte_ahorro_compras');
Route::get('compras/listar-ahorro-reporte/{formato?}', 'Compras\AhorroReporteController@exportar')->name('listar_reporte_ahorro_compras');
Route::get('compras/ahorro-importacion', 'Compras\AhorroImportacionController@index')->name('importar_ahorro_compras');
Route::get('compras/ahorro-importacion/plantilla', 'Compras\AhorroImportacionController@plantilla')->name('importar_ahorro_compras_plantilla');
Route::post('compras/ahorro-importacion/previsualizar', 'Compras\AhorroImportacionController@previsualizar')->name('importar_ahorro_compras_previsualizar');
Route::post('compras/ahorro-importacion/confirmar', 'Compras\AhorroImportacionController@confirmar')->name('importar_ahorro_compras_confirmar');
Route::post('compras/ordencompra/{id}/guardar-ahorro', 'Compras\OrdencompraAhorroController@guardar')->name('ordencompra_guardar_ahorro');
Route::get('compras/articulo-cuenta-oc-reporte', 'Compras\ArticuloCuentaOcReporteController@index')->name('reporte_articulo_cuenta_oc');
Route::get('compras/listar-articulo-cuenta-oc-reporte/{formato?}', 'Compras\ArticuloCuentaOcReporteController@exportar')->name('listar_reporte_articulo_cuenta_oc');
Route::get('compras/proveedor-servicio-reporte', 'Compras\ProveedorServicioReporteController@index')->name('reporte_proveedor_servicio');
Route::get('compras/listar-proveedor-servicio-reporte/{formato?}', 'Compras\ProveedorServicioReporteController@exportar')->name('listar_reporte_proveedor_servicio');
Route::get('compras/comprobante-proveedor-imputacion-ap-reporte', 'Compras\ComprobanteProveedorImputacionApReporteController@index')->name('reporte_imputacion_ap_proveedor');
Route::get('compras/listar-comprobante-proveedor-imputacion-ap/{formato?}', 'Compras\ComprobanteProveedorImputacionApReporteController@exportar')->name('listar_reporte_imputacion_ap_proveedor');
Route::get('compras/iva-compras', 'Compras\IvaComprasReporteController@index')->name('iva_compras');
Route::get('compras/listar-iva-compras/{formato}', 'Compras\IvaComprasReporteController@exportar')->name('listar_iva_compras');
Route::get('compras/comprobantes-pdf-lote', 'Compras\ComprobantesPdfLoteReporteController@index')->name('comprobantes_pdf_lote');
Route::get('compras/comprobantes-pdf-lote/zip', 'Compras\ComprobantesPdfLoteReporteController@descargarZip')->name('comprobantes_pdf_lote_zip');
Route::get('compras/comprobantes-pdf-lote/servicios', 'Compras\ComprobantesPdfLoteReporteController@servicios')->name('comprobantes_pdf_lote_servicios');
Route::get('compras/comprobantes-pdf-lote/anita-pdf/{documento}', 'Compras\ComprobantesPdfLoteReporteController@verPdfAnita')->whereNumber('documento')->name('comprobantes_pdf_lote_anita_pdf');
Route::get('compras/pagoproveedor-pdf-lote', 'Compras\PagoproveedorPdfLoteController@index')->name('pagoproveedor_pdf_lote');
Route::get('compras/pagoproveedor-pdf-lote/descargar', 'Compras\PagoproveedorPdfLoteController@descargar')->name('pagoproveedor_pdf_lote_descargar');
Route::get('compras/proveedor-control-ganancias-reporte', 'Compras\ProveedorControlGananciasReporteController@index')->name('proveedor_control_ganancias_reporte');
Route::get('compras/listar-proveedor-control-ganancias-reporte/{formato}', 'Compras\ProveedorControlGananciasReporteController@exportar')->name('listar_proveedor_control_ganancias_reporte');
Route::get('compras/actividad-arca-retencion-ganancia', 'Compras\ActividadArcaRetencionGananciaController@index')->name('actividad_arca_retencion_ganancia');
Route::get('compras/listaactividad-arca-retencion-ganancia/{formato?}/{busqueda?}', 'Compras\ActividadArcaRetencionGananciaController@listar')->name('lista_actividad_arca_retencion_ganancia');
Route::post('compras/actividad-arca-retencion-ganancia/workbench/preview', 'Compras\ActividadArcaRetencionGananciaController@previewWorkbench')->name('preview_workbench_actividad_arca_retencion_ganancia');
Route::post('compras/actividad-arca-retencion-ganancia/workbench/vista', 'Compras\ActividadArcaRetencionGananciaController@guardarVistaListado')->name('guardar_vista_listado_actividad_arca_retencion_ganancia');
Route::delete('compras/actividad-arca-retencion-ganancia/workbench/vista/{id}', 'Compras\ActividadArcaRetencionGananciaController@eliminarVistaListado')->name('eliminar_vista_listado_actividad_arca_retencion_ganancia');
Route::post('compras/actividad-arca-retencion-ganancia/workbench/columnas', 'Compras\ActividadArcaRetencionGananciaController@guardarColumnasListado')->name('guardar_columnas_listado_actividad_arca_retencion_ganancia');
Route::post('compras/actividad-arca-retencion-ganancia/workbench/etiquetas', 'Compras\ActividadArcaRetencionGananciaController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_actividad_arca_retencion_ganancia');
Route::get('compras/actividad-arca-retencion-ganancia/crear', 'Compras\ActividadArcaRetencionGananciaController@crear')->name('crear_actividad_arca_retencion_ganancia');
Route::post('compras/actividad-arca-retencion-ganancia', 'Compras\ActividadArcaRetencionGananciaController@guardar')->name('guardar_actividad_arca_retencion_ganancia');
Route::get('compras/actividad-arca-retencion-ganancia/{id}/editar', 'Compras\ActividadArcaRetencionGananciaController@editar')->name('editar_actividad_arca_retencion_ganancia');
Route::put('compras/actividad-arca-retencion-ganancia/{id}', 'Compras\ActividadArcaRetencionGananciaController@actualizar')->name('actualizar_actividad_arca_retencion_ganancia');
Route::delete('compras/actividad-arca-retencion-ganancia/{id}', 'Compras\ActividadArcaRetencionGananciaController@eliminar')->name('eliminar_actividad_arca_retencion_ganancia');
Route::get('compras/kpi', 'Compras\KpiComprasController@index')->name('consultar_kpi_compras');
Route::get('compras/tablero-compras', 'Compras\ComprasTableroOcController@index')->name('consultar_tablero_compras');
Route::get('compras/listar-tablero-compras/{formato?}', 'Compras\ComprasTableroOcController@exportar')->name('listar_tablero_compras');

// Importaciones (comercio exterior compras)
Route::get('compras/importacion', 'Compras\ImportacionController@index')->name('importacion');
Route::get('compras/lista-importacion/{formato?}/{busqueda?}', 'Compras\ImportacionController@listar')->name('lista_importacion');
Route::get('compras/importacion/crear', 'Compras\ImportacionController@crear')->name('crear_importacion');
Route::post('compras/importacion', 'Compras\ImportacionController@guardar')->name('guardar_importacion');
Route::get('compras/importacion/cashflow', 'Compras\ImportacionController@cashflow')->name('importacion_cashflow');
Route::match(['get', 'post'], 'compras/importacion/simular', 'Compras\ImportacionController@simular')->name('importacion_simular');
Route::post('compras/importacion/workbench/vista', 'Compras\ImportacionController@guardarVistaListado')->name('guardar_vista_listado_importacion');
Route::delete('compras/importacion/workbench/vista/{id}', 'Compras\ImportacionController@eliminarVistaListado')->name('eliminar_vista_listado_importacion')->whereNumber('id');
Route::post('compras/importacion/workbench/columnas', 'Compras\ImportacionController@guardarColumnasListado')->name('guardar_columnas_listado_importacion');
Route::post('compras/importacion/workbench/etiquetas', 'Compras\ImportacionController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_importacion');
Route::post('compras/importacion/workbench/preview', 'Compras\ImportacionController@previewWorkbench')->name('preview_workbench_importacion');
Route::post('compras/importacion/consulta-ordencompra', 'Compras\ImportacionController@consultaOrdencompra')->name('importacion_consulta_ordencompra');
Route::post('compras/importacion/resolver-ordencompra', 'Compras\ImportacionController@resolverOrdencompra')->name('importacion_resolver_ordencompra');
Route::post('compras/importacion/consulta-lote', 'Compras\ImportacionController@consultaLote')->name('importacion_consulta_lote');
Route::post('compras/importacion/resolver-lote', 'Compras\ImportacionController@resolverLote')->name('importacion_resolver_lote');
Route::post('compras/importacion/consulta-carpeta', 'Compras\ImportacionController@consultaCarpeta')->name('importacion_consulta_carpeta');
Route::post('compras/importacion/resolver-carpeta', 'Compras\ImportacionController@resolverCarpeta')->name('importacion_resolver_carpeta');
Route::post('compras/importacion/consulta-comprobante-proveedor', 'Compras\ImportacionController@consultaComprobanteProveedor')->name('importacion_consulta_cp');
Route::post('compras/importacion/resolver-comprobante-proveedor', 'Compras\ImportacionController@resolverComprobanteProveedor')->name('importacion_resolver_cp');
Route::post('compras/importacion/consulta-recepcion', 'Compras\ImportacionController@consultaRecepcion')->name('importacion_consulta_com');
Route::post('compras/importacion/resolver-recepcion', 'Compras\ImportacionController@resolverRecepcion')->name('importacion_resolver_com');
Route::get('compras/importacion/manual', 'Compras\ManualImportacionController@index')->name('manual_importacion');
Route::get('compras/importacion/manual/pdf', 'Compras\ManualImportacionController@descargarPdf')->name('manual_importacion_pdf');
Route::get('compras/importacion/manual/word', 'Compras\ManualImportacionController@descargarWord')->name('manual_importacion_word');
Route::get('compras/importacion/{id}/editar', 'Compras\ImportacionController@editar')->name('editar_importacion')->middleware('modo.consulta');
Route::put('compras/importacion/{id}', 'Compras\ImportacionController@actualizar')->name('actualizar_importacion')->middleware('modo.consulta');
Route::delete('compras/importacion/{id}', 'Compras\ImportacionController@eliminar')->name('eliminar_importacion');
Route::post('compras/importacion/{id}/nacionalizar', 'Compras\ImportacionController@nacionalizar')->name('importacion_nacionalizar');
Route::post('compras/importacion/{id}/calcular-costos', 'Compras\ImportacionController@calcularCostos')->name('importacion_calcular_costos');
Route::get('compras/importacion/{id}/preview-costos', 'Compras\ImportacionController@previewCostos')->name('importacion_preview_costos');
Route::post('compras/importacion/{id}/cerrar-costos', 'Compras\ImportacionController@cerrarCostos')->name('importacion_cerrar_costos');
Route::post('compras/importacion/{id}/checklist/{itemId}', 'Compras\ImportacionController@checklistMarcar')->name('importacion_checklist_marcar');
Route::post('compras/importacion/{id}/sync-libro-iva', 'Compras\ImportacionController@syncLibroIva')->name('importacion_sync_libro_iva');
Route::get('compras/importacion/{id}/archivo/{archivoId}', 'Compras\ImportacionController@descargarArchivo')->name('importacion_archivo');

Route::get('compras/importacion-gasto-tipo', 'Compras\ImportacionGastoTipoController@index')->name('importacion_gasto_tipo');
Route::get('compras/importacion-gasto-tipo/crear', 'Compras\ImportacionGastoTipoController@crear')->name('crear_importacion_gasto_tipo');
Route::post('compras/importacion-gasto-tipo', 'Compras\ImportacionGastoTipoController@guardar')->name('guardar_importacion_gasto_tipo');
Route::post('compras/importacion-gasto-tipo/consulta', 'Compras\ImportacionGastoTipoController@consulta')->name('importacion_gasto_tipo_consulta');
Route::post('compras/importacion-gasto-tipo/resolver', 'Compras\ImportacionGastoTipoController@leeUnoPorCodigo')->name('importacion_gasto_tipo_resolver');
Route::get('compras/importacion-gasto-tipo/{id}/editar', 'Compras\ImportacionGastoTipoController@editar')->name('editar_importacion_gasto_tipo');
Route::put('compras/importacion-gasto-tipo/{id}', 'Compras\ImportacionGastoTipoController@actualizar')->name('actualizar_importacion_gasto_tipo');
Route::delete('compras/importacion-gasto-tipo/{id}', 'Compras\ImportacionGastoTipoController@eliminar')->name('eliminar_importacion_gasto_tipo');

Route::get('compras/suscripciones', 'Compras\SuscripcionController@index')->name('consultar_suscripcion');
Route::get('compras/suscripciones/crear', 'Compras\SuscripcionController@crear')->name('crear_suscripcion');
Route::post('compras/suscripciones', 'Compras\SuscripcionController@guardar')->name('guardar_suscripcion');
Route::get('compras/suscripciones/exportar/{formato}', 'Compras\SuscripcionController@exportar')->name('exportar_suscripcion');
Route::get('compras/suscripciones/aprobacion', 'Compras\SuscripcionController@aprobacion')->name('aprobacion_suscripcion');
Route::post('compras/suscripciones/aprobacion/{movimientoId}/aprobar', 'Compras\SuscripcionController@aprobar')->name('aprobar_suscripcion');
Route::post('compras/suscripciones/aprobacion/{movimientoId}/rechazar', 'Compras\SuscripcionController@rechazar')->name('rechazar_suscripcion');

// Configuración del circuito: quién autoriza y con qué tarjetas se paga.
Route::get('compras/suscripciones/aprobadores', 'Compras\SuscripcionAprobadorController@index')->name('aprobadores_suscripcion');
Route::get('compras/suscripciones/aprobadores/exportar/{formato}', 'Compras\SuscripcionAprobadorController@exportar')->name('exportar_aprobadores_suscripcion');
Route::get('compras/suscripciones/aprobadores/crear', 'Compras\SuscripcionAprobadorController@crear')->name('crear_aprobador_suscripcion');
Route::post('compras/suscripciones/aprobadores', 'Compras\SuscripcionAprobadorController@guardar')->name('guardar_aprobador_suscripcion');
Route::get('compras/suscripciones/aprobadores/{id}/editar', 'Compras\SuscripcionAprobadorController@editar')->name('editar_aprobador_suscripcion');
Route::put('compras/suscripciones/aprobadores/{id}', 'Compras\SuscripcionAprobadorController@actualizar')->name('actualizar_aprobador_suscripcion');
Route::delete('compras/suscripciones/aprobadores/{id}', 'Compras\SuscripcionAprobadorController@eliminar')->name('eliminar_aprobador_suscripcion');
Route::get('compras/suscripciones/tarjetas', 'Compras\SuscripcionTarjetaController@index')->name('tarjetas_suscripcion');
Route::get('compras/suscripciones/tarjetas/exportar/{formato}', 'Compras\SuscripcionTarjetaController@exportar')->name('exportar_tarjetas_suscripcion');
Route::get('compras/suscripciones/tarjetas/crear', 'Compras\SuscripcionTarjetaController@crear')->name('crear_tarjeta_suscripcion');
Route::post('compras/suscripciones/tarjetas', 'Compras\SuscripcionTarjetaController@guardar')->name('guardar_tarjeta_suscripcion');
Route::get('compras/suscripciones/tarjetas/{id}/editar', 'Compras\SuscripcionTarjetaController@editar')->name('editar_tarjeta_suscripcion');
Route::put('compras/suscripciones/tarjetas/{id}', 'Compras\SuscripcionTarjetaController@actualizar')->name('actualizar_tarjeta_suscripcion');
Route::delete('compras/suscripciones/tarjetas/{id}', 'Compras\SuscripcionTarjetaController@eliminar')->name('eliminar_tarjeta_suscripcion');

Route::get('compras/suscripciones/comprobantes-pendientes', 'Compras\SuscripcionComprobanteController@index')->name('comprobantes_pendientes_suscripcion');
Route::post('compras/suscripciones/comprobantes/{id}/subir', 'Compras\SuscripcionComprobanteController@subir')->name('subir_comprobante_suscripcion');
Route::post('compras/suscripciones/comprobantes/{id}/no-aplica', 'Compras\SuscripcionComprobanteController@noAplica')->name('noaplica_comprobante_suscripcion');
Route::get('compras/suscripciones/comprobantes/{id}/descargar', 'Compras\SuscripcionComprobanteController@descargar')->name('descargar_comprobante_suscripcion');

// Conciliación mensual del resumen de tarjeta.
Route::get('compras/suscripciones/conciliacion', 'Compras\SuscripcionConciliacionController@index')->name('conciliacion_suscripcion');
Route::post('compras/suscripciones/conciliacion', 'Compras\SuscripcionConciliacionController@abrir')->name('abrir_conciliacion_suscripcion');
Route::get('compras/suscripciones/conciliacion/{id}', 'Compras\SuscripcionConciliacionController@ver')->name('ver_conciliacion_suscripcion');
Route::post('compras/suscripciones/conciliacion/{id}/importar', 'Compras\SuscripcionConciliacionController@importar')->name('importar_conciliacion_suscripcion');
Route::post('compras/suscripciones/conciliacion/{id}/rematchear', 'Compras\SuscripcionConciliacionController@rematchear')->name('rematchear_conciliacion_suscripcion');
Route::post('compras/suscripciones/conciliacion/{id}/imputar', 'Compras\SuscripcionConciliacionController@imputar')->name('imputar_conciliacion_suscripcion');
Route::post('compras/suscripciones/conciliacion/{id}/cerrar', 'Compras\SuscripcionConciliacionController@cerrar')->name('cerrar_conciliacion_suscripcion');
Route::get('compras/suscripciones/conciliacion/{id}/exportar/{formato}', 'Compras\SuscripcionConciliacionController@exportar')->name('exportar_conciliacion_suscripcion');
Route::get('compras/suscripciones/cargo/{cargoId}/sugerencias', 'Compras\SuscripcionConciliacionController@sugerencias')->name('sugerencias_cargo_suscripcion');
Route::post('compras/suscripciones/cargo/{cargoId}/asociar', 'Compras\SuscripcionConciliacionController@asociar')->name('asociar_cargo_suscripcion');
Route::post('compras/suscripciones/cargo/{cargoId}/desasociar', 'Compras\SuscripcionConciliacionController@desasociar')->name('desasociar_cargo_suscripcion');
Route::post('compras/suscripciones/cargo/{cargoId}/marcar', 'Compras\SuscripcionConciliacionController@marcar')->name('marcar_cargo_suscripcion');
Route::post('compras/suscripciones/cargo/{cargoId}/revalidar', 'Compras\SuscripcionConciliacionController@revalidar')->name('revalidar_cargo_suscripcion');

// Reportes y manual del circuito.
Route::get('compras/suscripciones/reportes', 'Compras\SuscripcionReporteController@index')->name('reporte_suscripcion');
Route::get('compras/suscripciones/reportes/exportar/{formato}', 'Compras\SuscripcionReporteController@exportar')->name('exportar_reporte_suscripcion');
Route::get('compras/suscripciones/circuito', 'Compras\SuscripcionCircuitoController@index')->name('circuito_suscripcion');
Route::get('compras/suscripciones/circuito/manual', 'Compras\ManualSuscripcionesController@index')->name('manual_suscripciones');
Route::get('compras/suscripciones/circuito/pdf', 'Compras\ManualSuscripcionesController@descargarPdf')->name('manual_suscripciones_pdf');
Route::get('compras/suscripciones/circuito/word', 'Compras\ManualSuscripcionesController@descargarWord')->name('manual_suscripciones_word');

// Comodín al final: si va antes, se come /aprobadores, /tarjetas, /conciliacion y /reportes.
Route::get('compras/suscripciones/{id}', 'Compras\SuscripcionController@ver')->whereNumber('id')->name('ver_suscripcion');
Route::post('compras/suscripciones/{id}/enviar', 'Compras\SuscripcionController@enviarBorrador')->whereNumber('id')->name('enviar_borrador_suscripcion');

Route::get('compras/ordencompra', 'Compras\OrdencompraController@index')->name('consultar_ordencompra');
Route::get('compras/ordencompra/crear', 'Compras\OrdencompraController@crear')->name('crear_ordencompra');
Route::post('compras/ordencompra/workbench/vista', 'Compras\OrdencompraController@guardarVistaListado')->name('guardar_vista_listado_ordencompra');
Route::delete('compras/ordencompra/workbench/vista/{id}', 'Compras\OrdencompraController@eliminarVistaListado')->name('eliminar_vista_listado_ordencompra')->whereNumber('id');
Route::post('compras/ordencompra/workbench/columnas', 'Compras\OrdencompraController@guardarColumnasListado')->name('guardar_columnas_listado_ordencompra');
Route::post('compras/ordencompra/workbench/etiquetas', 'Compras\OrdencompraController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_ordencompra');
Route::post('compras/ordencompra/workbench/preview', 'Compras\OrdencompraController@previewWorkbench')->name('preview_workbench_ordencompra');
Route::post('compras/ordencompra', 'Compras\OrdencompraController@guardar')->name('guardar_ordencompra');
Route::get('compras/ordencompra/{id}/editar', 'Compras\OrdencompraController@editar')->name('editar_ordencompra')->middleware('modo.consulta');
Route::put('compras/ordencompra/{id}', 'Compras\OrdencompraController@actualizar')->name('actualizar_ordencompra')->middleware('modo.consulta');
Route::delete('compras/ordencompra/{id}', 'Compras\OrdencompraController@eliminar')->name('eliminar_ordencompra');
Route::get('compras/listaordencompra/{formato?}/{busqueda?}', 'Compras\OrdencompraController@listar')->name('listar_ordencompra');
Route::get('compras/ordencompra/requisiciones-aprobadas', 'Compras\OrdencompraController@buscarRequisicionesAprobadas')->name('ordencompra_buscar_requisiciones');
Route::get('compras/ordencompra/plantilla-requisicion', 'Compras\OrdencompraController@plantillaRequisicion')->name('ordencompra_plantilla_requisicion');
Route::get('compras/ordencompra/opciones-precio-linea', 'Compras\OrdencompraController@opcionesPrecioLineaOc')->name('ordencompra_opciones_precio_linea');
Route::get('compras/ordencompra/cotizacion-moneda-fecha', 'Compras\OrdencompraController@cotizacionMonedaFecha')->name('ordencompra_cotizacion_moneda_fecha');
Route::post('compras/ordencompra/calcular-totales', 'Compras\OrdencompraController@calcularTotales')->name('ordencompra_calcular_totales');
Route::post('compras/ordencompra/sugerir-cuotas-condicionpago', 'Compras\OrdencompraController@sugerirCuotasCondicionpago')->name('ordencompra_sugerir_cuotas');
Route::get('compras/ordencompra/{id}/imprimir-pdf', 'Compras\OrdencompraController@imprimirPdf')->name('imprimir_pdf_ordencompra');
Route::get('compras/ordencompra/{id}/datos-envio-proveedor', 'Compras\OrdencompraController@datosEnvioProveedor')->name('ordencompra_datos_envio_proveedor');
Route::post('compras/ordencompra/{id}/enviar-proveedor', 'Compras\OrdencompraController@enviarProveedor')->name('ordencompra_enviar_proveedor');
Route::get('compras/ordencompra/{id}/archivo/{archivo}', 'Compras\OrdencompraController@descargarArchivo')->name('ordencompra_archivo');
Route::get('compras/ordencompra/{id}/historia-legajo', 'Compras\OrdencompraController@leerHistoriaLegajo')->name('ordencompra_historia_legajo');
Route::get('compras/ordencompra/{id}/historia-estados', 'Compras\OrdencompraController@leerHistoriaEstados')->name('ordencompra_historia_estados');
Route::get('compras/ordencompra/{id}/historia-precios', 'Compras\OrdencompraController@leerHistoriaPrecios')->name('ordencompra_historia_precios');
Route::get('compras/ordencompra/{id}/recepciones', 'Compras\OrdencompraController@leerRecepciones')->name('ordencompra_recepciones');
Route::get('compras/ordencompra/{id}/documentos-relacionados', 'Compras\OrdencompraController@documentosRelacionados')->name('ordencompra_documentos_relacionados');
Route::get('compras/ordencompra-articulo/{id}/entregas-semanales', 'Compras\OrdencompraController@leerEntregasSemanalLinea')->name('ordencompra_articulo_entregas_semanales');
Route::get('compras/ordencompra/{id}/entregas-semanales', 'Compras\OrdencompraController@leerEntregasSemanalOrden')->name('ordencompra_entregas_semanales');
Route::post('compras/ordencompra/{id}/aplicar-precios-recepcion/{recepcion_id}', 'Compras\OrdencompraController@aplicarPreciosRecepcion')->name('ordencompra_aplicar_precios_recepcion');
Route::post('compras/ordencompra/{id}/aplicar-precios-solicitados-recepcion/{recepcion_id}', 'Compras\OrdencompraController@aplicarPreciosSolicitadosRecepcionBorrador')->name('ordencompra_aplicar_precios_solicitados_recepcion');
Route::get('compras/ordencompra/{id}/movimiento-aprobacion', 'Compras\OrdencompraController@leerMovimientoAprobacion')->name('ordencompra_movimiento_aprobacion');
Route::post('compras/ordencompra/{id}/cambiar-estado', 'Compras\OrdencompraController@cambiarEstado')->name('ordencompra_cambiar_estado');
Route::post('compras/ordencompra/{id}/reactivar', 'Compras\OrdencompraController@reactivarSuspendida')->name('ordencompra_reactivar');
Route::post('compras/ordencompra/{id}/revertir-cierre-lineas', 'Compras\OrdencompraController@revertirCierreLineas')->name('ordencompra_revertir_cierre_lineas');
Route::post('compras/ordencompra/{id}/cambiar-sector', 'Compras\OrdencompraController@cambiarSector')->name('ordencompra_cambiar_sector');
Route::post('compras/ordencompra/{id}/asignar-factura-pdf', 'Compras\OrdencompraController@asignarFacturaPdf')->name('ordencompra_asignar_factura_pdf');
Route::get('compras/ordencompra/{id}/firmantes-gastronomia-arbol', 'Compras\OrdencompraController@firmantesGastronomiaArbol')->name('ordencompra_firmantes_gastronomia_arbol');
Route::post('compras/ordencompra/{id}/enviar-gastronomia', 'Compras\OrdencompraController@enviarGastronomia')->name('ordencompra_enviar_gastronomia');
Route::post('compras/ordencompra/{id}/enviar-cuentas-a-pagar', 'Compras\OrdencompraController@enviarCuentasAPagar')->name('ordencompra_enviar_cuentas_a_pagar');
Route::post('compras/ordencompra/{id}/enviar-pagos', 'Compras\OrdencompraController@enviarPagos')->name('ordencompra_enviar_pagos');
Route::post('compras/ordencompra/{id}/devolver-cuentas-a-pagar', 'Compras\OrdencompraController@devolverCuentasAPagar')->name('ordencompra_devolver_cuentas_a_pagar');
Route::post('compras/ordencompra/{id}/devolver-compras', 'Compras\OrdencompraController@devolverCompras')->name('ordencompra_devolver_compras');
Route::post('compras/ordencompra/{id}/finalizar-legajo', 'Compras\OrdencompraController@finalizarLegajo')->name('ordencompra_finalizar_legajo');
Route::get('compras/ordencompra/{id}/gate-cuentas-a-pagar', 'Compras\OrdencompraController@gateCuentasAPagar')->name('ordencompra_gate_cuentas_a_pagar');
Route::get('compras/legajos', 'Compras\OrdencompraLegajoBandejaController@index')->name('consultar_legajo_compra');
Route::get('compras/lista-legajos/{formato?}', 'Compras\OrdencompraLegajoBandejaController@exportar')->name('listar_legajo_compra');
Route::post('compras/legajos/workbench/vista', 'Compras\OrdencompraLegajoBandejaController@guardarVistaListado')->name('guardar_vista_listado_legajo_bandeja');
Route::delete('compras/legajos/workbench/vista/{id}', 'Compras\OrdencompraLegajoBandejaController@eliminarVistaListado')->name('eliminar_vista_listado_legajo_bandeja')->whereNumber('id');
Route::post('compras/legajos/workbench/columnas', 'Compras\OrdencompraLegajoBandejaController@guardarColumnasListado')->name('guardar_columnas_listado_legajo_bandeja');
Route::post('compras/legajos/workbench/etiquetas', 'Compras\OrdencompraLegajoBandejaController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_legajo_bandeja');
Route::post('compras/legajos/workbench/preview', 'Compras\OrdencompraLegajoBandejaController@previewWorkbench')->name('preview_workbench_legajo_bandeja');
Route::get('compras/legajos/seguimiento', 'Compras\OrdencompraLegajoSeguimientoController@index')->name('consultar_seguimiento_legajo_compra');
Route::get('compras/legajos/seguimiento/{id}/ficha', 'Compras\OrdencompraLegajoSeguimientoController@ficha')->name('ficha_seguimiento_legajo_compra');
Route::get('compras/legajos/{id}/historia', 'Compras\OrdencompraLegajoBandejaController@historia')->name('ordencompra_legajo_bandeja_historia');
Route::get('compras/legajos/{id}/paquete', 'Compras\OrdencompraLegajoBandejaController@paquete')->name('ordencompra_legajo_bandeja_paquete');
Route::post('compras/legajos/{id}/nota', 'Compras\OrdencompraLegajoBandejaController@guardarNota')->name('ordencompra_legajo_bandeja_nota');
Route::post('compras/legajos/{id}/asignar-com', 'Compras\OrdencompraLegajoBandejaController@asignarCom')->name('ordencompra_legajo_bandeja_asignar_com');
Route::post('compras/legajos/{id}/marcar-pendiente-entrega', 'Compras\OrdencompraLegajoBandejaController@marcarPendienteEntrega')->name('ordencompra_legajo_bandeja_marcar_pendiente_entrega');
Route::post('compras/legajos/{id}/liberar-pendiente-entrega', 'Compras\OrdencompraLegajoBandejaController@liberarPendienteEntrega')->name('ordencompra_legajo_bandeja_liberar_pendiente_entrega');
Route::post('compras/legajos/{id}/corregir-tipo-documento', 'Compras\OrdencompraLegajoBandejaController@corregirTipoDocumento')->name('ordencompra_legajo_bandeja_corregir_tipo');
Route::post('compras/legajos/{id}/descartar-scan-anita', 'Compras\OrdencompraLegajoBandejaController@descartarScanAnita')->name('ordencompra_legajo_bandeja_descartar_scan');
Route::post('compras/legajos/{id}/revertir-descarte-scan-anita', 'Compras\OrdencompraLegajoBandejaController@revertirDescarteScanAnita')->name('ordencompra_legajo_bandeja_revertir_descarte_scan');
Route::get('compras/legajos/{id}/factura-pdf/{precarga}', 'Compras\OrdencompraLegajoBandejaController@verFacturaPdf')->name('ordencompra_legajo_bandeja_factura_pdf');
Route::get('compras/legajos/{id}/factura-anita-pdf/{documento}', 'Compras\OrdencompraLegajoBandejaController@verFacturaAnitaPdf')->name('ordencompra_legajo_bandeja_factura_anita_pdf');
Route::get('compras/legajos/{id}/com-pdf/{recepcion}', 'Compras\OrdencompraLegajoBandejaController@verComPdf')->name('ordencompra_legajo_bandeja_com_pdf');
Route::get('compras/ordencompra/soloconsulta/{id}', 'Compras\OrdencompraController@soloConsulta')->name('solo_consulta_ordencompra');
Route::get('compras/ordencompra/visualizar/{id}/{hash}', 'Compras\OrdencompraController@visualizar')->name('visualizar_ordencompra');
Route::get('compras/ordencompra/visualizar/{id}/{hash}/factura-pdf', 'Compras\OrdencompraController@visualizarFacturaLegajo')->name('visualizar_factura_legajo_ordencompra');
Route::get('compras/ordencompra/visualizar/{id}/{hash}/com-pdf/{recepcion}', 'Compras\OrdencompraController@visualizarComLegajo')->name('visualizar_com_legajo_ordencompra');
Route::get('compras/ordencompra/visualizar/{id}/{hash}/oc-pdf', 'Compras\OrdencompraController@visualizarOcPdfLegajo')->name('visualizar_oc_pdf_legajo_ordencompra');

/*
 * Centro de ayuda (manuales por módulo)
 */
Route::get('ayuda', 'AyudaController@index')->name('ayuda');
Route::get('ayuda/buscar', 'AyudaController@buscar')
    ->middleware('auth')
    ->name('ayuda_buscar');
Route::get('ayuda/manual-buscador', 'Ayuda\ManualBuscadorController@index')
    ->middleware('auth')
    ->name('manual_buscador');
Route::get('ayuda/manual-aprobaciones', 'Configuracion\ManualAprobacionesController@index')
    ->middleware('auth')
    ->name('manual_aprobaciones');
Route::get('ayuda/manual-aprobaciones/descargar-pdf', 'Configuracion\ManualAprobacionesController@descargarPdf')
    ->middleware('auth')
    ->name('manual_aprobaciones_pdf');
Route::get('ayuda/manual-aprobaciones/descargar-word', 'Configuracion\ManualAprobacionesController@descargarWord')
    ->middleware('auth')
    ->name('manual_aprobaciones_word');
Route::get('ayuda/manual-modulo-aviso', 'Configuracion\ManualModuloAvisoController@index')
    ->middleware('auth')
    ->name('manual_modulo_aviso');
Route::get('ayuda/manual-modulo-aviso/descargar-pdf', 'Configuracion\ManualModuloAvisoController@descargarPdf')
    ->middleware('auth')
    ->name('manual_modulo_aviso_pdf');
Route::get('ayuda/manual-modulo-aviso/descargar-word', 'Configuracion\ManualModuloAvisoController@descargarWord')
    ->middleware('auth')
    ->name('manual_modulo_aviso_word');
Route::get('ayuda/manual-consulta-inteligente', 'Configuracion\ManualConsultaInteligenteController@index')
    ->middleware('auth')
    ->name('manual_consulta_inteligente');
Route::get('ayuda/manual-consulta-inteligente/descargar-pdf', 'Configuracion\ManualConsultaInteligenteController@descargarPdf')
    ->middleware('auth')
    ->name('manual_consulta_inteligente_pdf');
Route::get('ayuda/manual-consulta-inteligente/descargar-word', 'Configuracion\ManualConsultaInteligenteController@descargarWord')
    ->middleware('auth')
    ->name('manual_consulta_inteligente_word');

Route::get('ventas/manual-facturacion', 'Ventas\ManualFacturacionBierzoController@index')
    ->middleware('auth')
    ->name('manual_facturacion_bierzo');
Route::get('ventas/manual-facturacion/descargar-pdf', 'Ventas\ManualFacturacionBierzoController@descargarPdf')
    ->middleware('auth')
    ->name('manual_facturacion_bierzo_pdf');
Route::get('ventas/manual-facturacion/descargar-word', 'Ventas\ManualFacturacionBierzoController@descargarWord')
    ->middleware('auth')
    ->name('manual_facturacion_bierzo_word');
Route::get('ayuda/manual-cambios-devolucion', 'Ventas\FacturacionLocal\ManualCambioDevolucionController@index')
    ->middleware('auth')
    ->name('manual_cambio_devolucion_marketplace');
Route::get('ayuda/manual-cambios-devolucion/descargar-pdf', 'Ventas\FacturacionLocal\ManualCambioDevolucionController@descargarPdf')
    ->middleware('auth')
    ->name('manual_cambio_devolucion_marketplace_pdf');
Route::get('ayuda/manual-cambios-devolucion/descargar-word', 'Ventas\FacturacionLocal\ManualCambioDevolucionController@descargarWord')
    ->middleware('auth')
    ->name('manual_cambio_devolucion_marketplace_word');
Route::get('ayuda/manual-stock-ferli', 'Stock\ManualStockFerliController@index')
    ->middleware('auth')
    ->name('manual_stock_ferli');
Route::get('ayuda/manual-stock-ferli/descargar-pdf', 'Stock\ManualStockFerliController@descargarPdf')
    ->middleware('auth')
    ->name('manual_stock_ferli_pdf');
Route::get('ayuda/manual-stock-ferli/descargar-word', 'Stock\ManualStockFerliController@descargarWord')
    ->middleware('auth')
    ->name('manual_stock_ferli_word');

/*
 * Guías paso a paso (HTML interactivo; archivos en docs/guias/)
 */
Route::get('ayuda/guia/{slug}', 'Ayuda\GuiaPasoAPasoController@mostrar')
    ->where('slug', '[a-z0-9\-]+')
    ->middleware('auth')
    ->name('guia_paso_a_paso');

/*
 * Manual de usuario — Módulo UIF
 */
Route::get('uif/manual', 'Uif\ManualUifController@index')->name('manual_uif');
Route::get('uif/manual/descargar-pdf', 'Uif\ManualUifController@descargarPdf')->name('manual_uif_pdf');
Route::get('uif/manual/descargar-word', 'Uif\ManualUifController@descargarWord')->name('manual_uif_word');

/*
 * Manual de usuario — Módulo Compras
 */
Route::get('compras/manual', 'Compras\ManualComprasController@index')->name('manual_compras');
Route::get('compras/manual/descargar-pdf', 'Compras\ManualComprasController@descargarPdf')->name('manual_compras_pdf');
Route::get('compras/manual/descargar-word', 'Compras\ManualComprasController@descargarWord')->name('manual_compras_word');

Route::get('ventas/gastronomia/manual', 'Ventas\ManualGastronomiaController@index')->name('manual_gastronomia');
Route::get('ventas/gastronomia/manual/descargar-pdf', 'Ventas\ManualGastronomiaController@descargarPdf')->name('manual_gastronomia_pdf');
Route::get('ventas/gastronomia/manual/descargar-word', 'Ventas\ManualGastronomiaController@descargarWord')->name('manual_gastronomia_word');

Route::get('ventas/gastronomia/maquinas-vending/manual', 'Ventas\ManualVendingController@index')->name('manual_vending');
Route::get('ventas/gastronomia/maquinas-vending/manual/descargar-pdf', 'Ventas\ManualVendingController@descargarPdf')->name('manual_vending_pdf');
Route::get('ventas/gastronomia/maquinas-vending/manual/descargar-word', 'Ventas\ManualVendingController@descargarWord')->name('manual_vending_word');

Route::get('ventas/gastronomia/canjes/manual', 'Ventas\ManualCanjesMarketingController@index')->name('manual_canjes_marketing');
Route::get('ventas/gastronomia/canjes/manual/descargar-pdf', 'Ventas\ManualCanjesMarketingController@descargarPdf')->name('manual_canjes_marketing_pdf');
Route::get('ventas/gastronomia/canjes/manual/descargar-word', 'Ventas\ManualCanjesMarketingController@descargarWord')->name('manual_canjes_marketing_word');

Route::get('ventas/manual', 'Ventas\ManualVentasController@index')->name('manual_ventas');
Route::get('ventas/manual/descargar-pdf', 'Ventas\ManualVentasController@descargarPdf')->name('manual_ventas_pdf');
Route::get('ventas/manual/descargar-word', 'Ventas\ManualVentasController@descargarWord')->name('manual_ventas_word');

/*
 * Manual de usuario — Recuento de inventario (Stock)
 */
Route::get('stock/recuento/manual', 'Stock\ManualStockController@index')->name('manual_stock');
Route::get('stock/recuento/manual/descargar-pdf', 'Stock\ManualStockController@descargarPdf')->name('manual_stock_pdf');
Route::get('stock/recuento/manual/descargar-word', 'Stock\ManualStockController@descargarWord')->name('manual_stock_word');
Route::get('stock/manual-recepcion-movstock', 'Stock\ManualRecepcionMovstockController@index')->name('manual_recepcion_movstock');
Route::get('stock/manual-recepcion-movstock/descargar-pdf', 'Stock\ManualRecepcionMovstockController@descargarPdf')->name('manual_recepcion_movstock_pdf');
Route::get('stock/manual-recepcion-movstock/descargar-word', 'Stock\ManualRecepcionMovstockController@descargarWord')->name('manual_recepcion_movstock_word');

Route::get('stock/manual-stock-gastronomia', 'Stock\ManualStockGastronomiaController@index')->name('manual_stock_gastronomia');
Route::get('stock/manual-stock-gastronomia/descargar-pdf', 'Stock\ManualStockGastronomiaController@descargarPdf')->name('manual_stock_gastronomia_pdf');
Route::get('stock/manual-stock-gastronomia/descargar-word', 'Stock\ManualStockGastronomiaController@descargarWord')->name('manual_stock_gastronomia_word');

Route::get('caja/manual', 'Caja\ManualCajaController@index')->name('manual_caja');
Route::get('caja/manual/descargar-pdf', 'Caja\ManualCajaController@descargarPdf')->name('manual_caja_pdf');
Route::get('caja/manual/descargar-word', 'Caja\ManualCajaController@descargarWord')->name('manual_caja_word');
Route::get('caja/manual-ingresoegreso', 'Caja\ManualIngresoEgresoController@index')->name('manual_ingresoegreso');
Route::get('caja/manual-ingresoegreso/descargar-pdf', 'Caja\ManualIngresoEgresoController@descargarPdf')->name('manual_ingresoegreso_pdf');
Route::get('caja/manual-ingresoegreso/descargar-word', 'Caja\ManualIngresoEgresoController@descargarWord')->name('manual_ingresoegreso_word');

Route::get('caja/tesoreria-crown/manual', 'Caja\ManualTesoreriaCrownController@index')->name('manual_tesoreria_crown');
Route::get('caja/tesoreria-crown/manual/descargar-pdf', 'Caja\ManualTesoreriaCrownController@descargarPdf')->name('manual_tesoreria_crown_pdf');
Route::get('caja/tesoreria-crown/manual/descargar-word', 'Caja\ManualTesoreriaCrownController@descargarWord')->name('manual_tesoreria_crown_word');

Route::get('sueldos/manual', 'Sueldos\ManualSueldosController@index')->name('manual_sueldos');
Route::get('sueldos/manual/descargar-pdf', 'Sueldos\ManualSueldosController@descargarPdf')->name('manual_sueldos_pdf');
Route::get('sueldos/manual/descargar-word', 'Sueldos\ManualSueldosController@descargarWord')->name('manual_sueldos_word');
Route::get('sueldos/guia-rapida', 'Sueldos\ManualGuiaRapidaSueldosController@index')->name('guia_rapida_sueldos');
Route::get('sueldos/guia-rapida/descargar-pdf', 'Sueldos\ManualGuiaRapidaSueldosController@descargarPdf')->name('guia_rapida_sueldos_pdf');
Route::get('sueldos/guia-rapida/descargar-word', 'Sueldos\ManualGuiaRapidaSueldosController@descargarWord')->name('guia_rapida_sueldos_word');
Route::get('sueldos/manual-lsd', 'Sueldos\ManualLsdSueldosController@index')->name('manual_lsd_sueldos');
Route::get('sueldos/manual-lsd/descargar-pdf', 'Sueldos\ManualLsdSueldosController@descargarPdf')->name('manual_lsd_sueldos_pdf');
Route::get('sueldos/manual-lsd/descargar-word', 'Sueldos\ManualLsdSueldosController@descargarWord')->name('manual_lsd_sueldos_word');

/*
 * Manual de usuario — Solicitudes de pago
 */
Route::get('solicitudpago/manual', 'Solicitudpago\ManualSolicitudpagoController@index')->name('manual_solicitudpago');
Route::get('solicitudpago/manual/descargar-pdf', 'Solicitudpago\ManualSolicitudpagoController@descargarPdf')->name('manual_solicitudpago_pdf');
Route::get('solicitudpago/manual/descargar-word', 'Solicitudpago\ManualSolicitudpagoController@descargarWord')->name('manual_solicitudpago_word');

/* Modulo receptivo */

/*
 * Tipo de servicio terrestre
 */

Route::get('receptivo/tiposervicioterrestre', 'Receptivo\TiposervicioterrestreController@index')->name('tiposervicioterrestre');
Route::get('receptivo/tiposervicioterrestre/crear', 'Receptivo\TiposervicioterrestreController@crear')->name('crear_tiposervicioterrestre');
Route::post('receptivo/tiposervicioterrestre', 'Receptivo\TiposervicioterrestreController@guardar')->name('guardar_tiposervicioterrestre');
Route::get('receptivo/tiposervicioterrestre/{id}/editar', 'Receptivo\TiposervicioterrestreController@editar')->name('editar_tiposervicioterrestre');
Route::put('receptivo/tiposervicioterrestre/{id}', 'Receptivo\TiposervicioterrestreController@actualizar')->name('actualizar_tiposervicioterrestre');
Route::delete('receptivo/tiposervicioterrestre/{id}', 'Receptivo\TiposervicioterrestreController@eliminar')->name('eliminar_tiposervicioterrestre');

/*
 * Servicio terrestre
 */

Route::get('receptivo/servicioterrestre', 'Receptivo\ServicioterrestreController@index')->name('servicioterrestre');
Route::get('receptivo/servicioterrestre/crear', 'Receptivo\ServicioterrestreController@crear')->name('crear_servicioterrestre');
Route::post('receptivo/servicioterrestre', 'Receptivo\ServicioterrestreController@guardar')->name('guardar_servicioterrestre');
Route::get('receptivo/servicioterrestre/{id}/editar', 'Receptivo\ServicioterrestreController@editar')->name('editar_servicioterrestre');
Route::put('receptivo/servicioterrestre/{id}', 'Receptivo\ServicioterrestreController@actualizar')->name('actualizar_servicioterrestre');
Route::delete('receptivo/servicioterrestre/{id}', 'Receptivo\ServicioterrestreController@eliminar')->name('eliminar_servicioterrestre');

Route::post('receptivo/servicioterrestre/consultaservicioterrestre', 'Receptivo\ServicioterrestreController@consultaServicioTerrestre')->name('consulta_servicioterrestre');
Route::get('receptivo/leerservicioterrestre/{codigoservicioterrestre}', 'Receptivo\ServicioterrestreController@leeServicioTerrestre')->name('leer_servicioterrestre');

/*
 * Servicios por proveedor
 */

Route::get('receptivo/proveedor_servicioterrestre', 'Receptivo\Proveedor_ServicioterrestreController@index')->name('proveedor_servicioterrestre');
Route::get('receptivo/proveedor_servicioterrestre/crear', 'Receptivo\Proveedor_ServicioterrestreController@crear')->name('crear_proveedor_servicioterrestre');
Route::post('receptivo/proveedor_servicioterrestre', 'Receptivo\Proveedor_ServicioterrestreController@guardar')->name('guardar_proveedor_servicioterrestre');
Route::get('receptivo/proveedor_servicioterrestre/{id}/editar', 'Receptivo\Proveedor_ServicioterrestreController@editar')->name('editar_proveedor_servicioterrestre');
Route::put('receptivo/proveedor_servicioterrestre/{id}', 'Receptivo\Proveedor_ServicioterrestreController@actualizar')->name('actualizar_proveedor_servicioterrestre');
Route::delete('receptivo/proveedor_servicioterrestre/{id}', 'Receptivo\Proveedor_ServicioterrestreController@eliminar')->name('eliminar_proveedor_servicioterrestre');

Route::get('receptivo/leercostoproveedor_servicioterrestre/{servicioterrestre_id}/{proveedor_id}', 'Receptivo\Proveedor_ServicioterrestreController@leeCosto')->name('leer_costo_proveedor_servicioterrestre');
Route::get('receptivo/leerproveedor_servicioterrestre/{servicioterrestre_id}', 'Receptivo\Proveedor_ServicioterrestreController@leeProveedor')->name('leer_proveedor_servicioterrestre');

/*
 * Idiomas
 */

Route::get('receptivo/idioma', 'Receptivo\IdiomaController@index')->name('idioma');
Route::get('receptivo/idioma/crear', 'Receptivo\IdiomaController@crear')->name('crear_idioma');
Route::post('receptivo/idioma', 'Receptivo\IdiomaController@guardar')->name('guardar_idioma');
Route::get('receptivo/idioma/{id}/editar', 'Receptivo\IdiomaController@editar')->name('editar_idioma');
Route::put('receptivo/idioma/{id}', 'Receptivo\IdiomaController@actualizar')->name('actualizar_idioma');
Route::delete('receptivo/idioma/{id}', 'Receptivo\IdiomaController@eliminar')->name('eliminar_idioma');

/*
 * Moviles
 */

Route::get('receptivo/movil', 'Receptivo\MovilController@index')->name('movil');
Route::get('receptivo/movil/crear', 'Receptivo\MovilController@crear')->name('crear_movil');
Route::post('receptivo/movil', 'Receptivo\MovilController@guardar')->name('guardar_movil');
Route::get('receptivo/movil/{id}/editar', 'Receptivo\MovilController@editar')->name('editar_movil');
Route::put('receptivo/movil/{id}', 'Receptivo\MovilController@actualizar')->name('actualizar_movil');
Route::delete('receptivo/movil/{id}', 'Receptivo\MovilController@eliminar')->name('eliminar_movil');

Route::post('receptivo/movil/consultamovil', 'Receptivo\MovilController@consultaMovil')->name('consulta_movil');
Route::get('receptivo/leermovil/{movil_id}', 'Receptivo\MovilController@leeMovil')->name('leer_movil');

/*
 * Guias
 */

Route::get('receptivo/guia', 'Receptivo\GuiaController@index')->name('guia');
Route::get('receptivo/guia/crear', 'Receptivo\GuiaController@crear')->name('crear_guia');
Route::post('receptivo/guia', 'Receptivo\GuiaController@guardar')->name('guardar_guia');
Route::get('receptivo/guia/{id}/editar', 'Receptivo\GuiaController@editar')->name('editar_guia');
Route::put('receptivo/guia/{id}', 'Receptivo\GuiaController@actualizar')->name('actualizar_guia');
Route::delete('receptivo/guia/{id}', 'Receptivo\GuiaController@eliminar')->name('eliminar_guia');

Route::post('receptivo/guia/consultaguia', 'Receptivo\GuiaController@consultaGuia')->name('consulta_guia');
Route::get('receptivo/leerguia/{guia_id}', 'Receptivo\GuiaController@leeguia')->name('leer_guia');
/*
 * Comisiones por servicio
 */

Route::get('receptivo/comision_servicioterrestre', 'Receptivo\Comision_ServicioterrestreController@index')->name('comision_servicioterrestre');
Route::get('receptivo/comision_servicioterrestre/crear', 'Receptivo\Comision_ServicioterrestreController@crear')->name('crear_comision_servicioterrestre');
Route::post('receptivo/comision_servicioterrestre', 'Receptivo\Comision_ServicioterrestreController@guardar')->name('guardar_comision_servicioterrestre');
Route::get('receptivo/comision_servicioterrestre/{id}/editar', 'Receptivo\Comision_ServicioterrestreController@editar')->name('editar_comision_servicioterrestre');
Route::put('receptivo/comision_servicioterrestre/{id}', 'Receptivo\Comision_ServicioterrestreController@actualizar')->name('actualizar_comision_servicioterrestre');
Route::delete('receptivo/comision_servicioterrestre/{id}', 'Receptivo\Comision_ServicioterrestreController@eliminar')->name('eliminar_comision_servicioterrestre');
Route::get('receptivo/leecomision/{formapago_id}/{tipocomision}/{servicioterrestre_id}', 'Receptivo\Comision_ServicioterrestreController@leeComision')->name('lee_comision');

Route::get('caja/leercomision_servicioterrestre/{servioterrestre_id}/{tipocomision}', 'Receptivo\Comision_ServicioterrestreController@leeComision_Servicioterrestre')->name('leer_comision_servicioterrestre');

/*
 * Reserva
 */

Route::get('receptivo/leereserva/{reserva}', 'Receptivo\ReservaController@leeReserva')->name('lee_reserva');
Route::get('receptivo/leereservaporidservicioterrestre/{reserva}/{servicioterrestre_id}', 'Receptivo\ReservaController@leeReservaPorIdServicioTerrestre')->name('lee_reserva_por_id_servicioterrestre');
Route::post('receptivo/reserva/consultareserva', 'Receptivo\ReservaController@consultaReserva')->name('consulta_reserva');

/*
 * Modulo de tickets
 */

/*
 * Turnos
 */

Route::get('ticket/turno_ticket', 'Ticket\Turno_TicketController@index')->name('consulta_turno_ticket');
Route::get('ticket/turno_ticket/crear', 'Ticket\Turno_TicketController@crear')->name('crea_turno_ticket');
Route::post('ticket/turno_ticket', 'Ticket\Turno_TicketController@guardar')->name('guarda_turno_ticket');
Route::get('ticket/turno_ticket/{id}/editar', 'Ticket\Turno_TicketController@editar')->name('edita_turno_ticket');
Route::put('ticket/turno_ticket/{id}', 'Ticket\Turno_TicketController@actualizar')->name('actualiza_turno_ticket');
Route::delete('ticket/turno_ticket/{id}', 'Ticket\Turno_TicketController@eliminar')->name('elimina_turno_ticket');

/*
 * Areas de destino
 */

Route::get('ticket/areadestino', 'Ticket\AreadestinoController@index')->name('consulta_areadestino');
Route::get('ticket/areadestino/crear', 'Ticket\AreadestinoController@crear')->name('crea_areadestino');
Route::post('ticket/areadestino', 'Ticket\AreadestinoController@guardar')->name('guarda_areadestino');
Route::get('ticket/areadestino/{id}/editar', 'Ticket\AreadestinoController@editar')->name('edita_areadestino');
Route::put('ticket/areadestino/{id}', 'Ticket\AreadestinoController@actualizar')->name('actualiza_areadestino');
Route::put('ticket/areadestino/{id}/suspender', 'Ticket\AreadestinoController@suspender')->name('suspende_areadestino');
Route::delete('ticket/areadestino/{id}', 'Ticket\AreadestinoController@eliminar')->name('elimina_areadestino');

/*
 * Tareas
 */

Route::get('ticket/tarea_ticket', 'Ticket\Tarea_TicketController@index')->name('consulta_tarea_ticket');
Route::get('ticket/tarea_ticket/crear', 'Ticket\Tarea_TicketController@crear')->name('crea_tarea_ticket');
Route::post('ticket/tarea_ticket', 'Ticket\Tarea_TicketController@guardar')->name('guarda_tarea_ticket');
Route::get('ticket/tarea_ticket/{id}/editar', 'Ticket\Tarea_TicketController@editar')->name('edita_tarea_ticket');
Route::put('ticket/tarea_ticket/{id}', 'Ticket\Tarea_TicketController@actualizar')->name('actualiza_tarea_ticket');
Route::delete('ticket/tarea_ticket/{id}', 'Ticket\Tarea_TicketController@eliminar')->name('elimina_tarea_ticket');

Route::post('ticket/consultatarea_ticket', 'Ticket\Tarea_TicketController@consultaTarea_Ticket')->name('consultar_tarea_ticket');
Route::get('ticket/leertarea_ticket/{tarea_ticket_id}', 'Ticket\Tarea_TicketController@leeTarea_Ticket')->name('leer_tarea_ticket');

/*
 * Sectores
 */

Route::get('ticket/sector_ticket', 'Ticket\Sector_TicketController@index')->name('consulta_sector_ticket');
Route::get('ticket/sector_ticket/crear', 'Ticket\Sector_TicketController@crear')->name('crea_sector_ticket');
Route::post('ticket/sector_ticket', 'Ticket\Sector_TicketController@guardar')->name('guarda_sector_ticket');
Route::get('ticket/sector_ticket/{id}/editar', 'Ticket\Sector_TicketController@editar')->name('edita_sector_ticket');
Route::put('ticket/sector_ticket/{id}', 'Ticket\Sector_TicketController@actualizar')->name('actualiza_sector_ticket');
Route::delete('ticket/sector_ticket/{id}', 'Ticket\Sector_TicketController@eliminar')->name('elimina_sector_ticket');

/*
 * Tecnicos
 */

Route::get('ticket/tecnico_ticket', 'Ticket\Tecnico_TicketController@index')->name('consulta_tecnico_ticket');
Route::get('ticket/tecnico_ticket/crear', 'Ticket\Tecnico_TicketController@crear')->name('crea_tecnico_ticket');
Route::post('ticket/tecnico_ticket', 'Ticket\Tecnico_TicketController@guardar')->name('guarda_tecnico_ticket');
Route::get('ticket/tecnico_ticket/{id}/editar', 'Ticket\Tecnico_TicketController@editar')->name('edita_tecnico_ticket');
Route::put('ticket/tecnico_ticket/{id}', 'Ticket\Tecnico_TicketController@actualizar')->name('actualiza_tecnico_ticket');
Route::delete('ticket/tecnico_ticket/{id}', 'Ticket\Tecnico_TicketController@eliminar')->name('elimina_tecnico_ticket');

Route::post('ticket/consultatecnico_ticket', 'Ticket\Tecnico_TicketController@consultaTecnico_Ticket')->name('consultar_tecnico_ticket');
Route::get('ticket/leertecnico_ticket/{tecnico_ticket_id}', 'Ticket\Tecnico_TicketController@leeTecnico_Ticket')->name('leer_tecnico_ticket');

/*
 * Categoria
 */

Route::get('ticket/categoria_ticket', 'Ticket\Categoria_TicketController@index')->name('consulta_categoria_ticket');
Route::get('ticket/categoria_ticket/crear', 'Ticket\Categoria_TicketController@crear')->name('crea_categoria_ticket');
Route::post('ticket/categoria_ticket', 'Ticket\Categoria_TicketController@guardar')->name('guarda_categoria_ticket');
Route::get('ticket/categoria_ticket/{id}/editar', 'Ticket\Categoria_TicketController@editar')->name('edita_categoria_ticket');
Route::put('ticket/categoria_ticket/{id}', 'Ticket\Categoria_TicketController@actualizar')->name('actualiza_categoria_ticket');
Route::delete('ticket/categoria_ticket/{id}', 'Ticket\Categoria_TicketController@eliminar')->name('elimina_categoria_ticket');

Route::post('ticket/consultacategoria_ticket', 'Ticket\Categoria_TicketController@consultaCategoria_Ticket')->name('consultar_categoria_ticket');
Route::get('ticket/leercategoria_ticket/{categoria_ticket_id}', 'Ticket\Categoria_TicketController@leeCategoria_Ticket')->name('leer_categoria_ticket');

Route::post('ticket/consultasubcategoria_ticket', 'Ticket\Categoria_TicketController@consultaSubCategoria_Ticket')->name('consultar_subcategoria_ticket');
Route::get('ticket/leersubcategoria_ticket/{subcategoria_ticket_id}', 'Ticket\Categoria_TicketController@leeSubCategoria_Ticket')->name('leer_subcategoria_ticket');

/*
 * Tickets
 */

Route::get('ticket/ticket', 'Ticket\TicketController@index')->name('consulta_ticket');
Route::get('ticket/ticket/crear', 'Ticket\TicketController@crear')->name('crea_ticket');
Route::post('ticket/ticket', 'Ticket\TicketController@guardar')->name('guarda_ticket');
Route::get('ticket/ticket/{id}/editar', 'Ticket\TicketController@editar')->name('edita_ticket');
Route::put('ticket/ticket/{id}', 'Ticket\TicketController@actualizar')->name('actualiza_ticket');
Route::delete('ticket/ticket/{id}', 'Ticket\TicketController@eliminar')->name('elimina_ticket');
Route::post('ticket/ticket/{ticketId}/tarea/{ticketTareaId}/comentario', 'Ticket\TicketController@guardarComentarioTarea')->name('guarda_comentario_tarea_ticket');
Route::post('ticket/ticket/{ticketId}/reabrir', 'Ticket\TicketController@reabrirTicket')->name('reabre_ticket');
Route::get('ticket/listaticket/{formato?}/{busqueda?}', 'Ticket\TicketController@listar')->name('lista_ticket');

/*
 * Administracion de Tickets
 */

Route::get('ticket/administracion_ticket', 'Ticket\Administracion_TicketController@index')->name('consulta_administracion_ticket');
Route::post('ticket/administracion_ticket/workbench/preview', 'Ticket\Administracion_TicketController@previewWorkbench')->name('preview_workbench_administracion_ticket');
Route::post('ticket/administracion_ticket/workbench/vista', 'Ticket\Administracion_TicketController@guardarVistaListado')->name('guardar_vista_listado_administracion_ticket');
Route::delete('ticket/administracion_ticket/workbench/vista/{id}', 'Ticket\Administracion_TicketController@eliminarVistaListado')->name('eliminar_vista_listado_administracion_ticket')->whereNumber('id');
Route::post('ticket/administracion_ticket/workbench/columnas', 'Ticket\Administracion_TicketController@guardarColumnasListado')->name('guardar_columnas_listado_administracion_ticket');
Route::post('ticket/administracion_ticket/workbench/etiquetas', 'Ticket\Administracion_TicketController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_administracion_ticket');
Route::post('ticket/administracion_ticket/workbench/enviar', 'Ticket\Administracion_TicketController@enviarListado')->name('enviar_listado_administracion_ticket');
Route::post('ticket/administracion_ticket/workbench/envio/{id}/baja', 'Ticket\Administracion_TicketController@bajaEnvioProgramado')->name('baja_envio_administracion_ticket')->whereNumber('id');
Route::get('ticket/administracion_ticket/crear', 'Ticket\Administracion_TicketController@crear')->name('crea_administracion_ticket');
Route::post('ticket/administracion_ticket', 'Ticket\Administracion_TicketController@guardar')->name('guarda_administracion_ticket');
Route::get('ticket/administracion_ticket/{id}/editar', 'Ticket\Administracion_TicketController@editar')->name('edita_administracion_ticket');
Route::put('ticket/administracion_ticket/{id}', 'Ticket\Administracion_TicketController@actualizar')->name('actualiza_administracion_ticket');
Route::delete('ticket/administracion_ticket/{id}', 'Ticket\Administracion_TicketController@eliminar')->name('elimina_administracion_ticket');
Route::get('ticket/listaadministracion_ticket/{formato?}/{busqueda?}', 'Ticket\Administracion_TicketController@listar')->name('lista_administracion_ticket');

Route::post('ticket/guardar_ticket_tarea_novedad', 'Ticket\Administracion_TicketController@guardarTicketTareaNovedad')->name('guarda_ticket_tarea_novedad');
Route::get('ticket/leer_ticket_tarea_novedad/{ticket_tarea_id}', 'Ticket\Administracion_TicketController@leerTicketTareaNovedad')->name('lee_ticket_tarea_novedad');
Route::get('ticket/leer_historia_ticket/{ticket_id}', 'Ticket\Administracion_TicketController@leerHistoriaTicket')->name('lee_historia_ticket');
Route::get('ticket/cambiar_tecnico/{ticket_tarea_id}/{tecnico_ticket_id}', 'Ticket\Administracion_TicketController@cambiarTecnico')->name('cambiar_tecnico');
Route::get('ticket/finalizar_tarea/{ticket_tarea_id}/{fechafinalizacion}/{tiempoinsumido}', 'Ticket\Administracion_TicketController@finalizarTarea')->name('finalizar_tarea');
Route::post('ticket/cambiar_estado_tarea/{ticket_tarea_id}', 'Ticket\Administracion_TicketController@cambiarEstadoTarea')->name('cambia_estado_tarea');
Route::get('ticket/incidente_mayor/kpi', 'Ticket\TicketIncidenteMayorKpiController@web')->name('kpi_incidente_mayor');
Route::get('ticket/incidente_mayor/{ticket_id}/avances', 'Ticket\Administracion_TicketController@leerAvancesIncidenteMayor')->name('lee_avances_incidente_mayor');
Route::post('ticket/incidente_mayor/{ticket_id}/avances', 'Ticket\Administracion_TicketController@guardarAvanceIncidenteMayor')->name('guarda_avance_incidente_mayor');
Route::post('ticket/administracion_ticket/limpiafiltro', 'Ticket\Administracion_TicketController@limpiafiltro')->name('administracion_ticket_limpiafiltro');

Route::get('ticket/informe-estadistico', 'Ticket\TicketEstadisticaReporteController@index')->name('informe_estadistico_ticket');
Route::get('ticket/listar-informe-estadistico-ticket/{formato}', 'Ticket\TicketEstadisticaReporteController@exportar')->name('listar_informe_estadistico_ticket');

Route::get('ticket/bandeja', 'Ticket\TicketBandejaController@index')->name('consulta_bandeja_ticket');
Route::get('ticket/bandeja/contador', 'Ticket\TicketBandejaController@contador')->name('contador_bandeja_ticket');
Route::post('ticket/bandeja/{id}/tomar', 'Ticket\TicketBandejaController@tomar')->name('toma_bandeja_ticket');
Route::post('ticket/bandeja/{id}/liberar', 'Ticket\TicketBandejaController@liberar')->name('libera_bandeja_ticket');
Route::post('ticket/bandeja/{id}/asignar', 'Ticket\TicketBandejaController@asignar')->name('asigna_bandeja_ticket');

Route::get('ticket/configuracion', 'Ticket\Configuracion_TicketController@index')->name('consulta_configuracion_ticket');
Route::put('ticket/configuracion', 'Ticket\Configuracion_TicketController@actualizar')->name('actualiza_configuracion_ticket');
Route::put('ticket/configuracion/areadestino', 'Ticket\Configuracion_TicketController@actualizarAreadestino')->name('actualiza_configuracion_ticket_areadestino');
Route::put('ticket/configuracion/exclusion', 'Ticket\Configuracion_TicketController@actualizarExclusion')->name('actualiza_configuracion_ticket_exclusion');

Route::get('ticket/manual', 'Ticket\ManualTicketController@index')->name('manual_ticket');
Route::get('ticket/manual/descargar-pdf', 'Ticket\ManualTicketController@descargarPdf')->name('manual_ticket_pdf');
Route::get('ticket/manual/descargar-word', 'Ticket\ManualTicketController@descargarWord')->name('manual_ticket_word');

/*
 * Salas
 */

Route::get('configuracion/sala', 'Configuracion\SalaController@index')->name('consulta_sala');
Route::get('configuracion/sala/crear', 'Configuracion\SalaController@crear')->name('crea_sala');
Route::post('configuracion/sala', 'Configuracion\SalaController@guardar')->name('guarda_sala');
Route::get('configuracion/sala/{id}/editar', 'Configuracion\SalaController@editar')->name('edita_sala');
Route::put('configuracion/sala/{id}', 'Configuracion\SalaController@actualizar')->name('actualiza_sala');
Route::delete('configuracion/sala/{id}', 'Configuracion\SalaController@eliminar')->name('elimina_sala');

/*
 * Modulo de Sala
 */
Route::get('sala/zona-sala', 'Sala\ZonaSalaController@index')->name('consultar_zona_sala');
Route::get('sala/zona-sala/crear', 'Sala\ZonaSalaController@crear')->name('crear_zona_sala');
Route::post('sala/zona-sala', 'Sala\ZonaSalaController@guardar')->name('guardar_zona_sala');
Route::get('sala/zona-sala/{id}/editar', 'Sala\ZonaSalaController@editar')->name('editar_zona_sala');
Route::put('sala/zona-sala/{id}', 'Sala\ZonaSalaController@actualizar')->name('actualizar_zona_sala');
Route::delete('sala/zona-sala/{id}', 'Sala\ZonaSalaController@eliminar')->name('eliminar_zona_sala');

Route::get('sala/prioridad-sala', 'Sala\PrioridadSalaController@index')->name('consultar_prioridad_sala');
Route::get('sala/prioridad-sala/crear', 'Sala\PrioridadSalaController@crear')->name('crear_prioridad_sala');
Route::post('sala/prioridad-sala', 'Sala\PrioridadSalaController@guardar')->name('guardar_prioridad_sala');
Route::get('sala/prioridad-sala/{id}/editar', 'Sala\PrioridadSalaController@editar')->name('editar_prioridad_sala');
Route::put('sala/prioridad-sala/{id}', 'Sala\PrioridadSalaController@actualizar')->name('actualizar_prioridad_sala');
Route::delete('sala/prioridad-sala/{id}', 'Sala\PrioridadSalaController@eliminar')->name('eliminar_prioridad_sala');

Route::get('sala/tecnico-laboratorio', 'Sala\TecnicoLaboratorioController@index')->name('consultar_tecnico_laboratorio');
Route::get('sala/tecnico-laboratorio/crear', 'Sala\TecnicoLaboratorioController@crear')->name('crear_tecnico_laboratorio');
Route::post('sala/tecnico-laboratorio', 'Sala\TecnicoLaboratorioController@guardar')->name('guardar_tecnico_laboratorio');
Route::get('sala/tecnico-laboratorio/{id}/editar', 'Sala\TecnicoLaboratorioController@editar')->name('editar_tecnico_laboratorio');
Route::put('sala/tecnico-laboratorio/{id}', 'Sala\TecnicoLaboratorioController@actualizar')->name('actualizar_tecnico_laboratorio');
Route::delete('sala/tecnico-laboratorio/{id}', 'Sala\TecnicoLaboratorioController@eliminar')->name('eliminar_tecnico_laboratorio');

Route::get('sala/cumplir-requisicion-sala', 'Sala\CumplirRequisicionSalaController@index')->name('cumplir_requisicion_sala');
Route::get('sala/cumplir-requisicion-sala/crear', 'Sala\CumplirRequisicionSalaController@crear')->name('crear_cumplir_requisicion_sala');
Route::get('sala/cumplir-requisicion-sala/consulta', 'Sala\CumplirRequisicionSalaController@consultaRequisicion')->name('consulta_requisicion_sala_cumple');
Route::get('sala/cumplir-requisicion-sala/datos/{id}', 'Sala\CumplirRequisicionSalaController@datosRequisicion')->name('datos_requisicion_sala_cumple');
Route::get('sala/cumplir-requisicion-sala/consulta-npu', 'Sala\CumplirRequisicionSalaController@consultaNpu')->name('consulta_npu_cumple_requisicion_sala');
Route::get('sala/cumplir-requisicion-sala/saldo-articulo', 'Sala\CumplirRequisicionSalaController@saldoArticuloDeposito')->name('cumplir_requisicion_sala_saldo_articulo');
Route::get('sala/cumplir-requisicion-sala/pdf/{token?}', 'Sala\CumplirRequisicionSalaController@imprimirPdf')->name('pdf_cumplir_requisicion_sala');
Route::post('sala/cumplir-requisicion-sala', 'Sala\CumplirRequisicionSalaController@grabar')->name('grabar_cumplir_requisicion_sala');
Route::get('sala/cumplir-requisicion-sala/{id}/imprimir-pdf', 'Sala\CumplirRequisicionSalaController@imprimirCumplimientoPdf')->name('imprimir_pdf_cumplir_requisicion_sala');
Route::put('sala/cumplir-requisicion-sala/{id}', 'Sala\CumplirRequisicionSalaController@actualizar')->name('actualizar_cumplir_requisicion_sala');
Route::post('sala/cumplir-requisicion-sala/{id}/revertir', 'Sala\CumplirRequisicionSalaController@revertir')->name('revertir_cumplir_requisicion_sala');
Route::get('sala/cumplir-requisicion-sala/{id}', 'Sala\CumplirRequisicionSalaController@consultar')->name('consultar_cumplir_requisicion_sala');

Route::get('sala/requisicion-sala', 'Sala\RequisicionSalaController@index')->name('consultar_requisicion_sala');
Route::get('sala/listarequisicionsala/{formato?}/{busqueda?}', 'Sala\RequisicionSalaController@listar')->name('listar_requisicion_sala');
Route::get('sala/requisicion-sala/crear', 'Sala\RequisicionSalaController@crear')->name('crear_requisicion_sala');
Route::get('sala/requisicion-sala/consulta-npu', 'Sala\RequisicionSalaController@consultaNumeroParteUnica')->name('requisicion_sala_consulta_npu');
Route::get('sala/requisicion-sala/{id}/imprimir-pdf', 'Sala\RequisicionSalaController@imprimirPdf')->name('imprimir_pdf_requisicion_sala');
Route::post('sala/requisicion-sala', 'Sala\RequisicionSalaController@guardar')->name('guardar_requisicion_sala');
Route::get('sala/requisicion-sala/visualizar/{id}/{hash}', 'Sala\RequisicionSalaController@visualizar')->name('visualizar_requisicion_sala')->middleware('modo.consulta');
Route::get('sala/requisicion-sala/{id}/editar', 'Sala\RequisicionSalaController@editar')->name('editar_requisicion_sala')->middleware('modo.consulta');
Route::put('sala/requisicion-sala/{id}', 'Sala\RequisicionSalaController@actualizar')->name('actualizar_requisicion_sala')->middleware('modo.consulta');
Route::put('sala/requisicion-sala/{id}/datos-menores', 'Sala\RequisicionSalaController@actualizarDatosMenores')->name('actualizar_datos_menores_requisicion_sala')->middleware('modo.consulta');
Route::post('sala/requisicion-sala/{id}/reabrir', 'Sala\RequisicionSalaController@reabrir')->name('reabrir_requisicion_sala')->middleware('modo.consulta');
Route::delete('sala/requisicion-sala/{id}', 'Sala\RequisicionSalaController@eliminar')->name('eliminar_requisicion_sala');
Route::get('sala/requisicion-sala/{id}/archivo/{archivo}', 'Sala\RequisicionSalaController@descargarArchivo')->name('requisicion_sala_archivo');
Route::post('sala/requisicion-sala/{id}/enviar-arbol-aprobacion', 'Sala\RequisicionSalaController@enviarArbolAprobacion')->name('enviar_arbol_requisicion_sala');
Route::get('sala/leer_historia_requisicion_sala/{id}', 'Sala\RequisicionSalaController@leerHistoria')->name('lee_historia_requisicion_sala');

Route::get('sala/requisicion-sala-reporte', 'Sala\RequisicionSalaReporteController@index')->name('reporte_requisicion_sala');
Route::get('sala/listar-requisicion-sala-reporte/{formato?}', 'Sala\RequisicionSalaReporteController@exportar')->name('listar_reporte_requisicion_sala');

/* Modulo UIF */
/*
 * Actividades
 */

Route::get('uif/actividad_uif', 'Uif\Actividad_UifController@index')->name('consulta_actividad_uif');
Route::get('uif/actividad_uif/crear', 'Uif\Actividad_UifController@crear')->name('crea_actividad_uif');
Route::post('uif/actividad_uif', 'Uif\Actividad_UifController@guardar')->name('guarda_actividad_uif');
Route::get('uif/actividad_uif/{id}/editar', 'Uif\Actividad_UifController@editar')->name('edita_actividad_uif');
Route::put('uif/actividad_uif/{id}', 'Uif\Actividad_UifController@actualizar')->name('actualiza_actividad_uif');
Route::delete('uif/actividad_uif/{id}', 'Uif\Actividad_UifController@eliminar')->name('elimina_actividad_uif');

Route::post('uif/consultaactividad_uif', 'Uif\Actividad_UifController@consultaActividad_Uif')->name('consultar_actividad_uif');
Route::get('uif/leerunaactividad_uif/{actividad_uif_id}', 'Uif\Actividad_UifController@leeUnaActividad_Uif')->name('leer_una_actividad_uif');

/*
 * Paises UIF
 */

Route::get('uif/pais_uif', 'Uif\Pais_UifController@index')->name('consulta_pais_uif');
Route::get('uif/pais_uif/crear', 'Uif\Pais_UifController@crear')->name('crea_pais_uif');
Route::post('uif/pais_uif', 'Uif\Pais_UifController@guardar')->name('guarda_pais_uif');
Route::get('uif/pais_uif/{id}/editar', 'Uif\Pais_UifController@editar')->name('edita_pais_uif');
Route::put('uif/pais_uif/{id}', 'Uif\Pais_UifController@actualizar')->name('actualiza_pais_uif');
Route::delete('uif/pais_uif/{id}', 'Uif\Pais_UifController@eliminar')->name('elimina_pais_uif');

Route::post('uif/consultapais_uif', 'Uif\Pais_UifController@consultaPais_Uif')->name('consultar_pais_uif');
Route::get('uif/leerpais_uif/{pais_uif_id}', 'Uif\Pais_UifController@leePais_Uif')->name('leer_pais_uif');

/*
 * Pep UIF
 */

Route::get('uif/pep_uif', 'Uif\Pep_UifController@index')->name('consulta_pep_uif');
Route::get('uif/pep_uif/crear', 'Uif\Pep_UifController@crear')->name('crea_pep_uif');
Route::post('uif/pep_uif', 'Uif\Pep_UifController@guardar')->name('guarda_pep_uif');
Route::get('uif/pep_uif/{id}/editar', 'Uif\Pep_UifController@editar')->name('edita_pep_uif');
Route::put('uif/pep_uif/{id}', 'Uif\Pep_UifController@actualizar')->name('actualiza_pep_uif');
Route::delete('uif/pep_uif/{id}', 'Uif\Pep_UifController@eliminar')->name('elimina_pep_uif');

/*
 * So UIF
 */

Route::get('uif/so_uif', 'Uif\So_UifController@index')->name('consulta_so_uif');
Route::get('uif/so_uif/crear', 'Uif\So_UifController@crear')->name('crea_so_uif');
Route::post('uif/so_uif', 'Uif\So_UifController@guardar')->name('guarda_so_uif');
Route::get('uif/so_uif/{id}/editar', 'Uif\So_UifController@editar')->name('edita_so_uif');
Route::put('uif/so_uif/{id}', 'Uif\So_UifController@actualizar')->name('actualiza_so_uif');
Route::delete('uif/so_uif/{id}', 'Uif\So_UifController@eliminar')->name('elimina_so_uif');

/*
 * Provincia UIF
 */

Route::get('uif/provincia_uif', 'Uif\Provincia_UifController@index')->name('consulta_provincia_uif');
Route::get('uif/provincia_uif/crear', 'Uif\Provincia_UifController@crear')->name('crea_provincia_uif');
Route::post('uif/provincia_uif', 'Uif\Provincia_UifController@guardar')->name('guarda_provincia_uif');
Route::get('uif/provincia_uif/{id}/editar', 'Uif\Provincia_UifController@editar')->name('edita_provincia_uif');
Route::put('uif/provincia_uif/{id}', 'Uif\Provincia_UifController@actualizar')->name('actualiza_provincia_uif');
Route::delete('uif/provincia_uif/{id}', 'Uif\Provincia_UifController@eliminar')->name('elimina_provincia_uif');

Route::post('uif/consultaprovincia_uif', 'Uif\Provincia_UifController@consultaProvincia_Uif')->name('consultar_provincia_uif');
Route::get('uif/leerprovincia_uif/{provincia_uif_id}', 'Uif\Provincia_UifController@leeProvincia_Uif')->name('leer_provincia_uif');

/*
 * Frecuencia UIF
 */

Route::get('uif/frecuencia_uif', 'Uif\Frecuencia_UifController@index')->name('consulta_frecuencia_uif');
Route::get('uif/frecuencia_uif/crear', 'Uif\Frecuencia_UifController@crear')->name('crea_frecuencia_uif');
Route::post('uif/frecuencia_uif', 'Uif\Frecuencia_UifController@guardar')->name('guarda_frecuencia_uif');
Route::get('uif/frecuencia_uif/{id}/editar', 'Uif\Frecuencia_UifController@editar')->name('edita_frecuencia_uif');
Route::put('uif/frecuencia_uif/{id}', 'Uif\Frecuencia_UifController@actualizar')->name('actualiza_frecuencia_uif');
Route::delete('uif/frecuencia_uif/{id}', 'Uif\Frecuencia_UifController@eliminar')->name('elimina_frecuencia_uif');

/*
 * Juego UIF
 */

Route::get('uif/juego_uif', 'Uif\Juego_UifController@index')->name('consulta_juego_uif');
Route::get('uif/juego_uif/crear', 'Uif\Juego_UifController@crear')->name('crea_juego_uif');
Route::post('uif/juego_uif', 'Uif\Juego_UifController@guardar')->name('guarda_juego_uif');
Route::get('uif/juego_uif/{id}/editar', 'Uif\Juego_UifController@editar')->name('edita_juego_uif');
Route::put('uif/juego_uif/{id}', 'Uif\Juego_UifController@actualizar')->name('actualiza_juego_uif');
Route::delete('uif/juego_uif/{id}', 'Uif\Juego_UifController@eliminar')->name('elimina_juego_uif');

/*
 * Inusualidad UIF
 */

Route::get('uif/inusualidad_uif', 'Uif\Inusualidad_UifController@index')->name('consulta_inusualidad_uif');
Route::get('uif/inusualidad_uif/crear', 'Uif\Inusualidad_UifController@crear')->name('crea_inusualidad_uif');
Route::post('uif/inusualidad_uif', 'Uif\Inusualidad_UifController@guardar')->name('guarda_inusualidad_uif');
Route::get('uif/inusualidad_uif/{id}/editar', 'Uif\Inusualidad_UifController@editar')->name('edita_inusualidad_uif');
Route::put('uif/inusualidad_uif/{id}', 'Uif\Inusualidad_UifController@actualizar')->name('actualiza_inusualidad_uif');
Route::delete('uif/inusualidad_uif/{id}', 'Uif\Inusualidad_UifController@eliminar')->name('elimina_inusualidad_uif');

/*
 * Monto UIF
 */

Route::get('uif/monto_uif', 'Uif\Monto_UifController@index')->name('consulta_monto_uif');
Route::get('uif/monto_uif/crear', 'Uif\Monto_UifController@crear')->name('crea_monto_uif');
Route::post('uif/monto_uif', 'Uif\Monto_UifController@guardar')->name('guarda_monto_uif');
Route::get('uif/monto_uif/{id}/editar', 'Uif\Monto_UifController@editar')->name('edita_monto_uif');
Route::put('uif/monto_uif/{id}', 'Uif\Monto_UifController@actualizar')->name('actualiza_monto_uif');
Route::delete('uif/monto_uif/{id}', 'Uif\Monto_UifController@eliminar')->name('elimina_monto_uif');

/*
 * Factor Riesgo UIF
 */

Route::get('uif/factorriesgo_uif', 'Uif\Factorriesgo_UifController@index')->name('consulta_factorriesgo_uif');
Route::get('uif/factorriesgo_uif/crear', 'Uif\Factorriesgo_UifController@crear')->name('crea_factorriesgo_uif');
Route::post('uif/factorriesgo_uif', 'Uif\Factorriesgo_UifController@guardar')->name('guarda_factorriesgo_uif');
Route::get('uif/factorriesgo_uif/{id}/editar', 'Uif\Factorriesgo_UifController@editar')->name('edita_factorriesgo_uif');
Route::put('uif/factorriesgo_uif/{id}', 'Uif\Factorriesgo_UifController@actualizar')->name('actualiza_factorriesgo_uif');
Route::delete('uif/factorriesgo_uif/{id}', 'Uif\Factorriesgo_UifController@eliminar')->name('elimina_factorriesgo_uif');

/*
 * Puntaje UIF
 */

Route::get('uif/puntaje_uif', 'Uif\Puntaje_UifController@index')->name('consulta_puntaje_uif');
Route::get('uif/puntaje_uif/crear', 'Uif\Puntaje_UifController@crear')->name('crea_puntaje_uif');
Route::post('uif/puntaje_uif', 'Uif\Puntaje_UifController@guardar')->name('guarda_puntaje_uif');
Route::get('uif/puntaje_uif/{id}/editar', 'Uif\Puntaje_UifController@editar')->name('edita_puntaje_uif');
Route::put('uif/puntaje_uif/{id}', 'Uif\Puntaje_UifController@actualizar')->name('actualiza_puntaje_uif');
Route::delete('uif/puntaje_uif/{id}', 'Uif\Puntaje_UifController@eliminar')->name('elimina_puntaje_uif');

/*
 * Localidad UIF
 */

Route::get('uif/localidad_uif', 'Uif\Localidad_UifController@index')->name('consulta_localidad_uif');
Route::get('uif/localidad_uif/crear', 'Uif\Localidad_UifController@crear')->name('crea_localidad_uif');
Route::post('uif/localidad_uif', 'Uif\Localidad_UifController@guardar')->name('guarda_localidad_uif');
Route::get('uif/localidad_uif/{id}/editar', 'Uif\Localidad_UifController@editar')->name('edita_localidad_uif');
Route::put('uif/localidad_uif/{id}', 'Uif\Localidad_UifController@actualizar')->name('actualiza_localidad_uif');
Route::delete('uif/localidad_uif/{id}', 'Uif\Localidad_UifController@eliminar')->name('elimina_localidad_uif');

Route::post('uif/consultalocalidad_uif', 'Uif\Localidad_UifController@consultaLocalidad_Uif')->name('consultar_localidad_uif');
Route::get('uif/leerlocalidad_uif/{localidad_uif_id}', 'Uif\Localidad_UifController@leeLocalidad_Uif')->name('leer_localidad_uif');

Route::get('uif/leerlocalidadesuif/{id}', 'Uif\Localidad_UifController@leerLocalidades')->name('leer_una_localidad_uif');
Route::get('uif/leercodigopostaluif/{id}', 'Uif\Localidad_UifController@leerCodigoPostal')->name('leer_codigo_postal_uif');
/*
 * Profesion UIF
 */

Route::get('uif/profesion_uif', 'Uif\Profesion_UifController@index')->name('consulta_profesion_uif');
Route::get('uif/profesion_uif/crear', 'Uif\Profesion_UifController@crear')->name('crea_profesion_uif');
Route::post('uif/profesion_uif', 'Uif\Profesion_UifController@guardar')->name('guarda_profesion_uif');
Route::get('uif/profesion_uif/{id}/editar', 'Uif\Profesion_UifController@editar')->name('edita_profesion_uif');
Route::put('uif/profesion_uif/{id}', 'Uif\Profesion_UifController@actualizar')->name('actualiza_profesion_uif');
Route::delete('uif/profesion_uif/{id}', 'Uif\Profesion_UifController@eliminar')->name('elimina_profesion_uif');

Route::post('uif/consultaprofesion_uif', 'Uif\Profesion_UifController@consultaProfesion_Uif')->name('consultar_profesion_uif');
Route::get('uif/leerprofesion_uif/{profesion_uif_id}', 'Uif\Profesion_UifController@leeProfesion_Uif')->name('leer_profesion_uif');

/*
 * Nivel Socioeconomico UIF
 */

Route::get('uif/nivelsocioeconomico_uif', 'Uif\Nivelsocioeconomico_UifController@index')->name('consulta_nivelsocioeconomico_uif');
Route::get('uif/nivelsocioeconomico_uif/crear', 'Uif\Nivelsocioeconomico_UifController@crear')->name('crea_nivelsocioeconomico_uif');
Route::post('uif/nivelsocioeconomico_uif', 'Uif\Nivelsocioeconomico_UifController@guardar')->name('guarda_nivelsocioeconomico_uif');
Route::get('uif/nivelsocioeconomico_uif/{id}/editar', 'Uif\Nivelsocioeconomico_UifController@editar')->name('edita_nivelsocioeconomico_uif');
Route::put('uif/nivelsocioeconomico_uif/{id}', 'Uif\Nivelsocioeconomico_UifController@actualizar')->name('actualiza_nivelsocioeconomico_uif');
Route::delete('uif/nivelsocioeconomico_uif/{id}', 'Uif\Nivelsocioeconomico_UifController@eliminar')->name('elimina_nivelsocioeconomico_uif');

/*
 * Estado civil UIF
 */

Route::get('uif/estadocivil_uif', 'Uif\Estadocivil_UifController@index')->name('consulta_estadocivil_uif');
Route::get('uif/estadocivil_uif/crear', 'Uif\Estadocivil_UifController@crear')->name('crea_estadocivil_uif');
Route::post('uif/estadocivil_uif', 'Uif\Estadocivil_UifController@guardar')->name('guarda_estadocivil_uif');
Route::get('uif/estadocivil_uif/{id}/editar', 'Uif\Estadocivil_UifController@editar')->name('edita_estadocivil_uif');
Route::put('uif/estadocivil_uif/{id}', 'Uif\Estadocivil_UifController@actualizar')->name('actualiza_estadocivil_uif');
Route::delete('uif/estadocivil_uif/{id}', 'Uif\Estadocivil_UifController@eliminar')->name('elimina_estadocivil_uif');

/*
 * Clientes UIF — requiere PC con configuración PV estacionamiento (empresa → BSA/KSA/RSA)
 */

Route::middleware('uif.pc_configurada')->group(function () {
    Route::get('uif/cliente_uif', 'Uif\Cliente_UifController@index')->name('consulta_cliente_uif');
    Route::get('uif/cliente_uif/control-firmas', 'Uif\Cliente_UifController@controlFirmas')->name('control_firmas_cliente_uif');
    Route::get('uif/cliente_uif/crear', 'Uif\Cliente_UifController@crear')->name('crea_cliente_uif');
    Route::post('uif/cliente_uif', 'Uif\Cliente_UifController@guardar')->name('guarda_cliente_uif');
    Route::get('uif/cliente_uif/{id}/editar', 'Uif\Cliente_UifController@editar')->name('edita_cliente_uif')->middleware('modo.consulta');
    Route::get('uif/cliente_uif/{id}/listar-premios/{formato?}', 'Uif\Cliente_UifController@listarPremiosCliente')->name('lista_premios_cliente_uif');
    Route::get('uif/cliente_uif/{id}/premios-ficha', 'Uif\Cliente_UifController@premiosFichaPagina')->name('premios_ficha_cliente_uif');
    Route::get('uif/cliente_uif/{id}/explicacion-matriz-riesgo/{formato?}', 'Uif\Cliente_UifController@exportarMatrizRiesgoExplicacion')->name('explicacion_matriz_riesgo_cliente_uif');
    Route::get('uif/cliente_uif/{id}/fotodocumento', 'Uif\Cliente_UifController@mostrarFotodocumento')->name('cliente_uif_fotodocumento');
    Route::get('uif/cliente_uif/{id}/archivo/{archivo}', 'Uif\Cliente_UifController@mostrarArchivo')->name('cliente_uif_archivo')->where('archivo', '.*');
    Route::delete('uif/cliente_uif/{id}/fotodocumento', 'Uif\Cliente_UifController@eliminarFotodocumento')->name('elimina_fotodocumento_cliente_uif');
    Route::put('uif/cliente_uif/{id}', 'Uif\Cliente_UifController@actualizar')->name('actualiza_cliente_uif')->middleware('modo.consulta');
    Route::delete('uif/cliente_uif/{id}', 'Uif\Cliente_UifController@eliminar')->name('elimina_cliente_uif');

    Route::get('uif/listacliente_uif/{formato?}/{busqueda?}', 'Uif\Cliente_UifController@listar')->name('lista_cliente_uif');
    Route::post('uif/consultacliente_uif', 'Uif\Cliente_UifController@consultaCliente_Uif')->name('consultar_cliente_uif');
    Route::get('uif/leercliente_uif/{cliente_uif_id}', 'Uif\Cliente_UifController@leeCliente_Uif')->name('leer_cliente_uif');
    Route::get('uif/calculariesgo_uif/{cliente_uif_id}/{periodo}/{inusualidad_uif_id}', 'Uif\Cliente_UifController@calculaRiesgo')->name('calcula_riesgo_cliente_uif');

    Route::get('uif/crearexportaoperacion', 'Uif\Cliente_UifController@crearExportaOperacion')->name('crear_exporta_operacion');
    Route::post('uif/generaexportaoperacion', 'Uif\Cliente_UifController@generaExportaOperacion')->name('generar_exporta_operacion');
    Route::get('uif/exportaoperacion/{periodo}/{limiteinformeuif}/{empresa_id}', 'Uif\Cliente_UifController@listadoExportaOperacion')->name('listado_exporta_operacion_uif');
    Route::get('uif/exportaoperacion/{periodo}/{limiteinformeuif}/{empresa_id}/xml', 'Uif\Cliente_UifController@exportaOperacion')->name('exporta_cliente_uif');
    Route::get('uif/exportaoperacion/{periodo}/{limiteinformeuif}/{empresa_id}/excel', 'Uif\Cliente_UifController@exportaOperacionExcel')->name('exporta_cliente_uif_excel');
    Route::get('uif/exportaoperacion/{periodo}/{limiteinformeuif}/{empresa_id}/pdf', 'Uif\Cliente_UifController@exportaOperacionPdf')->name('exporta_cliente_uif_pdf');
    Route::get('uif/exportaoperacion/{periodo}/{limiteinformeuif}/{empresa_id}/xml-zip', 'Uif\Cliente_UifController@descargarXmlZip')->name('descargar_cliente_uif_xml_zip');

    Route::get('uif/conciliacion-wigos', 'Uif\UifConciliacionWigosController@index')->name('conciliacion_wigos_uif');
    Route::post('uif/conciliacion-wigos/cargar', 'Uif\UifConciliacionWigosController@cargar')->name('cargar_conciliacion_wigos_uif');
    Route::post('uif/conciliacion-wigos/conciliar', 'Uif\UifConciliacionWigosController@conciliar')->name('conciliar_conciliacion_wigos_uif');
    Route::get('uif/listar-conciliacion-wigos/{formato}', 'Uif\UifConciliacionWigosController@exportar')->name('listar_conciliacion_wigos_uif');

    /*
     * Unificar clientes UIF (supervisor)
     */
    Route::get('uif/unificar-clientes', 'Uif\ClienteUifUnificarController@index')->name('unificar_clientes_uif');
    Route::post('uif/unificar-clientes/preview', 'Uif\ClienteUifUnificarController@preview')->name('preview_unificar_clientes_uif');
    Route::post('uif/unificar-clientes', 'Uif\ClienteUifUnificarController@unificar')->name('ejecutar_unificar_clientes_uif');

    /*
     * Premios UIF
     */

    Route::get('uif/premio_uif', 'Uif\Cliente_Premio_UifController@index')->name('consulta_cliente_premio_uif');
    Route::get('uif/premio_uif/crear/{id}', 'Uif\Cliente_Premio_UifController@crear')->name('crea_cliente_premio_uif')->middleware('modo.consulta');
    Route::post('uif/premio_uif', 'Uif\Cliente_Premio_UifController@guardar')->name('guarda_cliente_premio_uif')->middleware('modo.consulta');
    Route::get('uif/premio_uif/{id}/editar', 'Uif\Cliente_Premio_UifController@editar')->name('edita_cliente_premio_uif')->middleware('modo.consulta');
    Route::put('uif/premio_uif/{id}', 'Uif\Cliente_Premio_UifController@actualizar')->name('actualiza_cliente_premio_uif')->middleware('modo.consulta');
    Route::delete('uif/premio_uif/{id}', 'Uif\Cliente_Premio_UifController@eliminar')->name('elimina_cliente_premio_uif')->middleware('modo.consulta');
    Route::post('uif/elimina_premio_uif', 'Uif\Cliente_Premio_UifController@eliminarExterno')->name('elimina_externo_cliente_premio_uif')->middleware('modo.consulta');

    Route::get('uif/premio_uif/lista_un_premio_uif/{id}', 'Uif\Cliente_Premio_UifController@listarUnPremio')->name('lista_un_cliente_premio_uif')->middleware('modo.consulta');
    Route::get('uif/premio_uif/mostrar_foto/{id}', 'Uif\Cliente_Premio_UifController@mostrarFoto')->name('muestra_foto_cliente_premio_uif')->middleware('modo.consulta');
    Route::get('uif/premio_uif/foto/{archivo}', 'Uif\Cliente_Premio_UifController@mostrarFotoArchivo')->name('cliente_premio_uif_foto_archivo')->where('archivo', '.*');
    Route::get('uif/premio_uif/{id}/archivo/{archivo}', 'Uif\Cliente_Premio_UifController@mostrarArchivo')->name('cliente_premio_uif_archivo')->where('archivo', '.*');
    Route::get('uif/premio_uif/{formato?}/{busqueda?}', 'Uif\Cliente_Premio_UifController@listar')->name('lista_cliente_premio_uif');
});

/*
 * Actividades
 */

Route::get('uif/cliente_congelado_uif', 'Uif\Cliente_Congelado_UifController@index')->name('consulta_cliente_congelado_uif');
Route::get('uif/cliente_congelado_uif/crear', 'Uif\Cliente_Congelado_UifController@crear')->name('crea_cliente_congelado_uif');
Route::post('uif/cliente_congelado_uif', 'Uif\Cliente_Congelado_UifController@guardar')->name('guarda_cliente_congelado_uif');
Route::get('uif/cliente_congelado_uif/{id}/editar', 'Uif\Cliente_Congelado_UifController@editar')->name('edita_cliente_congelado_uif')->middleware('modo.consulta');
Route::put('uif/cliente_congelado_uif/{id}', 'Uif\Cliente_Congelado_UifController@actualizar')->name('actualiza_cliente_congelado_uif')->middleware('modo.consulta');
Route::delete('uif/cliente_congelado_uif/{id}', 'Uif\Cliente_Congelado_UifController@eliminar')->name('elimina_cliente_congelado_uif');

Route::post('uif/consultacliente_congelado_uif', 'Uif\Cliente_Congelado_UifController@consultaCliente_Congelado_Uif')->name('consultar_cliente_congelado_uif');
Route::get('uif/leeruncliente_congelado_uif/{cliente_congelado_uif_id}', 'Uif\Cliente_Congelado_UifController@leeUnCliente_Congelado_Uif')->name('leer_un_cliente_congelado_uif');
Route::get('uif/crea_importacion_cliente_congelado_uif', 'Uif\Cliente_Congelado_UifController@crearImportacionCliente_Congelado_Uif')->name('crear_importacion_cliente_congelado_uif');
Route::post('uif/importa_cliente_congelado_uif', 'Uif\Cliente_Congelado_UifController@importarCliente_Congelado_Uif')->name('importar_cliente_congelado_uif');

// Modulo de ordenes de venta
/*
 * Ordenes de venta
 */

Route::get('ordenventa/ordenventa', 'Ordenventa\OrdenventaController@index')->name('consulta_ordenventa');
Route::get('ordenventa/ordenventa/crear', 'Ordenventa\OrdenventaController@crear')->name('crea_ordenventa');
Route::get('ordenventa/ordenventa/aviso-arbol-grabacion', 'Ordenventa\OrdenventaController@avisoArbolGrabacion')->name('ordenventa_aviso_arbol_grabacion');
Route::post('ordenventa/ordenventa/calcula-impuestos', 'Ordenventa\OrdenventaController@calculaImpuestos')->name('ordenventa_calcula_impuestos');
Route::post('ordenventa/ordenventa', 'Ordenventa\OrdenventaController@guardar')->name('guarda_ordenventa');
Route::get('ordenventa/ordenventa/{id}/editar', 'Ordenventa\OrdenventaController@editar')->name('edita_ordenventa');
Route::put('ordenventa/ordenventa/{id}', 'Ordenventa\OrdenventaController@actualizar')->name('actualiza_ordenventa');
Route::post('ordenventa/ordenventa/{id}/reenviar-arbol-aprobacion', 'Ordenventa\OrdenventaController@reenviarArbolAprobacion')->name('reenviar_arbol_aprobacion_ordenventa');
Route::delete('ordenventa/ordenventa/{id}', 'Ordenventa\OrdenventaController@eliminar')->name('elimina_ordenventa');
Route::get('ordenventa/listaordenventa/{formato?}/{busqueda?}', 'Ordenventa\OrdenventaController@listar')->name('lista_ordenventa');

Route::get('ordenventa/leer_historia_ordenventa/{ordenventa_id}', 'Ordenventa\OrdenventaController@leerHistoriaOrdenventa')->name('lee_historia_ordenventa');
Route::get('ordenventa/leer_comprobantes_ordenventa/{ordenventa_id}', 'Ordenventa\OrdenventaController@leerComprobantesOrdenventa')->name('lee_comprobantes_ordenventa');

Route::get('ordenventa/visualizar/{id}/{hash}', 'Ordenventa\OrdenventaController@visualizar');
Route::post('ventas/calculafacturaporordenventa', 'Ventas\FacturacionController@calculaFacturaPorOrdenventa')->name('calcula_factura_por_ordenventa');
Route::post('ventas/facturarordenventa', 'Ventas\FacturacionController@facturarPorOrdenventa')->name('facturar_ordenventa');

// Actualiza solo orden de venta desde programas externos
Route::get('ordenventa/actualizasoloordenventa/{estadoordenventa}/{ordenventa_id}', 'Ordenventa\OrdenventaController@actualizaSoloOrdenventa')->name('actualiza_solo_ordenventa');

/*
 * Conceptos de ordenes de venta
 */

Route::get('ordenventa/concepto_ordenventa', 'Ordenventa\Concepto_OrdenventaController@index')->name('consultar_concepto_ordenventa');
Route::get('ordenventa/concepto_ordenventa/crear', 'Ordenventa\Concepto_OrdenventaController@crear')->name('crear_concepto_ordenventa');
Route::post('ordenventa/concepto_ordenventa', 'Ordenventa\Concepto_OrdenventaController@guardar')->name('guardar_concepto_ordenventa');
Route::get('ordenventa/concepto_ordenventa/{id}/editar', 'Ordenventa\Concepto_OrdenventaController@editar')->name('editar_concepto_ordenventa');
Route::put('ordenventa/concepto_ordenventa/{id}', 'Ordenventa\Concepto_OrdenventaController@actualizar')->name('actualizar_concepto_ordenventa');
Route::delete('ordenventa/concepto_ordenventa/{id}', 'Ordenventa\Concepto_OrdenventaController@eliminar')->name('eliminar_concepto_ordenventa');

// Modulo de solicitudes de pago
/*
 * Sectores de solicitudes de pago (Anita sueldos / sector)
 */
Route::get('solicitudpago/sector_solicitudpago', 'Solicitudpago\Sector_SolicitudpagoController@index')->name('consultar_sector_solicitudpago');
Route::get('solicitudpago/sector_solicitudpago/crear', 'Solicitudpago\Sector_SolicitudpagoController@crear')->name('crear_sector_solicitudpago');
Route::post('solicitudpago/sector_solicitudpago', 'Solicitudpago\Sector_SolicitudpagoController@guardar')->name('guardar_sector_solicitudpago');
Route::get('solicitudpago/sector_solicitudpago/{id}/editar', 'Solicitudpago\Sector_SolicitudpagoController@editar')->name('editar_sector_solicitudpago');
Route::put('solicitudpago/sector_solicitudpago/{id}', 'Solicitudpago\Sector_SolicitudpagoController@actualizar')->name('actualizar_sector_solicitudpago');
Route::delete('solicitudpago/sector_solicitudpago/{id}', 'Solicitudpago\Sector_SolicitudpagoController@eliminar')->name('eliminar_sector_solicitudpago');

/*
 * Formas de pago de solicitudes (Anita che_ban / formapagosol)
 */
Route::get('solicitudpago/formapagosol', 'Solicitudpago\FormapagosolController@index')->name('consultar_formapagosol');
Route::get('solicitudpago/formapagosol/crear', 'Solicitudpago\FormapagosolController@crear')->name('crear_formapagosol');
Route::post('solicitudpago/formapagosol', 'Solicitudpago\FormapagosolController@guardar')->name('guardar_formapagosol');
Route::get('solicitudpago/formapagosol/{id}/editar', 'Solicitudpago\FormapagosolController@editar')->name('editar_formapagosol');
Route::put('solicitudpago/formapagosol/{id}', 'Solicitudpago\FormapagosolController@actualizar')->name('actualizar_formapagosol');
Route::delete('solicitudpago/formapagosol/{id}', 'Solicitudpago\FormapagosolController@eliminar')->name('eliminar_formapagosol');

/*
 * Conceptos de solicitudes de pago (Anita che_ban / concsol*)
 */
Route::get('solicitudpago/concepto_solicitudpago', 'Solicitudpago\Concepto_SolicitudpagoController@index')->name('consultar_concepto_solicitudpago');
Route::get('solicitudpago/concepto_solicitudpago/crear', 'Solicitudpago\Concepto_SolicitudpagoController@crear')->name('crear_concepto_solicitudpago');
Route::post('solicitudpago/concepto_solicitudpago', 'Solicitudpago\Concepto_SolicitudpagoController@guardar')->name('guardar_concepto_solicitudpago');
Route::post('solicitudpago/concepto_solicitudpago/consultaconcepto', 'Solicitudpago\Concepto_SolicitudpagoController@consultaConcepto')->name('consulta_concepto_solicitudpago');
Route::get('solicitudpago/concepto_solicitudpago/leerporcodigo/{codigo}', 'Solicitudpago\Concepto_SolicitudpagoController@leeUnConceptoPorCodigo')->name('leer_concepto_solicitudpago_por_codigo');
Route::get('solicitudpago/concepto_solicitudpago/leer/{id}', 'Solicitudpago\Concepto_SolicitudpagoController@leeConcepto')->name('leer_concepto_solicitudpago');
Route::get('solicitudpago/concepto_solicitudpago/{id}/cuentas-template', 'Solicitudpago\Concepto_SolicitudpagoController@cuentasTemplate')->name('cuentas_template_concepto_solicitudpago');
Route::get('solicitudpago/concepto_solicitudpago/{id}/editar', 'Solicitudpago\Concepto_SolicitudpagoController@editar')->name('editar_concepto_solicitudpago')->middleware('modo.consulta');
Route::put('solicitudpago/concepto_solicitudpago/{id}', 'Solicitudpago\Concepto_SolicitudpagoController@actualizar')->name('actualizar_concepto_solicitudpago')->middleware('modo.consulta');
Route::delete('solicitudpago/concepto_solicitudpago/{id}', 'Solicitudpago\Concepto_SolicitudpagoController@eliminar')->name('eliminar_concepto_solicitudpago');

/*
 * Solicitudes de pago (Anita che_ban / solpago*)
 */
Route::get('solicitudpago/fecha-pago', 'Solicitudpago\SolicitudpagoFechaPagoController@index')->name('programar_fecha_pago_solicitud');
Route::get('solicitudpago/fecha-pago/reporte/{formato}', 'Solicitudpago\SolicitudpagoFechaPagoController@reporte')->name('reporte_fecha_pago_solicitud');
Route::post('solicitudpago/fecha-pago', 'Solicitudpago\SolicitudpagoFechaPagoController@grabar')->name('grabar_fecha_pago_solicitud');
Route::post('solicitudpago/solicitudpago/workbench/vista', 'Solicitudpago\SolicitudpagoController@guardarVistaListado')->name('guardar_vista_listado_solicitudpago');
Route::delete('solicitudpago/solicitudpago/workbench/vista/{id}', 'Solicitudpago\SolicitudpagoController@eliminarVistaListado')->name('eliminar_vista_listado_solicitudpago');
Route::post('solicitudpago/solicitudpago/workbench/columnas', 'Solicitudpago\SolicitudpagoController@guardarColumnasListado')->name('guardar_columnas_listado_solicitudpago');
Route::post('solicitudpago/solicitudpago/workbench/etiquetas', 'Solicitudpago\SolicitudpagoController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_solicitudpago');
Route::post('solicitudpago/solicitudpago/workbench/preview', 'Solicitudpago\SolicitudpagoController@previewWorkbench')->name('preview_workbench_solicitudpago');
Route::get('solicitudpago/solicitudpago', 'Solicitudpago\SolicitudpagoController@index')->name('consultar_solicitudpago');
Route::get('solicitudpago/lista_solicitudpago/{formato?}/{busqueda?}', 'Solicitudpago\SolicitudpagoController@listar')->name('lista_solicitudpago');
Route::get('solicitudpago/solicitudpago/crear', 'Solicitudpago\SolicitudpagoController@crear')->name('crear_solicitudpago');
Route::post('solicitudpago/solicitudpago', 'Solicitudpago\SolicitudpagoController@guardar')->name('guardar_solicitudpago');
Route::post('solicitudpago/solicitudpago/carga-masiva/preview', 'Solicitudpago\SolicitudpagoController@previewCargaMasiva')->name('preview_carga_masiva_solicitudpago');
Route::post('solicitudpago/solicitudpago/carga-masiva/confirmar', 'Solicitudpago\SolicitudpagoController@confirmarCargaMasiva')->name('confirmar_carga_masiva_solicitudpago');
Route::post('solicitudpago/solicitudpago/calcular-retenciones', 'Solicitudpago\SolicitudpagoController@calcularRetenciones')->name('calcular_retenciones_solicitudpago');
Route::get('solicitudpago/solicitudpago/importar-cuotas/plantilla', 'Solicitudpago\SolicitudpagoController@plantillaImportarCuotas')->name('plantilla_importar_cuotas_solicitudpago');
Route::post('solicitudpago/solicitudpago/importar-cuotas/preview', 'Solicitudpago\SolicitudpagoController@previewImportarCuotas')->name('preview_importar_cuotas_solicitudpago');
Route::get('solicitudpago/solicitudpago/codigos-retencion-proveedor', 'Solicitudpago\SolicitudpagoController@codigosRetencionProveedor')->name('codigos_retencion_proveedor_solicitudpago');
Route::get('solicitudpago/solicitudpago/visualizar/{id}/{hash}', 'Solicitudpago\SolicitudpagoController@visualizar')->name('visualizar_solicitudpago');
Route::get('solicitudpago/solicitudpago/{id}/descargar-paquete/{hash}', 'Solicitudpago\SolicitudpagoController@descargarPaqueteMail')->name('descargar_paquete_mail_solicitudpago');
Route::get('solicitudpago/solicitudpago/{id}/editar', 'Solicitudpago\SolicitudpagoController@editar')->name('editar_solicitudpago')->middleware('modo.consulta');
Route::put('solicitudpago/solicitudpago/{id}', 'Solicitudpago\SolicitudpagoController@actualizar')->name('actualizar_solicitudpago')->middleware('modo.consulta');
Route::get('solicitudpago/solicitudpago/{id}/familia-vinculos', 'Solicitudpago\SolicitudpagoController@familiaVinculos')->name('familia_vinculos_solicitudpago');
Route::delete('solicitudpago/solicitudpago/{id}', 'Solicitudpago\SolicitudpagoController@eliminar')->name('eliminar_solicitudpago');
Route::post('solicitudpago/solicitudpago/{id}/suspender', 'Solicitudpago\SolicitudpagoController@suspender')->name('suspender_solicitudpago');
Route::post('solicitudpago/solicitudpago/{id}/levantar-suspension', 'Solicitudpago\SolicitudpagoController@levantarSuspension')->name('levantar_suspension_solicitudpago');
Route::post('solicitudpago/solicitudpago/{id}/reenviar-arbol-aprobacion', 'Solicitudpago\SolicitudpagoController@reenviarArbolAprobacion')->name('reenviar_arbol_aprobacion_solicitudpago');
Route::post('solicitudpago/solicitudpago/{id}/reenviar-correo-arbol', 'Solicitudpago\SolicitudpagoController@reenviarCorreoArbol')->name('reenviar_correo_arbol_solicitudpago');
Route::get('solicitudpago/solicitudpago/{id}/imprimir-pdf', 'Solicitudpago\SolicitudpagoController@imprimirPdf')->name('imprimir_pdf_solicitudpago');
Route::get('solicitudpago/solicitudpago/{id}/archivo/{archivoId}', 'Solicitudpago\SolicitudpagoController@descargarArchivo')->name('descargar_archivo_solicitudpago');
Route::get('solicitudpago/solicitudpago/{id}/unir-archivos', 'Solicitudpago\SolicitudpagoController@unirArchivos')->name('unir_archivos_solicitudpago');
Route::post('solicitudpago/solicitudpago/{id}/importar-cuotas', 'Solicitudpago\SolicitudpagoController@importarCuotas')->name('importar_cuotas_solicitudpago');
Route::post('solicitudpago/solicitudpago/{id}/marcar-pagada', 'Solicitudpago\SolicitudpagoController@marcarPagada')->name('marcar_pagada_solicitudpago');
Route::get('solicitudpago/solicitudpago/{id}/ir-a-pago', 'Solicitudpago\SolicitudpagoController@irAPago')->name('ir_a_pago_solicitudpago');
Route::post('solicitudpago/solicitudpago/{id}/anular-pago', 'Solicitudpago\SolicitudpagoController@anularPago')->name('anular_pago_solicitudpago');
Route::post('solicitudpago/solicitudpago/{id}/revertir-pago', 'Solicitudpago\SolicitudpagoController@revertirPago')->name('revertir_pago_solicitudpago');
// Compatibilidad: correos del árbol previos a la ruta /visualizar/{id}/{hash}
Route::get('solicitudpago/solicitudpago/{id}/{hash}', 'Solicitudpago\SolicitudpagoController@visualizar');

/*
 * Informe de solicitudes de pago (Anita l-solpagomae.c)
 */
Route::get('solicitudpago/informe-solicitudpago', 'Solicitudpago\SolicitudpagoMaeReporteController@index')->name('informe_solicitudpago');
Route::get('solicitudpago/listar-informe-solicitudpago/{formato?}', 'Solicitudpago\SolicitudpagoMaeReporteController@exportar')->name('listar_informe_solicitudpago');

// Modulo de sueldos y jornales
/*
 * Nombres de bases de sueldos (Anita sueldos / nombase). Sync solo llenado inicial; CRUD vive en el ERP.
 */
Route::get('sueldos/nombrebase', 'Sueldos\Nombrebase_SueldosController@index')->name('consultar_nombrebase_sueldos');
Route::post('sueldos/nombrebase/sincronizar-anita', 'Sueldos\Nombrebase_SueldosController@sincronizarAnita')->name('sincronizar_nombrebase_sueldos');
Route::get('sueldos/nombrebase/crear', 'Sueldos\Nombrebase_SueldosController@crear')->name('crear_nombrebase_sueldos');
Route::post('sueldos/nombrebase', 'Sueldos\Nombrebase_SueldosController@guardar')->name('guardar_nombrebase_sueldos');
Route::get('sueldos/nombrebase/{id}/editar', 'Sueldos\Nombrebase_SueldosController@editar')->name('editar_nombrebase_sueldos');
Route::put('sueldos/nombrebase/{id}', 'Sueldos\Nombrebase_SueldosController@actualizar')->name('actualizar_nombrebase_sueldos');
Route::delete('sueldos/nombrebase/{id}', 'Sueldos\Nombrebase_SueldosController@eliminar')->name('eliminar_nombrebase_sueldos');

/*
 * Categorías de sueldos (Anita sueldos / categoria). Cabecera + bases de cálculo con fecha de vigencia.
 */
Route::get('sueldos/categoria', 'Sueldos\Categoria_SueldosController@index')->name('consultar_categoria_sueldos');
Route::get('sueldos/listacategoria/{formato?}/{busqueda?}', 'Sueldos\Categoria_SueldosController@listar')->name('lista_categoria_sueldos');
Route::post('sueldos/categoria/sincronizar-anita', 'Sueldos\Categoria_SueldosController@sincronizarAnita')->name('sincronizar_categoria_sueldos');
Route::get('sueldos/categoria/crear', 'Sueldos\Categoria_SueldosController@crear')->name('crear_categoria_sueldos');
Route::post('sueldos/categoria', 'Sueldos\Categoria_SueldosController@guardar')->name('guardar_categoria_sueldos');
Route::get('sueldos/categoria/{id}/editar', 'Sueldos\Categoria_SueldosController@editar')->name('editar_categoria_sueldos');
Route::put('sueldos/categoria/{id}', 'Sueldos\Categoria_SueldosController@actualizar')->name('actualizar_categoria_sueldos');
Route::delete('sueldos/categoria/{id}', 'Sueldos\Categoria_SueldosController@eliminar')->name('eliminar_categoria_sueldos');
Route::post('sueldos/categoria/{id}/base', 'Sueldos\Categoria_SueldosController@guardarBase')->name('guardar_base_categoria_sueldos');
Route::post('sueldos/categoria/{id}/vigencias', 'Sueldos\Categoria_SueldosController@guardarVigenciasLote')->name('guardar_vigencias_categoria_sueldos');
Route::put('sueldos/categoria/{id}/vigencia/{baseId}', 'Sueldos\Categoria_SueldosController@actualizarVigencia')->name('actualizar_vigencia_categoria_sueldos');
Route::delete('sueldos/categoria/{id}/base/{baseId}', 'Sueldos\Categoria_SueldosController@eliminarBase')->name('eliminar_base_categoria_sueldos');
Route::delete('sueldos/categoria/{id}/base-completa/{nombrebaseId}', 'Sueldos\Categoria_SueldosController@eliminarBaseCompleta')->name('eliminar_base_completa_categoria_sueldos');
Route::get('sueldos/categoria/{id}/bases', 'Sueldos\Categoria_SueldosController@bases')->name('bases_categoria_sueldos');
Route::get('sueldos/categoria/{id}/historial-bases', 'Sueldos\Categoria_SueldosController@historialBases')->name('historial_bases_categoria_sueldos');

/*
 * Consulta F1 de maestros de sueldos (categoría, agrupamiento, lugar, vacación, ART, sindicato).
 */
Route::post('sueldos/maestro/{maestro}/consulta', 'Sueldos\ConsultaMaestro_SueldosController@consulta')
    ->where('maestro', 'categoria|agrupamiento|lugartrabajo|vacacion|art|sindicato|motivoegreso')
    ->name('consulta_maestro_sueldos');
Route::get('sueldos/maestro/{maestro}/leerporcodigo/{codigo}', 'Sueldos\ConsultaMaestro_SueldosController@leerPorCodigo')
    ->where('maestro', 'categoria|agrupamiento|lugartrabajo|vacacion|art|sindicato|motivoegreso')
    ->name('leer_maestro_sueldos_por_codigo');
Route::get('sueldos/maestro/{maestro}/leer/{id}', 'Sueldos\ConsultaMaestro_SueldosController@leer')
    ->where('maestro', 'categoria|agrupamiento|lugartrabajo|vacacion|art|sindicato|motivoegreso')
    ->name('leer_maestro_sueldos');

/*
 * Obras sociales de sueldos (Anita sueldos / osocial). Sin imputación contable.
 */
Route::get('sueldos/obrasocial', 'Sueldos\Obrasocial_SueldosController@index')->name('consultar_obrasocial_sueldos');
Route::get('sueldos/listaobrasocial/{formato?}/{busqueda?}', 'Sueldos\Obrasocial_SueldosController@listar')->name('lista_obrasocial_sueldos');
Route::post('sueldos/obrasocial/sincronizar-anita', 'Sueldos\Obrasocial_SueldosController@sincronizarAnita')->name('sincronizar_obrasocial_sueldos');
Route::get('sueldos/obrasocial/crear', 'Sueldos\Obrasocial_SueldosController@crear')->name('crear_obrasocial_sueldos');
Route::post('sueldos/obrasocial', 'Sueldos\Obrasocial_SueldosController@guardar')->name('guardar_obrasocial_sueldos');
Route::get('sueldos/obrasocial/{id}/editar', 'Sueldos\Obrasocial_SueldosController@editar')->name('editar_obrasocial_sueldos');
Route::put('sueldos/obrasocial/{id}', 'Sueldos\Obrasocial_SueldosController@actualizar')->name('actualizar_obrasocial_sueldos');
Route::delete('sueldos/obrasocial/{id}', 'Sueldos\Obrasocial_SueldosController@eliminar')->name('eliminar_obrasocial_sueldos');

/*
 * Sindicatos de sueldos (Anita sueldos / sindicato). Sin imputación contable.
 */
Route::get('sueldos/sindicato', 'Sueldos\Sindicato_SueldosController@index')->name('consultar_sindicato_sueldos');
Route::get('sueldos/listasindicato/{formato?}/{busqueda?}', 'Sueldos\Sindicato_SueldosController@listar')->name('lista_sindicato_sueldos');
Route::post('sueldos/sindicato/sincronizar-anita', 'Sueldos\Sindicato_SueldosController@sincronizarAnita')->name('sincronizar_sindicato_sueldos');
Route::get('sueldos/sindicato/crear', 'Sueldos\Sindicato_SueldosController@crear')->name('crear_sindicato_sueldos');
Route::post('sueldos/sindicato', 'Sueldos\Sindicato_SueldosController@guardar')->name('guardar_sindicato_sueldos');
Route::get('sueldos/sindicato/{id}/editar', 'Sueldos\Sindicato_SueldosController@editar')->name('editar_sindicato_sueldos');
Route::put('sueldos/sindicato/{id}', 'Sueldos\Sindicato_SueldosController@actualizar')->name('actualizar_sindicato_sueldos');
Route::delete('sueldos/sindicato/{id}', 'Sueldos\Sindicato_SueldosController@eliminar')->name('eliminar_sindicato_sueldos');

Route::get('sueldos/grupo-liq-final', 'Sueldos\Grupo_Liq_Final_SueldosController@index')->name('consultar_grupo_liq_final_sueldos');
Route::get('sueldos/grupo-liq-final/crear', 'Sueldos\Grupo_Liq_Final_SueldosController@crear')->name('crear_grupo_liq_final_sueldos');
Route::post('sueldos/grupo-liq-final', 'Sueldos\Grupo_Liq_Final_SueldosController@guardar')->name('guardar_grupo_liq_final_sueldos');
Route::get('sueldos/grupo-liq-final/{id}/editar', 'Sueldos\Grupo_Liq_Final_SueldosController@editar')->name('editar_grupo_liq_final_sueldos')->whereNumber('id');
Route::put('sueldos/grupo-liq-final/{id}', 'Sueldos\Grupo_Liq_Final_SueldosController@actualizar')->name('actualizar_grupo_liq_final_sueldos')->whereNumber('id');
Route::delete('sueldos/grupo-liq-final/{id}', 'Sueldos\Grupo_Liq_Final_SueldosController@eliminar')->name('eliminar_grupo_liq_final_sueldos')->whereNumber('id');

/*
 * Plantillas Word y reglas de asignación para emisión de contratos / certificados.
 * Menú canónico: Configuración → por módulo → Sueldos.
 */
Route::get('sueldos/contrato-plantilla', 'Sueldos\Contrato_Plantilla_SueldosController@index')->name('consultar_contrato_plantilla_sueldos');
Route::get('sueldos/contrato-plantilla/crear', 'Sueldos\Contrato_Plantilla_SueldosController@crear')->name('crear_contrato_plantilla_sueldos');
Route::post('sueldos/contrato-plantilla', 'Sueldos\Contrato_Plantilla_SueldosController@guardar')->name('guardar_contrato_plantilla_sueldos');
Route::get('sueldos/contrato-plantilla/{id}/editar', 'Sueldos\Contrato_Plantilla_SueldosController@editar')->name('editar_contrato_plantilla_sueldos');
Route::put('sueldos/contrato-plantilla/{id}', 'Sueldos\Contrato_Plantilla_SueldosController@actualizar')->name('actualizar_contrato_plantilla_sueldos');
Route::delete('sueldos/contrato-plantilla/{id}', 'Sueldos\Contrato_Plantilla_SueldosController@eliminar')->name('eliminar_contrato_plantilla_sueldos');
Route::get('sueldos/contrato-plantilla/{id}/descargar', 'Sueldos\Contrato_Plantilla_SueldosController@descargar')->name('descargar_contrato_plantilla_sueldos');
Route::post('sueldos/contrato-plantilla-asignacion', 'Sueldos\Contrato_Plantilla_SueldosController@guardarAsignacion')->name('guardar_asignacion_contrato_plantilla_sueldos');
Route::put('sueldos/contrato-plantilla-asignacion/{id}', 'Sueldos\Contrato_Plantilla_SueldosController@actualizarAsignacion')->name('actualizar_asignacion_contrato_plantilla_sueldos');
Route::delete('sueldos/contrato-plantilla-asignacion/{id}', 'Sueldos\Contrato_Plantilla_SueldosController@eliminarAsignacion')->name('eliminar_asignacion_contrato_plantilla_sueldos');

/*
 * Fallos de caja de sueldos (Anita sueldos / tblfallo). Sync solo llenado inicial; CRUD vive en el ERP.
 */
Route::get('sueldos/fallocaja', 'Sueldos\Fallocaja_SueldosController@index')->name('consultar_fallocaja_sueldos');
Route::get('sueldos/listafallocaja/{formato?}/{busqueda?}', 'Sueldos\Fallocaja_SueldosController@listar')->name('lista_fallocaja_sueldos');
Route::post('sueldos/fallocaja/sincronizar-anita', 'Sueldos\Fallocaja_SueldosController@sincronizarAnita')->name('sincronizar_fallocaja_sueldos');
Route::get('sueldos/fallocaja/crear', 'Sueldos\Fallocaja_SueldosController@crear')->name('crear_fallocaja_sueldos');
Route::post('sueldos/fallocaja', 'Sueldos\Fallocaja_SueldosController@guardar')->name('guardar_fallocaja_sueldos');
Route::get('sueldos/fallocaja/{id}/editar', 'Sueldos\Fallocaja_SueldosController@editar')->name('editar_fallocaja_sueldos');
Route::put('sueldos/fallocaja/{id}', 'Sueldos\Fallocaja_SueldosController@actualizar')->name('actualizar_fallocaja_sueldos');
Route::delete('sueldos/fallocaja/{id}', 'Sueldos\Fallocaja_SueldosController@eliminar')->name('eliminar_fallocaja_sueldos');

/*
 * Descuentos por fallos (Anita p-dtofallo.c) y cta. cte. (l-fallo.c).
 */
Route::get('sueldos/descuento-fallo', 'Sueldos\DescuentoFallo_SueldosController@index')->name('consultar_descuento_fallo_sueldos');
Route::post('sueldos/descuento-fallo/generar', 'Sueldos\DescuentoFallo_SueldosController@generar')->name('generar_descuento_fallo_sueldos');
Route::get('sueldos/descuento-fallo/{id}', 'Sueldos\DescuentoFallo_SueldosController@ver')->name('ver_descuento_fallo_sueldos');
Route::post('sueldos/descuento-fallo/{id}/anular', 'Sueldos\DescuentoFallo_SueldosController@anular')->name('anular_descuento_fallo_sueldos');

Route::get('sueldos/fallo-reporte', 'Sueldos\FalloReporte_SueldosController@index')->name('fallo_reporte_sueldos');
Route::get('sueldos/listar-fallo-reporte/{formato}', 'Sueldos\FalloReporte_SueldosController@exportar')
    ->name('listar_fallo_reporte_sueldos');

Route::get('sueldos/comparativo-conceptos', 'Sueldos\ComparativoConceptosReporte_SueldosController@index')
    ->name('comparativo_conceptos_sueldos');
Route::get('sueldos/listar-comparativo-conceptos/{formato}', 'Sueldos\ComparativoConceptosReporte_SueldosController@exportar')
    ->name('listar_comparativo_conceptos_sueldos');

Route::get('sueldos/estructura-personal', 'Sueldos\EstructuraPersonalController@index')->name('estructura_personal_sueldos');
Route::get('sueldos/estructura-personal/excel', 'Sueldos\EstructuraPersonalController@excel')->name('excel_estructura_personal_sueldos');

/*
 * Agrupamientos de sueldos (Anita sueldos / agrupamiento). CRUD pesado: paginado + filtros + export.
 * Sync solo llenado inicial; CRUD vive en el ERP.
 */
Route::get('sueldos/agrupamiento', 'Sueldos\Agrupamiento_SueldosController@index')->name('consultar_agrupamiento_sueldos');
Route::get('sueldos/listaagrupamiento/{formato?}/{busqueda?}', 'Sueldos\Agrupamiento_SueldosController@listar')->name('lista_agrupamiento_sueldos');
Route::post('sueldos/agrupamiento/sincronizar-anita', 'Sueldos\Agrupamiento_SueldosController@sincronizarAnita')->name('sincronizar_agrupamiento_sueldos');
Route::get('sueldos/agrupamiento/crear', 'Sueldos\Agrupamiento_SueldosController@crear')->name('crear_agrupamiento_sueldos');
Route::post('sueldos/agrupamiento', 'Sueldos\Agrupamiento_SueldosController@guardar')->name('guardar_agrupamiento_sueldos');
Route::get('sueldos/agrupamiento/{id}/editar', 'Sueldos\Agrupamiento_SueldosController@editar')->name('editar_agrupamiento_sueldos');
Route::put('sueldos/agrupamiento/{id}', 'Sueldos\Agrupamiento_SueldosController@actualizar')->name('actualizar_agrupamiento_sueldos');
Route::delete('sueldos/agrupamiento/{id}', 'Sueldos\Agrupamiento_SueldosController@eliminar')->name('eliminar_agrupamiento_sueldos');

/*
 * Dotación de indumentaria por agrupamiento y sexo (solapa AJAX en el edit de agrupamiento).
 * Sync pull unilateral de prendxagr desde Anita.
 */
Route::get('sueldos/agrupamiento/{id}/dotacion', 'Sueldos\Agrupamiento_DotacionSueldosController@panel')->name('panel_dotacion_agrupamiento');
Route::post('sueldos/agrupamiento/{id}/dotacion', 'Sueldos\Agrupamiento_DotacionSueldosController@guardar')->name('guardar_dotacion_agrupamiento');
Route::put('sueldos/agrupamiento/dotacion/{id}', 'Sueldos\Agrupamiento_DotacionSueldosController@actualizar')->name('actualizar_dotacion_agrupamiento');
Route::delete('sueldos/agrupamiento/dotacion/{id}', 'Sueldos\Agrupamiento_DotacionSueldosController@eliminar')->name('eliminar_dotacion_agrupamiento');
Route::post('sueldos/agrupamiento/dotacion-sincronizar-anita', 'Sueldos\Agrupamiento_DotacionSueldosController@sincronizarAnita')->name('sincronizar_dotacion_agrupamiento');

/*
 * Lugares de trabajo de sueldos (Anita sueldos / lugartrabajo). CRUD pesado: paginado + filtros + export.
 * Sync solo llenado inicial (código y nombre); CRUD vive en el ERP.
 */
Route::get('sueldos/lugartrabajo', 'Sueldos\Lugartrabajo_SueldosController@index')->name('consultar_lugartrabajo_sueldos');
Route::get('sueldos/listalugartrabajo/{formato?}/{busqueda?}', 'Sueldos\Lugartrabajo_SueldosController@listar')->name('lista_lugartrabajo_sueldos');
Route::post('sueldos/lugartrabajo/sincronizar-anita', 'Sueldos\Lugartrabajo_SueldosController@sincronizarAnita')->name('sincronizar_lugartrabajo_sueldos');
Route::get('sueldos/lugartrabajo/crear', 'Sueldos\Lugartrabajo_SueldosController@crear')->name('crear_lugartrabajo_sueldos');
Route::post('sueldos/lugartrabajo', 'Sueldos\Lugartrabajo_SueldosController@guardar')->name('guardar_lugartrabajo_sueldos');
Route::get('sueldos/lugartrabajo/{id}/editar', 'Sueldos\Lugartrabajo_SueldosController@editar')->name('editar_lugartrabajo_sueldos');
Route::put('sueldos/lugartrabajo/{id}', 'Sueldos\Lugartrabajo_SueldosController@actualizar')->name('actualizar_lugartrabajo_sueldos');
Route::delete('sueldos/lugartrabajo/{id}', 'Sueldos\Lugartrabajo_SueldosController@eliminar')->name('eliminar_lugartrabajo_sueldos');

/*
 * Vacaciones de sueldos (Anita sueldos / vacmae + vacmov).
 * Sync solo llenado inicial (cabecera + períodos); CRUD vive en el ERP, sin write-back a Anita.
 */
Route::get('sueldos/vacacion', 'Sueldos\Vacacion_SueldosController@index')->name('consultar_vacacion_sueldos');
Route::get('sueldos/listavacacion/{formato?}/{busqueda?}', 'Sueldos\Vacacion_SueldosController@listar')->name('lista_vacacion_sueldos');
Route::post('sueldos/vacacion/sincronizar-anita', 'Sueldos\Vacacion_SueldosController@sincronizarAnita')->name('sincronizar_vacacion_sueldos');
Route::get('sueldos/vacacion/crear', 'Sueldos\Vacacion_SueldosController@crear')->name('crear_vacacion_sueldos');
Route::post('sueldos/vacacion', 'Sueldos\Vacacion_SueldosController@guardar')->name('guardar_vacacion_sueldos');
Route::get('sueldos/vacacion/{id}/editar', 'Sueldos\Vacacion_SueldosController@editar')->name('editar_vacacion_sueldos');
Route::put('sueldos/vacacion/{id}', 'Sueldos\Vacacion_SueldosController@actualizar')->name('actualizar_vacacion_sueldos');
Route::delete('sueldos/vacacion/{id}', 'Sueldos\Vacacion_SueldosController@eliminar')->name('eliminar_vacacion_sueldos');

/*
 * Conceptos de liquidación de sueldos (Anita sueldos / haberes + habformula).
 * Todo por fórmula; el maestro vive en el ERP, sin write-back a Anita.
 */
Route::get('sueldos/liquidacion', 'Sueldos\Liquidacion_SueldosController@index')->name('consultar_liquidacion_sueldos');
Route::get('sueldos/listaliquidacion/{formato?}/{busqueda?}', 'Sueldos\Liquidacion_SueldosController@listar')->name('lista_liquidacion_sueldos');
Route::post('sueldos/liquidacion/sincronizar-anita', 'Sueldos\Liquidacion_SueldosController@sincronizarAnita')->name('sincronizar_liquidacion_sueldos');
Route::get('sueldos/liquidacion/crear', 'Sueldos\Liquidacion_SueldosController@crear')->name('crear_liquidacion_sueldos');
Route::get('sueldos/liquidacion/proximo-numero', 'Sueldos\Liquidacion_SueldosController@proximoNumero')->name('proximo_numero_liquidacion_sueldos');
Route::get('sueldos/liquidacion/candidatos-empleados', 'Sueldos\Liquidacion_SueldosController@candidatosEmpleados')->name('candidatos_empleados_liquidacion_sueldos');
Route::post('sueldos/liquidacion/consultaliquidacion', 'Sueldos\Liquidacion_SueldosController@consultaLiquidacion')->name('consulta_liquidacion_sueldos');
Route::get('sueldos/liquidacion/leerpornumero/{numero}', 'Sueldos\Liquidacion_SueldosController@leeUnLiquidacionPorNumero')->name('leer_liquidacion_sueldos_por_numero');
Route::get('sueldos/liquidacion/leer/{id}', 'Sueldos\Liquidacion_SueldosController@leeLiquidacion')->name('leer_liquidacion_sueldos');
Route::post('sueldos/liquidacion', 'Sueldos\Liquidacion_SueldosController@guardar')->name('guardar_liquidacion_sueldos');
Route::get('sueldos/liquidacion/{id}/editar', 'Sueldos\Liquidacion_SueldosController@editar')->name('editar_liquidacion_sueldos');
Route::put('sueldos/liquidacion/{id}', 'Sueldos\Liquidacion_SueldosController@actualizar')->name('actualizar_liquidacion_sueldos');
Route::post('sueldos/liquidacion/{id}/estado', 'Sueldos\Liquidacion_SueldosController@estado')->name('estado_liquidacion_sueldos');
Route::post('sueldos/liquidacion/{id}/calcular', 'Sueldos\Liquidacion_SueldosController@calcular')->name('calcular_liquidacion_sueldos');
Route::get('sueldos/liquidacion/{id}/resultado', 'Sueldos\Liquidacion_SueldosController@resultado')->name('resultado_liquidacion_sueldos');
Route::get('sueldos/liquidacion/{id}/asiento', 'Sueldos\Liquidacion_SueldosController@previewAsiento')->name('preview_asiento_liquidacion_sueldos');
Route::get('sueldos/liquidacion/{id}/asiento/export/{formato}', 'Sueldos\Liquidacion_SueldosController@exportarAsiento')->name('exportar_asiento_liquidacion_sueldos');
Route::post('sueldos/liquidacion/{id}/contabilizar', 'Sueldos\Liquidacion_SueldosController@contabilizar')->name('contabilizar_liquidacion_sueldos');
Route::post('sueldos/liquidacion/{id}/descontabilizar', 'Sueldos\Liquidacion_SueldosController@descontabilizar')->name('descontabilizar_liquidacion_sueldos');
Route::post('sueldos/liquidacion/{id}/solicitudpago', 'Sueldos\Liquidacion_SueldosController@generarSolicitudpago')->name('solicitudpago_liquidacion_sueldos');
Route::get('sueldos/liquidacion/{id}/recibo/{reciboId}', 'Sueldos\Liquidacion_SueldosController@reciboPreview')->name('preview_recibo_liquidacion_sueldos');
Route::get('sueldos/liquidacion/{id}/recibo/{reciboId}/pdf', 'Sueldos\Liquidacion_SueldosController@reciboPdf')->name('pdf_recibo_liquidacion_sueldos');
Route::delete('sueldos/liquidacion/{id}/recibo/{reciboId}', 'Sueldos\Liquidacion_SueldosController@eliminarRecibo')->name('eliminar_recibo_liquidacion_sueldos');
Route::get('sueldos/liquidacion/{id}/recibos/pdf', 'Sueldos\Liquidacion_SueldosController@recibosPdf')->name('pdf_recibos_liquidacion_sueldos');
Route::post('sueldos/liquidacion/{id}/confidencial/analizar', 'Sueldos\Liquidacion_SueldosController@analizarConfidencial')->name('analizar_confidencial_liquidacion_sueldos');
Route::post('sueldos/liquidacion/{id}/confidencial/ejecutar', 'Sueldos\Liquidacion_SueldosController@ejecutarConfidencial')->name('ejecutar_confidencial_liquidacion_sueldos');
Route::get('sueldos/liquidacion/{id}/trazar/{empleadoId}', 'Sueldos\Liquidacion_SueldosController@trazar')->name('trazar_liquidacion_sueldos');
Route::get('sueldos/liquidacion/{id}/novedades', 'Sueldos\Novedad_SueldosController@liquidacion')->name('novedades_liquidacion_sueldos');
Route::delete('sueldos/liquidacion/{id}', 'Sueldos\Liquidacion_SueldosController@eliminar')->name('eliminar_liquidacion_sueldos');

/*
 * Novedades de liquidación (entradas del período para el motor: V/P/VC/IC).
 */
Route::get('sueldos/novedad', 'Sueldos\Novedad_SueldosController@index')->name('consultar_novedad_sueldos');
Route::get('sueldos/listanovedad/{formato?}/{busqueda?}', 'Sueldos\Novedad_SueldosController@listar')->name('lista_novedad_sueldos');
Route::post('sueldos/novedad/workbench/vista', 'Sueldos\Novedad_SueldosController@guardarVistaListado')->name('guardar_vista_listado_novedad_sueldos');
Route::delete('sueldos/novedad/workbench/vista/{id}', 'Sueldos\Novedad_SueldosController@eliminarVistaListado')->name('eliminar_vista_listado_novedad_sueldos');
Route::post('sueldos/novedad/workbench/columnas', 'Sueldos\Novedad_SueldosController@guardarColumnasListado')->name('guardar_columnas_listado_novedad_sueldos');
Route::post('sueldos/novedad/workbench/etiquetas', 'Sueldos\Novedad_SueldosController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_novedad_sueldos');
Route::post('sueldos/novedad/workbench/preview', 'Sueldos\Novedad_SueldosController@previewWorkbench')->name('preview_workbench_novedad_sueldos');
Route::post('sueldos/novedad/sincronizar-anita', 'Sueldos\Novedad_SueldosController@sincronizarAnita')->name('sincronizar_novedad_sueldos');
Route::get('sueldos/novedad/importar', 'Sueldos\Novedad_SueldosController@importarForm')->name('importar_novedad_sueldos');
Route::get('sueldos/novedad/importar/plantilla', 'Sueldos\Novedad_SueldosController@plantillaImportacion')->name('plantilla_importar_novedad_sueldos');
Route::post('sueldos/novedad/importar/preview', 'Sueldos\Novedad_SueldosController@previewImportacion')->name('preview_importar_novedad_sueldos');
Route::post('sueldos/novedad/importar', 'Sueldos\Novedad_SueldosController@importar')->name('procesar_importar_novedad_sueldos');
Route::get('sueldos/novedad/empleados-empresa', 'Sueldos\Novedad_SueldosController@empleadosPorEmpresa')->name('empleados_empresa_novedad_sueldos');
Route::get('sueldos/novedad/liquidaciones-empresa', 'Sueldos\Novedad_SueldosController@liquidacionesPorEmpresa')->name('liquidaciones_empresa_novedad_sueldos');
Route::get('sueldos/novedad/crear', 'Sueldos\Novedad_SueldosController@crear')->name('crear_novedad_sueldos');
Route::post('sueldos/novedad', 'Sueldos\Novedad_SueldosController@guardar')->name('guardar_novedad_sueldos');
Route::get('sueldos/novedad/{id}/editar', 'Sueldos\Novedad_SueldosController@editar')->name('editar_novedad_sueldos');
Route::put('sueldos/novedad/{id}', 'Sueldos\Novedad_SueldosController@actualizar')->name('actualizar_novedad_sueldos');
Route::delete('sueldos/novedad/{id}', 'Sueldos\Novedad_SueldosController@eliminar')->name('eliminar_novedad_sueldos');

Route::get('sueldos/ganancias', 'Sueldos\Ganancias_SueldosController@index')->name('consultar_ganancias_sueldos');
Route::post('sueldos/ganancias/simular', 'Sueldos\Ganancias_SueldosController@simular')->name('simular_ganancias_sueldos');

/*
 * ABM Ganancias: plan de líneas, escala Art. 94, deducciones Art. 30.
 */
Route::get('sueldos/ganancia-linea', 'Sueldos\Ganancia_Linea_SueldosController@index')->name('consultar_ganancia_linea_sueldos');
Route::get('sueldos/ganancia-linea/crear', 'Sueldos\Ganancia_Linea_SueldosController@crear')->name('crear_ganancia_linea_sueldos');
Route::post('sueldos/ganancia-linea', 'Sueldos\Ganancia_Linea_SueldosController@guardar')->name('guardar_ganancia_linea_sueldos');
Route::get('sueldos/ganancia-linea/{id}/editar', 'Sueldos\Ganancia_Linea_SueldosController@editar')->name('editar_ganancia_linea_sueldos');
Route::put('sueldos/ganancia-linea/{id}', 'Sueldos\Ganancia_Linea_SueldosController@actualizar')->name('actualizar_ganancia_linea_sueldos');
Route::delete('sueldos/ganancia-linea/{id}', 'Sueldos\Ganancia_Linea_SueldosController@eliminar')->name('eliminar_ganancia_linea_sueldos');

Route::get('sueldos/ganancia-escala', 'Sueldos\Ganancia_Escala_SueldosController@index')->name('consultar_ganancia_escala_sueldos');
Route::get('sueldos/ganancia-escala/{anio}/{mes}/editar', 'Sueldos\Ganancia_Escala_SueldosController@editar')->name('editar_ganancia_escala_sueldos');
Route::put('sueldos/ganancia-escala/{anio}/{mes}', 'Sueldos\Ganancia_Escala_SueldosController@actualizar')->name('actualizar_ganancia_escala_sueldos');

Route::get('sueldos/ganancia-deduccion', 'Sueldos\Ganancia_Deduccion_SueldosController@index')->name('consultar_ganancia_deduccion_sueldos');
Route::get('sueldos/ganancia-deduccion/{codigo}/editar', 'Sueldos\Ganancia_Deduccion_SueldosController@editar')->name('editar_ganancia_deduccion_sueldos');
Route::put('sueldos/ganancia-deduccion/{codigo}', 'Sueldos\Ganancia_Deduccion_SueldosController@actualizar')->name('actualizar_ganancia_deduccion_sueldos');

Route::get('sueldos/grupo-concepto', 'Sueldos\Grupo_Concepto_SueldosController@index')->name('consultar_grupo_concepto_sueldos');
Route::get('sueldos/listagrupo-concepto/{formato?}/{busqueda?}', 'Sueldos\Grupo_Concepto_SueldosController@listar')->name('lista_grupo_concepto_sueldos');
Route::post('sueldos/grupo-concepto/sincronizar-anita', 'Sueldos\Grupo_Concepto_SueldosController@sincronizarAnita')->name('sincronizar_grupo_concepto_sueldos');
Route::get('sueldos/grupo-concepto/crear', 'Sueldos\Grupo_Concepto_SueldosController@crear')->name('crear_grupo_concepto_sueldos');
Route::post('sueldos/grupo-concepto', 'Sueldos\Grupo_Concepto_SueldosController@guardar')->name('guardar_grupo_concepto_sueldos');
Route::get('sueldos/grupo-concepto/{id}/editar', 'Sueldos\Grupo_Concepto_SueldosController@editar')->name('editar_grupo_concepto_sueldos');
Route::put('sueldos/grupo-concepto/{id}', 'Sueldos\Grupo_Concepto_SueldosController@actualizar')->name('actualizar_grupo_concepto_sueldos');
Route::delete('sueldos/grupo-concepto/{id}', 'Sueldos\Grupo_Concepto_SueldosController@eliminar')->name('eliminar_grupo_concepto_sueldos');

Route::get('sueldos/imputacion-concepto', 'Sueldos\Concepto_Imputacion_SueldosController@index')->name('consultar_imputacion_concepto_sueldos');
Route::post('sueldos/imputacion-concepto/modo-asiento', 'Sueldos\Concepto_Imputacion_SueldosController@guardarModoAsiento')->name('guardar_modo_asiento_sueldos');
Route::get('sueldos/listaimputacion-concepto/{formato?}/{busqueda?}', 'Sueldos\Concepto_Imputacion_SueldosController@listar')->name('lista_imputacion_concepto_sueldos');
Route::get('sueldos/imputacion-concepto/crear', 'Sueldos\Concepto_Imputacion_SueldosController@crear')->name('crear_imputacion_concepto_sueldos');
Route::post('sueldos/imputacion-concepto', 'Sueldos\Concepto_Imputacion_SueldosController@guardar')->name('guardar_imputacion_concepto_sueldos');
Route::get('sueldos/imputacion-concepto/{id}/editar', 'Sueldos\Concepto_Imputacion_SueldosController@editar')->name('editar_imputacion_concepto_sueldos')->middleware('modo.consulta');
Route::put('sueldos/imputacion-concepto/{id}', 'Sueldos\Concepto_Imputacion_SueldosController@actualizar')->name('actualizar_imputacion_concepto_sueldos')->middleware('modo.consulta');
Route::delete('sueldos/imputacion-concepto/{id}', 'Sueldos\Concepto_Imputacion_SueldosController@eliminar')->name('eliminar_imputacion_concepto_sueldos');

Route::get('sueldos/concepto', 'Sueldos\Concepto_SueldosController@index')->name('consultar_concepto_sueldos');
Route::get('sueldos/listaconcepto/{formato?}/{busqueda?}', 'Sueldos\Concepto_SueldosController@listar')->name('lista_concepto_sueldos');
Route::post('sueldos/concepto/sincronizar-anita', 'Sueldos\Concepto_SueldosController@sincronizarAnita')->name('sincronizar_concepto_sueldos');
Route::post('sueldos/concepto/actualizar-formulas-anita', 'Sueldos\Concepto_SueldosController@actualizarFormulasAnita')->name('actualizar_formulas_anita_concepto_sueldos');
Route::post('sueldos/concepto/retraducir-formulas', 'Sueldos\Concepto_SueldosController@retraducirFormulas')->name('retraducir_formulas_concepto_sueldos');
Route::post('sueldos/concepto/reclasificar-papo', 'Sueldos\Concepto_SueldosController@reclasificarPapo')->name('reclasificar_papo_concepto_sueldos');
Route::post('sueldos/concepto/validar-formula', 'Sueldos\Concepto_SueldosController@validarFormula')->name('validar_formula_concepto_sueldos');
Route::get('sueldos/concepto/crear', 'Sueldos\Concepto_SueldosController@crear')->name('crear_concepto_sueldos');
Route::post('sueldos/concepto', 'Sueldos\Concepto_SueldosController@guardar')->name('guardar_concepto_sueldos');
Route::post('sueldos/concepto/consultaconcepto', 'Sueldos\Concepto_SueldosController@consultaConcepto')->name('consulta_concepto_sueldos');
Route::get('sueldos/concepto/leerporcodigo/{codigo}', 'Sueldos\Concepto_SueldosController@leeUnConceptoPorCodigo')->name('leer_concepto_sueldos_por_codigo');
Route::get('sueldos/concepto/leer/{id}', 'Sueldos\Concepto_SueldosController@leeConcepto')->name('leer_concepto_sueldos');
Route::get('sueldos/concepto/{id}/editar', 'Sueldos\Concepto_SueldosController@editar')->name('editar_concepto_sueldos')->middleware('modo.consulta');
Route::put('sueldos/concepto/{id}', 'Sueldos\Concepto_SueldosController@actualizar')->name('actualizar_concepto_sueldos')->middleware('modo.consulta');
Route::post('sueldos/concepto/{id}/depurar-formula', 'Sueldos\Concepto_SueldosController@depurarFormula')->name('depurar_formula_concepto_sueldos');
Route::delete('sueldos/concepto/{id}', 'Sueldos\Concepto_SueldosController@eliminar')->name('eliminar_concepto_sueldos');

Route::get('sueldos/parametro', 'Sueldos\Parametro_SueldosController@index')->name('consultar_parametro_sueldos');
Route::get('sueldos/listaparametro/{formato?}/{busqueda?}', 'Sueldos\Parametro_SueldosController@listar')->name('lista_parametro_sueldos');
Route::get('sueldos/parametro/crear', 'Sueldos\Parametro_SueldosController@crear')->name('crear_parametro_sueldos');
Route::post('sueldos/parametro', 'Sueldos\Parametro_SueldosController@guardar')->name('guardar_parametro_sueldos');
Route::get('sueldos/parametro/{id}/editar', 'Sueldos\Parametro_SueldosController@editar')->name('editar_parametro_sueldos');
Route::put('sueldos/parametro/{id}', 'Sueldos\Parametro_SueldosController@actualizar')->name('actualizar_parametro_sueldos');
Route::delete('sueldos/parametro/{id}', 'Sueldos\Parametro_SueldosController@eliminar')->name('eliminar_parametro_sueldos');

Route::get('sueldos/recibo-firma', 'Sueldos\ReciboFirma_SueldosController@index')->name('recibo_firma_sueldos');
Route::put('sueldos/recibo-firma', 'Sueldos\ReciboFirma_SueldosController@actualizar')->name('actualizar_recibo_firma_sueldos');

Route::get('sueldos/antiguedad-tabla', 'Sueldos\Antiguedad_Tabla_SueldosController@index')->name('consultar_antiguedad_tabla_sueldos');
Route::get('sueldos/listaantiguedadtabla/{formato?}/{busqueda?}', 'Sueldos\Antiguedad_Tabla_SueldosController@listar')->name('lista_antiguedad_tabla_sueldos');
Route::post('sueldos/antiguedad-tabla/sincronizar-anita', 'Sueldos\Antiguedad_Tabla_SueldosController@sincronizarAnita')->name('sincronizar_antiguedad_tabla_sueldos');
Route::get('sueldos/antiguedad-tabla/crear', 'Sueldos\Antiguedad_Tabla_SueldosController@crear')->name('crear_antiguedad_tabla_sueldos');
Route::post('sueldos/antiguedad-tabla', 'Sueldos\Antiguedad_Tabla_SueldosController@guardar')->name('guardar_antiguedad_tabla_sueldos');
Route::get('sueldos/antiguedad-tabla/{id}/editar', 'Sueldos\Antiguedad_Tabla_SueldosController@editar')->name('editar_antiguedad_tabla_sueldos');
Route::put('sueldos/antiguedad-tabla/{id}', 'Sueldos\Antiguedad_Tabla_SueldosController@actualizar')->name('actualizar_antiguedad_tabla_sueldos');
Route::delete('sueldos/antiguedad-tabla/{id}', 'Sueldos\Antiguedad_Tabla_SueldosController@eliminar')->name('eliminar_antiguedad_tabla_sueldos');

/*
 * Acumuladores de liquidación (agrupan importes por tipo de concepto).
 */
Route::get('sueldos/acumulador', 'Sueldos\Acumulador_SueldosController@index')->name('consultar_acumulador_sueldos');
Route::get('sueldos/listaacumulador/{formato?}/{busqueda?}', 'Sueldos\Acumulador_SueldosController@listar')->name('lista_acumulador_sueldos');
Route::get('sueldos/acumulador/crear', 'Sueldos\Acumulador_SueldosController@crear')->name('crear_acumulador_sueldos');
Route::post('sueldos/acumulador', 'Sueldos\Acumulador_SueldosController@guardar')->name('guardar_acumulador_sueldos');
Route::get('sueldos/acumulador/{id}/editar', 'Sueldos\Acumulador_SueldosController@editar')->name('editar_acumulador_sueldos');
Route::put('sueldos/acumulador/{id}', 'Sueldos\Acumulador_SueldosController@actualizar')->name('actualizar_acumulador_sueldos');
Route::delete('sueldos/acumulador/{id}', 'Sueldos\Acumulador_SueldosController@eliminar')->name('eliminar_acumulador_sueldos');

/*
 * Tipos de ausencia (catálogo del ledger de vacaciones/licencias/ausencias).
 * Seed alineado a LCT art. 158 (licencias especiales pagas vigentes).
 */
Route::get('sueldos/tipo-ausencia', 'Sueldos\Tipo_Ausencia_SueldosController@index')->name('consultar_tipo_ausencia_sueldos');
Route::get('sueldos/listatipoausencia/{formato?}/{busqueda?}', 'Sueldos\Tipo_Ausencia_SueldosController@listar')->name('lista_tipo_ausencia_sueldos');
Route::get('sueldos/tipo-ausencia/crear', 'Sueldos\Tipo_Ausencia_SueldosController@crear')->name('crear_tipo_ausencia_sueldos');
Route::post('sueldos/tipo-ausencia', 'Sueldos\Tipo_Ausencia_SueldosController@guardar')->name('guardar_tipo_ausencia_sueldos');
Route::get('sueldos/tipo-ausencia/{id}/editar', 'Sueldos\Tipo_Ausencia_SueldosController@editar')->name('editar_tipo_ausencia_sueldos');
Route::put('sueldos/tipo-ausencia/{id}', 'Sueldos\Tipo_Ausencia_SueldosController@actualizar')->name('actualizar_tipo_ausencia_sueldos');
Route::delete('sueldos/tipo-ausencia/{id}', 'Sueldos\Tipo_Ausencia_SueldosController@eliminar')->name('eliminar_tipo_ausencia_sueldos');

/*
 * Tipos y motivos de sanción disciplinaria (catálogos del expediente).
 */
Route::get('sueldos/tipo-sancion', 'Sueldos\Tipo_Sancion_SueldosController@index')->name('consultar_tipo_sancion_sueldos');
Route::get('sueldos/listatiposancion/{formato?}/{busqueda?}', 'Sueldos\Tipo_Sancion_SueldosController@listar')->name('lista_tipo_sancion_sueldos');
Route::post('sueldos/tipo-sancion/consulta', 'Sueldos\Tipo_Sancion_SueldosController@consulta')->name('consulta_tipo_sancion_sueldos');
Route::get('sueldos/tipo-sancion/leerporcodigo/{codigo}', 'Sueldos\Tipo_Sancion_SueldosController@leerPorCodigo')->name('leer_tipo_sancion_sueldos_por_codigo');
Route::get('sueldos/tipo-sancion/leer/{id}', 'Sueldos\Tipo_Sancion_SueldosController@leer')->name('leer_tipo_sancion_sueldos');
Route::get('sueldos/tipo-sancion/crear', 'Sueldos\Tipo_Sancion_SueldosController@crear')->name('crear_tipo_sancion_sueldos');
Route::post('sueldos/tipo-sancion', 'Sueldos\Tipo_Sancion_SueldosController@guardar')->name('guardar_tipo_sancion_sueldos');
Route::get('sueldos/tipo-sancion/{id}/editar', 'Sueldos\Tipo_Sancion_SueldosController@editar')->name('editar_tipo_sancion_sueldos');
Route::put('sueldos/tipo-sancion/{id}', 'Sueldos\Tipo_Sancion_SueldosController@actualizar')->name('actualizar_tipo_sancion_sueldos');
Route::delete('sueldos/tipo-sancion/{id}', 'Sueldos\Tipo_Sancion_SueldosController@eliminar')->name('eliminar_tipo_sancion_sueldos');

Route::get('sueldos/motivo-sancion', 'Sueldos\Motivo_Sancion_SueldosController@index')->name('consultar_motivo_sancion_sueldos');
Route::get('sueldos/listamotivosancion/{formato?}/{busqueda?}', 'Sueldos\Motivo_Sancion_SueldosController@listar')->name('lista_motivo_sancion_sueldos');
Route::post('sueldos/motivo-sancion/consulta', 'Sueldos\Motivo_Sancion_SueldosController@consulta')->name('consulta_motivo_sancion_sueldos');
Route::get('sueldos/motivo-sancion/leerporcodigo/{codigo}', 'Sueldos\Motivo_Sancion_SueldosController@leerPorCodigo')->name('leer_motivo_sancion_sueldos_por_codigo');
Route::get('sueldos/motivo-sancion/leer/{id}', 'Sueldos\Motivo_Sancion_SueldosController@leer')->name('leer_motivo_sancion_sueldos');
Route::get('sueldos/motivo-sancion/crear', 'Sueldos\Motivo_Sancion_SueldosController@crear')->name('crear_motivo_sancion_sueldos');
Route::post('sueldos/motivo-sancion', 'Sueldos\Motivo_Sancion_SueldosController@guardar')->name('guardar_motivo_sancion_sueldos');
Route::get('sueldos/motivo-sancion/{id}/editar', 'Sueldos\Motivo_Sancion_SueldosController@editar')->name('editar_motivo_sancion_sueldos');
Route::put('sueldos/motivo-sancion/{id}', 'Sueldos\Motivo_Sancion_SueldosController@actualizar')->name('actualizar_motivo_sancion_sueldos');
Route::delete('sueldos/motivo-sancion/{id}', 'Sueldos\Motivo_Sancion_SueldosController@eliminar')->name('eliminar_motivo_sancion_sueldos');

Route::get('sueldos/sancion-reporte', 'Sueldos\SancionReporte_SueldosController@index')->name('sancion_reporte_sueldos');
Route::post('sueldos/sancion-reporte/workbench/vista', 'Sueldos\SancionReporte_SueldosController@guardarVistaListado')->name('guardar_vista_listado_sancion_reporte_sueldos');
Route::delete('sueldos/sancion-reporte/workbench/vista/{id}', 'Sueldos\SancionReporte_SueldosController@eliminarVistaListado')->name('eliminar_vista_listado_sancion_reporte_sueldos');
Route::post('sueldos/sancion-reporte/workbench/columnas', 'Sueldos\SancionReporte_SueldosController@guardarColumnasListado')->name('guardar_columnas_listado_sancion_reporte_sueldos');
Route::post('sueldos/sancion-reporte/workbench/etiquetas', 'Sueldos\SancionReporte_SueldosController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_sancion_reporte_sueldos');
Route::post('sueldos/sancion-reporte/workbench/preview', 'Sueldos\SancionReporte_SueldosController@previewWorkbench')->name('preview_workbench_sancion_reporte_sueldos');
Route::get('sueldos/listar-sancion-reporte/{formato}', 'Sueldos\SancionReporte_SueldosController@exportar')->name('listar_sancion_reporte_sueldos');

/*
 * Reporte de saldos de vacaciones (consulta paginada + PDF/Excel/CSV).
 * Lee el ledger (empleado_cuota_movimiento_sueldos); recalcular devenga a demanda.
 */
Route::get('sueldos/saldo-vacaciones', 'Sueldos\SaldoVacaciones_SueldosController@index')->name('saldo_vacaciones_sueldos');
Route::get('sueldos/listar-saldo-vacaciones/{formato}', 'Sueldos\SaldoVacaciones_SueldosController@exportar')->name('listar_saldo_vacaciones_sueldos');
Route::post('sueldos/saldo-vacaciones/recalcular', 'Sueldos\SaldoVacaciones_SueldosController@recalcular')->name('recalcular_saldo_vacaciones_sueldos');

/*
 * Listados definibles de sueldos (Anita listmae/listcol/listcon).
 */
Route::get('sueldos/reporte-definible', 'Sueldos\ReporteSueldosDefinibleController@index')->name('reporte_sueldos_definible');
Route::get('sueldos/lista-reporte-sueldos-definible/{formato?}/{busqueda?}', 'Sueldos\ReporteSueldosDefinibleController@listar')->name('lista_reporte_sueldos_definible');
Route::get('sueldos/reporte-definible/crear', 'Sueldos\ReporteSueldosDefinibleController@crear')->name('crear_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/consulta-asociado', 'Sueldos\ReporteSueldosDefinibleController@consultaAsociado')->name('consulta_asociado_reporte_sueldos_definible');
Route::get('sueldos/reporte-definible/leer-asociado/{tipo}/{codigo}', 'Sueldos\ReporteSueldosDefinibleController@leerAsociado')->name('leer_asociado_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible', 'Sueldos\ReporteSueldosDefinibleController@guardar')->name('guardar_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/importar-anita', 'Sueldos\ReporteSueldosDefinibleController@importarAnita')->name('importar_reporte_sueldos_definible_anita');
Route::post('sueldos/reporte-definible/desde-plantilla', 'Sueldos\ReporteSueldosDefinibleController@crearDesdePlantilla')->name('crear_desde_plantilla_reporte_sueldos_definible');
Route::get('sueldos/reporte-definible/manual', 'Sueldos\ReporteSueldosDefinibleController@manual')->name('manual_reporte_sueldos_definible');
Route::get('sueldos/reporte-definible/ejecutar/{id?}', 'Sueldos\ReporteSueldosDefinibleController@ejecutar')->name('ejecutar_reporte_sueldos_definible');
Route::get('sueldos/listar-paridad-reporte-sueldos-definible/{id}/{formato?}', 'Sueldos\ReporteSueldosDefinibleController@exportarParidadAnita')->name('listar_paridad_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/{id}/encolar', 'Sueldos\ReporteSueldosDefinibleController@encolar')->name('encolar_reporte_sueldos_definible');
Route::get('sueldos/listar-reporte-sueldos-definible/{id}/{formato}', 'Sueldos\ReporteSueldosDefinibleController@exportar')->name('listar_reporte_sueldos_definible');
Route::get('sueldos/reporte-definible/{id}/preview-estructura', 'Sueldos\ReporteSueldosDefinibleController@previewEstructura')->name('preview_estructura_reporte_sueldos_definible');
Route::get('sueldos/reporte-definible/{id}/paridad', 'Sueldos\ReporteSueldosDefinibleController@paridadAnita')->name('paridad_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/{id}/paridad/certificar', 'Sueldos\ReporteSueldosDefinibleController@certificarParidadAnita')->name('certificar_paridad_reporte_sueldos_definible');
Route::get('sueldos/reporte-definible/{id}/paridad/acta/{certificacionId}', 'Sueldos\ReporteSueldosDefinibleController@actaCertificacionParidad')->name('acta_paridad_reporte_sueldos_definible');
Route::get('sueldos/reporte-definible/{id}/drill', 'Sueldos\ReporteSueldosDefinibleController@drillJson')->name('drill_reporte_sueldos_definible');
Route::get('sueldos/reporte-definible/{id}/editar', 'Sueldos\ReporteSueldosDefinibleController@editar')->name('editar_reporte_sueldos_definible');
Route::get('sueldos/reporte-definible/{id}/dashboard', 'Sueldos\ReporteSueldosDefinibleDashboardController@show')->name('dashboard_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/{id}/dashboard', 'Sueldos\ReporteSueldosDefinibleDashboardController@guardar')->name('guardar_dashboard_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/{id}/pivot', 'Sueldos\ReporteSueldosDefinibleDashboardController@pivot')->name('pivot_reporte_sueldos_definible');
Route::get('sueldos/reporte-definible/{id}/pivot/{uuid}', 'Sueldos\ReporteSueldosDefinibleDashboardController@pivotEstado')->name('estado_pivot_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/{id}/publicar-dataset/{datasetId}', 'Sueldos\ReporteSueldosDefinibleController@publicarDataset')->name('publicar_dataset_reporte_sueldos_definible');

Route::get('admin/api-tokens', 'Admin\ApiTokenUsuarioController@index')->name('api_token_usuario');
Route::post('admin/api-tokens', 'Admin\ApiTokenUsuarioController@store')->name('crear_api_token_usuario');
Route::delete('admin/api-tokens/{tokenId}', 'Admin\ApiTokenUsuarioController@destroy')->name('revocar_api_token_usuario');
Route::put('sueldos/reporte-definible/{id}', 'Sueldos\ReporteSueldosDefinibleController@actualizar')->name('actualizar_reporte_sueldos_definible');
Route::delete('sueldos/reporte-definible/{id}', 'Sueldos\ReporteSueldosDefinibleController@eliminar')->name('eliminar_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/{id}/copiar', 'Sueldos\ReporteSueldosDefinibleController@copiar')->name('copiar_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/{id}/columna', 'Sueldos\ReporteSueldosDefinibleController@guardarColumna')->name('guardar_columna_reporte_sueldos_definible');
Route::delete('sueldos/reporte-definible/{id}/columna/{columnaId}', 'Sueldos\ReporteSueldosDefinibleController@eliminarColumna')->name('eliminar_columna_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/{id}/publicar-version', 'Sueldos\ReporteSueldosDefinibleController@publicarVersion')->name('publicar_version_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/{id}/restaurar-version/{versionId}', 'Sueldos\ReporteSueldosDefinibleController@restaurarVersion')->name('restaurar_version_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/{id}/acl', 'Sueldos\ReporteSueldosDefinibleController@guardarAcl')->name('guardar_acl_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/{id}/suscripcion', 'Sueldos\ReporteSueldosDefinibleController@guardarSuscripcion')->name('guardar_suscripcion_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/{id}/suscripcion/{suscripcionId}/probar', 'Sueldos\ReporteSueldosDefinibleController@probarSuscripcion')->name('probar_suscripcion_reporte_sueldos_definible');
Route::delete('sueldos/reporte-definible/{id}/suscripcion/{suscripcionId}', 'Sueldos\ReporteSueldosDefinibleController@eliminarSuscripcion')->name('eliminar_suscripcion_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/{id}/suscripcion/{suscripcionId}/destinatario', 'Sueldos\ReporteSueldosDefinibleController@guardarDestinatarioSuscripcion')->name('guardar_destinatario_suscripcion_reporte_sueldos_definible');
Route::delete('sueldos/reporte-definible/{id}/suscripcion/{suscripcionId}/destinatario/{destinatarioId}', 'Sueldos\ReporteSueldosDefinibleController@eliminarDestinatarioSuscripcion')->name('eliminar_destinatario_suscripcion_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/{id}/alerta', 'Sueldos\ReporteSueldosDefinibleController@guardarAlerta')->name('guardar_alerta_reporte_sueldos_definible');
Route::delete('sueldos/reporte-definible/{id}/alerta/{alertaId}', 'Sueldos\ReporteSueldosDefinibleController@eliminarAlerta')->name('eliminar_alerta_reporte_sueldos_definible');
Route::post('sueldos/reporte-definible/{id}/variante', 'Sueldos\ReporteSueldosDefinibleController@guardarVariante')->name('guardar_variante_reporte_sueldos_definible');
Route::delete('sueldos/reporte-definible/{id}/variante/{varianteId}', 'Sueldos\ReporteSueldosDefinibleController@eliminarVariante')->name('eliminar_variante_reporte_sueldos_definible');

/*
 * Indumentaria: ABM de prendas + matriz de variantes (color × talle → SKU).
 * Puente con el maestro de artículos (stock) para descontar existencias en la entrega.
 */
Route::get('sueldos/prenda', 'Sueldos\Prenda_SueldosController@index')->name('consultar_prenda_sueldos');
Route::get('sueldos/listaprenda/{formato?}/{busqueda?}', 'Sueldos\Prenda_SueldosController@listar')->name('lista_prenda_sueldos');
Route::post('sueldos/prenda/sincronizar-anita', 'Sueldos\Prenda_SueldosController@sincronizarAnita')->name('sincronizar_prenda_sueldos');
Route::post('sueldos/prenda/consultaprenda', 'Sueldos\Prenda_SueldosController@consultaPrenda')->name('consulta_prenda_sueldos');
Route::get('sueldos/prenda/resolverprenda', 'Sueldos\Prenda_SueldosController@resolverPrenda')->name('resolver_prenda_sueldos');
Route::get('sueldos/prenda/crear', 'Sueldos\Prenda_SueldosController@crear')->name('crear_prenda_sueldos');
Route::post('sueldos/prenda', 'Sueldos\Prenda_SueldosController@guardar')->name('guardar_prenda_sueldos');
Route::get('sueldos/prenda/{id}/editar', 'Sueldos\Prenda_SueldosController@editar')->name('editar_prenda_sueldos')->middleware('modo.consulta');
Route::put('sueldos/prenda/{id}', 'Sueldos\Prenda_SueldosController@actualizar')->name('actualizar_prenda_sueldos');
Route::delete('sueldos/prenda/{id}', 'Sueldos\Prenda_SueldosController@eliminar')->name('eliminar_prenda_sueldos');

/*
 * Indumentaria: configuración (depósito origen + tipo transacción), variantes y reporte de entregas.
 * La entrega descuenta stock y genera asiento reutilizando el circuito de movimientos de stock.
 */
Route::get('sueldos/indumentaria/configuracion', 'Sueldos\Indumentaria_ConfiguracionController@editar')->name('config_indumentaria');
Route::put('sueldos/indumentaria/configuracion', 'Sueldos\Indumentaria_ConfiguracionController@actualizar')->name('actualizar_config_indumentaria');
Route::get('sueldos/indumentaria/prenda/{prenda}/variantes', 'Sueldos\Empleado_IndumentariaSueldosController@variantes')->name('indumentaria_prenda_variantes');
Route::post('sueldos/indumentaria/prenda/{prenda}/consultavariante', 'Sueldos\Empleado_IndumentariaSueldosController@consultaVariante')->name('consulta_variante_prenda_sueldos');
Route::get('sueldos/indumentaria/resolvervariante', 'Sueldos\Empleado_IndumentariaSueldosController@resolverVariante')->name('resolver_variante_prenda_sueldos');
Route::get('sueldos/entrega-prenda', 'Sueldos\Entrega_PrendaReporteController@index')->name('entrega_prenda_reporte');
Route::get('sueldos/listar-entrega-prenda/{formato?}', 'Sueldos\Entrega_PrendaReporteController@exportar')->name('listar_entrega_prenda');
Route::get('sueldos/entrega-prenda/{entrega}/comprobante', 'Sueldos\Entrega_PrendaReporteController@comprobante')->name('comprobante_entrega_prenda');
Route::get('sueldos/entrega-prenda/{entrega}/editar', 'Sueldos\Entrega_PrendaReporteController@editar')->name('editar_entrega_prenda');
Route::put('sueldos/entrega-prenda/{entrega}', 'Sueldos\Entrega_PrendaReporteController@actualizar')->name('actualizar_entrega_prenda');
Route::post('sueldos/entrega-prenda/{entrega}/anular', 'Sueldos\Empleado_IndumentariaSueldosController@anular')->name('anular_entrega_prenda_sueldos');
Route::post('sueldos/entrega-prenda/{entrega}/tulegajo', 'Sueldos\Empleado_IndumentariaSueldosController@enviarTulegajo')->name('tulegajo_entrega_prenda_sueldos');
Route::post('sueldos/entrega-prenda/workbench/vista', 'Sueldos\Entrega_PrendaReporteController@guardarVistaListado')->name('guardar_vista_listado_entrega_prenda');
Route::delete('sueldos/entrega-prenda/workbench/vista/{id}', 'Sueldos\Entrega_PrendaReporteController@eliminarVistaListado')->name('eliminar_vista_listado_entrega_prenda');
Route::post('sueldos/entrega-prenda/workbench/columnas', 'Sueldos\Entrega_PrendaReporteController@guardarColumnasListado')->name('guardar_columnas_listado_entrega_prenda');
Route::post('sueldos/entrega-prenda/workbench/etiquetas', 'Sueldos\Entrega_PrendaReporteController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_entrega_prenda');
Route::post('sueldos/entrega-prenda/workbench/preview', 'Sueldos\Entrega_PrendaReporteController@previewWorkbench')->name('preview_workbench_entrega_prenda');

Route::get('sueldos/indumentaria/planificacion', 'Sueldos\Indumentaria_PlanificacionController@index')->name('planificacion_indumentaria');
Route::get('sueldos/indumentaria/listar-planificacion/{formato?}', 'Sueldos\Indumentaria_PlanificacionController@exportar')->name('listar_planificacion_indumentaria');

/*
 * Solicitudes de indumentaria: árbol de aprobación propio (opcional, por empresa/agrupamiento),
 * bandeja de aprobación y reporte con export PDF/Excel/CSV.
 */
Route::get('sueldos/indumentaria/aprobacion', 'Sueldos\Aprobacion_IndumentariaController@index')->name('aprobacion_indumentaria');
Route::post('sueldos/indumentaria/aprobacion', 'Sueldos\Aprobacion_IndumentariaController@guardar')->name('guardar_aprobacion_indumentaria');
Route::delete('sueldos/indumentaria/aprobacion/{id}', 'Sueldos\Aprobacion_IndumentariaController@eliminar')->name('eliminar_aprobacion_indumentaria');

Route::get('sueldos/indumentaria/bandeja', 'Sueldos\Solicitud_IndumentariaController@bandeja')->name('bandeja_solicitud_indumentaria');
Route::post('sueldos/indumentaria/bandeja/{solicitud}/aprobar', 'Sueldos\Solicitud_IndumentariaController@aprobarBandeja')->name('aprobar_bandeja_solicitud_indumentaria');
Route::post('sueldos/indumentaria/bandeja/{solicitud}/rechazar', 'Sueldos\Solicitud_IndumentariaController@rechazarBandeja')->name('rechazar_bandeja_solicitud_indumentaria');
Route::get('sueldos/indumentaria/solicitudes', 'Sueldos\Solicitud_IndumentariaController@index')->name('reporte_solicitud_indumentaria');
Route::get('sueldos/indumentaria/listar-solicitudes/{formato?}', 'Sueldos\Solicitud_IndumentariaController@exportar')->name('listar_solicitud_indumentaria');

/*
 * Empleados de sueldos (Anita empleado + empley + emping).
 * Alta provisoria con aviso/autorización; baja/reincorporación con historia.
 */
Route::get('sueldos/empleado', 'Sueldos\Empleado_SueldosController@index')->name('consultar_empleado_sueldos');
Route::post('sueldos/empleado/workbench/vista', 'Sueldos\Empleado_SueldosController@guardarVistaListado')->name('guardar_vista_listado_empleado_sueldos');
Route::delete('sueldos/empleado/workbench/vista/{id}', 'Sueldos\Empleado_SueldosController@eliminarVistaListado')->name('eliminar_vista_listado_empleado_sueldos');
Route::post('sueldos/empleado/workbench/columnas', 'Sueldos\Empleado_SueldosController@guardarColumnasListado')->name('guardar_columnas_listado_empleado_sueldos');
Route::post('sueldos/empleado/workbench/etiquetas', 'Sueldos\Empleado_SueldosController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_empleado_sueldos');
Route::post('sueldos/empleado/workbench/preview', 'Sueldos\Empleado_SueldosController@previewWorkbench')->name('preview_workbench_empleado_sueldos');
Route::get('sueldos/empleado/recibos', 'Sueldos\ReciboEmpleado_SueldosController@index')->name('recibos_empleado_sueldos');
Route::get('sueldos/empleado/recibos/pdf', 'Sueldos\ReciboEmpleado_SueldosController@pdf')->name('pdf_recibos_empleado_sueldos');
Route::get('sueldos/empleado-consulta/buscar', 'Sueldos\EmpleadoConsulta_SueldosController@consultar')
    ->name('consulta_operativa_empleado_sueldos');
Route::get('sueldos/empleado-consulta/resolver', 'Sueldos\EmpleadoConsulta_SueldosController@resolver')
    ->name('resolver_operativo_empleado_sueldos');
Route::get('sueldos/listaempleado/{formato?}/{busqueda?}', 'Sueldos\Empleado_SueldosController@listar')->name('lista_empleado_sueldos');
Route::get('sueldos/empleado/crear', 'Sueldos\Empleado_SueldosController@crear')->name('crear_empleado_sueldos');
Route::post('sueldos/empleado/sincronizar-anita', 'Sueldos\Empleado_SueldosController@sincronizarAnita')->name('sincronizar_empleado_sueldos_anita');
Route::post('sueldos/empleado/vincular-domicilios', 'Sueldos\Empleado_SueldosController@vincularDomicilios')->name('vincular_empleado_sueldos_domicilios');
Route::post('sueldos/empleado', 'Sueldos\Empleado_SueldosController@guardar')->name('guardar_empleado_sueldos');
Route::get('sueldos/empleado/{id}/editar', 'Sueldos\Empleado_SueldosController@editar')->name('editar_empleado_sueldos');
Route::put('sueldos/empleado/{id}', 'Sueldos\Empleado_SueldosController@actualizar')->name('actualizar_empleado_sueldos');
Route::delete('sueldos/empleado/{id}', 'Sueldos\Empleado_SueldosController@eliminar')->name('eliminar_empleado_sueldos');
Route::post('sueldos/empleado/{id}/autorizar', 'Sueldos\Empleado_SueldosController@autorizar')->name('autorizar_empleado_sueldos');
Route::get('sueldos/empleado/{id}/autorizar-aviso', 'Sueldos\Empleado_SueldosController@autorizarDesdeAviso')->name('autorizar_empleado_sueldos_desde_aviso');
Route::post('sueldos/empleado/{id}/baja', 'Sueldos\Empleado_SueldosController@darBaja')->name('baja_empleado_sueldos');
Route::post('sueldos/empleado/{id}/baja-provisoria', 'Sueldos\Empleado_SueldosController@programarBaja')->name('baja_provisoria_empleado_sueldos');
Route::post('sueldos/empleado/{id}/baja-definitiva', 'Sueldos\Empleado_SueldosController@confirmarBajaDefinitiva')->name('baja_definitiva_empleado_sueldos');
Route::post('sueldos/empleado/{id}/modificar-baja-provisoria', 'Sueldos\Empleado_SueldosController@modificarBajaProvisoria')->name('modificar_baja_provisoria_empleado_sueldos');
Route::post('sueldos/empleado/{id}/anular-baja-provisoria', 'Sueldos\Empleado_SueldosController@anularBajaProvisoria')->name('anular_baja_provisoria_empleado_sueldos');
Route::delete('sueldos/empleado/{id}/historia/{ingresoId}', 'Sueldos\Empleado_SueldosController@eliminarHistoria')->name('eliminar_historia_empleado_sueldos')->whereNumber(['id', 'ingresoId']);
Route::post('sueldos/empleado/{id}/reincorporar', 'Sueldos\Empleado_SueldosController@reincorporar')->name('reincorporar_empleado_sueldos');
Route::post('sueldos/empleado/{id}/bases', 'Sueldos\Empleado_SueldosController@guardarBase')->name('guardar_base_empleado_sueldos');
Route::post('sueldos/empleado/{id}/bases/vigencias', 'Sueldos\Empleado_SueldosController@guardarVigenciasLote')->name('guardar_vigencias_empleado_sueldos');
Route::get('sueldos/empleado/{id}/bases', 'Sueldos\Empleado_SueldosController@bases')->name('bases_empleado_sueldos');
Route::get('sueldos/empleado/{id}/simular-liquidacion', 'Sueldos\Empleado_SueldosController@simularLiquidacion')->name('simular_liquidacion_empleado_sueldos');
Route::get('sueldos/empleado/{id}/depurar-formulas', 'Sueldos\Empleado_SueldosController@depurarFormulas')->name('depurar_formulas_empleado_sueldos');
Route::get('sueldos/empleado/{empleado}/set-conceptos', 'Sueldos\Empleado_GrupoConceptoController@panel')->name('set_conceptos_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/grupos-concepto', 'Sueldos\Empleado_GrupoConceptoController@agregarGrupo')->name('agregar_grupo_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/sin-grupo-modo', 'Sueldos\Empleado_GrupoConceptoController@guardarSinGrupoModo')->name('guardar_sin_grupo_modo_empleado_sueldos');
Route::delete('sueldos/empleado-grupo-concepto/{id}', 'Sueldos\Empleado_GrupoConceptoController@quitarGrupo')->name('quitar_grupo_empleado_sueldos');
Route::put('sueldos/empleado-grupo-concepto/{id}', 'Sueldos\Empleado_GrupoConceptoController@cambiarGrupo')->name('cambiar_grupo_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/concepto-explicito', 'Sueldos\Empleado_GrupoConceptoController@guardarExplicito')->name('guardar_explicito_empleado_sueldos');
Route::delete('sueldos/empleado-concepto/{id}', 'Sueldos\Empleado_GrupoConceptoController@eliminarExplicito')->name('eliminar_explicito_empleado_sueldos');
Route::get('sueldos/concepto/{concepto}/elegibilidad', 'Sueldos\Concepto_Elegibilidad_SueldosController@panel')->name('elegibilidad_concepto_sueldos');
Route::post('sueldos/concepto/{concepto}/elegibilidad', 'Sueldos\Concepto_Elegibilidad_SueldosController@guardar')->name('guardar_elegibilidad_concepto_sueldos');
Route::delete('sueldos/concepto-elegibilidad/{id}', 'Sueldos\Concepto_Elegibilidad_SueldosController@eliminar')->name('eliminar_elegibilidad_concepto_sueldos');
Route::get('sueldos/empleado/{id}/bases/historial', 'Sueldos\Empleado_SueldosController@historialBases')->name('historial_bases_empleado_sueldos');
Route::put('sueldos/empleado/{id}/bases/{baseId}', 'Sueldos\Empleado_SueldosController@actualizarVigencia')->name('actualizar_vigencia_empleado_sueldos');
Route::delete('sueldos/empleado/{id}/bases/{baseId}', 'Sueldos\Empleado_SueldosController@eliminarBase')->name('eliminar_base_empleado_sueldos');
Route::delete('sueldos/empleado/{id}/bases-completa/{nombrebaseId}', 'Sueldos\Empleado_SueldosController@eliminarBaseCompleta')->name('eliminar_base_completa_empleado_sueldos');

/*
 * Vacaciones / licencias / ausencias del empleado (ledger profesional).
 * Devengamiento automático por antigüedad (LCT) + eventos reales (reemplaza vacempl/vacreal/vacliq).
 */
Route::get('sueldos/empleado/{empleado}/ausencias', 'Sueldos\Empleado_AusenciaSueldosController@panel')->name('ausencias_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/ausencias', 'Sueldos\Empleado_AusenciaSueldosController@guardar')->name('guardar_ausencia_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/ausencias/devengar', 'Sueldos\Empleado_AusenciaSueldosController@devengar')->name('devengar_ausencia_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/ausencias/modalidad', 'Sueldos\Empleado_AusenciaSueldosController@modalidad')->name('modalidad_ausencia_empleado_sueldos');
Route::put('sueldos/ausencia/{id}', 'Sueldos\Empleado_AusenciaSueldosController@actualizar')->name('actualizar_ausencia_empleado_sueldos');
Route::delete('sueldos/ausencia/{id}', 'Sueldos\Empleado_AusenciaSueldosController@eliminar')->name('eliminar_ausencia_empleado_sueldos');

Route::get('sueldos/vacaciones-reales/importar', 'Sueldos\VacacionRealExcelImportController@index')->name('importar_vacaciones_reales_sueldos');
Route::post('sueldos/vacaciones-reales/previsualizar', 'Sueldos\VacacionRealExcelImportController@previsualizar')->name('previsualizar_vacaciones_reales_sueldos');
Route::post('sueldos/vacaciones-reales/confirmar', 'Sueldos\VacacionRealExcelImportController@confirmar')->name('confirmar_vacaciones_reales_sueldos');

/*
 * Expediente disciplinario del empleado (solapa AJAX + carta PDF).
 */
Route::get('sueldos/empleado/{empleado}/sanciones', 'Sueldos\Empleado_SancionSueldosController@panel')->name('sanciones_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/sanciones', 'Sueldos\Empleado_SancionSueldosController@guardar')->name('guardar_sancion_empleado_sueldos');
Route::put('sueldos/sancion/{id}', 'Sueldos\Empleado_SancionSueldosController@actualizar')->name('actualizar_sancion_empleado_sueldos');
Route::post('sueldos/sancion/{id}/transicion', 'Sueldos\Empleado_SancionSueldosController@transicion')->name('transicion_sancion_empleado_sueldos');
Route::delete('sueldos/sancion/{id}', 'Sueldos\Empleado_SancionSueldosController@eliminar')->name('eliminar_sancion_empleado_sueldos');
Route::get('sueldos/sancion/{id}/notificacion', 'Sueldos\Empleado_SancionSueldosController@notificacion')->name('notificacion_sancion_sueldos');
Route::get('sueldos/sancion-archivo/{id}/descargar', 'Sueldos\Empleado_SancionSueldosController@descargarArchivo')->name('descargar_archivo_sancion_sueldos');
Route::delete('sueldos/sancion-archivo/{id}', 'Sueldos\Empleado_SancionSueldosController@quitarArchivo')->name('quitar_archivo_sancion_sueldos');

/*
 * Familiares a cargo (cantidades Ganancias: CONYUGE / HIJOS / HIJOS_50 / HIJO_INCAP).
 * Solapa AJAX en el edit del empleado; independiente de SiRADIG F572.
 */
Route::get('sueldos/empleado/{empleado}/familiares', 'Sueldos\Empleado_FamiliarSueldosController@panel')->name('familiares_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/familiares', 'Sueldos\Empleado_FamiliarSueldosController@guardar')->name('guardar_familiar_empleado_sueldos');
Route::put('sueldos/familiar/{id}', 'Sueldos\Empleado_FamiliarSueldosController@actualizar')->name('actualizar_familiar_empleado_sueldos');
Route::delete('sueldos/familiar/{id}', 'Sueldos\Empleado_FamiliarSueldosController@eliminar')->name('eliminar_familiar_empleado_sueldos');

/*
 * Contratos del legajo (Anita empcontrato) + emisión Word (l-empcontr / certificados).
 */
Route::get('sueldos/empleado/{empleado}/contratos', 'Sueldos\Empleado_ContratoSueldosController@panel')->name('contratos_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/contratos', 'Sueldos\Empleado_ContratoSueldosController@guardar')->name('guardar_contrato_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/contratos/preview', 'Sueldos\Empleado_ContratoSueldosController@previsualizar')->name('preview_contrato_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/contratos/emitir', 'Sueldos\Empleado_ContratoSueldosController@emitir')->name('emitir_contrato_empleado_sueldos');
Route::put('sueldos/contrato-empleado/{id}', 'Sueldos\Empleado_ContratoSueldosController@actualizar')->name('actualizar_contrato_empleado_sueldos');
Route::delete('sueldos/contrato-empleado/{id}', 'Sueldos\Empleado_ContratoSueldosController@eliminar')->name('eliminar_contrato_empleado_sueldos');
Route::get('sueldos/contrato-emision/{id}/descargar', 'Sueldos\Empleado_ContratoSueldosController@descargarEmision')->name('descargar_emision_contrato_empleado_sueldos');

/*
 * Préstamos / planes de cuotas del empleado (solapa): un concepto que se liquida
 * N veces y cae solo al completarse. El contador avanza al cerrar la corrida.
 */
Route::get('sueldos/empleado/{empleado}/planes-cuota', 'Sueldos\Empleado_PlanCuotaSueldosController@panel')->name('planes_cuota_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/planes-cuota', 'Sueldos\Empleado_PlanCuotaSueldosController@guardar')->name('guardar_plan_cuota_empleado_sueldos');
Route::put('sueldos/plan-cuota/{id}', 'Sueldos\Empleado_PlanCuotaSueldosController@actualizar')->name('actualizar_plan_cuota_empleado_sueldos');
Route::delete('sueldos/plan-cuota/{id}', 'Sueldos\Empleado_PlanCuotaSueldosController@eliminar')->name('eliminar_plan_cuota_empleado_sueldos');

Route::get('sueldos/empleado/{empleado}/novedades', 'Sueldos\Empleado_NovedadSueldosController@panel')->name('novedades_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/novedades', 'Sueldos\Empleado_NovedadSueldosController@guardar')->name('guardar_novedad_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/novedades/replicar', 'Sueldos\Empleado_NovedadSueldosController@replicar')->name('replicar_novedades_empleado_sueldos');
Route::put('sueldos/novedad-empleado/{id}', 'Sueldos\Empleado_NovedadSueldosController@actualizar')->name('actualizar_novedad_empleado_sueldos');
Route::delete('sueldos/novedad-empleado/{id}', 'Sueldos\Empleado_NovedadSueldosController@eliminar')->name('eliminar_novedad_empleado_sueldos');

Route::get('sueldos/empleado/{empleado}/fallos', 'Sueldos\Empleado_FalloSueldosController@panel')->name('fallos_empleado_sueldos');

/*
 * Indumentaria del empleado (solapa): dotación/saldos, entrega con descuento de stock + asiento,
 * perfil de talles e historial.
 */
Route::get('sueldos/empleado/{empleado}/indumentaria', 'Sueldos\Empleado_IndumentariaSueldosController@panel')->name('indumentaria_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/indumentaria/entregar', 'Sueldos\Empleado_IndumentariaSueldosController@entregar')->name('entregar_prenda_sueldos');
Route::post('sueldos/empleado/{empleado}/indumentaria/talles', 'Sueldos\Empleado_IndumentariaSueldosController@guardarTalles')->name('talles_empleado_sueldos');
Route::post('sueldos/empleado/{empleado}/indumentaria/solicitud', 'Sueldos\Empleado_IndumentariaSueldosController@crearSolicitud')->name('crear_solicitud_prenda_sueldos');
Route::post('sueldos/indumentaria/solicitud/{solicitud}/aprobar', 'Sueldos\Empleado_IndumentariaSueldosController@aprobarSolicitud')->name('aprobar_solicitud_prenda_sueldos');
Route::post('sueldos/indumentaria/solicitud/{solicitud}/rechazar', 'Sueldos\Empleado_IndumentariaSueldosController@rechazarSolicitud')->name('rechazar_solicitud_prenda_sueldos');
Route::post('sueldos/indumentaria/solicitud/{solicitud}/entregar', 'Sueldos\Empleado_IndumentariaSueldosController@entregarSolicitud')->name('entregar_solicitud_prenda_sueldos');
Route::post('sueldos/indumentaria/solicitud/{solicitud}/anular', 'Sueldos\Empleado_IndumentariaSueldosController@anularSolicitud')->name('anular_solicitud_prenda_sueldos');

/*
 * SiRADIG (F572 Web - ARCA): importación de XML/ZIP de deducciones de Ganancias y consulta.
 * Vinculación por CUIL con el legajo; la última presentación queda vigente por año fiscal.
 */
Route::get('sueldos/siradig', 'Sueldos\SiradigController@index')->name('consultar_siradig_sueldos');
Route::get('sueldos/listasiradig/{formato?}/{busqueda?}', 'Sueldos\SiradigController@listar')->name('lista_siradig_sueldos');
Route::post('sueldos/siradig/importar', 'Sueldos\SiradigController@importar')->name('importar_siradig_sueldos');
Route::get('sueldos/empleado/{empleado}/siradig', 'Sueldos\SiradigController@panelEmpleado')->name('siradig_empleado_sueldos');
Route::get('sueldos/siradig/{id}', 'Sueldos\SiradigController@ver')->name('ver_siradig_sueldos')->whereNumber('id');
Route::delete('sueldos/siradig/{id}', 'Sueldos\SiradigController@eliminar')->name('eliminar_siradig_sueldos')->whereNumber('id');

/*
 * Libro de Sueldos Digital (ARCA): parametrización de conceptos + TXT liquidaciones 01–06.
 * El PDF del libro y el F.931 los emite el organismo; el ERP genera la interfaz.
 */
Route::get('sueldos/libro-sueldos-digital', 'Sueldos\Lsd_SueldosController@index')->name('consultar_lsd_sueldos');
Route::get('sueldos/lista-libro-sueldos-digital/{formato?}/{busqueda?}', 'Sueldos\Lsd_SueldosController@listar')->name('lista_lsd_sueldos');
Route::get('sueldos/libro-sueldos-digital/cobertura', 'Sueldos\Lsd_SueldosController@cobertura')->name('cobertura_lsd_sueldos');
Route::get('sueldos/libro-sueldos-digital/exportar-conceptos', 'Sueldos\Lsd_SueldosController@exportarConceptos')->name('exportar_conceptos_lsd_sueldos');
Route::get('sueldos/libro-sueldos-digital/catalogo', 'Sueldos\Lsd_SueldosController@catalogoJson')->name('catalogo_lsd_sueldos');
Route::get('sueldos/libro-sueldos-digital/liquidaciones', 'Sueldos\Lsd_SueldosController@liquidacionesPeriodo')->name('liquidaciones_periodo_lsd_sueldos');
Route::post('sueldos/libro-sueldos-digital/generar', 'Sueldos\Lsd_SueldosController@generar')->name('generar_lsd_sueldos');
Route::get('sueldos/libro-sueldos-digital/{id}', 'Sueldos\Lsd_SueldosController@ver')->name('ver_lsd_sueldos')->whereNumber('id');
Route::get('sueldos/libro-sueldos-digital/{id}/txt', 'Sueldos\Lsd_SueldosController@descargar')->name('descargar_lsd_sueldos')->whereNumber('id');
Route::post('sueldos/libro-sueldos-digital/{id}/presentar', 'Sueldos\Lsd_SueldosController@marcarPresentada')->name('presentar_lsd_sueldos')->whereNumber('id');
Route::post('sueldos/libro-sueldos-digital/{id}/rechazar', 'Sueldos\Lsd_SueldosController@marcarRechazada')->name('rechazar_lsd_sueldos')->whereNumber('id');
Route::post('sueldos/libro-sueldos-digital/{id}/rectificar', 'Sueldos\Lsd_SueldosController@rectificar')->name('rectificar_lsd_sueldos')->whereNumber('id');
Route::post('sueldos/libro-sueldos-digital/{id}/registro/{registroId}', 'Sueldos\Lsd_SueldosController@guardarOverride')->name('override_lsd_sueldos')->whereNumber('id')->whereNumber('registroId');
Route::delete('sueldos/libro-sueldos-digital/{id}', 'Sueldos\Lsd_SueldosController@eliminar')->name('eliminar_lsd_sueldos')->whereNumber('id');

/*
 * Motivos de egreso de sueldos (Anita sueldos / motivoegr). CRUD liviano (DataTables).
 * Sync solo llenado inicial; CRUD vive en el ERP.
 */
Route::get('sueldos/motivoegreso', 'Sueldos\Motivoegreso_SueldosController@index')->name('consultar_motivoegreso_sueldos');
Route::get('sueldos/listamotivoegreso/{formato?}/{busqueda?}', 'Sueldos\Motivoegreso_SueldosController@listar')->name('lista_motivoegreso_sueldos');
Route::post('sueldos/motivoegreso/sincronizar-anita', 'Sueldos\Motivoegreso_SueldosController@sincronizarAnita')->name('sincronizar_motivoegreso_sueldos');
Route::get('sueldos/motivoegreso/crear', 'Sueldos\Motivoegreso_SueldosController@crear')->name('crear_motivoegreso_sueldos');
Route::post('sueldos/motivoegreso', 'Sueldos\Motivoegreso_SueldosController@guardar')->name('guardar_motivoegreso_sueldos');
Route::get('sueldos/motivoegreso/{id}/editar', 'Sueldos\Motivoegreso_SueldosController@editar')->name('editar_motivoegreso_sueldos');
Route::put('sueldos/motivoegreso/{id}', 'Sueldos\Motivoegreso_SueldosController@actualizar')->name('actualizar_motivoegreso_sueldos');
Route::delete('sueldos/motivoegreso/{id}', 'Sueldos\Motivoegreso_SueldosController@eliminar')->name('eliminar_motivoegreso_sueldos');

/*
 * ART de sueldos (Anita sueldos / artmae). CRUD liviano (DataTables). Código alfanumérico.
 * Sync solo llenado inicial; CRUD vive en el ERP.
 */
Route::get('sueldos/art', 'Sueldos\Art_SueldosController@index')->name('consultar_art_sueldos');
Route::get('sueldos/listaart/{formato?}/{busqueda?}', 'Sueldos\Art_SueldosController@listar')->name('lista_art_sueldos');
Route::post('sueldos/art/sincronizar-anita', 'Sueldos\Art_SueldosController@sincronizarAnita')->name('sincronizar_art_sueldos');
Route::get('sueldos/art/crear', 'Sueldos\Art_SueldosController@crear')->name('crear_art_sueldos');
Route::post('sueldos/art', 'Sueldos\Art_SueldosController@guardar')->name('guardar_art_sueldos');
Route::get('sueldos/art/{id}/editar', 'Sueldos\Art_SueldosController@editar')->name('editar_art_sueldos');
Route::put('sueldos/art/{id}', 'Sueldos\Art_SueldosController@actualizar')->name('actualizar_art_sueldos');
Route::delete('sueldos/art/{id}', 'Sueldos\Art_SueldosController@eliminar')->name('eliminar_art_sueldos');

// Bierzo

/*
 * Importar pedidos Anita (pendmae/pendmov) por fecha entrega y reparto
 */
Route::get('ventas/importar-pedido-anita', 'Ventas\PedidoImportarAnitaController@index')->name('importar_pedido_anita');
Route::post('ventas/importar-pedido-anita', 'Ventas\PedidoImportarAnitaController@importar')->name('ejecutar_importar_pedido_anita');
Route::post('ventas/pedido/importar-anita', 'Ventas\PedidoImportarAnitaController@importarDesdeIndex')->name('pedido_importar_anita_index');

/*
 * Importar remitos Anita REM R 1 (pendmae/pendmov) por fecha y reparto
 */
Route::get('ventas/importar-remito-anita', 'Ventas\RemitoImportarAnitaController@index')->name('importar_remito_anita');
Route::post('ventas/importar-remito-anita', 'Ventas\RemitoImportarAnitaController@importar')->name('ejecutar_importar_remito_anita');
Route::post('ventas/remito/importar-anita', 'Ventas\RemitoImportarAnitaController@importarDesdeIndex')->name('remito_importar_anita_index');

/*
 * Abasto
 */

Route::get('ventas/abasto', 'Ventas\AbastoController@index')->name('consultar_abasto');
Route::get('ventas/abasto/crear', 'Ventas\AbastoController@crear')->name('crear_abasto');
Route::post('ventas/abasto', 'Ventas\AbastoController@guardar')->name('guardar_abasto');
Route::get('ventas/abasto/{id}/editar', 'Ventas\AbastoController@editar')->name('editar_abasto');
Route::put('ventas/abasto/{id}', 'Ventas\AbastoController@actualizar')->name('actualizar_abasto');
Route::delete('ventas/abasto/{id}', 'Ventas\AbastoController@eliminar')->name('eliminar_abasto');

/*
 * Modelos de etiquetas
 */

Route::get('configuracion/modeloetiqueta', 'Configuracion\ModeloetiquetaController@index')->name('consultar_modeloetiqueta');
Route::get('configuracion/modeloetiqueta/crear', 'Configuracion\ModeloetiquetaController@crear')->name('crear_modeloetiqueta');
Route::post('configuracion/modeloetiqueta', 'Configuracion\ModeloetiquetaController@guardar')->name('guardar_modeloetiqueta');
Route::get('configuracion/modeloetiqueta/{id}/editar', 'Configuracion\ModeloetiquetaController@editar')->name('editar_modeloetiqueta');
Route::put('configuracion/modeloetiqueta/{id}', 'Configuracion\ModeloetiquetaController@actualizar')->name('actualizar_modeloetiqueta');
Route::delete('configuracion/modeloetiqueta/{id}', 'Configuracion\ModeloetiquetaController@eliminar')->name('eliminar_modeloetiqueta');

Route::get('configuracion/actualizarestadomodeloetiqueta/{estadomodeloetiqueta}/{modeloetiqueta_id}', 'Configuracion\ModeloetiquetaController@actualizaEstado')->name('actualizar_estado_modeloetiqueta');
Route::get('configuracion/configurarmodeloetiqueta/{programa?}', 'Configuracion\ModeloetiquetaController@configurarModeloetiqueta')->name('configurar_modeloetiqueta');
Route::get('configuracion/setearmodeloetiqueta/{programa}/{modeloetiqueta}', 'Configuracion\ModeloetiquetaController@setearModeloetiqueta')->name('setear_modeloetiqueta');
Route::get('configuracion/buscarmodeloetiqueta/{programa?}', 'Configuracion\ModeloetiquetaController@buscarModeloetiqueta')->name('buscar_modeloetiqueta');

/*
 * Oficina de compras
 */

Route::get('configuracion/oficinacompra', 'Configuracion\OficinacompraController@index')->name('consultar_oficinacompra');
Route::get('configuracion/oficinacompra/crear', 'Configuracion\OficinacompraController@crear')->name('crear_oficinacompra');
Route::post('configuracion/oficinacompra', 'Configuracion\OficinacompraController@guardar')->name('guardar_oficinacompra');
Route::get('configuracion/oficinacompra/{id}/editar', 'Configuracion\OficinacompraController@editar')->name('editar_oficinacompra');
Route::put('configuracion/oficinacompra/{id}', 'Configuracion\OficinacompraController@actualizar')->name('actualizar_oficinacompra');
Route::delete('configuracion/oficinacompra/{id}', 'Configuracion\OficinacompraController@eliminar')->name('eliminar_oficinacompra');

/*
 * Periodicidad de compras
 */

Route::get('configuracion/periodicidadcompra', 'Configuracion\PeriodicidadcompraController@index')->name('consultar_periodicidadcompra');
Route::get('configuracion/periodicidadcompra/crear', 'Configuracion\PeriodicidadcompraController@crear')->name('crear_periodicidadcompra');
Route::post('configuracion/periodicidadcompra', 'Configuracion\PeriodicidadcompraController@guardar')->name('guardar_periodicidadcompra');
Route::get('configuracion/periodicidadcompra/{id}/editar', 'Configuracion\PeriodicidadcompraController@editar')->name('editar_periodicidadcompra');
Route::put('configuracion/periodicidadcompra/{id}', 'Configuracion\PeriodicidadcompraController@actualizar')->name('actualizar_periodicidadcompra');
Route::delete('configuracion/periodicidadcompra/{id}', 'Configuracion\PeriodicidadcompraController@eliminar')->name('eliminar_periodicidadcompra');

/*
 * Coeficiente
 */

Route::get('ventas/coeficiente', 'Ventas\CoeficienteController@index')->name('consultar_coeficiente');
Route::get('ventas/coeficiente/crear', 'Ventas\CoeficienteController@crear')->name('crear_coeficiente');
Route::post('ventas/coeficiente', 'Ventas\CoeficienteController@guardar')->name('guardar_coeficiente');
Route::get('ventas/coeficiente/{id}/editar', 'Ventas\CoeficienteController@editar')->name('editar_coeficiente');
Route::put('ventas/coeficiente/{id}', 'Ventas\CoeficienteController@actualizar')->name('actualizar_coeficiente');
Route::delete('ventas/coeficiente/{id}', 'Ventas\CoeficienteController@eliminar')->name('eliminar_coeficiente');

/*
 * Distribuidor
 */

Route::get('ventas/distribuidor', 'Ventas\DistribuidorController@index')->name('consultar_distribuidor');
Route::get('ventas/distribuidor/crear', 'Ventas\DistribuidorController@crear')->name('crear_distribuidor');
Route::post('ventas/distribuidor', 'Ventas\DistribuidorController@guardar')->name('guardar_distribuidor');
Route::get('ventas/distribuidor/{id}/editar', 'Ventas\DistribuidorController@editar')->name('editar_distribuidor');
Route::put('ventas/distribuidor/{id}', 'Ventas\DistribuidorController@actualizar')->name('actualizar_distribuidor');
Route::delete('ventas/distribuidor/{id}', 'Ventas\DistribuidorController@eliminar')->name('eliminar_distribuidor');
Route::post('ventas/distribuidor/consultadistribuidor', 'Ventas\DistribuidorController@consultaDistribuidor')->name('consulta_distribuidor');
Route::get('ventas/leerdistribuidor/{codigo}', 'Ventas\DistribuidorController@leeUnDistribuidor')->name('leer_distribuidor');

/*
 * Cobrador
 */
Route::get('ventas/cobrador', 'Ventas\CobradorController@index')->name('consultar_cobrador');
Route::get('ventas/cobrador/crear', 'Ventas\CobradorController@crear')->name('crear_cobrador');
Route::post('ventas/cobrador', 'Ventas\CobradorController@guardar')->name('guardar_cobrador');
Route::get('ventas/cobrador/{id}/editar', 'Ventas\CobradorController@editar')->name('editar_cobrador')->middleware('modo.consulta');
Route::put('ventas/cobrador/{id}', 'Ventas\CobradorController@actualizar')->name('actualizar_cobrador')->middleware('modo.consulta');
Route::delete('ventas/cobrador/{id}', 'Ventas\CobradorController@eliminar')->name('eliminar_cobrador');
Route::post('ventas/cobrador/consultacobrador', 'Ventas\CobradorController@consultaCobrador')->name('consulta_cobrador');
Route::get('ventas/leercobrador/{codigo}', 'Ventas\CobradorController@leeUnCobrador')->name('leer_cobrador');

Route::get('ventas/camion', 'Ventas\CamionController@index')->name('consultar_camion');
Route::get('ventas/camion/crear', 'Ventas\CamionController@crear')->name('crear_camion');
Route::post('ventas/camion', 'Ventas\CamionController@guardar')->name('guardar_camion');
Route::get('ventas/camion/{id}/editar', 'Ventas\CamionController@editar')->name('editar_camion')->middleware('modo.consulta');
Route::put('ventas/camion/{id}', 'Ventas\CamionController@actualizar')->name('actualizar_camion')->middleware('modo.consulta');
Route::delete('ventas/camion/{id}', 'Ventas\CamionController@eliminar')->name('eliminar_camion');
Route::post('ventas/camion/consultacamion', 'Ventas\CamionController@consultaCamion')->name('consulta_camion');
Route::get('ventas/leercamion/{codigo}', 'Ventas\CamionController@leeUnCamion')->name('leer_camion');

Route::get('ventas/programa-impresion', 'Ventas\ProgramaImpresionController@index')->name('consultar_programa_impresion');
Route::get('ventas/lista-programa-impresion/{formato?}/{busqueda?}', 'Ventas\ProgramaImpresionController@listar')->name('lista_programa_impresion');
Route::get('ventas/programa-impresion/crear', 'Ventas\ProgramaImpresionController@crear')->name('crear_programa_impresion');
Route::post('ventas/programa-impresion', 'Ventas\ProgramaImpresionController@guardar')->name('guardar_programa_impresion');
Route::get('ventas/programa-impresion/{id}/editar', 'Ventas\ProgramaImpresionController@editar')->name('editar_programa_impresion')->middleware('modo.consulta');
Route::put('ventas/programa-impresion/{id}', 'Ventas\ProgramaImpresionController@actualizar')->name('actualizar_programa_impresion')->middleware('modo.consulta');
Route::delete('ventas/programa-impresion/{id}', 'Ventas\ProgramaImpresionController@eliminar')->name('eliminar_programa_impresion');

Route::get('ventas/certificado-sanitario', 'Ventas\CertificadoSanitarioController@index')->name('consultar_certificado_sanitario');
Route::get('ventas/lista-certificado-sanitario/{formato?}/{busqueda?}', 'Ventas\CertificadoSanitarioController@listar')->name('lista_certificado_sanitario');
Route::get('ventas/certificado-sanitario/crear', 'Ventas\CertificadoSanitarioController@crear')->name('crear_certificado_sanitario');
Route::post('ventas/certificado-sanitario', 'Ventas\CertificadoSanitarioController@guardar')->name('guardar_certificado_sanitario');
Route::get('ventas/certificado-sanitario/borrar-historial', 'Ventas\CertificadoSanitarioController@previewBorrarHistorial')
    ->name('preview_borrar_historial_certificado_sanitario');
Route::post('ventas/certificado-sanitario/borrar-historial', 'Ventas\CertificadoSanitarioController@borrarHistorial')
    ->name('borrar_historial_certificado_sanitario');
Route::get('ventas/certificado-sanitario/{id}/xml/{tipo}', 'Ventas\CertificadoSanitarioController@descargarXml')
    ->whereNumber('id')
    ->where('tipo', '[SsNn]')
    ->name('descargar_certificado_sanitario_xml');
Route::get('ventas/certificado-sanitario/{id}/pdf', 'Ventas\CertificadoSanitarioController@pdfSolicitud')
    ->whereNumber('id')
    ->name('pdf_certificado_sanitario');
Route::get('ventas/certificado-sanitario/{id}', 'Ventas\CertificadoSanitarioController@ver')
    ->whereNumber('id')
    ->name('ver_certificado_sanitario');
Route::delete('ventas/certificado-sanitario/{id}', 'Ventas\CertificadoSanitarioController@eliminar')
    ->whereNumber('id')
    ->name('eliminar_certificado_sanitario');

Route::get('ventas/destino', 'Ventas\DestinoController@index')->name('destino');
Route::get('ventas/lista-destino/{formato?}/{busqueda?}', 'Ventas\DestinoController@listar')->name('lista_destino');
Route::get('ventas/destino/crear', 'Ventas\DestinoController@crear')->name('crear_destino');
Route::post('ventas/destino', 'Ventas\DestinoController@guardar')->name('guardar_destino');
Route::get('ventas/destino/{id}/editar', 'Ventas\DestinoController@editar')->name('editar_destino')->middleware('modo.consulta');
Route::put('ventas/destino/{id}', 'Ventas\DestinoController@actualizar')->name('actualizar_destino')->middleware('modo.consulta');
Route::delete('ventas/destino/{id}', 'Ventas\DestinoController@eliminar')->name('eliminar_destino');

/*
 * CAI remitos ARCA (letra R)
 */
Route::get('ventas/cai', 'Ventas\CaiController@index')->name('consultar_cai');
Route::get('ventas/cai/crear', 'Ventas\CaiController@crear')->name('crear_cai');
Route::post('ventas/cai', 'Ventas\CaiController@guardar')->name('guardar_cai');
Route::get('ventas/cai/{id}/editar', 'Ventas\CaiController@editar')->name('editar_cai');
Route::put('ventas/cai/{id}', 'Ventas\CaiController@actualizar')->name('actualizar_cai');
Route::delete('ventas/cai/{id}', 'Ventas\CaiController@eliminar')->name('eliminar_cai');

/*
 * Descuento venta
 */

Route::get('ventas/descuentoventa', 'Ventas\DescuentoventaController@index')->name('consultar_descuentoventa');
Route::get('ventas/descuentoventa/crear', 'Ventas\DescuentoventaController@crear')->name('crear_descuentoventa');
Route::post('ventas/descuentoventa', 'Ventas\DescuentoventaController@guardar')->name('guardar_descuentoventa');
Route::get('ventas/descuentoventa/{id}/editar', 'Ventas\DescuentoventaController@editar')->name('editar_descuentoventa');
Route::put('ventas/descuentoventa/{id}', 'Ventas\DescuentoventaController@actualizar')->name('actualizar_descuentoventa');
Route::delete('ventas/descuentoventa/{id}', 'Ventas\DescuentoventaController@eliminar')->name('eliminar_descuentoventa');

Route::get('ventas/leeundescuentoventa/{descuentoventa_id}', 'Ventas\DescuentoventaController@leeUnDescuento')->name('lee_un_descuentoventa');

/*
 * Envase senasa
 */

Route::get('stock/envasesenasa', 'Stock\EnvasesenasaController@index')->name('consultar_envasesenasa');
Route::get('stock/envasesenasa/crear', 'Stock\EnvasesenasaController@crear')->name('crear_envasesenasa');
Route::post('stock/envasesenasa', 'Stock\EnvasesenasaController@guardar')->name('guardar_envasesenasa');
Route::get('stock/envasesenasa/{id}/editar', 'Stock\EnvasesenasaController@editar')->name('editar_envasesenasa');
Route::put('stock/envasesenasa/{id}', 'Stock\EnvasesenasaController@actualizar')->name('actualizar_envasesenasa');
Route::delete('stock/envasesenasa/{id}', 'Stock\EnvasesenasaController@eliminar')->name('eliminar_envasesenasa');

/*
 * Codigos senasa
 */

Route::get('stock/codigosenasa', 'Stock\CodigosenasaController@index')->name('consultar_codigosenasa');
Route::get('stock/codigosenasa/crear', 'Stock\CodigosenasaController@crear')->name('crear_codigosenasa');
Route::post('stock/codigosenasa', 'Stock\CodigosenasaController@guardar')->name('guardar_codigosenasa');
Route::get('stock/codigosenasa/{id}/editar', 'Stock\CodigosenasaController@editar')->name('editar_codigosenasa')->middleware('modo.consulta');
Route::put('stock/codigosenasa/{id}', 'Stock\CodigosenasaController@actualizar')->name('actualizar_codigosenasa')->middleware('modo.consulta');
Route::delete('stock/codigosenasa/{id}', 'Stock\CodigosenasaController@eliminar')->name('eliminar_codigosenasa');
Route::post('stock/codigosenasa/consultacodigosenasa', 'Stock\CodigosenasaController@consultaCodigosenasa')->name('consulta_codigosenasa');
Route::get('stock/leercodigosenasa/{codigo}', 'Stock\CodigosenasaController@leeUnCodigosenasa')->name('leer_codigosenasa');

/* Produccion
 * Tipo de produccion
 */

Route::get('produccion/tipoproduccion', 'Produccion\TipoproduccionController@index')->name('consultar_tipoproduccion');
Route::get('produccion/tipoproduccion/crear', 'Produccion\TipoproduccionController@crear')->name('crear_tipoproduccion');
Route::post('produccion/tipoproduccion', 'Produccion\TipoproduccionController@guardar')->name('guardar_tipoproduccion');
Route::get('produccion/tipoproduccion/{id}/editar', 'Produccion\TipoproduccionController@editar')->name('editar_tipoproduccion');
Route::put('produccion/tipoproduccion/{id}', 'Produccion\TipoproduccionController@actualizar')->name('actualizar_tipoproduccion');
Route::delete('produccion/tipoproduccion/{id}', 'Produccion\TipoproduccionController@eliminar')->name('eliminar_tipoproduccion');

/*
 * Sector de sellado
 */

Route::get('produccion/sectorsellado', 'Produccion\SectorselladoController@index')->name('consultar_sectorsellado');
Route::get('produccion/sectorsellado/crear', 'Produccion\SectorselladoController@crear')->name('crear_sectorsellado');
Route::post('produccion/sectorsellado', 'Produccion\SectorselladoController@guardar')->name('guardar_sectorsellado');
Route::get('produccion/sectorsellado/{id}/editar', 'Produccion\SectorselladoController@editar')->name('editar_sectorsellado');
Route::put('produccion/sectorsellado/{id}', 'Produccion\SectorselladoController@actualizar')->name('actualizar_sectorsellado');
Route::delete('produccion/sectorsellado/{id}', 'Produccion\SectorselladoController@eliminar')->name('eliminar_sectorsellado');

/*
 * Sala de produccion
 */

Route::get('produccion/salaproduccion', 'Produccion\SalaproduccionController@index')->name('consultar_salaproduccion');
Route::get('produccion/salaproduccion/crear', 'Produccion\SalaproduccionController@crear')->name('crear_salaproduccion');
Route::post('produccion/salaproduccion', 'Produccion\SalaproduccionController@guardar')->name('guardar_salaproduccion');
Route::get('produccion/salaproduccion/{id}/editar', 'Produccion\SalaproduccionController@editar')->name('editar_salaproduccion');
Route::put('produccion/salaproduccion/{id}', 'Produccion\SalaproduccionController@actualizar')->name('actualizar_salaproduccion');
Route::delete('produccion/salaproduccion/{id}', 'Produccion\SalaproduccionController@eliminar')->name('eliminar_salaproduccion');

// Redodea cajas
Route::get('stock/redondeacaja/{articulo_id}/{unidadmedida}/{caja}/{pieza}/{kilo}/{descuento_id}/{opcion}', 'Stock\ArticuloController@redondeaCaja')->name('redondea_caja');

// --------------------------------------------------
// Modulo de presupuesto

/*
 * Presupuestos
 */

Route::get('presupuesto/presupuesto', 'Presupuesto\PresupuestoController@index')->name('consultar_presupuesto');
Route::get('presupuesto/presupuesto/crear', 'Presupuesto\PresupuestoController@crear')->name('crear_presupuesto');
Route::post('presupuesto/presupuesto', 'Presupuesto\PresupuestoController@guardar')->name('guardar_presupuesto');
Route::get('presupuesto/presupuesto/{id}/editar', 'Presupuesto\PresupuestoController@editar')->name('editar_presupuesto');
Route::put('presupuesto/presupuesto/{id}', 'Presupuesto\PresupuestoController@actualizar')->name('actualizar_presupuesto');
Route::delete('presupuesto/presupuesto/{id}', 'Presupuesto\PresupuestoController@eliminar')->name('eliminar_presupuesto');

Route::get('presupuesto/leerescenario/{escenario_id}', 'Presupuesto\PresupuestoController@leerEscenario')->name('lee_presupuesto_escenario');
/*
 * Capex
 */

Route::get('presupuesto/capex', 'Presupuesto\CapexController@index')->name('consultar_capex');
Route::get('presupuesto/capex/crear', 'Presupuesto\CapexController@crear')->name('crear_capex');
Route::post('presupuesto/capex', 'Presupuesto\CapexController@guardar')->name('guardar_capex');
Route::get('presupuesto/capex/{id}/editar', 'Presupuesto\CapexController@editar')->name('editar_capex')->middleware('modo.consulta');
Route::put('presupuesto/capex/{id}', 'Presupuesto\CapexController@actualizar')->name('actualizar_capex')->middleware('modo.consulta');
Route::delete('presupuesto/capex/{id}', 'Presupuesto\CapexController@eliminar')->name('eliminar_capex');

Route::get('presupuesto/actualizaestadocapex/{estadocapex}/{capex_id}', 'Presupuesto\CapexController@actualizaEstadoCapex')->name('actualiza_solo_capex');
Route::get('presupuesto/leerhistoriacapex/{capex_id}', 'Presupuesto\CapexController@leerHistoriaCapex')->name('lee_historia_capex');
Route::get('presupuesto/leerordencompra/{capex_id}', 'Presupuesto\CapexController@leerOrdenCompra')->name('lee_ordencompra_capex');
Route::get('presupuesto/listarordencompra/{formato}/{capex_id}', 'Presupuesto\CapexController@listarOrdenCompra')->name('lista_ordencompra_capex');
Route::get('presupuesto/listacapex/{formato?}/{busqueda?}', 'Presupuesto\CapexController@listar')->name('lista_capex');
Route::get('presupuesto/leercapexpartidamonto/{capex_partida_id}', 'Presupuesto\CapexController@leerCapexPartidaMonto')->name('lee_capex_partida_monto');

Route::post('presupuesto/consulta_capex', 'Presupuesto\CapexController@consultaCapex')->name('consulta_capex');
Route::post('presupuesto/resolver-capex-codigo', 'Presupuesto\CapexController@resolverCapexPorCodigo')->name('resolver_capex_codigo');
Route::get('presupuesto/leer_capex/{capex_id}', 'Presupuesto\CapexController@leerCapexPorId')->name('leer_capex');

Route::get('presupuesto/capex-reporte', 'Presupuesto\CapexReporteController@index')->name('capex_reporte');
Route::get('presupuesto/listar-capex-reporte/{formato?}', 'Presupuesto\CapexReporteController@listar')->name('listar_capex_reporte');

/*
 * Partidas de gastos
 */

Route::get('presupuesto/partidagasto', 'Presupuesto\PartidagastoController@index')->name('consultar_partidagasto');
Route::get('presupuesto/partidagasto/crear', 'Presupuesto\PartidagastoController@crear')->name('crear_partidagasto');
Route::post('presupuesto/partidagasto', 'Presupuesto\PartidagastoController@guardar')->name('guardar_partidagasto');
Route::get('presupuesto/partidagasto/{id}/editar', 'Presupuesto\PartidagastoController@editar')->name('editar_partidagasto')->middleware('modo.consulta');
Route::put('presupuesto/partidagasto/{id}', 'Presupuesto\PartidagastoController@actualizar')->name('actualizar_partidagasto')->middleware('modo.consulta');
Route::delete('presupuesto/partidagasto/{id}', 'Presupuesto\PartidagastoController@eliminar')->name('eliminar_partidagasto')->middleware('modo.consulta');

Route::get('presupuesto/actualizaestadopartidagasto/{estadopartidagasto}/{partidagasto_id}', 'Presupuesto\PartidagastoController@actualizaEstadoPartidagasto')->name('actualiza_solo_partidagasto');
Route::get('presupuesto/leerhistoriapartidagasto/{partidagasto_id}', 'Presupuesto\PartidagastoController@leerHistoriaPartidagasto')->name('lee_historia_partidagasto');
Route::get('presupuesto/leerordencomprapartidagasto/{partidagasto_id}', 'Presupuesto\PartidagastoController@leerOrdenCompra')->name('lee_ordencompra_partidagasto');
Route::get('presupuesto/listarordencomprapartidagasto/{formato}/{partidagasto_id}', 'Presupuesto\PartidagastoController@listarOrdenCompra')->name('lista_ordencompra_partidagasto');
Route::get('presupuesto/listapartidagasto/{formato?}/{busqueda?}', 'Presupuesto\PartidagastoController@listar')->name('lista_partidagasto');
Route::get('presupuesto/leerpartidagastopartidamonto/{partidagasto_partida_id}', 'Presupuesto\PartidagastoController@leerPartidagastoPartidaMonto')->name('lee_partidagasto_partida_monto');

Route::post('presupuesto/consulta_partidagasto', 'Presupuesto\PartidagastoController@consultaPartidagasto')->name('consulta_partidagasto');
Route::post('presupuesto/resolver-partidagasto-codigo', 'Presupuesto\PartidagastoController@resolverPartidagastoPorCodigo')->name('resolver_partidagasto_codigo');
Route::get('presupuesto/leer_partidagasto/{partidagasto_id}', 'Presupuesto\PartidagastoController@leerPartidagastoPorId')->name('leer_partidagasto');

/*
 * Genera asientos contables del presupuesto de gastos
 */

Route::get('presupuesto/generaasiento', 'Presupuesto\PartidagastoController@indexGeneraAsiento')->name('generar_asientos_partidagasto');
Route::post('presupuesto/crear_generaasiento', 'Presupuesto\PartidagastoController@crearGeneraAsiento')->name('crear_genera_asiento_partidagasto');

/* FRASLE */

/* Produccion */

/*
 * Linea de llenado
 */

Route::get('produccion/lineallenado', 'Produccion\LineallenadoController@index')->name('consultar_lineallenado');
Route::get('produccion/lineallenado/crear', 'Produccion\LineallenadoController@crear')->name('crear_lineallenado');
Route::post('produccion/lineallenado', 'Produccion\LineallenadoController@guardar')->name('guardar_lineallenado');
Route::get('produccion/lineallenado/{id}/editar', 'Produccion\LineallenadoController@editar')->name('editar_lineallenado');
Route::put('produccion/lineallenado/{id}', 'Produccion\LineallenadoController@actualizar')->name('actualizar_lineallenado');
Route::delete('produccion/lineallenado/{id}', 'Produccion\LineallenadoController@eliminar')->name('eliminar_lineallenado');

/*
 * Proviene de bines
 */

Route::get('produccion/provienebin', 'Produccion\ProvienebinController@index')->name('consultar_provienebin');
Route::get('produccion/provienebin/crear', 'Produccion\ProvienebinController@crear')->name('crear_provienebin');
Route::post('produccion/provienebin', 'Produccion\ProvienebinController@guardar')->name('guardar_provienebin');
Route::get('produccion/provienebin/{id}/editar', 'Produccion\ProvienebinController@editar')->name('editar_provienebin');
Route::put('produccion/provienebin/{id}', 'Produccion\ProvienebinController@actualizar')->name('actualizar_provienebin');
Route::delete('produccion/provienebin/{id}', 'Produccion\ProvienebinController@eliminar')->name('eliminar_provienebin');

/*
 * Ordenes de produccion
 */

Route::get('produccion/ordenproduccion', 'Produccion\OrdenproduccionController@index')->name('consultar_ordenproduccion');
Route::get('produccion/ordenproduccion/crear', 'Produccion\OrdenproduccionController@crear')->name('crear_ordenproduccion');
Route::post('produccion/ordenproduccion', 'Produccion\OrdenproduccionController@guardar')->name('guardar_ordenproduccion');
Route::get('produccion/ordenproduccion/{id}/editar', 'Produccion\OrdenproduccionController@editar')->name('editar_ordenproduccion');
Route::put('produccion/ordenproduccion/{id}', 'Produccion\OrdenproduccionController@actualizar')->name('actualizar_ordenproduccion');
Route::delete('produccion/ordenproduccion/{id}', 'Produccion\OrdenproduccionController@eliminar')->name('eliminar_ordenproduccion');

Route::get('produccion/listaordenproduccion/{formato?}/{busqueda?}', 'Produccion\OrdenproduccionController@listar')->name('lista_ordenproduccion');

/*
 * Seguridad — ingreso de proveedores
 */
Route::get('seguridad/control-ingreso', 'Seguridad\IngresoProveedorControlController@index')->name('control_ingreso_proveedor');
Route::get('seguridad/lista-control-ingreso/{formato?}', 'Seguridad\IngresoProveedorControlController@listar')->name('lista_control_ingreso_proveedor');
Route::post('seguridad/control-ingreso/buscar-dni', 'Seguridad\IngresoProveedorControlController@buscarDni')->name('control_ingreso_buscar_dni');
Route::post('seguridad/control-ingreso/detalle-pendiente', 'Seguridad\IngresoProveedorControlController@detallePendiente')->name('control_ingreso_detalle_pendiente');
Route::post('seguridad/control-ingreso/autorizar-puerta', 'Seguridad\IngresoProveedorControlController@autorizarPuerta')->name('control_ingreso_autorizar_puerta');
Route::post('seguridad/control-ingreso/autorizar-puerta-e-ingresar', 'Seguridad\IngresoProveedorControlController@autorizarPuertaEIngresar')->name('control_ingreso_autorizar_puerta_e_ingresar');
Route::post('seguridad/control-ingreso/rechazar-puerta', 'Seguridad\IngresoProveedorControlController@rechazarPuerta')->name('control_ingreso_rechazar_puerta');
Route::post('seguridad/control-ingreso/entro', 'Seguridad\IngresoProveedorControlController@marcarEntro')->name('control_ingreso_entro');
Route::post('seguridad/control-ingreso/salio', 'Seguridad\IngresoProveedorControlController@marcarSalio')->name('control_ingreso_salio');

Route::get('seguridad/reporte-tickets-ingreso', 'Seguridad\IngresoProveedorKpiReporteController@index')->name('reporte_tickets_ingreso');
Route::get('seguridad/listar-reporte-tickets-ingreso/{formato?}', 'Seguridad\IngresoProveedorKpiReporteController@exportar')->name('listar_reporte_tickets_ingreso');
Route::get('seguridad/reporte-ingresos-planta', 'Seguridad\IngresoProveedorPlantaReporteController@index')->name('reporte_ingresos_planta');
Route::get('seguridad/listar-reporte-ingresos-planta/{formato?}', 'Seguridad\IngresoProveedorPlantaReporteController@exportar')->name('listar_reporte_ingresos_planta');
Route::get('seguridad/reporte-abono-sin-ingresos', 'Seguridad\IngresoProveedorAbonoReporteController@index')->name('reporte_abono_sin_ingresos');
Route::get('seguridad/listar-reporte-abono-sin-ingresos/{formato?}', 'Seguridad\IngresoProveedorAbonoReporteController@exportar')->name('listar_reporte_abono_sin_ingresos');
Route::get('seguridad/reporte-visitas-oc-cruce', 'Seguridad\VisitasOcCruceReporteController@index')->name('reporte_visitas_oc_cruce');
Route::get('seguridad/listar-reporte-visitas-oc-cruce/{formato?}', 'Seguridad\VisitasOcCruceReporteController@exportar')->name('listar_reporte_visitas_oc_cruce');

Route::get('seguridad/ingreso-proveedor', 'Seguridad\IngresoProveedorController@index')->name('ingreso_proveedor');
Route::get('seguridad/lista-ingreso-proveedor/{formato?}/{busqueda?}', 'Seguridad\IngresoProveedorController@listar')->name('lista_ingreso_proveedor');
Route::get('seguridad/ingreso-proveedor-pendientes', 'Seguridad\IngresoProveedorController@pendientes')->name('pendientes_ingreso_proveedor');
Route::get('seguridad/ingreso-proveedor/pendientes', 'Seguridad\IngresoProveedorController@pendientes');
Route::get('seguridad/ingreso-proveedor/crear', 'Seguridad\IngresoProveedorController@crear')->name('crear_ingreso_proveedor')->middleware('modo.consulta');
Route::get('seguridad/ingreso-proveedor/formulario-modal', 'Seguridad\IngresoProveedorController@formularioModal')->name('formulario_modal_ingreso_proveedor');
Route::get('seguridad/ingreso-proveedor/grilla-vinculada', 'Seguridad\IngresoProveedorController@grillaVinculada')->name('grilla_vinculada_ingreso_proveedor');
Route::post('seguridad/ingreso-proveedor/consulta-contrato', 'Seguridad\IngresoProveedorController@consultaContrato')->name('consultar_contrato_ingreso_proveedor');
Route::get('seguridad/ingreso-proveedor/resolver-contrato', 'Seguridad\IngresoProveedorController@resolverContrato')->name('resolver_contrato_ingreso_proveedor');
Route::post('seguridad/ingreso-proveedor', 'Seguridad\IngresoProveedorController@guardar')->name('guardar_ingreso_proveedor');
Route::get('seguridad/ingreso-proveedor/visualizar/{id}/{hash}', 'Seguridad\IngresoProveedorController@visualizar')->name('visualizar_ingreso_proveedor');
Route::get('seguridad/ingreso-proveedor/visualizar/{id}/{hash}/archivo/{archivo}', 'Seguridad\IngresoProveedorController@visualizarArchivo')->name('visualizar_archivo_ingreso_proveedor');
Route::get('seguridad/ingreso-proveedor/buscar-proveedor-rapido', 'Seguridad\IngresoProveedorController@buscarProveedorRapido')->name('buscar_proveedor_rapido_ingreso_proveedor');
Route::get('seguridad/ingreso-proveedor/{id}/consultar', 'Seguridad\IngresoProveedorController@consultar')->name('consultar_ingreso_proveedor')->middleware('modo.consulta');
Route::get('seguridad/ingreso-proveedor/{id}/editar', 'Seguridad\IngresoProveedorController@editar')->name('editar_ingreso_proveedor')->middleware('modo.consulta');
Route::post('seguridad/ingreso-proveedor/{id}/autorizar', 'Seguridad\IngresoProveedorController@autorizar')->name('autorizar_ingreso_proveedor');
Route::post('seguridad/ingreso-proveedor/{id}/rechazar', 'Seguridad\IngresoProveedorController@rechazar')->name('rechazar_ingreso_proveedor');
Route::put('seguridad/ingreso-proveedor/{id}', 'Seguridad\IngresoProveedorController@actualizar')->name('actualizar_ingreso_proveedor')->middleware('modo.consulta');
Route::delete('seguridad/ingreso-proveedor/{id}', 'Seguridad\IngresoProveedorController@eliminar')->name('eliminar_ingreso_proveedor');

foreach (['punto', 'area', 'motivo', 'sector'] as $tipoCatalogo) {
    Route::get("seguridad/ingreso-proveedor-{$tipoCatalogo}", 'Seguridad\IngresoProveedorCatalogoController@index')
        ->defaults('tipo', $tipoCatalogo)
        ->name("ingreso_proveedor_{$tipoCatalogo}");
    Route::get("seguridad/lista-ingreso-proveedor-{$tipoCatalogo}/{formato?}", 'Seguridad\IngresoProveedorCatalogoController@listar')
        ->defaults('tipo', $tipoCatalogo)
        ->name("lista_ingreso_proveedor_{$tipoCatalogo}");
    Route::get("seguridad/ingreso-proveedor-{$tipoCatalogo}/crear", 'Seguridad\IngresoProveedorCatalogoController@crear')
        ->defaults('tipo', $tipoCatalogo)
        ->name("crear_ingreso_proveedor_{$tipoCatalogo}");
    Route::post("seguridad/ingreso-proveedor-{$tipoCatalogo}", 'Seguridad\IngresoProveedorCatalogoController@guardar')
        ->defaults('tipo', $tipoCatalogo)
        ->name("guardar_ingreso_proveedor_{$tipoCatalogo}");
    Route::get("seguridad/ingreso-proveedor-{$tipoCatalogo}/{id}/editar", 'Seguridad\IngresoProveedorCatalogoController@editar')
        ->defaults('tipo', $tipoCatalogo)
        ->name("editar_ingreso_proveedor_{$tipoCatalogo}")
        ->middleware('modo.consulta');
    Route::put("seguridad/ingreso-proveedor-{$tipoCatalogo}/{id}", 'Seguridad\IngresoProveedorCatalogoController@actualizar')
        ->defaults('tipo', $tipoCatalogo)
        ->name("actualizar_ingreso_proveedor_{$tipoCatalogo}")
        ->middleware('modo.consulta');
    Route::delete("seguridad/ingreso-proveedor-{$tipoCatalogo}/{id}", 'Seguridad\IngresoProveedorCatalogoController@eliminar')
        ->defaults('tipo', $tipoCatalogo)
        ->name("eliminar_ingreso_proveedor_{$tipoCatalogo}");
}

Route::get('logistica/solicitud', 'Logistica\SolicitudLogisticaController@index')->name('logistica_solicitud');
Route::get('logistica/listasolicitud/{formato?}/{busqueda?}', 'Logistica\SolicitudLogisticaController@listar')->name('lista_logistica_solicitud');
Route::post('logistica/solicitud/workbench/preview', 'Logistica\SolicitudLogisticaController@previewWorkbench')->name('preview_workbench_logistica_solicitud');
Route::post('logistica/solicitud/workbench/vista', 'Logistica\SolicitudLogisticaController@guardarVistaListado')->name('guardar_vista_listado_logistica_solicitud');
Route::delete('logistica/solicitud/workbench/vista/{id}', 'Logistica\SolicitudLogisticaController@eliminarVistaListado')->name('eliminar_vista_listado_logistica_solicitud')->whereNumber('id');
Route::post('logistica/solicitud/workbench/columnas', 'Logistica\SolicitudLogisticaController@guardarColumnasListado')->name('guardar_columnas_listado_logistica_solicitud');
Route::post('logistica/solicitud/workbench/etiquetas', 'Logistica\SolicitudLogisticaController@guardarEtiquetasListado')->name('guardar_etiquetas_listado_logistica_solicitud');
Route::get('logistica/solicitud/crear', 'Logistica\SolicitudLogisticaController@crear')->name('crear_logistica_solicitud');
Route::post('logistica/solicitud', 'Logistica\SolicitudLogisticaController@guardar')->name('guardar_logistica_solicitud');
Route::get('logistica/solicitud/{id}', 'Logistica\SolicitudLogisticaController@ver')->name('ver_logistica_solicitud')->whereNumber('id');
Route::post('logistica/solicitud/{id}/gestionar', 'Logistica\SolicitudLogisticaController@gestionar')->name('gestionar_logistica_solicitud')->whereNumber('id');
Route::get('logistica/solicitud/{id}/archivo/{archivo}', 'Logistica\SolicitudLogisticaController@descargarArchivo')->name('descargar_archivo_logistica_solicitud')->whereNumber('id')->whereNumber('archivo');
Route::post('logistica/resolver-ordencompra', 'Logistica\SolicitudLogisticaController@resolverOrdencompra')->name('resolver_ordencompra_logistica');
Route::get('logistica/configuracion', 'Logistica\ConfiguracionLogisticaController@editar')->name('editar_configuracion_logistica');
Route::put('logistica/configuracion', 'Logistica\ConfiguracionLogisticaController@actualizar')->name('actualizar_configuracion_logistica');
Route::post('logistica/consulta-categoria-catalogo', 'Logistica\ConfiguracionLogisticaController@consultaCategoria')->name('consulta_categoria_catalogo_logistica');
Route::post('logistica/resolver-categoria-catalogo', 'Logistica\ConfiguracionLogisticaController@resolverCategoria')->name('resolver_categoria_catalogo_logistica');
Route::post('logistica/consulta-rol', 'Logistica\ConfiguracionLogisticaController@consultaRol')->name('consulta_rol_logistica');
Route::post('logistica/resolver-rol', 'Logistica\ConfiguracionLogisticaController@resolverRol')->name('resolver_rol_logistica');
Route::post('logistica/resolver-tipo-solicitud', 'Logistica\ConfiguracionLogisticaController@resolverTipo')->name('resolver_tipo_solicitud_logistica');
Route::get('logistica/manual', 'Logistica\ManualLogisticaController@index')->name('manual_logistica');
Route::get('logistica/manual/descargar-pdf', 'Logistica\ManualLogisticaController@descargarPdf')->name('manual_logistica_pdf');
Route::get('logistica/manual/descargar-word', 'Logistica\ManualLogisticaController@descargarWord')->name('manual_logistica_word');
