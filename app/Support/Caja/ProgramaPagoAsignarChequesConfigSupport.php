<?php

namespace App\Support\Caja;

use App\Models\Configuracion\Parametro_Sistema;
use App\Support\Configuracion\ParametroSistemaSupport;
use App\Support\ReglaNegocio\ReglaNegocioConsultaSupport;

/**
 * Parámetros editables de la asignación automática de CHT en programa de pagos.
 * Default solo si aún no hay fila en parametro_sistema; la pantalla los muestra y permite cambiarlos.
 *
 * BRE (punto caja.programa_pago.cheques_param): puede override anticipo_maximo / efectivo_maximo.
 */
final class ProgramaPagoAsignarChequesConfigSupport
{
    /** Tope de sobrante (anticipo a proveedor) al asignar cheques. */
    public const CLAVE_ANTICIPO_MAXIMO = 'programa_pago_cheque_anticipo_maximo';

    /** Saldo por proveedor que puede quedar para pagar en efectivo / transferencia. */
    public const CLAVE_EFECTIVO_MAXIMO = 'programa_pago_cheque_efectivo_maximo';

    public const ANTICIPO_MAXIMO_DEFAULT = 15000.0;

    public const EFECTIVO_MAXIMO_DEFAULT = 60000.0;

    public const PUNTO_REGLA = 'caja.programa_pago.cheques_param';

    public static function anticipoMaximo(): float
    {
        $d = ReglaNegocioConsultaSupport::decidirSiActivo(self::PUNTO_REGLA, self::contextoRegla());
        if ($d !== null) {
            $v = ReglaNegocioConsultaSupport::floatDato($d->datos, 'anticipo_maximo');
            if ($v !== null) {
                return max(0.0, $v);
            }
        }

        return self::anticipoMaximoLegacy();
    }

    public static function anticipoMaximoLegacy(): float
    {
        return max(0.0, ParametroSistemaSupport::decimal(
            self::CLAVE_ANTICIPO_MAXIMO,
            self::ANTICIPO_MAXIMO_DEFAULT
        ));
    }

    /**
     * Saldo máximo por proveedor que se acepta pagar en efectivo / transferencia
     * después de asignar cheques.
     */
    public static function efectivoMaximo(): float
    {
        $d = ReglaNegocioConsultaSupport::decidirSiActivo(self::PUNTO_REGLA, self::contextoRegla());
        if ($d !== null) {
            $v = ReglaNegocioConsultaSupport::floatDato($d->datos, 'efectivo_maximo');
            if ($v !== null) {
                return max(0.0, $v);
            }
        }

        return self::efectivoMaximoLegacy();
    }

    public static function efectivoMaximoLegacy(): float
    {
        return max(0.0, ParametroSistemaSupport::decimal(
            self::CLAVE_EFECTIVO_MAXIMO,
            self::EFECTIVO_MAXIMO_DEFAULT
        ));
    }

    /**
     * @return array<string, mixed>
     */
    public static function contextoRegla(): array
    {
        return [
            'anticipo_maximo_legacy' => self::anticipoMaximoLegacy(),
            'efectivo_maximo_legacy' => self::efectivoMaximoLegacy(),
            'punto_param' => 'cheques_param',
        ];
    }

    public static function guardarAnticipoMaximo(float $importe): void
    {
        Parametro_Sistema::query()->updateOrCreate(
            ['clave' => self::CLAVE_ANTICIPO_MAXIMO],
            [
                'grupo' => 'Compras',
                'etiqueta' => 'Programa de pagos: tope de anticipo al asignar cheques',
                'ayuda' => 'Importe máximo en que la suma de cheques puede superar el programado neto. El exceso queda como anticipo a proveedores.',
                'tipo' => 'decimal',
                'valor' => (string) max(0.0, round($importe, 2)),
                'orden' => 72,
            ]
        );
        ParametroSistemaSupport::olvidarCache();
    }

    public static function guardarEfectivoMaximo(float $importe): void
    {
        Parametro_Sistema::query()->updateOrCreate(
            ['clave' => self::CLAVE_EFECTIVO_MAXIMO],
            [
                'grupo' => 'Compras',
                'etiqueta' => 'Programa de pagos: saldo máximo en efectivo por proveedor',
                'ayuda' => 'Al asignar cheques se busca que lo que queda para pagar en efectivo o transferencia no supere este importe, corriendo diferencias entre meses.',
                'tipo' => 'decimal',
                'valor' => (string) max(0.0, round($importe, 2)),
                'orden' => 73,
            ]
        );
        ParametroSistemaSupport::olvidarCache();
    }
}
