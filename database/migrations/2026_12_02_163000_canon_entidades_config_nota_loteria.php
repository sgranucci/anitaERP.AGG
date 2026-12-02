<?php

declare(strict_types=1);

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Contable\CanonEntidades\CanonEntidadesNotaSupport;
use App\Support\Contable\CanonEntidades\CanonEntidadesReglasSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Campos de presentación de la nota Lotería en canon_entidades_config + defaults BSA/KSA/RSA.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esAgg()) {
            return;
        }

        if (! Schema::hasTable('canon_entidades_config')) {
            return;
        }

        Schema::table('canon_entidades_config', function (Blueprint $table) {
            if (! Schema::hasColumn('canon_entidades_config', 'titulo_nota')) {
                $table->string('titulo_nota', 120)->nullable()->after('plantilla_bingo');
            }
            if (! Schema::hasColumn('canon_entidades_config', 'etiqueta_canon')) {
                $table->string('etiqueta_canon', 40)->nullable()->after('titulo_nota');
            }
            if (! Schema::hasColumn('canon_entidades_config', 'cheque_a_la_orden')) {
                $table->string('cheque_a_la_orden', 180)->nullable()->after('etiqueta_canon');
            }
        });

        $this->sembrarDefaults();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esAgg()) {
            return;
        }

        if (! Schema::hasTable('canon_entidades_config')) {
            return;
        }

        Schema::table('canon_entidades_config', function (Blueprint $table) {
            foreach (['cheque_a_la_orden', 'etiqueta_canon', 'titulo_nota'] as $col) {
                if (Schema::hasColumn('canon_entidades_config', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }

    private function sembrarDefaults(): void
    {
        $rows = DB::table('canon_entidades_config as c')
            ->join('empresa as e', 'e.id', '=', 'c.empresa_id')
            ->select(['c.id', 'e.nombre', 'e.codigo', 'e.nroinscripcion'])
            ->get();

        foreach ($rows as $row) {
            $cuit = preg_replace('/\D/', '', (string) ($row->nroinscripcion ?? '')) ?? '';
            $identidad = CanonEntidadesReglasSupport::resolverLegacy($cuit, (string) ($row->nombre ?? ''));
            $codigo = (string) ($identidad['codigo'] ?? '');
            if ($codigo === '') {
                $codigoEmp = strtoupper(trim((string) ($row->codigo ?? '')));
                if (in_array($codigoEmp, [
                    CanonEntidadesReglasSupport::CODIGO_BSA,
                    CanonEntidadesReglasSupport::CODIGO_KSA,
                    CanonEntidadesReglasSupport::CODIGO_RSA,
                ], true)) {
                    $codigo = $codigoEmp;
                }
            }
            if ($codigo === '') {
                continue;
            }
            $defaults = CanonEntidadesNotaSupport::defaultsPorCodigo($codigo);
            DB::table('canon_entidades_config')->where('id', (int) $row->id)->update([
                'titulo_nota' => $defaults['titulo'],
                'etiqueta_canon' => $defaults['etiqueta_corta'],
                'cheque_a_la_orden' => $defaults['cheque_a_la_orden'] !== ''
                    ? $defaults['cheque_a_la_orden']
                    : null,
                'updated_at' => now(),
            ]);
        }
    }
};
