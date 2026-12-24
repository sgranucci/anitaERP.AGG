<?php

use App\Support\Contable\LibroIvaDigital\LibroIvaConfigSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Los datos iniciales (BIYEMAS, KANDIKO, REBISCO) se cargan solo si la empresa existe con ese CUIT;
 * en otras instalaciones se crean las tablas vacías y el Libro IVA queda sin activar.
 */
return new class extends Migration
{
    private const CUIT_BIYEMAS = '30682403671';

    public function up(): void
    {
        if (! Schema::hasTable('libro_iva_config')) {
            Schema::create('libro_iva_config', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('empresa_id')->unique();
                $table->boolean('activo')->default(false);
                $table->string('codigo_corto', 10);
                $table->boolean('prorrateo_global')->default(false);
                $table->json('parametros')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('libro_iva_config_cuenta')) {
            Schema::create('libro_iva_config_cuenta', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('empresa_id');
                $table->string('cuenta_codigo', 20);
                $table->string('proveedor_cuit', 11)->nullable();
                $table->string('clase', 20);
                $table->decimal('porcentaje', 22, 14)->nullable();
                $table->boolean('requiere_proveedor')->default(false);
                $table->date('vigencia_desde');
                $table->date('vigencia_hasta')->nullable();
                $table->string('observacion', 255)->nullable();
                $table->timestamps();

                $table->index(['empresa_id', 'cuenta_codigo']);
            });
        }

        if (! Schema::hasTable('libro_iva_asiento_liquidacion')) {
            Schema::create('libro_iva_asiento_liquidacion', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('empresa_id');
                $table->unsignedBigInteger('asiento_id')->unique();
                $table->string('motivo', 255)->nullable();
                $table->unsignedBigInteger('usuario_id')->nullable();
                $table->timestamps();

                $table->index('empresa_id');
            });
        }

        if (! Schema::hasTable('libro_iva_borrador_periodo')) {
            Schema::create('libro_iva_borrador_periodo', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('empresa_id');
                $table->unsignedSmallInteger('anio');
                $table->unsignedTinyInteger('mes');
                $table->string('estado', 20)->default('borrador');
                $table->json('correcciones')->nullable();
                $table->json('calculo')->nullable();
                $table->string('zip_ruta', 255)->nullable();
                $table->string('zip_nombre', 120)->nullable();
                $table->timestamp('confirmado_en')->nullable();
                $table->unsignedBigInteger('confirmado_por')->nullable();
                $table->timestamp('presentado_en')->nullable();
                $table->unsignedBigInteger('presentado_por')->nullable();
                $table->date('fecha_presentacion_arca')->nullable();
                $table->string('transaccion_arca', 40)->nullable();
                $table->timestamps();

                $table->unique(['empresa_id', 'anio', 'mes'], 'lid_borrador_empresa_periodo_uq');
            });
        }

        if (! Schema::hasTable('libro_iva_borrador_historial')) {
            Schema::create('libro_iva_borrador_historial', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('borrador_id');
                $table->unsignedBigInteger('usuario_id')->nullable();
                $table->string('accion', 30);
                $table->string('campo', 60)->nullable();
                $table->string('valor_anterior', 120)->nullable();
                $table->string('valor_nuevo', 120)->nullable();
                $table->string('motivo', 500)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index('borrador_id');
            });
        }

        if (! Schema::hasTable('libro_iva_alerta_aprobada')) {
            Schema::create('libro_iva_alerta_aprobada', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('empresa_id');
                $table->unsignedSmallInteger('anio');
                $table->unsignedTinyInteger('mes');
                $table->string('codigo', 10);
                $table->string('referencia', 120);
                $table->string('motivo', 500);
                $table->unsignedBigInteger('usuario_id')->nullable();
                $table->timestamps();

                $table->unique(['empresa_id', 'anio', 'mes', 'codigo', 'referencia'], 'lid_alerta_aprobada_uq');
            });
        }

        $this->sembrarBiyemas();
        $this->sembrarEmpresasSinParametros();
    }

    private function sembrarBiyemas(): void
    {
        $empresaId = LibroIvaConfigSupport::empresaIdPorCuit(self::CUIT_BIYEMAS);
        if ($empresaId === null || DB::table('libro_iva_config')->where('empresa_id', $empresaId)->exists()) {
            return;
        }

        DB::table('libro_iva_config')->insert([
            'empresa_id' => $empresaId,
            'activo' => true,
            'codigo_corto' => 'BSA',
            'prorrateo_global' => true,
            'parametros' => json_encode([
                'cuentas_iva' => [
                    '114010-001', '114010-002', '114010-003', '114010-006', '114010-008', '114010-009',
                    '114010-010', '114010-011', '114010-013', '114010-015', '214010-009',
                ],
                'prorrateo' => [
                    'sala' => ['411010-001', '521030-001', '521020-001', '521020-002', '521020-003'],
                    'maquinas' => ['412010-001', '412020-001', '521010-001', '521010-002'],
                    'shows' => ['415010-006'],
                ],
                'invitaciones' => [
                    'divisor_iva' => 1.21,
                    'cuentas_bar' => ['413010-001', '414010-001'],
                    'cuenta_credito_gastronomia' => '114010-010',
                    'cuenta_alquileres' => '114010-006',
                    'cuits_alquiler_gastronomia' => ['30662030364'],
                ],
                'debito_otros_conceptos' => ['alicuota' => 0.21, 'actividad' => '561012'],
                'cigarrillos' => ['actividad' => '471190', 'actividad_origen' => '561012', 'tipo_sujeto' => 3, 'alicuota_codigo' => 5],
                'topes' => ['v02' => 1, 'v04' => 50, 'v09_minimo' => 0],
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $vigencia = '2026-01-01';
        $reglas = [
            ['114010-001', null, 'directo', 100, false],
            ['114010-010', null, 'directo', 100, false],
            ['114010-013', null, 'directo', 100, false],
            ['114010-015', null, 'directo', 100, false],
            ['114010-002', null, 'prorrateo', null, false],
            ['114010-003', null, 'prorrateo', null, false],
            ['114010-006', null, 'prorrateo', null, true],
            ['114010-006', '30704769500', 'directo', 84.67360454115422, false],
            ['114010-006', '30662030364', 'directo', 12.84086986537798, false],
            ['114010-006', '30642023876', 'prorrateo', null, false],
            ['521130-001', null, 'no_computable', 0, false],
        ];
        foreach ($reglas as [$cuenta, $cuit, $clase, $porcentaje, $requiereProveedor]) {
            DB::table('libro_iva_config_cuenta')->insert([
                'empresa_id' => $empresaId,
                'cuenta_codigo' => $cuenta,
                'proveedor_cuit' => $cuit,
                'clase' => $clase,
                'porcentaje' => $porcentaje,
                'requiere_proveedor' => $requiereProveedor,
                'vigencia_desde' => $vigencia,
                'vigencia_hasta' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $asientos = DB::table('asiento')
            ->where('empresa_id', $empresaId)
            ->whereIn('numeroasiento', [371731, 371763, 371764])
            ->pluck('id');
        foreach ($asientos as $asientoId) {
            DB::table('libro_iva_asiento_liquidacion')->insertOrIgnore([
                'empresa_id' => $empresaId,
                'asiento_id' => (int) $asientoId,
                'motivo' => 'Liquidación IVA 11/2026',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function sembrarEmpresasSinParametros(): void
    {
        foreach (['30685217720' => 'KSA', '30705464592' => 'RSA'] as $cuit => $codigo) {
            $empresaId = LibroIvaConfigSupport::empresaIdPorCuit((string) $cuit);
            if ($empresaId === null || DB::table('libro_iva_config')->where('empresa_id', $empresaId)->exists()) {
                continue;
            }
            DB::table('libro_iva_config')->insert([
                'empresa_id' => $empresaId,
                'activo' => false,
                'codigo_corto' => $codigo,
                'prorrateo_global' => false,
                'parametros' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('libro_iva_alerta_aprobada');
        Schema::dropIfExists('libro_iva_borrador_historial');
        Schema::dropIfExists('libro_iva_borrador_periodo');
        Schema::dropIfExists('libro_iva_asiento_liquidacion');
        Schema::dropIfExists('libro_iva_config_cuenta');
        Schema::dropIfExists('libro_iva_config');
    }
};
