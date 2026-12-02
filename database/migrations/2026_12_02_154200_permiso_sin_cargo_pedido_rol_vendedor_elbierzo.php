<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: todos los vendedores pueden cargar artículo sin cargo (regalo) en pedidos.
 *
 * El permiso entregar-articulo-sin-cargo-pedido-venta estaba en Despacho, Enc-contaduría,
 * Op-contaduria y en el rol especial «Vendedor sin cargo» (andresc). El rol base
 * «Vendedor» no lo tenía: el resto de la fuerza de ventas no veía el ícono de regalo.
 */
return new class extends Migration
{
    private const ROL = 'Vendedor';

    private const SLUG = 'entregar-articulo-sin-cargo-pedido-venta';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        if (! Schema::hasTable('rol') || ! Schema::hasTable('permiso') || ! Schema::hasTable('permiso_rol')) {
            return;
        }

        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        $permisoId = (int) (DB::table('permiso')->where('slug', self::SLUG)->value('id') ?? 0);
        if ($rolId <= 0 || $permisoId <= 0) {
            return;
        }

        if (! DB::table('permiso_rol')->where('rol_id', $rolId)->where('permiso_id', $permisoId)->exists()) {
            DB::table('permiso_rol')->insert([
                'rol_id' => $rolId,
                'permiso_id' => $permisoId,
            ]);
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        if (! Schema::hasTable('rol') || ! Schema::hasTable('permiso') || ! Schema::hasTable('permiso_rol')) {
            return;
        }

        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        $permisoId = (int) (DB::table('permiso')->where('slug', self::SLUG)->value('id') ?? 0);
        if ($rolId <= 0 || $permisoId <= 0) {
            return;
        }

        DB::table('permiso_rol')
            ->where('rol_id', $rolId)
            ->where('permiso_id', $permisoId)
            ->delete();

        SuitecrmPermiso::flushCachePermisos();
    }
};
