<?php

namespace App\Support\Ventas;

use App\Models\Stock\Linea;
use App\Models\Stock\Mventa;
use App\Support\Ventas\Ferli\VentaOrigenPuntoventaSupport;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Filtros del reporte Estadística de ventas por línea y artículos (Ferli).
 */
final class EstadisticaVentasLineaArticulosListadoFiltros
{
    /**
     * @return array<string, mixed>
     */
    public static function resolverDesdeRequest(Request $request): array
    {
        [$desde, $hasta] = self::normalizarRangoFechas(
            trim((string) $request->input('fecha_desde', '')),
            trim((string) $request->input('fecha_hasta', '')),
        );

        $origenes = self::resolverOrigenesDesdeRequest($request);
        $origen = self::origenDesdeLista($origenes);

        $mventaId = max(0, (int) $request->input('mventa_id', 0));
        $lineaDesdeId = max(0, (int) $request->input('linea_desde_id', 0));
        $lineaHastaId = max(0, (int) $request->input('linea_hasta_id', 0));
        if ($lineaDesdeId > 0 && $lineaHastaId > 0 && $lineaDesdeId > $lineaHastaId) {
            [$lineaDesdeId, $lineaHastaId] = [$lineaHastaId, $lineaDesdeId];
        }

        return [
            'fecha_desde' => $desde,
            'fecha_hasta' => $hasta,
            'origen' => $origen,
            'origenes' => $origenes,
            'mventa_id' => $mventaId,
            'mventa_codigo' => trim((string) $request->input('mventa_codigo', '')),
            'mventa_nombre' => trim((string) $request->input('mventa_nombre', '')),
            'linea_desde_id' => $lineaDesdeId,
            'linea_desde_codigo' => trim((string) $request->input('linea_desde_codigo', '')),
            'linea_desde_nombre' => trim((string) $request->input('linea_desde_nombre', '')),
            'linea_hasta_id' => $lineaHastaId,
            'linea_hasta_codigo' => trim((string) $request->input('linea_hasta_codigo', '')),
            'linea_hasta_nombre' => trim((string) $request->input('linea_hasta_nombre', '')),
        ];
    }

    /**
     * Completa códigos/nombres de marca y líneas desde IDs.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public static function enriquecerMaestros(array $filtros): array
    {
        $mventaId = (int) ($filtros['mventa_id'] ?? 0);
        if ($mventaId > 0) {
            $marca = Mventa::query()->whereKey($mventaId)->first(['id', 'codigo', 'nombre']);
            if ($marca) {
                $filtros['mventa_id'] = (int) $marca->id;
                $filtros['mventa_codigo'] = trim((string) $marca->codigo);
                $filtros['mventa_nombre'] = trim((string) $marca->nombre);
            } else {
                $filtros['mventa_id'] = 0;
                $filtros['mventa_codigo'] = '';
                $filtros['mventa_nombre'] = '';
            }
        }

        foreach (['desde', 'hasta'] as $lado) {
            $keyId = 'linea_'.$lado.'_id';
            $id = (int) ($filtros[$keyId] ?? 0);
            if ($id <= 0) {
                $filtros[$keyId] = 0;
                $filtros['linea_'.$lado.'_codigo'] = '';
                $filtros['linea_'.$lado.'_nombre'] = '';
                continue;
            }
            $linea = Linea::query()->whereKey($id)->first(['id', 'codigo', 'nombre']);
            if ($linea) {
                $filtros[$keyId] = (int) $linea->id;
                $filtros['linea_'.$lado.'_codigo'] = trim((string) $linea->codigo);
                $filtros['linea_'.$lado.'_nombre'] = trim((string) $linea->nombre);
            } else {
                $filtros[$keyId] = 0;
                $filtros['linea_'.$lado.'_codigo'] = '';
                $filtros['linea_'.$lado.'_nombre'] = '';
            }
        }

        return $filtros;
    }

    /**
     * @return array{0:string,1:string}
     */
    public static function normalizarRangoFechas(string $desde, string $hasta): array
    {
        if ($desde !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            $desde = '';
        }
        if ($hasta !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
            $hasta = '';
        }
        if ($desde !== '' && $hasta !== '' && $desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        return [$desde, $hasta];
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function tieneCriteriosAplicados(array $filtros): bool
    {
        return ($filtros['fecha_desde'] ?? '') !== ''
            && ($filtros['fecha_hasta'] ?? '') !== '';
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public static function paraQueryString(array $filtros): array
    {
        $out = [];
        if (($filtros['fecha_desde'] ?? '') !== '') {
            $out['fecha_desde'] = $filtros['fecha_desde'];
        }
        if (($filtros['fecha_hasta'] ?? '') !== '') {
            $out['fecha_hasta'] = $filtros['fecha_hasta'];
        }
        $origenes = self::origenesDe($filtros);
        if (count($origenes) === 1) {
            $out['origen'] = $origenes[0];
        } elseif (count($origenes) === 2) {
            $out['origenes'] = $origenes;
        }
        $mventaId = (int) ($filtros['mventa_id'] ?? 0);
        if ($mventaId > 0) {
            $out['mventa_id'] = $mventaId;
            if (($filtros['mventa_codigo'] ?? '') !== '') {
                $out['mventa_codigo'] = $filtros['mventa_codigo'];
            }
            if (($filtros['mventa_nombre'] ?? '') !== '') {
                $out['mventa_nombre'] = $filtros['mventa_nombre'];
            }
        }
        foreach (['desde', 'hasta'] as $lado) {
            $id = (int) ($filtros['linea_'.$lado.'_id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out['linea_'.$lado.'_id'] = $id;
            if (($filtros['linea_'.$lado.'_codigo'] ?? '') !== '') {
                $out['linea_'.$lado.'_codigo'] = $filtros['linea_'.$lado.'_codigo'];
            }
            if (($filtros['linea_'.$lado.'_nombre'] ?? '') !== '') {
                $out['linea_'.$lado.'_nombre'] = $filtros['linea_'.$lado.'_nombre'];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function formatearPeriodoTexto(array $filtros): string
    {
        $desde = trim((string) ($filtros['fecha_desde'] ?? ''));
        $hasta = trim((string) ($filtros['fecha_hasta'] ?? ''));
        if ($desde === '' && $hasta === '') {
            return '';
        }
        $fmt = static fn (string $ymd) => $ymd !== '' ? Carbon::parse($ymd)->format('d/m/Y') : '—';

        return 'Desde '.$fmt($desde).' hasta '.$fmt($hasta);
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function subtituloFiltros(array $filtros): string
    {
        $partes = [];
        $periodo = self::formatearPeriodoTexto($filtros);
        if ($periodo !== '') {
            $partes[] = $periodo;
        }
        $partes[] = 'Origen: '.self::etiquetaOrigenes(self::origenesDe($filtros));
        $mventaId = (int) ($filtros['mventa_id'] ?? 0);
        if ($mventaId > 0) {
            $marca = trim(($filtros['mventa_codigo'] ?? '').' '.($filtros['mventa_nombre'] ?? ''));
            $partes[] = 'Marca: '.($marca !== '' ? $marca : '#'.$mventaId);
        } else {
            $partes[] = 'Marca: todas';
        }
        $lineaDesde = (int) ($filtros['linea_desde_id'] ?? 0);
        $lineaHasta = (int) ($filtros['linea_hasta_id'] ?? 0);
        if ($lineaDesde > 0 || $lineaHasta > 0) {
            $desdeTxt = trim(($filtros['linea_desde_codigo'] ?? '').' '.($filtros['linea_desde_nombre'] ?? ''));
            $hastaTxt = trim(($filtros['linea_hasta_codigo'] ?? '').' '.($filtros['linea_hasta_nombre'] ?? ''));
            $partes[] = 'Línea: '.($desdeTxt !== '' ? $desdeTxt : ($lineaDesde > 0 ? '#'.$lineaDesde : '—'))
                .' → '.($hastaTxt !== '' ? $hastaTxt : ($lineaHasta > 0 ? '#'.$lineaHasta : '—'));
        }

        return implode(' · ', $partes);
    }

    /**
     * @return list<string>
     */
    public static function resolverOrigenesDesdeRequest(Request $request): array
    {
        $raw = $request->input('origenes');
        if (is_array($raw)) {
            return self::normalizarListaOrigenes($raw);
        }

        $origen = VentaOrigenPuntoventaSupport::normalizarOrigen(
            (string) $request->input('origen', VentaOrigenPuntoventaSupport::ORIGEN_TODOS)
        );

        return VentaOrigenPuntoventaSupport::origenesAConsultar($origen);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return list<string>
     */
    public static function origenesDe(array $filtros): array
    {
        if (isset($filtros['origenes']) && is_array($filtros['origenes'])) {
            return self::normalizarListaOrigenes($filtros['origenes']);
        }

        return VentaOrigenPuntoventaSupport::origenesAConsultar(
            (string) ($filtros['origen'] ?? VentaOrigenPuntoventaSupport::ORIGEN_TODOS)
        );
    }

    /**
     * @param  list<string>  $origenes
     */
    public static function origenDesdeLista(array $origenes): string
    {
        $origenes = self::normalizarListaOrigenes($origenes);
        if (count($origenes) === 1) {
            return $origenes[0];
        }

        return VentaOrigenPuntoventaSupport::ORIGEN_TODOS;
    }

    /**
     * @param  list<mixed>  $raw
     * @return list<string>
     */
    public static function normalizarListaOrigenes(array $raw): array
    {
        $out = [];
        foreach ([
            VentaOrigenPuntoventaSupport::ORIGEN_FABRICA,
            VentaOrigenPuntoventaSupport::ORIGEN_LOCALES,
            VentaOrigenPuntoventaSupport::ORIGEN_TIENDAS,
        ] as $clave) {
            foreach ($raw as $valor) {
                if (VentaOrigenPuntoventaSupport::normalizarOrigen((string) $valor) === $clave
                    && ! in_array($clave, $out, true)) {
                    $out[] = $clave;
                }
            }
        }

        return $out !== [] ? $out : [
            VentaOrigenPuntoventaSupport::ORIGEN_FABRICA,
            VentaOrigenPuntoventaSupport::ORIGEN_LOCALES,
            VentaOrigenPuntoventaSupport::ORIGEN_TIENDAS,
        ];
    }

    /**
     * @param  list<string>  $origenes
     */
    public static function etiquetaOrigenes(array $origenes): string
    {
        $origenes = self::normalizarListaOrigenes($origenes);
        if (count($origenes) === 3) {
            return VentaOrigenPuntoventaSupport::etiquetaOrigen(VentaOrigenPuntoventaSupport::ORIGEN_TODOS);
        }

        $labels = [];
        foreach ($origenes as $origen) {
            $labels[] = VentaOrigenPuntoventaSupport::etiquetaOrigen($origen);
        }

        return implode(', ', $labels);
    }
}
