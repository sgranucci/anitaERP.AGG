<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Models\Compras\Proveedor_Cuentacorriente;
use App\Models\Compras\Proveedor_Cuentacorriente_Aplicacion;
use App\Models\Ventas\Cliente_Cuentacorriente;
use App\Models\Ventas\Cliente_Cuentacorriente_Aplicacion;
use App\Support\Compras\ProveedorCuentacorrienteAplicacionFilaSupport;
use App\Support\Database\SqlDialectSupport;
use App\Support\Ventas\ClienteCuentacorrienteAplicacionFilaSupport;
use App\Support\Ventas\ClienteCuentacorrienteDeudaAlcanceSupport;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Deudas abiertas CXC / CXP elegibles para marcar en una CMP.
 */
final class CompensacionAbiertosSupport
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function cliente(
        int $empresaId,
        int $clienteId,
        int $monedaId,
        bool $permiteNoVencidas = true,
        ?string $fechaYmd = null,
    ): array {
        if ($empresaId <= 0 || $clienteId <= 0 || $monedaId <= 0) {
            return [];
        }
        $hoy = $fechaYmd ? Carbon::parse($fechaYmd)->startOfDay() : Carbon::today();

        $query = Cliente_Cuentacorriente::query()
            ->with(['monedas:id,abreviatura', 'empresas:id,nombre', 'ventas:id,codigo', 'cobranzas.tipotransaccioncajas:id,abreviatura'])
            ->addSelect([
                'cliente_cuentacorriente.*',
                'aplicado' => Cliente_Cuentacorriente_Aplicacion::query()
                    ->selectRaw('SUM(total)')
                    ->whereColumn('cliente_cuentacorriente_id', 'cliente_cuentacorriente.id'),
            ])
            ->where('cliente_cuentacorriente.empresa_id', $empresaId)
            ->where('cliente_cuentacorriente.cliente_id', $clienteId)
            ->where('cliente_cuentacorriente.moneda_id', $monedaId)
            ->where('cliente_cuentacorriente.total', '>', 0)
            ->whereRaw(SqlDialectSupport::sqlSaldoPendienteClienteCc());
        ClienteCuentacorrienteDeudaAlcanceSupport::aplicar($query);

        if (! $permiteNoVencidas) {
            $query->whereDate('cliente_cuentacorriente.fechavencimiento', '<=', $hoy->toDateString());
        }

        /** @var Collection<int, Cliente_Cuentacorriente> $filas */
        $filas = $query
            ->orderBy('cliente_cuentacorriente.fechavencimiento')
            ->orderBy('cliente_cuentacorriente.id')
            ->get();

        $out = [];
        foreach ($filas as $fila) {
            $dto = ClienteCuentacorrienteAplicacionFilaSupport::desdeModelo($fila, $hoy);
            if ((float) $dto['saldo'] <= SqlDialectSupport::TOLERANCIA_SALDO_CC_CLIENTE) {
                continue;
            }
            $dto['en_litigio'] = (bool) ($fila->en_litigio ?? false);
            $out[] = $dto;
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function proveedor(
        int $empresaId,
        int $proveedorId,
        int $monedaId,
        bool $permiteNoVencidas = true,
        ?string $fechaYmd = null,
    ): array {
        if ($empresaId <= 0 || $proveedorId <= 0 || $monedaId <= 0) {
            return [];
        }
        $hoy = $fechaYmd ? Carbon::parse($fechaYmd)->startOfDay() : Carbon::today();

        $query = Proveedor_Cuentacorriente::query()
            ->with([
                'monedas:id,abreviatura',
                'empresas:id,nombre',
                'comprobante_proveedores.tipotransaccion_compras:id,abreviatura',
                'pagoproveedores:id,tipocomprobante,numero',
            ])
            ->addSelect([
                'proveedor_cuentacorriente.*',
                'aplicado' => Proveedor_Cuentacorriente_Aplicacion::query()
                    ->selectRaw('SUM(total)')
                    ->whereColumn('proveedor_cuentacorriente_id', 'proveedor_cuentacorriente.id'),
            ])
            ->where('proveedor_cuentacorriente.empresa_id', $empresaId)
            ->where('proveedor_cuentacorriente.proveedor_id', $proveedorId)
            ->where('proveedor_cuentacorriente.moneda_id', $monedaId)
            ->where('proveedor_cuentacorriente.total', '>', 0)
            ->whereRaw(SqlDialectSupport::sqlAlcanceDeudaAbiertaProveedorCc())
            ->whereRaw(SqlDialectSupport::sqlSaldoPendienteProveedorCc());

        if (! $permiteNoVencidas) {
            $query->whereDate('proveedor_cuentacorriente.fechavencimiento', '<=', $hoy->toDateString());
        }

        /** @var Collection<int, Proveedor_Cuentacorriente> $filas */
        $filas = $query
            ->orderBy('proveedor_cuentacorriente.fechavencimiento')
            ->orderBy('proveedor_cuentacorriente.id')
            ->get();

        $out = [];
        foreach ($filas as $fila) {
            $dto = ProveedorCuentacorrienteAplicacionFilaSupport::desdeModelo($fila, $hoy);
            if ((float) $dto['saldo'] <= 0.01) {
                continue;
            }
            $dto['en_litigio'] = (bool) ($fila->en_litigio ?? false);
            $out[] = $dto;
        }

        return $out;
    }

    /**
     * Separa abiertos compensables vs en litigio (no postean).
     *
     * @return array{compensables:list<array<string,mixed>>,litigio:list<array<string,mixed>>}
     */
    public static function particionarPorLitigio(array $filas): array
    {
        $compensables = [];
        $litigio = [];
        foreach ($filas as $fila) {
            if (! empty($fila['en_litigio'])) {
                $litigio[] = $fila;
            } else {
                $compensables[] = $fila;
            }
        }

        return ['compensables' => $compensables, 'litigio' => $litigio];
    }
}
