<?php

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\ArcaCaeRecuperadoSupport;
use App\Support\Ventas\EmisionContencionSupport;
use App\Support\Ventas\EmisionPostCommitSupport;
use RuntimeException;
use Tests\TestCase;

class EmisionContencionSupportTest extends TestCase
{
    private const DEADLOCK = 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction';

    private const ESPERA = 'SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction';

    public function test_reintenta_con_el_numero_que_ya_tiene_cae(): void
    {
        $numeros = [];
        $r = EmisionContencionSupport::transaccion(function (array $payload) use (&$numeros) {
            $numeros[] = $payload['numerocomprobante_forzado'] ?? null;
            if (count($numeros) === 1) {
                EmisionContencionSupport::registrarCaeOtorgado(850603, '86529831286616');
                throw new RuntimeException(self::DEADLOCK);
            }

            return 'ok';
        }, [], 'test', 1);

        $this->assertSame('ok', $r);
        $this->assertSame([null, 850603], $numeros);
    }

    public function test_conserva_el_numero_si_el_segundo_intento_cae_antes_del_cae(): void
    {
        $numeros = [];
        EmisionContencionSupport::transaccion(function (array $payload) use (&$numeros) {
            $numeros[] = $payload['numerocomprobante_forzado'] ?? null;
            if (count($numeros) === 1) {
                EmisionContencionSupport::registrarCaeOtorgado(10, '1');
            }
            if (count($numeros) < 3) {
                throw new RuntimeException(self::DEADLOCK);
            }
        }, [], 'test', 1);

        $this->assertSame([null, 10, 10], $numeros);
    }

    public function test_espera_agotada_reintenta_una_sola_vez(): void
    {
        $this->assertSame(2, $this->intentosHastaFallar(self::ESPERA));
    }

    public function test_deadlock_se_rinde_al_tercer_intento(): void
    {
        $this->assertSame(3, $this->intentosHastaFallar(self::DEADLOCK));
    }

    public function test_no_reintenta_otros_errores_aunque_contengan_1213(): void
    {
        $this->assertSame(1, $this->intentosHastaFallar('No pudo grabar el CAE 86121312051616'));
    }

    public function test_detecta_el_deadlock_envuelto_en_otra_excepcion(): void
    {
        $e = new RuntimeException('No pudo grabar', 0, new RuntimeException(self::DEADLOCK));

        $this->assertTrue(EmisionContencionSupport::esDeadlock($e));
    }

    public function test_reconoce_el_mismo_comprobante(): void
    {
        $this->assertNull(ArcaCaeRecuperadoSupport::motivoNoCoincide($this->dataCae(), $this->consulta()));
    }

    public function test_rechaza_otro_comprobante_del_mismo_importe(): void
    {
        $casos = [
            'fecha distinta' => ['cbte_fch' => '20261223'],
            'receptor distinto' => ['doc_tipo' => 80, 'doc_nro' => '30111111118'],
            'importe distinto' => ['imp_total' => 3900.10],
            'falta el importe para comparar' => ['imp_total' => null],
        ];
        foreach ($casos as $motivo => $cambio) {
            $this->assertSame(
                $motivo,
                ArcaCaeRecuperadoSupport::motivoNoCoincide($this->dataCae(), array_merge($this->consulta(), $cambio)),
            );
        }
    }

    public function test_falla_posterior_al_commit_responde_factura_emitida(): void
    {
        $r = EmisionPostCommitSupport::respuesta(
            ['venta_id' => 5, 'factura' => 'B 1-2', 'anita_pendiente' => ['x' => 1]],
            new RuntimeException(self::DEADLOCK),
            'test',
            1,
        );

        $this->assertArrayNotHasKey('error', $r);
        $this->assertArrayNotHasKey('anita_pendiente', $r);
        $this->assertSame(5, $r['venta_id']);
        $this->assertStringContainsString('no la vuelva a emitir', $r['warn']);
    }

    private function intentosHastaFallar(string $mensaje): int
    {
        $intentos = 0;
        try {
            EmisionContencionSupport::transaccion(function () use (&$intentos, $mensaje) {
                $intentos++;
                throw new RuntimeException($mensaje);
            }, [], 'test', 1);
            $this->fail('Debía fallar');
        } catch (RuntimeException $e) {
            $this->assertSame($mensaje, $e->getMessage());
        }

        return $intentos;
    }

    /** @return array<string, mixed> */
    private function dataCae(): array
    {
        return ['total' => 3900.0, 'fechacomprobante' => '20261224', 'tipodoc' => 99, 'numerodocumento' => '0'];
    }

    /** @return array<string, mixed> */
    private function consulta(): array
    {
        return ['imp_total' => 3900.0, 'cbte_fch' => '20261224', 'doc_tipo' => 99, 'doc_nro' => '0'];
    }
}
