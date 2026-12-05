<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Support\Listado\ListadoCortesSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoQbeSupport;
use Illuminate\Support\Facades\Schema;

final class CompensacionListadoColumnas
{
    public const RECURSO = 'caja.compensacion';

    public const GRUPO = 'compensacion';

    /** @var array<string, string> */
    public const GRUPOS = [self::GRUPO => 'Compensación'];

    /** @var array<string, array<string, mixed>> */
    public const COLUMNAS = [
        'id' => ['label' => 'ID', 'default' => true, 'export' => true, 'filterable' => true, 'type' => 'entero', 'source' => 'compensacion.id', 'attr' => 'id', 'group' => self::GRUPO, 'ancho' => 70],
        'numero' => ['label' => 'Número', 'default' => true, 'export' => true, 'filterable' => true, 'type' => 'entero', 'source' => 'compensacion.numero', 'attr' => 'numero', 'group' => self::GRUPO, 'ancho' => 105],
        'fecha' => ['label' => 'Fecha', 'default' => true, 'export' => true, 'filterable' => true, 'type' => 'fecha', 'source' => 'compensacion.fecha', 'attr' => 'fecha', 'group' => self::GRUPO, 'ancho' => 95],
        'empresa' => ['label' => 'Empresa', 'default' => true, 'export' => true, 'filterable' => true, 'type' => 'texto', 'source' => 'empresa.nombre', 'attr' => 'nombreempresa', 'group' => self::GRUPO, 'ancho' => 125],
        'cliente' => ['label' => 'Cliente', 'default' => true, 'export' => true, 'filterable' => true, 'type' => 'texto', 'source' => 'cliente.nombre', 'attr' => 'nombrecliente', 'group' => self::GRUPO, 'ancho' => 190],
        'proveedor' => ['label' => 'Proveedor', 'default' => true, 'export' => true, 'filterable' => true, 'type' => 'texto', 'source' => 'proveedor.nombre', 'attr' => 'nombreproveedor', 'group' => self::GRUPO, 'ancho' => 190],
        'importe' => ['label' => 'Importe', 'default' => true, 'export' => true, 'filterable' => true, 'type' => 'decimal', 'source' => 'compensacion.importe_compensado', 'attr' => 'importe_compensado', 'group' => self::GRUPO, 'ancho' => 110, 'alinea' => 'derecha'],
        'moneda' => ['label' => 'Moneda', 'default' => true, 'export' => true, 'filterable' => true, 'type' => 'texto', 'source' => 'moneda.abreviatura', 'attr' => 'abreviaturamoneda', 'group' => self::GRUPO, 'ancho' => 80],
        'modo_asiento' => ['label' => 'Modo asiento', 'default' => true, 'export' => true, 'filterable' => true, 'type' => 'texto', 'source' => 'compensacion.modo_asiento', 'attr' => 'modo_asiento', 'group' => self::GRUPO, 'ancho' => 105],
        'estado' => ['label' => 'Estado', 'default' => true, 'export' => true, 'filterable' => true, 'type' => 'texto', 'source' => 'compensacion.estado', 'attr' => 'estado', 'group' => self::GRUPO, 'ancho' => 105],
        'anita_estado' => ['label' => 'Estado Anita', 'default' => false, 'export' => true, 'filterable' => true, 'type' => 'texto', 'source' => 'compensacion.anita_estado', 'attr' => 'anita_estado', 'group' => self::GRUPO, 'ancho' => 105],
        'usuario' => ['label' => 'Usuario', 'default' => false, 'export' => true, 'filterable' => true, 'type' => 'texto', 'source' => 'usuario.nombre', 'attr' => 'nombreusuario', 'group' => self::GRUPO, 'ancho' => 130],
        'created_at' => ['label' => 'Fecha de alta', 'default' => false, 'export' => true, 'filterable' => true, 'type' => 'fecha', 'source' => 'compensacion.created_at', 'attr' => 'created_at', 'group' => self::GRUPO, 'ancho' => 120],
        'updated_at' => ['label' => 'Última modificación', 'default' => false, 'export' => true, 'filterable' => true, 'type' => 'fecha', 'source' => 'compensacion.updated_at', 'attr' => 'updated_at', 'group' => self::GRUPO, 'ancho' => 130],
    ];

    public static function catalogoActivo(): array
    {
        $catalogo = self::COLUMNAS;
        if (! Schema::hasColumn('compensacion', 'anita_estado')) {
            unset($catalogo['anita_estado']);
        }

        return $catalogo;
    }

    /** @return list<string> */
    public static function defaultsVisibles(): array
    {
        return array_keys(array_filter(self::catalogoActivo(), static fn (array $meta): bool => ! empty($meta['default'])));
    }

    /** @return array<string, array{label: string, type: string, column: string, group: string}> */
    public static function camposFiltrables(): array
    {
        $out = [];
        foreach (self::catalogoActivo() as $key => $meta) {
            if (empty($meta['filterable']) || empty($meta['source'])) {
                continue;
            }
            $out[$key] = [
                'label' => (string) $meta['label'],
                'type' => (string) $meta['type'],
                'column' => (string) $meta['source'],
                'group' => self::GRUPO,
            ];
        }

        return $out;
    }

    public static function camposOrdenables(): array
    {
        return array_filter(
            self::camposFiltrables(),
            static fn (array $meta): bool => ListadoOrdenamientoSupport::esColumnaSqlSegura($meta['column'])
        );
    }

    public static function valorCelda(object $fila, string $key): string
    {
        return match ($key) {
            'numero' => 'CMP '.str_pad((string) ($fila->numero ?? ''), 8, '0', STR_PAD_LEFT),
            'fecha', 'created_at', 'updated_at' => ListadoQbeSupport::formatearFecha($fila->{$key} ?? null),
            'cliente' => trim(($fila->codigocliente ?? '').' — '.($fila->nombrecliente ?? ''), " \t\n\r\0\x0B—"),
            'proveedor' => trim(($fila->codigoproveedor ?? '').' — '.($fila->nombreproveedor ?? ''), " \t\n\r\0\x0B—"),
            'importe' => number_format((float) ($fila->importe_compensado ?? 0), 2, ',', '.'),
            'empresa' => (string) ($fila->nombreempresa ?? ''),
            'moneda' => (string) ($fila->abreviaturamoneda ?? ''),
            'usuario' => (string) ($fila->nombreusuario ?? ''),
            default => (string) ($fila->{$key} ?? ''),
        };
    }

    public static function sqlAgrupacion(string $key): ?array
    {
        return ListadoCortesSupport::sqlAgrupacionDefault($key, self::catalogoActivo()[$key] ?? []);
    }
}
