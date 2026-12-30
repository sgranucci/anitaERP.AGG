<?php

declare(strict_types=1);

namespace App\Services\Compras\Ai;

use App\Services\Ai\AiGateway;
use App\Services\Ai\AiPrompt;
use App\Services\Ai\Skills\AiSkillContext;
use App\Services\Ai\Skills\AiSkillInterface;
use App\Services\Ai\Skills\AiSkillResult;
use App\Support\Compras\ComprobanteProveedorLeyendaOcSupport;
use App\Support\Contable\MayorPlanoCuenta\MayorPlanoCuentaOcCompraResumenSupport;

/**
 * Leyenda corta de factura de proveedor a partir de los ítems de la OC (sin inventar).
 */
final class RedactarLeyendaFacturaOcSkill implements AiSkillInterface
{
    public const NOMBRE = 'redactar_leyenda_factura_oc';

    public const ENTIDAD = 'ordencompra';

    public function __construct(
        private readonly AiGateway $gateway,
    ) {
    }

    public function nombre(): string
    {
        return self::NOMBRE;
    }

    public function ejecutar(AiSkillContext $contexto): AiSkillResult
    {
        $items = $contexto->entrada('items');
        if (! is_array($items) || $items === []) {
            return AiSkillResult::fallo('La skill requiere ítems de la OC.');
        }

        $fallback = ComprobanteProveedorLeyendaOcSupport::leyendaDeterministica(
            $items,
            (string) $contexto->entrada('detalle_oc', '')
        );
        $resumenItems = MayorPlanoCuentaOcCompraResumenSupport::resumenDeterministico($items);
        if ($resumenItems === '') {
            return AiSkillResult::fallo('No hay ítems con descripción para redactar.');
        }

        $system = <<<'SYS'
Sos un operador de cuentas a pagar de un ERP argentino.
Con el listado de ítems de la orden de compra, redactá UNA leyenda corta en español para el campo Leyenda de la factura del proveedor.
Reglas:
- Describí qué se está comprando usando los nombres de los ítems tal como vienen.
- No reescribas marcas ni cambies letras de los artículos.
- No inventes artículos, cantidades, montos, proveedores ni números de OC, requisición o comprobante.
- No pongas CUIT, CAE ni datos fiscales.
- Máximo 220 caracteres.
- Devolvé JSON estricto: {"leyenda":"..."}
SYS;

        $prompt = "Ítems de la OC:\n".$resumenItems."\n\nRespondé SOLO JSON.";

        $result = $this->gateway->generar(new AiPrompt(
            prompt: $prompt,
            system: $system,
            esperaJson: true,
            temperature: 0.2,
            maxTokens: 200,
            timeout: (int) config('ai.skills.redactar_leyenda_factura_oc.timeout', 25),
            meta: ['skill' => self::NOMBRE, 'ordencompra_id' => (int) $contexto->entrada('ordencompra_id', 0)],
        ));

        if (! $result->ok || ! is_array($result->json)) {
            return AiSkillResult::sugerencia(
                ['leyenda' => $fallback, 'fuente' => 'deterministico'],
                0.4,
                [$result->error ?? 'El modelo no devolvió JSON; se usó leyenda determinística.'],
            );
        }

        $texto = ComprobanteProveedorLeyendaOcSupport::recortar((string) ($result->json['leyenda'] ?? ''));
        if ($texto === '') {
            return AiSkillResult::sugerencia(
                ['leyenda' => $fallback, 'fuente' => 'deterministico'],
                0.4,
                ['Leyenda vacía del modelo; se usó fallback.'],
            );
        }
        if (! ComprobanteProveedorLeyendaOcSupport::leyendaAncladaAItems($texto, $items)) {
            return AiSkillResult::sugerencia(
                ['leyenda' => $fallback, 'fuente' => 'deterministico'],
                0.4,
                ['La leyenda del modelo no coincidía con los ítems; se usó fallback.'],
            );
        }

        return AiSkillResult::sugerencia(['leyenda' => $texto, 'fuente' => 'ia'], 0.75);
    }
}
