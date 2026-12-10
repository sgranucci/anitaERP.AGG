<?php

namespace App\Support\Stock;

use App\Models\Stock\Unidadmedida;

/**
 * Mapea stkm_cod_umd / stkumd de Anita ↔ unidadmedida del ERP.
 *
 * En Interforming (y el catálogo Anita típico) los códigos no coinciden con el id ERP:
 * Anita 1 = UN, 9 = GR; en el ERP id 1 = Litros e id 9 = Unidades.
 * Escribir el id ERP en stkm_cod_umd deja UN como Gramos.
 */
final class ArticuloUnidadmedidaAnitaSupport
{
    /** @var array<string, int> Abreviatura normalizada → código stkumd Anita */
    private const CODIGO_POR_ABREVIATURA = [
        'UN' => 1,
        'KG' => 2,
        'MT' => 3,
        'LT' => 4,
        'MIN' => 5,
        'HS' => 6,
        'M3' => 7,
        'TN' => 8,
        'GR' => 9,
    ];

    /** @var array<int, string> */
    private const ABREVIATURA_POR_CODIGO = [
        1 => 'UN',
        2 => 'KG',
        3 => 'MT',
        4 => 'LT',
        5 => 'MIN',
        6 => 'HS',
        7 => 'M3',
        8 => 'TN',
        9 => 'GR',
    ];

    public static function codigoAnitaDesdeUnidadmedidaId(mixed $unidadmedidaId): int
    {
        $id = (int) $unidadmedidaId;
        if ($id <= 0) {
            return 0;
        }

        $um = Unidadmedida::query()->find($id, ['id', 'abreviatura']);
        if (! $um) {
            return 0;
        }

        return self::codigoAnitaDesdeAbreviatura((string) ($um->abreviatura ?? ''));
    }

    public static function codigoAnitaDesdeAbreviatura(?string $abreviatura): int
    {
        $abr = self::normalizarAbreviatura((string) $abreviatura);
        if ($abr === '') {
            return 0;
        }

        return self::CODIGO_POR_ABREVIATURA[$abr] ?? 0;
    }

    public static function abreviaturaDesdeCodigoAnita(mixed $codigoAnita): string
    {
        $codigo = (int) $codigoAnita;
        if ($codigo <= 0) {
            return '';
        }

        return self::ABREVIATURA_POR_CODIGO[$codigo] ?? '';
    }

    public static function unidadmedidaIdDesdeCodigoAnita(mixed $codigoAnita, ?string $abreviaturaFallback = null): ?int
    {
        $abr = self::abreviaturaDesdeCodigoAnita($codigoAnita);
        if ($abr === '') {
            $abr = self::normalizarAbreviatura((string) $abreviaturaFallback);
        }
        if ($abr === '') {
            return null;
        }

        $id = Unidadmedida::query()
            ->whereRaw('UPPER(TRIM(abreviatura)) = ?', [$abr])
            ->orderByDesc('id')
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    public static function normalizarAbreviatura(string $abreviatura): string
    {
        $s = strtoupper(trim($abreviatura));
        $s = rtrim($s, '.');
        $s = preg_replace('/\s+/', '', $s) ?? $s;
        if ($s === '') {
            return '';
        }

        $alias = [
            'KG' => 'KG',
            'KGS' => 'KG',
            'KILO' => 'KG',
            'KILOGRAMO' => 'KG',
            'UN' => 'UN',
            'UNI' => 'UN',
            'UND' => 'UN',
            'UNC' => 'UN',
            'UNID' => 'UN',
            'UNIDAD' => 'UN',
            'LT' => 'LT',
            'LTS' => 'LT',
            'L' => 'LT',
            'LIT' => 'LT',
            'LITRO' => 'LT',
            'MT' => 'MT',
            'M' => 'MT',
            'M3' => 'M3',
            'TN' => 'TN',
            'GR' => 'GR',
            'HS' => 'HS',
            'MIN' => 'MIN',
        ];

        return $alias[$s] ?? $s;
    }
}
