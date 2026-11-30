<?php

namespace Tests\Unit\Support\Compras\AnitaImport;

use App\Support\Compras\AnitaImport\ComprobanteProveedorAnitaImportFormapagoSupport;
use PHPUnit\Framework\TestCase;

class ComprobanteProveedorAnitaImportFormapagoSupportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Sin base: fija el id de Efectivo que idEfectivo() leería de formapago.
        $prop = new \ReflectionProperty(ComprobanteProveedorAnitaImportFormapagoSupport::class, 'efectivoId');
        $prop->setAccessible(true);
        $prop->setValue(null, 1);
    }

    protected function tearDown(): void
    {
        ComprobanteProveedorAnitaImportFormapagoSupport::resetCache();
        parent::tearDown();
    }

    public function test_normalizar_conserva_medio_no_efectivo(): void
    {
        $this->assertSame(
            3,
            ComprobanteProveedorAnitaImportFormapagoSupport::normalizarId(3, 10, 20)
        );
    }

    public function test_elige_oc_no_efectivo_antes_que_proveedor(): void
    {
        $r = ComprobanteProveedorAnitaImportFormapagoSupport::elegirNoEfectivo(2, 3, 1);

        $this->assertSame(['id' => 2, 'origen' => 'oc'], $r);
    }

    public function test_oc_efectivo_cae_al_proveedor(): void
    {
        $r = ComprobanteProveedorAnitaImportFormapagoSupport::elegirNoEfectivo(1, 3, 1);

        $this->assertSame(['id' => 3, 'origen' => 'proveedor'], $r);
    }

    public function test_sin_oc_usa_proveedor_no_efectivo(): void
    {
        $r = ComprobanteProveedorAnitaImportFormapagoSupport::elegirNoEfectivo(null, 2, 1);

        $this->assertSame(['id' => 2, 'origen' => 'proveedor'], $r);
    }

    public function test_solo_efectivo_no_corrige(): void
    {
        $this->assertNull(
            ComprobanteProveedorAnitaImportFormapagoSupport::elegirNoEfectivo(1, 1, 1)
        );
        $this->assertNull(
            ComprobanteProveedorAnitaImportFormapagoSupport::elegirNoEfectivo(null, null, 1)
        );
        $this->assertNull(
            ComprobanteProveedorAnitaImportFormapagoSupport::elegirNoEfectivo(1, null, 1)
        );
    }
}
