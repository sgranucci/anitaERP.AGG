<?php

namespace App\Support\Compras;

use App\Models\Compras\Proveedor_Cuentacorriente;

/**
 * Signo de una fila al aplicar en OP.
 *
 * Factura / ND (CC > 0) suman al desembolso y a las bases de retención.
 * NC (CC < 0 con comprobante) restan del desembolso y de las bases.
 * OPA / anticipo (CC < 0 nacido de un pago, sin comprobante) restan del
 * desembolso pero no entran a retenciones: ya se retuvo al generarlas.
 */
final class PagoproveedorAplicacionLadoSupport
{
    public static function signo(Proveedor_Cuentacorriente $cc): int
    {
        return (float) $cc->total < 0 ? -1 : 1;
    }

    public static function esCredito(Proveedor_Cuentacorriente $cc): bool
    {
        return self::signo($cc) < 0;
    }

    public static function esOpa(Proveedor_Cuentacorriente $cc): bool
    {
        return ProveedorAnticipoCuentaContableSupport::esCreditoAnticipo($cc);
    }

    /**
     * Filas de «Comprobantes a pagar»: facturas/ND/NC y solo OPA impagas.
     * Residual de OPP/AOP no se reaplica desde otra orden de pago.
     * OPA revertida/anulada tampoco: si no, el anticipo sigue restando del saldo
     * (FAS + OPA REVERTIDA = 0) y no se puede volver a pagar la factura.
     */
    public static function esAplicableEnOrdenDePago(Proveedor_Cuentacorriente $cc): bool
    {
        if ((int) ($cc->comprobante_proveedor_id ?? 0) > 0) {
            return true;
        }
        if ((int) ($cc->pagoproveedor_id ?? 0) <= 0 || (float) $cc->total >= 0) {
            return false;
        }
        $pago = $cc->pagoproveedores;
        $tipo = strtoupper(substr(trim((string) ($pago?->tipocomprobante ?? '')), 0, 3));
        if ($tipo === '') {
            $tipo = PagoproveedorImputacionApSupport::TIPO_OPP;
        }
        if ($tipo !== PagoproveedorImputacionApSupport::TIPO_OPA) {
            return false;
        }

        return ! PagoproveedorImputacionApSupport::esAnulado($pago?->estado ?? null);
    }

    /**
     * Las OPA no vuelven a calcular Ganancias / IVA / SUSS / IIBB.
     */
    public static function afectaRetenciones(Proveedor_Cuentacorriente $cc): bool
    {
        return ! self::esOpa($cc);
    }

    /**
     * Importes firmados al aplicar un monto de OP sobre esta CC.
     *
     * Factura / ND (CC > 0): la OP abre Debe (total < 0) y consume la deuda con aplicación negativa.
     * NC / OPA (CC < 0): la OP abre Haber (total > 0) y consume el crédito con aplicación positiva.
     * Si la OP también abriera Debe sobre una NC, el listado duplicaría el crédito.
     *
     * @return array{total_fila_pago: float, apl_documento: float, apl_fila_pago: float}
     */
    public static function importesAplicacionOp(Proveedor_Cuentacorriente $cc, float $monto): array
    {
        $monto = round(abs($monto), 4);
        $signo = self::signo($cc);

        return [
            'total_fila_pago' => round(-$signo * $monto, 4),
            'apl_documento' => round(-$signo * $monto, 4),
            'apl_fila_pago' => round($signo * $monto, 4),
        ];
    }
}
