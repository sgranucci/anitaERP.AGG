<?php

namespace App\Console\Commands;

use App\Services\Stock\RecepcionProveedorCorregirMonedaTitoAnitaService;
use Illuminate\Console\Command;

class RecepcionProveedorCorregirMonedaTitoAnitaCommand extends Command
{
    protected $signature = 'recepcion-proveedor:corregir-moneda-tito-anita
                            {--desde=2026-08-01 : Fecha desde (YYYY-MM-DD)}
                            {--hasta=2026-08-31 : Fecha hasta (YYYY-MM-DD)}
                            {--incluir-historico : Permite fechas anteriores al piso 2026-08-01}
                            {--dry-run : Lista cambios sin grabar}
                            {--mostrar-detalle : Lista cada línea a cambiar}';

    protected $description = 'Alinea moneda/cotización de COM TITO con Anita recepmov. Por defecto desde 2026-08-01; --incluir-historico para todo el rango.';

    public function handle(RecepcionProveedorCorregirMonedaTitoAnitaService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $incluirHistorico = (bool) $this->option('incluir-historico');
        $mostrarDetalle = (bool) $this->option('mostrar-detalle');
        $desde = (string) $this->option('desde');
        $hasta = (string) $this->option('hasta');

        if ($dryRun) {
            $this->warn('Dry-run: no se modificará recepcion_proveedor ni recepcion_proveedor_articulo.');
        }

        $this->info(
            'Período '.$desde.' a '.$hasta
            .' (piso '.RecepcionProveedorCorregirMonedaTitoAnitaService::FECHA_PISO
            .'; historico='.($incluirHistorico ? 'sí' : 'no').').'
        );

        try {
            $stats = $service->ejecutar(
                $desde,
                $hasta,
                $dryRun,
                function ($recepcion, \Throwable $e) {
                    $this->error(
                        'Recepción '.$recepcion->id.' COM '.$recepcion->numerorecepcion.': '.$e->getMessage()
                    );
                },
                $incluirHistorico
            );
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Métrica', 'Cantidad'], [
            ['Recepciones candidatas', $stats['candidatas']],
            ['Líneas revisadas', $stats['lineas_revisadas']],
            ['Líneas actualizadas', $stats['lineas_actualizadas']],
            ['Cabeceras actualizadas', $stats['cabeceras_actualizadas']],
            ['Sin recepmov Anita', $stats['sin_recepmov']],
            ['Sin línea Anita para el SKU', $stats['sin_linea_anita']],
            ['Omitidas por piso', $stats['omitidas_piso']],
            ['Omitidas Anita incoherente', $stats['omitidas_anita_incoherente'] ?? 0],
            ['Sin cambio', $stats['sin_cambio']],
            ['Errores', $stats['errores']],
        ]);

        if ($mostrarDetalle && ($stats['detalle'] ?? []) !== []) {
            $this->newLine();
            $this->info('Detalle de líneas a actualizar ('.count($stats['detalle']).'):');
            foreach (array_slice($stats['detalle'], 0, 100) as $d) {
                $this->line(sprintf(
                    'COM %s %s %s: mon %s→%s cot %s→%s precio=%s',
                    $d['com'],
                    $d['fecha'],
                    $d['sku'],
                    $d['moneda_antes'],
                    $d['moneda_despues'],
                    $d['cotizacion_antes'],
                    $d['cotizacion_despues'],
                    $d['precio']
                ));
            }
            if (count($stats['detalle']) > 100) {
                $this->warn('… y '.(count($stats['detalle']) - 100).' más.');
            }
        }

        return $stats['errores'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
