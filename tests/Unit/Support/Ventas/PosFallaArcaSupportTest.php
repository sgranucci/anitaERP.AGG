<?php

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\ArcaWsfeEmisionResiliencia as R;
use App\Support\Ventas\PosFallaArcaSupport;
use Tests\TestCase;

class PosFallaArcaSupportTest extends TestCase
{
    public function test_aviso_de_arca_caido_al_numerar_salta_a_caea(): void
    {
        config(['arca_wsfe.emision.reintentar_caea_si_falla_comunicacion' => true]);

        $texto = PosFallaArcaSupport::textoParaClasificar(R::MENSAJE_OPERADOR_TRANSPORTE);

        self::assertSame(R::CLASE_TRANSPORTE, R::clasificarError($texto));
        self::assertTrue(R::debeReintentarTransaccionConCaea($texto, false));
        self::assertFalse(R::debeReintentarTransaccionConCaea($texto, true), 'Ya en CAEA no reintenta');
        self::assertFalse(R::debeReintentarTransaccionConCaea($texto, false, null, false), 'Sin PV CAEA no reintenta');
    }

    public function test_otros_errores_no_cambian(): void
    {
        foreach ([
            'El ticket 6619/1 está repetido en la cobranza.',
            'No pudo asignar CAE. WSFE — FECAESolicitar: [10016] El numero o fecha del comprobante no se corresponde.',
            'La cuenta no está abierta.',
            'FECAESolicitar: Could not connect to host',
            '',
        ] as $mensaje) {
            self::assertSame($mensaje, PosFallaArcaSupport::textoParaClasificar($mensaje));
        }
    }
}
