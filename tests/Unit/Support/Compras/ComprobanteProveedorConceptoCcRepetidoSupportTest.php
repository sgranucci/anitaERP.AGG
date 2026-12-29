<?php

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\ComprobanteProveedorConceptoCcRepetidoSupport;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ComprobanteProveedorConceptoCcRepetidoSupportTest extends TestCase
{
    public function test_detecta_prorrateo_colapsado_con_centavos_de_redondeo(): void
    {
        $this->assertTrue(ComprobanteProveedorConceptoCcRepetidoSupport::esRepartoColapsado([
            137488.91, 137488.91, 137488.93,
        ]));
    }

    public function test_no_marca_renglones_del_mismo_cc_con_importes_distintos(): void
    {
        $this->assertFalse(ComprobanteProveedorConceptoCcRepetidoSupport::esRepartoColapsado([
            361.20, 24090.00, 15000.00,
        ]));
    }

    public function test_rechaza_mismo_concepto_mismo_cc_e_importes_iguales(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('prorrateo');

        ComprobanteProveedorConceptoCcRepetidoSupport::assertLineasConcepto([
            ['concepto_ivacompra_id' => 15, 'cuentacontabledebe_id' => 10, 'centrocosto_id' => 22, 'monto' => 100.00],
            ['concepto_ivacompra_id' => 15, 'cuentacontabledebe_id' => 10, 'centrocosto_id' => 22, 'monto' => 100.00],
        ], self::maneja(...));
    }

    public function test_acepta_mismo_concepto_en_centros_distintos(): void
    {
        ComprobanteProveedorConceptoCcRepetidoSupport::assertLineasConcepto([
            ['concepto_ivacompra_id' => 15, 'cuentacontabledebe_id' => 10, 'centrocosto_id' => 22, 'monto' => 100.00],
            ['concepto_ivacompra_id' => 15, 'cuentacontabledebe_id' => 10, 'centrocosto_id' => 8, 'monto' => 100.00],
        ], self::maneja(...));

        $this->assertTrue(true);
    }

    public function test_acepta_mismo_concepto_mismo_cc_si_los_importes_difieren(): void
    {
        ComprobanteProveedorConceptoCcRepetidoSupport::assertLineasConcepto([
            ['concepto_ivacompra_id' => 15, 'cuentacontabledebe_id' => 10, 'centrocosto_id' => 22, 'monto' => 100.00],
            ['concepto_ivacompra_id' => 15, 'cuentacontabledebe_id' => 10, 'centrocosto_id' => 22, 'monto' => 250.00],
        ], self::maneja(...));

        $this->assertTrue(true);
    }

    public function test_rechaza_debe_gasto_repetido_en_el_mismo_cc(): void
    {
        $this->expectException(RuntimeException::class);

        ComprobanteProveedorConceptoCcRepetidoSupport::assertLineasDebeGasto([
            ['cuentacontable_id' => 10, 'centrocosto_id' => 22, 'importe' => 50.00],
            ['cuentacontable_id' => 10, 'centrocosto_id' => 22, 'importe' => 50.00],
        ], self::maneja(...));
    }

    public function test_acepta_mismo_concepto_y_centro_en_cuentas_distintas(): void
    {
        $this->assertSame([], ComprobanteProveedorConceptoCcRepetidoSupport::repetidosConcepto([
            ['concepto_ivacompra_id' => 15, 'cuentacontabledebe_id' => 10, 'centrocosto_id' => 22, 'monto' => 100.00],
            ['concepto_ivacompra_id' => 15, 'cuentacontabledebe_id' => 11, 'centrocosto_id' => 22, 'monto' => 100.00],
        ], self::maneja(...)));
    }

    public function test_ignora_cuentas_que_no_manejan_centro(): void
    {
        $this->assertSame([], ComprobanteProveedorConceptoCcRepetidoSupport::repetidosDebeGasto([
            ['cuentacontable_id' => 99, 'centrocosto_id' => 22, 'importe' => 50.00],
            ['cuentacontable_id' => 99, 'centrocosto_id' => 22, 'importe' => 50.00],
        ], self::maneja(...)));
    }

    public function test_informa_la_repeticion_con_importes_distintos(): void
    {
        $repetidos = ComprobanteProveedorConceptoCcRepetidoSupport::repetidosConcepto([
            ['concepto_ivacompra_id' => 15, 'cuentacontabledebe_id' => 10, 'centrocosto_id' => 22, 'monto' => 100.00],
            ['concepto_ivacompra_id' => 15, 'cuentacontabledebe_id' => 10, 'centrocosto_id' => 22, 'monto' => 250.00],
        ], self::maneja(...));

        $this->assertSame([[
            'concepto_id' => 15,
            'cuenta_id' => 10,
            'centro_id' => 22,
            'importes' => [100.00, 250.00],
        ]], $repetidos);
    }

    private static function maneja(int $cuentaId): bool
    {
        return $cuentaId !== 99;
    }
}
