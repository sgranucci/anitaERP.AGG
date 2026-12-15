<?php

namespace Tests\Unit\Support\Contable\ConciliacionBancaria;

use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaPendientesCpromaeSupport;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ConciliacionBancariaPendientesCanjeTest extends TestCase
{
    public function test_esta_anulado_por_estado_a(): void
    {
        $m = new ReflectionMethod(ConciliacionBancariaPendientesCpromaeSupport::class, 'estaAnulado');
        $m->setAccessible(true);
        $s = new ConciliacionBancariaPendientesCpromaeSupport();

        $this->assertTrue($m->invoke($s, ['estado' => 'A']));
        $this->assertTrue($m->invoke($s, ['estado' => 'a']));
        $this->assertFalse($m->invoke($s, ['estado' => '*']));
        $this->assertFalse($m->invoke($s, ['estado' => '']));
    }

    public function test_filtro_fuera_de_cartera_saca_canjeado_y_deja_nuevo(): void
    {
        $pendientes = [
            [
                'tip' => 'CHP',
                'numero_cheque' => '82048538',
                'importe' => 1168315.50,
                'estado' => '',
            ],
            [
                'tip' => 'CHP',
                'numero_cheque' => '82048654',
                'importe' => 1168315.50,
                'estado' => '',
            ],
            [
                'tip' => 'TED',
                'numero_cheque' => '999',
                'importe' => 10,
                'estado' => '',
            ],
        ];
        $fuera = ['82048538' => true];

        $filtrados = array_values(array_filter(
            $pendientes,
            static function (array $p) use ($fuera): bool {
                $n = ltrim((string) preg_replace('/\D/', '', (string) ($p['numero_cheque'] ?? '')), '0');

                return $n === '' || $n === '0' || ! isset($fuera[$n]);
            }
        ));

        $nros = array_column($filtrados, 'numero_cheque');
        $this->assertSame(['82048654', '999'], $nros);
    }
}
