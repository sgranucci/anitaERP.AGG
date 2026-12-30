<?php

declare(strict_types=1);

namespace App\Support\Contable\ConciliacionBancaria;

use App\Models\Caja\Cheque;
use Illuminate\Support\Facades\Schema;

/**
 * IEV de Anita «REEMPLAZO DE ECHEQ NRO …»: el mayor asienta las dos patas en la misma
 * cuenta banco (debe = anula el cheque viejo, haber = nace el cheque nuevo).
 * El número del texto a veces viene cortado (7580341 por 75803418).
 */
final class ConciliacionBancariaReemplazoEcheqSupport
{
    /** @var array<string, array{viejo: ?array{id: int, nro: string}, nuevo: ?array{id: int, nro: string}}> */
    private static array $cache = [];

    /**
     * @param  array<string, mixed>  $contable
     */
    public static function esReemplazo(array $contable): bool
    {
        return self::prefijoDesdeDescripcion($contable) !== null;
    }

    /**
     * Pata debe: anula el cheque original. Se cruza con la OPP/CHP de ese cheque.
     *
     * @param  array<string, mixed>  $contable
     */
    public static function esPataAnulacion(array $contable): bool
    {
        if (! self::esReemplazo($contable)) {
            return false;
        }

        return self::importeDebe($contable) > self::importeHaber($contable) + 0.004;
    }

    /**
     * Pata haber: el cheque de reemplazo, pendiente hasta el débito del banco.
     *
     * @param  array<string, mixed>  $contable
     */
    public static function esPataVigente(array $contable): bool
    {
        if (! self::esReemplazo($contable)) {
            return false;
        }

        return self::importeHaber($contable) > self::importeDebe($contable) + 0.004;
    }

    /**
     * Prefijo citado en «REEMPLAZO DE ECHEQ NRO 7580341».
     *
     * @param  array<string, mixed>  $contable
     */
    public static function prefijoDesdeDescripcion(array $contable): ?string
    {
        $desc = (string) ($contable['descripcion'] ?? '');
        if ($desc === '' || preg_match('/\bREEMPLAZO\s+DE\s+E-?CHEQ\s+NRO\.?\s*(\d{5,12})\b/i', $desc, $m) !== 1) {
            return null;
        }
        $n = ltrim($m[1], '0');

        return $n !== '' ? $n : null;
    }

    /**
     * Número de cheque de esa pata: el anulado (debe) o el vigente (haber).
     *
     * @param  array<string, mixed>  $contable
     */
    public static function numeroChequeDelMovimiento(
        array $contable,
        int $empresaId = 0,
        int $cuentacajaId = 0,
    ): ?string {
        $par = self::resolverPar($contable, $empresaId, $cuentacajaId);
        if ($par === null) {
            return null;
        }
        if (self::esPataAnulacion($contable)) {
            return $par['viejo']['nro'] ?? null;
        }
        if (self::esPataVigente($contable)) {
            return $par['nuevo']['nro'] ?? null;
        }

        return $par['viejo']['nro'] ?? null;
    }

    /**
     * Completa cheque_ref / cheque_id en las patas IEV de reemplazo.
     *
     * @param  list<array<string, mixed>>  $contables
     * @return list<array<string, mixed>>
     */
    public static function enriquecer(array $contables, int $empresaId = 0, int $cuentacajaId = 0): array
    {
        foreach ($contables as $i => $mov) {
            if (! is_array($mov) || ! self::esReemplazo($mov)) {
                continue;
            }
            $par = self::resolverPar($mov, $empresaId, $cuentacajaId);
            if ($par === null) {
                continue;
            }
            if (self::esPataAnulacion($mov) && $par['viejo'] !== null) {
                $contables[$i]['cheque_ref'] = $par['viejo']['nro'];
                $contables[$i]['cheque_id'] = $par['viejo']['id'];
                $contables[$i]['cheque_vigente'] = $par['viejo']['nro'];
            } elseif (self::esPataVigente($mov) && $par['nuevo'] !== null) {
                $contables[$i]['cheque_ref'] = $par['nuevo']['nro'];
                $contables[$i]['cheque_id'] = $par['nuevo']['id'];
                $contables[$i]['cheque_vigente'] = $par['nuevo']['nro'];
            }
        }

        return $contables;
    }

    /**
     * @param  array<string, mixed>  $contable
     * @return array{viejo: ?array{id: int, nro: string}, nuevo: ?array{id: int, nro: string}}|null
     */
    public static function resolverPar(array $contable, int $empresaId = 0, int $cuentacajaId = 0): ?array
    {
        $prefijo = self::prefijoDesdeDescripcion($contable);
        if ($prefijo === null || ! Schema::hasTable('cheque')) {
            return null;
        }
        if ($empresaId <= 0) {
            $empresaId = (int) ($contable['empresa_id'] ?? 0);
        }
        if ($cuentacajaId <= 0) {
            $cuentacajaId = (int) ($contable['cuentacaja_id'] ?? 0);
        }
        $importe = max(self::importeDebe($contable), self::importeHaber($contable));
        $fecha = self::fechaYmd($contable);
        $clave = $prefijo.'|'.$empresaId.'|'.$cuentacajaId.'|'.$fecha.'|'.number_format($importe, 2, '.', '');
        if (isset(self::$cache[$clave])) {
            return self::$cache[$clave];
        }

        $viejo = self::resolverChequeViejo($prefijo, $empresaId, $cuentacajaId);
        $nuevo = $viejo !== null
            ? self::resolverChequeNuevo($viejo, $empresaId, $cuentacajaId, $importe, $fecha)
            : null;

        return self::$cache[$clave] = ['viejo' => $viejo, 'nuevo' => $nuevo];
    }

    /**
     * @return array{id: int, nro: string}|null
     */
    private static function resolverChequeViejo(string $prefijo, int $empresaId, int $cuentacajaId): ?array
    {
        $q = Cheque::query()
            ->where('origen', 'E')
            ->where(function ($w) use ($prefijo): void {
                $w->where('numerocheque', $prefijo)
                    ->orWhere('numerocheque', 'like', $prefijo.'%');
            });
        if ($empresaId > 0) {
            $q->where('empresa_id', $empresaId);
        }
        if ($cuentacajaId > 0) {
            $q->where('cuentacaja_id', $cuentacajaId);
        }
        $rows = $q->get(['id', 'numerocheque', 'estado']);
        $cands = [];
        foreach ($rows as $ch) {
            $nro = ltrim((string) preg_replace('/\D/', '', (string) $ch->numerocheque), '0');
            if ($nro === '' || ! str_starts_with($nro, $prefijo)) {
                continue;
            }
            $cands[] = [
                'id' => (int) $ch->id,
                'nro' => $nro,
                'anulado' => strtoupper(trim((string) ($ch->estado ?? ''))) === 'A',
                'exacto' => $nro === $prefijo,
            ];
        }
        if ($cands === []) {
            return null;
        }
        $exactos = array_values(array_filter($cands, static fn (array $c): bool => $c['exacto']));
        if (count($exactos) === 1 && strlen($prefijo) >= 8) {
            return ['id' => $exactos[0]['id'], 'nro' => $exactos[0]['nro']];
        }
        $anulados = array_values(array_filter($cands, static fn (array $c): bool => $c['anulado']));
        if (count($anulados) === 1) {
            return ['id' => $anulados[0]['id'], 'nro' => $anulados[0]['nro']];
        }
        if (count($cands) === 1) {
            return ['id' => $cands[0]['id'], 'nro' => $cands[0]['nro']];
        }

        return null;
    }

    /**
     * @param  array{id: int, nro: string}  $viejo
     * @return array{id: int, nro: string}|null
     */
    private static function resolverChequeNuevo(
        array $viejo,
        int $empresaId,
        int $cuentacajaId,
        float $importe,
        string $fecha,
    ): ?array {
        if (Schema::hasColumn('cheque', 'cheque_reemplaza_id')) {
            $q = Cheque::query()
                ->where('cheque_reemplaza_id', $viejo['id'])
                ->where(function ($w): void {
                    $w->whereNull('estado')->orWhere('estado', '<>', 'A');
                });
            if ($empresaId > 0) {
                $q->where('empresa_id', $empresaId);
            }
            $porLink = $q->get(['id', 'numerocheque']);
            if ($porLink->count() === 1) {
                $nro = ltrim((string) preg_replace('/\D/', '', (string) $porLink[0]->numerocheque), '0');

                return $nro !== '' ? ['id' => (int) $porLink[0]->id, 'nro' => $nro] : null;
            }
        }

        $viejoRow = Cheque::query()->whereKey($viejo['id'])->first(['proveedor_id', 'empresa_id', 'cuentacaja_id']);
        if ($viejoRow === null) {
            return null;
        }
        $q = Cheque::query()
            ->where('origen', 'E')
            ->where('id', '<>', $viejo['id'])
            ->where(function ($w): void {
                $w->whereNull('estado')->orWhere('estado', '<>', 'A');
            });
        $emp = $empresaId > 0 ? $empresaId : (int) ($viejoRow->empresa_id ?? 0);
        $cta = $cuentacajaId > 0 ? $cuentacajaId : (int) ($viejoRow->cuentacaja_id ?? 0);
        if ($emp > 0) {
            $q->where('empresa_id', $emp);
        }
        if ($cta > 0) {
            $q->where('cuentacaja_id', $cta);
        }
        if ((int) ($viejoRow->proveedor_id ?? 0) > 0) {
            $q->where('proveedor_id', (int) $viejoRow->proveedor_id);
        }
        if ($importe > 0.004) {
            $q->whereRaw('ABS(monto - ?) < 0.02', [$importe]);
        }
        if ($fecha !== '') {
            $q->whereDate('fechaemision', $fecha);
        }
        $rows = $q->get(['id', 'numerocheque']);
        if ($rows->count() !== 1) {
            return null;
        }
        $nro = ltrim((string) preg_replace('/\D/', '', (string) $rows[0]->numerocheque), '0');

        return $nro !== '' ? ['id' => (int) $rows[0]->id, 'nro' => $nro] : null;
    }

    /**
     * @param  array<string, mixed>  $contable
     */
    private static function importeDebe(array $contable): float
    {
        $debe = (float) ($contable['debe'] ?? 0);
        if (abs($debe) > 0.004) {
            return abs($debe);
        }
        $firmado = (float) ($contable['importe'] ?? 0);

        return $firmado > 0.004 ? $firmado : 0.0;
    }

    /**
     * @param  array<string, mixed>  $contable
     */
    private static function importeHaber(array $contable): float
    {
        $haber = (float) ($contable['haber'] ?? 0);
        if (abs($haber) > 0.004) {
            return abs($haber);
        }
        $firmado = (float) ($contable['importe'] ?? 0);

        return $firmado < -0.004 ? abs($firmado) : 0.0;
    }

    /**
     * @param  array<string, mixed>  $contable
     */
    private static function fechaYmd(array $contable): string
    {
        $raw = (string) ($contable['fecha'] ?? $contable['fecha_fmt'] ?? '');
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $raw, $m) === 1) {
            return $m[1];
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $raw, $m) === 1) {
            return $m[3].'-'.$m[2].'-'.$m[1];
        }
        if (preg_match('/^\d{8}$/', $raw) === 1) {
            return substr($raw, 0, 4).'-'.substr($raw, 4, 2).'-'.substr($raw, 6, 2);
        }

        return '';
    }
}
