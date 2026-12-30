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
     * Tipos propios de cobranza que se respetan al aplicar facturas.
     * COC viaja a Anita como recibo distinto; DEV (Ferli) es devolución e invierte el asiento.
     */
    private const RESPETADOS_CON_COMPROBANTES = ['COC', 'DEV'];

    public static function normalizar(mixed $abreviatura): string
    {
        return strtoupper(trim((string) $abreviatura));
    }

    /** Una cobranza manual con facturas aplicadas es COB, salvo los tipos propios de cobranza. */
    public static function respetaConComprobantes(mixed $abreviatura): bool
    {
        $abreviatura = self::normalizar($abreviatura);

        return $abreviatura === CobranzaListadoSupport::ABREV_COBRANZA
            || in_array($abreviatura, self::RESPETADOS_CON_COMPROBANTES, true);
    }

    /**
     * Opciones del formulario de cobranza. Las que vienen de un punto de venta conservan
     * todos los tipos; en edición se mantiene visible el tipo ya grabado.
     *
     * @template T of \Illuminate\Support\Collection
     *
     * @param  T  $tipos
     * @return T
     */
    public static function paraFormulario($tipos, mixed $ventaId = null, mixed $tipoGrabadoId = null)
    {
        if ((int) $ventaId > 0) {
            return $tipos;
        }

        return $tipos->filter(static function ($tipo) use ($tipoGrabadoId): bool {
            $abreviatura = self::normalizar($tipo->abreviatura ?? '');

            return $abreviatura === CobranzaListadoSupport::ABREV_ANTICIPO
                || self::respetaConComprobantes($abreviatura)
                || ((int) $tipoGrabadoId > 0 && (int) $tipo->id === (int) $tipoGrabadoId);
        })->values();
    }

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
