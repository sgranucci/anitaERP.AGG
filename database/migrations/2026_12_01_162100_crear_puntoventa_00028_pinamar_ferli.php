<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ferli: PV 00028 ARCA — Pinamar (RECE web services).
 * Constancia de modificación de punto de venta / emisión 01/12/2026,
 * CUIT 30-55158730-0, domicilio Simbad el Marino 75, Pinamar CP 7167.
 *
 * Asigna el PV al local_venta Pinamar (código 7), que ya tiene depósito 28.
 * Hasta ahora el local apuntaba al PV de Caballito (00025) como placeholder.
 */
return new class extends Migration
{
    private const EMPRESA_ID = 1;

    private const PV_CODIGO = '00028';

    private const LOCAL_CODIGO = '7';

    private const LOCALIDAD_PINAMAR_ID = 21412;

    private const PROVINCIA_BSAS_ID = 2;

    private const ACTIVIDAD_ARCA_ID = 7;

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }
        if (! Schema::hasTable('puntoventa') || ! Schema::hasTable('empresa')) {
            return;
        }
        if (! DB::table('empresa')->where('id', self::EMPRESA_ID)->exists()) {
            return;
        }

        $now = now();
        $pvId = (int) (DB::table('puntoventa')
            ->where('empresa_id', self::EMPRESA_ID)
            ->where('codigo', self::PV_CODIGO)
            ->value('id') ?? 0);

        if ($pvId <= 0) {
            $plantilla = DB::table('puntoventa')
                ->where('empresa_id', self::EMPRESA_ID)
                ->where('codigo', '00025')
                ->first();

            $pvId = (int) DB::table('puntoventa')->insertGetId([
                'nombre' => 'Pinamar Factura Electronica',
                'codigo' => self::PV_CODIGO,
                'empresa_id' => self::EMPRESA_ID,
                'domicilio' => 'SIMBAD EL MARINO 75',
                'localidad_id' => self::LOCALIDAD_PINAMAR_ID,
                'provincia_id' => self::PROVINCIA_BSAS_ID,
                'pais_id' => $plantilla->pais_id ?? 1,
                'codigopostal' => '7167',
                'email' => $plantilla->email ?? null,
                'telefono' => $plantilla->telefono ?? null,
                'leyenda' => $plantilla->leyenda ?? 'www.ferli.com.ar',
                'modofacturacion' => 'C',
                'estado' => 'A',
                'webservice' => 'wsfev1',
                'iva_ventas' => 1,
                'pathafip' => $plantilla->pathafip ?? null,
                'actividad_arca_id' => self::ACTIVIDAD_ARCA_ID,
                'division' => null,
                'numeropoliza' => null,
                'puntoventa_remito' => null,
                'es_remito' => 0,
                'deleted_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('puntoventa')
                ->where('id', $pvId)
                ->update([
                    'nombre' => 'Pinamar Factura Electronica',
                    'domicilio' => 'SIMBAD EL MARINO 75',
                    'localidad_id' => self::LOCALIDAD_PINAMAR_ID,
                    'provincia_id' => self::PROVINCIA_BSAS_ID,
                    'codigopostal' => '7167',
                    'modofacturacion' => 'C',
                    'estado' => 'A',
                    'webservice' => 'wsfev1',
                    'iva_ventas' => 1,
                    'actividad_arca_id' => self::ACTIVIDAD_ARCA_ID,
                    'es_remito' => 0,
                    'updated_at' => $now,
                ]);
        }

        if ($pvId <= 0 || ! Schema::hasTable('local_venta')) {
            return;
        }

        $local = DB::table('local_venta')->where('codigo', self::LOCAL_CODIGO)->first();
        if (! $local) {
            return;
        }

        DB::table('local_venta')
            ->where('id', $local->id)
            ->update([
                'puntoventa_id' => $pvId,
                'pdf_lugar' => 'Simbad el Marino 75, Pinamar',
                'updated_at' => $now,
            ]);

        if (! Schema::hasTable('local_venta_puntoventa')) {
            return;
        }

        $pivot = DB::table('local_venta_puntoventa')
            ->where('local_venta_id', $local->id)
            ->orderByDesc('es_default')
            ->orderBy('orden')
            ->first();

        if ($pivot) {
            DB::table('local_venta_puntoventa')
                ->where('id', $pivot->id)
                ->update([
                    'puntoventa_id' => $pvId,
                    'es_default' => 1,
                    'updated_at' => $now,
                ]);
        } elseif (! DB::table('local_venta_puntoventa')
            ->where('local_venta_id', $local->id)
            ->where('puntoventa_id', $pvId)
            ->exists()) {
            DB::table('local_venta_puntoventa')->insert([
                'local_venta_id' => $local->id,
                'puntoventa_id' => $pvId,
                'es_default' => 1,
                'orden' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }
        if (! Schema::hasTable('puntoventa')) {
            return;
        }

        $pvId = (int) (DB::table('puntoventa')
            ->where('empresa_id', self::EMPRESA_ID)
            ->where('codigo', self::PV_CODIGO)
            ->value('id') ?? 0);
        if ($pvId <= 0) {
            return;
        }

        $pvCaballitoId = (int) (DB::table('puntoventa')
            ->where('empresa_id', self::EMPRESA_ID)
            ->where('codigo', '00025')
            ->value('id') ?? 0);

        if (Schema::hasTable('local_venta') && $pvCaballitoId > 0) {
            $localId = (int) (DB::table('local_venta')->where('codigo', self::LOCAL_CODIGO)->value('id') ?? 0);
            if ($localId > 0) {
                DB::table('local_venta')
                    ->where('id', $localId)
                    ->where('puntoventa_id', $pvId)
                    ->update([
                        'puntoventa_id' => $pvCaballitoId,
                        'updated_at' => now(),
                    ]);

                if (Schema::hasTable('local_venta_puntoventa')) {
                    DB::table('local_venta_puntoventa')
                        ->where('local_venta_id', $localId)
                        ->where('puntoventa_id', $pvId)
                        ->update([
                            'puntoventa_id' => $pvCaballitoId,
                            'updated_at' => now(),
                        ]);
                }
            }
        }

        if (Schema::hasTable('venta') && DB::table('venta')->where('puntoventa_id', $pvId)->exists()) {
            return;
        }

        DB::table('puntoventa')->where('id', $pvId)->delete();
    }
};
