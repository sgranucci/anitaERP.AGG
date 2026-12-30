<?php

declare(strict_types=1);

namespace App\Services\Contable;

use App\Mail\Contable\ProrrateoCcControlDiarioMail;
use App\Support\Compras\ComprobanteProveedorEstados;
use App\Support\Compras\ComprobanteProveedorOrigenEntrada;
use App\Support\Contable\AsientoCentrocostoObligatorioSupport;
use App\Support\Contable\ProrrateoCcColapsadoSupport as Det;
use App\Support\Mail\EmailsMultiplesSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Control diario: prorrateo de centros de costo grabado en un solo centro
 * (facturas de proveedor e ingresos/egresos). Solo lectura; no reescribe asientos.
 */
final class ProrrateoCcControlDiarioService
{
    private const SNAPSHOT = 'contable/prorrateo_cc_control/ultimo.json';

    /**
     * @return array<string, mixed>
     */
    public function ejecutar(
        ?string $fechaDesde = null,
        ?string $fechaHasta = null,
        bool $enviarMail = true,
        ?int $pendientesDias = null,
    ): array {
        $config = config('contable.prorrateo_cc_control', []);
        $ventana = max(1, (int) ($config['ventana_dias'] ?? 7));
        $hasta = $fechaHasta ?: Carbon::today()->toDateString();
        $desde = $fechaDesde ?: Carbon::parse($hasta)->subDays($ventana - 1)->toDateString();
        $pendientesDias ??= max(0, (int) ($config['pendientes_dias'] ?? 90));
        $maxFilas = max(10, (int) ($config['max_filas_mail'] ?? 80));
        $incluirAvisoMail = filter_var($config['incluir_aviso_mail'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $previos = $this->leerSnapshot();
        $lookback = max($ventana, $pendientesDias);
        $desdeScan = $fechaDesde ?: Carbon::parse($hasta)->subDays($lookback - 1)->toDateString();
        $casos = $this->detectar($desdeScan, $hasta, $previos);
        usort($casos, static function (array $a, array $b): int {
            return [Det::prioridad((string) $a['tipo']), (string) $b['fecha'], (int) $a['documento_id']]
                <=> [Det::prioridad((string) $b['tipo']), (string) $a['fecha'], (int) $b['documento_id']];
        });

        $clavesHoy = [];
        foreach ($casos as $caso) {
            $clavesHoy[$caso['clave']] = true;
        }
        $nuevos = [];
        $siguen = [];
        foreach ($casos as $caso) {
            if (isset($previos[$caso['clave']])) {
                $siguen[] = $caso;
            } else {
                $nuevos[] = $caso;
            }
        }
        $resueltos = [];
        foreach ($previos as $clave => $previo) {
            if (! isset($clavesHoy[$clave])) {
                $resueltos[] = $previo;
            }
        }

        $this->guardarSnapshot($casos);

        $paraMail = array_values(array_filter(
            $casos,
            static fn (array $c): bool => $incluirAvisoMail || ($c['tipo'] ?? '') !== Det::TIPO_AVISO
        ));

        $informe = [
            'fecha_calendario' => $desdeScan.' → '.$hasta,
            'fecha_desde' => $desdeScan,
            'fecha_hasta' => $hasta,
            'ventana_dias' => $ventana,
            'pendientes_dias' => $pendientesDias,
            'total' => count($casos),
            'nuevos' => count($nuevos),
            'siguen' => count($siguen),
            'resueltos' => count($resueltos),
            'por_tipo' => $this->contarPorTipo($casos),
            'casos' => $casos,
            'casos_mail' => array_slice($paraMail, 0, $maxFilas),
            'casos_omitidos' => max(0, count($paraMail) - $maxFilas),
            'nuevos_lista' => $nuevos,
            'resueltos_lista' => $resueltos,
            'requiere_alerta' => $paraMail !== [],
            'mail_enviado' => false,
            'mail_destino' => null,
            'mail_error' => null,
            'notas' => [
                'Solo lectura: el robot no reasigna centros. Contaduría corrige en la factura o en el ingreso/egreso.',
                'Colapsado: mismo concepto o misma cuenta, importes iguales (o a $1) y un solo centro.',
                'Histórico: importes distintos en un solo centro, y ese proveedor ya repartió el mismo concepto en varios centros.',
                'Pisado: los conceptos tienen varios centros y el asiento quedó con menos.',
                'Aviso: 3 o más renglones distintos en un solo centro, sin historial de reparto. No entra al mail salvo que se habilite.',
                'No marca percepciones de IIBB en la misma cuenta ni el par exento+gravado de una misma factura.',
                'Los casos abiertos se revalidan hacia atrás; si ya se corrigieron, salen como resueltos.',
            ],
        ];

        if ($enviarMail) {
            $this->enviarMail($informe, $config);
        }

        return $informe;
    }

    /**
     * @param  array<string, array<string, mixed>>  $previos
     * @return list<array<string, mixed>>
     */
    private function detectar(string $desde, string $hasta, array $previos): array
    {
        $idsPreviosCp = [];
        $idsPreviosIe = [];
        foreach ($previos as $previo) {
            $id = (int) ($previo['documento_id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            if (($previo['origen'] ?? '') === 'ie') {
                $idsPreviosIe[] = $id;
            } else {
                $idsPreviosCp[] = $id;
            }
        }

        $casos = [];
        foreach ($this->detectarFacturas($desde, $hasta, $idsPreviosCp) as $caso) {
            $casos[$caso['clave']] = $caso;
        }
        foreach ($this->detectarIngresosEgresos($desde, $hasta, $idsPreviosIe) as $caso) {
            $casos[$caso['clave']] = $caso;
        }

        return array_values($casos);
    }

    /**
     * @param  list<int>  $idsPrevios
     * @return list<array<string, mixed>>
     */
    private function detectarFacturas(string $desde, string $hasta, array $idsPrevios): array
    {
        $cps = DB::table('comprobante_proveedor as cp')
            ->leftJoin('proveedor as p', 'p.id', '=', 'cp.proveedor_id')
            ->leftJoin('tipotransaccion_compra as t', 't.id', '=', 'cp.tipotransaccion_compra_id')
            ->leftJoin('empresa as e', 'e.id', '=', 'cp.empresa_id')
            ->where('cp.estado', '!=', ComprobanteProveedorEstados::ANULADO)
            ->where(function ($q) {
                $q->whereNull('cp.origen_entrada')
                    ->orWhere('cp.origen_entrada', '!=', ComprobanteProveedorOrigenEntrada::ANITA_IMPORT);
            })
            ->where(function ($q) use ($desde, $hasta, $idsPrevios) {
                $q->whereBetween('cp.fechacomprobante', [$desde, $hasta])
                    ->orWhereBetween('cp.created_at', [$desde.' 00:00:00', $hasta.' 23:59:59'])
                    ->orWhereBetween('cp.updated_at', [$desde.' 00:00:00', $hasta.' 23:59:59']);
                if ($idsPrevios !== []) {
                    $q->orWhereIn('cp.id', $idsPrevios);
                }
            })
            ->orderBy('cp.id')
            ->get([
                'cp.id', 'cp.empresa_id', 'cp.proveedor_id', 'cp.fechacomprobante', 'cp.letra',
                'cp.sucursal', 'cp.numerocomprobante', 'cp.estado', 'cp.origen_entrada',
                'cp.asiento_id', 'cp.caja_movimiento_id',
                'p.nombre as proveedor', 't.abreviatura as tipo', 'e.nombre as empresa',
            ]);

        if ($cps->isEmpty()) {
            return [];
        }

        $ids = $cps->pluck('id')->map(fn ($id) => (int) $id)->all();
        $conceptos = $this->conceptosPorComprobante($ids);
        $gastos = $this->debeGastoPorComprobante($ids);
        $asientos = $this->asientosDeFacturas($cps);
        $historial = $this->historialProveedorCuenta($cps, $conceptos, $gastos);

        $casos = [];
        foreach ($cps as $cp) {
            $cpId = (int) $cp->id;
            $origen = ((string) ($cp->origen_entrada ?? '') === ComprobanteProveedorOrigenEntrada::INGRESO_EGRESO)
                ? 'ie_factura'
                : 'factura';
            $asientoId = (int) ($asientos[$cpId]['asiento_id'] ?? 0);
            $lineasAsiento = $asientos[$cpId]['lineas'] ?? [];

            $renglonesConcepto = [];
            $centrosConceptoPorCuenta = [];
            $centrosGastoPorCuenta = [];
            foreach ($conceptos[$cpId] ?? [] as $linea) {
                if (! Det::esConceptoGasto($linea['tipoconcepto'], $linea['codigo_concepto'])) {
                    continue;
                }
                $cuentaId = (int) $linea['cuenta_id'];
                if ($cuentaId <= 0) {
                    continue;
                }
                $conceptoId = (int) $linea['concepto_id'];
                $centroId = (int) $linea['centro_id'];
                $renglonesConcepto[] = [
                    'clave' => $conceptoId.'|'.$cuentaId,
                    'centro_id' => $centroId,
                    'importe' => (float) $linea['importe'],
                    'concepto' => (string) $linea['concepto'],
                    'cuenta' => (string) $linea['cuenta'],
                    'cuenta_id' => $cuentaId,
                    'concepto_id' => $conceptoId,
                ];
                if ($centroId > 0) {
                    $centrosConceptoPorCuenta[$cuentaId][$centroId] = $centroId;
                }
            }

            foreach (Det::gruposUnSoloCentro($renglonesConcepto) as $grupo) {
                $meta = $this->metaGrupo($renglonesConcepto, $grupo['clave']);
                $cuentaId = (int) ($meta['cuenta_id'] ?? 0);
                $ccsCuenta = count($centrosConceptoPorCuenta[$cuentaId] ?? []);
                $hist = $historial[(int) $cp->empresa_id][(int) $cp->proveedor_id][$cuentaId] ?? false;
                $tipo = Det::clasificar($grupo['importes'], (bool) $hist);
                if ($tipo === null) {
                    continue;
                }
                if ($tipo !== Det::TIPO_COLAPSADO && $ccsCuenta >= 2) {
                    continue;
                }
                $casos[] = $this->armarCasoFactura($cp, $origen, $tipo, $grupo, $meta, $asientoId, (bool) $hist);
            }

            $renglonesGasto = [];
            foreach ($gastos[$cpId] ?? [] as $linea) {
                $cuentaId = (int) $linea['cuenta_id'];
                if ($cuentaId <= 0) {
                    continue;
                }
                $renglonesGasto[] = [
                    'clave' => 'g|'.$cuentaId,
                    'centro_id' => (int) $linea['centro_id'],
                    'importe' => (float) $linea['importe'],
                    'concepto' => 'Reparto de gasto',
                    'cuenta' => (string) $linea['cuenta'],
                    'cuenta_id' => $cuentaId,
                    'concepto_id' => 0,
                ];
                if ((int) $linea['centro_id'] > 0) {
                    $centrosGastoPorCuenta[$cuentaId][(int) $linea['centro_id']] = (int) $linea['centro_id'];
                }
            }
            foreach (Det::gruposUnSoloCentro($renglonesGasto) as $grupo) {
                $meta = $this->metaGrupo($renglonesGasto, $grupo['clave']);
                $cuentaId = (int) ($meta['cuenta_id'] ?? 0);
                $ccsCuenta = count($centrosGastoPorCuenta[$cuentaId] ?? []);
                $hist = $historial[(int) $cp->empresa_id][(int) $cp->proveedor_id][$cuentaId] ?? false;
                $tipo = Det::clasificar($grupo['importes'], (bool) $hist);
                if ($tipo === null) {
                    continue;
                }
                if ($tipo !== Det::TIPO_COLAPSADO && $ccsCuenta >= 2) {
                    continue;
                }
                $casos[] = $this->armarCasoFactura($cp, $origen, $tipo, $grupo, $meta, $asientoId, (bool) $hist);
            }

            $cuentasPiso = $centrosConceptoPorCuenta;
            foreach ($centrosGastoPorCuenta as $cuentaGastoId => $centrosGasto) {
                $cuentasPiso[$cuentaGastoId] = $centrosGasto;
            }
            foreach ($cuentasPiso as $cuentaId => $centros) {
                $centrosConcepto = array_values($centros);
                $centrosAsiento = [];
                foreach ($lineasAsiento as $mov) {
                    if ((int) $mov['cuenta_id'] !== (int) $cuentaId) {
                        continue;
                    }
                    if ((float) $mov['monto'] <= 0) {
                        continue;
                    }
                    $cc = (int) $mov['centro_id'];
                    if ($cc > 0) {
                        $centrosAsiento[$cc] = $cc;
                    }
                }
                if (! Det::asientoPisoCentros($centrosConcepto, array_values($centrosAsiento))) {
                    continue;
                }
                $cuenta = '';
                foreach (array_merge($renglonesGasto, $renglonesConcepto) as $r) {
                    if ((int) $r['cuenta_id'] === (int) $cuentaId) {
                        $cuenta = (string) $r['cuenta'];
                        break;
                    }
                }
                $casos[] = $this->armarCasoFactura(
                    $cp,
                    $origen,
                    Det::TIPO_PISADO,
                    [
                        'clave' => 'piso|'.$cuentaId,
                        'centro_id' => (int) (array_values($centrosAsiento)[0] ?? 0),
                        'importes' => [],
                    ],
                    [
                        'concepto' => 'Asiento vs conceptos',
                        'cuenta' => $cuenta,
                        'cuenta_id' => (int) $cuentaId,
                        'concepto_id' => 0,
                    ],
                    $asientoId,
                    false,
                    $centrosConcepto,
                    array_values($centrosAsiento),
                );
            }
        }

        return $casos;
    }

    /**
     * @param  list<int>  $idsPrevios
     * @return list<array<string, mixed>>
     */
    private function detectarIngresosEgresos(string $desde, string $hasta, array $idsPrevios): array
    {
        $movs = DB::table('caja_movimiento as cm')
            ->leftJoin('tipotransaccion_caja as t', 't.id', '=', 'cm.tipotransaccion_caja_id')
            ->leftJoin('empresa as e', 'e.id', '=', 'cm.empresa_id')
            ->leftJoin('asiento as a', 'a.caja_movimiento_id', '=', 'cm.id')
            ->whereNull('cm.cobranza_id')
            ->whereNull('cm.pagoproveedor_id')
            ->whereNull('cm.caja_movimiento_revertido_por_id')
            ->whereNotNull('a.id')
            ->where(function ($q) use ($desde, $hasta, $idsPrevios) {
                $q->whereBetween('cm.fecha', [$desde, $hasta])
                    ->orWhereBetween('cm.created_at', [$desde.' 00:00:00', $hasta.' 23:59:59'])
                    ->orWhereBetween('cm.updated_at', [$desde.' 00:00:00', $hasta.' 23:59:59']);
                if ($idsPrevios !== []) {
                    $q->orWhereIn('cm.id', $idsPrevios);
                }
            })
            ->orderBy('cm.id')
            ->get([
                'cm.id', 'cm.empresa_id', 'cm.fecha', 'cm.numerotransaccion', 'cm.detalle',
                't.abreviatura as tipo', 'e.nombre as empresa', 'a.id as asiento_id',
            ]);

        if ($movs->isEmpty()) {
            return [];
        }

        $asientoIds = $movs->pluck('asiento_id')->map(fn ($id) => (int) $id)->all();
        $lineasPorAsiento = $this->lineasAsiento($asientoIds);
        $facturasPorIe = $this->facturasLigadasPorIe($movs->pluck('id')->map(fn ($id) => (int) $id)->all());

        $casos = [];
        foreach ($movs as $mov) {
            $ieId = (int) $mov->id;
            $asientoId = (int) $mov->asiento_id;
            $lineas = $lineasPorAsiento[$asientoId] ?? [];

            // Si el I/E ya tiene facturas ligadas, el control de conceptos cubre el prorrateo.
            if (($facturasPorIe[$ieId] ?? 0) > 0) {
                continue;
            }

            $renglones = [];
            foreach ($lineas as $linea) {
                if (! $linea['maneja_cc'] || (float) $linea['monto'] <= 0) {
                    continue;
                }
                $renglones[] = [
                    'clave' => 'cta|'.$linea['cuenta_id'],
                    'centro_id' => (int) $linea['centro_id'],
                    'importe' => abs((float) $linea['monto']),
                    'concepto' => 'Asiento I/E',
                    'cuenta' => (string) $linea['cuenta'],
                    'cuenta_id' => (int) $linea['cuenta_id'],
                    'concepto_id' => 0,
                ];
            }
            foreach (Det::gruposUnSoloCentro($renglones) as $grupo) {
                if (! Det::esRepartoColapsado($grupo['importes'])) {
                    continue;
                }
                $meta = $this->metaGrupo($renglones, $grupo['clave']);
                $casos[] = $this->armarCasoIe($mov, Det::TIPO_COLAPSADO, $grupo, $meta);
            }
        }

        return $casos;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, list<array<string, mixed>>>
     */
    private function conceptosPorComprobante(array $ids): array
    {
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $filas = DB::table('comprobante_proveedor_concepto as c')
                ->leftJoin('concepto_ivacompra as i', 'i.id', '=', 'c.concepto_ivacompra_id')
                ->leftJoin('cuentacontable as cta', 'cta.id', '=', 'c.cuentacontabledebe_id')
                ->whereIn('c.comprobante_proveedor_id', $chunk)
                ->get([
                    'c.comprobante_proveedor_id', 'c.concepto_ivacompra_id', 'c.cuentacontabledebe_id',
                    'c.centrocosto_id', 'c.monto', 'i.nombre as concepto', 'i.tipoconcepto',
                    'i.codigo as codigo_concepto', 'cta.codigo as cuenta_codigo', 'cta.nombre as cuenta_nombre',
                    'cta.manejaccosto',
                ]);
            foreach ($filas as $fila) {
                $cuentaId = (int) ($fila->cuentacontabledebe_id ?? 0);
                if ($cuentaId > 0 && ! AsientoCentrocostoObligatorioSupport::maneja($fila->manejaccosto)) {
                    continue;
                }
                $out[(int) $fila->comprobante_proveedor_id][] = [
                    'concepto_id' => (int) $fila->concepto_ivacompra_id,
                    'cuenta_id' => $cuentaId,
                    'centro_id' => (int) ($fila->centrocosto_id ?? 0),
                    'importe' => (float) $fila->monto,
                    'concepto' => (string) ($fila->concepto ?? ''),
                    'tipoconcepto' => (string) ($fila->tipoconcepto ?? ''),
                    'codigo_concepto' => (string) ($fila->codigo_concepto ?? ''),
                    'cuenta' => trim((string) ($fila->cuenta_codigo ?? '').' '.(string) ($fila->cuenta_nombre ?? '')),
                ];
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, list<array<string, mixed>>>
     */
    private function debeGastoPorComprobante(array $ids): array
    {
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $filas = DB::table('comprobante_proveedor_debe_gasto as g')
                ->leftJoin('cuentacontable as cta', 'cta.id', '=', 'g.cuentacontable_id')
                ->whereIn('g.comprobante_proveedor_id', $chunk)
                ->get([
                    'g.comprobante_proveedor_id', 'g.cuentacontable_id', 'g.centrocosto_id', 'g.importe',
                    'cta.codigo as cuenta_codigo', 'cta.nombre as cuenta_nombre', 'cta.manejaccosto',
                ]);
            foreach ($filas as $fila) {
                if (! AsientoCentrocostoObligatorioSupport::maneja($fila->manejaccosto)) {
                    continue;
                }
                $out[(int) $fila->comprobante_proveedor_id][] = [
                    'cuenta_id' => (int) $fila->cuentacontable_id,
                    'centro_id' => (int) ($fila->centrocosto_id ?? 0),
                    'importe' => (float) $fila->importe,
                    'cuenta' => trim((string) ($fila->cuenta_codigo ?? '').' '.(string) ($fila->cuenta_nombre ?? '')),
                ];
            }
        }

        return $out;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $cps
     * @return array<int, array{asiento_id: int, lineas: list<array<string, mixed>>}>
     */
    private function asientosDeFacturas($cps): array
    {
        $asientoPorCp = [];
        $cajaIds = [];
        $sinAsiento = [];
        foreach ($cps as $cp) {
            $cpId = (int) $cp->id;
            $asientoId = (int) ($cp->asiento_id ?? 0);
            if ($asientoId > 0) {
                $asientoPorCp[$cpId] = $asientoId;
            } elseif ((int) ($cp->caja_movimiento_id ?? 0) > 0) {
                $cajaIds[(int) $cp->caja_movimiento_id][] = $cpId;
            } else {
                $sinAsiento[] = $cpId;
            }
        }
        if ($cajaIds !== []) {
            $asientosCaja = DB::table('asiento')
                ->whereIn('caja_movimiento_id', array_keys($cajaIds))
                ->pluck('id', 'caja_movimiento_id');
            foreach ($cajaIds as $cajaId => $cpIds) {
                $asientoId = (int) ($asientosCaja[$cajaId] ?? 0);
                if ($asientoId <= 0) {
                    foreach ($cpIds as $cpId) {
                        $sinAsiento[] = $cpId;
                    }
                    continue;
                }
                foreach ($cpIds as $cpId) {
                    $asientoPorCp[$cpId] = $asientoId;
                }
            }
        }
        if ($sinAsiento !== []) {
            foreach (array_chunk($sinAsiento, 500) as $chunk) {
                $porCp = DB::table('asiento')
                    ->whereIn('comprobante_proveedor_id', $chunk)
                    ->pluck('id', 'comprobante_proveedor_id');
                foreach ($porCp as $cpId => $asientoId) {
                    $asientoPorCp[(int) $cpId] = (int) $asientoId;
                }
            }
        }

        $lineas = $this->lineasAsiento(array_values(array_unique(array_values($asientoPorCp))));
        $out = [];
        foreach ($asientoPorCp as $cpId => $asientoId) {
            $out[$cpId] = [
                'asiento_id' => $asientoId,
                'lineas' => $lineas[$asientoId] ?? [],
            ];
        }

        return $out;
    }

    /**
     * @param  list<int>  $asientoIds
     * @return array<int, list<array<string, mixed>>>
     */
    private function lineasAsiento(array $asientoIds): array
    {
        $out = [];
        $asientoIds = array_values(array_filter(array_map('intval', $asientoIds)));
        foreach (array_chunk($asientoIds, 400) as $chunk) {
            $filas = DB::table('asiento_movimiento as m')
                ->leftJoin('cuentacontable as cta', 'cta.id', '=', 'm.cuentacontable_id')
                ->whereIn('m.asiento_id', $chunk)
                ->get([
                    'm.asiento_id', 'm.cuentacontable_id', 'm.centrocosto_id', 'm.monto',
                    'cta.codigo', 'cta.nombre', 'cta.manejaccosto',
                ]);
            foreach ($filas as $fila) {
                $out[(int) $fila->asiento_id][] = [
                    'cuenta_id' => (int) $fila->cuentacontable_id,
                    'centro_id' => (int) ($fila->centrocosto_id ?? 0),
                    'monto' => (float) $fila->monto,
                    'cuenta' => trim((string) ($fila->codigo ?? '').' '.(string) ($fila->nombre ?? '')),
                    'maneja_cc' => AsientoCentrocostoObligatorioSupport::maneja($fila->manejaccosto),
                ];
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $ieIds
     * @return array<int, int>
     */
    private function facturasLigadasPorIe(array $ieIds): array
    {
        $out = [];
        foreach (array_chunk($ieIds, 500) as $chunk) {
            $idsIe = DB::table('comprobante_proveedor')
                ->whereIn('caja_movimiento_id', $chunk)
                ->where('origen_entrada', ComprobanteProveedorOrigenEntrada::INGRESO_EGRESO)
                ->pluck('caja_movimiento_id');
            foreach ($idsIe as $ieId) {
                $ieId = (int) $ieId;
                $out[$ieId] = ($out[$ieId] ?? 0) + 1;
            }
        }

        return $out;
    }

    /**
     * Proveedor + cuenta que en facturas anteriores se abrió en 2 o más centros.
     *
     * @param  \Illuminate\Support\Collection<int, object>  $cps
     * @param  array<int, list<array<string, mixed>>>  $conceptos
     * @param  array<int, list<array<string, mixed>>>  $gastos
     * @return array<int, array<int, array<int, bool>>>
     */
    private function historialProveedorCuenta($cps, array $conceptos, array $gastos): array
    {
        $pares = [];
        foreach ($cps as $cp) {
            $empresaId = (int) $cp->empresa_id;
            $proveedorId = (int) $cp->proveedor_id;
            if ($empresaId <= 0 || $proveedorId <= 0) {
                continue;
            }
            foreach ($conceptos[(int) $cp->id] ?? [] as $linea) {
                $cuentaId = (int) $linea['cuenta_id'];
                if ($cuentaId > 0) {
                    $pares[$empresaId][$proveedorId][$cuentaId] = true;
                }
            }
            foreach ($gastos[(int) $cp->id] ?? [] as $linea) {
                $cuentaId = (int) $linea['cuenta_id'];
                if ($cuentaId > 0) {
                    $pares[$empresaId][$proveedorId][$cuentaId] = true;
                }
            }
        }
        if ($pares === []) {
            return [];
        }

        $out = [];
        foreach ($pares as $empresaId => $proveedores) {
            foreach ($proveedores as $proveedorId => $cuentasIds) {
                foreach (array_keys($cuentasIds) as $cuentaId) {
                    $out[$empresaId][$proveedorId][$cuentaId] = $this->proveedorReparteCuenta(
                        (int) $empresaId,
                        (int) $proveedorId,
                        (int) $cuentaId,
                    );
                }
            }
        }

        return $out;
    }

    /** @var array<string, bool> */
    private array $cacheHistorial = [];

    private function proveedorReparteCuenta(int $empresaId, int $proveedorId, int $cuentaId): bool
    {
        $clave = $empresaId.'|'.$proveedorId.'|'.$cuentaId;
        if (array_key_exists($clave, $this->cacheHistorial)) {
            return $this->cacheHistorial[$clave];
        }

        $ids = DB::table('comprobante_proveedor as cp')
            ->where('cp.empresa_id', $empresaId)
            ->where('cp.proveedor_id', $proveedorId)
            ->where('cp.estado', '!=', ComprobanteProveedorEstados::ANULADO)
            ->where(function ($q) {
                $q->whereNull('cp.origen_entrada')
                    ->orWhere('cp.origen_entrada', '!=', ComprobanteProveedorOrigenEntrada::ANITA_IMPORT);
            })
            ->orderByDesc('cp.fechacomprobante')
            ->orderByDesc('cp.id')
            ->limit(24)
            ->pluck('cp.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $repartidas = 0;
        if ($ids !== []) {
            $porCp = [];
            $filasConcepto = DB::table('comprobante_proveedor_concepto')
                ->whereIn('comprobante_proveedor_id', $ids)
                ->where('cuentacontabledebe_id', $cuentaId)
                ->where('centrocosto_id', '>', 0)
                ->get(['comprobante_proveedor_id', 'centrocosto_id']);
            foreach ($filasConcepto as $fila) {
                $porCp[(int) $fila->comprobante_proveedor_id][(int) $fila->centrocosto_id] = true;
            }
            $filasGasto = DB::table('comprobante_proveedor_debe_gasto')
                ->whereIn('comprobante_proveedor_id', $ids)
                ->where('cuentacontable_id', $cuentaId)
                ->where('centrocosto_id', '>', 0)
                ->get(['comprobante_proveedor_id', 'centrocosto_id']);
            foreach ($filasGasto as $fila) {
                $porCp[(int) $fila->comprobante_proveedor_id][(int) $fila->centrocosto_id] = true;
            }
            foreach ($porCp as $centros) {
                if (count($centros) >= 2) {
                    $repartidas++;
                }
            }
        }

        return $this->cacheHistorial[$clave] = $repartidas >= 1;
    }

    /**
     * @param  list<array<string, mixed>>  $renglones
     * @return array{concepto: string, cuenta: string, cuenta_id: int, concepto_id: int}
     */
    private function metaGrupo(array $renglones, string $clave): array
    {
        foreach ($renglones as $renglon) {
            if ((string) $renglon['clave'] === $clave) {
                return [
                    'concepto' => (string) ($renglon['concepto'] ?? ''),
                    'cuenta' => (string) ($renglon['cuenta'] ?? ''),
                    'cuenta_id' => (int) ($renglon['cuenta_id'] ?? 0),
                    'concepto_id' => (int) ($renglon['concepto_id'] ?? 0),
                ];
            }
        }

        return ['concepto' => '', 'cuenta' => '', 'cuenta_id' => 0, 'concepto_id' => 0];
    }

    /**
     * @param  array{clave: string, centro_id: int, importes: list<float>}  $grupo
     * @param  array{concepto: string, cuenta: string, cuenta_id: int, concepto_id: int}  $meta
     * @param  list<int>  $centrosConcepto
     * @param  list<int>  $centrosAsiento
     * @return array<string, mixed>
     */
    private function armarCasoFactura(
        object $cp,
        string $origen,
        string $tipo,
        array $grupo,
        array $meta,
        int $asientoId,
        bool $historial,
        array $centrosConcepto = [],
        array $centrosAsiento = [],
    ): array {
        $etiqueta = trim(sprintf(
            '%s %s-%s-%s',
            (string) ($cp->tipo ?? 'FC'),
            (string) ($cp->letra ?? ''),
            (string) ($cp->sucursal ?? ''),
            (string) ($cp->numerocomprobante ?? ''),
        ));
        $ieId = (int) ($cp->caja_movimiento_id ?? 0);
        $url = $ieId > 0 && $origen === 'ie_factura'
            ? url('/caja/ingresoegreso/'.$ieId.'/ingresoegreso/editar')
            : url('/compras/comprobante-proveedor/'.(int) $cp->id.'/editar');

        return [
            'clave' => Det::claveCaso($origen, (int) $cp->id, (string) $grupo['clave'], $tipo),
            'origen' => $origen,
            'origen_etiqueta' => $origen === 'ie_factura' ? 'Factura de I/E' : 'Factura proveedor',
            'tipo' => $tipo,
            'tipo_etiqueta' => Det::etiquetaTipo($tipo),
            'documento_id' => (int) $cp->id,
            'ie_id' => $ieId,
            'asiento_id' => $asientoId,
            'fecha' => (string) $cp->fechacomprobante,
            'empresa' => (string) ($cp->empresa ?? ''),
            'etiqueta' => $etiqueta.' (#'.(int) $cp->id.')',
            'proveedor' => (string) ($cp->proveedor ?? ''),
            'estado' => (string) ($cp->estado ?? ''),
            'concepto' => (string) ($meta['concepto'] ?? ''),
            'cuenta' => (string) ($meta['cuenta'] ?? ''),
            'centro_id' => (int) ($grupo['centro_id'] ?? 0),
            'centro' => $this->etiquetaCentro((int) ($grupo['centro_id'] ?? 0)),
            'renglones' => count($grupo['importes'] ?? []),
            'importes' => array_map(static fn ($v) => round((float) $v, 2), $grupo['importes'] ?? []),
            'historial_reparte' => $historial,
            'centros_concepto' => $centrosConcepto,
            'centros_asiento' => $centrosAsiento,
            'url' => $url,
            'accion' => 'Abrir el comprobante, asignar cada renglón a su centro y volver a grabar. El robot no modifica el asiento.',
        ];
    }

    /**
     * @param  array{clave: string, centro_id: int, importes: list<float>}  $grupo
     * @param  array{concepto: string, cuenta: string, cuenta_id: int, concepto_id: int}  $meta
     * @return array<string, mixed>
     */
    private function armarCasoIe(object $mov, string $tipo, array $grupo, array $meta): array
    {
        return [
            'clave' => Det::claveCaso('ie', (int) $mov->id, (string) $grupo['clave'], $tipo),
            'origen' => 'ie',
            'origen_etiqueta' => 'Ingreso/egreso',
            'tipo' => $tipo,
            'tipo_etiqueta' => Det::etiquetaTipo($tipo),
            'documento_id' => (int) $mov->id,
            'ie_id' => (int) $mov->id,
            'asiento_id' => (int) $mov->asiento_id,
            'fecha' => (string) $mov->fecha,
            'empresa' => (string) ($mov->empresa ?? ''),
            'etiqueta' => trim((string) ($mov->tipo ?? 'I/E').'-'.(string) ($mov->numerotransaccion ?? '')).' (#'.(int) $mov->id.')',
            'proveedor' => (string) ($mov->detalle ?? ''),
            'estado' => '',
            'concepto' => (string) ($meta['concepto'] ?? ''),
            'cuenta' => (string) ($meta['cuenta'] ?? ''),
            'centro_id' => (int) ($grupo['centro_id'] ?? 0),
            'centro' => $this->etiquetaCentro((int) ($grupo['centro_id'] ?? 0)),
            'renglones' => count($grupo['importes'] ?? []),
            'importes' => array_map(static fn ($v) => round((float) $v, 2), $grupo['importes'] ?? []),
            'historial_reparte' => false,
            'centros_concepto' => [],
            'centros_asiento' => [],
            'url' => url('/caja/ingresoegreso/'.(int) $mov->id.'/ingresoegreso/editar'),
            'accion' => 'Abrir el ingreso/egreso, repartir los renglones entre centros y volver a grabar. El robot no modifica el asiento.',
        ];
    }

    /** @var array<int, string> */
    private array $cacheCentros = [];

    private function etiquetaCentro(int $centroId): string
    {
        if ($centroId <= 0) {
            return '—';
        }
        if (! isset($this->cacheCentros[$centroId])) {
            $cc = DB::table('centrocosto')->where('id', $centroId)->first(['codigo', 'nombre']);
            $this->cacheCentros[$centroId] = $cc
                ? trim((string) $cc->codigo.' '.(string) $cc->nombre)
                : '#'.$centroId;
        }

        return $this->cacheCentros[$centroId];
    }

    /**
     * @param  list<array<string, mixed>>  $casos
     * @return array<string, int>
     */
    private function contarPorTipo(array $casos): array
    {
        $out = [
            Det::TIPO_PISADO => 0,
            Det::TIPO_COLAPSADO => 0,
            Det::TIPO_HISTORICO => 0,
            Det::TIPO_AVISO => 0,
        ];
        foreach ($casos as $caso) {
            $tipo = (string) ($caso['tipo'] ?? '');
            $out[$tipo] = ($out[$tipo] ?? 0) + 1;
        }

        return $out;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function leerSnapshot(): array
    {
        $path = storage_path('app/'.self::SNAPSHOT);
        if (! is_file($path)) {
            return [];
        }
        $raw = json_decode((string) file_get_contents($path), true);
        if (! is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw['casos'] ?? [] as $caso) {
            if (! is_array($caso) || empty($caso['clave'])) {
                continue;
            }
            $out[(string) $caso['clave']] = $caso;
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $casos
     */
    private function guardarSnapshot(array $casos): void
    {
        $dir = storage_path('app/contable/prorrateo_cc_control');
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            Log::warning('prorrateo_cc_control.snapshot_dir', ['dir' => $dir]);

            return;
        }
        $payload = [
            'generado' => now()->toDateTimeString(),
            'casos' => $casos,
        ];
        file_put_contents(
            storage_path('app/'.self::SNAPSHOT),
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
        file_put_contents(
            $dir.'/'.now()->format('Y-m-d').'.json',
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }

    /**
     * @param  array<string, mixed>  $informe
     * @param  array<string, mixed>  $config
     */
    private function enviarMail(array &$informe, array $config): void
    {
        $destinos = EmailsMultiplesSupport::destinosMail((string) ($config['email'] ?? ''));
        if ($destinos === []) {
            return;
        }
        $mailSiempre = filter_var($config['mail_siempre'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (! $mailSiempre && ! ($informe['requiere_alerta'] ?? false) && (int) ($informe['resueltos'] ?? 0) === 0) {
            return;
        }

        try {
            Mail::to($destinos)->send(new ProrrateoCcControlDiarioMail($informe));
            $informe['mail_enviado'] = true;
            $informe['mail_destino'] = implode(', ', $destinos);
        } catch (Throwable $e) {
            $informe['mail_error'] = $e->getMessage();
            Log::error('prorrateo_cc_control.mail', ['error' => $e->getMessage()]);
        }
    }
}
