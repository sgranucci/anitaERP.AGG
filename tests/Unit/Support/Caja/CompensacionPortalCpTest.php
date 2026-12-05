<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Caja;

use App\Support\Configuracion\ArbolAprobacionContextoSupport;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Contratos del portal mail móvil CP (sin BD / sin HTTP).
 */
final class CompensacionPortalCpTest extends TestCase
{
    public function test_tipos_portal_comprobante_incluyen_cp(): void
    {
        $ref = new ReflectionClass(\App\Services\Configuracion\ArbolaprobacionService::class);
        $src = file_get_contents($ref->getFileName());
        $this->assertNotFalse($src);
        $this->assertStringContainsString("['OV', 'SP', 'PE', 'CP']", $src);
        $this->assertStringContainsString('Portal genérico (OV / SP / PE / CP)', $src);
    }

    public function test_controller_confirma_cp(): void
    {
        $src = file_get_contents(
            (new ReflectionClass(\App\Http\Controllers\Configuracion\ArbolaprobacionController::class))->getFileName()
        );
        $this->assertNotFalse($src);
        $this->assertStringContainsString("'tipocomprobante' => 'required|string|in:OV,SP,PE,CP'", $src);
        $this->assertStringContainsString("['OV', 'SP', 'PE', 'PP', 'CP']", $src);
    }

    public function test_etiqueta_cp(): void
    {
        $this->assertSame('Compensación cliente-proveedor', ArbolAprobacionContextoSupport::etiquetaTipo('CP'));
    }
}
