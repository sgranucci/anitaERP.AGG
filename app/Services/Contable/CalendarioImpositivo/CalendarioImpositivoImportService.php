<?php

declare(strict_types=1);

namespace App\Services\Contable\CalendarioImpositivo;

use App\Models\Contable\Calendario_Impositivo_Carga;
use App\Models\Contable\Calendario_Impositivo_Colaboradora;
use App\Models\Contable\Calendario_Impositivo_Motivo;
use App\Models\Contable\Calendario_Impositivo_Tarea;
use App\Support\Contable\CalendarioImpositivoPeriodoSupport;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

final class CalendarioImpositivoImportService
{
    /**
     * @return array{periodo: string, tareas: int, por_colaboradora: array<string, array{tareas: int, horas: float}>}
     */
    public function importar(UploadedFile $archivo, int $usuarioId, bool $reemplazar = false): array
    {
        $parsed = $this->leer($archivo);
        $periodo = $parsed['periodo'];
        $tareas = $parsed['tareas'];

        if ($tareas === []) {
            throw new \RuntimeException('El archivo no tiene tareas en las hojas de colaboradoras.');
        }

        $existente = Calendario_Impositivo_Carga::query()->where('periodo', $periodo)->first();
        if ($existente && ! $reemplazar) {
            throw new \RuntimeException('PERIODO_EXISTE:'.$periodo);
        }

        return DB::transaction(function () use ($existente, $periodo, $tareas, $archivo, $usuarioId) {
            if ($existente) {
                Calendario_Impositivo_Motivo::query()->where('periodo', $periodo)->delete();
                $existente->tareas()->delete();
                $existente->delete();
            }

            $carga = Calendario_Impositivo_Carga::query()->create([
                'periodo' => $periodo,
                'archivo_nombre' => $archivo->getClientOriginalName(),
                'usuario_id' => $usuarioId,
            ]);

            $por = [];
            foreach ($tareas as $t) {
                Calendario_Impositivo_Tarea::query()->create([
                    'carga_id' => $carga->id,
                    'periodo' => $periodo,
                    'usuario_id' => $t['usuario_id'],
                    'dia_asignado' => $t['dia_asignado'],
                    'nombre' => $t['nombre'],
                    'horas' => $t['horas'],
                    'vencimiento' => $t['vencimiento'],
                    'estado' => Calendario_Impositivo_Tarea::ESTADO_PENDING,
                ]);
                $key = (string) $t['usuario_id'];
                if (! isset($por[$key])) {
                    $por[$key] = ['tareas' => 0, 'horas' => 0.0];
                }
                $por[$key]['tareas']++;
                $por[$key]['horas'] += (float) $t['horas'];
            }

            return [
                'periodo' => $periodo,
                'tareas' => count($tareas),
                'por_colaboradora' => $por,
            ];
        });
    }

    /**
     * @return array{periodo: string, tareas: list<array{usuario_id: int, dia_asignado: string, nombre: string, horas: float, vencimiento: ?string}>}
     */
    public function leer(UploadedFile $archivo): array
    {
        $map = Calendario_Impositivo_Colaboradora::query()
            ->where('activo', true)
            ->get()
            ->keyBy(fn ($c) => mb_strtolower(trim($c->hoja_nombre)));

        if ($map->isEmpty()) {
            throw new \RuntimeException('No hay colaboradoras configuradas (equivalencia hoja → usuario).');
        }

        $spreadsheet = IOFactory::load($archivo->getRealPath());
        $periodo = null;
        $tareas = [];

        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            $nombreHoja = trim((string) $sheet->getTitle());
            $colab = $map->get(mb_strtolower($nombreHoja));
            if (! $colab) {
                continue;
            }

            $rows = $sheet->toArray(null, true, true, false);
            if ($rows === []) {
                continue;
            }

            $titulo = (string) ($rows[0][0] ?? '');
            $perHoja = CalendarioImpositivoPeriodoSupport::desdeTitulo($titulo);
            if (! $perHoja) {
                throw new \RuntimeException('No se encontró el período en el título de la hoja '.$nombreHoja.' (ej. "Diciembre 2026").');
            }
            if ($periodo === null) {
                $periodo = $perHoja;
            } elseif ($periodo !== $perHoja) {
                throw new \RuntimeException('Las hojas tienen períodos distintos ('.$periodo.' vs '.$perHoja.').');
            }

            $anio = CalendarioImpositivoPeriodoSupport::anio($periodo);
            $dia = null;

            foreach (array_slice($rows, 4) as $fila) {
                $colA = trim((string) ($fila[0] ?? ''));
                $colB = trim((string) ($fila[1] ?? ''));
                $colC = $fila[2] ?? null;
                $colD = $fila[3] ?? null;

                if ($colA !== '') {
                    if (preg_match('/(\d{1,2})\/(\d{1,2})/', $colA, $m)) {
                        $dia = sprintf('%04d-%02d-%02d', $anio, (int) $m[2], (int) $m[1]);
                    } else {
                        $dia = null;
                    }
                    continue;
                }

                if ($colB === '' || $dia === null) {
                    continue;
                }
                // Filas especiales: FERIADO / VACACIONES / Sin tareas / EMPRESA CERRADA
                if (preg_match('/^(FERIADO|VACACIONES|Sin tareas|EMPRESA CERRADA)/iu', $colB)) {
                    continue;
                }

                $tareas[] = [
                    'usuario_id' => (int) $colab->usuario_id,
                    'dia_asignado' => $dia,
                    'nombre' => $colB,
                    'horas' => is_numeric($colC) ? (float) $colC : 0.0,
                    'vencimiento' => $this->parseFecha($colD, $anio),
                ];
            }
        }

        if ($periodo === null) {
            throw new \RuntimeException('No hay hojas de colaboradoras reconocidas ('.implode(', ', $map->keys()->all()).').');
        }

        return ['periodo' => $periodo, 'tareas' => $tareas];
    }

    private function parseFecha(mixed $valor, int $anio): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if ($valor instanceof \DateTimeInterface) {
            return Carbon::instance(\DateTime::createFromInterface($valor))->toDateString();
        }
        if (is_numeric($valor)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $valor))->toDateString();
            } catch (\Throwable) {
                return null;
            }
        }
        $s = trim((string) $valor);
        if ($s === '') {
            return null;
        }
        if (preg_match('/^(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?$/', $s, $m)) {
            $y = isset($m[3]) ? (int) $m[3] : $anio;
            if ($y < 100) {
                $y += 2000;
            }

            return sprintf('%04d-%02d-%02d', $y, (int) $m[2], (int) $m[1]);
        }
        try {
            return Carbon::parse($s)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
