<?php

namespace App\Support\Ventas;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Falla posterior al commit (ticket, Waitry, Anita): la factura existe en el ERP y en ARCA.
 * Se responde como emitida, con aviso. Devolver error haría que el operador la emita de nuevo.
 */
final class EmisionPostCommitSupport
{
    /**
     * @param  array<string, mixed>  $facturaConfirmada
     * @return array<string, mixed>
     */
    public static function respuesta(array $facturaConfirmada, Throwable $e, string $circuito, int $cuentaId): array
    {
        Log::error($circuito.'.emitir_factura.post_commit.fallo', [
            'cuenta_id' => $cuentaId,
            'venta_id' => $facturaConfirmada['venta_id'] ?? null,
            'msg' => $e->getMessage(),
        ]);

        $factura = trim((string) ($facturaConfirmada['factura'] ?? ''));
        $aviso = 'La factura '.$factura.' quedó emitida con CAE: no la vuelva a emitir. '
            .'Falló un paso posterior (ticket, comanda o Anita): '.$e->getMessage();
        $previo = trim((string) ($facturaConfirmada['warn'] ?? ''));

        unset(
            $facturaConfirmada['anita_pendiente'],
            $facturaConfirmada['vencae_pendiente'],
            $facturaConfirmada['descuentopie_post_commit'],
        );
        $facturaConfirmada['warn'] = $previo !== '' ? $previo."\n\n".$aviso : $aviso;
        $facturaConfirmada['mensaje'] = 'Factura '.$factura.' emitida correctamente.';

        return $facturaConfirmada;
    }
}
