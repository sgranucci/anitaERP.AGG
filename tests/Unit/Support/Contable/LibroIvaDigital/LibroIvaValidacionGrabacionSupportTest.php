<?php

namespace Tests\Unit\Support\Contable\LibroIvaDigital;

use App\Support\Contable\LibroIvaDigital\LibroIvaValidacionGrabacionSupport as V;
use PHPUnit\Framework\TestCase;

class LibroIvaValidacionGrabacionSupportTest extends TestCase
{
    private const CONCEPTOS = [
        15 => ['tipo' => 'G', 'tasa' => 21.0],
        21 => ['tipo' => 'G', 'tasa' => 10.5],
        26 => ['tipo' => 'I', 'tasa' => 21.0],
        27 => ['tipo' => 'I', 'tasa' => 10.5],
        30 => ['tipo' => 'P', 'tasa' => null],
        3 => ['tipo' => 'B', 'tasa' => null],
        1 => ['tipo' => 'E', 'tasa' => null],
    ];

    private function registro(array $lineas, float $total): array
    {
        $l = array_map(fn ($x) => ['concepto_id' => $x[0], 'monto' => $x[1]], $lineas);

        return V::registro($l, self::CONCEPTOS, ['punto_venta' => 1, 'numero_comprobante' => 10, 'total' => $total]);
    }

    private function codigos(array $items): array
    {
        return array_map(static fn (array $i): string => $i['tipo'].' '.$i['codigo'], $items);
    }

    public function test_registro_agrupa_neto_e_iva_por_alicuota(): void
    {
        $r = $this->registro([[15, 100], [26, 21], [21, 200], [27, 21], [30, 3]], 345);

        $this->assertSame([
            ['alicuota_iva' => '0005', 'neto_gravado' => 100.0, 'impuesto_liquidado' => 21.0],
            ['alicuota_iva' => '0004', 'neto_gravado' => 200.0, 'impuesto_liquidado' => 21.0],
        ], $r['alicuotas']);
        $this->assertSame(3.0, $r['cabecera']['percepciones_iva']);
        $this->assertSame(42.0, V::ivaTotal($r));
    }

    public function test_v04_con_descuento_negativo_no_da_diferencia(): void
    {
        $r = $this->registro([[1, 6322147.43], [15, 58569164.82], [1, -8346208.40], [26, 12299524.61]], 68844628.46);

        $this->assertSame([], V::v04($r, 50, 'X'));
    }

    public function test_v04_cualquier_diferencia_es_error(): void
    {
        $this->assertSame(['Error V04'], $this->codigos(V::v04($this->registro([[15, 100], [26, 21]], 121.30), 50, 'X')));
        $this->assertSame(['Error V04'], $this->codigos(V::v04($this->registro([[15, 100], [26, 21]], 300), 50, 'X')));
    }

    public function test_v07_percepcion_de_iva_sin_iva(): void
    {
        $this->assertSame(['Error V07'], $this->codigos(V::v07($this->registro([[15, 100], [30, 3]], 103), 'X')));
        $this->assertSame([], V::v07($this->registro([[15, 100], [26, 21], [30, 3]], 124), 'X'));
    }

    public function test_v01_cuit(): void
    {
        $this->assertSame([], V::v01('30-50001091-2', 'A', 'X'));
        $this->assertSame(['Error V01'], $this->codigos(V::v01('30500010913', 'A', 'X')));
        $this->assertSame(['Error V01'], $this->codigos(V::v01('', 'B', 'X')));
        $this->assertSame([], V::v01('', 'E', 'X'));
    }

    public function test_v06_cuentas_de_iva_sin_comprobante(): void
    {
        $iva = ['114010002', '114010009'];
        $this->assertSame(['Error V06'], $this->codigos(V::v06(['532040001', '114010009'], $iva, 0, 'X')));
        $this->assertSame([], V::v06(['532040001', '114010009'], $iva, 1, 'X'));
        $this->assertSame([], V::v06(['532040001'], $iva, 0, 'X'));
    }

    public function test_v08_asiento_manual_y_excepcion_de_liquidacion(): void
    {
        $iva = ['114010002', '114010009'];
        $this->assertSame(['Error V08'], $this->codigos(V::v08(['114010009', '214010001'], $iva, false, [''], 'X')));
        $this->assertSame([], V::v08(['114010009', '214010001'], $iva, true, [''], 'X'));
        $this->assertSame([], V::v08(['114010002', '114010006'], $iva, false, ['Ajuste asignacion IVA'], 'X'));
        $this->assertSame([], V::v08(['532040001', '111010001'], $iva, false, [''], 'X'));
    }

    public function test_v09_sin_iva_minimo_y_alicuota(): void
    {
        $regla = [['nombre' => 'La cuenta 532040-001', 'alicuota_esperada' => 21.0, 'importe_minimo' => null]];
        $this->assertSame(['Alerta V09'], $this->codigos(V::v09($regla, 1000, 0, [], 'X')));
        $this->assertSame([], V::v09($regla, 1000, 5000, [], 'X'));
        $this->assertSame([], V::v09($regla, 1000, 0, [21.0], 'X'));
        $this->assertSame(['Alerta V09'], $this->codigos(V::v09($regla, 1000, 0, [10.5], 'X')));
    }

    public function test_v09_importe_usa_la_comision_y_no_el_total_de_la_op(): void
    {
        $lineas = [
            ['codigo' => '111050009', 'conceptogasto_id' => 0, 'monto' => -510004],
            ['codigo' => '215010001', 'conceptogasto_id' => 0, 'monto' => 510000],
            ['codigo' => '532040-001', 'conceptogasto_id' => 36, 'monto' => 4],
        ];

        $this->assertSame(4.0, V::importeGastoV09($lineas, ['532040001'], 0, false));
        $this->assertSame([], V::v09(
            [['nombre' => 'La cuenta 532040-001', 'alicuota_esperada' => null, 'importe_minimo' => null]],
            V::importeGastoV09($lineas, ['532040001'], 0, false),
            1000,
            [],
            'X'
        ));
    }

    public function test_v09_importe_toma_la_cuenta_del_concepto_si_no_esta_en_la_lista(): void
    {
        $lineas = [
            ['codigo' => '111050009', 'conceptogasto_id' => 0, 'monto' => -1500],
            ['codigo' => '532040002', 'conceptogasto_id' => 36, 'monto' => 1500],
        ];

        $this->assertSame(1500.0, V::importeGastoV09($lineas, ['532040001'], 36, true));
        $this->assertSame(0.0, V::importeGastoV09($lineas, ['532040001'], 36, false));
    }

    public function test_v15_reverso_sin_origen(): void
    {
        $this->assertSame(['Error V15'], $this->codigos(V::v15('X', 1, 'ajuste', ['E', 'I'], false, 'X')));
        $this->assertSame(['Error V15'], $this->codigos(V::v15('A', 99000003, '', ['P'], false, 'X')));
        $this->assertSame([], V::v15('X', 1, 'Reverso contable de CP#34145', ['E', 'I'], true, 'X'));
        $this->assertSame([], V::v15('X', 1, 'NC interna sin impacto', ['E'], false, 'X'));
        $this->assertSame([], V::v15('A', 1234, '', ['G', 'I'], false, 'X'));
        $this->assertSame(34145, V::origenReverso('Reverso contable de CP#34145 (FGA A-0010-69575)'));
        $this->assertNull(V::origenReverso('otra cosa'));
    }

    public function test_codigo_tasa(): void
    {
        $this->assertSame('0005', V::codigoTasa(21.0));
        $this->assertSame('0004', V::codigoTasa(10.5));
        $this->assertSame('0006', V::codigoTasa(27.0));
        $this->assertSame('', V::codigoTasa(null));
    }
}
