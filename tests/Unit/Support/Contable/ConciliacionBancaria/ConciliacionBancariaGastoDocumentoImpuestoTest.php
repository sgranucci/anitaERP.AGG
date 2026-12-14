<?php

namespace Tests\Unit\Support\Contable\ConciliacionBancaria;

use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaGastoDocumentoSupport;
use Tests\TestCase;

class ConciliacionBancariaGastoDocumentoImpuestoTest extends TestCase
{
    public function test_parte_33_y_67_sin_perder_centavos(): void
    {
        // 283742.16+233681.44 = 517423.60 y 576082.56+474444.15 = 1050526.71 (imagen Contaduría).
        [$p33, $p67] = ConciliacionBancariaGastoDocumentoSupport::partir33y67(-1567950.31);

        $this->assertSame(517423.60, $p33);
        $this->assertSame(1050526.71, $p67);
        $this->assertSame(1567950.31, round($p33 + $p67, 2));
    }

    public function test_neto_cero_o_positivo_no_parte(): void
    {
        $this->assertSame([0.0, 0.0], ConciliacionBancariaGastoDocumentoSupport::partir33y67(0));
        $this->assertSame([0.0, 0.0], ConciliacionBancariaGastoDocumentoSupport::partir33y67(100));
    }

    public function test_config_split_une_en_dos_conceptos_contaduria(): void
    {
        $split = ConciliacionBancariaGastoDocumentoSupport::configSplitImpuesto();

        $this->assertNotNull($split);
        $this->assertSame(2, $split['codigo']);
        $this->assertSame('550', $split['33']);
        $this->assertSame('555', $split['67']);
    }
}
