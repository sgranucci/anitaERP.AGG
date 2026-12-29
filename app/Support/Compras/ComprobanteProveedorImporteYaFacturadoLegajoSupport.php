<?php

namespace App\Support\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Comprobante_Proveedor_Recepcion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Importe ya facturado contra COM, para restar de la provisión disponible.
 *
 * Dos mundos que no se pueden mezclar a ciegas:
 * - Telefónica (OC no anticipada / FC mensuales): restar solo FC con pivot a las
 *   COM asignadas. Restar todo el legajo deja la provisión mensual en 0.
 * - Anticipo 50/50 (OC anticipada): la 1ª mitad suele ir sin COM (sin pivot) y la
 *   2ª contra la COM completa. Hay que restar también esas anticipadas sin COM
 *   del mismo legajo; si no, la 2ª dispara falso “fuera de tolerancia”.
 *   Con entregas parciales se resta solo la parte del anticipo que tomó cada COM
 *   ({@see AnticipoProrrateoComSupport}), no el anticipo entero en todas.
 *
 * Usar {@see sumarComparableParaProvisionCom()} en controles/asiento. No volver a
 * usar solo {@see sumarComparableEnLegajo()} ni solo {@see sumarComparableEnRecepciones()}.
 *
 * Cada factura previa se convierte a la moneda de la factura actual (motor de
 * moneda: manda la factura; cada documento usa su propia cotización).
 */
final class ComprobanteProveedorImporteYaFacturadoLegajoSupport
{
    /**
     * Facturas contabilizadas de todo el legajo.
     * No usar en el cartel ni para comparar provisión COM: resta facturas de otras
     * recepciones y marca un falso “fuera de tolerancia”.
     *
     * @return array{
     *     importe: float,
     *     cantidad: int,
     *     items: list<array{id: int, etiqueta: string, importe: float, signo: string}>
     * }
     */
    public static function sumarComparableEnLegajo(
        int $ordencompraId,
        ?int $excluirComprobanteId = null,
        int $monedaDestinoId = 1,
        mixed $cotizacionDestino = 1.0,
        mixed $fechaDestino = null,
        bool $convertirADestino = false,
        bool $conversionEstricta = false,
        bool $comparableTopeOc = false,
    ): array {
        $vacio = ['importe' => 0.0, 'cantidad' => 0, 'items' => []];
        if ($ordencompraId <= 0) {
            return $vacio;
        }

        $query = self::queryContabilizados()
            ->where('ordencompra_id', $ordencompraId);

        if ($excluirComprobanteId !== null && $excluirComprobanteId > 0) {
            $query->where('id', '!=', $excluirComprobanteId);
        }

        return self::acumular(
            $query->orderBy('id')->get(),
            $monedaDestinoId,
            $cotizacionDestino,
            $fechaDestino,
            $convertirADestino,
            $conversionEstricta,
            $comparableTopeOc,
        );
    }

    /**
     * Ya facturado a descontar de la provisión de las COM seleccionadas.
     *
     * Siempre: FC imputadas a esas COM (pivot).
     * Si $incluirAnticipadasSinCom (OC anticipada): + FC contabilizadas del mismo
     * legajo sin ninguna COM (1ª mitad anticipada del 50/50), en la parte que les toca
     * a las COM seleccionadas cuando la OC prorratea el anticipo.
     *
     * No incluye FC del legajo vinculadas a otras COM (meses Telefónica).
     *
     * @param  list<int|string>  $recepcionIds
     * @return array{
     *     importe: float,
     *     cantidad: int,
     *     items: list<array{id: int, etiqueta: string, importe: float, signo: string}>
     * }
     */
    public static function sumarComparableParaProvisionCom(
        array $recepcionIds,
        int $ordencompraId,
        bool $incluirAnticipadasSinCom,
        ?int $excluirComprobanteId = null,
        int $monedaDestinoId = 1,
        mixed $cotizacionDestino = 1.0,
        mixed $fechaDestino = null,
    ): array {
        $enCom = self::sumarComparableEnRecepciones(
            $recepcionIds,
            $excluirComprobanteId,
            $monedaDestinoId,
            $cotizacionDestino,
            $fechaDestino,
        );

        if (! $incluirAnticipadasSinCom || $ordencompraId <= 0) {
            return $enCom;
        }

        $anticipadas = self::sumarComparableAnticipadasSinCom(
            $ordencompraId,
            $excluirComprobanteId,
            $monedaDestinoId,
            $cotizacionDestino,
            $fechaDestino,
        );
        $anticipoPorCom = AnticipoProrrateoComSupport::porRecepcion(
            $ordencompraId,
            (float) $anticipadas['importe'],
            $monedaDestinoId,
            $cotizacionDestino,
            $fechaDestino,
        );
        if ($anticipoPorCom !== null) {
            $anticipadas = self::escalarAcumulado($anticipadas, array_sum(
                array_intersect_key($anticipoPorCom, array_flip(self::normalizarIds($recepcionIds)))
            ));
        }

        return self::fusionarAcumulados($enCom, $anticipadas);
    }

    /**
     * Facturas contabilizadas imputadas a las COM indicadas, en moneda destino.
     *
     * Un comprobante ligado a más de una COM seleccionada se cuenta una sola vez.
     *
     * @param  list<int|string>  $recepcionIds
     * @return array{
     *     importe: float,
     *     cantidad: int,
     *     items: list<array{id: int, etiqueta: string, importe: float, signo: string}>
     * }
     */
    public static function sumarComparableEnRecepciones(
        array $recepcionIds,
        ?int $excluirComprobanteId = null,
        int $monedaDestinoId = 1,
        mixed $cotizacionDestino = 1.0,
        mixed $fechaDestino = null,
    ): array {
        $vacio = ['importe' => 0.0, 'cantidad' => 0, 'items' => []];
        $ids = self::normalizarIds($recepcionIds);
        if ($ids === [] || ! self::hayTablaPivot()) {
            return $vacio;
        }

        $cpIds = Comprobante_Proveedor_Recepcion::query()
            ->whereIn('recepcion_proveedor_id', $ids)
            ->pluck('comprobante_proveedor_id')
            ->map(static fn ($id) => (int) $id)
            ->unique()
            ->filter(static fn (int $id) => $id > 0)
            ->values()
            ->all();
        if ($cpIds === []) {
            return $vacio;
        }

        $query = self::queryContabilizados()->whereIn('id', $cpIds);
        if ($excluirComprobanteId !== null && $excluirComprobanteId > 0) {
            $query->where('id', '!=', $excluirComprobanteId);
        }

        return self::acumular(
            $query->orderBy('id')->get(),
            $monedaDestinoId,
            $cotizacionDestino,
            $fechaDestino,
            true,
        );
    }

    /**
     * Contabilizadas del legajo sin fila en pivot COM (factura anticipada / sin recepción).
     *
     * @return array{
     *     importe: float,
     *     cantidad: int,
     *     items: list<array{id: int, etiqueta: string, importe: float, signo: string}>
     * }
     */
    public static function sumarComparableAnticipadasSinCom(
        int $ordencompraId,
        ?int $excluirComprobanteId = null,
        int $monedaDestinoId = 1,
        mixed $cotizacionDestino = 1.0,
        mixed $fechaDestino = null,
        bool $conversionEstricta = false,
        bool $comparableTopeOc = false,
    ): array {
        $vacio = ['importe' => 0.0, 'cantidad' => 0, 'items' => []];
        if ($ordencompraId <= 0) {
            return $vacio;
        }

        $query = self::queryContabilizados()
            ->where('ordencompra_id', $ordencompraId);

        if ($excluirComprobanteId !== null && $excluirComprobanteId > 0) {
            $query->where('id', '!=', $excluirComprobanteId);
        }

        if (self::hayTablaPivot()) {
            $query->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('comprobante_proveedor_recepcion')
                    ->whereColumn(
                        'comprobante_proveedor_recepcion.comprobante_proveedor_id',
                        'comprobante_proveedor.id'
                    );
            });
        }

        return self::acumular(
            $query->orderBy('id')->get(),
            $monedaDestinoId,
            $cotizacionDestino,
            $fechaDestino,
            true,
            $conversionEstricta,
            $comparableTopeOc,
        );
    }

    /**
     * Une dos acumulados sin duplicar el mismo comprobante.
     *
     * @param  array{importe: float, cantidad: int, items: list<array{id: int, etiqueta: string, importe: float, signo: string}>}  $a
     * @param  array{importe: float, cantidad: int, items: list<array{id: int, etiqueta: string, importe: float, signo: string}>}  $b
     * @return array{importe: float, cantidad: int, items: list<array{id: int, etiqueta: string, importe: float, signo: string}>}
     */
    public static function fusionarAcumulados(array $a, array $b): array
    {
        $porId = [];
        foreach (array_merge($a['items'] ?? [], $b['items'] ?? []) as $item) {
            $id = (int) ($item['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $porId[$id] = $item;
        }

        $items = array_values($porId);
        $importe = 0.0;
        foreach ($items as $item) {
            $importe += (float) ($item['importe'] ?? 0);
        }

        return [
            'importe' => round($importe, 2),
            'cantidad' => count($items),
            'items' => $items,
        ];
    }

    /**
     * Lleva un acumulado a otro importe total, repartido entre sus comprobantes.
     *
     * @param  array{importe: float, cantidad: int, items: list<array{id: int, etiqueta: string, importe: float, signo: string}>}  $acumulado
     * @return array{importe: float, cantidad: int, items: list<array{id: int, etiqueta: string, importe: float, signo: string}>}
     */
    public static function escalarAcumulado(array $acumulado, float $importe): array
    {
        $importe = round($importe, 2);
        $total = (float) $acumulado['importe'];
        if (abs($total) < 0.005 || abs($importe) < 0.005) {
            return ['importe' => 0.0, 'cantidad' => 0, 'items' => []];
        }

        $items = $acumulado['items'];
        $asignado = 0.0;
        $ultimo = count($items) - 1;
        foreach ($items as $i => $item) {
            $parte = $i === $ultimo
                ? round($importe - $asignado, 2)
                : round((float) $item['importe'] * $importe / $total, 2);
            $asignado = round($asignado + $parte, 2);
            $items[$i]['importe'] = $parte;
        }

        return ['importe' => $importe, 'cantidad' => count($items), 'items' => $items];
    }

    /**
     * Suma anticipadas sin COM al ya-facturado de cada COM (solo OC anticipada).
     * Sirve para remanente por COM en reserva/autoasignación del 50/50.
     *
     * @param  array<int, float>  $yaPorRecepcion
     * @return array<int, float>
     */
    public static function sumarAnticipadasSinComAPorRecepcion(
        array $yaPorRecepcion,
        int $ordencompraId,
        bool $incluirAnticipadasSinCom,
        ?int $excluirComprobanteId = null,
        int $monedaDestinoId = 1,
        mixed $cotizacionDestino = 1.0,
        mixed $fechaDestino = null,
    ): array {
        if (! $incluirAnticipadasSinCom || $ordencompraId <= 0 || $yaPorRecepcion === []) {
            return $yaPorRecepcion;
        }

        $extra = (float) self::sumarComparableAnticipadasSinCom(
            $ordencompraId,
            $excluirComprobanteId,
            $monedaDestinoId,
            $cotizacionDestino,
            $fechaDestino,
        )['importe'];
        if (abs($extra) < 0.005) {
            return $yaPorRecepcion;
        }

        $anticipoPorCom = AnticipoProrrateoComSupport::porRecepcion(
            $ordencompraId,
            $extra,
            $monedaDestinoId,
            $cotizacionDestino,
            $fechaDestino,
        );
        foreach ($yaPorRecepcion as $id => $ya) {
            $anticipo = $anticipoPorCom === null ? $extra : (float) ($anticipoPorCom[(int) $id] ?? 0);
            $yaPorRecepcion[$id] = round((float) $ya + $anticipo, 2);
        }

        return $yaPorRecepcion;
    }

    /**
     * Facturas ya imputadas a cada COM (misma moneda destino), sin la factura en edición.
     * Un comprobante ligado a dos COM aparece en ambas; al sumar la selección hay que
     * contarlo una sola vez.
     *
     * @param  list<int|string>  $recepcionIds
     * @return array<int, list<array{id: int, etiqueta: string, importe: float, signo: string}>>
     */
    public static function detallePorRecepcion(
        array $recepcionIds,
        ?int $excluirComprobanteId = null,
        int $monedaDestinoId = 1,
        mixed $cotizacionDestino = 1.0,
        mixed $fechaDestino = null,
    ): array {
        $ids = self::normalizarIds($recepcionIds);
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [];
        }
        if ($ids === [] || ! self::hayTablaPivot()) {
            return $out;
        }

        $pivotes = Comprobante_Proveedor_Recepcion::query()
            ->whereIn('recepcion_proveedor_id', $ids)
            ->get(['comprobante_proveedor_id', 'recepcion_proveedor_id']);
        $cpIds = $pivotes->pluck('comprobante_proveedor_id')
            ->map(static fn ($id) => (int) $id)
            ->unique()
            ->filter(static fn (int $id) => $id > 0)
            ->values()
            ->all();
        if ($cpIds === []) {
            return $out;
        }

        $query = self::queryContabilizados()->whereIn('id', $cpIds);
        if ($excluirComprobanteId !== null && $excluirComprobanteId > 0) {
            $query->where('id', '!=', $excluirComprobanteId);
        }

        $cps = $query->get()->keyBy('id');
        $vistos = [];
        foreach ($pivotes as $pivote) {
            $cp = $cps->get((int) $pivote->comprobante_proveedor_id);
            if (! $cp) {
                continue;
            }
            $rid = (int) $pivote->recepcion_proveedor_id;
            if (! array_key_exists($rid, $out)) {
                continue;
            }
            $cpId = (int) $cp->id;
            if (isset($vistos[$rid][$cpId])) {
                continue;
            }
            $vistos[$rid][$cpId] = true;
            $signo = (string) ($cp->tipotransaccion_compras->signo ?? 'S');
            $esNc = ComprobanteProveedorImputacionApSupport::esNotaCredito($signo);
            $out[$rid][] = [
                'id' => $cpId,
                'etiqueta' => trim(sprintf(
                    '%s %04d-%08d',
                    $cp->letra ?: 'FC',
                    (int) ($cp->sucursal ?? 0),
                    (int) ($cp->numerocomprobante ?? 0)
                )),
                'importe' => self::comparableDeComprobante(
                    $cp,
                    $monedaDestinoId,
                    $cotizacionDestino,
                    $fechaDestino,
                    true,
                ),
                'signo' => $esNc ? 'R' : 'S',
            ];
        }

        return $out;
    }

    /**
     * Importe ya facturado por cada COM (misma moneda destino).
     * Un CP ligado a dos COM se suma en ambas al evaluar cada una por separado.
     *
     * @param  list<int|string>  $recepcionIds
     * @return array<int, float>
     */
    public static function importePorRecepcion(
        array $recepcionIds,
        ?int $excluirComprobanteId = null,
        int $monedaDestinoId = 1,
        mixed $cotizacionDestino = 1.0,
        mixed $fechaDestino = null,
    ): array {
        $out = [];
        foreach (self::detallePorRecepcion(
            $recepcionIds,
            $excluirComprobanteId,
            $monedaDestinoId,
            $cotizacionDestino,
            $fechaDestino,
        ) as $id => $items) {
            $suma = 0.0;
            foreach ($items as $item) {
                $suma += (float) ($item['importe'] ?? 0);
            }
            $out[(int) $id] = round($suma, 2);
        }

        return $out;
    }

    /**
     * Provisión COM aún disponible para la factura actual (no negativa).
     */
    public static function provisionDisponible(float $provisionCom, float $yaFacturadoComparable): float
    {
        return max(0.0, round($provisionCom - $yaFacturadoComparable, 2));
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<Comprobante_Proveedor>
     */
    private static function queryContabilizados()
    {
        return Comprobante_Proveedor::query()
            ->with([
                'comprobante_proveedor_conceptos.concepto_ivacompras',
                'comprobante_proveedor_recepciones.recepcion_proveedores:id,impuesto_interno',
                'tipotransaccion_compras:id,signo,abreviatura',
                'proveedores:id,condicioniva_id',
            ])
            ->where(function ($q) {
                $q->where('estado', ComprobanteProveedorEstados::CONTABILIZADO)
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('asiento_id')->where('asiento_id', '>', 0);
                    });
            })
            ->where(function ($q) {
                $q->whereNull('estado')
                    ->orWhereRaw('UPPER(TRIM(estado)) != ?', [ComprobanteProveedorEstados::ANULADO]);
            });
    }

    /**
     * @param  Collection<int, Comprobante_Proveedor>  $rows
     * @return array{
     *     importe: float,
     *     cantidad: int,
     *     items: list<array{id: int, etiqueta: string, importe: float, signo: string}>
     * }
     */
    private static function acumular(
        Collection $rows,
        int $monedaDestinoId = 1,
        mixed $cotizacionDestino = 1.0,
        mixed $fechaDestino = null,
        bool $convertirADestino = false,
        bool $conversionEstricta = false,
        bool $comparableTopeOc = false,
    ): array {
        $vacio = ['importe' => 0.0, 'cantidad' => 0, 'items' => []];
        if ($rows->isEmpty()) {
            return $vacio;
        }

        $importe = 0.0;
        $items = [];
        foreach ($rows as $cp) {
            $monto = self::comparableDeComprobante(
                $cp,
                $monedaDestinoId,
                $cotizacionDestino,
                $fechaDestino,
                $convertirADestino,
                $conversionEstricta,
                $comparableTopeOc,
            );
            $signo = (string) ($cp->tipotransaccion_compras->signo ?? 'S');
            $esNc = ComprobanteProveedorImputacionApSupport::esNotaCredito($signo);
            $importe += $monto;
            $items[] = [
                'id' => (int) $cp->id,
                'etiqueta' => trim(sprintf(
                    '%s %04d-%08d',
                    $cp->letra ?: 'FC',
                    (int) ($cp->sucursal ?? 0),
                    (int) ($cp->numerocomprobante ?? 0)
                )),
                'importe' => $monto,
                'signo' => $esNc ? 'R' : 'S',
            ];
        }

        return [
            'importe' => round($importe, 2),
            'cantidad' => count($items),
            'items' => $items,
        ];
    }

    private static function comparableDeComprobante(
        Comprobante_Proveedor $cp,
        int $monedaDestinoId,
        mixed $cotizacionDestino,
        mixed $fechaDestino,
        bool $convertirADestino,
        bool $conversionEstricta = false,
        bool $comparableTopeOc = false,
    ): float {
        $signo = (string) ($cp->tipotransaccion_compras->signo ?? 'S');
        $esNc = ComprobanteProveedorImputacionApSupport::esNotaCredito($signo);
        $total = (float) ($cp->total ?? 0);
        $conceptos = $cp->comprobante_proveedor_conceptos ?? [];

        if ($comparableTopeOc) {
            // Tope / % anticipo vs total OC (neto+IVA): no sumar percepciones.
            $meta = ComprobanteProveedorImporteComparacionComSupport::importeParaCompararConTotalOc(
                $total,
                $conceptos,
            );
        } else {
            $condicionIva = isset($cp->proveedores)
                ? (int) ($cp->proveedores->condicioniva_id ?? 0)
                : null;
            if ($condicionIva !== null && $condicionIva <= 0) {
                $condicionIva = null;
            }

            $incluirIi = ComprobanteProveedorImporteComparacionComSupport::provisionIncluyeImpuestoInterno(
                ($cp->comprobante_proveedor_recepciones ?? collect())->map(
                    static fn ($vinculo) => $vinculo->recepcion_proveedores ?? null
                )
            );
            $meta = ComprobanteProveedorImporteComparacionComSupport::importeParaCompararConRecepcion(
                (string) ($cp->letra ?? ''),
                $condicionIva,
                $total,
                (float) ($cp->subtotal ?? 0),
                $conceptos,
                $incluirIi,
            );
        }
        $monto = round((float) $meta['importe'], 2);
        if ($esNc) {
            $monto = -abs($monto);
        } else {
            $monto = abs($monto);
        }

        if (! $convertirADestino) {
            return $monto;
        }

        $args = [
            $monto,
            (int) ($cp->moneda_id ?: 1),
            (float) ($cp->cotizacion ?: 0),
            $cp->fechacomprobante ?? null,
            $monedaDestinoId,
            $cotizacionDestino,
            $fechaDestino,
            'factura ya imputada al legajo',
            'moneda de la OC',
        ];

        // Tope OC / % anticipo: sin cotización no se puede mezclar monedas.
        return $conversionEstricta
            ? ComprobanteProveedorMonedaMotor::convertir(...$args)
            : ComprobanteProveedorMonedaMotor::convertirTolerante(...$args);
    }

    /** @param  list<int|string>  $recepcionIds */
    private static function normalizarIds(array $recepcionIds): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $recepcionIds),
            static fn (int $id) => $id > 0
        )));
    }

    private static function hayTablaPivot(): bool
    {
        return Schema::hasTable('comprobante_proveedor_recepcion');
    }
}
