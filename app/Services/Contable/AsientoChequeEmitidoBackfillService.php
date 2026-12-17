<?php

declare(strict_types=1);

namespace App\Services\Contable;

use App\Models\Caja\Cheque;
use App\Models\Contable\Asiento;
use App\Models\Contable\Asiento_Movimiento;
use App\Support\Contable\AsientoMovimientoChequeVinculoSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Completa cheque_id + «Ch: N» en patas banco de asientos con cheques emitidos ERP.
 */
final class AsientoChequeEmitidoBackfillService
{
    /**
     * @return array{
     *   asientos: int,
     *   set_cheque_id: int,
     *   append_ch: int,
     *   normalizar_ch: int,
     *   split: int,
     *   muestra: list<array<string, mixed>>,
     *   ejecutado: bool
     * }
     */
    public function ejecutar(bool $persistir): array
    {
        if (! AsientoMovimientoChequeVinculoSupport::columnaChequeDisponible()) {
            throw new \RuntimeException('Falta la columna asiento_movimiento.cheque_id. Corra la migración.');
        }

        $resultado = [
            'asientos' => 0,
            'set_cheque_id' => 0,
            'append_ch' => 0,
            'normalizar_ch' => 0,
            'split' => 0,
            'muestra' => [],
            'ejecutado' => $persistir,
        ];

        $asientoIds = $this->asientosCandidatos();
        $resultado['asientos'] = count($asientoIds);

        foreach ($asientoIds as $asientoId) {
            $detalle = $this->procesarAsiento((int) $asientoId, $persistir);
            $resultado['set_cheque_id'] += $detalle['set_cheque_id'];
            $resultado['append_ch'] += $detalle['append_ch'];
            $resultado['normalizar_ch'] += $detalle['normalizar_ch'];
            $resultado['split'] += $detalle['split'];
            if ($detalle['cambio'] && count($resultado['muestra']) < 40) {
                $resultado['muestra'][] = $detalle['resumen'];
            }
        }

        return $resultado;
    }

    /**
     * @return list<int>
     */
    private function asientosCandidatos(): array
    {
        $viaCaja = DB::table('cheque as ch')
            ->join('asiento as a', 'a.caja_movimiento_id', '=', 'ch.caja_movimiento_id')
            ->where('ch.origen', 'E')
            ->whereNotNull('ch.caja_movimiento_id')
            ->distinct()
            ->pluck('a.id')
            ->all();

        $viaPago = DB::table('cheque as ch')
            ->join('asiento as a', 'a.pagoproveedor_id', '=', 'ch.pagoproveedor_id')
            ->where('ch.origen', 'E')
            ->whereNotNull('ch.pagoproveedor_id')
            ->distinct()
            ->pluck('a.id')
            ->all();

        $ids = array_values(array_unique(array_map('intval', array_merge($viaCaja, $viaPago))));
        sort($ids);

        return $ids;
    }

    /**
     * @return array{
     *   set_cheque_id: int,
     *   append_ch: int,
     *   normalizar_ch: int,
     *   split: int,
     *   cambio: bool,
     *   resumen: array<string, mixed>
     * }
     */
    private function procesarAsiento(int $asientoId, bool $persistir): array
    {
        $out = [
            'set_cheque_id' => 0,
            'append_ch' => 0,
            'normalizar_ch' => 0,
            'split' => 0,
            'cambio' => false,
            'resumen' => [
                'asiento_id' => $asientoId,
                'numeroasiento' => null,
                'acciones' => [],
            ],
        ];

        $asiento = Asiento::query()->find($asientoId);
        if ($asiento === null) {
            return $out;
        }
        $out['resumen']['numeroasiento'] = (int) $asiento->numeroasiento;

        $cheques = $this->chequesDelAsiento($asiento);
        if ($cheques->isEmpty()) {
            return $out;
        }

        $cuentasBanco = [];
        foreach ($cheques as $ch) {
            $cta = (int) ($ch->cuentacajas->cuentacontable_id ?? 0);
            if ($cta > 0) {
                $cuentasBanco[$cta] = true;
            }
        }
        if ($cuentasBanco === []) {
            return $out;
        }

        $lineas = Asiento_Movimiento::query()
            ->where('asiento_id', $asientoId)
            ->whereIn('cuentacontable_id', array_keys($cuentasBanco))
            ->orderBy('id')
            ->get();

        // Split: N cheques misma cuenta, 1 sola línea agregada.
        foreach ($this->gruposParaSplit($cheques, $lineas) as $grupo) {
            $out['split']++;
            $out['cambio'] = true;
            $out['resumen']['acciones'][] = 'split cuenta '.$grupo['cuenta_id'].' → '.count($grupo['cheques']).' líneas';
            if ($persistir) {
                $this->ejecutarSplit($grupo['linea'], $grupo['cheques']);
            }
        }

        // Recargar líneas tras split lógico (en dry-run simulamos el estado post-vínculo).
        if ($persistir) {
            $lineas = Asiento_Movimiento::query()
                ->where('asiento_id', $asientoId)
                ->whereIn('cuentacontable_id', array_keys($cuentasBanco))
                ->orderBy('id')
                ->get();
        }

        $usados = [];
        foreach ($lineas as $mov) {
            if ((int) ($mov->cheque_id ?? 0) > 0) {
                $usados[(int) $mov->cheque_id] = true;
            }
        }

        foreach ($lineas as $mov) {
            $ch = $this->resolverChequeParaLinea($mov, $cheques, $usados);
            if ($ch === null) {
                continue;
            }

            $obsAntes = (string) ($mov->observacion ?? '');
            $obsDespues = AsientoMovimientoChequeVinculoSupport::asegurarChEnObservacion(
                $obsAntes,
                (string) $ch->numerocheque
            );
            $teniaId = (int) ($mov->cheque_id ?? 0) === (int) $ch->id;
            $necesitaId = ! $teniaId;
            $necesitaObs = $obsDespues !== $obsAntes;
            $eraSinDosPuntos = preg_match('/\bCh\s+(?!\:)0*'.preg_quote(
                AsientoMovimientoChequeVinculoSupport::normalizarNumero((string) $ch->numerocheque),
                '/'
            ).'\b/i', $obsAntes) === 1;

            if (! $necesitaId && ! $necesitaObs) {
                $usados[(int) $ch->id] = true;
                continue;
            }

            $out['cambio'] = true;
            if ($necesitaId) {
                $out['set_cheque_id']++;
                $out['resumen']['acciones'][] = 'set cheque_id='.$ch->id.' nro='.$ch->numerocheque;
            }
            if ($necesitaObs) {
                if ($eraSinDosPuntos) {
                    $out['normalizar_ch']++;
                    $out['resumen']['acciones'][] = 'normalizar Ch '.$ch->numerocheque;
                } else {
                    $out['append_ch']++;
                    $out['resumen']['acciones'][] = 'append Ch: '.$ch->numerocheque;
                }
            }

            if ($persistir) {
                if ($necesitaId) {
                    $mov->cheque_id = (int) $ch->id;
                }
                if ($necesitaObs) {
                    $mov->observacion = $obsDespues;
                }
                $mov->save();
            }
            $usados[(int) $ch->id] = true;
        }

        // Cabecera: un solo cheque.
        if ($cheques->count() === 1) {
            $ch = $cheques->first();
            $cabAntes = (string) ($asiento->observacion ?? '');
            $cabDespues = AsientoMovimientoChequeVinculoSupport::asegurarChEnObservacion(
                $cabAntes,
                (string) $ch->numerocheque
            );
            if ($cabDespues !== $cabAntes) {
                $out['cambio'] = true;
                $out['append_ch']++;
                $out['resumen']['acciones'][] = 'cabecera Ch: '.$ch->numerocheque;
                if ($persistir) {
                    $asiento->observacion = $cabDespues;
                    $asiento->save();
                }
            }
        }

        return $out;
    }

    /**
     * @return Collection<int, Cheque>
     */
    private function chequesDelAsiento(Asiento $asiento): Collection
    {
        $cajaId = (int) ($asiento->caja_movimiento_id ?? 0);
        $pagoId = (int) ($asiento->pagoproveedor_id ?? 0);
        $q = Cheque::query()->where('origen', 'E');
        if ($cajaId > 0 && $pagoId > 0) {
            $q->where(function ($w) use ($cajaId, $pagoId): void {
                $w->where('caja_movimiento_id', $cajaId)->orWhere('pagoproveedor_id', $pagoId);
            });
        } elseif ($cajaId > 0) {
            $q->where('caja_movimiento_id', $cajaId);
        } elseif ($pagoId > 0) {
            $q->where('pagoproveedor_id', $pagoId);
        } else {
            return collect();
        }

        return $q->with('cuentacajas:id,cuentacontable_id')->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, Cheque>  $cheques
     * @param  Collection<int, Asiento_Movimiento>  $lineas
     * @return list<array{cuenta_id: int, linea: Asiento_Movimiento, cheques: Collection<int, Cheque>}>
     */
    private function gruposParaSplit(Collection $cheques, Collection $lineas): array
    {
        $out = [];
        $porCuenta = $cheques->groupBy(fn (Cheque $ch) => (int) ($ch->cuentacajas->cuentacontable_id ?? 0));
        foreach ($porCuenta as $cuentaId => $chs) {
            $cuentaId = (int) $cuentaId;
            if ($cuentaId <= 0 || $chs->count() < 2) {
                continue;
            }
            $lineasCuenta = $lineas->filter(
                fn (Asiento_Movimiento $m) => (int) $m->cuentacontable_id === $cuentaId
                    && (int) ($m->cheque_id ?? 0) <= 0
            );
            if ($lineasCuenta->count() !== 1) {
                continue;
            }
            $linea = $lineasCuenta->first();
            $sumaCheques = round($chs->sum(fn (Cheque $c) => abs((float) $c->monto)), 2);
            $montoLin = round(abs((float) $linea->monto), 2);
            if (abs($sumaCheques - $montoLin) > 0.02) {
                continue;
            }
            // Si la obs ya discrimina un solo Ch, no partir (debe haber N líneas).
            $nrosEnObs = AsientoMovimientoChequeVinculoSupport::extraerNroDeObservacion((string) ($linea->observacion ?? ''));
            if ($nrosEnObs !== null && $chs->count() > 1) {
                // Una obs con un solo Ch y N cheques → igual split.
            }
            $out[] = [
                'cuenta_id' => $cuentaId,
                'linea' => $linea,
                'cheques' => $chs->values(),
            ];
        }

        return $out;
    }

    /**
     * @param  Collection<int, Cheque>  $cheques
     */
    private function ejecutarSplit(Asiento_Movimiento $linea, Collection $cheques): void
    {
        $plantilla = [
            'asiento_id' => (int) $linea->asiento_id,
            'cuentacontable_id' => (int) $linea->cuentacontable_id,
            'centrocosto_id' => $linea->centrocosto_id,
            'moneda_id' => $linea->moneda_id,
            'cotizacion' => $linea->cotizacion,
            'comprobante_proveedor_id' => $linea->comprobante_proveedor_id,
            'comprobante_proveedor_concepto_id' => $linea->comprobante_proveedor_concepto_id,
            'concepto_ivacompra_id' => $linea->concepto_ivacompra_id,
            'anita_tipo' => $linea->anita_tipo,
            'anita_letra' => $linea->anita_letra,
            'anita_sucursal' => $linea->anita_sucursal,
            'anita_nro' => $linea->anita_nro,
            'nro_ordencompra' => $linea->nro_ordencompra,
        ];
        $signo = (float) $linea->monto < 0 ? -1.0 : 1.0;
        $obsBase = (string) ($linea->observacion ?? '');

        DB::transaction(function () use ($linea, $cheques, $plantilla, $signo, $obsBase): void {
            foreach ($cheques as $ch) {
                $obs = AsientoMovimientoChequeVinculoSupport::asegurarChEnObservacion($obsBase, (string) $ch->numerocheque);
                Asiento_Movimiento::query()->create(array_merge($plantilla, [
                    'monto' => $signo * abs((float) $ch->monto),
                    'observacion' => $obs,
                    'cheque_id' => (int) $ch->id,
                ]));
            }
            EloquentAuditDeleteSupport::each(
                Asiento_Movimiento::query()->whereKey($linea->id)
            );
        });
    }

    /**
     * @param  Collection<int, Cheque>  $cheques
     * @param  array<int, true>  $usados
     */
    private function resolverChequeParaLinea(
        Asiento_Movimiento $mov,
        Collection $cheques,
        array $usados,
    ): ?Cheque {
        $ya = (int) ($mov->cheque_id ?? 0);
        if ($ya > 0) {
            return $cheques->firstWhere('id', $ya);
        }

        $nroObs = AsientoMovimientoChequeVinculoSupport::extraerNroDeObservacion((string) ($mov->observacion ?? ''));
        if ($nroObs !== null) {
            foreach ($cheques as $ch) {
                if (isset($usados[(int) $ch->id])) {
                    continue;
                }
                if ((int) ($ch->cuentacajas->cuentacontable_id ?? 0) !== (int) $mov->cuentacontable_id) {
                    continue;
                }
                if (AsientoMovimientoChequeVinculoSupport::normalizarNumero((string) $ch->numerocheque) === $nroObs) {
                    return $ch;
                }
            }
        }

        $monto = round(abs((float) $mov->monto), 2);
        $candidatos = $cheques->filter(function (Cheque $ch) use ($mov, $usados, $monto): bool {
            if (isset($usados[(int) $ch->id])) {
                return false;
            }
            if ((int) ($ch->cuentacajas->cuentacontable_id ?? 0) !== (int) $mov->cuentacontable_id) {
                return false;
            }

            return round(abs((float) $ch->monto), 2) === $monto;
        });
        if ($candidatos->count() === 1) {
            return $candidatos->first();
        }

        $libres = $cheques->filter(fn (Cheque $ch) => ! isset($usados[(int) $ch->id])
            && (int) ($ch->cuentacajas->cuentacontable_id ?? 0) === (int) $mov->cuentacontable_id);
        if ($libres->count() === 1) {
            return $libres->first();
        }

        return null;
    }
}
