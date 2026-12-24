<?php

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\ClienteCodigoSecuenciaSupport;
use Tests\TestCase;

class ClienteCodigoSecuenciaSupportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.empresa' => 'AGG',
            'cliente.SECUENCIA_GASTRONOMIA_DESDE' => 7000,
            'cliente.SECUENCIA_GASTRONOMIA_HASTA' => 7999,
            'cliente.SECUENCIA_GASTRONOMIA_2500_DESDE' => 2500,
            'cliente.SECUENCIA_GASTRONOMIA_2500_HASTA' => 2599,
        ]);
    }

    public function test_reconoce_las_dos_series_de_gastronomia(): void
    {
        $this->assertTrue(ClienteCodigoSecuenciaSupport::esGastronomia('7016'));
        $this->assertFalse(ClienteCodigoSecuenciaSupport::esGastronomia('2511'));
        $this->assertTrue(ClienteCodigoSecuenciaSupport::esGastronomia2500('2511'));
        $this->assertTrue(ClienteCodigoSecuenciaSupport::esGastronomia2500('2500'));
        $this->assertFalse(ClienteCodigoSecuenciaSupport::esGastronomia2500('2600'));
        $this->assertSame(
            ClienteCodigoSecuenciaSupport::GASTRONOMIA_2500,
            ClienteCodigoSecuenciaSupport::secuenciaDeCodigo('2511')
        );
        $this->assertSame(
            ClienteCodigoSecuenciaSupport::GASTRONOMIA,
            ClienteCodigoSecuenciaSupport::secuenciaDeCodigo('7015')
        );
        $this->assertSame(
            ClienteCodigoSecuenciaSupport::ADMINISTRACION,
            ClienteCodigoSecuenciaSupport::secuenciaDeCodigo('ERP736')
        );
    }

    public function test_el_selector_solo_aparece_en_el_alta(): void
    {
        $this->assertTrue(ClienteCodigoSecuenciaSupport::muestraSelector('', true));
        $this->assertFalse(ClienteCodigoSecuenciaSupport::muestraSelector('2511', false));
        $this->assertTrue(ClienteCodigoSecuenciaSupport::esPedidoGastronomia2500('gastronomia_2500'));
        $this->assertFalse(ClienteCodigoSecuenciaSupport::esPedidoGastronomia('gastronomia_2500'));
    }

    public function test_normaliza_codigo_manual(): void
    {
        $this->assertSame('2512', ClienteCodigoSecuenciaSupport::normalizarCodigo('02512'));
        $this->assertSame('ERP737', ClienteCodigoSecuenciaSupport::normalizarCodigo('erp737'));
        $this->assertSame('A99VIP', ClienteCodigoSecuenciaSupport::normalizarCodigo('a99vip'));
    }

    public function test_rechaza_codigo_manual_demasiado_largo(): void
    {
        $this->expectException(\RuntimeException::class);
        ClienteCodigoSecuenciaSupport::normalizarCodigo('CODIGODEMASIADOLARGO');
    }
}
