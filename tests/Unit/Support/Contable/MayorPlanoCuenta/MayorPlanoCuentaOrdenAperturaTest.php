<?php

namespace Tests\Unit\Support\Contable\MayorPlanoCuenta;

use App\Support\Contable\MayorPlanoCuenta\MayorPlanoCuentaSupport;
use PHPUnit\Framework\TestCase;

class MayorPlanoCuentaOrdenAperturaTest extends TestCase
{
    public function test_ape_va_antes_que_el_resto_del_mismo_dia(): void
    {
        $this->assertSame(0, MayorPlanoCuentaSupport::ordenAperturaPrimero('APE'));
        $this->assertSame(0, MayorPlanoCuentaSupport::ordenAperturaPrimero(' ape '));
        $this->assertSame(1, MayorPlanoCuentaSupport::ordenAperturaPrimero('CONT'));
        $this->assertSame(1, MayorPlanoCuentaSupport::ordenAperturaPrimero(''));
    }
}
