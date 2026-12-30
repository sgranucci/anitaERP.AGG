<?php

namespace Tests\Unit\Support\Contable\LibroIvaDigital;

use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalBorradorAlertasSupport as Alertas;
use PHPUnit\Framework\TestCase;

class LibroIvaDigitalBorradorAlertasSupportTest extends TestCase
{
    private function registro(int $id, float $total, array $alicuotas, array $cabecera = []): array
    {
        return [
            'comprobante_id' => $id,
            'cabecera' => $cabecera + ['punto_venta' => 1, 'numero_comprobante' => $id, 'importe_total' => $total, 'nombre_vendedor' => 'PROV'],
            'iva_simple' => ['abreviatura_tipo' => 'ICO'],
            'alicuotas' => $alicuotas,
        ];
    }

    private function codigos(array $items): array
    {
        return array_map(static fn (array $i): string => $i['tipo'].' '.$i['codigo'], $items);
    }

    public function test_comprobante_correcto_no_genera_items(): void
    {
        $items = Alertas::validarComprobantes([
            $this->registro(1, 121, [['alicuota_iva' => '0005', 'neto_gravado' => 100, 'impuesto_liquidado' => 21]]),
        ], [1 => ['fechacomprobante' => '2026-11-01', 'fechaiva' => '2026-11-01']], 1, 50);

        $this->assertSame([], $items);
    }

    public function test_iva_que_no_coincide_con_la_tasa_es_v02(): void
    {
        $items = Alertas::validarComprobantes([
            $this->registro(1, 110.5, [['alicuota_iva' => '0005', 'neto_gravado' => 100, 'impuesto_liquidado' => 10.5]]),
        ], [], 1, 50);

        $this->assertSame(['Error V02'], $this->codigos($items));
        $this->assertSame('ICO 0001-00000001', $items[0]['referencia']);
    }

    public function test_iva_del_asiento_contra_el_libro_respeta_el_margen(): void
    {
        $this->assertFalse(Alertas::ivaAsientoDifiereDelLibro(1008.05, 1000, 100));
        $this->assertFalse(Alertas::ivaAsientoDifiereDelLibro(1100, 1000, 100));
        $this->assertTrue(Alertas::ivaAsientoDifiereDelLibro(1100.01, 1000, 100));
        $this->assertTrue(Alertas::ivaAsientoDifiereDelLibro(1001.30, 1000, 1));
    }

    public function test_neto_gravado_sin_iva_es_v03(): void
    {
        $items = Alertas::validarComprobantes([
            $this->registro(1, 100, [['alicuota_iva' => '0005', 'neto_gravado' => 100, 'impuesto_liquidado' => 0]]),
        ], [], 1, 50);

        $this->assertSame(['Error V03'], $this->codigos($items));
    }

    public function test_total_distinto_es_siempre_error_v04(): void
    {
        $alicuota = [['alicuota_iva' => '0005', 'neto_gravado' => 100, 'impuesto_liquidado' => 21]];
        $items = Alertas::validarComprobantes([
            $this->registro(1, 131, $alicuota),
            $this->registro(2, 221, $alicuota),
        ], [], 1, 50);

        $this->assertSame(['Error V04', 'Error V04'], $this->codigos($items));
    }

    public function test_v04_descuento_negativo_no_infla_componentes(): void
    {
        $items = Alertas::validarComprobantes([
            $this->registro(1, 90, [['alicuota_iva' => '0005', 'neto_gravado' => 100, 'impuesto_liquidado' => 21]], [
                'operaciones_exentas' => -31,
            ]),
        ], [], 1, 50);

        $this->assertSame([], $items);
    }

    public function test_fecha_iva_anterior_al_comprobante_es_v05(): void
    {
        $items = Alertas::validarComprobantes([
            $this->registro(1, 121, [['alicuota_iva' => '0005', 'neto_gravado' => 100, 'impuesto_liquidado' => 21]]),
        ], [1 => ['fechacomprobante' => '2026-11-10', 'fechaiva' => '2026-10-31']], 1, 50);

        $this->assertSame(['Error V05'], $this->codigos($items));
    }

    public function test_armar_marca_aprobadas_y_cuenta_pendientes(): void
    {
        $resultado = [
            'compras' => ['omitidos' => [
                ['motivo' => 'sin_cuit', 'tipo_abrev' => 'ICO', 'punto_venta' => 1, 'numero_comprobante' => 15490, 'importe_total' => 10],
                ['motivo' => 'anulado', 'tipo_abrev' => 'FAC', 'punto_venta' => 2, 'numero_comprobante' => 7, 'importe_total' => 5],
            ]],
            'validaciones' => ['Aviso del libro'],
        ];
        $percepciones = ['total' => 100.0, 'saldo_periodo' => -105.0];

        $items = Alertas::armar($resultado, [], [], [], $percepciones, [], ['v02' => 1, 'v04' => 50], [
            'B04|FAC 0002-00000007' => 'Anulado en ARCA',
        ]);

        $this->assertSame(['Error V01', 'Alerta B04', 'Alerta V13', 'Alerta LID'], $this->codigos($items));
        $this->assertSame('Anulado en ARCA', $items[1]['aprobada']);
        $this->assertSame(3, Alertas::pendientes($items));
    }
}
