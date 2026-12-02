<?php

declare(strict_types=1);

namespace App\Console\Commands\Compras;

use App\Models\Compras\Actividad_Arca_Retencion_Ganancia;
use App\Support\Compras\ActividadArcaRetencionGananciasSupport;
use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * Importa el Excel de Impuestos a actividad_arca_retencion_ganancia.
 *
 * Default: dry-run (no escribe). Con --ejecutar pide confirmación explícita del alcance.
 */
class ImportarActividadArcaRetencionGananciaCommand extends Command
{
    protected $signature = 'compras:importar-actividad-arca-retencion-ganancia
        {archivo? : Ruta al xlsx}
        {--ejecutar : Persistir (sin este flag solo analiza)}
        {--hoja=Actividades y códigos : Nombre de la hoja}';

    protected $description = 'Importa mapeo actividad ARCA → retención ganancias (dry-run por defecto).';

    public function handle(): int
    {
        $archivo = (string) ($this->argument('archivo')
            ?: '/home/sergio/tmp/Actividades y codigos Ganancias - FINAL.xlsx');
        $ejecutar = (bool) $this->option('ejecutar');
        $hoja = (string) $this->option('hoja');

        if (! is_readable($archivo)) {
            $this->error('No se puede leer: '.$archivo);

            return self::FAILURE;
        }

        try {
            $rows = $this->leerFilas($archivo, $hoja);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $aCrear = 0;
        $aActualizar = 0;
        $sinCambios = 0;
        $errores = [];
        $payloads = [];

        foreach ($rows as $i => $row) {
            $linea = $i + 2;
            $actividadId = (int) ($row[0] ?? 0);
            $nombre = trim((string) ($row[1] ?? ''));
            if ($actividadId <= 0 || $nombre === '') {
                $errores[] = "Línea {$linea}: actividad/nombre inválidos.";
                continue;
            }

            $tipo = ActividadArcaRetencionGananciasSupport::tipoPersonaDesdeEtiquetaExcel($row[2] ?? null);
            $retiene = ActividadArcaRetencionGananciasSupport::retieneDesdeEtiquetaExcel($row[3] ?? null);
            $condicion = ActividadArcaRetencionGananciasSupport::condicionDesdeEtiquetaExcel($row[4] ?? null);
            $nombreCodigo = trim((string) ($row[5] ?? ''));
            $observacion = trim((string) ($row[6] ?? '')) ?: null;

            $retencionId = null;
            if ($nombreCodigo !== '') {
                $retencionId = ActividadArcaRetencionGananciasSupport::resolverRetencionIdPorNombre($nombreCodigo);
                if ($retencionId === null) {
                    $errores[] = "Línea {$linea}: código «{$nombreCodigo}» no existe en retencionganancia.";
                    continue;
                }
            }

            $accion = Actividad_Arca_Retencion_Ganancia::ACCION_NORMAL;
            if ($observacion !== null && str_contains(mb_strtolower($observacion), 'alta pendiente')) {
                $accion = Actividad_Arca_Retencion_Ganancia::ACCION_ALTA_PENDIENTE;
            }

            $payload = [
                'actividad_id' => $actividadId,
                'nombre' => $nombre,
                'tipo_persona' => $tipo,
                'retiene' => $retiene,
                'condicion_ganancia' => $condicion,
                'retencionganancia_id' => $retencionId,
                'accion' => $accion,
                'activo' => true,
                'observacion' => $observacion,
            ];

            $existente = Actividad_Arca_Retencion_Ganancia::query()
                ->where('actividad_id', $actividadId)
                ->where('tipo_persona', $tipo)
                ->first();

            if ($existente === null) {
                $aCrear++;
                $payloads[] = ['op' => 'create', 'data' => $payload];
            } elseif ($this->diferente($existente, $payload)) {
                $aActualizar++;
                $payloads[] = ['op' => 'update', 'id' => (int) $existente->id, 'data' => $payload];
            } else {
                $sinCambios++;
            }
        }

        $this->info('Archivo: '.$archivo);
        $this->info('Filas leídas: '.count($rows));
        $this->info('A crear: '.$aCrear);
        $this->info('A actualizar: '.$aActualizar);
        $this->info('Sin cambios: '.$sinCambios);
        $this->info('Errores: '.count($errores));
        foreach (array_slice($errores, 0, 20) as $err) {
            $this->warn('  - '.$err);
        }
        if (count($errores) > 20) {
            $this->warn('  … y '.(count($errores) - 20).' más');
        }

        if (! $ejecutar) {
            $this->comment('Dry-run: no se escribió nada. Para persistir: --ejecutar (con OK del operador).');

            return count($errores) > 0 ? self::FAILURE : self::SUCCESS;
        }

        if ($errores !== []) {
            $this->error('Hay errores: no se ejecuta la importación.');

            return self::FAILURE;
        }

        $creados = 0;
        $actualizados = 0;
        foreach ($payloads as $item) {
            if ($item['op'] === 'create') {
                Actividad_Arca_Retencion_Ganancia::query()->create($item['data']);
                $creados++;
            } else {
                Actividad_Arca_Retencion_Ganancia::query()->whereKey($item['id'])->update($item['data']);
                $actualizados++;
            }
        }

        ActividadArcaRetencionGananciasSupport::resetCache();
        $this->info("Persistido. Creados: {$creados}. Actualizados: {$actualizados}.");

        return self::SUCCESS;
    }

    /**
     * @return list<array<int, mixed>>
     */
    private function leerFilas(string $archivo, string $hoja): array
    {
        $wb = IOFactory::load($archivo);
        $ws = $wb->getSheetByName($hoja);
        if ($ws === null) {
            $ws = $wb->getSheet(0);
        }

        $out = [];
        foreach ($ws->toArray(null, true, true, false) as $i => $row) {
            if ($i === 0) {
                continue;
            }
            if (($row[0] ?? null) === null && ($row[1] ?? null) === null) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function diferente(Actividad_Arca_Retencion_Ganancia $existente, array $payload): bool
    {
        foreach (['nombre', 'tipo_persona', 'retiene', 'condicion_ganancia', 'accion', 'observacion'] as $campo) {
            $a = $existente->{$campo};
            $b = $payload[$campo] ?? null;
            if ((string) ($a ?? '') !== (string) ($b ?? '')) {
                return true;
            }
        }
        if ((int) ($existente->retencionganancia_id ?? 0) !== (int) ($payload['retencionganancia_id'] ?? 0)) {
            return true;
        }
        if ((bool) $existente->activo !== (bool) ($payload['activo'] ?? true)) {
            return true;
        }

        return false;
    }
}
