<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Configuracion\SircipDdjjService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Throwable;

/**
 * DDJJ mensual SIRCIP. Sin --archivo solo muestra el control (solo lectura).
 * Con --archivo escribe el ZIP en storage/app/sircip/ddjj; no toca la base.
 */
final class GenerarDdjjSircip extends Command
{
    protected $signature = 'sircip:ddjj
        {--periodo= : aaaamm (default: el mes anterior)}
        {--empresa=1 : Empresa ERP}
        {--lineas : Muestra las líneas del TXT}
        {--archivo : Escribe el ZIP (storage/app/sircip/ddjj)}';

    protected $description = 'Arma la DDJJ mensual SIRCIP (TXT en ZIP) y muestra cantidad de registros y monto para cargar en el portal';

    public function handle(SircipDdjjService $servicio): int
    {
        $periodo = (string) ($this->option('periodo') ?: Carbon::now()->subMonthNoOverflow()->format('Ym'));
        $empresaId = (int) $this->option('empresa');

        try {
            $r = $servicio->generar($empresaId, $periodo);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('lineas')) {
            foreach ($r['lineas'] as $linea) {
                $this->line($linea);
            }
            $this->newLine();
        }

        $this->info('DDJJ SIRCIP · empresa '.$empresaId.' · período '.$periodo);
        foreach ($r['por_tipo'] as $tipo => $d) {
            $this->line('  Tipo de registro '.$tipo.': '.$d['registros'].' registro(s), percibido $ '.number_format($d['percibido'], 2, ',', '.'));
        }
        $this->line('Cantidad total de registros: '.$r['registros']);
        $this->line('Monto acumulado (percibido): $ '.number_format($r['monto_percibido'], 2, ',', '.'));
        $this->line('Monto sujeto acumulado:      $ '.number_format($r['monto_sujeto'], 2, ',', '.'));

        foreach ($r['advertencias'] as $aviso) {
            $this->warn('Aviso: '.$aviso);
        }
        foreach ($r['errores'] as $error) {
            $this->error('Error: '.$error);
        }

        if ($this->option('archivo')) {
            try {
                $ruta = $servicio->escribirZip($r, storage_path('app/sircip/ddjj'));
                $this->info('ZIP generado: '.$ruta);
            } catch (Throwable $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
        } else {
            $this->comment('Solo lectura. Con --archivo se escribe el ZIP.');
        }

        return $r['errores'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
