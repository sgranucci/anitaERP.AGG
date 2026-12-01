<?php

namespace Tests\Unit\Support\Compras;

use App\Models\Compras\Ordencompra;
use App\Support\Compras\ComprobanteProveedorAnticipoPctSupport;
use App\Support\Compras\ComprobanteProveedorMonedaMotor;
use RuntimeException;
use Tests\TestCase;

/**
 * OC 225541 (ENERGY SAVER): OC en USD, factura en pesos al mismo tipo.
 * Sin convertir, el tope compara 1.168.315,50 $ vs 744,15 USD → falso positivo.
 *
 * Caso Salvestrini / OC 225877: FC en PCH vs OC en DCA/USD; sin cotización no
 * debe mezclar importes crudos (falso “supera el total”).
 */
class ComprobanteProveedorAnticipoPctMonedaTopeTest extends TestCase
{
    public function test_factura_pesos_equivale_al_total_oc_usd(): void
    {
        // 100 × USD 6,15 = 615 neto + 21% IVA = 744,15 USD × cot 1570 = 1.168.315,50 ARS
        $totalOcUsd = 744.15;
        $totalFacturaArs = 1168315.50;
        $cotizacion = 1570.0;

        $enUsd = ComprobanteProveedorMonedaMotor::convertir(
            $totalFacturaArs,
            1,
            $cotizacion,
            '2026-11-16',
            2,
            $cotizacion,
            '2026-11-16',
            'factura en pesos',
            'total OC USD',
        );

        $this->assertEqualsWithDelta($totalOcUsd, $enUsd, 0.01);

        $tol = 1.0;
        $tope = round($totalOcUsd * (1 + $tol / 100.0), 2);
        $this->assertTrue($enUsd <= $tope + 0.05);
    }

    public function test_sin_conversion_dispara_falso_exceso(): void
    {
        $totalOcUsd = 744.15;
        $totalFacturaArs = 1168315.50;
        $tope = round($totalOcUsd * 1.01, 2);

        $this->assertFalse($totalFacturaArs <= $tope + 0.05);
    }

    public function test_misma_moneda_no_altera_importe(): void
    {
        $importe = 744.15;
        $out = ComprobanteProveedorMonedaMotor::convertir(
            $importe,
            2,
            1570.0,
            '2026-11-16',
            2,
            1400.0,
            '2026-11-16',
            'fc',
            'oc',
        );

        $this->assertSame($importe, $out);
    }

    public function test_factura_pch_a_oc_usd_con_tc_del_comprobante(): void
    {
        // Una cuota: CLP 2.449.343 / 1.037,91 = USD 2.359,88
        $facturaPch = 2449343.0;
        $cotPch = 1.5552; // ARS por PCH (cotización diaria)
        $cotUsd = 1037.91 * $cotPch; // puente por ARS: PCH→ARS→USD con TC factura 1037,91
        // Equivalente directo con TC del comprobante (CLP por USD):
        $enUsdPorTcFactura = round($facturaPch / 1037.91, 2);

        // Motor: origen × cot_origen / cot_destino.
        // Si la FC trae cotización = ARS/PCH y la OC cotización = ARS/USD del día:
        // 2.449.343 × 1.5552 / (1630) ≈ 2337 — no es el TC del comprobante.
        // Para el caso de negocio, la cotización de la FC en PCH debe ser ARS/PCH
        // vigente, y la de la OC ARS/USD; el TC CLP/USD del PDF no se graba como
        // cotización del motor. Acá validamos el puente ARS correcto.
        $enUsd = ComprobanteProveedorMonedaMotor::convertir(
            $facturaPch,
            7, // PCH
            $cotPch,
            '2026-12-01',
            4, // DCA
            1630.0,
            '2026-12-01',
            'factura PCH',
            'total OC DCA',
        );

        $this->assertEqualsWithDelta(round($facturaPch * $cotPch / 1630.0, 2), $enUsd, 0.01);
        $this->assertTrue($enUsd < 28318.56 * 1.01);
        $this->assertNotEqualsWithDelta($enUsdPorTcFactura, $facturaPch, 1.0);
    }

    public function test_convertir_estricto_sin_cotizacion_corta(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/cotizaci/i');

        // Moneda 999 sin filas en cotizacion_moneda: no hay vigente que reponer.
        ComprobanteProveedorMonedaMotor::convertir(
            2449343.0,
            999,
            1.0,
            '2026-12-01',
            4,
            1037.91,
            '2026-12-01',
            'factura sin cotización',
            'total OC DCA',
        );
    }

    public function test_convertir_tolerante_sin_cotizacion_devuelve_crudo(): void
    {
        $crudo = ComprobanteProveedorMonedaMotor::convertirTolerante(
            2449343.0,
            999,
            1.0,
            '2026-12-01',
            4,
            1037.91,
            '2026-12-01',
            'factura sin cotización',
            'total OC DCA',
        );

        // Comportamiento legado (listados): no corta, deja el nominal — eso mezclaba monedas en el tope.
        $this->assertSame(2449343.0, $crudo);
    }

    public function test_aviso_anticipo_sin_com_solo_si_moneda_distinta(): void
    {
        $oc = new Ordencompra();
        $oc->tratamiento = 'ANTICIPADA';
        $linea = (object) ['id' => 1, 'moneda_id' => 4, 'cotizacion' => 1630.0];
        $oc->setRelation('ordencompra_articulos', collect([$linea]));

        $this->assertNull(
            ComprobanteProveedorAnticipoPctSupport::avisoCotizacionAnticipoSinCom($oc, 4)
        );

        $aviso = ComprobanteProveedorAnticipoPctSupport::avisoCotizacionAnticipoSinCom($oc, 7);
        $this->assertNotNull($aviso);
        $this->assertStringContainsString('Anticipo sin recepción', $aviso);
        $this->assertStringContainsString('ARS por 1', $aviso);
    }
}
