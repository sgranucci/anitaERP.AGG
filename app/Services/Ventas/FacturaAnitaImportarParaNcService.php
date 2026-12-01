<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\ApiAnita;
use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Impuesto;
use App\Models\Configuracion\Provincia;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Puntoventa;
use App\Models\Ventas\Tipotransaccion;
use App\Models\Ventas\Venta;
use App\Queries\Stock\ArticuloQueryInterface;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Support\Ventas\ClienteAnitaZonamultSupport;
use App\Support\Ventas\ComprobanteReferenciaConsultaSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use stdClass;

/**
 * NC de mostrador sobre una factura que solo existe en Anita: la trae al ERP (cabecera, renglones,
 * pie con IVA / percepciones, CAE) para que la NC total se arme igual que desde el index.
 *
 * No toca Anita (solo lectura), no genera asiento, cuenta corriente ni movimiento de stock, y no
 * pide CAE a ARCA: la factura ya está emitida, solo se la refleja.
 */
final class FacturaAnitaImportarParaNcService
{
    private const TIPOS_PERMITIDOS = ['FAC', 'FCE', 'FAU'];

    /** Diferencia máxima (en $) entre el pie reconstruido y ven_monto de Anita. */
    private const TOLERANCIA_TOTAL = 0.05;

    /** Diferencia relativa máxima entre los renglones y el gravado de la cabecera. */
    private const TOLERANCIA_RENGLONES = 0.05;

    public function __construct(
        private readonly FacturacionService $facturacionService,
        private readonly ArticuloQueryInterface $articuloQuery,
        private readonly EmpresaRepositoryInterface $empresaRepository,
        private readonly ComprobanteReferenciaConsultaSupport $referenciaSupport,
        private readonly ApiAnita $api = new ApiAnita(),
    ) {}

    /**
     * @return array{venta_id:int,codigo:string,creada:bool}
     *
     * @throws RuntimeException con un mensaje apto para el operador.
     */
    public function importar(int $clienteId, int $empresaIdFormulario, string $codigoReferencia): array
    {
        $codigoReferencia = trim($codigoReferencia);
        if (! preg_match('/^([A-Z]{3})\s+([A-Z])-(\d+)-(\d+)$/i', $codigoReferencia, $m)) {
            throw new RuntimeException('El comprobante "'.$codigoReferencia.'" no tiene el formato TIPO L-00000-00000000.');
        }
        $tipo = strtoupper($m[1]);
        $letra = strtoupper($m[2]);
        $sucursal = (int) $m[3];
        $numero = (int) $m[4];
        if (! in_array($tipo, self::TIPOS_PERMITIDOS, true)) {
            throw new RuntimeException('Solo se pueden traer de Anita facturas (FAC, FCE, FAU). Tipo recibido: '.$tipo.'.');
        }

        $cliente = Cliente::query()->find($clienteId);
        if (! $cliente) {
            throw new RuntimeException('Seleccione un cliente.');
        }
        $clienteAnita = $this->referenciaSupport->codigoClienteAnita($clienteId);
        if ($clienteAnita === '') {
            throw new RuntimeException('El cliente no tiene un código numérico para buscar en Anita.');
        }

        $puntoventa = $this->resolverPuntoventa($sucursal, $empresaIdFormulario);
        $tipotransaccion = Tipotransaccion::query()
            ->where('abreviatura', $tipo)
            ->where('estado', 'A')
            ->orderBy('id')
            ->first();
        if (! $tipotransaccion) {
            throw new RuntimeException('No existe el tipo de comprobante '.$tipo.' en el ERP.');
        }

        $existente = Venta::query()
            ->where('puntoventa_id', $puntoventa->id)
            ->where('tipotransaccion_id', $tipotransaccion->id)
            ->where('numerocomprobante', $numero)
            ->where('codigo', 'like', $tipo.' '.$letra.'-%')
            ->first();
        if ($existente) {
            if ((int) $existente->cliente_id !== $clienteId) {
                throw new RuntimeException('El comprobante ya está en el ERP, pero a nombre de otro cliente.');
            }

            return ['venta_id' => (int) $existente->id, 'codigo' => (string) $existente->codigo, 'creada' => false];
        }

        $empresa = Empresa::query()->find($puntoventa->empresa_id);
        if (! $empresa) {
            throw new RuntimeException('No existe la empresa del punto de venta '.$puntoventa->codigo.'.');
        }

        $fila = $this->leerCabecera($tipo, $letra, $sucursal, $numero, $clienteAnita);
        $compaux = $this->listar(
            'compaux',
            'compa_orden, compa_articulo, compa_cantidad, compa_precio, compa_desc, compa_tipo_iva, compa_dto',
            $this->whereClave('compa', 'compa_nro_fact', $tipo, $letra, $sucursal, $numero),
            'compa_orden'
        );
        $vengrav = $this->listar(
            'vengrav',
            'veng_codigo_tasa, veng_gravado, veng_impuesto, veng_tasa',
            $this->whereClave('veng', 'veng_nro', $tipo, $letra, $sucursal, $numero),
            'veng_tasa'
        );
        $venibr = $this->listar(
            'venibr',
            'veni_provincia, veni_codigo_perc, veni_porcentaje, veni_importe',
            $this->whereClave('veni', 'veni_nro', $tipo, $letra, $sucursal, $numero),
            'veni_provincia'
        );
        $vencae = $this->listar(
            'vencae',
            'venc_nro_cae, venc_fecha_vto',
            $this->whereClave('venc', 'venc_nro', $tipo, $letra, $sucursal, $numero),
            'venc_nro_cae'
        );

        if ($compaux === []) {
            throw new RuntimeException('La factura no tiene renglones en Anita (compaux): no se puede armar la nota de crédito.');
        }

        $gravado = abs((float) ($fila->ven_gravado ?? 0));
        $exento = abs((float) ($fila->ven_exento ?? 0));
        $total = abs((float) ($fila->ven_monto ?? 0));

        $monedaId = (int) ($fila->ven_cod_mon ?? 0);
        if ($monedaId <= 0) {
            $monedaId = 1;
        }
        if (! DB::table('moneda')->where('id', $monedaId)->exists()) {
            throw new RuntimeException('La moneda de la factura en Anita (código '.$monedaId.') no existe en el ERP.');
        }

        $lineas = $this->armarLineas($compaux, $gravado + $exento, $monedaId);
        $conceptos = $this->armarConceptos($fila, $vengrav, $venibr, $lineas['subtotal'], $lineas['tasaDominante']);
        $this->validarPie($conceptos, $total);

        $fecha = $this->fechaYmd((string) ($fila->ven_fecha ?? ''));
        $cotizacion = (float) ($fila->ven_cotizacion ?? 0);
        if ($cotizacion <= 0) {
            $cotizacion = 1.0;
        }

        $clienteGraba = clone $cliente;
        $nombre = trim((string) ($fila->ven_nombre_cliente ?? ''));
        if ($nombre !== '') {
            $clienteGraba->nombre = $nombre;
        }
        $documento = trim((string) ($fila->ven_cuit_cli ?? ''));
        if ($documento !== '') {
            $clienteGraba->numerodocumento = $documento;
        }
        $direccion = trim((string) ($fila->ven_direccion_cli ?? ''));
        if ($direccion !== '') {
            $clienteGraba->domicilio = $direccion;
        }

        $codigoEsperado = $tipo.' '.$letra.'-'
            .str_pad((string) $sucursal, (int) config('facturacion.DIGITOS_SUCURSAL'), '0', STR_PAD_LEFT).'-'
            .str_pad((string) $numero, (int) config('facturacion.DIGITOS_COMPROBANTE'), '0', STR_PAD_LEFT);

        $ventaId = DB::transaction(function () use (
            $empresa, $tipotransaccion, $fecha, $clienteGraba, $total, $monedaId, $cotizacion, $letra,
            $puntoventa, $numero, $conceptos, $lineas, $gravado, $exento, $codigoEsperado, $vencae, $tipo, $fila
        ): int {
            $iva = 0.0;
            foreach ($conceptos as $c) {
                if (str_starts_with((string) $c['concepto'], 'Iva ')) {
                    $iva += (float) $c['importe'];
                }
            }

            $ret = $this->facturacionService->grabaFacturaERP(
                $empresa,
                $tipotransaccion->codigo,
                $tipotransaccion,
                $fecha,
                $clienteGraba,
                $total,
                $monedaId,
                $cotizacion,
                'Importado de Anita para nota de crédito',
                $letra,
                $puntoventa,
                $numero,
                null,
                $conceptos,
                [],
                $lineas['items'],
                [],
                [],
                1.0,
                0,
                0,
                [
                    'codigoempresa' => $empresa->codigo ?? 1,
                    'gravado' => $gravado,
                    'iva' => $iva,
                    'total' => $total,
                    'nogravado' => 0,
                    'exento' => $exento,
                ],
                0,
                null,
                null,
                [
                    'omitir_contabilidad' => true,
                    'omitir_sincronizacion_anita' => true,
                    'omitir_stkmov_anita' => true,
                    'omitir_solicitud_arca_cae' => true,
                    'omitir_numera_anita_fin' => true,
                    // La cuenta corriente de la factura se graba en el ERP (la NC después se aplica contra ella).
                    'omitir_movimiento_stock' => true,
                ]
            );
            if (! is_array($ret) || trim((string) ($ret['error'] ?? '')) !== '') {
                throw new RuntimeException(trim((string) ($ret['mensaje'] ?? $ret['error'] ?? 'No se pudo grabar la factura en el ERP.')));
            }
            $ventaId = (int) ($ret['venta_id'] ?? 0);
            if ($ventaId <= 0) {
                throw new RuntimeException('La factura no quedó grabada en el ERP.');
            }

            $venta = Venta::query()->find($ventaId);
            if (! $venta || (string) $venta->codigo !== $codigoEsperado) {
                // El ERP renumeró por colisión: no es la factura de Anita. Se deshace todo.
                throw new RuntimeException(
                    'El ERP asignó el número '.($venta->codigo ?? '?').' en lugar de '.$codigoEsperado.'. No se importó.'
                );
            }

            $cae = $vencae[0] ?? null;
            if ($cae && trim((string) ($cae->venc_nro_cae ?? '')) !== '') {
                $vto = trim((string) ($cae->venc_fecha_vto ?? ''));
                Venta::query()->whereKey($ventaId)->update([
                    'cae' => trim((string) $cae->venc_nro_cae),
                    'fechavencimientocae' => preg_match('/^\d{8}$/', $vto)
                        ? Carbon::createFromFormat('Ymd', $vto)->format('Y-m-d')
                        : null,
                ]);
            }

            return $ventaId;
        });

        Log::info('facturacion.nc.importar_factura_anita', [
            'venta_id' => $ventaId,
            'codigo' => $codigoEsperado,
            'cliente_id' => $clienteId,
            'usuario_id' => Auth::id(),
        ]);

        return ['venta_id' => $ventaId, 'codigo' => $codigoEsperado, 'creada' => true];
    }

    private function resolverPuntoventa(int $sucursal, int $empresaIdFormulario): Puntoventa
    {
        $codigo = str_pad((string) $sucursal, 5, '0', STR_PAD_LEFT);
        $candidatos = Puntoventa::query()->where('codigo', $codigo)->get();
        if ($candidatos->isEmpty()) {
            throw new RuntimeException('No existe en el ERP el punto de venta '.$codigo.'.');
        }

        $asignadas = $this->empresaRepository->traeEmpresasAsignadas();
        if (is_array($asignadas) && count($asignadas) > 0) {
            $candidatos = $candidatos->filter(
                static fn ($pv): bool => in_array((int) $pv->empresa_id, array_map('intval', $asignadas), true)
            );
            if ($candidatos->isEmpty()) {
                throw new RuntimeException('El punto de venta '.$codigo.' pertenece a una empresa que no tiene asignada.');
            }
        }
        if ($empresaIdFormulario > 0) {
            $candidatos = $candidatos->filter(static fn ($pv): bool => (int) $pv->empresa_id === $empresaIdFormulario);
            if ($candidatos->isEmpty()) {
                throw new RuntimeException('La factura pertenece a otra empresa distinta de la elegida en el formulario.');
            }
        }
        if ($candidatos->count() > 1) {
            throw new RuntimeException('El punto de venta '.$codigo.' existe en más de una empresa: elija la empresa en el formulario.');
        }

        return $candidatos->first();
    }

    private function leerCabecera(string $tipo, string $letra, int $sucursal, int $numero, string $clienteAnita): stdClass
    {
        $where = " WHERE ven_cliente = '".addslashes($clienteAnita)."' AND ven_tipo = '".$tipo."' AND ven_letra = '".$letra."'"
            .' AND ven_sucursal = '.$sucursal.' AND ven_nro = '.$numero;
        $base = 'ven_tipo, ven_letra, ven_sucursal, ven_nro, ven_fecha, ven_monto, ven_gravado, ven_impuesto1, ven_exento, '
            .'ven_perc_ing_bruto, ven_percepcion_iva, ven_cod_mon, ven_cotizacion, ven_nombre_cliente, ven_cuit_cli, ven_direccion_cli';
        $extendida = $base.', ven_imp_interno, ven_no_inscripto, ven_perc_no_categ, ven_tot_abasto, ven_logistica';

        try {
            $filas = $this->listar('venta', $extendida, $where, 'ven_nro');
        } catch (RuntimeException $e) {
            // Otras instalaciones de Anita no tienen las columnas de abasto / logística.
            $filas = $this->listar('venta', $base, $where, 'ven_nro');
        }
        if ($filas === []) {
            throw new RuntimeException('No se encontró ese comprobante en Anita para el cliente elegido.');
        }

        return $filas[0];
    }

    /**
     * @param  list<stdClass>  $compaux
     * @return array{items:list<array<string,mixed>>,subtotal:float,tasaDominante:float}
     */
    private function armarLineas(array $compaux, float $objetivoGravado, int $monedaId): array
    {
        $bruto = [];
        $faltantes = [];
        $tasas = [];
        foreach ($compaux as $linea) {
            $skuRaw = trim((string) ($linea->compa_articulo ?? ''));
            if ($skuRaw === '' || strtolower($skuRaw) === 'texto') {
                continue;
            }
            $cantidad = (float) ($linea->compa_cantidad ?? 0);
            $precio = (float) ($linea->compa_precio ?? 0);
            if ($cantidad == 0.0 && $precio == 0.0) {
                continue;
            }
            $sku = ltrim($skuRaw, '0');
            $sku = $sku !== '' ? $sku : '0';
            $articulo = $this->articuloQuery->traeArticuloPorSku($sku)
                ?? $this->articuloQuery->traeArticuloPorSku(str_pad($sku, 13, '0', STR_PAD_LEFT));
            if (! $articulo) {
                $faltantes[] = $sku;
            }
            $impuestoId = (int) ($linea->compa_tipo_iva ?? 0);
            if ($impuestoId <= 0) {
                $impuestoId = 3;
            }
            $tasa = (float) (Impuesto::query()->whereKey($impuestoId)->value('valor') ?? 21);
            $bruto[] = [
                'linea' => $linea,
                'articulo' => $articulo,
                'sku' => $sku,
                'cantidad' => $cantidad,
                'precio' => $precio,
                'dto' => (float) ($linea->compa_dto ?? 0),
                'impuesto_id' => $impuestoId,
                'tasa' => $tasa,
            ];
        }
        if ($faltantes !== []) {
            throw new RuntimeException(
                'Hay artículos de la factura que no existen en el ERP (SKU '.implode(', ', array_unique($faltantes)).'). Cárguelos antes de importar.'
            );
        }
        if ($bruto === []) {
            throw new RuntimeException('La factura de Anita no tiene renglones con artículo.');
        }

        // El indicador compa_incl_imp de Anita no es confiable (hay facturas con "S" cuyo precio es neto).
        // Se decide si el precio es neto o con IVA por cuál de las dos lecturas cierra con el gravado.
        $netoSiPrecioNeto = 0.0;
        $netoSiPrecioConIva = 0.0;
        $subtotal = 0.0;
        foreach ($bruto as $b) {
            $importe = $b['cantidad'] * $b['precio'] * (1 - $b['dto'] / 100);
            $netoSiPrecioNeto += $importe;
            $netoSiPrecioConIva += $importe / (1 + $b['tasa'] / 100);
            $subtotal += $b['cantidad'] * $b['precio'];
        }
        $precioConIva = abs($netoSiPrecioConIva - $objetivoGravado) < abs($netoSiPrecioNeto - $objetivoGravado);
        $netoElegido = $precioConIva ? $netoSiPrecioConIva : $netoSiPrecioNeto;
        if ($objetivoGravado > 0 && abs($netoElegido - $objetivoGravado) / $objetivoGravado > self::TOLERANCIA_RENGLONES) {
            throw new RuntimeException(
                'Los renglones de Anita ('.number_format($netoElegido, 2, ',', '.').') no cierran con el gravado de la factura ('
                .number_format($objetivoGravado, 2, ',', '.').'). Revise el comprobante en Anita.'
            );
        }

        $items = [];
        $tasaPorImpuesto = [];
        foreach ($bruto as $b) {
            $item = [
                'cantidad' => $b['cantidad'],
                'precio' => $b['precio'],
                'descuento' => $b['dto'],
                'descuentointegrado' => '',
                'incluyeimpuesto' => $precioConIva ? '1' : '2',
                'impuesto_id' => $b['impuesto_id'],
                'sku' => $b['sku'],
                'descripcion' => (string) ($b['linea']->compa_desc ?? $b['sku']),
                'detalle' => (string) ($b['linea']->compa_desc ?? $b['sku']),
                'moneda_id' => $monedaId,
                'listaprecio_id' => 1,
                'articulo_id' => (int) $b['articulo']->id,
            ];
            $items[] = $item;
            $tasaPorImpuesto[(string) $b['tasa']] = ($tasaPorImpuesto[(string) $b['tasa']] ?? 0.0)
                + $b['cantidad'] * $b['precio'] * (1 - $b['dto'] / 100);
        }
        arsort($tasaPorImpuesto);
        $tasaDominante = (float) array_key_first($tasaPorImpuesto);

        return ['items' => $items, 'subtotal' => $subtotal, 'tasaDominante' => $tasaDominante];
    }

    /**
     * Pie con los mismos conceptos que arma ImpuestoService para una factura nacida en el ERP.
     *
     * @param  list<stdClass>  $vengrav
     * @param  list<stdClass>  $venibr
     * @return list<array<string,mixed>>
     */
    private function armarConceptos(stdClass $fila, array $vengrav, array $venibr, float $subtotalBruto, float $tasaDominante): array
    {
        $gravadoCab = abs((float) ($fila->ven_gravado ?? 0));
        $ivaCab = abs((float) ($fila->ven_impuesto1 ?? 0));
        $exentoCab = abs((float) ($fila->ven_exento ?? 0));
        $total = abs((float) ($fila->ven_monto ?? 0));

        $filasIva = [];
        $exento = $exentoCab;
        if ($vengrav !== []) {
            $exento = 0.0;
            foreach ($vengrav as $vg) {
                $tasa = (float) ($vg->veng_tasa ?? 0);
                $base = abs((float) ($vg->veng_gravado ?? 0));
                $imp = abs((float) ($vg->veng_impuesto ?? 0));
                if ($tasa <= 0) {
                    $exento += $base;

                    continue;
                }
                $filasIva[] = ['tasa' => $tasa, 'gravado' => $base, 'iva' => $imp];
            }
        } elseif ($gravadoCab > 0 || $ivaCab > 0) {
            $tasa = $gravadoCab > 0 ? $this->tasaMaestraMasCercana($ivaCab / $gravadoCab * 100, $tasaDominante) : $tasaDominante;
            $filasIva[] = ['tasa' => $tasa, 'gravado' => $gravadoCab, 'iva' => $ivaCab];
        }

        $conceptos = [];
        $sumaGravado = 0.0;
        foreach ($filasIva as $r) {
            $sumaGravado += $r['gravado'];
        }
        $netoTotal = $sumaGravado + $exento;
        if ($subtotalBruto > 0) {
            $conceptos[] = $this->concepto('Subtotal', 0, $subtotalBruto);
            $descuento = $netoTotal - $subtotalBruto;
            if ($descuento < -0.005) {
                $conceptos[] = $this->concepto('Descuento', 0, round($descuento, 2));
            }
        }
        foreach ($filasIva as $r) {
            $impuestoId = $this->impuestoIdPorTasa($r['tasa']);
            $conceptos[] = $this->concepto('Gravado al '.number_format($r['tasa'], 3, '.', '').'%', $r['tasa'], $r['gravado'], 0.0, $impuestoId);
            $conceptos[] = $this->concepto('Iva '.(float) $r['tasa'].'%', $r['tasa'], $r['iva'], $r['gravado'], $impuestoId);
        }
        if ($exento > 0.004) {
            $conceptos[] = $this->concepto('Exento', 0, $exento, 0.0, 1);
        }

        $percIva = abs((float) ($fila->ven_percepcion_iva ?? 0));
        if ($percIva > 0.004) {
            $tasaPiva = $sumaGravado > 0 ? $this->tasaPercepcionIva($percIva / $sumaGravado * 100) : 0.0;
            $conceptos[] = $this->concepto('Percepcion IVA '.(float) $tasaPiva.'%', $tasaPiva, $percIva, $sumaGravado);
        }

        $baseIibb = $sumaGravado > 0 ? $sumaGravado : $netoTotal;
        $sumaIibb = 0.0;
        foreach ($venibr as $ibr) {
            $importe = abs((float) ($ibr->veni_importe ?? 0));
            if ($importe < 0.004) {
                continue;
            }
            $zona = (int) ($ibr->veni_provincia ?? 0);
            $provinciaId = ClienteAnitaZonamultSupport::provinciaIdDesdeCodigoZonamult($zona);
            $jurisdiccion = ClienteAnitaZonamultSupport::jurisdiccionDesdeCodigoZonamult($zona);
            if ($provinciaId === null) {
                throw new RuntimeException('No se pudo ubicar la provincia de la percepción IIBB (código Anita '.$zona.').');
            }
            $nombreProvincia = (string) (Provincia::query()->whereKey($provinciaId)->value('nombre') ?? 'IIBB');
            $tasa = (float) ($ibr->veni_porcentaje ?? 0);
            $c = $this->concepto('Perc. '.$nombreProvincia.' '.(float) $tasa.'%', $tasa, $importe, $baseIibb);
            $c['provincia_id'] = $provinciaId;
            if ($jurisdiccion > 0) {
                $c['jurisdiccion'] = (string) $jurisdiccion;
            }
            $conceptos[] = $c;
            $sumaIibb += $importe;
        }
        $percIibbCab = abs((float) ($fila->ven_perc_ing_bruto ?? 0));
        if ($venibr === [] && $percIibbCab > 0.004) {
            throw new RuntimeException(
                'La factura tiene percepción IIBB ('.number_format($percIibbCab, 2, ',', '.').') pero Anita no informa la provincia (venibr).'
            );
        }

        $interno = abs((float) ($fila->ven_imp_interno ?? 0));
        if ($interno > 0.004) {
            $conceptos[] = $this->concepto('Impuesto Interno', 0, $interno);
        }
        $noInscripto = abs((float) ($fila->ven_no_inscripto ?? 0));
        if ($noInscripto > 0.004) {
            $conceptos[] = $this->concepto('IVA No inscripto', 0, $noInscripto, $sumaGravado);
        }

        $conceptos[] = $this->concepto('Total', 0, $total);

        return $conceptos;
    }

    /**
     * @param  list<array<string,mixed>>  $conceptos
     */
    private function validarPie(array $conceptos, float $totalAnita): void
    {
        $suma = 0.0;
        foreach ($conceptos as $c) {
            $nombre = (string) $c['concepto'];
            if ($nombre === 'Subtotal' || $nombre === 'Total' || str_starts_with($nombre, 'Descuento')) {
                continue;
            }
            $suma += (float) $c['importe'];
        }
        if (abs($suma - $totalAnita) > self::TOLERANCIA_TOTAL) {
            throw new RuntimeException(
                'No se pudo reconstruir el pie de la factura desde Anita: los conceptos suman '
                .number_format($suma, 2, ',', '.').' y el total es '.number_format($totalAnita, 2, ',', '.')
                .'. Puede tener logística, abasto u otros conceptos que esta importación no cubre.'
            );
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function concepto(string $nombre, float|int $tasa, float $importe, float $base = 0.0, ?int $impuestoId = null): array
    {
        $c = [
            'concepto' => $nombre,
            'baseimponible' => round($base, 2),
            'tasa' => (float) $tasa,
            'importe' => round($importe, 2),
        ];
        if ($impuestoId !== null) {
            $c['impuesto_id'] = $impuestoId;
        }

        return $c;
    }

    private function impuestoIdPorTasa(float $tasa): int
    {
        if ($tasa <= 0) {
            return 1;
        }
        $id = (int) (Impuesto::query()->where('valor', $tasa)->orderBy('id')->value('id') ?? 0);

        return $id > 0 ? $id : 3;
    }

    /** Tasa de la tabla de impuestos más cercana al IVA/gravado de la cabecera; si ninguna está a 0,1 puntos, la del renglón. */
    private function tasaMaestraMasCercana(float $ratio, float $tasaRenglon): float
    {
        $mejor = null;
        $mejorDif = 0.1;
        foreach (Impuesto::query()->where('valor', '>', 0)->pluck('valor') as $valor) {
            $dif = abs((float) $valor - $ratio);
            if ($dif <= $mejorDif) {
                $mejorDif = $dif;
                $mejor = (float) $valor;
            }
        }

        return $mejor ?? $tasaRenglon;
    }

    /** Percepción IVA RG 5329: 3 % o 1,5 %; otro valor se deja como viene, a dos decimales. */
    private function tasaPercepcionIva(float $ratio): float
    {
        foreach ([3.0, 1.5] as $tasa) {
            if (abs($ratio - $tasa) <= 0.06) {
                return $tasa;
            }
        }

        return round($ratio, 2);
    }

    private function fechaYmd(string $valor): string
    {
        $n = preg_replace('/\D+/', '', $valor) ?? '';
        if (strlen($n) !== 8) {
            throw new RuntimeException('La fecha de la factura en Anita no es válida ('.$valor.').');
        }

        return Carbon::createFromFormat('Ymd', $n)->format('Y-m-d');
    }

    private function whereClave(string $prefijo, string $campoNro, string $tipo, string $letra, int $sucursal, int $numero): string
    {
        return ' WHERE '.$prefijo."_tipo='".$tipo."' AND ".$prefijo."_letra='".$letra."' AND ".$prefijo.'_sucursal='.$sucursal
            .' AND '.$campoNro.'='.$numero.' ';
    }

    /**
     * @return list<stdClass>
     */
    private function listar(string $tabla, string $campos, string $where, string $orderBy): array
    {
        $raw = $this->api->apiCall([
            'acc' => 'list',
            'tabla' => $tabla,
            'sistema' => 'ventas',
            'campos' => $campos,
            'whereArmado' => $where,
            'orderBy' => $orderBy,
        ]);
        $texto = is_string($raw) ? $raw : json_encode($raw);
        $error = ApiAnita::extraerMensajeError($texto);
        if ($error !== null) {
            throw new RuntimeException('Anita ('.$tabla.'): '.$error);
        }
        $filas = json_decode((string) $texto);

        return is_array($filas) ? array_values($filas) : [];
    }
}
