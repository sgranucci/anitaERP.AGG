<?php

namespace App\Support\Ventas;

use App\Models\Ventas\Cliente_Cuentacorriente;
use App\Models\Ventas\Cliente_Cuentacorriente_Aplicacion;
use App\Models\Ventas\Venta;
use App\Support\Database\SqlDialectSupport;
use RuntimeException;

/**
 * Ninguna aplicación puede dejar un renglón de cuenta corriente aplicado de más:
 * una FAC/ND por debajo de cero o un crédito (COB, NC, COA) consumido por encima
 * de su total. Corre en el `saving` del modelo, así que cubre pantalla, importadores
 * y comandos. Lo que ya estaba sobre-aplicado no bloquea otras grabaciones mientras
 * la grabación no lo empeore.
 */
final class ClienteCuentacorrienteAplicacionTopeSupport
{
    public static function assertNoSobreaplica(Cliente_Cuentacorriente_Aplicacion $aplicacion): void
    {
        $ccId = (int) ($aplicacion->cliente_cuentacorriente_id ?? 0);
        if ($ccId <= 0) {
            return;
        }
        if ($aplicacion->exists && ! $aplicacion->isDirty(['total', 'cliente_cuentacorriente_id'])) {
            return;
        }

        $tolerancia = SqlDialectSupport::TOLERANCIA_SALDO_CC_CLIENTE;

        $cc = Cliente_Cuentacorriente::query()
            ->whereKey($ccId)
            ->lockForUpdate()
            ->first(['id', 'total', 'venta_id']);
        if ($cc === null) {
            return;
        }
        $total = (float) $cc->total;
        if (abs($total) < $tolerancia) {
            return;
        }

        $otras = (float) Cliente_Cuentacorriente_Aplicacion::query()
            ->where('cliente_cuentacorriente_id', $ccId)
            ->when($aplicacion->exists, fn ($q) => $q->whereKeyNot($aplicacion->getKey()))
            ->sum('total');

        $saldoAntes = $total + $otras;
        if ($aplicacion->exists && (int) $aplicacion->getOriginal('cliente_cuentacorriente_id') === $ccId) {
            $saldoAntes += (float) $aplicacion->getOriginal('total');
        }
        $saldoDespues = $total + $otras + (float) $aplicacion->total;

        $excesoDespues = self::exceso($total, $saldoDespues);
        if ($excesoDespues <= $tolerancia
            || $excesoDespues <= self::exceso($total, $saldoAntes) + $tolerancia) {
            return;
        }

        $codigo = (int) ($cc->venta_id ?? 0) > 0
            ? trim((string) Venta::query()->whereKey((int) $cc->venta_id)->value('codigo'))
            : '';
        $etiqueta = $codigo !== '' ? $codigo : 'CC #'.$ccId;

        throw new RuntimeException(
            'El comprobante '.$etiqueta.' quedaría aplicado de más en '
            .number_format($excesoDespues, 2, ',', '.')
            .' (total '.number_format(abs($total), 2, ',', '.')
            .', pendiente '.number_format(self::pendiente($total, $saldoAntes), 2, ',', '.').').'
            .' El excedente debe ir como pago de más (COA).'
        );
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
