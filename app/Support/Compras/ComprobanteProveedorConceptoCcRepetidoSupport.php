<?php

namespace App\Support\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Concepto_Ivacompra;
use App\Models\Contable\Centrocosto;
use App\Models\Contable\Cuentacontable;
use RuntimeException;

/**
 * Un prorrateo abre el mismo concepto en centros distintos.
 * Se compara concepto + cuenta + centro (en el reparto de gasto, cuenta + centro) y solo
 * en cuentas que manejan centro de costo.
 *
 * Importes iguales: el reparto quedó colapsado en un solo centro y no se graba.
 * Importes distintos: pueden ser cargos distintos del mismo centro; se avisa y se graba.
 */
final class ComprobanteProveedorConceptoCcRepetidoSupport
{
    /** El último renglón del prorrateo absorbe centavos; 1 peso cubre ese redondeo. */
    public const TOLERANCIA_IMPORTE = 1.00;

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @param  (callable(int): bool)|null  $manejaCentro  Por defecto, el atributo de la cuenta
     */
    public static function assertLineasConcepto(array $lineas, ?callable $manejaCentro = null): void
    {
        self::assertSinColapso(self::repetidosConcepto($lineas, $manejaCentro));
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @param  (callable(int): bool)|null  $manejaCentro
     */
    public static function assertLineasDebeGasto(array $lineas, ?callable $manejaCentro = null): void
    {
        self::assertSinColapso(self::repetidosDebeGasto($lineas, $manejaCentro));
    }

    public static function assertComprobante(Comprobante_Proveedor $comprobante): void
    {
        self::assertSinColapso(self::repetidosComprobante($comprobante));
    }

    /**
     * Repeticiones con importes distintos. No bloquean.
     *
     * @return list<array{cuenta_id: int, mensaje: string}>
     */
    public static function avisosComprobante(Comprobante_Proveedor $comprobante): array
    {
        $avisos = [];
        foreach (self::repetidosComprobante($comprobante) as $grupo) {
            if (self::esRepartoColapsado($grupo['importes'])) {
                continue;
            }
            $avisos[] = ['cuenta_id' => $grupo['cuenta_id'], 'mensaje' => self::mensajeAviso($grupo)];
        }

        return $avisos;
    }

    /**
     * Renglones que repiten concepto + cuenta + centro.
     *
     * Sin cuenta en el renglón (la define la OC o la COM) se compara igual: todavía no se
     * sabe si maneja centro, pero el renglón ya tiene uno cargado.
     *
     * @param  list<array<string, mixed>>  $lineas
     * @param  (callable(int): bool)|null  $manejaCentro
     * @return list<array{concepto_id: int, cuenta_id: int, centro_id: int, importes: list<float>}>
     */
    public static function repetidosConcepto(array $lineas, ?callable $manejaCentro = null): array
    {
        $renglones = [];
        foreach ($lineas as $linea) {
            $conceptoId = (int) ($linea['concepto_ivacompra_id'] ?? 0);
            if ($conceptoId > 0) {
                $renglones[] = [
                    $conceptoId,
                    (int) ($linea['cuentacontabledebe_id'] ?? 0),
                    (int) ($linea['centrocosto_id'] ?? 0),
                    abs((float) ($linea['monto'] ?? 0)),
                ];
            }
        }

        return self::agruparRepetidos($renglones, $manejaCentro);
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @param  (callable(int): bool)|null  $manejaCentro
     * @return list<array{concepto_id: int, cuenta_id: int, centro_id: int, importes: list<float>}>
     */
    public static function repetidosDebeGasto(array $lineas, ?callable $manejaCentro = null): array
    {
        $renglones = [];
        foreach ($lineas as $linea) {
            $cuentaId = (int) ($linea['cuentacontable_id'] ?? 0);
            if ($cuentaId > 0) {
                $renglones[] = [
                    0,
                    $cuentaId,
                    (int) ($linea['centrocosto_id'] ?? 0),
                    abs((float) ($linea['importe'] ?? 0)),
                ];
            }
        }

        return self::agruparRepetidos($renglones, $manejaCentro);
    }

    /**
     * @param  list<float>  $importes
     */
    public static function esRepartoColapsado(array $importes): bool
    {
        if (count($importes) < 2) {
            return false;
        }

        return (max($importes) - min($importes)) <= self::TOLERANCIA_IMPORTE;
    }

    /**
     * @return list<array{concepto_id: int, cuenta_id: int, centro_id: int, importes: list<float>}>
     */
    private static function repetidosComprobante(Comprobante_Proveedor $comprobante): array
    {
        $comprobante->loadMissing([
            'comprobante_proveedor_conceptos',
            'comprobante_proveedor_debe_gastos',
        ]);

        $conceptos = [];
        foreach ($comprobante->comprobante_proveedor_conceptos ?? [] as $fila) {
            $conceptos[] = [
                'concepto_ivacompra_id' => (int) ($fila->concepto_ivacompra_id ?? 0),
                'cuentacontabledebe_id' => (int) ($fila->cuentacontabledebe_id ?? 0),
                'centrocosto_id' => (int) ($fila->centrocosto_id ?? 0),
                'monto' => (float) ($fila->monto ?? 0),
            ];
        }

        $gastos = [];
        foreach ($comprobante->comprobante_proveedor_debe_gastos ?? [] as $fila) {
            $gastos[] = [
                'cuentacontable_id' => (int) ($fila->cuentacontable_id ?? 0),
                'centrocosto_id' => (int) ($fila->centrocosto_id ?? 0),
                'importe' => (float) ($fila->importe ?? 0),
            ];
        }

        return array_merge(self::repetidosConcepto($conceptos), self::repetidosDebeGasto($gastos));
    }

    /**
     * @param  list<array{0: int, 1: int, 2: int, 3: float}>  $renglones  [concepto, cuenta, centro, importe]
     * @param  (callable(int): bool)|null  $manejaCentro
     * @return list<array{concepto_id: int, cuenta_id: int, centro_id: int, importes: list<float>}>
     */
    private static function agruparRepetidos(array $renglones, ?callable $manejaCentro): array
    {
        $manejaCentro ??= static fn (int $cuentaId): bool => ComprobanteProveedorCentrocostoSupport::cuentaManejaCentrocosto($cuentaId);

        $grupos = [];
        foreach ($renglones as [$conceptoId, $cuentaId, $centroId, $importe]) {
            if ($centroId <= 0 || $importe < 0.0001) {
                continue;
            }
            $clave = $conceptoId.'|'.$cuentaId.'|'.$centroId;
            $grupos[$clave] ??= [
                'concepto_id' => $conceptoId,
                'cuenta_id' => $cuentaId,
                'centro_id' => $centroId,
                'importes' => [],
            ];
            $grupos[$clave]['importes'][] = $importe;
        }

        return array_values(array_filter(
            $grupos,
            static fn (array $g): bool => count($g['importes']) > 1
                && ($g['cuenta_id'] <= 0 || $manejaCentro($g['cuenta_id']))
        ));
    }

    /**
     * @param  list<array{concepto_id: int, cuenta_id: int, centro_id: int, importes: list<float>}>  $repetidos
     */
    private static function assertSinColapso(array $repetidos): void
    {
        foreach ($repetidos as $grupo) {
            if (self::esRepartoColapsado($grupo['importes'])) {
                throw new RuntimeException(self::mensajeBloqueo($grupo));
            }
        }
    }

    /** @param  array{concepto_id: int, cuenta_id: int, centro_id: int, importes: list<float>}  $grupo */
    private static function mensajeBloqueo(array $grupo): string
    {
        return 'No se puede grabar: '.self::etiquetaGrupo($grupo).' e importes iguales ('
            .number_format((float) min($grupo['importes']), 2, ',', '.').'). '
            .'Si es un prorrateo, cada renglón tiene que ir a un centro distinto '
            .'(solapa Asiento → Prorratear cuenta por CC). '
            .'Si todo corresponde al mismo centro, unifique el importe en un solo renglón.';
    }

    /** @param  array{concepto_id: int, cuenta_id: int, centro_id: int, importes: list<float>}  $grupo */
    private static function mensajeAviso(array $grupo): string
    {
        $importes = implode(' / ', array_map(
            static fn (float $importe): string => number_format($importe, 2, ',', '.'),
            $grupo['importes']
        ));

        return 'Revise los centros de costo: '.self::etiquetaGrupo($grupo).' ('.$importes.'). '
            .'Si es un prorrateo, cada renglón va a un centro distinto. Es un aviso: no impide grabar.';
    }

    /** @param  array{concepto_id: int, cuenta_id: int, centro_id: int, importes: list<float>}  $grupo */
    private static function etiquetaGrupo(array $grupo): string
    {
        $veces = ' está '.count($grupo['importes']).' veces con ';
        $centro = 'el centro de costo '.self::etiquetaCc($grupo['centro_id']);
        if ($grupo['concepto_id'] <= 0) {
            return 'la cuenta '.self::etiquetaCuenta($grupo['cuenta_id']).$veces.$centro;
        }

        return '«'.self::etiquetaConcepto($grupo['concepto_id']).'»'.$veces
            .($grupo['cuenta_id'] > 0 ? 'la cuenta '.self::etiquetaCuenta($grupo['cuenta_id']).' y ' : '')
            .$centro;
    }

    private static function etiquetaConcepto(int $conceptoId): string
    {
        try {
            $nombre = trim((string) Concepto_Ivacompra::query()->whereKey($conceptoId)->value('nombre'));
            if ($nombre !== '') {
                return $nombre;
            }
        } catch (\Throwable) {
            // Sin conexión (test unitario): el id alcanza para cortar el grabado.
        }

        return 'concepto #'.$conceptoId;
    }

    private static function etiquetaCuenta(int $cuentaId): string
    {
        try {
            $cuenta = Cuentacontable::query()->whereKey($cuentaId)->first(['codigo', 'nombre']);
            if ($cuenta) {
                return trim((string) $cuenta->codigo.' '.$cuenta->nombre);
            }
        } catch (\Throwable) {
            // Sin conexión (test unitario).
        }

        return '#'.$cuentaId;
    }

    private static function etiquetaCc(int $ccId): string
    {
        try {
            $cc = Centrocosto::query()->whereKey($ccId)->first(['codigo', 'nombre']);
            if ($cc) {
                return trim((string) $cc->codigo.' '.$cc->nombre);
            }
        } catch (\Throwable) {
            // Sin conexión (test unitario).
        }

        return '#'.$ccId;
    }
}
