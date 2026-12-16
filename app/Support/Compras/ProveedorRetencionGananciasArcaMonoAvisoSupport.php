<?php

declare(strict_types=1);

namespace App\Support\Compras;

use App\Models\Compras\Proveedor;
use App\Services\Configuracion\ModuloAvisoService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Avisa a Impuestos cuando el pago no retiene por monotributo ARCA
 * pese a que el ABM no tipifica al proveedor como monotributista.
 */
final class ProveedorRetencionGananciasArcaMonoAvisoSupport
{
    public const AVISO_CODIGO = 'proveedor_retencion_ganancias_arca_mono';

    /**
     * @param  array<string, mixed>  $padronData
     */
    public static function avisarSiCorresponde(Proveedor $proveedor, array $padronData): void
    {
        $proveedorId = (int) ($proveedor->id ?? 0);
        if ($proveedorId <= 0) {
            return;
        }

        $cacheKey = 'compras_aviso_arca_mono_abm_'.$proveedorId.'_'.now()->format('Ymd');
        if (! Cache::add($cacheKey, 1, now()->endOfDay())) {
            return;
        }

        $categoria = '';
        $mono = is_array($padronData['datosMonotributo'] ?? null) ? $padronData['datosMonotributo'] : [];
        if (is_array($mono['categoriaMonotributo'] ?? null)) {
            $categoria = trim((string) ($mono['categoriaMonotributo']['descripcionCategoria'] ?? ''));
        }

        $actividad = is_array($padronData['actividadPrincipal'] ?? null) ? $padronData['actividadPrincipal'] : [];
        $actividadTxt = trim(implode(' — ', array_filter([
            isset($actividad['idActividad']) ? (string) $actividad['idActividad'] : null,
            isset($actividad['descripcionActividad']) ? (string) $actividad['descripcionActividad'] : null,
        ])));

        $condicionAbm = (string) (optional($proveedor->condicionivas)->nombre ?? '');

        try {
            app(ModuloAvisoService::class)->enviar('compras', self::AVISO_CODIGO, $proveedorId, [
                'motivo' => 'ABM no tipifica monotributo; ARCA sí',
                'mensaje' => 'En el pago no se retuvo ganancias porque ARCA figura como monotributista. '
                    .'Revisar y corregir la condición IVA / retención del ABM.',
                'detalle' => implode("\n", array_filter([
                    'Condición IVA ABM: '.($condicionAbm !== '' ? $condicionAbm : '—'),
                    'ARCA: monotributo activo'.($categoria !== '' ? ' ('.$categoria.')' : ''),
                    $actividadTxt !== '' ? 'Actividad ARCA: '.$actividadTxt : null,
                    'Acción tomada en el pago: sin retención de ganancias (origen arca_monotributo).',
                ])),
            ]);
        } catch (\Throwable $e) {
            Log::warning('proveedor.retencion_ganancias.arca_mono.aviso', [
                'proveedor_id' => $proveedorId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
