<?php

namespace Tests\Unit\Support\Caja;

use App\Support\Caja\Flash\FlashCajaValidacionAvisoSupport;
use Tests\TestCase;

class FlashCajaValidacionAvisoSupportTest extends TestCase
{
    public function test_clave_modulo_aviso(): void
    {
        $this->assertSame('caja', FlashCajaValidacionAvisoSupport::MODULO);
        $this->assertSame('flash_validacion', FlashCajaValidacionAvisoSupport::CODIGO);
        $this->assertSame(['favila', 'ediaz'], FlashCajaValidacionAvisoSupport::LOGINS_AGG_DEFAULT);
    }
}
