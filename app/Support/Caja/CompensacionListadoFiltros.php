<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Models\Caja\Compensacion;
use App\Support\Listado\FiltrosListadoRequest;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoQbeSupport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class CompensacionListadoFiltros
{
    public const MODO_TODOS = 'todos';

    public const MODO_QBE = 'qbe';

    /** @var array<string, string> */
    public const OPERADORES_TEXTO = [
        'contiene' => 'Contiene',
        'no_contiene' => 'No contiene',
        'empieza' => 'Empieza con',
        'termina' => 'Termina con',
        'igual' => 'Es igual a',
        'distinto' => 'Distinto de',
        'mayor' => 'Mayor (A–Z)',
        'mayor_igual' => 'Mayor o igual (A–Z)',
        'menor' => 'Menor (A–Z)',
        'menor_igual' => 'Menor o igual (A–Z)',
        'entre' => 'Entre (A–Z)',
        'vacio' => 'Está vacío',
    ];

    /** @var array<string, string> */
    public const OPERADORES_ENTERO = [
        'igual' => 'Es igual a',
        'distinto' => 'Distinto de',
        'mayor' => 'Mayor que',
        'mayor_igual' => 'Mayor o igual',
        'menor' => 'Menor que',
        'menor_igual' => 'Menor o igual',
        'entre' => 'Entre',
        'vacio' => 'Está vacío',
    ];

    public const OPERADORES_ENTERO_QBE = self::OPERADORES_ENTERO;

    public const OPERADORES_FECHA = ListadoQbeSupport::OPERADORES_FECHA;

    public const OPERADORES_DECIMAL = ListadoQbeSupport::OPERADORES_DECIMAL;

    /** @var array<string, string> */
    public const OPERADORES_BOOLEANO = ['igual' => 'Es', 'vacio' => 'Sin dato'];

    /** @return array<string, array{column: string, type: string, label: string}> */
    public static function campos(): array
    {
        return CompensacionListadoColumnas::camposFiltrables();
    }

    public static function camposQbeDisponibles(): array
    {
        return self::campos();
    }

    public static function camposOrdenables(): array
    {
        return CompensacionListadoColumnas::camposOrdenables();
    }

    public static function resolverDesdeRequest(Request $request, ?string $busquedaRuta = null): array
    {
        $estado = trim((string) $request->input('filtro_estado', $request->input('estado', '')));
        if ($estado === 'TODOS' || ! in_array($estado, self::estados(), true)) {
            $estado = '';
        }
        $empresaId = (int) $request->input('empresa_id', 0);
        $empresaTodas = $request->boolean('empresa_todas') || $empresaId <= 0;
        if (FiltrosListadoRequest::solicitudLimpiaFiltros($request)) {
            return array_merge(self::filtrosVacios(), [
                'empresa_id' => null,
                'empresa_scope' => 'todas',
                'estado' => '',
                '_limpiar' => true,
            ]);
        }

        $valor = FiltrosListadoRequest::valorBusqueda($request, $busquedaRuta);
        $qbe = ListadoQbeSupport::resolverDesdeRequest(
            $request,
            self::campos(),
            static fn (string $op, string $campo): string => self::normalizarOperador($op, $campo)
        );

        return [
            'modo' => ListadoQbeSupport::tieneCriterios($qbe) ? self::MODO_QBE : self::MODO_TODOS,
            'valor' => $valor,
            'busqueda' => $valor,
            'empresa_id' => $empresaTodas ? null : $empresaId,
            'empresa_scope' => $empresaTodas ? 'todas' : 'una',
            'estado' => $estado,
            'qbe' => $qbe,
            'sort' => ListadoOrdenamientoSupport::resolverDesdeRequest($request, self::camposOrdenables()),
            'agrupar' => ListadoAgrupacionSupport::resolverDesdeRequest($request, self::camposOrdenables()),
        ];
    }

    public static function filtrosVacios(): array
    {
        return [
            'modo' => self::MODO_TODOS,
            'valor' => '',
            'busqueda' => '',
            'empresa_id' => null,
            'empresa_scope' => 'todas',
            'estado' => '',
            'qbe' => ListadoQbeSupport::vacio(),
            'sort' => [],
            'agrupar' => [],
        ];
    }

    public static function tieneCriteriosTexto(array $filtros): bool
    {
        return trim((string) ($filtros['valor'] ?? '')) !== ''
            || ListadoQbeSupport::tieneCriterios((array) ($filtros['qbe'] ?? []));
    }

    public static function tieneCriteriosAplicados(array $filtros): bool
    {
        return self::tieneCriteriosTexto($filtros)
            || trim((string) ($filtros['estado'] ?? '')) !== ''
            || ! empty($filtros['empresa_id']);
    }

    public static function paraQueryString(array $filtros): array
    {
        $params = [];
        if (trim((string) ($filtros['valor'] ?? '')) !== '') {
            $params['filtro_valor'] = (string) $filtros['valor'];
        }
        if (ListadoQbeSupport::tieneCriterios((array) ($filtros['qbe'] ?? []))) {
            $params['filtro_modo'] = self::MODO_QBE;
            $params = array_merge($params, ListadoQbeSupport::paraQueryString((array) $filtros['qbe']));
        }
        if (($filtros['empresa_scope'] ?? 'todas') === 'todas') {
            $params['empresa_todas'] = 1;
        } elseif (! empty($filtros['empresa_id'])) {
            $params['empresa_id'] = (int) $filtros['empresa_id'];
        }
        if (trim((string) ($filtros['estado'] ?? '')) !== '') {
            $params['filtro_estado'] = (string) $filtros['estado'];
        }

        return array_merge(
            $params,
            ListadoOrdenamientoSupport::paraQueryString((array) ($filtros['sort'] ?? [])),
            ListadoAgrupacionSupport::paraQueryString((array) ($filtros['agrupar'] ?? []))
        );
    }

    public static function fusionarDesdeVista(array $base, array $desdeVista): array
    {
        $externos = [
            'empresa_id' => $base['empresa_id'] ?? null,
            'empresa_scope' => $base['empresa_scope'] ?? 'todas',
            'estado' => $base['estado'] ?? '',
        ];
        $ordenVista = ListadoOrdenamientoSupport::normalizar($desdeVista['orden'] ?? $desdeVista['sort'] ?? [], self::camposOrdenables());
        $ordenBase = ListadoOrdenamientoSupport::normalizar($base['sort'] ?? [], self::camposOrdenables());
        $grupoVista = ListadoAgrupacionSupport::normalizar($desdeVista['agrupar'] ?? [], self::camposOrdenables());
        $grupoBase = ListadoAgrupacionSupport::normalizar($base['agrupar'] ?? [], self::camposOrdenables());
        $qbeExplicito = ! empty($base['_qbe_explicito']);
        unset($base['_qbe_explicito'], $base['_limpiar']);

        if ($qbeExplicito || self::tieneCriteriosTexto($base)) {
            $base['sort'] = $ordenBase !== [] ? $ordenBase : $ordenVista;
            $base['agrupar'] = $grupoBase !== [] ? $grupoBase : $grupoVista;

            return array_merge($base, $externos);
        }

        $qbe = ListadoQbeSupport::normalizar(
            $desdeVista['qbe'] ?? [],
            self::campos(),
            static fn (string $op, string $campo): string => self::normalizarOperador($op, $campo)
        );

        return array_merge($base, $externos, [
            'modo' => ListadoQbeSupport::tieneCriterios($qbe) ? self::MODO_QBE : self::MODO_TODOS,
            'valor' => (string) ($desdeVista['valor'] ?? ''),
            'busqueda' => (string) ($desdeVista['valor'] ?? ''),
            'qbe' => $qbe,
            'sort' => $ordenBase !== [] ? $ordenBase : $ordenVista,
            'agrupar' => $grupoBase !== [] ? $grupoBase : $grupoVista,
        ]);
    }

    public static function aplicar(Builder $query, array $filtros): void
    {
        if (! empty($filtros['empresa_id'])) {
            $query->where('compensacion.empresa_id', (int) $filtros['empresa_id']);
        }
        if (trim((string) ($filtros['estado'] ?? '')) !== '') {
            $query->where('compensacion.estado', (string) $filtros['estado']);
        }

        $valor = trim((string) ($filtros['valor'] ?? ''));
        if ($valor !== '') {
            $like = '%'.self::escapeLike($valor).'%';
            $query->where(function (Builder $q) use ($valor, $like): void {
                if (ctype_digit($valor)) {
                    $q->orWhere('compensacion.id', (int) $valor)
                        ->orWhere('compensacion.numero', (int) $valor);
                }
                $columnas = ['empresa.nombre', 'cliente.codigo', 'cliente.nombre', 'proveedor.codigo', 'proveedor.nombre', 'moneda.abreviatura', 'compensacion.modo_asiento', 'compensacion.estado', 'usuario.nombre'];
                if (isset(self::campos()['anita_estado'])) {
                    $columnas[] = 'compensacion.anita_estado';
                }
                foreach ($columnas as $columna) {
                    $q->orWhere($columna, 'like', $like);
                }
            });
        }

        ListadoQbeSupport::aplicar($query, (array) ($filtros['qbe'] ?? []), static function (Builder $q, array $criterio, string $boolean = 'and'): void {
            $aplicar = static function (Builder $inner) use ($criterio): void {
                self::aplicarCriterio($inner, $criterio);
            };
            if ($boolean === ListadoQbeSupport::LOGIC_OR) {
                $q->orWhere($aplicar);
            } else {
                $q->where($aplicar);
            }
        });

        ListadoOrdenamientoSupport::aplicar(
            $query,
            (array) ($filtros['sort'] ?? []),
            self::camposOrdenables(),
            ['campo' => 'fecha', 'dir' => 'desc']
        );
        $query->orderByDesc('compensacion.id');
    }

    public static function normalizarOperador(string $op, string $campo): string
    {
        $tipo = self::campos()[$campo]['type'] ?? 'texto';
        $validos = match ($tipo) {
            'fecha' => array_keys(self::OPERADORES_FECHA),
            'decimal' => array_keys(self::OPERADORES_DECIMAL),
            'entero' => array_keys(self::OPERADORES_ENTERO),
            default => array_keys(self::OPERADORES_TEXTO),
        };
        $default = $tipo === 'fecha' ? 'entre' : ($tipo === 'texto' ? 'contiene' : 'igual');

        return in_array($op, $validos, true) ? $op : $default;
    }

    /** @return list<string> */
    public static function estados(): array
    {
        return [
            Compensacion::ESTADO_BORRADOR,
            Compensacion::ESTADO_A_APROBAR,
            Compensacion::ESTADO_POSTEADA,
            Compensacion::ESTADO_REVERTIDA,
            Compensacion::ESTADO_ANULADA,
        ];
    }

    private static function aplicarCriterio(Builder $query, array $criterio): void
    {
        $campo = (string) ($criterio['campo'] ?? '');
        $meta = self::campos()[$campo] ?? null;
        if ($meta === null) {
            return;
        }
        $columna = $meta['column'];
        $op = self::normalizarOperador((string) ($criterio['op'] ?? ''), $campo);
        $valor = trim((string) ($criterio['valor'] ?? ''));
        $hasta = trim((string) ($criterio['valor_hasta'] ?? ''));
        if ($meta['type'] === 'fecha') {
            ListadoQbeSupport::aplicarFecha($query, $columna, $op, $valor, $hasta);

            return;
        }
        if ($meta['type'] === 'decimal') {
            ListadoQbeSupport::aplicarDecimal($query, $columna, $op, $valor, $hasta);

            return;
        }
        if ($meta['type'] === 'entero') {
            self::aplicarNumero($query, $columna, $op, $valor, $hasta);

            return;
        }
        self::aplicarTexto($query, $columna, $op, $valor, $hasta);
    }

    private static function aplicarNumero(Builder $query, string $columna, string $op, string $valor, string $hasta): void
    {
        if ($op === 'vacio') {
            $query->whereNull($columna);

            return;
        }
        if (! is_numeric($valor)) {
            return;
        }
        if ($op === 'entre') {
            $query->where($columna, '>=', (float) $valor);
            if (is_numeric($hasta)) {
                $query->where($columna, '<=', (float) $hasta);
            }

            return;
        }
        $sqlOp = ['distinto' => '!=', 'mayor' => '>', 'mayor_igual' => '>=', 'menor' => '<', 'menor_igual' => '<='][$op] ?? '=';
        $query->where($columna, $sqlOp, (float) $valor);
    }

    private static function aplicarTexto(Builder $query, string $columna, string $op, string $valor, string $hasta): void
    {
        if ($op === 'vacio') {
            $query->where(function (Builder $q) use ($columna): void {
                $q->whereNull($columna)->orWhere($columna, '');
            });

            return;
        }
        if ($op === 'entre') {
            if ($valor !== '') {
                $query->where($columna, '>=', $valor);
            }
            if ($hasta !== '') {
                $query->where($columna, '<=', $hasta);
            }

            return;
        }
        if ($valor === '') {
            return;
        }
        $escaped = self::escapeLike($valor);
        match ($op) {
            'no_contiene' => $query->where($columna, 'not like', '%'.$escaped.'%'),
            'empieza' => $query->where($columna, 'like', $escaped.'%'),
            'termina' => $query->where($columna, 'like', '%'.$escaped),
            'igual' => $query->where($columna, '=', $valor),
            'distinto' => $query->where($columna, '!=', $valor),
            'mayor' => $query->where($columna, '>', $valor),
            'mayor_igual' => $query->where($columna, '>=', $valor),
            'menor' => $query->where($columna, '<', $valor),
            'menor_igual' => $query->where($columna, '<=', $valor),
            default => $query->where($columna, 'like', '%'.$escaped.'%'),
        };
    }

    private static function escapeLike(string $valor): string
    {
        return addcslashes($valor, '%_\\');
    }
}
