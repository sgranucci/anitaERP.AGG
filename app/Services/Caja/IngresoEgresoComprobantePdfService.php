<?php

declare(strict_types=1);

namespace App\Services\Caja;

use App\Models\Caja\Caja_Movimiento;
use App\Services\Compras\PagoproveedorComprobantePdfService;
use App\Support\Caja\IngresoEgresoCanjeChequeSupport;
use App\Support\Caja\IngresoEgresoImputacionDiariaSupport;
use App\Support\Caja\IngresoEgresoLiquidacionTarjetaSupport;
use App\Support\Caja\IngresoEgresoTransferenciaSupport;
use Barryvdh\DomPDF\Facade\Pdf;
use RuntimeException;

/**
 * PDF del comprobante de ingresos y egresos (el mismo que Imprimir en el movimiento).
 */
class IngresoEgresoComprobantePdfService
{
    public function __construct(
        private readonly PagoproveedorComprobantePdfService $pagoPdf,
    ) {}

    /**
     * @return array{ruta: string, nombre: string}
     */
    public function generarArchivo(int $id): array
    {
        $movimiento = Caja_Movimiento::query()->find($id);
        if ($movimiento === null) {
            throw new RuntimeException('No se encontró el movimiento de caja '.$id.'.');
        }

        $pagoId = (int) ($movimiento->pagoproveedor_id ?? 0);
        if ($pagoId > 0) {
            return $this->pagoPdf->generarArchivo($pagoId);
        }

        $movimiento->loadMissing([
            'solicitudpagos.conceptos',
            'solicitudpagos.centrocostos',
            'solicitudpagos.monedas',
            'solicitudpagos.cuentas.centrocostos',
            'empresas.localidad',
            'proveedores.condicionivas',
            'proveedores.condicionIIBBs',
            'usuarios',
            'tipotransaccioncajas',
            'caja_movimiento_cuentacajas.cuentacajas',
            'caja_movimiento_cuentacajas.monedas',
            'cheques.bancos',
            'cheques.monedas',
            'asientos.asiento_movimientos.cuentacontables',
            'asientos.asiento_movimientos.centrocostos',
            'comprobante_proveedores.tipotransaccion_compras',
            'comprobante_proveedores.comprobante_proveedor_conceptos.concepto_ivacompras',
            'comprobante_proveedores.proveedores',
        ]);

        $cobranzaTarjeta = IngresoEgresoLiquidacionTarjetaSupport::resumenImpresion(
            $movimiento->comprobante_proveedores
        );

        $pdf = Pdf::loadView('caja.ingresoegreso.comprobante', [
            'movimiento' => $movimiento,
            'cobranzaTarjeta' => $cobranzaTarjeta,
        ])->setPaper('a4');

        $dir = storage_path('pdf/ingresoegreso');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        if (! is_writable($dir)) {
            @chmod($dir, 0775);
        }
        if (! is_writable($dir)) {
            throw new RuntimeException(
                'No se puede escribir en '.$dir.'. Revisar permisos (grupo www-data, 775).'
            );
        }

        $path = $dir.'/op_'.$movimiento->id.'.pdf';
        $pdf->save($path);

        return [
            'ruta' => $path,
            'nombre' => $this->nombreArchivo($movimiento, $cobranzaTarjeta),
        ];
    }

    /**
     * @param  array<string, mixed>  $cobranzaTarjeta
     */
    private function nombreArchivo(Caja_Movimiento $movimiento, array $cobranzaTarjeta): string
    {
        $tipoCaja = $movimiento->tipotransaccioncajas ?? null;
        $abrevArchivo = strtoupper(trim((string) ($tipoCaja->abreviatura ?? '')));
        $abrev3 = IngresoEgresoImputacionDiariaSupport::tipoDesdeAbreviatura($abrevArchivo);
        if (IngresoEgresoTransferenciaSupport::esTransferencia($tipoCaja)) {
            return 'transferencia_'.$movimiento->numerotransaccion.'.pdf';
        }
        if (IngresoEgresoCanjeChequeSupport::esCanje($tipoCaja)) {
            return 'canje_'.$movimiento->numerotransaccion.'.pdf';
        }
        if (! empty($cobranzaTarjeta['es'])) {
            return 'cobranza_tarjeta_'.$movimiento->numerotransaccion.'.pdf';
        }
        if (IngresoEgresoImputacionDiariaSupport::esTipoOppIe($abrev3)) {
            return 'orden_pago_'.$movimiento->numerotransaccion.'.pdf';
        }

        $slug = $abrevArchivo !== '' ? strtolower($abrevArchivo) : 'ingreso_egreso';

        return $slug.'_'.$movimiento->numerotransaccion.'.pdf';
    }
}
