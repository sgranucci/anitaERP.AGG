<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Caja;

use App\Models\Caja\Compensacion;
use App\Support\Caja\CompensacionListadoColumnas;
use App\Support\Caja\CompensacionListadoFiltros;
use PHPUnit\Framework\TestCase;

/**
 * Tests puros (sin BD) del QBE / chips del workbench CMP.
 */
final class CompensacionListadoFiltrosTest extends TestCase
{
    public function test_estados_canonicos(): void
    {
        $this->assertSame([
            Compensacion::ESTADO_BORRADOR,
            Compensacion::ESTADO_A_APROBAR,
            Compensacion::ESTADO_POSTEADA,
            Compensacion::ESTADO_REVERTIDA,
            Compensacion::ESTADO_ANULADA,
        ], CompensacionListadoFiltros::estados());
    }

    public function test_para_query_string_chips_y_empresa(): void
    {
        $qs = CompensacionListadoFiltros::paraQueryString([
            'modo' => CompensacionListadoFiltros::MODO_TODOS,
            'valor' => '',
            'empresa_id' => 3,
            'empresa_scope' => 'una',
            'estado' => Compensacion::ESTADO_POSTEADA,
            'qbe' => ['grupos' => []],
            'sort' => [],
            'agrupar' => [],
        ]);

        $this->assertSame(3, $qs['empresa_id']);
        $this->assertSame(Compensacion::ESTADO_POSTEADA, $qs['filtro_estado']);
        $this->assertArrayNotHasKey('empresa_todas', $qs);
    }

    public function test_para_query_string_empresa_todas(): void
    {
        $qs = CompensacionListadoFiltros::paraQueryString(array_merge(
            CompensacionListadoFiltros::filtrosVacios(),
            ['empresa_scope' => 'todas']
        ));
        $this->assertSame(1, $qs['empresa_todas']);
    }

    public function test_normalizar_operador_fecha_default_entre(): void
    {
        $this->assertSame('entre', CompensacionListadoFiltros::normalizarOperador('xxx', 'fecha'));
        $this->assertSame('contiene', CompensacionListadoFiltros::normalizarOperador('xxx', 'cliente'));
        $this->assertSame('igual', CompensacionListadoFiltros::normalizarOperador('xxx', 'importe'));
    }

    public function test_columnas_recurso_y_importe_filtrable(): void
    {
        $this->assertSame('caja.compensacion', CompensacionListadoColumnas::RECURSO);
        $campos = CompensacionListadoColumnas::camposFiltrables();
        $this->assertArrayHasKey('importe', $campos);
        $this->assertSame('decimal', $campos['importe']['type']);
        $this->assertSame('compensacion.importe_compensado', $campos['importe']['column']);
    }

    public function test_valor_celda_numero_formateado(): void
    {
        $fila = (object) ['numero' => 9, 'importe_compensado' => 1234.5];
        $this->assertSame('CMP 00000009', CompensacionListadoColumnas::valorCelda($fila, 'numero'));
        $this->assertSame('1.234,50', CompensacionListadoColumnas::valorCelda($fila, 'importe'));
    }
}
