<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\TransferenciaCrown\PxsolVoucherNormalizer;
use PHPUnit\Framework\TestCase;

final class PxsolVoucherNormalizerTest extends TestCase
{
    public function test_iva_cero_no_queda_como_gravado_al_21(): void
    {
        $fila = PxsolVoucherNormalizer::aFila([
            'voucher_type' => 'Factura A',
            'fiscal_point_of_sale' => 128,
            'cbte_number' => 1230,
            'cbte_date' => '2026-11-18',
            'sub_total' => '637185.78',
            'iva' => '0.00',
            'total' => '637185.78',
            'cae' => '86463279294820',
            'document_number' => '30612067267',
            'social_reason' => 'Organizacion De Servicios Turisticos Srl',
            'payment_type' => '[Cuenta_Corriente]',
        ]);

        $this->assertSame(0.0, $fila['gravado21']);
        $this->assertSame(0.0, $fila['iva21']);
        $this->assertSame(637185.78, $fila['exento']);
        $this->assertSame(637185.78, $fila['total']);
    }

    public function test_factura_con_iva_sigue_en_gravado_21(): void
    {
        $fila = PxsolVoucherNormalizer::aFila([
            'voucher_type' => 'Factura A',
            'fiscal_point_of_sale' => 128,
            'cbte_number' => 1243,
            'cbte_date' => '2026-11-20',
            'sub_total' => '526599.81',
            'iva' => '110585.97',
            'total' => '637185.78',
        ]);

        $this->assertSame(526599.81, $fila['gravado21']);
        $this->assertSame(110585.97, $fila['iva21']);
        $this->assertSame(0.0, $fila['exento']);
    }
}
