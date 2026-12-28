<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\ApiAnita;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\Remito;
use App\Models\Ventas\Venta;
use App\Services\Ventas\FacturacionService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\PedidoFacturaAnitaArchivosSupport;
use App\Support\Ventas\VillafrancaFacturacionSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * El Bierzo, reparto 101: emite la FAC Villafranca que faltó cuando el REM Bierzo ya quedó
 * grabado y su número ya se reservó en Anita (pendmae del REM lo referencia).
 * Sin --ejecutar solo valida y calcula.
 */
class VentasEmitirFacturaReparto101PendienteCommand extends Command
{
    protected $signature = 'ventas:emitir-factura-reparto101-pendiente
                            {pedido_id : Id del pedido reparto 101}
                            {--tipotransaccion= : Id del tipo de transacción de la factura}
                            {--puntoventa= : Id del PV elegido en pantalla (da la actividad ARCA, como la UI)}
                            {--bultos= : Bultos (default: suma de cajas pesadas, truncada como en pantalla)}
                            {--ejecutar : Graba la FAC Villafranca (sin esto, dry-run)}';

    protected $description = 'El Bierzo: emite la FAC Villafranca faltante de un pedido reparto 101 con el número ya reservado (dry-run por defecto)';

    public function handle(FacturacionService $facturacionService): int
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            $this->error('Solo El Bierzo.');

            return self::FAILURE;
        }

        $tipotransaccionId = (int) $this->option('tipotransaccion');
        if ($tipotransaccionId <= 0) {
            $this->error('Indicar --tipotransaccion (id del tipo de la factura).');

            return self::FAILURE;
        }

        $pedido = Pedido::find((int) $this->argument('pedido_id'));
        if (! $pedido) {
            $this->error('Pedido inexistente.');

            return self::FAILURE;
        }
        if (! VillafrancaFacturacionSupport::esReparto101($pedido)) {
            $this->error('El pedido no es reparto 101.');

            return self::FAILURE;
        }
        if (strtoupper((string) $pedido->estado) !== 'P') {
            $this->error("El pedido está en estado {$pedido->estado} / {$pedido->estadopedido}: no se sigue.");

            return self::FAILURE;
        }

        $pv101 = VillafrancaFacturacionSupport::idPuntoVentaReparto101();
        $ventasPedido = Venta::query()->where('pedido_id', $pedido->id)->get(['id', 'codigo']);
        if ($ventasPedido->isNotEmpty()) {
            $this->error('El pedido ya tiene facturas: '.$ventasPedido->pluck('codigo')->implode(', '));

            return self::FAILURE;
        }

        $remitos = Remito::query()
            ->where('pedido_id', $pedido->id)
            ->whereNull('venta_id')
            ->get(['id', 'codigo', 'numero', 'fecha', 'puntoventa_id', 'estado', 'cliente_id']);
        if ($remitos->count() !== 1) {
            $this->error('Se esperaba un solo REM del pedido sin factura; hay '.$remitos->count().'.');

            return self::FAILURE;
        }
        $remito = $remitos->first();
        $puntoventaRemito = DB::table('puntoventa')->where('id', $remito->puntoventa_id)->first(['id', 'codigo']);
        $this->info("Pedido {$pedido->codigo} (id {$pedido->id}) · REM {$remito->codigo} (id {$remito->id}) · fecha {$remito->fecha}");

        $ref = $this->referenciaPendmae((int) ($puntoventaRemito->codigo ?? 0), (int) $remito->numero);
        if ($ref === null) {
            $this->error('No se encontró el REM en pendmae de Anita.');

            return self::FAILURE;
        }
        $tipoRef = trim((string) $ref->penm_ref_tipo);
        $letraRef = trim((string) $ref->penm_ref_letra);
        $sucursalRef = (int) $ref->penm_ref_sucursal;
        $numero = (int) $ref->penm_ref_nro;
        $this->line("pendmae REM {$remito->numero}: ref {$tipoRef} {$letraRef} {$sucursalRef}-{$numero}");
        if ($tipoRef !== 'FAC' || $numero <= 0
            || $sucursalRef !== (int) VillafrancaFacturacionSupport::sucursalNumeradorPropio()) {
            $this->error('La referencia del pendmae no es una FAC Villafranca sucursal 1.');

            return self::FAILURE;
        }

        $ultimo = $this->ultimoNumeroVillafranca($tipoRef, $letraRef, $sucursalRef);
        $this->line('Numerador Villafranca '.$tipoRef.' '.$letraRef.' '.$sucursalRef.': '.($ultimo ?? '?'));
        if ($ultimo === null || $ultimo < $numero) {
            $this->error('El número del pendmae no está reservado en el numerador de Villafranca.');

            return self::FAILURE;
        }
        if ($this->existeVentaVillafranca($tipoRef, $letraRef, $sucursalRef, $numero)) {
            $this->error("Ya existe en Anita Villafranca {$tipoRef} {$letraRef} {$sucursalRef}-{$numero}.");

            return self::FAILURE;
        }
        $ocupadoErp = Venta::query()
            ->where('puntoventa_id', $pv101)
            ->where('tipotransaccion_id', $tipotransaccionId)
            ->where('numerocomprobante', $numero)
            ->value('codigo');
        if ($ocupadoErp) {
            $this->error("Ya existe en el ERP {$ocupadoErp}.");

            return self::FAILURE;
        }

        $data = $this->payload($pedido, $remito, $tipotransaccionId, $pv101);
        if ($data === null) {
            $this->error('El pedido no tiene ítems pesados.');

            return self::FAILURE;
        }
        if ((int) $data['actividad_arca_id'] <= 0) {
            $this->error('Sin actividad ARCA: indicar --puntoventa con el PV elegido en pantalla.');

            return self::FAILURE;
        }

        if ((int) $pedido->usuario_id > 0) {
            Auth::onceUsingId((int) $pedido->usuario_id);
        }

        $preview = $facturacionService->facturaVillafrancaReparto101ConNumeroReservado($data, $numero, true);
        if (! empty($preview['error'])) {
            $this->error('Cálculo: '.trim(($preview['error'] ?? '').' '.($preview['mensaje'] ?? '')));

            return self::FAILURE;
        }

        $this->newLine();
        $this->info("FAC a emitir: {$tipoRef} {$letraRef}-".str_pad((string) $sucursalRef, 5, '0', STR_PAD_LEFT).'-'.str_pad((string) $numero, 8, '0', STR_PAD_LEFT)
            .' · bultos '.$data['cantidadbulto'].' · actividad ARCA '.$data['actividad_arca_id'].' · plan '.json_encode($preview['plan'] ?? null));
        $this->mostrarRenglones($preview['datosfactura'] ?? []);
        $this->mostrarConceptos($preview['conceptostotales'] ?? []);

        if (! $this->option('ejecutar')) {
            $this->warn('Dry-run: no se grabó nada. Para emitir: --ejecutar');

            return self::SUCCESS;
        }

        $resultado = $facturacionService->facturaVillafrancaReparto101ConNumeroReservado($data, $numero, false);
        $primero = is_array($resultado[0] ?? null) ? $resultado[0] : $resultado;
        if (! empty($primero['error'])) {
            $this->error('Emisión: '.trim(($primero['error'] ?? '').' '.($primero['mensaje'] ?? '')));

            return self::FAILURE;
        }

        $nueva = Venta::query()->where('pedido_id', $pedido->id)->latest('id')->first(['id', 'codigo', 'total']);
        $pedido->refresh();
        $this->info('Emitida: '.($nueva ? "{$nueva->codigo} (venta {$nueva->id}) total {$nueva->total}" : 'sin venta grabada')
            ." · pedido {$pedido->estadopedido}");

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function payload(Pedido $pedido, Remito $remito, int $tipotransaccionId, int $pv101): ?array
    {
        $pesados = DB::table('pedido_articulo')
            ->where('pedido_id', $pedido->id)
            ->where('pesada', '>', 0)
            ->orderBy('numeroitem')
            ->get(['id', 'caja']);
        if ($pesados->isEmpty()) {
            return null;
        }

        $bultos = $this->option('bultos') !== null
            ? (int) $this->option('bultos')
            : (int) floor((float) $pesados->sum('caja'));

        return [
            'pedido_articulo_ids' => $pesados->pluck('id')->map(fn ($v) => (int) $v)->all(),
            'cliente_id' => (int) $pedido->cliente_id,
            'pedido_id' => (int) $pedido->id,
            'ordentrabajo_id' => null,
            'tipotransaccion_id' => $tipotransaccionId,
            'puntoventa_id' => $pv101,
            'fechafactura' => substr((string) $remito->fecha, 0, 10),
            'descuentopie' => (float) ($pedido->descuento ?? 0),
            'descuentoimportepie' => 0,
            'descuentolinea' => '',
            'leyendafactura' => trim((string) ($pedido->leyenda ?? '')),
            'cantidadbulto' => $bultos,
            'puntoventaremito_id' => (int) $remito->puntoventa_id,
            'formapago_id' => null,
            'incoterm_id' => null,
            'mercaderia' => null,
            'leyendaexportacion' => null,
            'actividad_arca_id' => (int) (DB::table('puntoventa')
                ->where('id', (int) ($this->option('puntoventa') ?: $pv101))
                ->value('actividad_arca_id') ?? 0),
            'cliente_entrega_id' => $pedido->cliente_entrega_id,
            'lugarentrega' => $pedido->lugarentrega,
        ];
    }

    private function referenciaPendmae(int $sucursal, int $numero): ?object
    {
        $raw = (new ApiAnita())->apiCall([
            'acc' => 'list',
            'tabla' => 'pendmae',
            'campos' => 'penm_tipo,penm_letra,penm_sucursal,penm_nro,penm_ref_tipo,penm_ref_letra,penm_ref_sucursal,penm_ref_nro',
            'whereArmado' => " WHERE penm_tipo='REM' AND penm_letra='R' AND penm_sucursal=".$sucursal.' AND penm_nro='.$numero,
        ]);

        return ApiAnita::primeraFilaLista((string) $raw);
    }

    private function ultimoNumeroVillafranca(string $tipo, string $letra, int $sucursal): ?int
    {
        $raw = (new ApiAnita())->apiCall([
            'acc' => 'customSql',
            'path_sistema' => PedidoFacturaAnitaArchivosSupport::PATH_VILLAFRANCA,
            'campos' => 'compe_numero,num_ult_numero',
            'customSql' => "SELECT c.compe_numero, n.num_ult_numero FROM compemis c, numerador n WHERE c.compe_tipo='"
                .str_replace("'", "''", $tipo)."' AND c.compe_letra='".str_replace("'", "''", $letra)
                ."' AND c.compe_sucursal=".$sucursal.' AND n.num_clave = c.compe_numero',
        ]);
        $fila = ApiAnita::primeraFilaLista((string) $raw);

        return $fila !== null && isset($fila->num_ult_numero) ? (int) $fila->num_ult_numero : null;
    }

    private function existeVentaVillafranca(string $tipo, string $letra, int $sucursal, int $numero): bool
    {
        $raw = (new ApiAnita())->apiCall([
            'acc' => 'list',
            'tabla' => 'venta',
            'path_sistema' => PedidoFacturaAnitaArchivosSupport::PATH_VILLAFRANCA,
            'campos' => 'ven_tipo,ven_letra,ven_sucursal,ven_nro',
            'whereArmado' => " WHERE ven_tipo='".str_replace("'", "''", $tipo)."' AND ven_letra='"
                .str_replace("'", "''", $letra)."' AND ven_sucursal=".$sucursal.' AND ven_nro='.$numero,
        ]);

        return ApiAnita::primeraFilaLista((string) $raw) !== null;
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
                $i['pieza'] ?? '',
                $i['caja'] ?? '',
                $i['precio'] ?? '',
                $i['descuento'] ?? '',
            ];
        }
        if ($filas !== []) {
            $this->table(['Art.', 'Descripción', 'Kilos', 'Pieza', 'Caja', 'Precio', 'Dto'], $filas);
        }
    }
}
