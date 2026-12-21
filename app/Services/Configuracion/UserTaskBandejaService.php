<?php

namespace App\Services\Configuracion;

use App\Models\Configuracion\UserTask;
use App\Models\Contable\Asiento;
use App\Models\Seguridad\IngresoProveedor;
use App\Models\Stock\Prestamo;
use App\Models\Stock\Transferencia_Mercaderia;
use App\Models\Sueldos\Solicitud_Prenda_Sueldos;
use App\Support\Configuracion\AprobacionDetalleContenidoSupport;
use App\Services\Contable\AsientoAprobacionService;
use App\Services\Stock\PrestamoService;
use App\Services\Stock\TransferenciaMercaderiaService;
use App\Services\Sueldos\SolicitudPrendaService;
use App\Support\Seguridad\IngresoProveedorEstados;
use App\Support\Seguridad\IngresoProveedorVisibilidadSupport;
use App\Support\Stock\TransferenciaBienUsoSupport;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Agrega pendientes de varias fuentes en Mis aprobaciones.
 * No persiste user_task: solo lee y normaliza DTOs; las acciones siguen en cada dominio.
 *
 * Fuente articulo: entra vía tipocomprobante AR en movimientos de árbol
 * (MisAprobacionesArbolService), opt-in ARTICULO_APROBACION_ALTA.
 * Canales de seguridad: config('arbolaprobacion.canales').
 */
class UserTaskBandejaService
{
    public const FUENTE_ARBOL = 'arbol';

    public const FUENTE_INDUMENTARIA = 'indumentaria';

    public const FUENTE_SALIDA_BIENES = 'salida_bienes';

    public const FUENTE_ASIENTO = 'asiento';

    public const FUENTE_TRANSFERENCIA = 'transferencia';

    public const FUENTE_INGRESO_PROVEEDOR = 'ingreso_proveedor';

    public const FUENTE_DIFCAMBIO_FACTURA = 'difcambio_factura';

    public const FUENTE_ANTICIPO_DESVIO_FACTURA = 'anticipo_desvio_factura';

    private const CACHE_COUNT_TTL_SECONDS = 20;

    /** @var array<string, string> */
    public const FUENTES = [
        self::FUENTE_ARBOL => 'Árbol de aprobación',
        self::FUENTE_INDUMENTARIA => 'Indumentaria',
        self::FUENTE_SALIDA_BIENES => 'Salida de bienes',
        self::FUENTE_ASIENTO => 'Asientos contables',
        self::FUENTE_TRANSFERENCIA => 'Transferencias',
        self::FUENTE_INGRESO_PROVEEDOR => 'Ingreso proveedor',
        self::FUENTE_DIFCAMBIO_FACTURA => 'Diferencia de cambio en factura',
        self::FUENTE_ANTICIPO_DESVIO_FACTURA => 'Desvío de anticipo en factura',
    ];

    /** @var list<string>|null */
    private ?array $permisosOverride = null;

    public function __construct(
        private MisAprobacionesArbolService $arbolBandeja,
        private SolicitudPrendaService $solicitudPrendaService,
        private PrestamoService $prestamoService,
        private AsientoAprobacionService $asientoAprobacionService,
        private TransferenciaMercaderiaService $transferenciaService,
    ) {}

    public function puedeAcceder(): bool
    {
        return $this->fuentesDisponibles() !== [];
    }

    /**
     * @return list<string>
     */
    public function fuentesDisponibles(): array
    {
        return $this->fuentesDesdePermisos(null, (int) (auth()->id() ?? 0));
    }

    /**
     * Lista como si el usuario estuviera logueado (para digest / jobs).
     *
     * @param  array{fuente?: string|null, tipo?: string|null}  $filtros
     * @return Collection<int, array<string, mixed>>
     */
    public function listarPendientesParaUsuario(int $usuarioId, array $filtros = []): Collection
    {
        $this->permisosOverride = $this->cargarPermisosUsuario($usuarioId);
        try {
            return $this->listarPendientes($usuarioId, $filtros);
        } finally {
            $this->permisosOverride = null;
        }
    }

    public function contarPendientesParaUsuario(int $usuarioId): int
    {
        return $this->listarPendientesParaUsuario($usuarioId)->count();
    }

    /**
     * @return list<int>
     */
    public function usuarioIdsCandidatosDigest(): array
    {
        $ids = collect();

        $nombrePendiente = \App\Models\Configuracion\Arbolaprobacion_Movimiento::$enumEstado[
            array_search('P', array_column(\App\Models\Configuracion\Arbolaprobacion_Movimiento::$enumEstado, 'valor'))
        ]['nombre'];

        $ids = $ids->merge(
            \App\Models\Configuracion\Arbolaprobacion_Movimiento::query()
                ->where('estado', $nombrePendiente)
                ->whereNotNull('destinatariousuario_id')
                ->distinct()
                ->pluck('destinatariousuario_id')
        );

        $ids = $ids->merge(
            Transferencia_Mercaderia::query()
                ->where('estado', \App\Support\Stock\TransferenciaMercaderiaEstados::PENDIENTE_RECEPCION)
                ->whereNotNull('usuario_destino_id')
                ->distinct()
                ->pluck('usuario_destino_id')
        );

        $ids = $ids->merge(
            Prestamo::query()
                ->where('estado', Prestamo::ESTADO_PENDIENTE_APROBACION)
                ->whereNotNull('destinatario_usuario_id')
                ->distinct()
                ->pluck('destinatario_usuario_id')
        );

        if (Solicitud_Prenda_Sueldos::query()->where('estado', Solicitud_Prenda_Sueldos::PENDIENTE)->exists()) {
            $ids = $ids->merge($this->usuarioIdsConPermiso('aprobar-solicitud-indumentaria'));
        }
        if (Asiento::query()->where('estado_aprobacion', Asiento::ESTADO_APROBACION_PENDIENTE)->exists()) {
            $ids = $ids->merge($this->usuarioIdsConPermiso('listar-aprobacion-asiento'));
        }
        if (IngresoProveedor::query()->where('estado', IngresoProveedorEstados::PENDIENTE)->exists()) {
            $ids = $ids->merge($this->usuarioIdsConPermiso('autorizar-ingreso-proveedor'));
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('comprobante_proveedor_difcambio')
            && \App\Models\Compras\Comprobante_Proveedor_Difcambio::query()
                ->where('estado', \App\Models\Compras\Comprobante_Proveedor_Difcambio::ESTADO_PENDIENTE)
                ->exists()
        ) {
            $ids = $ids->merge(
                \App\Support\Compras\ComprobanteProveedorDiferenciaCambioSupport::idsDestinatarios()
            );
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('comprobante_proveedor_anticipo_desvio')
            && \App\Models\Compras\Comprobante_Proveedor_Anticipo_Desvio::query()
                ->where('estado', \App\Models\Compras\Comprobante_Proveedor_Anticipo_Desvio::ESTADO_PENDIENTE)
                ->exists()
        ) {
            $ids = $ids->merge(
                \App\Support\Compras\ComprobanteProveedorAnticipoPctSupport::idsDestinatarios()
            );
        }
        if (Transferencia_Mercaderia::query()
            ->where('estado', \App\Support\Stock\TransferenciaMercaderiaEstados::PENDIENTE_RECEPCION)
            ->exists()
        ) {
            $ids = $ids->merge($this->usuarioIdsConPermiso('aprobar-transferencia-mercaderia'));
            $ids = $ids->merge($this->usuarioIdsConPermiso('listar-transferencias-pendientes'));
        }
        if (Prestamo::query()->where('estado', Prestamo::ESTADO_PENDIENTE_APROBACION)->exists()) {
            $ids = $ids->merge($this->usuarioIdsConPermiso('aprobar-recepcion-salida-bienes'));
        }

        return $ids->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values()->all();
    }

    /**
     * Detalle para el drawer de la bandeja.
     *
     * @return array<string, mixed>
     */
    public function detalle(string $fuente, int $id, int $usuarioId): array
    {
        $item = $this->listarPendientes($usuarioId, ['fuente' => $fuente])
            ->first(function (array $row) use ($id, $fuente) {
                if ($fuente === self::FUENTE_ARBOL) {
                    return (int) ($row['movimiento_id'] ?? 0) === $id;
                }

                return (int) ($row['comprobante_id'] ?? 0) === $id;
            });

        if (! $item) {
            throw new \RuntimeException('Pendiente no encontrado o no te corresponde.');
        }

        $campos = [
            ['label' => 'Fuente', 'valor' => (string) ($item['fuente_label'] ?? '')],
            ['label' => 'Tipo', 'valor' => trim(($item['tipo'] ?? '').' · '.($item['etiqueta_tipo'] ?? ''))],
            ['label' => 'Documento', 'valor' => (string) ($item['numero'] ?? '')],
            ['label' => 'Referencia', 'valor' => '#'.(int) ($item['comprobante_id'] ?? 0)],
        ];
        if (! empty($item['subtitulo'])) {
            $campos[] = ['label' => 'Detalle', 'valor' => (string) $item['subtitulo']];
        }
        if (! empty($item['proveedor'])) {
            $campos[] = ['label' => 'Proveedor', 'valor' => (string) $item['proveedor']];
        }
        if (! empty($item['concepto'])) {
            $campos[] = ['label' => 'Concepto', 'valor' => (string) $item['concepto']];
        }
        if (! empty($item['detalle'])) {
            $campos[] = ['label' => 'Detalle', 'valor' => (string) $item['detalle']];
        }
        if (($item['monto'] ?? 0) > 0) {
            $campos[] = [
                'label' => 'Monto',
                'valor' => number_format((float) $item['monto'], 2, ',', '.')
                    .' '.($item['moneda_abrev'] ?? ''),
            ];
        }
        if (($item['nivel'] ?? 0) > 0) {
            $campos[] = ['label' => 'Nivel', 'valor' => (string) $item['nivel']];
        }
        if (! empty($item['fecha_envio'])) {
            $campos[] = [
                'label' => 'Desde',
                'valor' => Carbon::parse($item['fecha_envio'])->format('d/m/Y H:i'),
            ];
        }
        if (($item['dias_pendiente'] ?? 0) > 0) {
            $campos[] = ['label' => 'Antigüedad', 'valor' => (int) $item['dias_pendiente'].' día(s)'];
        }
        if (! empty($item['sla_label'])) {
            $campos[] = ['label' => 'SLA', 'valor' => (string) $item['sla_label']];
        }
        if (! empty($item['reemplazo_de'])) {
            $campos[] = ['label' => 'Delegación', 'valor' => 'Actuás en reemplazo de '.$item['reemplazo_de']];
        }
        if (! empty($item['aviso_bloqueo'])) {
            $campos[] = ['label' => 'Bloqueo', 'valor' => (string) $item['aviso_bloqueo']];
        }

        $historial = $this->historialFuente($fuente, (int) ($item['comprobante_id'] ?? $id), $item);
        $contenido = $this->contenidoDetalle($fuente, $item);

        return [
            'item' => $item,
            'campos' => $campos,
            'contenido' => $contenido,
            'historial' => $historial,
            'banner_reemplazo' => ! empty($item['reemplazo_de'])
                ? 'Estás actuando por reemplazo de '.$item['reemplazo_de']
                : null,
            'aviso_bloqueo' => $item['aviso_bloqueo'] ?? null,
            'sla_label' => $item['sla_label'] ?? null,
            'sla_estado' => $item['sla_estado'] ?? null,
            'url_ver' => $item['url_ver'] ?? null,
            'url_erp' => $item['url_erp'] ?? null,
            'etiqueta_erp' => $item['etiqueta_erp'] ?? null,
            'url_aprobar' => $item['url_aprobar'] ?? null,
            'url_rechazar' => $item['url_rechazar'] ?? null,
            'url_pasar_compras' => $item['url_pasar_compras'] ?? null,
            'puede_aprobar' => ! empty($item['puede_aprobar']),
            'puede_pasar_compras' => ! empty($item['puede_pasar_compras']),
            'aviso_bloqueo' => $item['aviso_bloqueo'] ?? null,
        ];
    }

    /**
     * Contenido del comprobante (cabecera útil + renglones) para el panel.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function contenidoDetalle(string $fuente, array $item): ?array
    {
        $comprobanteId = (int) ($item['comprobante_id'] ?? 0);

        try {
            return match ($fuente) {
                self::FUENTE_ARBOL => $this->contenidoArbol($item),
                self::FUENTE_ASIENTO => AprobacionDetalleContenidoSupport::desdeAsiento(
                    $comprobanteId > 0 ? Asiento::query()->find($comprobanteId) : null
                ),
                self::FUENTE_TRANSFERENCIA => AprobacionDetalleContenidoSupport::desdeTransferencia(
                    $comprobanteId > 0 ? Transferencia_Mercaderia::query()->find($comprobanteId) : null
                ),
                self::FUENTE_INDUMENTARIA => AprobacionDetalleContenidoSupport::desdeIndumentaria(
                    $comprobanteId > 0 ? Solicitud_Prenda_Sueldos::query()->find($comprobanteId) : null
                ),
                self::FUENTE_SALIDA_BIENES => AprobacionDetalleContenidoSupport::desdePrestamo(
                    $comprobanteId > 0 ? Prestamo::query()->find($comprobanteId) : null
                ),
                self::FUENTE_DIFCAMBIO_FACTURA => $this->contenidoDifcambioFactura($comprobanteId),
                self::FUENTE_ANTICIPO_DESVIO_FACTURA => $this->contenidoAnticipoDesvioFactura($comprobanteId),
                default => null,
            };
        } catch (\Throwable $e) {
            \Log::warning('mis_aprobaciones_detalle_contenido', [
                'fuente' => $fuente,
                'comprobante_id' => $comprobanteId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function contenidoArbol(array $item): ?array
    {
        $tipo = strtoupper(trim((string) ($item['tipo'] ?? '')));
        $comprobanteId = (int) ($item['comprobante_id'] ?? 0);
        if ($tipo === '' || $comprobanteId <= 0) {
            return null;
        }

        $documento = app(ArbolaprobacionService::class)->cargarDocumentoArbol($tipo, $comprobanteId);
        if (! $documento) {
            return null;
        }

        return AprobacionDetalleContenidoSupport::desdeArbol($tipo, $documento);
    }

    /**
     * @param  list<string>|null  $slugs
     * @return list<string>
     */
    private function fuentesDesdePermisos(?array $slugs, ?int $usuarioId = null): array
    {
        $out = [];
        if ($this->puedeSlug('aprobar-mis-aprobaciones-arbol', $slugs)) {
            $out[] = self::FUENTE_ARBOL;
        }
        if ($this->puedeSlug('aprobar-solicitud-indumentaria', $slugs)) {
            $out[] = self::FUENTE_INDUMENTARIA;
        }
        if ($this->puedeSlug('aprobar-recepcion-salida-bienes', $slugs)) {
            $out[] = self::FUENTE_SALIDA_BIENES;
        }
        if ($this->puedeSlug('listar-aprobacion-asiento', $slugs)) {
            $out[] = self::FUENTE_ASIENTO;
        }
        if ($this->puedeSlug('aprobar-transferencia-mercaderia', $slugs)
            || $this->puedeSlug('listar-transferencias-pendientes', $slugs)
        ) {
            $out[] = self::FUENTE_TRANSFERENCIA;
        }
        if ($this->puedeSlug('autorizar-ingreso-proveedor', $slugs)) {
            $out[] = self::FUENTE_INGRESO_PROVEEDOR;
        }
        $uid = $usuarioId ?? (int) (auth()->id() ?? 0);
        if (\App\Support\Compras\ComprobanteProveedorDiferenciaCambioSupport::esDestinatario($uid)) {
            $out[] = self::FUENTE_DIFCAMBIO_FACTURA;
        }
        if (\App\Support\Compras\ComprobanteProveedorAnticipoPctSupport::esDestinatario($uid)) {
            $out[] = self::FUENTE_ANTICIPO_DESVIO_FACTURA;
        }

        return $out;
    }

    /**
     * @param  list<string>|null  $slugs
     */
    private function puedeSlug(string $slug, ?array $slugs = null): bool
    {
        $pool = $slugs ?? $this->permisosOverride;
        if ($pool !== null) {
            return in_array($slug, $pool, true);
        }

        return can($slug, false);
    }

    /**
     * @return list<string>
     */
    private function cargarPermisosUsuario(int $usuarioId): array
    {
        $usuario = \App\Models\Seguridad\Usuario::query()->with('roles:id,nombre')->find($usuarioId);
        if (! $usuario) {
            return [];
        }
        foreach ($usuario->roles as $rol) {
            if (strtolower((string) $rol->nombre) === 'administrador') {
                return array_values(array_unique(array_merge(
                    [
                        'aprobar-mis-aprobaciones-arbol',
                        'aprobar-solicitud-indumentaria',
                        'aprobar-recepcion-salida-bienes',
                        'rechazar-recepcion-salida-bienes',
                        'listar-aprobacion-asiento',
                        'aprobar-asiento-pendiente',
                        'rechazar-asiento-pendiente',
                        'aprobar-transferencia-mercaderia',
                        'listar-transferencias-pendientes',
                        'autorizar-ingreso-proveedor',
                    ],
                    []
                )));
            }
        }

        $slugs = [];
        foreach ($usuario->roles as $rol) {
            $rolId = (int) $rol->id;
            $slugs = array_merge($slugs, \App\Support\Cache\PermisoCacheSupport::rememberSlugsPorRol(
                $rolId,
                function () use ($rolId) {
                    return \App\Models\Admin\Permiso::whereHas('roles', function ($query) use ($rolId) {
                        $query->where('rol.id', $rolId);
                    })->get()->pluck('slug')->toArray();
                }
            ));
        }

        return array_values(array_unique($slugs));
    }

    /**
     * @return list<int>
     */
    private function usuarioIdsConPermiso(string $slug): array
    {
        $permisoId = (int) (\Illuminate\Support\Facades\DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
        if ($permisoId <= 0) {
            return [];
        }
        $rolIds = \Illuminate\Support\Facades\DB::table('permiso_rol')->where('permiso_id', $permisoId)->pluck('rol_id');
        if ($rolIds->isEmpty()) {
            return [];
        }

        return \Illuminate\Support\Facades\DB::table('usuario_rol')
            ->whereIn('rol_id', $rolIds)
            ->distinct()
            ->pluck('usuario_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<array{fecha: string, texto: string, canal?: string|null, usuario?: string|null, estado?: string|null}>
     */
    private function historialFuente(string $fuente, int $comprobanteId, array $item): array
    {
        if ($fuente === self::FUENTE_INDUMENTARIA && $comprobanteId > 0) {
            return \App\Models\Sueldos\Solicitud_Prenda_Aprobacion_Sueldos::query()
                ->with('usuario:id,nombre')
                ->where('solicitud_id', $comprobanteId)
                ->orderByDesc('id')
                ->limit(10)
                ->get()
                ->map(function ($m) {
                    $quien = optional($m->usuario)->nombre ?? 'Usuario';
                    $accion = (string) ($m->accion ?? '');
                    $fecha = $m->fecha ? Carbon::parse($m->fecha)->format('d/m/Y H:i') : '';
                    $canal = $this->detectarCanalObservacion((string) ($m->observacion ?? ''));

                    return [
                        'fecha' => $fecha,
                        'usuario' => $quien,
                        'estado' => $accion,
                        'canal' => $canal,
                        'texto' => trim($accion.' · '.$quien
                            .($canal ? ' · '.$canal : '')
                            .($m->observacion ? ' — '.$this->limpiarTagCanal((string) $m->observacion) : '')),
                    ];
                })
                ->all();
        }

        if ($fuente === self::FUENTE_ARBOL && ! empty($item['movimiento_id'])) {
            $mov = \App\Models\Configuracion\Arbolaprobacion_Movimiento::query()->find((int) $item['movimiento_id']);
            if ($mov) {
                $ref = $this->arbolBandeja->referenciaMovimiento($mov);
                $q = \App\Models\Configuracion\Arbolaprobacion_Movimiento::query()
                    ->with('destinatariousuarios:id,nombre')
                    ->orderByDesc('id')
                    ->limit(12);
                if (($ref['tipo'] ?? '') === 'RE') {
                    $q->where('requisicion_id', $ref['comprobante_id']);
                } elseif (($ref['tipo'] ?? '') === 'OC') {
                    $q->where('ordencompra_id', $ref['comprobante_id']);
                } elseif (($ref['tipo'] ?? '') === 'SP') {
                    $q->where('solicitudpago_id', $ref['comprobante_id']);
                } elseif (($ref['tipo'] ?? '') === 'OV') {
                    $q->where('ordenventa_id', $ref['comprobante_id']);
                } elseif (($ref['tipo'] ?? '') === 'PE') {
                    $q->where('pedido_id', $ref['comprobante_id']);
                } elseif (($ref['tipo'] ?? '') === 'RS') {
                    $q->where('requisicion_sala_id', $ref['comprobante_id']);
                } elseif (($ref['tipo'] ?? '') === 'PP') {
                    $q->where('propuesta_pago_id', $ref['comprobante_id']);
                } else {
                    return [];
                }

                return $q->get()->map(function ($m) {
                    $cuando = $m->fechaproceso ?: $m->fechaenvio;
                    $fecha = $cuando ? Carbon::parse($cuando)->format('d/m/Y H:i') : '';
                    $quien = optional($m->destinatariousuarios)->nombre
                        ?? ('Usuario #'.(int) ($m->destinatariousuario_id ?? 0));
                    $estado = (string) ($m->estado ?? '');
                    $obs = (string) ($m->observacion ?? '');
                    $canal = $this->detectarCanalObservacion($obs);
                    $obsLimpia = $this->limpiarTagCanal($obs);
                    $partes = [
                        $estado,
                        'nivel '.(int) ($m->nro_nivel ?? $m->nivel ?? 0),
                        $quien,
                    ];
                    if ($canal) {
                        $partes[] = $canal;
                    }
                    if ($obsLimpia !== '' && ! str_starts_with($obsLimpia, 'Reasignado por reemplazo')) {
                        $partes[] = $obsLimpia;
                    }

                    return [
                        'fecha' => $fecha,
                        'usuario' => $quien,
                        'estado' => $estado,
                        'canal' => $canal,
                        'texto' => implode(' · ', array_filter($partes)),
                    ];
                })->all();
            }
        }

        return [];
    }

    private function detectarCanalObservacion(string $obs): ?string
    {
        if (str_contains($obs, '[vía bandeja]')) {
            return 'Bandeja';
        }
        if (str_contains($obs, '[vía enlace]') || str_contains($obs, '[vía mail]')) {
            return 'Mail / enlace';
        }
        if (str_contains($obs, '[vía sesión]')) {
            return 'Sesión';
        }

        return null;
    }

    private function limpiarTagCanal(string $obs): string
    {
        return trim(preg_replace('/\s*·?\s*\[vía [^\]]+\]/u', '', $obs) ?? $obs);
    }

    public function contarPendientes(int $usuarioId): int
    {
        if ($usuarioId <= 0) {
            return 0;
        }

        return (int) Cache::remember(
            $this->cacheKeyContador($usuarioId),
            self::CACHE_COUNT_TTL_SECONDS,
            fn () => $this->listarPendientes($usuarioId)->count()
        );
    }

    public function invalidarContador(?int $usuarioId = null): void
    {
        $usuarioId = $usuarioId ?? (int) (auth()->id() ?? 0);
        if ($usuarioId > 0) {
            Cache::forget($this->cacheKeyContador($usuarioId));
        }
    }

    /**
     * @param  array{fuente?: string|null, tipo?: string|null, q?: string|null, urgencia?: string|null, reemplazo?: bool|null, dias_min?: int|null, monto_min?: float|null}  $filtros
     * @return Collection<int, array<string, mixed>>
     */
    public function listarPendientes(int $usuarioId, array $filtros = []): Collection
    {
        if ($usuarioId <= 0) {
            return collect();
        }

        // Flag premium: leer índice user_task (pantalla SLA o env).
        if (\App\Support\Configuracion\UserTaskConfigSupport::bandejaDesdeTabla()
            && empty($filtros['forzar_vivo'])
            && \Illuminate\Support\Facades\Schema::hasTable('user_task')
        ) {
            return $this->listarPendientesDesdeTabla($usuarioId, $filtros);
        }

        $fuenteFiltro = strtolower(trim((string) ($filtros['fuente'] ?? '')));
        $tipoFiltro = strtoupper(trim((string) ($filtros['tipo'] ?? '')));
        $q = mb_strtolower(trim((string) ($filtros['q'] ?? '')));
        $urgenciaFiltro = strtolower(trim((string) ($filtros['urgencia'] ?? '')));
        $soloReemplazo = ! empty($filtros['reemplazo']);
        $diasMin = max(0, (int) ($filtros['dias_min'] ?? 0));
        $montoMin = max(0.0, (float) ($filtros['monto_min'] ?? 0));
        $fuentes = $this->fuentesDesdePermisos($this->permisosOverride, $usuarioId);

        $items = collect();

        if (in_array(self::FUENTE_ARBOL, $fuentes, true)
            && ($fuenteFiltro === '' || $fuenteFiltro === self::FUENTE_ARBOL)
        ) {
            $items = $items->merge(
                $this->arbolBandeja->listarPendientes($usuarioId, ['tipo' => $tipoFiltro !== '' ? $tipoFiltro : null])
                    ->map(fn (array $row) => $this->normalizarArbol($row))
            );
        }

        // tipo (RE/OC/…) solo aplica al árbol
        if ($tipoFiltro === '') {
            if (in_array(self::FUENTE_INDUMENTARIA, $fuentes, true)
                && ($fuenteFiltro === '' || $fuenteFiltro === self::FUENTE_INDUMENTARIA)
            ) {
                $items = $items->merge($this->listarIndumentaria($usuarioId));
            }

            if (in_array(self::FUENTE_SALIDA_BIENES, $fuentes, true)
                && ($fuenteFiltro === '' || $fuenteFiltro === self::FUENTE_SALIDA_BIENES)
            ) {
                $items = $items->merge($this->listarSalidaBienes($usuarioId));
            }

            if (in_array(self::FUENTE_ASIENTO, $fuentes, true)
                && ($fuenteFiltro === '' || $fuenteFiltro === self::FUENTE_ASIENTO)
            ) {
                $items = $items->merge($this->listarAsientos());
            }

            if (in_array(self::FUENTE_TRANSFERENCIA, $fuentes, true)
                && ($fuenteFiltro === '' || $fuenteFiltro === self::FUENTE_TRANSFERENCIA)
            ) {
                $items = $items->merge($this->listarTransferencias($usuarioId));
            }

            if (in_array(self::FUENTE_INGRESO_PROVEEDOR, $fuentes, true)
                && ($fuenteFiltro === '' || $fuenteFiltro === self::FUENTE_INGRESO_PROVEEDOR)
            ) {
                $items = $items->merge($this->listarIngresoProveedor($usuarioId));
            }

            if (in_array(self::FUENTE_DIFCAMBIO_FACTURA, $fuentes, true)
                && ($fuenteFiltro === '' || $fuenteFiltro === self::FUENTE_DIFCAMBIO_FACTURA)
            ) {
                $items = $items->merge($this->listarDifcambioFactura());
            }

            if (in_array(self::FUENTE_ANTICIPO_DESVIO_FACTURA, $fuentes, true)
                && ($fuenteFiltro === '' || $fuenteFiltro === self::FUENTE_ANTICIPO_DESVIO_FACTURA)
            ) {
                $items = $items->merge($this->listarAnticipoDesvioFactura());
            }
        }

        if ($q !== '') {
            $items = $items->filter(function (array $row) use ($q) {
                $haystack = mb_strtolower(trim(implode(' ', [
                    $row['numero'] ?? '',
                    $row['tipo'] ?? '',
                    $row['etiqueta_tipo'] ?? '',
                    $row['subtitulo'] ?? '',
                    $row['proveedor'] ?? '',
                    $row['concepto'] ?? '',
                    $row['detalle'] ?? '',
                    $row['fuente_label'] ?? '',
                    $row['reemplazo_de'] ?? '',
                    (string) ($row['comprobante_id'] ?? ''),
                    (string) ($row['monto'] ?? ''),
                ])));

                return $haystack !== '' && str_contains($haystack, $q);
            })->values();
        }

        if ($urgenciaFiltro !== '') {
            $items = $items->filter(function (array $row) use ($urgenciaFiltro) {
                if ($urgenciaFiltro === 'vencido') {
                    return ($row['sla_estado'] ?? '') === 'vencido'
                        || ($row['urgencia'] ?? '') === 'urgente';
                }

                return ($row['urgencia'] ?? 'normal') === $urgenciaFiltro
                    || ($row['sla_estado'] ?? '') === $urgenciaFiltro;
            })->values();
        }

        if ($soloReemplazo) {
            $items = $items->filter(fn (array $row) => ! empty($row['es_reemplazo']))->values();
        }

        if ($diasMin > 0) {
            $items = $items->filter(fn (array $row) => (int) ($row['dias_pendiente'] ?? 0) >= $diasMin)->values();
        }

        if ($montoMin > 0) {
            $items = $items->filter(fn (array $row) => (float) ($row['monto'] ?? 0) >= $montoMin)->values();
        }

        return $items
            ->sortByDesc(fn (array $row) => (int) ($row['sort_ts'] ?? 0))
            ->values();
    }

    /**
     * Resumen liviano de la cola (analytics personal).
     *
     * @param  Collection<int, array<string, mixed>>  $items
     * @return array{
     *   total: int,
     *   monto_total: float,
     *   reemplazos: int,
     *   aging: array{fresco: int, medio: int, viejo: int},
     *   por_fuente: list<array{codigo: string, nombre: string, total: int}>
     * }
     */
    public function resumirCola(Collection $items): array
    {
        $porFuente = [];
        foreach ($items as $row) {
            $codigo = (string) ($row['fuente'] ?? 'otro');
            if (! isset($porFuente[$codigo])) {
                $porFuente[$codigo] = [
                    'codigo' => $codigo,
                    'nombre' => (string) ($row['fuente_label'] ?? self::FUENTES[$codigo] ?? $codigo),
                    'total' => 0,
                ];
            }
            $porFuente[$codigo]['total']++;
        }

        usort($porFuente, fn ($a, $b) => $b['total'] <=> $a['total']);

        return [
            'total' => $items->count(),
            'monto_total' => round((float) $items->sum(fn (array $r) => (float) ($r['monto'] ?? 0)), 2),
            'reemplazos' => $items->where('es_reemplazo', true)->count(),
            'aging' => [
                'fresco' => $items->filter(fn (array $r) => (int) ($r['dias_pendiente'] ?? 0) <= 1)->count(),
                'medio' => $items->filter(function (array $r) {
                    $d = (int) ($r['dias_pendiente'] ?? 0);

                    return $d >= 2 && $d <= 4;
                })->count(),
                'viejo' => $items->filter(fn (array $r) => (int) ($r['dias_pendiente'] ?? 0) >= 5)->count(),
            ],
            'por_fuente' => array_values($porFuente),
        ];
    }

    private function cacheKeyContador(int $usuarioId): string
    {
        return 'mis_aprobaciones_count_'.$usuarioId;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizarArbol(array $row): array
    {
        $fecha = $row['fecha_envio'] ?? null;
        $sortTs = $fecha ? Carbon::parse($fecha)->getTimestamp() : (int) ($row['movimiento_id'] ?? 0);

        $movimientoId = (int) ($row['movimiento_id'] ?? 0);

        return array_merge($row, [
            'fuente' => self::FUENTE_ARBOL,
            'fuente_label' => self::FUENTES[self::FUENTE_ARBOL],
            'task_key' => $movimientoId > 0
                ? 'arbol:'.$movimientoId
                : 'arbol:rs:'.(int) ($row['comprobante_id'] ?? 0),
            'sort_ts' => $sortTs,
            'acciones_inline' => true,
            'muestra_reenviar' => ! empty($row['puede_aprobar']) && empty($row['sin_movimiento']),
            'muestra_descartar' => empty($row['documento_existe']),
            'url_detalle' => url('mis-aprobaciones/detalle/arbol/'.(int) ($row['movimiento_id'] ?? 0)),
            'es_reemplazo' => ! empty($row['reemplazo_de']),
            'sla_label' => $row['sla_label'] ?? null,
            'sla_estado' => $row['sla_estado'] ?? ($row['urgencia'] ?? 'normal'),
        ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function listarIndumentaria(int $usuarioId): Collection
    {
        return $this->solicitudPrendaService->bandejaPendientesDe($usuarioId)->map(function (Solicitud_Prenda_Sueldos $s) {
            $fecha = $s->fecha ? Carbon::parse($s->fecha)->startOfDay() : ($s->created_at ? Carbon::parse($s->created_at) : Carbon::now());
            $dias = max(0, $fecha->diffInDays(Carbon::now()->startOfDay()));
            $empleado = trim((string) (optional($s->empleado)->nombre ?? ''));
            $legajo = optional($s->empleado)->legajo;
            $sla = $this->slaGenerico($dias, $fecha);

            return [
                'fuente' => self::FUENTE_INDUMENTARIA,
                'fuente_label' => self::FUENTES[self::FUENTE_INDUMENTARIA],
                'task_key' => 'indumentaria:'.$s->id,
                'tipo' => 'IN',
                'etiqueta_tipo' => 'Indumentaria',
                'numero' => 'Solicitud #'.$s->id,
                'comprobante_id' => (int) $s->id,
                'nivel' => (int) $s->nivel_actual,
                'monto' => 0,
                'moneda_abrev' => '',
                'fecha_envio' => $fecha->toDateTimeString(),
                'dias_pendiente' => $dias,
                'urgencia' => $this->urgenciaPorDias($dias),
                'documento_existe' => true,
                'puede_aprobar' => true,
                'es_aviso_pago' => false,
                'reemplazo_de' => null,
                'es_reemplazo' => false,
                'sla_label' => $sla['sla_label'],
                'sla_estado' => $sla['sla_estado'],
                'sla_fecha_limite' => $sla['sla_fecha_limite'],
                'dias_para_vencer' => $sla['dias_para_vencer'],
                'url_ver' => route('reporte_solicitud_indumentaria'),
                'url_aprobar' => url('mis-aprobaciones/indumentaria/'.$s->id.'/aprobar'),
                'url_rechazar' => url('mis-aprobaciones/indumentaria/'.$s->id.'/rechazar'),
                'url_reenviar' => null,
                'url_descartar' => null,
                'url_detalle' => url('mis-aprobaciones/detalle/indumentaria/'.$s->id),
                'subtitulo' => trim(($legajo ? 'Legajo '.$legajo.' · ' : '').$empleado),
                'acciones_inline' => true,
                'muestra_reenviar' => false,
                'muestra_descartar' => false,
                'sort_ts' => $fecha->getTimestamp(),
            ];
        });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function listarSalidaBienes(int $usuarioId): Collection
    {
        $puedeAprobar = $this->puedeSlug('aprobar-recepcion-salida-bienes');
        $puedeRechazar = $this->puedeSlug('rechazar-recepcion-salida-bienes');

        return $this->prestamoService->listarPendientesAprobacionParaUsuario($usuarioId)->map(function (Prestamo $p) use ($puedeAprobar, $puedeRechazar) {
            $fecha = $p->updated_at ? Carbon::parse($p->updated_at) : ($p->created_at ? Carbon::parse($p->created_at) : Carbon::now());
            $dias = max(0, $fecha->copy()->startOfDay()->diffInDays(Carbon::now()->startOfDay()));
            $codigo = (string) ($p->codigo ?: ('SB-'.$p->id));
            $sla = $this->slaGenerico($dias, $fecha);

            return [
                'fuente' => self::FUENTE_SALIDA_BIENES,
                'fuente_label' => self::FUENTES[self::FUENTE_SALIDA_BIENES],
                'task_key' => 'salida:'.$p->id,
                'tipo' => 'SB',
                'etiqueta_tipo' => 'Salida de bienes',
                'numero' => $codigo,
                'comprobante_id' => (int) $p->id,
                'nivel' => 1,
                'monto' => 0,
                'moneda_abrev' => '',
                'fecha_envio' => $fecha->toDateTimeString(),
                'dias_pendiente' => $dias,
                'urgencia' => $this->urgenciaPorDias($dias),
                'documento_existe' => true,
                'puede_aprobar' => $puedeAprobar,
                'es_aviso_pago' => false,
                'reemplazo_de' => null,
                'es_reemplazo' => false,
                'sla_label' => $sla['sla_label'],
                'sla_estado' => $sla['sla_estado'],
                'sla_fecha_limite' => $sla['sla_fecha_limite'],
                'dias_para_vencer' => $sla['dias_para_vencer'],
                'url_ver' => route('ver_salida_bienes', ['id' => $p->id]),
                'url_aprobar' => $puedeAprobar ? url('mis-aprobaciones/salida-bienes/'.$p->id.'/aprobar') : null,
                'url_rechazar' => $puedeRechazar ? url('mis-aprobaciones/salida-bienes/'.$p->id.'/rechazar') : null,
                'url_reenviar' => null,
                'url_descartar' => null,
                'url_detalle' => url('mis-aprobaciones/detalle/salida_bienes/'.$p->id),
                'subtitulo' => $p->etiquetaTipo().' · '.$p->etiquetaDestinatario(),
                'acciones_inline' => true,
                'muestra_reenviar' => false,
                'muestra_descartar' => false,
                'sort_ts' => $fecha->getTimestamp(),
            ];
        });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function listarDifcambioFactura(): Collection
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('comprobante_proveedor_difcambio')) {
            return collect();
        }

        $filas = \App\Models\Compras\Comprobante_Proveedor_Difcambio::query()
            ->with(['comprobantes.proveedores', 'comprobantes.empresas', 'comprobantes.ordencompras'])
            ->where('estado', \App\Models\Compras\Comprobante_Proveedor_Difcambio::ESTADO_PENDIENTE)
            ->orderByDesc('id')
            ->get()
            ->groupBy('comprobante_proveedor_id');

        return $filas->map(function ($grupo) {
            $fila = $grupo->first();
            $comprobante = $fila?->comprobantes;
            $fecha = $fila?->created_at ? Carbon::parse($fila->created_at) : Carbon::now();
            $dias = max(0, $fecha->copy()->startOfDay()->diffInDays(Carbon::now()->startOfDay()));
            $sla = $this->slaGenerico($dias, $fecha);
            $numero = $comprobante
                ? trim((string) $comprobante->letra.' '.$comprobante->sucursal.'-'.$comprobante->numerocomprobante)
                : '#'.$fila->comprobante_proveedor_id;
            $pesos = round((float) $grupo->sum('importe_pesos'), 2);
            $id = (int) $fila->comprobante_proveedor_id;

            return [
                'fuente' => self::FUENTE_DIFCAMBIO_FACTURA,
                'fuente_label' => self::FUENTES[self::FUENTE_DIFCAMBIO_FACTURA],
                'task_key' => 'difcambio_factura:'.$id,
                'tipo' => 'DC',
                'etiqueta_tipo' => 'Dif. cambio factura',
                'numero' => $numero,
                'comprobante_id' => $id,
                'nivel' => 1,
                'monto' => abs($pesos),
                'moneda_abrev' => 'ARS',
                'fecha_envio' => $fecha->toDateTimeString(),
                'dias_pendiente' => $dias,
                'urgencia' => $this->urgenciaPorDias($dias),
                'documento_existe' => $comprobante !== null,
                'puede_aprobar' => true,
                'es_aviso_pago' => false,
                'reemplazo_de' => null,
                'es_reemplazo' => false,
                'sla_label' => $sla['sla_label'],
                'sla_estado' => $sla['sla_estado'],
                'sla_fecha_limite' => $sla['sla_fecha_limite'],
                'dias_para_vencer' => $sla['dias_para_vencer'],
                'url_ver' => url('mis-aprobaciones/diferencia-cambio-factura/'.$id),
                'url_aprobar' => url('mis-aprobaciones/diferencia-cambio-factura/'.$id.'/aprobar'),
                'url_rechazar' => url('mis-aprobaciones/diferencia-cambio-factura/'.$id.'/rechazar'),
                'url_reenviar' => null,
                'url_descartar' => null,
                'url_detalle' => url('mis-aprobaciones/detalle/difcambio_factura/'.$id),
                'subtitulo' => trim((string) (optional($comprobante?->proveedores)->nombre ?? '')),
                'proveedor' => (string) (optional($comprobante?->proveedores)->nombre ?? ''),
                'detalle' => 'TC recepción vs factura. Desvío '
                    .number_format((float) $grupo->max('porcentaje'), 2, ',', '.').'%.',
                'acciones_inline' => true,
                'muestra_reenviar' => false,
                'muestra_descartar' => false,
                'sort_ts' => $fecha->getTimestamp(),
            ];
        })->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function listarAnticipoDesvioFactura(): Collection
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('comprobante_proveedor_anticipo_desvio')) {
            return collect();
        }

        $filas = \App\Models\Compras\Comprobante_Proveedor_Anticipo_Desvio::query()
            ->with(['comprobantes.proveedores', 'comprobantes.empresas', 'comprobantes.ordencompras'])
            ->where('estado', \App\Models\Compras\Comprobante_Proveedor_Anticipo_Desvio::ESTADO_PENDIENTE)
            ->orderByDesc('id')
            ->get();

        return $filas->map(function ($fila) {
            $comprobante = $fila?->comprobantes;
            $fecha = $fila?->created_at ? Carbon::parse($fila->created_at) : Carbon::now();
            $dias = max(0, $fecha->copy()->startOfDay()->diffInDays(Carbon::now()->startOfDay()));
            $sla = $this->slaGenerico($dias, $fecha);
            $numero = $comprobante
                ? trim((string) $comprobante->letra.' '.$comprobante->sucursal.'-'.$comprobante->numerocomprobante)
                : '#'.$fila->comprobante_proveedor_id;
            $id = (int) $fila->comprobante_proveedor_id;

            return [
                'fuente' => self::FUENTE_ANTICIPO_DESVIO_FACTURA,
                'fuente_label' => self::FUENTES[self::FUENTE_ANTICIPO_DESVIO_FACTURA],
                'task_key' => 'anticipo_desvio_factura:'.$id,
                'tipo' => 'ANT',
                'etiqueta_tipo' => 'Desvío anticipo',
                'numero' => $numero,
                'comprobante_id' => $id,
                'nivel' => 1,
                'monto' => abs((float) ($fila->importe_ingresado ?? 0)),
                'moneda_abrev' => 'ARS',
                'fecha_envio' => $fecha->toDateTimeString(),
                'dias_pendiente' => $dias,
                'urgencia' => $this->urgenciaPorDias($dias),
                'documento_existe' => $comprobante !== null,
                'puede_aprobar' => true,
                'es_aviso_pago' => false,
                'reemplazo_de' => null,
                'es_reemplazo' => false,
                'sla_label' => $sla['sla_label'],
                'sla_estado' => $sla['sla_estado'],
                'sla_fecha_limite' => $sla['sla_fecha_limite'],
                'dias_para_vencer' => $sla['dias_para_vencer'],
                'url_ver' => url('mis-aprobaciones/anticipo-desvio-factura/'.$id),
                'url_aprobar' => url('mis-aprobaciones/anticipo-desvio-factura/'.$id.'/aprobar'),
                'url_rechazar' => url('mis-aprobaciones/anticipo-desvio-factura/'.$id.'/rechazar'),
                'url_reenviar' => null,
                'url_descartar' => null,
                'url_detalle' => url('mis-aprobaciones/detalle/anticipo_desvio_factura/'.$id),
                'subtitulo' => trim((string) (optional($comprobante?->proveedores)->nombre ?? '')),
                'proveedor' => (string) (optional($comprobante?->proveedores)->nombre ?? ''),
                'detalle' => 'Anticipo vs % OC. Desvío '
                    .number_format((float) ($fila->desvio_pct ?? 0), 2, ',', '.').'%.',
                'acciones_inline' => false,
                'muestra_reenviar' => false,
                'muestra_descartar' => false,
                'sort_ts' => $fecha->getTimestamp(),
            ];
        })->values();
    }

    private function contenidoAnticipoDesvioFactura(int $comprobanteId): ?array
    {
        $comprobante = \App\Models\Compras\Comprobante_Proveedor::query()->find($comprobanteId);
        if (! $comprobante) {
            return null;
        }

        $datos = app(\App\Services\Compras\ComprobanteProveedorAnticipoDesvioAvisoService::class)
            ->comprobantesImplicados($comprobante);
        $fila = $datos['fila'];
        $renglones = [[
            'titulo' => 'Factura '.$comprobante->letra.' '.$comprobante->sucursal.'-'.$comprobante->numerocomprobante,
            'cantidad' => '',
            'importe' => number_format((float) $comprobante->total, 2, ',', '.'),
            'lineas' => [
                'Esperado '.number_format((float) ($fila->importe_esperado ?? 0), 2, ',', '.'),
                'Desvío '.number_format((float) ($fila->desvio_pct ?? 0), 2, ',', '.').'%',
            ],
        ]];
        if ($comprobante->ordencompras) {
            $renglones[] = [
                'titulo' => 'OC '.$comprobante->ordencompras->numeroordencompra,
                'cantidad' => '',
                'importe' => '',
                'lineas' => [
                    '% anticipo '.number_format((float) ($comprobante->ordencompras->pct_anticipo ?? 0), 2, ',', '.').'%',
                ],
            ];
        }

        return [
            'titulo' => 'Desvío de anticipo',
            'subtitulo' => (string) (optional($comprobante->proveedores)->nombre ?? ''),
            'renglones' => $renglones,
            'url_ver' => url('mis-aprobaciones/anticipo-desvio-factura/'.$comprobanteId),
        ];
    }

    private function contenidoDifcambioFactura(int $comprobanteId): ?array
    {
        $comprobante = \App\Models\Compras\Comprobante_Proveedor::query()->find($comprobanteId);
        if (! $comprobante) {
            return null;
        }

        $datos = app(\App\Services\Compras\ComprobanteProveedorDiferenciaCambioAvisoService::class)
            ->comprobantesImplicados($comprobante);
        $renglones = [[
            'titulo' => 'Factura '.$comprobante->letra.' '.$comprobante->sucursal.'-'.$comprobante->numerocomprobante,
            'cantidad' => '',
            'importe' => number_format((float) $comprobante->total, 2, ',', '.'),
            'lineas' => ['TC factura '.number_format((float) $comprobante->cotizacion, 4, ',', '.')],
        ]];
        if ($comprobante->ordencompras) {
            $renglones[] = [
                'titulo' => 'OC '.$comprobante->ordencompras->numeroordencompra,
                'cantidad' => '',
                'importe' => '',
                'lineas' => [],
            ];
        }
        foreach ($datos['recepciones'] as $recepcion) {
            $renglones[] = [
                'titulo' => 'Recepción #'.$recepcion['id'],
                'cantidad' => '',
                'importe' => '',
                'lineas' => array_filter([
                    $recepcion['fecha'] !== '' ? 'Fecha '.$recepcion['fecha'] : '',
                    'TC '.number_format((float) $recepcion['tc'], 4, ',', '.'),
                ]),
            ];
        }

        return [
            'titulo' => 'Comprobantes de la factura',
            'notas' => [
                ['label' => 'Proveedor', 'valor' => (string) (optional($comprobante->proveedores)->nombre ?? '')],
            ],
            'renglones' => $renglones,
            'truncado' => null,
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function listarAsientos(): Collection
    {
        $puedeAprobar = $this->puedeSlug('aprobar-asiento-pendiente');
        $puedeRechazar = $this->puedeSlug('rechazar-asiento-pendiente');

        return $this->asientoAprobacionService->listarPendientes()->map(function (Asiento $a) use ($puedeAprobar, $puedeRechazar) {
            $fecha = $a->created_at ? Carbon::parse($a->created_at) : Carbon::now();
            $dias = max(0, $fecha->copy()->startOfDay()->diffInDays(Carbon::now()->startOfDay()));
            $empresa = optional($a->empresas)->nombre ?? '';
            $tipo = optional($a->tipoasientos)->nombre ?? 'Asiento';
            $sla = $this->slaGenerico($dias, $fecha);

            return [
                'fuente' => self::FUENTE_ASIENTO,
                'fuente_label' => self::FUENTES[self::FUENTE_ASIENTO],
                'task_key' => 'asiento:'.$a->id,
                'tipo' => 'AS',
                'etiqueta_tipo' => 'Asiento',
                'numero' => (string) ($a->numeroasiento ?: '#'.$a->id),
                'comprobante_id' => (int) $a->id,
                'empresa_id' => (int) ($a->empresa_id ?? 0) ?: null,
                'nivel' => 1,
                'monto' => 0,
                'moneda_abrev' => '',
                'fecha_envio' => $fecha->toDateTimeString(),
                'dias_pendiente' => $dias,
                'urgencia' => $this->urgenciaPorDias($dias),
                'documento_existe' => true,
                'puede_aprobar' => $puedeAprobar,
                'es_aviso_pago' => false,
                'reemplazo_de' => null,
                'es_reemplazo' => false,
                'sla_label' => $sla['sla_label'],
                'sla_estado' => $sla['sla_estado'],
                'sla_fecha_limite' => $sla['sla_fecha_limite'],
                'dias_para_vencer' => $sla['dias_para_vencer'],
                'url_ver' => route('ver_aprobacion_asiento', ['id' => $a->id]),
                'url_aprobar' => $puedeAprobar ? url('mis-aprobaciones/asiento/'.$a->id.'/aprobar') : null,
                'url_rechazar' => $puedeRechazar ? url('mis-aprobaciones/asiento/'.$a->id.'/rechazar') : null,
                'url_reenviar' => null,
                'url_descartar' => null,
                'url_detalle' => url('mis-aprobaciones/detalle/asiento/'.$a->id),
                'subtitulo' => trim($tipo.($empresa !== '' ? ' · '.$empresa : '')),
                'acciones_inline' => $puedeAprobar || $puedeRechazar,
                'muestra_reenviar' => false,
                'muestra_descartar' => false,
                'sort_ts' => $fecha->getTimestamp(),
            ];
        });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function listarTransferencias(int $usuarioId): Collection
    {
        $puedeAprobar = $this->puedeSlug('aprobar-transferencia-mercaderia');

        return $this->transferenciaService->listarPendientesAprobacionParaUsuario($usuarioId)->map(function (Transferencia_Mercaderia $t) use ($puedeAprobar) {
            $fecha = $t->fecha
                ? Carbon::parse($t->fecha)->startOfDay()
                : ($t->created_at ? Carbon::parse($t->created_at) : Carbon::now());
            $dias = max(0, $fecha->diffInDays(Carbon::now()->startOfDay()));
            $codigo = (string) ($t->codigo ?: ('TM-'.$t->id));
            $origen = TransferenciaBienUsoSupport::etiquetaOrigenTransferencia($t);
            $destino = TransferenciaBienUsoSupport::etiquetaDestinoTransferencia($t);
            $sla = $this->slaGenerico($dias, $fecha);

            return [
                'fuente' => self::FUENTE_TRANSFERENCIA,
                'fuente_label' => self::FUENTES[self::FUENTE_TRANSFERENCIA],
                'task_key' => 'transferencia:'.$t->id,
                'tipo' => 'TM',
                'etiqueta_tipo' => 'Transferencia',
                'numero' => $codigo,
                'comprobante_id' => (int) $t->id,
                'empresa_id' => (int) ($t->empresa_id ?? 0) ?: null,
                'nivel' => 1,
                'monto' => 0,
                'moneda_abrev' => '',
                'fecha_envio' => $fecha->toDateTimeString(),
                'dias_pendiente' => $dias,
                'urgencia' => $this->urgenciaPorDias($dias),
                'documento_existe' => true,
                'puede_aprobar' => $puedeAprobar,
                'es_aviso_pago' => false,
                'reemplazo_de' => null,
                'es_reemplazo' => false,
                'sla_label' => $sla['sla_label'],
                'sla_estado' => $sla['sla_estado'],
                'sla_fecha_limite' => $sla['sla_fecha_limite'],
                'dias_para_vencer' => $sla['dias_para_vencer'],
                'url_ver' => route('consultar_transferencia_movimientostock', ['id' => $t->id]),
                'url_aprobar' => $puedeAprobar ? url('mis-aprobaciones/transferencia/'.$t->id.'/aprobar') : null,
                'url_rechazar' => $puedeAprobar ? url('mis-aprobaciones/transferencia/'.$t->id.'/rechazar') : null,
                'url_reenviar' => null,
                'url_descartar' => null,
                'url_detalle' => url('mis-aprobaciones/detalle/transferencia/'.$t->id),
                'subtitulo' => $origen.' → '.$destino,
                'acciones_inline' => $puedeAprobar,
                'muestra_reenviar' => false,
                'muestra_descartar' => false,
                'sort_ts' => $fecha->getTimestamp(),
            ];
        });
    }

    /**
     * Cola Seguridad: tickets PENDIENTE del establecimiento asignado al usuario.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function listarIngresoProveedor(int $usuarioId): Collection
    {
        $puede = $this->puedeSlug('autorizar-ingreso-proveedor');

        $query = IngresoProveedor::query()
            ->with(['proveedores:id,nombre', 'empresas:id,nombre'])
            ->where('estado', IngresoProveedorEstados::PENDIENTE);
        IngresoProveedorVisibilidadSupport::aplicarFiltroEmpresaDelUsuario($query, $usuarioId);

        return $query
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(function (IngresoProveedor $t) use ($puede) {
                $fecha = $t->fecha
                    ? Carbon::parse($t->fecha)->startOfDay()
                    : ($t->created_at ? Carbon::parse($t->created_at) : Carbon::now());
                $dias = max(0, $fecha->diffInDays(Carbon::now()->startOfDay()));
                $proveedor = optional($t->proveedores)->nombre ?? '';
                $titulo = trim((string) ($t->titulo ?: $t->visitante_nombre ?: ('Ticket #'.$t->id)));
                $sla = $this->slaGenerico($dias, $fecha);

                return [
                    'fuente' => self::FUENTE_INGRESO_PROVEEDOR,
                    'fuente_label' => self::FUENTES[self::FUENTE_INGRESO_PROVEEDOR],
                    'task_key' => 'ingreso:'.$t->id,
                    'tipo' => 'IP',
                    'etiqueta_tipo' => 'Ingreso proveedor',
                    'numero' => $titulo,
                    'comprobante_id' => (int) $t->id,
                    'empresa_id' => (int) ($t->empresa_id ?? 0) ?: null,
                    'nivel' => 1,
                    'monto' => 0,
                    'moneda_abrev' => '',
                    'fecha_envio' => $fecha->toDateTimeString(),
                    'dias_pendiente' => $dias,
                    'urgencia' => $this->urgenciaPorDias($dias),
                    'documento_existe' => true,
                    'puede_aprobar' => $puede,
                    'es_aviso_pago' => false,
                    'reemplazo_de' => null,
                    'es_reemplazo' => false,
                    'sla_label' => $sla['sla_label'],
                    'sla_estado' => $sla['sla_estado'],
                    'sla_fecha_limite' => $sla['sla_fecha_limite'],
                    'dias_para_vencer' => $sla['dias_para_vencer'],
                    'url_ver' => route('consultar_ingreso_proveedor', ['id' => $t->id]),
                    'url_aprobar' => $puede ? url('mis-aprobaciones/ingreso-proveedor/'.$t->id.'/aprobar') : null,
                    'url_rechazar' => $puede ? url('mis-aprobaciones/ingreso-proveedor/'.$t->id.'/rechazar') : null,
                    'url_reenviar' => null,
                    'url_descartar' => null,
                    'url_detalle' => url('mis-aprobaciones/detalle/ingreso_proveedor/'.$t->id),
                    'subtitulo' => trim($proveedor.(optional($t->empresas)->nombre ? ' · '.optional($t->empresas)->nombre : '')),
                    'acciones_inline' => $puede,
                    'muestra_reenviar' => false,
                    'muestra_descartar' => false,
                    'sort_ts' => $fecha->getTimestamp(),
                ];
            });
    }

    /**
     * Lectura desde user_task (flag user_task_bandeja_desde_tabla).
     * Las acciones siguen en dominio; este listado es índice.
     *
     * @param  array{fuente?: string|null, tipo?: string|null, q?: string|null, urgencia?: string|null}  $filtros
     * @return Collection<int, array<string, mixed>>
     */
    private function listarPendientesDesdeTabla(int $usuarioId, array $filtros = []): Collection
    {
        $fuenteFiltro = strtolower(trim((string) ($filtros['fuente'] ?? '')));
        $q = mb_strtolower(trim((string) ($filtros['q'] ?? '')));
        $urgenciaFiltro = strtolower(trim((string) ($filtros['urgencia'] ?? '')));
        $fuentes = $this->fuentesDesdePermisos($this->permisosOverride, $usuarioId);

        $query = UserTask::query()
            ->pendientes()
            ->where('usuario_id', $usuarioId)
            ->orderByDesc('prioridad')
            ->orderBy('vence_en')
            ->orderByDesc('abierta_en');

        if ($fuenteFiltro !== '') {
            $query->where('fuente', $fuenteFiltro);
        } elseif ($fuentes !== []) {
            $query->whereIn('fuente', $fuentes);
        }

        $items = $query->get()->map(function (UserTask $task) {
            $abierta = $task->abierta_en ? Carbon::parse($task->abierta_en) : null;
            $dias = $abierta ? (int) $abierta->startOfDay()->diffInDays(Carbon::now()->startOfDay()) : 0;
            $sla = $task->vence_en
                ? $this->slaDesdeVenceEn(Carbon::parse($task->vence_en), $dias)
                : $this->slaGenerico($dias, $abierta);

            return [
                'fuente' => $task->fuente,
                'fuente_label' => self::FUENTES[$task->fuente] ?? $task->fuente,
                'comprobante_id' => (int) $task->entity_id,
                'entity_id' => (int) $task->entity_id,
                'movimiento_id' => $task->fuente === self::FUENTE_ARBOL ? (int) $task->entity_id : null,
                'tipo' => (string) ($task->entity_type ?? ''),
                'etiqueta_tipo' => (string) ($task->entity_type ?? $task->fuente),
                'numero' => $task->titulo,
                'titulo' => $task->titulo,
                'subtitulo' => $task->subtitulo,
                'url_ver' => $task->url,
                'url' => $task->url,
                'fecha_envio' => $task->abierta_en?->toDateTimeString(),
                'dias_pendiente' => $dias,
                'urgencia' => $sla['sla_estado'] === 'vencido' ? 'urgente' : ($sla['sla_estado'] ?? 'normal'),
                'sla_label' => $sla['sla_label'],
                'sla_estado' => $sla['sla_estado'],
                'sla_fecha_limite' => $sla['sla_fecha_limite'],
                'prioridad' => (int) ($task->prioridad ?? 0),
                'user_task_id' => (int) $task->id,
                'escalado' => $task->escalado_en !== null,
                'puede_aprobar' => true,
                'task_key' => $task->fuente.'|'.$task->entity_id,
            ];
        });

        if ($q !== '') {
            $items = $items->filter(function (array $row) use ($q) {
                $haystack = mb_strtolower(trim(implode(' ', [
                    $row['numero'] ?? '',
                    $row['titulo'] ?? '',
                    $row['subtitulo'] ?? '',
                    $row['tipo'] ?? '',
                ])));

                return $haystack !== '' && str_contains($haystack, $q);
            });
        }

        if ($urgenciaFiltro !== '') {
            $items = $items->filter(function (array $row) use ($urgenciaFiltro) {
                if ($urgenciaFiltro === 'vencido') {
                    return ($row['sla_estado'] ?? '') === 'vencido';
                }

                return ($row['urgencia'] ?? '') === $urgenciaFiltro
                    || ($row['sla_estado'] ?? '') === $urgenciaFiltro;
            });
        }

        return $items->values();
    }

    /**
     * @return array{sla_label: string, sla_estado: string, sla_fecha_limite: ?string, dias_para_vencer: ?int}
     */
    private function slaDesdeVenceEn(Carbon $venceEn, int $diasPendiente): array
    {
        $hoy = Carbon::now();
        if ($venceEn->lt($hoy)) {
            $atrasoHoras = max(1, (int) $venceEn->diffInHours($hoy));

            return [
                'sla_label' => $atrasoHoras < 24
                    ? 'SLA vencido hace '.$atrasoHoras.' h'
                    : 'SLA vencido hace '.(int) ceil($atrasoHoras / 24).' día(s)',
                'sla_estado' => 'vencido',
                'sla_fecha_limite' => $venceEn->format('Y-m-d H:i'),
                'dias_para_vencer' => -1,
            ];
        }
        $horas = (int) $hoy->diffInHours($venceEn, false);
        if ($horas <= 0) {
            return [
                'sla_label' => 'SLA vence ahora',
                'sla_estado' => 'urgente',
                'sla_fecha_limite' => $venceEn->format('Y-m-d H:i'),
                'dias_para_vencer' => 0,
            ];
        }
        if ($horas <= 4) {
            return [
                'sla_label' => 'SLA vence en '.$horas.' h',
                'sla_estado' => 'urgente',
                'sla_fecha_limite' => $venceEn->format('Y-m-d H:i'),
                'dias_para_vencer' => 0,
            ];
        }
        if ($horas <= 24) {
            return [
                'sla_label' => 'SLA vence en '.$horas.' h',
                'sla_estado' => 'atencion',
                'sla_fecha_limite' => $venceEn->format('Y-m-d H:i'),
                'dias_para_vencer' => 0,
            ];
        }

        return [
            'sla_label' => 'SLA '.$venceEn->format('d/m/Y H:i').($diasPendiente > 0 ? ' · '.$diasPendiente.' d' : ''),
            'sla_estado' => 'ok',
            'sla_fecha_limite' => $venceEn->format('Y-m-d H:i'),
            'dias_para_vencer' => (int) ceil($horas / 24),
        ];
    }

    private function urgenciaPorDias(int $dias): string
    {
        if ($dias >= 5) {
            return 'urgente';
        }
        if ($dias >= 2) {
            return 'atencion';
        }

        return 'normal';
    }

    /**
     * SLA genérico para fuentes sin ABM de árbol (umbral 5 días).
     *
     * @return array{sla_label: string, sla_estado: string, sla_fecha_limite: ?string, dias_para_vencer: ?int}
     */
    private function slaGenerico(int $diasPendiente, ?Carbon $fechaBase): array
    {
        $diasLimite = 5;
        if (! $fechaBase) {
            return [
                'sla_label' => $diasPendiente > 0 ? $diasPendiente.' día(s) en espera' : 'Reciente',
                'sla_estado' => $this->urgenciaPorDias($diasPendiente) === 'urgente' ? 'vencido' : 'ok',
                'sla_fecha_limite' => null,
                'dias_para_vencer' => null,
            ];
        }

        $limite = $fechaBase->copy()->startOfDay()->addDays($diasLimite);
        $hoy = Carbon::now()->startOfDay();
        $diasParaVencer = (int) $hoy->diffInDays($limite, false);

        if ($diasParaVencer < 0) {
            $atraso = abs($diasParaVencer);

            return [
                'sla_label' => $atraso === 1 ? 'Vencido hace 1 día' : 'Vencido hace '.$atraso.' días',
                'sla_estado' => 'vencido',
                'sla_fecha_limite' => $limite->format('Y-m-d'),
                'dias_para_vencer' => $diasParaVencer,
            ];
        }
        if ($diasParaVencer === 0) {
            return [
                'sla_label' => 'Vence hoy',
                'sla_estado' => 'urgente',
                'sla_fecha_limite' => $limite->format('Y-m-d'),
                'dias_para_vencer' => 0,
            ];
        }
        if ($diasParaVencer <= 2) {
            return [
                'sla_label' => 'Vence en '.$diasParaVencer.' día'.($diasParaVencer === 1 ? '' : 's'),
                'sla_estado' => 'atencion',
                'sla_fecha_limite' => $limite->format('Y-m-d'),
                'dias_para_vencer' => $diasParaVencer,
            ];
        }

        return [
            'sla_label' => 'Vence el '.$limite->format('d/m/Y'),
            'sla_estado' => 'ok',
            'sla_fecha_limite' => $limite->format('Y-m-d'),
            'dias_para_vencer' => $diasParaVencer,
        ];
    }
}
