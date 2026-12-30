<?php

declare(strict_types=1);

namespace App\Console\Commands\Ops;

use App\Support\Database\AuditsConsultaSupport;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * Lectura de audits por FQCN. No usar LIKE '%Modelo%': escanea la tabla entera.
 */
class ConsultarAuditsCommand extends Command
{
    protected $signature = 'ops:audits-consultar
        {modelo : FQCN del modelo, ej. App\\Models\\Ventas\\Venta}
        {--id= : auditable_id (si falta, últimos del tipo)}
        {--desde= : created_at mínimo ISO}
        {--event= : created|updated|deleted}
        {--limit=50 : tope de filas (máx. 500)}';

    protected $description = 'Lista audits por morph class exacto (índice auditable_type + auditable_id)';

    public function handle(): int
    {
        $modelo = ltrim((string) $this->argument('modelo'), '\\');
        if ($modelo === '' || ! class_exists($modelo) || ! is_subclass_of($modelo, Model::class)) {
            $this->error('Modelo inválido. Pasá el FQCN, no un LIKE.');

            return self::FAILURE;
        }

        $limit = max(1, min(500, (int) $this->option('limit')));
        $event = trim((string) $this->option('event'));
        $event = $event !== '' ? $event : null;
        $desde = trim((string) $this->option('desde'));
        $desde = $desde !== '' ? $desde : null;
        $id = (int) $this->option('id');

        $filas = $id > 0
            ? AuditsConsultaSupport::porId($modelo, $id, $event, $limit)
            : AuditsConsultaSupport::recientes($modelo, $event, $desde, $limit);

        if ($filas->isEmpty()) {
            $this->info('Sin filas.');

            return self::SUCCESS;
        }

        $this->table(
            ['id', 'event', 'auditable_id', 'user_id', 'created_at'],
            $filas->map(static fn ($f) => [
                $f->id,
                $f->event,
                $f->auditable_id,
                $f->user_id,
                $f->created_at,
            ])->all()
        );

        return self::SUCCESS;
    }
}
