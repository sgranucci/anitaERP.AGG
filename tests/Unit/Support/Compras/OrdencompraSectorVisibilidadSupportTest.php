<?php

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\OrdencompraSectorVisibilidadSupport;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrdencompraSectorVisibilidadSupportTest extends TestCase
{
    public function test_ve_todos_no_restringe_sector(): void
    {
        $this->assertNull(OrdencompraSectorVisibilidadSupport::idSectorParaFiltro(12, true));
        $this->assertNull(OrdencompraSectorVisibilidadSupport::idSectorParaFiltro(null, true));
    }

    public function test_sin_ver_todos_usa_el_sector_del_usuario(): void
    {
        $this->assertSame(12, OrdencompraSectorVisibilidadSupport::idSectorParaFiltro(12, false));
    }

    public function test_sin_ver_todos_y_sin_sector_no_ve_nada(): void
    {
        $this->assertSame(0, OrdencompraSectorVisibilidadSupport::idSectorParaFiltro(null, false));
        $this->assertSame(0, OrdencompraSectorVisibilidadSupport::idSectorParaFiltro(0, false));
    }

    public function test_aplicar_filtro_con_id_cero_deja_la_consulta_vacia(): void
    {
        $query = DB::table('ordencompra');
        OrdencompraSectorVisibilidadSupport::aplicarFiltroConId(
            $query,
            'ordencompra.sector_legajocompra_id',
            0
        );

        $this->assertStringContainsString('1 = 0', $query->toSql());
    }

    public function test_aplicar_filtro_con_sector_restringe_la_columna(): void
    {
        $query = DB::table('ordencompra');
        OrdencompraSectorVisibilidadSupport::aplicarFiltroConId(
            $query,
            'ordencompra.sector_legajocompra_id',
            7
        );

        $sql = $query->toSql();
        $this->assertStringContainsString('sector_legajocompra_id', $sql);
        $this->assertSame([7], $query->getBindings());
    }

    public function test_aplicar_filtro_nulo_no_agrega_recorte(): void
    {
        $query = DB::table('ordencompra');
        OrdencompraSectorVisibilidadSupport::aplicarFiltroConId(
            $query,
            'ordencompra.sector_legajocompra_id',
            null
        );

        $this->assertStringNotContainsString('sector_legajocompra_id', $query->toSql());
        $this->assertStringNotContainsString('1 = 0', $query->toSql());
    }

    public function test_slugs_extra_incluye_permiso_centrocosto(): void
    {
        $menuId = (int) (DB::table('menu')->where('url', 'compras/ordencompra')->value('id') ?? 0);
        if ($menuId <= 0) {
            $this->markTestSkipped('No hay menú compras/ordencompra en este entorno.');
        }

        $slugs = OrdencompraSectorVisibilidadSupport::slugsExtraParaMenuIds([$menuId]);

        $this->assertContains(OrdencompraSectorVisibilidadSupport::PERMISO_VER_TODOS, $slugs);
        $this->assertContains(OrdencompraSectorVisibilidadSupport::PERMISO_VER_CENTROCOSTO, $slugs);
    }

    public function test_sin_recorte_documentos_oc_esta_en_alcance(): void
    {
        // Sin Auth/permisos de CC: no restringe documentos por alcance OC.
        $this->assertFalse(OrdencompraSectorVisibilidadSupport::debeRestringirDocumentosPorAlcanceOc());
        $this->assertTrue(OrdencompraSectorVisibilidadSupport::ocEstaEnAlcance(null));
        $this->assertTrue(OrdencompraSectorVisibilidadSupport::ocEstaEnAlcance(0));
        $this->assertTrue(OrdencompraSectorVisibilidadSupport::comprobanteEstaEnAlcance(0));
        $this->assertTrue(OrdencompraSectorVisibilidadSupport::pagoEstaEnAlcance(0));
    }

    public function test_aplicar_filtro_pago_via_oc_sin_recorte_no_toca_sql(): void
    {
        $query = DB::table('pagoproveedor as pp');
        OrdencompraSectorVisibilidadSupport::aplicarFiltroListadoPagoViaOc($query, 'pp.id');

        $this->assertStringNotContainsString('pagoproveedor_comprobante', $query->toSql());
        $this->assertStringNotContainsString('0 = 1', $query->toSql());
    }
}
