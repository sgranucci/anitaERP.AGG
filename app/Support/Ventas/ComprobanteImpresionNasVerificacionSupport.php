<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Models\Ventas\ComprobanteImpresionLog;
use Illuminate\Support\Carbon;
use Symfony\Component\Process\Process;

/**
 * Control diario: ¿el NAS de comprobantes está vivo y las copias ARCHIVO del día quedaron bien?
 * Disparo/destinatarios: Configuración → Avisos por módulo (ventas / impresion_nas).
 */
final class ComprobanteImpresionNasVerificacionSupport
{
    public const MODULO = 'ventas';

    public const CODIGO_AVISO = 'impresion_nas';

    public const HORA_CRON = '16:00';

    /** Lun–dom (ISO). */
    public const DIAS_CRON = '1,2,3,4,5,6,7';

    /** @var list<string> */
    public const EMAILS_DEFAULT = [
        'sergiogranucci@gmail.com',
        'soporte@quix.com.ar',
    ];

    public const NOMBRE_AVISO = 'Verificación copia de comprobantes al NAS';

    public const DESCRIPCION_AVISO = 'Todos los días a las 16:00 (pico de facturación) controla que el NAS '
        .'esté montado y escribible, y que las copias ARCHIVO del día (facturas/remitos/pedidos) '
        .'hayan quedado ok en disco. Solo manda mail si hay problemas.';

    public const EJEMPLOS_MAX = 25;

    public const PROBE_TIMEOUT_SEG = 10;

    /**
     * @return array{
     *   fecha: string,
     *   nas_montado: bool,
     *   nas_escribible: bool,
     *   nas_mensaje: string,
     *   dia: array{total: int, ok: int, pendiente: int, error: int, agotados: int, ok_sin_archivo: int},
     *   backlog: array{pendiente: int, error: int, agotados: int},
     *   ejemplos: list<array<string, mixed>>,
     *   tiene_problemas: bool,
     *   resumen: string,
     *   detalle: string
     * }
     */
    public function analizar(?string $fechaYmd = null): array
    {
        $fecha = $this->normalizarFecha($fechaYmd);
        $maxIntentos = max(1, (int) config('impresion_comprobante.cron_max_intentos', 8));

        $salud = $this->probeNas();
        $puedeLeerNas = $salud['nas_montado'] && $salud['nas_escribible'];
        $dia = $this->estadisticasDia($fecha, $maxIntentos, $puedeLeerNas);
        $backlog = $this->estadisticasBacklog($maxIntentos);

        $ejemplos = [];
        if (! $salud['nas_montado'] || ! $salud['nas_escribible']) {
            $ejemplos[] = [
                'tipo' => 'salud',
                'texto' => $salud['nas_mensaje'],
            ];
        }

        $idsVistos = [];
        $problemasDia = $this->listarProblemasDia($fecha, $maxIntentos, $puedeLeerNas);
        foreach ($problemasDia as $fila) {
            $id = (int) ($fila['id'] ?? 0);
            if ($id > 0) {
                $idsVistos[$id] = true;
            }
            $ejemplos[] = $fila;
            if (count($ejemplos) >= self::EJEMPLOS_MAX) {
                break;
            }
        }

        if (
            count($ejemplos) < self::EJEMPLOS_MAX
            && ($backlog['pendiente'] > 0 || $backlog['error'] > 0)
        ) {
            foreach ($this->listarBacklog(
                $maxIntentos,
                self::EJEMPLOS_MAX - count($ejemplos),
                array_keys($idsVistos)
            ) as $fila) {
                $ejemplos[] = $fila;
            }
        }

        // Agotados históricos no disparan mail todos los días; sí los del día y el backlog reintentable.
        $tieneProblemas = ! $salud['nas_montado']
            || ! $salud['nas_escribible']
            || $dia['pendiente'] > 0
            || $dia['error'] > 0
            || $dia['agotados'] > 0
            || $dia['ok_sin_archivo'] > 0
            || $backlog['pendiente'] > 0
            || $backlog['error'] > 0;

        $resumen = $this->armarResumen($fecha, $salud, $dia, $backlog, $tieneProblemas);
        $detalle = $this->armarDetalle($salud, $dia, $backlog, $ejemplos);

        return [
            'fecha' => $fecha,
            'nas_montado' => $salud['nas_montado'],
            'nas_escribible' => $salud['nas_escribible'],
            'nas_mensaje' => $salud['nas_mensaje'],
            'dia' => $dia,
            'backlog' => $backlog,
            'ejemplos' => $ejemplos,
            'tiene_problemas' => $tieneProblemas,
            'resumen' => $resumen,
            'detalle' => $detalle,
        ];
    }

    /**
     * @return array{nas_montado: bool, nas_escribible: bool, nas_mensaje: string}
     */
    public function probeNas(): array
    {
        $raiz = rtrim((string) config('impresion_comprobante.nas_raiz', '/NAS'), '/');
        $montado = ComprobanteImpresionNasPathSupport::nasMontado();
        if (! $montado) {
            return [
                'nas_montado' => false,
                'nas_escribible' => false,
                'nas_mensaje' => "NAS no montado (NFS) en {$raiz}.",
            ];
        }

        $probe = $raiz.'/ComprobantesPDF/.anitaerp_nas_health';
        $dir = dirname($probe);
        $timeout = max(3, self::PROBE_TIMEOUT_SEG);
        $script = sprintf(
            'timeout %d bash -c %s',
            $timeout,
            escapeshellarg(
                'mkdir -p '.escapeshellarg($dir)
                .' && printf \'%s\' '.escapeshellarg((string) time())
                .' > '.escapeshellarg($probe)
                .' && test -s '.escapeshellarg($probe)
                .' && rm -f '.escapeshellarg($probe)
            )
        );

        $process = Process::fromShellCommandline($script);
        $process->setTimeout($timeout + 2);
        try {
            $process->run();
        } catch (\Throwable $e) {
            return [
                'nas_montado' => true,
                'nas_escribible' => false,
                'nas_mensaje' => 'NAS montado pero la prueba de escritura falló: '.$e->getMessage(),
            ];
        }

        if ($process->isSuccessful()) {
            return [
                'nas_montado' => true,
                'nas_escribible' => true,
                'nas_mensaje' => 'NAS montado y escribible.',
            ];
        }

        $stderr = trim($process->getErrorOutput().' '.$process->getOutput());

        return [
            'nas_montado' => true,
            'nas_escribible' => false,
            'nas_mensaje' => 'NAS montado pero no escribe (timeout o error de I/O)'
                .($stderr !== '' ? ': '.$stderr : '.'),
        ];
    }

    private function normalizarFecha(?string $fechaYmd): string
    {
        $raw = trim((string) $fechaYmd);
        if ($raw === '') {
            return Carbon::now('America/Argentina/Buenos_Aires')->toDateString();
        }

        try {
            return Carbon::parse($raw, 'America/Argentina/Buenos_Aires')->toDateString();
        } catch (\Throwable) {
            return Carbon::now('America/Argentina/Buenos_Aires')->toDateString();
        }
    }

    /**
     * @return array{total: int, ok: int, pendiente: int, error: int, agotados: int, ok_sin_archivo: int}
     */
    private function estadisticasDia(string $fecha, int $maxIntentos, bool $verificarArchivosEnDisco): array
    {
        $base = ComprobanteImpresionLog::query()
            ->where('medio', ComprobanteImpresionLog::MEDIO_ARCHIVO)
            ->whereDate('created_at', $fecha);

        $total = (clone $base)->count();
        $ok = (clone $base)->where('estado', ComprobanteImpresionLog::ESTADO_OK)->count();
        $pendiente = (clone $base)->where('estado', ComprobanteImpresionLog::ESTADO_PENDIENTE)->count();
        $error = (clone $base)->where('estado', ComprobanteImpresionLog::ESTADO_ERROR)->count();
        $agotados = (clone $base)
            ->whereIn('estado', [ComprobanteImpresionLog::ESTADO_PENDIENTE, ComprobanteImpresionLog::ESTADO_ERROR])
            ->where('intentos', '>=', $maxIntentos)
            ->count();

        $okSinArchivo = 0;
        if ($verificarArchivosEnDisco && $ok > 0) {
            $oks = (clone $base)
                ->where('estado', ComprobanteImpresionLog::ESTADO_OK)
                ->whereNotNull('destino_path')
                ->get(['id', 'destino_path']);
            foreach ($oks as $log) {
                $path = (string) $log->destino_path;
                if ($path !== '' && ! is_file($path)) {
                    $okSinArchivo++;
                }
            }
        }

        return [
            'total' => $total,
            'ok' => $ok,
            'pendiente' => $pendiente,
            'error' => $error,
            'agotados' => $agotados,
            'ok_sin_archivo' => $okSinArchivo,
        ];
    }

    /**
     * @return array{pendiente: int, error: int, agotados: int}
     */
    private function estadisticasBacklog(int $maxIntentos): array
    {
        $base = ComprobanteImpresionLog::query()
            ->where('medio', ComprobanteImpresionLog::MEDIO_ARCHIVO)
            ->whereIn('estado', [
                ComprobanteImpresionLog::ESTADO_PENDIENTE,
                ComprobanteImpresionLog::ESTADO_ERROR,
            ]);

        return [
            'pendiente' => (clone $base)
                ->where('estado', ComprobanteImpresionLog::ESTADO_PENDIENTE)
                ->where('intentos', '<', $maxIntentos)
                ->count(),
            'error' => (clone $base)
                ->where('estado', ComprobanteImpresionLog::ESTADO_ERROR)
                ->where('intentos', '<', $maxIntentos)
                ->count(),
            'agotados' => (clone $base)
                ->where('intentos', '>=', $maxIntentos)
                ->count(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listarProblemasDia(string $fecha, int $maxIntentos, bool $verificarArchivosEnDisco): array
    {
        $out = [];
        $fallidos = ComprobanteImpresionLog::query()
            ->where('medio', ComprobanteImpresionLog::MEDIO_ARCHIVO)
            ->whereDate('created_at', $fecha)
            ->whereIn('estado', [
                ComprobanteImpresionLog::ESTADO_PENDIENTE,
                ComprobanteImpresionLog::ESTADO_ERROR,
            ])
            ->orderBy('id')
            ->limit(self::EJEMPLOS_MAX)
            ->get(['id', 'formulario', 'documento_id', 'destino_path', 'estado', 'intentos', 'mensaje']);

        foreach ($fallidos as $log) {
            $tag = ((int) $log->intentos >= $maxIntentos) ? 'agotado' : (string) $log->estado;
            $out[] = [
                'id' => (int) $log->id,
                'tipo' => 'dia_'.$tag,
                'texto' => sprintf(
                    '#%d %s doc=%s %s intentos=%d %s — %s',
                    $log->id,
                    $log->formulario,
                    $log->documento_id,
                    $log->destino_path,
                    $log->intentos,
                    $tag,
                    $log->mensaje
                ),
            ];
        }

        if (! $verificarArchivosEnDisco) {
            return $out;
        }

        $oks = ComprobanteImpresionLog::query()
            ->where('medio', ComprobanteImpresionLog::MEDIO_ARCHIVO)
            ->whereDate('created_at', $fecha)
            ->where('estado', ComprobanteImpresionLog::ESTADO_OK)
            ->whereNotNull('destino_path')
            ->orderBy('id')
            ->get(['id', 'formulario', 'documento_id', 'destino_path']);

        foreach ($oks as $log) {
            $path = (string) $log->destino_path;
            if ($path === '' || is_file($path)) {
                continue;
            }
            $out[] = [
                'id' => (int) $log->id,
                'tipo' => 'ok_sin_archivo',
                'texto' => sprintf(
                    '#%d %s doc=%s marcado ok pero no está el PDF: %s',
                    $log->id,
                    $log->formulario,
                    $log->documento_id,
                    $path
                ),
            ];
            if (count($out) >= self::EJEMPLOS_MAX) {
                break;
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $excluirIds
     * @return list<array<string, mixed>>
     */
    private function listarBacklog(int $maxIntentos, int $limite, array $excluirIds = []): array
    {
        if ($limite <= 0) {
            return [];
        }

        $query = ComprobanteImpresionLog::query()
            ->where('medio', ComprobanteImpresionLog::MEDIO_ARCHIVO)
            ->whereIn('estado', [
                ComprobanteImpresionLog::ESTADO_PENDIENTE,
                ComprobanteImpresionLog::ESTADO_ERROR,
            ])
            ->orderBy('id')
            ->limit($limite);

        if ($excluirIds !== []) {
            $query->whereNotIn('id', $excluirIds);
        }

        $logs = $query->get([
            'id', 'formulario', 'documento_id', 'destino_path', 'estado', 'intentos', 'mensaje', 'created_at',
        ]);

        $out = [];
        foreach ($logs as $log) {
            $tag = ((int) $log->intentos >= $maxIntentos) ? 'agotado' : (string) $log->estado;
            $out[] = [
                'id' => (int) $log->id,
                'tipo' => 'backlog_'.$tag,
                'texto' => sprintf(
                    'backlog #%d %s doc=%s %s intentos=%d creado=%s — %s',
                    $log->id,
                    $log->formulario,
                    $log->documento_id,
                    $log->destino_path,
                    $log->intentos,
                    optional($log->created_at)?->format('Y-m-d H:i') ?? '',
                    $log->mensaje
                ),
            ];
        }

        return $out;
    }

    /**
     * @param  array{nas_montado: bool, nas_escribible: bool, nas_mensaje: string}  $salud
     * @param  array{total: int, ok: int, pendiente: int, error: int, agotados: int, ok_sin_archivo: int}  $dia
     * @param  array{pendiente: int, error: int, agotados: int}  $backlog
     */
    private function armarResumen(string $fecha, array $salud, array $dia, array $backlog, bool $tieneProblemas): string
    {
        if (! $tieneProblemas) {
            return sprintf(
                'NAS OK. Copias ARCHIVO del %s: %d (todas ok). Sin backlog.',
                $fecha,
                $dia['total']
            );
        }

        $partes = [];
        if (! $salud['nas_montado'] || ! $salud['nas_escribible']) {
            $partes[] = $salud['nas_mensaje'];
        }
        $partes[] = sprintf(
            'Día %s: total=%d ok=%d pendiente=%d error=%d agotados=%d ok_sin_archivo=%d',
            $fecha,
            $dia['total'],
            $dia['ok'],
            $dia['pendiente'],
            $dia['error'],
            $dia['agotados'],
            $dia['ok_sin_archivo']
        );
        $partes[] = sprintf(
            'Backlog abierto: pendiente=%d error=%d agotados=%d',
            $backlog['pendiente'],
            $backlog['error'],
            $backlog['agotados']
        );

        return implode(' ', $partes);
    }

    /**
     * @param  array{nas_montado: bool, nas_escribible: bool, nas_mensaje: string}  $salud
     * @param  array{total: int, ok: int, pendiente: int, error: int, agotados: int, ok_sin_archivo: int}  $dia
     * @param  array{pendiente: int, error: int, agotados: int}  $backlog
     * @param  list<array<string, mixed>>  $ejemplos
     */
    private function armarDetalle(array $salud, array $dia, array $backlog, array $ejemplos): string
    {
        $lineas = [
            'Salud NAS: '.$salud['nas_mensaje'],
            sprintf(
                'Día — total %d · ok %d · pendiente %d · error %d · agotados %d · ok sin archivo %d',
                $dia['total'],
                $dia['ok'],
                $dia['pendiente'],
                $dia['error'],
                $dia['agotados'],
                $dia['ok_sin_archivo']
            ),
            sprintf(
                'Backlog — pendiente %d · error %d · agotados %d',
                $backlog['pendiente'],
                $backlog['error'],
                $backlog['agotados']
            ),
        ];

        if ($ejemplos !== []) {
            $lineas[] = '';
            $lineas[] = 'Ejemplos:';
            foreach ($ejemplos as $ej) {
                $lineas[] = '- '.(string) ($ej['texto'] ?? '');
            }
        }

        return implode("\n", $lineas);
    }
}
