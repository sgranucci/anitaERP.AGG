<?php

declare(strict_types=1);

namespace App\Console\Commands\Ventas;

use App\Services\Configuracion\ModuloAvisoService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\ComprobanteImpresionNasVerificacionSupport;
use Illuminate\Console\Command;

/**
 * El Bierzo: control diario NAS + cobertura de copias ARCHIVO.
 * Disparo y destinatarios: Configuración → Avisos por módulo (ventas / impresion_nas).
 */
class VerificarImpresionNasCommand extends Command
{
    protected $signature = 'ventas:verificar-impresion-nas
                            {--fecha= : Día a controlar Y-m-d (default: hoy)}
                            {--dry-run : Muestra el resumen sin mandar el mail}';

    protected $description = 'El Bierzo: verifica montaje/escritura del NAS y copias ARCHIVO del día (solo mail si hay problemas).';

    public function handle(
        ComprobanteImpresionNasVerificacionSupport $verificacion,
        ModuloAvisoService $avisos,
    ): int {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            $this->info('Solo aplica a El Bierzo.');

            return self::SUCCESS;
        }

        $fechaOpt = trim((string) ($this->option('fecha') ?? ''));
        $resultado = $verificacion->analizar($fechaOpt !== '' ? $fechaOpt : null);

        $this->table(
            ['Concepto', 'Valor'],
            [
                ['Fecha control', $resultado['fecha']],
                ['NAS montado', $resultado['nas_montado'] ? 'sí' : 'NO'],
                ['NAS escribible', $resultado['nas_escribible'] ? 'sí' : 'NO'],
                ['Salud', $resultado['nas_mensaje']],
                ['Día total / ok', $resultado['dia']['total'].' / '.$resultado['dia']['ok']],
                ['Día pendiente / error', $resultado['dia']['pendiente'].' / '.$resultado['dia']['error']],
                ['Día agotados / ok sin archivo', $resultado['dia']['agotados'].' / '.$resultado['dia']['ok_sin_archivo']],
                ['Backlog pend / error / agotados', $resultado['backlog']['pendiente']
                    .' / '.$resultado['backlog']['error']
                    .' / '.$resultado['backlog']['agotados']],
            ]
        );

        if ($resultado['detalle'] !== '') {
            foreach (explode("\n", $resultado['detalle']) as $linea) {
                $this->line($linea);
            }
        }

        if (! $resultado['tiene_problemas']) {
            $this->info($resultado['resumen']);
            $this->info('Sin novedades: no se manda mail.');

            return self::SUCCESS;
        }

        $this->error($resultado['resumen']);

        if ($this->option('dry-run')) {
            $this->warn('Dry-run: no se manda mail.');

            return self::SUCCESS;
        }

        $avisos->enviar(
            ComprobanteImpresionNasVerificacionSupport::MODULO,
            ComprobanteImpresionNasVerificacionSupport::CODIGO_AVISO,
            0,
            [
                'fecha' => $resultado['fecha'],
                'resumen' => $resultado['resumen'],
                'detalle' => $resultado['detalle'],
                'nas_mensaje' => $resultado['nas_mensaje'],
                'dia_total' => (string) $resultado['dia']['total'],
                'dia_ok' => (string) $resultado['dia']['ok'],
                'dia_pendiente' => (string) $resultado['dia']['pendiente'],
                'dia_error' => (string) $resultado['dia']['error'],
                'dia_agotados' => (string) $resultado['dia']['agotados'],
                'dia_ok_sin_archivo' => (string) $resultado['dia']['ok_sin_archivo'],
                'backlog_pendiente' => (string) $resultado['backlog']['pendiente'],
                'backlog_error' => (string) $resultado['backlog']['error'],
                'backlog_agotados' => (string) $resultado['backlog']['agotados'],
            ]
        );
        $this->info('Aviso encolado.');

        return self::SUCCESS;
    }
}
