<?php

namespace App\Console\Commands\Caja;

use App\Services\Caja\CobranzaCorregirTipoCobService;
use Illuminate\Console\Command;
use Throwable;

class CorregirCobranzasTipoCobCommand extends Command
{
    protected $signature = 'caja:corregir-cobranzas-tipo-cob
                            {--ids= : Ids de cobranza separados por coma}
                            {--ejecutar : Graba en el ERP y en Anita. Sin este flag solo informa}';

    protected $description = 'Pasa a COB las cobranzas de facturas grabadas como COA o ING porque no existía el tipo COB';

    public function handle(CobranzaCorregirTipoCobService $service): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $this->option('ids'))))));
        sort($ids);
        if ($ids === []) {
            $this->error('Indique --ids=18,20,23');

            return self::FAILURE;
        }

        try {
            if (! $this->option('ejecutar')) {
                $this->mostrar($service->planificar($ids));
                $this->comment('Solo informe: no se grabó nada.');

                return self::SUCCESS;
            }

            $resultado = $service->ejecutar($ids);
            $this->mostrar($resultado['planes']);
            $this->info('Corregidas: '.count($resultado['planes']).'. Estado previo en '.$resultado['backup']);
            $this->warn('La corrida por consola no deja fila en audits.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $planes
     */
    private function mostrar(array $planes): void
    {
        $this->table(
            ['Cobranza', 'Fecha', 'Cliente', 'Importe', 'Antes', 'Después', 'Caja mov.', 'Asiento', 'Aplic.', 'Filas Anita'],
            array_map(static fn (array $p) => [
                $p['cobranza_id'],
                $p['fecha'],
                mb_substr($p['cliente'], 0, 24),
                number_format($p['monto'], 2, ',', '.'),
                $p['tipo_viejo'].' '.$p['numero_viejo'],
                'COB '.$p['numero_nuevo'],
                implode(',', $p['caja_movimiento_ids']),
                implode(',', $p['asiento_ids']) ?: '-',
                implode(',', $p['aplicacion_ids']) ?: '-',
                $p['anita'] === [] ? '-' : implode(' ', array_map(
                    static fn (array $paso) => $paso['tabla'].':'.count($paso['filas_antes']),
                    $p['anita']
                )),
            ], $planes)
        );

        foreach ($planes as $plan) {
            foreach ($plan['anita'] as $paso) {
                $set = implode(', ', array_map(static fn ($c, $v) => "$c='$v'", array_keys($paso['set']), $paso['set']));
                $this->line('  '.$paso['tabla'].' ('.count($paso['filas_antes']).') SET '.$set.' '.trim($paso['where']), null, 'v');
            }
        }
    }
}
