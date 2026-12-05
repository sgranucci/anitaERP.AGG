<?php

declare(strict_types=1);

namespace App\Services\Caja;

use App\Models\Caja\Cobranza;
use App\Models\Caja\Cobranza_Estado;
use App\Models\Caja\Compensacion;
use App\Models\Caja\Tipotransaccion_Caja;
use App\Models\Compras\Pagoproveedor;
use App\Models\Compras\Proveedor_Cuentacorriente;
use App\Models\Compras\Proveedor_Cuentacorriente_Aplicacion;
use App\Models\Ventas\Cliente_Cuentacorriente_Aplicacion;
use App\Repositories\Compras\PagoproveedorRepositoryInterface;
use App\Support\Caja\CobranzaNumeracionTransaccion;
use App\Support\Compras\PagoproveedorAnitaCrownClaveSupport;
use App\Support\Compras\PagoproveedorAnitaNumeracionSupport;
use App\Support\Compras\PagoproveedorAplicacionCuentacorrienteSupport;
use App\Support\Compras\PagoproveedorAsientoArmadoSupport;
use App\Support\Compras\ProveedorCuentacorrienteGrillaSupport;
use App\Support\Database\SqlDialectSupport;
use App\Support\Ventas\ClienteCuentacorrienteGrillaSupport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Residual tras CMP (D10): ofrece borrador COB u OP por la diferencia marcada.
 */
final class CompensacionResidualService
{
    public function __construct(
        private readonly PagoproveedorRepositoryInterface $pagoproveedorRepository,
    ) {
    }

    /**
     * @return array{
     *   tiene:bool,
     *   lado:?string,
     *   importe:float,
     *   lineas:list<array{cc_id:int,importe:float,moneda_id:int,cotizacion:float}>
     * }
     */
    public function info(Compensacion $cmp): array
    {
        $cxc = round((float) $cmp->importe_cxc_marcado, 4);
        $cxp = round((float) $cmp->importe_cxp_marcado, 4);
        $comp = round((float) $cmp->importe_compensado, 4);
        $diff = round(abs($cxc - $cxp), 4);
        if ($diff <= 0.01 || $cmp->estado !== Compensacion::ESTADO_POSTEADA) {
            return ['tiene' => false, 'lado' => null, 'importe' => 0.0, 'lineas' => []];
        }

        $lado = $cxc > $cxp + 0.01 ? 'cliente' : 'proveedor';
        $lineas = $lado === 'cliente'
            ? $this->lineasResidualCliente($cmp, $comp)
            : $this->lineasResidualProveedor($cmp, $comp);

        return [
            'tiene' => $lineas !== [],
            'lado' => $lado,
            'importe' => round(array_sum(array_column($lineas, 'importe')), 4),
            'lineas' => $lineas,
        ];
    }

    /**
     * @return array{tipo:string,id:int,etiqueta:string,url:?string}
     */
    public function crearBorrador(Compensacion $cmp): array
    {
        $info = $this->info($cmp);
        if (! $info['tiene'] || $info['importe'] <= 0.01) {
            throw new RuntimeException('No hay residual para generar borrador.');
        }

        if ($info['lado'] === 'cliente') {
            return $this->crearBorradorCobranza($cmp, $info);
        }

        return $this->crearBorradorOp($cmp, $info);
    }

    /**
     * @param  array{importe:float,lineas:list<array{cc_id:int,importe:float,moneda_id:int,cotizacion:float}>}  $info
     * @return array{tipo:string,id:int,etiqueta:string,url:?string}
     */
    private function crearBorradorCobranza(Compensacion $cmp, array $info): array
    {
        $tipoId = (int) (Tipotransaccion_Caja::query()
            ->whereRaw('UPPER(TRIM(abreviatura)) = ?', ['COB'])
            ->value('id') ?? 0);
        if ($tipoId <= 0) {
            throw new RuntimeException('No hay tipo de transacción de caja COB para el residual.');
        }

        $numero = CobranzaNumeracionTransaccion::siguienteNumeroSecuencial((int) $cmp->empresa_id, $tipoId);
        $detalle = 'Residual de '.$cmp->numeroFormateado()
            .' — CC: '.implode(', ', array_map(
                static fn (array $l) => '#'.$l['cc_id'].'='.number_format($l['importe'], 2, '.', ''),
                $info['lineas']
            ));

        $cob = Cobranza::query()->create([
            'empresa_id' => $cmp->empresa_id,
            'tipotransaccion_caja_id' => $tipoId,
            'numerotransaccion' => $numero,
            'fecha' => $cmp->fecha?->format('Y-m-d') ?? now()->toDateString(),
            'cliente_id' => $cmp->cliente_id,
            'detalle' => $detalle,
            'estado' => 'PRE CARGA',
            'monto' => $info['importe'],
            'cotizacion' => $cmp->cotizacion,
            'moneda_id' => $cmp->moneda_id,
            'usuario_id' => Auth::id(),
        ]);
        Cobranza_Estado::query()->create([
            'cobranza_id' => $cob->id,
            'fecha' => now(),
            'estado' => 'PRE CARGA',
            'usuario_id' => Auth::id(),
            'observacion' => 'Borrador residual '.$cmp->numeroFormateado(),
        ]);

        return [
            'tipo' => 'COB',
            'id' => (int) $cob->id,
            'etiqueta' => 'COB '.$numero,
            'url' => route('editar_cobranza', $cob->id),
        ];
    }

    /**
     * @param  array{importe:float,lineas:list<array{cc_id:int,importe:float,moneda_id:int,cotizacion:float}>}  $info
     * @return array{tipo:string,id:int,etiqueta:string,url:?string}
     */
    private function crearBorradorOp(Compensacion $cmp, array $info): array
    {
        return DB::transaction(function () use ($cmp, $info) {
            $empresaId = (int) $cmp->empresa_id;
            $tipo = 'OPP';
            $numero = $this->siguienteNumeroOp($empresaId, $tipo);
            $sucursal = PagoproveedorAnitaNumeracionSupport::sucursalParaOp($empresaId);
            $fecha = $cmp->fecha?->format('Y-m-d') ?? now()->toDateString();
            $cotizacion = PagoproveedorAsientoArmadoSupport::cotizacionUnicaDelPago(
                (int) $cmp->moneda_id,
                (float) ($cmp->cotizacion ?: 1),
                $fecha
            );

            $pago = $this->pagoproveedorRepository->create([
                'empresa_id' => $empresaId,
                'tipotransaccion_caja_id' => $this->tipoCajaOpId(),
                'tipocomprobante' => $tipo,
                'letra' => PagoproveedorAnitaCrownClaveSupport::letraDocumento(),
                'sucursal' => $sucursal,
                'numerotransaccion' => (string) $numero,
                'fecha' => $fecha,
                'proveedor_id' => $cmp->proveedor_id,
                'detalle' => 'Residual de '.$cmp->numeroFormateado(),
                'estado' => 'PRE CARGA',
                'monto' => $info['importe'],
                'cotizacion' => $cotizacion,
                'moneda_id' => $cmp->moneda_id,
                'usuario_id' => Auth::id(),
            ]);

            $aplicaciones = [];
            foreach ($info['lineas'] as $l) {
                $aplicaciones[] = [
                    'proveedor_cuentacorriente_id' => $l['cc_id'],
                    'montoaplicado' => $l['importe'],
                    'moneda_id' => $l['moneda_id'],
                    'cotizacion' => $l['cotizacion'],
                ];
            }
            PagoproveedorAplicacionCuentacorrienteSupport::reemplazarAplicaciones($pago, $aplicaciones);

            return [
                'tipo' => 'OPP',
                'id' => (int) $pago->id,
                'etiqueta' => $pago->etiquetaComprobante(),
                'url' => route('editar_pagoproveedor', $pago->id),
            ];
        });
    }

    /**
     * @return list<array{cc_id:int,importe:float,moneda_id:int,cotizacion:float}>
     */
    private function lineasResidualCliente(Compensacion $cmp, float $yaCompensado): array
    {
        $restanteComp = $yaCompensado;
        $residuales = [];
        $cmp->loadMissing('lineasCliente.cuentacorriente');
        foreach ($cmp->lineasCliente as $linea) {
            $marcado = round((float) $linea->importe_aplicado, 4);
            $tomar = min($marcado, max(0, $restanteComp));
            $restanteComp = round($restanteComp - $tomar, 4);
            $resto = round($marcado - $tomar, 4);
            if ($resto <= 0.01) {
                continue;
            }
            $cc = $linea->cuentacorriente;
            if ($cc === null) {
                continue;
            }
            $aplicado = (float) Cliente_Cuentacorriente_Aplicacion::query()
                ->where('cliente_cuentacorriente_id', $cc->id)
                ->sum('total');
            $saldo = abs(ClienteCuentacorrienteGrillaSupport::saldoPendiente(
                (float) $cc->total,
                $aplicado
            ));
            $importe = min($resto, $saldo);
            if ($importe <= SqlDialectSupport::TOLERANCIA_SALDO_CC_CLIENTE) {
                continue;
            }
            $residuales[] = [
                'cc_id' => (int) $cc->id,
                'importe' => round($importe, 4),
                'moneda_id' => (int) $cc->moneda_id,
                'cotizacion' => (float) ($cc->cotizacion ?? 1),
            ];
        }

        return $residuales;
    }

    /**
     * @return list<array{cc_id:int,importe:float,moneda_id:int,cotizacion:float}>
     */
    private function lineasResidualProveedor(Compensacion $cmp, float $yaCompensado): array
    {
        $restanteComp = $yaCompensado;
        $residuales = [];
        $cmp->loadMissing('lineasProveedor.cuentacorriente');
        foreach ($cmp->lineasProveedor as $linea) {
            $marcado = round((float) $linea->importe_aplicado, 4);
            $tomar = min($marcado, max(0, $restanteComp));
            $restanteComp = round($restanteComp - $tomar, 4);
            $resto = round($marcado - $tomar, 4);
            if ($resto <= 0.01) {
                continue;
            }
            $cc = $linea->cuentacorriente;
            if (! $cc instanceof Proveedor_Cuentacorriente) {
                continue;
            }
            $aplicado = (float) Proveedor_Cuentacorriente_Aplicacion::query()
                ->where('proveedor_cuentacorriente_id', $cc->id)
                ->sum('total');
            $saldo = abs(ProveedorCuentacorrienteGrillaSupport::saldoPendiente(
                (float) $cc->total,
                $aplicado
            ));
            $importe = min($resto, $saldo);
            if ($importe <= 0.01) {
                continue;
            }
            $residuales[] = [
                'cc_id' => (int) $cc->id,
                'importe' => round($importe, 4),
                'moneda_id' => (int) $cc->moneda_id,
                'cotizacion' => (float) ($cc->cotizacion ?? 1),
            ];
        }

        return $residuales;
    }

    private function siguienteNumeroOp(int $empresaId, string $tipo): int
    {
        $max = (int) Pagoproveedor::query()
            ->where('empresa_id', $empresaId)
            ->where('tipocomprobante', $tipo)
            ->max(DB::raw('CAST(numerotransaccion AS UNSIGNED)'));

        return $max + 1;
    }

    private function tipoCajaOpId(): int
    {
        $id = (int) (Tipotransaccion_Caja::query()
            ->whereRaw('UPPER(TRIM(abreviatura)) = ?', ['OPP'])
            ->value('id') ?? 0);
        if ($id <= 0) {
            $id = (int) (Tipotransaccion_Caja::query()->orderBy('id')->value('id') ?? 0);
        }
        if ($id <= 0) {
            throw new RuntimeException('No hay tipo de transacción de caja para OP residual.');
        }

        return $id;
    }
}
