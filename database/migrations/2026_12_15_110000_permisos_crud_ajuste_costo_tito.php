<?php

use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISOS = [
        ['nombre' => 'Actualizar ajuste costo TITO', 'slug' => 'actualizar-ajuste-costo-tito'],
        ['nombre' => 'Anular ajuste costo TITO', 'slug' => 'anular-ajuste-costo-tito'],
        ['nombre' => 'Borrar ajuste costo TITO', 'slug' => 'borrar-ajuste-costo-tito'],
    ];

    public function up(): void
    {
        $menuId = (int) (DB::table('menu')->where('url', 'contable/ajuste-costo-tito')->value('id') ?? 0);
        if ($menuId === 0) {
            return;
        }

        $roles = DB::table('permiso as p')
            ->join('permiso_rol as pr', 'pr.permiso_id', '=', 'p.id')
            ->where('p.slug', 'ejecutar-ajuste-costo-tito')
            ->pluck('pr.rol_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($roles === []) {
            $roles = DB::table('rol')
                ->where(function ($q) {
                    $q->whereRaw('LOWER(nombre) LIKE ?', ['%contadur%'])
                        ->orWhereIn('nombre', ['administrador', 'Enc-sistemas']);
                })
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        foreach (self::PERMISOS as $permiso) {
            $pid = (int) (DB::table('permiso')->where('slug', $permiso['slug'])->value('id') ?? 0);
            if ($pid === 0) {
                $pid = (int) DB::table('permiso')->insertGetId([
                    'nombre' => $permiso['nombre'],
                    'slug' => $permiso['slug'],
                    'menu_id' => $menuId,
                ]);
            } else {
                DB::table('permiso')->where('id', $pid)->update([
                    'nombre' => $permiso['nombre'],
                    'menu_id' => $menuId,
                ]);
            }
            foreach ($roles as $rolId) {
                if ($rolId <= 0) {
                    continue;
                }
                if (! DB::table('permiso_rol')->where('permiso_id', $pid)->where('rol_id', $rolId)->exists()) {
                    DB::table('permiso_rol')->insert(['permiso_id' => $pid, 'rol_id' => $rolId]);
                }
            }
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        foreach (self::PERMISOS as $permiso) {
            $pid = (int) (DB::table('permiso')->where('slug', $permiso['slug'])->value('id') ?? 0);
            if ($pid > 0) {
                DB::table('permiso_rol')->where('permiso_id', $pid)->delete();
                DB::table('permiso')->where('id', $pid)->delete();
            }
        }
        SuitecrmPermiso::flushCachePermisos();
    }
};
