<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Caja;

use App\Support\Caja\CompensacionAnitaMapper;
use App\Traits\Configuracion\ArbolaprobacionTrait;
use PHPUnit\Framework\TestCase;

/**
 * Tests puros (sin BD) del mapeo Anita CMP y del enum de árbol CP.
 */
final class CompensacionAnitaMapperTest extends TestCase
{
    public function test_tipo_letra_sucursal_cmp(): void
    {
        $this->assertSame('CMP', CompensacionAnitaMapper::TIPO);
        $this->assertSame('X', CompensacionAnitaMapper::LETRA);
        $this->assertSame(0, CompensacionAnitaMapper::SUCURSAL);
    }

    public function test_where_climov_incluye_clave_documento(): void
    {
        $where = CompensacionAnitaMapper::whereClimov([
            'tipo' => 'CMP',
            'letra' => 'X',
            'sucursal' => 0,
            'numero' => 42,
            'empresa' => 1,
        ], true);

        $this->assertStringContainsString("cliv_tipo     = 'CMP'", $where);
        $this->assertStringContainsString("cliv_nro      = '42'", $where);
        $this->assertStringContainsString("cliv_empresa = '1'", $where);
    }

    public function test_where_promov_incluye_clave_documento(): void
    {
        $where = CompensacionAnitaMapper::wherePromov([
            'proveedor' => '123',
            'tipo' => 'CMP',
            'letra' => 'X',
            'sucursal' => 0,
            'numero' => 7,
        ]);

        $this->assertStringContainsString("prov_tipo = 'CMP'", $where);
        $this->assertStringContainsString("prov_nro = '7'", $where);
        $this->assertStringContainsString("prov_proveedor = '123'", $where);
    }

    public function test_enum_arbol_incluye_cp(): void
    {
        $valores = array_column(ArbolaprobacionTraitDummy::$enumTipoArbol, 'valor');
        $this->assertContains('CP', $valores);
        $idx = array_search('CP', $valores, true);
        $this->assertSame('Compensación cliente-proveedor', ArbolaprobacionTraitDummy::$enumTipoArbol[$idx]['nombre']);
    }
}

/** @internal */
final class ArbolaprobacionTraitDummy
{
    use ArbolaprobacionTrait;
}
