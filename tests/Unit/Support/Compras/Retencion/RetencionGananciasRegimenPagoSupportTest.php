<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Compras\Retencion;

use App\Models\Compras\Proveedor;
use App\Models\Compras\Retencionganancia;
use App\Models\Configuracion\Condicioniva;
use App\Support\Compras\ProveedorActividadRetencionGananciasSupport;
use App\Support\Compras\Retencion\RetencionGananciasRegimenPagoSupport;
use App\Support\Configuracion\ParametroSistemaSupport;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RetencionGananciasRegimenPagoSupportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ProveedorActividadRetencionGananciasSupport::resetCatalogoCache();
        Cache::forget('parametro_sistema.mapa');
        config([
            'compras_control_ganancias.mapeo_actividad_arca_habilitado' => false,
            'compras_control_ganancias.retencion_factura_a_leyenda_codigo' => '12',
            'compras_control_ganancias.cache_arca_segundos' => 60,
            'arca.padron_validacion_proveedor.condicioniva_responsable_inscripto_id' => 1,
            'arca.padron_validacion_proveedor.condicioniva_monotributo_id' => 4,
            'arca.padron_validacion_proveedor.impuesto_monotributo_id' => 20,
        ]);
        // Evita SOAP real en tests que llegan a la tipificación ARCA.
        Cache::put('compras_control_ganancias_arca_30712345678', [
            'impuestos' => [
                [
                    'idImpuesto' => 30,
                    'descripcionImpuesto' => 'IVA',
                    'estadoImpuesto' => 'AC',
                    'fuente' => 'regimen_general',
                ],
            ],
            'datosMonotributo' => null,
            'actividadPrincipal' => null,
        ], 60);
    }

    public function test_flag_apagado_usa_abm(): void
    {
        $this->forzarFlag(false);
        $prov = $this->proveedorRiConCodigo('78', 'Servicios', 10);

        $res = RetencionGananciasRegimenPagoSupport::resolverParaPago($prov);

        $this->assertSame('abm', $res['origen']);
        $this->assertSame(10, $res['retencionganancia_id']);
        $this->assertSame('78', $res['codigo']);
        $this->assertFalse($res['bloquea_pago']);
    }

    public function test_flag_encendido_igual_usa_abm(): void
    {
        $this->forzarFlag(true);
        $prov = $this->proveedorRiConCodigo('1', 'Bienes Muebles y de Cambio', 1);

        $res = RetencionGananciasRegimenPagoSupport::resolverParaPago($prov);

        $this->assertSame('abm', $res['origen']);
        $this->assertSame(1, $res['retencionganancia_id']);
        $this->assertSame('1', $res['codigo']);
        $this->assertTrue($res['retiene']);
        $this->assertFalse($res['bloquea_pago']);
    }

    public function test_retiene_si_y_sin_codigo_bloquea(): void
    {
        $this->forzarFlag(true);
        $sinCodigo = Retencionganancia::query()->where('codigo', '0')->first(['id', 'codigo', 'nombre']);
        if ($sinCodigo === null) {
            $this->markTestSkipped('Falta maestro código 0');
        }

        $prov = $this->proveedorRiConCodigo('0', (string) $sinCodigo->nombre, (int) $sinCodigo->id);
        $prov->retieneganancia = 'S';
        $prov->condicionganancia = 'I';

        $res = RetencionGananciasRegimenPagoSupport::resolverParaPago($prov);

        $this->assertSame('abm_retiene_sin_codigo', $res['origen']);
        $this->assertTrue($res['retiene']);
        $this->assertTrue($res['bloquea_pago']);
    }

    public function test_tipificacion_leyenda_gana_con_flag_apagado(): void
    {
        $this->forzarFlag(false);
        $maestro = Retencionganancia::query()->where('codigo', '12')->first(['id', 'codigo', 'nombre']);
        if ($maestro === null) {
            $this->markTestSkipped('Falta maestro código 12');
        }

        ProveedorActividadRetencionGananciasSupport::resetCatalogoCache();
        $prov = $this->proveedorRiConCodigo('78', 'Servicios', 10);
        $prov->retencion_factura_a_leyenda = true;

        $res = RetencionGananciasRegimenPagoSupport::resolverParaPago($prov);

        $this->assertSame('factura_a_leyenda', $res['origen']);
        $this->assertSame((int) $maestro->id, (int) $res['retencionganancia_id']);
        $this->assertSame('12', $res['codigo']);
    }

    public function test_abm_no_retiene_prevalece_con_flag_encendido(): void
    {
        $this->forzarFlag(true);
        $sinCodigo = Retencionganancia::query()->where('codigo', '0')->first(['id', 'codigo', 'nombre']);
        if ($sinCodigo === null) {
            $this->markTestSkipped('Falta maestro código 0');
        }

        $prov = $this->proveedorRiConCodigo('0', (string) $sinCodigo->nombre, (int) $sinCodigo->id);
        $prov->retieneganancia = 'N';
        $prov->condicionganancia = 'I';
        $prov->retencionganancia_id = (int) $sinCodigo->id;
        $prov->setRelation('retencionganancias', $sinCodigo);

        $res = RetencionGananciasRegimenPagoSupport::resolverParaPago($prov);

        $this->assertSame('abm_no_retiene', $res['origen']);
        $this->assertFalse($res['retiene']);
        $this->assertSame((int) $sinCodigo->id, (int) $res['retencionganancia_id']);
        $this->assertSame('0', $res['codigo']);
        $this->assertFalse($res['bloquea_pago']);
    }

    public function test_leyenda_sigue_ganando_sobre_abm_no_retiene(): void
    {
        $this->forzarFlag(true);
        $maestro = Retencionganancia::query()->where('codigo', '12')->first(['id', 'codigo', 'nombre']);
        if ($maestro === null) {
            $this->markTestSkipped('Falta maestro código 12');
        }

        ProveedorActividadRetencionGananciasSupport::resetCatalogoCache();
        $prov = $this->proveedorRiConCodigo('0', 'Sin código', 25);
        $prov->retieneganancia = 'N';
        $prov->retencion_factura_a_leyenda = true;

        $res = RetencionGananciasRegimenPagoSupport::resolverParaPago($prov);

        $this->assertSame('factura_a_leyenda', $res['origen']);
        $this->assertTrue($res['retiene']);
        $this->assertSame('12', $res['codigo']);
    }

    public function test_arca_monotributo_anula_abm_ri_aunque_flag_apagado(): void
    {
        $this->forzarFlag(false);
        $sinCodigo = Retencionganancia::query()->where('codigo', '0')->first(['id', 'codigo', 'nombre']);
        if ($sinCodigo === null) {
            $this->markTestSkipped('Falta maestro código 0');
        }

        ProveedorActividadRetencionGananciasSupport::resetCatalogoCache();
        $prov = $this->proveedorRiConCodigo('78', 'Servicios', 10);
        $this->seedPadronCacheMono($prov);

        $res = RetencionGananciasRegimenPagoSupport::resolverParaPago($prov);

        $this->assertSame('arca_monotributo', $res['origen']);
        $this->assertFalse($res['retiene']);
        $this->assertSame('0', $res['codigo']);
        $this->assertSame((int) $sinCodigo->id, (int) $res['retencionganancia_id']);
    }

    private function forzarFlag(bool $on): void
    {
        Cache::put('parametro_sistema.mapa', [
            ParametroSistemaSupport::CLAVE_RETENCION_GANANCIAS_MAPEO_ACTIVIDAD_ARCA => $on ? '1' : '0',
        ], 60);
    }

    private function seedPadronCacheMono(Proveedor $prov): void
    {
        $cuit = preg_replace('/\D+/', '', (string) $prov->nroinscripcion) ?? '';
        Cache::put('compras_control_ganancias_arca_'.$cuit, [
            'impuestos' => [
                [
                    'idImpuesto' => 20,
                    'descripcionImpuesto' => 'MONOTRIBUTO',
                    'estadoImpuesto' => 'AC',
                    'fuente' => 'monotributo',
                ],
            ],
            'datosMonotributo' => [
                'categoriaMonotributo' => [
                    'idCategoria' => 8,
                    'descripcionCategoria' => 'A LOCACIONES DE SERVICIOS',
                ],
            ],
            'actividadPrincipal' => [
                'idActividad' => 869090,
                'descripcionActividad' => 'SERVICIOS RELACIONADOS CON LA SALUD HUMANA N.C.P.',
            ],
        ], 60);
    }

    private function proveedorRiConCodigo(string $codigo, string $nombre, int $id): Proveedor
    {
        $iva = new Condicioniva;
        $iva->forceFill(['nombre' => 'Responsable Inscripto', 'letra' => 'A']);
        $iva->id = 1;

        $ret = new Retencionganancia;
        $ret->forceFill(['codigo' => $codigo, 'nombre' => $nombre]);
        $ret->id = $id;

        $prov = new Proveedor;
        $prov->forceFill([
            'codigo' => '100',
            'nombre' => 'Proveedor Test',
            'nroinscripcion' => '30-71234567-8',
            'estado' => 'Activo',
            'retieneganancia' => 'S',
            'condicionganancia' => 'I',
            'retencionganancia_id' => $id,
            'retencion_factura_a_leyenda' => false,
            'condicioniva_id' => 1,
        ]);
        $prov->id = 50;
        $prov->setRelation('condicionivas', $iva);
        $prov->setRelation('retencionganancias', $ret);

        return $prov;
    }
}
