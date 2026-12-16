<?php

namespace App\Console\Commands;

use App\Models\Configuracion\Empresa;
use App\Services\Caja\InterbankingService;
use App\Services\Caja\InterbankingTransferenciaPersistenciaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class InterbankingPersistirTransferencias extends Command
{
    protected $signature = 'interbanking:persistir-transferencias
                            {--dias=14 : Días calendario hacia atrás incluyendo hoy (máx. 60 por consulta API)}';

    protected $description = 'Consulta Interbanking (endpoint transfers/vouchers) y persiste comprobantes de transferencia';

    public function handle(
        InterbankingService $interbankingService,
        InterbankingTransferenciaPersistenciaService $persistenciaService
    ): int {
        $dias = max(1, min(60, (int) $this->option('dias')));

        $resultado = $persistenciaService->sincronizarEmpresasConfiguradas($interbankingService, $dias);

        $sinConfig = isset($resultado['errores'][0])
            && str_contains((string) $resultado['errores'][0], 'customer_id no configurado');
        if ($sinConfig) {
            $this->info('Interbanking: customer_id no configurado en este entorno; nada que sincronizar.');

            return self::SUCCESS;
        }

        foreach ($resultado['errores'] as $empresaId => $mensaje) {
            $empresa = Empresa::query()->find($empresaId);
            $nombre = $empresa->nombre ?? ('empresa '.$empresaId);
            Log::warning('Interbanking persistir transferencias: '.$nombre.' — '.$mensaje);
            $this->warn($nombre.': '.$mensaje);
        }

        if ($resultado['empresas_procesadas'] === 0 && $resultado['errores'] !== []) {
            // Caídas / WAF / 500 vacío de Interbanking no deben marcar el schedule como ERROR de app
            // (digest ops: Scheduled command … failed). Se deja el warning de arriba.
            if (self::erroresSonSoloApiExterna($resultado['errores'])) {
                $this->warn('Sincronización incompleta por respuesta de Interbanking (API externa).');

                return self::SUCCESS;
            }

            $this->error('No se pudo sincronizar ninguna empresa.');

            return self::FAILURE;
        }

        $this->info(
            'Transferencias: '.$resultado['filas_guardadas'].' fila(s) procesada(s) en '
            .$resultado['empresas_procesadas'].' empresa(s) (ventana '.$dias.' día(s), hasta hoy).'
        );

        return self::SUCCESS;
    }

    /**
     * @param  array<int|string, string>  $errores
     */
    private static function erroresSonSoloApiExterna(array $errores): bool
    {
        if ($errores === []) {
            return false;
        }

        foreach ($errores as $mensaje) {
            $m = mb_strtolower((string) $mensaje);
            $esExterna = str_contains($m, 'http ')
                || str_contains($m, 'sin detalle')
                || str_contains($m, 'error interno')
                || str_contains($m, 'security checks')
                || str_contains($m, 'contáctese con el administrador')
                || str_contains($m, 'contactese con el administrador')
                || str_contains($m, 'no se pudo conectar con interbanking');
            if (! $esExterna) {
                return false;
            }
        }

        return true;
    }
}
