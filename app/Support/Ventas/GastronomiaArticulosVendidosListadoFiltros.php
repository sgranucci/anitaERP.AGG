<?php

namespace App\Support\Ventas;

use App\Support\Listado\FiltrosListadoRequest;
use Illuminate\Http\Request;

/**
 * Filtros del listado de artículos vendidos gastronomía (index / exportaciones).
 */
class GastronomiaArticulosVendidosListadoFiltros
{
    public const MODO_TODOS = 'todos';

    public const MODO_CAMPO = 'campo';

    /** @var array<string, array{prop: string, type: string, label: string}> */
    public const CAMPOS = [
        'sku' => ['prop' => 'sku', 'type' => 'texto', 'label' => 'SKU'],
        'descripcion' => ['prop' => 'descripcion', 'type' => 'texto', 'label' => 'Descripción'],
        'deposito' => ['prop' => 'deposito_etiqueta', 'type' => 'texto', 'label' => 'Depósito'],
        'puntoventa' => ['prop' => 'puntoventa_etiqueta', 'type' => 'texto', 'label' => 'Punto de venta'],
    ];

    /** @var array<string, string> */
    public const OPERADORES_TEXTO = [
        'contiene' => 'Contiene (en cualquier parte)',
        'empieza' => 'Empieza con',
        'termina' => 'Termina con',
        'igual' => 'Igual a',
        'distinto' => 'Distinto de',
        'vacio' => 'Vacío',
    ];

    /** @var array<string, string> */
    public const OPERADORES_ENTERO = [
        'igual' => 'Igual a',
        'mayor' => 'Mayor que',
        'menor' => 'Menor que',
    ];

    public static function resolverDesdeRequest(Request $request, ?string $busquedaRuta = null): array
    {
        if (FiltrosListadoRequest::solicitudLimpiaFiltros($request)) {
            return self::filtrosVacios();
        }

        $valor = FiltrosListadoRequest::valorBusqueda($request, $busquedaRuta);
        $busquedaRapida = $request->boolean('filtro_busqueda_rapida');

        $modo = (string) $request->input('filtro_modo', self::MODO_TODOS);
        if (! in_array($modo, [self::MODO_TODOS, self::MODO_CAMPO], true)) {
            $modo = self::MODO_TODOS;
        }

        $campo = (string) $request->input('filtro_campo', 'descripcion');
        if (! isset(self::CAMPOS[$campo])) {
            $campo = 'descripcion';
        }

        $operador = (string) $request->input('filtro_operador', 'contiene');
        if ($busquedaRapida) {
            $modo = self::MODO_TODOS;
            $operador = 'contiene';
        }

        $operador = self::normalizarOperador($operador);

        $fechaJornada = trim((string) $request->input('fecha_jornada', ''));
        $fechaDesde = trim((string) $request->input('fecha_desde', ''));
        $fechaHasta = trim((string) $request->input('fecha_hasta', ''));
        $jornadaId = (int) $request->input('jornada_id', 0);

        if ($fechaJornada !== '') {
            $fechaDesde = $fechaJornada;
            $fechaHasta = $fechaJornada;
            $jornadaId = 0;
        } elseif ($fechaDesde !== '' && ($fechaHasta === '' || $fechaDesde === $fechaHasta)) {
            $fechaJornada = $fechaDesde;
            $fechaHasta = $fechaDesde;
            $jornadaId = 0;
        }

        return [
            'modo' => $modo,
            'campo' => $campo,
            'operador' => $operador,
            'valor' => $valor,
            'valor_hasta' => trim((string) $request->input('filtro_valor_hasta', '')),
            'busqueda' => $valor,
            'busqueda_rapida' => $busquedaRapida,
            'empresa_id' => (int) $request->input('empresa_id', 0),
            'puntoventa_id' => 0,
            'deposito_id' => (int) $request->input('deposito_id', 0),
            'jornada_id' => $jornadaId,
            'fecha_jornada' => $fechaJornada,
            'fecha_desde' => $fechaDesde,
            'fecha_hasta' => $fechaHasta,
            GastronomiaCriterioNuevoSupport::CAMPO => GastronomiaCriterioNuevoSupport::desdeRequest($request),
        ];
    }

    public static function tieneFiltrosAvanzados(array $filtros): bool
    {
        if ((int) ($filtros['deposito_id'] ?? 0) > 0) {
            return true;
        }
        if (($filtros['operador'] ?? '') === 'vacio') {
            return true;
        }
        if (trim((string) ($filtros['valor'] ?? '')) !== '') {
            return true;
        }
        if (($filtros['modo'] ?? self::MODO_TODOS) === self::MODO_CAMPO) {
            return true;
        }
        if (($filtros['operador'] ?? 'contiene') !== 'contiene') {
            return true;
        }

        return false;
    }

    public static function tieneCriteriosAplicados(array $filtros): bool
    {
        if ((int) ($filtros['empresa_id'] ?? 0) > 0) {
            return true;
        }
        if (self::tieneFiltrosAvanzados($filtros)) {
            return true;
        }
        if (trim((string) ($filtros['fecha_jornada'] ?? '')) !== ''
            || trim((string) ($filtros['fecha_desde'] ?? '')) !== ''
            || trim((string) ($filtros['fecha_hasta'] ?? '')) !== '') {
            return true;
        }

        return false;
    }

    public static function fechaJornadaDesdeFiltros(array $filtros): string
    {
        $fecha = trim((string) ($filtros['fecha_jornada'] ?? ''));
        if ($fecha !== '') {
            return $fecha;
        }

        $desde = trim((string) ($filtros['fecha_desde'] ?? ''));
        $hasta = trim((string) ($filtros['fecha_hasta'] ?? ''));

        if ($desde !== '' && ($hasta === '' || $desde === $hasta)) {
            return $desde;
        }

        return '';
    }

    /**
     * @return array<string, mixed>
     */
    public static function filtrosVacios(): array
    {
        return [
            'modo' => self::MODO_TODOS,
            'campo' => 'descripcion',
            'operador' => 'contiene',
            'valor' => '',
            'valor_hasta' => '',
            'busqueda' => '',
            'empresa_id' => 0,
            'puntoventa_id' => 0,
            'deposito_id' => 0,
            'jornada_id' => 0,
            'fecha_jornada' => '',
            'fecha_desde' => '',
            'fecha_hasta' => '',
            GastronomiaCriterioNuevoSupport::CAMPO => false,
        ];
    }

    public static function urlLimpiarFiltrosAvanzados(array $filtros): array
    {
        return array_filter([
            'empresa_id' => (int) ($filtros['empresa_id'] ?? 0) > 0 ? (int) $filtros['empresa_id'] : null,
            'fecha_jornada' => trim((string) ($filtros['fecha_jornada'] ?? '')) !== ''
                ? trim((string) $filtros['fecha_jornada'])
                : (trim((string) ($filtros['fecha_desde'] ?? '')) !== '' ? trim((string) $filtros['fecha_desde']) : null),
        ]) + GastronomiaCriterioNuevoSupport::paraQueryString($filtros);
    }

    /**
     * @return array<string, string|int|bool>
     */
    public static function paraQueryString(array $filtros): array
    {
        $params = [];
        if (($filtros['modo'] ?? self::MODO_TODOS) !== self::MODO_TODOS) {
            $params['filtro_modo'] = $filtros['modo'];
        }
        if (($filtros['modo'] ?? '') === self::MODO_CAMPO) {
            $params['filtro_campo'] = $filtros['campo'] ?? 'descripcion';
            $params['filtro_operador'] = $filtros['operador'] ?? 'contiene';
        } elseif (($filtros['operador'] ?? 'contiene') !== 'contiene') {
            $params['filtro_operador'] = $filtros['operador'];
        }
        if (! empty($filtros['valor'])) {
            $params['filtro_valor'] = $filtros['valor'];
        }
        if ((int) ($filtros['empresa_id'] ?? 0) > 0) {
            $params['empresa_id'] = (int) $filtros['empresa_id'];
        }
        if ((int) ($filtros['deposito_id'] ?? 0) > 0) {
            $params['deposito_id'] = (int) $filtros['deposito_id'];
        }
        $fechaJornada = trim((string) ($filtros['fecha_jornada'] ?? ''));
        if ($fechaJornada !== '') {
            $params['fecha_jornada'] = $fechaJornada;
        } else {
            if (! empty($filtros['fecha_desde'])) {
                $params['fecha_desde'] = $filtros['fecha_desde'];
            }
            if (! empty($filtros['fecha_hasta'])) {
                $params['fecha_hasta'] = $filtros['fecha_hasta'];
            }
        }

        return $params + GastronomiaCriterioNuevoSupport::paraQueryString($filtros);
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function normalizarRangoFechas(string $fechaDesde, string $fechaHasta): array
    {
        $desde = trim($fechaDesde);
        $hasta = trim($fechaHasta);

        if ($desde !== '' && $hasta === '') {
            $hasta = $desde;
        } elseif ($hasta !== '' && $desde === '') {
            $desde = $hasta;
        }

        return [$desde, $hasta];
    }

    /**
     * @return array<string, string>
     */
    public static function operadoresParaCampo(string $campoKey): array
    {
        return self::OPERADORES_TEXTO;
    }

    private static function normalizarOperador(string $operador): string
    {
        if (in_array($operador, array_keys(self::OPERADORES_TEXTO), true)) {
            return $operador;
        }

        return 'contiene';
    }
}
