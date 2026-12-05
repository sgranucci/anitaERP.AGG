<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Caja;

use App\Services\Caja\CompensacionAnitaSyncService;
use App\Services\Caja\CompensacionResidualService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Contratos residual / rollback duro (sin BD).
 */
final class CompensacionResidualMinimoTest extends TestCase
{
    public function test_estados_anita_sync(): void
    {
        $this->assertSame('PENDIENTE', CompensacionAnitaSyncService::ESTADO_PENDIENTE);
        $this->assertSame('OK', CompensacionAnitaSyncService::ESTADO_OK);
        $this->assertSame('ERROR', CompensacionAnitaSyncService::ESTADO_ERROR);
    }

    public function test_service_posteo_menciona_rollback_duro(): void
    {
        $src = file_get_contents(
            (new ReflectionClass(\App\Services\Caja\CompensacionService::class))->getFileName()
        );
        $this->assertNotFalse($src);
        $this->assertStringContainsString('anita_rollback_duro', $src);
        $this->assertStringContainsString('rollback duro', $src);
    }

    public function test_residual_service_existe_y_metodos(): void
    {
        $ref = new ReflectionClass(CompensacionResidualService::class);
        $this->assertTrue($ref->hasMethod('crearBorrador'));
        $this->assertTrue($ref->hasMethod('info'));
    }
}
