<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Stock;

use App\Support\Stock\ArticuloCambioEnvaseSupport as Envase;
use PHPUnit\Framework\TestCase;

/** Reglas puras: sin base de datos. */
final class ArticuloCambioEnvaseSupportTest extends TestCase
{
    public function test_cambios_ignora_formato_numerico_y_otros_campos(): void
    {
        $cambios = Envase::cambios(
            ['unidadmedida_id' => 6, 'coeficienteconversion' => 20, 'unidadesxenvase' => '20.000000', 'descripcion' => 'A'],
            ['unidadmedida_id' => '5', 'coeficienteconversion' => '1', 'unidadesxenvase' => '20', 'descripcion' => 'B'],
            Envase::CAMPOS_ARTICULO,
        );

        $this->assertSame(['coeficienteconversion', 'unidadmedida_id'], array_keys($cambios));
    }

    public function test_vacio_y_cero_son_lo_mismo_y_el_sku_conserva_los_ceros(): void
    {
        $this->assertSame([], Envase::cambios(['skualternativo' => ''], ['skualternativo' => '0'], Envase::CAMPOS_ARTICULO));
        $this->assertSame(
            ['skualternativo' => ['antes' => '0689', 'despues' => '']],
            Envase::cambios(['skualternativo' => '0689  '], ['skualternativo' => null], Envase::CAMPOS_ARTICULO),
        );
    }

    public function test_completar_un_dato_vacio_del_proveedor_no_es_cambio(): void
    {
        $cambios = Envase::cambios(
            ['coeficiente_conversion' => null, 'unidadmedida_compra_id' => 6],
            ['coeficiente_conversion' => '12', 'unidadmedida_compra_id' => 5],
            Envase::CAMPOS_PROVEEDOR,
        );

        $this->assertSame(['unidadmedida_compra_id'], array_keys(Envase::sinCargaInicial($cambios)));
    }

    public function test_atencion_cuando_coeficiente_y_envase_dejan_de_coincidir(): void
    {
        $this->assertCount(1, Envase::atenciones(12, 6, 12, 12, 1, false));
        $this->assertSame([], Envase::atenciones(12, 6, 12, 6, 1, false));
        $this->assertSame([], Envase::atenciones(12, 6, 1, 1, 1, false));
    }
}
