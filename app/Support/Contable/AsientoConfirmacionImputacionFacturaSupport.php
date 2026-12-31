<?php

declare(strict_types=1);

namespace App\Support\Contable;

use App\Models\Contable\Asiento;
use App\Support\Numerico\NumeroDecimalLocalSupport;
use Illuminate\Support\Facades\DB;

/**
 * En un asiento de factura (venta o comprobante de proveedor), quitar renglones
 * o cambiar una cuenta pide confirmación mostrando el antes y el después.
 */
final class AsientoConfirmacionImputacionFacturaSupport
{
    public const CAMPO = 'confirmar_cambio_imputacion';

    /**
     * @param  object|array<string, mixed>  $asiento
     */
    public static function aplica(object|array $asiento): bool
    {
        $venta = (int) (is_array($asiento) ? ($asiento['venta_id'] ?? 0) : ($asiento->venta_id ?? 0));
        $comprobante = (int) (is_array($asiento) ? ($asiento['comprobante_proveedor_id'] ?? 0) : ($asiento->comprobante_proveedor_id ?? 0));

        return $venta > 0 || $comprobante > 0;
    }

    /**
     * Null si no hace falta confirmar.
     *
     * @param  array<string, mixed>  $payload
     * @return array{motivos: list<string>, antes: list<array<string, string>>, despues: list<array<string, string>>}|null
     */
    public static function evaluar(Asiento $asiento, array $payload): ?array
    {
        if (! self::aplica($asiento)) {
            return null;
        }

        $asiento->loadMissing(['asiento_movimientos.cuentacontables', 'asiento_movimientos.centrocostos']);
        $antes = self::lineasDesdeMovimientos($asiento->asiento_movimientos ?? []);
        $despues = self::lineasDesdePayload($payload);

        $motivos = self::motivos($antes, $despues);
        if ($motivos === []) {
            return null;
        }

        return [
            'motivos' => $motivos,
            'antes' => $antes,
            'despues' => $despues,
        ];
    }

    /**
     * @param  list<array<string, string>>  $antes
     * @param  list<array<string, string>>  $despues
     * @return list<string>
     */
    public static function motivos(array $antes, array $despues): array
    {
        $motivos = [];
        if (count($despues) < count($antes)) {
            $motivos[] = 'Se quitaron renglones (antes '.count($antes).', ahora '.count($despues).').';
        }

        $cuentasAntes = self::cuentas($antes);
        $cuentasDespues = self::cuentas($despues);
        if ($cuentasAntes !== $cuentasDespues) {
            $motivos[] = 'Cambió la cuenta de uno o más renglones.';
        }

        return $motivos;
    }

    /**
     * @param  iterable<int, object|array<string, mixed>>  $movimientos
     * @return list<array<string, string>>
     */
    public static function lineasDesdeMovimientos(iterable $movimientos): array
    {
        $lineas = [];
        foreach ($movimientos as $mov) {
            $cuentaId = (int) (is_array($mov) ? ($mov['cuentacontable_id'] ?? 0) : ($mov->cuentacontable_id ?? 0));
            if ($cuentaId <= 0) {
                continue;
            }
            $monto = (float) (is_array($mov) ? ($mov['monto'] ?? 0) : ($mov->monto ?? 0));
            $cuenta = is_array($mov) ? null : ($mov->cuentacontables ?? null);
            $cc = is_array($mov) ? null : ($mov->centrocostos ?? null);
            $lineas[] = self::linea(
                $cuentaId,
                (string) ($cuenta->codigo ?? ''),
                (string) ($cuenta->nombre ?? ''),
                (string) ($cc->codigo ?? ''),
                $monto > 0 ? $monto : 0.0,
                $monto < 0 ? abs($monto) : 0.0
            );
        }

        return $lineas;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, string>>
     */
    public static function lineasDesdePayload(array $payload): array
    {
        $cuentas = array_values(is_array($payload['cuentacontable_ids'] ?? null) ? $payload['cuentacontable_ids'] : []);
        $debes = array_values(is_array($payload['debes'] ?? null) ? $payload['debes'] : []);
        $haberes = array_values(is_array($payload['haberes'] ?? null) ? $payload['haberes'] : []);
        $centros = array_values(is_array($payload['centrocosto_ids'] ?? null) ? $payload['centrocosto_ids'] : []);
        $centrosPrevios = array_values(is_array($payload['centrocosto_id_previo'] ?? null) ? $payload['centrocosto_id_previo'] : []);

        $idsCuenta = [];
        $idsCc = [];
        foreach ($cuentas as $i => $cuentaId) {
            $cuentaId = (int) $cuentaId;
            if ($cuentaId <= 0) {
                continue;
            }
            $idsCuenta[$cuentaId] = $cuentaId;
            $ccId = (int) ($centros[$i] ?? $centrosPrevios[$i] ?? 0);
            if ($ccId > 0) {
                $idsCc[$ccId] = $ccId;
            }
        }

        $cuentasDb = $idsCuenta === []
            ? collect()
            : DB::table('cuentacontable')->whereIn('id', array_values($idsCuenta))->get(['id', 'codigo', 'nombre'])->keyBy('id');
        $ccDb = $idsCc === []
            ? collect()
            : DB::table('centrocosto')->whereIn('id', array_values($idsCc))->get(['id', 'codigo'])->keyBy('id');

        $lineas = [];
        foreach ($cuentas as $i => $cuentaId) {
            $cuentaId = (int) $cuentaId;
            if ($cuentaId <= 0) {
                continue;
            }
            $debe = NumeroDecimalLocalSupport::aFloat($debes[$i] ?? null);
            $haber = NumeroDecimalLocalSupport::aFloat($haberes[$i] ?? null);
            if ($debe <= 0 && $haber <= 0) {
                continue;
            }
            $ccId = (int) ($centros[$i] ?? $centrosPrevios[$i] ?? 0);
            $cuenta = $cuentasDb->get($cuentaId);
            $cc = $ccId > 0 ? $ccDb->get($ccId) : null;
            $lineas[] = self::linea(
                $cuentaId,
                (string) ($cuenta->codigo ?? ''),
                (string) ($cuenta->nombre ?? ''),
                (string) ($cc->codigo ?? ''),
                $debe > 0 ? $debe : 0.0,
                $haber > 0 ? $haber : 0.0
            );
        }

        return $lineas;
    }

    /**
     * @return array<string, string>
     */
    private static function linea(int $cuentaId, string $codigo, string $nombre, string $cc, float $debe, float $haber): array
    {
        return [
            'cuenta_id' => (string) $cuentaId,
            'cuenta' => $codigo !== '' ? $codigo : (string) $cuentaId,
            'nombre' => $nombre,
            'centrocosto' => $cc,
            'debe' => $debe > 0 ? AsientoImportColumnasSupport::formatearImporte($debe) : '',
            'haber' => $haber > 0 ? AsientoImportColumnasSupport::formatearImporte($haber) : '',
        ];
    }

    /**
     * @param  list<array<string, string>>  $lineas
     * @return list<string>
     */
    private static function cuentas(array $lineas): array
    {
        $ids = array_map(static fn (array $linea): string => $linea['cuenta_id'], $lineas);
        sort($ids);

        return $ids;
    }
}
