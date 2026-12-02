<?php

namespace App\Support\Compras;

use App\Models\Compras\Proveedor_Cuentacorriente;
use App\Models\Compras\Proveedor_Cuentacorriente_Aplicacion;
use RuntimeException;

/**
 * Ninguna aplicación puede dejar un renglón de cuenta corriente de proveedor aplicado
 * de más: una factura/ND pagada por encima de su total o un crédito (OP, OPA, NC)
 * consumido por encima de lo que vale. Corre en el `saving` del modelo, así que cubre
 * OP, aplicación manual, importadores y comandos. Lo que ya estaba sobre-aplicado no
 * bloquea otras grabaciones mientras la grabación no lo empeore.
 */
final class ProveedorCuentacorrienteAplicacionTopeSupport
{
    private const TOLERANCIA = 0.01;

    public static function assertNoSobreaplica(Proveedor_Cuentacorriente_Aplicacion $aplicacion): void
    {
        $ccId = (int) ($aplicacion->proveedor_cuentacorriente_id ?? 0);
        if ($ccId <= 0) {
            return;
        }
        if ($aplicacion->exists && ! $aplicacion->isDirty(['total', 'proveedor_cuentacorriente_id'])) {
            return;
        }

        $cc = Proveedor_Cuentacorriente::query()
            ->whereKey($ccId)
            ->lockForUpdate()
            ->first(['id', 'total', 'comprobante_proveedor_id', 'pagoproveedor_id']);
        if ($cc === null) {
            return;
        }
        $total = (float) $cc->total;
        if (abs($total) < self::TOLERANCIA) {
            return;
        }

        $otras = (float) Proveedor_Cuentacorriente_Aplicacion::query()
            ->where('proveedor_cuentacorriente_id', $ccId)
            ->when($aplicacion->exists, fn ($q) => $q->whereKeyNot($aplicacion->getKey()))
            ->sum('total');

        $saldoAntes = $total + $otras;
        if ($aplicacion->exists && (int) $aplicacion->getOriginal('proveedor_cuentacorriente_id') === $ccId) {
            $saldoAntes += (float) $aplicacion->getOriginal('total');
        }
        $saldoDespues = $total + $otras + (float) $aplicacion->total;

        $excesoDespues = self::exceso($total, $saldoDespues);
        if ($excesoDespues <= self::TOLERANCIA
            || $excesoDespues <= self::exceso($total, $saldoAntes) + self::TOLERANCIA) {
            return;
        }

        throw new RuntimeException(
            'El comprobante '.self::etiqueta($cc).' quedaría aplicado de más en '
            .number_format($excesoDespues, 2, ',', '.')
            .' (total '.number_format(abs($total), 2, ',', '.')
            .', pendiente '.number_format(self::pendiente($total, $saldoAntes), 2, ',', '.').').'
        );
    }

    private static function etiqueta(Proveedor_Cuentacorriente $cc): string
    {
        try {
            $cc->load(['comprobante_proveedores.tipotransaccion_compras', 'pagoproveedores']);
            $etiqueta = trim(ProveedorCuentacorrienteAplicacionFilaSupport::etiqueta(
                $cc,
                ProveedorCuentacorrienteAplicacionFilaSupport::tipo($cc, (float) $cc->total > 0 ? 'deuda' : 'credito')
            ));
        } catch (\Throwable) {
            $etiqueta = '';
        }

        return $etiqueta !== '' ? $etiqueta : 'CC proveedor #'.(int) $cc->id;
    }

    private static function exceso(float $total, float $saldo): float
    {
        return $total > 0 ? max(0.0, -$saldo) : max(0.0, $saldo);
    }

    private static function pendiente(float $total, float $saldo): float
    {
        return $total > 0 ? max(0.0, $saldo) : max(0.0, -$saldo);
    }
}
