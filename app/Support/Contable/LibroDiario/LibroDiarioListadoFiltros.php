<?php

declare(strict_types=1);

namespace App\Support\Contable\LibroDiario;

use App\Models\Contable\LibroDiarioAgrupacionConfig;
use Carbon\Carbon;
use Illuminate\Http\Request;

final class LibroDiarioListadoFiltros
{
    public const MODO_PERIODOS = 'periodos';

    public const MODO_RANGO = 'rango';

    public const TIPO_BORRADOR = 'borrador';

    public const TIPO_DEFINITIVO = 'definitivo';

    /**
     * @return array<string, mixed>
     */
    public static function resolverDesdeRequest(Request $request): array
    {
        $modoPeriodo = trim((string) $request->input('modo_periodo', self::MODO_PERIODOS));
        if (! in_array($modoPeriodo, [self::MODO_PERIODOS, self::MODO_RANGO], true)) {
            $modoPeriodo = self::MODO_PERIODOS;
        }

        $tipoInforme = trim((string) $request->input('tipo_informe', self::TIPO_BORRADOR));
        if (! in_array($tipoInforme, [self::TIPO_BORRADOR, self::TIPO_DEFINITIVO], true)) {
            $tipoInforme = self::TIPO_BORRADOR;
        }

        $empresaIds = collect($request->input('empresa_ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($empresaIds === [] && (int) $request->input('empresa_id', 0) > 0) {
            $empresaIds = [(int) $request->input('empresa_id')];
        }

        $mesDesde = max(1, min(12, (int) $request->input('mes_desde', (int) date('n'))));
        $anioDesde = max(2000, min(2100, (int) $request->input('anio_desde', (int) date('Y'))));
        $mesHasta = max(1, min(12, (int) $request->input('mes_hasta', $mesDesde)));
        $anioHasta = max(2000, min(2100, (int) $request->input('anio_hasta', $anioDesde)));

        if ($request->filled('mes') && ! $request->filled('mes_desde')) {
            $mesDesde = $mesHasta = max(1, min(12, (int) $request->input('mes')));
        }
        if ($request->filled('anio') && ! $request->filled('anio_desde')) {
            $anioDesde = $anioHasta = max(2000, min(2100, (int) $request->input('anio')));
        }

        $periodoDesde = (int) sprintf('%04d%02d', $anioDesde, $mesDesde);
        $periodoHasta = (int) sprintf('%04d%02d', $anioHasta, $mesHasta);
        if ($periodoDesde > $periodoHasta) {
            [$periodoDesde, $periodoHasta] = [$periodoHasta, $periodoDesde];
            [$mesDesde, $mesHasta] = [$mesHasta, $mesDesde];
            [$anioDesde, $anioHasta] = [$anioHasta, $anioDesde];
        }

        $fechaDesde = self::normalizarFecha((string) $request->input('fecha_desde', ''));
        $fechaHasta = self::normalizarFecha((string) $request->input('fecha_hasta', ''));

        if ($modoPeriodo === self::MODO_PERIODOS) {
            $fechaDesde = sprintf('%04d-%02d-01', $anioDesde, $mesDesde);
            $fechaHasta = Carbon::create($anioHasta, $mesHasta, 1)->endOfMonth()->format('Y-m-d');
        }

        $empresaRef = $empresaIds[0] ?? 0;
        $criteriosBase = LibroDiarioAgrupacionSupport::criteriosParaEmpresa($empresaRef > 0 ? $empresaRef : null);
        $criterios = LibroDiarioAgrupacionSupport::fusionarOverride($request->all(), $criteriosBase);

        return [
            'empresa_ids' => $empresaIds,
            'empresa_id' => $empresaRef,
            'consolidar_empresas' => $request->boolean('consolidar_empresas', true),
            'modo_periodo' => $modoPeriodo,
            'mes_desde' => $mesDesde,
            'anio_desde' => $anioDesde,
            'mes_hasta' => $mesHasta,
            'anio_hasta' => $anioHasta,
            'periodo_desde' => $periodoDesde,
            'periodo_hasta' => $periodoHasta,
            'fecha_desde' => $fechaDesde,
            'fecha_hasta' => $fechaHasta,
            'tipo_informe' => $tipoInforme,
            'nro_asiento_inicial' => max(1, (int) $request->input('nro_asiento_inicial', 1)),
            'moneda_id' => max(1, (int) $request->input('moneda_id', 1)),
            'solo_moneda_origen' => $request->boolean('solo_moneda_origen'),
            'solo_balanceados' => $request->boolean('solo_balanceados', true),
            'criterios_agrupacion' => $criterios,
            'usar_override_agrupacion' => $request->boolean('usar_override_agrupacion'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public static function paraQueryString(array $filtros): array
    {
        $out = [
            'modo_periodo' => (string) ($filtros['modo_periodo'] ?? self::MODO_PERIODOS),
            'mes_desde' => (int) ($filtros['mes_desde'] ?? date('n')),
            'anio_desde' => (int) ($filtros['anio_desde'] ?? date('Y')),
            'mes_hasta' => (int) ($filtros['mes_hasta'] ?? date('n')),
            'anio_hasta' => (int) ($filtros['anio_hasta'] ?? date('Y')),
            'fecha_desde' => (string) ($filtros['fecha_desde'] ?? ''),
            'fecha_hasta' => (string) ($filtros['fecha_hasta'] ?? ''),
            'tipo_informe' => (string) ($filtros['tipo_informe'] ?? self::TIPO_BORRADOR),
            'nro_asiento_inicial' => (int) ($filtros['nro_asiento_inicial'] ?? 1),
            'moneda_id' => (int) ($filtros['moneda_id'] ?? 1),
            'consultar' => 1,
        ];

        foreach ($filtros['empresa_ids'] ?? [] as $empresaId) {
            $out['empresa_ids'][] = (int) $empresaId;
        }

        if (empty($filtros['consolidar_empresas'])) {
            $out['consolidar_empresas'] = 0;
        }

        if (! empty($filtros['solo_moneda_origen'])) {
            $out['solo_moneda_origen'] = 1;
        }
        if (! array_key_exists('solo_balanceados', $filtros) || ! empty($filtros['solo_balanceados'])) {
            $out['solo_balanceados'] = 1;
        } else {
            $out['solo_balanceados'] = 0;
        }

        if (! empty($filtros['usar_override_agrupacion'])) {
            $out['usar_override_agrupacion'] = 1;
            foreach (($filtros['criterios_agrupacion'] ?? []) as $modulo => $criterio) {
                $out['agrup_modo'][$modulo] = $criterio['modo'] ?? LibroDiarioAgrupacionConfig::MODO_POR_OPERACION;
                if (! empty($criterio['separar_por_moneda'])) {
                    $out['agrup_moneda'][$modulo] = 1;
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function tieneCriteriosAplicados(array $filtros): bool
    {
        if (($filtros['empresa_ids'] ?? []) === []) {
            return false;
        }
        $desde = (string) ($filtros['fecha_desde'] ?? '');
        $hasta = (string) ($filtros['fecha_hasta'] ?? '');

        return $desde !== '' && $hasta !== '';
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function firma(array $filtros): string
    {
        return hash('sha256', json_encode(self::paraQueryString($filtros), JSON_UNESCAPED_UNICODE) ?: '');
    }

    private static function normalizarFecha(string $valor): string
    {
        $valor = trim($valor);
        if ($valor === '') {
            return '';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) === 1) {
            return $valor;
        }
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $valor, $m) === 1) {
            return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
        }

        try {
            return Carbon::parse($valor)->format('Y-m-d');
        } catch (\Throwable) {
            return '';
        }
    }
}
