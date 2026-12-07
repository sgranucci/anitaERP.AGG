<?php

namespace App\Support\Caja;

use App\Models\Caja\CajeroCrown;
use App\Models\Caja\TesoreriaCrownAsignacion;
use App\Models\Caja\TesoreriaCrownCierre;
use App\Models\Caja\TesoreriaCrownComprobante;
use App\Models\Caja\TesoreriaCrownJornada;
use App\Models\Caja\TesoreriaCrownMesa;
use Illuminate\Support\Collection;

/**
 * Resumen de cajeros (l-rescajero.c) y base del anexo III (l-anexo3new.c).
 *
 * Columnas del listado Anita (ENCAB1 de l-anexo3new.c):
 * - Egresos = efectivo habilitado
 * - Ingresos = efectivo rendido (billetes + tarjetas − recargo + débito + QR), sin fichas ni cashless
 * - Fichas Casino = tot_rendicion_ficha (rescajero.fc)
 * - Del Rio ONLINE = online (pago ± venta según listado; en C es pago − venta)
 * - Resultado = (ingresos − egresos) + cashless neto + fichas + online + voucher neto + apuestas
 * - Dif. cajero = misma diferencia del cierre
 *
 * Orden: agrupa por tipo de caja (E → G → H → K → T), con subtítulo y subtotal por grupo.
 *
 * Fuente: cajeros con movimiento/cierre en la jornada (cajero_crown_id), no asignaciones
 * legacy (muchas HAB/REN/cierres nativos llevan asignacion_id null).
 */
final class TesoreriaCrownResumenCajeroCalculo
{
    /** @var list<string> */
    public const ORDEN_TIPOS = ['E', 'G', 'H', 'K', 'L', 'T'];

    /** @var array<string, string> */
    public const TITULOS_TIPO = [
        'E' => 'Caja empl.',
        'G' => 'Gastronomia',
        'H' => 'Hotel',
        'K' => 'Kiosco',
        'L' => 'Cashless',
        'T' => 'Venta y Pago',
    ];

    /** @var array<int, array{filas: list<array<string, mixed>>, grupos: list<array{tipo: string, titulo: string, filas: list<array<string, mixed>>, totales: array<string, float>}>, totales: array<string, float>, total_tarjetas: float, avisos: list<string>}> */
    private static array $cachePorJornada = [];

    /**
     * Precarga el resumen de varias jornadas en un solo eager-load (Anexo I mes/año).
     *
     * @param  iterable<int, TesoreriaCrownJornada>  $jornadas
     */
    public static function precargarParaJornadas(iterable $jornadas): void
    {
        $porId = [];
        foreach ($jornadas as $jornada) {
            if ($jornada instanceof TesoreriaCrownJornada) {
                $porId[(int) $jornada->id] = $jornada;
            }
        }
        if ($porId === []) {
            return;
        }
        $pendientes = array_diff_key($porId, self::$cachePorJornada);
        if ($pendientes === []) {
            return;
        }

        $jornadaIds = array_keys($pendientes);
        $idsComp = TesoreriaCrownComprobante::query()
            ->whereIn('jornada_id', $jornadaIds)
            ->whereNotNull('cajero_crown_id')
            ->distinct()
            ->get(['jornada_id', 'cajero_crown_id']);
        $idsCierre = TesoreriaCrownCierre::query()
            ->whereIn('jornada_id', $jornadaIds)
            ->whereNotNull('cajero_crown_id')
            ->distinct()
            ->get(['jornada_id', 'cajero_crown_id']);

        $cajerosPorJornada = [];
        foreach ($idsComp->concat($idsCierre) as $row) {
            $jid = (int) $row->jornada_id;
            $cid = (int) $row->cajero_crown_id;
            if ($cid > 0) {
                $cajerosPorJornada[$jid][$cid] = $cid;
            }
        }
        $todosCajeros = [];
        foreach ($cajerosPorJornada as $ids) {
            foreach ($ids as $cid) {
                $todosCajeros[$cid] = $cid;
            }
        }

        $cajeros = $todosCajeros === []
            ? collect()
            : CajeroCrown::query()
                ->with('caja')
                ->whereIn('id', array_values($todosCajeros))
                ->orderBy('codigo')
                ->get()
                ->keyBy('id');

        $comprobantes = TesoreriaCrownComprobante::query()
            ->whereIn('jornada_id', $jornadaIds)
            ->whereNotNull('cajero_crown_id')
            ->with(['lineas.valor.tipoValor', 'reversa'])
            ->orderBy('id')
            ->get()
            ->groupBy(fn ($doc) => (int) $doc->jornada_id.'|'.(int) $doc->cajero_crown_id);

        $cierres = TesoreriaCrownCierre::query()
            ->whereIn('jornada_id', $jornadaIds)
            ->whereNotNull('cajero_crown_id')
            ->whereNull('reabierta_at')
            ->orderBy('id')
            ->get()
            ->keyBy(fn ($c) => (int) $c->jornada_id.'|'.(int) $c->cajero_crown_id);

        foreach ($pendientes as $jornadaId => $jornada) {
            $ids = array_values($cajerosPorJornada[$jornadaId] ?? []);
            $contextos = [];
            foreach ($ids as $cajeroId) {
                $cajero = $cajeros->get($cajeroId);
                if (! $cajero) {
                    continue;
                }
                $clave = $jornadaId.'|'.$cajeroId;
                $contextos[] = [
                    'cajero' => $cajero,
                    'docs' => $comprobantes->get($clave, collect()),
                    'cierre' => $cierres->get($clave),
                ];
            }
            self::$cachePorJornada[$jornadaId] = self::armarDesdeContextos($jornada, $contextos);
        }
    }

    public static function olvidarCache(): void
    {
        self::$cachePorJornada = [];
    }

    /**
     * @return array{
     *     filas: list<array<string, mixed>>,
     *     grupos: list<array{tipo: string, titulo: string, filas: list<array<string, mixed>>, totales: array<string, float>}>,
     *     totales: array<string, float>,
     *     avisos: list<string>
     * }
     */
    public static function deJornada(TesoreriaCrownJornada $jornada): array
    {
        $jornadaId = (int) $jornada->id;
        if (isset(self::$cachePorJornada[$jornadaId])) {
            return self::$cachePorJornada[$jornadaId];
        }

        $idsComp = TesoreriaCrownComprobante::query()
            ->where('jornada_id', $jornadaId)
            ->whereNotNull('cajero_crown_id')
            ->distinct()
            ->pluck('cajero_crown_id');
        $idsCierre = TesoreriaCrownCierre::query()
            ->where('jornada_id', $jornadaId)
            ->whereNotNull('cajero_crown_id')
            ->distinct()
            ->pluck('cajero_crown_id');
        $ids = $idsComp->merge($idsCierre)->unique()->filter()->values();

        if ($ids->isEmpty()) {
            return self::$cachePorJornada[$jornadaId] = self::armarDesdeContextos($jornada, []);
        }

        $cajeros = CajeroCrown::query()
            ->with('caja')
            ->whereIn('id', $ids)
            ->orderBy('codigo')
            ->get()
            ->keyBy('id');

        $comprobantes = TesoreriaCrownComprobante::query()
            ->where('jornada_id', $jornadaId)
            ->whereIn('cajero_crown_id', $ids)
            ->with(['lineas.valor.tipoValor', 'reversa'])
            ->orderBy('id')
            ->get()
            ->groupBy('cajero_crown_id');

        $cierres = TesoreriaCrownCierre::query()
            ->where('jornada_id', $jornadaId)
            ->whereIn('cajero_crown_id', $ids)
            ->whereNull('reabierta_at')
            ->orderBy('id')
            ->get()
            ->keyBy('cajero_crown_id');

        $contextos = [];
        foreach ($ids as $cajeroId) {
            $cajero = $cajeros->get($cajeroId);
            if (! $cajero) {
                continue;
            }
            $contextos[] = [
                'cajero' => $cajero,
                'docs' => $comprobantes->get($cajeroId, collect()),
                'cierre' => $cierres->get($cajeroId),
            ];
        }

        return self::$cachePorJornada[$jornadaId] = self::armarDesdeContextos($jornada, $contextos);
    }

    /**
     * @param  list<array{cajero: CajeroCrown, docs: Collection, cierre: ?TesoreriaCrownCierre}>  $contextos
     * @return array{
     *     filas: list<array<string, mixed>>,
     *     grupos: list<array{tipo: string, titulo: string, filas: list<array<string, mixed>>, totales: array<string, float>}>,
     *     totales: array<string, float>,
     *     total_tarjetas: float,
     *     avisos: list<string>
     * }
     */
    private static function armarDesdeContextos(TesoreriaCrownJornada $jornada, array $contextos): array
    {
        foreach ($contextos as $ctx) {
            foreach ($ctx['docs'] as $doc) {
                $doc->setRelation('jornada', $jornada);
            }
        }

        $porTipo = [];
        foreach ($contextos as $ctx) {
            $fila = self::deDocumentos(
                $jornada,
                $ctx['cajero'],
                $ctx['docs'],
                $ctx['cierre']
            );
            if ($fila === null) {
                continue;
            }
            $tipo = (string) $fila['tarea'];
            $porTipo[$tipo][] = $fila;
        }

        $grupos = [];
        $filas = [];
        $totales = self::ceros();
        foreach (self::ORDEN_TIPOS as $tipo) {
            if (empty($porTipo[$tipo])) {
                continue;
            }
            $filasTipo = $porTipo[$tipo];
            usort($filasTipo, function (array $a, array $b): int {
                return strnatcasecmp((string) $a['caja'], (string) $b['caja']);
            });
            if ($tipo === 'E') {
                $propina = self::filaPropina($jornada, $filasTipo);
                if ($propina !== null) {
                    $filasTipo[] = $propina;
                }
            }
            $sub = self::ceros();
            foreach ($filasTipo as $fila) {
                foreach (array_keys($sub) as $clave) {
                    $sub[$clave] = round($sub[$clave] + (float) ($fila[$clave] ?? 0), 2);
                    $totales[$clave] = round($totales[$clave] + (float) ($fila[$clave] ?? 0), 2);
                }
                $filas[] = $fila;
            }
            $grupos[] = [
                'tipo' => $tipo,
                'titulo' => self::TITULOS_TIPO[$tipo] ?? (TesoreriaCrownAsignacionCatalogo::TAREAS[$tipo] ?? $tipo),
                'filas' => $filasTipo,
                'totales' => $sub,
            ];
            unset($porTipo[$tipo]);
        }
        foreach ($porTipo as $tipo => $filasTipo) {
            usort($filasTipo, fn (array $a, array $b) => strnatcasecmp((string) $a['caja'], (string) $b['caja']));
            $sub = self::ceros();
            foreach ($filasTipo as $fila) {
                foreach (array_keys($sub) as $clave) {
                    $sub[$clave] = round($sub[$clave] + (float) ($fila[$clave] ?? 0), 2);
                    $totales[$clave] = round($totales[$clave] + (float) ($fila[$clave] ?? 0), 2);
                }
                $filas[] = $fila;
            }
            $grupos[] = [
                'tipo' => $tipo,
                'titulo' => TesoreriaCrownAsignacionCatalogo::TAREAS[$tipo] ?? $tipo,
                'filas' => $filasTipo,
                'totales' => $sub,
            ];
        }

        // Pie de l-anexo3new.c: tot_tarjeta(neto) + débito + QR + recargo
        // = crédito bruto (columna) + débito + QR. En ERP tarjeta_credito ya es bruto.
        $totalTarjetas = round(
            (float) $totales['tarjeta_credito']
            + (float) $totales['tarjeta_debito']
            + (float) $totales['total_qr'],
            2
        );

        return [
            'filas' => $filas,
            'grupos' => $grupos,
            'totales' => $totales,
            'total_tarjetas' => $totalTarjetas,
            'avisos' => $filas === []
                ? ['No hay cajas con rendición conforme en esta jornada.']
                : [],
        ];
    }

    /**
     * Compat Anita / asignaciones legacy.
     *
     * @return array<string, mixed>|null
     */
    public static function deAsignacion(TesoreriaCrownAsignacion $asignacion): ?array
    {
        TesoreriaCrownCierreCalculo::cargarRelaciones($asignacion, ['deposito', 'cajero']);
        $jornada = $asignacion->jornada;
        if (! $jornada instanceof TesoreriaCrownJornada) {
            return null;
        }
        $cajero = $asignacion->cajero;
        if (! $cajero instanceof CajeroCrown) {
            return null;
        }

        return self::deDocumentos(
            $jornada,
            $cajero,
            $asignacion->comprobantes,
            $asignacion->cierre,
            (int) $asignacion->id,
            $asignacion->tipoTareaEfectiva(),
            $asignacion->deposito,
            (string) $asignacion->turno
        );
    }

    /**
     * @param  Collection<int, TesoreriaCrownComprobante>|\Illuminate\Database\Eloquent\Collection<int, TesoreriaCrownComprobante>  $docs
     * @return array<string, mixed>|null
     */
    public static function deDocumentos(
        TesoreriaCrownJornada $jornada,
        CajeroCrown $cajero,
        $docs,
        ?TesoreriaCrownCierre $cierre,
        int $asignacionId = 0,
        ?string $tareaForzada = null,
        $deposito = null,
        string $turno = ''
    ): ?array {
        $conforme = $docs->filter(
            fn (TesoreriaCrownComprobante $doc) => $doc->estado === TesoreriaCrownComprobanteSupport::CONFORME
        );
        $hayRendicion = $conforme->contains(
            fn (TesoreriaCrownComprobante $doc) => $doc->tipo === TesoreriaCrownComprobanteSupport::RENDICION
        );
        if (! $hayRendicion && $cierre === null) {
            return null;
        }

        $tarea = $tareaForzada !== null && $tareaForzada !== ''
            ? $tareaForzada
            : trim((string) ($cajero->tipo_tarea ?? ''));

        $calc = TesoreriaCrownCierreCalculo::calcular(
            $tarea,
            $docs,
            $jornada,
            $cierre,
            (int) $jornada->sala_id,
            false
        );
        $detalle = self::detalleRendiciones($conforme);

        $egresos = (float) $calc['habilitado'];
        // Anita: ingresos = efectivo rendido (con medios). En gastro/hotel también
        // suma fallo de mozo + transferencia/cta cte (rescajero.fc).
        $ingresos = round(
            $detalle['efectivo']
            + $detalle['tarjeta_credito']
            - $detalle['recargo_fin']
            + $detalle['tarjeta_debito']
            + $detalle['total_qr'],
            2
        );
        if (in_array($tarea, ['G', 'H'], true)) {
            // Cta.cte. y transferencia hotel van en columnas distintas del anexo III;
            // en ingresos (y resultado) siguen sumando las dos.
            $ingresos = round(
                $ingresos + $detalle['fallo_mozo'] + $detalle['ctacte'] + $detalle['transferencia_hotel'],
                2
            );
        }
        // l-anexo3new / rescajero.fc: Fichas Casino = tot_rendicion_ficha (columna Rend. Fichas).
        $fichasCasino = round($detalle['rend_fichas'], 2);
        $cashlessNeto = round($detalle['pago_cashless'] - $detalle['vta_cashless'], 2);
        // Del Rio ONLINE = ventas − pagos (carga separada en rendición; histórico a veces
        // dejó el neto en venta_online con pago en 0).
        $onlineListado = round($detalle['venta_online'] - $detalle['pago_online'], 2);
        $voucherNeto = round($detalle['pago_voucher'] - $detalle['venta_voucher'], 2);
        $apuestasNeto = round($detalle['pago_apuesta'] - $detalle['vta_apuesta'], 2);

        // Anita: *Ptot_resultado = (ingresos−egresos) + cashless + rend_ficha + online + voucher + apuestas.
        $resultado = round(
            $ingresos - $egresos + $cashlessNeto + $fichasCasino + $onlineListado + $voucherNeto + $apuestasNeto,
            2
        );
        $diferencia = in_array($tarea, ['G', 'H'], true)
            ? (float) $calc['diferencia']
            : ($tarea === 'E' ? 0.0 : $resultado);

        $caja = $deposito ?? $cajero->caja;
        $cajaEtiqueta = trim((string) ($caja->nombre ?? ''));
        if ($cajaEtiqueta === '') {
            $cajaEtiqueta = (string) ($caja->codigo ?? '');
        }
        if ($cajaEtiqueta === '') {
            $cajaEtiqueta = trim((string) ($cajero->nombre ?? ''));
        }

        return [
            'asignacion_id' => $asignacionId,
            'cajero_crown_id' => (int) $cajero->id,
            'caja' => $cajaEtiqueta,
            'caja_codigo' => (string) ($caja->codigo ?? $cajero->codigo ?? ''),
            'cajero' => (string) ($cajero->nombre ?? ''),
            'legajo' => (int) ($cajero->legajo ?? 0),
            'turno' => $turno,
            'tarea' => $tarea,
            'cierre_x' => $detalle['cierre_x'],
            'egresos' => $egresos,
            'efectivo' => $detalle['efectivo'],
            'tarjeta_credito' => $detalle['tarjeta_credito'],
            'tarjeta_debito' => $detalle['tarjeta_debito'],
            'total_qr' => $detalle['total_qr'],
            'recargo_fin' => $detalle['recargo_fin'],
            'ctacte' => $detalle['ctacte'],
            'transferencia_hotel' => $detalle['transferencia_hotel'],
            'ingresos' => $ingresos,
            'hab_fichas' => $detalle['hab_fichas'],
            'rend_fichas' => $detalle['rend_fichas'],
            'fichas_casino' => $fichasCasino,
            'pago_cashless' => $detalle['pago_cashless'],
            'vta_cashless' => $detalle['vta_cashless'],
            'pago_online' => $detalle['pago_online'],
            'venta_online' => $detalle['venta_online'],
            'online' => $onlineListado,
            'pago_voucher' => $detalle['pago_voucher'],
            'venta_voucher' => $detalle['venta_voucher'],
            'apuestas' => $apuestasNeto,
            'vta_apuesta' => $detalle['vta_apuesta'],
            'pago_apuesta' => $detalle['pago_apuesta'],
            'resultado' => $resultado,
            'diferencia' => $diferencia,
            'fallo_mozo' => $detalle['fallo_mozo'],
            'seccion' => false,
            'total' => false,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, TesoreriaCrownComprobante>  $conforme
     * @return array<string, float>
     */
    private static function detalleRendiciones($conforme): array
    {
        $out = [
            'cierre_x' => 0.0,
            'efectivo' => 0.0,
            'tarjeta_credito' => 0.0,
            'tarjeta_debito' => 0.0,
            'total_qr' => 0.0,
            'recargo_fin' => 0.0,
            'ctacte' => 0.0,
            'transferencia_hotel' => 0.0,
            'hab_fichas' => 0.0,
            'rend_fichas' => 0.0,
            'pago_cashless' => 0.0,
            'vta_cashless' => 0.0,
            'pago_online' => 0.0,
            'venta_online' => 0.0,
            'pago_voucher' => 0.0,
            'venta_voucher' => 0.0,
            'vta_apuesta' => 0.0,
            'pago_apuesta' => 0.0,
            'fallo_mozo' => 0.0,
        ];
        foreach ($conforme as $doc) {
            $partes = self::partesFichasYEfectivo($doc);
            if ($doc->tipo === TesoreriaCrownComprobanteSupport::HABILITACION) {
                $out['hab_fichas'] = round($out['hab_fichas'] + $partes['fichas'], 2);

                continue;
            }
            if ($doc->tipo !== TesoreriaCrownComprobanteSupport::RENDICION) {
                continue;
            }
            $out['cierre_x'] = round($out['cierre_x'] + (float) $doc->total_x, 2);
            $out['efectivo'] = round($out['efectivo'] + $partes['efectivo'], 2);
            $out['tarjeta_credito'] = round($out['tarjeta_credito'] + (float) $doc->tarjeta_credito, 2);
            $out['tarjeta_debito'] = round($out['tarjeta_debito'] + (float) $doc->tarjeta_debito, 2);
            $out['total_qr'] = round($out['total_qr'] + (float) $doc->total_qr, 2);
            $out['recargo_fin'] = round($out['recargo_fin'] + (float) $doc->recargo_fin, 2);
            // Columnas separadas (como l-anexo1): cta cte hotel ≠ transferencia hotel.
            $out['ctacte'] = round($out['ctacte'] + (float) $doc->ctacte_hotel, 2);
            $out['transferencia_hotel'] = round($out['transferencia_hotel'] + (float) $doc->transferencia_hotel, 2);
            $out['rend_fichas'] = round($out['rend_fichas'] + $partes['fichas'], 2);
            $out['pago_cashless'] = round($out['pago_cashless'] + (float) $doc->pago_cash, 2);
            $out['vta_cashless'] = round($out['vta_cashless'] + (float) $doc->venta_cash, 2);
            $out['pago_online'] = round($out['pago_online'] + (float) $doc->pago_online, 2);
            $out['venta_online'] = round($out['venta_online'] + (float) $doc->venta_online, 2);
            $out['pago_voucher'] = round($out['pago_voucher'] + (float) $doc->pago_voucher, 2);
            $out['venta_voucher'] = round($out['venta_voucher'] + (float) $doc->venta_voucher, 2);
            $out['vta_apuesta'] = round($out['vta_apuesta'] + (float) $doc->vta_apuesta, 2);
            $out['pago_apuesta'] = round($out['pago_apuesta'] + (float) $doc->pago_apuesta, 2);
            $out['fallo_mozo'] = round($out['fallo_mozo'] + (float) $doc->fallo_mozo, 2);
        }

        return $out;
    }

    /**
     * @return array{efectivo: float, fichas: float}
     */
    private static function partesFichasYEfectivo(TesoreriaCrownComprobante $doc): array
    {
        $jornada = $doc->relationLoaded('jornada')
            ? $doc->jornada
            : ($doc->relationLoaded('asignacion') && $doc->asignacion?->relationLoaded('jornada')
                ? $doc->asignacion->jornada
                : $doc->jornada);
        $fecha = $jornada?->fecha?->format('Y-m-d') ?? now()->format('Y-m-d');
        $lineas = TesoreriaCrownCierreCalculo::lineasEnPesos($doc, $fecha);

        return [
            'efectivo' => round($lineas['efectivo'], 2),
            'fichas' => round($lineas['fichas'], 2),
        ];
    }

    /**
     * Fila sintética de l-anexo3new.c / rescajero: al cerrar el grupo de
     * empleados suma fichmm_propina e imprime con caja/cajero de la última
     * asignación. Egresos = resultado = propina; ingresos = 0.
     *
     * Anita no reinicia RESC_efectivo antes de esa fila: reimprime el efectivo
     * de la última caja de empleados y lo suma otra vez al subtotal (p. ej.
     * 102.700 + 102.700 = 205.400 el 30/10/26).
     *
     * @param  list<array<string, mixed>>  $filasEmpleados
     * @return array<string, mixed>|null
     */
    private static function filaPropina(TesoreriaCrownJornada $jornada, array $filasEmpleados): ?array
    {
        if ($filasEmpleados === []) {
            return null;
        }
        $total = 0.0;
        $cierres = TesoreriaCrownMesa::query()
            ->where('jornada_id', $jornada->id)
            ->where('tipo', 'F')
            ->where('estado', TesoreriaCrownMesa::CONFIRMADO)
            ->whereNull('revierte_id')
            ->whereDoesntHave('reversa')
            ->get(['propina']);
        foreach ($cierres as $cierre) {
            $total += (float) $cierre->propina;
        }
        $total = round($total, 2);
        if (abs($total) < 0.001) {
            return null;
        }
        $ultima = $filasEmpleados[array_key_last($filasEmpleados)];
        $fila = self::filaVacia();
        $fila['asignacion_id'] = (int) ($ultima['asignacion_id'] ?? 0);
        $fila['cajero_crown_id'] = (int) ($ultima['cajero_crown_id'] ?? 0);
        $fila['caja'] = (string) $ultima['caja'];
        $fila['caja_codigo'] = (string) $ultima['caja_codigo'];
        $fila['cajero'] = (string) $ultima['cajero'];
        $fila['legajo'] = (int) $ultima['legajo'];
        $fila['tarea'] = 'E';
        $fila['egresos'] = $total;
        $fila['resultado'] = $total;
        // Residual de RESC_efectivo en imprime_una_caja de la propina.
        $fila['efectivo'] = round((float) ($ultima['efectivo'] ?? 0), 2);
        $fila['propina'] = true;

        return $fila;
    }

    /** @return array<string, mixed> */
    private static function filaVacia(): array
    {
        $fila = [
            'asignacion_id' => 0,
            'cajero_crown_id' => 0,
            'caja' => '',
            'caja_codigo' => '',
            'cajero' => '',
            'legajo' => 0,
            'turno' => '',
            'tarea' => '',
            'seccion' => false,
            'total' => false,
            'propina' => false,
        ];
        foreach (array_keys(self::ceros()) as $clave) {
            $fila[$clave] = 0.0;
        }

        return $fila;
    }

    /** @return array<string, float> */
    private static function ceros(): array
    {
        return [
            'cierre_x' => 0.0,
            'egresos' => 0.0,
            'efectivo' => 0.0,
            'tarjeta_credito' => 0.0,
            'tarjeta_debito' => 0.0,
            'total_qr' => 0.0,
            'recargo_fin' => 0.0,
            'ctacte' => 0.0,
            'transferencia_hotel' => 0.0,
            'ingresos' => 0.0,
            'hab_fichas' => 0.0,
            'rend_fichas' => 0.0,
            'fichas_casino' => 0.0,
            'pago_cashless' => 0.0,
            'vta_cashless' => 0.0,
            'pago_online' => 0.0,
            'venta_online' => 0.0,
            'online' => 0.0,
            'pago_voucher' => 0.0,
            'venta_voucher' => 0.0,
            'apuestas' => 0.0,
            'resultado' => 0.0,
            'diferencia' => 0.0,
            'fallo_mozo' => 0.0,
        ];
    }
}
