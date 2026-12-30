<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Ventas\Venta;
use App\Services\Ventas\FacturacionService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * El Bierzo: emite la pata Villafranca que faltó en una factura de mostrador dividida
 * (la pata Bierzo quedó grabada y la segunda cortó). Una venta por corrida.
 * Sin --ejecutar solo calcula: control de la pata Bierzo contra lo grabado + preview Villafranca.
 */
class VentasEmitirDivisionVillafrancaPendienteCommand extends Command
{
    protected $signature = 'ventas:emitir-division-villafranca-pendiente
                            {venta_id : Id de la venta Bierzo ya emitida}
                            {--ejecutar : Graba la pata Villafranca (sin esto, dry-run)}';

    protected $description = 'El Bierzo: emite la pata Villafranca faltante de una factura de mostrador dividida (dry-run por defecto)';

    public function handle(FacturacionService $facturacionService): int
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            $this->error('Solo El Bierzo.');

            return self::FAILURE;
        }

        $origen = Venta::find((int) $this->argument('venta_id'));
        if (! $origen) {
            $this->error('Venta inexistente.');

            return self::FAILURE;
        }

        $pvDivision = (int) config('facturacion.PUNTOVENTA_DIVISION_ID');
        if ((int) $origen->puntoventa_id === $pvDivision || (int) ($origen->venta_origen_id ?? 0) > 0) {
            $this->error('La venta indicada ya es una pata Villafranca.');

            return self::FAILURE;
        }

        $yaDividida = Venta::query()->where('venta_origen_id', $origen->id)->get(['id', 'codigo']);
        $mismoNumero = Venta::query()
            ->where('puntoventa_id', $pvDivision)
            ->where('tipotransaccion_id', $origen->tipotransaccion_id)
            ->where('numerocomprobante', $origen->numerocomprobante)
            ->get(['id', 'codigo']);
        if ($yaDividida->isNotEmpty() || $mismoNumero->isNotEmpty()) {
            $this->error('Ya existe la pata Villafranca: '.$yaDividida->merge($mismoNumero)->pluck('codigo')->unique()->implode(', '));

            return self::FAILURE;
        }

        $data = self::payloadDesdeVenta($origen);
        if ($data === null) {
            $this->error('La venta no tiene renglones en venta_emision.');

            return self::FAILURE;
        }

        if ((int) $origen->usuario_id > 0) {
            Auth::onceUsingId((int) $origen->usuario_id);
        }

        $this->info("Origen: {$origen->codigo} (venta {$origen->id}) · {$origen->nombre} · total grabado ".number_format((float) $origen->total, 2, ',', '.'));

        $controlBierzo = $facturacionService->pataDivisionMostradorDesdeFactura($origen, $data, false, true);
        if (! empty($controlBierzo['error'])) {
            $this->error('Control pata Bierzo: '.$this->mensaje($controlBierzo));

            return self::FAILURE;
        }
        $this->line('Plan división: '.json_encode($controlBierzo['plan'] ?? null));
        $totalRecalculado = (float) ($controlBierzo['totalcomprobante'] ?? 0);
        $this->line('Control Bierzo recalculado: '.number_format($totalRecalculado, 2, ',', '.').' vs grabado '.number_format((float) $origen->total, 2, ',', '.'));
        if (abs($totalRecalculado - (float) $origen->total) > 0.05) {
            $this->error('El payload reconstruido no reproduce la factura Bierzo: no se sigue.');
            $this->mostrarConceptos($controlBierzo['conceptostotales'] ?? []);

            return self::FAILURE;
        }

        $preview = $facturacionService->pataDivisionMostradorDesdeFactura($origen, $data, true, true);
        if (! empty($preview['error'])) {
            $this->error('Preview Villafranca: '.$this->mensaje($preview));

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Pata Villafranca a emitir: FAC '.DB::table('puntoventa')->where('id', $pvDivision)->value('codigo').'-'.str_pad((string) $origen->numerocomprobante, 8, '0', STR_PAD_LEFT));
        $this->mostrarRenglones($preview['datosfactura'] ?? []);
        $this->mostrarConceptos($preview['conceptostotales'] ?? []);

        if (! $this->option('ejecutar')) {
            $this->warn('Dry-run: no se grabó nada. Para emitir: --ejecutar');

            return self::SUCCESS;
        }

        $resultado = $facturacionService->pataDivisionMostradorDesdeFactura($origen, $data, true, false);
        if (! empty($resultado['error'])) {
            $this->error('Emisión: '.$this->mensaje($resultado));

            return self::FAILURE;
        }

        $nueva = Venta::query()->where('venta_origen_id', $origen->id)->latest('id')->first(['id', 'codigo', 'total']);
        $this->info('Emitida: '.($nueva ? "{$nueva->codigo} (venta {$nueva->id}) total {$nueva->total}" : json_encode(array_intersect_key($resultado, array_flip(['venta_id', 'codigo', 'numero'])))));

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function payloadDesdeVenta(Venta $venta): ?array
    {
        $items = DB::table('venta_emision')->where('venta_id', $venta->id)->orderBy('numeroitem')->get();
        if ($items->isEmpty()) {
            return null;
        }

        $articulos = DB::table('articulo')->whereIn('id', $items->pluck('articulo_id')->filter())->get(['id', 'sku'])->keyBy('id');

        return [
            'cliente_id' => (int) $venta->cliente_id,
            'tipotransaccion_id' => (int) $venta->tipotransaccion_id,
            'puntoventa_id' => (int) $venta->puntoventa_id,
            'moneda_id' => (int) $venta->moneda_id,
            'cotizacion' => $venta->cotizacion,
            'fecha' => (string) $venta->fecha,
            'fechafactura' => (string) $venta->fecha,
            'actividad_arca_id' => (int) $venta->actividad_arca_id,
            'condicionventa_id' => (int) $venta->condicionventa_id,
            'vendedor_id' => (int) $venta->vendedor_id,
            'transporte_id' => (int) $venta->transporte_id,
            'deposito_id' => (int) ($items->first()->deposito_id ?? 0),
            'leyendafactura' => trim((string) $venta->leyenda),
            'cantidadbulto' => (int) ($venta->cantidadbulto ?: 1),
            'descuentopie' => (float) $venta->descuento,
            'descuentoimportepie' => 0,
            'descuentolinea' => '',
            '_descuentos_linea_item' => 1,
            '_sin_guardar_preferencia' => 1,
            'sircip_circuito' => true,
            'articulo_ids' => $items->pluck('articulo_id')->map(fn ($v) => (int) $v)->all(),
            'codigoarticulos' => $items->map(fn ($i) => (string) ($articulos[$i->articulo_id]->sku ?? ''))->all(),
            'descripcionarticulos' => $items->pluck('detalle')->all(),
            'cantidades' => $items->pluck('cantidad')->map(fn ($v) => (float) $v)->all(),
            'piezas' => $items->pluck('pieza')->map(fn ($v) => (float) $v)->all(),
            'cajas' => $items->pluck('caja')->map(fn ($v) => (float) $v)->all(),
            'precios' => $items->pluck('precio')->map(fn ($v) => (float) $v)->all(),
            'descuentos' => $items->pluck('descuento')->map(fn ($v) => (float) $v)->all(),
            'impuesto_ids' => $items->pluck('impuesto_id')->map(fn ($v) => (int) $v)->all(),
            'incluyeimpuestos' => $items->pluck('incluyeimpuesto')->map(fn ($v) => (string) $v)->all(),
        ];
    }

    private function mostrarConceptos(array $conceptos): void
    {
        $this->table(['Concepto', 'Importe'], array_map(
            fn ($c) => [(string) ($c['concepto'] ?? ''), number_format((float) ($c['importe'] ?? 0), 2, ',', '.')],
            $conceptos
        ));
    }

    private function mostrarRenglones(array $items): void
    {
        $filas = [];
        foreach ($items as $i) {
            $i = (array) $i;
            $filas[] = [
                $i['articulo_id'] ?? '',
                mb_substr((string) ($i['descripcion'] ?? $i['detalle'] ?? ''), 0, 32),
                $i['cantidad'] ?? '',
                $i['precio'] ?? '',
                $i['descuento'] ?? '',
                $i['impuesto_id'] ?? '',
            ];
        }
        if ($filas !== []) {
            $this->table(['Art.', 'Descripción', 'Cant.', 'Precio', 'Dto', 'Imp.'], $filas);
        }
    }

    private function mensaje(array $r): string
    {
        return trim(($r['error'] ?? '').' '.($r['mensaje'] ?? ''));
    }
}
