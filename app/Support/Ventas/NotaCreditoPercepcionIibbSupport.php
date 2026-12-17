<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Models\Configuracion\Provincia;
use App\Models\Ventas\Tipotransaccion;
use App\Models\Ventas\Venta;
use App\Support\Caja\CobranzaDescuentoConfigSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\PercepcionIibbJurisdiccionEntregaSupport;
use App\Support\Configuracion\PercepcionNoCategorizadoSupport;
use App\Support\Configuracion\RegimenPercepcionSupport;
use App\Support\Configuracion\Sircip\SircipConceptoSupport;

/**
 * Percepciones IIBB en nota de crédito de mostrador administración:
 * se heredan de la factura origen y se prorratean por neto gravado.
 *
 * Buenos Aires (902): solo en anulación completa (NC total del origen o
 * fce_anulacion=S). NC parcial / ajuste: sin percepción BA.
 *
 * CABA (901), AGIP RG 352/2022 arts. 20 y 21: solo anulación completa, y
 * solo si la nota cae en el período de la factura o en los dos períodos
 * mensuales siguientes. Parcial, descuento (NCP) o fuera de plazo: sin 901.
 *
 * SIRCIP (texto «SIRCIP» en el concepto): solo anulación completa.
 * Parcial / ajuste / NCP: sin devolución SIRCIP (decisión operativa El Bierzo).
 * El resto de las jurisdicciones se prorratea.
 *
 * NC = tipotransaccion.operacion = C (NCG/NCE pueden tener signo S en AGG).
 * Corre en AGG (y el resto) en facturación mostrador admin y en la NC de
 * facturación local con factura origen. No entra en el resto del POS
 * (gastronomía / estacionamiento / canje).
 * No aplica a facturas / ND.
 */
final class NotaCreditoPercepcionIibbSupport
{
    public const FLAG_ES_NC = 'es_nota_credito';

    public const FLAG_VENTA_ORIGEN = 'venta_origen_id';

    /** Payload de NC de descuento en cobranza (NCP). */
    public const FLAG_NCP = 'origen_cobranza_ncp';

    /** @var array<int, array{filas: list<array<string, mixed>>, neto: float, fecha: ?string}|null> */
    private static array $origenCache = [];

    /**
     * @param  array<string, mixed>  $dataCliente
     */
    public static function corresponde(array $dataCliente): bool
    {
        if (empty($dataCliente[self::FLAG_ES_NC])) {
            return false;
        }

        return self::ventaOrigenId($dataCliente) > 0;
    }

    /**
     * @param  array<string, mixed>  $dataCliente
     */
    public static function esNotaCreditoMostrador(array $dataCliente): bool
    {
        return ! empty($dataCliente[self::FLAG_ES_NC]);
    }

    /**
     * Anulación completa: FCE opc.22 = S, o NC que cubre ≥99,9 % del neto origen.
     *
     * @param  array<string, mixed>  $dataCliente
     */
    public static function esAnulacionCompleta(array $dataCliente, float $factor = 0.0): bool
    {
        $anul = strtoupper(trim((string) ($dataCliente['fce_anulacion'] ?? '')));
        if ($anul === 'S') {
            return true;
        }

        return $factor >= 0.999;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function anexarOrigenSiCorresponde(array &$datosCliente, array $data, bool $esMostradorAdmin): void
    {
        if (! empty($data[self::FLAG_NCP])) {
            $datosCliente[self::FLAG_NCP] = true;
        }

        if (! $esMostradorAdmin) {
            return;
        }

        if (! self::payloadEsNotaCredito($data)) {
            return;
        }

        $datosCliente[self::FLAG_ES_NC] = true;

        $anul = ArcaFceNcMostradorSupport::normalizarAnulacion($data['fce_anulacion'] ?? null);
        if ($anul !== null) {
            $datosCliente['fce_anulacion'] = $anul;
        }

        $origenId = (int) ($data['venta_origen_id'] ?? $data['venta_id'] ?? 0);
        if ($origenId > 0) {
            $datosCliente[self::FLAG_VENTA_ORIGEN] = $origenId;
        }

        $fechaNota = self::fechaTexto($data['fechafactura'] ?? $data['fecha'] ?? null);
        if ($fechaNota !== null) {
            $datosCliente['fechafactura'] = $fechaNota;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function payloadEsNotaCredito(array $data): bool
    {
        // Frontend / tests pueden mandar la operación sin hidratar el ABM.
        if (array_key_exists('tipotransaccion_operacion', $data)) {
            return strtoupper(trim((string) $data['tipotransaccion_operacion'])) === 'C';
        }

        $tipoId = (int) ($data['tipotransaccion_id'] ?? 0);
        if ($tipoId > 0) {
            $tipo = Tipotransaccion::query()->find($tipoId);

            return $tipo !== null && $tipo->esNotaCredito();
        }

        // Legacy: algunos POS mandan solo el signo contable.
        if (isset($data['tipotransaccion_signo'])) {
            return (string) $data['tipotransaccion_signo'] === 'R';
        }

        return false;
    }

    /**
     * Percepciones a liquidar en la NC. null = no aplica (seguir recálculo).
     * Lista vacía = la factura origen no percibió; no inventar.
     *
     * @param  array<string, mixed>  $dataCliente
     * @return list<array<string, mixed>>|null
     */
    public static function paraNotaCredito(array $dataCliente, float $netoNc): ?array
    {
        if (self::ncpOmitePercepcionIibb($dataCliente)) {
            return [];
        }

        if (! self::corresponde($dataCliente)) {
            return null;
        }

        if (array_key_exists('percepciones_iibb_origen', $dataCliente)
            && is_array($dataCliente['percepciones_iibb_origen'])) {
            $filas = self::extraerFilasIibb($dataCliente['percepciones_iibb_origen']);

            return self::prorratearFilas(
                $filas,
                $netoNc,
                self::netoOrigen($filas),
                $dataCliente
            );
        }

        return self::desdeOrigen(self::ventaOrigenId($dataCliente), $netoNc, $dataCliente);
    }

    /**
     * Quita Buenos Aires si la NC no es anulación completa, CABA si no
     * cumple AGIP (anulación completa dentro de los dos períodos siguientes)
     * y SIRCIP si no es anulación completa (ni NCP).
     *
     * @param  list<array<string, mixed>>  $filas
     * @param  array<string, mixed>  $dataCliente
     * @return list<array<string, mixed>>
     */
    public static function aplicarReglaBuenosAires(array $filas, array $dataCliente, float $factor = 0.0): array
    {
        if (! self::esNotaCreditoMostrador($dataCliente)) {
            return $filas;
        }

        $incluirBa = self::esAnulacionCompleta($dataCliente, $factor);
        $incluirCaba = self::incluirCaba($dataCliente, $factor);
        $incluirSircip = self::incluirSircip($dataCliente, $factor);
        if ($incluirBa && $incluirCaba && $incluirSircip) {
            return $filas;
        }

        $out = [];
        foreach ($filas as $fila) {
            $arr = self::filaComoArray($fila);
            if (! $incluirBa && self::esFilaBuenosAires($arr)) {
                continue;
            }
            if (! $incluirCaba && self::esFilaCaba($arr)) {
                continue;
            }
            if (! $incluirSircip && self::esFilaSircip($arr)) {
                continue;
            }
            $out[] = $arr;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $dataCliente
     * @return list<array<string, mixed>>|null
     */
    public static function desdeOrigen(int $ventaOrigenId, float $netoNc, array $dataCliente = []): ?array
    {
        if ($ventaOrigenId <= 0) {
            return null;
        }

        $origen = self::cargarOrigen($ventaOrigenId);
        if ($origen === null) {
            return null;
        }

        if (self::fechaTexto($dataCliente['fecha_origen'] ?? null) === null && ($origen['fecha'] ?? null) !== null) {
            $dataCliente['fecha_origen'] = $origen['fecha'];
        }

        return self::prorratearFilas($origen['filas'], $netoNc, $origen['neto'], $dataCliente);
    }

    /**
     * @param  list<array<string, mixed>>  $filasOrigen
     * @param  array<string, mixed>  $dataCliente
     * @return list<array<string, mixed>>
     */
    public static function prorratearFilas(
        array $filasOrigen,
        float $netoNc,
        float $netoOrigen,
        array $dataCliente = []
    ): array {
        if ($filasOrigen === []) {
            return [];
        }

        $netoNc = round(max(0.0, $netoNc), 4);
        if ($netoNc < 0.00001) {
            return [];
        }

        $factor = self::factor($netoNc, $netoOrigen);
        if ($factor < 0.00001) {
            return [];
        }

        $esTotal = $factor >= 0.999;
        $incluirBa = self::esAnulacionCompleta($dataCliente, $factor);
        $incluirCaba = self::incluirCaba($dataCliente, $factor);
        $incluirSircip = self::incluirSircip($dataCliente, $factor);
        $out = [];
        foreach ($filasOrigen as $fila) {
            if (! $incluirBa && self::esFilaBuenosAires($fila)) {
                continue;
            }
            if (! $incluirCaba && self::esFilaCaba($fila)) {
                continue;
            }
            if (! $incluirSircip && self::esFilaSircip($fila)) {
                continue;
            }
            $importeOrigen = round((float) ($fila['importe'] ?? 0), 2);
            $baseOrigen = (float) ($fila['baseimponible'] ?? 0);
            $importe = $esTotal ? $importeOrigen : round($importeOrigen * $factor, 2);
            if (abs($importe) < 0.01) {
                continue;
            }
            $base = $esTotal
                ? ($baseOrigen > 0.00001 ? $baseOrigen : $netoNc)
                : round(($baseOrigen > 0.00001 ? $baseOrigen : $netoOrigen) * $factor, 2);

            $out[] = [
                'concepto' => (string) ($fila['concepto'] ?? ''),
                'tasa' => (float) ($fila['tasa'] ?? 0),
                'baseimponible' => $base,
                'jurisdiccion' => $fila['jurisdiccion'] ?? null,
                'provincia_id' => $fila['provincia_id'] ?? null,
                'importe' => $importe,
            ];
        }

        return $out;
    }

    public static function factor(float $netoNc, float $netoOrigen): float
    {
        if ($netoOrigen <= 0.00001) {
            return $netoNc > 0.00001 ? 1.0 : 0.0;
        }

        $factor = $netoNc / $netoOrigen;
        if ($factor < 0.0) {
            return 0.0;
        }
        if ($factor > 1.0) {
            return 1.0;
        }

        return $factor;
    }

    /**
     * @param  iterable<int, mixed>  $ventaImpuestos
     * @return list<array<string, mixed>>
     */
    public static function extraerFilasIibb(iterable $ventaImpuestos): array
    {
        $filas = [];
        foreach ($ventaImpuestos as $item) {
            $fila = self::filaComoArray($item);
            if ($fila === [] || ! self::esFilaIibb($fila)) {
                continue;
            }
            if (abs((float) ($fila['importe'] ?? 0)) < 0.01) {
                continue;
            }
            $filas[] = $fila;
        }

        return $filas;
    }

    /**
     * Pie completo de la factura (subtotal, IVA, logística, abasto, percepciones, total).
     * La anulación total de la NC lo copia: recalcular el neto de renglón deja afuera
     * conceptos que no son líneas (logística, abasto, percepción IVA).
     *
     * @param  iterable<int, mixed>  $ventaImpuestos
     * @return list<array<string, mixed>>
     */
    public static function pieDesdeImpuestos(iterable $ventaImpuestos): array
    {
        $filas = [];
        foreach ($ventaImpuestos as $item) {
            $fila = self::filaComoArray($item);
            if ($fila === [] || trim((string) ($fila['concepto'] ?? '')) === '') {
                continue;
            }
            $filas[] = [
                'concepto' => (string) ($fila['concepto'] ?? ''),
                'tasa' => (float) ($fila['tasa'] ?? 0),
                'baseimponible' => (float) ($fila['baseimponible'] ?? 0),
                'importe' => (float) ($fila['importe'] ?? 0),
                'provincia_id' => $fila['provincia_id'] ?? null,
                'es_iibb' => self::esFilaIibb($fila),
            ];
        }

        $filas = self::completarJurisdiccion($filas);
        if (EntornoEmpresaSupport::esElBierzo()) {
            $filas = LogisticaBierzoSupport::prepararConceptosTotalesParaImpresion($filas);
        }

        return $filas;
    }

    /**
     * @param  array<string, mixed>  $fila
     */
    public static function esFilaIibb(array $fila): bool
    {
        $concepto = trim((string) ($fila['concepto'] ?? ''));
        if ($concepto === '') {
            return false;
        }
        if (PercepcionNoCategorizadoSupport::esConcepto($concepto)) {
            return false;
        }
        if (RegimenPercepcionSupport::esConceptoPiva($concepto)
            || str_starts_with(mb_strtolower($concepto), 'perc. iva')) {
            return false;
        }

        $provinciaId = (int) ($fila['provincia_id'] ?? 0);
        if ($provinciaId > 0) {
            return true;
        }

        $c = mb_strtolower($concepto);

        return str_starts_with($c, 'perc.')
            || str_contains($c, 'percepcion iibb')
            || str_contains($c, 'perc. iibb');
    }

    /**
     * Buenos Aires IIBB = jurisdicción AFIP 902 (inamovible).
     *
     * @param  array<string, mixed>  $fila
     */
    public static function esFilaBuenosAires(array $fila): bool
    {
        return (int) ($fila['jurisdiccion'] ?? 0)
            === PercepcionIibbJurisdiccionEntregaSupport::JURISDICCION_BUENOS_AIRES;
    }

    /**
     * CABA IIBB = jurisdicción AFIP 901 (inamovible).
     *
     * @param  array<string, mixed>  $fila
     */
    public static function esFilaCaba(array $fila): bool
    {
        return (int) ($fila['jurisdiccion'] ?? 0)
            === PercepcionIibbJurisdiccionEntregaSupport::JURISDICCION_CABA;
    }

    /**
     * Renglón SIRCIP: se reconoce por el texto del concepto (misma regla que
     * libro IVA / asiento / DDJJ). No por jurisdicción: La Pampa puede tener
     * filas del régimen anterior sin «SIRCIP».
     *
     * @param  array<string, mixed>  $fila
     */
    public static function esFilaSircip(array $fila): bool
    {
        return SircipConceptoSupport::esConcepto((string) ($fila['concepto'] ?? ''));
    }

    /**
     * AGIP RG 352/2022 art. 20: la nota puede devolver la percepción si se
     * emite en el período de la factura o en los dos períodos mensuales
     * siguientes. Sin alguna de las dos fechas no se recorta (la anulación
     * total sigue heredando 901).
     */
    public static function cabaDentroDePlazo(mixed $fechaOrigen, mixed $fechaNota): bool
    {
        $origen = self::periodoYyyymm($fechaOrigen);
        $nota = self::periodoYyyymm($fechaNota);
        if ($origen === null || $nota === null) {
            return true;
        }

        $anio = intdiv($origen, 100);
        $mes = ($origen % 100) + 2;
        while ($mes > 12) {
            $mes -= 12;
            $anio++;
        }

        return $nota <= ($anio * 100 + $mes);
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     */
    public static function netoOrigen(array $filas): float
    {
        $max = 0.0;
        foreach ($filas as $fila) {
            $base = abs((float) ($fila['baseimponible'] ?? 0));
            if ($base > $max) {
                $max = $base;
            }
        }

        return $max;
    }

    /**
     * Percepciones IIBB de la factura origen, para el pie inmediato de la NC
     * en pantalla. Al grabar manda paraNotaCredito().
     *
     * @return array{filas: list<array<string, mixed>>, pie: list<array<string, mixed>>, neto: float, jurisdiccion_buenos_aires: int, jurisdiccion_caba: int, fecha_origen: ?string}
     */
    public static function payloadPreview(int $ventaOrigenId): array
    {
        $origen = $ventaOrigenId > 0 ? self::cargarOrigen($ventaOrigenId) : null;
        $filasOrigen = is_array($origen) ? ($origen['filas'] ?? []) : [];
        $filas = [];
        foreach ($filasOrigen as $fila) {
            $filas[] = [
                'concepto' => (string) ($fila['concepto'] ?? ''),
                'tasa' => (float) ($fila['tasa'] ?? 0),
                'baseimponible' => (float) ($fila['baseimponible'] ?? 0),
                'importe' => (float) ($fila['importe'] ?? 0),
                'provincia_id' => $fila['provincia_id'] ?? null,
                'jurisdiccion' => isset($fila['jurisdiccion']) ? (int) $fila['jurisdiccion'] : null,
            ];
        }

        return [
            'filas' => $filas,
            'pie' => is_array($origen) ? ($origen['pie'] ?? []) : [],
            'neto' => (float) (is_array($origen) ? ($origen['neto'] ?? 0) : 0),
            'jurisdiccion_buenos_aires' => PercepcionIibbJurisdiccionEntregaSupport::JURISDICCION_BUENOS_AIRES,
            'jurisdiccion_caba' => PercepcionIibbJurisdiccionEntregaSupport::JURISDICCION_CABA,
            'fecha_origen' => is_array($origen) ? ($origen['fecha'] ?? null) : null,
        ];
    }

    public static function olvidarCache(): void
    {
        self::$origenCache = [];
    }

    /**
     * NCP de cobranza sin percepción IIBB (config o override de test).
     *
     * @param  array<string, mixed>  $dataCliente
     */
    public static function ncpOmitePercepcionIibb(array $dataCliente): bool
    {
        if (empty($dataCliente[self::FLAG_NCP])) {
            return false;
        }
        if (array_key_exists('nc_percepcion_iibb', $dataCliente)) {
            return empty($dataCliente['nc_percepcion_iibb']);
        }

        return ! CobranzaDescuentoConfigSupport::ncPercibeIibb();
    }

    /**
     * @param  array<string, mixed>  $dataCliente
     */
    private static function ventaOrigenId(array $dataCliente): int
    {
        return (int) ($dataCliente[self::FLAG_VENTA_ORIGEN] ?? $dataCliente['venta_id'] ?? 0);
    }

    /**
     * @return array{filas: list<array<string, mixed>>, pie: list<array<string, mixed>>, neto: float, fecha: ?string}|null
     */
    private static function cargarOrigen(int $ventaOrigenId): ?array
    {
        if (array_key_exists($ventaOrigenId, self::$origenCache)) {
            return self::$origenCache[$ventaOrigenId];
        }

        $venta = Venta::query()
            ->with('venta_impuestos')
            ->find($ventaOrigenId);
        if (! $venta) {
            self::$origenCache[$ventaOrigenId] = null;

            return null;
        }

        $filas = self::extraerFilasIibb($venta->venta_impuestos);
        $filas = self::completarJurisdiccion($filas);
        self::$origenCache[$ventaOrigenId] = [
            'filas' => $filas,
            'pie' => self::pieDesdeImpuestos($venta->venta_impuestos),
            'neto' => self::netoOrigen($filas),
            'fecha' => self::fechaTexto($venta->fecha),
        ];

        return self::$origenCache[$ventaOrigenId];
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    private static function completarJurisdiccion(array $filas): array
    {
        $ids = [];
        foreach ($filas as $fila) {
            $id = (int) ($fila['provincia_id'] ?? 0);
            if ($id > 0 && ! isset($fila['jurisdiccion'])) {
                $ids[$id] = $id;
            }
        }
        if ($ids === []) {
            return $filas;
        }

        $juris = Provincia::query()
            ->whereIn('id', array_values($ids))
            ->pluck('jurisdiccion', 'id');

        foreach ($filas as $i => $fila) {
            $id = (int) ($fila['provincia_id'] ?? 0);
            if ($id > 0 && ! isset($fila['jurisdiccion']) && $juris->has($id)) {
                $filas[$i]['jurisdiccion'] = $juris->get($id);
            }
        }

        return $filas;
    }

    /**
     * CABA solo vuelve en anulación completa, dentro del plazo AGIP.
     * La NCP es un descuento: el art. 21 no restituye la percepción.
     *
     * @param  array<string, mixed>  $dataCliente
     */
    private static function incluirCaba(array $dataCliente, float $factor): bool
    {
        if (! empty($dataCliente[self::FLAG_NCP])) {
            return false;
        }
        if (! self::esAnulacionCompleta($dataCliente, $factor)) {
            return false;
        }

        return self::cabaDentroDePlazo(
            $dataCliente['fecha_origen'] ?? null,
            $dataCliente['fechafactura'] ?? null
        );
    }

    /**
     * SIRCIP solo vuelve en anulación completa. Parcial / ajuste / NCP: no.
     *
     * @param  array<string, mixed>  $dataCliente
     */
    private static function incluirSircip(array $dataCliente, float $factor): bool
    {
        if (! empty($dataCliente[self::FLAG_NCP])) {
            return false;
        }

        return self::esAnulacionCompleta($dataCliente, $factor);
    }

    public static function fechaTexto(mixed $fecha): ?string
    {
        if ($fecha instanceof \DateTimeInterface) {
            return $fecha->format('Y-m-d');
        }

        $s = trim((string) $fecha);
        if ($s === '') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
            return $m[1].'-'.$m[2].'-'.$m[3];
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $s, $m)) {
            return $m[3].'-'.$m[2].'-'.$m[1];
        }
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) {
            return $m[1].'-'.$m[2].'-'.$m[3];
        }

        return null;
    }

    public static function periodoYyyymm(mixed $fecha): ?int
    {
        $iso = self::fechaTexto($fecha);
        if ($iso === null) {
            return null;
        }

        return ((int) substr($iso, 0, 4)) * 100 + (int) substr($iso, 5, 2);
    }

    /**
     * @return array<string, mixed>
     */
    private static function filaComoArray(mixed $fila): array
    {
        if (is_array($fila)) {
            return $fila;
        }
        if (is_object($fila) && method_exists($fila, 'toArray')) {
            return $fila->toArray();
        }

        return is_object($fila) ? (array) $fila : [];
    }
}
