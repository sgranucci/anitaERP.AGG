<?php

namespace App\Support\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Contable\Centrocosto;
use App\Models\Contable\Cuentacontable;
use Illuminate\Support\Facades\DB;

/**
 * Avisa (no bloquea) cuando una cuenta que el proveedor siempre trae repartida entre
 * varios centros de costo quedó con los renglones en un mismo centro.
 *
 * Complementa a ComprobanteProveedorConceptoCcRepetidoSupport: ese corta importes iguales
 * y, con historial, algunos repartos de importes distintos. Acá se avisa el resto y se
 * dice entre qué centros se reparte habitualmente (FIS C-3-3853).
 *
 * Una factura de un solo renglón no se avisa: suele ser un cargo real de un centro.
 */
final class ComprobanteProveedorRepartoHistoricoSupport
{
    /** Comprobantes anteriores del proveedor, con la misma cuenta, que se miran. */
    private const HISTORIAL_MAXIMO = 24;

    /** Puntos porcentuales de diferencia admitidos entre un renglón y el del historial. */
    private const TOLERANCIA_PROPORCION = 0.5;

    /** Con una sola coincidencia de proporciones puede ser casualidad. */
    private const COINCIDENCIAS_MINIMAS = 2;

    private const RECIENTES = 6;

    private const RECIENTES_REPARTIDOS_MINIMO = 5;

    /**
     * @param  list<array<string, mixed>>  $lineas  cuentacontable_id, centrocosto_id, debe, haber
     * @return array<int, string>  Aviso por cuentacontable_id
     */
    public static function avisos(Comprobante_Proveedor $comprobante, array $lineas): array
    {
        $empresaId = (int) ($comprobante->empresa_id ?? 0);
        $proveedorId = (int) ($comprobante->proveedor_id ?? 0);
        if ($empresaId <= 0 || $proveedorId <= 0) {
            return [];
        }

        $fecha = ComprobanteProveedorFechaContableSupport::formatear($comprobante->fechacomprobante ?? null)
            ?? now()->format('Y-m-d');

        $avisos = [];
        foreach (self::agruparPorCuenta($lineas) as $grupo) {
            if (! self::tieneCentroRepetido($grupo['renglones'])) {
                continue;
            }
            $historial = self::historial(
                $empresaId,
                $proveedorId,
                $grupo['cuenta_id'],
                $grupo['lado'],
                $fecha,
                (int) ($comprobante->id ?? 0),
            );
            $centros = self::centrosEsperados($grupo['renglones'], $historial);
            if ($centros !== null) {
                $avisos[$grupo['cuenta_id']] = self::mensaje($grupo['cuenta_id'], $grupo['renglones'], $centros);
            }
        }

        return $avisos;
    }

    /**
     * Centros del reparto habitual, de mayor a menor importe. Null = no hay nada que avisar.
     *
     * @param  list<array{0: int, 1: float}>  $actual  [centrocosto_id, importe]
     * @param  list<list<array{0: int, 1: float}>>  $historial  del más reciente al más viejo
     * @return list<int>|null
     */
    public static function centrosEsperados(array $actual, array $historial): ?array
    {
        if (! self::tieneCentroRepetido($actual)) {
            return null;
        }

        $proporciones = self::proporciones($actual);
        $coincidencias = [];
        foreach ($historial as $previo) {
            if (count($previo) !== count($actual) || self::tieneCentroRepetido($previo)) {
                continue;
            }
            $anteriores = self::proporciones($previo);
            foreach ($proporciones as $i => [, $porcentaje]) {
                if (abs($porcentaje - $anteriores[$i][1]) > self::TOLERANCIA_PROPORCION) {
                    continue 2;
                }
            }
            $coincidencias[] = array_column($anteriores, 0);
        }
        if (count($coincidencias) >= self::COINCIDENCIAS_MINIMAS) {
            return self::masFrecuente($coincidencias);
        }

        if (self::cantidadCentros($actual) > 1) {
            return null;
        }
        $repartidos = array_values(array_filter(
            array_slice($historial, 0, self::RECIENTES),
            static fn (array $previo) => self::cantidadCentros($previo) > 1
        ));
        if (count($repartidos) < self::RECIENTES_REPARTIDOS_MINIMO) {
            return null;
        }

        return array_values(array_unique(array_column(self::proporciones($repartidos[0]), 0)));
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @return array<string, array{cuenta_id: int, lado: string, renglones: list<array{0: int, 1: float}>}>
     */
    private static function agruparPorCuenta(array $lineas): array
    {
        $grupos = [];
        foreach ($lineas as $linea) {
            $cuentaId = (int) ($linea['cuentacontable_id'] ?? 0);
            $centroId = (int) ($linea['centrocosto_id'] ?? 0);
            $debe = (float) ($linea['debe'] ?? 0);
            $haber = (float) ($linea['haber'] ?? 0);
            $importe = $debe > 0 ? $debe : $haber;
            if ($cuentaId <= 0 || $centroId <= 0 || $importe < 0.0001) {
                continue;
            }
            $lado = $debe > 0 ? 'D' : 'H';
            $clave = $cuentaId.'|'.$lado;
            $grupos[$clave] ??= ['cuenta_id' => $cuentaId, 'lado' => $lado, 'renglones' => []];
            $grupos[$clave]['renglones'][] = [$centroId, $importe];
        }

        return $grupos;
    }

    /**
     * @return list<list<array{0: int, 1: float}>>
     */
    private static function historial(
        int $empresaId,
        int $proveedorId,
        int $cuentaId,
        string $lado,
        string $fechaHasta,
        int $excluirId,
    ): array {
        $signo = $lado === 'D' ? '>' : '<';

        $asientoIds = DB::table('comprobante_proveedor as cp')
            ->where('cp.empresa_id', $empresaId)
            ->where('cp.proveedor_id', $proveedorId)
            ->where('cp.id', '<>', $excluirId)
            ->where('cp.fechacomprobante', '<=', $fechaHasta)
            ->whereNotNull('cp.asiento_id')
            ->whereExists(static fn ($q) => $q->select(DB::raw(1))
                ->from('asiento_movimiento as am')
                ->whereColumn('am.asiento_id', 'cp.asiento_id')
                ->where('am.cuentacontable_id', $cuentaId)
                ->whereNotNull('am.centrocosto_id')
                ->where('am.monto', $signo, 0))
            ->orderByDesc('cp.fechacomprobante')
            ->orderByDesc('cp.id')
            ->limit(self::HISTORIAL_MAXIMO)
            ->pluck('cp.asiento_id')
            ->map(static fn ($id) => (int) $id)
            ->all();
        if ($asientoIds === []) {
            return [];
        }

        $porAsiento = array_fill_keys($asientoIds, []);
        $movimientos = DB::table('asiento_movimiento')
            ->whereIn('asiento_id', $asientoIds)
            ->where('cuentacontable_id', $cuentaId)
            ->whereNotNull('centrocosto_id')
            ->where('monto', $signo, 0)
            ->orderBy('id')
            ->get(['asiento_id', 'centrocosto_id', 'monto']);
        foreach ($movimientos as $mov) {
            $porAsiento[(int) $mov->asiento_id][] = [(int) $mov->centrocosto_id, abs((float) $mov->monto)];
        }

        return array_values(array_filter($porAsiento));
    }

    /**
     * @param  list<array{0: int, 1: float}>  $renglones
     * @return list<array{0: int, 1: float}> [centrocosto_id, porcentaje], de mayor a menor
     */
    private static function proporciones(array $renglones): array
    {
        $total = array_sum(array_column($renglones, 1));
        if ($total <= 0) {
            return array_map(static fn (array $r) => [$r[0], 0.0], $renglones);
        }
        $filas = array_map(static fn (array $r) => [$r[0], $r[1] / $total * 100], $renglones);
        // Redondeo solo para ordenar: en partes iguales el centavo del último renglón no cambia el orden.
        usort($filas, static fn (array $a, array $b) => (round($b[1], 1) <=> round($a[1], 1)) ?: ($a[0] <=> $b[0]));

        return $filas;
    }

    /** @param  list<array{0: int, 1: float}>  $renglones */
    private static function cantidadCentros(array $renglones): int
    {
        return count(array_unique(array_column($renglones, 0)));
    }

    /** @param  list<array{0: int, 1: float}>  $renglones */
    private static function tieneCentroRepetido(array $renglones): bool
    {
        return self::cantidadCentros($renglones) < count($renglones);
    }

    /**
     * @param  list<list<int>>  $repartos
     * @return list<int>
     */
    private static function masFrecuente(array $repartos): array
    {
        $conteo = array_count_values(array_map(static fn (array $r) => implode(',', $r), $repartos));
        arsort($conteo);

        return array_map('intval', explode(',', (string) array_key_first($conteo)));
    }

    /**
     * @param  list<array{0: int, 1: float}>  $renglones
     * @param  list<int>  $centrosEsperados
     */
    private static function mensaje(int $cuentaId, array $renglones, array $centrosEsperados): string
    {
        $centrosActuales = array_values(array_unique(array_column($renglones, 0)));
        $codigos = Centrocosto::query()
            ->whereIn('id', array_merge($centrosActuales, $centrosEsperados))
            ->pluck('codigo', 'id');
        $listar = static fn (array $ids) => implode(', ', array_map(
            static fn (int $id) => trim((string) ($codigos[$id] ?? '#'.$id)),
            $ids
        ));
        $cuenta = Cuentacontable::query()->whereKey($cuentaId)->first(['codigo', 'nombre']);
        $etiqueta = $cuenta ? trim($cuenta->codigo.' '.$cuenta->nombre) : '#'.$cuentaId;

        return 'Revise los centros de costo: la cuenta '.$etiqueta.' tiene '.count($renglones)
            .' renglones en '.$listar($centrosActuales)
            .', y este proveedor la reparte habitualmente entre '.$listar($centrosEsperados)
            .' (de mayor a menor importe). Es un aviso: no impide grabar.';
    }
}
