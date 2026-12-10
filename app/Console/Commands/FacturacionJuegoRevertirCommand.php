<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Caja\Flash\FlashCrown;
use App\Models\Configuracion\Sala;
use App\Services\Ventas\FacturacionJuegoService;
use App\Support\Ventas\FacturacionJuegoTipoSupport;
use Illuminate\Console\Command;

/**
 * Revierte un rubro facturado (venta + asiento + libera flash). Dry-run por defecto.
 */
class FacturacionJuegoRevertirCommand extends Command
{
    protected $signature = 'facturacion-juego:revertir
                            {--fecha= : Fecha Y-m-d}
                            {--sala= : Código de sala (VIE, CIP, …); omitir en rubros online}
                            {--rubro= : mesa|slot|ruleta_el|del_rio|betsur|apuestas}
                            {--flash= : ID flash_crown (alternativa a fecha+sala)}
                            {--sin-reimport : No reimporta Anita tras liberar (solo sala)}
                            {--ejecutar : Persiste. Sin este flag solo muestra el plan}';

    protected $description = 'Revierte facturación juego de un día/rubro. Dry-run por defecto.';

    public function handle(FacturacionJuegoService $service): int
    {
        $rubro = strtolower(trim((string) $this->option('rubro')));
        if (! in_array($rubro, FacturacionJuegoTipoSupport::rubros(), true)) {
            $this->error('Rubro inválido. Use: '.implode('|', FacturacionJuegoTipoSupport::rubros()));

            return self::FAILURE;
        }

        try {
            $flashId = $this->resolverFlashId($rubro);
            $plan = $service->planRevertir($flashId, $rubro);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Plan revertir %s | %s %s | %s',
            $plan['rubro_label'],
            $plan['sala_codigo'] !== '' ? $plan['sala_codigo'] : 'GLOBAL',
            $plan['fecha'],
            $this->option('ejecutar') ? 'EJECUTAR' : 'DRY-RUN'
        ));
        $this->table(
            ['Campo', 'Valor'],
            [
                ['Flash', implode(', ', $plan['flashes_a_liberar'])],
                ['Venta', ($plan['venta_codigo'] ?: '#').' #'.$plan['venta_id'].' ('.number_format($plan['venta_total'], 2, ',', '.').')'],
                ['Asiento', ($plan['asiento_numero'] ?: '—').' #'.$plan['asiento_id']],
                ['Reimport Anita', $plan['reimportar_anita'] && ! $this->option('sin-reimport') ? 'sí' : 'no'],
            ]
        );

        if (! $this->option('ejecutar')) {
            $this->warn('Sin --ejecutar no se grabó nada.');
            $this->comment(
                'Para grabar: php artisan facturacion-juego:revertir'
                .' --fecha='.$plan['fecha']
                .' --sala='.$plan['sala_codigo']
                .' --rubro='.$rubro
                .' --ejecutar'
            );

            return self::SUCCESS;
        }

        try {
            $res = $service->revertir(
                $flashId,
                $rubro,
                reimportarAnita: ! $this->option('sin-reimport'),
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Revertido: venta #%d, asiento #%d, flashes %s.',
            (int) $res['venta_borrada'],
            (int) $res['asiento_borrado'],
            implode(',', $res['flashes_liberados'] ?? [])
        ));
        if (is_array($res['import_anita'] ?? null)) {
            $this->info(sprintf(
                'Reimport Anita: altas=%d cambios=%d omitidos=%d',
                (int) ($res['import_anita']['altas'] ?? 0),
                (int) ($res['import_anita']['cambios'] ?? 0),
                (int) ($res['import_anita']['omitidos'] ?? 0)
            ));
        }

        return self::SUCCESS;
    }

    private function resolverFlashId(string $rubro): int
    {
        $flashOpt = (int) $this->option('flash');
        if ($flashOpt > 0) {
            return $flashOpt;
        }

        $fecha = trim((string) $this->option('fecha'));
        if ($fecha === '') {
            throw new \InvalidArgumentException('Indique --flash=ID o --fecha=Y-m-d.');
        }

        if (FacturacionJuegoTipoSupport::esOnline($rubro)) {
            $flash = FlashCrown::query()
                ->whereDate('fecha', $fecha)
                ->orderBy('sala_id')
                ->first();
            if ($flash === null) {
                throw new \InvalidArgumentException('No hay flash_crown para '.$fecha.'.');
            }

            return (int) $flash->id;
        }

        $codigo = strtoupper(trim((string) $this->option('sala')));
        if ($codigo === '') {
            throw new \InvalidArgumentException('Rubro de sala: indique --sala=VIE (u otro código).');
        }
        $salaId = (int) (Sala::query()->where('codigo', $codigo)->value('id') ?? 0);
        if ($salaId <= 0) {
            throw new \InvalidArgumentException('Sala inexistente: '.$codigo);
        }
        $flash = FlashCrown::query()
            ->where('sala_id', $salaId)
            ->whereDate('fecha', $fecha)
            ->first();
        if ($flash === null) {
            throw new \InvalidArgumentException('No hay flash '.$codigo.' para '.$fecha.'.');
        }

        return (int) $flash->id;
    }
}
