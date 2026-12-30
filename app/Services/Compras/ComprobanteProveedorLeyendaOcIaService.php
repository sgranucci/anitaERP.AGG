<?php

declare(strict_types=1);

namespace App\Services\Compras;

use App\Models\Compras\Ordencompra;
use App\Services\Ai\AiPolicy;
use App\Services\Ai\Skills\AiSkillContext;
use App\Services\Ai\Skills\AiSkillRegistry;
use App\Services\Compras\Ai\RedactarLeyendaFacturaOcSkill;
use App\Support\Compras\ComprobanteProveedorLeyendaOcSupport;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Sugiere la leyenda de la factura leyendo los ítems de la OC.
 * IA si está habilitada; si no, texto determinístico. No graba el comprobante.
 */
final class ComprobanteProveedorLeyendaOcIaService
{
    public function __construct(
        private readonly AiSkillRegistry $skillRegistry,
        private readonly AiPolicy $aiPolicy,
    ) {
    }

    /**
     * @return array{ok:bool, leyenda:string, fuente:string, error:?string}
     */
    public function sugerir(Ordencompra $oc): array
    {
        $items = ComprobanteProveedorLeyendaOcSupport::itemsDesdeOrdencompra($oc);
        $fallback = ComprobanteProveedorLeyendaOcSupport::leyendaDeterministica($items, (string) ($oc->detalle ?? ''));
        if ($fallback === '') {
            return [
                'ok' => true,
                'leyenda' => '',
                'fuente' => 'deterministico',
                'error' => null,
            ];
        }

        $skill = RedactarLeyendaFacturaOcSkill::NOMBRE;
        $iaLista = $this->skillRegistry->tiene($skill) && $this->aiPolicy->puedeEjecutar($skill);
        $clave = ComprobanteProveedorLeyendaOcSupport::claveCache((int) $oc->id, $items, $iaLista);
        $cacheado = Cache::get($clave);
        if (is_string($cacheado) && trim($cacheado) !== '') {
            return [
                'ok' => true,
                'leyenda' => ComprobanteProveedorLeyendaOcSupport::recortar($cacheado),
                'fuente' => $iaLista ? 'ia' : 'deterministico',
                'error' => null,
            ];
        }

        if (! $iaLista) {
            return [
                'ok' => true,
                'leyenda' => $fallback,
                'fuente' => 'deterministico',
                'error' => null,
            ];
        }

        try {
            $resultado = $this->skillRegistry->ejecutar($skill, new AiSkillContext(
                entradas: [
                    'ordencompra_id' => (int) $oc->id,
                    'items' => $items,
                    'detalle_oc' => (string) ($oc->detalle ?? ''),
                ],
                empresaId: (int) ($oc->empresa_id ?? 0) ?: null,
                entidadTipo: RedactarLeyendaFacturaOcSkill::ENTIDAD,
                entidadId: (int) $oc->id,
            ));
        } catch (Throwable $e) {
            return [
                'ok' => true,
                'leyenda' => $fallback,
                'fuente' => 'deterministico',
                'error' => $e->getMessage(),
            ];
        }

        if (! $resultado->ok) {
            return [
                'ok' => true,
                'leyenda' => $fallback,
                'fuente' => 'deterministico',
                'error' => $resultado->error,
            ];
        }

        $leyenda = ComprobanteProveedorLeyendaOcSupport::recortar((string) ($resultado->datos['leyenda'] ?? ''));
        $fuente = (string) ($resultado->datos['fuente'] ?? 'ia');
        if ($leyenda === '') {
            $leyenda = $fallback;
            $fuente = 'deterministico';
        }

        if ($fuente === 'ia') {
            Cache::put($clave, $leyenda, ComprobanteProveedorLeyendaOcSupport::CACHE_SEGUNDOS);
        }

        return [
            'ok' => true,
            'leyenda' => $leyenda,
            'fuente' => $fuente,
            'error' => null,
        ];
    }
}
