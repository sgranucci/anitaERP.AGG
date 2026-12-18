<?php

declare(strict_types=1);

namespace App\Support\Contable;

use App\Models\Stock\Recepcion_Proveedor;
use Illuminate\Support\Facades\DB;

/**
 * FKs de asiento que apuntan a la operación de un subsistema.
 * Esos asientos no deben revertirse ni borrarse desde el ABM de asientos:
 * el cambio corresponde al proceso origen (pago, I/E, remesa, etc.).
 * Incidente Crown 02/12/2026: edición del asiento OPA 6798 (+90.000) sin
 * tocar pago/CC → alerta de delta conjunto.
 *
 * La edición se puede apagar por instalación (configuracion_asiento_contable.
 * bloquear_edicion_origen_subsistema). En AGG queda inactiva: se corrige
 * cualquier asiento desde Contable, sin cambiar el monto total original
 * (AsientoMontoOriginalSubsistemaSupport). Revertir y borrar siguen bloqueados.
 *
 * Con el control activo, recepción y factura/comprobante de proveedor igual
 * se pueden corregir desde Contable (cuentas / centros).
 *
 * ordencompra_id es una referencia (también acompaña recepción o comprobante).
 * Un asiento contable puede quedar asociado a una OC anterior sin que la OC
 * lo haya generado: en ese caso se edita/revierte/borra desde Contable.
 */
final class AsientoOrigenProcesoSupport
{
    /** null = lee la configuración; true/false lo fijan los tests. */
    private static ?bool $controlEdicionForzado = null;

    /**
     * @var array<string, array{label: string, route: string|null, permiso: list<string>, bloquea?: bool, bloquea_editar?: bool}>
     */
    public const FKS = [
        'remesa_id' => [
            'label' => 'Remesa',
            'route' => 'editar_remesa',
            'permiso' => ['listar-remesa', 'editar-remesa'],
        ],
        'jornada_gastronomia_id' => [
            'label' => 'Cierre jornada gastronomía',
            'route' => 'waitry_cierre_jornada',
            'permiso' => ['listar-waitry-cierre-jornada-caja'],
        ],
        'rendicion_estacionamiento_caja_id' => [
            'label' => 'Rendición estacionamiento',
            'route' => 'editar_rendicionestacionamiento',
            'permiso' => ['listar-rendicion-estacionamiento-caja', 'editar-rendicion-estacionamiento-caja'],
        ],
        'transferencia_mercaderia_id' => [
            'label' => 'Transferencia mercadería',
            'route' => 'transferencia_mercaderia',
            'permiso' => ['crear-transferencia-mercaderia', 'listar-transferencias-pendientes'],
        ],
        'caja_movimiento_id' => [
            'label' => 'Movimiento de caja',
            'route' => 'editar_ingresoegreso',
            'permiso' => ['listar-ingresos-egresos-caja', 'editar-ingresos-egresos-caja'],
        ],
        'solicitudpago_id' => [
            'label' => 'Solicitud de pago',
            'route' => 'editar_solicitudpago',
            'permiso' => ['listar-solicitud-pago', 'editar-solicitud-pago'],
        ],
        'cobranza_id' => [
            'label' => 'Cobranza',
            'route' => 'editar_cobranza',
            'permiso' => ['listar-cobranza', 'editar-cobranza'],
        ],
        'pagoproveedor_id' => [
            'label' => 'Pago a proveedor',
            'route' => 'editar_pagoproveedor',
            'permiso' => ['listar-pagoproveedor', 'editar-pagoproveedor'],
        ],
        // AGG: se puede corregir el asiento desde Contable; no revertir/borrar acá.
        'recepcionproveedor_id' => [
            'label' => 'Recepción proveedor',
            'route' => 'editar_recepcion_proveedor',
            'permiso' => ['listar-recepcion-proveedor', 'editar-recepcion-proveedor'],
            'bloquea_editar' => false,
        ],
        'movimientostock_id' => [
            'label' => 'Movimiento de stock',
            'route' => 'editar_movimientostock',
            'permiso' => ['listar-movimientos-de-stock', 'editar-movimientos-de-stock'],
        ],
        'venta_id' => [
            'label' => 'Factura de venta',
            'route' => 'editar_factura',
            'permiso' => ['listar-factura', 'editar-factura'],
        ],
        // AGG: factura/comprobante de proveedor editable desde Contable.
        'comprobante_proveedor_id' => [
            'label' => 'Comprobante proveedor',
            'route' => 'editar_comprobante_proveedor',
            'permiso' => ['listar-comprobante-proveedor', 'editar-comprobante-proveedor'],
            'bloquea_editar' => false,
        ],
        // Referencia del asiento, no el proceso que lo genera. No bloquea revertir/borrar.
        'ordencompra_id' => [
            'label' => 'Orden de compra',
            'route' => 'editar_ordencompra',
            'permiso' => ['listar-ordencompra', 'editar-ordencompra'],
            'bloquea' => false,
        ],
        'compra_id' => [
            'label' => 'Compra',
            'route' => null,
            'permiso' => [],
        ],
    ];

    /**
     * @return list<string>
     */
    public static function columnasFk(): array
    {
        return array_keys(self::FKS);
    }

    /**
     * Rótulo del chip de origen. Una recepción de tipo devolución no se muestra como recepción.
     */
    public static function etiqueta(string $fk, int $id): string
    {
        $label = (string) (self::FKS[$fk]['label'] ?? $fk);
        if ($fk !== 'recepcionproveedor_id' || $id <= 0) {
            return $label;
        }

        $tipo = DB::table('recepcion_proveedor as d')
            ->leftJoin('recepcion_proveedor as o', 'o.id', '=', 'd.recepcion_referencia_id')
            ->where('d.id', $id)
            ->first([
                'd.tipo',
                'o.anita_tipo',
                'o.anita_letra',
                'o.anita_sucursal',
                'o.anita_nro',
                'o.numerorecepcion',
            ]);
        if ($tipo === null || strtoupper(trim((string) ($tipo->tipo ?? ''))) !== Recepcion_Proveedor::TIPO_DEVOLUCION) {
            return $label;
        }
        $nro = (int) ($tipo->anita_nro ?: $tipo->numerorecepcion);
        if ($nro <= 0) {
            return 'Devolución proveedor';
        }
        $comprobanteTipo = trim((string) ($tipo->anita_tipo ?? ''));
        $comprobanteTipo = $comprobanteTipo !== '' ? $comprobanteTipo : 'COM';
        $letra = trim((string) ($tipo->anita_letra ?? ''));
        $letra = $letra !== '' ? $letra : 'X';
        $sucursal = (int) ($tipo->anita_sucursal ?? 0);

        return 'Devolución del '.$comprobanteTipo.' '.$letra.sprintf('%04d', $sucursal).'-'.sprintf('%08d', $nro);
    }

    /**
     * @param  object|array<string, mixed>  $asiento
     */
    public static function tieneOrigenProceso(object|array $asiento): bool
    {
        return self::fksOrigenProceso($asiento) !== [];
    }

    /**
     * True si alguna FK de proceso impide editar desde el ABM de asientos.
     * Si el control está inactivo, ningún origen bloquea la edición.
     * Con el control activo, recepción y comprobante proveedor igual se editan.
     *
     * @param  object|array<string, mixed>  $asiento
     */
    public static function bloqueaEdicion(object|array $asiento): bool
    {
        if (self::fksQueBloqueanEdicion($asiento) === []) {
            return false;
        }

        return self::controlEdicionSubsistemaActivo();
    }

    /**
     * @internal tests
     */
    public static function forzarControlEdicionSubsistema(?bool $activo): void
    {
        self::$controlEdicionForzado = $activo;
    }

    /**
     * True: el ABM no deja modificar asientos nacidos en un subsistema.
     * Sin aplicación o sin la columna, el control sigue activo.
     */
    public static function controlEdicionSubsistemaActivo(): bool
    {
        if (self::$controlEdicionForzado !== null) {
            return self::$controlEdicionForzado;
        }

        try {
            if (! function_exists('app') || app() === null) {
                return true;
            }
        } catch (\Throwable) {
            return true;
        }

        try {
            return \App\Models\Contable\Configuracion_AsientoContable::bloqueaEdicionOrigenSubsistema();
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * FKs con id, incluidas las de referencia (orden de compra).
     *
     * @param  object|array<string, mixed>  $asiento
     * @return array<string, int> fk => id
     */
    public static function fksActivas(object|array $asiento): array
    {
        $out = [];
        foreach (self::columnasFk() as $fk) {
            $id = (int) (is_array($asiento) ? ($asiento[$fk] ?? 0) : ($asiento->{$fk} ?? 0));
            if ($id > 0) {
                $out[$fk] = $id;
            }
        }

        return $out;
    }

    /**
     * FKs del proceso que generó el asiento. La orden de compra no entra:
     * es referencia de un asiento contable o acompañante de recepción/CP.
     *
     * @param  object|array<string, mixed>  $asiento
     * @return array<string, int> fk => id
     */
    public static function fksOrigenProceso(object|array $asiento): array
    {
        $out = [];
        foreach (self::fksActivas($asiento) as $fk => $id) {
            if ((self::FKS[$fk]['bloquea'] ?? true) === false) {
                continue;
            }
            $out[$fk] = $id;
        }

        return $out;
    }

    /**
     * Subconjunto de fksOrigenProceso que también bloquean editar desde Contable.
     *
     * @param  object|array<string, mixed>  $asiento
     * @return array<string, int> fk => id
     */
    public static function fksQueBloqueanEdicion(object|array $asiento): array
    {
        $out = [];
        foreach (self::fksOrigenProceso($asiento) as $fk => $id) {
            if ((self::FKS[$fk]['bloquea_editar'] ?? true) === false) {
                continue;
            }
            $out[$fk] = $id;
        }

        return $out;
    }

    /**
     * @param  object|array<string, mixed>  $asiento
     */
    public static function mensajeBloqueo(object|array $asiento, string $accion = 'revertir'): string
    {
        $accion = strtolower(trim($accion));
        $esEdicion = in_array($accion, ['editar', 'modificar', 'actualizar'], true);
        if ($esEdicion && ! self::controlEdicionSubsistemaActivo()) {
            return '';
        }
        $activas = $esEdicion
            ? self::fksQueBloqueanEdicion($asiento)
            : self::fksOrigenProceso($asiento);
        if ($activas === []) {
            return '';
        }

        $etiquetas = [];
        foreach ($activas as $fk => $id) {
            $etiquetas[] = self::etiqueta($fk, $id).' #'.$id;
        }

        $lista = implode(', ', $etiquetas);
        if ($esEdicion) {
            return 'No se puede editar este asiento desde Contable porque está asociado a: '.$lista
                .'. Abrí la operación de origen (pago, I/E, factura, etc.) y hacé el cambio ahí.';
        }

        return 'No se puede '.$accion.' este asiento desde Contable porque está asociado a: '.$lista
            .'. Debe '.$accion.'lo desde la operación del subsistema que lo generó.';
    }

    /**
     * Enlaces al comprobante origen (solo con permiso y ruta existentes).
     *
     * @param  object|array<string, mixed>  $asiento
     * @return list<array{fk: string, id: int, label: string, url: ?string}>
     */
    public static function enlacesOrigen(object|array $asiento): array
    {
        $out = [];
        foreach (self::fksOrigenProceso($asiento) as $fk => $id) {
            $meta = self::FKS[$fk] ?? null;
            if ($meta === null) {
                continue;
            }
            $puede = false;
            foreach ($meta['permiso'] as $slug) {
                if (function_exists('can') && can($slug, false)) {
                    $puede = true;
                    break;
                }
            }
            $url = null;
            if ($puede && ! empty($meta['route']) && \Illuminate\Support\Facades\Route::has($meta['route'])) {
                $params = ['id' => $id, 'origen' => 'modal_consulta'];
                if (! in_array($fk, ['caja_movimiento_id', 'cobranza_id'], true)) {
                    $params['vista'] = 'consulta';
                }
                $url = route($meta['route'], $params);
            }
            $out[] = [
                'fk' => $fk,
                'id' => $id,
                'label' => self::etiqueta($fk, $id).' #'.$id,
                'url' => $url,
            ];
        }

        return $out;
    }

    /**
     * Quita FKs de proceso al copiar un asiento (el copia queda como asiento manual).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function limpiarFksOrigenEnPayload(array $data): array
    {
        foreach (self::columnasFk() as $fk) {
            $data[$fk] = null;
        }

        return $data;
    }
}
