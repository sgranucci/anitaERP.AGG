<?php

namespace App\Console\Commands\Stock;

use App\Services\Stock\StkmovIntAgrupacionSemanalMailDistribucionService;
use Illuminate\Console\Command;

class DistribuirStkmovIntAgrupacionSemanalMailCommand extends Command
{
    protected $signature = 'stock:distribuir-stkmov-int-agrupacion-semanal-mail
                            {--emision= : Jueves de emisión Y-m-d (default: jueves corriente o anterior)}
                            {--desde= : Fecha desde Y-m-d (override del rango semanal)}
                            {--hasta= : Fecha hasta Y-m-d (override del rango semanal)}
                            {--cc=* : Emails en copia (opcional)}
                            {--dry-run : Genera Excel y lista destinatarios, sin enviar}
                            {--sin-mail : Alias de dry-run}';

    protected $description = 'El Bierzo: Excel semanal kilos vendidos x agrupación (l-stkmovint) — jueves 05:00';

    public function handle(StkmovIntAgrupacionSemanalMailDistribucionService $service): int
    {
        $emision = trim((string) ($this->option('emision') ?? ''));
        $desde = trim((string) ($this->option('desde') ?? ''));
        $hasta = trim((string) ($this->option('hasta') ?? ''));
        $dryRun = (bool) $this->option('dry-run') || (bool) $this->option('sin-mail');
        $cc = array_values(array_filter(array_map(
            static fn ($e) => strtolower(trim((string) $e)),
            (array) $this->option('cc')
        )));

        $this->line(sprintf(
            'Stkmov int agrupación semanal%s%s',
            $dryRun ? ' | MODO SIMULACIÓN (sin mail)' : '',
            $cc !== [] ? ' | cc='.implode(',', $cc) : '',
        ));

        try {
            $informe = $service->ejecutar(
                $emision !== '' ? $emision : null,
                $desde !== '' ? $desde : null,
                $hasta !== '' ? $hasta : null,
                ! $dryRun,
                $dryRun,
                $cc,
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! empty($informe['omitido'])) {
            $this->warn((string) ($informe['motivo'] ?? 'Omitido.'));

            return self::SUCCESS;
        }

        $tot = $informe['totales'] ?? [];
        $this->table(
            ['Concepto', 'Valor'],
            [
                ['Emisión (jueves)', (string) ($informe['emision'] ?? '')],
                ['Desde', (string) ($informe['fecha_desde'] ?? '')],
                ['Hasta', (string) ($informe['fecha_hasta'] ?? '')],
                ['Filas', (string) ($informe['filas'] ?? 0)],
                ['Artículos', (string) ($tot['articulos'] ?? 0)],
                ['Saldo kg', number_format((float) ($tot['saldo'] ?? 0), 2, ',', '.')],
                ['Total $', number_format((float) ($tot['total'] ?? 0), 2, ',', '.')],
                ['Excel', ! empty($informe['excel_generado']) ? 'OK' : 'NO'],
                ['Destinos', implode(', ', $informe['destinos'] ?? []) ?: '—'],
            ],
        );

        if (! empty($informe['aviso'])) {
            $this->warn((string) $informe['aviso']);
        }

        if ($dryRun) {
            $this->warn('Dry-run: no se envió correo.');

            return self::SUCCESS;
        }

        if (! empty($informe['mail_enviado'])) {
            $this->info('Correo enviado a '.$informe['mail_destino']);

            return self::SUCCESS;
        }

        if (! empty($informe['mail_error'])) {
            $this->error('Fallo al enviar correo: '.$informe['mail_error']);

            return self::FAILURE;
        }

        $this->comment('Sin envío de correo.');

        return self::SUCCESS;
    }
}
