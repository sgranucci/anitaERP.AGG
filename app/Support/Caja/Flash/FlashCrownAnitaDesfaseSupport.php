<?php

declare(strict_types=1);

namespace App\Support\Caja\Flash;

use App\Models\Caja\Flash\FlashCrown;
use Carbon\Carbon;
use Throwable;

/**
 * Detecta cuando ventas.resultado (Anita) ya no coincide con flash_crown
 * y el día está bloqueado (facturado / validado): el import no puede pisar juego.
 */
final class FlashCrownAnitaDesfaseSupport
{
    /** @var array<string, string> campo flash => etiqueta */
    public const CAMPOS_JUEGO = [
        'blackjack_r' => 'Blackjack',
        'wheel_r' => 'Wheel',
        'baccarat_r' => 'Baccarat',
        'caribbean_r' => 'Caribbean',
        'poker_r' => 'Poker',
        'crap_r' => 'Craps',
        'seven_r' => 'Siete y medio',
        'super_peek_r' => 'Super Peek',
        'multi_r' => 'Multi color',
        'ruleta_el_r' => 'Ruleta el.',
        'slot_r' => 'Slots (win)',
    ];

    public const MOTIVO_BLOQUEADO_DIFF = 'bloqueado_con_diff';

    /**
     * @param  array<string, mixed>  $payload  payload del import (campos flash + _mesa/_slot)
     * @return list<array{campo: string, etiqueta: string, erp: float, anita: float}>
     */
    public static function diffsJuego(FlashCrown $erp, array $payload): array
    {
        $out = [];
        foreach (self::CAMPOS_JUEGO as $campo => $etiqueta) {
            $valorErp = round((float) ($erp->{$campo} ?? 0), 2);
            $valorAnita = $campo === 'slot_r'
                ? round((float) ($payload['_slot'] ?? $payload['slot_r'] ?? 0), 2)
                : round((float) ($payload[$campo] ?? 0), 2);
            if (abs($valorErp - $valorAnita) < 0.02) {
                continue;
            }
            $out[] = [
                'campo' => $campo,
                'etiqueta' => $etiqueta,
                'erp' => $valorErp,
                'anita' => $valorAnita,
            ];
        }

        return $out;
    }

    public static function formatoImporte(float $n): string
    {
        return number_format($n, 2, ',', '.');
    }

    /**
     * @param  list<array{campo: string, etiqueta: string, erp: float, anita: float}>  $diffs
     */
    public static function resumenDiffs(array $diffs): string
    {
        $partes = [];
        foreach ($diffs as $d) {
            $partes[] = sprintf(
                '%s ERP %s → Anita %s',
                $d['etiqueta'],
                self::formatoImporte((float) $d['erp']),
                self::formatoImporte((float) $d['anita'])
            );
        }

        return implode('; ', $partes);
    }

    public static function fechaCorta(string $fechaYmd): string
    {
        try {
            return Carbon::parse($fechaYmd)->format('d/m/Y');
        } catch (Throwable) {
            return $fechaYmd;
        }
    }

    /**
     * Banner para Flash diario / editar.
     *
     * @param  list<array{campo: string, etiqueta: string, erp: float, anita: float}>  $diffs
     */
    public static function mensajeBanner(
        string $codigoSala,
        string $fechaYmd,
        array $diffs,
        string $motivoBloqueo,
    ): string {
        $porque = str_contains($motivoBloqueo, 'validado')
            ? 'el flash está validado'
            : 'el rubro ya está facturado';

        return sprintf(
            '%s %s: Anita modificó el resultado de juego y el ERP no se actualizó porque %s. %s. Hay que revertir la facturación del rubro, reimportar desde Anita y volver a facturar.',
            $codigoSala,
            self::fechaCorta($fechaYmd),
            $porque,
            self::resumenDiffs($diffs)
        );
    }

    /**
     * Rubros de facturación afectados por los campos en desfase.
     *
     * @param  list<array{campo: string, etiqueta: string, erp: float, anita: float}>  $diffs
     * @return list<string>
     */
    public static function rubrosAfectados(array $diffs): array
    {
        $rubros = [];
        foreach ($diffs as $d) {
            $campo = (string) ($d['campo'] ?? '');
            if ($campo === 'slot_r') {
                $rubros['slot'] = true;
            } elseif ($campo === 'ruleta_el_r') {
                $rubros['ruleta_el'] = true;
            } elseif ($campo !== '') {
                $rubros['mesa'] = true;
            }
        }

        return array_keys($rubros);
    }

    /**
     * Estructuras para UI (banner + botón revertir).
     *
     * @param  array<string, mixed>  $plan
     * @return list<array{
     *   mensaje: string,
     *   flash_id: int,
     *   fecha: string,
     *   sala_codigo: string,
     *   rubro: string,
     *   rubro_label: string,
     *   diffs: list<array{campo: string, etiqueta: string, erp: float, anita: float}>
     * }>
     */
    public static function estructurasDesdePlan(array $plan): array
    {
        $out = [];
        foreach ($plan['salas'] ?? [] as $bloque) {
            $codigo = (string) ($bloque['codigo'] ?? '');
            foreach ($bloque['filas'] ?? [] as $fila) {
                $diffs = $fila['desfase_juego'] ?? null;
                if (! is_array($diffs) || $diffs === []) {
                    continue;
                }
                $fecha = (string) ($fila['fecha'] ?? '');
                $motivo = (string) ($fila['motivo'] ?? 'facturado');
                $mensajeBase = self::mensajeBanner($codigo, $fecha, $diffs, $motivo);
                $flashId = (int) ($fila['flash_id'] ?? 0);
                foreach (self::rubrosAfectados($diffs) as $rubro) {
                    $out[] = [
                        'mensaje' => $mensajeBase,
                        'flash_id' => $flashId,
                        'fecha' => $fecha,
                        'sala_codigo' => $codigo,
                        'rubro' => $rubro,
                        'rubro_label' => match ($rubro) {
                            'slot' => 'Tragamonedas',
                            'ruleta_el' => 'Ruleta el.',
                            default => 'Mesas de juego',
                        },
                        'diffs' => $diffs,
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * Extrae avisos de un plan del import (filas con desfase_juego).
     *
     * @param  array<string, mixed>  $plan
     * @return list<string>
     */
    public static function mensajesDesdePlan(array $plan): array
    {
        $avisos = [];
        foreach (self::estructurasDesdePlan($plan) as $item) {
            $avisos[] = $item['mensaje'];
        }

        return array_values(array_unique($avisos));
    }
}
