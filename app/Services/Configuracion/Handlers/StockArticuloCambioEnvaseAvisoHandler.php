<?php

namespace App\Services\Configuracion\Handlers;

use App\Contracts\Configuracion\ModuloAvisoDespachoHandlerInterface;
use App\Models\Configuracion\ModuloAvisoTipo;
use App\Models\Stock\Articulo;
use App\Services\Configuracion\Handlers\Concerns\DespachaAvisoConOpciones;
use App\Support\Navegacion\ModoConsultaUrlSupport;

/**
 * Aviso cuando cambia el envase de un artículo de compra que alimenta un insumo.
 */
class StockArticuloCambioEnvaseAvisoHandler implements ModuloAvisoDespachoHandlerInterface
{
    use DespachaAvisoConOpciones;

    private const CLAVES_FICHA = ['cambios', 'insumo', 'costo', 'recetas', 'cantidad_recetas', 'atencion'];

    public function despachar(ModuloAvisoTipo $tipo, int $entityId, array $opciones = []): void
    {
        $this->despacharConOpciones($tipo, $entityId, self::CLAVES_FICHA, $opciones);
    }

    /** El maestro de artículos es común a las empresas: el aviso no se filtra por empresa. */
    public function contextoFiltro(int $entityId): array
    {
        return ['empresa_id' => null, 'centrocosto_id' => null];
    }

    public function placeholders(int $entityId): array
    {
        $articulo = Articulo::query()->find($entityId, ['id', 'sku', 'descripcion']);
        $usuario = auth()->user();
        $quien = $usuario ? trim((string) ($usuario->nombre ?? $usuario->usuario ?? '')) : '';

        return [
            'sku' => (string) ($articulo->sku ?? $entityId),
            'descripcion' => (string) ($articulo->descripcion ?? ''),
            'cambios' => '',
            'insumo' => '',
            'costo' => '',
            'recetas' => '',
            'cantidad_recetas' => '0',
            'atencion' => 'Sin observaciones.',
            'usuario' => $quien !== '' ? $quien : '—',
            'fecha' => now()->format('d/m/Y H:i'),
        ];
    }

    public function linkConsulta(int $entityId): ?string
    {
        return ModoConsultaUrlSupport::route('editar_articulo', ['id' => $entityId]);
    }

    public function generarPdf(int $entityId): ?array
    {
        return null;
    }
}
