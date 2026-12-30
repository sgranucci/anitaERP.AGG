<?php

namespace App\Support\Ventas;

use App\Models\Caja\Cuentacaja;
use App\Models\Caja\Tipotransaccion_Caja;
use App\Models\Caja\Usocuentacaja;
use App\Models\Ventas\Condicionventa;
use App\Models\Ventas\Facturacion_Mostrador_Config;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Config y helpers de cobranza al contado en facturación mostrador.
 */
final class FacturacionMostradorCobranzaConfigSupport
{
    /** Respaldo en pesos mientras la empresa no tenga configurado el redondeo. */
    public const TOLERANCIA_REDONDEO_DEFAULT = 1.00;

    public static function paraEmpresa(int $empresaId): Facturacion_Mostrador_Config
    {
        $config = Facturacion_Mostrador_Config::query()->where('empresa_id', $empresaId)->first();
        if ($config) {
            return $config;
        }

        $config = new Facturacion_Mostrador_Config([
            'empresa_id' => $empresaId,
            'cobranza_contado_habilitada' => false,
            'contado_genera_cc_climov' => false,
            'usocuentacaja_id' => null,
            'tipotransaccion_caja_id' => null,
        ]);

        return $config;
    }

    public static function cobranzaContadoHabilitada(int $empresaId): bool
    {
        return (bool) self::paraEmpresa($empresaId)->cobranza_contado_habilitada;
    }

    public static function contadoGeneraCcClimov(int $empresaId): bool
    {
        return (bool) self::paraEmpresa($empresaId)->contado_genera_cc_climov;
    }

    /** Diferencia máxima en pesos que se ajusta entre lo cobrado y el total de la factura. */
    public static function toleranciaRedondeo(int $empresaId): float
    {
        $valor = self::paraEmpresa($empresaId)->tolerancia_redondeo;

        return $valor === null ? self::TOLERANCIA_REDONDEO_DEFAULT : max(0., round((float) $valor, 2));
    }

    public static function toleranciaRedondeoEditable(): bool
    {
        return Schema::hasColumn('facturacion_mostrador_config', 'tolerancia_redondeo');
    }

    public static function debeAbrirModalCobranza(int $empresaId, ?int $condicionventaId): bool
    {
        if ($empresaId <= 0 || ! self::cobranzaContadoHabilitada($empresaId)) {
            return false;
        }
        if (! $condicionventaId || $condicionventaId <= 0) {
            return false;
        }

        return (bool) Condicionventa::query()
            ->whereKey($condicionventaId)
            ->where('abre_cobranza', true)
            ->exists();
    }

    /**
     * @return Collection<int, Cuentacaja>
     */
    public static function cuentasCajaDelUso(int $empresaId): Collection
    {
        $config = self::paraEmpresa($empresaId);
        $usoId = (int) ($config->usocuentacaja_id ?? 0);
        if ($usoId <= 0) {
            return collect();
        }

        return Cuentacaja::query()
            ->paraEmpresa($empresaId)
            ->whereHas('usocuentacajas', fn ($q) => $q->where('usocuentacaja.id', $usoId))
            ->orderBy('codigo')
            ->get();
    }

    /**
     * Payload para el frontend del mostrador.
     *
     * @return array<string, mixed>
     */
    public static function payloadFrontend(int $empresaId): array
    {
        $config = self::paraEmpresa($empresaId);
        $cuentas = self::cuentasCajaDelUso($empresaId)->map(function (Cuentacaja $c) {
            $presentacion = GastronomiaCuentacajaIconoSupport::presentacion(
                (string) $c->nombre,
                (string) $c->codigo
            );

            return [
                'id' => (int) $c->id,
                'codigo' => (string) $c->codigo,
                'nombre' => (string) $c->nombre,
                'moneda_id' => (int) ($c->moneda_id ?? 1),
                'icono' => $presentacion['icono'],
                'color' => $presentacion['color'],
                'etiqueta' => $presentacion['etiqueta_boton'],
                'es_efectivo' => self::pareceEfectivo((string) $c->nombre, (string) $c->codigo),
                'es_cheque' => self::pareceCheque((string) $c->nombre, (string) $c->codigo),
            ];
        })->values()->all();

        $efectivo = collect($cuentas)->firstWhere('es_efectivo', true);

        return [
            'habilitada' => (bool) $config->cobranza_contado_habilitada,
            'genera_cc_climov' => (bool) $config->contado_genera_cc_climov,
            'usocuentacaja_id' => (int) ($config->usocuentacaja_id ?? 0),
            'tipotransaccion_caja_id' => (int) ($config->tipotransaccion_caja_id ?? 0),
            'tolerancia_redondeo' => self::toleranciaRedondeo($empresaId),
            'cuentas' => $cuentas,
            'efectivo_cuentacaja_id' => (int) ($efectivo['id'] ?? 0),
        ];
    }

    /**
     * @return Collection<int, Usocuentacaja>
     */
    public static function usosCuentacaja(): Collection
    {
        return Usocuentacaja::query()->orderBy('nombre')->get(['id', 'nombre']);
    }

    /**
     * @return Collection<int, Tipotransaccion_Caja>
     */
    public static function tiposTransaccionCaja(): Collection
    {
        return Tipotransaccion_Caja::query()
            ->where('estado', 'A')
            ->where('signo', 'I')
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'abreviatura']);
    }

    private static function pareceEfectivo(string $nombre, string $codigo): bool
    {
        $t = mb_strtoupper($nombre.' '.$codigo);

        return str_contains($t, 'EFECTIVO') || str_contains($t, 'CAJA PESOS');
    }

    private static function pareceCheque(string $nombre, string $codigo): bool
    {
        $t = mb_strtoupper($nombre.' '.$codigo);

        return str_contains($t, 'CHEQUE') || str_contains($t, 'VALORES');
    }
}
