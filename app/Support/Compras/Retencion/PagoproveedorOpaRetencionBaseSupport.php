<?php

namespace App\Support\Compras\Retencion;

use App\Support\Numerico\NumeroDecimalLocalSupport;
use App\Support\Solicitudpago\SolicitudpagoRetencionCalculoSupport;
use InvalidArgumentException;

/**
 * Base de retención de una OPA sin facturas aplicadas (anticipo puro).
 *
 * Mismo criterio que la solicitud anticipada (SolicitudpagoRetencionCalculoSupport):
 * - Por monto: el neto gravado se informa y es la base.
 * - Por tasa de IVA: neto = total / (1 + tasa), el IVA es la diferencia.
 * El total de la OPA queda completo; las retenciones salen del desembolso.
 *
 * Solo aplica cuando no hay ninguna factura aplicada. Con aplicaciones, la base sale
 * de los conceptos del comprobante (RetencionesPagoBasesDesdeConceptosSupport).
 */
final class PagoproveedorOpaRetencionBaseSupport
{
    /**
     * @param  list<array<string, mixed>>  $aplicaciones
     */
    public static function activa(array $data, array $aplicaciones): bool
    {
        if (self::hayAplicacionConMonto($aplicaciones)) {
            return false;
        }

        return self::esVerdadero($data['retencion_activa'] ?? null);
    }

    /**
     * Base y IVA con los que se calcula la retención. Lanza InvalidArgumentException con
     * el mensaje para el operador.
     *
     * @param  array<string, mixed>  $data
     * @return array{total: float, modo: string, neto_gravado: float, importe_iva: float, tasa_iva: ?float}
     */
    public static function bases(array $data): array
    {
        $total = round(NumeroDecimalLocalSupport::aFloat($data['monto'] ?? $data['totalfinalpago'] ?? 0), 2);
        if ($total < 0.01) {
            throw new InvalidArgumentException('Indique el total de la OPA para calcular las retenciones.');
        }

        $modo = (string) ($data['retencion_modo'] ?? '') === SolicitudpagoRetencionCalculoSupport::MODO_TASA_IVA
            ? SolicitudpagoRetencionCalculoSupport::MODO_TASA_IVA
            : SolicitudpagoRetencionCalculoSupport::MODO_MONTO;

        $neto = NumeroDecimalLocalSupport::aFloatONull($data['retencion_neto_gravado'] ?? null);
        $tasa = NumeroDecimalLocalSupport::aFloatONull($data['retencion_tasa_iva'] ?? null);

        $calculo = SolicitudpagoRetencionCalculoSupport::bases(
            $total,
            $modo,
            $modo === SolicitudpagoRetencionCalculoSupport::MODO_MONTO ? $neto : null,
            $modo === SolicitudpagoRetencionCalculoSupport::MODO_TASA_IVA ? $tasa : null,
        );

        return [
            'total' => $total,
            'modo' => $modo,
            'neto_gravado' => (float) $calculo['neto_gravado'],
            'importe_iva' => (float) $calculo['importe_iva'],
            'tasa_iva' => $calculo['tasa_iva'],
        ];
    }

    /**
     * Columnas a grabar en `pagoproveedor` cuando la base está activa.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function columnas(array $data): array
    {
        $base = self::bases($data);

        return [
            'retencion_activa' => true,
            'retencion_modo' => $base['modo'],
            'retencion_neto_gravado' => $base['neto_gravado'],
            'retencion_tasa_iva' => $base['tasa_iva'],
            'retencion_importe_iva' => $base['importe_iva'],
        ];
    }

    /**
     * Columnas que apagan la base (OPA que dejó de ser sin aplicaciones o se desactivó).
     *
     * @return array<string, mixed>
     */
    public static function columnasDesactivadas(): array
    {
        return [
            'retencion_activa' => false,
            'retencion_modo' => null,
            'retencion_neto_gravado' => null,
            'retencion_tasa_iva' => null,
            'retencion_importe_iva' => null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $aplicaciones
     */
    private static function hayAplicacionConMonto(array $aplicaciones): bool
    {
        foreach ($aplicaciones as $apl) {
            if (abs((float) ($apl['montoaplicado'] ?? 0)) > 0) {
                return true;
            }
        }

        return false;
    }

    private static function esVerdadero(mixed $valor): bool
    {
        return in_array($valor, [true, 1, '1', 'on', 'true'], true);
    }
}
