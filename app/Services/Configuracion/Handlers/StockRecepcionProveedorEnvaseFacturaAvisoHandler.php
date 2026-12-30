<?php

namespace App\Services\Configuracion\Handlers;

use App\Contracts\Configuracion\ModuloAvisoDespachoHandlerInterface;
use App\Models\Configuracion\ModuloAvisoTipo;
use App\Services\Configuracion\Handlers\Concerns\DespachaAvisoConOpciones;

/**
 * El envase que declara la factura no coincide con el coeficiente del artículo recibido.
 */
class StockRecepcionProveedorEnvaseFacturaAvisoHandler extends StockRecepcionProveedorAvisoHandler implements ModuloAvisoDespachoHandlerInterface
{
    use DespachaAvisoConOpciones;

    public function despachar(ModuloAvisoTipo $tipo, int $entityId, array $opciones = []): void
    {
        $this->despacharConOpciones($tipo, $entityId, ['factura', 'diferencias', 'cantidad_diferencias'], $opciones);
    }

    public function placeholders(int $entityId): array
    {
        return parent::placeholders($entityId) + [
            'factura' => '—',
            'diferencias' => '',
            'cantidad_diferencias' => '0',
        ];
    }
}
