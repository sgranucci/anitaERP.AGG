<?php

namespace App\Console\Commands\Stock;

use App\Models\Configuracion\ModuloAvisoTipo;
use App\Services\Configuracion\ModuloAvisoService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Stock\ControlFerliOtStockSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ferli: corre el control de stock por lote/OT y manda el resumen por mail.
 * Disparo y destinatarios: Configuración → Avisos por módulo (stock / control_ferli_ot).
 * Los locales descuentan por artículo: sus buckets de lote negativos no se cuentan.
 * El picking solo se compara en depósitos de fábrica: no toma stock de locales.
 * Los controles por movimiento miran los últimos «días» del aviso (parametro_dias); vacío = todo.
 */
class AvisarControlFerliOtStockCommand extends Command
{
    protected $signature = 'stock:avisar-control-ferli-ot
                            {--dry-run : Muestra el resumen sin mandar el mail}';

    protected $description = 'Ferli: control diario de stock por lote/OT con aviso por mail (solo lectura).';

    public function handle(ControlFerliOtStockSupport $control, ModuloAvisoService $avisos): int
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            $this->info('Solo aplica a Calzados Ferli.');

            return self::SUCCESS;
        }

        ini_set('memory_limit', '2G');
        set_time_limit(0);

        $dias = (int) (ModuloAvisoTipo::porModuloYCodigo('stock', 'control_ferli_ot')?->parametro_dias ?? 0);
        $desde = $dias > 0 ? now()->subDays($dias)->toDateString() : null;

        DB::statement('SET SESSION TRANSACTION READ ONLY');
        DB::beginTransaction();
        try {
            $resultado = $control->ejecutar([
                'ejemplos' => -1, // todos los casos en el mail (con fecha)
                'desde' => $desde,
                'validadores' => true,
                'locales_por_articulo' => true,
            ]);
        } finally {
            DB::rollBack();
            DB::statement('SET SESSION TRANSACTION READ WRITE');
        }

        $avisosCant = 0;
        foreach ($resultado['controles'] as $c) {
            if ((int) $c['cantidad'] <= 0) {
                continue;
            }
            if ($c['severidad'] !== ControlFerliOtStockSupport::SEVERIDAD_ERROR) {
                $avisosCant += (int) $c['cantidad'];
            }
        }

        $detalle = ControlFerliOtStockSupport::detalleLegible($resultado);
        if ($detalle !== '') {
            foreach (explode("\n", $detalle) as $linea) {
                $this->line($linea);
            }
        }

        $divergencias = (int) $resultado['divergencias'];
        $this->info("Divergencias: {$divergencias} · avisos: {$avisosCant} · buckets: {$resultado['buckets']}"
            .($desde !== null ? " · movimientos desde {$desde}" : ''));

        if ($divergencias <= 0 && $avisosCant <= 0) {
            $this->info('Control sin novedades: no se manda mail.');

            return self::SUCCESS;
        }
        if ($this->option('dry-run')) {
            $this->warn('Dry-run: no se manda mail.');

            return self::SUCCESS;
        }

        $avisos->enviar('stock', 'control_ferli_ot', 0, [
            'fecha' => now()->timezone('America/Argentina/Buenos_Aires')->format('d/m/Y'),
            'divergencias' => $divergencias,
            'avisos' => $avisosCant,
            'detalle' => $detalle,
        ]);
        $this->info('Aviso encolado.');

        return self::SUCCESS;
    }
}
