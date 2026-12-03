<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\ProveedorRetencionGananciasCargaMasivaSupport;
use PHPUnit\Framework\TestCase;

class ProveedorRetencionGananciasCargaMasivaSupportTest extends TestCase
{
    public function test_omite_tipificado_factura_a_leyenda(): void
    {
        $eval = ProveedorRetencionGananciasCargaMasivaSupport::evaluarFila([
            'retencion_factura_a_leyenda' => true,
            'retencion_propuesta_codigo' => '12',
            'retencion_propuesta_id' => 11,
            'retencion_propuesta_origen' => 'factura_a_leyenda',
            'retencion_actual_id' => 10,
            'retencion_actual_codigo' => '78',
        ]);

        $this->assertFalse($eval['aplica']);
        $this->assertSame('tipificado_factura_a_leyenda', $eval['motivo']);
    }

    public function test_omite_alta_pendiente_y_sin_padron(): void
    {
        $alta = ProveedorRetencionGananciasCargaMasivaSupport::evaluarFila([
            'retencion_propuesta_accion' => 'alta_pendiente',
            'retencion_propuesta_codigo' => '12',
            'retencion_propuesta_id' => 11,
        ]);
        $this->assertFalse($alta['aplica']);
        $this->assertSame('alta_pendiente', $alta['motivo']);

        $sinPadron = ProveedorRetencionGananciasCargaMasivaSupport::evaluarFila([
            'retencion_propuesta_codigo' => '78',
            'retencion_propuesta_id' => 10,
            'retencion_propuesta_origen' => 'fallback_abm',
            'retencion_actual_id' => 5,
        ]);
        $this->assertFalse($sinPadron['aplica']);
        $this->assertSame('sin_padron', $sinPadron['motivo']);
    }

    public function test_aplica_cuando_cambia_codigo(): void
    {
        $eval = ProveedorRetencionGananciasCargaMasivaSupport::evaluarFila([
            'retencion_factura_a_leyenda' => false,
            'retencion_propuesta_codigo' => '78',
            'retencion_propuesta_id' => 10,
            'retencion_propuesta_origen' => 'mapeo_tabla',
            'retencion_propuesta_retiene' => 'S',
            'retencion_propuesta_condicion' => 'I',
            'retencion_actual_id' => 5,
            'retencion_actual_codigo' => '55',
            'retieneganancia' => 'S',
            'condicionganancia' => 'I',
        ]);

        $this->assertTrue($eval['aplica']);
        $valores = ProveedorRetencionGananciasCargaMasivaSupport::valoresAbm([
            'retencion_factura_a_leyenda' => false,
            'retencion_propuesta_codigo' => '78',
            'retencion_propuesta_id' => 10,
            'retencion_propuesta_origen' => 'mapeo_tabla',
            'retencion_propuesta_retiene' => 'S',
            'retencion_propuesta_condicion' => 'I',
            'retencion_actual_id' => 5,
            'retencion_actual_codigo' => '55',
            'retieneganancia' => 'S',
            'condicionganancia' => 'I',
        ]);
        $this->assertSame([
            'retencionganancia_id' => 10,
            'retieneganancia' => 'S',
            'condicionganancia' => 'I',
        ], $valores);
    }
}
