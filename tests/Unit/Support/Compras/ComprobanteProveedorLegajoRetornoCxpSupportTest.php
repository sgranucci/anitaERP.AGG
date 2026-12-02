<?php

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\ComprobanteProveedorLegajoRetornoCxpSupport;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ComprobanteProveedorLegajoRetornoCxpSupportTest extends TestCase
{
    public function test_clase_expuesta_y_metodo_publico(): void
    {
        $this->assertTrue(class_exists(ComprobanteProveedorLegajoRetornoCxpSupport::class));
        $m = new ReflectionMethod(ComprobanteProveedorLegajoRetornoCxpSupport::class, 'devolverSiCorresponde');
        $this->assertTrue($m->isPublic());
        $this->assertTrue($m->isStatic());
        $this->assertSame(3, $m->getNumberOfParameters());
    }
}
