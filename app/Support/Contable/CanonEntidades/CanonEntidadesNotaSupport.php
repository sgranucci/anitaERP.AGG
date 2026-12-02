<?php

declare(strict_types=1);

namespace App\Support\Contable\CanonEntidades;

use App\Models\Contable\Canon_Entidades_Config;

/**
 * Armado de la nota de liquidación para Lotería (layout tipo Excel del Excel manual).
 * Defaults por código BSA/KSA/RSA; override opcional desde canon_entidades_config.
 */
final class CanonEntidadesNotaSupport
{
    /**
     * @return array{
     *   titulo: string,
     *   etiqueta_corta: string,
     *   etiqueta_bingo_larga: string,
     *   cheque_a_la_orden: string,
     *   mostrar_cheque: bool,
     *   mostrar_antes_dia_10: bool,
     *   mostrar_detalle_bingo_escalonado: bool
     * }
     */
    public static function metaPresentacion(string $codigo, ?Canon_Entidades_Config $config = null): array
    {
        $defaults = self::defaultsPorCodigo($codigo);

        $titulo = trim((string) ($config?->titulo_nota ?? ''));
        $etiqueta = trim((string) ($config?->etiqueta_canon ?? ''));
        $cheque = trim((string) ($config?->cheque_a_la_orden ?? ''));

        if ($titulo === '') {
            $titulo = $defaults['titulo'];
        }
        if ($etiqueta === '') {
            $etiqueta = $defaults['etiqueta_corta'];
        }
        if ($cheque === '') {
            $cheque = $defaults['cheque_a_la_orden'];
        }

        return [
            'titulo' => $titulo,
            'etiqueta_corta' => $etiqueta,
            'etiqueta_bingo_larga' => $defaults['etiqueta_bingo_larga'],
            'cheque_a_la_orden' => $cheque,
            'mostrar_cheque' => $cheque !== '',
            'mostrar_antes_dia_10' => $defaults['mostrar_antes_dia_10'],
            'mostrar_detalle_bingo_escalonado' => $defaults['mostrar_detalle_bingo_escalonado'],
        ];
    }

    /**
     * Resumen de importes para el pie de la nota (totales a pagar y desglose BSA).
     *
     * @param  array<string, mixed>  $totales
     * @param  array<string, mixed>  $tarifas
     * @return array<string, mixed>
     */
    public static function armarResumen(array $totales, array $tarifas, bool $bingoEscalonado): array
    {
        $baseMaq = round((float) ($totales['base_maq'] ?? 0), 2);
        $baseBingo = round((float) ($totales['base_bingo'] ?? 0), 2);
        $canonMaq = round((float) ($totales['canon_maq'] ?? 0), 2);
        $canonBin = round((float) ($totales['canon_bin'] ?? 0), 2);

        $piso = (float) ($tarifas['piso_bingo'] ?? CanonEntidadesReglasSupport::PISO_BINGO_BIYEMAS);
        $ali1 = (float) ($tarifas['alicuota_bingo_tramo1'] ?? CanonEntidadesReglasSupport::ALICUOTA_BINGO_BIYEMAS_TRAMO1);
        $ali2 = (float) ($tarifas['alicuota_bingo_tramo2'] ?? CanonEntidadesReglasSupport::ALICUOTA_BINGO_BIYEMAS_TRAMO2);

        $tramo1Base = 0.0;
        $tramo2Base = 0.0;
        $tramo1Importe = 0.0;
        $tramo2Importe = 0.0;
        $bingo2pctPlano = 0.0;
        $diferenciaRollovers = 0.0;

        if ($bingoEscalonado) {
            $tramo1Base = round(min($baseBingo, $piso), 2);
            $tramo2Base = round(max($baseBingo - $piso, 0.0), 2);
            $tramo1Importe = round($tramo1Base * $ali1, 2);
            $tramo2Importe = round($tramo2Base * $ali2, 2);
            // Presentación del Excel manual: 2% plano sobre todo el bingo + “Diferencia Rollovers”.
            $bingo2pctPlano = round($baseBingo * $ali1, 2);
            $diferenciaRollovers = round($canonBin - $bingo2pctPlano, 2);
        }

        return [
            'base_maq' => $baseMaq,
            'base_bingo' => $baseBingo,
            'canon_maq' => $canonMaq,
            'canon_bin' => $canonBin,
            'canon_total' => round($canonMaq + $canonBin, 2),
            'bingo_escalonado' => $bingoEscalonado,
            'piso_bingo' => $piso,
            'alicuota_tramo1_pct' => self::pctLabel($ali1),
            'alicuota_tramo2_pct' => self::pctLabel($ali2),
            'tramo1_base' => $tramo1Base,
            'tramo2_base' => $tramo2Base,
            'tramo1_importe' => $tramo1Importe,
            'tramo2_importe' => $tramo2Importe,
            'bingo_2pct_plano' => $bingo2pctPlano,
            'diferencia_rollovers' => $diferenciaRollovers,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    public static function filasParaNota(array $filas): array
    {
        $out = [];
        foreach ($filas as $fila) {
            $win = round((float) ($fila['win_electronico'] ?? 0), 2);
            $bingo = round((float) ($fila['ventas_bingo'] ?? 0), 2);
            $excluido = ! empty($fila['excluido_maq']);
            $maqMostrada = (! $excluido && $win > 0) ? $win : 0.0;

            $out[] = [
                'fecha' => (string) ($fila['fecha'] ?? ''),
                'maquinas' => $maqMostrada,
                'bingo' => $bingo,
                'win_negativo' => ($win < 0) ? $win : null,
            ];
        }

        return $out;
    }

    /**
     * @return array{
     *   titulo: string,
     *   etiqueta_corta: string,
     *   etiqueta_bingo_larga: string,
     *   cheque_a_la_orden: string,
     *   mostrar_antes_dia_10: bool,
     *   mostrar_detalle_bingo_escalonado: bool
     * }
     */
    public static function defaultsPorCodigo(string $codigo): array
    {
        return match (strtoupper(trim($codigo))) {
            CanonEntidadesReglasSupport::CODIGO_BSA => [
                'titulo' => 'HOSPITAL',
                'etiqueta_corta' => 'HOSP.',
                'etiqueta_bingo_larga' => 'HOSPITAL',
                'cheque_a_la_orden' => '',
                // Interno / no va en la nota a Lotería (encima los importes).
                'mostrar_antes_dia_10' => false,
                'mostrar_detalle_bingo_escalonado' => true,
            ],
            CanonEntidadesReglasSupport::CODIGO_KSA => [
                'titulo' => 'FUNDACION REVIVIR',
                'etiqueta_corta' => 'REVIVIR.',
                'etiqueta_bingo_larga' => 'Revivir.',
                'cheque_a_la_orden' => 'Transferencia a Revivir',
                'mostrar_antes_dia_10' => false,
                'mostrar_detalle_bingo_escalonado' => false,
            ],
            CanonEntidadesReglasSupport::CODIGO_RSA => [
                'titulo' => 'BOMBEROS',
                'etiqueta_corta' => 'BOMB.',
                'etiqueta_bingo_larga' => 'BOMB.',
                'cheque_a_la_orden' => 'Bomberos Voluntarios de Florencio Varela',
                'mostrar_antes_dia_10' => false,
                'mostrar_detalle_bingo_escalonado' => false,
            ],
            default => [
                'titulo' => 'ENTIDAD',
                'etiqueta_corta' => 'ENT.',
                'etiqueta_bingo_larga' => 'ENT.',
                'cheque_a_la_orden' => '',
                'mostrar_antes_dia_10' => false,
                'mostrar_detalle_bingo_escalonado' => false,
            ],
        };
    }

    private static function pctLabel(float $ratio): string
    {
        $pct = $ratio * 100;
        if (abs($pct - round($pct)) < 0.0001) {
            return (string) (int) round($pct);
        }

        return rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.');
    }
}
