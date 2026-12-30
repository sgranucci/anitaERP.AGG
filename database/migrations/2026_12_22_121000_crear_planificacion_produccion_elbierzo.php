<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Produccion\PlanProduccionCatalogoSeed;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        if (! Schema::hasTable('produccion_plan_columna')) {
            Schema::create('produccion_plan_columna', function (Blueprint $table) {
                $table->id();
                $table->string('codigo', 40)->unique();
                $table->string('nombre', 80);
                $table->string('bloque', 20);
                $table->string('grupo', 80)->nullable();
                $table->decimal('kg_carro', 12, 3)->nullable();
                $table->decimal('pct_inyeccion', 8, 2)->nullable();
                $table->unsignedInteger('orden')->default(0);
                $table->boolean('activo')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('produccion_plan_catalogo')) {
            Schema::create('produccion_plan_catalogo', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('articulo_id')->nullable();
                $table->string('sku', 30)->nullable();
                $table->string('nombre', 120);
                $table->string('bloque', 20);
                $table->string('columna_codigo', 40)->nullable();
                $table->string('bloque_calculo', 20)->nullable();
                $table->boolean('abre_calculo')->default(false);
                $table->decimal('kg_unidad', 12, 3)->nullable();
                $table->unsignedInteger('orden')->default(0);
                $table->boolean('activo')->default(true);
                $table->timestamps();
                $table->index(['bloque', 'orden']);
            });
        }

        if (! Schema::hasTable('produccion_plan_semana')) {
            Schema::create('produccion_plan_semana', function (Blueprint $table) {
                $table->id();
                $table->date('fecha_desde')->unique();
                $table->date('fecha_hasta');
                $table->string('estado', 20)->default('borrador');
                $table->unsignedBigInteger('responsable_usuario_id')->nullable();
                $table->string('observacion', 255)->nullable();
                $table->string('aviso_anita', 500)->nullable();
                $table->timestamp('anita_actualizado_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('produccion_plan_feriado')) {
            Schema::create('produccion_plan_feriado', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('semana_id');
                $table->date('fecha');
                $table->timestamps();
                $table->unique(['semana_id', 'fecha']);
            });
        }

        if (! Schema::hasTable('produccion_plan_numero')) {
            Schema::create('produccion_plan_numero', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('semana_id');
                $table->string('clave', 80);
                $table->unsignedBigInteger('catalogo_id')->nullable();
                $table->string('columna_codigo', 40)->nullable();
                $table->date('fecha')->nullable();
                $table->string('concepto', 20);
                $table->decimal('valor_sugerido', 16, 3)->nullable();
                $table->decimal('valor', 16, 3)->nullable();
                $table->boolean('corregido_manual')->default(false);
                $table->timestamps();
                $table->unique(['semana_id', 'clave']);
                $table->index(['semana_id', 'concepto']);
            });
        }

        if (! Schema::hasTable('produccion_plan_calculo_dist')) {
            Schema::create('produccion_plan_calculo_dist', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('semana_id');
                $table->date('fecha');
                $table->unsignedBigInteger('catalogo_id');
                $table->date('fecha_pieza')->nullable();
                $table->string('pieza_nro', 20)->nullable();
                $table->decimal('piezas', 16, 3)->nullable();
                $table->decimal('picadas', 16, 3)->nullable();
                $table->timestamps();
                $table->index(['semana_id', 'fecha']);
            });
        }

        if (! Schema::hasTable('produccion_plan_calculo_nota')) {
            Schema::create('produccion_plan_calculo_nota', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('semana_id');
                $table->date('fecha');
                $table->unsignedBigInteger('catalogo_id')->nullable();
                $table->string('linea', 40)->nullable();
                $table->decimal('stock', 16, 3)->nullable();
                $table->decimal('consumo', 16, 3)->nullable();
                $table->decimal('produccion', 16, 3)->nullable();
                $table->string('nota', 255)->nullable();
                $table->timestamps();
                $table->unique(['semana_id', 'fecha', 'linea']);
            });
        }

        if (! Schema::hasTable('produccion_plan_parametro')) {
            Schema::create('produccion_plan_parametro', function (Blueprint $table) {
                $table->id();
                $table->string('clave', 60)->unique();
                $table->string('valor', 255)->nullable();
                $table->timestamps();
            });
        }

        $this->sembrar();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        Schema::dropIfExists('produccion_plan_calculo_nota');
        Schema::dropIfExists('produccion_plan_calculo_dist');
        Schema::dropIfExists('produccion_plan_numero');
        Schema::dropIfExists('produccion_plan_feriado');
        Schema::dropIfExists('produccion_plan_semana');
        Schema::dropIfExists('produccion_plan_catalogo');
        Schema::dropIfExists('produccion_plan_columna');
        Schema::dropIfExists('produccion_plan_parametro');
    }

    private function sembrar(): void
    {
        if (DB::table('produccion_plan_columna')->count() === 0) {
            foreach (PlanProduccionCatalogoSeed::columnas() as $col) {
                DB::table('produccion_plan_columna')->insert([
                    'codigo' => $col['codigo'],
                    'nombre' => $col['nombre'],
                    'bloque' => $col['bloque'],
                    'grupo' => $col['grupo'],
                    'kg_carro' => $col['kg_carro'],
                    'pct_inyeccion' => $col['pct_inyeccion'],
                    'orden' => $col['orden'],
                    'activo' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        if (DB::table('produccion_plan_catalogo')->count() === 0) {
            foreach (PlanProduccionCatalogoSeed::articulos() as $art) {
                $articuloId = null;
                $kg = $art['kg_unidad'];
                if (! empty($art['sku'])) {
                    $row = DB::table('articulo')->where('sku', $art['sku'])->first(['id', 'peso']);
                    if ($row) {
                        $articuloId = (int) $row->id;
                        if ($kg === null && $row->peso !== null) {
                            $kg = (float) $row->peso;
                        }
                    }
                }
                DB::table('produccion_plan_catalogo')->insert([
                    'articulo_id' => $articuloId,
                    'sku' => $art['sku'],
                    'nombre' => $art['nombre'],
                    'bloque' => $art['bloque'],
                    'columna_codigo' => $art['columna'],
                    'bloque_calculo' => $art['bloque_calculo'],
                    'abre_calculo' => ! empty($art['abre_calculo']),
                    'kg_unidad' => $kg,
                    'orden' => $art['orden'],
                    'activo' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        if (! DB::table('produccion_plan_parametro')->where('clave', 'depositos_stock')->exists()) {
            DB::table('produccion_plan_parametro')->insert([
                'clave' => 'depositos_stock',
                'valor' => '1',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
