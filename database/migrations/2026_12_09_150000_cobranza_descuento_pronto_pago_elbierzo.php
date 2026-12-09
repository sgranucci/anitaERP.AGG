<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\ParametroSistemaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: el neto de la NCP por pronto pago sale de la cuenta que ya
 * tiene el concepto «Descuentos varios». El rol Cobranzas puede emitir esa nota.
 */
return new class extends Migration
{
    private const ROL = 'Cobranzas';

    private const PERMISO = 'generar-nota-de-credito';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $this->sembrarCuentaNeta();
        $this->asignarPermisoNotaCredito();
        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $cuentaId = $this->cuentaDelConceptoDescuento();
        if ($cuentaId > 0 && Schema::hasTable('parametro_sistema')) {
            DB::table('parametro_sistema')
                ->where('clave', ParametroSistemaSupport::CLAVE_NCP_PRONTO_PAGO_CUENTACONTABLE_ID)
                ->where('valor', (string) $cuentaId)
                ->delete();
            Cache::forget('parametro_sistema.mapa');
        }

        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        $permisoId = (int) (DB::table('permiso')->where('slug', self::PERMISO)->value('id') ?? 0);
        if ($rolId > 0 && $permisoId > 0) {
            DB::table('permiso_rol')
                ->where('permiso_id', $permisoId)
                ->where('rol_id', $rolId)
                ->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function sembrarCuentaNeta(): void
    {
        if (! Schema::hasTable('parametro_sistema')) {
            return;
        }

        $cuentaId = $this->cuentaDelConceptoDescuento();
        if ($cuentaId <= 0) {
            return;
        }

        $clave = ParametroSistemaSupport::CLAVE_NCP_PRONTO_PAGO_CUENTACONTABLE_ID;
        $existente = DB::table('parametro_sistema')->where('clave', $clave)->first();
        if ($existente && (int) $existente->valor > 0) {
            return;
        }

        $payload = [
            'grupo' => 'Caja / Cobranzas',
            'etiqueta' => 'Cuenta del neto — NC por pronto pago',
            'ayuda' => 'Cuenta imputable del neto de la nota de crédito que se emite al descontar en cobranza (NCP). El IVA sigue en la cuenta de IVA débito. En las otras empresas se usa el mismo código. F1 o la lupa abren la consulta.',
            'tipo' => 'cuentacontable',
            'valor' => (string) $cuentaId,
            'orden' => 90,
            'updated_at' => now(),
        ];

        if ($existente) {
            DB::table('parametro_sistema')->where('id', $existente->id)->update($payload);
        } else {
            DB::table('parametro_sistema')->insert(array_merge($payload, [
                'clave' => $clave,
                'created_at' => now(),
            ]));
        }

        Cache::forget('parametro_sistema.mapa');
    }

    private function cuentaDelConceptoDescuento(): int
    {
        if (! Schema::hasTable('concepto_venta') || ! Schema::hasTable('concepto_venta_cuentacontable')) {
            return 0;
        }

        return (int) (DB::table('concepto_venta as c')
            ->join('concepto_venta_cuentacontable as cc', 'cc.concepto_venta_id', '=', 'c.id')
            ->where('c.nombre', 'Descuentos varios')
            ->orderBy('cc.empresa_id')
            ->value('cc.cuentacontable_id') ?? 0);
    }

    private function asignarPermisoNotaCredito(): void
    {
        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        $permisoId = (int) (DB::table('permiso')->where('slug', self::PERMISO)->value('id') ?? 0);
        if ($rolId <= 0 || $permisoId <= 0) {
            return;
        }
        if (DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
            return;
        }

        DB::table('permiso_rol')->insert([
            'permiso_id' => $permisoId,
            'rol_id' => $rolId,
        ]);
    }
};
