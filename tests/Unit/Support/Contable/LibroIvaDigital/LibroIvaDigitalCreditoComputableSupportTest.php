<?php

namespace Tests\Unit\Support\Contable\LibroIvaDigital;

use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalCreditoComputableSupport as Credito;
use PHPUnit\Framework\TestCase;

class LibroIvaDigitalCreditoComputableSupportTest extends TestCase
{
    private const FECHA = '2026-11-30';

    private function reglas(): array
    {
        $regla = static fn (string $cuenta, string $clase, ?float $pct, ?string $cuit = null, bool $requiere = false, string $desde = '2026-01-01') => [
            'cuenta_codigo' => $cuenta,
            'proveedor_cuit' => $cuit,
            'clase' => $clase,
            'porcentaje' => $pct,
            'requiere_proveedor' => $requiere,
            'vigencia_desde' => $desde,
            'vigencia_hasta' => null,
        ];

        return [
            $regla('114010-001', Credito::CLASE_DIRECTO, 100),
            $regla('114010-002', Credito::CLASE_PRORRATEO, null),
            $regla('114010-006', Credito::CLASE_PRORRATEO, null, null, true),
            $regla('114010-006', Credito::CLASE_DIRECTO, 84.67360454115422, '30704769500'),
            $regla('114010-006', Credito::CLASE_PRORRATEO, null, '30642023876'),
        ];
    }

    private function registro(int $id, string $cuit, array $alicuotas, string $tipo = '001', string $abrev = 'FAC'): array
    {
        return [
            'comprobante_id' => $id,
            'cabecera' => ['tipo_comprobante' => $tipo, 'numero_identificacion' => $cuit, 'punto_venta' => 1, 'numero_comprobante' => $id],
            'iva_simple' => ['abreviatura_tipo' => $abrev],
            'alicuotas' => $alicuotas,
        ];
    }

    public function test_normaliza_cuenta_sin_guion(): void
    {
        $this->assertSame('114010-006', Credito::normalizarCuenta('114010006'));
        $this->assertSame('114010-006', Credito::normalizarCuenta('114010-006'));
    }

    public function test_regla_por_proveedor_gana_sobre_la_general(): void
    {
        $regla = Credito::resolverRegla($this->reglas(), '114010-006', '30704769500', self::FECHA);
        $this->assertSame(Credito::CLASE_DIRECTO, $regla['clase']);

        $general = Credito::resolverRegla($this->reglas(), '114010-006', '20111111112', self::FECHA);
        $this->assertSame(Credito::CLASE_PRORRATEO, $general['clase']);
        $this->assertNull($general['proveedor_cuit']);
    }

    public function test_regla_fuera_de_vigencia_no_aplica(): void
    {
        $this->assertNull(Credito::resolverRegla($this->reglas(), '114010-001', '', '2025-12-31'));
    }

    public function test_proveedor_sin_porcentaje_en_cuenta_que_lo_exige_da_error_b01(): void
    {
        $f = Credito::factores([['cuenta' => '114010006', 'monto' => 100]], $this->reglas(), '20111111112', self::FECHA);
        $this->assertSame('B01', $f['errores'][0]['codigo']);
        $this->assertSame(0.0, $f['directo']);
        $this->assertSame(0.0, $f['prorrateo']);
    }

    public function test_reparte_directo_y_prorrateo_por_cuenta_del_asiento(): void
    {
        $registros = [
            $this->registro(1, '30500000001', [['neto' => 1000, 'iva' => 210, 'concepto' => 1, 'alicuota_codigo' => 5]]),
            $this->registro(2, '30500000002', [['neto' => 1000, 'iva' => 210, 'concepto' => 3, 'alicuota_codigo' => 5]]),
        ];
        $iva = [
            1 => [['cuenta' => '114010001', 'monto' => 210]],
            2 => [['cuenta' => '114010002', 'monto' => 210]],
        ];

        $r = Credito::calcular($registros, $iva, $this->reglas(), 4.0, self::FECHA);

        $this->assertSame(210.0, $r['totales']['directo']);
        $this->assertSame(8.4, $r['totales']['prorrateo']);
        $this->assertSame(218.4, $r['totales']['computable']);
        $this->assertSame(201.6, $r['totales']['no_computable']);
        $this->assertSame([], $r['errores']);
    }

    public function test_porcentaje_de_proveedor_en_alquileres(): void
    {
        $registros = [$this->registro(1, '30704769500', [['neto' => 1000, 'iva' => 210, 'concepto' => 2, 'alicuota_codigo' => 5]])];
        $iva = [1 => [['cuenta' => '114010006', 'monto' => 210]]];

        $r = Credito::calcular($registros, $iva, $this->reglas(), 4.0, self::FECHA);

        $this->assertSame(round(210 * 0.8467360454115422, 2), $r['totales']['directo']);
    }

    public function test_ico_va_a_servicios_y_sin_asiento_es_alerta_b02(): void
    {
        $registros = [$this->registro(0, '30500000001', [['neto' => 100, 'iva' => 21, 'concepto' => 1, 'alicuota_codigo' => 5]], '001', 'ICO')];

        $r = Credito::calcular($registros, [], $this->reglas(), 4.0, self::FECHA);

        $this->assertSame(3, $r['filas'][0]['concepto']);
        $this->assertSame('B02', $r['errores'][0]['codigo']);
        $this->assertSame(0.0, $r['totales']['computable']);
    }

    public function test_nota_de_credito_va_entera_al_archivo_y_su_computable_a_restituir(): void
    {
        $registros = [$this->registro(1, '30500000001', [['neto' => 100, 'iva' => 21, 'concepto' => 1, 'alicuota_codigo' => 5]], '003')];
        $iva = [1 => [['cuenta' => '114010001', 'monto' => -21]]];

        $r = Credito::calcular($registros, $iva, $this->reglas(), 4.0, self::FECHA);

        $this->assertSame([], $r['filas']);
        $this->assertSame(21.0, $r['filas_restitucion'][0]['iva']);
        $this->assertSame(21.0, $r['totales']['restituir']);
    }

    public function test_diferencia_de_centavos_queda_en_bienes_21(): void
    {
        $registros = [];
        $iva = [];
        foreach (range(1, 3) as $id) {
            $registros[] = $this->registro($id, '30500000001', [
                ['neto' => 10, 'iva' => 1.05, 'concepto' => 1, 'alicuota_codigo' => 4],
                ['neto' => 10, 'iva' => 2.1, 'concepto' => 1, 'alicuota_codigo' => 5],
            ]);
            $iva[$id] = [['cuenta' => '114010002', 'monto' => 3.15]];
        }

        $r = Credito::calcular($registros, $iva, $this->reglas(), 3.333333, self::FECHA);

        $suma = round(array_sum(array_column($r['filas'], 'computable')), 2);
        $this->assertSame($r['totales']['computable'], $suma);
    }
}
