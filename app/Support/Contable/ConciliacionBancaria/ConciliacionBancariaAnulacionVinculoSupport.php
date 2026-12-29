<?php

namespace App\Support\Contable\ConciliacionBancaria;

use App\Models\Caja\Caja_Movimiento;
use App\Models\Contable\Asiento;
use App\Models\Compras\Pagoproveedor;
use App\Support\Compras\PagoproveedorDevolucionRetencionSupport;
use Illuminate\Support\Facades\Schema;

/**
 * Par anulación ↔ original por vínculo de caja (o pago), no por texto de observación.
 *
 * Ref estable: CM:{caja_movimiento_id del original} o PP:{pagoproveedor_id del original}.
 */
final class ConciliacionBancariaAnulacionVinculoSupport
{
    public const PREFIJO_CAJA = 'CM:';

    public const PREFIJO_PAGO = 'PP:';

    /**
     * @param  array<string, mixed>  $contable
     */
    public static function cajaMovimientoId(array $contable): int
    {
        $id = (int) ($contable['caja_movimiento_id'] ?? 0);
        if ($id > 0) {
            return $id;
        }

        $fks = $contable['asiento_fks'] ?? null;
        if (is_array($fks)) {
            $id = (int) ($fks['caja_movimiento_id'] ?? 0);
            if ($id > 0) {
                return $id;
            }
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $contable
     */
    public static function asientoId(array $contable): int
    {
        return (int) ($contable['asiento_id'] ?? 0);
    }

    /**
     * @param  array<string, mixed>  $contable
     */
    public static function pagoproveedorId(array $contable): int
    {
        $id = (int) ($contable['pagoproveedor_id'] ?? 0);
        if ($id > 0) {
            return $id;
        }

        $fks = $contable['asiento_fks'] ?? null;
        if (is_array($fks)) {
            return (int) ($fks['pagoproveedor_id'] ?? 0);
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $contable
     */
    public static function refParAnulacion(array $contable): ?string
    {
        $ref = trim((string) ($contable['ref_par_anulacion'] ?? ''));
        if ($ref !== '' && (str_starts_with($ref, self::PREFIJO_CAJA) || str_starts_with($ref, self::PREFIJO_PAGO))) {
            return $ref;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $contable
     */
    public static function esAnulacionEstructural(array $contable): bool
    {
        if (! empty($contable['es_anulacion_caja']) || ! empty($contable['es_anulacion_pago'])) {
            return true;
        }

        return false;
    }

    /**
     * Referencia de grupo para conciliarAnulacionOp: vínculo estructural primero.
     *
     * @param  array<string, mixed>  $contable
     */
    public static function extraerReferenciaEstructural(array $contable): ?string
    {
        return self::refParAnulacion($contable);
    }

    /**
     * Completa asiento_id, caja_movimiento_id, ref_par_anulacion y flags de anulación.
     *
     * @param  list<array<string, mixed>>  $contables
     * @return list<array<string, mixed>>
     */
    public static function enriquecerContables(array $contables): array
    {
        if ($contables === []) {
            return $contables;
        }

        $asientoIdsFaltantes = [];
        foreach ($contables as $mov) {
            if (! is_array($mov)) {
                continue;
            }
            if (self::cajaMovimientoId($mov) > 0) {
                continue;
            }
            $asientoId = self::asientoId($mov);
            if ($asientoId > 0) {
                $asientoIdsFaltantes[$asientoId] = true;
            }
        }

        /** @var array<int, int> $cmPorAsiento */
        $cmPorAsiento = [];
        /** @var array<int, int> $ppPorAsiento */
        $ppPorAsiento = [];
        if ($asientoIdsFaltantes !== [] && Schema::hasTable('asiento')) {
            $cols = ['id'];
            if (Schema::hasColumn('asiento', 'caja_movimiento_id')) {
                $cols[] = 'caja_movimiento_id';
            }
            if (Schema::hasColumn('asiento', 'pagoproveedor_id')) {
                $cols[] = 'pagoproveedor_id';
            }
            $rows = Asiento::query()
                ->whereIn('id', array_keys($asientoIdsFaltantes))
                ->get($cols);
            foreach ($rows as $row) {
                $aid = (int) $row->id;
                $cm = (int) ($row->caja_movimiento_id ?? 0);
                if ($cm > 0) {
                    $cmPorAsiento[$aid] = $cm;
                }
                $pp = (int) ($row->pagoproveedor_id ?? 0);
                if ($pp > 0) {
                    $ppPorAsiento[$aid] = $pp;
                }
            }
        }

        $cmIds = [];
        $ppIds = [];
        foreach ($contables as $i => $mov) {
            if (! is_array($mov)) {
                continue;
            }
            $cmId = self::cajaMovimientoId($mov);
            if ($cmId <= 0) {
                $aid = self::asientoId($mov);
                $cmId = (int) ($cmPorAsiento[$aid] ?? 0);
                if ($cmId > 0) {
                    $contables[$i]['caja_movimiento_id'] = $cmId;
                }
            }
            if ($cmId > 0) {
                $cmIds[$cmId] = true;
            }

            $ppId = self::pagoproveedorId($mov);
            if ($ppId <= 0) {
                $aid = self::asientoId($mov);
                $ppId = (int) ($ppPorAsiento[$aid] ?? 0);
                if ($ppId > 0) {
                    $contables[$i]['pagoproveedor_id'] = $ppId;
                }
            }
            if ($ppId > 0) {
                $ppIds[$ppId] = true;
            }
        }

        /** @var array<int, object{id: int, caja_movimiento_origen_id: ?int, caja_movimiento_revertido_por_id: ?int}> $cajaPorId */
        $cajaPorId = [];
        if ($cmIds !== [] && Schema::hasTable('caja_movimiento')) {
            $cajaPorId = Caja_Movimiento::query()
                ->whereIn('id', array_keys($cmIds))
                ->get(['id', 'caja_movimiento_origen_id', 'caja_movimiento_revertido_por_id'])
                ->keyBy('id')
                ->all();
        }

        /** @var array<int, object{id: int, tipocomprobante: ?string, detalle: ?string, pagoproveedor_origen_id: ?int, pagoproveedor_revertido_por_id: ?int}> $pagoPorId */
        $pagoPorId = [];
        $tieneOrigenPago = Schema::hasTable('pagoproveedor')
            && Schema::hasColumn('pagoproveedor', 'pagoproveedor_origen_id');
        if ($ppIds !== [] && $tieneOrigenPago) {
            $colsPago = ['id', 'tipocomprobante', 'detalle', 'pagoproveedor_origen_id'];
            if (Schema::hasColumn('pagoproveedor', 'pagoproveedor_revertido_por_id')) {
                $colsPago[] = 'pagoproveedor_revertido_por_id';
            }
            $pagoPorId = Pagoproveedor::query()
                ->whereIn('id', array_keys($ppIds))
                ->get($colsPago)
                ->keyBy('id')
                ->all();
        }

        foreach ($contables as $i => $mov) {
            if (! is_array($mov)) {
                continue;
            }

            $cmId = self::cajaMovimientoId($mov);
            $ref = null;
            $esAnulaCaja = false;
            if ($cmId > 0 && isset($cajaPorId[$cmId])) {
                $caja = $cajaPorId[$cmId];
                $origenId = (int) ($caja->caja_movimiento_origen_id ?? 0);
                $revertidoPor = (int) ($caja->caja_movimiento_revertido_por_id ?? 0);
                if ($origenId > 0) {
                    $ref = self::PREFIJO_CAJA.$origenId;
                    $esAnulaCaja = true;
                } elseif ($revertidoPor > 0) {
                    $ref = self::PREFIJO_CAJA.$cmId;
                }
            }

            $esAnulaPago = false;
            $esDevolucionRetencion = false;
            $ppId = self::pagoproveedorId($mov);
            $pago = $ppId > 0 ? ($pagoPorId[$ppId] ?? null) : null;
            if ($pago !== null) {
                $esDevolucionRetencion = PagoproveedorDevolucionRetencionSupport::esDevolucionDetalle((string) ($pago->detalle ?? ''));
            }
            if ($ref === null && $pago !== null) {
                $origenPago = (int) ($pago->pagoproveedor_origen_id ?? 0);
                $revertidoPago = (int) ($pago->pagoproveedor_revertido_por_id ?? 0);
                // Solo el AOP compensa al original. DEV RET y OPA sobrante también tienen origen, pero son pagos propios.
                if ($origenPago > 0 && strtoupper(trim((string) ($pago->tipocomprobante ?? ''))) === 'AOP') {
                    $ref = self::PREFIJO_PAGO.$origenPago;
                    $esAnulaPago = true;
                } elseif ($revertidoPago > 0) {
                    $ref = self::PREFIJO_PAGO.$ppId;
                }
            }

            $contables[$i]['caja_movimiento_id'] = $cmId > 0 ? $cmId : (int) ($mov['caja_movimiento_id'] ?? 0);
            $contables[$i]['asiento_id'] = self::asientoId($mov);
            $contables[$i]['ref_par_anulacion'] = $ref ?? '';
            $contables[$i]['es_anulacion_caja'] = $esAnulaCaja;
            $contables[$i]['es_anulacion_pago'] = $esAnulaPago;
            $contables[$i]['es_devolucion_retencion'] = $esDevolucionRetencion;
        }

        return $contables;
    }
}
