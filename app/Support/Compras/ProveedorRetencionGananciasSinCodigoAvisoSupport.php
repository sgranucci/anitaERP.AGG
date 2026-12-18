<?php

declare(strict_types=1);

namespace App\Support\Compras;

use App\Models\Compras\Proveedor;
use App\Services\Configuracion\ModuloAvisoService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Avisa a Impuestos cuando el pago se corta porque el ABM dice
 * Retiene ganancias = Sí y el código es Sin código.
 */
final class ProveedorRetencionGananciasSinCodigoAvisoSupport
{
    public const AVISO_CODIGO = 'proveedor_retencion_ganancias_sin_codigo';

    public static function avisarSiCorresponde(Proveedor $proveedor): void
    {
        $proveedorId = (int) ($proveedor->id ?? 0);
        if ($proveedorId <= 0) {
            return;
        }

        $cacheKey = 'compras_aviso_ganancias_sin_codigo_'.$proveedorId.'_'.now()->format('Ymd');
        if (! Cache::add($cacheKey, 1, now()->endOfDay())) {
            return;
        }

        $condicionAbm = (string) (optional($proveedor->condicionivas)->nombre ?? '');

        try {
            app(ModuloAvisoService::class)->enviar('compras', self::AVISO_CODIGO, $proveedorId, [
                'motivo' => 'Retiene ganancias = Sí y Sin código',
                'mensaje' => 'El pago se cortó: el ABM dice que hay que retener ganancias y el código está en Sin código. '
                    .'Cargar el código de retención en el ABM del proveedor.',
                'detalle' => implode("\n", array_filter([
                    'Condición IVA ABM: '.($condicionAbm !== '' ? $condicionAbm : '—'),
                    'Retiene ganancias: Sí',
                    'Código de retención: Sin código',
                    'Acción tomada: el pago no se grabó.',
                ])),
            ]);
        } catch (\Throwable $e) {
            Log::warning('proveedor.retencion_ganancias.sin_codigo.aviso', [
                'proveedor_id' => $proveedorId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
