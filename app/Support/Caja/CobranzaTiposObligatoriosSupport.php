<?php

namespace App\Support\Caja;

use App\Models\Caja\Tipotransaccion_Caja;
use RuntimeException;

/**
 * Sin COB y COA no se puede trabajar con cobranzas: una factura cobrada termina
 * grabada como anticipo (COA) o como ingreso (ING), y Anita queda con otra serie.
 */
final class CobranzaTiposObligatoriosSupport
{
    /** @var array<string, string> */
    private const OBLIGATORIOS = [
        CobranzaListadoSupport::ABREV_COBRANZA => 'Cobranza',
        CobranzaListadoSupport::ABREV_ANTICIPO => 'Cobro anticipado',
    ];

    /**
     * @return list<string> Abreviaturas que faltan
     */
    public static function faltantes(): array
    {
        $existentes = Tipotransaccion_Caja::query()
            ->pluck('abreviatura')
            ->map(static fn ($abreviatura) => strtoupper(trim((string) $abreviatura)))
            ->all();

        return array_values(array_diff(array_keys(self::OBLIGATORIOS), $existentes));
    }

    /**
     * Texto para el operador, o null si están los dos tipos.
     */
    public static function mensaje(): ?string
    {
        $faltantes = self::faltantes();
        if ($faltantes === []) {
            return null;
        }

        $detalle = implode(' y ', array_map(
            static fn (string $abreviatura) => $abreviatura.' ('.self::OBLIGATORIOS[$abreviatura].')',
            $faltantes
        ));

        return 'No se puede trabajar con cobranzas: falta el tipo de transacción de caja '.$detalle.'. '
            .'Pida a Sistemas que lo cree en Tipos de transacción de caja.';
    }

    public static function assertDisponibles(): void
    {
        $mensaje = self::mensaje();
        if ($mensaje !== null) {
            throw new RuntimeException($mensaje);
        }
    }
}
