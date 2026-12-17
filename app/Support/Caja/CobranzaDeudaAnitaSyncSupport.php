<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Models\Ventas\Cliente;
use App\Services\Ventas\ClienteCuentacorrienteImportarDesdeAnitaService;
use App\Support\Contable\Sicore\SicoreEmpresaAnitaSupport;
use App\Support\Ventas\AnitaImport\ClienteCuentacorrienteAnitaImportFormatoSupport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Antes de armar la grilla de cobranza, materializa en ERP las FAC / COA / NC
 * todavía abiertas en Anita (climov) que no están en cliente_cuentacorriente.
 * Reusa el import batch; no escribe Anita.
 */
final class CobranzaDeudaAnitaSyncSupport
{
    private const CACHE_TTL_SEGUNDOS = 300;

    /**
     * @return array{ok:bool, mensaje?:string, stats?:array<string,mixed>}
     */
    public static function sincronizarCliente(int $clienteId, int $empresaId = 0, ?int $usuarioId = null, bool $forzar = false): array
    {
        if ($clienteId <= 0) {
            return ['ok' => true];
        }

        $cacheKey = 'cobranza_deuda_anita_sync_'.$clienteId.'_'.$empresaId;
        if (! $forzar && Cache::has($cacheKey)) {
            return ['ok' => true, 'mensaje' => 'ya_sincronizado'];
        }
        if ($forzar) {
            Cache::forget($cacheKey);
        }

        $cliente = Cliente::query()->select(['id', 'codigo'])->find($clienteId);
        $codigo = trim((string) ($cliente->codigo ?? ''));
        if ($codigo === '') {
            return ['ok' => true, 'mensaje' => 'sin_codigo'];
        }

        $empresaAnita = null;
        $perfil = ClienteCuentacorrienteAnitaImportFormatoSupport::perfil();
        if (! empty($perfil['climov_tiene_empresa']) && $empresaId > 0) {
            $empresaAnita = SicoreEmpresaAnitaSupport::codigoEmpresaAnita($empresaId);
            if ($empresaAnita <= 0) {
                $empresaAnita = null;
            }
        }

        try {
            set_time_limit(120);
            $stats = app(ClienteCuentacorrienteImportarDesdeAnitaService::class)->importar(
                dryRun: false,
                clienteCodigo: $codigo,
                desdeIso: null,
                hastaIso: null,
                empresaCodigo: $empresaAnita,
                soloConSaldo: true,
                forzarAplicaciones: false,
                limite: null,
                usuarioId: $usuarioId && $usuarioId > 0 ? $usuarioId : 1,
                importarVentasFaltantes: true,
                cerrarSinDeudaAnita: false,
            );

            Cache::put($cacheKey, 1, self::CACHE_TTL_SEGUNDOS);

            Log::info('cobranza.deuda_anita.sync', [
                'cliente_id' => $clienteId,
                'codigo' => $codigo,
                'empresa_id' => $empresaId,
                'cc_creadas' => $stats['cc_creadas'] ?? null,
                'saldos_colapsados' => $stats['saldos_colapsados'] ?? null,
                'ventas_creadas' => $stats['ventas_creadas'] ?? null,
                'anita_climov' => $stats['anita_climov'] ?? null,
            ]);

            return ['ok' => true, 'stats' => $stats];
        } catch (Throwable $e) {
            Log::warning('cobranza.deuda_anita.sync_fallo', [
                'cliente_id' => $clienteId,
                'codigo' => $codigo,
                'empresa_id' => $empresaId,
                'msg' => $e->getMessage(),
            ]);

            // No bloquea la grilla ERP: si Anita no responde, se sigue con lo local.
            return ['ok' => false, 'mensaje' => $e->getMessage()];
        }
    }
}
