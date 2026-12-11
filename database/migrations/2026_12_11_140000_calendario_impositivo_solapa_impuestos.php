<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Solapa Impuestos: mapa de conceptos SP, DJ Ganancias/BP y menú.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendario_impositivo_impuesto_concepto', function (Blueprint $table) {
            $table->id();
            $table->string('concepto_patron', 160);
            $table->string('linea', 80);
            $table->string('nivel', 20); // provincial | municipal
            $table->unsignedInteger('orden')->default(100);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->index(['nivel', 'activo', 'orden'], 'cal_imp_concepto_nivel_idx');
        });

        Schema::create('calendario_impositivo_dj_ganancias', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedSmallInteger('periodo_fiscal'); // año de la DJ (ej. 2025 presentada en 2026)
            $table->decimal('resultado_impositivo', 18, 2)->default(0);
            $table->decimal('impuesto_determinado', 18, 2)->default(0);
            $table->decimal('retenciones_percepciones', 18, 2)->default(0);
            $table->decimal('anticipos', 18, 2)->default(0);
            $table->decimal('saldo_favor_anterior', 18, 2)->default(0);
            $table->decimal('saldo_favor_dj', 18, 2)->default(0);
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'periodo_fiscal'], 'cal_imp_dj_gan_unique');
            $table->foreign('empresa_id')->references('id')->on('empresa');
            $table->foreign('usuario_id')->references('id')->on('usuario');
        });

        Schema::create('calendario_impositivo_dj_compensacion', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('dj_ganancias_id');
            $table->string('impuesto_destino', 120);
            $table->decimal('importe', 18, 2)->default(0);
            $table->date('fecha')->nullable();
            $table->timestamps();

            $table->foreign('dj_ganancias_id', 'cal_imp_dj_comp_fk')
                ->references('id')
                ->on('calendario_impositivo_dj_ganancias')
                ->cascadeOnDelete();
        });

        Schema::create('calendario_impositivo_dj_quebranto', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('dj_ganancias_id');
            $table->unsignedSmallInteger('anio_origen');
            $table->string('tipo', 20)->default('quebranto'); // quebranto | ganancia | absorbido
            $table->decimal('generado', 18, 2)->default(0);
            $table->decimal('utilizado', 18, 2)->default(0);
            $table->decimal('remanente', 18, 2)->default(0);
            $table->timestamps();

            $table->foreign('dj_ganancias_id', 'cal_imp_dj_queb_fk')
                ->references('id')
                ->on('calendario_impositivo_dj_ganancias')
                ->cascadeOnDelete();
        });

        Schema::create('calendario_impositivo_dj_bienes_personales', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedSmallInteger('periodo_fiscal');
            $table->decimal('impuesto_determinado', 18, 2)->default(0);
            $table->decimal('compensado_ganancias', 18, 2)->default(0);
            $table->decimal('compensado_iva', 18, 2)->default(0);
            $table->decimal('pagado_efectivo', 18, 2)->default(0);
            $table->decimal('periodo_anterior', 18, 2)->default(0);
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'periodo_fiscal'], 'cal_imp_dj_bp_unique');
            $table->foreign('empresa_id')->references('id')->on('empresa');
            $table->foreign('usuario_id')->references('id')->on('usuario');
        });

        $this->seedConceptos();
        $this->seedMenuImpuestos();
    }

    public function down(): void
    {
        $permisoId = (int) (DB::table('permiso')->where('slug', 'ver-impuestos-calendario-impositivo')->value('id') ?? 0);
        if ($permisoId > 0) {
            DB::table('permiso_rol')->where('permiso_id', $permisoId)->delete();
            DB::table('permiso')->where('id', $permisoId)->delete();
        }
        $menuId = (int) (DB::table('menu')->where('url', 'contable/calendario-impositivo/impuestos')->value('id') ?? 0);
        if ($menuId > 0) {
            DB::table('menu_rol')->where('menu_id', $menuId)->delete();
            DB::table('menu')->where('id', $menuId)->delete();
        }

        Schema::dropIfExists('calendario_impositivo_dj_bienes_personales');
        Schema::dropIfExists('calendario_impositivo_dj_quebranto');
        Schema::dropIfExists('calendario_impositivo_dj_compensacion');
        Schema::dropIfExists('calendario_impositivo_dj_ganancias');
        Schema::dropIfExists('calendario_impositivo_impuesto_concepto');
    }

    private function seedConceptos(): void
    {
        $now = now();
        $rows = [
            // Provincial
            ['ARBA - INMOBILIARIO', 'inmobiliario', 'provincial', 10],
            ['ARBA - PATENTES', 'patentes', 'provincial', 20],
            ['LICENCIA CFA', 'licencia_cfa', 'provincial', 30],
            ['CANON ENTIDAD BENEFICA MAQUINAS', 'canon_ent_maq', 'provincial', 40],
            ['CANNON ENTIDADES -BINGO', 'canon_ent_bingo', 'provincial', 50],
            ['CANON ENTIDADES -BINGO', 'canon_ent_bingo', 'provincial', 51],
            // Municipal
            ['MDA- TASA DE SEGURIDAD E HIGIENE', 'seguridad_higiene', 'municipal', 10],
            ['MDA- SLOTS TASA DE SEG E HIGIENE', 'seguridad_higiene', 'municipal', 11],
            ['MDFV - TASA DE SEGURIDAD E HIGIENE', 'seguridad_higiene', 'municipal', 12],
            ['MDA- TASA DE SERVICIOS GENERALES', 'tasa_servicios_generales', 'municipal', 20],
            ['MDFV - TASA DE SERVICIOS GENERALES', 'tasa_servicios_generales', 'municipal', 21],
            ['MDA- DONACION', 'donacion', 'municipal', 30],
            ['MDA- PUBLICIDAD Y PROPAGANDA', 'publicidad', 'municipal', 40],
            ['ESTRUCTURAS PUBLICITARIAS', 'estructuras_publicitarias', 'municipal', 50],
            ['MDA- MAQ. ENT. Y/O MEC', 'maquinas_entretenimiento', 'municipal', 60],
            ['MDA- MOTORES', 'motores', 'municipal', 70],
            ['MDA- PATENTES', 'patentes_municipales', 'municipal', 80],
            ['SHOWS MDA', 'shows', 'municipal', 90],
            ['SHOWS MDFV', 'shows', 'municipal', 91],
            ['MDA- CANON SEMANAL', 'canon_municipal_bingo', 'municipal', 100],
            ['MDFV - CANNON QUINCENAL', 'canon_municipal_bingo', 'municipal', 101],
            ['MDFV - CANON QUINCENAL', 'canon_municipal_bingo', 'municipal', 102],
        ];

        foreach ($rows as [$patron, $linea, $nivel, $orden]) {
            DB::table('calendario_impositivo_impuesto_concepto')->insert([
                'concepto_patron' => $patron,
                'linea' => $linea,
                'nivel' => $nivel,
                'orden' => $orden,
                'activo' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function seedMenuImpuestos(): void
    {
        $padreId = (int) (DB::table('menu')->where('url', 'contable/calendario-impositivo')->value('id') ?? 0);
        if ($padreId <= 0) {
            return;
        }

        $url = 'contable/calendario-impositivo/impuestos';
        $menuId = (int) (DB::table('menu')->where('url', $url)->value('id') ?? 0);
        if ($menuId === 0) {
            $orden = (int) (DB::table('menu')->where('menu_id', $padreId)->max('orden') ?? 0) + 1;
            $menuId = (int) DB::table('menu')->insertGetId([
                'menu_id' => $padreId,
                'nombre' => 'Impuestos',
                'url' => $url,
                'orden' => $orden,
                'icono' => 'fa-balance-scale',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $slug = 'ver-impuestos-calendario-impositivo';
        $permisoId = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
        if ($permisoId === 0) {
            $permisoId = (int) DB::table('permiso')->insertGetId([
                'nombre' => 'Ver impuestos calendario impositivo',
                'slug' => $slug,
                'menu_id' => $padreId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $rolesFull = DB::table('rol')
            ->whereIn('nombre', ['administrador', 'Enc-contaduría', 'Enc-impuestos'])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach ($rolesFull as $rolId) {
            if ($rolId <= 0) {
                continue;
            }
            if (! DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->exists()) {
                DB::table('menu_rol')->insert(['menu_id' => $menuId, 'rol_id' => $rolId]);
            }
            if (! DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
                DB::table('permiso_rol')->insert(['permiso_id' => $permisoId, 'rol_id' => $rolId]);
            }
        }
    }
};
