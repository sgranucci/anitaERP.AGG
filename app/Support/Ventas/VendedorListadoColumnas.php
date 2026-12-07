<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Support\Listado\ListadoCortesSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoQbeSupport;

/**
 * Catálogo de columnas del workbench de vendedores (pantalla, export, QBE, cortes y etiquetas).
 * Sin importes: los cortes solo cuentan.
 */
final class VendedorListadoColumnas
{
    public const RECURSO = 'ventas.vendedor';

    public const TABLA = 'vendedor';

    /** @var list<array{key: string, column: string, label: string}> */
    public const MEDIDAS = [];

    public const GRUPO_DATOS = 'datos';

    public const GRUPO_COMISIONES = 'comisiones';

    public const GRUPO_CONTROL = 'control';

    /** @var array<string, string> */
    public const GRUPOS = [
        self::GRUPO_DATOS => 'Datos',
        self::GRUPO_COMISIONES => 'Comisiones',
        self::GRUPO_CONTROL => 'Control',
    ];

    /**
     * @var array<string, array<string, mixed>>
     */
    public const COLUMNAS = [
        'id' => [
            'label' => 'ID',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'entero',
            'source' => 'vendedor.id',
            'attr' => 'id',
            'group' => self::GRUPO_DATOS,
            'sticky' => true,
            'ancho' => 52,
        ],
        'nombre' => [
            'label' => 'Nombre',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'vendedor.nombre',
            'attr' => 'nombre',
            'group' => self::GRUPO_DATOS,
            'ancho' => 140,
        ],
        'comisionventa' => [
            'label' => 'Com. vta',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'decimal',
            'source' => 'vendedor.comisionventa',
            'attr' => 'comisionventa',
            'group' => self::GRUPO_COMISIONES,
            'ancho' => 68,
        ],
        'comisioncobranza' => [
            'label' => 'Com. cob.',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'decimal',
            'source' => 'vendedor.comisioncobranza',
            'attr' => 'comisioncobranza',
            'group' => self::GRUPO_COMISIONES,
            'ancho' => 68,
        ],
        'aplicasobre' => [
            'label' => 'Aplica',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'vendedor.aplicasobre',
            'attr' => 'aplicasobre',
            'group' => self::GRUPO_COMISIONES,
            'ancho' => 72,
        ],
        'email' => [
            'label' => 'Email',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'vendedor.email',
            'attr' => 'email',
            'group' => self::GRUPO_DATOS,
            'ancho' => 120,
        ],
        'empresa' => [
            'label' => 'Empresa',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'empresa.nombre',
            'attr' => 'nombreempresa',
            'group' => self::GRUPO_DATOS,
            'ancho' => 110,
        ],
        'legajo_id' => [
            'label' => 'Legajo',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'entero',
            'source' => 'vendedor.legajo_id',
            'attr' => 'legajo_id',
            'group' => self::GRUPO_DATOS,
            'ancho' => 56,
        ],
        'codigo' => [
            'label' => 'Cód.',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'vendedor.codigo',
            'attr' => 'codigo',
            'group' => self::GRUPO_CONTROL,
            'ancho' => 56,
        ],
        'estado' => [
            'label' => 'Estado',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'vendedor.estado',
            'attr' => 'estado',
            'group' => self::GRUPO_CONTROL,
            'ancho' => 88,
        ],
        // Sin columna SQL propia: se arma desde la relación vendedorasociados (no ordena ni agrupa).
        'asociados' => [
            'label' => 'Asociados',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => '',
            'attr' => 'asociados_texto',
            'group' => self::GRUPO_DATOS,
            'ancho' => 100,
        ],
        'fecha_alta' => [
            'label' => 'Fecha alta',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'fecha',
            'source' => 'vendedor.created_at',
            'attr' => 'created_at',
            'group' => self::GRUPO_CONTROL,
        ],
        'fecha_modificacion' => [
            'label' => 'Fecha modificación',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'fecha',
            'source' => 'vendedor.updated_at',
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
        $type = (string) ($meta['type'] ?? 'texto');

        switch ($key) {
            case 'empresa':
                return (string) ($data->nombreempresa ?? $data->empresas->nombre ?? '');
            case 'asociados':
                return self::textoAsociados($data);
        }

        $valor = $data->{$attr} ?? '';

        if ($type === 'fecha') {
            if ($valor instanceof \DateTimeInterface) {
                $valor = $valor->format('Y-m-d');
            }

            return ListadoQbeSupport::formatearFecha($valor);
        }

        // Comisiones (decimal): se muestran tal cual vienen de la base.
        return (string) $valor;
    }

    /**
     * @return array{select: list<string>, groupBy: list<string>}|null
     */
    public static function sqlAgrupacion(string $key): ?array
    {
        return ListadoCortesSupport::sqlAgrupacionDefault($key, self::COLUMNAS[$key] ?? []);
    }

    /**
     * Códigos de los vendedores asociados, separados por espacio.
     */
    private static function textoAsociados(object $data): string
    {
        $asociados = null;
        if ($data instanceof \Illuminate\Database\Eloquent\Model) {
            if ($data->relationLoaded('vendedorasociados')) {
                $asociados = $data->getRelation('vendedorasociados');
            }
        } elseif (isset($data->vendedorasociados)) {
            $asociados = $data->vendedorasociados;
        }

        if ($asociados instanceof \Illuminate\Support\Collection || is_array($asociados)) {
            $codigos = [];
            foreach ($asociados as $asociado) {
                $codigo = trim((string) ($asociado->vendedorasociados->codigo ?? ''));
                if ($codigo !== '') {
                    $codigos[] = $codigo;
                }
            }

            return implode(' ', $codigos);
        }

        return (string) ($data->asociados_texto ?? '');
    }
}
