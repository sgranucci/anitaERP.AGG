<?php

declare(strict_types=1);

namespace App\Support\Compras;

use App\Models\Compras\Ordencompra;
use App\Models\Contable\Asiento;
use App\Models\Stock\Recepcion_Proveedor;
use App\Support\Contable\CuentaAutomaticaClaves;
use App\Support\Contable\CuentaAutomaticaResolver;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Anticipo disponible que una COM no canceló: la OC tiene saldo en cuentas de anticipo
 * y la recepción acreditó provisión de facturas a recibir (OC 217717, COM 170592).
 *
 * Mira cualquier tratamiento de la OC y las tres cuentas de anticipo de la recepción.
 * Solo alerta por COM generadas en el ERP desde la fecha de la primera factura anticipada.
 * Los asientos manuales que referencian la OC (reclasificaciones) se descuentan.
 */
final class AnticipoSinAplicarComSupport
{
    private const ORIGEN_ANITA = 'ANITA_IMPORT';

    /**
     * @param  ?string  $desde  Primera fecha de COM que puede alertar (Y-m-d); null = todas.
     * @return array{casos: list<array<string, mixed>>, error_anita: ?string}
     */
    public function auditar(int $empresaId, float $tolerancia, ?string $desde = null): array
    {
        $vacio = ['casos' => [], 'error_anita' => null];
        $anticipos = AnticipoFacturaSinOcAnitaSupport::cuentasAnticipo($empresaId);
        $provision = (int) (CuentaAutomaticaResolver::resolverId($empresaId, CuentaAutomaticaClaves::RECEPCION_PROVISION_FACTURAS) ?? 0);
        if ($anticipos === [] || $provision <= 0) {
            return $vacio;
        }
        $tolerancia = abs($tolerancia);
        $cuentas = array_merge($anticipos, [$provision]);

        /** @var array<int, array{facturas: list<array<string, mixed>>, coms: array<int, array<string, mixed>>, ajustes: list<array<string, mixed>>, sin_oc: list<string>}> $datos */
        $datos = [];
        $vacia = ['facturas' => [], 'coms' => [], 'ajustes' => [], 'sin_oc' => []];

        foreach ($this->facturasVinculadas($empresaId, $anticipos) as $fila) {
            $ocId = (int) $fila->ordencompra_id;
            $datos[$ocId] ??= $vacia;
            $datos[$ocId]['facturas'][] = $this->movimiento($fila);
        }

        $sinOc = AnticipoFacturaSinOcAnitaSupport::porOrden(
            AnticipoFacturaSinOcAnitaSupport::candidatas($empresaId, $anticipos)
        );
        foreach ($sinOc['por_oc'] as $numeroOc => $facturas) {
            $oc = DB::table('ordencompra')->where('empresa_id', $empresaId)
                ->where('numeroordencompra', $numeroOc)->first(['id', 'proveedor_id']);
            if ($oc === null) {
                continue;
            }
            foreach ($facturas as $factura) {
                if ((int) $oc->proveedor_id !== (int) $factura['proveedor_id']) {
                    continue;
                }
                $ocId = (int) $oc->id;
                $datos[$ocId] ??= $vacia;
                $datos[$ocId]['sin_oc'][] = sprintf('%s %s-%d-%d', $factura['tipo'], $factura['letra'], $factura['sucursal'], $factura['nro']);
                $movs = DB::table('asiento_movimiento')->where('asiento_id', $factura['asiento_id'])
                    ->whereIn('cuentacontable_id', $anticipos)
                    ->get(['cuentacontable_id', 'monto', 'moneda_id', 'cotizacion']);
                foreach ($movs as $mov) {
                    $mov->fecha = $factura['fecha'];
                    $datos[$ocId]['facturas'][] = $this->movimiento($mov);
                }
            }
        }
        if ($datos === []) {
            return ['error_anita' => $sinOc['error']] + $vacio;
        }

        $ordenes = [];
        foreach (array_chunk(array_keys($datos), 500) as $lote) {
            foreach (Ordencompra::query()->whereIn('id', $lote)->get() as $oc) {
                $ordenes[(int) $oc->id] = $oc;
            }
            foreach ($this->recepciones($lote, $cuentas) as $fila) {
                $ocId = (int) $fila->ordencompra_id;
                $recId = (int) $fila->recepcion_id;
                $datos[$ocId]['coms'][$recId] ??= [
                    'id' => $recId,
                    'numero' => (string) $fila->numerorecepcion,
                    'fecha' => substr((string) $fila->fecha, 0, 10),
                    'devolucion' => $fila->tipo === Recepcion_Proveedor::TIPO_DEVOLUCION,
                    'erp' => (string) $fila->origen_carga !== self::ORIGEN_ANITA,
                    'movs' => [],
                ];
                $datos[$ocId]['coms'][$recId]['movs'][] = $this->movimiento($fila);
            }
        }

        $ocPorNumero = [];
        foreach ($ordenes as $ocId => $oc) {
            $ocPorNumero[(int) $oc->numeroordencompra] = $ocId;
        }
        foreach ($this->ajustesManuales($empresaId, $cuentas, $provision, $ocPorNumero) as [$ocId, $mov]) {
            $datos[$ocId]['ajustes'][] = $mov;
        }

        $monedaLocal = ProveedorCuentacorrienteAplicacionLiquidacionSupport::monedaLocalId();
        $casos = [];
        foreach ($datos as $ocId => $d) {
            $oc = $ordenes[$ocId] ?? null;
            if ($oc === null || (bool) $oc->es_contrato) {
                continue;
            }
            $coms = array_values($d['coms']);
            usort($coms, static fn (array $a, array $b): int => [$a['fecha'], $a['id']] <=> [$b['fecha'], $b['id']]);

            $pct = AnticipoProrrateoComSupport::pct($oc);
            $r = self::evaluar($d['facturas'], $coms, $d['ajustes'], $provision, $monedaLocal, $tolerancia, $pct, $desde);
            if ($pct !== null && $r['sin_aplicar'] > 0) {
                $ultima = null;
                foreach ($coms as $com) {
                    if (! $com['devolucion']) {
                        $ultima = $com['id'];
                    }
                }
                if ($ultima !== null && AnticipoProrrateoComSupport::completaOc($oc, $ultima)) {
                    $r = self::evaluar($d['facturas'], $coms, $d['ajustes'], $provision, $monedaLocal, $tolerancia, null, $desde);
                }
            }

            if ($r['sin_aplicar'] <= 0) {
                continue;
            }
            $casos[] = $r + [
                'ordencompra_id' => $ocId,
                'numeroordencompra' => (string) $oc->numeroordencompra,
                'tratamiento' => trim((string) $oc->tratamiento),
                'proveedor_id' => (int) $oc->proveedor_id,
                'motivo' => self::motivo(ComprobanteProveedorFlujoOcComFacSupport::esOcAnticipada($oc), $d['sin_oc']),
            ];
        }

        return [
            'casos' => $this->enriquecer($casos),
            'error_anita' => $sinOc['error'],
        ];
    }

    /**
     * Neto por OC de los asientos manuales que mueven importes entre anticipo y provisión.
     *
     * @return array<int, list<array{cuenta: int, monto: float, moneda: int, cot: float, fecha: string}>>
     */
    public function reclasificacionesManuales(int $empresaId, int $cuentaId): array
    {
        $provision = (int) (CuentaAutomaticaResolver::resolverId($empresaId, CuentaAutomaticaClaves::RECEPCION_PROVISION_FACTURAS) ?? 0);
        if ($cuentaId <= 0 || $provision <= 0) {
            return [];
        }
        $ocPorNumero = DB::table('ordencompra')->where('empresa_id', $empresaId)
            ->where('numeroordencompra', '>', 0)
            ->pluck('id', 'numeroordencompra')
            ->map(static fn ($id): int => (int) $id)->all();

        $out = [];
        foreach ($this->ajustesManuales($empresaId, [$cuentaId, $provision], $provision, $ocPorNumero) as [$ocId, $mov]) {
            if ($mov['reclasifica'] && $mov['cuenta'] === $cuentaId) {
                $out[$ocId][] = $mov;
            }
        }

        return $out;
    }

    /**
     * Importes con signo contable (Debe +, Haber −).
     *
     * @param  list<array{cuenta: int, monto: float, moneda: int, cot: float, fecha: string}>  $facturas
     * @param  list<array{id: int, numero: string, fecha: string, devolucion: bool, erp: bool, movs: list<array<string, mixed>>}>  $coms
     * @param  list<array{cuenta: int, monto: float, moneda: int, cot: float, fecha: string}>  $ajustes
     * @return array<string, mixed>
     */
    public static function evaluar(
        array $facturas,
        array $coms,
        array $ajustes,
        int $provisionId,
        int $monedaLocal,
        float $tolerancia,
        ?float $pct = null,
        ?string $controlDesde = null,
    ): array {
        $monedas = [];
        $desde = null;
        $cotBase = 1.0;
        $porCuenta = [];
        foreach ($facturas as $f) {
            $monedas[$f['moneda']] = true;
            $porCuenta[$f['cuenta']] = ($porCuenta[$f['cuenta']] ?? 0.0) + $f['monto'];
            if ($f['monto'] > 0 && ($desde === null || $f['fecha'] < $desde)) {
                $desde = $f['fecha'];
            }
            if ($f['cot'] > 1) {
                $cotBase = $f['cot'];
            }
        }
        $base = count($monedas) === 1 ? (int) array_key_first($monedas) : $monedaLocal;
        $conv = static fn (array $m): float => self::convertir($m, $base, $monedaLocal, $cotBase);

        $facturado = 0.0;
        foreach ($facturas as $f) {
            $facturado += $conv($f);
        }

        $aplicado = 0.0;
        $recibido = 0.0;
        $ajustado = 0.0;
        /** @var list<array{0: string, 1: float, 2: ?string, 3: int}> $eventos fecha, provisión, COM, es ajuste */
        $eventos = [];
        foreach ($coms as $com) {
            $elegible = $desde !== null && $com['fecha'] >= $desde;
            $provCom = 0.0;
            foreach ($com['movs'] as $m) {
                $v = $conv($m);
                if ($m['cuenta'] === $provisionId) {
                    $provCom -= $v;
                } else {
                    $aplicado -= $v;
                }
                if ($elegible) {
                    $recibido -= $v;
                }
            }
            if (! $elegible) {
                continue;
            }
            if ($com['devolucion']) {
                $eventos[] = [$com['fecha'], $provCom, null, 0];
            } elseif ($com['erp'] && $provCom > 0 && ($controlDesde === null || $com['fecha'] >= $controlDesde)) {
                $eventos[] = [$com['fecha'], $provCom, (string) $com['numero'], 0];
            }
        }

        foreach ($ajustes as $a) {
            // Ajustes en pesos sobre una OC en moneda extranjera (IVA, diferencia de cambio)
            // no cambian el anticipo que la COM puede cancelar, salvo que muevan provisión.
            if ($base !== $monedaLocal && $a['moneda'] !== $base && empty($a['reclasifica'])) {
                continue;
            }
            $v = $conv($a);
            if ($a['cuenta'] !== $provisionId) {
                $ajustado += $v;
            } elseif ($v > 0) {
                // Solo descuenta lo que una reclasificación sacó de provisión.
                $eventos[] = [$a['fecha'], -$v, null, 1];
            }
        }

        // En orden cronológico: una devolución no descuenta provisión de COM posteriores.
        $orden = array_keys($eventos);
        usort($orden, static fn (int $x, int $y): int => [$eventos[$x][0], $eventos[$x][3], $x]
            <=> [$eventos[$y][0], $eventos[$y][3], $y]);
        $provision = 0.0;
        $numeros = [];
        $fechaCom = null;
        foreach ($orden as $k) {
            [$fecha, $v, $numero] = $eventos[$k];
            $provision = max(0.0, $provision + $v);
            if ($numero !== null) {
                $numeros[] = $numero;
                $fechaCom = $fecha;
            }
        }

        $disponible = round($facturado - $aplicado + $ajustado, 2);
        $sinAplicar = min($disponible, round($provision, 2));
        if ($pct !== null) {
            $sinAplicar = min($sinAplicar, round($recibido * $pct / 100 - $aplicado, 2));
        }
        $sinAplicar = $numeros !== [] && $sinAplicar > $tolerancia ? round($sinAplicar, 2) : 0.0;
        $aLocal = $base === $monedaLocal ? 1.0 : $cotBase;
        arsort($porCuenta);

        return [
            'moneda_id' => $base,
            'cuentacontable_id' => (int) array_key_first($porCuenta),
            'facturado' => round($facturado, 2),
            'aplicado' => round($aplicado - $ajustado, 2),
            'disponible' => $disponible,
            'provision' => round($provision, 2),
            'sin_aplicar' => $sinAplicar,
            'sin_aplicar_local' => round($sinAplicar * $aLocal, 2),
            'coms' => $numeros,
            'fecha_com' => $fechaCom,
        ];
    }

    /** @param  array{monto: float, moneda: int, cot: float}  $m */
    private static function convertir(array $m, int $base, int $monedaLocal, float $cotBase): float
    {
        if ($m['moneda'] === $base) {
            return $m['monto'];
        }
        $cot = $m['cot'] > 1 ? $m['cot'] : $cotBase;
        $local = $m['moneda'] === $monedaLocal ? $m['monto'] : $m['monto'] * $cot;

        return $base === $monedaLocal ? $local : $local / $cot;
    }

    /** @param  list<string>  $sinOc */
    private static function motivo(bool $esAnticipada, array $sinOc): string
    {
        $partes = [];
        if (! $esAnticipada) {
            $partes[] = 'OC marcada NO ANTICIPADA';
        }
        if ($sinOc !== []) {
            $partes[] = 'Factura sin vínculo con la OC: '.implode(', ', $sinOc);
        }

        return $partes === [] ? 'La COM no tomó el anticipo disponible' : implode('. ', $partes);
    }

    /** @return array{cuenta: int, monto: float, moneda: int, cot: float, fecha: string} */
    private function movimiento(object $fila): array
    {
        return [
            'cuenta' => (int) $fila->cuentacontable_id,
            'monto' => (float) $fila->monto,
            'moneda' => (int) $fila->moneda_id ?: ProveedorCuentacorrienteAplicacionLiquidacionSupport::monedaLocalId(),
            'cot' => (float) $fila->cotizacion,
            'fecha' => substr((string) ($fila->fecha ?? ''), 0, 10),
        ];
    }

    /** @param  list<int>  $cuentas */
    private function movimientos(array $cuentas): Builder
    {
        return DB::table('asiento_movimiento as m')
            ->join('asiento as a', 'a.id', '=', 'm.asiento_id')
            ->whereIn('m.cuentacontable_id', $cuentas)
            ->where(function ($q) {
                $q->whereNull('a.estado_aprobacion')
                    ->orWhere('a.estado_aprobacion', '!=', Asiento::ESTADO_APROBACION_RECHAZADO);
            })
            ->select(['m.cuentacontable_id', 'm.monto', 'm.moneda_id', 'm.cotizacion', 'a.fecha']);
    }

    /** @param  list<int>  $anticipos */
    private function facturasVinculadas(int $empresaId, array $anticipos): iterable
    {
        $campos = ['cp.ordencompra_id'];
        $directas = $this->movimientos($anticipos)
            ->join('comprobante_proveedor as cp', 'cp.asiento_id', '=', 'a.id')
            ->where('a.empresa_id', $empresaId)
            ->where('cp.estado', ComprobanteProveedorEstados::CONTABILIZADO)
            ->whereNotNull('cp.ordencompra_id')
            ->addSelect($campos)->get();
        // Asientos complementarios del mismo comprobante.
        $extra = $this->movimientos($anticipos)
            ->join('comprobante_proveedor as cp', 'cp.id', '=', 'a.comprobante_proveedor_id')
            ->where('a.empresa_id', $empresaId)
            ->where('cp.estado', ComprobanteProveedorEstados::CONTABILIZADO)
            ->whereNotNull('cp.ordencompra_id')
            ->whereColumn('cp.asiento_id', '!=', 'a.id')
            ->addSelect($campos)->get();

        return $directas->concat($extra);
    }

    /**
     * @param  list<int>  $ocIds
     * @param  list<int>  $cuentas
     */
    private function recepciones(array $ocIds, array $cuentas): iterable
    {
        return $this->movimientos($cuentas)
            ->join('recepcion_proveedor as r', 'r.id', '=', 'a.recepcionproveedor_id')
            ->whereIn('r.ordencompra_id', $ocIds)
            ->where('r.estado', Recepcion_Proveedor::ESTADO_CONFIRMADA)
            ->addSelect(['r.id as recepcion_id', 'r.ordencompra_id', 'r.numerorecepcion', 'r.tipo', 'r.origen_carga'])
            ->get();
    }

    /**
     * Asientos manuales (ERP o ctamov de Anita) que referencian la OC.
     *
     * @param  list<int>  $cuentas
     * @param  array<int, int>  $ocPorNumero
     * @return list<array{0: int, 1: array<string, mixed>}>
     */
    private function ajustesManuales(int $empresaId, array $cuentas, int $provisionId, array $ocPorNumero): array
    {
        $porLinea = Schema::hasColumn('asiento_movimiento', 'nro_ordencompra');
        $query = $this->movimientos($cuentas)
            ->where('a.empresa_id', $empresaId)
            ->whereNull('a.comprobante_proveedor_id')
            ->whereNull('a.recepcionproveedor_id')
            ->whereNull('a.pagoproveedor_id')
            ->whereNull('a.caja_movimiento_id')
            ->where(function ($q) {
                $q->whereNull('a.anita_origen')->orWhere('a.anita_origen', 'ctamov');
            })
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')->from('comprobante_proveedor as cp')->whereColumn('cp.asiento_id', 'a.id');
            })
            ->where(function ($q) use ($porLinea) {
                $q->whereNotNull('a.ordencompra_id');
                if ($porLinea) {
                    $q->orWhere('m.nro_ordencompra', '>', 0);
                }
            })
            ->addSelect(['a.id as asiento_id', 'a.ordencompra_id']);
        if ($porLinea) {
            $query->addSelect('m.nro_ordencompra');
        }

        $validas = array_flip($ocPorNumero);
        $out = [];
        $lados = [];
        foreach ($query->orderBy('a.fecha')->orderBy('m.id')->get() as $fila) {
            $numero = (int) ($fila->nro_ordencompra ?? 0);
            $ocId = $numero > 0 ? ($ocPorNumero[$numero] ?? 0) : (int) $fila->ordencompra_id;
            if ($ocId > 0 && isset($validas[$ocId])) {
                $clave = $fila->asiento_id.'|'.$ocId;
                $lados[$clave][(int) $fila->cuentacontable_id === $provisionId ? 'p' : 'a'] = true;
                $out[$clave][] = [$ocId, $this->movimiento($fila)];
            }
        }

        $ajustes = [];
        foreach ($out as $clave => $grupo) {
            foreach ($grupo as [$ocId, $mov]) {
                $mov['reclasifica'] = count($lados[$clave]) === 2;
                $ajustes[] = [$ocId, $mov];
            }
        }

        return $ajustes;
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    private function enriquecer(array $filas): array
    {
        if ($filas === []) {
            return [];
        }
        $proveedores = DB::table('proveedor')->whereIn('id', array_column($filas, 'proveedor_id'))->pluck('nombre', 'id');
        $cuentas = DB::table('cuentacontable')->whereIn('id', array_column($filas, 'cuentacontable_id'))->pluck('codigo', 'id');
        $monedas = DB::table('moneda')->whereIn('id', array_column($filas, 'moneda_id'))->pluck('abreviatura', 'id');
        foreach ($filas as &$fila) {
            $fila['proveedor'] = trim((string) ($proveedores[$fila['proveedor_id']] ?? ''));
            $fila['cuenta_codigo'] = trim((string) ($cuentas[$fila['cuentacontable_id']] ?? ''));
            $fila['moneda'] = trim((string) ($monedas[$fila['moneda_id']] ?? ''));
        }
        unset($fila);
        usort($filas, static fn (array $a, array $b): int => $b['sin_aplicar_local'] <=> $a['sin_aplicar_local']);

        return $filas;
    }
}
