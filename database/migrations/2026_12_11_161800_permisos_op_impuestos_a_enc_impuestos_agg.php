<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * AGG: Enc-impuestos queda con los permisos y menús que tenía Op-impuestos
 * y le faltaban (compras, pagos, requisiciones, importaciones, centros de
 * costo, plan de cuentas, SICORE/IIBB, CAEA y tablas de ventas).
 * No quita lo que Enc-impuestos ya tenía de más.
 * Los de asiento ya se asignaron en 2026_12_11_161500.
 */
return new class extends Migration
{
    private const ROL = 'Enc-impuestos';

    /** @var list<string> */
    private const PERMISOS = [
        'actualiza-arbol-solicitudes-de-pago',
        'actualizar-centro-costo',
        'actualizar-concepto-de-orden-de-venta',
        'actualizar-formas-de-pago',
        'actualizar-importacion',
        'actualizar-importacion-gasto-tipo',
        'actualizar-puntos-de-venta',
        'actualizar-requisicion',
        'actualizar-tipo-suspension-proveedor',
        'actualizar-tipos-transacciones',
        'borrar-centro-costo',
        'borrar-concepto-de-orden-de-venta',
        'borrar-formas-de-pago',
        'borrar-proveedor',
        'borrar-puntos-de-venta',
        'borrar-tipo-suspension-proveedor',
        'borrar-tipos-transacciones',
        'cerrar-costos-importacion',
        'consulta-arbol-solicitudes-de-pago',
        'crear-centro-costo',
        'crear-concepto-de-orden-de-venta',
        'crear-formas-de-pago',
        'crear-importacion',
        'crear-importacion-gasto-tipo',
        'crear-puntos-de-venta',
        'crear-requisicion',
        'crear-tipo-suspension-proveedor',
        'crear-tipos-transacciones',
        'editar-centro-costo',
        'editar-comprobante-proveedor',
        'editar-concepto-de-orden-de-venta',
        'editar-cuentas-contables',
        'editar-formas-de-pago',
        'editar-importacion',
        'editar-importacion-gasto-tipo',
        'editar-ordencompra',
        'editar-puntos-de-venta',
        'editar-requisicion',
        'editar-tipo-suspension-proveedor',
        'editar-tipos-transacciones',
        'eliminar-importacion',
        'eliminar-importacion-gasto-tipo',
        'informar-arca-caea',
        'listar-arca-caea',
        'listar-centro-costo',
        'listar-comprobante-proveedor',
        'listar-concepto-de-orden-de-venta',
        'listar-cuentas-contables',
        'listar-formas-de-pago',
        'listar-importacion',
        'listar-importacion-gasto-tipo',
        'listar-ordencompra',
        'listar-pagoproveedor',
        'listar-puntos-de-venta',
        'listar-requisicion',
        'listar-tipo-suspension-proveedor',
        'listar-tipos-transacciones',
        'nacionalizar-importacion',
        'solicitar-arca-caea',
        'solicitar-arca-caea-manual',
        'usuario-requisicion-resto',
        'ver-arca-caea',
    ];

    /**
     * Menús que Op-impuestos ve y Enc-impuestos no.
     * Tablas Contable no tiene url propia: se resuelve por nombre.
     *
     * @var list<string>
     */
    private const MENU_URLS = [
        'contable/centrocosto',
        'compras/requisicion',
        'compras/ordencompra',
        'compras/comprobante-proveedor',
        'ventas/gastronomia/ventas-articulos-reporte',
        'contable/sicore-config',
        'compras/pagoproveedor',
        'contable/ingresos-brutos-config',
        'compras/importacion',
        'compras/importacion-gasto-tipo',
    ];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esAgg()) {
            return;
        }

        $rolId = $this->rolId();
        if ($rolId <= 0) {
            return;
        }

        foreach (self::PERMISOS as $slug) {
            $permisoId = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
            if ($permisoId <= 0) {
                continue;
            }
            if (! DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
                DB::table('permiso_rol')->insert([
                    'permiso_id' => $permisoId,
                    'rol_id' => $rolId,
                ]);
            }
        }

        foreach (self::MENU_URLS as $url) {
            $this->asignarMenu($this->menuIdPorUrl($url), $rolId);
        }
        $this->asignarMenu($this->menuTablasContableId(), $rolId);

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esAgg()) {
            return;
        }

        $rolId = $this->rolId();
        if ($rolId <= 0) {
            return;
        }

        $permisoIds = DB::table('permiso')->whereIn('slug', self::PERMISOS)->pluck('id');
        if ($permisoIds->isNotEmpty()) {
            DB::table('permiso_rol')->where('rol_id', $rolId)->whereIn('permiso_id', $permisoIds)->delete();
        }

        foreach (self::MENU_URLS as $url) {
            $menuId = $this->menuIdPorUrl($url);
            if ($menuId > 0) {
                DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->delete();
            }
        }
        $tablasId = $this->menuTablasContableId();
        if ($tablasId > 0) {
            DB::table('menu_rol')->where('menu_id', $tablasId)->where('rol_id', $rolId)->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function rolId(): int
    {
        return (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
    }

    private function asignarMenu(int $menuId, int $rolId): void
    {
        if ($menuId <= 0) {
            return;
        }
        if (! DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->exists()) {
            DB::table('menu_rol')->insert([
                'menu_id' => $menuId,
                'rol_id' => $rolId,
            ]);
        }
    }

    private function menuIdPorUrl(string $url): int
    {
        $opId = (int) (DB::table('rol')->where('nombre', 'Op-impuestos')->value('id') ?? 0);
        $ids = DB::table('menu')->where('url', $url)->pluck('id');
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($opId > 0 && DB::table('menu_rol')->where('menu_id', $id)->where('rol_id', $opId)->exists()) {
                return $id;
            }
        }

        return (int) ($ids->first() ?? 0);
    }

    private function menuTablasContableId(): int
    {
        $moduloId = (int) (DB::table('menu')
            ->where('nombre', 'Módulo Contable')
            ->where('url', '#')
            ->orderBy('id')
            ->value('id') ?? 0);
        if ($moduloId <= 0) {
            return 0;
        }

        return (int) (DB::table('menu')
            ->where('menu_id', $moduloId)
            ->where('nombre', 'Tablas Contable')
            ->where('url', '#')
            ->orderBy('id')
            ->value('id') ?? 0);
    }
};
