<?php

declare(strict_types=1);

namespace App\Console\Commands\Compras;

use App\ApiAnita;
use App\Models\Compras\Proveedor;
use App\Models\Compras\Retencioniva;
use App\Support\Compras\ProveedorImpuestosRetencionRules;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Alinea ABM: "Retiene IVA" + sin código (o vacío) → "No retiene IVA".
 * Dry-run por defecto. Con --anita un solo UPDATE masivo a promae (Informix).
 */
class NormalizarRetieneIvaProveedoresCommand extends Command
{
    protected $signature = 'compras:normalizar-retiene-iva-proveedores
        {--estado= : Filtrar por estado en ERP (vacío = todos)}
        {--limite=0 : Máximo ERP a procesar (0 = todos)}
        {--anita : Al grabar, un UPDATE masivo a promae (permitir_escritura_masiva)}
        {--ejecutar : Graba ERP (y Anita si --anita)}';

    protected $description = 'Pasa a «No retiene IVA» los proveedores con Retiene IVA y sin código; Anita en un solo proceso.';

    public function handle(): int
    {
        @set_time_limit(0);

        $ejecutar = (bool) $this->option('ejecutar');
        $syncAnita = (bool) $this->option('anita');
        $estado = trim((string) $this->option('estado'));
        $limite = max(0, (int) $this->option('limite'));

        $ids = ProveedorImpuestosRetencionRules::idsSinCodigo();
        $idSinIva = $ids['retencioniva_id'];
        if ($idSinIva === null) {
            $this->error('No hay maestro «Sin código de retención de IVA» (código 0).');

            return self::FAILURE;
        }

        $query = Proveedor::query()
            ->where(function ($q) {
                $q->where('retieneiva', 'S')
                    ->orWhereNull('retieneiva')
                    ->orWhere('retieneiva', '');
            })
            ->where(function ($q) use ($idSinIva) {
                $q->whereNull('retencioniva_id')
                    ->orWhere('retencioniva_id', $idSinIva);
            })
            ->when($estado !== '', fn ($q) => $q->where('estado', $estado))
            ->orderBy('id');

        $totalErp = (clone $query)->count();
        if ($limite > 0) {
            $query->limit($limite);
        }

        $anitaPrevios = null;
        if ($syncAnita) {
            try {
                $anitaPrevios = $this->contarAnitaCandidatos();
            } catch (Throwable $e) {
                $this->error('No se pudo leer Anita: '.$e->getMessage());

                return self::FAILURE;
            }
        }

        $this->info(($ejecutar ? 'EJECUTAR' : 'DRY-RUN')
            .' · estado='.($estado !== '' ? $estado : 'todos')
            .' · anita='.($syncAnita ? 'masivo' : 'no')
            .' · ERP candidatos='.$totalErp
            .($limite > 0 ? " (límite {$limite})" : '')
            .($anitaPrevios !== null ? ' · Anita S+cod0='.$anitaPrevios : ''));

        $detalle = [];
        $actualizados = 0;
        $procesados = 0;

        $query->select(['id', 'codigo', 'nombre', 'estado', 'retieneiva', 'retencioniva_id'])
            ->chunkById(500, function ($chunk) use (
                $ejecutar,
                $idSinIva,
                &$detalle,
                &$actualizados,
                &$procesados,
            ) {
                foreach ($chunk as $prov) {
                    $procesados++;
                    $row = [
                        'proveedor_id' => (int) $prov->id,
                        'codigo' => (string) $prov->codigo,
                        'nombre' => (string) $prov->nombre,
                        'estado' => (string) $prov->estado,
                        'retieneiva_antes' => (string) ($prov->retieneiva ?? ''),
                        'retencioniva_id_antes' => $prov->retencioniva_id ? (int) $prov->retencioniva_id : null,
                        'actualizado' => false,
                        'error' => null,
                    ];

                    if ($ejecutar) {
                        try {
                            $n = Proveedor::query()->whereKey($prov->id)->update([
                                'retieneiva' => 'N',
                                'retencioniva_id' => $idSinIva,
                            ]);
                            $row['actualizado'] = $n > 0;
                            if ($row['actualizado']) {
                                $actualizados++;
                            }
                        } catch (Throwable $e) {
                            $row['error'] = $e->getMessage();
                            $this->warn("ERP {$prov->codigo}: {$e->getMessage()}");
                        }
                    }

                    $detalle[] = $row;

                    if ($procesados === 1 || $procesados % 500 === 0) {
                        $this->line("ERP procesados {$procesados}…");
                    }
                }
            });

        $anita = [
            'habilitado' => $syncAnita,
            'antes' => $anitaPrevios,
            'despues' => null,
            'filas_afectadas' => null,
            'respuesta' => null,
            'error' => null,
        ];

        if ($ejecutar && $syncAnita) {
            try {
                $this->line('Anita: UPDATE masivo promae (prom_retiene_iva=N donde S y cod_retiva=0)…');
                $raw = $this->actualizarAnitaMasivo();
                $anita['respuesta'] = $raw;
                $anita['filas_afectadas'] = ApiAnita::extraerFilasAfectadas($raw === '' ? null : $raw);
                $anita['despues'] = $this->contarAnitaCandidatos();
                $this->info('Anita filas afectadas: '.var_export($anita['filas_afectadas'], true)
                    .' · quedan S+cod0: '.$anita['despues']);
            } catch (Throwable $e) {
                $anita['error'] = $e->getMessage();
                $this->error('Anita: '.$e->getMessage());
            }
        }

        $porEstado = [];
        foreach ($detalle as $row) {
            $e = $row['estado'] !== '' ? $row['estado'] : '(vacío)';
            $porEstado[$e] = ($porEstado[$e] ?? 0) + 1;
        }

        $this->table(
            ['Métrica', 'Valor'],
            [
                ['ERP candidatos (corrida)', count($detalle)],
                ['ERP actualizados', $ejecutar ? $actualizados : 0],
                ['Anita antes (S+cod0)', $anitaPrevios ?? '—'],
                ['Anita filas afectadas', $anita['filas_afectadas'] ?? '—'],
                ['Anita después (S+cod0)', $anita['despues'] ?? '—'],
                ['Maestro sin código IVA id', $idSinIva],
                ['Nombre maestro', (string) Retencioniva::query()->whereKey($idSinIva)->value('nombre')],
            ]
        );

        if ($porEstado !== []) {
            $this->line('Por estado:');
            foreach ($porEstado as $e => $c) {
                $this->line("  - {$e}: {$c}");
            }
        }

        $stamp = now()->format('Ymd_His');
        $path = "compras/normalizar_retiene_iva_{$stamp}.json";
        Storage::disk('local')->put($path, json_encode([
            'ejecutar' => $ejecutar,
            'anita' => $anita,
            'estado' => $estado,
            'limite' => $limite,
            'stats' => [
                'candidatos' => count($detalle),
                'actualizados' => $actualizados,
                'por_estado' => $porEstado,
            ],
            'detalle' => $detalle,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $this->info('Detalle: storage/app/'.$path);

        if (! $ejecutar && count($detalle) > 0) {
            $this->warn('Dry-run OK. Grabar ERP + Anita masivo: --ejecutar --anita');
        }

        return $anita['error'] !== null ? self::FAILURE : self::SUCCESS;
    }

    private function whereAnitaCandidatos(): string
    {
        // prom_cod_retiva es numérico en Informix; no usar TRIM.
        return " WHERE prom_cod_retiva = 0 AND prom_retiene_iva = 'S'";
    }

    private function contarAnitaCandidatos(): int
    {
        $api = new ApiAnita();
        $raw = $api->apiCall([
            'acc' => 'list',
            'tabla' => 'promae',
            'sistema' => 'compras',
            'campos' => 'COUNT(*) as c',
            'whereArmado' => $this->whereAnitaCandidatos(),
        ]);
        $parsed = ApiAnita::parsearRespuestaLista($raw === '' || $raw === null ? null : (string) $raw);
        if ($parsed['error_lectura'] !== null) {
            throw new \RuntimeException($parsed['error_lectura']);
        }
        $fila = $parsed['filas'][0] ?? null;
        if ($fila === null) {
            return 0;
        }
        $c = is_object($fila) ? ($fila->c ?? 0) : ($fila['c'] ?? 0);

        return (int) round((float) $c);
    }

    private function actualizarAnitaMasivo(): string
    {
        $api = new ApiAnita();

        return $api->apiCallEscritura([
            'acc' => 'update',
            'tabla' => 'promae',
            'sistema' => 'compras',
            'valores' => "prom_retiene_iva = 'N'",
            'whereArmado' => $this->whereAnitaCandidatos(),
            'permitir_escritura_masiva' => true,
        ], 'promae update masivo retiene_iva', 'anita_bridge.fallo', true);
    }
}
