<?php

namespace Tests\Unit\Support\Sueldos;

use App\Support\Sueldos\ConceptoAjusteRedondeoSupport;
use App\Support\Sueldos\ConceptoAnitaMapeo;
use PHPUnit\Framework\TestCase;

class ConceptoAjusteRedondeoSupportTest extends TestCase
{
    public function test_reconoce_descripcion_y_formula_sin_codigo(): void
    {
        $this->assertTrue(ConceptoAjusteRedondeoSupport::esDescripcion('AJUSTE POR REDONDEO'));
        $this->assertTrue(ConceptoAjusteRedondeoSupport::esDescripcion('Ajuste redondeo diario'));
        $this->assertFalse(ConceptoAjusteRedondeoSupport::esDescripcion('Aporte jubilatorio'));

        $this->assertTrue(ConceptoAjusteRedondeoSupport::esFormulaAnita('_d:=REDON(tg)'));
        $this->assertFalse(ConceptoAjusteRedondeoSupport::esFormulaAnita('VA := 0'));

        $this->assertTrue(ConceptoAjusteRedondeoSupport::esFormulaErp(ConceptoAnitaMapeo::FORMULA_AJUSTE_REDONDEO));
        $this->assertFalse(ConceptoAjusteRedondeoSupport::esFormulaErp('redondear(acum("REM") * 0.11, 2)'));
    }

    public function test_anita_sin_formula_se_reconoce_por_descripcion(): void
    {
        $row = (object) [
            'hab_desc' => 'AJUSTE POR REDONDEO',
            'hab_formula' => ' ',
            'hab_formula_valor' => '0',
        ];

        $this->assertTrue(ConceptoAjusteRedondeoSupport::esDesdeAnita($row, [' ', ' ']));
        $this->assertFalse(ConceptoAjusteRedondeoSupport::esDesdeAnita((object) [
            'hab_desc' => 'SIPA 11%',
            'hab_formula' => '',
        ]));
    }

    public function test_concepto_erp_usa_marca_o_formula(): void
    {
        $this->assertTrue(ConceptoAjusteRedondeoSupport::esConcepto((object) [
            'es_ajuste_redondeo' => true,
            'descripcion' => 'OTRO',
            'formula' => null,
        ]));
        $this->assertTrue(ConceptoAjusteRedondeoSupport::esConcepto((object) [
            'descripcion' => 'X',
            'formula' => ConceptoAnitaMapeo::FORMULA_AJUSTE_REDONDEO,
        ]));
        $this->assertTrue(ConceptoAjusteRedondeoSupport::esConcepto((object) [
            'es_ajuste_redondeo' => false,
            'descripcion' => 'AJUSTE POR REDONDEO',
            'formula' => ConceptoAnitaMapeo::FORMULA_AJUSTE_REDONDEO,
        ]));
        $this->assertFalse(ConceptoAjusteRedondeoSupport::esConcepto((object) [
            'es_ajuste_redondeo' => false,
            'descripcion' => 'Sueldo basico',
            'formula' => 'SUELDO',
        ]));
    }
}
