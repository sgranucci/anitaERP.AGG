<?php

namespace App\Services\Caja\Flash;

use App\Services\Configuracion\ModuloAvisoService;
use App\Support\Caja\Flash\FlashCajaValidacionAvisoSupport;
use Illuminate\Support\Facades\Log;

class FlashCajaValidacionAvisoService
{
    public function __construct(
        private readonly ModuloAvisoService $moduloAvisoService,
    ) {}

    public function despachar(int $flashCajaId): void
    {
        if ($flashCajaId <= 0) {
            return;
        }

        try {
            $this->moduloAvisoService->enviar(
                FlashCajaValidacionAvisoSupport::MODULO,
                FlashCajaValidacionAvisoSupport::CODIGO,
                $flashCajaId
            );
        } catch (\Throwable $e) {
            Log::warning('flash.validacion.aviso_fallo', [
                'flash_caja_id' => $flashCajaId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
