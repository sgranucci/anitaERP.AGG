<?php

namespace App\Services\Compras\Bierzo;

use App\ApiAnita;
use App\Models\Compras\Condicionpago;
use App\Models\Compras\Retencionganancia;
use App\Models\Compras\Retencioniva;
use App\Models\Compras\Tipoempresa;
use App\Support\Configuracion\EntornoEmpresaSupport;
use RuntimeException;

/**
 * Maestros de compras previos al resync de proveedores en EL BIERZO.
 *
 * Variante Surmar (PROVEEDOR_FILTRO_EMPRESA): sin proexcl/propago; exclusiones
 * salen de cabecera promae. Los catálogos retiva/retencion sí existen en Anita
 * y hay que cargarlos antes de mapear prom_cod_retiva / prom_cod_retgan.
 */
final class ComprasMaestrosAnitaElBierzoSyncService
{
    private const PATH_DEFAULT = '/usr2/bierzo';

    /**
     * @return array{
     *   dry_run: bool,
     *   path: string,
     *   maestros: array<string, array<string, mixed>>,
     *   diagnostico: list<string>
     * }
     */
    public function sincronizar(bool $dryRun = true, ?string $pathSistema = null): array
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            throw new RuntimeException('ComprasMaestrosAnitaElBierzoSyncService solo aplica a EMPRESA=EL BIERZO.');
        }

        $path = rtrim($pathSistema ?: (string) config('anita.bdd_path', self::PATH_DEFAULT), '/') ?: self::PATH_DEFAULT;
        $api = new ApiAnita();

        $diagnostico = [
            'El Bierzo (Surmar): sin tablas proexcl/propago; exclusiones desde cabecera promae.',
            'retencioniva ← compras.retiva; retencionganancia ← compras.retencion.',
            'Stubs: tipoempresa 0 y condicionpago 0 (referenciados masivamente en promae).',
        ];

        $maestros = [
            'retencioniva' => $this->syncRetencioniva($api, $path, $dryRun),
            'retencionganancia' => $this->syncRetencionganancia($api, $path, $dryRun),
            'tipoempresa_stub_0' => $this->stubTipoempresaCero($dryRun),
            'condicionpago_stub_0' => $this->stubCondicionpagoCero($dryRun),
        ];

        return [
            'dry_run' => $dryRun,
            'path' => $path,
            'maestros' => $maestros,
            'diagnostico' => $diagnostico,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function syncRetencioniva(ApiAnita $api, string $path, bool $dryRun): array
    {
        $filas = $this->listar(
            $api,
            $path,
            'compras',
            'retiva',
            'reti_codigo, reti_desc, reti_porcentaje, reti_aplica, reti_minimo, reti_cod_regimen'
        );
        $insertados = 0;
        $omitidos = 0;
        $previstos = [];

        foreach ($filas as $fila) {
            $codigo = trim((string) ($fila->reti_codigo ?? ''));
            if ($codigo === '') {
                continue;
            }
            if (Retencioniva::query()->where('codigo', $codigo)->exists()) {
                $omitidos++;

                continue;
            }
            $nombre = trim((string) ($fila->reti_desc ?? '')) ?: "Retención IVA Anita {$codigo}";
            $previstos[] = "{$codigo} — {$nombre}";
            if (! $dryRun) {
                Retencioniva::query()->create([
                    'codigo' => $codigo,
                    'nombre' => $nombre,
                    'regimen' => (string) ($fila->reti_cod_regimen ?? '0'),
                    'formacalculo' => (string) ($fila->reti_aplica ?? 'N'),
                    'porcentajeretencion' => (float) ($fila->reti_porcentaje ?? 0),
                    'minimoimponible' => (float) ($fila->reti_minimo ?? 0),
                    'baseimponible' => 0,
                    'cantidadperiodoacumula' => 0,
                    'valorunitario' => 0,
                ]);
            }
            $insertados++;
        }

        if (! Retencioniva::query()->where('codigo', '0')->exists()) {
            $previstos[] = '0 — Sin código de retención de IVA';
            if (! $dryRun) {
                // Ya suele existir id=1; solo cubrir el hueco.
                Retencioniva::query()->create([
                    'codigo' => '0',
                    'nombre' => 'Sin código de retención de IVA',
                    'regimen' => '0',
                    'formacalculo' => 'N',
                    'porcentajeretencion' => 0,
                    'minimoimponible' => 0,
                    'baseimponible' => 0,
                    'cantidadperiodoacumula' => 0,
                    'valorunitario' => 0,
                ]);
            }
            $insertados++;
        } else {
            $omitidos++;
        }

        return [
            'fuente' => 'compras.retiva',
            'en_anita' => count($filas),
            'insertados' => $insertados,
            'omitidos' => $omitidos,
            'muestra' => $previstos,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function syncRetencionganancia(ApiAnita $api, string $path, bool $dryRun): array
    {
        $filas = $this->listar($api, $path, 'compras', 'retencion', 'ret_codigo, ret_desc');
        $insertados = 0;
        $omitidos = 0;
        $previstos = [];

        foreach ($filas as $fila) {
            $codigo = trim((string) ($fila->ret_codigo ?? ''));
            if ($codigo === '') {
                continue;
            }
            if (Retencionganancia::query()->where('codigo', $codigo)->exists()) {
                $omitidos++;

                continue;
            }
            $nombre = trim((string) ($fila->ret_desc ?? '')) ?: "Retención ganancias Anita {$codigo}";
            $previstos[] = "{$codigo} — {$nombre}";
            if (! $dryRun) {
                Retencionganancia::query()->create([
                    'codigo' => $codigo,
                    'nombre' => $nombre,
                    'regimen' => '0',
                    'formacalculo' => 'N',
                    'porcentajeinscripto' => 0,
                    'porcentajenoinscripto' => 0,
                    'montoexcedente' => 0,
                    'minimoretencion' => 0,
                    'baseimponible' => 0,
                    'cantidadperiodoacumula' => 0,
                    'valorunitario' => 0,
                ]);
            }
            $insertados++;
        }

        if (! Retencionganancia::query()->where('codigo', '0')->exists()) {
            $previstos[] = '0 — Sin código de retención de ganancias';
            if (! $dryRun) {
                Retencionganancia::query()->create([
                    'codigo' => '0',
                    'nombre' => 'Sin código de retención de ganancias',
                    'regimen' => '0',
                    'formacalculo' => 'N',
                    'porcentajeinscripto' => 0,
                    'porcentajenoinscripto' => 0,
                    'montoexcedente' => 0,
                    'minimoretencion' => 0,
                    'baseimponible' => 0,
                    'cantidadperiodoacumula' => 0,
                    'valorunitario' => 0,
                ]);
            }
            $insertados++;
        } else {
            $omitidos++;
        }

        return [
            'fuente' => 'compras.retencion',
            'en_anita' => count($filas),
            'insertados' => $insertados,
            'omitidos' => $omitidos,
            'muestra' => $previstos,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stubTipoempresaCero(bool $dryRun): array
    {
        $previstos = [];
        $insertados = 0;
        $omitidos = 0;
        if (Tipoempresa::query()->where('codigo', '0')->exists()) {
            $omitidos = 1;
        } else {
            $previstos[] = '0 — Tipo empresa Anita 0';
            if (! $dryRun) {
                Tipoempresa::query()->create([
                    'codigo' => '0',
                    'nombre' => 'Tipo empresa Anita 0',
                ]);
            }
            $insertados = 1;
        }

        return [
            'fuente' => 'stub promae.prom_tipo_empresa=0',
            'en_anita' => 1,
            'insertados' => $insertados,
            'omitidos' => $omitidos,
            'muestra' => $previstos,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stubCondicionpagoCero(bool $dryRun): array
    {
        $previstos = [];
        $insertados = 0;
        $omitidos = 0;
        if (Condicionpago::query()->where('codigo', '0')->exists()) {
            $omitidos = 1;
        } else {
            $previstos[] = '0 — Condición de pago Anita 0';
            if (! $dryRun) {
                Condicionpago::query()->create([
                    'codigo' => '0',
                    'nombre' => 'Condición de pago Anita 0',
                    'aplicacion' => 'C',
                ]);
            }
            $insertados = 1;
        }

        return [
            'fuente' => 'stub promae.prom_cond_pago=0',
            'en_anita' => 1,
            'insertados' => $insertados,
            'omitidos' => $omitidos,
            'muestra' => $previstos,
        ];
    }

    /**
     * @return list<object>
     */
    private function listar(ApiAnita $api, string $path, string $sistema, string $tabla, string $campos): array
    {
        $raw = $api->apiCall([
            'acc' => 'list',
            'sistema' => $sistema,
            'tabla' => $tabla,
            'campos' => $campos,
            'path_sistema' => $path,
        ]);

        return ApiAnita::decodificarListaFilas($raw);
    }
}
