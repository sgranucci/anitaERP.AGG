<?php

namespace Tests\Unit\Support\Contable\ConciliacionBancaria;

use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaCanjeLegajoSupport;
use PHPUnit\Framework\TestCase;

class ConciliacionBancariaCanjeLegajoSupportTest extends TestCase
{
    public function test_op_canje_y_transferencia_quedan_en_el_mismo_legajo(): void
    {
        $contables = [
            [
                'hash' => 'opp',
                'tipo_comp' => 'OPP',
                'nro' => '58105',
                'descripcion' => 'LLAMADORINALAM Ch: 82020303',
                'importe' => -437591.80,
                'debe' => 0,
                'haber' => 437591.80,
            ],
            [
                'hash' => 'can-d',
                'tipo_comp' => 'CAN',
                'nro' => '2379',
                'descripcion' => 'Canje: ch. propio N° 82020303 BANCO MACRO S.A.',
                'importe' => 437591.80,
                'debe' => 437591.80,
                'haber' => 0,
            ],
            [
                'hash' => 'can-h',
                'tipo_comp' => 'CAN',
                'nro' => '2379',
                'descripcion' => 'Canje: ch. propio N° 82020303 BANCO MACRO S.A.',
                'importe' => -437591.80,
                'debe' => 0,
                'haber' => 437591.80,
            ],
            [
                'hash' => 'otra',
                'tipo_comp' => 'OPP',
                'nro' => '58106',
                'descripcion' => 'OTRO Ch: 82020304',
                'importe' => -100.00,
            ],
        ];
        $banco = [
            [
                'hash' => 'trf',
                'voucher_number' => '39749937',
                'code_description_ib' => 'TRF.DATA',
                'importe' => -437591.80,
                'amount' => -437591.80,
            ],
            [
                'hash' => 'otro-ch',
                'voucher_number' => '82020304',
                'code_description_ib' => 'CH DEP 48',
                'importe' => -437591.80,
                'amount' => -437591.80,
            ],
        ];

        $out = ConciliacionBancariaCanjeLegajoSupport::anotar($contables, $banco);

        $this->assertSame('82020303', $out['contables'][0]['canje_legajo']);
        $this->assertSame('82020303', $out['contables'][1]['canje_legajo']);
        $this->assertSame('82020303', $out['contables'][2]['canje_legajo']);
        $this->assertArrayNotHasKey('canje_legajo', $out['contables'][3]);
        $this->assertSame('82020303', $out['banco'][0]['canje_legajo']);
        $this->assertArrayNotHasKey('canje_legajo', $out['banco'][1]);
    }

    public function test_canje_por_cheque_nuevo_arrastra_el_debito_del_cheque_vigente(): void
    {
        $contables = [
            [
                'hash' => 'opp',
                'tipo_comp' => 'OPP',
                'descripcion' => 'ENERGY SAVER Ch: 82048538',
                'importe' => -1168315.50,
            ],
            [
                'hash' => 'can-d',
                'tipo_comp' => 'CAN',
                'descripcion' => 'Canje: ch. propio N° 82048538 reemplazado por Ch N° 82048654',
                'importe' => 1168315.50,
            ],
            [
                'hash' => 'can-h',
                'tipo_comp' => 'CAN',
                'descripcion' => 'Canje: ch. propio N° 82048538 reemplazado por Ch N° 82048654',
                'importe' => -1168315.50,
            ],
        ];
        $banco = [
            [
                'hash' => 'ch-nuevo',
                'voucher_number' => '82048654',
                'importe' => -1168315.50,
            ],
        ];

        $out = ConciliacionBancariaCanjeLegajoSupport::anotar($contables, $banco, ['82048538' => '82048654']);

        $this->assertSame('82048538', $out['banco'][0]['canje_legajo']);
        $this->assertSame('82048538', $out['contables'][0]['canje_legajo']);
    }

    public function test_detecta_canje_sin_la_op_original(): void
    {
        $soloCanje = [
            [
                'tipo_comp' => 'CAN',
                'descripcion' => 'Canje: ch. propio N° 82020303',
                'importe' => 10,
            ],
        ];

        $this->assertSame(['82020303'], ConciliacionBancariaCanjeLegajoSupport::chequesCanjeSinOriginal($soloCanje));
        $this->assertTrue(ConciliacionBancariaCanjeLegajoSupport::movimientoEsOriginalDeCheque([
            'tipo_comp' => 'OPP',
            'descripcion' => 'LLAMADORINALAM Ch: 82020303',
        ], '82020303'));
    }
}
