<?php

namespace App\Support\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Concepto_Ivacompra;
use App\Models\Contable\Centrocosto;
use App\Models\Contable\Cuentacontable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Un prorrateo abre el mismo concepto en centros distintos.
 * Se compara concepto + cuenta + centro (en el reparto de gasto, cuenta + centro) y solo
 * en cuentas que manejan centro de costo.
 *
 * No se graba si:
 * 1. Los importes repetidos son iguales (o difieren en hasta $1).
 * 2. Esos importes coinciden con una factura anterior del proveedor ya abierta en varios centros.
 * 3. Hay N renglones en un solo centro, la cuenta de esta factura tiene un solo centro,
 *    y el proveedor ya usó N centros en esa cuenta.
 *
 * Importes distintos, un solo centro, y el proveedor nunca repartió esa cuenta: se avisa y se graba.
 * Si la factura ya usa varios centros en la cuenta, la repetición dentro de un centro se toma
 * como detalle de esa sala y no se corta por historial.
 * La consulta de historial solo corre cuando hay renglones repetidos con importes distintos.
 */
final class ComprobanteProveedorConceptoCcRepetidoSupport
{
    /** El último renglón del prorrateo absorbe centavos; 1 peso cubre ese redondeo. */
    public const TOLERANCIA_IMPORTE = 1.00;

    /** Comprobantes anteriores del proveedor que se miran cuando hay repetición. */
    private const HISTORIAL_MAXIMO = 24;

    /** @var array<string, array<int, list<array{centros: int, importes: list<float>}>>> */
    private static array $historialCache = [];

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @param  (callable(int): bool)|null  $manejaCentro  Por defecto, el atributo de la cuenta
     */
    public static function assertLineasConcepto(
        array $lineas,
        ?callable $manejaCentro = null,
        ?Comprobante_Proveedor $comprobante = null,
    ): void {
        self::assertSinColapso(self::repetidosConcepto($lineas, $manejaCentro));
        if ($comprobante !== null) {
            self::assertHistorialSiCorresponde($comprobante, $lineas, null, $manejaCentro);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @param  (callable(int): bool)|null  $manejaCentro
     */
    public static function assertLineasDebeGasto(
        array $lineas,
        ?callable $manejaCentro = null,
        ?Comprobante_Proveedor $comprobante = null,
    ): void {
        self::assertSinColapso(self::repetidosDebeGasto($lineas, $manejaCentro));
        if ($comprobante !== null) {
            self::assertHistorialSiCorresponde($comprobante, null, $lineas, $manejaCentro);
        }
    }

    public static function assertComprobante(Comprobante_Proveedor $comprobante): void
    {
        self::assertSinColapso(self::repetidosComprobante($comprobante));
        [$conceptos, $gastos] = self::lineasDesdeComprobante($comprobante);
        self::assertHistorialSiCorresponde($comprobante, $conceptos, $gastos, null);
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
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    public static function mismosImportes(array $a, array $b): bool
    {
        if (count($a) < 2 || count($a) !== count($b)) {
            return false;
        }

        $izq = array_map(static fn ($v): float => abs((float) $v), $a);
        $der = array_map(static fn ($v): float => abs((float) $v), $b);
        sort($izq, SORT_NUMERIC);
        sort($der, SORT_NUMERIC);

        foreach ($izq as $i => $importe) {
            if (abs($importe - $der[$i]) > self::TOLERANCIA_IMPORTE) {
                return false;
            }
        }

        return true;
    }

    /**
     * Historial ya cargado: no consulta la base. Null = no hay corte por estas reglas.
     *
     * @param  list<float>  $importes
     * @param  list<array{centros: int, importes: list<float>}>  $historialCuenta
     */
    public static function motivoBloqueoHistorial(
        array $importes,
        int $centrosEnCuenta,
        array $historialCuenta,
    ): ?string {
        if (count($importes) < 2 || $centrosEnCuenta >= 2) {
            return null;
        }

        $repartidos = [];
        foreach ($historialCuenta as $previo) {
            $centros = (int) ($previo['centros'] ?? 0);
            $previos = $previo['importes'] ?? [];
            if ($centros < 2 || ! is_array($previos)) {
                continue;
            }
            $repartidos[] = $centros;
            if (self::mismosImportes($importes, $previos)) {
                return 'importes';
            }
        }
        if ($repartidos === []) {
            return null;
        }

        $n = count($importes);
        foreach ($repartidos as $centros) {
            if ($centros === $n) {
                return 'centros';
            }
        }

        return null;
    }

    /**
     * @return list<array{concepto_id: int, cuenta_id: int, centro_id: int, importes: list<float>}>
     */
    private static function repetidosComprobante(Comprobante_Proveedor $comprobante): array
    {
        [$conceptos, $gastos] = self::lineasDesdeComprobante($comprobante);

        return array_merge(self::repetidosConcepto($conceptos), self::repetidosDebeGasto($gastos));
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private static function lineasDesdeComprobante(Comprobante_Proveedor $comprobante): array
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

        return [$conceptos, $gastos];
    }

    /**
     * @param  list<array<string, mixed>>|null  $conceptos
     * @param  list<array<string, mixed>>|null  $gastos
     * @param  (callable(int): bool)|null  $manejaCentro
     */
    private static function assertHistorialSiCorresponde(
        Comprobante_Proveedor $comprobante,
        ?array $conceptos,
        ?array $gastos,
        ?callable $manejaCentro,
    ): void {
        $empresaId = (int) ($comprobante->empresa_id ?? 0);
        $proveedorId = (int) ($comprobante->proveedor_id ?? 0);
        if ($empresaId <= 0 || $proveedorId <= 0) {
            return;
        }

        $conceptosPropios = $conceptos ?? [];
        $gastosPropios = $gastos ?? [];
        $repetidos = array_merge(
            self::repetidosConcepto($conceptosPropios, $manejaCentro),
            self::repetidosDebeGasto($gastosPropios, $manejaCentro),
        );
        $aMirar = [];
        foreach ($repetidos as $grupo) {
            if (! self::esRepartoColapsado($grupo['importes']) && $grupo['cuenta_id'] > 0) {
                $aMirar[] = $grupo;
            }
        }
        if ($aMirar === []) {
            return;
        }

        [$conceptosGuardados, $gastosGuardados] = self::lineasDesdeComprobanteSiHayId($comprobante);
        $conceptos = $conceptos ?? $conceptosGuardados;
        $gastos = $gastos ?? $gastosGuardados;
        $centrosPorCuenta = self::centrosPorCuenta($conceptos, $gastos);
        $cuentas = [];
        foreach ($aMirar as $grupo) {
            if (($centrosPorCuenta[$grupo['cuenta_id']] ?? 0) >= 2) {
                continue;
            }
            $cuentas[$grupo['cuenta_id']] = $grupo['cuenta_id'];
        }
        if ($cuentas === []) {
            return;
        }

        $historial = self::historialPorCuentas(
            $empresaId,
            $proveedorId,
            array_values($cuentas),
            (int) ($comprobante->id ?? 0),
        );

        foreach ($aMirar as $grupo) {
            $cuentaId = $grupo['cuenta_id'];
            if (($centrosPorCuenta[$cuentaId] ?? 0) >= 2) {
                continue;
            }
            $motivo = self::motivoBloqueoHistorial(
                $grupo['importes'],
                $centrosPorCuenta[$cuentaId] ?? 1,
                $historial[$cuentaId] ?? [],
            );
            if ($motivo !== null) {
                throw new RuntimeException(self::mensajeBloqueoHistorial($grupo, $motivo));
            }
        }
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private static function lineasDesdeComprobanteSiHayId(Comprobante_Proveedor $comprobante): array
    {
        if ((int) ($comprobante->id ?? 0) <= 0) {
            return [[], []];
        }

        return self::lineasDesdeComprobante($comprobante);
    }

    /**
     * @param  list<array<string, mixed>>  $conceptos
     * @param  list<array<string, mixed>>  $gastos
     * @return array<int, int>  cuenta_id → cantidad de centros distintos
     */
    private static function centrosPorCuenta(array $conceptos, array $gastos): array
    {
        $porCuenta = [];
        foreach ($gastos as $linea) {
            $cuentaId = (int) ($linea['cuentacontable_id'] ?? 0);
            $centroId = (int) ($linea['centrocosto_id'] ?? 0);
            if ($cuentaId > 0 && $centroId > 0) {
                $porCuenta[$cuentaId][$centroId] = $centroId;
            }
        }
        foreach ($conceptos as $linea) {
            $cuentaId = (int) ($linea['cuentacontabledebe_id'] ?? 0);
            $centroId = (int) ($linea['centrocosto_id'] ?? 0);
            if ($cuentaId > 0 && $centroId > 0) {
                $porCuenta[$cuentaId][$centroId] = $centroId;
            }
        }

        $out = [];
        foreach ($porCuenta as $cuentaId => $centros) {
            $out[$cuentaId] = count($centros);
        }

        return $out;
    }

    /**
     * @param  list<int>  $cuentaIds
     * @return array<int, list<array{centros: int, importes: list<float>}>>
     */
    private static function historialPorCuentas(
        int $empresaId,
        int $proveedorId,
        array $cuentaIds,
        int $excluirId,
    ): array {
        sort($cuentaIds);
        $clave = $empresaId.'|'.$proveedorId.'|'.$excluirId.'|'.implode(',', $cuentaIds);
        if (array_key_exists($clave, self::$historialCache)) {
            return self::$historialCache[$clave];
        }

        $ids = DB::table('comprobante_proveedor')
            ->where('empresa_id', $empresaId)
            ->where('proveedor_id', $proveedorId)
            ->where('id', '<>', $excluirId)
            ->where('estado', '<>', ComprobanteProveedorEstados::ANULADO)
            ->orderByDesc('fechacomprobante')
            ->orderByDesc('id')
            ->limit(self::HISTORIAL_MAXIMO)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        if ($ids === []) {
            return self::$historialCache[$clave] = [];
        }

        $gastosPorCp = [];
        $gastos = DB::table('comprobante_proveedor_debe_gasto')
            ->whereIn('comprobante_proveedor_id', $ids)
            ->whereIn('cuentacontable_id', $cuentaIds)
            ->whereNotNull('centrocosto_id')
            ->get(['comprobante_proveedor_id', 'cuentacontable_id', 'centrocosto_id', 'importe']);
        foreach ($gastos as $fila) {
            $importe = abs((float) $fila->importe);
            $centroId = (int) $fila->centrocosto_id;
            if ($importe < 0.0001 || $centroId <= 0) {
                continue;
            }
            $cpId = (int) $fila->comprobante_proveedor_id;
            $cuentaId = (int) $fila->cuentacontable_id;
            $gastosPorCp[$cpId][$cuentaId]['centros'][$centroId] = $centroId;
            $gastosPorCp[$cpId][$cuentaId]['importes'][] = $importe;
        }

        $conceptosPorCp = [];
        $conceptos = DB::table('comprobante_proveedor_concepto')
            ->whereIn('comprobante_proveedor_id', $ids)
            ->whereIn('cuentacontabledebe_id', $cuentaIds)
            ->whereNotNull('centrocosto_id')
            ->get(['comprobante_proveedor_id', 'cuentacontabledebe_id', 'centrocosto_id', 'monto']);
        foreach ($conceptos as $fila) {
            $importe = abs((float) $fila->monto);
            $centroId = (int) $fila->centrocosto_id;
            if ($importe < 0.0001 || $centroId <= 0) {
                continue;
            }
            $cpId = (int) $fila->comprobante_proveedor_id;
            $cuentaId = (int) $fila->cuentacontabledebe_id;
            $conceptosPorCp[$cpId][$cuentaId]['centros'][$centroId] = $centroId;
            $conceptosPorCp[$cpId][$cuentaId]['importes'][] = $importe;
        }

        $historial = array_fill_keys($cuentaIds, []);
        foreach ($ids as $cpId) {
            foreach ($cuentaIds as $cuentaId) {
                $fuente = $gastosPorCp[$cpId][$cuentaId] ?? $conceptosPorCp[$cpId][$cuentaId] ?? null;
                if ($fuente === null) {
                    continue;
                }
                $historial[$cuentaId][] = [
                    'centros' => count($fuente['centros']),
                    'importes' => $fuente['importes'],
                ];
            }
        }

        return self::$historialCache[$clave] = $historial;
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
    private static function mensajeBloqueoHistorial(array $grupo, string $motivo): string
    {
        $detalle = $motivo === 'importes'
            ? 'coinciden con una factura anterior de este proveedor ya repartida en varios centros'
            : 'el proveedor ya usó '.count($grupo['importes']).' centros en esa cuenta';

        return 'No se puede grabar: '.self::etiquetaGrupo($grupo).' e importes distintos. '
            .$detalle.'. '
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
