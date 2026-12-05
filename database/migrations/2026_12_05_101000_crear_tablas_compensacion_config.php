<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Configuración del módulo Compensación cliente-proveedor (E0).
 * Tablas compartidas (todos los clientes); sin SoftDeletes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('compensacion_config')) {
            Schema::create('compensacion_config', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('empresa_id')->unique();
                $table->string('modo_asiento_default', 16)->default('PUENTE');
                $table->string('tipo_asiento_abreviatura', 8)->default('COMP');
                $table->boolean('permite_no_vencidas_default')->default(true);
                $table->boolean('bloquea_si_retencion')->default(false);
                $table->boolean('permite_anulacion_fisica')->default(true);
                $table->unsignedSmallInteger('anita_reintentos_max')->default(3);
                $table->boolean('mail_activo')->default(true);
                $table->timestamps();

                $table->foreign('empresa_id', 'fk_comp_cfg_empresa')
                    ->references('id')->on('empresa')->onDelete('restrict');
            });
        }

        if (! Schema::hasTable('compensacion_umbral')) {
            Schema::create('compensacion_umbral', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('empresa_id');
                $table->unsignedBigInteger('moneda_id');
                $table->decimal('monto_desde', 22, 4);
                $table->timestamps();

                $table->unique(['empresa_id', 'moneda_id'], 'uq_comp_umbral_emp_mon');
                $table->foreign('empresa_id', 'fk_comp_umbral_empresa')
                    ->references('id')->on('empresa')->onDelete('restrict');
                $table->foreign('moneda_id', 'fk_comp_umbral_moneda')
                    ->references('id')->on('moneda')->onDelete('restrict');
            });
        }

        if (! Schema::hasTable('compensacion_firmante')) {
            Schema::create('compensacion_firmante', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('empresa_id');
                $table->unsignedBigInteger('usuario_id');
                $table->unsignedSmallInteger('orden')->default(1);
                $table->boolean('activo')->default(true);
                $table->timestamps();

                $table->unique(['empresa_id', 'usuario_id'], 'uq_comp_firm_emp_usu');
                $table->foreign('empresa_id', 'fk_comp_firm_empresa')
                    ->references('id')->on('empresa')->onDelete('restrict');
                $table->foreign('usuario_id', 'fk_comp_firm_usuario')
                    ->references('id')->on('usuario')->onDelete('restrict');
            });
        }

        if (! Schema::hasTable('compensacion_mail_destinatario')) {
            Schema::create('compensacion_mail_destinatario', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('empresa_id');
                $table->string('email', 191);
                $table->boolean('activo')->default(true);
                $table->timestamps();

                $table->unique(['empresa_id', 'email'], 'uq_comp_mail_emp_email');
                $table->foreign('empresa_id', 'fk_comp_mail_empresa')
                    ->references('id')->on('empresa')->onDelete('restrict');
            });
        }

        $this->seedUmbralesPartida();
    }

    public function down(): void
    {
        Schema::dropIfExists('compensacion_mail_destinatario');
        Schema::dropIfExists('compensacion_firmante');
        Schema::dropIfExists('compensacion_umbral');
        Schema::dropIfExists('compensacion_config');
    }

    private function seedUmbralesPartida(): void
    {
        if (! Schema::hasTable('empresa') || ! Schema::hasTable('moneda') || ! Schema::hasTable('compensacion_umbral')) {
            return;
        }

        $monedaArsId = (int) (DB::table('moneda')->where('id', 1)->value('id')
            ?? DB::table('moneda')->where('abreviatura', '$')->value('id')
            ?? 0);
        $monedaUsdId = (int) (DB::table('moneda')->where('id', 2)->value('id')
            ?? DB::table('moneda')->where('abreviatura', 'U$S')->value('id')
            ?? 0);

        if ($monedaArsId <= 0 && $monedaUsdId <= 0) {
            return;
        }

        $now = now();
        $empresaIds = DB::table('empresa')->orderBy('id')->pluck('id');
        foreach ($empresaIds as $empresaId) {
            $empresaId = (int) $empresaId;
            if ($monedaArsId > 0) {
                $this->upsertUmbral($empresaId, $monedaArsId, '10000000.0000', $now);
            }
            if ($monedaUsdId > 0) {
                $this->upsertUmbral($empresaId, $monedaUsdId, '10000.0000', $now);
            }
        }
    }

    private function upsertUmbral(int $empresaId, int $monedaId, string $monto, $now): void
    {
        $existe = DB::table('compensacion_umbral')
            ->where('empresa_id', $empresaId)
            ->where('moneda_id', $monedaId)
            ->exists();
        if ($existe) {
            return;
        }

        DB::table('compensacion_umbral')->insert([
            'empresa_id' => $empresaId,
            'moneda_id' => $monedaId,
            'monto_desde' => $monto,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
