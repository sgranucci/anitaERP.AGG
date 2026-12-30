<?php

namespace Tests\Unit\Support\Contable;

use App\Support\Contable\ProrrateoCcColapsadoSupport;
use PHPUnit\Framework\TestCase;

class ProrrateoCcColapsadoSupportTest extends TestCase
{
    public function test_agrupa_mismo_concepto_en_un_solo_centro(): void
    {
        $grupos = ProrrateoCcColapsadoSupport::gruposUnSoloCentro([
            ['clave' => 'c:11|cta:10', 'centro_id' => 60, 'importe' => 847000],
            ['clave' => 'c:11|cta:10', 'centro_id' => 60, 'importe' => 637000],
            ['clave' => 'c:11|cta:10', 'centro_id' => 60, 'importe' => 457000],
        ]);

        $this->assertCount(1, $grupos);
        $this->assertSame(60, $grupos[0]['centro_id']);
        $this->assertCount(3, $grupos[0]['importes']);
    }

    public function test_no_agrupa_si_hay_centros_distintos(): void
    {
        $grupos = ProrrateoCcColapsadoSupport::gruposUnSoloCentro([
            ['clave' => 'c:11|cta:10', 'centro_id' => 60, 'importe' => 100],
            ['clave' => 'c:11|cta:10', 'centro_id' => 41, 'importe' => 100],
        ]);

        $this->assertSame([], $grupos);
    }

    public function test_clasifica_importes_iguales_como_colapsado(): void
    {
        $this->assertSame(
            ProrrateoCcColapsadoSupport::TIPO_COLAPSADO,
            ProrrateoCcColapsadoSupport::clasificar([244057.14, 244057.14, 244057.16], false)
        );
    }

    public function test_clasifica_historial_aunque_los_importes_difieran(): void
    {
        $this->assertSame(
            ProrrateoCcColapsadoSupport::TIPO_HISTORICO,
            ProrrateoCcColapsadoSupport::clasificar([847000, 637000, 457000], true)
        );
    }

    public function test_dos_renglones_distintos_sin_historial_no_alcanzan(): void
    {
        $this->assertNull(ProrrateoCcColapsadoSupport::clasificar([13112.50, 136981.41], false));
    }

    public function test_tres_renglones_distintos_sin_historial_quedan_en_aviso(): void
    {
        $this->assertSame(
            ProrrateoCcColapsadoSupport::TIPO_AVISO,
            ProrrateoCcColapsadoSupport::clasificar([75696.94, 1334384.76, 107477.60], false)
        );
    }

    public function test_detecta_asiento_con_menos_centros_que_los_conceptos(): void
    {
        $this->assertTrue(ProrrateoCcColapsadoSupport::asientoPisoCentros([10, 20, 30], [10]));
        $this->assertFalse(ProrrateoCcColapsadoSupport::asientoPisoCentros([10, 20], [10, 20]));
        $this->assertFalse(ProrrateoCcColapsadoSupport::asientoPisoCentros([10], [10]));
    }

    public function test_concepto_gasto_excluye_iva_y_descuento(): void
    {
        $this->assertTrue(ProrrateoCcColapsadoSupport::esConceptoGasto('N', '1'));
        $this->assertTrue(ProrrateoCcColapsadoSupport::esConceptoGasto('G', '10'));
        $this->assertFalse(ProrrateoCcColapsadoSupport::esConceptoGasto('I', '20'));
        $this->assertFalse(ProrrateoCcColapsadoSupport::esConceptoGasto('B', '30'));
        $this->assertFalse(ProrrateoCcColapsadoSupport::esConceptoGasto('G', '80'));
        $this->assertFalse(ProrrateoCcColapsadoSupport::esConceptoGasto('T', '5'));
        $this->assertFalse(ProrrateoCcColapsadoSupport::esConceptoGasto('N', '5'));
    }
}
