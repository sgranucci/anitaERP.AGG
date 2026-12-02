<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Models\Configuracion\Impuesto;
use App\Models\Ventas\Concepto_Venta;
use App\Models\Ventas\Venta;
use App\Support\Caja\CobranzaDescuentoConfigSupport;
use App\Support\Ventas\ArcaFceNcMostradorSupport;
use App\Support\Ventas\ComprobanteAjustePercepcionSupport;
use App\Support\Ventas\ConceptoVentaMatrizSupport;
use App\Support\Ventas\NotaCreditoClienteAprobacionSupport;
use Exception;
use InvalidArgumentException;

/**
 * Emite NC/ND fiscal de solo percepción sobre una factura de mostrador.
 * No pasa por el formulario de alta normal: pantalla dedicada + este servicio.
 */
final class AjustePercepcionComprobanteService
{
    public function __construct(
        private readonly FacturacionService $facturacionService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function datosParaPantalla(int $ventaOrigenId, ?string $fecha = null): array
    {
        $venta = Venta::query()
            ->with(['tipotransacciones', 'clientes', 'puntoventas.empresas', 'venta_impuestos', 'monedas'])
            ->find($ventaOrigenId);
        $error = ComprobanteAjustePercepcionSupport::errorAlAbrir($venta);
        if ($error !== null || $venta === null) {
            throw new InvalidArgumentException($error ?? 'La factura no existe.');
        }

        $fechaNota = $fecha ?: date('Y-m-d');
        $filas = ComprobanteAjustePercepcionSupport::filasDisponibles((int) $venta->id, $fechaNota);
        $tiposNc = array_map(
            static fn ($tipo) => [
                'id' => (int) $tipo->id,
                'abreviatura' => (string) $tipo->abreviatura,
                'nombre' => (string) $tipo->nombre,
            ],
            ComprobanteAjustePercepcionSupport::tiposNotaCreditoPara($venta)
        );
        $tiposNd = array_map(
            static fn ($tipo) => [
                'id' => (int) $tipo->id,
                'abreviatura' => (string) $tipo->abreviatura,
                'nombre' => (string) $tipo->nombre,
            ],
            ComprobanteAjustePercepcionSupport::tiposNotaDebitoPara($venta)
        );

        $cliente = $venta->clientes;
        $emiteNcValor = $cliente->emitenotadecredito ?? null;

        return [
            'venta' => [
                'id' => (int) $venta->id,
                'codigo' => (string) ($venta->codigo ?? ''),
                'fecha' => (string) ($venta->fecha ?? ''),
                'total' => round((float) ($venta->total ?? 0), 2),
                'cliente_id' => (int) $venta->cliente_id,
                'cliente_codigo' => (string) ($cliente->codigo ?? ''),
                'cliente' => (string) ($cliente->nombre ?? $venta->nombre ?? ''),
                'cliente_emite_nc' => NotaCreditoClienteAprobacionSupport::habilitadaParaCliente($emiteNcValor),
                'empresa' => (string) ($venta->puntoventas->empresas->nombre ?? ''),
                'puntoventa_id' => (int) ($venta->puntoventa_id ?? 0),
                'puntoventa_codigo' => (string) ($venta->puntoventas->codigo ?? ''),
                'puntoventa_nombre' => (string) ($venta->puntoventas->nombre ?? ''),
                'moneda' => (string) ($venta->monedas->abreviatura ?? 'PES'),
                'es_fce' => ArcaFceNcMostradorSupport::facturaEsFce($venta),
            ],
            'fecha' => $fechaNota,
            'filas' => $filas,
            'tipos_nc' => $tiposNc,
            'tipos_nd' => $tiposNd,
            'tipo_nc' => $tiposNc[0] ?? null,
            'tipo_nd' => $tiposNd[0] ?? null,
            'emite_nc' => NotaCreditoClienteAprobacionSupport::payloadFrontend(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{venta_id:int, codigo:string, total:float, accion:string, impresion_url:?string}
     */
    public function emitir(int $ventaOrigenId, array $input): array
    {
        $venta = Venta::query()
            ->with(['tipotransacciones', 'clientes', 'puntoventas', 'venta_impuestos'])
            ->find($ventaOrigenId);
        $error = ComprobanteAjustePercepcionSupport::errorAlAbrir($venta);
        if ($error !== null || $venta === null) {
            throw new InvalidArgumentException($error ?? 'La factura no existe.');
        }

        $accion = strtolower(trim((string) ($input['accion'] ?? '')));
        $fecha = trim((string) ($input['fechafactura'] ?? date('Y-m-d')));
        if ($fecha === '') {
            $fecha = date('Y-m-d');
        }
        $filas = ComprobanteAjustePercepcionSupport::normalizarFilasSolicitadas($input['filas'] ?? []);

        $payloadBase = [
            ComprobanteAjustePercepcionSupport::FLAG => true,
            ComprobanteAjustePercepcionSupport::FLAG_ACCION => $accion,
            ComprobanteAjustePercepcionSupport::FLAG_VENTA_ORIGEN => (int) $venta->id,
            ComprobanteAjustePercepcionSupport::FLAG_FILAS => $filas,
            'venta_id' => (int) $venta->id,
            'fechafactura' => $fecha,
        ];

        $errorEmitir = ComprobanteAjustePercepcionSupport::errorAlEmitir($venta, $payloadBase);
        if ($errorEmitir !== null) {
            throw new InvalidArgumentException($errorEmitir);
        }

        $tipoIdElegido = (int) ($input['tipotransaccion_id'] ?? 0);
        if ($accion === ComprobanteAjustePercepcionSupport::ACCION_DEVOLVER) {
            $rechazo = NotaCreditoClienteAprobacionSupport::errorSiNoAutoriza($venta->clientes);
            if ($rechazo !== null) {
                throw new InvalidArgumentException((string) ($rechazo['error'] ?? 'El cliente no está autorizado a recibir notas de crédito.'));
            }
        }
        $tipo = ComprobanteAjustePercepcionSupport::resolverTipoElegido($venta, $accion, $tipoIdElegido);
        if ($tipo === null) {
            $que = $accion === ComprobanteAjustePercepcionSupport::ACCION_DEVOLVER
                ? 'nota de crédito'
                : 'nota de débito';
            if ($tipoIdElegido > 0) {
                throw new InvalidArgumentException(
                    'El tipo de comprobante elegido no es compatible con esta factura para una '.$que.'.'
                );
            }
            throw new InvalidArgumentException('No hay un tipo de '.$que.' activo compatible con esta factura.');
        }

        $concepto = $this->conceptoTecnico();
        $impuestoExentoId = (int) (Impuesto::query()->where('valor', 0)->orderBy('id')->value('id') ?? 0);
        if ($impuestoExentoId <= 0) {
            throw new InvalidArgumentException('Falta un impuesto en tasa 0 para el renglón técnico del ajuste de percepción.');
        }

        $empresaId = (int) ($venta->puntoventas->empresa_id ?? 0);
        $concepto->loadMissing('cuentas');
        $cuentaResuelta = ConceptoVentaMatrizSupport::resolverCuenta(
            $concepto,
            $empresaId,
            (int) $tipo->id,
            $fecha
        );
        $cuentaId = (int) ($cuentaResuelta['cuentacontable_id'] ?? 0);
        if ($cuentaId <= 0) {
            throw new InvalidArgumentException(
                'El concepto técnico '.$concepto->codigo.' no tiene cuenta contable para la empresa del comprobante.'
            );
        }

        $referencia = (string) ($venta->codigo ?? $venta->id);
        $leyendaManual = trim((string) ($input['leyenda'] ?? ''));
        $prefijo = $accion === ComprobanteAjustePercepcionSupport::ACCION_DEVOLVER
            ? 'Devolución de percepción — '
            : 'Cobro de percepción — ';
        $leyenda = $leyendaManual !== ''
            ? $leyendaManual.' ('.$prefijo.$referencia.')'
            : $prefijo.$referencia;
        if (mb_strlen($leyenda) > 255) {
            $leyenda = mb_substr($leyenda, 0, 255);
        }

        $puntoventaId = CobranzaDescuentoConfigSupport::puntoventaIdDesdeFactura((int) ($venta->puntoventa_id ?? 0));
        $actividadId = CobranzaDescuentoConfigSupport::actividadArcaIdDesdeFactura(
            $venta->actividad_arca_id !== null ? (int) $venta->actividad_arca_id : null,
            $puntoventaId
        );

        $descripcion = $prefijo.$referencia;
        if (mb_strlen($descripcion) > 255) {
            $descripcion = mb_substr($descripcion, 0, 255);
        }

        $payload = array_merge($payloadBase, [
            'tipotransaccion_id' => (int) $tipo->id,
            'puntoventa_id' => $puntoventaId,
            'actividad_arca_id' => $actividadId,
            'cliente_id' => (int) $venta->cliente_id,
            'moneda_id' => (int) ($venta->moneda_id ?? 1),
            'listaprecio_id' => 1,
            'descuentolinea' => 0.,
            'descuentopie' => 0.,
            'descuentoimportepie' => 0.,
            'leyendafactura' => $leyenda,
            'articulo_ids' => [0],
            'concepto_venta_ids' => [(int) $concepto->id],
            'concepto_venta_id' => (int) $concepto->id,
            'cantidades' => [1.],
            'precios' => [0.],
            'descripcionarticulos' => [$descripcion],
            'impuesto_ids' => [$impuestoExentoId],
            'incluyeimpuestos' => ['N'],
            'tratamientos_fiscales' => ['nogravado'],
            'cuentacontable_ids_linea' => [$cuentaId],
            'fce_anulacion' => 'N',
            'fce_comprobante_referenciado' => $referencia,
            // No usar opciones_emision.omitir_movimiento_stock: FacturacionService lo trata como POS
            // y apaga el flag de ajuste / la resolución de concepto MTXCA.
            'omitir_stock_por_item' => [true],
            'opciones_emision' => [
                // Evita que VentaNotaCreditoPrecioLiteralSupport pise el $0 técnico con el precio de la FAC.
                'respetar_precios_enviados' => true,
                ComprobanteAjustePercepcionSupport::FLAG => true,
            ],
            'sircip_circuito' => true,
        ]);

        if (trim((string) ($venta->nombre ?? '')) !== '' || trim((string) ($venta->numerodocumento ?? '')) !== '') {
            $payload['venta_receptor'] = [
                'nombre' => $venta->nombre,
                'numerodocumento' => $venta->numerodocumento,
                'domicilio' => $venta->domicilio,
            ];
            $payload['arca_receptor'] = array_filter([
                'nombre' => $venta->nombre,
                'numerodocumento' => $venta->numerodocumento,
                'domicilio' => $venta->domicilio,
            ], static fn ($v) => $v !== null && $v !== '');
        }

        $resultado = $this->facturacionService->generaComprobanteGeneral($payload);
        if (! empty($resultado['error'])) {
            throw new Exception(is_string($resultado['error'])
                ? $resultado['error']
                : 'Error al emitir el comprobante de ajuste de percepción en ARCA.');
        }

        $ventaId = (int) ($resultado['venta_id'] ?? 0);
        if ($ventaId <= 0) {
            throw new Exception('No se pudo recuperar el comprobante de ajuste generado.');
        }

        $emitido = Venta::query()->find($ventaId);
        $impresionUrl = trim((string) ($resultado['impresion_url'] ?? ''));

        return [
            'venta_id' => $ventaId,
            'codigo' => (string) ($emitido->codigo ?? $resultado['factura'] ?? ''),
            'total' => round(abs((float) ($emitido->total ?? 0)), 2),
            'accion' => $accion,
            'impresion_url' => $impresionUrl !== '' ? $impresionUrl : null,
        ];
    }

    private function conceptoTecnico(): Concepto_Venta
    {
        $concepto = Concepto_Venta::query()
            ->where('activo', true)
            ->where(function ($q) {
                $q->whereHas('impuesto', static fn ($iq) => $iq->where('valor', 0))
                    ->orWhereNull('impuesto_id');
            })
            ->orderBy('id')
            ->first();

        if ($concepto === null) {
            $concepto = Concepto_Venta::query()->where('activo', true)->orderBy('id')->first();
        }
        if ($concepto === null) {
            throw new InvalidArgumentException(
                'No hay un concepto de venta activo para el renglón técnico del ajuste de percepción.'
            );
        }

        return $concepto;
    }
}
