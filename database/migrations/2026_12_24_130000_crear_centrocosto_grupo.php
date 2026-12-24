<?php

use App\Support\Contable\MovCcostoListadoFiltros;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Maestro de grupos de centros de costo y asignación en cada centro.
 * Conserva grupo_codigo / grupo_nombre desnormalizados para reportes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('centrocosto_grupo')) {
            Schema::create('centrocosto_grupo', function (Blueprint $table) {
                $table->id();
                $table->string('codigo', 10);
                $table->string('nombre', 80);
                $table->timestamps();
                $table->unique('codigo', 'uk_centrocosto_grupo_codigo');
            });
        }

        if (Schema::hasTable('centrocosto') && ! Schema::hasColumn('centrocosto', 'centrocosto_grupo_id')) {
            Schema::table('centrocosto', function (Blueprint $table) {
                $table->unsignedBigInteger('centrocosto_grupo_id')->nullable()->after('tipoiva');
                $table->foreign('centrocosto_grupo_id', 'fk_centrocosto_grupo')
                    ->references('id')->on('centrocosto_grupo')->onDelete('restrict');
            });
        }

        $this->backfillDesdeColumnas();
    }

    public function down(): void
    {
        if (Schema::hasTable('centrocosto') && Schema::hasColumn('centrocosto', 'centrocosto_grupo_id')) {
            Schema::table('centrocosto', function (Blueprint $table) {
                $table->dropForeign('fk_centrocosto_grupo');
                $table->dropColumn('centrocosto_grupo_id');
            });
        }

        Schema::dropIfExists('centrocosto_grupo');
    }

    private function backfillDesdeColumnas(): void
    {
        if (! Schema::hasTable('centrocosto_grupo')
            || ! Schema::hasTable('centrocosto')
            || ! Schema::hasColumn('centrocosto', 'grupo_codigo')
            || ! Schema::hasColumn('centrocosto', 'centrocosto_grupo_id')) {
            return;
        }

        $ahora = now();
        $filas = DB::table('centrocosto')
            ->whereNotNull('grupo_codigo')
            ->where('grupo_codigo', '!=', '')
            ->orderBy('id')
            ->get(['grupo_codigo', 'grupo_nombre']);

        $nombrePorCodigo = [];
        foreach ($filas as $fila) {
            $codigo = MovCcostoListadoFiltros::normalizarGrupo((string) $fila->grupo_codigo);
            if ($codigo === '' || $codigo === '0') {
                continue;
            }
            $nombre = trim((string) ($fila->grupo_nombre ?? ''));
            if (! isset($nombrePorCodigo[$codigo])) {
                $nombrePorCodigo[$codigo] = $nombre !== '' ? $nombre : ('Grupo '.$codigo);
            } elseif ($nombrePorCodigo[$codigo] === ('Grupo '.$codigo) && $nombre !== '') {
                $nombrePorCodigo[$codigo] = $nombre;
            }
        }

        foreach ($nombrePorCodigo as $codigo => $nombre) {
            $existe = DB::table('centrocosto_grupo')->where('codigo', $codigo)->exists();
            if ($existe) {
                continue;
            }
            DB::table('centrocosto_grupo')->insert([
                'codigo' => $codigo,
                'nombre' => mb_substr($nombre, 0, 80),
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }

        $idPorCodigo = DB::table('centrocosto_grupo')->pluck('id', 'codigo');
        $centros = DB::table('centrocosto')->get(['id', 'grupo_codigo', 'centrocosto_grupo_id']);
        foreach ($centros as $cc) {
            if ((int) ($cc->centrocosto_grupo_id ?? 0) > 0) {
                continue;
            }
            $codigo = MovCcostoListadoFiltros::normalizarGrupo((string) ($cc->grupo_codigo ?? ''));
            if ($codigo === '' || $codigo === '0' || ! isset($idPorCodigo[$codigo])) {
                continue;
            }
            $grupoId = (int) $idPorCodigo[$codigo];
            $nombre = (string) (DB::table('centrocosto_grupo')->where('id', $grupoId)->value('nombre') ?? '');
            DB::table('centrocosto')->where('id', $cc->id)->update([
                'centrocosto_grupo_id' => $grupoId,
                'grupo_codigo' => $codigo,
                'grupo_nombre' => $nombre !== '' ? $nombre : null,
            ]);
        }
    }
};
