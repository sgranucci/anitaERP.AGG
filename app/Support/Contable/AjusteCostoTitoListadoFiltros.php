<?php

declare(strict_types=1);

namespace App\Support\Contable;

use App\Support\Listado\CoincidenciaFlexibleTexto;
use App\Support\Listado\FiltrosListadoRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class AjusteCostoTitoListadoFiltros
{
    public const MODO_TODOS = 'todos';

    public const MODO_CAMPO = 'campo';

    /** @var array<string, array{column: string, type: string, label: string}> */
    public const CAMPOS = [
        'id' => ['column' => 'ajuste_costo_tito.id', 'type' => 'entero', 'label' => 'ID'],
        'fecha' => ['column' => 'ajuste_costo_tito.fecha', 'type' => 'fecha', 'label' => 'Fecha'],
        'sku' => ['column' => 'articulo.sku', 'type' => 'texto', 'label' => 'SKU'],
        'articulo' => ['column' => 'articulo.descripcion', 'type' => 'texto', 'label' => 'Artículo'],
        'estado' => ['column' => 'ajuste_costo_tito.estado', 'type' => 'texto', 'label' => 'Estado'],
        'observacion' => ['column' => 'ajuste_costo_tito.observacion', 'type' => 'texto', 'label' => 'Observación'],
        'empresa' => ['column' => 'empresa.nombre', 'type' => 'texto', 'label' => 'Empresa'],
    ];

    /** @var list<string> */
    private const COLUMNAS_COINCIDENCIA_FLEXIBLE = [
        'articulo.sku',
        'articulo.descripcion',
        'ajuste_costo_tito.observacion',
        'empresa.nombre',
    ];

    /** @var array<string, string> */
    public const OPERADORES_TEXTO = [
        'contiene' => 'Contiene (en cualquier parte)',
        'empieza' => 'Empieza con',
        'termina' => 'Termina con',
        'igual' => 'Igual a',
    ];

    /** @var array<string, string> */
    public const OPERADORES_ENTERO = [
        'igual' => 'Igual a',
        'mayor' => 'Mayor que',
        'menor' => 'Menor que',
    ];

    public static function filtrosVacios(): array
    {
        return [
            'modo' => self::MODO_TODOS,
            'campo' => '',
            'operador' => 'contiene',
            'valor' => '',
            'empresa_id' => null,
            'estado' => '',
            'fecha_desde' => '',
            'fecha_hasta' => '',
        ];
    }

    public static function resolverDesdeRequest(Request $request, ?string $busquedaRuta = null): array
    {
        if (FiltrosListadoRequest::solicitudLimpiaFiltros($request)) {
            return self::filtrosVacios();
        }

        $valor = FiltrosListadoRequest::valorBusqueda($request, $busquedaRuta);
        $modo = (string) $request->input('filtro_modo', self::MODO_TODOS);
        if (! in_array($modo, [self::MODO_TODOS, self::MODO_CAMPO], true)) {
            $modo = self::MODO_TODOS;
        }
        $campo = (string) $request->input('filtro_campo', '');
        $operador = (string) $request->input('filtro_operador', 'contiene');
        $empresaId = (int) $request->input('empresa_id', 0);
        $estado = strtoupper(trim((string) $request->input('filtro_estado', '')));
        $fechaDesde = trim((string) $request->input('fecha_desde', ''));
        $fechaHasta = trim((string) $request->input('fecha_hasta', ''));

        return [
            'modo' => $modo,
            'campo' => $campo,
            'operador' => $operador,
            'valor' => $valor,
            'empresa_id' => $empresaId > 0 ? $empresaId : null,
            'estado' => $estado,
            'fecha_desde' => $fechaDesde,
            'fecha_hasta' => $fechaHasta,
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function tieneCriteriosAplicados(array $filtros): bool
    {
        if (trim((string) ($filtros['valor'] ?? '')) !== '') {
            return true;
        }
        if ((int) ($filtros['empresa_id'] ?? 0) > 0) {
            return true;
        }
        if (trim((string) ($filtros['estado'] ?? '')) !== '') {
            return true;
        }
        if (trim((string) ($filtros['fecha_desde'] ?? '')) !== '') {
            return true;
        }
        if (trim((string) ($filtros['fecha_hasta'] ?? '')) !== '') {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public static function paraQueryString(array $filtros): array
    {
        $out = [];
        if (trim((string) ($filtros['valor'] ?? '')) !== '') {
            $out['filtro_valor'] = $filtros['valor'];
            $out['filtro_modo'] = $filtros['modo'] ?? self::MODO_TODOS;
            if (($filtros['modo'] ?? '') === self::MODO_CAMPO) {
                $out['filtro_campo'] = $filtros['campo'] ?? '';
                $out['filtro_operador'] = $filtros['operador'] ?? 'contiene';
            }
        }
        if ((int) ($filtros['empresa_id'] ?? 0) > 0) {
            $out['empresa_id'] = (int) $filtros['empresa_id'];
        }
        if (trim((string) ($filtros['estado'] ?? '')) !== '') {
            $out['filtro_estado'] = $filtros['estado'];
        }
        if (trim((string) ($filtros['fecha_desde'] ?? '')) !== '') {
            $out['fecha_desde'] = $filtros['fecha_desde'];
        }
        if (trim((string) ($filtros['fecha_hasta'] ?? '')) !== '') {
            $out['fecha_hasta'] = $filtros['fecha_hasta'];
        }

        return $out;
    }

    /**
     * @param  Builder<\App\Models\Contable\AjusteCostoTito>  $query
     * @param  array<string, mixed>  $filtros
     */
    public static function aplicar(Builder $query, array $filtros): void
    {
        if ((int) ($filtros['empresa_id'] ?? 0) > 0) {
            $query->where('ajuste_costo_tito.empresa_id', (int) $filtros['empresa_id']);
        }
        $estado = trim((string) ($filtros['estado'] ?? ''));
        if ($estado !== '') {
            $query->where('ajuste_costo_tito.estado', $estado);
        }
        $desde = trim((string) ($filtros['fecha_desde'] ?? ''));
        if ($desde !== '') {
            $query->whereDate('ajuste_costo_tito.fecha', '>=', $desde);
        }
        $hasta = trim((string) ($filtros['fecha_hasta'] ?? ''));
        if ($hasta !== '') {
            $query->whereDate('ajuste_costo_tito.fecha', '<=', $hasta);
        }

        if (! self::tieneCriteriosAplicados($filtros) || trim((string) ($filtros['valor'] ?? '')) === '') {
            return;
        }

        $valor = trim((string) $filtros['valor']);
        $modo = $filtros['modo'] ?? self::MODO_TODOS;
        if ($modo === self::MODO_CAMPO) {
            $campo = (string) ($filtros['campo'] ?? '');
            $meta = self::CAMPOS[$campo] ?? null;
            if ($meta === null) {
                return;
            }
            self::aplicarCampo($query, $meta['column'], $meta['type'], (string) ($filtros['operador'] ?? 'contiene'), $valor);

            return;
        }

        $query->where(function (Builder $q) use ($valor) {
            foreach (self::CAMPOS as $meta) {
                if ($meta['type'] === 'texto') {
                    $q->orWhere(function (Builder $qq) use ($meta, $valor) {
                        self::aplicarCampo($qq, $meta['column'], 'texto', 'contiene', $valor);
                    });
                } elseif ($meta['type'] === 'entero' && ctype_digit($valor)) {
                    $q->orWhere($meta['column'], (int) $valor);
                }
            }
        });
    }

    /**
     * @param  Builder<\App\Models\Contable\AjusteCostoTito>  $query
     */
    private static function aplicarCampo(Builder $query, string $column, string $type, string $operador, string $valor): void
    {
        if ($type === 'entero') {
            if (! is_numeric($valor) && $operador !== 'vacio') {
                return;
            }
            $n = (int) $valor;
            match ($operador) {
                'mayor' => $query->where($column, '>', $n),
                'menor' => $query->where($column, '<', $n),
                default => $query->where($column, $n),
            };

            return;
        }

        if ($type === 'fecha') {
            $query->whereDate($column, $valor);

            return;
        }

        match ($operador) {
            'empieza' => $query->where($column, 'like', $valor.'%'),
            'termina' => $query->where($column, 'like', '%'.$valor),
            'igual' => $query->where($column, $valor),
            default => $query->where(function (Builder $q) use ($column, $valor) {
                $q->where($column, 'like', '%'.$valor.'%');
                if (in_array($column, self::COLUMNAS_COINCIDENCIA_FLEXIBLE, true)) {
                    CoincidenciaFlexibleTexto::aplicar($q, $column, $valor);
                }
            }),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function operadoresParaCampo(string $campo): array
    {
        $type = self::CAMPOS[$campo]['type'] ?? 'texto';

        return $type === 'entero' ? self::OPERADORES_ENTERO : self::OPERADORES_TEXTO;
    }
}
