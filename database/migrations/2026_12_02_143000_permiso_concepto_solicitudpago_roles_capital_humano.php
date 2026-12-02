<?php

use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menú y permisos del ABM de conceptos de solicitud de pago
 * para roles de Capital Humano (p. ej. Lorena Figueroa / op-Capital Humano).
 */
return new class extends Migration
{
    private const MENU_MODULO = 'Módulo Solicitudes de Pago';

    private const MENU_URL = 'solicitudpago/concepto_solicitudpago';

    /** @var list<string> */
    private const ROLES = [
        'enc-Capital Humano',
        'op-Capital Humano',
        'ger-capitalhumano',
        'opcont-capitalhumano',
    ];

    /** Sin borrar: mismo set operativo que Enc-compras. */
    /** @var list<string> */
    private const PERMISO_SLUGS = [
        'listar-concepto-solicitud-pago',
        'crear-concepto-solicitud-pago',
        'editar-concepto-solicitud-pago',
        'actualizar-concepto-solicitud-pago',
    ];

    public function up(): void
    {
        $moduloId = (int) (DB::table('menu')
            ->where('nombre', self::MENU_MODULO)
            ->where('menu_id', 0)
            ->value('id') ?? 0);
        $menuId = (int) (DB::table('menu')->where('url', self::MENU_URL)->value('id') ?? 0);
        if ($moduloId <= 0 || $menuId <= 0) {
            return;
        }

        $permisoIds = DB::table('permiso')
            ->whereIn('slug', self::PERMISO_SLUGS)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        if ($permisoIds === []) {
            return;
        }

        foreach ($this->resolverRolIds(self::ROLES) as $rolId) {
            foreach ([$moduloId, $menuId] as $mid) {
                if (! DB::table('menu_rol')->where('menu_id', $mid)->where('rol_id', $rolId)->exists()) {
                    DB::table('menu_rol')->insert([
                        'menu_id' => $mid,
                        'rol_id' => $rolId,
                    ]);
                }
            }
            foreach ($permisoIds as $permisoId) {
                if (! DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
                    DB::table('permiso_rol')->insert([
                        'permiso_id' => $permisoId,
                        'rol_id' => $rolId,
                    ]);
                }
            }
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        $menuId = (int) (DB::table('menu')->where('url', self::MENU_URL)->value('id') ?? 0);
        $permisoIds = DB::table('permiso')
            ->whereIn('slug', self::PERMISO_SLUGS)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $rolIds = $this->resolverRolIds(self::ROLES);

        if ($menuId > 0 && $rolIds !== []) {
            DB::table('menu_rol')
                ->where('menu_id', $menuId)
                ->whereIn('rol_id', $rolIds)
                ->delete();
        }
        if ($permisoIds !== [] && $rolIds !== []) {
            DB::table('permiso_rol')
                ->whereIn('permiso_id', $permisoIds)
                ->whereIn('rol_id', $rolIds)
                ->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    /** @param list<string> $nombres @return list<int> */
    private function resolverRolIds(array $nombres): array
    {
        $ids = [];
        foreach ($nombres as $nombre) {
            $id = (int) (DB::table('rol')->where('nombre', $nombre)->value('id') ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }
};
