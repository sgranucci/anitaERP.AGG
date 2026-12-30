<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\PagosSabanaAnitaArmadoSupport;
use PHPUnit\Framework\TestCase;

class PagosSabanaTarjetaCajaTest extends TestCase
{
    public function test_linea_caja_con_tilde_es_tarjeta(): void
    {
        $this->assertTrue(PagosSabanaAnitaArmadoSupport::lineaCajaEsTarjeta((object) ['es_tarjeta' => 1]));
        $this->assertTrue(PagosSabanaAnitaArmadoSupport::lineaCajaEsTarjeta((object) ['es_tarjeta' => true]));
        $this->assertFalse(PagosSabanaAnitaArmadoSupport::lineaCajaEsTarjeta((object) ['es_tarjeta' => 0]));
        $this->assertFalse(PagosSabanaAnitaArmadoSupport::lineaCajaEsTarjeta((object) ['banco_id' => 5]));
    }

    public function test_anita_tc1_y_tcm_van_a_tarjeta_no_a_transferencia(): void
    {
        $out = PagosSabanaAnitaArmadoSupport::desgloseMedios([
            (object) [
                'axp_tipo_ap' => 'TC1',
                'axp_monto_ap' => 36480,
                'axp_nro' => '',
                'axp_banco' => '',
            ],
            (object) [
                'axp_tipo_ap' => 'TCM',
                'axp_monto_ap' => 1131.37,
                'axp_nro' => '',
                'axp_banco' => '',
            ],
            (object) [
                'axp_tipo_ap' => 'TMB',
                'axp_monto_ap' => 1000,
                'axp_nro' => '',
                'axp_banco' => '0127',
            ],
        ], ['0127' => 'MACRO']);

        $this->assertSame(37611.37, $out['tarjeta']);
        $this->assertSame(1000.0, $out['transferencia']);
        $this->assertSame(0.0, $out['varios']);
    }

    public function test_fila_anita_solo_tarjeta_queda_tipo_tc(): void
    {
        $filas = PagosSabanaAnitaArmadoSupport::armarFilas(
            [(object) [
                'pag_empresa' => 1,
                'pag_tipo' => 'OPP',
                'pag_rec' => 126689,
                'pag_pro' => '5231',
                'pag_fecha' => '20261221',
                'pag_trec' => 36480,
                'pag_leyenda' => '',
                'pag_entregado_a' => 'PANA ILUMINACION SA',
            ]],
            [(object) [
                'axp_empresa' => 1,
                'axp_tipo' => 'OPP',
                'axp_rec' => 126689,
                'axp_tipo_ap' => 'TC1',
                'axp_monto_ap' => 36480,
                'axp_nro' => '',
                'axp_banco' => '',
            ]],
            [],
            [1 => ['id' => 1, 'codigo' => '1', 'nombre' => 'BIYEMAS S.A.']],
            [],
        );

        $this->assertCount(1, $filas);
        $this->assertSame('TC', $filas[0]['tipo_medio']);
        $this->assertSame(36480.0, $filas[0]['tarjeta']);
        $this->assertSame(0.0, $filas[0]['transferencia']);
    }
}
