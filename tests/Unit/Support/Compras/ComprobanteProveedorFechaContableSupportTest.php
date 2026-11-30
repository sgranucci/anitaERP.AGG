<?php

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\ComprobanteProveedorFechaContableSupport;
use PHPUnit\Framework\TestCase;

class ComprobanteProveedorFechaContableSupportTest extends TestCase
{
    public function test_payload_con_fechaiva_usa_contabilizacion(): void
    {
        $this->assertSame(
            '2026-08-12',
            ComprobanteProveedorFechaContableSupport::fechaYmdDesdePayload([
                'fechaiva' => '2026-08-12',
                'fechacomprobante' => '2026-07-22',
            ])
        );
    }

    public function test_payload_sin_fechaiva_no_usa_fechacomprobante(): void
    {
        $this->assertNotSame(
            '2026-07-22',
            ComprobanteProveedorFechaContableSupport::fechaYmdDesdePayload([
                'fechacomprobante' => '2026-07-22',
            ])
        );
    }

    public function test_fecha_comprobante_dentro_de_30_dias_pasa(): void
    {
        ComprobanteProveedorFechaContableSupport::assertFechaComprobanteNoExcesivamenteFutura(
            '2026-09-10',
            '2026-08-23',
            30,
            2000
        );
        $this->assertTrue(true);
    }

    public function test_fecha_comprobante_pasada_siempre_pasa(): void
    {
        ComprobanteProveedorFechaContableSupport::assertFechaComprobanteNoExcesivamenteFutura(
            '2026-01-02',
            '2026-08-23',
            30,
            2000
        );
        $this->assertTrue(true);
    }

    public function test_fecha_comprobante_anio_0026_corta(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('año anterior a 2000');
        ComprobanteProveedorFechaContableSupport::assertFechaComprobanteNoExcesivamenteFutura(
            '0026-10-03',
            '2026-10-26',
            30,
            2000
        );
    }

    public function test_alta_ferli_ia_contabiliza_en_fecha_de_factura(): void
    {
        $this->assertSame(
            '2026-10-02',
            ComprobanteProveedorFechaContableSupport::fechaContabilizacionEnAlta(
                '2026-10-02',
                true,
                '2026-10-21',
            )
        );
    }

    public function test_alta_ferli_ia_no_contabiliza_despues_de_hoy(): void
    {
        $this->assertSame(
            '2026-10-21',
            ComprobanteProveedorFechaContableSupport::fechaContabilizacionEnAlta(
                '2026-10-25',
                true,
                '2026-10-21',
            )
        );
    }

    public function test_alta_sin_ferli_ia_contabiliza_hoy(): void
    {
        $this->assertSame(
            '2026-10-21',
            ComprobanteProveedorFechaContableSupport::fechaContabilizacionEnAlta(
                '2026-10-02',
                false,
                '2026-10-21',
            )
        );
    }

    public function test_vencimiento_ausente_usa_el_ancla(): void
    {
        $this->assertSame(
            '2026-10-02',
            ComprobanteProveedorFechaContableSupport::vencimientoOContabilizacion(null, '2026-10-02')
        );
        $this->assertSame(
            '2026-11-15',
            ComprobanteProveedorFechaContableSupport::vencimientoOContabilizacion('2026-11-15', '2026-10-02')
        );
    }

    public function test_fecha_contabilizacion_hacia_atras_pasa(): void
    {
        $this->assertSame(
            '2026-09-30',
            ComprobanteProveedorFechaContableSupport::fechaNoPosterior('2026-09-30', '2026-10-01')
        );
    }

    public function test_fecha_contabilizacion_igual_al_tope_pasa(): void
    {
        $this->assertSame(
            '2026-10-01',
            ComprobanteProveedorFechaContableSupport::fechaNoPosterior('2026-10-01', '2026-10-01')
        );
    }

    public function test_fecha_contabilizacion_vacia_queda_en_el_tope(): void
    {
        $this->assertSame(
            '2026-10-05',
            ComprobanteProveedorFechaContableSupport::fechaNoPosterior(null, '2026-10-05')
        );
    }

    public function test_fecha_contabilizacion_hacia_adelante_corta(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('no puede ser posterior');
        ComprobanteProveedorFechaContableSupport::fechaNoPosterior('2026-10-06', '2026-10-05');
    }

    public function test_techo_no_adelanta_si_la_grabada_ya_cubre_el_comprobante(): void
    {
        $this->assertSame(
            '2026-10-02',
            ComprobanteProveedorFechaContableSupport::techoContabilizacion(
                '2026-10-09',
                '2026-10-02',
                '2026-10-01',
                '2026-10-01'
            )
        );
    }

    public function test_techo_sube_hasta_la_fecha_del_comprobante(): void
    {
        $this->assertSame(
            '2026-10-01',
            ComprobanteProveedorFechaContableSupport::techoContabilizacion(
                '2026-10-09',
                '2026-09-28',
                '2026-10-01',
                null
            )
        );
    }

    public function test_techo_sube_al_primer_dia_abierto_si_la_grabada_esta_cerrada(): void
    {
        $this->assertSame(
            '2026-10-01',
            ComprobanteProveedorFechaContableSupport::techoContabilizacion(
                '2026-10-09',
                '2026-09-28',
                '2026-09-28',
                '2026-10-01'
            )
        );
    }

    public function test_techo_no_pasa_de_hoy_sin_tolerancia_futura(): void
    {
        $this->assertSame(
            '2026-10-09',
            ComprobanteProveedorFechaContableSupport::techoContabilizacion(
                '2026-10-09',
                '2026-10-09',
                '2026-10-20',
                '2026-10-15',
                0
            )
        );
    }

    public function test_techo_sube_a_la_fecha_del_comprobante_futura_dentro_de_tolerancia(): void
    {
        $this->assertSame(
            '2026-12-01',
            ComprobanteProveedorFechaContableSupport::techoContabilizacion('2026-11-30', null, '2026-12-01', null, 5)
        );
    }

    public function test_techo_futuro_se_limita_a_hoy_mas_tolerancia(): void
    {
        $this->assertSame(
            '2026-12-05',
            ComprobanteProveedorFechaContableSupport::techoContabilizacion('2026-11-30', null, '2026-12-10', null, 5)
        );
    }

    public function test_contabilizacion_futura_igual_a_la_fecha_del_comprobante_pasa(): void
    {
        ComprobanteProveedorFechaContableSupport::assertFechasCargaCoherentes(
            '2026-12-01',
            '2026-12-01',
            '2026-11-30',
            5
        );
        $this->assertTrue(true);
    }

    public function test_contabilizacion_futura_posterior_a_la_fecha_del_comprobante_corta(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('no puede ser posterior a 01/12/2026');
        ComprobanteProveedorFechaContableSupport::assertFechasCargaCoherentes(
            '2026-12-01',
            '2026-12-07',
            '2026-11-30',
            5
        );
    }

    public function test_contabilizacion_futura_sin_fecha_comprobante_futura_corta(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('no puede ser posterior a hoy (30/11/2026)');
        ComprobanteProveedorFechaContableSupport::assertFechasCargaCoherentes(
            '2026-11-30',
            '2026-12-01',
            '2026-11-30',
            5
        );
    }

    public function test_fecha_comprobante_no_puede_superar_contabilizacion_sin_tolerancia(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('no puede ser posterior a la fecha de contabilización');
        ComprobanteProveedorFechaContableSupport::assertFechasCargaCoherentes(
            '2026-10-15',
            '2026-10-09',
            '2026-10-09',
            0
        );
    }

    public function test_fecha_comprobante_viernes_con_factura_del_domingo_pasa(): void
    {
        ComprobanteProveedorFechaContableSupport::assertFechasCargaCoherentes(
            '2026-11-01',
            '2026-10-30',
            '2026-10-30',
            5
        );
        $this->assertSame(
            '2026-11-04',
            ComprobanteProveedorFechaContableSupport::topeFechaComprobanteContraContabilizacion('2026-10-30', 5)
        );
    }

    public function test_fecha_comprobante_en_el_limite_de_tolerancia_pasa(): void
    {
        ComprobanteProveedorFechaContableSupport::assertFechasCargaCoherentes(
            '2026-11-04',
            '2026-10-30',
            '2026-10-30',
            5
        );
        $this->assertTrue(true);
    }

    public function test_fecha_comprobante_fuera_de_la_tolerancia_corta(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('más de 5 días posterior a la fecha de contabilización');
        ComprobanteProveedorFechaContableSupport::assertFechasCargaCoherentes(
            '2026-11-05',
            '2026-10-30',
            '2026-10-30',
            5
        );
    }

    public function test_fecha_contabilizacion_no_puede_superar_hoy(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('no puede ser posterior a hoy');
        ComprobanteProveedorFechaContableSupport::assertFechasCargaCoherentes(
            '2026-10-09',
            '2026-10-10',
            '2026-10-09'
        );
    }

    public function test_fechas_iguales_y_hasta_hoy_pasan(): void
    {
        ComprobanteProveedorFechaContableSupport::assertFechasCargaCoherentes(
            '2026-10-01',
            '2026-10-09',
            '2026-10-09'
        );
        ComprobanteProveedorFechaContableSupport::assertFechasCargaCoherentes(
            '2026-10-09',
            '2026-10-09',
            '2026-10-09'
        );
        $this->assertTrue(true);
    }

    public function test_fecha_comprobante_muy_a_futuro_corta(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('no puede ser más de 30 días posterior');
        ComprobanteProveedorFechaContableSupport::assertFechaComprobanteNoExcesivamenteFutura(
            '2027-08-23',
            '2026-08-23',
            30,
            2000
        );
    }
}
