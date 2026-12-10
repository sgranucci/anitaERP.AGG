<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use App\Support\Ventas\ClienteEtiquetaBierzoSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * EL BIERZO: modelos EPL de etiqueta de cliente (Anita l-eti_eltmanual.c)
 * + permiso imprimir-etiqueta-cliente solo para Adm-pedidos-senasa (Emilio Berlanga).
 */
return new class extends Migration
{
    private const MENU_URL = 'ventas/cliente';

    private const PERMISO_NOMBRE = 'Imprimir etiqueta de cliente (Zebra)';

    /** Perfil de Emilio Berlanga (emiliob). */
    private const ROL = 'Adm-pedidos-senasa';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $now = now();
        $usuarioId = (int) (DB::table('usuario')->where('usuario', 'admin')->value('id')
            ?? DB::table('usuario')->orderBy('id')->value('id')
            ?? 0);
        if ($usuarioId <= 0) {
            return;
        }

        $this->asegurarModelo(
            ClienteEtiquetaBierzoSupport::MODELO_NOMBRE_GRANDE,
            ClienteEtiquetaBierzoSupport::plantillaEplGrande(),
            $usuarioId,
            $now
        );
        $this->asegurarModelo(
            ClienteEtiquetaBierzoSupport::MODELO_NOMBRE_CHICA,
            ClienteEtiquetaBierzoSupport::plantillaEplChica(),
            $usuarioId,
            $now
        );

        $menuId = (int) (DB::table('menu')->where('url', self::MENU_URL)->value('id') ?? 0);
        if ($menuId <= 0) {
            return;
        }

        $slug = ClienteEtiquetaBierzoSupport::PERMISO;
        $permisoId = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
        if ($permisoId === 0) {
            $permisoId = (int) DB::table('permiso')->insertGetId([
                'nombre' => self::PERMISO_NOMBRE,
                'slug' => $slug,
                'menu_id' => $menuId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('permiso')->where('id', $permisoId)->update([
                'nombre' => self::PERMISO_NOMBRE,
                'menu_id' => $menuId,
                'updated_at' => $now,
            ]);
        }

        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        if ($rolId > 0
            && ! DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()
        ) {
            DB::table('permiso_rol')->insert([
                'permiso_id' => $permisoId,
                'rol_id' => $rolId,
            ]);
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $permisoId = (int) (DB::table('permiso')->where('slug', ClienteEtiquetaBierzoSupport::PERMISO)->value('id') ?? 0);
        if ($permisoId > 0) {
            DB::table('permiso_rol')->where('permiso_id', $permisoId)->delete();
            DB::table('permiso')->where('id', $permisoId)->delete();
        }

        $modeloIds = DB::table('modeloetiqueta')
            ->whereIn('nombre', [
                ClienteEtiquetaBierzoSupport::MODELO_NOMBRE_GRANDE,
                ClienteEtiquetaBierzoSupport::MODELO_NOMBRE_CHICA,
            ])
            ->pluck('id')
            ->all();

        if ($modeloIds !== []) {
            DB::table('seteomodeloetiqueta')->whereIn('modeloetiqueta_id', $modeloIds)->delete();
            DB::table('modeloetiqueta')->whereIn('id', $modeloIds)->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function asegurarModelo(string $nombre, string $codigo, int $usuarioId, $now): void
    {
        $existenteId = (int) (DB::table('modeloetiqueta')->where('nombre', $nombre)->value('id') ?? 0);
        if ($existenteId > 0) {
            DB::table('modeloetiqueta')->where('id', $existenteId)->update([
                'codigoetiqueta' => $codigo,
                'estado' => 'A',
                'updated_at' => $now,
            ]);

            return;
        }

        DB::table('modeloetiqueta')->insert([
            'nombre' => $nombre,
            'codigoetiqueta' => $codigo,
            'estado' => 'A',
            'creousuario_id' => $usuarioId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
