<?php

namespace App\Services\Configuracion\Handlers;

use App\Contracts\Configuracion\ModuloAvisoHandlerInterface;
use App\Models\Caja\Flash\FlashCaja;
use App\Support\Navegacion\ModoConsultaUrlSupport;

class CajaFlashValidacionAvisoHandler implements ModuloAvisoHandlerInterface
{
    public function contextoFiltro(int $entityId): array
    {
        $flash = FlashCaja::query()->find($entityId);
        $empresaId = (int) ($flash?->empresa_id ?? 0);

        return [
            'empresa_id' => $empresaId > 0 ? $empresaId : null,
            'centrocosto_id' => null,
        ];
    }

    public function placeholders(int $entityId): array
    {
        $flash = $this->cargar($entityId);

        return [
            'fecha' => $flash->fecha?->format('d/m/Y') ?? '—',
            'empresa' => (string) ($flash->empresa?->nombre ?? '—'),
            'validado_por' => trim((string) ($flash->validadoUsuario?->nombre
                ?: $flash->validadoUsuario?->usuario
                ?: '—')) ?: '—',
            'id' => (string) $flash->id,
        ];
    }

    public function linkConsulta(int $entityId): ?string
    {
        return ModoConsultaUrlSupport::route('editar_flash_caja', ['id' => $entityId]);
    }

    public function generarPdf(int $entityId): ?array
    {
        return null;
    }

    private function cargar(int $entityId): FlashCaja
    {
        return FlashCaja::query()
            ->with([
                'empresa:id,nombre',
                'validadoUsuario:id,usuario,nombre',
            ])
            ->findOrFail($entityId);
    }
}
