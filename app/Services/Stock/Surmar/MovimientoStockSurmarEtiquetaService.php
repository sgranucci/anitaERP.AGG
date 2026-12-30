<?php

namespace App\Services\Stock\Surmar;

use App\Models\Stock\Articulo;
use App\Models\Stock\Articulo_Movimiento;
use App\Models\Stock\CertificadoSenasaSurmar;
use App\Models\Stock\MovimientoStock;
use App\Models\Stock\Stock_Etiqueta;
use App\Models\Stock\Tipotransaccion_Stock;
use App\Models\Stock\Transferencia_Mercaderia;
use App\Services\Stock\Articulo_MovimientoService;
use App\Support\Stock\Surmar\SurmarEtiquetaFechaVtoSupport;
use App\Support\Stock\Surmar\SurmarEtiquetaLookupSupport;
use App\Support\Stock\Surmar\SurmarUnidadmedidaSeparaSupport;
use App\Support\Stock\SurmarEtiquetaZplSupport;
use App\Support\Stock\SurmarSupport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Piqueo Surmar en movimientos AP/DES/TRA (espejo a-stkmov.c: tapcom→apcom + etiqueta hija).
 */
class MovimientoStockSurmarEtiquetaService
{
    /** @var list<string> */
    public const TIPOS_CON_PIQUEO = ['AP', 'DES', 'TRA'];

    public function __construct(
        private readonly Articulo_MovimientoService $articuloMovimientoService,
    ) {}

    public function tipoRequierePiqueo(?Tipotransaccion_Stock $tipo): bool
    {
        if ($tipo === null) {
            return false;
        }
        $abrev = strtoupper(trim((string) ($tipo->abreviatura ?? '')));

        return in_array($abrev, self::TIPOS_CON_PIQUEO, true);
    }

    public function debeProcesar(int $empresaId, ?Tipotransaccion_Stock $tipo): bool
    {
        return SurmarSupport::esEmpresaSurmar($empresaId) && $this->tipoRequierePiqueo($tipo);
    }

    /**
     * @return array<string, mixed>
     */
    public function resolverEscaneo(string $raw, ?int $empresaId = null): array
    {
        // AP, DES y TRA pueden releer la misma etiqueta. Solo se rechaza ANULADA.
        $resuelto = SurmarEtiquetaLookupSupport::resolver($raw, $empresaId, false);
        $eti = $resuelto['etiqueta'];
        if (! $this->etiquetaUsableEnMovimiento($eti)) {
            throw ValidationException::withMessages([
                'etiqueta' => 'Etiqueta #'.$eti->id.' no se puede usar ('.$eti->estado.').',
            ]);
        }

        return $resuelto['payload'];
    }

    public function zplParaEtiqueta(int $etiquetaId): string
    {
        $eti = Stock_Etiqueta::query()
            ->with(['articulos', 'unidadesmedida', 'separaUnidadmedida'])
            ->where('empresa_id', SurmarSupport::EMPRESA_ID)
            ->whereKey($etiquetaId)
            ->firstOrFail();

        return SurmarEtiquetaZplSupport::generar([
            'id' => (int) $eti->id,
            'codigo_articulo' => (string) ($eti->articulos->sku ?? ''),
            'descripcion' => (string) ($eti->descripcion_snapshot ?: ($eti->articulos->descripcion ?? '')),
            'peso_bruto' => (float) $eti->peso_bruto,
            'peso_neto' => (float) $eti->peso_neto,
            'cant_pieza' => (float) $eti->cant_pieza,
            'umd_separa' => (string) (
                \App\Support\Stock\Surmar\SurmarUnidadmedidaSeparaSupport::abreviatura((int) ($eti->separa_unidadmedida_id ?? 0))
            ),
            'cant_unid_separa' => (int) ($eti->cant_unid_separa ?? 1),
            'nro_apertura' => (int) ($eti->anita_nro_apertura ?? 1),
            'lote' => (string) ($eti->lote_proveedor ?? ''),
            'fecha' => optional($eti->fecha_emision)->format('d/m/Y'),
            'fecha_vto' => optional($eti->fecha_vto)->format('d/m/Y'),
            'anita_nro_interno' => $eti->anita_nro_interno ? (int) $eti->anita_nro_interno : null,
            'anita_nro_apertura' => $eti->anita_nro_apertura ? (int) $eti->anita_nro_apertura : null,
            'anita_tipo' => $eti->anita_tipo ? (string) $eti->anita_tipo : null,
            'anita_orden' => $eti->anita_orden ? (int) $eti->anita_orden : null,
            'origen_tipo' => $eti->origen_tipo ? (string) $eti->origen_tipo : null,
        ]);
    }

    /**
     * @param  list<int>  $etiquetaIds
     * @return list<array{id:int,zpl:string}>
     */
    public function zplsParaIds(array $etiquetaIds): array
    {
        $out = [];
        foreach ($etiquetaIds as $id) {
            $id = (int) $id;
            if ($id <= 0) {
                continue;
            }
            $out[] = ['id' => $id, 'zpl' => $this->zplParaEtiqueta($id)];
        }

        return $out;
    }

    /**
     * Revierte piqueo Surmar de uno o más movimientos: reactiva etiquetas consumidas,
     * anula hijas generadas y borra consumos/movimientos de etiqueta.
     * Falla si alguna hija ya fue consumida o figura en un certificado SENASA no anulado.
     * Con $diferirControlHijas (solo edición AP) ese control lo hace sincronizarHijasApEnUpdate()
     * etiqueta por etiqueta, para poder agregar renglones a un AP con hijas ya usadas.
     *
     * @param  list<int>  $movimientoIds
     * @return array{reactivadas:int, hijas_anuladas:int, consumos_borrados:int}
     */
    public function revertirEtiquetasPorMovimientos(array $movimientoIds, bool $anularHijas = true, bool $diferirControlHijas = false): array
    {
        $stats = ['reactivadas' => 0, 'hijas_anuladas' => 0, 'consumos_borrados' => 0];
        // AGG / no-Bierzo: no tocar tablas Surmar (id 3 = Rebisco; stock_etiqueta puede no existir).
        if (! SurmarSupport::esEmpresaSurmar(SurmarSupport::EMPRESA_ID)) {
            return $stats;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $movimientoIds), fn (int $id) => $id > 0)));
        if ($ids === []) {
            return $stats;
        }

        $hijas = Stock_Etiqueta::query()
            ->where('empresa_id', SurmarSupport::EMPRESA_ID)
            ->whereIn('origen_id', $ids)
            ->whereIn('origen_tipo', [SurmarSupport::ORIGEN_AP, SurmarSupport::ORIGEN_DES, SurmarSupport::ORIGEN_TRA])
            ->lockForUpdate()
            ->get();

        if ($hijas->isNotEmpty() && ($anularHijas || ! $diferirControlHijas)) {
            $hijaIds = $hijas->pluck('id')->map(fn ($v) => (int) $v)->all();
            $consumidas = $hijas->filter(fn (Stock_Etiqueta $e) => $e->estado === SurmarSupport::ESTADO_CONSUMIDA);
            if ($consumidas->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'etiquetas' => 'No se puede anular/revertir: etiqueta(s) hija ya consumida(s): #'
                        .$consumidas->pluck('id')->implode(', #').'.',
                ]);
            }
            $otrosConsumos = DB::table('stock_etiqueta_consumo')
                ->whereIn('etiqueta_id', $hijaIds)
                ->whereNotIn('movimientostock_id', $ids)
                ->pluck('etiqueta_id');
            if ($otrosConsumos->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'etiquetas' => 'No se puede anular/revertir: etiqueta(s) hija con consumo en otro movimiento: #'
                        .$otrosConsumos->unique()->implode(', #').'.',
                ]);
            }
            $enCert = DB::table('certificado_senasa_surmar_etiqueta as ce')
                ->join('certificado_senasa_surmar as c', 'c.id', '=', 'ce.certificado_senasa_surmar_id')
                ->whereIn('ce.etiqueta_id', $hijaIds)
                ->where('c.estado', '!=', CertificadoSenasaSurmar::ESTADO_ANULADO)
                ->pluck('ce.etiqueta_id');
            if ($enCert->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'etiquetas' => 'No se puede anular/revertir: etiqueta(s) hija en certificado SENASA activo: #'
                        .$enCert->unique()->implode(', #').'.',
                ]);
            }
        }

        $amIds = Articulo_Movimiento::query()
            ->whereIn('movimientostock_id', $ids)
            ->pluck('id')
            ->map(fn ($v) => (int) $v)
            ->all();

        $consumos = DB::table('stock_etiqueta_consumo')
            ->whereIn('movimientostock_id', $ids)
            ->get();
        $etiquetaConsumidaIds = $consumos->pluck('etiqueta_id')->map(fn ($v) => (int) $v)->unique()->values()->all();

        if ($amIds !== []) {
            DB::table('stock_etiqueta_movimiento')->whereIn('articulo_movimiento_id', $amIds)->delete();
        }

        if ($consumos->isNotEmpty()) {
            DB::table('stock_etiqueta_consumo')->whereIn('movimientostock_id', $ids)->delete();
            $stats['consumos_borrados'] = $consumos->count();
        }

        if ($etiquetaConsumidaIds !== []) {
            $stats['reactivadas'] = $this->sincronizarEstadoTrasConsumos($etiquetaConsumidaIds);
        }

        if ($anularHijas) {
            foreach ($hijas as $hija) {
                if ($hija->estado === SurmarSupport::ESTADO_ANULADA) {
                    continue;
                }
                $hija->estado = SurmarSupport::ESTADO_ANULADA;
                $hija->save();
                $stats['hijas_anuladas']++;
            }
        }

        return $stats;
    }

    /**
     * Antes de regrabar las líneas de un AP: toma el snapshot de hijas y libera los consumos.
     * El control de hijas usadas se difiere solo si procesarDespuesDeGrabar() va a sincronizarlas todas.
     *
     * @param  array<string, mixed>  $data
     * @return array{lineas:list<array<string, mixed>>, hijas_por_am:array<int, list<Stock_Etiqueta>>}
     */
    public function prepararEdicionAp(int $movimientoId, ?Tipotransaccion_Stock $tipo, array $data): array
    {
        if ($movimientoId <= 0 || ! SurmarSupport::esEmpresaSurmar(SurmarSupport::EMPRESA_ID)) {
            return ['lineas' => [], 'hijas_por_am' => []];
        }

        // Bloquea antes del snapshot: otro AP no puede consumir una hija mientras se edita.
        $vigentes = Stock_Etiqueta::query()
            ->where('empresa_id', SurmarSupport::EMPRESA_ID)
            ->where('origen_id', $movimientoId)
            ->whereIn('origen_tipo', [SurmarSupport::ORIGEN_AP, SurmarSupport::ORIGEN_DES, SurmarSupport::ORIGEN_TRA])
            ->where('estado', '!=', SurmarSupport::ESTADO_ANULADA)
            ->lockForUpdate()
            ->pluck('id')
            ->map(fn ($v) => (int) $v)
            ->all();

        $snapshot = $this->snapshotHijasAp($movimientoId);
        $cubiertas = [];
        foreach ($snapshot['hijas_por_am'] as $lista) {
            foreach ($lista as $hija) {
                $cubiertas[] = (int) $hija->id;
            }
        }

        $diferir = empty($data['omitir_surmar_etiquetas'])
            && strtoupper(trim((string) ($tipo->abreviatura ?? ''))) === 'AP'
            && $this->debeProcesar($this->empresaIdDesdeRequest($data), $tipo)
            && array_diff($vigentes, $cubiertas) === [];

        $this->revertirEtiquetasPorMovimientos([$movimientoId], false, $diferir);

        return $snapshot;
    }

    /** @param  array<string, mixed>  $data */
    private function empresaIdDesdeRequest(array $data): int
    {
        $empresaId = (int) ($data['empresa_id'] ?? 0);
        if ($empresaId <= 0 && ! empty($data['deposito_id'])) {
            $empresaId = (int) (DB::table('depmae')->where('id', (int) $data['deposito_id'])->value('empresa_id') ?? 0);
        }

        return $empresaId;
    }

    /**
     * Hijas AP vigentes agrupadas por renglón, para conservar IDs al actualizar.
     *
     * @return array{lineas:list<array{id:int, articulo_id:int, deposito_id:int, lote:string, cantidad:float, pieza:float}>, hijas_por_am:array<int, list<Stock_Etiqueta>>}
     */
    public function snapshotHijasAp(int $movimientoId): array
    {
        $out = ['lineas' => [], 'hijas_por_am' => []];
        if ($movimientoId <= 0 || ! SurmarSupport::esEmpresaSurmar(SurmarSupport::EMPRESA_ID)) {
            return $out;
        }

        $lineas = $this->lineasProductoSurmar($movimientoId);
        foreach ($lineas as $linea) {
            $out['lineas'][] = [
                'id' => (int) $linea->id,
                'articulo_id' => (int) $linea->articulo_id,
                'deposito_id' => (int) $linea->deposito_id,
                'lote' => trim((string) $linea->lote),
                'cantidad' => abs((float) $linea->cantidad),
                'pieza' => abs((float) ($linea->pieza ?? 0)),
            ];
        }

        $hijas = Stock_Etiqueta::query()
            ->where('empresa_id', SurmarSupport::EMPRESA_ID)
            ->where('origen_id', $movimientoId)
            ->where('origen_tipo', SurmarSupport::ORIGEN_AP)
            ->where('estado', '!=', SurmarSupport::ESTADO_ANULADA)
            ->orderBy('anita_nro_apertura')
            ->orderBy('id')
            ->get();

        foreach ($hijas as $eti) {
            $amId = (int) ($eti->origen_linea_id ?: $eti->articulo_movimiento_id);
            if ($amId <= 0) {
                continue;
            }
            $out['hijas_por_am'][$amId][] = $eti;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{consumos:int, etiquetas_hijas:int, salidas_des:int, hijas_ids:list<int>}
     */
    public function procesarDespuesDeGrabar(
        MovimientoStock $movimiento,
        Tipotransaccion_Stock $tipo,
        array $data,
        string $funcion,
        array $snapshotHijasAp = [],
    ): array {
        $stats = ['consumos' => 0, 'etiquetas_hijas' => 0, 'salidas_des' => 0, 'hijas_ids' => [], 'hijas_nuevas_ids' => []];
        if (! in_array($funcion, ['create', 'update'], true)) {
            return $stats;
        }
        if (! empty($data['omitir_surmar_etiquetas'])) {
            return $stats;
        }

        $empresaId = $this->empresaIdDesdeRequest($data);
        if (! $this->debeProcesar($empresaId, $tipo)) {
            return $stats;
        }

        $abrev = strtoupper(trim((string) $tipo->abreviatura));
        if ($abrev === 'TRA') {
            // TRA va por flujo transferencia
            return $stats;
        }

        $porLinea = $this->etiquetasPorLineaProductoDesdeRequest($data);
        $lineasProducto = $this->lineasProductoSurmar((int) $movimiento->id);
        if ($lineasProducto->isEmpty()) {
            throw ValidationException::withMessages([
                'articulos_id' => 'El movimiento no tiene líneas de producto.',
            ]);
        }

        $this->assertEtiquetasPorLineaCompletas($porLinea, $lineasProducto->count(), $abrev);

        $depositoForm = (int) ($data['deposito_id'] ?? $lineasProducto->first()->deposito_id ?? 0);
        $loteCab = $this->resolverLote($data, (int) $movimiento->id);
        // Fecha de movimiento para consumos / DES; la etiqueta impresa usa fecha del día.
        $fecha = (string) ($movimiento->fecha ?? $data['fecha'] ?? now()->toDateString());
        $fechaEmisionEtiqueta = now()->toDateString();

        foreach ($lineasProducto->values() as $idx => $linea) {
            $ids = $porLinea[$idx] ?? [];
            $this->consumirEtiquetas(
                $ids,
                $empresaId,
                (int) $movimiento->id,
                (int) $linea->id,
                $depositoForm,
                'SALIDA',
                $depositoForm,
                null,
                $stats,
                $abrev === 'DES' ? $movimiento : null,
                $abrev === 'DES' ? $tipo : null,
                $fecha,
                $loteCab,
            );
        }

        $origenTipo = $abrev === 'DES' ? SurmarSupport::ORIGEN_DES : SurmarSupport::ORIGEN_AP;
        if ($abrev === 'AP') {
            if ($funcion === 'update') {
                $this->sincronizarHijasApEnUpdate(
                    $lineasProducto,
                    $empresaId,
                    (int) $movimiento->id,
                    $depositoForm,
                    $loteCab,
                    $fechaEmisionEtiqueta,
                    $data,
                    $snapshotHijasAp,
                    $stats,
                );
            } else {
                $this->crearEtiquetasHijasDesdeEmisionAp(
                    $lineasProducto,
                    $empresaId,
                    (int) $movimiento->id,
                    $depositoForm,
                    $loteCab,
                    $fechaEmisionEtiqueta,
                    $data,
                    $stats,
                );
            }
        } else {
            $this->crearEtiquetasHijas(
                $lineasProducto,
                $empresaId,
                (int) $movimiento->id,
                $depositoForm,
                $origenTipo,
                $loteCab,
                $fechaEmisionEtiqueta,
                $stats,
            );
        }

        return $stats;
    }

    /**
     * Tras transferencia Surmar tipo TRA confirmada (con movimientos salida/entrada).
     *
     * @param  array<string, mixed>  $data
     * @return array{consumos:int, etiquetas_hijas:int, salidas_des:int, hijas_ids:list<int>}
     */
    public function procesarDespuesDeTransferencia(
        Transferencia_Mercaderia $transferencia,
        Tipotransaccion_Stock $tipo,
        array $data,
    ): array {
        $stats = ['consumos' => 0, 'etiquetas_hijas' => 0, 'salidas_des' => 0, 'hijas_ids' => []];
        $empresaId = (int) ($transferencia->empresa_id ?? $data['empresa_id'] ?? 0);
        if (! $this->debeProcesar($empresaId, $tipo)) {
            return $stats;
        }

        $porLinea = $this->etiquetasPorLineaProductoDesdeRequest($data);

        $salidaId = (int) ($transferencia->movimientostock_salida_id ?? 0);
        $entradaId = (int) ($transferencia->movimientostock_entrada_id ?? 0);
        if ($salidaId <= 0 || $entradaId <= 0) {
            throw ValidationException::withMessages([
                'etiquetas_consumo_id' => 'TRA Surmar requiere transferencia confirmada (sin pendiente de aprobación). Usá tipo TRA sin aprobación.',
            ]);
        }

        $lineasSalida = $this->lineasProductoSurmar($salidaId);
        $lineasEntrada = $this->lineasProductoSurmar($entradaId);
        if ($lineasSalida->isEmpty() || $lineasEntrada->isEmpty()) {
            throw ValidationException::withMessages([
                'articulos_id' => 'Transferencia sin líneas de stock para vincular etiquetas.',
            ]);
        }

        $this->assertEtiquetasPorLineaCompletas($porLinea, $lineasSalida->count(), 'TRA');

        $depOrigen = (int) ($transferencia->deposito_origen_id ?? $data['deposito_salida_id'] ?? 0);
        $depDestino = (int) ($transferencia->deposito_destino_id ?? $data['deposito_entrada_id'] ?? 0);
        $loteCab = $this->resolverLote($data, $entradaId);
        $fecha = (string) ($data['fecha'] ?? now()->toDateString());
        $fechaEmisionEtiqueta = now()->toDateString();

        foreach ($lineasSalida->values() as $idx => $lineaSalida) {
            $ids = $porLinea[$idx] ?? [];
            $this->consumirEtiquetas(
                $ids,
                $empresaId,
                $salidaId,
                (int) $lineaSalida->id,
                $depOrigen,
                'TRANSFERENCIA',
                $depOrigen,
                $depDestino,
                $stats,
                null,
                null,
                $fecha,
                $loteCab,
            );
        }

        $this->crearEtiquetasHijas(
            $lineasEntrada,
            $empresaId,
            $entradaId,
            $depDestino,
            SurmarSupport::ORIGEN_TRA,
            $loteCab,
            $fechaEmisionEtiqueta,
            $stats,
        );

        return $stats;
    }

    /**
     * @param  list<int>  $ids
     * @param  array{consumos:int, etiquetas_hijas:int, salidas_des:int, hijas_ids:list<int>}  $stats
     */
    private function consumirEtiquetas(
        array $ids,
        int $empresaId,
        int $movimientostockId,
        int $articuloMovimientoId,
        int $depositoForm,
        string $rol,
        ?int $depOrigen,
        ?int $depDestino,
        array &$stats,
        ?MovimientoStock $movDes,
        ?Tipotransaccion_Stock $tipoDes,
        string $fecha,
        string $loteCab,
    ): void {
        $now = now();
        $etiquetas = Stock_Etiqueta::query()
            ->where('empresa_id', $empresaId)
            ->whereIn('id', $ids)
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($ids as $etiquetaId) {
            $eti = $etiquetas->get($etiquetaId);
            if (! $eti) {
                throw ValidationException::withMessages([
                    'etiquetas_consumo_id' => 'Etiqueta #'.$etiquetaId.' no encontrada.',
                ]);
            }
            if ($eti->estado === SurmarSupport::ESTADO_ANULADA) {
                throw ValidationException::withMessages([
                    'etiquetas_consumo_id' => 'Etiqueta #'.$etiquetaId.' está ANULADA.',
                ]);
            }
            // AP, DES y TRA dejan la etiqueta usable: el mismo bulto se puede leer varias veces.
            if (! $this->etiquetaUsableEnMovimiento($eti)) {
                throw ValidationException::withMessages([
                    'etiquetas_consumo_id' => 'Etiqueta #'.$etiquetaId.' no se puede usar ('.$eti->estado.').',
                ]);
            }

            DB::table('stock_etiqueta_consumo')->insert([
                'empresa_id' => $empresaId,
                'movimientostock_id' => $movimientostockId,
                'articulo_movimiento_id' => $articuloMovimientoId,
                'etiqueta_id' => $eti->id,
                'articulo_id' => $eti->articulo_id,
                'cant_pieza' => $eti->cant_pieza,
                'peso_bruto' => $eti->peso_bruto,
                'peso_neto' => $eti->peso_neto,
                'unidadmedida_id' => $eti->unidadmedida_id,
                'lote_proveedor' => $eti->lote_proveedor,
                'fecha_vto' => $eti->fecha_vto,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('stock_etiqueta_movimiento')->insert([
                'etiqueta_id' => $eti->id,
                'articulo_movimiento_id' => $articuloMovimientoId,
                'rol' => $rol,
                'deposito_origen_id' => $depOrigen ?: ($eti->deposito_id ?: null),
                'deposito_destino_id' => $depDestino,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($eti->estado !== SurmarSupport::ESTADO_DISPONIBLE) {
                $eti->update(['estado' => SurmarSupport::ESTADO_DISPONIBLE]);
            }
            $stats['consumos']++;

            if ($movDes && $tipoDes) {
                $this->grabarSalidaDesEtiqueta($movDes, $tipoDes, $eti, $fecha, $depositoForm, $loteCab);
                $stats['salidas_des']++;
            }
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Articulo_Movimiento>  $lineasProducto
     * @param  array{consumos:int, etiquetas_hijas:int, salidas_des:int, hijas_ids:list<int>}  $stats
     */
    private function crearEtiquetasHijas(
        $lineasProducto,
        int $empresaId,
        int $movimientoId,
        int $depositoForm,
        string $origenTipo,
        string $loteCab,
        string $fecha,
        array &$stats,
    ): void {
        $now = now();
        $usuarioId = (int) (Auth::id() ?: 0);

        foreach ($lineasProducto as $linea) {
            $peso = abs((float) $linea->cantidad);
            $piezas = abs((float) ($linea->pieza ?? 0));
            if ($piezas <= 0) {
                $piezas = 1;
            }
            $depositoHija = (int) ($linea->deposito_id ?: $depositoForm);
            $hija = Stock_Etiqueta::create([
                'empresa_id' => $empresaId,
                'articulo_id' => (int) $linea->articulo_id,
                'deposito_id' => $depositoHija > 0 ? $depositoHija : null,
                'unidadmedida_id' => null,
                'estado' => SurmarSupport::ESTADO_DISPONIBLE,
                'origen_tipo' => $origenTipo,
                'origen_id' => $movimientoId,
                'origen_linea_id' => $linea->id,
                'articulo_movimiento_id' => $linea->id,
                'etiqueta_origen_id' => null,
                'lote_proveedor' => mb_substr($loteCab, 0, 30),
                'fecha_vto' => null,
                'fecha_emision' => $fecha,
                'hora_emision' => $now->format('H:i'),
                'cant_pieza' => $piezas,
                'peso_bruto' => $peso,
                'peso_neto' => $peso,
                'descripcion_snapshot' => null,
                'usuario_id' => $usuarioId > 0 ? $usuarioId : null,
            ]);

            DB::table('stock_etiqueta_movimiento')->insert([
                'etiqueta_id' => $hija->id,
                'articulo_movimiento_id' => $linea->id,
                'rol' => 'ENTRADA',
                'deposito_origen_id' => null,
                'deposito_destino_id' => $depositoHija > 0 ? $depositoHija : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $stats['etiquetas_hijas']++;
            $stats['hijas_ids'][] = (int) $hija->id;
            $stats['hijas_nuevas_ids'][] = (int) $hija->id;
        }
    }

    /**
     * AP: N etiquetas por renglón con separa / cant_unid / apertura (espejo a-stkmov.c imprime_etiquetas).
     *
     * @param  \Illuminate\Support\Collection<int, Articulo_Movimiento>  $lineasProducto
     * @param  array<string, mixed>  $data
     * @param  array{consumos:int, etiquetas_hijas:int, salidas_des:int, hijas_ids:list<int>, hijas_nuevas_ids?:list<int>}  $stats
     */
    private function crearEtiquetasHijasDesdeEmisionAp(
        $lineasProducto,
        int $empresaId,
        int $movimientoId,
        int $depositoForm,
        string $loteCab,
        string $fecha,
        array $data,
        array &$stats,
    ): void {
        $emisiones = $this->emisionPorLineaProductoDesdeRequest($data);
        $parcial = ! empty($data['surmar_emision_ap_parcial']);
        $this->assertEmisionApCompleta($emisiones, $lineasProducto->count(), $parcial);

        $now = now();
        $usuarioId = (int) (Auth::id() ?: 0);
        $fechaEmision = $now->toDateString();
        $articuloIds = $lineasProducto->pluck('articulo_id')->map(fn ($v) => (int) $v)->unique()->filter()->all();
        $articulos = $articuloIds === []
            ? collect()
            : Articulo::query()->whereIn('id', $articuloIds)->get(['id', 'descripcion', 'vencimientoendia'])->keyBy('id');

        foreach ($lineasProducto->values() as $idx => $linea) {
            $emi = $emisiones[$idx] ?? null;
            $unidadesPrevias = is_array($emi) ? array_values((array) ($emi['unidades'] ?? [])) : [];
            if ($parcial && $unidadesPrevias === []) {
                continue;
            }
            if (! is_array($emi)) {
                throw ValidationException::withMessages([
                    'etiquetas_emision_linea' => 'Surmar AP: falta emisión de etiquetas en el renglón '.($idx + 1).'.',
                ]);
            }
            $separa = (int) ($emi['separa_unidadmedida_id'] ?? 0);
            if (! SurmarUnidadmedidaSeparaSupport::existe($separa)) {
                $separa = SurmarUnidadmedidaSeparaSupport::idDefault();
            }
            $cantUnid = max(1, min(50, (int) ($emi['cant_unid_separa'] ?? 1)));
            $unidades = array_values((array) ($emi['unidades'] ?? []));
            if ($unidades === []) {
                throw ValidationException::withMessages([
                    'etiquetas_emision_linea' => 'Surmar AP: el renglón '.($idx + 1).' no tiene unidades emitidas.',
                ]);
            }
            if (count($unidades) !== $cantUnid) {
                throw ValidationException::withMessages([
                    'etiquetas_emision_linea' => 'Surmar AP renglón '.($idx + 1).': cantidad que separa ('.$cantUnid.') no coincide con unidades cargadas ('.count($unidades).').',
                ]);
            }

            $articulo = $articulos->get((int) $linea->articulo_id);
            $depositoHija = (int) ($linea->deposito_id ?: $depositoForm);
            $descSnap = $articulo ? mb_substr((string) $articulo->descripcion, 0, 60) : null;

            foreach ($unidades as $uIdx => $unidad) {
                if (! is_array($unidad)) {
                    continue;
                }
                $nroApertura = max(1, (int) ($unidad['nro_apertura'] ?? ($uIdx + 1)));
                $cantPieza = round((float) ($unidad['cant_pieza'] ?? 1), 4);
                if ($cantPieza <= 0) {
                    $cantPieza = 1.0;
                }
                $pesoBruto = round((float) ($unidad['peso_bruto'] ?? 0), 4);
                $pesoTara = round((float) ($unidad['peso_tara'] ?? 0), 4);
                if ($pesoTara < 0) {
                    $pesoTara = 0.0;
                }
                if ($pesoBruto > 0) {
                    $pesoNeto = round($pesoBruto - $pesoTara, 4);
                } else {
                    $pesoNeto = round((float) ($unidad['peso_neto'] ?? 0), 4);
                    $pesoBruto = round($pesoNeto + $pesoTara, 4);
                }
                if ($pesoNeto <= 0) {
                    throw ValidationException::withMessages([
                        'etiquetas_emision_linea' => 'Surmar AP renglón '.($idx + 1).' unidad '.$nroApertura.': peso neto inválido.',
                    ]);
                }
                $fechaVto = SurmarEtiquetaFechaVtoSupport::resolver(
                    isset($unidad['fecha_vto']) ? (string) $unidad['fecha_vto'] : null,
                    $now,
                    (int) ($articulo->vencimientoendia ?? 0)
                );

                $hija = Stock_Etiqueta::create([
                    'empresa_id' => $empresaId,
                    'articulo_id' => (int) $linea->articulo_id,
                    'deposito_id' => $depositoHija > 0 ? $depositoHija : null,
                    'unidadmedida_id' => null,
                    'separa_unidadmedida_id' => $separa,
                    'cant_unid_separa' => $cantUnid,
                    'estado' => SurmarSupport::ESTADO_DISPONIBLE,
                    'origen_tipo' => SurmarSupport::ORIGEN_AP,
                    'origen_id' => $movimientoId,
                    'origen_linea_id' => $linea->id,
                    'articulo_movimiento_id' => $linea->id,
                    'etiqueta_origen_id' => null,
                    'lote_proveedor' => mb_substr($loteCab, 0, 30),
                    'fecha_vto' => $fechaVto,
                    'fecha_emision' => $fechaEmision !== '' ? $fechaEmision : $fecha,
                    'hora_emision' => $now->format('H:i'),
                    'cant_pieza' => $cantPieza,
                    'peso_bruto' => $pesoBruto,
                    'peso_neto' => $pesoNeto,
                    'descripcion_snapshot' => $descSnap,
                    'anita_nro_apertura' => $nroApertura,
                    'usuario_id' => $usuarioId > 0 ? $usuarioId : null,
                ]);

                DB::table('stock_etiqueta_movimiento')->insert([
                    'etiqueta_id' => $hija->id,
                    'articulo_movimiento_id' => $linea->id,
                    'rol' => 'ENTRADA',
                    'deposito_origen_id' => null,
                    'deposito_destino_id' => $depositoHija > 0 ? $depositoHija : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $stats['etiquetas_hijas']++;
                $stats['hijas_ids'][] = (int) $hija->id;
                $stats['hijas_nuevas_ids'][] = (int) $hija->id;
            }
        }
    }

    /**
     * En edición AP conserva IDs de hijas si la emisión no cambió, y crea solo las nuevas.
     *
     * @param  \Illuminate\Support\Collection<int, Articulo_Movimiento>  $lineasProducto
     * @param  array<string, mixed>  $data
     * @param  array{lineas?:list<array<string, mixed>>, hijas_por_am?:array<int, list<Stock_Etiqueta>>}  $snapshot
     * @param  array{consumos:int, etiquetas_hijas:int, salidas_des:int, hijas_ids:list<int>, hijas_nuevas_ids?:list<int>}  $stats
     */
    private function sincronizarHijasApEnUpdate(
        $lineasProducto,
        int $empresaId,
        int $movimientoId,
        int $depositoForm,
        string $loteCab,
        string $fecha,
        array $data,
        array $snapshot,
        array &$stats,
    ): void {
        $emisiones = $this->emisionPorLineaProductoDesdeRequest($data);
        $parcial = ! empty($data['surmar_emision_ap_parcial']);
        $this->assertEmisionApCompleta($emisiones, $lineasProducto->count(), $parcial);

        $lineasSnap = array_values((array) ($snapshot['lineas'] ?? []));
        $hijasPorAm = (array) ($snapshot['hijas_por_am'] ?? []);
        $conservadas = [];
        $todasHijas = [];
        foreach ($hijasPorAm as $lista) {
            foreach ((array) $lista as $hija) {
                $todasHijas[] = $hija;
            }
        }
        $enUso = $this->usoHijasAp($todasHijas);

        foreach ($lineasProducto->values() as $idx => $linea) {
            $emi = $emisiones[$idx] ?? null;
            $unidades = is_array($emi) ? array_values((array) ($emi['unidades'] ?? [])) : [];
            $snapLinea = $lineasSnap[$idx] ?? null;
            $oldAmId = is_array($snapLinea) ? (int) ($snapLinea['id'] ?? 0) : 0;
            $oldHijas = $oldAmId > 0 ? array_values((array) ($hijasPorAm[$oldAmId] ?? [])) : [];
            $mismoArticulo = is_array($snapLinea) && (int) ($snapLinea['articulo_id'] ?? 0) === (int) $linea->articulo_id;

            $conservar = ($unidades === [] && $parcial && $mismoArticulo && $oldHijas !== [])
                || ($mismoArticulo && $this->hijasApCoincidenConEmision($oldHijas, is_array($emi) ? $emi : []));
            if ($conservar) {
                $this->assertLineaHijasEnUsoSinCambios($oldHijas, $enUso, $snapLinea, $linea, $idx + 1);
                $this->relinkHijasAp($oldHijas, $linea, $depositoForm, $loteCab, $stats, false, $enUso);
                foreach ($oldHijas as $hija) {
                    $conservadas[(int) $hija->id] = true;
                }

                continue;
            }

            $this->anularHijasAp($oldHijas, $stats);

            if ($unidades === []) {
                if ($parcial) {
                    continue;
                }
                throw ValidationException::withMessages([
                    'etiquetas_emision_linea' => 'Surmar AP: falta emisión de etiquetas en el renglón '.($idx + 1).'.',
                ]);
            }

            $this->crearEtiquetasHijasDesdeEmisionAp(
                collect([$linea]),
                $empresaId,
                $movimientoId,
                $depositoForm,
                $loteCab,
                $fecha,
                [
                    'etiquetas_emision_linea' => [0 => $emi],
                    'articulos_id' => [(int) $linea->articulo_id],
                    'cantidades' => [(float) $linea->cantidad],
                ],
                $stats,
            );
        }

        foreach ($hijasPorAm as $lista) {
            foreach ((array) $lista as $hija) {
                if (! $hija instanceof Stock_Etiqueta) {
                    continue;
                }
                if (! isset($conservadas[(int) $hija->id])) {
                    $this->anularHijasAp([$hija], $stats);
                }
            }
        }
    }

    /**
     * @param  list<Stock_Etiqueta>  $hijas
     * @param  array{consumos:int, etiquetas_hijas:int, salidas_des:int, hijas_ids:list<int>, hijas_nuevas_ids?:list<int>}  $stats
     */
    private function relinkHijasAp(array $hijas, Articulo_Movimiento $linea, int $depositoForm, string $loteCab, array &$stats, bool $nueva, array $enUso = []): void
    {
        $now = now();
        $depositoHija = (int) ($linea->deposito_id ?: $depositoForm);
        foreach ($hijas as $hija) {
            if (! $hija instanceof Stock_Etiqueta) {
                continue;
            }
            $hija->origen_linea_id = (int) $linea->id;
            $hija->articulo_movimiento_id = (int) $linea->id;
            $depositoDestino = $depositoHija > 0 ? $depositoHija : null;
            if (isset($enUso[(int) $hija->id])) {
                // Una hija en uso conserva el depósito y el lote con los que se usó.
                $depositoDestino = $hija->deposito_id ?: $depositoDestino;
            } else {
                $hija->deposito_id = $depositoDestino;
                $hija->lote_proveedor = mb_substr($loteCab, 0, 30);
            }
            $hija->save();

            DB::table('stock_etiqueta_movimiento')->insert([
                'etiqueta_id' => $hija->id,
                'articulo_movimiento_id' => $linea->id,
                'rol' => 'ENTRADA',
                'deposito_origen_id' => null,
                'deposito_destino_id' => $depositoDestino,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $stats['etiquetas_hijas']++;
            $stats['hijas_ids'][] = (int) $hija->id;
            if ($nueva) {
                $stats['hijas_nuevas_ids'][] = (int) $hija->id;
            }
        }
    }

    /**
     * @param  list<Stock_Etiqueta>|array<int, mixed>  $hijas
     * @param  array<string, mixed>  $emi
     */
    private function hijasApCoincidenConEmision(array $hijas, array $emi): bool
    {
        $unidades = array_values((array) ($emi['unidades'] ?? []));
        if ($hijas === [] || $unidades === [] || count($hijas) !== count($unidades)) {
            return false;
        }
        $separa = (int) ($emi['separa_unidadmedida_id'] ?? 0);
        $cantUnid = max(1, min(50, (int) ($emi['cant_unid_separa'] ?? 1)));
        if (count($unidades) !== $cantUnid) {
            return false;
        }

        foreach ($hijas as $i => $hija) {
            if (! $hija instanceof Stock_Etiqueta) {
                return false;
            }
            $u = $unidades[$i] ?? null;
            if (! is_array($u)) {
                return false;
            }
            $nro = max(1, (int) ($u['nro_apertura'] ?? ($i + 1)));
            if ((int) ($hija->anita_nro_apertura ?: ($i + 1)) !== $nro) {
                return false;
            }
            if ($separa > 0 && (int) $hija->separa_unidadmedida_id !== $separa) {
                return false;
            }
            if ((int) $hija->cant_unid_separa !== $cantUnid) {
                return false;
            }
            $pesoTara = max(0, (float) $hija->peso_bruto - (float) $hija->peso_neto);
            if (! $this->mismoDecimal((float) $hija->cant_pieza, (float) ($u['cant_pieza'] ?? 1))
                || ! $this->mismoDecimal((float) $hija->peso_bruto, (float) ($u['peso_bruto'] ?? 0))
                || ! $this->mismoDecimal((float) $hija->peso_neto, (float) ($u['peso_neto'] ?? 0))
                || ! $this->mismoDecimal($pesoTara, (float) ($u['peso_tara'] ?? 0))) {
                return false;
            }
            $vtoHija = optional($hija->fecha_vto)->format('Y-m-d') ?: '';
            $vtoEmi = isset($u['fecha_vto']) ? substr((string) $u['fecha_vto'], 0, 10) : '';
            if ($vtoEmi !== '' && $vtoHija !== $vtoEmi) {
                return false;
            }
        }

        return true;
    }

    private function mismoDecimal(float $a, float $b): bool
    {
        return abs($a - $b) < 0.00015;
    }

    /**
     * Hijas AP que ya no se pueden alterar: consumidas o en un certificado SENASA activo.
     *
     * @param  array<int, mixed>  $hijas
     * @return array<int, array{movimientos:list<int>, consumida:bool, certificado:bool}>
     */
    private function usoHijasAp(array $hijas): array
    {
        $out = [];
        $vacio = ['movimientos' => [], 'consumida' => false, 'certificado' => false];
        $ids = [];
        foreach ($hijas as $hija) {
            if (! $hija instanceof Stock_Etiqueta) {
                continue;
            }
            $ids[] = (int) $hija->id;
            if ($hija->estado === SurmarSupport::ESTADO_CONSUMIDA) {
                $out[(int) $hija->id] = ['consumida' => true] + $vacio;
            }
        }
        if ($ids === []) {
            return [];
        }

        $consumos = DB::table('stock_etiqueta_consumo')
            ->whereIn('etiqueta_id', $ids)
            ->get(['etiqueta_id', 'movimientostock_id']);
        foreach ($consumos as $c) {
            $id = (int) $c->etiqueta_id;
            $out[$id] ??= $vacio;
            $out[$id]['consumida'] = true;
            $movId = (int) ($c->movimientostock_id ?? 0);
            if ($movId > 0 && ! in_array($movId, $out[$id]['movimientos'], true)) {
                $out[$id]['movimientos'][] = $movId;
            }
        }

        $enCert = DB::table('certificado_senasa_surmar_etiqueta as ce')
            ->join('certificado_senasa_surmar as c', 'c.id', '=', 'ce.certificado_senasa_surmar_id')
            ->whereIn('ce.etiqueta_id', $ids)
            ->where('c.estado', '!=', CertificadoSenasaSurmar::ESTADO_ANULADO)
            ->pluck('ce.etiqueta_id');
        foreach ($enCert as $id) {
            $id = (int) $id;
            $out[$id] ??= $vacio;
            $out[$id]['certificado'] = true;
        }
        ksort($out);

        return $out;
    }

    /** @param  array<int, array{movimientos:list<int>, consumida:bool, certificado:bool}>  $enUso */
    private function describirUsoHijasAp(array $enUso): string
    {
        $partes = [];
        foreach ($enUso as $id => $uso) {
            $motivos = [];
            if ($uso['movimientos'] !== []) {
                $motivos[] = 'se usó en el movimiento '.implode(', ', $uso['movimientos']);
            } elseif ($uso['consumida']) {
                $motivos[] = 'ya fue consumida';
            }
            if ($uso['certificado']) {
                $motivos[] = 'está en un certificado SENASA activo';
            }
            $partes[] = 'la etiqueta #'.$id.' '.implode(' y ', $motivos);
        }

        return implode('; ', $partes);
    }

    /**
     * @param  list<Stock_Etiqueta>  $hijas
     * @param  array<int, array{movimientos:list<int>, consumida:bool, certificado:bool}>  $enUso
     * @param  array<string, mixed>  $snapLinea
     */
    private function assertLineaHijasEnUsoSinCambios(array $hijas, array $enUso, array $snapLinea, Articulo_Movimiento $linea, int $nroRenglon): void
    {
        $usadas = [];
        foreach ($hijas as $hija) {
            if ($hija instanceof Stock_Etiqueta && isset($enUso[(int) $hija->id])) {
                $usadas[(int) $hija->id] = $enUso[(int) $hija->id];
            }
        }
        if ($usadas === [] || ! array_key_exists('deposito_id', $snapLinea)) {
            return;
        }

        $cambios = [];
        if ((int) $snapLinea['deposito_id'] !== (int) $linea->deposito_id) {
            $cambios[] = 'el depósito';
        }
        if ((string) $snapLinea['lote'] !== trim((string) $linea->lote)) {
            $cambios[] = 'el lote';
        }
        if (! $this->mismoDecimal((float) $snapLinea['cantidad'], abs((float) $linea->cantidad))) {
            $cambios[] = 'el peso del renglón '.$nroRenglon;
        }
        if (! $this->mismoDecimal((float) $snapLinea['pieza'], abs((float) ($linea->pieza ?? 0)))) {
            $cambios[] = 'las piezas del renglón '.$nroRenglon;
        }
        if ($cambios !== []) {
            throw ValidationException::withMessages([
                'etiquetas' => 'No se puede modificar '.implode(', ', $cambios).': '.$this->describirUsoHijasAp($usadas).'.',
            ]);
        }
    }

    /**
     * @param  list<Stock_Etiqueta>|array<int, mixed>  $hijas
     * @param  array{hijas_anuladas?:int}  $stats
     */
    private function anularHijasAp(array $hijas, array &$stats): void
    {
        $ids = [];
        foreach ($hijas as $hija) {
            if ($hija instanceof Stock_Etiqueta && $hija->estado !== SurmarSupport::ESTADO_ANULADA) {
                $ids[] = (int) $hija->id;
            }
        }
        if ($ids === []) {
            return;
        }

        $fresh = Stock_Etiqueta::query()->whereIn('id', $ids)->lockForUpdate()->get();
        $enUso = $this->usoHijasAp($fresh->all());
        if ($enUso !== []) {
            throw ValidationException::withMessages([
                'etiquetas' => 'No se puede modificar ni quitar el renglón: '.$this->describirUsoHijasAp($enUso).'.',
            ]);
        }

        foreach ($fresh as $hija) {
            $hija->estado = SurmarSupport::ESTADO_ANULADA;
            $hija->save();
        }
    }

    /**
     * Emisión AP por índice de renglón de producto (mismo filtro que consumos).
     *
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    public function emisionPorLineaProductoDesdeRequest(array $data): array
    {
        $raw = $data['etiquetas_emision_linea'] ?? null;
        if (! is_array($raw) || $raw === []) {
            return [];
        }

        $articulos = array_values((array) ($data['articulos_id'] ?? []));
        $cantidades = array_values((array) ($data['cantidades'] ?? []));
        $n = max(count($articulos), count($cantidades), max(array_keys($raw)) + 1);

        $out = [];
        $j = 0;
        for ($i = 0; $i < $n; $i++) {
            $articuloId = (int) ($articulos[$i] ?? 0);
            $cant = (float) ($cantidades[$i] ?? 0);
            if ($articuloId <= 0 && abs($cant) < 1e-9) {
                continue;
            }
            $emi = $raw[$i] ?? null;
            if (is_array($emi)) {
                $out[$j] = $emi;
            }
            $j++;
        }

        if ($j === 0) {
            $mapped = [];
            foreach ($raw as $idx => $emi) {
                if (is_array($emi)) {
                    $mapped[(int) $idx] = $emi;
                }
            }

            return $mapped;
        }

        return $out;
    }

    /**
     * @param  array<int, array<string, mixed>>  $emisiones
     */
    private function assertEmisionApCompleta(array $emisiones, int $cantLineas, bool $parcial = false): void
    {
        if ($cantLineas <= 0) {
            throw ValidationException::withMessages([
                'etiquetas_emision_linea' => 'Surmar AP: el movimiento no tiene líneas de producto para emitir etiquetas.',
            ]);
        }
        $faltan = [];
        $alguna = false;
        for ($i = 0; $i < $cantLineas; $i++) {
            $emi = $emisiones[$i] ?? null;
            $unidades = is_array($emi) ? array_values((array) ($emi['unidades'] ?? [])) : [];
            if ($unidades === []) {
                if (! $parcial) {
                    $faltan[] = (string) ($i + 1);
                }

                continue;
            }
            $alguna = true;
            $cantUnid = max(1, min(50, (int) ($emi['cant_unid_separa'] ?? 1)));
            if (count($unidades) !== $cantUnid) {
                throw ValidationException::withMessages([
                    'etiquetas_emision_linea' => 'Surmar AP renglón '.($i + 1).': cantidad que separa ('.$cantUnid.') no coincide con unidades cargadas ('.count($unidades).').',
                ]);
            }
        }
        if ($parcial && ! $alguna) {
            throw ValidationException::withMessages([
                'etiquetas_emision_linea' => 'Surmar AP: emití al menos un renglón antes de grabar.',
            ]);
        }
        if ($faltan !== []) {
            throw ValidationException::withMessages([
                'etiquetas_emision_linea' => 'Surmar AP: cada ítem debe emitir etiquetas (en que separa / cantidad). Faltan renglón(es): '.implode(', ', $faltan).'.',
            ]);
        }
    }

    /**
     * Etiquetas por índice de renglón de producto (solo filas con artículo/cantidad, mismo orden que el grabado).
     *
     * @param  array<string, mixed>  $data
     * @return array<int, list<int>>
     */
    public function etiquetasPorLineaProductoDesdeRequest(array $data): array
    {
        $raw = $this->etiquetasPorLineaDesdeRequest($data);
        $articulos = array_values((array) ($data['articulos_id'] ?? []));
        $cantidades = array_values((array) ($data['cantidades'] ?? []));
        $n = max(count($articulos), count($cantidades), $raw === [] ? 0 : (max(array_keys($raw)) + 1));

        $out = [];
        $j = 0;
        for ($i = 0; $i < $n; $i++) {
            $articuloId = (int) ($articulos[$i] ?? 0);
            $cant = (float) ($cantidades[$i] ?? 0);
            if ($articuloId <= 0 && abs($cant) < 1e-9) {
                continue;
            }
            $out[$j] = $raw[$i] ?? [];
            $j++;
        }

        // Sin filas de artículo en el request (caso raro / legacy pool): devolver raw
        if ($j === 0 && $raw !== []) {
            return $raw;
        }

        return $out;
    }

    /**
     * Etiquetas piqueadas por índice de renglón de producto (orden del formulario).
     *
     * @param  array<string, mixed>  $data
     * @return array<int, list<int>>
     */
    public function etiquetasPorLineaDesdeRequest(array $data): array
    {
        $rawLinea = $data['etiquetas_consumo_linea'] ?? null;
        $porLinea = [];

        if (is_array($rawLinea) && $rawLinea !== []) {
            foreach ($rawLinea as $idx => $idsRaw) {
                $idx = (int) $idx;
                if (! is_array($idsRaw)) {
                    $idsRaw = [$idsRaw];
                }
                $ids = [];
                foreach ($idsRaw as $v) {
                    $id = (int) $v;
                    if ($id <= 0) {
                        continue;
                    }
                    $ids[$id] = $id;
                }
                $porLinea[$idx] = array_values($ids);
            }

            return $porLinea;
        }

        // Compat: pool único → todo en renglón 0
        $flat = [];
        $raw = $data['etiquetas_consumo_id'] ?? [];
        if (! is_array($raw)) {
            $raw = [$raw];
        }
        foreach ($raw as $v) {
            $id = (int) $v;
            if ($id > 0) {
                $flat[$id] = $id;
            }
        }
        if ($flat !== []) {
            $porLinea[0] = array_values($flat);
        }

        return $porLinea;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    public function idsEtiquetasDesdeRequest(array $data): array
    {
        $ids = [];
        foreach ($this->etiquetasPorLineaDesdeRequest($data) as $lista) {
            foreach ($lista as $id) {
                $ids[(int) $id] = (int) $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Líneas de producto del movimiento (excluye salidas automáticas DES por etiqueta).
     *
     * @return \Illuminate\Support\Collection<int, Articulo_Movimiento>
     */
    public function lineasProductoSurmar(int $movimientoId): \Illuminate\Support\Collection
    {
        return Articulo_Movimiento::query()
            ->where('movimientostock_id', $movimientoId)
            ->where(function ($q) {
                $q->whereNull('concepto')
                    ->orWhere('concepto', 'not like', 'DES etiqueta #%');
            })
            ->orderBy('id')
            ->get();
    }

    /**
     * Precarga para editar / old input: lista por índice de renglón con payload de consulta.
     *
     * @param  array<int, mixed>|null  $idsPorLineaOld
     * @return list<list<array<string, mixed>>>
     */
    public function consumosPayloadPorLineaProducto(int $movimientoId, ?array $idsPorLineaOld = null): array
    {
        if (is_array($idsPorLineaOld) && $idsPorLineaOld !== []) {
            return $this->hidratarPayloadsPorLinea($idsPorLineaOld);
        }

        $lineas = $this->lineasProductoSurmar($movimientoId);
        if ($lineas->isEmpty()) {
            return [];
        }

        $lineaIds = $lineas->pluck('id')->map(fn ($v) => (int) $v)->all();
        $consumos = DB::table('stock_etiqueta_consumo')
            ->where('movimientostock_id', $movimientoId)
            ->whereIn('articulo_movimiento_id', $lineaIds)
            ->orderBy('id')
            ->get();

        $etiquetaIds = $consumos->pluck('etiqueta_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
        $etiquetas = $etiquetaIds === []
            ? collect()
            : Stock_Etiqueta::query()
                ->with(['articulos:id,sku,descripcion,grupocarne,tipocarne', 'depositos:id,codigo,nombre', 'unidadesmedida:id,abreviatura,nombre'])
                ->whereIn('id', $etiquetaIds)
                ->get()
                ->keyBy('id');

        $porAm = [];
        foreach ($consumos as $c) {
            $amId = (int) ($c->articulo_movimiento_id ?? 0);
            $etiId = (int) ($c->etiqueta_id ?? 0);
            $eti = $etiquetas->get($etiId);
            if (! $eti) {
                continue;
            }
            $porAm[$amId][] = SurmarEtiquetaLookupSupport::payload($eti);
        }

        $out = [];
        foreach ($lineas->values() as $idx => $linea) {
            $out[$idx] = $porAm[(int) $linea->id] ?? [];
        }

        $tieneAlgo = false;
        foreach ($out as $lista) {
            if ($lista !== []) {
                $tieneAlgo = true;
                break;
            }
        }

        // Legacy: pool único colgado de un AM que no matcheó / vacío → renglón 0
        if (! $tieneAlgo) {
            $todos = DB::table('stock_etiqueta_consumo')
                ->where('movimientostock_id', $movimientoId)
                ->orderBy('id')
                ->pluck('etiqueta_id')
                ->map(fn ($v) => (int) $v)
                ->unique()
                ->values()
                ->all();
            if ($todos !== []) {
                return $this->hidratarPayloadsPorLinea([0 => $todos]);
            }
        }

        return array_values($out);
    }

    /**
     * Etiquetas hijas ya emitidas por el movimiento (AP/DES/TRA), para reimprimir sin volver a guardar.
     *
     * @return list<array<string, mixed>>
     */
    public function hijasEmitidasPayload(int $movimientoId): array
    {
        if ($movimientoId <= 0 || ! SurmarSupport::esEmpresaSurmar(SurmarSupport::EMPRESA_ID)) {
            return [];
        }

        return Stock_Etiqueta::query()
            ->with(['articulos:id,sku,descripcion,grupocarne,tipocarne', 'depositos:id,codigo,nombre', 'unidadesmedida:id,abreviatura,nombre'])
            ->where('empresa_id', SurmarSupport::EMPRESA_ID)
            ->where('origen_id', $movimientoId)
            ->whereIn('origen_tipo', [SurmarSupport::ORIGEN_AP, SurmarSupport::ORIGEN_DES, SurmarSupport::ORIGEN_TRA])
            ->where('estado', '!=', SurmarSupport::ESTADO_ANULADA)
            ->orderBy('id')
            ->get()
            ->map(function (Stock_Etiqueta $eti) {
                $payload = SurmarEtiquetaLookupSupport::payload($eti);
                $payload['origen_linea_id'] = (int) ($eti->origen_linea_id ?: $eti->articulo_movimiento_id);
                $payload['separa_unidadmedida_id'] = (int) ($eti->separa_unidadmedida_id ?? 0);
                $payload['cant_unid_separa'] = (int) ($eti->cant_unid_separa ?? 0);
                $payload['peso_tara'] = max(0, (float) $eti->peso_bruto - (float) $eti->peso_neto);

                return $payload;
            })
            ->values()
            ->all();
    }

    /**
     * Anula una etiqueta AP emitida de más. El renglón conserva al menos una hija vigente.
     *
     * @return array{hijas: list<array<string, mixed>>, emision: array<int, array<string, mixed>>}
     */
    public function anularHijaApEmitida(int $movimientoId, int $etiquetaId): array
    {
        if ($movimientoId <= 0 || $etiquetaId <= 0 || ! SurmarSupport::esEmpresaSurmar(SurmarSupport::EMPRESA_ID)) {
            throw ValidationException::withMessages([
                'etiqueta' => 'Movimiento o etiqueta inválidos.',
            ]);
        }

        return DB::transaction(function () use ($movimientoId, $etiquetaId) {
            $mov = MovimientoStock::query()->with('tipotransaccion_stock')->find($movimientoId);
            if (! $mov) {
                throw ValidationException::withMessages([
                    'etiqueta' => 'Movimiento no encontrado.',
                ]);
            }
            $abrev = strtoupper(trim((string) ($mov->tipotransaccion_stock->abreviatura ?? '')));
            if ($abrev !== 'AP') {
                throw ValidationException::withMessages([
                    'etiqueta' => 'Solo se pueden anular etiquetas emitidas de un AP.',
                ]);
            }

            $hija = Stock_Etiqueta::query()
                ->where('empresa_id', SurmarSupport::EMPRESA_ID)
                ->whereKey($etiquetaId)
                ->lockForUpdate()
                ->first();
            if (! $hija
                || (int) $hija->origen_id !== $movimientoId
                || (string) $hija->origen_tipo !== SurmarSupport::ORIGEN_AP) {
                throw ValidationException::withMessages([
                    'etiqueta' => 'La etiqueta #'.$etiquetaId.' no es una emisión de este AP.',
                ]);
            }
            if ($hija->estado === SurmarSupport::ESTADO_ANULADA) {
                throw ValidationException::withMessages([
                    'etiqueta' => 'La etiqueta #'.$etiquetaId.' ya está anulada.',
                ]);
            }
            $this->assertHijaApAnulable($hija);

            $lineaId = (int) ($hija->origen_linea_id ?: $hija->articulo_movimiento_id);
            $hermanas = Stock_Etiqueta::query()
                ->where('empresa_id', SurmarSupport::EMPRESA_ID)
                ->where('origen_id', $movimientoId)
                ->where('origen_tipo', SurmarSupport::ORIGEN_AP)
                ->where('estado', '!=', SurmarSupport::ESTADO_ANULADA)
                ->where(function ($q) use ($lineaId, $hija) {
                    if ($lineaId > 0) {
                        $q->where('origen_linea_id', $lineaId)
                            ->orWhere('articulo_movimiento_id', $lineaId);
                    } else {
                        $q->where('articulo_id', (int) $hija->articulo_id);
                    }
                })
                ->lockForUpdate()
                ->orderBy('anita_nro_apertura')
                ->orderBy('id')
                ->get();

            if ($hermanas->count() <= 1) {
                throw ValidationException::withMessages([
                    'etiqueta' => 'Tiene que quedar al menos una etiqueta emitida en el renglón. Si la emisión está mal, volvé a emitir con F7 y actualizá.',
                ]);
            }

            $hija->estado = SurmarSupport::ESTADO_ANULADA;
            $hija->save();

            $quedan = $hermanas
                ->filter(fn (Stock_Etiqueta $e) => (int) $e->id !== $etiquetaId)
                ->values();
            $n = $quedan->count();
            foreach ($quedan as $i => $eti) {
                $eti->anita_nro_apertura = $i + 1;
                $eti->cant_unid_separa = $n;
                $eti->save();
            }

            return [
                'hijas' => $this->hijasEmitidasPayload($movimientoId),
                'emision' => $this->emisionApDesdeHijas($movimientoId),
            ];
        });
    }

    private function assertHijaApAnulable(Stock_Etiqueta $hija): void
    {
        if ($hija->estado === SurmarSupport::ESTADO_CONSUMIDA) {
            throw ValidationException::withMessages([
                'etiqueta' => 'No se puede anular: la etiqueta #'.$hija->id.' ya está consumida.',
            ]);
        }
        if (DB::table('stock_etiqueta_consumo')->where('etiqueta_id', $hija->id)->exists()) {
            throw ValidationException::withMessages([
                'etiqueta' => 'No se puede anular: la etiqueta #'.$hija->id.' ya se usó en otro movimiento.',
            ]);
        }
        $enCert = DB::table('certificado_senasa_surmar_etiqueta as ce')
            ->join('certificado_senasa_surmar as c', 'c.id', '=', 'ce.certificado_senasa_surmar_id')
            ->where('ce.etiqueta_id', $hija->id)
            ->where('c.estado', '!=', CertificadoSenasaSurmar::ESTADO_ANULADO)
            ->exists();
        if ($enCert) {
            throw ValidationException::withMessages([
                'etiqueta' => 'No se puede anular: la etiqueta #'.$hija->id.' está en un certificado SENASA activo.',
            ]);
        }
    }

    /**
     * Emisión AP precargada desde etiquetas hijas (editar / withInput).
     *
     * @return array<int, array{separa_unidadmedida_id:int, cant_unid_separa:int, unidades:list<array<string,mixed>>}>
     */
    public function emisionApDesdeHijas(int $movimientoId): array
    {
        if ($movimientoId <= 0 || ! SurmarSupport::esEmpresaSurmar(SurmarSupport::EMPRESA_ID)) {
            return [];
        }

        $lineas = $this->lineasProductoSurmar($movimientoId);
        if ($lineas->isEmpty()) {
            return [];
        }

        $hijas = Stock_Etiqueta::query()
            ->where('empresa_id', SurmarSupport::EMPRESA_ID)
            ->where('origen_id', $movimientoId)
            ->where('origen_tipo', SurmarSupport::ORIGEN_AP)
            ->where('estado', '!=', SurmarSupport::ESTADO_ANULADA)
            ->orderBy('anita_nro_apertura')
            ->orderBy('id')
            ->get();

        $porLineaAm = [];
        foreach ($hijas as $eti) {
            $amId = (int) ($eti->origen_linea_id ?: $eti->articulo_movimiento_id);
            if ($amId <= 0) {
                continue;
            }
            $porLineaAm[$amId][] = $eti;
        }

        $out = [];
        foreach ($lineas->values() as $idx => $linea) {
            $lista = $porLineaAm[(int) $linea->id] ?? [];
            if ($lista === []) {
                continue;
            }
            /** @var Stock_Etiqueta $primera */
            $primera = $lista[0];
            $unidades = [];
            foreach ($lista as $i => $eti) {
                $unidades[] = [
                    'nro_apertura' => (int) ($eti->anita_nro_apertura ?: ($i + 1)),
                    'cant_pieza' => (float) $eti->cant_pieza,
                    'peso_bruto' => (float) $eti->peso_bruto,
                    'peso_tara' => max(0, (float) $eti->peso_bruto - (float) $eti->peso_neto),
                    'peso_neto' => (float) $eti->peso_neto,
                    'fecha_vto' => optional($eti->fecha_vto)->format('Y-m-d') ?: '',
                ];
            }
            $out[$idx] = [
                'separa_unidadmedida_id' => (int) ($primera->separa_unidadmedida_id ?: SurmarUnidadmedidaSeparaSupport::idDefault()),
                'cant_unid_separa' => max(count($unidades), (int) ($primera->cant_unid_separa ?: 1)),
                'unidades' => $unidades,
            ];
        }

        return $out;
    }

    /**
     * @param  array<int, mixed>  $idsPorLinea
     * @return list<list<array<string, mixed>>>
     */
    public function hidratarPayloadsPorLinea(array $idsPorLinea): array
    {
        $idsFlat = [];
        foreach ($idsPorLinea as $lista) {
            if (! is_array($lista)) {
                $lista = [$lista];
            }
            foreach ($lista as $v) {
                if (is_array($v) && isset($v['etiqueta_id'])) {
                    $id = (int) $v['etiqueta_id'];
                } else {
                    $id = (int) $v;
                }
                if ($id > 0) {
                    $idsFlat[$id] = $id;
                }
            }
        }

        $etiquetas = $idsFlat === []
            ? collect()
            : Stock_Etiqueta::query()
                ->with(['articulos:id,sku,descripcion,grupocarne,tipocarne', 'depositos:id,codigo,nombre', 'unidadesmedida:id,abreviatura,nombre'])
                ->where('empresa_id', SurmarSupport::EMPRESA_ID)
                ->whereIn('id', array_values($idsFlat))
                ->get()
                ->keyBy('id');

        $out = [];
        $maxIdx = -1;
        foreach ($idsPorLinea as $idx => $lista) {
            $idx = (int) $idx;
            $maxIdx = max($maxIdx, $idx);
            if (! is_array($lista)) {
                $lista = [$lista];
            }
            $payloads = [];
            foreach ($lista as $v) {
                if (is_array($v) && isset($v['etiqueta_id']) && isset($v['sku'])) {
                    $payloads[] = $v;
                    continue;
                }
                $id = is_array($v) ? (int) ($v['etiqueta_id'] ?? 0) : (int) $v;
                $eti = $etiquetas->get($id);
                if ($eti) {
                    $payloads[] = SurmarEtiquetaLookupSupport::payload($eti);
                }
            }
            $out[$idx] = $payloads;
        }

        $ordenado = [];
        for ($i = 0; $i <= $maxIdx; $i++) {
            $ordenado[$i] = $out[$i] ?? [];
        }

        return array_values($ordenado);
    }

    /**
     * @param  array<int, list<int>>  $porLinea
     */
    private function assertEtiquetasPorLineaCompletas(array $porLinea, int $cantLineas, string $abrev): void
    {
        if ($cantLineas <= 0) {
            throw ValidationException::withMessages([
                'etiquetas_consumo_linea' => 'Debe piquear etiquetas disponibles para '.$abrev.'.',
            ]);
        }

        $faltan = [];
        for ($i = 0; $i < $cantLineas; $i++) {
            if (($porLinea[$i] ?? []) === []) {
                $faltan[] = (string) ($i + 1);
            }
        }
        if ($faltan !== []) {
            throw ValidationException::withMessages([
                'etiquetas_consumo_linea' => 'Surmar '.$abrev.': cada ítem debe tener al menos una etiqueta. Faltan renglón(es): '.implode(', ', $faltan).'.',
            ]);
        }
    }

    /**
     * El uso en AP, DES o TRA no cierra la etiqueta: puede volver a leerse.
     * Al revertir un movimiento, una CONSUMIDA vieja vuelve a DISPONIBLE.
     *
     * @param  list<int>  $etiquetaIds
     */
    private function sincronizarEstadoTrasConsumos(array $etiquetaIds): int
    {
        $reactivadas = 0;
        foreach ($etiquetaIds as $etiquetaId) {
            $etiquetaId = (int) $etiquetaId;
            if ($etiquetaId <= 0) {
                continue;
            }
            $reactivadas += (int) Stock_Etiqueta::query()
                ->where('empresa_id', SurmarSupport::EMPRESA_ID)
                ->whereKey($etiquetaId)
                ->where('estado', SurmarSupport::ESTADO_CONSUMIDA)
                ->update(['estado' => SurmarSupport::ESTADO_DISPONIBLE, 'updated_at' => now()]);
        }

        return $reactivadas;
    }

    private function etiquetaUsableEnMovimiento(Stock_Etiqueta $eti): bool
    {
        return $eti->estado !== SurmarSupport::ESTADO_ANULADA;
    }

    public static function esLineaSalidaDesEtiqueta(?string $concepto): bool
    {
        return is_string($concepto) && preg_match('/^DES etiqueta #\d+/', $concepto) === 1;
    }

    /** @param  array<string, mixed>  $data */
    private function resolverLote(array $data, int $refId): string
    {
        $loteCab = trim((string) ($data['lote'] ?? ''));
        if ($loteCab === '' || strtoupper($loteCab) === 'LOTE DE ALTA') {
            return now()->format('Ymd').'-'.$refId;
        }

        return $loteCab;
    }

    private function grabarSalidaDesEtiqueta(
        MovimientoStock $movimiento,
        Tipotransaccion_Stock $tipo,
        Stock_Etiqueta $eti,
        string $fecha,
        int $depositoForm,
        string $lote,
    ): void {
        $depositoId = (int) ($eti->deposito_id ?: $depositoForm);
        if ($depositoId <= 0) {
            throw ValidationException::withMessages([
                'etiquetas_consumo_id' => 'Etiqueta #'.$eti->id.' sin depósito para salida DES.',
            ]);
        }
        $peso = abs((float) $eti->peso_neto);
        if ($peso <= 0) {
            $peso = abs((float) $eti->cant_pieza);
        }
        if ($peso <= 0) {
            return;
        }

        $this->articuloMovimientoService->guardaArticuloMovimiento('create', [
            'fecha' => $fecha,
            'fechajornada' => $fecha,
            'tipotransaccion_stock_id' => $tipo->id,
            'movimientostock_id' => $movimiento->id,
            'deposito_id' => $depositoId,
            'lote' => $lote,
            'articulo_id' => $eti->articulo_id,
            'concepto' => 'DES etiqueta #'.$eti->id,
            'cantidad' => -$peso,
            'cantidad_ya_firmada' => true,
            'precio' => 0,
            'costo' => 0,
            'descuento' => 0,
            'pieza' => abs((float) $eti->cant_pieza),
            'caja' => 0,
            'listaprecio_id' => null,
            'moneda_id' => null,
            'incluyeimpuesto' => null,
            'loteimportacion_id' => null,
        ], []);
    }
}
