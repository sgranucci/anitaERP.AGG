<?php

namespace App\Console\Commands;

use App\Repositories\Admin\UsuarioRepositoryInterface;
use App\Services\Caja\CobranzaService;
use App\Services\Ventas\FacturacionMostradorCobranzaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Repone la cobranza de facturas de mostrador que se emitieron y quedaron sin cobro
 * (warning facturacion.mostrador.cobranza_fallo). Sin --ejecutar solo muestra el impacto.
 */
class ReponerCobranzaMostrador extends Command
{
    protected $signature = 'ventas:reponer-cobranza-mostrador
                            {ventas* : ID de las ventas}
                            {--cuentacaja= : ID de la cuenta de caja donde ingresa el cobro}
                            {--ejecutar : Graba las cobranzas (sin esto solo analiza)}';

    protected $description = 'Analiza (y opcionalmente graba) cobranzas faltantes de facturas de mostrador';

    public function handle(
        FacturacionMostradorCobranzaService $servicio,
        CobranzaService $cobranzaService,
        UsuarioRepositoryInterface $usuarios,
    ): int {
        $cuentacajaId = (int) $this->option('cuentacaja');
        if ($cuentacajaId <= 0) {
            $this->error('Indique --cuentacaja=ID.');

            return self::FAILURE;
        }

        $planes = [];
        $filas = [];
        try {
            foreach (array_unique(array_map('intval', (array) $this->argument('ventas'))) as $ventaId) {
                $plan = $servicio->analizarCobranzaFaltante($ventaId, $cuentacajaId);
                $venta = $plan['venta'];
                $usuarioId = (int) $venta->usuario_id;
                if ($usuarios->filtrarIdsOperativosPorEmpresa([$usuarioId], $plan['empresa_id']) === []) {
                    throw new \RuntimeException("{$venta->codigo}: el usuario que la emitió no está activo en la empresa.");
                }
                $planes[$ventaId] = $plan;
                $filas[] = [
                    $ventaId,
                    $venta->codigo,
                    $venta->fecha,
                    $venta->nombre,
                    number_format($plan['total'], 2, ',', '.'),
                    $plan['cuentacaja']->codigo.' '.$plan['cuentacaja']->nombre,
                    $usuarios->findOperativo($usuarioId)?->usuario,
                    $this->asiento($cobranzaService, $plan),
                ];
            }
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Venta', 'Factura', 'Fecha', 'Cliente', 'Importe', 'Cuenta', 'Usuario', 'Asiento'], $filas);
        $this->line(sprintf(
            'Cobranzas a crear: %d por $ %s.',
            count($planes),
            number_format(array_sum(array_column($planes, 'total')), 2, ',', '.')
        ));

        if (! $this->option('ejecutar')) {
            $this->warn('Dry-run: no se escribió nada. Para grabar, repetir con --ejecutar.');

            return self::SUCCESS;
        }

        foreach ($planes as $ventaId => $plan) {
            Auth::onceUsingId((int) $plan['venta']->usuario_id);
            try {
                $cobranza = $servicio->reponerCobranzaFaltante($ventaId, $cuentacajaId);
            } catch (Throwable $e) {
                $this->error("{$plan['venta']->codigo}: {$e->getMessage()}");

                return self::FAILURE;
            }
            $this->info("{$plan['venta']->codigo}: cobranza {$cobranza->id}, recibo {$cobranza->numerotransaccion}.");
        }

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $plan */
    private function asiento(CobranzaService $cobranzaService, array $plan): string
    {
        $resultado = $cobranzaService->generaAsientoContable([
            'datoscaja' => json_encode([['cuentacaja_ids' => $plan['cuentacaja']->id, 'moneda_ids' => 1, 'montos' => $plan['total'], 'cotizaciones' => 1]]),
            'datoscontables' => '[]',
            'datoscheques' => '[]',
            'datosretenciones' => '[]',
            'datoscomprobantes' => json_encode([['montos' => $plan['total'], 'moneda_ids' => 1, 'cotizaciones' => (float) ($plan['venta']->cotizacion ?: 1)]]),
            'tipotransaccion_caja_id' => json_encode($plan['tipo_caja_id']),
            'empresa_id' => json_encode($plan['empresa_id']),
        ]);

        $lineas = $resultado['asiento'] ?? [];
        if ($lineas === []) {
            throw new \RuntimeException("{$plan['venta']->codigo}: ".($resultado['errores'] ?? 'no se pudo armar el asiento.'));
        }

        return implode(' / ', array_map(
            static fn (array $l): string => ($l['debe'] ? 'D ' : 'H ').trim(($l['codigo'] ?? $l['cuentacontable_id']).' '.($l['nombre'] ?? '')),
            $lineas
        ));
    }
}
