<?php

namespace Tests\Unit\Support\Compras;

use App\Models\Stock\Recepcion_Proveedor;
use App\Support\Compras\ComprobanteProveedorComVigenteSupport;
use App\Support\Stock\RecepcionProveedorEstados;
use PHPUnit\Framework\TestCase;

final class ComprobanteProveedorComVigenteSupportTest extends TestCase
{
    public function test_ids_vigentes_excluye_recepciones_totalmente_devueltas(): void
    {
        $docs = [
            ['id' => 1, 'tipo' => Recepcion_Proveedor::TIPO_RECEPCION, 'estado' => RecepcionProveedorEstados::CONFIRMADA, 'recepcion_referencia_id' => null, 'cantidad_total' => 100.0, 'fecha' => '2026-08-01'],
            ['id' => 2, 'tipo' => Recepcion_Proveedor::TIPO_DEVOLUCION, 'estado' => RecepcionProveedorEstados::CONFIRMADA, 'recepcion_referencia_id' => 1, 'cantidad_total' => 100.0, 'fecha' => '2026-09-01'],
            ['id' => 3, 'tipo' => Recepcion_Proveedor::TIPO_RECEPCION, 'estado' => RecepcionProveedorEstados::CONFIRMADA, 'recepcion_referencia_id' => null, 'cantidad_total' => 100.0, 'fecha' => '2026-11-04'],
        ];

        $vigentes = ComprobanteProveedorComVigenteSupport::idsComVigentes($docs);

        $this->assertSame([3], $vigentes);
        $this->assertSame(3, ComprobanteProveedorComVigenteSupport::ultimaId($vigentes));
    }

    public function test_necesita_religar_cuando_pivot_solo_tiene_obsoletas(): void
    {
        $this->assertTrue(ComprobanteProveedorComVigenteSupport::necesitaReligar([1, 2], [3]));
        $this->assertFalse(ComprobanteProveedorComVigenteSupport::necesitaReligar([3], [3]));
        $this->assertFalse(ComprobanteProveedorComVigenteSupport::necesitaReligar([3, 4], [3, 4]));
        $this->assertTrue(ComprobanteProveedorComVigenteSupport::necesitaReligar([], [3]));
        $this->assertFalse(ComprobanteProveedorComVigenteSupport::necesitaReligar([1], []));
    }

    public function test_diferencia_y_marca_idempotencia(): void
    {
        $this->assertTrue(ComprobanteProveedorComVigenteSupport::hayDiferenciaAImputar(-32130.0));
        $this->assertTrue(ComprobanteProveedorComVigenteSupport::diferenciaDentroTolerancia(-32130.0, 22169700.0));
        $this->assertFalse(ComprobanteProveedorComVigenteSupport::diferenciaDentroTolerancia(-2000000.0, 22169700.0));

        $marca = ComprobanteProveedorComVigenteSupport::marcaAsientoDif(21994, 69692, -32130.0);
        $this->assertTrue(ComprobanteProveedorComVigenteSupport::asientoYaRegistrado($marca, 21994, 69692, -32130.0));
        $this->assertFalse(ComprobanteProveedorComVigenteSupport::asientoYaRegistrado($marca, 21994, 69692, -100.0));
    }

    public function test_pivot_distinto(): void
    {
        $this->assertTrue(ComprobanteProveedorComVigenteSupport::pivotDistinto([1, 2], [3]));
        $this->assertFalse(ComprobanteProveedorComVigenteSupport::pivotDistinto([3], [3]));
        $this->assertFalse(ComprobanteProveedorComVigenteSupport::pivotDistinto([2, 1], [1, 2]));
    }
}
