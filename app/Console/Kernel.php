<?php

namespace App\Console;

use App\Support\Caja\TesoreriaCrownAvisoSupport;
use App\Support\Compras\ComprobanteProveedorAnitaBridgeGate;
use App\Support\Compras\OrdencompraUiConfigSupport;
use App\Support\Compras\PagoproveedorAnitaBridgeGate;
use App\Support\Configuracion\EmpresaJurisdiccionIibbSupport;
use App\Support\Configuracion\ParametroSistemaSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\PadronIibbArbaSyncDiaSupport;
use App\Support\Configuracion\PadronIibbJobEjecucionSupport;
use App\Support\Configuracion\PercepcionIibbJurisdiccionEntregaSupport;
use App\Support\Interbanking\InterbankingCalendarioSync;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalShoppingCaballitoSupport;
use App\Support\Ventas\Gastronomia\CierreJornadaProcesoAutomaticoSupport;
use App\Support\Ventas\Tiendanube\TiendanubeStockCatalogoSupport;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected $commands = [
        'App\Console\Commands\LeeCotizacionApi',
    ];

    protected function schedule(Schedule $schedule)
    {
        // $schedule->command('inspire')->hourly();
        $horaCotizacion = (string) config('cotizacion.hora_command', '11:00');
        $schedule->command('cotizacion:leeapi')
            ->dailyAt($horaCotizacion)
            ->appendOutputTo(storage_path('logs/cotizacion-leeapi.log'));

        // listado.envios_workbench / consulta_inteligente.envios_programados
        // → avisos:despachar-programados (08:05 / 08:10 en ModuloAvisoTipo).
        // $schedule->command('compras:enviar-listados-programados')->dailyAt('08:05');
        // $schedule->command('direccion:enviar-consultas-inteligentes')->dailyAt('08:10');

        $horaReclasificacionCheques = (string) config('caja.reclasificar_cheques_diferidos_hora', '06:30');
        $schedule->command('caja:reclasificar-cheques-diferidos')
            ->dailyAt($horaReclasificacionCheques)
            ->runInBackground()
            ->withoutOverlapping(30);

        $interbankingActivo = fn () => InterbankingCalendarioSync::tieneCredenciales();

        $schedule->command('interbanking:persistir-saldos-diarios')
            ->daily()->at('07:15')
            ->when($interbankingActivo);

        // Macro y BIND a veces publican después de las 07:15. Si el cierre
        // del día hábil anterior no está completo, se vuelve a bajar.

        foreach (['09:30', '11:30', '13:30'] as $horaReintentoSaldos) {
            $schedule->command('interbanking:persistir-saldos-diarios --solo-si-incompleta')
                ->dailyAt($horaReintentoSaldos)
                ->withoutOverlapping(25)
                ->when($interbankingActivo);
        }

        // Macro (y a veces BIND) publican el extracto después de la mañana: sin
        // reintentos, el 07:30 deja el día hábil anterior vacío y Contaduría no
        // ve cheques a conciliar hasta el día siguiente.
        $diasMovimientos = max(1, min(60, (int) config('interbanking.movimientos_sync_dias_ventana', 14)));
        $schedule->command('interbanking:persistir-movimientos', ['--dias' => $diasMovimientos])
            ->dailyAt('07:30')
            ->runInBackground()
            ->withoutOverlapping(120)
            ->when($interbankingActivo);

        $diasReintentoMov = max(1, min(7, (int) config('interbanking.movimientos_sync_dias_reintento', 3)));
        foreach (['09:30', '11:30', '13:30', '15:30', '17:30'] as $horaReintentoMov) {
            $schedule->command('interbanking:persistir-movimientos', ['--dias' => $diasReintentoMov])
                ->dailyAt($horaReintentoMov)
                ->weekdays()
                ->runInBackground()
                ->withoutOverlapping(120)
                ->when($interbankingActivo);
        }

        $schedule->command('interbanking:persistir-transferencias', ['--dias' => 14])
            ->hourly()
            ->weekdays()
            ->when(fn () => InterbankingCalendarioSync::debeSincronizarHorario());

        $schedule->command('interbanking:persistir-transferencias', ['--dias' => 60])
            ->dailyAt('08:00')
            ->when(fn () => InterbankingCalendarioSync::debeSincronizarDiario());

        // Tras sync IB: reintentar conciliar OP de propuestas ejecutadas
        $schedule->command('compras:bridge-bancario-propuestas', ['--dias' => 14])
            ->dailyAt('08:20')
            ->when(fn () => (bool) config('propuesta_pago.bridge_bancario_habilitado', false))
            ->runInBackground()
            ->withoutOverlapping(30);

        // Índice del tracking de facturas. Resolver PDF, fecha de carga real y
        // estado de pago exige consultar el puente del Anita, así que se
        // materializa de noche: la grilla queda leyendo sólo tablas locales.
        $trackingLote = max(1, (int) config('tracking_facturas.indice.lote', 200));
        $trackingHabilitado = fn () => (bool) config('tracking_facturas.indice.backfill_habilitado', true);

        $schedule->command('tracking-facturas:sincronizar-indice', [
            '--lote' => $trackingLote,
            '--solo-faltantes',
        ])
            ->dailyAt((string) config('tracking_facturas.indice.faltantes_hora', '02:40'))
            ->runInBackground()
            ->withoutOverlapping(180)
            ->appendOutputTo(storage_path('logs/tracking-facturas-indice.log'))
            ->when($trackingHabilitado);

        // Repaso completo: los pagos de un comprobante ya indexado cambian con
        // el tiempo y el pase de «sólo faltantes» nunca los vuelve a mirar.
        $schedule->command('tracking-facturas:sincronizar-indice', ['--lote' => $trackingLote])
            ->weeklyOn(
                (int) config('tracking_facturas.indice.completo_dia', 0),
                (string) config('tracking_facturas.indice.completo_hora', '03:10'),
            )
            ->runInBackground()
            ->withoutOverlapping(600)
            ->appendOutputTo(storage_path('logs/tracking-facturas-indice.log'))
            ->when($trackingHabilitado);

        // Copia masiva Scan → Facturas_scan: deshabilitada. Lo viejo se sirve
        // desde /scan (ruta del índice) y lo nuevo vive en Facturas_scan.
        $schedule->command('tracking-facturas:migrar-pdf', [
            '--lote' => max(1, (int) config('tracking_facturas.migracion_pdf.lote', 100)),
            '--limite' => max(1, (int) config('tracking_facturas.migracion_pdf.limite_por_corrida', 2000)),
            '--ejecutar',
        ])
            ->dailyAt((string) config('tracking_facturas.migracion_pdf.hora', '04:20'))
            ->runInBackground()
            ->withoutOverlapping(600)
            ->appendOutputTo(storage_path('logs/tracking-facturas-migrar-pdf.log'))
            ->when(fn () => (bool) config('tracking_facturas.migracion_pdf.habilitada', false));
        // Red de seguridad: si el worker dedicado de supervisor no está levantado,
        // igual se drenan las importaciones de padrones encoladas desde la pantalla.
        // Misma conexión que supervisor (redis); no usar `database` (ruido en reportes / jobs table).
        $schedule->command('queue:work', [
            (string) config('padrones_iibb.cola_conexion', 'redis'),
            '--queue' => (string) config('padrones_iibb.cola', 'padrones'),
            '--stop-when-empty',
            '--tries' => 1,
            '--timeout' => (int) config('padrones_iibb.job_timeout', 7200),
        ])
            ->everyMinute()
            ->runInBackground()
            // El candado cubre el timeout del job: un drenado largo no puede
            // arrancar otro encima. Si el worker de supervisor ya está
            // importando, este drenado se saltea: un segundo pop con tries=1
            // marca MaxAttemptsExceeded aunque la carga original siga.
            ->withoutOverlapping(130)
            ->appendOutputTo(storage_path('logs/queue-padrones-schedule.log'))
            ->when(fn () => (bool) config('padrones_iibb.habilitado', true)
                && ! PadronIibbJobEjecucionSupport::hayImportacionViva());

        $schedule->command('padron-iibb-tasa:purge')
            ->monthlyOn(10, '03:00')
            ->when(fn () => (bool) config('padrones_iibb.habilitado', true));
        $schedule->command('padron-iibb-arba:purge')
            ->monthlyOn(10, '03:05')
            ->when(fn () => (bool) config('padrones_iibb.habilitado', true));
        $schedule->command('padron-iibb-caba:purge')
            ->monthlyOn(10, '03:10')
            ->when(fn () => (bool) config('padrones_iibb.habilitado', true));
        // SIRCIP: borra períodos más viejos que padrones_iibb.sircip.conservar_periodos (nunca el último cargado).
        $schedule->command('padron-sircip:purge')
            ->monthlyOn(10, '03:15')
            ->when(fn () => (bool) config('padrones_iibb.habilitado', true));

        // Archivos de padrón ya importados (bandeja ok/error + storage): libera disco en todas las instalaciones.
        $horaPurgeArchivos = (string) config('padrones_iibb.archivos_purga.hora', '04:10');
        $schedule->command('padron-iibb:purge-archivos')
            ->dailyAt($horaPurgeArchivos)
            ->withoutOverlapping(60)
            ->appendOutputTo(storage_path('logs/padron-iibb-purge-archivos.log'))
            ->when(fn () => (bool) config('padrones_iibb.habilitado', true)
                && (bool) config('padrones_iibb.archivos_purga.habilitada', true));

        // Descarga DFE ARBA + encola import: anteúltimo día del mes, padrón del mes siguiente.
        // El último día reintenta si ese período todavía no está cargado.
        // Se prende con el mismo tilde de Buenos Aires que el resto de los padrones.
        $horaArbaSync = (string) config('padrones_iibb.arba.sync_hora', '22:00');
        $periodoArbaSync = (string) config('padrones_iibb.arba.sync_periodo', 'siguiente');
        $schedule->command('padron-iibb-arba:sincronizar', [
            '--periodo' => $periodoArbaSync,
        ])
            ->dailyAt($horaArbaSync)
            ->runInBackground()
            ->withoutOverlapping(7200)
            ->appendOutputTo(storage_path('logs/padron-iibb-arba-sincronizar-schedule.log'))
            ->when(fn () => (bool) config('padrones_iibb.habilitado', true)
                && PadronIibbArbaSyncDiaSupport::correspondeHoy()
                && in_array(
                    PercepcionIibbJurisdiccionEntregaSupport::JURISDICCION_BUENOS_AIRES,
                    EmpresaJurisdiccionIibbSupport::jurisdiccionesAgente(),
                    true
                ) && EmpresaJurisdiccionIibbSupport::publicaPadron(
                    PercepcionIibbJurisdiccionEntregaSupport::JURISDICCION_BUENOS_AIRES
                ));

        // Salvo ARBA, los padrones se bajan a mano con clave fiscal. Se avisa antes
        // de que arranque el mes y en los primeros días, que es cuando todavía se
        // puede cargar sin haber facturado con la tasa de descarte. Del 28 al 31 corre
        // todos los días: ahí se carga el mes siguiente y podría pisar el vigente.
        $schedule->command('padron-iibb:alertar-vencidos')
            ->cron('0 8 1,3,5,26,28-31 * *')
            ->withoutOverlapping(60)
            ->appendOutputTo(storage_path('logs/padron-iibb-alertar-vencidos.log'))
            ->when(fn () => (bool) config('padrones_iibb.habilitado', true)
                && (bool) config('padrones_iibb.alertar_vencidos', true));

        // SIRCIP: todos los días a las 8 revisa si falta el padrón del mes en curso o,
        // desde padrones_iibb.sircip.alertar_desde_dia, el del mes siguiente. Solo manda mail si falta.
        $schedule->command('padron-sircip:alertar-faltante')
            ->dailyAt('08:00')
            ->withoutOverlapping(60)
            ->appendOutputTo(storage_path('logs/padron-sircip-alertar-faltante.log'))
            ->when(fn () => (bool) config('padrones_iibb.habilitado', true)
                && (bool) config('padrones_iibb.alertar_vencidos', true));

        // Calendario impositivo: mail diario 9 h a cada colaboradora (solo días hábiles).
        $schedule->command('contable:avisar-calendario-impositivo')
            ->dailyAt('09:00')
            ->weekdays()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/calendario-impositivo-alertas.log'));

        // CABA y provincias: archivos pegados en la bandeja Samba. ARBA no entra acá.
        $cadaBandeja = max(5, min(60, (int) config('padrones_iibb.bandeja.cada_minutos', 15)));
        $schedule->command('padron-iibb:vigilar-bandeja')
            ->cron('*/' . $cadaBandeja . ' * * * *')
            ->runInBackground()
            ->withoutOverlapping(10)
            ->appendOutputTo(storage_path('logs/padron-iibb-bandeja.log'))
            ->when(fn () => (bool) config('padrones_iibb.habilitado', true)
                && (bool) config('padrones_iibb.bandeja.habilitada', true));

        $schedule->command('bitacora-acceso:purge')
            ->dailyAt('03:20')
            ->withoutOverlapping(60)
            ->when(fn () => (bool) config('bitacora_acceso.habilitado', false));

        $schedule->command('cache-archivos:purge')
            ->dailyAt('04:10')
            ->withoutOverlapping(60)
            ->appendOutputTo(storage_path('logs/cache-archivos-purge.log'));

        $schedule->command('pdf-temporarios:purge')
            ->dailyAt('04:25')
            ->withoutOverlapping(60)
            ->appendOutputTo(storage_path('logs/pdf-temporarios-purge.log'));

        // Deshabilitada por defecto: activar con AUDITS_PURGA_HABILITADA=true.
        // El DELETE de audits choca con la facturación: va en la hora con menos ventas.
        $schedule->command('audits:purge')
            ->dailyAt((string) config('audits_purga.hora', '07:05'))
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/audits-purge.log'))
            ->when(fn () => (bool) config('audits_purga.habilitada', false));

        $schedule->command('gastronomia:purge-anita-caches')
            ->dailyAt((string) config('gastronomia.anita_storage_cache_purge.hora', '03:40'))
            ->withoutOverlapping(60)
            ->appendOutputTo(storage_path('logs/purge-anita-caches-schedule.log'))
            ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                && (bool) config('gastronomia.anita_storage_cache_purge.habilitado', true));

        $schedule->command('gastronomia:purgar-snapshots-proceso')
            ->dailyAt((string) config('gastronomia.snapshot_proceso_purga.hora', '04:40'))
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/purgar-snapshots-proceso.log'))
            ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                && (bool) config('gastronomia.snapshot_proceso_purga.habilitado', true));

        // Costo de insumos diferido: la emisión graba costo 0 y acá se completa (liviano: 1 resolución por artículo).
        $schedule->command('gastronomia:completar-costo-insumos')
            ->hourlyAt(5)
            ->runInBackground()
            ->withoutOverlapping(50)
            ->appendOutputTo(storage_path('logs/gastronomia-costo-insumos-schedule.log'))
            ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                && (bool) config('gastronomia.insumos_costo_diferido.habilitado', false));

        $schedule->command('arca:solicitar-caea-quincenal')
            ->dailyAt('06:30')
            ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                && config('arca.caea.pedido_automatico', true));

        $schedule->command('arca:presentar-caea-quincena')
            ->dailyAt(ParametroSistemaSupport::caeaPresentacionHora())
            ->withoutOverlapping(180)
            ->appendOutputTo(storage_path('logs/arca-caea-presentacion.log'))
            ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                && (bool) config('arca.caea.presentacion_automatica', true));

        // arca:avisar-vencimiento-certificados → avisos:despachar-programados (arca.certificado_vencimiento)

        $schedule->command('facturacion:cargar-huecos-arca')
            ->dailyAt((string) config('arca.huecos_facturacion.hora', '07:10'))
            ->withoutOverlapping(90)
            ->appendOutputTo(storage_path('logs/facturacion-huecos-arca.log'))
            ->when(fn () => (bool) config('arca.huecos_facturacion.habilitado', false));

        $schedule->command('arca:auditar-proveedores-facturas-apocrifas')
            ->dailyAt((string) config('arca_wsapoc.auditoria_nocturna.hora', '05:30'))
            ->runInBackground()
            ->withoutOverlapping(240)
            ->appendOutputTo(storage_path('logs/arca-wsapoc-auditoria-schedule.log'))
            ->when(fn () => filter_var(config('arca_wsapoc.auditoria_nocturna.habilitada', true), FILTER_VALIDATE_BOOLEAN));

        $schedule->command('arca:monitorear-conectividad')
            ->everyFiveMinutes()
            ->withoutOverlapping(8)
            ->when(fn () => filter_var(config('arca.monitor_conectividad.habilitado', true), FILTER_VALIDATE_BOOLEAN));

        $schedule->command('wigos:monitorear-servidor-activo')
            ->everyTwoMinutes()
            ->withoutOverlapping(4)
            // Salida al canal daily `wigos_monitor` (MonitorearServidorActivoWigos), no append sin tope.
            ->when(fn () => filter_var(config('wigos.habilitado', false), FILTER_VALIDATE_BOOLEAN)
                && filter_var(config('wigos.monitor_servidor_activo.habilitado', true), FILTER_VALIDATE_BOOLEAN));

        // prestamo:recordatorios → avisos:despachar-programados (stock.prestamo_recordatorio)

        // Reemplazo firmante: vence_el = último día inclusive → restaura a las 00:05 del día siguiente.
        $schedule->command('configuracion:restaurar-reemplazos-firmante-vencidos')
            ->dailyAt((string) config('arbolaprobacion.reemplazo_firmante_vencidos.hora', '00:05'))
            ->runInBackground()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/arbol-reemplazo-firmante-vencidos.log'));

        // Reemplazo destinatario de avisos: misma lógica de vence_el.
        $schedule->command('configuracion:restaurar-reemplazos-destinatario-aviso-vencidos')
            ->dailyAt((string) config('modulo_aviso.reemplazo_destinatario_vencidos.hora', '00:05'))
            ->runInBackground()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/modulo-aviso-reemplazo-vencidos.log'));

        $schedule->command('compras:conciliar-cc-proveedor')
            ->dailyAt((string) config('compras.conciliacion_cc_proveedor.hora', '07:40'))
            ->runInBackground()
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/compras-cc-conciliacion-schedule.log'))
            ->when(fn () => (bool) config('compras.conciliacion_cc_proveedor.habilitada', true));

        $schedule->command('compras:auditar-deuda-ficha-proveedor')
            ->dailyAt((string) config('compras.deuda_ficha_auditor.hora', '07:50'))
            ->runInBackground()
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/compras-deuda-ficha-auditor-schedule.log'))
            ->when(fn () => (bool) config('compras.deuda_ficha_auditor.habilitada', true));

        $schedule->command('compras:auditar-factura-anticipada-recepcion')
            ->dailyAt((string) config('compras.factura_anticipada_recepcion_auditor.hora', '07:52'))
            ->runInBackground()
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/compras-factura-anticipada-recepcion-auditor-schedule.log'))
            ->when(fn () => (bool) config('compras.factura_anticipada_recepcion_auditor.habilitada', true));

        // Ventas ERP sin asiento en ctamov de Anita (o con la clave del comprobante en blanco).
        // Solo --dry-run: avisa en el log; grabar es manual (--ejecutar). Ver config/facturacion.php CTAMOV_AUDITORIA_*.
        $ventanaAuditoriaCtamov = max(1, (int) config('facturacion.CTAMOV_AUDITORIA_VENTANA_DIAS', 3));
        $schedule->command('ventas:sincronizar-solo-erp-anita', [
            '--desde' => Carbon::today()->subDays($ventanaAuditoriaCtamov - 1)->toDateString(),
            '--hasta' => Carbon::today()->toDateString(),
            '--dry-run', // bandera sin valor: con clave => true el scheduler la compila como --dry-run=1 y falla
        ])
            ->dailyAt((string) config('facturacion.CTAMOV_AUDITORIA_HORA', '07:15'))
            ->runInBackground()
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/ventas-ctamov-auditoria-schedule.log'))
            ->when(fn () => EntornoEmpresaSupport::esElBierzo()
                && (bool) config('facturacion.CTAMOV_AUDITORIA_HABILITADA', false));

        $schedule->command('ventas:auditar-deuda-ficha-cliente')
            ->dailyAt((string) config('ventas.deuda_ficha_auditor.hora', '07:55'))
            ->runInBackground()
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/ventas-deuda-ficha-auditor-schedule.log'))
            ->when(fn () => (bool) config('ventas.deuda_ficha_auditor.habilitada', true));

        // Crown: asientos Anita subdiario que duplican transferencia/venta ERP.
        $schedule->command('contable:auditar-asientos-subdiario-duplicados-transferencia')
            ->dailyAt((string) config('contable.asiento_subdiario_duplicado_auditor.hora', '08:05'))
            ->runInBackground()
            ->withoutOverlapping(60)
            ->appendOutputTo(storage_path('logs/contable-asiento-subdiario-dup-auditor-schedule.log'))
            ->when(fn () => EntornoEmpresaSupport::esCrown()
                && (bool) config('contable.asiento_subdiario_duplicado_auditor.habilitada', true));

        // Batch Compras → avisos:despachar-programados (ordencompra_alertas_abiertas,
        // entrega_dia_sin_recepcion, ordencompra_contrato_vencimiento,
        // suscripcion_comprobante_faltante, comprobante_proveedor_borrador_pendiente).

        $schedule->command('compras:recordatorio-legajo-gastronomia')
            ->dailyAt((string) config('compras.legajo.recordatorio_hora', '09:15'))
            ->runInBackground()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/compras-legajo-recordatorio-schedule.log'))
            ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                && (bool) config('compras.legajo.recordatorio_habilitado', true));

        // arbolaprobacion.* / ai.* → avisos:despachar-programados (ModuloAvisoTipo).
        // $schedule->command('arbolaprobacion:recordatorios')->dailyAt(...);
        // $schedule->command('arbolaprobacion:digest-pendientes')->dailyAt(...);
        // $schedule->command('ai:digest-brief --ejecutar')->dailyAt(...);
        // $schedule->command('ai:alerta-umbral --ejecutar')->dailyAt(...);

        $schedule->command('anita-notificacion:purge')
            ->dailyAt((string) config('anita_notificacion.retencion.hora_purge', '03:45'))
            ->runInBackground()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/anita-notificacion-purge-schedule.log'))
            ->when(fn () => (bool) config('anita_notificacion.retencion.habilitado', true));

        $schedule->command('ventas:avisar-contratos-venta-vencimiento')
            ->dailyAt((string) config('facturacion.contrato_venta_aviso.hora', '09:20'))
            ->runInBackground()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/ventas-contrato-venta-aviso-schedule.log'))
            ->when(fn () => (bool) config('facturacion.contrato_venta_aviso.habilitado', true));

        // caja:avisar-cheques-aging → avisos:despachar-programados (caja.cheques_aging)

        // Interforming: PDF semanal auditoría notas CRM (todos los vendedores, últimos 7 días).
        $schedule->command('suitecrm:auditoria-notas-semanal')
            ->weeklyOn(
                (int) config('suitecrm.auditoria_semanal.dia', 5),
                (string) config('suitecrm.auditoria_semanal.hora', '08:00'),
            )
            ->runInBackground()
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/suitecrm-auditoria-notas-semanal.log'))
            ->when(fn () => EntornoEmpresaSupport::esInterforming()
                && (bool) config('suitecrm.habilitado', false)
                && (bool) config('suitecrm.auditoria_semanal.habilitada', true));

        // seguridad:recordatorio-tickets-ingreso → avisos:despachar-programados
        // (seguridad.ingreso_proveedor_recordatorio). Abono mensual queda en Kernel
        // (frecuencia día-del-mes no cubierta por programación Lun–Dom).

        $schedule->command('seguridad:alerta-abono-sin-ingresos')
            ->monthlyOn((int) config('ingreso_proveedor.abono_alerta_dia', 25), (string) config('ingreso_proveedor.abono_alerta_hora', '09:00'))
            ->runInBackground()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/seguridad-alerta-abono-sin-ingresos.log'))
            ->when(fn () => (bool) config('ingreso_proveedor.abono_alerta_habilitado', true));

        // Flag VALUE_NONE: no pasar ['--mail' => true] (Symfony lo trata como valor y falla).
        $schedule->command('contable:verificar-saldos-cuenta-mes --mail')
            ->dailyAt((string) config('contable.saldos_cuenta_mes.integridad_diaria.hora', '09:00'))
            ->runInBackground()
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/contable-saldos-integridad-schedule.log'))
            ->when(fn () => (bool) config('contable.saldos_cuenta_mes.integridad_diaria.habilitada', true));

        // contable.reportes_definibles / sueldos.reportes_definibles → Programador (cada pasada).
        // $schedule->command('contable:distribuir-reportes-definibles')->hourly();
        // $schedule->command('sueldos:distribuir-reportes-definibles', ['--ejecutar' => true])->hourly();

        // Día y hora de cada aviso: Configuración → Avisos por módulo.
        $schedule->command('avisos:despachar-programados')
            ->everyFifteenMinutes()
            ->withoutOverlapping(10)
            ->appendOutputTo(storage_path('logs/modulo-aviso-programados.log'))
            ->when(fn () => (bool) config('modulo_aviso.programados_habilitado', true));

        // Índice persistido de Mis aprobaciones (user_task).
        $schedule->command('user-task:sincronizar')
            ->everyTenMinutes()
            ->withoutOverlapping(8)
            ->appendOutputTo(storage_path('logs/user-task-sync.log'))
            ->when(fn () => (bool) config('arbolaprobacion.user_task_sync_habilitado', true));

        // SLA: escala user_task vencidas (notifica + marca).
        $schedule->command('user-task:escalar-vencidos')
            ->hourly()
            ->withoutOverlapping(10)
            ->appendOutputTo(storage_path('logs/user-task-sla.log'))
            ->when(fn () => (bool) config('arbolaprobacion.user_task_sync_habilitado', true));

        $schedule->command('gastronomia:auditoria-anita-diaria')
            ->dailyAt((string) config('gastronomia.auditoria_anita_diaria.hora', '06:30'))
            ->runInBackground()
            ->withoutOverlapping(180)
            ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                && (bool) config('gastronomia.auditoria_anita_diaria.habilitada', true));

        // Los errores de talles se miran solo desde ayer; el histórico ya está relevado.
        // Formato tabla (legible) para reenviar el log a usuarios de negocio.
        // --locales-por-articulo es flag VALUE_NONE: no pasar => true (Symfony lo toma como =1).
        // --sin-validadores: picking/F1/egreso se comparan una sola vez, en el aviso de las 08:00.
        $schedule->command(
            'stock:control-ferli-ot --locales-por-articulo --sin-validadores --desde='
            .Carbon::yesterday()->toDateString()
            .' --formato=tabla'
        )
            ->dailyAt('06:30')
            ->runInBackground()
            ->withoutOverlapping(60)
            ->appendOutputTo(storage_path('logs/control-ferli-ot.log'))
            ->when(fn () => EntornoEmpresaSupport::esFerli());

        $schedule->command('rendicion-gastronomia:auditoria-anita')
            ->dailyAt((string) config('rendicion_gastronomia_anita.auditoria_diaria.hora', '07:00'))
            ->withoutOverlapping(180)
            ->appendOutputTo(storage_path('logs/rendicion-gastronomia-auditoria-schedule.log'))
            ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                && (bool) config('rendicion_gastronomia_anita.auditoria_diaria.habilitada', true));

        $ventanaAuditoriaCom = max(1, (int) config('recepcion_proveedor.auditoria_asientos_com_diaria.ventana_dias', 7));
        $schedule->command('recepcion-proveedor:auditoria-asientos-com', [
            '--desde' => Carbon::today()->subDays($ventanaAuditoriaCom - 1)->toDateString(),
            '--hasta' => Carbon::today()->toDateString(),
        ])
            ->dailyAt((string) config('recepcion_proveedor.auditoria_asientos_com_diaria.hora', '07:45'))
            ->runInBackground()
            ->withoutOverlapping(120)
            ->when(fn () => (bool) config('recepcion_proveedor.auditoria_asientos_com_diaria.habilitada', true));

        $schedule->command('recepcion-proveedor:auditar-costos')
            ->dailyAt((string) config('recepcion_proveedor.auditoria_costos_diaria.hora', '09:30'))
            ->runInBackground()
            ->withoutOverlapping(60)
            ->appendOutputTo(storage_path('logs/recepcion-proveedor-auditor-costos-schedule.log'))
            ->when(fn () => (bool) config('recepcion_proveedor.auditoria_costos_diaria.habilitada', true));

        $ventanaAuditoriaOc = max(1, (int) config('ordencompra_anita.auditoria_diaria.ventana_dias', 7));
        $schedule->command('ordencompra:auditoria-anita-diaria', [
            '--desde' => Carbon::today()->subDays($ventanaAuditoriaOc - 1)->toDateString(),
            '--hasta' => Carbon::today()->toDateString(),
        ])
            ->dailyAt((string) config('ordencompra_anita.auditoria_diaria.hora', '07:50'))
            ->runInBackground()
            ->withoutOverlapping(180)
            ->appendOutputTo(storage_path('logs/ordencompra-anita-auditoria-schedule.log'))
            ->when(fn () => (bool) config('ordencompra_anita.auditoria_diaria.habilitada', true));

        $ventanaAuditoriaFacturas = max(1, (int) config('comprobante_proveedor_anita.auditoria_diaria.ventana_dias', 7));
        $schedule->command('comprobante-proveedor:auditoria-anita-diaria', [
            '--desde' => Carbon::today()->subDays($ventanaAuditoriaFacturas - 1)->toDateString(),
            '--hasta' => Carbon::today()->toDateString(),
        ])
            ->dailyAt((string) config('comprobante_proveedor_anita.auditoria_diaria.hora', '08:30'))
            ->runInBackground()
            ->withoutOverlapping(180)
            ->appendOutputTo(storage_path('logs/comprobante-proveedor-anita-auditoria-schedule.log'))
            ->when(fn () => (bool) config('comprobante_proveedor_anita.auditoria_diaria.habilitada', true));

        // Una corrida: facturas pendientes y, recién después, órdenes de pago.
        // El reloj es el de la OP (13:10 y 16:10). Cada tramo se apaga solo
        // si su sync_bridge.habilitada está en false.
        $horasSyncBridge = config('pagoproveedor.sync_bridge.horas', ['13:10', '16:10']);
        if (! is_array($horasSyncBridge) || $horasSyncBridge === []) {
            $horasSyncBridge = ['13:10', '16:10'];
        }
        foreach ($horasSyncBridge as $horaSyncBridge) {
            $schedule->command('compras:sincronizar-bridge-anita')
                ->dailyAt((string) $horaSyncBridge)
                ->runInBackground()
                ->withoutOverlapping(180)
                ->appendOutputTo(storage_path('logs/compras-sincronizar-bridge-anita-schedule.log'))
                ->when(fn () => ComprobanteProveedorAnitaBridgeGate::syncBridgeProgramadoHabilitado()
                    || PagoproveedorAnitaBridgeGate::syncBridgeProgramadoHabilitado());
        }

        $ventanaAuditoriaOp = max(1, (int) config('pagoproveedor.auditoria_diaria.ventana_dias', 7));
        $schedule->command('pagoproveedor:auditoria-anita-diaria', [
            '--desde' => Carbon::today()->subDays($ventanaAuditoriaOp - 1)->toDateString(),
            '--hasta' => Carbon::today()->toDateString(),
        ])
            ->dailyAt((string) config('pagoproveedor.auditoria_diaria.hora', '08:45'))
            ->runInBackground()
            ->withoutOverlapping(180)
            ->appendOutputTo(storage_path('logs/pagoproveedor-anita-auditoria-schedule.log'))
            ->when(fn () => (bool) config('pagoproveedor.auditoria_diaria.habilitada', true));

        $ventanaMayorCc = max(1, (int) config('comprobante_proveedor_anita.conciliacion_mayor_cc.ventana_dias', 30));
        $schedule->command('comprobante-proveedor:conciliar-mayor-cc', [
            '--desde' => Carbon::today()->subDays($ventanaMayorCc - 1)->toDateString(),
            '--hasta' => Carbon::today()->toDateString(),
        ])
            ->dailyAt((string) config('comprobante_proveedor_anita.conciliacion_mayor_cc.hora', '08:35'))
            ->runInBackground()
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/comprobante-proveedor-mayor-cc-schedule.log'))
            ->when(fn () => (bool) config('comprobante_proveedor_anita.conciliacion_mayor_cc.habilitada', true));

        $ventanaImputacionAp = max(1, (int) config('comprobante_proveedor_anita.imputacion_ap_diaria.ventana_dias', 7));
        $schedule->command('comprobante-proveedor:auditar-imputacion-ap', [
            '--desde' => Carbon::today()->subDays($ventanaImputacionAp - 1)->toDateString(),
            '--hasta' => Carbon::today()->toDateString(),
        ])
            ->dailyAt((string) config('comprobante_proveedor_anita.imputacion_ap_diaria.hora', '08:40'))
            ->runInBackground()
            ->withoutOverlapping(180)
            ->appendOutputTo(storage_path('logs/comprobante-proveedor-imputacion-ap-schedule.log'))
            ->when(fn () => (bool) config('comprobante_proveedor_anita.imputacion_ap_diaria.habilitada', true));

        // Auditores Contaduría solo-ERP (mes calendario en curso vía default del comando).
        $schedule->command('comprobante-proveedor:auditar-far-diferencia')
            ->dailyAt((string) config('comprobante_proveedor_auditoria_erp.far_diferencia.hora', '08:55'))
            ->runInBackground()
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/comprobante-proveedor-auditor-far-diferencia-schedule.log'))
            ->when(fn () => (bool) config('comprobante_proveedor_auditoria_erp.far_diferencia.habilitada', true));

        $schedule->command('comprobante-proveedor:auditar-iva-tipo')
            ->dailyAt((string) config('comprobante_proveedor_auditoria_erp.iva_fuera_tipo.hora', '09:00'))
            ->runInBackground()
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/comprobante-proveedor-auditor-iva-tipo-schedule.log'))
            ->when(fn () => (bool) config('comprobante_proveedor_auditoria_erp.iva_fuera_tipo.habilitada', true));

        $schedule->command('comprobante-proveedor:auditar-anticipo-bsuso-capex')
            ->dailyAt((string) config('comprobante_proveedor_auditoria_erp.anticipo_bsuso_sin_capex.hora', '09:05'))
            ->runInBackground()
            ->withoutOverlapping(60)
            ->appendOutputTo(storage_path('logs/comprobante-proveedor-auditor-bsuso-capex-schedule.log'))
            ->when(fn () => (bool) config('comprobante_proveedor_auditoria_erp.anticipo_bsuso_sin_capex.habilitada', true)
                && ! EntornoEmpresaSupport::esCrown()
                && OrdencompraUiConfigSupport::pedirPartidaCapex());

        $ventanaImputacionOp = max(1, (int) config('pagoproveedor.imputacion_ap_diaria.ventana_dias', 7));
        $schedule->command('pagoproveedor:auditar-imputacion-ap', [
            '--desde' => Carbon::today()->subDays($ventanaImputacionOp - 1)->toDateString(),
            '--hasta' => Carbon::today()->toDateString(),
        ])
            ->dailyAt((string) config('pagoproveedor.imputacion_ap_diaria.hora', '08:50'))
            ->runInBackground()
            ->withoutOverlapping(180)
            ->appendOutputTo(storage_path('logs/pagoproveedor-imputacion-ap-schedule.log'))
            ->when(fn () => (bool) config('pagoproveedor.imputacion_ap_diaria.habilitada', true));

        $ventanaImputacionIe = max(1, (int) config('caja.ingresoegreso_imputacion_diaria.ventana_dias', 7));
        $schedule->command('ingresoegreso:auditar-imputacion', [
            '--desde' => Carbon::today()->subDays($ventanaImputacionIe - 1)->toDateString(),
            '--hasta' => Carbon::today()->toDateString(),
        ])
            ->dailyAt((string) config('caja.ingresoegreso_imputacion_diaria.hora', '08:55'))
            ->runInBackground()
            ->withoutOverlapping(180)
            ->appendOutputTo(storage_path('logs/ingresoegreso-imputacion-schedule.log'))
            ->when(fn () => (bool) config('caja.ingresoegreso_imputacion_diaria.habilitada', true));

        // Prorrateo CC colapsado: revalida casos abiertos (pendientes_dias) y avisa por mail.
        $schedule->command('contable:control-prorrateo-cc')
            ->dailyAt((string) config('contable.prorrateo_cc_control.hora', '09:10'))
            ->runInBackground()
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/contable-prorrateo-cc-schedule.log'))
            ->when(fn () => (bool) config('contable.prorrateo_cc_control.habilitada', true));

        // Anita l-ciecaja -m: cierre de tesorería del día por mail
        $schedule->command('caja:enviar-cierre-caja-diario')
            ->dailyAt((string) config('caja.cierre_caja_mail.hora', '18:30'))
            ->runInBackground()
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/cierre-caja-mail-schedule.log'))
            ->when(fn () => (bool) config('caja.cierre_caja_mail.habilitada', false));

        $schedule->command('rendicion-estacionamiento:auditoria-anita')
            ->dailyAt((string) config('rendicion_estacionamiento_anita.auditoria_diaria.hora', '07:30'))
            ->runInBackground()
            ->withoutOverlapping(120)
            ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                && (bool) config('rendicion_estacionamiento_anita.auditoria_diaria.habilitada', false));

        $schedule->command('gastronomia:conciliacion-diaria-reporte', [
            '--fecha-desde' => Carbon::yesterday()->toDateString(),
            '--fecha-hasta' => Carbon::yesterday()->toDateString(),
            '--enviar-mail',
            '--requiere-jornada-cerrada',
        ])
            ->dailyAt((string) config('gastronomia.conciliacion_diaria_reporte.hora', '09:30'))
            ->withoutOverlapping(180)
            ->appendOutputTo(storage_path('logs/conciliacion-diaria-schedule.log'))
            ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                && (bool) config('gastronomia.conciliacion_diaria_reporte.habilitada', true));

        // Auto-sanado del Informe Z: regenera solo si el recomputo = venta Waitry del cierre.
        // No usa el asiento (todavía no está a las 07:45). No pisa a $0 si hay venta Waitry/ERP.
        $diasAtrasZ = max(1, (int) config('gastronomia.regenerar_z_desde_proceso.dias_atras', 2));
        $schedule->command('gastronomia:regenerar-z-desde-proceso', [
            '--fecha-desde' => Carbon::today()->subDays($diasAtrasZ)->toDateString(),
            '--fecha-hasta' => Carbon::yesterday()->toDateString(),
            '--aplicar',
        ])
            ->dailyAt((string) config('gastronomia.regenerar_z_desde_proceso.hora', '07:45'))
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/regenerar-z-desde-proceso-schedule.log'))
            ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                && (bool) config('gastronomia.regenerar_z_desde_proceso.habilitado', true));

        // Auditoría mensual por medio de cobro (Z ↔ contabilizado, ERP sin ctamov): mes a la fecha, mail diario.
        // fecha-hasta = hoy − dias_atras (default 2): a las 09:15 el día de ayer aún no tiene asiento cerrado.
        $diasAtrasMedios = max(1, (int) config('gastronomia.auditoria_medios_mensual.dias_atras', 2));
        $fechaHastaMedios = Carbon::today()->subDays($diasAtrasMedios);
        $fechaDesdeMedios = $fechaHastaMedios->copy()->startOfMonth();
        $schedule->command('gastronomia:control-mensual-medios', [
            '--fecha-desde' => $fechaDesdeMedios->toDateString(),
            '--fecha-hasta' => $fechaHastaMedios->toDateString(),
            '--empresas' => implode(',', (array) config('gastronomia.auditoria_medios_mensual.empresas_ids', [1, 2, 3])),
            '--enviar-mail',
        ])
            ->dailyAt((string) config('gastronomia.auditoria_medios_mensual.hora', '09:15'))
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/auditoria-medios-mensual-schedule.log'))
            ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                && (bool) config('gastronomia.auditoria_medios_mensual.habilitada', true));

        foreach (CierreJornadaProcesoAutomaticoSupport::horariosPorEmpresa() as $empresaId => $horaCierre) {
            $schedule->command('gastronomia:cierre-jornada-waitry-automatico', [
                '--enviar-mail',
                '--empresa' => $empresaId,
            ])
                ->dailyAt($horaCierre)
                ->name('gastronomia-cierre-jornada-waitry-automatico-'.$empresaId)
                ->runInBackground()
                ->withoutOverlapping(240)
                ->appendOutputTo(storage_path('logs/cierre-jornada-waitry-automatico-schedule.log'))
                ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                    && ! EntornoEmpresaSupport::esCrown()
                    && (bool) config('gastronomia.cierre_jornada_automatico.habilitado', false));
        }

        $schedule->command('waitry:reintentar-sync-status-pos', ['--limite' => 50])
            ->everyMinute()
            ->runInBackground()
            ->withoutOverlapping(5)
            ->appendOutputTo(storage_path('logs/waitry-sync-status-pos-reintento.log'))
            ->when(fn () => (bool) config('waitry.habilitado', false));

        $intervaloMin = max(5, (int) config('contable_cierre.job_intervalo_minutos', 15));
        $schedule->command('contable:procesar-aperturas-periodo')
            ->cron('*/'.$intervaloMin.' * * * *')
            ->withoutOverlapping(10);

        $schedule->command('contable:procesar-cierres-periodo')
            ->cron('*/'.$intervaloMin.' * * * *')
            ->withoutOverlapping(10);

        $intervaloMailFacturas = max(1, (int) config('precarga_comprobante_mail.intervalo_minutos', 5));
        $schedule->command('compras:ingestar-facturas-mail')
            ->cron('*/'.$intervaloMailFacturas.' * * * *')
            ->withoutOverlapping(30)
            ->runInBackground()
            ->appendOutputTo(storage_path('logs/ingesta-facturas-mail-schedule.log'))
            ->when(fn () => (bool) config('precarga_comprobante_mail.habilitada', false));

        $intervaloBatchFacturas = max(1, (int) config('precarga_comprobante_batch_ia.intervalo_minutos', 5));
        $schedule->command('compras:ingestar-facturas-batch-ia')
            ->cron('*/'.$intervaloBatchFacturas.' * * * *')
            ->withoutOverlapping(30)
            ->runInBackground()
            ->appendOutputTo(storage_path('logs/ingesta-facturas-batch-ia-schedule.log'))
            ->when(fn () => (bool) config('precarga_comprobante_batch_ia.habilitada', false));

        $schedule->command('queue:verificar-pico')
            ->everyFiveMinutes()
            ->withoutOverlapping(4)
            ->when(fn () => (bool) config('queue.verificacion_pico.habilitada', true));

        $cadaReintentoCorreos = max(5, (int) config('queue.reintento_correos.cada_minutos', 10));
        $schedule->command('queue:reintentar-correos-fallidos')
            ->cron('*/'.$cadaReintentoCorreos.' * * * *')
            ->withoutOverlapping(8)
            ->appendOutputTo(storage_path('logs/queue-reintento-correos.log'))
            ->when(fn () => (bool) config('queue.reintento_correos.habilitado', true));

        $schedule->command('gastronomia:actualizar-costo-mensual-catalogo')
            ->dailyAt((string) config('gastronomia.costo_mensual_catalogo.hora', '07:00'))
            ->runInBackground()
            ->withoutOverlapping(240)
            ->appendOutputTo(storage_path('logs/costo-mensual-catalogo-schedule.log'))
            ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                && (bool) config('gastronomia.costo_mensual_catalogo.habilitado', true));

        // Cierre de mes: última pasada del costo catálogo (lista base+mes) tras la jornada.
        $schedule->command('gastronomia:actualizar-costo-mensual-catalogo')
            ->lastDayOfMonth((string) config('gastronomia.costo_mensual_catalogo.hora_ultimo_dia_mes', '23:30'))
            ->runInBackground()
            ->withoutOverlapping(240)
            ->appendOutputTo(storage_path('logs/costo-mensual-catalogo-schedule.log'))
            ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                && (bool) config('gastronomia.costo_mensual_catalogo.habilitado', true));

        // Solicitudes de pago — sync Anita→ERP (faltantes + estados). Temporal mientras se pague en Anita.
        $schedule->command('solicitudpago:sincronizar-anita')
            ->dailyAt((string) config('solicitudpago.sync_anita.hora', '06:45'))
            ->runInBackground()
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/solicitudpago-sincronizar-anita-schedule.log'))
            // Ferli no tiene las tablas Anita de solicitudes de pago (solpagomae, concsolmae).
            ->when(fn () => ! EntornoEmpresaSupport::esFerli()
                && (bool) config('solicitudpago.sync_anita.habilitado', true));

        // Compensación cliente-proveedor — cola reintento Anita (CMP climov/promov/apl*).
        $schedule->command('compensacion:reintentar-sync-anita', ['--limite' => 50])
            ->everyFiveMinutes()
            ->runInBackground()
            ->withoutOverlapping(10)
            ->appendOutputTo(storage_path('logs/compensacion-reintentar-sync-anita.log'));

        // Solicitudes de pago — generación de hijas por cuota (Anita p-controlsolpm).
        // Gate: SOLICITUDPAGO_GENERAR_CUOTAS_HABILITADO.
        $horariosCuotasSp = config('solicitudpago.generar_cuotas.horarios', ['08:00', '14:00', '18:00']);
        if (! is_array($horariosCuotasSp) || $horariosCuotasSp === []) {
            $horariosCuotasSp = ['08:00', '14:00', '18:00'];
        }
        foreach ($horariosCuotasSp as $horaCuotaSp) {
            $horaCuotaSp = trim((string) $horaCuotaSp);
            if ($horaCuotaSp === '' || (EntornoEmpresaSupport::esFerli() && $horaCuotaSp === '08:00')) {
                continue;
            }
            $schedule->command('solicitudpago:generar-cuotas')
                ->dailyAt($horaCuotaSp)
                ->runInBackground()
                ->withoutOverlapping(60)
                ->appendOutputTo(storage_path('logs/solicitudpago-generar-cuotas-schedule.log'))
                ->when(fn () => (bool) config('solicitudpago.generar_cuotas.habilitado', false));
        }

        // flash.* / flash_crown.* distribución → Programador (cada pasada, gate AGG/Crown).
        // $schedule->command('flash:distribuir-reportes')->everyFifteenMinutes();
        // $schedule->command('flash-crown:distribuir-reportes')->everyFifteenMinutes();

        // El Bierzo 01:00: alta de pedidos Anita del día + pesada faltante.
        // No pisa cabecera/líneas de pedidos que ya están en el ERP (bonificaciones, reparto, etc.).
        $schedule->command('ventas:importar-pedido-anita --ejecutar --solo-nuevos')
            ->dailyAt((string) config('pedido.importar_anita_diaria.hora', '01:00'))
            ->runInBackground()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/pedido-importar-anita-diaria.log'))
            ->when(fn () => EntornoEmpresaSupport::esElBierzo()
                && (bool) config('pedido.importar_anita_diaria.habilitado', true));

        // El Bierzo: cada 30 min, pedidos nuevos + pesada si el ERP aún no la tiene (no pisa cabecera/reparto).
        $schedule->command('ventas:importar-pedido-anita --ejecutar --solo-nuevos')
            ->everyThirtyMinutes()
            ->between(
                (string) config('pedido.importar_anita_diaria.refresco_desde', '05:00'),
                (string) config('pedido.importar_anita_diaria.refresco_hasta', '18:00')
            )
            ->runInBackground()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/pedido-importar-anita-diaria.log'))
            ->when(fn () => EntornoEmpresaSupport::esElBierzo()
                && (bool) config('pedido.importar_anita_diaria.habilitado', true)
                && (bool) config('pedido.importar_anita_diaria.refresco_habilitado', true));

        $limiteRegrabarAnitaPedido = max(1, (int) config('facturacion.ANITA_PEDIDO_REGRABAR_LIMITE', 20));
        $schedule->command('ventas:regrabar-anita-pedido --ejecutar --limite='.$limiteRegrabarAnitaPedido)
            ->everyTenMinutes()
            ->runInBackground()
            ->withoutOverlapping(15)
            ->appendOutputTo(storage_path('logs/pedido-anita-regrabar.log'))
            ->when(fn () => EntornoEmpresaSupport::esElBierzo()
                && (bool) config('facturacion.ANITA_TRAS_RESPUESTA_PEDIDO', true)
                && (bool) config('facturacion.ANITA_PEDIDO_REGRABAR_HABILITADO', true));

        // El Bierzo: «Emite NC» prendido hace más de 24 h vuelve a No Emite (ERP + Anita).
        // No toca una habilitación reciente: el operador todavía puede emitir la nota.
        $schedule->command('ventas:caducar-emite-nc --ejecutar')
            ->everyTwoHours()
            ->runInBackground()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/ventas-caducar-emite-nc.log'))
            ->when(fn () => EntornoEmpresaSupport::esElBierzo());

        // El Bierzo: robot control Anita↔ERP de batch mails (kilos/NC/stkmov). Solo alerta interna.
        $schedule->command('ventas:control-batch-mails-anita-erp')
            ->dailyAt((string) config('pedido.batch_mails_anita_erp_control.hora', '23:30'))
            ->runInBackground()
            ->withoutOverlapping(60)
            ->appendOutputTo(storage_path('logs/batch-mails-anita-erp-control.log'))
            ->when(fn () => EntornoEmpresaSupport::esElBierzo()
                && (bool) config('pedido.batch_mails_anita_erp_control.habilitado', true));

        // El Bierzo: cada hora 09:00–01:00, altas sin impresión → reimprime en seteo del usuario.
        $schedule->command('ventas:control-impresion-pedidos-alta')
            ->hourly()
            ->unlessBetween(
                (string) config('pedido.control_impresion_alta.pausa_desde', '01:00'),
                (string) config('pedido.control_impresion_alta.pausa_hasta', '09:00')
            )
            ->runInBackground()
            ->withoutOverlapping(20)
            ->appendOutputTo(storage_path('logs/pedido-control-impresion-alta.log'))
            ->when(fn () => EntornoEmpresaSupport::esElBierzo()
                && (bool) config('pedido.control_impresion_alta.habilitado', true));

        // Flash AGG 14:30 de la jornada de ayer (cerrada). Omite empresa si un usuario ya la cargó.
        $schedule->command('flash:calcular-diario')
            ->dailyAt((string) config('caja.flash_calculo_diario.hora', '14:30'))
            ->runInBackground()
            ->withoutOverlapping(45)
            ->appendOutputTo(storage_path('logs/flash-calculo-diario-schedule.log'))
            ->when(fn () => EntornoEmpresaSupport::esAgg()
                && (bool) config('caja.flash_calculo_diario.habilitado', false));

        // Flash Crown: snapshot online de ayer (no pisa días validados).
        $schedule->command('flash-crown:calcular-diario')
            ->dailyAt((string) config('caja.flash_crown_calculo_diario.hora', '14:30'))
            ->runInBackground()
            ->withoutOverlapping(45)
            ->appendOutputTo(storage_path('logs/flash-crown-calculo-diario-schedule.log'))
            ->when(fn () => EntornoEmpresaSupport::esCrown()
                && (bool) config('caja.flash_crown_calculo_diario.habilitado', true));

        // Flash Crown: rellena huecos Anita (incl. CIP) en días no validados.
        $schedule->command('flash-crown:sanear-fallback-anita --ejecutar')
            ->dailyAt((string) config('caja.flash_crown_sanear_fallback_anita.hora', '16:00'))
            ->runInBackground()
            ->withoutOverlapping(60)
            ->appendOutputTo(storage_path('logs/flash-crown-sanear-fallback-anita-schedule.log'))
            ->when(fn () => EntornoEmpresaSupport::esCrown()
                && (bool) config('caja.flash_crown_sanear_fallback_anita.habilitado', true));

        // tesoreria_crown.avisos → Programador (solo Crown).
        // $schedule->command('tesoreria-crown:avisos --ejecutar --anita --mail')->dailyAt(...);

        $schedule->command('ventas:reenviar-impresion-pendiente --ejecutar')
            ->dailyAt((string) config('impresion_comprobante.cron_hora', '06:20'))
            ->runInBackground()
            ->withoutOverlapping(20)
            ->appendOutputTo(storage_path('logs/impresion-comprobante-reintento.log'));

        // ventas:verificar-impresion-nas → avisos:despachar-programados (ventas.impresion_nas, El Bierzo 16:00).

        // Ferli: Tiendanube — health del token (no se renueva solo) + sync pedidos.
        $schedule->command('tiendanube:verificar-api --forzar')
            ->hourly()
            ->runInBackground()
            ->withoutOverlapping(10)
            ->appendOutputTo(storage_path('logs/tiendanube-health.log'))
            ->when(fn () => EntornoEmpresaSupport::esFerli()
                && (bool) config('tiendanube.health_cron_habilitado', true));

        // Ferli, solo Caballito: TXT del shopping por correo. La hora sale de Parámetros Facturación Local.
        $schedule->command('facturacion-local:exportar-shopping-caballito')
            ->dailyAt(FacturacionLocalShoppingCaballitoSupport::hora())
            ->runInBackground()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/facturacion-local-shopping-caballito.log'))
            ->when(fn () => EntornoEmpresaSupport::esFerli()
                && FacturacionLocalShoppingCaballitoSupport::habilitado());

        $schedule->command('tiendanube:sincronizar-pedidos')
            ->everyTwoHours()
            ->between('07:00', '23:00')
            ->runInBackground()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/tiendanube-sync.log'))
            ->when(fn () => EntornoEmpresaSupport::esFerli()
                && (bool) config('tiendanube.sync_cron_habilitado', true));

        $schedule->command('mercadolibre:sincronizar-pedidos')
            ->everyTwoHours()
            ->between('07:00', '23:00')
            ->runInBackground()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/mercadolibre-sync.log'))
            ->when(fn () => EntornoEmpresaSupport::esFerli()
                && (bool) config('mercadolibre.sync_cron_habilitado', true));

        // Una vez por día hábil, desde la hora configurada. Si ese minuto se pierde, reintenta
        // el resto del día. Sábados, domingos y feriados no disparan.
        $schedule->command('tiendanube:subir-stock')
            ->everyMinute()
            ->runInBackground()
            ->withoutOverlapping(180)
            ->appendOutputTo(storage_path('logs/tiendanube-stock-subida.log'))
            ->when(fn () => TiendanubeStockCatalogoSupport::debeDispararCron());

        // Certificado HTTPS: aviso si vence, si Certbot falló o si se renovó.
        $schedule->command('https:avisar-certificado')
            ->dailyAt('08:15')
            ->withoutOverlapping(15)
            ->when(fn () => EntornoEmpresaSupport::esElBierzo()
                && (bool) config('https_certificado.aviso_habilitado', false));
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
