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

    public function test_movimiento_que_no_es_cheque_no_tiene_identidad_de_cheque(): void
    {
        $tra = ['tipo_comp' => 'TRA', 'nro' => '4091', 'descripcion' => 'Trf mp a macro'];
        $egr = ['tipo_comp' => 'EGR', 'nro' => '15267', 'descripcion' => 'Trf bsa a rsa'];

        $this->assertNull(ConciliacionBancariaMarcaSupport::hashIdentidadCheque($tra));
        $this->assertNull(ConciliacionBancariaMarcaSupport::hashIdentidadCheque($egr));
    }

    public function test_hash_de_cheque_ignora_ceros_a_la_izquierda_y_mayusculas(): void
    {
        $this->assertSame('CHEQ|CHP|123', ConciliacionBancariaMarcaSupport::hashChequeStock(' chp ', '000123'));
    }
}
