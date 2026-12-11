<?php

declare(strict_types=1);

namespace App\Support\Compras\Retencion;

use App\Models\Compras\Proveedor;
use App\Models\Compras\Retencionganancia;
use App\Services\Arca\ConstanciaInscripcionService;
use App\Support\Compras\ProveedorActividadRetencionGananciasSupport;
use App\Support\Compras\ProveedorControlGananciasValidacionSupport;
use App\Support\Configuracion\ParametroSistemaSupport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Resuelve el régimen de ganancias efectivo para el pago.
 *
 * Orden:
 * 1) Tipificación Factura A con leyenda (global, sin flag).
 * 2) Monotributo ABM → sin retención (global).
 * 3) ABM "No retiene ganancias" → ABM (prevalece sobre mapeo ARCA; listado servicios).
 * 4) Flag apagado → ABM del proveedor (histórico).
 * 5) Flag encendido → consulta ARCA → tabla actividad_arca_retencion_ganancia;
 *    si ARCA falla o no hay mapeo → fallback ABM.
 */
final class RetencionGananciasRegimenPagoSupport
{
    /**
     * @return array{
     *     retencionganancia_id: int|null,
     *     codigo: string|null,
     *     nombre: string|null,
     *     retiene: bool,
     *     condicion_ganancia: string,
     *     origen: string,
     *     bloquea_pago: bool,
     *     mensaje: string|null,
     *     actividad_id: int|null
     * }
     */
    public static function resolverParaPago(Proveedor $proveedor): array
    {
        if ($proveedor->esRetencionFacturaALeyenda()) {
            return self::desdePropuesta(
                ProveedorActividadRetencionGananciasSupport::proponerFacturaALeyenda(),
                'factura_a_leyenda'
            );
        }

        $segmento = ProveedorControlGananciasValidacionSupport::segmento($proveedor->condicionivas);
        if ($segmento === ProveedorControlGananciasValidacionSupport::SEGMENTO_MONO) {
            return self::desdePropuesta(
                ProveedorActividadRetencionGananciasSupport::proponerSinRetencion(),
                'monotributo'
            );
        }

        // Listado Impuestos (servicios): ABM "No retiene" gana al mapeo por actividad ARCA.
        if (strtoupper((string) ($proveedor->retieneganancia ?? '')) === 'N') {
            return self::desdeAbm($proveedor, 'abm_no_retiene');
        }

        if (! ParametroSistemaSupport::retencionGananciasMapeoActividadArcaHabilitado()) {
            return self::desdeAbm($proveedor, 'abm');
        }

        return self::desdeArcaConFallbackAbm($proveedor);
    }

    /**
     * @return array{
     *     retencionganancia_id: int|null,
     *     codigo: string|null,
     *     nombre: string|null,
     *     retiene: bool,
     *     condicion_ganancia: string,
     *     origen: string,
     *     bloquea_pago: bool,
     *     mensaje: string|null,
     *     actividad_id: int|null
     * }
     */
    private static function desdeArcaConFallbackAbm(Proveedor $proveedor): array
    {
        $cuit = preg_replace('/\D+/', '', (string) ($proveedor->nroinscripcion ?? '')) ?? '';
        if (strlen($cuit) !== 11) {
            $abm = self::desdeAbm($proveedor, 'fallback_abm');
            $abm['mensaje'] = 'CUIT inválida para consultar ARCA; se usa el ABM.';

            return $abm;
        }

        try {
            $padron = self::consultarPadron($cuit);
        } catch (Throwable $e) {
            Log::warning('retencion.ganancias.arca_pago_fallo', [
                'proveedor_id' => $proveedor->id,
                'cuit' => $cuit,
                'error' => $e->getMessage(),
            ]);
            $abm = self::desdeAbm($proveedor, 'fallback_abm');
            $abm['mensaje'] = 'ARCA no disponible: '.$e->getMessage().' Se usa el ABM.';

            return $abm;
        }

        if (! empty($padron['error'])) {
            $abm = self::desdeAbm($proveedor, 'fallback_abm');
            $abm['mensaje'] = 'ARCA: '.(string) $padron['error'].' Se usa el ABM.';

            return $abm;
        }

        $actividad = is_array($padron['actividadPrincipal'] ?? null) ? $padron['actividadPrincipal'] : null;
        $idActividad = isset($actividad['idActividad']) ? (int) $actividad['idActividad'] : null;
        $propuesta = ProveedorActividadRetencionGananciasSupport::proponerDesdeActividad(
            $idActividad > 0 ? $idActividad : null,
            $cuit
        );

        if (($propuesta['accion'] ?? null) === 'alta_pendiente') {
            return [
                'retencionganancia_id' => $propuesta['retencionganancia_id'] ?? null,
                'codigo' => $propuesta['codigo'] ?? null,
                'nombre' => $propuesta['nombre'] ?? null,
                'retiene' => false,
                'condicion_ganancia' => (string) ($propuesta['condicion_ganancia'] ?? 'N'),
                'origen' => 'alta_pendiente',
                'bloquea_pago' => true,
                'mensaje' => (string) ($propuesta['mensaje']
                    ?: 'Actividad sin actividad económica: Alta pendiente (bloquear pagos).'),
                'actividad_id' => $idActividad > 0 ? $idActividad : null,
            ];
        }

        if (! empty($propuesta['retencionganancia_id']) || ($propuesta['codigo'] ?? null) !== null) {
            // El pago no tiene dónde informar importe manual: un régimen M/B mapeado
            // desde ARCA dejaría la OP sin retención.
            $formaMapeo = self::formaCalculoRegimen($propuesta['retencionganancia_id'] ?? null);
            if (strtoupper((string) ($propuesta['retiene'] ?? 'N')) === 'S' && in_array($formaMapeo, ['M', 'B'], true)) {
                $abm = self::desdeAbm($proveedor, 'fallback_abm');
                $abm['mensaje'] = 'Actividad ARCA mapeada a '.trim((string) ($propuesta['codigo'] ?? '')).' '
                    .trim((string) ($propuesta['nombre'] ?? '')).' (cálculo manual); se usa el ABM.';
                $abm['actividad_id'] = $idActividad > 0 ? $idActividad : null;

                return $abm;
            }

            $out = self::desdePropuesta($propuesta, 'arca_mapeo');
            $out['actividad_id'] = $idActividad > 0 ? $idActividad : null;

            return $out;
        }

        $abm = self::desdeAbm($proveedor, 'fallback_abm');
        $abm['mensaje'] = (string) ($propuesta['mensaje'] ?: 'Sin mapeo de actividad; se usa el ABM.');
        $abm['actividad_id'] = $idActividad > 0 ? $idActividad : null;

        return $abm;
    }

    private static function formaCalculoRegimen(mixed $retenciongananciaId): string
    {
        $id = (int) $retenciongananciaId;
        if ($id <= 0) {
            return '';
        }

        return strtoupper(trim((string) Retencionganancia::query()->whereKey($id)->value('formacalculo')));
    }

    /**
     * @return array<string, mixed>
     */
    private static function consultarPadron(string $cuit): array
    {
        $cacheSeg = max(0, (int) config('compras_control_ganancias.cache_arca_segundos', 86400));
        $cacheKey = 'compras_control_ganancias_arca_'.$cuit;

        if ($cacheSeg > 0 && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);

            return is_array($cached) ? $cached : [];
        }

        /** @var ConstanciaInscripcionService $svc */
        $svc = app(ConstanciaInscripcionService::class);
        $data = $svc->getPersonaV2($cuit);
        unset($data['raw'], $data['soap']);

        if ($cacheSeg > 0) {
            Cache::put($cacheKey, $data, $cacheSeg);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $propuesta
     * @return array{
     *     retencionganancia_id: int|null,
     *     codigo: string|null,
     *     nombre: string|null,
     *     retiene: bool,
     *     condicion_ganancia: string,
     *     origen: string,
     *     bloquea_pago: bool,
     *     mensaje: string|null,
     *     actividad_id: int|null
     * }
     */
    private static function desdePropuesta(array $propuesta, string $origen): array
    {
        $retiene = strtoupper((string) ($propuesta['retiene'] ?? 'N')) === 'S';

        return [
            'retencionganancia_id' => isset($propuesta['retencionganancia_id']) && $propuesta['retencionganancia_id']
                ? (int) $propuesta['retencionganancia_id']
                : null,
            'codigo' => $propuesta['codigo'] !== null ? trim((string) $propuesta['codigo']) : null,
            'nombre' => $propuesta['nombre'] !== null ? (string) $propuesta['nombre'] : null,
            'retiene' => $retiene,
            'condicion_ganancia' => (string) ($propuesta['condicion_ganancia'] ?? ($retiene ? 'I' : 'N')),
            'origen' => $origen,
            'bloquea_pago' => false,
            'mensaje' => $propuesta['mensaje'] !== null ? (string) $propuesta['mensaje'] : null,
            'actividad_id' => null,
        ];
    }

    /**
     * @return array{
     *     retencionganancia_id: int|null,
     *     codigo: string|null,
     *     nombre: string|null,
     *     retiene: bool,
     *     condicion_ganancia: string,
     *     origen: string,
     *     bloquea_pago: bool,
     *     mensaje: string|null,
     *     actividad_id: int|null
     * }
     */
    private static function desdeAbm(Proveedor $proveedor, string $origen): array
    {
        $ret = $proveedor->retencionganancias;
        if ($ret === null && $proveedor->retencionganancia_id) {
            $ret = $proveedor->retencionganancias()->first();
        }

        return [
            'retencionganancia_id' => $proveedor->retencionganancia_id
                ? (int) $proveedor->retencionganancia_id
                : null,
            'codigo' => $ret ? trim((string) $ret->codigo) : null,
            'nombre' => $ret ? (string) $ret->nombre : null,
            'retiene' => strtoupper((string) ($proveedor->retieneganancia ?? 'N')) === 'S',
            'condicion_ganancia' => (string) ($proveedor->condicionganancia ?? 'N'),
            'origen' => $origen,
            'bloquea_pago' => false,
            'mensaje' => null,
            'actividad_id' => null,
        ];
    }
}
