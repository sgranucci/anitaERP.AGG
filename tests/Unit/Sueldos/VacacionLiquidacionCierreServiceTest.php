<?php

namespace Tests\Unit\Sueldos;

use App\Models\Sueldos\Empleado_Cuota_Movimiento_Sueldos;
use App\Models\Sueldos\Liquidacion_Sueldos;
use App\Services\Sueldos\VacacionLiquidacionCierreService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VacacionLiquidacionCierreServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $sqlite = (string) config('database.connections.sqlite.database');
        if (config('database.default') !== 'sqlite' || $sqlite !== ':memory:') {
            $this->markTestSkipped('Este test arma su esquema solo en sqlite en memoria.');
        }
        $this->esquema();
    }

    public function test_cerrar_marca_liquidada_y_amarra_la_novedad_reabrir_vuelve_a_tomada(): void
    {
        $tipoVac = $this->tipo('vacaciones', false);
        $tipoEnf = $this->tipo('enfermedad', false);
        DB::table('liquidacion_recibo_sueldos')->insert([
            ['liquidacion_id' => 10, 'empleado_id' => 5],
        ]);

        $enVentana = $this->ausencia($tipoVac, 5, 'tomada', '2026-11-18', 1);
        $planificada = $this->ausencia($tipoVac, 5, 'planificada', '2026-11-20', 1);
        $otraQuincena = $this->ausencia($tipoVac, 5, 'tomada', '2026-11-02', 1);
        $adelanto = $this->ausencia($tipoVac, 5, 'tomada', '2026-11-18', 2);
        $yaLiquidada = $this->ausencia($tipoVac, 5, 'liquidada', '2026-11-18', 1);
        $sinRecibo = $this->ausencia($tipoVac, 6, 'tomada', '2026-11-18', 1);
        $enfermedad = $this->ausencia($tipoEnf, 5, 'tomada', '2026-11-18', null);

        $novTramo = $this->novedad(5, 422, 'activa', null, '2026-11-18', $enVentana);
        $novAnulada = $this->novedad(5, 422, 'anulada', null, '2026-11-18', $enVentana);
        $novSuelta = $this->novedad(5, 422, 'activa', null, '2026-11-19', null);
        $novFuera = $this->novedad(5, 422, 'activa', null, '2026-10-01', null);
        $novOtroConcepto = $this->novedad(5, 100, 'activa', null, '2026-11-19', null);
        $novOtraCorrida = $this->novedad(5, 422, 'activa', 99, '2026-11-19', null);
        $novSinRecibo = $this->novedad(6, 422, 'activa', null, '2026-11-19', null);
        $novManualFuera = $this->novedad(5, 422, 'activa', 10, '2026-10-05', null);

        $servicio = app(VacacionLiquidacionCierreService::class);
        $liq = $this->corrida('vacaciones', false);

        $servicio->confirmar($liq);

        $this->assertSame('liquidada', $this->estado($enVentana));
        $this->assertSame(10, $this->liqAusencia($enVentana));
        $this->assertSame('liquidada', $this->estado($planificada));
        $this->assertSame('tomada', $this->estado($otraQuincena));
        $this->assertSame('tomada', $this->estado($adelanto));
        $this->assertSame('liquidada', $this->estado($yaLiquidada));
        $this->assertNull($this->liqAusencia($yaLiquidada));
        $this->assertSame('tomada', $this->estado($sinRecibo));
        $this->assertSame('tomada', $this->estado($enfermedad));

        $this->assertSame(10, $this->liqNovedad($novTramo));
        $this->assertNull($this->liqNovedad($novAnulada));
        $this->assertSame(10, $this->liqNovedad($novSuelta));
        $this->assertNull($this->liqNovedad($novFuera));
        $this->assertNull($this->liqNovedad($novOtroConcepto));
        $this->assertSame(99, $this->liqNovedad($novOtraCorrida));
        $this->assertNull($this->liqNovedad($novSinRecibo));
        $this->assertSame(10, $this->liqNovedad($novManualFuera));

        $this->assertNotNull(
            Empleado_Cuota_Movimiento_Sueldos::query()
                ->where('ausencia_id', $planificada)
                ->where('origen', 'consumo')
                ->first()
        );

        $servicio->revertir($liq);

        $this->assertSame('tomada', $this->estado($enVentana));
        $this->assertNull($this->liqAusencia($enVentana));
        $this->assertSame('tomada', $this->estado($planificada));
        $this->assertSame('liquidada', $this->estado($yaLiquidada));
        $this->assertNull($this->liqAusencia($yaLiquidada));
        $this->assertNull($this->liqNovedad($novTramo));
        $this->assertNull($this->liqNovedad($novSuelta));
        $this->assertSame(99, $this->liqNovedad($novOtraCorrida));
        $this->assertSame(10, $this->liqNovedad($novManualFuera));
    }

    public function test_corrida_mensual_o_simulacion_no_toca_el_tramo(): void
    {
        $tipoVac = $this->tipo('vacaciones', false);
        DB::table('liquidacion_recibo_sueldos')->insert([
            ['liquidacion_id' => 10, 'empleado_id' => 5],
        ]);
        $ausencia = $this->ausencia($tipoVac, 5, 'tomada', '2026-11-18', 1);
        $servicio = app(VacacionLiquidacionCierreService::class);

        $servicio->confirmar($this->corrida('mensual', false));
        $this->assertSame('tomada', $this->estado($ausencia));

        $servicio->confirmar($this->corrida('vacaciones', true));
        $this->assertSame('tomada', $this->estado($ausencia));
        $this->assertNull($this->liqAusencia($ausencia));
    }

    private function corrida(string $tipo, bool $simulacion): Liquidacion_Sueldos
    {
        $liq = new Liquidacion_Sueldos;
        $liq->id = 10;
        $liq->tipo = $tipo;
        $liq->tipo_vacaciones = Liquidacion_Sueldos::TIPO_VACACIONES_PLUS;
        $liq->periodo_desde = '2026-11-16';
        $liq->periodo_hasta = '2026-11-30';
        $liq->simulacion = $simulacion;

        return $liq;
    }

    private function tipo(string $categoria, bool $afectaSaldo): int
    {
        return (int) DB::table('tipo_ausencia_sueldos')->insertGetId([
            'categoria' => $categoria,
            'afecta_saldo_vacaciones' => $afectaSaldo ? 1 : 0,
            'nombre' => $categoria,
        ]);
    }

    private function ausencia(int $tipoId, int $empleadoId, string $estado, string $desde, ?int $modalidad): int
    {
        return (int) DB::table('empleado_ausencia_sueldos')->insertGetId([
            'empleado_id' => $empleadoId,
            'tipo_ausencia_id' => $tipoId,
            'fecha_desde' => $desde,
            'fecha_hasta' => $desde,
            'dias' => 7,
            'estado' => $estado,
            'modalidad_vacaciones' => $modalidad,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function novedad(int $empleadoId, int $codigo, string $estado, ?int $liquidacionId, string $desde, ?int $ausenciaId): int
    {
        return (int) DB::table('novedad_sueldos')->insertGetId([
            'empleado_id' => $empleadoId,
            'concepto_codigo' => $codigo,
            'estado' => $estado,
            'liquidacion_id' => $liquidacionId,
            'ausencia_id' => $ausenciaId,
            'fecha_desde' => $desde,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function estado(int $id): ?string
    {
        return DB::table('empleado_ausencia_sueldos')->where('id', $id)->value('estado');
    }

    private function liqAusencia(int $id): ?int
    {
        $v = DB::table('empleado_ausencia_sueldos')->where('id', $id)->value('liquidacion_id');

        return $v === null ? null : (int) $v;
    }

    private function liqNovedad(int $id): ?int
    {
        $v = DB::table('novedad_sueldos')->where('id', $id)->value('liquidacion_id');

        return $v === null ? null : (int) $v;
    }

    private function esquema(): void
    {
        Schema::dropIfExists('empleado_cuota_movimiento_sueldos');
        Schema::dropIfExists('liquidacion_recibo_sueldos');
        Schema::dropIfExists('novedad_sueldos');
        Schema::dropIfExists('empleado_ausencia_sueldos');
        Schema::dropIfExists('tipo_ausencia_sueldos');
        Schema::create('tipo_ausencia_sueldos', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('categoria', 20);
            $table->boolean('afecta_saldo_vacaciones')->default(false);
            $table->string('nombre', 60)->nullable();
        });
        Schema::create('empleado_ausencia_sueldos', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('empleado_id');
            $table->unsignedBigInteger('tipo_ausencia_id');
            $table->date('fecha_desde');
            $table->date('fecha_hasta');
            $table->decimal('dias', 8, 2)->default(0);
            $table->string('estado', 15);
            $table->unsignedTinyInteger('modalidad_vacaciones')->nullable();
            $table->unsignedBigInteger('liquidacion_id')->nullable();
            $table->timestamps();
        });
        Schema::create('novedad_sueldos', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('empleado_id');
            $table->unsignedInteger('concepto_codigo');
            $table->string('estado', 20);
            $table->unsignedBigInteger('liquidacion_id')->nullable();
            $table->unsignedBigInteger('ausencia_id')->nullable();
            $table->date('fecha_desde')->nullable();
            $table->timestamps();
        });
        Schema::create('liquidacion_recibo_sueldos', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('liquidacion_id');
            $table->unsignedBigInteger('empleado_id');
        });
        Schema::create('empleado_cuota_movimiento_sueldos', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('empleado_id');
            $table->unsignedSmallInteger('anio_periodo');
            $table->string('origen', 20);
            $table->date('fecha');
            $table->decimal('dias', 8, 2)->default(0);
            $table->unsignedBigInteger('ausencia_id')->nullable();
            $table->string('descripcion', 150)->nullable();
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->timestamps();
        });
    }
}
