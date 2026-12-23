<?php

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\ArcaReceptorDocumentoSupport as S;
use PHPUnit\Framework\TestCase;

class ArcaReceptorDocumentoSupportTest extends TestCase
{
    public function test_cuit_con_dni_de_ocho_digitos_explica_la_ficha(): void
    {
        $msg = S::errorSiInvalido(80, '34255150', '69 — PABLO RUBEN VARGAS');

        self::assertNotNull($msg);
        self::assertStringContainsString('69 — PABLO RUBEN VARGAS', $msg);
        self::assertStringContainsString('34255150', $msg);
        self::assertStringContainsString('es un DNI, no un CUIT', $msg);
        self::assertStringContainsString('ficha del cliente', $msg);
    }

    public function test_cuit_valido_no_corta(): void
    {
        self::assertNull(S::errorSiInvalido(80, '20-34255150-6', 'PABLO RUBEN VARGAS'));
    }

    public function test_cuit_con_digito_verificador_malo(): void
    {
        $msg = S::errorSiInvalido(80, '20342551500');

        self::assertNotNull($msg);
        self::assertStringContainsString('dígito verificador', $msg);
    }

    public function test_dni_valido_no_corta(): void
    {
        self::assertNull(S::errorSiInvalido(96, '34255150'));
    }

    public function test_traduce_rechazo_arca_padron_del_caso_orden_venta(): void
    {
        $arca = 'No pudo asignar CAE. WSFE — comprobante no autorizado. Resultado: R | [10015] Factura B (CbteDesde igual a CbteHasta), DocTipo: 80, DocNro 34255150 no se encuentra registrado en los padrones de AFIP y no corresponde a una cuit pais.';

        $msg = S::traducirRechazoArca($arca);

        self::assertNotNull($msg);
        self::assertStringContainsString('es un DNI, no un CUIT', $msg);
        self::assertStringNotContainsString('CbteDesde', $msg);
        self::assertStringNotContainsString('cuit pais', $msg);
    }

    public function test_traduce_cuit_de_once_digitos_ausente_en_padron(): void
    {
        $arca = 'WSFE — comprobante no autorizado. Resultado: R | [10015] Factura B, DocTipo: 80, DocNro 20342551506 no se encuentra registrado en los padrones de AFIP y no corresponde a una cuit pais.';

        $msg = S::traducirRechazoArca($arca);

        self::assertNotNull($msg);
        self::assertStringContainsString('20342551506', $msg);
        self::assertStringContainsString('padrones', $msg);
        self::assertStringContainsString('ficha del cliente', $msg);
    }

    public function test_no_traduce_otro_error_arca(): void
    {
        self::assertNull(S::traducirRechazoArca('WSFE — FECAESolicitar: 10015 Falta dato obligatorio: DocTipo'));
    }
}
