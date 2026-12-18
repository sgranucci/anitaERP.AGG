<?php

namespace App\Support\Ventas;

use App\Models\Caja\Cheque;
use App\Support\Caja\ChequeDepositoComprobanteSupport;
use App\Support\Configuracion\CotizacionVigenteSupport;
use App\Support\Cuentacorriente\CuentacorrienteSaldosPorMoneda;
use Illuminate\Support\Collection;

/**
 * Cheques de terceros del cliente que siguen en cartera y todavía no vencieron.
 * La cobranza ya bajó la cuenta corriente; el dinero no está acreditado.
 */
final class ClienteCuentacorrienteChequesCarteraSupport
{
    /**
     * @return Collection<int, Cheque>
     */
    public static function listar(
        int $clienteId,
        ?int $empresaId = null,
        ?int $monedaId = null,
        string $busqueda = '',
    ): Collection {
        if ($clienteId <= 0) {
            return collect();
        }

        $hoy = date('Y-m-d');
        $query = Cheque::query()
            ->with([
                'bancos:id,nombre',
                'monedas:id,abreviatura',
                'empresas:id,nombre',
            ])
            ->where('cheque.origen', 'R')
            ->whereNull('cheque.pagoproveedor_id')
            ->whereNull('cheque.proveedor_id')
            ->whereNull('cheque.fecha_deposito')
            ->where(function ($q) {
                $q->whereNull('cheque.estado')
                    ->orWhereIn('cheque.estado', [' ', 'N', '']);
            })
            ->where('cheque.fechapago', '>', $hoy)
            ->where(function ($q) use ($clienteId) {
                $q->where('cheque.cliente_id', $clienteId)
                    ->orWhereHas('cobranzas', function ($cobranza) use ($clienteId) {
                        $cobranza->where('cliente_id', $clienteId);
                    });
            });

        if ($empresaId !== null && $empresaId > 0) {
            $query->where('cheque.empresa_id', $empresaId);
        }
        if ($monedaId !== null && $monedaId > 0) {
            $query->where('cheque.moneda_id', $monedaId);
        }

        $busqueda = trim($busqueda);
        if ($busqueda !== '') {
            $query->where(function ($q) use ($busqueda) {
                $q->where('cheque.numerocheque', 'like', '%'.$busqueda.'%')
                    ->orWhere('cheque.nro_interno_anita', 'like', '%'.$busqueda.'%')
                    ->orWhere('cheque.nro_echeq', 'like', '%'.$busqueda.'%')
                    ->orWhereHas('bancos', function ($banco) use ($busqueda) {
                        $banco->where('nombre', 'like', '%'.$busqueda.'%');
                    });
            });
        }

        return $query
            ->orderBy('cheque.fechapago')
            ->orderBy('cheque.id')
            ->get();
    }

    /**
     * @param  Collection<int, Cheque>|iterable<int, Cheque>  $cheques
     * @return array{
     *     cantidad: int,
     *     por_moneda: list<array{moneda_id: int, abreviatura: string, total: float}>,
     *     total_pesos: float
     * }
     */
    public static function totales(iterable $cheques): array
    {
        $porMoneda = [];
        $totalPesos = 0.0;
        $cantidad = 0;

        foreach ($cheques as $cheque) {
            $cantidad++;
            $monedaId = (int) ($cheque->moneda_id ?? 0);
            $abrev = (string) ($cheque->monedas->abreviatura ?? '');
            if (! isset($porMoneda[$monedaId])) {
                $porMoneda[$monedaId] = [
                    'moneda_id' => $monedaId,
                    'abreviatura' => $abrev,
                    'total' => 0.0,
                ];
            }
            if ($abrev !== '') {
                $porMoneda[$monedaId]['abreviatura'] = $abrev;
            }
            $porMoneda[$monedaId]['total'] = round($porMoneda[$monedaId]['total'] + (float) $cheque->monto, 2);
            $totalPesos = round($totalPesos + self::montoEnPesos($cheque), 2);
        }

        ksort($porMoneda);

        return [
            'cantidad' => $cantidad,
            'por_moneda' => array_values($porMoneda),
            'total_pesos' => $totalPesos,
        ];
    }

    /**
     * @param  array{cantidad?: int, por_moneda?: list<array{moneda_id?: int, abreviatura?: string, total?: float}>, total_pesos?: float}  $totales
     */
    public static function textoTotal(array $totales, bool $enPesos = false): string
    {
        $abrevLocal = CuentacorrienteSaldosPorMoneda::abreviaturaLocal();
        if ($enPesos) {
            return CuentacorrienteSaldosPorMoneda::formatearMonto((float) ($totales['total_pesos'] ?? 0), $abrevLocal);
        }

        $partes = [];
        foreach ($totales['por_moneda'] ?? [] as $fila) {
            $partes[] = CuentacorrienteSaldosPorMoneda::formatearMonto(
                (float) ($fila['total'] ?? 0),
                (string) ($fila['abreviatura'] ?? '')
            );
        }

        if ($partes === []) {
            return CuentacorrienteSaldosPorMoneda::formatearMonto(0.0, $abrevLocal);
        }

        return implode(' · ', $partes);
    }

    public static function montoMostrar(Cheque $cheque, bool $enPesos): float
    {
        return $enPesos ? self::montoEnPesos($cheque) : round((float) $cheque->monto, 2);
    }

    public static function abreviaturaMostrar(Cheque $cheque, bool $enPesos): string
    {
        if ($enPesos) {
            return CuentacorrienteSaldosPorMoneda::abreviaturaLocal();
        }

        return (string) ($cheque->monedas->abreviatura ?? '');
    }

    public static function etiquetaTipo(Cheque $cheque): string
    {
        return strtoupper(trim((string) ($cheque->negociable ?? ''))) === 'E' ? 'e-cheq' : 'Físico';
    }

    public static function fechaDmy(mixed $fecha): string
    {
        return ChequeDepositoComprobanteSupport::fechaDmy($fecha);
    }

    public static function estaCaucionado(Cheque $cheque): bool
    {
        $nro = trim((string) ($cheque->nro_caucion ?? ''));

        return $nro !== '' && $nro !== '0';
    }

    public static function montoEnPesos(Cheque $cheque): float
    {
        $monto = (float) $cheque->monto;
        $monedaId = (int) ($cheque->moneda_id ?? 0);
        $localId = CuentacorrienteSaldosPorMoneda::monedaLocalId();

        if ($monedaId === $localId || $monedaId === 0) {
            return round($monto, 2);
        }

        $cotizacion = (float) ($cheque->cotizacion ?? 0);
        if ($cotizacion < CotizacionVigenteSupport::COTIZACION_MINIMA_EXTRANJERA) {
            $fecha = (string) ($cheque->fechaemision ?: $cheque->fechapago ?: date('Y-m-d'));
            $cotizacion = CotizacionVigenteSupport::ventaValorOUno($fecha, $monedaId);
        }

        return round($monto * $cotizacion, 2);
    }
}
