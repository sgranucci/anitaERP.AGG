<?php

namespace App\Support\Caja;

use App\ApiAnita;
use App\Models\Caja\TesoreriaCrownCasinoOnline;
use App\Support\Caja\Flash\FlashCrownFuenteErpSupport;
use Carbon\Carbon;
use Throwable;

/**
 * En Anita, resonline sucursal Betsur (68) trae Betsur + Apuestas deportivas juntos.
 * En el ERP las apuestas se cargan aparte (ad_*). Si Betsur quedó con el consolidado
 * Anita, Gaming Win / facturación suman las apuestas dos veces.
 *
 * Días ya partidos a mano (Betsur neto + AD = Anita) no se tocan.
 */
final class TesoreriaCrownBetsurApuestasSupport
{
    /** @var array<string, float|null> */
    private static array $winAnitaPorFecha = [];

    public static function precargarAnita(string $desdeYmd, string $hastaYmd): void
    {
        $desde = Carbon::parse($desdeYmd)->toDateString();
        $hasta = Carbon::parse($hastaYmd)->toDateString();
        $desdeInt = (int) str_replace('-', '', $desde);
        $hastaInt = (int) str_replace('-', '', $hasta);
        if ($desdeInt <= 0 || $hastaInt <= 0) {
            return;
        }

        $cursor = Carbon::parse($desde)->startOfDay();
        $fin = Carbon::parse($hasta)->startOfDay();
        $hayFechaAnita = false;
        while ($cursor->lte($fin)) {
            $ymd = $cursor->toDateString();
            if (! array_key_exists($ymd, self::$winAnitaPorFecha)) {
                self::$winAnitaPorFecha[$ymd] = null;
            }
            if (FlashCrownFuenteErpSupport::leeAnita($ymd)) {
                $hayFechaAnita = true;
            }
            $cursor->addDay();
        }
        if (! $hayFechaAnita) {
            return;
        }

        $corte = FlashCrownFuenteErpSupport::fechaDesde();
        $hastaAnita = $hasta >= $corte
            ? Carbon::parse($corte)->subDay()->toDateString()
            : $hasta;
        if ($hastaAnita < $desde) {
            return;
        }
        $hastaAnitaInt = (int) str_replace('-', '', $hastaAnita);

        try {
            foreach (self::consultarAnitaRango($desdeInt, $hastaAnitaInt) as $fecha => $win) {
                if (FlashCrownFuenteErpSupport::soloErp($fecha)) {
                    continue;
                }
                self::$winAnitaPorFecha[$fecha] = $win;
            }
        } catch (Throwable) {
            // El flash sigue con lo grabado si el bridge no responde.
        }
    }

    public static function winAnitaBetsur(string $fechaYmd): ?float
    {
        $fecha = Carbon::parse($fechaYmd)->toDateString();
        if (FlashCrownFuenteErpSupport::soloErp($fecha)) {
            self::$winAnitaPorFecha[$fecha] = null;

            return null;
        }
        if (array_key_exists($fecha, self::$winAnitaPorFecha)) {
            return self::$winAnitaPorFecha[$fecha];
        }

        $int = (int) str_replace('-', '', $fecha);
        try {
            $rango = self::consultarAnitaRango($int, $int);
            self::$winAnitaPorFecha[$fecha] = $rango[$fecha] ?? null;
        } catch (Throwable) {
            self::$winAnitaPorFecha[$fecha] = null;
        }

        return self::$winAnitaPorFecha[$fecha];
    }

    /**
     * @param  array<string, mixed>  $online
     * @return array<string, mixed>
     */
    public static function netearOnlineSiBetsurIncluyeApuestas(array $online, string $fechaYmd): array
    {
        if (! self::hayApuestas($online)) {
            return $online;
        }

        $anita = self::winAnitaBetsur($fechaYmd);
        if ($anita === null) {
            return $online;
        }

        $bsWin = round((float) ($online['bs_win'] ?? 0), 2);
        if (abs($bsWin - $anita) >= 0.05) {
            return $online;
        }

        return self::restarApuestasDeBetsurOnline($online);
    }

    /**
     * El import de Anita siempre trae Betsur consolidado. Si el día ya tiene
     * apuestas cargadas a mano, se graba Betsur neto.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function netearPayloadImport(array $payload, ?TesoreriaCrownCasinoOnline $actual): array
    {
        if ($actual === null) {
            return $payload;
        }

        $ad = [
            'ad_att' => (int) ($actual->ad_attendance ?? 0),
            'ad_coin_in' => round((float) ($actual->ad_apostado ?? 0), 2),
            'ad_cage_bal' => round((float) ($actual->ad_pagado ?? 0), 2),
            'ad_win' => round((float) ($actual->ad_resultado ?? 0), 2),
        ];
        if (! self::hayApuestas($ad)) {
            return $payload;
        }

        $payload['betsur_attendance'] = (int) ($payload['betsur_attendance'] ?? 0) - $ad['ad_att'];
        $payload['betsur_apostado'] = round((float) ($payload['betsur_apostado'] ?? 0) - $ad['ad_coin_in'], 2);
        $payload['betsur_pagado'] = round((float) ($payload['betsur_pagado'] ?? 0) - $ad['ad_cage_bal'], 2);
        $calc = TesoreriaCrownResultadoOnlineCalculo::desdeApostadoPagado(
            (float) $payload['betsur_apostado'],
            (float) $payload['betsur_pagado'],
        );
        $payload['betsur_resultado'] = $calc['resultado'];
        $payload['betsur_porcentaje'] = $calc['porcentaje'];

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $online
     */
    private static function hayApuestas(array $online): bool
    {
        return abs((float) ($online['ad_win'] ?? 0)) >= 0.001
            || abs((float) ($online['ad_coin_in'] ?? 0)) >= 0.001
            || (int) ($online['ad_att'] ?? 0) !== 0;
    }

    /**
     * @param  array<string, mixed>  $online
     * @return array<string, mixed>
     */
    private static function restarApuestasDeBetsurOnline(array $online): array
    {
        $online['bs_att'] = (int) ($online['bs_att'] ?? 0) - (int) ($online['ad_att'] ?? 0);
        $online['bs_coin_in'] = round((float) ($online['bs_coin_in'] ?? 0) - (float) ($online['ad_coin_in'] ?? 0), 2);
        $online['bs_cage_bal'] = round((float) ($online['bs_cage_bal'] ?? 0) - (float) ($online['ad_cage_bal'] ?? 0), 2);
        $online['bs_win'] = round((float) ($online['bs_win'] ?? 0) - (float) ($online['ad_win'] ?? 0), 2);

        return $online;
    }

    /**
     * @return array<string, float> fecha Y-m-d => win consolidado Anita
     */
    private static function consultarAnitaRango(int $desdeInt, int $hastaInt): array
    {
        $sucursal = (int) config('caja_anita.sucursal_betsur_online', 68);
        if ($sucursal <= 0) {
            return [];
        }

        $api = new ApiAnita;
        $payload = [
            'acc' => 'customSql',
            'campos' => 'f,ap,pg,res',
            'customSql' => 'SELECT resol_fecha f, resol_apostado ap, resol_pagado pg, resol_resultado res'
                .' FROM resonline WHERE resol_sucursal = '.$sucursal
                .' AND resol_fecha BETWEEN '.$desdeInt.' AND '.$hastaInt,
            'sistema' => 'ventas',
            'ifx_server' => (string) config('caja_anita.ifx_server_casino_online', 'acncadmin'),
            'path_sistema' => (string) config('caja_anita.path_sistema_casino_online', '/usr2/casino'),
        ];
        $raw = $api->apiCall($payload);
        $error = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
        if ($error !== null && $error !== '') {
            return [];
        }
        $filas = json_decode(is_string($raw) ? $raw : '[]');
        if (! is_array($filas)) {
            return [];
        }

        $out = [];
        foreach ($filas as $fila) {
            $fecha = self::ymd((int) ($fila->f ?? 0));
            if ($fecha === '') {
                continue;
            }
            $apostado = round((float) ($fila->ap ?? 0), 2);
            $pagado = round((float) ($fila->pg ?? 0), 2);
            $out[$fecha] = TesoreriaCrownResultadoOnlineCalculo::resultado($apostado, $pagado);
        }

        return $out;
    }

    private static function ymd(int $fechaInt): string
    {
        if ($fechaInt <= 0) {
            return '';
        }

        return sprintf(
            '%04d-%02d-%02d',
            intdiv($fechaInt, 10000),
            intdiv($fechaInt % 10000, 100),
            $fechaInt % 100
        );
    }
}
