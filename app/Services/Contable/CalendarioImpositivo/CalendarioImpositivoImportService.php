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
    public function __construct(
        private readonly CalendarioImpositivoHistorialService $historial,
    ) {}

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
                    'anulada' => false,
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
     * Diff modo Actualizar: match nombre normalizado + usuario_id (no anuladas).
     *
     * @return array{
     *   periodo: string,
     *   altas: list<array>,
     *   mods: list<array{tarea: Calendario_Impositivo_Tarea, cambios: list<string>, datos: array}>,
     *   bajas: list<Calendario_Impositivo_Tarea>,
     *   cierres_conservados: int
     * }
     */
    public function previewActualizar(UploadedFile $archivo): array
    {
        $parsed = $this->leer($archivo);
        $periodo = $parsed['periodo'];
        $nuevas = $parsed['tareas'];

        $carga = Calendario_Impositivo_Carga::query()->where('periodo', $periodo)->first();
        if (! $carga) {
            throw new \RuntimeException('No hay calendario cargado para '.CalendarioImpositivoPeriodoSupport::etiqueta($periodo).'. Usá Reemplazar/primera carga.');
        }

        $existentes = Calendario_Impositivo_Tarea::query()
            ->where('periodo', $periodo)
            ->where('anulada', false)
            ->get();

        $index = [];
        foreach ($existentes as $t) {
            $index[$this->claveMatch((int) $t->usuario_id, (string) $t->nombre)] = $t;
        }

        $usadas = [];
        $altas = [];
        $mods = [];

        foreach ($nuevas as $n) {
            $clave = $this->claveMatch((int) $n['usuario_id'], (string) $n['nombre']);
            if (! isset($index[$clave])) {
                $altas[] = $n;
                continue;
            }
            $t = $index[$clave];
            $usadas[$t->id] = true;
            $cambios = [];
            $diaAct = $t->dia_asignado?->toDateString();
            $vtoAct = $t->vencimiento?->toDateString();
            if ($diaAct !== $n['dia_asignado']) {
                $cambios[] = 'Asignada '.$this->fmtDia($diaAct).' → '.$this->fmtDia($n['dia_asignado']);
            }
            if ($vtoAct !== ($n['vencimiento'] ?? null)) {
                $cambios[] = 'Vto '.$this->fmtDia($vtoAct).' → '.$this->fmtDia($n['vencimiento'] ?? null);
            }
            if (abs((float) $t->horas - (float) $n['horas']) > 0.001) {
                $cambios[] = 'Horas '.(float) $t->horas.' → '.(float) $n['horas'];
            }
            if ($cambios !== []) {
                $mods[] = ['tarea' => $t, 'cambios' => $cambios, 'datos' => $n];
            }
        }

        $bajas = $existentes->filter(fn ($t) => ! isset($usadas[$t->id]))->values()->all();
        $cierres = $existentes->filter(fn ($t) => $t->estaHecha())->count();

        return [
            'periodo' => $periodo,
            'altas' => $altas,
            'mods' => $mods,
            'bajas' => $bajas,
            'cierres_conservados' => $cierres,
            'archivo_nombre' => $archivo->getClientOriginalName(),
            'parsed_tareas' => $nuevas,
        ];
    }

    /**
     * @param array{
     *   periodo: string,
     *   altas: list<array>,
     *   mods: list<array{tarea: Calendario_Impositivo_Tarea, cambios: list<string>, datos: array}>,
     *   bajas: list<Calendario_Impositivo_Tarea>
     * } $preview
     */
    public function aplicarActualizar(array $preview, int $usuarioId, string $motivo, ?string $archivoNombre = null): array
    {
        $periodo = $preview['periodo'];
        $carga = Calendario_Impositivo_Carga::query()->where('periodo', $periodo)->firstOrFail();
        $hoy = Carbon::today()->toDateString();

        return DB::transaction(function () use ($preview, $usuarioId, $motivo, $archivoNombre, $carga, $periodo, $hoy) {
            if ($archivoNombre) {
                $carga->update(['archivo_nombre' => $archivoNombre, 'usuario_id' => $usuarioId]);
            }

            foreach ($preview['altas'] as $n) {
                $tarea = Calendario_Impositivo_Tarea::query()->create([
                    'carga_id' => $carga->id,
                    'periodo' => $periodo,
                    'usuario_id' => $n['usuario_id'],
                    'dia_asignado' => $n['dia_asignado'],
                    'nombre' => $n['nombre'],
                    'horas' => $n['horas'],
                    'vencimiento' => $n['vencimiento'],
                    'estado' => Calendario_Impositivo_Tarea::ESTADO_PENDING,
                    'anulada' => false,
                ]);
                $this->historial->registrar(
                    $tarea,
                    $periodo,
                    $usuarioId,
                    'Alta (por actualización)',
                    $motivo,
                    null,
                    'Asignada '.$this->fmtDia($n['dia_asignado']).', vto '.$this->fmtDia($n['vencimiento'] ?? null),
                );
            }

            foreach ($preview['mods'] as $mod) {
                /** @var Calendario_Impositivo_Tarea $t */
                $t = $mod['tarea'];
                $n = $mod['datos'];
                $diaAct = $t->dia_asignado?->toDateString();
                $payload = [
                    'dia_asignado' => $n['dia_asignado'],
                    'vencimiento' => $n['vencimiento'],
                    'horas' => $n['horas'],
                ];
                // Si ya estaba atrasada y se mueve el día, conservar original una sola vez.
                if ($diaAct !== $n['dia_asignado']
                    && $t->dia_asignado_original === null
                    && $diaAct !== null
                    && $diaAct < $hoy
                    && ! $t->estaHecha()) {
                    $payload['dia_asignado_original'] = $diaAct;
                }
                $t->update($payload);
                $this->historial->registrar(
                    $t,
                    $periodo,
                    $usuarioId,
                    implode(' · ', $mod['cambios']).' (por actualización)',
                    $motivo,
                );
            }

            foreach ($preview['bajas'] as $t) {
                $t->update(['anulada' => true]);
                $this->historial->registrar(
                    $t,
                    $periodo,
                    $usuarioId,
                    'Anulada (por actualización)',
                    $motivo,
                );
            }

            return [
                'periodo' => $periodo,
                'altas' => count($preview['altas']),
                'mods' => count($preview['mods']),
                'bajas' => count($preview['bajas']),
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

    private function claveMatch(int $usuarioId, string $nombre): string
    {
        $n = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $nombre) ?? $nombre));

        return $usuarioId.'|'.$n;
    }

    private function fmtDia(?string $iso): string
    {
        if (! $iso) {
            return '—';
        }
        try {
            return Carbon::parse($iso)->format('d/m');
        } catch (\Throwable) {
            return $iso;
        }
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
