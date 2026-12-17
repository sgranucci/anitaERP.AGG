<?php

declare(strict_types=1);

namespace App\Services\Compras;

use App\Models\Compras\Proveedor_Cuentacorriente;
use App\Support\Compras\AnitaImport\ProveedorCuentacorrienteAnitaImportFormatoSupport;
use App\Support\Compras\ProveedorCuentacorrienteFichaAnitaCsvSupport;
use App\Support\Configuracion\CotizacionVigenteSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Completa ficha ERP con movimientos Anita faltantes (CSV l-ctacte).
 *
 * REGLA DE ORO: la deuda abierta tipico no se altera.
 * - No borra ni modifica CC con comprobante/pago/aplicaciones.
 * - Solo puede limpiar copias previas "Anita ficha:*" (sin FK).
 * - Altas siempre sin FK CP/pago → no entran a deuda abierta.
 * - TRA Anita = saldo anterior virtual: se graba el día anterior al desde
 *   (ej. desde 01/01/26 → TRA en 31/12/25), no el 01/01, para no mezclar ene.
 * - TRA = importe Anita completo. Solo si el proveedor no tiene CC anterior a la TRA
 *   (si hay historial ERP previo, no se apila: descuadra el arranque Anita).
 * - Omite Anita que ya matchea cualquier CC existente (anti-dup).
 * - Pagos (OPP/OPA/…): si Anita trae 1 línea y el ERP la partió en N, se considera
 *   cubierta cuando la suma por nro de OP coincide (no se vuelve a insertar).
 * - APA/NCI Anita: por defecto no se copian (el ERP usa aplicaciones CC).
 *   Con $incluirAplicaciones=true se espejan en ficha sin FK (no entran a deuda).
 * - Si tras ejecutar la deuda cambió → rollback.
 */
final class ProveedorCuentacorrienteFichaAnitaCopiaService
{
    public const PREFIJO_LEYENDA = 'Anita ficha:';

    private const TOLERANCIA = 0.02;

    /** @var list<string> */
    private const TIPOS_PAGO = ['OPP', 'OPA', 'AOP', 'REC', 'CHP', 'ANT', 'OPV'];

    /**
     * @param  list<string>|null  $soloCodigos
     * @return array<string, mixed>
     */
    public function planificar(
        string $csvPath,
        int $empresaId = 1,
        ?array $soloCodigos = null,
        ?string $desdeIso = null,
        ?string $hastaIso = null,
        bool $soloTra = false,
        bool $incluirAplicaciones = false,
    ): array {
        $ficha = ProveedorCuentacorrienteFichaAnitaCsvSupport::parsear($csvPath);
        $desde = $desdeIso ?: ($ficha['desde'] ?? '2026-01-01');
        $hasta = $hastaIso ?: ($ficha['hasta'] ?? '2026-12-31');

        $soloPad = null;
        if ($soloCodigos !== null) {
            $soloPad = [];
            foreach ($soloCodigos as $c) {
                $soloPad[$this->codigoPad((string) $c)] = true;
            }
        }

        $mapProv = $this->mapaProveedoresErp();
        $idsDeudaAbierta = $this->idsCcDeudaAbiertaTipico($empresaId);
        $stats = [
            'proveedores_csv' => 0,
            'proveedores_plan' => 0,
            'movs_csv' => 0,
            'movs_a_crear' => 0,
            'cc_a_borrar' => 0,
            'importe_a_borrar' => 0.0,
            'omitidos_ya_en_erp' => 0,
            'omitidos_deuda_abierta' => 0,
            'omitidos_sin_proveedor_erp' => 0,
            'omitidos_sin_deuda' => 0,
            'omitidos_fuera_rango' => 0,
            'omitidos_aplicacion_anita' => 0,
            'aplicaciones_a_crear' => 0,
            'cc_deuda_abierta_protegidas' => count($idsDeudaAbierta),
            'tra_a_crear' => 0,
            'omitidos_tra_con_historial' => 0,
            'importe_neto_plan' => 0.0,
            'por_tipo' => [],
            'modo' => $soloTra
                ? 'solo_tra_deuda_intacta'
                : ($incluirAplicaciones
                    ? 'ficha_completa_con_apa_nci_deuda_intacta'
                    : 'solo_altas_sin_fk_deuda_intacta'),
            'solo_tra' => $soloTra,
            'incluir_aplicaciones' => $incluirAplicaciones,
        ];
        $plan = [];

        foreach ($ficha['proveedores'] as $provCsv) {
            $stats['proveedores_csv']++;
            $codigo = (string) $provCsv['codigo'];
            if (ProveedorCuentacorrienteAnitaImportFormatoSupport::esProveedorSinDeuda($codigo)) {
                $stats['omitidos_sin_deuda']++;

                continue;
            }
            if ($soloPad !== null && ! isset($soloPad[$this->codigoPad($codigo)])) {
                continue;
            }
            $erp = $mapProv[$this->codigoPad($codigo)] ?? null;
            if ($erp === null) {
                $stats['omitidos_sin_proveedor_erp']++;

                continue;
            }

            $proveedorId = (int) $erp['id'];
            $anitaCorte = round(
                ProveedorCuentacorrienteFichaAnitaCsvSupport::saldoAlCorte($provCsv, $hasta),
                2
            );
            $erpCorte = round((float) DB::table('proveedor_cuentacorriente')
                ->where('proveedor_id', $proveedorId)
                ->where('empresa_id', $empresaId)
                ->whereDate('fecha', '<=', $hasta)
                ->sum('total'), 2);

            // Solo TRA: no borra copias previas. Modo completo: solo copias Anita sin FK.
            $idsBorrar = [];
            if (! $soloTra) {
                $idsBorrar = DB::table('proveedor_cuentacorriente')
                    ->where('proveedor_id', $proveedorId)
                    ->where('empresa_id', $empresaId)
                    ->whereDate('fecha', '>=', $desde)
                    ->whereDate('fecha', '<=', $hasta)
                    ->where('leyenda', 'like', self::PREFIJO_LEYENDA.'%')
                    ->whereNull('comprobante_proveedor_id')
                    ->whereNull('pagoproveedor_id')
                    ->pluck('id')
                    ->map(static fn ($id) => (int) $id)
                    ->all();
            }
            $importeBorrar = 0.0;
            if ($idsBorrar !== []) {
                $importeBorrar = (float) DB::table('proveedor_cuentacorriente')
                    ->whereIn('id', $idsBorrar)
                    ->sum('total');
            }

            // Bolsa = todo lo que QUEDA (nativos + deuda). Las copias a borrar
            // se excluyen para no “consumir” match contra algo que se va.
            $bolsa = $this->bolsaExistentes(
                $proveedorId,
                $empresaId,
                $desde,
                $hasta,
                null,
                array_fill_keys($idsBorrar, true)
            );
            $items = [];

            // TRA = saldo anterior (virtual). Fecha = día previo al desde (31/12).
            // Importe Anita completo. Si hay CC ERP antes de esa fecha → no grabar
            // (apilar TRA sobre historial descuadra el arranque Anita).
            $tra = round((float) ($provCsv['tra'] ?? 0), 2);
            $fechaTra = self::fechaSaldoAnterior($desde);
            if (abs($tra) >= self::TOLERANCIA) {
                $nAntes = (int) DB::table('proveedor_cuentacorriente')
                    ->where('proveedor_id', $proveedorId)
                    ->where('empresa_id', $empresaId)
                    ->whereDate('fecha', '<', $fechaTra)
                    ->count();
                $erpAntes = round((float) DB::table('proveedor_cuentacorriente')
                    ->where('proveedor_id', $proveedorId)
                    ->where('empresa_id', $empresaId)
                    ->whereDate('fecha', '<', $fechaTra)
                    ->sum('total'), 2);
                $yaTra = $this->consumirSiExiste($bolsa, 'TRA', 'apertura', $fechaTra, $tra)
                    || $this->consumirSiExiste($bolsa, 'TRA', 'apertura', $desde, $tra)
                    || DB::table('proveedor_cuentacorriente')
                        ->where('proveedor_id', $proveedorId)
                        ->where('empresa_id', $empresaId)
                        ->where(function ($q) use ($fechaTra, $desde) {
                            $q->whereDate('fecha', $fechaTra)->orWhereDate('fecha', $desde);
                        })
                        ->whereNull('comprobante_proveedor_id')
                        ->whereNull('pagoproveedor_id')
                        ->where(function ($q) {
                            $q->where('leyenda', 'like', '%|TRA %')
                                ->orWhere('leyenda', 'like', self::PREFIJO_LEYENDA.'%TRA%');
                        })
                        ->when($idsBorrar !== [], static fn ($q) => $q->whereNotIn('id', $idsBorrar))
                        ->exists();
                if ($nAntes > 0 || abs($erpAntes) >= self::TOLERANCIA) {
                    $stats['omitidos_tra_con_historial'] = ($stats['omitidos_tra_con_historial'] ?? 0) + 1;
                } elseif ($yaTra) {
                    $stats['omitidos_ya_en_erp']++;
                } else {
                    $items[] = [
                        'fecha' => $fechaTra,
                        'total' => $tra,
                        'tipo' => 'TRA',
                        'nro_comp' => 'apertura',
                        'clave' => 'TRA|apertura|'.$fechaTra.'|'.$tra,
                    ];
                }
            }

            if (! $soloTra) {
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
                    $esAplicacion = ! empty($mov['es_aplicacion']);
                    if ($esAplicacion && ! $incluirAplicaciones) {
                        $stats['omitidos_aplicacion_anita'] = ($stats['omitidos_aplicacion_anita'] ?? 0) + 1;

                        continue;
                    }

                    $tipo = strtoupper(trim((string) ($mov['tipo'] ?? '')));
                    if ($tipo === '') {
                        continue;
                    }
                    $importe = round((float) ($mov['importe'] ?? 0), 2);
                    if ($importe < self::TOLERANCIA) {
                        continue;
                    }
                    $total = (($mov['sentido'] ?? '') === 'haber') ? $importe : -$importe;
                    $nroComp = trim((string) ($mov['nro_comp'] ?? ''));
                    if ($nroComp === '') {
                        $nroComp = (string) ($mov['numero'] ?? '');
                    }

                    if ($this->consumirSiExiste($bolsa, $tipo, $nroComp, $fecha, $total)) {
                        $stats['omitidos_ya_en_erp']++;

                        continue;
                    }

                    $items[] = [
                        'fecha' => $fecha,
                        'total' => $total,
                        'tipo' => $tipo,
                        'nro_comp' => $nroComp,
                        'clave' => $tipo.'|'.$this->nroKey($nroComp).'|'.$fecha.'|'.$total,
                        'es_aplicacion' => $esAplicacion,
                    ];
                    if ($esAplicacion) {
                        $stats['aplicaciones_a_crear'] = ($stats['aplicaciones_a_crear'] ?? 0) + 1;
                    }
                }
            }

            if ($items === [] && $idsBorrar === []) {
                continue;
            }

            $netoItems = 0.0;
            foreach ($items as $it) {
                $netoItems += (float) $it['total'];
                $tipoIt = (string) $it['tipo'];
                $stats['movs_a_crear']++;
                $stats['importe_neto_plan'] += (float) $it['total'];
                $stats['por_tipo'][$tipoIt] = ($stats['por_tipo'][$tipoIt] ?? 0) + 1;
                if ($tipoIt === 'TRA') {
                    $stats['tra_a_crear']++;
                }
            }
            $stats['cc_a_borrar'] += count($idsBorrar);
            $stats['importe_a_borrar'] += $importeBorrar;

            $stats['proveedores_plan']++;
            $plan[] = [
                'proveedor_id' => $proveedorId,
                'codigo' => $codigo,
                'nombre' => (string) ($erp['nombre'] ?? $provCsv['nombre']),
                'items' => $items,
                'ids_borrar' => $idsBorrar,
                'erp_corte' => $erpCorte,
                'anita_corte' => $anitaCorte,
                'post_corte' => round($erpCorte - $importeBorrar + $netoItems, 2),
            ];
        }

        ksort($stats['por_tipo']);

        return [
            'csv' => $csvPath,
            'desde' => $desde,
            'hasta' => $hasta,
            'empresa_id' => $empresaId,
            'titulo' => $ficha['titulo'] ?? '',
            'stats' => $stats,
            'plan' => $plan,
            'ficha' => $ficha,
        ];
    }

    /**
     * @param  array<string, mixed>  $planificado
     * @return array<string, mixed>
     */
    public function ejecutar(array $planificado, int $usuarioId = 1, bool $dryRun = true): array
    {
        if (! Schema::hasTable('proveedor_cc_ficha_anita_lote')) {
            throw new \RuntimeException('Falta migrar proveedor_cc_ficha_anita_lote.');
        }

        $stats = $planificado['stats'];
        $n = (int) ($stats['movs_a_crear'] ?? 0);
        if ($dryRun) {
            return [
                'dry_run' => true,
                'lote_id' => null,
                'cc_creadas' => $n,
                'cc_borradas' => (int) ($stats['cc_a_borrar'] ?? 0),
                'stats' => $stats,
                'muestra' => $this->muestraPlan($planificado['plan'], 40),
            ];
        }

        $empresaId = (int) ($planificado['empresa_id'] ?? 1);
        $deudaAntes = $this->snapshotDeudaAbierta($empresaId);

        return DB::transaction(function () use ($planificado, $usuarioId, $empresaId, $stats, $deudaAntes) {
            $loteId = (int) DB::table('proveedor_cc_ficha_anita_lote')->insertGetId([
                'csv_path' => (string) ($planificado['csv'] ?? ''),
                'desde' => $planificado['desde'] ?? null,
                'hasta' => $planificado['hasta'] ?? null,
                'empresa_id' => $empresaId,
                'usuario_id' => $usuarioId,
                'estado' => 'ejecutado',
                'cc_creadas' => 0,
                'apps_creadas' => 0,
                'stats' => json_encode(array_merge($stats, [
                    'modo' => 'solo_altas_sin_fk_deuda_intacta',
                    'deuda_antes' => $deudaAntes,
                ]), JSON_UNESCAPED_UNICODE),
                'ejecutado_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $borradas = 0;
            foreach ($planificado['plan'] as $provPlan) {
                $idsBorrar = array_values(array_filter(
                    array_map('intval', $provPlan['ids_borrar'] ?? [])
                ));
                if ($idsBorrar === []) {
                    continue;
                }
                // Doble chequeo: solo copias Anita sin FK.
                $seguros = DB::table('proveedor_cuentacorriente')
                    ->whereIn('id', $idsBorrar)
                    ->where('leyenda', 'like', self::PREFIJO_LEYENDA.'%')
                    ->whereNull('comprobante_proveedor_id')
                    ->whereNull('pagoproveedor_id')
                    ->pluck('id')
                    ->map(static fn ($id) => (int) $id)
                    ->all();
                if ($seguros === []) {
                    continue;
                }
                foreach (array_chunk($seguros, 500) as $chunk) {
                    foreach ($chunk as $idBorrar) {
                        DB::table('proveedor_cc_ficha_anita_lote_item')->insert([
                            'lote_id' => $loteId,
                            'tipo' => 'cc_borrada',
                            'record_id' => $idBorrar,
                            'proveedor_codigo' => (string) $provPlan['codigo'],
                            'clave' => 'BORRADA_COPIA|'.$idBorrar,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                    $borradas += EloquentAuditDeleteSupport::each(
                        Proveedor_Cuentacorriente::query()->whereIn('id', $chunk)
                    );
                }
            }

            $monedaLocal = CotizacionVigenteSupport::MONEDA_LOCAL_ID;
            $creadas = 0;
            foreach ($planificado['plan'] as $provPlan) {
                foreach ($provPlan['items'] as $item) {
                    $leyenda = self::leyendaLote(
                        $loteId,
                        (string) $item['tipo'],
                        (string) $item['nro_comp']
                    );
                    $cc = Proveedor_Cuentacorriente::query()->create([
                        'fecha' => $item['fecha'],
                        'fechavencimiento' => $item['fecha'],
                        'proveedor_id' => (int) $provPlan['proveedor_id'],
                        'empresa_id' => $empresaId,
                        'total' => round((float) $item['total'], 4),
                        'moneda_id' => $monedaLocal,
                        'cotizacion' => 1,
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

            $deudaDespues = $this->snapshotDeudaAbierta($empresaId);
            if (abs($deudaDespues['erp_deuda'] - $deudaAntes['erp_deuda']) >= 0.02
                || (int) $deudaDespues['n_abiertas'] !== (int) $deudaAntes['n_abiertas']) {
                throw new \RuntimeException(sprintf(
                    'Abortado: la deuda abierta cambió (%s/%d → %s/%d). Rollback.',
                    number_format($deudaAntes['erp_deuda'], 2, ',', '.'),
                    $deudaAntes['n_abiertas'],
                    number_format($deudaDespues['erp_deuda'], 2, ',', '.'),
                    $deudaDespues['n_abiertas']
                ));
            }

            DB::table('proveedor_cc_ficha_anita_lote')->where('id', $loteId)->update([
                'cc_creadas' => $creadas,
                'stats' => json_encode(array_merge($stats, [
                    'modo' => 'solo_altas_sin_fk_deuda_intacta',
                    'deuda_antes' => $deudaAntes,
                    'deuda_despues' => $deudaDespues,
                    'cc_borradas_ejecutadas' => $borradas,
                ]), JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);

            return [
                'dry_run' => false,
                'lote_id' => $loteId,
                'cc_creadas' => $creadas,
                'cc_borradas' => $borradas,
                'stats' => $stats,
                'deuda_antes' => $deudaAntes,
                'deuda_despues' => $deudaDespues,
                'muestra' => $this->muestraPlan($planificado['plan'], 40),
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
            return ['lote_id' => $loteId, 'cc_borradas' => 0, 'ya_revertido' => true];
        }

        $deudaAntes = $this->snapshotDeudaAbierta((int) ($lote->empresa_id ?? 1));

        return DB::transaction(function () use ($loteId, $deudaAntes, $lote) {
            $ccIds = DB::table('proveedor_cc_ficha_anita_lote_item')
                ->where('lote_id', $loteId)
                ->where('tipo', 'cc')
                ->pluck('record_id')
                ->map(static fn ($id) => (int) $id)
                ->all();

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

            $deudaDespues = $this->snapshotDeudaAbierta((int) ($lote->empresa_id ?? 1));
            if (abs($deudaDespues['erp_deuda'] - $deudaAntes['erp_deuda']) >= 0.02
                || (int) $deudaDespues['n_abiertas'] !== (int) $deudaAntes['n_abiertas']) {
                throw new \RuntimeException('Abortado al revertir: cambió la deuda abierta. Rollback.');
            }

            return [
                'lote_id' => $loteId,
                'cc_borradas' => $ccs,
                'ya_revertido' => false,
            ];
        });
    }

    /**
     * @return array{erp_deuda: float, n_abiertas: int}
     */
    public function snapshotDeudaAbierta(int $empresaId = 1): array
    {
        return app(ProveedorCuentacorrienteFichaAnitaHistorialService::class)
            ->snapshotDeudaAbierta($empresaId);
    }

    public static function leyendaLote(int $loteId, string $tipo, string $nroComp): string
    {
        return mb_substr(self::PREFIJO_LEYENDA.$loteId.'|'.trim($tipo.' '.$nroComp), 0, 255);
    }

    /** Día anterior al desde del informe (TRA = saldo al 31/12 si desde=01/01). */
    public static function fechaSaldoAnterior(string $desdeYmd): string
    {
        return date('Y-m-d', strtotime($desdeYmd.' -1 day'));
    }

    /**
     * @return array<string, array{id: int, nombre: string}>
     */
    private function mapaProveedoresErp(): array
    {
        $out = [];
        $rows = DB::table('proveedor')->whereNull('deleted_at')->get(['id', 'codigo', 'nombre']);
        foreach ($rows as $r) {
            $out[$this->codigoPad((string) $r->codigo)] = [
                'id' => (int) $r->id,
                'nombre' => (string) $r->nombre,
            ];
        }

        return $out;
    }

    private function codigoPad(string $codigo): string
    {
        $d = preg_replace('/\D+/', '', $codigo) ?: '0';

        return str_pad($d, 6, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<int, true>
     */
    private function idsCcDeudaAbiertaTipico(int $empresaId): array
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
        $ids = [];
        foreach ($provIds->chunk(500) as $chunk) {
            $rows = DB::select("
                SELECT cc.id, cc.total, cc.comprobante_proveedor_id, cc.pagoproveedor_id,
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
                $ids[(int) $r->id] = true;
            }
        }

        return $ids;
    }

    /**
     * @param  array<int, true>|null  $soloIds
     * @param  array<int, true>|null  $excluirIds
     * @return array{
     *   nro_imp: array<string, int>,
     *   tipo_fecha_imp: array<string, int>,
     *   fecha_imp: array<string, int>,
     *   pago_restos: array<string, list<float>>
     * }
     */
    private function bolsaExistentes(
        int $proveedorId,
        int $empresaId,
        string $desde,
        string $hasta,
        ?array $soloIds = null,
        ?array $excluirIds = null,
    ): array {
        $bolsa = ['nro_imp' => [], 'tipo_fecha_imp' => [], 'fecha_imp' => [], 'pago_restos' => []];
        $q = DB::table('proveedor_cuentacorriente as cc')
            ->leftJoin('comprobante_proveedor as cp', 'cp.id', '=', 'cc.comprobante_proveedor_id')
            ->leftJoin('tipotransaccion_compra as ttc', 'ttc.id', '=', 'cp.tipotransaccion_compra_id')
            ->leftJoin('pagoproveedor as pp', 'pp.id', '=', 'cc.pagoproveedor_id')
            ->where('cc.proveedor_id', $proveedorId)
            ->where('cc.empresa_id', $empresaId)
            ->whereDate('cc.fecha', '>=', $desde)
            ->whereDate('cc.fecha', '<=', $hasta);
        if ($soloIds !== null) {
            if ($soloIds === []) {
                return $bolsa;
            }
            $q->whereIn('cc.id', array_keys($soloIds));
        }
        if ($excluirIds !== null && $excluirIds !== []) {
            $q->whereNotIn('cc.id', array_keys($excluirIds));
        }
        $rows = $q->select(
            'cc.fecha',
            'cc.total',
            'cc.leyenda',
            'ttc.abreviatura as ttc',
            'pp.tipocomprobante as ppt',
            'pp.letra as pp_letra',
            'pp.sucursal as pp_sucursal',
            'pp.numerotransaccion as pp_nro',
            'cp.letra',
            'cp.sucursal',
            'cp.numerocomprobante'
        )->get();

        foreach ($rows as $r) {
            $fecha = substr((string) $r->fecha, 0, 10);
            $total = round((float) $r->total, 2);
            $ppt = strtoupper(trim((string) ($r->ppt ?? '')));
            $ttc = strtoupper(trim((string) ($r->ttc ?? '')));
            $tipo = $ppt !== '' ? $ppt : ($ttc !== '' ? $ttc : '');
            $nroKey = '';
            // Pagos: clave = nro OP (pagoproveedor), no la factura aplicada.
            if ($ppt !== '' && in_array($ppt, self::TIPOS_PAGO, true)
                && $r->pp_nro !== null && (int) $r->pp_nro > 0) {
                $tipo = $ppt;
                $nroKey = $this->nroKeyFromParts(
                    (string) ($r->pp_letra ?: 'A'),
                    (int) ($r->pp_sucursal ?? 0),
                    (int) $r->pp_nro
                );
            } elseif ($r->numerocomprobante !== null && (int) $r->numerocomprobante > 0) {
                if ($tipo === '') {
                    $tipo = $ttc !== '' ? $ttc : '???';
                }
                $nroKey = $this->nroKeyFromParts(
                    (string) ($r->letra ?? ''),
                    (int) ($r->sucursal ?? 0),
                    (int) $r->numerocomprobante
                );
            } elseif ($r->ppt && $r->pp_nro !== null && (int) $r->pp_nro > 0) {
                $tipo = $ppt;
                $nroKey = $this->nroKeyFromParts(
                    (string) ($r->pp_letra ?: 'A'),
                    (int) ($r->pp_sucursal ?? 0),
                    (int) $r->pp_nro
                );
            }
            if ($tipo === '' && preg_match('/\|([A-Z]{2,4})\s+(.+)$/', (string) $r->leyenda, $m)) {
                $tipo = strtoupper($m[1]);
                $nroKey = $this->nroKey(trim($m[2]));
            }
            if ($tipo === '') {
                $tipo = '???';
            }

            $abs = number_format(abs($total), 2, '.', '');
            $signed = number_format($total, 2, '.', '');
            if ($nroKey !== '') {
                $k = $tipo.'|'.$nroKey.'|'.$abs;
                $bolsa['nro_imp'][$k] = ($bolsa['nro_imp'][$k] ?? 0) + 1;
                $k2 = '*|'.$nroKey.'|'.$abs;
                $bolsa['nro_imp'][$k2] = ($bolsa['nro_imp'][$k2] ?? 0) + 1;
                if (in_array($tipo, self::TIPOS_PAGO, true)) {
                    $pk = $tipo.'|'.$nroKey;
                    $bolsa['pago_restos'][$pk][] = $total;
                }
            }
            $k3 = $tipo.'|'.$fecha.'|'.$signed;
            $bolsa['tipo_fecha_imp'][$k3] = ($bolsa['tipo_fecha_imp'][$k3] ?? 0) + 1;
            $k4 = $fecha.'|'.$signed;
            $bolsa['fecha_imp'][$k4] = ($bolsa['fecha_imp'][$k4] ?? 0) + 1;
        }

        return $bolsa;
    }

    /**
     * @param  array{
     *   nro_imp: array<string, int>,
     *   tipo_fecha_imp: array<string, int>,
     *   fecha_imp: array<string, int>,
     *   pago_restos: array<string, list<float>>
     * }  $bolsa
     */
    private function consumirSiExiste(array &$bolsa, string $tipo, string $nroComp, string $fecha, float $total): bool
    {
        $tipo = strtoupper(trim($tipo));
        $nroKey = $this->nroKey($nroComp);
        $abs = number_format(abs($total), 2, '.', '');
        $signed = number_format(round($total, 2), 2, '.', '');
        $absNum = round(abs($total), 2);

        $clavesNro = [];
        if ($nroKey !== '') {
            $clavesNro[] = $tipo.'|'.$nroKey.'|'.$abs;
            $clavesNro[] = '*|'.$nroKey.'|'.$abs;
        }
        foreach ($clavesNro as $k) {
            if (($bolsa['nro_imp'][$k] ?? 0) > 0) {
                $bolsa['nro_imp'][$k]--;
                $this->consumirPagoRestoLinea($bolsa, $tipo, $nroKey, $absNum);

                return true;
            }
        }

        $kTipoFecha = $tipo.'|'.$fecha.'|'.$signed;
        if (($bolsa['tipo_fecha_imp'][$kTipoFecha] ?? 0) > 0) {
            $bolsa['tipo_fecha_imp'][$kTipoFecha]--;

            return true;
        }

        $kFecha = $fecha.'|'.$signed;
        if (($bolsa['fecha_imp'][$kFecha] ?? 0) > 0) {
            $bolsa['fecha_imp'][$kFecha]--;

            return true;
        }

        // Pago partido en ERP: 1 línea Anita ↔ suma de N líneas mismo nro OP.
        if (in_array($tipo, self::TIPOS_PAGO, true) && $nroKey !== '') {
            $pk = $tipo.'|'.$nroKey;
            $restos = $bolsa['pago_restos'][$pk] ?? [];
            if ($restos !== []) {
                $suma = round(array_sum($restos), 2);
                if (abs(abs($suma) - $absNum) < 0.05) {
                    unset($bolsa['pago_restos'][$pk]);
                    foreach ($restos as $linea) {
                        $a = number_format(abs($linea), 2, '.', '');
                        $s = number_format($linea, 2, '.', '');
                        foreach ([$tipo.'|'.$nroKey.'|'.$a, '*|'.$nroKey.'|'.$a] as $k) {
                            if (($bolsa['nro_imp'][$k] ?? 0) > 0) {
                                $bolsa['nro_imp'][$k]--;
                            }
                        }
                        // no tocamos fecha bags: ya no se usan para este pago
                        unset($s);
                    }

                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array{pago_restos: array<string, list<float>>}  $bolsa
     */
    private function consumirPagoRestoLinea(array &$bolsa, string $tipo, string $nroKey, float $absNum): void
    {
        if ($nroKey === '' || ! in_array($tipo, self::TIPOS_PAGO, true)) {
            return;
        }
        $pk = $tipo.'|'.$nroKey;
        $restos = $bolsa['pago_restos'][$pk] ?? [];
        foreach ($restos as $i => $linea) {
            if (abs(abs($linea) - $absNum) < self::TOLERANCIA) {
                unset($bolsa['pago_restos'][$pk][$i]);
                $bolsa['pago_restos'][$pk] = array_values($bolsa['pago_restos'][$pk]);
                if ($bolsa['pago_restos'][$pk] === []) {
                    unset($bolsa['pago_restos'][$pk]);
                }

                return;
            }
        }
    }

    private function nroKey(string $nroComp): string
    {
        $nro = strtoupper(trim($nroComp));
        if ($nro === '' || strcasecmp($nro, 'apertura') === 0) {
            return '';
        }
        if (preg_match('/^([A-Z])\s*-?\s*(\d+)\s*-\s*(\d+)/', $nro, $m)) {
            return $this->nroKeyFromParts($m[1], (int) $m[2], (int) $m[3]);
        }
        if (preg_match('/(\d+)\s*-\s*(\d+)/', $nro, $m)) {
            return 'X|'.((int) $m[1]).'|'.((int) $m[2]);
        }

        return preg_replace('/\s+/', '', $nro) ?: '';
    }

    private function nroKeyFromParts(string $letra, int $sucursal, int $numero): string
    {
        $letra = strtoupper(trim($letra));
        if ($letra === '') {
            $letra = 'X';
        }

        return $letra.'|'.$sucursal.'|'.$numero;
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
