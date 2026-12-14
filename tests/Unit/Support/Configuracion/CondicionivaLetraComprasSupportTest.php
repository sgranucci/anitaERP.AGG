<?php

namespace Tests\Unit\Support\Configuracion;

use App\Models\Configuracion\Condicioniva;
use App\Support\Configuracion\CondicionivaLetraComprasSupport;
use RuntimeException;
use Tests\TestCase;

class CondicionivaLetraComprasSupportTest extends TestCase
{
    public function test_monotributo_con_letra_compras_c_rechaza_factura_a(): void
    {
        $condicion = new Condicioniva([
            'id' => 4,
            'nombre' => 'Monotributo A Clientes',
            'letra' => 'A',
            'letra_compras' => 'C',
        ]);

        $mensaje = CondicionivaLetraComprasSupport::mensajeLetraIncompatible($condicion, 'A');

        $this->assertNotNull($mensaje);
        $this->assertStringContainsString('letra del comprobante (A)', $mensaje);
        $this->assertStringContainsString('C para Monotributo A Clientes', $mensaje);
    }

    public function test_monotributo_acepta_factura_c(): void
    {
        $condicion = new Condicioniva([
            'id' => 4,
            'nombre' => 'Monotributo A Clientes',
            'letra' => 'A',
            'letra_compras' => 'C',
        ]);

        $this->assertNull(CondicionivaLetraComprasSupport::mensajeLetraIncompatible($condicion, 'C'));
        CondicionivaLetraComprasSupport::assertLetraCompatible($condicion, 'C');
    }

    public function test_responsable_inscripto_rechaza_letra_c(): void
    {
        $condicion = new Condicioniva([
            'id' => 1,
            'nombre' => 'Responsable Inscripto',
            'letra' => 'A',
            'letra_compras' => 'A',
        ]);

        $mensaje = CondicionivaLetraComprasSupport::mensajeLetraIncompatible($condicion, 'C');

        $this->assertNotNull($mensaje);
        $this->assertStringContainsString('(C)', $mensaje);
        $this->assertStringContainsString('A para Responsable Inscripto', $mensaje);
    }

    public function test_letra_e_no_se_valida_aca(): void
    {
        $condicion = new Condicioniva([
            'id' => 1,
            'nombre' => 'Responsable Inscripto',
            'letra' => 'A',
            'letra_compras' => 'A',
        ]);

        $this->assertNull(CondicionivaLetraComprasSupport::mensajeLetraIncompatible($condicion, 'E'));
    }

    public function test_assert_lanza_si_es_incompatible(): void
    {
        $condicion = new Condicioniva([
            'id' => 8,
            'nombre' => 'Monotributo C Proveedores',
            'letra' => 'C',
            'letra_compras' => 'C',
        ]);

        $this->expectException(RuntimeException::class);
        CondicionivaLetraComprasSupport::assertLetraCompatible($condicion, 'A');
    }
}
