<?php

declare(strict_types=1);

namespace App\Support\Stock;

use App\Services\Stock\RecepcionProveedorCostoAuditorService as Auditor;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Filtros del reporte a demanda de diferencias de costo (mismo criterio que el auditor diario).
 */
final class DiferenciasCostoReporteFiltros
{
    public const PREFERENCIAS_CLAVE = 'diferencias_costo_reporte';

    /**
     * @return array<string, mixed>
     */
    public static function resolverDesdeRequest(Request $request): array
    {
        $tipo = trim((string) $request->input('tipo', ''));
        $tiposValidos = array_keys(self::tiposDisponibles());
        if ($tipo !== '' && ! in_array($tipo, $tiposValidos, true)) {
            $tipo = '';
        }

        return [
            'fecha_desde' => self::fechaOpcional($request->input('fecha_desde')),
            'fecha_hasta' => self::fechaOpcional($request->input('fecha_hasta')),
            'incluir_recetas' => $request->boolean('incluir_recetas', true),
            'tipo' => $tipo,
            'buscar' => trim((string) $request->input('buscar', '')),
            'solo_diferencias' => $request->boolean('solo_diferencias', true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        $ventana = max(1, (int) config('recepcion_proveedor.auditoria_costos_diaria.ventana_dias', 3));
        $hasta = Carbon::today();
        $desde = $hasta->copy()->subDays($ventana - 1);

        return [
            'fecha_desde' => $desde->format('Y-m-d'),
            'fecha_hasta' => $hasta->format('Y-m-d'),
            'incluir_recetas' => true,
            'tipo' => '',
            'buscar' => '',
            'solo_diferencias' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public static function paraQueryString(array $filtros): array
    {
        $query = array_filter([
            'fecha_desde' => $filtros['fecha_desde'] ?? null,
            'fecha_hasta' => $filtros['fecha_hasta'] ?? null,
            'tipo' => ($filtros['tipo'] ?? '') !== '' ? $filtros['tipo'] : null,
            'buscar' => ($filtros['buscar'] ?? '') !== '' ? $filtros['buscar'] : null,
        ], static fn ($v) => $v !== null && $v !== '');

        $query['incluir_recetas'] = ! empty($filtros['incluir_recetas']) ? 1 : 0;
        $query['solo_diferencias'] = ! empty($filtros['solo_diferencias']) ? 1 : 0;

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function tieneCriteriosAplicados(array $filtros): bool
    {
        return ! empty($filtros['fecha_desde']) && ! empty($filtros['fecha_hasta']);
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function formatearPeriodoTexto(array $filtros): string
    {
        $desde = (string) ($filtros['fecha_desde'] ?? '');
        $hasta = (string) ($filtros['fecha_hasta'] ?? '');
        if ($desde === '' || $hasta === '') {
            return '';
        }
        if ($desde === $hasta) {
            return Carbon::parse($desde)->format('d/m/Y');
        }

        return Carbon::parse($desde)->format('d/m/Y').' → '.Carbon::parse($hasta)->format('d/m/Y');
    }

    /**
     * @return array<string, string>
     */
    public static function tiposDisponibles(): array
    {
        return [
            Auditor::PRECIO_VS_OC => Auditor::PRECIO_VS_OC,
            Auditor::PRECIO_VS_HISTORIA => Auditor::PRECIO_VS_HISTORIA,
            Auditor::UM_SIN_CONVERSION => Auditor::UM_SIN_CONVERSION,
            Auditor::PROVEEDOR_SIN_COEF => Auditor::PROVEEDOR_SIN_COEF,
            Auditor::CAMBIO_ENVASE => Auditor::CAMBIO_ENVASE,
            Auditor::MAESTRO_MODIFICADO => Auditor::MAESTRO_MODIFICADO,
            Auditor::TRA_COSTO_DESTINO => Auditor::TRA_COSTO_DESTINO,
            'Receta costo ≥ precio' => 'Receta costo ≥ precio',
        ];
    }

    private static function fechaOpcional(mixed $valor): ?string
    {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }
        try {
            return Carbon::parse($texto)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
