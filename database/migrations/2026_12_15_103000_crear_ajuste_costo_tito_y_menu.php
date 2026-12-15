<?php

use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Proceso Contable: ajuste de costo TITO (COM + asiento + TRA mes abierto).
 */
return new class extends Migration
{
    private const MENU_URL = 'contable/ajuste-costo-tito';

    private const PERMISOS = [
        ['nombre' => 'Listar ajuste costo TITO', 'slug' => 'listar-ajuste-costo-tito'],
        ['nombre' => 'Ejecutar ajuste costo TITO', 'slug' => 'ejecutar-ajuste-costo-tito'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('ajuste_costo_tito')) {
            Schema::create('ajuste_costo_tito', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('empresa_id');
                $table->unsignedBigInteger('articulo_id');
                $table->date('fecha');
                $table->decimal('importe', 18, 2);
                $table->string('sentido', 10)->default('baja');
                $table->unsignedBigInteger('cuentacontable_debe_id');
                $table->unsignedBigInteger('cuentacontable_haber_id');
                $table->unsignedBigInteger('asiento_id')->nullable();
                $table->unsignedBigInteger('usuario_id')->nullable();
                $table->string('estado', 20)->default('APLICADO');
                $table->string('observacion', 255)->nullable();
                $table->timestamps();

                $table->foreign('empresa_id')->references('id')->on('empresa')->onDelete('restrict');
                $table->foreign('articulo_id')->references('id')->on('articulo')->onDelete('restrict');
                $table->foreign('cuentacontable_debe_id')->references('id')->on('cuentacontable')->onDelete('restrict');
                $table->foreign('cuentacontable_haber_id')->references('id')->on('cuentacontable')->onDelete('restrict');
                $table->foreign('asiento_id')->references('id')->on('asiento')->onDelete('set null');
                $table->index(['empresa_id', 'fecha']);
                $table->index(['articulo_id', 'fecha']);
            });
        }

        if (! Schema::hasTable('ajuste_costo_tito_com')) {
            Schema::create('ajuste_costo_tito_com', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ajuste_costo_tito_id');
                $table->unsignedBigInteger('recepcion_proveedor_id');
                $table->unsignedBigInteger('recepcion_proveedor_articulo_id');
                $table->decimal('cantidad', 18, 6);
                $table->decimal('importe_ajuste', 18, 2);
                $table->decimal('precio_antes', 18, 6);
                $table->decimal('precio_despues', 18, 6);
                $table->decimal('precio_unitario_pesos_antes', 18, 6)->nullable();
                $table->decimal('precio_unitario_pesos_despues', 18, 6)->nullable();
                $table->unsignedBigInteger('moneda_id')->nullable();
                $table->decimal('cotizacion', 18, 6)->nullable();
                $table->timestamps();

                $table->foreign('ajuste_costo_tito_id', 'fk_act_com_ajuste')
                    ->references('id')->on('ajuste_costo_tito')->onDelete('cascade');
                $table->foreign('recepcion_proveedor_id', 'fk_act_com_rp')
                    ->references('id')->on('recepcion_proveedor')->onDelete('restrict');
                $table->foreign('recepcion_proveedor_articulo_id', 'fk_act_com_rpa')
                    ->references('id')->on('recepcion_proveedor_articulo')->onDelete('restrict');
            });
        }

        if (! Schema::hasTable('ajuste_costo_tito_tra')) {
            Schema::create('ajuste_costo_tito_tra', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ajuste_costo_tito_id');
                $table->unsignedBigInteger('transferencia_mercaderia_articulo_id');
                $table->decimal('precio_antes', 18, 6);
                $table->decimal('precio_despues', 18, 6);
                $table->boolean('aplicado')->default(false);
                $table->timestamps();

                $table->foreign('ajuste_costo_tito_id', 'fk_act_tra_ajuste')
                    ->references('id')->on('ajuste_costo_tito')->onDelete('cascade');
                $table->foreign('transferencia_mercaderia_articulo_id', 'fk_act_tra_tma')
                    ->references('id')->on('transferencia_mercaderia_articulo')->onDelete('restrict');
            });
        }

        $this->upsertMenuYPermisos();
    }

    public function down(): void
    {
        Schema::dropIfExists('ajuste_costo_tito_tra');
        Schema::dropIfExists('ajuste_costo_tito_com');
        Schema::dropIfExists('ajuste_costo_tito');

        foreach (self::PERMISOS as $permiso) {
            $pid = (int) (DB::table('permiso')->where('slug', $permiso['slug'])->value('id') ?? 0);
            if ($pid > 0) {
                DB::table('permiso_rol')->where('permiso_id', $pid)->delete();
                DB::table('permiso')->where('id', $pid)->delete();
            }
        }
        $menuId = (int) (DB::table('menu')->where('url', self::MENU_URL)->value('id') ?? 0);
        if ($menuId > 0) {
            DB::table('menu_rol')->where('menu_id', $menuId)->delete();
            DB::table('menu')->where('id', $menuId)->delete();
        }
        SuitecrmPermiso::flushCachePermisos();
    }

    private function upsertMenuYPermisos(): void
    {
        $padreId = (int) (DB::table('menu')
            ->where('nombre', 'Módulo Contable')
            ->where('url', '#')
            ->orderBy('id')
            ->value('id') ?? 0);
        if ($padreId === 0) {
            return;
        }

        $orden = (int) (DB::table('menu')->where('menu_id', $padreId)->max('orden') ?? 0) + 1;
        $menuId = (int) (DB::table('menu')->where('url', self::MENU_URL)->value('id') ?? 0);
        if ($menuId === 0) {
            $menuId = (int) DB::table('menu')->insertGetId([
                'nombre' => 'Ajuste costo TITO',
                'url' => self::MENU_URL,
                'menu_id' => $padreId,
                'orden' => $orden,
                'icono' => 'fa-tags',
            ]);
        } else {
            DB::table('menu')->where('id', $menuId)->update([
                'nombre' => 'Ajuste costo TITO',
                'menu_id' => $padreId,
                'icono' => 'fa-tags',
            ]);
        }

        $roles = DB::table('rol')
            ->where(function ($q) {
                $q->whereRaw('LOWER(nombre) LIKE ?', ['%contadur%'])
                    ->orWhereIn('nombre', [
                        'administrador',
                        'Enc-impuestos',
                        'Enc-admin',
                        'Ger-administracion',
                        'Enc-sistemas',
                    ]);
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        foreach (array_unique([$menuId, $padreId]) as $mid) {
            foreach ($roles as $rolId) {
                if (! DB::table('menu_rol')->where('menu_id', $mid)->where('rol_id', $rolId)->exists()) {
                    DB::table('menu_rol')->insert(['menu_id' => $mid, 'rol_id' => $rolId]);
                }
            }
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
                if (! DB::table('permiso_rol')->where('permiso_id', $pid)->where('rol_id', $rolId)->exists()) {
                    DB::table('permiso_rol')->insert(['permiso_id' => $pid, 'rol_id' => $rolId]);
                }
            }
        }

        SuitecrmPermiso::flushCachePermisos();
    }
};
