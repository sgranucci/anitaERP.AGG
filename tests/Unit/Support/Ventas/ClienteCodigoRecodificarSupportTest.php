<?php

namespace Tests\Unit\Support\Ventas;

use App\Models\Ventas\Cliente;
use App\Support\Ventas\ClienteCodigoRecodificarSupport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class ClienteCodigoRecodificarSupportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $sqlite = (string) config('database.connections.sqlite.database');
        if (config('database.default') !== 'sqlite' || $sqlite !== ':memory:') {
            $this->markTestSkipped('Este test arma su esquema solo en sqlite en memoria.');
        }

        config([
            'app.empresa' => 'AGG',
            'cliente.SECUENCIA_GASTRONOMIA_DESDE' => 7000,
            'cliente.SECUENCIA_GASTRONOMIA_HASTA' => 7999,
            'cliente.SECUENCIA_GASTRONOMIA_2500_DESDE' => 2500,
            'cliente.SECUENCIA_GASTRONOMIA_2500_HASTA' => 2599,
        ]);

        Schema::dropIfExists('cliente');
        Schema::create('cliente', function (Blueprint $table) {
            $table->increments('id');
            $table->string('nombre')->nullable();
            $table->string('codigo')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::dropIfExists('audits');
    }

    public function test_recodifica_manual_y_libera_el_codigo_anterior(): void
    {
        $id = $this->cliente('7016', 'Eventos vip');
        $this->cliente('2511', 'Otro');

        $resultado = ClienteCodigoRecodificarSupport::recodificar($id, 'manual', null, '2512');

        $this->assertSame('7016', $resultado['codigo_anterior']);
        $this->assertSame('2512', $resultado['codigo']);
        $this->assertSame('2512', Cliente::query()->find($id)->codigo);
        $this->assertFalse(Cliente::query()->where('codigo', '7016')->exists());
    }

    public function test_rechaza_codigo_ocupado(): void
    {
        $id = $this->cliente('7016', 'Eventos vip');
        $this->cliente('2511', 'Ocupado');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ya está asignado');
        ClienteCodigoRecodificarSupport::recodificar($id, 'manual', null, '2511');
    }

    public function test_siguiente_2500_sigue_desde_el_maximo(): void
    {
        $this->cliente('2509', 'Autoservicio');
        $this->cliente('2511', 'Eventos vip');
        $id = $this->cliente('7016', 'Mal cargado');

        $resultado = ClienteCodigoRecodificarSupport::recodificar($id, 'secuencia', 'gastronomia_2500', null);

        $this->assertSame('2512', $resultado['codigo']);
    }

    private function cliente(string $codigo, string $nombre): int
    {
        return (int) DB::table('cliente')->insertGetId([
            'codigo' => $codigo,
            'nombre' => $nombre,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
