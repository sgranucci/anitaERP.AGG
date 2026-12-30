<?php

namespace Tests\Unit\Support\Database;

use App\Support\Database\MigracionFacturacionSupport as Freno;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MigracionFacturacionSupportTest extends TestCase
{
    private const NUCLEO = ['venta', 'asiento_movimiento'];

    private const REFERENCIADAS = ['centrocosto', 'usuario'];

    public function test_frena_alter_sobre_tabla_de_facturacion_o_referenciada(): void
    {
        $this->assertSame(['venta'], $this->afectadas("Schema::table('venta', fn (\$t) => \$t->string('x'));"));
        $this->assertSame(['centrocosto'], $this->afectadas("Schema::table('centrocosto', fn (\$t) => \$t->string('x'));"));
        $this->assertSame(['venta'], $this->afectadas("DB::statement('ALTER TABLE `venta` ADD x INT');"));
    }

    public function test_frena_clave_foranea_nueva_hacia_venta_y_datos_en_venta(): void
    {
        $this->assertSame(['venta'], $this->afectadas("Schema::create('nueva', function (\$t) { \$t->foreign('venta_id')->references('id')->on('venta'); });"));
        $this->assertSame(['venta'], $this->afectadas("DB::table('venta')->whereNull('x')->update(['x' => 1]);"));
    }

    public function test_deja_pasar_lo_ajeno_a_la_facturacion(): void
    {
        $this->assertSame([], $this->afectadas("Schema::table('concepto_sueldos', fn (\$t) => \$t->string('x'));"));
        $this->assertSame([], $this->afectadas("Schema::create('nueva', function (\$t) { \$t->foreign('usuario_id')->references('id')->on('usuario'); });"));
        $this->assertSame([], $this->afectadas("DB::table('menu')->insert(['x' => DB::table('venta')->count()]);// Schema::table('venta')"));
    }

    public function test_ignora_down(): void
    {
        $codigo = "<?php return new class { public function up(): void { Schema::create('x', fn () => 1); }"
            ." public function down(): void { if (true) { Schema::table('venta', fn () => 1); } } };";

        $this->assertSame([], Freno::tablasAfectadas($codigo, self::NUCLEO, self::REFERENCIADAS));
    }

    public function test_nombre_variable_decide_por_los_literales(): void
    {
        $this->assertSame(['venta'], $this->afectadas("foreach (['venta', 'otra'] as \$t) { Schema::table(\$t, fn () => 1); }"));
        $this->assertSame([], $this->afectadas("foreach (['otra'] as \$t) { Schema::table(\$t, fn () => 1); }"));
    }

    public function test_ventana(): void
    {
        config(['migraciones_facturacion.desde' => '06:00', 'migraciones_facturacion.hasta' => '09:00']);

        $this->assertTrue(Freno::enVentana(Carbon::parse('2026-12-24 06:00')));
        $this->assertFalse(Freno::enVentana(Carbon::parse('2026-12-24 09:00')));
        $this->assertFalse(Freno::enVentana(Carbon::parse('2026-12-24 14:00')));
    }

    /** @return list<string> */
    private function afectadas(string $up): array
    {
        return Freno::tablasAfectadas(
            '<?php return new class { public function up(): void { '.$up."\n } };",
            self::NUCLEO,
            self::REFERENCIADAS,
        );
    }
}
