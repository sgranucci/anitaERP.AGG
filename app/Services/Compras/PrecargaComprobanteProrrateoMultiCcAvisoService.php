<?php

namespace App\Services\Compras;

use App\Models\Compras\Precarga_Comprobante_Proveedor;
use App\Services\Configuracion\ModuloAvisoService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Avisa cuando una precarga API queda como tipo prorrateado multi-CC (FPB/…).
 * Mail y campanita salen de Configuración → Avisos por módulo (destinatarios + notificar_in_app).
 */
class PrecargaComprobanteProrrateoMultiCcAvisoService
{
    public const AVISO_MODULO = 'compras';

    public const AVISO_CODIGO = 'precarga_prorrateo_multi_cc';

    public function __construct(
        private ModuloAvisoService $moduloAvisoService,
    ) {}

    /**
     * @param  array{
     *   tipocomprobante?: string,
     *   tipos_origen?: list<string>,
     *   centros?: list<string>,
     *   pesos_por_fino?: array<string, float>
     * }  $meta
     */
    public function notificar(?Precarga_Comprobante_Proveedor $precarga, array $meta = []): void
    {
        if ($precarga === null || (int) $precarga->id <= 0) {
            return;
        }

        try {
            $this->moduloAvisoService->enviar(
                self::AVISO_MODULO,
                self::AVISO_CODIGO,
                (int) $precarga->id
            );
        } catch (Throwable $e) {
            Log::warning('precarga_prorrateo_multi_cc.modulo_aviso_error', [
                'precarga_id' => $precarga->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
