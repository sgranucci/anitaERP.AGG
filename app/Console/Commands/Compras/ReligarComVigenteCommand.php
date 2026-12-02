<?php

namespace App\Console\Commands\Compras;

use App\Services\Compras\ComprobanteProveedorReligarComVigenteService;
use Illuminate\Console\Command;
use Throwable;

class ReligarComVigenteCommand extends Command
{
    protected $signature = 'compras:religar-com-vigente
                            {--comprobante= : ID comprobante_proveedor}
                            {--com= : ID recepción a forzar (opcional)}
                            {--asiento : Genera asiento Dif. si corresponde}
                            {--apply : Ejecuta; sin esto solo preview}';

    protected $description = 'Religá FAC→última COM vigente y genera Dif. complementario si hace falta';

    public function handle(ComprobanteProveedorReligarComVigenteService $service): int
    {
        $comprobanteId = (int) $this->option('comprobante');
        if ($comprobanteId <= 0) {
            $this->error('Indicá --comprobante=ID');

            return self::FAILURE;
        }

        $comId = (int) ($this->option('com') ?? 0);
        $forzarCom = $comId > 0 ? $comId : null;
        $conAsiento = (bool) $this->option('asiento');
        $apply = (bool) $this->option('apply');

        try {
            $preview = $service->preview($comprobanteId, $forzarCom);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Campo', 'Valor'],
            [
                ['Comprobante', (string) ($preview['comprobante_id'] ?? '')],
                ['Pivot actual', implode(',', $preview['ids_pivot_actual'] ?? [])],
                ['Vigentes OC', implode(',', $preview['ids_vigentes'] ?? [])],
                ['Objetivo', implode(',', $preview['objetivo_com_ids'] ?? [])],
                ['Pivot cambia', ! empty($preview['pivot_cambia']) ? 'sí' : 'no'],
                ['Neto FAC', number_format((float) ($preview['neto_factura'] ?? 0), 2, ',', '.')],
                ['Provisión COM', number_format((float) ($preview['provision'] ?? 0), 2, ',', '.')],
                ['Diferencia', number_format((float) ($preview['diferencia_neto'] ?? 0), 2, ',', '.')],
                ['Genera Dif.', ! empty($preview['genera_dif']) ? 'sí' : 'no'],
                ['Motivo sin Dif.', (string) ($preview['motivo_sin_dif'] ?? '—')],
            ]
        );

        if (! $apply) {
            $this->warn('Dry-run. Reejecutá con --apply'.($conAsiento ? ' --asiento' : '').' para grabar.');

            return self::SUCCESS;
        }

        try {
            $resultado = $service->religar($comprobanteId, $forzarCom, $conAsiento);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'OK · pivot=%s · dif=%s · asiento_id=%s · creado=%s',
            ! empty($resultado['pivot_cambia']) ? 'actualizado' : 'sin cambio',
            number_format((float) ($resultado['diferencia_neto'] ?? 0), 2, ',', '.'),
            $resultado['asiento_id'] !== null ? (string) $resultado['asiento_id'] : '—',
            ! empty($resultado['asiento_creado']) ? 'sí' : 'no'
        ));

        return self::SUCCESS;
    }
}
