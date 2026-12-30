<?php

namespace Tests\Unit\Support\Ordenventa;

use App\Support\Ordenventa\ConceptoOrdenventaIvaSupport as S;
use Tests\TestCase;

class ConceptoOrdenventaIvaSupportTest extends TestCase
{
    public function test_no_gravado_queda_como_tratamiento_fiscal(): void
    {
        $iva = S::desdeOpcionFormulario('nogravado', 1, 3);

        self::assertSame(1, $iva['impuesto_id']);
        self::assertSame('nogravado', $iva['tratamiento_fiscal']);
    }

    public function test_exento_usa_la_alicuota_elegida(): void
    {
        $iva = S::desdeOpcionFormulario('1', 1, 3);

        self::assertSame(1, $iva['impuesto_id']);
        self::assertNull($iva['tratamiento_fiscal']);
    }

    public function test_iva_21_por_defecto_si_la_opcion_viene_vacia(): void
    {
        $iva = S::desdeOpcionFormulario('', 1, 3);

        self::assertSame(3, $iva['impuesto_id']);
        self::assertNull($iva['tratamiento_fiscal']);
    }

    public function test_etiqueta_no_gravado(): void
    {
        self::assertSame('No Gravado', S::etiquetaOpcion('nogravado', []));
    }
}
