<?php

namespace App\Support\Contable;

use App\Models\Contable\Centrocosto;
use App\Support\Database\SqlDialectSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Controles del ABM de centros de costo: código único y baja solo sin uso.
 * Anita identifica el centro por código, así que un duplicado en el ERP pisa
 * o borra el registro del otro centro.
 */
final class CentrocostoIntegridadSupport
{
    private const MAX_USOS_EN_MENSAJE = 5;

    /** Saldos acumulados: una fila en cero es resto de un movimiento que ya no existe. */
    private const COLUMNAS_SALDO = [
        'cuentacontable_saldo_mes' => ['debe', 'haber', 'debe_local', 'haber_local', 'monto', 'monto_local'],
        'cuentacontable_saldo_cierre' => ['monto_acumulado', 'monto_local_acumulado'],
    ];

    /** El orden define qué usos se nombran primero. */
    private const ETIQUETAS = [
        'asiento_movimiento' => 'movimientos contables',
        'cuentacontable_centrocosto' => 'cuentas contables habilitadas',
        'cuentacontable_saldo_mes' => 'saldos mensuales',
        'cuentacontable_saldo_cierre' => 'saldos de cierre',
        'comprobante_proveedor_concepto' => 'conceptos de comprobantes de proveedor',
        'comprobante_proveedor_debe_gasto' => 'gastos de comprobantes de proveedor',
        'ordencompra' => 'órdenes de compra',
        'ordencompra_articulo' => 'renglones de órdenes de compra',
        'requisicion' => 'requisiciones',
        'requisicion_articulo' => 'renglones de requisiciones',
        'recepcion_proveedor' => 'recepciones de proveedor',
        'recepcion_proveedor_articulo' => 'renglones de recepciones de proveedor',
        'solicitudpago' => 'solicitudes de pago',
        'solicitudpago_cuenta' => 'cuentas de solicitudes de pago',
        'proveedor' => 'proveedores',
        'usuario' => 'usuarios',
        'rol' => 'roles',
        'empleado_sueldos' => 'empleados',
        'bien_uso' => 'bienes de uso',
        'movimientostock' => 'movimientos de stock',
        'tipotransaccion_compra_centrocosto' => 'tipos de transacción de compra',
        'concepto_venta_cuentacontable' => 'conceptos de venta',
        'reporte_contable_ccosto' => 'reportes contables',
        'reporte_contable_conjunto_ccosto' => 'conjuntos de reportes contables',
    ];

    /** Anita guarda el código como número: «0200» y «200» son el mismo centro. */
    public static function normalizarCodigo(mixed $codigo): string
    {
        $codigo = trim((string) $codigo);
        if ($codigo !== '' && ctype_digit($codigo)) {
            return ltrim($codigo, '0') ?: '0';
        }

        return mb_strtoupper($codigo);
    }

    /**
     * @param  iterable<object>  $centros  filas con id, codigo, nombre
     */
    public static function buscarDuplicado(iterable $centros, mixed $codigo, ?int $excluirId = null): ?object
    {
        $buscado = self::normalizarCodigo($codigo);
        if ($buscado === '') {
            return null;
        }

        foreach ($centros as $centro) {
            if ($excluirId !== null && (int) $centro->id === $excluirId) {
                continue;
            }
            if (self::normalizarCodigo($centro->codigo ?? '') === $buscado) {
                return $centro;
            }
        }

        return null;
    }

    public static function duplicado(mixed $codigo, ?int $excluirId = null): ?Centrocosto
    {
        if (self::normalizarCodigo($codigo) === '') {
            return null;
        }

        return self::buscarDuplicado(
            Centrocosto::query()->orderBy('id')->get(['id', 'codigo', 'nombre']),
            $codigo,
            $excluirId,
        );
    }

    /**
     * Al editar sin cambiar el código no se controla: un duplicado histórico
     * tiene que poder seguir editándose para corregirlo.
     */
    public static function mensajeCodigoDuplicado(mixed $codigo, ?int $id = null): ?string
    {
        if ($id !== null && $id > 0) {
            $actual = Centrocosto::query()->whereKey($id)->value('codigo');
            if ($actual !== null && self::normalizarCodigo($actual) === self::normalizarCodigo($codigo)) {
                return null;
            }
        }

        $otro = self::duplicado($codigo, $id ?: null);
        if ($otro === null) {
            return null;
        }

        return 'El código '.trim((string) $codigo).' ya lo usa el centro de costo «'.trim((string) $otro->nombre).'».';
    }

    /**
     * @return array<string, int> tabla => cantidad de filas que usan el centro
     */
    public static function usos(int $centrocostoId): array
    {
        $usos = [];
        foreach (SqlDialectSupport::columnasQueReferencian('centrocosto', '%centrocosto%_id') as $ref) {
            $query = DB::table($ref['tabla'])->where($ref['columna'], $centrocostoId);

            $saldos = array_values(array_filter(
                self::COLUMNAS_SALDO[$ref['tabla']] ?? [],
                fn (string $col) => Schema::hasColumn($ref['tabla'], $col),
            ));
            if ($saldos !== []) {
                $query->where(function ($q) use ($saldos) {
                    foreach ($saldos as $col) {
                        $q->orWhere($col, '<>', 0);
                    }
                });
            }

            $cantidad = $query->count();
            if ($cantidad > 0) {
                $usos[$ref['tabla']] = ($usos[$ref['tabla']] ?? 0) + $cantidad;
            }
        }

        return $usos;
    }

    public static function mensajeBloqueoBaja(int $centrocostoId): ?string
    {
        return self::mensajeUsos(self::usos($centrocostoId));
    }

    /**
     * @param  array<string, int>  $usos
     */
    public static function mensajeUsos(array $usos): ?string
    {
        $usos = array_filter($usos, fn ($n) => $n > 0);
        if ($usos === []) {
            return null;
        }

        $ordenados = array_intersect_key(array_replace(self::ETIQUETAS, $usos), $usos);
        $partes = [];
        foreach (array_slice($ordenados, 0, self::MAX_USOS_EN_MENSAJE, true) as $tabla => $cantidad) {
            $partes[] = (self::ETIQUETAS[$tabla] ?? str_replace('_', ' ', (string) $tabla))
                .' ('.number_format((int) $cantidad, 0, ',', '.').')';
        }
        $resto = count($ordenados) - self::MAX_USOS_EN_MENSAJE;
        if ($resto > 0) {
            $partes[] = $resto.' más';
        }

        return 'No se puede eliminar el centro de costo porque está en uso en: '.implode(', ', $partes).'.';
    }
}
