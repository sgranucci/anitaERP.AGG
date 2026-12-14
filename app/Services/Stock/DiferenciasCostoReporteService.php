<?php

declare(strict_types=1);

namespace App\Services\Stock;

use App\Support\Stock\DiferenciasCostoReporteFiltros;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Reporte a demanda de diferencias de costo: reutiliza el auditor diario sin enviar mail.
 */
final class DiferenciasCostoReporteService
{
    public function __construct(
        private readonly RecepcionProveedorCostoAuditorService $auditor,
    ) {}

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function generar(array $filtros): array
    {
        $desde = (string) ($filtros['fecha_desde'] ?? '');
        $hasta = (string) ($filtros['fecha_hasta'] ?? '');
        $incluirRecetas = ! empty($filtros['incluir_recetas']);

        $informe = $this->auditor->ejecutar(
            $desde !== '' ? $desde : null,
            $hasta !== '' ? $hasta : null,
            false,
            $incluirRecetas,
        );

        $filas = $this->armarFilas($informe, $filtros);

        return [
            'informe' => $informe,
            'filas' => $filas,
            'totales' => [
                'lineas_recepcion' => (int) ($informe['lineas_auditadas'] ?? 0),
                'lineas_transferencia' => (int) ($informe['transferencias_auditadas'] ?? 0),
                'recetas_auditadas' => (int) ($informe['recetas_auditadas'] ?? 0),
                'desfasajes' => count($informe['hallazgos'] ?? []),
                'recetas_alerta' => count($informe['recetas'] ?? []),
                'errores' => count($informe['errores'] ?? []),
                'filas_mostradas' => count($filas),
                'umbral_ratio' => (float) ($informe['umbral_ratio'] ?? 0),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function subtituloFiltros(array $filtros): string
    {
        $partes = ['Período: '.DiferenciasCostoReporteFiltros::formatearPeriodoTexto($filtros)];
        if (! empty($filtros['tipo'])) {
            $partes[] = 'Tipo: '.$filtros['tipo'];
        }
        if (($filtros['buscar'] ?? '') !== '') {
            $partes[] = 'Buscar: '.$filtros['buscar'];
        }
        $partes[] = ! empty($filtros['incluir_recetas']) ? 'Con recetas' : 'Sin recetas';
        if (! empty($filtros['solo_diferencias'])) {
            $partes[] = 'Solo diferencias';
        }

        return implode(' · ', $partes);
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     */
    public function paginarFilas(array $filas, int $perPage, int $page): LengthAwarePaginator
    {
        $page = max(1, $page);
        $perPage = max(10, min(200, $perPage));
        $total = count($filas);
        $slice = array_slice($filas, ($page - 1) * $perPage, $perPage);

        return new LengthAwarePaginator($slice, $total, $perPage, $page);
    }

    /**
     * @param  array<string, mixed>  $informe
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    private function armarFilas(array $informe, array $filtros): array
    {
        $tipoFiltro = (string) ($filtros['tipo'] ?? '');
        $buscar = mb_strtoupper(trim((string) ($filtros['buscar'] ?? '')));
        $soloDiferencias = ! empty($filtros['solo_diferencias']);
        $filas = [];

        foreach ($informe['hallazgos'] ?? [] as $h) {
            $fila = [
                'seccion' => 'desfasaje',
                'tipo' => (string) ($h['tipo'] ?? ''),
                'gravedad' => (string) ($h['gravedad'] ?? ''),
                'fecha' => (string) ($h['fecha'] ?? ''),
                'documento' => (string) ($h['documento'] ?? ''),
                'proveedor' => (string) ($h['proveedor'] ?? ''),
                'sku' => (string) ($h['sku'] ?? ''),
                'descripcion' => (string) ($h['descripcion'] ?? ''),
                'detalle' => (string) ($h['detalle'] ?? ''),
                'pista' => (string) ($h['pista'] ?? ''),
                'url' => $h['url'] ?? null,
                'costo' => null,
                'precio' => null,
            ];
            if (! $this->pasaFiltros($fila, $tipoFiltro, $buscar)) {
                continue;
            }
            $filas[] = $fila;
        }

        foreach ($informe['recetas'] ?? [] as $r) {
            $insumos = collect($r['insumos'] ?? [])
                ->map(function ($i) {
                    $texto = trim(($i['sku'] ?? '').' '.($i['descripcion'] ?? '')).': $ '
                        .number_format((float) ($i['costo_unitario'] ?? 0), 2, ',', '.');
                    if (! empty($i['con_desvio'])) {
                        $texto .= ' (con desfasaje)';
                    }

                    return $texto;
                })
                ->implode(' | ');

            $fila = [
                'seccion' => 'receta',
                'tipo' => 'Receta costo ≥ precio',
                'gravedad' => 'Alta',
                'fecha' => '',
                'documento' => (string) ($r['codigo'] ?? ''),
                'proveedor' => '',
                'sku' => (string) ($r['codigo'] ?? ''),
                'descripcion' => (string) ($r['nombre'] ?? ''),
                'detalle' => sprintf(
                    'Costo $ %s ≥ precio $ %s',
                    number_format((float) ($r['costo'] ?? 0), 2, ',', '.'),
                    number_format((float) ($r['precio'] ?? 0), 2, ',', '.'),
                ),
                'pista' => $insumos,
                'url' => null,
                'costo' => (float) ($r['costo'] ?? 0),
                'precio' => (float) ($r['precio'] ?? 0),
            ];
            if (! $this->pasaFiltros($fila, $tipoFiltro, $buscar)) {
                continue;
            }
            $filas[] = $fila;
        }

        if (! $soloDiferencias) {
            foreach ($informe['errores'] ?? [] as $err) {
                $fila = [
                    'seccion' => 'error',
                    'tipo' => 'Error de auditoría',
                    'gravedad' => 'Alta',
                    'fecha' => '',
                    'documento' => (string) ($err['paso'] ?? ''),
                    'proveedor' => '',
                    'sku' => '',
                    'descripcion' => '',
                    'detalle' => (string) ($err['mensaje'] ?? ''),
                    'pista' => '',
                    'url' => null,
                    'costo' => null,
                    'precio' => null,
                ];
                if (! $this->pasaFiltros($fila, $tipoFiltro, $buscar)) {
                    continue;
                }
                $filas[] = $fila;
            }
        }

        return $filas;
    }

    /**
     * @param  array<string, mixed>  $fila
     */
    private function pasaFiltros(array $fila, string $tipoFiltro, string $buscar): bool
    {
        if ($tipoFiltro !== '' && (string) ($fila['tipo'] ?? '') !== $tipoFiltro) {
            return false;
        }
        if ($buscar === '') {
            return true;
        }

        $haystack = mb_strtoupper(implode(' ', [
            $fila['tipo'] ?? '',
            $fila['documento'] ?? '',
            $fila['proveedor'] ?? '',
            $fila['sku'] ?? '',
            $fila['descripcion'] ?? '',
            $fila['detalle'] ?? '',
            $fila['pista'] ?? '',
        ]));

        return str_contains($haystack, $buscar);
    }
}
