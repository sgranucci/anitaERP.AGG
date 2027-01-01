<?php

namespace Tests\Unit\Support\Caja;

use App\Support\Caja\IngresoEgresoAnitaTesmovSupport;
use PHPUnit\Framework\TestCase;

class IngresoEgresoAnitaTesmovImputacionTest extends TestCase
{
    public function test_conserva_codigos_con_barra_guion_o_letras(): void
    {
        $this->assertSame('00104/82', IngresoEgresoAnitaTesmovSupport::imputacionDesdeCodigoCuenta('00104/82'));
        $this->assertSame('000651/9', IngresoEgresoAnitaTesmovSupport::imputacionDesdeCodigoCuenta('000651/9'));
        $this->assertSame('050563/5', IngresoEgresoAnitaTesmovSupport::imputacionDesdeCodigoCuenta('050563/5'));
        $this->assertSame('000625-9', IngresoEgresoAnitaTesmovSupport::imputacionDesdeCodigoCuenta('000625-9'));
        $this->assertSame('EFE-LOC1', IngresoEgresoAnitaTesmovSupport::imputacionDesdeCodigoCuenta('EFE-LOC1'));
    }

    public function test_cuentas_numericas_van_a_ocho_digitos(): void
    {
        $this->assertSame('00000127', IngresoEgresoAnitaTesmovSupport::imputacionDesdeCodigoCuenta('127'));
        $this->assertSame('00002000', IngresoEgresoAnitaTesmovSupport::imputacionDesdeCodigoCuenta('2000'));
        $this->assertSame('00000001', IngresoEgresoAnitaTesmovSupport::imputacionDesdeCodigoCuenta('1'));
    }
}
