<?php

namespace Tests\Unit\Support\Contable\LibroIvaDigital;

use App\Models\Compras\Columna_Ivacompra;
use App\Models\Compras\Concepto_Ivacompra;
use App\Support\Compras\ConceptoIvacompraFormulaSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalComprasConceptoClasificacionSupport;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class LibroIvaDigitalComprasConceptoClasificacionSupportTest extends TestCase
{
    public function test_formula_anita_en_n_separa_gravado_e_iva(): void
    {
        $gravado = $this->concepto('2', 'COMPRAS 21%', 'N', '4');
        $iva = $this->concepto('101', 'IVA 21%', 'N', '7', 'con(2)*0.21');

        ConceptoIvacompraFormulaSupport::inferirTiposYTasasEnColeccion(new Collection([$gravado, $iva]));

        $clasGravado = LibroIvaDigitalComprasConceptoClasificacionSupport::clasificar($gravado);
        $clasIva = LibroIvaDigitalComprasConceptoClasificacionSupport::clasificar($iva);

        $this->assertSame('gravado', $clasGravado['destino']);
        $this->assertEqualsWithDelta(21.0, $clasGravado['tasa'], 0.001);
        $this->assertSame('iva', $clasIva['destino']);
        $this->assertEqualsWithDelta(21.0, $clasIva['tasa'], 0.001);
    }

    public function test_columna_de_libro_clasifica_exento_percepcion_y_retencion(): void
    {
        $exento = LibroIvaDigitalComprasConceptoClasificacionSupport::clasificar(
            $this->concepto('3', 'O. CONCEPTOS', 'N', '1'),
        );
        $percIva = LibroIvaDigitalComprasConceptoClasificacionSupport::clasificar(
            $this->concepto('103', 'Percepcion IVA', 'N', '6'),
        );
        $percIibb = LibroIvaDigitalComprasConceptoClasificacionSupport::clasificar(
            $this->concepto('210', 'BS AS PERCEP I.B.', 'N', '3'),
        );
        $retGan = LibroIvaDigitalComprasConceptoClasificacionSupport::clasificar(
            $this->concepto('5', 'Retencion Ganancias', 'N', '3'),
        );
        $ivaImport = LibroIvaDigitalComprasConceptoClasificacionSupport::clasificar(
            $this->concepto('104', 'IVA IMPORTACIONES', 'N', '9'),
        );

        $this->assertSame('exento', $exento['destino']);
        $this->assertSame('perc_iva', $percIva['destino']);
        $this->assertSame('perc_iibb', $percIibb['destino']);
        $this->assertSame('perc_nacional', $retGan['destino']);
        $this->assertSame('iva_importacion', $ivaImport['destino']);
        $this->assertEqualsWithDelta(21.0, $ivaImport['tasa'], 0.001);

        $ivaImportAgg = LibroIvaDigitalComprasConceptoClasificacionSupport::clasificar(
            $this->concepto('104', 'Iva de importacion', 'N', '80'),
        );
        $this->assertSame('iva_importacion', $ivaImportAgg['destino']);
        $this->assertEqualsWithDelta(21.0, $ivaImportAgg['tasa'], 0.001);

        $interno = LibroIvaDigitalComprasConceptoClasificacionSupport::clasificar(
            $this->concepto('5', 'Impuesto interno', 'N', '10'),
        );
        $this->assertSame('imp_interno', $interno['destino']);
    }

    public function test_tipo_ya_cargado_no_se_pisa(): void
    {
        $clas = LibroIvaDigitalComprasConceptoClasificacionSupport::clasificar(
            $this->concepto('50', 'Gravado test', 'G', '1', '', 21.0),
        );

        $this->assertSame('gravado', $clas['destino']);
        $this->assertEqualsWithDelta(21.0, $clas['tasa'], 0.001);
    }

    public function test_iva_sin_alicuota_no_va_a_lid_cero_con_impuesto(): void
    {
        // Tipo I sin tasa y columna que sigue resolviendo a I → otros (no LID 0003).
        $clas = LibroIvaDigitalComprasConceptoClasificacionSupport::clasificar(
            $this->concepto('101', 'IVA SIN ALICUOTA', 'I', '8'),
        );

        $this->assertSame('otros', $clas['destino']);
        $this->assertSame(0.0, $clas['tasa']);
    }

    public function test_columna_9_tipo_i_sin_tasa_resuelve_a_iva_importacion(): void
    {
        $clas = LibroIvaDigitalComprasConceptoClasificacionSupport::clasificar(
            $this->concepto('104', 'IVA IMPORTACIONES', 'I', '9'),
        );

        $this->assertSame('iva_importacion', $clas['destino']);
        $this->assertEqualsWithDelta(21.0, $clas['tasa'], 0.001);
    }

    public function test_impuesto_debitos_creditos_va_a_otros_tributos(): void
    {
        foreach (['N', 'I', ''] as $tipo) {
            $clas = LibroIvaDigitalComprasConceptoClasificacionSupport::clasificar(
                $this->concepto('10', 'IMPUESTO A LOS DEB Y CRED', $tipo, '1'),
            );
            $this->assertSame('otros', $clas['destino'], "tipo={$tipo}");
            $this->assertSame(0.0, $clas['tasa']);
        }
        $this->assertTrue(
            LibroIvaDigitalComprasConceptoClasificacionSupport::esImpuestoDebitosCreditos(
                'IMPUESTO A LOS DEB Y CRED',
            ),
        );
    }

    private function concepto(
        string $codigo,
        string $nombre,
        string $tipo,
        string $columna,
        string $formula = '',
        float $tasa = 0.0,
    ): Concepto_Ivacompra {
        $concepto = new Concepto_Ivacompra([
            'codigo' => $codigo,
            'nombre' => $nombre,
            'tipoconcepto' => $tipo,
            'formula' => $formula,
        ]);
        $concepto->setRelation('columna_ivacompras', new Columna_Ivacompra([
            'numerocolumna' => $columna,
        ]));
        $concepto->setRelation('impuestos', (object) ['valor' => $tasa]);

        return $concepto;
    }
}
