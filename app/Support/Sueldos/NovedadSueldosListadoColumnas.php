<?php

declare(strict_types=1);

namespace App\Support\Sueldos;

use App\Support\Listado\ListadoCortesSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoQbeSupport;

/**
 * Catálogo único de columnas del workbench de novedades de liquidación
 * (pantalla, export, QBE, cortes y etiquetas).
 */
final class NovedadSueldosListadoColumnas
{
    public const RECURSO = 'sueldos.novedad';

    /** @var list<array{key: string, column: string, label: string}> */
    public const MEDIDAS = [
        ['key' => 'valor1', 'column' => 'novedad_sueldos.valor1', 'label' => 'Valor 1'],
        ['key' => 'valor2', 'column' => 'novedad_sueldos.valor2', 'label' => 'Valor 2'],
    ];

    public const GRUPO_CORRIDA = 'corrida';

    public const GRUPO_EMPLEADO = 'empleado';

    public const GRUPO_NOVEDAD = 'novedad';

    public const GRUPO_VIGENCIA = 'vigencia';

    /** @var array<string, string> */
    public const GRUPOS = [
        self::GRUPO_CORRIDA => 'Corrida',
        self::GRUPO_EMPLEADO => 'Empleado',
        self::GRUPO_NOVEDAD => 'Novedad',
        self::GRUPO_VIGENCIA => 'Vigencia / control',
    ];

    /**
     * @var array<string, array<string, mixed>>
     */
    public const COLUMNAS = [
        'corrida' => [
            'label' => 'Corrida',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'entero',
            'source' => 'liquidacion_sueldos.numero',
            'attr' => 'liquidacion_numero',
            'group' => self::GRUPO_CORRIDA,
            'ancho' => 80,
        ],
        'periodo' => [
            'label' => 'Período',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'entero',
            'source' => 'novedad_sueldos.periodo',
            'attr' => 'periodo',
            'group' => self::GRUPO_CORRIDA,
            'ancho' => 90,
        ],
        'empresa' => [
            'label' => 'Empresa',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'empresa.nombre',
            'attr' => 'nombreempresa',
            'group' => self::GRUPO_CORRIDA,
            'ancho' => 160,
        ],
        'legajo' => [
            'label' => 'Legajo',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'entero',
            'source' => 'empleado_sueldos.legajo',
            'attr' => 'empleado_legajo',
            'group' => self::GRUPO_EMPLEADO,
            'ancho' => 80,
        ],
        'empleado' => [
            'label' => 'Empleado',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'empleado_sueldos.nombre',
            'attr' => 'empleado_nombre',
            'group' => self::GRUPO_EMPLEADO,
            'ancho' => 220,
        ],
        'concepto' => [
            'label' => 'Concepto',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'concepto_sueldos.descripcion',
            'attr' => 'concepto_descripcion',
            'group' => self::GRUPO_NOVEDAD,
            'ancho' => 240,
        ],
        'valor1' => [
            'label' => 'Valor 1',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'decimal',
            'source' => 'novedad_sueldos.valor1',
            'attr' => 'valor1',
            'group' => self::GRUPO_NOVEDAD,
            'ancho' => 110,
            'alinea' => 'derecha',
        ],
        'valor2' => [
            'label' => 'Valor 2',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'decimal',
            'source' => 'novedad_sueldos.valor2',
            'attr' => 'valor2',
            'group' => self::GRUPO_NOVEDAD,
            'ancho' => 110,
            'alinea' => 'derecha',
        ],
        'estado' => [
            'label' => 'Estado',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'novedad_sueldos.estado',
            'attr' => 'estado',
            'group' => self::GRUPO_NOVEDAD,
            'ancho' => 100,
        ],
        'situacion' => [
            'label' => 'Situación',
            'default' => true,
            'export' => true,
            'filterable' => false,
            'type' => 'texto',
            'source' => '',
            'attr' => 'situacion',
            'group' => self::GRUPO_NOVEDAD,
            'ancho' => 170,
        ],
        'vigencia' => [
            'label' => 'Vigencia',
            'default' => true,
            'export' => true,
            'filterable' => false,
            'type' => 'texto',
            'source' => '',
            'attr' => 'vigencia',
            'group' => self::GRUPO_VIGENCIA,
            'ancho' => 180,
        ],
        'origen' => [
            'label' => 'Origen',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'novedad_sueldos.origen',
            'attr' => 'origen',
            'group' => self::GRUPO_NOVEDAD,
            'ancho' => 140,
        ],
        'id' => [
            'label' => 'ID',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'entero',
            'source' => 'novedad_sueldos.id',
            'attr' => 'id',
            'group' => self::GRUPO_VIGENCIA,
            'ancho' => 64,
        ],
        'concepto_codigo' => [
            'label' => 'Cód. concepto',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'entero',
            'source' => 'concepto_sueldos.codigo',
            'attr' => 'concepto_maestro_codigo',
            'group' => self::GRUPO_NOVEDAD,
            'ancho' => 90,
        ],
        'fecha_desde' => [
            'label' => 'Vigente desde',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'fecha',
            'source' => 'novedad_sueldos.fecha_desde',
            'attr' => 'fecha_desde',
            'group' => self::GRUPO_VIGENCIA,
            'ancho' => 100,
        ],
        'fecha_hasta' => [
            'label' => 'Vigente hasta',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'fecha',
            'source' => 'novedad_sueldos.fecha_hasta',
            'attr' => 'fecha_hasta',
            'group' => self::GRUPO_VIGENCIA,
            'ancho' => 100,
        ],
        'fecha_vto' => [
            'label' => 'Vencimiento',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'fecha',
            'source' => 'novedad_sueldos.fecha_vto',
            'attr' => 'fecha_vto',
            'group' => self::GRUPO_VIGENCIA,
            'ancho' => 100,
        ],
        'nro_interno' => [
            'label' => 'Nro. interno',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'entero',
            'source' => 'novedad_sueldos.nro_interno',
            'attr' => 'nro_interno',
            'group' => self::GRUPO_NOVEDAD,
            'ancho' => 80,
        ],
        'observacion' => [
            'label' => 'Observación',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'novedad_sueldos.observacion',
            'attr' => 'observacion',
            'group' => self::GRUPO_NOVEDAD,
            'ancho' => 220,
        ],
    ];

    /**
     * @return list<string>
     */
    public static function defaultsVisibles(): array
    {
        $keys = [];
        foreach (self::catalogoActivo() as $key => $meta) {
            if (! empty($meta['default'])) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function catalogoActivo(): array
    {
        return self::COLUMNAS;
    }

    /**
     * @param  list<string>|null  $solicitadas
     * @return list<string>
     */
    public static function normalizarVisibles(?array $solicitadas): array
    {
        $permitidas = array_keys(self::catalogoActivo());
        if ($solicitadas === null || $solicitadas === []) {
            return self::defaultsVisibles();
        }

        $keys = [];
        foreach ($solicitadas as $key) {
            $key = (string) $key;
            if (in_array($key, $permitidas, true) && ! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        if ($keys === []) {
            return self::defaultsVisibles();
        }

        $grillaAnterior = [
            'corrida', 'periodo', 'empresa', 'legajo', 'empleado', 'concepto',
            'valor1', 'valor2', 'estado', 'vigencia', 'origen',
        ];
        if ($keys === $grillaAnterior) {
            return self::defaultsVisibles();
        }

        return $keys;
    }

    /**
     * @return array<string, array{label: string, type: string, column: string, group?: string}>
     */
    public static function camposFiltrables(): array
    {
        $out = [];
        foreach (self::catalogoActivo() as $key => $meta) {
            if (empty($meta['filterable']) || (string) ($meta['source'] ?? '') === '') {
                continue;
            }
            $out[$key] = [
                'label' => $meta['label'],
                'type' => $meta['type'],
                'column' => $meta['source'],
                'group' => $meta['group'],
            ];
        }

        return $out;
    }

    /**
     * @return array<string, array{label: string, type: string, column: string}>
     */
    public static function camposOrdenables(): array
    {
        $out = [];
        foreach (self::catalogoActivo() as $key => $meta) {
            $column = (string) ($meta['source'] ?? '');
            if ($column === '' || ! ListadoOrdenamientoSupport::esColumnaSqlSegura($column)) {
                continue;
            }
            $out[$key] = [
                'label' => $meta['label'],
                'type' => $meta['type'] ?? 'texto',
                'column' => $column,
            ];
        }

        return $out;
    }

    public static function valorCelda(object $data, string $key): string
    {
        $meta = self::catalogoActivo()[$key] ?? null;
        if ($meta === null) {
            return '';
        }

        switch ($key) {
            case 'estado':
                return NovedadSueldosCatalogo::etiquetaEstado(self::texto($data->estado ?? null));
            case 'situacion':
                return NovedadSueldosCatalogo::etiquetaSituacion($data);
            case 'origen':
                return NovedadSueldosCatalogo::etiquetaOrigen(self::texto($data->origen ?? null));
            case 'concepto':
                return self::textoConcepto($data);
            case 'concepto_codigo':
                return self::codigoConcepto($data);
            case 'vigencia':
                return self::textoVigencia($data);
        }

        $attr = (string) ($meta['attr'] ?? $key);
        $valor = $data->{$attr} ?? '';
        $type = (string) ($meta['type'] ?? 'texto');
        if ($type === 'fecha') {
            return self::fecha($valor);
        }
        if ($type === 'decimal') {
            if ($valor === null || $valor === '') {
                return '';
            }

            return number_format((float) $valor, 2, ',', '.');
        }

        return is_bool($valor) ? ($valor ? '1' : '0') : (string) $valor;
    }

    /**
     * @return array{select: list<string>, groupBy: list<string>}|null
     */
    public static function sqlAgrupacion(string $key): ?array
    {
        if ($key === 'concepto') {
            return [
                'select' => [
                    'concepto_sueldos.codigo as concepto_maestro_codigo',
                    'concepto_sueldos.descripcion as concepto_descripcion',
                ],
                'groupBy' => ['concepto_sueldos.codigo', 'concepto_sueldos.descripcion'],
            ];
        }

        return ListadoCortesSupport::sqlAgrupacionDefault(
            $key,
            self::catalogoActivo()[$key] ?? []
        );
    }

    public static function esNumerica(string $key): bool
    {
        return (self::catalogoActivo()[$key]['type'] ?? '') === 'decimal';
    }

    private static function textoConcepto(object $data): string
    {
        $codigo = self::codigoConcepto($data);
        $descripcion = trim(self::texto($data->concepto_descripcion ?? null));
        if ($codigo === '') {
            return $descripcion;
        }
        if ($descripcion === '') {
            return $codigo;
        }

        return $codigo.' — '.$descripcion;
    }

    private static function codigoConcepto(object $data): string
    {
        $codigo = trim(self::texto($data->concepto_maestro_codigo ?? null));
        if ($codigo === '' || $codigo === '0') {
            $codigo = trim(self::texto($data->concepto_codigo ?? null));
        }

        return $codigo === '0' ? '' : $codigo;
    }

    private static function textoVigencia(object $data): string
    {
        $desde = self::fecha($data->fecha_desde ?? null);
        if ($desde === '') {
            return 'one-shot';
        }
        $hasta = self::fecha($data->fecha_hasta ?? null);

        return $desde.' — '.($hasta !== '' ? $hasta : '∞');
    }

    private static function fecha(mixed $valor): string
    {
        if ($valor instanceof \DateTimeInterface) {
            return $valor->format('d/m/Y');
        }

        return ListadoQbeSupport::formatearFecha($valor);
    }

    private static function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
