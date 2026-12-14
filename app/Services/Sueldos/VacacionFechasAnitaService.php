<?php

namespace App\Services\Sueldos;

use App\ApiAnita;
use App\Support\Sueldos\VacacionFechaAnita;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Completa fecha programada (vacempl) y fecha real (vacreal) en el tramo del legajo.
 * No mueve fecha_desde/hasta: eso sigue siendo el tramo que ya liquidó o va a liquidar.
 */
class VacacionFechasAnitaService
{
    /**
     * @return array{filas:int,actualizadas:int,sin_par:int,distintas:int,errores:list<string>}
     */
    public function completar(bool $dryRun = true): array
    {
        $res = [
            'filas' => 0,
            'actualizadas' => 0,
            'sin_par' => 0,
            'distintas' => 0,
            'errores' => [],
        ];
        if (! Schema::hasColumn('empleado_ausencia_sueldos', 'fecha_programada')
            || ! Schema::hasColumn('empleado_ausencia_sueldos', 'fecha_real')) {
            $res['errores'][] = 'Faltan las columnas fecha_programada y fecha_real.';

            return $res;
        }

        $empresaPorCodigo = [];
        foreach (DB::table('empresa')->select('id', 'codigo')->get() as $empresa) {
            $codigo = $this->normCodigo($empresa->codigo);
            if ($codigo !== null) {
                $empresaPorCodigo[$codigo] = (int) $empresa->id;
            }
        }

        $api = new ApiAnita();
        $programadas = $this->salidas($api, 'vacempl', 'vace', $empresaPorCodigo, $res);
        $reales = $this->salidas($api, 'vacreal', 'vacr', $empresaPorCodigo, $res);
        if ($res['errores'] !== []) {
            return $res;
        }

        $filas = DB::table('empleado_ausencia_sueldos as a')
            ->join('empleado_sueldos as e', 'e.id', '=', 'a.empleado_id')
            ->where(function ($q) {
                $q->where('a.observacion', 'like', 'Plan Anita vacempl%')
                    ->orWhere('a.observacion', 'like', 'Plan Excel vacaciones reales%');
            })
            ->get(['a.id', 'a.fecha_desde', 'a.observacion', 'a.fecha_programada', 'a.fecha_real', 'e.empresa_id', 'e.legajo']);

        $res['filas'] = $filas->count();
        $ahora = now();
        foreach ($filas as $fila) {
            $periodo = $this->periodo((string) $fila->observacion);
            if ($periodo === null) {
                $res['sin_par']++;
                continue;
            }
            $clave = (int) $fila->empresa_id.'|'.(int) $fila->legajo.'|'.$periodo;
            $programada = $this->elegir($programadas[$clave] ?? [], (string) $fila->fecha_desde);
            $real = $this->elegir($reales[$clave] ?? [], (string) $fila->fecha_desde);
            $yaProg = $fila->fecha_programada ? substr((string) $fila->fecha_programada, 0, 10) : null;
            $yaReal = $fila->fecha_real ? substr((string) $fila->fecha_real, 0, 10) : null;
            // Anita manda cuando tiene fecha. Si de un lado no hay fila, no se borra lo cargado.
            $programada = $programada ?? $yaProg;
            $real = $real ?? $yaReal;
            if ($programada === null && $real === null) {
                $res['sin_par']++;
                continue;
            }
            if ($programada !== null && $real !== null && $programada !== $real) {
                $res['distintas']++;
            }
            if ($yaProg === $programada && $yaReal === $real) {
                continue;
            }
            $res['actualizadas']++;
            if ($dryRun) {
                continue;
            }
            DB::table('empleado_ausencia_sueldos')->where('id', $fila->id)->update([
                'fecha_programada' => $programada,
                'fecha_real' => $real,
                'updated_at' => $ahora,
            ]);
        }

        return $res;
    }

    /**
     * Una sola salida en el período se usa siempre. Si hay varias, solo la que
     * coincide con el tramo cargado. Si no coincide ninguna, no se adivina.
     *
     * @param  list<int>  $salidasYmd
     */
    public function elegir(array $salidasYmd, string $fechaDesde): ?string
    {
        $salidasYmd = array_values(array_unique(array_filter($salidasYmd, fn ($f) => (int) $f > 0)));
        if ($salidasYmd === []) {
            return null;
        }
        if (count($salidasYmd) === 1) {
            return VacacionFechaAnita::erpDesdeAnita($salidasYmd[0]);
        }
        $aguja = (int) str_replace('-', '', substr($fechaDesde, 0, 10));
        foreach ($salidasYmd as $salida) {
            if ((int) $salida === $aguja) {
                return VacacionFechaAnita::erpDesdeAnita($salida);
            }
        }

        return null;
    }

    /**
     * @param  array<string, int>  $empresaPorCodigo
     * @param  array{errores:list<string>}  $res
     * @return array<string, list<int>>
     */
    private function salidas(ApiAnita $api, string $tabla, string $prefijo, array $empresaPorCodigo, array &$res): array
    {
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall([
            'acc' => 'list',
            'sistema' => 'sueldos',
            'tabla' => $tabla,
            'campos' => $prefijo.'_empresa, '.$prefijo.'_legajo, '.$prefijo.'_periodo, '.$prefijo.'_sale_vac',
            'whereArmado' => ' WHERE '.$prefijo.'_periodo >= 200001 AND '.$prefijo.'_periodo < 202801',
            'orderBy' => $prefijo.'_empresa, '.$prefijo.'_legajo, '.$prefijo.'_periodo, '.$prefijo.'_sale_vac',
        ]));
        if (! empty($parsed['error_lectura'])) {
            $res['errores'][] = 'Lectura '.$tabla.': '.$parsed['error_lectura'];

            return [];
        }

        $out = [];
        foreach ($parsed['filas'] as $fila) {
            $codigo = $this->normCodigo($fila->{$prefijo.'_empresa'} ?? null);
            $empresaId = $codigo !== null ? ($empresaPorCodigo[$codigo] ?? null) : null;
            $legajo = (int) ($fila->{$prefijo.'_legajo'} ?? 0);
            $periodo = (int) ($fila->{$prefijo.'_periodo'} ?? 0);
            $sale = (int) ($fila->{$prefijo.'_sale_vac'} ?? 0);
            if ($empresaId === null || $legajo <= 0 || $periodo <= 0 || $sale <= 0) {
                continue;
            }
            $out[$empresaId.'|'.$legajo.'|'.$periodo][] = $sale;
        }

        return $out;
    }

    private function periodo(string $observacion): ?int
    {
        if (preg_match('/(\d{6})\s*$/', trim($observacion), $m) !== 1) {
            return null;
        }
        $periodo = (int) $m[1];

        return $periodo >= 199001 && $periodo <= 210012 ? $periodo : null;
    }

    private function normCodigo($valor): ?string
    {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }
        if (is_numeric($texto)) {
            return (string) (int) $texto;
        }

        return mb_strtoupper($texto);
    }
}
