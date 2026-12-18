<?php

declare(strict_types=1);

namespace App\Support\Compras\Retencion;

use App\Models\Compras\Proveedor;
use App\Models\Compras\Retencionganancia;
use App\Services\Arca\ConstanciaInscripcionService;
use App\Support\Compras\ProveedorActividadRetencionGananciasSupport;
use App\Support\Compras\ProveedorControlGananciasValidacionSupport;
use App\Support\Compras\ProveedorImpuestosRetencionRules;
use App\Support\Compras\ProveedorRetencionGananciasArcaMonoAvisoSupport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Resuelve el régimen de ganancias efectivo para el pago.
 *
 * Orden:
 * 1) Tipificación Factura A con leyenda (global).
 * 2) Monotributo ABM → sin retención (global).
 * 3) Consulta ARCA: si monotributo activo y el ABM no es mono →
 *    sin retención + aviso a Impuestos (mail).
 * 4) ABM del proveedor: Retiene / No retiene y código.
 *    Retiene = Sí y Sin código → bloquea el pago y avisa a Impuestos.
 * El mapeo actividad ARCA → código queda para la carga inicial y el reporte
 * de control. El pago no lo usa.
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

        $padron = self::intentarPadron($proveedor);
        if ($padron !== null
            && empty($padron['error'])
            && ProveedorControlGananciasValidacionSupport::padronTieneMonotributoActivo($padron)
        ) {
            ProveedorRetencionGananciasArcaMonoAvisoSupport::avisarSiCorresponde($proveedor, $padron);
            $out = self::desdePropuesta(
                ProveedorActividadRetencionGananciasSupport::proponerSinRetencion(),
                'arca_monotributo'
            );
            $out['mensaje'] = 'ARCA figura como monotributista; no se retiene. Impuestos avisado para corregir ABM.';
            $actividad = is_array($padron['actividadPrincipal'] ?? null) ? $padron['actividadPrincipal'] : null;
            $idActividad = isset($actividad['idActividad']) ? (int) $actividad['idActividad'] : null;
            $out['actividad_id'] = $idActividad > 0 ? $idActividad : null;

            return $out;
        }

        $abm = self::desdeAbm(
            $proveedor,
            strtoupper((string) ($proveedor->retieneganancia ?? '')) === 'N' ? 'abm_no_retiene' : 'abm'
        );
        if ($abm['retiene'] && self::abmSinCodigo($abm)) {
            $abm['origen'] = 'abm_retiene_sin_codigo';
            $abm['bloquea_pago'] = true;
            $abm['mensaje'] = 'El proveedor tiene Retiene ganancias = Sí y Sin código. '
                .'No se puede pagar sin retención. Impuestos tiene que cargar el código en el ABM.';
        }

        return $abm;
    }

    /**
     * @param  array{retencionganancia_id?: int|null, codigo?: string|null}  $abm
     */
    private static function abmSinCodigo(array $abm): bool
    {
        $id = (int) ($abm['retencionganancia_id'] ?? 0);
        $codigo = trim((string) ($abm['codigo'] ?? ''));
        if ($id <= 0 || $codigo === '' || $codigo === ProveedorImpuestosRetencionRules::CODIGO_SIN_RETENCION) {
            return true;
        }

        $sinId = ProveedorImpuestosRetencionRules::idsSinCodigo()['retencionganancia_id'] ?? null;

        return $sinId !== null && $id === (int) $sinId;
    }

    /**
     * @param  array<string, mixed>|null  $padronYaConsultado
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
    private static function desdeArcaConFallbackAbm(Proveedor $proveedor, ?array $padronYaConsultado = null): array
    {
        $cuit = preg_replace('/\D+/', '', (string) ($proveedor->nroinscripcion ?? '')) ?? '';
        if (strlen($cuit) !== 11) {
            $abm = self::desdeAbm($proveedor, 'fallback_abm');
            $abm['mensaje'] = 'CUIT inválida para consultar ARCA; se usa el ABM.';

            return $abm;
        }

        if ($padronYaConsultado !== null) {
            $padron = $padronYaConsultado;
        } else {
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
        }

        if ($padron === null) {
            $abm = self::desdeAbm($proveedor, 'fallback_abm');
            $abm['mensaje'] = 'ARCA no disponible. Se usa el ABM.';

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

    /**
     * Consulta ARCA para tipificar mono / reusar en mapeo. No lanza: null si falla.
     *
     * @return array<string, mixed>|null
     */
    private static function intentarPadron(Proveedor $proveedor): ?array
    {
        $cuit = preg_replace('/\D+/', '', (string) ($proveedor->nroinscripcion ?? '')) ?? '';
        if (strlen($cuit) !== 11) {
            return null;
        }

        try {
            return self::consultarPadron($cuit);
        } catch (Throwable $e) {
            Log::warning('retencion.ganancias.arca_mono_consulta_fallo', [
                'proveedor_id' => $proveedor->id,
                'cuit' => $cuit,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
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
