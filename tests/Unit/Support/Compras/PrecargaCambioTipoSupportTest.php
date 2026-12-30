<?php

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\PrecargaCambioTipoSupport as S;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PrecargaCambioTipoSupportTest extends TestCase
{
    private function audit(string $event, ?int $old, ?int $new, ?int $user = null, string $fecha = '2026-12-29 10:00:00'): array
    {
        return ['event' => $event, 'old' => $old, 'new' => $new, 'user_id' => $user, 'fecha' => $fecha];
    }

    public function test_periodo_por_defecto_es_ayer(): void
    {
        $this->assertSame(['2026-12-30', '2026-12-30'], S::periodo('2026-12-31', '2026-12-30'));
        $this->assertSame(['2026-12-30', '2026-12-30'], S::periodo('2026-12-31', null));
        $this->assertSame(['2026-12-30', '2026-12-30'], S::periodo('2026-12-31', '2026-12-31'));
    }

    public function test_el_lunes_cubre_desde_el_viernes_y_el_recupero_tiene_tope(): void
    {
        $this->assertSame(['2026-12-18', '2026-12-20'], S::periodo('2026-12-21', '2026-12-18'));
        $this->assertSame(['2026-11-30', '2026-12-30'], S::periodo('2026-12-31', '2026-01-01'));
    }

    public function test_periodo_explicito(): void
    {
        $this->assertSame(['2026-12-01', '2026-12-10'], S::periodo('2026-12-30', null, '2026-12-01', '2026-12-10'));
        $this->assertSame(['2026-12-10', '2026-12-10'], S::periodo('2026-12-30', null, '', '2026-12-10'));
        $this->assertSame(['2026-12-30', '2026-12-30'], S::periodo('2026-12-30', null, '2026-12-30', ''));
    }

    public function test_fecha_invalida(): void
    {
        $this->expectException(InvalidArgumentException::class);
        S::periodo('2026-12-30', null, '2026-02-31');
    }

    public function test_cambio_en_la_precarga_conserva_el_tipo_original(): void
    {
        $r = S::recorrido(
            [$this->audit('created', null, 37), $this->audit('updated', 37, 39, 65), $this->audit('updated', 37, 39, 65)],
            39,
            [$this->audit('created', null, 39, 178)],
            39,
            178
        );

        $this->assertSame(37, $r['original']);
        $this->assertSame([S::MOMENTO_PRECARGA], $r['momentos']);
        $this->assertSame(65, $r['usuario_id']);
        $this->assertFalse($r['sin_auditoria']);
    }

    public function test_cambio_al_cargar_y_edicion_posterior(): void
    {
        $pre = [$this->audit('created', null, 23)];

        $r = S::recorrido($pre, 23, [$this->audit('created', null, 22, 178)], 22, 178);
        $this->assertSame([S::MOMENTO_CARGA], $r['momentos']);
        $this->assertSame(178, $r['usuario_id']);
        $this->assertNull($r['ultima_edicion']);

        $r = S::recorrido($pre, 23, [$this->audit('created', null, 23, 178), $this->audit('updated', 23, 22, 2)], 22, 178);
        $this->assertSame([S::MOMENTO_EDICION], $r['momentos']);
        $this->assertSame(2, $r['usuario_id']);
        $this->assertSame('2026-12-29 10:00:00', $r['ultima_edicion']);
    }

    public function test_sin_auditoria_usa_el_tipo_actual_de_la_precarga(): void
    {
        $r = S::recorrido([], 23, [], 22, 178);

        $this->assertTrue($r['sin_auditoria']);
        $this->assertSame(23, $r['original']);
        $this->assertSame([S::MOMENTO_CARGA], $r['momentos']);
    }

    public function test_clasificacion(): void
    {
        $c = S::clasificar('FIB', 'FC', 'FIS', 'FC');
        $this->assertSame(S::CLASE, $c['categoria']);
        $this->assertSame('Bien → Servicio', $c['detalle']);

        $this->assertSame(S::FAMILIA, S::clasificar('FNB', 'FC', 'DNB', 'ND')['categoria']);
        $this->assertSame(S::IVA, S::clasificar('FIS', 'FC', 'FNS', 'FC')['categoria']);
        $this->assertSame(S::OTRO, S::clasificar('FIB', 'FC', 'FGA', 'FC')['categoria']);
        $this->assertSame(S::OTRO, S::clasificar('FIB', 'FC', 'FIM', 'FC')['categoria']);
        $this->assertSame(S::CLASE, S::clasificar('FIB', 'FC', 'FIX', 'FC', ['X'])['categoria']);

        $c = S::clasificar('FIB', 'FC', 'DIS', 'ND');
        $this->assertSame(S::CLASE, $c['categoria']);
        $this->assertSame('Bien → Servicio · Factura → Nota de débito', $c['detalle']);
    }

    public function test_familia_y_porcentaje(): void
    {
        $this->assertSame('FC', S::familia('FIB', '01'));
        $this->assertSame('ND', S::familia('NDC', '02'));
        $this->assertSame('NC', S::familia('CIS', '003'));
        $this->assertSame('REC', S::familia('REC', '01'));
        $this->assertNull(S::familia('COM', '04'));
        $this->assertSame('7,9 %', S::porcentaje(43, 546));
        $this->assertSame('0,0 %', S::porcentaje(0, 0));
    }
}
