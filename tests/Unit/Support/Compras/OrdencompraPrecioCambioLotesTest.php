<?php

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\OrdencompraPrecioCambioSupport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * El export completo de OC pasaba todos los ids de línea en un solo IN
 * y MySQL lo rechazaba (1390, más de 65.535 parámetros).
 */
class OrdencompraPrecioCambioLotesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('ordencompra_articulo', function (Blueprint $t) {
            $t->integer('id')->primary();
            $t->integer('ordencompra_id');
            $t->decimal('precio', 22, 4);
        });
        Schema::create('ordencompra_articulo_precio_historia', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('ordencompra_id');
        });
        Schema::create('audits', function (Blueprint $t) {
            $t->increments('id');
            $t->string('auditable_type');
            $t->integer('auditable_id');
            $t->string('event');
            $t->text('old_values')->nullable();
            $t->text('new_values')->nullable();
        });
    }

    public function test_detecta_cambios_en_todos_los_lotes_sin_pasar_el_tope_de_parametros(): void
    {
        // 2.500 OC con 2 líneas cada una: varios lotes de OC y varios de líneas.
        $lineas = [];
        for ($oc = 1; $oc <= 2500; $oc++) {
            $lineas[] = ['id' => $oc * 2 - 1, 'ordencompra_id' => $oc, 'precio' => 100];
            $lineas[] = ['id' => $oc * 2, 'ordencompra_id' => $oc, 'precio' => 100];
        }
        foreach (array_chunk($lineas, 200) as $lote) {
            DB::table('ordencompra_articulo')->insert($lote);
        }

        DB::table('ordencompra_articulo_precio_historia')->insert(['ordencompra_id' => 5]);
        $this->auditar(1200 * 2, 'updated', ['precio' => 90], ['precio' => 100]);
        $this->auditar(2500 * 2, 'created', [], ['precio' => 80]);
        $this->auditar(2400 * 2, 'created', [], ['precio' => 100]);
        $this->auditar(2300 * 2, 'updated', ['cantidad' => 1], ['cantidad' => 2]);

        $maxParametros = 0;
        DB::listen(function ($query) use (&$maxParametros) {
            $maxParametros = max($maxParametros, count($query->bindings));
        });

        $marcadas = OrdencompraPrecioCambioSupport::idsOcConCambio(range(1, 2500));

        $ids = array_keys($marcadas);
        sort($ids);
        self::assertSame([5, 1200, 2500], $ids);
        self::assertGreaterThan(0, $maxParametros);
        self::assertLessThanOrEqual(1010, $maxParametros);
    }

    private function auditar(int $lineaId, string $evento, array $old, array $new): void
    {
        DB::table('audits')->insert([
            'auditable_type' => OrdencompraPrecioCambioSupport::AUDITABLE_LINEA,
            'auditable_id' => $lineaId,
            'event' => $evento,
            'old_values' => json_encode($old),
            'new_values' => json_encode($new),
        ]);
    }
}
