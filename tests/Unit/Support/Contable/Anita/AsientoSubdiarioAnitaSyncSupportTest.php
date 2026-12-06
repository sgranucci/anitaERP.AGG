<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Contable\Anita;

use App\Support\Contable\Anita\AsientoSubdiarioAnitaSyncSupport;
use PHPUnit\Framework\TestCase;

/**
 * Sin BD ni bridge: solo el plan de UPDATE de cuentas (caso EGR reclasificado).
 */
final class AsientoSubdiarioAnitaSyncSupportTest extends TestCase
{
    public function test_plan_reclasifica_contrapartida_mismo_importe(): void
    {
        $lineasAnita = [[
            'subd_sistema' => 'T',
            'subd_tipo' => 'EGR',
            'subd_letra' => ' ',
            'subd_sucursal' => 0,
            'subd_nro' => 56105,
            'subd_tipo_mov' => 'H',
            'subd_cuenta' => 110301000,
            'subd_contrapartida' => 714230000,
            'subd_importe' => 518638384.40,
            'subd_nro_operacion' => 8019624,
        ]];

        $piernasErp = [
            ['cuenta' => 110301000, 'dh' => 'H', 'importe' => 518638384.40],
            ['cuenta' => 240112000, 'dh' => 'D', 'importe' => 518638384.40],
        ];

        $plan = AsientoSubdiarioAnitaSyncSupport::armarPlanActualizacionCuentas(
            $lineasAnita,
            $piernasErp,
            'subd'
        );

        $this->assertCount(1, $plan);
        $this->assertSame(110301000, $plan[0]['cuenta_despues']);
        $this->assertSame(240112000, $plan[0]['contra_despues']);
        $this->assertStringContainsString("subd_contrapartida='240112000'", $plan[0]['valores']);
        $this->assertStringContainsString("subd_cuenta='110301000'", $plan[0]['whereArmado']);
        $this->assertStringContainsString("subd_contrapartida='714230000'", $plan[0]['whereArmado']);
        $this->assertStringContainsString("subd_tipo='EGR'", $plan[0]['whereArmado']);
        $this->assertStringContainsString("subd_nro='56105'", $plan[0]['whereArmado']);
    }

    public function test_plan_vacio_si_ya_coincide(): void
    {
        $lineasAnita = [[
            'subd_tipo' => 'EGR',
            'subd_letra' => ' ',
            'subd_sucursal' => 0,
            'subd_nro' => 1,
            'subd_tipo_mov' => 'H',
            'subd_cuenta' => 110301000,
            'subd_contrapartida' => 240112000,
            'subd_importe' => 100.00,
        ]];
        $piernasErp = [
            ['cuenta' => 110301000, 'dh' => 'H', 'importe' => 100.00],
            ['cuenta' => 240112000, 'dh' => 'D', 'importe' => 100.00],
        ];

        $plan = AsientoSubdiarioAnitaSyncSupport::armarPlanActualizacionCuentas(
            $lineasAnita,
            $piernasErp,
            'subd'
        );

        $this->assertSame([], $plan);
    }

    public function test_falla_si_estructura_distinta(): void
    {
        $this->expectException(\RuntimeException::class);

        AsientoSubdiarioAnitaSyncSupport::armarPlanActualizacionCuentas(
            [[
                'subd_tipo' => 'EGR',
                'subd_letra' => ' ',
                'subd_sucursal' => 0,
                'subd_nro' => 1,
                'subd_tipo_mov' => 'H',
                'subd_cuenta' => 110301000,
                'subd_contrapartida' => 714230000,
                'subd_importe' => 100.00,
            ]],
            [
                ['cuenta' => 110301000, 'dh' => 'H', 'importe' => 100.00],
                ['cuenta' => 240112000, 'dh' => 'D', 'importe' => 50.00],
                ['cuenta' => 240112000, 'dh' => 'D', 'importe' => 50.00],
            ],
            'subd'
        );
    }

    public function test_reclasificacion_caja_a_casino_multipartes(): void
    {
        $lineas = [
            [
                'subd_sistema' => 'V', 'subd_tipo' => 'FAC', 'subd_letra' => 'A',
                'subd_sucursal' => 131, 'subd_nro' => 2070, 'subd_tipo_mov' => 'H',
                'subd_cuenta' => 330303000, 'subd_contrapartida' => 110101000,
                'subd_importe' => 129578.68, 'subd_nro_operacion' => 1,
            ],
            [
                'subd_sistema' => 'V', 'subd_tipo' => 'FAC', 'subd_letra' => 'A',
                'subd_sucursal' => 131, 'subd_nro' => 2070, 'subd_tipo_mov' => 'H',
                'subd_cuenta' => 640118000, 'subd_contrapartida' => 110101000,
                'subd_importe' => 617041.32, 'subd_nro_operacion' => 2,
            ],
        ];
        $erp = [
            ['cuenta' => 640118000, 'dh' => 'H', 'importe' => 617041.32],
            ['cuenta' => 330303000, 'dh' => 'H', 'importe' => 129578.68],
            ['cuenta' => 130110000, 'dh' => 'D', 'importe' => 746620.00],
        ];

        $plan = AsientoSubdiarioAnitaSyncSupport::armarPlanReclasificacionCuentaUnica($lineas, $erp, 'subd');
        $this->assertCount(2, $plan);
        $this->assertSame(130110000, $plan[0]['contra_despues']);
        $this->assertSame(130110000, $plan[1]['contra_despues']);
    }
}
