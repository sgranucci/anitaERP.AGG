<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Models\Caja\Tipotransaccion_Caja;

/**
 * Signo al persistir montos de cuenta de caja en IE.
 *
 * Contrato I/E (no TRA/canje): el egreso se carga en absoluto y al grabar
 * se firma negativo. El ingreso se carga y se graba con el signo de la línea:
 * positivo entra a la cuenta, negativo sale. Un ING con pata negativa
 * (rendición de fondo fijo) no se puede pasar a absoluto: el formulario
 * tiene que mostrar el menos y Actualizar tiene que conservarlo.
 *
 * TRA/canje/IMC: el usuario (o el preparador Multicheque) ya carga +/−; no se altera el signo.
 *
 * Anulación: el monto ya es el opuesto del grabado. No pasar por aBaseDatos
 * en el egreso: ese método vuelve a firmar negativo y deja la anulación
 * del mismo lado que el original.
 */
final class IngresoEgresoCajaMontoSignoSupport
{
    public static function signoPersistencia(?Tipotransaccion_Caja $tipo): int
    {
        if (IngresoEgresoTransferenciaSupport::esTransferencia($tipo)
            || IngresoEgresoCanjeChequeSupport::esCanje($tipo)
            || IngresoEgresoOperacionVariaSupport::esOpv($tipo)
            || IngresoEgresoMultichequeSupport::esMulticheque($tipo)) {
            return 1;
        }
        if ($tipo && strtoupper(trim((string) ($tipo->signo ?? ''))) !== 'I') {
            return -1;
        }

        return 1;
    }

    /**
     * Opuesto del monto ya grabado. Es el importe de la línea de anulación:
     * se persiste tal cual, sin volver a aplicar el signo del tipo.
     */
    public static function montoAnulacion(float $montoPersistido): float
    {
        return IngresoEgresoAsientoPesosSupport::redondearCaja($montoPersistido * -1);
    }

    /**
     * Monto firmado para DB / asiento a partir del valor del formulario.
     */
    public static function aBaseDatos(float $montoFormulario, ?Tipotransaccion_Caja $tipo): float
    {
        if (self::conservaSignoFormulario($tipo)) {
            return IngresoEgresoAsientoPesosSupport::redondearCaja($montoFormulario);
        }

        // Ingreso: el menos de la línea es salida de esa cuenta y se conserva.
        if (self::signoPersistencia($tipo) > 0) {
            return IngresoEgresoAsientoPesosSupport::redondearCaja($montoFormulario);
        }

        return IngresoEgresoAsientoPesosSupport::redondearCaja(abs($montoFormulario) * self::signoPersistencia($tipo));
    }

    /**
     * Alias semántico para el armado del asiento (misma regla que aBaseDatos).
     */
    public static function importeFirmadoParaAsiento(float $montoFormulario, ?Tipotransaccion_Caja $tipo): float
    {
        return self::aBaseDatos($montoFormulario, $tipo);
    }

    /**
     * Valor a mostrar en el formulario a partir del monto en DB.
     * Egreso: absoluto (el tipo ya indica la salida).
     * Ingreso y TRA/canje/IMC: el signo grabado, para que una salida no se vea como entrada.
     */
    public static function aFormulario(float $montoDb, ?Tipotransaccion_Caja $tipo): float
    {
        if (self::conservaSignoFormulario($tipo) || self::signoPersistencia($tipo) > 0) {
            return IngresoEgresoAsientoPesosSupport::redondearCaja($montoDb);
        }

        return IngresoEgresoAsientoPesosSupport::redondearCaja(abs($montoDb));
    }

    private static function conservaSignoFormulario(?Tipotransaccion_Caja $tipo): bool
    {
        return IngresoEgresoTransferenciaSupport::esTransferencia($tipo)
            || IngresoEgresoCanjeChequeSupport::esCanje($tipo)
            || IngresoEgresoOperacionVariaSupport::esOpv($tipo)
            || IngresoEgresoMultichequeSupport::esMulticheque($tipo);
    }
}
