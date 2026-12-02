<?php

declare(strict_types=1);

namespace App\Support\Compras;

use App\Models\Compras\Actividad_Arca_Retencion_Ganancia;
use App\Support\Listado\ListadoCortesSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoQbeSupport;

/**
 * Catálogo de columnas del workbench del mapeo actividad ARCA → retención de ganancias
 * (pantalla, export, QBE, cortes y etiquetas). Sin importes: los cortes solo cuentan.
 */
final class ActividadArcaRetencionGananciaListadoColumnas
{
    public const RECURSO = 'compras.actividad_arca_retencion_ganancia';

    public const TABLA = 'actividad_arca_retencion_ganancia';

    /** @var list<array{key: string, column: string, label: string}> */
    public const MEDIDAS = [];

    public const GRUPO_ACTIVIDAD = 'actividad';

    public const GRUPO_RETENCION = 'retencion';

    public const GRUPO_CONTROL = 'control';

    /** @var array<string, string> */
    public const GRUPOS = [
        self::GRUPO_ACTIVIDAD => 'Actividad',
        self::GRUPO_RETENCION => 'Retención',
        self::GRUPO_CONTROL => 'Control',
    ];

    // Etiquetas cortas de la grilla (el modelo trae las largas para el formulario).
    /** @var array<string, string> */
    public const TIPOS_PERSONA = [
        Actividad_Arca_Retencion_Ganancia::TIPO_AMBOS => 'Ambos',
        Actividad_Arca_Retencion_Ganancia::TIPO_HUMANA => 'Humana',
        Actividad_Arca_Retencion_Ganancia::TIPO_JURIDICA => 'Jurídica',
    ];

    /** @var array<string, string> */
    public const RETIENE = [
        Actividad_Arca_Retencion_Ganancia::RETIENE_SI => 'Sí',
        Actividad_Arca_Retencion_Ganancia::RETIENE_NO => 'No',
    ];

    /** @var array<string, string> */
    public const CONDICIONES = [
        Actividad_Arca_Retencion_Ganancia::CONDICION_INSCRIPTO => 'Inscripto',
        Actividad_Arca_Retencion_Ganancia::CONDICION_NO_INSCRIPTO => 'No inscripto',
    ];

    /** @var array<string, string> */
    public const ACCIONES = [
        Actividad_Arca_Retencion_Ganancia::ACCION_NORMAL => 'Normal',
        Actividad_Arca_Retencion_Ganancia::ACCION_ALTA_PENDIENTE => 'Alta pendiente',
    ];

    /**
     * @var array<string, array<string, mixed>>
     */
    public const COLUMNAS = [
        'actividad_id' => [
            'label' => 'Id ARCA',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'entero',
            'source' => 'actividad_arca_retencion_ganancia.actividad_id',
            'attr' => 'actividad_id',
            'group' => self::GRUPO_ACTIVIDAD,
            'sticky' => true,
            'ancho' => 90,
        ],
        'nombre' => [
            'label' => 'Actividad',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'actividad_arca_retencion_ganancia.nombre',
            'attr' => 'nombre',
            'group' => self::GRUPO_ACTIVIDAD,
            'ancho' => 320,
        ],
        'tipo_persona' => [
            'label' => 'Tipo persona',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'actividad_arca_retencion_ganancia.tipo_persona',
            'attr' => 'tipo_persona',
            'group' => self::GRUPO_ACTIVIDAD,
            'ancho' => 90,
        ],
        'retiene' => [
            'label' => 'Retiene',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'actividad_arca_retencion_ganancia.retiene',
            'attr' => 'retiene',
            'group' => self::GRUPO_RETENCION,
            'ancho' => 70,
        ],
        'condicion_ganancia' => [
            'label' => 'Condición',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'actividad_arca_retencion_ganancia.condicion_ganancia',
            'attr' => 'condicion_ganancia',
            'group' => self::GRUPO_RETENCION,
            'ancho' => 100,
        ],
        'retencion_codigo' => [
            'label' => 'Cód. retención',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'retencionganancia.codigo',
            'attr' => 'codigoretencion',
            'group' => self::GRUPO_RETENCION,
            'ancho' => 95,
        ],
        'retencion_nombre' => [
            'label' => 'Retención',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'retencionganancia.nombre',
            'attr' => 'nombreretencion',
            'group' => self::GRUPO_RETENCION,
            'ancho' => 220,
        ],
        'accion' => [
            'label' => 'Acción',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'actividad_arca_retencion_ganancia.accion',
            'attr' => 'accion',
            'group' => self::GRUPO_CONTROL,
            'ancho' => 150,
        ],
        'activo' => [
            'label' => 'Activo',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'booleano',
            'source' => 'actividad_arca_retencion_ganancia.activo',
            'attr' => 'activo',
            'group' => self::GRUPO_CONTROL,
            'ancho' => 64,
        ],
        'observacion' => [
            'label' => 'Observación',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'actividad_arca_retencion_ganancia.observacion',
            'attr' => 'observacion',
            'group' => self::GRUPO_CONTROL,
            'ancho' => 240,
        ],
        'id' => [
            'label' => 'ID',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'entero',
            'source' => 'actividad_arca_retencion_ganancia.id',
            'attr' => 'id',
            'group' => self::GRUPO_CONTROL,
        ],
        'fecha_alta' => [
            'label' => 'Fecha alta',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'fecha',
            'source' => 'actividad_arca_retencion_ganancia.created_at',
            'attr' => 'created_at',
            'group' => self::GRUPO_CONTROL,
        ],
        'fecha_modificacion' => [
            'label' => 'Fecha modificación',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'fecha',
            'source' => 'actividad_arca_retencion_ganancia.updated_at',
            'attr' => 'updated_at',
            'group' => self::GRUPO_CONTROL,
        ],
    ];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function catalogoActivo(): array
    {
        return self::COLUMNAS;
    }

    /**
     * @return list<array{key: string, column: string, label: string}>
     */
    public static function medidasActivas(): array
    {
        return self::MEDIDAS;
    }

    /**
     * @return list<string>
     */
    public static function defaultsVisibles(): array
    {
        $keys = [];
        foreach (self::COLUMNAS as $key => $meta) {
            if (! empty($meta['default'])) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * @param  list<string>|null  $solicitadas
     * @return list<string>
     */
    public static function normalizarVisibles(?array $solicitadas): array
    {
        if ($solicitadas === null || $solicitadas === []) {
            return self::defaultsVisibles();
        }

        $keys = [];
        foreach ($solicitadas as $key) {
            $key = (string) $key;
            if (isset(self::COLUMNAS[$key]) && ! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys === [] ? self::defaultsVisibles() : $keys;
    }

    /**
     * @return array<string, array{label: string, type: string, column: string, group?: string}>
     */
    public static function camposFiltrables(): array
    {
        $out = [];
        foreach (self::COLUMNAS as $key => $meta) {
            if (empty($meta['filterable'])) {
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
        foreach (self::COLUMNAS as $key => $meta) {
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
        $meta = self::COLUMNAS[$key] ?? null;
        if ($meta === null) {
            return '';
        }

        $attr = (string) ($meta['attr'] ?? $key);
        $valor = $data->{$attr} ?? '';
        $type = (string) ($meta['type'] ?? 'texto');

        switch ($key) {
            case 'tipo_persona':
                $codigo = (string) $valor;

                return self::TIPOS_PERSONA[$codigo] ?? $codigo;
            case 'retiene':
                $codigo = strtoupper((string) $valor);

                return self::RETIENE[$codigo] ?? (string) $valor;
            case 'condicion_ganancia':
                $codigo = strtoupper((string) $valor);

                return self::CONDICIONES[$codigo] ?? (string) $valor;
            case 'accion':
                $codigo = (string) $valor;

                return self::ACCIONES[$codigo] ?? $codigo;
        }

        if ($type === 'booleano') {
            if ($valor === null || $valor === '') {
                return '';
            }

            return ((bool) $valor) ? 'Sí' : 'No';
        }
        if ($type === 'fecha') {
            if ($valor instanceof \DateTimeInterface) {
                $valor = $valor->format('Y-m-d');
            }

            return ListadoQbeSupport::formatearFecha($valor);
        }

        return (string) $valor;
    }

    /**
     * @return array{select: list<string>, groupBy: list<string>}|null
     */
    public static function sqlAgrupacion(string $key): ?array
    {
        return ListadoCortesSupport::sqlAgrupacionDefault($key, self::COLUMNAS[$key] ?? []);
    }
}
