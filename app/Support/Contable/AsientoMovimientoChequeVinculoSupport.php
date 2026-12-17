<?php

declare(strict_types=1);

namespace App\Support\Contable;

use App\Models\Caja\Cheque;
use App\Models\Contable\Asiento;
use App\Models\Contable\Asiento_Movimiento;
use Illuminate\Support\Facades\Schema;

/**
 * Vincula cheques emitidos a líneas de asiento_movimiento (pata banco) y
 * asegura el texto «Ch: N» en la observación.
 */
final class AsientoMovimientoChequeVinculoSupport
{
    public static function columnaChequeDisponible(): bool
    {
        return Schema::hasTable('asiento_movimiento')
            && Schema::hasColumn('asiento_movimiento', 'cheque_id');
    }

    /**
     * Texto canónico de observación con número de cheque (compat mayor / Anita).
     */
    public static function asegurarChEnObservacion(string $observacion, string $numerocheque): string
    {
        $nro = self::normalizarNumero($numerocheque);
        if ($nro === '' || $nro === '0') {
            return trim($observacion);
        }

        $base = trim($observacion);
        // Ya tiene Ch: N o Ch N (sin dos puntos).
        if (preg_match('/\bCh:?\s*0*'.$nro.'\b/i', $base) === 1) {
            // Normaliza «Ch N» → «Ch: N» sin tocar el resto.
            $base = preg_replace('/\bCh\s+(?!\:)(0*'.$nro.')\b/i', 'Ch: $1', $base) ?? $base;

            return trim($base);
        }

        return trim($base === '' ? 'Ch: '.$nro : $base.' Ch: '.$nro);
    }

    public static function normalizarNumero(string $raw): string
    {
        $n = preg_replace('/\D+/', '', $raw) ?? '';

        return ltrim($n, '0') ?: ($n !== '' ? '0' : '');
    }

    /**
     * Tras grabar cheques + asiento: completa cheque_id y Ch: en la pata banco.
     *
     * @return array{vinculados: int, observaciones: int}
     */
    public static function vincularDesdeAsiento(int $asientoId): array
    {
        if ($asientoId <= 0 || ! self::columnaChequeDisponible()) {
            return ['vinculados' => 0, 'observaciones' => 0];
        }

        $asiento = Asiento::query()->find($asientoId);
        if ($asiento === null) {
            return ['vinculados' => 0, 'observaciones' => 0];
        }

        $cajaId = (int) ($asiento->caja_movimiento_id ?? 0);
        $pagoId = (int) ($asiento->pagoproveedor_id ?? 0);

        $chequesQ = Cheque::query()->where('origen', 'E');
        if ($cajaId > 0 && $pagoId > 0) {
            $chequesQ->where(function ($q) use ($cajaId, $pagoId): void {
                $q->where('caja_movimiento_id', $cajaId)
                    ->orWhere('pagoproveedor_id', $pagoId);
            });
        } elseif ($cajaId > 0) {
            $chequesQ->where('caja_movimiento_id', $cajaId);
        } elseif ($pagoId > 0) {
            $chequesQ->where('pagoproveedor_id', $pagoId);
        } else {
            return ['vinculados' => 0, 'observaciones' => 0];
        }

        $cheques = $chequesQ
            ->with('cuentacajas:id,cuentacontable_id')
            ->orderBy('id')
            ->get();

        if ($cheques->isEmpty()) {
            return ['vinculados' => 0, 'observaciones' => 0];
        }

        return self::aplicarVinculos($asiento, $cheques);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Cheque>  $cheques
     * @return array{vinculados: int, observaciones: int}
     */
    private static function aplicarVinculos(Asiento $asiento, $cheques): array
    {
        $cuentasBanco = [];
        foreach ($cheques as $ch) {
            $ctaId = (int) ($ch->cuentacajas->cuentacontable_id ?? 0);
            if ($ctaId > 0) {
                $cuentasBanco[$ctaId] = true;
            }
        }
        if ($cuentasBanco === []) {
            return ['vinculados' => 0, 'observaciones' => 0];
        }

        $lineas = Asiento_Movimiento::query()
            ->where('asiento_id', $asiento->id)
            ->whereIn('cuentacontable_id', array_keys($cuentasBanco))
            ->orderBy('id')
            ->get();

        $vinculados = 0;
        $observaciones = 0;
        $usadosCheque = [];

        // 1) Ya tienen cheque_id: solo normalizar observación.
        foreach ($lineas as $mov) {
            $chId = (int) ($mov->cheque_id ?? 0);
            if ($chId <= 0) {
                continue;
            }
            $ch = $cheques->firstWhere('id', $chId);
            if ($ch === null) {
                continue;
            }
            $usadosCheque[$chId] = true;
            $nueva = self::asegurarChEnObservacion((string) ($mov->observacion ?? ''), (string) $ch->numerocheque);
            if ($nueva !== (string) ($mov->observacion ?? '')) {
                $mov->observacion = $nueva;
                $mov->save();
                $observaciones++;
            }
        }

        // 2) Match por Ch: / Ch N en observación.
        foreach ($lineas as $mov) {
            if ((int) ($mov->cheque_id ?? 0) > 0) {
                continue;
            }
            $nroObs = self::extraerNroDeObservacion((string) ($mov->observacion ?? ''));
            if ($nroObs === null) {
                continue;
            }
            $candidato = null;
            foreach ($cheques as $ch) {
                if (isset($usadosCheque[(int) $ch->id])) {
                    continue;
                }
                $ctaId = (int) ($ch->cuentacajas->cuentacontable_id ?? 0);
                if ($ctaId !== (int) $mov->cuentacontable_id) {
                    continue;
                }
                if (self::normalizarNumero((string) $ch->numerocheque) !== $nroObs) {
                    continue;
                }
                $candidato = $ch;
                break;
            }
            if ($candidato === null) {
                continue;
            }
            $mov->cheque_id = (int) $candidato->id;
            $usadosCheque[(int) $candidato->id] = true;
            $nueva = self::asegurarChEnObservacion((string) ($mov->observacion ?? ''), (string) $candidato->numerocheque);
            if ($nueva !== (string) ($mov->observacion ?? '')) {
                $mov->observacion = $nueva;
                $observaciones++;
            }
            $mov->save();
            $vinculados++;
        }

        // 3) 1 cheque libre + 1 línea libre misma cuenta/importe → vincular.
        $libresCheque = $cheques->filter(fn (Cheque $ch) => ! isset($usadosCheque[(int) $ch->id]));
        $libresMov = $lineas->filter(fn (Asiento_Movimiento $m) => (int) ($m->cheque_id ?? 0) <= 0);

        foreach ($libresCheque as $ch) {
            $ctaId = (int) ($ch->cuentacajas->cuentacontable_id ?? 0);
            $montoCh = round(abs((float) $ch->monto), 2);
            $match = null;
            foreach ($libresMov as $mov) {
                if ((int) ($mov->cheque_id ?? 0) > 0) {
                    continue;
                }
                if ((int) $mov->cuentacontable_id !== $ctaId) {
                    continue;
                }
                if (round(abs((float) $mov->monto), 2) !== $montoCh) {
                    continue;
                }
                $match = $mov;
                break;
            }
            if ($match === null && $libresCheque->count() === 1 && $libresMov->count() === 1) {
                $unico = $libresMov->first();
                if ($unico !== null && (int) $unico->cuentacontable_id === $ctaId) {
                    $match = $unico;
                }
            }
            if ($match === null) {
                continue;
            }
            $match->cheque_id = (int) $ch->id;
            $usadosCheque[(int) $ch->id] = true;
            $nueva = self::asegurarChEnObservacion((string) ($match->observacion ?? ''), (string) $ch->numerocheque);
            if ($nueva !== (string) ($match->observacion ?? '')) {
                $match->observacion = $nueva;
                $observaciones++;
            }
            $match->save();
            $vinculados++;
        }

        // Cabecera: si hay un solo cheque y la obs no lo menciona, append.
        if ($cheques->count() === 1) {
            $ch = $cheques->first();
            $cab = (string) ($asiento->observacion ?? '');
            $nuevaCab = self::asegurarChEnObservacion($cab, (string) $ch->numerocheque);
            if ($nuevaCab !== $cab) {
                $asiento->observacion = $nuevaCab;
                $asiento->save();
                $observaciones++;
            }
        }

        return ['vinculados' => $vinculados, 'observaciones' => $observaciones];
    }

    public static function extraerNroDeObservacion(string $obs): ?string
    {
        if (preg_match('/\bCh:?\s*(\d{5,12})\b/i', $obs, $m) === 1) {
            return self::normalizarNumero($m[1]);
        }

        return null;
    }
}
