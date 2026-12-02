<?php

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\RemitoZSupport;
use PHPUnit\Framework\TestCase;

class RemitoZSupportTest extends TestCase
{
    public function test_origen_asignakilos_es_remito_z(): void
    {
        $this->assertTrue(RemitoZSupport::esOrigen('asignakilos'));
        $this->assertTrue(RemitoZSupport::esOrigen('  asignakilos  '));
        $this->assertFalse(RemitoZSupport::esOrigen(null));
        $this->assertFalse(RemitoZSupport::esOrigen('manual'));
    }

    public function test_ref_tipo_anita_z_con_o_sin_padding(): void
    {
        $this->assertTrue(RemitoZSupport::esRefTipoAnita('Z'));
        $this->assertTrue(RemitoZSupport::esRefTipoAnita('Z  '));
        $this->assertTrue(RemitoZSupport::esRefTipoAnita(' z '));
        $this->assertFalse(RemitoZSupport::esRefTipoAnita('FAC'));
        $this->assertFalse(RemitoZSupport::esRefTipoAnita(''));
        $this->assertFalse(RemitoZSupport::esRefTipoAnita(null));
    }

    public function test_sql_excluye_ref_tipo_anita(): void
    {
        $this->assertStringContainsString("penm_ref_tipo <> 'Z  '", RemitoZSupport::sqlExcluyeRefTipoAnita());
    }
}
