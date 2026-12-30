<?php

declare(strict_types=1);

namespace App\Support\Contable\LibroIvaDigital;

use Illuminate\Support\Facades\DB;

/**
 * Asientos de liquidación de IVA: se reconocen por la leyenda de un renglón (alta e importación)
 * y se excluyen del cálculo de la solapa Borrador. El tilde manual sirve para corregir un caso.
 */
final class LibroIvaLiquidacionSupport
{
    /** @var list<string> */
    public const LEYENDAS = [
        'Ajuste asignacion',
        'IVA CF no computable',
        'Provision IVA',
    ];

    public static function esLeyenda(?string $observacion): bool
    {
        $texto = mb_strtolower(trim((string) $observacion));
        foreach (self::LEYENDAS as $leyenda) {
            if ($texto !== '' && str_starts_with($texto, mb_strtolower($leyenda))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  iterable<mixed>  $observaciones
     */
    public static function algunaConLeyenda(iterable $observaciones): bool
    {
        foreach ($observaciones as $observacion) {
            if (is_string($observacion) && self::esLeyenda($observacion)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Marca el asiento si tiene un renglón con leyenda o si se marcó a mano.
     */
    public static function marcar(int $asientoId, bool $manual = false): void
    {
        if ($asientoId <= 0) {
            return;
        }
        $conLeyenda = DB::table('asiento_movimiento')
            ->where('asiento_id', $asientoId)
            ->where(function ($q) {
                foreach (self::LEYENDAS as $leyenda) {
                    $q->orWhere('observacion', 'like', $leyenda.'%');
                }
            })
            ->exists();

        DB::table('asiento')->where('id', $asientoId)->update([
            'es_liquidacion_iva' => $manual || $conLeyenda,
        ]);
    }

    /**
     * IDs de asientos de la empresa con renglón de leyenda (sin filtrar por mes).
     *
     * @return list<int>
     */
    public static function idsPorLeyenda(int $empresaId): array
    {
        return DB::table('asiento as a')
            ->join('asiento_movimiento as am', 'am.asiento_id', '=', 'a.id')
            ->where('a.empresa_id', $empresaId)
            ->where(function ($q) {
                foreach (self::LEYENDAS as $leyenda) {
                    $q->orWhere('am.observacion', 'like', $leyenda.'%');
                }
            })
            ->distinct()
            ->pluck('a.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }
}
