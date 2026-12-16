<?php

namespace Tests\Unit\Support\Contable\ConciliacionBancaria;

use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaMarcaSupport;
use PHPUnit\Framework\TestCase;

class ConciliacionBancariaMarcaSupportTest extends TestCase
{
    public function test_opp_con_cheque_tiene_identidad_unica_de_cheque(): void
    {
        $opp = [
            'tipo_comp' => 'OPP',
            'nro' => '126119',
            'descripcion' => 'HNOS. PICCO S. Ch: 82048544',
        ];

        $this->assertSame('CHEQ|CHP|82048544', ConciliacionBancariaMarcaSupport::hashIdentidadCheque($opp));
        $this->assertSame(
            ConciliacionBancariaMarcaSupport::hashChequeStock('CHP', '0082048544'),
            ConciliacionBancariaMarcaSupport::hashIdentidadCheque($opp),
        );
    }

    public function test_la_anulacion_no_marca_el_cheque(): void
    {
        $anula = [
            'tipo_comp' => 'OPP',
            'nro' => '126120',
            'descripcion' => 'ANULA OPP 126119 HNOS. PICCO S. Ch: 82048544',
        ];

        $this->assertNull(ConciliacionBancariaMarcaSupport::hashIdentidadCheque($anula));
    }

    public function test_opp_sin_cheque_tiene_identidad_de_op(): void
    {
        $opp = [
            'tipo_comp' => 'OPP',
            'nro' => '69128',
            'descripcion' => 'Pago: INTERBANKING S. #69128',
        ];

        $this->assertSame('CHEQ|OPP|69128', ConciliacionBancariaMarcaSupport::hashIdentidadCheque($opp));
        $this->assertSame(
            'CHEQ|OPP|69128',
            ConciliacionBancariaMarcaSupport::hashIdentidadDesdeTipoNumero('OPP', '069128'),
        );
    }

    public function test_movimiento_que_no_va_al_stock_no_tiene_identidad(): void
    {
        $tra = ['tipo_comp' => 'TRA', 'nro' => '4091', 'descripcion' => 'Trf mp a macro'];
        $egr = ['tipo_comp' => 'EGR', 'nro' => '15267', 'descripcion' => 'Trf bsa a rsa'];
        $asi = ['tipo_comp' => 'ASI', 'nro' => '370164', 'descripcion' => 'Cierre'];

        $this->assertNull(ConciliacionBancariaMarcaSupport::hashIdentidadCheque($tra));
        $this->assertNull(ConciliacionBancariaMarcaSupport::hashIdentidadCheque($egr));
        $this->assertNull(ConciliacionBancariaMarcaSupport::hashIdentidadCheque($asi));
    }

    public function test_hash_de_cheque_ignora_ceros_a_la_izquierda_y_mayusculas(): void
    {
        $this->assertSame('CHEQ|CHP|123', ConciliacionBancariaMarcaSupport::hashChequeStock(' chp ', '000123'));
    }

    public function test_post_canje_marca_cheque_viejo_y_vigente(): void
    {
        $opp = [
            'tipo_comp' => 'OPP',
            'nro' => '126113',
            'descripcion' => 'ENERGY SAVER S Ch: 82048538',
            'cheque_vigente' => '82048654',
        ];

        $this->assertSame('CHEQ|CHP|82048538', ConciliacionBancariaMarcaSupport::hashIdentidadCheque($opp));
        $this->assertSame(
            ['CHEQ|CHP|82048538', 'CHEQ|CHP|82048654'],
            ConciliacionBancariaMarcaSupport::hashesIdentidadCheque($opp),
        );
    }

    public function test_canje_con_vigente_en_texto_marca_ambos(): void
    {
        $canje = [
            'tipo_comp' => 'CAN',
            'nro' => '4101',
            'descripcion' => 'Canje: ch. propio N° 82048538 BANCO MACRO S.A. $1.168.315,50 a ENERGY SAVER S.A reemplazado por Ch N° 82048654',
        ];

        $hashes = ConciliacionBancariaMarcaSupport::hashesIdentidadCheque($canje);
        $this->assertContains('CHEQ|CHP|82048654', $hashes);
    }

    public function test_sin_canje_hashes_identidad_es_solo_el_ch(): void
    {
        $opp = [
            'tipo_comp' => 'OPP',
            'nro' => '126119',
            'descripcion' => 'HNOS. PICCO S. Ch: 82048544',
        ];

        $this->assertSame(
            ['CHEQ|CHP|82048544'],
            ConciliacionBancariaMarcaSupport::hashesIdentidadCheque($opp),
        );
    }

    public function test_anulacion_no_marca_vigente_ni_ch(): void
    {
        $anula = [
            'tipo_comp' => 'OPP',
            'nro' => '126120',
            'descripcion' => 'ANULA OPP 126119 ENERGY SAVER S Ch: 82048538',
            'cheque_vigente' => '82048654',
        ];

        $this->assertSame([], ConciliacionBancariaMarcaSupport::hashesIdentidadCheque($anula));
    }
}
