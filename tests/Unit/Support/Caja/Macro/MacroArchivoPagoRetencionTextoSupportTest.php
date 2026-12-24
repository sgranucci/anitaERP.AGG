<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Caja\Macro;

use App\Support\Caja\Macro\MacroArchivoPagoRetencionTextoSupport;
use PHPUnit\Framework\TestCase;

class MacroArchivoPagoRetencionTextoSupportTest extends TestCase
{
    public function test_comprobantes_aplicados_muestran_numero_completo_y_moneda(): void
    {
        $filas = MacroArchivoPagoRetencionTextoSupport::desdeComprobantes(
            'OPP-0001-00126643',
            [[
                'tipo_apli' => 'FIS',
                'letra' => 'A',
                'sucursal' => 10,
                'nro' => 6129,
                'monto_ap' => 4602.84,
                'moneda' => 'USD',
            ]],
            'SECORNEJO'
        );

        $this->assertCount(3, $filas);
        $this->assertSame(90, $filas[0]['tipo_id']);
        $this->assertSame(99, $filas[0]['zona_id']);
        $this->assertSame('COMPROBANTES APLICADOS', $filas[0]['texto']);
        $this->assertStringContainsString('Nro. documento', $filas[1]['texto']);
        $this->assertStringContainsString('Moneda', $filas[1]['texto']);
        $this->assertStringContainsString('FIS A-00010-00006129', $filas[2]['texto']);
        $this->assertStringContainsString('4602.84', $filas[2]['texto']);
        $this->assertStringContainsString('USD', $filas[2]['texto']);
        $this->assertStringNotContainsString('00000000', $filas[2]['texto']);
        $this->assertLessThanOrEqual(120, strlen($filas[2]['texto']));
    }

    public function test_moneda_anita_y_erp(): void
    {
        $this->assertSame('ARS', MacroArchivoPagoRetencionTextoSupport::monedaDesdeCodigoAnita(1));
        $this->assertSame('USD', MacroArchivoPagoRetencionTextoSupport::monedaDesdeCodigoAnita(2));
        $this->assertSame('EUR', MacroArchivoPagoRetencionTextoSupport::monedaDesdeCodigoAnita(3));
        $this->assertSame('USD', MacroArchivoPagoRetencionTextoSupport::monedaDesdeErp(2, 'DOL'));
        $this->assertSame('ARS', MacroArchivoPagoRetencionTextoSupport::monedaDesdeErp(1, 'PES'));
        $this->assertSame('EUR', MacroArchivoPagoRetencionTextoSupport::monedaDesdeErp(3, 'EUR'));
    }
}
