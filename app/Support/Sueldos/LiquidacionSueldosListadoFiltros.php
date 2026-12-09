<?php

namespace App\Support\Sueldos;

use App\Support\Listado\CoincidenciaFlexibleTexto;
use App\Support\Listado\FiltrosListadoRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Filtros del listado de corridas de liquidacion (index paginado).
 */
class LiquidacionSueldosListadoFiltros
{
    public const MODO_TODOS = 'todos';

    public const MODO_CAMPO = 'campo';

    public const SCOPE_TODAS = 'todas';

    public const SCOPE_UNA = 'una';

    /** @var array<string, array{column: string, type: string, label: string}> */
    public const CAMPOS = [
        'numero' => ['column' => 'liquidacion_sueldos.numero', 'type' => 'entero', 'label' => 'Número'],
        'descripcion' => ['column' => 'liquidacion_sueldos.descripcion', 'type' => 'texto', 'label' => 'Descripción'],
        'periodo' => ['column' => 'liquidacion_sueldos.periodo', 'type' => 'texto', 'label' => 'Período (AAAAMM)'],
        'tipo' => ['column' => 'liquidacion_sueldos.tipo', 'type' => 'texto', 'label' => 'Tipo'],
        'estado' => ['column' => 'liquidacion_sueldos.estado', 'type' => 'texto', 'label' => 'Estado'],
    ];

    /** @var list<string> */
    private const COLUMNAS_COINCIDENCIA_FLEXIBLE = [
        'liquidacion_sueldos.descripcion',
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

    private const CAMPO_DEFAULT = 'descripcion';

    public static function resolverDesdeRequest(Request $request, ?string $busquedaRuta = null): array
    {
        $empresa = self::resolverEmpresa($request);

        if (FiltrosListadoRequest::solicitudLimpiaFiltros($request)) {
            return array_merge(self::filtrosVacios(), $empresa);
        }

        $valor = FiltrosListadoRequest::valorBusqueda($request, $busquedaRuta);
        $busquedaRapida = $request->boolean('filtro_busqueda_rapida');

        $modo = (string) $request->input('filtro_modo', self::MODO_TODOS);
        if (! in_array($modo, [self::MODO_TODOS, self::MODO_CAMPO], true)) {
            $modo = self::MODO_TODOS;
        }

        $campo = (string) $request->input('filtro_campo', self::CAMPO_DEFAULT);
        if (! isset(self::CAMPOS[$campo])) {
            $campo = self::CAMPO_DEFAULT;
        }

        $operador = (string) $request->input('filtro_operador', 'contiene');

        if ($busquedaRapida) {
            $modo = self::MODO_TODOS;
            $operador = 'contiene';
        }

        $operador = self::normalizarOperador($operador, $modo === self::MODO_CAMPO ? $campo : self::CAMPO_DEFAULT);

        return [
            'modo' => $modo,
            'campo' => $campo,
            'operador' => $operador,
            'valor' => $valor,
            'valor_hasta' => trim((string) $request->input('filtro_valor_hasta', '')),
            'busqueda' => $valor,
            'busqueda_rapida' => $busquedaRapida,
            'empresa_id' => $empresa['empresa_id'],
            'empresa_scope' => $empresa['empresa_scope'],
            'estado' => (string) $request->input('filtro_estado', ''),
            'tipo' => (string) $request->input('filtro_tipo', ''),
        ];
    }

    /**
     * Chips externos: Todas por defecto. `empresa_todas=1` gana sobre `empresa_id`.
     * `filtro_empresa_id` queda por los enlaces viejos del select del panel.
     *
     * @return array{empresa_id: ?int, empresa_scope: string}
     */
    public static function resolverEmpresa(Request $request): array
    {
        if ($request->boolean('empresa_todas') || $request->input('empresa_scope') === self::SCOPE_TODAS) {
            return ['empresa_id' => null, 'empresa_scope' => self::SCOPE_TODAS];
        }

        $id = 0;
        if ($request->filled('empresa_id')) {
            $id = (int) $request->input('empresa_id');
        } elseif ($request->filled('filtro_empresa_id')) {
            $id = (int) $request->input('filtro_empresa_id');
        }

        if ($id > 0) {
            return ['empresa_id' => $id, 'empresa_scope' => self::SCOPE_UNA];
        }

        return ['empresa_id' => null, 'empresa_scope' => self::SCOPE_TODAS];
    }

    /**
     * Query con solo el chip de empresa (al limpiar texto/tipo/estado se conserva).
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, int>
     */
    public static function querySoloEmpresa(array $filtros): array
    {
        if (($filtros['empresa_scope'] ?? self::SCOPE_TODAS) !== self::SCOPE_TODAS
            && (int) ($filtros['empresa_id'] ?? 0) > 0) {
            return ['empresa_id' => (int) $filtros['empresa_id']];
        }

        return ['empresa_todas' => 1];
    }

    public static function tieneCriteriosAplicados(array $filtros): bool
    {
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
        if (trim((string) ($filtros['estado'] ?? '')) !== '') {
            return true;
        }
        if (trim((string) ($filtros['tipo'] ?? '')) !== '') {
            return true;
        }

        return false;
    }

    /**
     * @return array<string, string|int>
     */
    public static function filtrosVacios(): array
    {
        return [
            'modo' => self::MODO_TODOS,
            'campo' => self::CAMPO_DEFAULT,
            'operador' => 'contiene',
            'valor' => '',
            'valor_hasta' => '',
            'busqueda' => '',
            'empresa_id' => null,
            'empresa_scope' => self::SCOPE_TODAS,
            'estado' => '',
            'tipo' => '',
        ];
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
            $params['filtro_campo'] = $filtros['campo'] ?? self::CAMPO_DEFAULT;
            $params['filtro_operador'] = $filtros['operador'] ?? 'contiene';
        } elseif (($filtros['operador'] ?? 'contiene') !== 'contiene') {
            $params['filtro_operador'] = $filtros['operador'];
        }
        if (! empty($filtros['valor'])) {
            $params['filtro_valor'] = $filtros['valor'];
        }
        if (($filtros['empresa_scope'] ?? self::SCOPE_TODAS) !== self::SCOPE_TODAS
            && (int) ($filtros['empresa_id'] ?? 0) > 0) {
            $params['empresa_id'] = (int) $filtros['empresa_id'];
        } else {
            $params['empresa_todas'] = 1;
        }
        if (! empty($filtros['estado'])) {
            $params['filtro_estado'] = $filtros['estado'];
        }
        if (! empty($filtros['tipo'])) {
            $params['filtro_tipo'] = $filtros['tipo'];
        }

        return $params;
    }

    /**
     * @param  Builder<\App\Models\Sueldos\Liquidacion_Sueldos>  $query
     */
    public static function aplicar(Builder $query, array $filtros): void
    {
        if ((int) ($filtros['empresa_id'] ?? 0) > 0) {
            $query->where('liquidacion_sueldos.empresa_id', (int) $filtros['empresa_id']);
        }
        if (trim((string) ($filtros['estado'] ?? '')) !== '') {
            $query->where('liquidacion_sueldos.estado', $filtros['estado']);
        }
        if (trim((string) ($filtros['tipo'] ?? '')) !== '') {
            $query->where('liquidacion_sueldos.tipo', $filtros['tipo']);
        }

        $valor = trim((string) ($filtros['valor'] ?? ''));
        if ($valor === '' && ($filtros['operador'] ?? '') !== 'vacio') {
            return;
        }

        $modo = $filtros['modo'] ?? self::MODO_TODOS;
        $operador = $filtros['operador'] ?? 'contiene';

        if ($modo === self::MODO_CAMPO) {
            self::aplicarEnCampo($query, $filtros['campo'] ?? self::CAMPO_DEFAULT, $operador, $valor);

            return;
        }

        self::aplicarBusquedaGlobal($query, $operador, $valor);
    }

    /**
     * @param  Builder<\App\Models\Sueldos\Liquidacion_Sueldos>  $query
     */
    private static function aplicarBusquedaGlobal(Builder $query, string $operador, string $valor): void
    {
        if ($operador === 'vacio') {
            $query->where(function ($q) {
                $q->whereNull('liquidacion_sueldos.descripcion')->orWhere('liquidacion_sueldos.descripcion', '');
            });

            return;
        }
        if ($valor === '') {
            return;
        }

        $id = filter_var($valor, FILTER_VALIDATE_INT);
        $like = '%'.self::escapeLike($valor).'%';

        $query->where(function ($q) use ($valor, $like, $id) {
            if ($id !== false) {
                $q->orWhere('liquidacion_sueldos.numero', (int) $id);
            }
            $q->orWhere('liquidacion_sueldos.descripcion', 'like', $like);
            $q->orWhere('liquidacion_sueldos.periodo', 'like', $like);
            CoincidenciaFlexibleTexto::aplicar(
                $q,
                'liquidacion_sueldos.descripcion',
                $valor,
                true,
                CoincidenciaFlexibleTexto::LONGITUD_MINIMA_DEFAULT
            );
        });
    }

    /**
     * @param  Builder<\App\Models\Sueldos\Liquidacion_Sueldos>  $query
     */
    private static function aplicarEnCampo(Builder $query, string $campoKey, string $operador, string $valor): void
    {
        $def = self::CAMPOS[$campoKey] ?? self::CAMPOS[self::CAMPO_DEFAULT];

        if ($def['type'] === 'entero') {
            self::aplicarEntero($query, (string) $def['column'], $operador, $valor);

            return;
        }

        self::aplicarTexto($query, (string) $def['column'], $operador, $valor);
    }

    /**
     * @param  Builder<\App\Models\Sueldos\Liquidacion_Sueldos>  $query
     */
    private static function aplicarTexto(Builder $query, string $column, string $operador, string $valor): void
    {
        if ($operador === 'vacio') {
            $query->where(function ($q) use ($column) {
                $q->whereNull($column)->orWhere($column, '');
            });

            return;
        }
        if ($valor === '') {
            return;
        }
        switch ($operador) {
            case 'empieza':
                $query->where($column, 'like', self::escapeLike($valor).'%');
                break;
            case 'termina':
                $query->where($column, 'like', '%'.self::escapeLike($valor));
                break;
            case 'igual':
                $query->where($column, '=', $valor);
                break;
            case 'distinto':
                $query->where($column, '!=', $valor);
                break;
            case 'contiene':
            default:
                $query->where(function ($q) use ($column, $valor) {
                    $q->where($column, 'like', '%'.self::escapeLike($valor).'%');
                    if (in_array($column, self::COLUMNAS_COINCIDENCIA_FLEXIBLE, true)) {
                        CoincidenciaFlexibleTexto::aplicar(
                            $q,
                            $column,
                            $valor,
                            false,
                            CoincidenciaFlexibleTexto::LONGITUD_MINIMA_DEFAULT
                        );
                    }
                });
                break;
        }
    }

    /**
     * @param  Builder<\App\Models\Sueldos\Liquidacion_Sueldos>  $query
     */
    private static function aplicarEntero(Builder $query, string $column, string $operador, string $valor): void
    {
        $id = filter_var($valor, FILTER_VALIDATE_INT);
        if ($id === false) {
            return;
        }
        $id = (int) $id;
        switch ($operador) {
            case 'mayor':
                $query->where($column, '>', $id);
                break;
            case 'menor':
                $query->where($column, '<', $id);
                break;
            case 'igual':
            default:
                $query->where($column, '=', $id);
                break;
        }
    }

    private static function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    private static function normalizarOperador(string $operador, string $campoKey): string
    {
        $type = self::CAMPOS[$campoKey]['type'] ?? 'texto';
        $permitidos = match ($type) {
            'entero' => array_keys(self::OPERADORES_ENTERO),
            default => array_keys(self::OPERADORES_TEXTO),
        };

        if (in_array($operador, $permitidos, true)) {
            return $operador;
        }

        return $permitidos[0] ?? 'contiene';
    }

    /**
     * @return array<string, string>
     */
    public static function operadoresParaCampo(string $campoKey): array
    {
        $type = self::CAMPOS[$campoKey]['type'] ?? 'texto';

        return match ($type) {
            'entero' => self::OPERADORES_ENTERO,
            default => self::OPERADORES_TEXTO,
        };
    }
}
