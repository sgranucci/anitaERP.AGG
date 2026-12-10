<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\SeteoSalidaProgramaSupport;
use App\Support\Ventas\ClienteEtiquetaBierzoSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * EL BIERZO: salida Zebra etiquetas11 (bridge socket://192.168.59.235:9100)
 * y seteo de impresora + modelo de etiqueta para emiliob (cliente etiqueta).
 */
return new class extends Migration
{
    private const SALIDA_NOMBRE = 'Etiquetas11 (Emilio)';

    private const SALIDA_IP = '192.168.59.235';

    private const USUARIO = 'emiliob';

    /** UbicacionImpresora «Entrepiso (Emilio)». */
    private const UBICACION_ID = 2;

    private const SCRIPT = 'bin/imprimir-etiqueta-zebra.sh';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        if (! Schema::hasTable('salida') || ! Schema::hasTable('seteosalida')) {
            return;
        }

        $now = now();
        $comando = base_path(self::SCRIPT).' "%s" '.self::SALIDA_IP;

        $salidaId = (int) (DB::table('salida')->where('nombre', self::SALIDA_NOMBRE)->value('id') ?? 0);
        if ($salidaId <= 0) {
            $salidaId = (int) (DB::table('salida')
                ->where('comando', 'like', '% '.self::SALIDA_IP)
                ->value('id') ?? 0);
        }

        if ($salidaId > 0) {
            DB::table('salida')->where('id', $salidaId)->update([
                'nombre' => self::SALIDA_NOMBRE,
                'ubicacion_impresora_id' => self::UBICACION_ID,
                'comando' => $comando,
                'sin_impresion' => false,
                'envio_mail' => false,
                'updated_at' => $now,
            ]);
        } else {
            $salidaId = (int) DB::table('salida')->insertGetId([
                'nombre' => self::SALIDA_NOMBRE,
                'ubicacion_impresora_id' => self::UBICACION_ID,
                'comando' => $comando,
                'sin_impresion' => false,
                'envio_mail' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $usuarioId = (int) (DB::table('usuario')->where('usuario', self::USUARIO)->value('id') ?? 0);
        if ($usuarioId <= 0 || $salidaId <= 0) {
            return;
        }

        $programa = SeteoSalidaProgramaSupport::VENTAS_CLIENTE_ETIQUETA;
        $seteoId = (int) (DB::table('seteosalida')
            ->where('usuario_id', $usuarioId)
            ->where('programa', $programa)
            ->value('id') ?? 0);

        if ($seteoId > 0) {
            DB::table('seteosalida')->where('id', $seteoId)->update([
                'salida_id' => $salidaId,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('seteosalida')->insert([
                'usuario_id' => $usuarioId,
                'salida_id' => $salidaId,
                'programa' => $programa,
                'disparar_al_grabar' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! Schema::hasTable('seteomodeloetiqueta') || ! Schema::hasTable('modeloetiqueta')) {
            return;
        }

        $modeloId = (int) (DB::table('modeloetiqueta')
            ->where('nombre', ClienteEtiquetaBierzoSupport::MODELO_NOMBRE_GRANDE)
            ->where('estado', 'A')
            ->value('id') ?? 0);

        if ($modeloId <= 0) {
            return;
        }

        $seteoModeloId = (int) (DB::table('seteomodeloetiqueta')
            ->where('usuario_id', $usuarioId)
            ->where('programa', $programa)
            ->value('id') ?? 0);

        if ($seteoModeloId > 0) {
            DB::table('seteomodeloetiqueta')->where('id', $seteoModeloId)->update([
                'modeloetiqueta_id' => $modeloId,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('seteomodeloetiqueta')->insert([
                'usuario_id' => $usuarioId,
                'modeloetiqueta_id' => $modeloId,
                'programa' => $programa,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $usuarioId = (int) (DB::table('usuario')->where('usuario', self::USUARIO)->value('id') ?? 0);
        $programa = SeteoSalidaProgramaSupport::VENTAS_CLIENTE_ETIQUETA;

        if ($usuarioId > 0) {
            if (Schema::hasTable('seteosalida')) {
                DB::table('seteosalida')
                    ->where('usuario_id', $usuarioId)
                    ->where('programa', $programa)
                    ->delete();
            }
            if (Schema::hasTable('seteomodeloetiqueta')) {
                DB::table('seteomodeloetiqueta')
                    ->where('usuario_id', $usuarioId)
                    ->where('programa', $programa)
                    ->delete();
            }
        }

        if (Schema::hasTable('salida')) {
            DB::table('salida')->where('nombre', self::SALIDA_NOMBRE)->delete();
        }
    }
};
