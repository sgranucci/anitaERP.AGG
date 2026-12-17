<?php

declare(strict_types=1);

namespace App\Services\Compras;

use App\Models\Compras\Proveedor;
use App\Models\Compras\Proveedor_Cuentacorriente;
use App\Models\Compras\Proveedor_Cuentacorriente_Aplicacion;
use App\Support\Compras\AnitaImport\ProveedorCuentacorrienteAnitaImportFormatoSupport;
use App\Support\Compras\ProveedorCuentacorrienteFichaAnitaCsvSupport;
use App\Support\Configuracion\CotizacionVigenteSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Importa historial de ficha Anita (CSV l-ctacte) a proveedor_cuentacorriente.
 *
 * Estrategia (no altera deuda abierta: solo CC sin CP/pago):
 * 1) Offset apertura = TRA Anita − saldo ERP antes del desde.
 * 2) Espejo (−total) de cada CC ERP del rango que no sea de un lote historial
 *    previo (neutraliza nativos y copias «Anita ficha:*»).
 * 3) Alta de líneas Anita del rango (excepto TRA: ya cubierto por offset).
 *    Con $incluirAplicaciones=true también APA/NCI (espejo 1:1 de la ficha Anita).
 *
 * Reversible por lote. No escribe Anita.
 */
final class ProveedorCuentacorrienteFichaAnitaHistorialService
{
    private const TOLERANCIA = 0.02;

    /**
     * @param  list<string>|null  $soloCodigos  null = todos del CSV (salvo sin-deuda)
     * @return array<string, mixed>
     */
    public function planificar(
        string $csvPath,
        int $empresaId = 1,
        ?array $soloCodigos = null,
        ?string $desdeIso = null,
        ?string $hastaIso = null,
        bool $incluirAplicaciones = false,
    ): array {
        $ficha = ProveedorCuentacorrienteFichaAnitaCsvSupport::parsear($csvPath);
        $desde = $desdeIso ?: ($ficha['desde'] ?? '2026-01-01');
        $hasta = $hastaIso ?: ($ficha['hasta'] ?? '2026-12-31');
        $soloPad = null;
        if ($soloCodigos !== null) {
            $soloPad = [];
            foreach ($soloCodigos as $c) {
                $soloPad[str_pad(preg_replace('/\D+/', '', (string) $c) ?: '0', 6, '0', STR_PAD_LEFT)] = true;
            }
        }

        $mapProv = $this->mapaProveedoresErp();
        $plan = [];
        $stats = [
            'proveedores_csv' => 0,
            'proveedores_plan' => 0,
            'movs_csv' => 0,
            'offset_apertura' => 0,
            'espejos_erp' => 0,
            'movs_a_crear' => 0,
            'aplicaciones_a_crear' => 0,
            'omitidos_sin_proveedor_erp' => 0,
            'omitidos_sin_deuda' => 0,
            'omitidos_fuera_rango' => 0,
            'omitidos_aplicacion' => 0,
            'importe_neto_plan' => 0.0,
            'incluir_aplicaciones' => $incluirAplicaciones,
        ];

        foreach ($ficha['proveedores'] as $provCsv) {
            $stats['proveedores_csv']++;
            $codigo = (string) $provCsv['codigo'];
            if (ProveedorCuentacorrienteAnitaImportFormatoSupport::esProveedorSinDeuda($codigo)) {
                $stats['omitidos_sin_deuda']++;

                continue;
            }
            if ($soloPad !== null && ! isset($soloPad[$codigo])) {
                continue;
            }
            $erp = $mapProv[$codigo] ?? null;
            if ($erp === null) {
                $stats['omitidos_sin_proveedor_erp']++;

                continue;
            }

            $proveedorId = (int) $erp['id'];
            $items = [];

            // 1) Offset apertura: TRA Anita − saldo ERP antes del desde (ambos en pesos T/M hist.).
            //    Así el arranque de ficha coincide sin pisar CC históricas.
            $erpAntes = 0.0;
            $filasAntes = DB::table('proveedor_cuentacorriente')
                ->where('proveedor_id', $proveedorId)
                ->where('empresa_id', $empresaId)
                ->whereDate('fecha', '<', $desde)
                ->get(['total', 'moneda_id', 'cotizacion']);
            foreach ($filasAntes as $filaAntes) {
                $erpAntes += \App\Support\Cuentacorriente\CuentacorrienteSaldosPorMoneda::importeEnPesos($filaAntes);
            }
            $erpAntes = round($erpAntes, 2);
            $traAnita = round((float) ($provCsv['tra'] ?? 0), 2);
            $offsetApertura = round($traAnita - $erpAntes, 2);
            if (abs($offsetApertura) >= self::TOLERANCIA) {
                $items[] = [
                    'kind' => 'offset_apertura',
                    'fecha' => $desde,
                    'total' => $offsetApertura,
                    'tipo' => 'TRA',
                    'nro_comp' => 'apertura',
                    'clave' => 'OFFSET_APERTURA|'.$desde.'|'.$offsetApertura,
                ];
                    $stats['offset_apertura']++;
                    // Offset y líneas Anita del CSV ya vienen en pesos T/M hist.
                    $stats['importe_neto_plan'] += $offsetApertura;
                }

            // 2) Espejo (−total) de cada CC ERP del rango que no sea de un lote ficha previo.
            //    Neutraliza la ficha 2026 ya cargada; la deuda abierta (con CP/pago) no se toca.
            $ccsErp = DB::table('proveedor_cuentacorriente')
                ->where('proveedor_id', $proveedorId)
                ->where('empresa_id', $empresaId)
                ->whereDate('fecha', '>=', $desde)
                ->whereDate('fecha', '<=', $hasta)
                ->orderBy('id')
                ->get(['id', 'fecha', 'total', 'leyenda', 'moneda_id', 'cotizacion']);
            foreach ($ccsErp as $cc) {
                if (ProveedorCuentacorrienteFichaAnitaCsvSupport::esLeyendaDeLote($cc->leyenda ?? null)) {
                    continue;
                }
                $totalEsp = round(-1 * (float) $cc->total, 4);
                if (abs($totalEsp) < self::TOLERANCIA) {
                    continue;
                }
                $fechaEsp = substr((string) $cc->fecha, 0, 10);
                // Misma moneda y cotización de la operación: el espejo anula en pesos T/M hist.
                $monedaEsp = max(1, (int) ($cc->moneda_id ?? CotizacionVigenteSupport::MONEDA_LOCAL_ID));
                $cotEsp = (float) ($cc->cotizacion ?? 1);
                if ($cotEsp <= 0) {
                    $cotEsp = 1.0;
                }
                $items[] = [
                    'kind' => 'espejo_erp',
                    'fecha' => $fechaEsp,
                    'total' => $totalEsp,
                    'tipo' => 'ESP',
                    'nro_comp' => 'cc'.$cc->id,
                    'clave' => 'ESPEJO|'.$cc->id.'|'.$totalEsp,
                    'moneda_id' => $monedaEsp,
                    'cotizacion' => $cotEsp,
                ];
                $stats['espejos_erp']++;
                // Neto plan en pesos al cambio de la operación.
                $stats['importe_neto_plan'] += \App\Support\Cuentacorriente\CuentacorrienteSaldosPorMoneda::importeEnPesos(
                    (object) ['total' => $totalEsp, 'moneda_id' => $monedaEsp, 'cotizacion' => $cotEsp]
                );
            }

            // 3) Todas las líneas Anita del rango (excepto TRA: ya cubierto por offset).
            foreach ($provCsv['movimientos'] as $mov) {
                $stats['movs_csv']++;
                $fecha = (string) ($mov['fecha'] ?? '');
                if ($fecha < $desde || $fecha > $hasta) {
                    $stats['omitidos_fuera_rango']++;

                    continue;
                }
                if (! empty($mov['es_tra'])) {
                    continue;
                }
                $tipoMov = strtoupper((string) ($mov['tipo'] ?? ''));
                $esAplicacion = ! empty($mov['es_aplicacion']) || in_array($tipoMov, ['APA', 'NCI'], true);
                if ($esAplicacion && ! $incluirAplicaciones) {
                    $stats['omitidos_aplicacion']++;

                    continue;
                }
                $importe = round((float) $mov['importe'], 2);
                if ($importe < self::TOLERANCIA) {
                    continue;
                }
                $total = ($mov['sentido'] ?? '') === 'haber' ? $importe : -$importe;
                $items[] = [
                    'kind' => $esAplicacion ? 'aplicacion_anita' : (! empty($mov['es_pago']) ? 'pago' : 'comp'),
                    'fecha' => $fecha,
                    'total' => $total,
                    'tipo' => (string) $mov['tipo'],
                    'nro_comp' => (string) $mov['nro_comp'],
                    'clave' => strtoupper((string) $mov['tipo']).'|'.(string) $mov['nro_comp'].'|'.$fecha.'|'.$total,
                ];
                $stats['movs_a_crear']++;
                if ($esAplicacion) {
                    $stats['aplicaciones_a_crear'] = ($stats['aplicaciones_a_crear'] ?? 0) + 1;
                }
                $stats['importe_neto_plan'] += $total; // CSV Anita = pesos hist.
            }

            if ($items === []) {
                continue;
            }

            $stats['proveedores_plan']++;
            $plan[] = [
                'proveedor_id' => $proveedorId,
                'codigo' => $codigo,
                'nombre' => (string) ($erp['nombre'] ?? $provCsv['nombre']),
                'anita_saldo_final' => round((float) $provCsv['saldo_final'], 2),
                'anita_tra' => $traAnita,
                'erp_antes' => round($erpAntes, 2),
                'items' => $items,
            ];
        }

        return [
            'csv' => $csvPath,
            'desde' => $desde,
            'hasta' => $hasta,
            'empresa_id' => $empresaId,
            'titulo' => $ficha['titulo'],
            'total_general_anita' => $ficha['total_general'],
            'stats' => $stats,
            'plan' => $plan,
            'ficha' => $ficha,
        ];
    }

    /**
     * @param  array<string, mixed>  $planificado  salida de planificar()
     * @return array<string, mixed>
     */
    public function ejecutar(array $planificado, int $usuarioId = 1, bool $dryRun = true): array
    {
        if (! Schema::hasTable('proveedor_cc_ficha_anita_lote')) {
            throw new \RuntimeException('Falta migrar proveedor_cc_ficha_anita_lote.');
        }

        $empresaId = (int) ($planificado['empresa_id'] ?? 1);
        $stats = $planificado['stats'];
        $creadas = 0;
        $loteId = 0;

        if ($dryRun) {
            return [
                'dry_run' => true,
                'lote_id' => null,
                'cc_creadas' => (int) (
                    ($stats['offset_apertura'] ?? 0)
                    + ($stats['espejos_erp'] ?? 0)
                    + ($stats['movs_a_crear'] ?? 0)
                ),
                'stats' => $stats,
                'muestra' => $this->muestraPlan($planificado['plan'], 30),
            ];
        }

        return DB::transaction(function () use ($planificado, $usuarioId, $empresaId, $stats, &$creadas, &$loteId) {
            $loteId = (int) DB::table('proveedor_cc_ficha_anita_lote')->insertGetId([
                'csv_path' => (string) ($planificado['csv'] ?? ''),
                'desde' => $planificado['desde'] ?? null,
                'hasta' => $planificado['hasta'] ?? null,
                'empresa_id' => $empresaId,
                'usuario_id' => $usuarioId,
                'estado' => 'ejecutado',
                'cc_creadas' => 0,
                'apps_creadas' => 0,
                'stats' => json_encode($stats, JSON_UNESCAPED_UNICODE),
                'ejecutado_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $monedaLocal = CotizacionVigenteSupport::MONEDA_LOCAL_ID;
            foreach ($planificado['plan'] as $provPlan) {
                foreach ($provPlan['items'] as $item) {
                    $leyenda = ProveedorCuentacorrienteFichaAnitaCsvSupport::leyendaLote(
                        $loteId,
                        (string) $item['tipo'],
                        (string) $item['nro_comp']
                    );
                    $monedaId = max(1, (int) ($item['moneda_id'] ?? $monedaLocal));
                    $cotizacion = (float) ($item['cotizacion'] ?? 1);
                    if ($cotizacion <= 0) {
                        $cotizacion = 1.0;
                    }
                    $cc = Proveedor_Cuentacorriente::query()->create([
                        'fecha' => $item['fecha'],
                        'fechavencimiento' => $item['fecha'],
                        'proveedor_id' => (int) $provPlan['proveedor_id'],
                        'empresa_id' => $empresaId,
                        'total' => round((float) $item['total'], 4),
                        'moneda_id' => $monedaId,
                        'cotizacion' => $cotizacion,
                        'leyenda' => $leyenda,
                        'comprobante_proveedor_id' => null,
                        'comprobante_proveedor_cuota_id' => null,
                        'pagoproveedor_id' => null,
                    ]);
                    DB::table('proveedor_cc_ficha_anita_lote_item')->insert([
                        'lote_id' => $loteId,
                        'tipo' => 'cc',
                        'record_id' => (int) $cc->id,
                        'proveedor_codigo' => (string) $provPlan['codigo'],
                        'clave' => (string) $item['clave'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $creadas++;
                }
            }

            DB::table('proveedor_cc_ficha_anita_lote')->where('id', $loteId)->update([
                'cc_creadas' => $creadas,
                'updated_at' => now(),
            ]);

            return [
                'dry_run' => false,
                'lote_id' => $loteId,
                'cc_creadas' => $creadas,
                'stats' => $stats,
                'muestra' => $this->muestraPlan($planificado['plan'], 30),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function revertir(int $loteId): array
    {
        if ($loteId <= 0) {
            throw new \InvalidArgumentException('lote_id inválido');
        }
        $lote = DB::table('proveedor_cc_ficha_anita_lote')->where('id', $loteId)->first();
        if ($lote === null) {
            throw new \RuntimeException('Lote '.$loteId.' no existe');
        }
        if (($lote->estado ?? '') === 'revertido') {
            return ['lote_id' => $loteId, 'cc_borradas' => 0, 'apps_borradas' => 0, 'ya_revertido' => true];
        }

        return DB::transaction(function () use ($loteId) {
            $items = DB::table('proveedor_cc_ficha_anita_lote_item')
                ->where('lote_id', $loteId)
                ->orderByDesc('id')
                ->get();

            $ccIds = [];
            $appIds = [];
            foreach ($items as $it) {
                if ($it->tipo === 'aplicacion') {
                    $appIds[] = (int) $it->record_id;
                } elseif ($it->tipo === 'cc') {
                    $ccIds[] = (int) $it->record_id;
                }
            }

            $apps = 0;
            if ($appIds !== []) {
                $apps = EloquentAuditDeleteSupport::each(
                    Proveedor_Cuentacorriente_Aplicacion::query()->whereIn('id', $appIds)
                );
            }

            // Apps que apunten a CC del lote (por si se crearon fuera del item list).
            if ($ccIds !== []) {
                $apps += EloquentAuditDeleteSupport::each(
                    Proveedor_Cuentacorriente_Aplicacion::query()
                        ->where(function ($q) use ($ccIds) {
                            $q->whereIn('proveedor_cuentacorriente_id', $ccIds)
                                ->orWhereIn('proveedor_cuentacorriente_aplicado_id', $ccIds);
                        })
                );
            }

            $ccs = 0;
            if ($ccIds !== []) {
                $ccs = EloquentAuditDeleteSupport::each(
                    Proveedor_Cuentacorriente::query()->whereIn('id', $ccIds)
                );
            }

            DB::table('proveedor_cc_ficha_anita_lote_item')->where('lote_id', $loteId)->delete();
            DB::table('proveedor_cc_ficha_anita_lote')->where('id', $loteId)->update([
                'estado' => 'revertido',
                'revertido_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'lote_id' => $loteId,
                'cc_borradas' => $ccs,
                'apps_borradas' => $apps,
                'ya_revertido' => false,
            ];
        });
    }

    /**
     * Compara saldo ficha ERP (SUM cc.total fecha≤corte) vs saldo corrido Anita.
     *
     * @param  array<string, mixed>  $planificado
     * @param  list<string>  $cortesYmd
     * @return array{cortes: list<array<string, mixed>>, resumen: array<string, mixed>}
     */
    public function controlarCortes(array $planificado, array $cortesYmd, bool $simularPlan = true): array
    {
        $ficha = $planificado['ficha'] ?? ProveedorCuentacorrienteFichaAnitaCsvSupport::parsear((string) $planificado['csv']);
        $empresaId = (int) ($planificado['empresa_id'] ?? 1);
        $mapProv = $this->mapaProveedoresErp();
        $deltaPlan = [];
        if ($simularPlan) {
            foreach ($planificado['plan'] as $pp) {
                $pid = (int) $pp['proveedor_id'];
                foreach ($pp['items'] as $it) {
                    $f = (string) $it['fecha'];
                    $pesos = \App\Support\Cuentacorriente\CuentacorrienteSaldosPorMoneda::importeEnPesos((object) [
                        'total' => (float) $it['total'],
                        'moneda_id' => (int) ($it['moneda_id'] ?? CotizacionVigenteSupport::MONEDA_LOCAL_ID),
                        'cotizacion' => (float) ($it['cotizacion'] ?? 1),
                    ]);
                    $deltaPlan[$pid][$f] = ($deltaPlan[$pid][$f] ?? 0) + $pesos;
                }
            }
        }

        $codigosPlan = [];
        foreach ($planificado['plan'] as $pp) {
            $codigosPlan[(string) $pp['codigo']] = (int) $pp['proveedor_id'];
        }
        // Controlar también proveedores del CSV que están en el plan o tipico del planificado
        $filas = [];
        $nOk = 0;
        $nGap = 0;
        $sumAbs = 0.0;

        foreach ($ficha['proveedores'] as $provCsv) {
            $codigo = (string) $provCsv['codigo'];
            if (! isset($codigosPlan[$codigo]) && $planificado['plan'] !== []) {
                // Si hay plan acotado, solo esos; si plan vacío tras filtro, igual recorrer CSV filtrado abajo
            }
            if (ProveedorCuentacorrienteAnitaImportFormatoSupport::esProveedorSinDeuda($codigo)) {
                continue;
            }
            $erp = $mapProv[$codigo] ?? null;
            if ($erp === null) {
                continue;
            }
            if ($codigosPlan !== [] && ! isset($codigosPlan[$codigo])) {
                continue;
            }

            $pid = (int) $erp['id'];
            foreach ($cortesYmd as $corte) {
                $anita = ProveedorCuentacorrienteFichaAnitaCsvSupport::saldoAlCorte($provCsv, $corte);
                // Ficha en pesos al cambio de cada operación.
                $erpSaldo = 0.0;
                $filasCc = DB::table('proveedor_cuentacorriente')
                    ->where('proveedor_id', $pid)
                    ->where('empresa_id', $empresaId)
                    ->whereDate('fecha', '<=', $corte)
                    ->get(['total', 'moneda_id', 'cotizacion']);
                foreach ($filasCc as $filaCc) {
                    $erpSaldo += \App\Support\Cuentacorriente\CuentacorrienteSaldosPorMoneda::importeEnPesos($filaCc);
                }
                if ($simularPlan && isset($deltaPlan[$pid])) {
                    foreach ($deltaPlan[$pid] as $f => $delta) {
                        if ($f <= $corte) {
                            $erpSaldo += $delta;
                        }
                    }
                }
                $erpSaldo = round($erpSaldo, 2);
                $diff = round($erpSaldo - $anita, 2);
                $ok = abs($diff) < 1.0;
                if ($ok) {
                    $nOk++;
                } else {
                    $nGap++;
                    $sumAbs += abs($diff);
                    $filas[] = [
                        'codigo' => $codigo,
                        'nombre' => mb_substr((string) $provCsv['nombre'], 0, 40),
                        'corte' => $corte,
                        'anita' => $anita,
                        'erp' => $erpSaldo,
                        'diff' => $diff,
                    ];
                }
            }
        }

        usort($filas, static fn ($a, $b) => abs($b['diff']) <=> abs($a['diff']));

        return [
            'cortes' => $cortesYmd,
            'resumen' => [
                'ok' => $nOk,
                'descuadres' => $nGap,
                'sum_abs' => round($sumAbs, 2),
                'simulado' => $simularPlan,
            ],
            'descuadres' => array_slice($filas, 0, 80),
        ];
    }

    /**
     * Deuda abierta tipico (misma fórmula del control) antes/después — solo lectura.
     *
     * @return array{erp_deuda: float, n_abiertas: int}
     */
    public function snapshotDeudaAbierta(int $empresaId = 1): array
    {
        $cuadre = app(\App\Support\Compras\ProveedorCuentacorrienteDeudaFichaCuadreSupport::class);
        $cuentas = DB::table('cuentacontable')->whereIn('codigo', ['310101000', '310120000'])->pluck('id');
        $provIds = DB::table('proveedor')->whereNull('deleted_at')
            ->where(function ($q) use ($cuentas) {
                $q->whereIn('cuentacontable_id', $cuentas)->orWhereIn('cuentacontableme_id', $cuentas);
            })
            ->whereNotIn('codigo', ['1821', '3022', '599', '0', '000000'])
            ->pluck('id');

        $fecha = now()->toDateString();
        $deuda = 0.0;
        $n = 0;
        foreach ($provIds->chunk(500) as $chunk) {
            $rows = DB::select("
                SELECT cc.total, cc.comprobante_proveedor_id, cc.pagoproveedor_id,
                  p.codigo as proveedor_codigo,
                  pp.tipocomprobante, pp.estado as pagoproveedor_estado,
                  COALESCE(apl.aplicado,0) as aplicado
                FROM proveedor_cuentacorriente cc
                LEFT JOIN proveedor p ON p.id = cc.proveedor_id
                LEFT JOIN pagoproveedor pp ON pp.id = cc.pagoproveedor_id
                LEFT JOIN (
                  SELECT proveedor_cuentacorriente_id, SUM(total) aplicado
                  FROM proveedor_cuentacorriente_aplicacion
                  WHERE fecha <= ?
                  GROUP BY proveedor_cuentacorriente_id
                ) apl ON apl.proveedor_cuentacorriente_id = cc.id
                WHERE cc.empresa_id = ? AND cc.proveedor_id IN (".$chunk->implode(',').")
                  AND cc.fecha <= ?
            ", [$fecha, $empresaId, $fecha]);
            foreach ($rows as $r) {
                if (! $cuadre->esDeudaAbierta($r)) {
                    continue;
                }
                $s = \App\Support\Compras\ProveedorCuentacorrienteGrillaSupport::saldoPendiente(
                    (float) $r->total,
                    (float) $r->aplicado
                );
                if (abs($s) < self::TOLERANCIA) {
                    continue;
                }
                $deuda += $s;
                $n++;
            }
        }

        return ['erp_deuda' => round($deuda, 2), 'n_abiertas' => $n];
    }

    /**
     * @return array<string, array{id:int, codigo:string, nombre:string}>
     */
    private function mapaProveedoresErp(): array
    {
        $out = [];
        foreach (Proveedor::query()->whereNull('deleted_at')->get(['id', 'codigo', 'nombre']) as $p) {
            $pad = str_pad(preg_replace('/\D+/', '', (string) $p->codigo) ?: '0', 6, '0', STR_PAD_LEFT);
            $out[$pad] = ['id' => (int) $p->id, 'codigo' => (string) $p->codigo, 'nombre' => (string) $p->nombre];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $plan
     * @return list<array<string, mixed>>
     */
    private function muestraPlan(array $plan, int $limite): array
    {
        $out = [];
        foreach ($plan as $pp) {
            foreach ($pp['items'] as $it) {
                $out[] = [
                    'codigo' => $pp['codigo'],
                    'kind' => $it['kind'],
                    'fecha' => $it['fecha'],
                    'tipo' => $it['tipo'],
                    'nro' => $it['nro_comp'],
                    'total' => $it['total'],
                ];
                if (count($out) >= $limite) {
                    return $out;
                }
            }
        }

        return $out;
    }
}
