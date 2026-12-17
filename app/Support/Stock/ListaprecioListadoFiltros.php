<?php

namespace App\Support\Stock;

use App\Support\Listado\CoincidenciaFlexibleTexto;
use App\Support\Listado\FiltrosListadoRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ListaprecioListadoFiltros
{
    public const MODO_TODOS = 'todos';

    public const MODO_CAMPO = 'campo';

    /** @var array<string, array{column: string, type: string, label: string}> */
    public const CAMPOS = [
        'id' => ['column' => 'listaprecio.id', 'type' => 'entero', 'label' => 'ID'],
        'nombre' => ['column' => 'listaprecio.nombre', 'type' => 'texto', 'label' => 'Nombre'],
        'formula' => ['column' => 'listaprecio.formula', 'type' => 'texto', 'label' => 'Fórmula'],
        'codigo' => ['column' => 'listaprecio.codigo', 'type' => 'texto', 'label' => 'Código'],
        'incluyeimpuesto' => ['column' => 'listaprecio.incluyeimpuesto', 'type' => 'texto', 'label' => 'Incluye impuesto'],
    ];

    /** @var list<string> */
    private const COLUMNAS_FLEXIBLES = [
        'listaprecio.nombre',
        'listaprecio.formula',
        'listaprecio.codigo',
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

        $campo = (string) $request->input('filtro_campo', 'nombre');
        if (! isset(self::CAMPOS[$campo])) {
            $campo = 'nombre';
        }

        $operador = (string) $request->input('filtro_operador', 'contiene');
        if ($busquedaRapida) {
            $modo = self::MODO_TODOS;
            $operador = 'contiene';
        }
        $operador = self::normalizarOperador($operador, $modo === self::MODO_CAMPO ? $campo : 'nombre');

        return [
            'modo' => $modo,
            'campo' => $campo,
            'operador' => $operador,
            'valor' => $valor,
            'valor_hasta' => trim((string) $request->input('filtro_valor_hasta', '')),
            'busqueda' => $valor,
            'busqueda_rapida' => $busquedaRapida,
        ];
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

        return false;
    }

    public static function filtrosVacios(): array
    {
        return [
            'modo' => self::MODO_TODOS,
            'campo' => 'nombre',
            'operador' => 'contiene',
            'valor' => '',
            'valor_hasta' => '',
            'busqueda' => '',
        ];
    }

    public static function paraQueryString(array $filtros): array
    {
        $params = [];
        if (($filtros['modo'] ?? self::MODO_TODOS) !== self::MODO_TODOS) {
            $params['filtro_modo'] = $filtros['modo'];
        }
        if (($filtros['modo'] ?? '') === self::MODO_CAMPO) {
            $params['filtro_campo'] = $filtros['campo'] ?? 'nombre';
            $params['filtro_operador'] = $filtros['operador'] ?? 'contiene';
        } elseif (($filtros['operador'] ?? 'contiene') !== 'contiene') {
            $params['filtro_operador'] = $filtros['operador'];
        }
        if (! empty($filtros['valor'])) {
            $params['filtro_valor'] = $filtros['valor'];
        }

        return $params;
    }

    public static function aplicar(Builder $query, array $filtros): void
    {
        if (! self::tieneCriteriosAplicados($filtros) && trim((string) ($filtros['valor'] ?? '')) === '') {
            return;
        }

        $valor = trim((string) ($filtros['valor'] ?? ''));
        $operador = (string) ($filtros['operador'] ?? 'contiene');
        if ($valor === '' && $operador !== 'vacio') {
            return;
        }

        if (($filtros['modo'] ?? self::MODO_TODOS) === self::MODO_CAMPO) {
            self::aplicarEnCampo($query, (string) ($filtros['campo'] ?? 'nombre'), $operador, $valor);

            return;
        }

        self::aplicarBusquedaGlobal($query, $operador, $valor);
    }

    /** @return array<string, string> */
    public static function operadoresParaCampo(string $campoKey): array
    {
        $type = self::CAMPOS[$campoKey]['type'] ?? 'texto';

        return $type === 'entero' ? self::OPERADORES_ENTERO : self::OPERADORES_TEXTO;
    }

    private static function aplicarBusquedaGlobal(Builder $query, string $operador, string $valor): void
    {
        if ($operador === 'vacio') {
            $query->where(function ($q) {
                foreach (self::COLUMNAS_FLEXIBLES as $col) {
                    $q->where(function ($w) use ($col) {
                        $w->whereNull($col)->orWhere($col, '');
                    });
                }
            });

            return;
        }

        $like = self::patronLike($operador, $valor);
        $id = filter_var($valor, FILTER_VALIDATE_INT);
        $query->where(function ($q) use ($valor, $like, $id, $operador) {
            if ($id !== false) {
                $q->orWhere('listaprecio.id', (int) $id);
            }
            foreach (self::COLUMNAS_FLEXIBLES as $col) {
                $q->orWhere($col, 'like', $like);
                if ($operador === 'contiene') {
                    CoincidenciaFlexibleTexto::aplicar(
                        $q,
                        $col,
                        $valor,
                        true,
                        CoincidenciaFlexibleTexto::LONGITUD_MINIMA_DEFAULT
                    );
                }
            }
            $marca = mb_strtoupper($valor);
            if ($marca === 'S' || $marca === 'SI' || $marca === 'SÍ') {
                $q->orWhere('listaprecio.incluyeimpuesto', '1');
            }
            if ($marca === 'N' || $marca === 'NO') {
                $q->orWhere('listaprecio.incluyeimpuesto', '2');
            }
        });
    }

    private static function aplicarEnCampo(Builder $query, string $campoKey, string $operador, string $valor): void
    {
        $def = self::CAMPOS[$campoKey] ?? self::CAMPOS['nombre'];
        $column = (string) $def['column'];
        if (($def['type'] ?? '') === 'entero') {
            if (! preg_match('/^-?\d+$/', trim($valor))) {
                return;
            }
            $numero = (int) $valor;
            match ($operador) {
                'mayor' => $query->where($column, '>', $numero),
                'menor' => $query->where($column, '<', $numero),
                default => $query->where($column, '=', $numero),
            };

            return;
        }

        if ($campoKey === 'incluyeimpuesto') {
            $marca = mb_strtoupper($valor);
            if (in_array($marca, ['S', 'SI', 'SÍ', '1'], true)) {
                $query->where($column, '1');

                return;
            }
            if (in_array($marca, ['N', 'NO', '2'], true)) {
                $query->where($column, '2');

                return;
            }
        }

        if ($operador === 'vacio') {
            $query->where(function ($q) use ($column) {
                $q->whereNull($column)->orWhere($column, '');
            });

            return;
        }
        if ($valor === '') {
            return;
        }

        match ($operador) {
            'empieza' => $query->where($column, 'like', self::escapeLike($valor).'%'),
            'termina' => $query->where($column, 'like', '%'.self::escapeLike($valor)),
            'igual' => $query->where($column, '=', $valor),
            'distinto' => $query->where($column, '!=', $valor),
            default => $query->where(function ($q) use ($column, $valor) {
                $q->where($column, 'like', '%'.self::escapeLike($valor).'%');
                if (in_array($column, self::COLUMNAS_FLEXIBLES, true)) {
                    CoincidenciaFlexibleTexto::aplicar(
                        $q,
                        $column,
                        $valor,
                        false,
                        CoincidenciaFlexibleTexto::LONGITUD_MINIMA_DEFAULT
                    );
                }
            }),
        };
    }

    private static function patronLike(string $operador, string $valor): string
    {
        $v = self::escapeLike($valor);

        return match ($operador) {
            'empieza' => $v.'%',
            'termina' => '%'.$v,
            'igual' => $v,
            default => '%'.$v.'%',
        };
    }

    private static function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    private static function normalizarOperador(string $operador, string $campoKey): string
    {
        $permitidos = array_keys(self::operadoresParaCampo($campoKey));

        return in_array($operador, $permitidos, true) ? $operador : ($permitidos[0] ?? 'contiene');
    }
}
