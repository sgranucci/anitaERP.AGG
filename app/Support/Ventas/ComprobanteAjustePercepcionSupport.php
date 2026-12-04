<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Models\Configuracion\Provincia;
use App\Models\Ventas\Tipotransaccion;
use App\Models\Ventas\Venta;
use App\Models\Ventas\Venta_Impuesto;
use App\Support\Configuracion\PercepcionNoCategorizadoSupport;
use App\Support\Configuracion\RegimenPercepcionSupport;
use App\Support\Configuracion\Sircip\SircipConceptoSupport;

/**
 * NC/ND fiscal de solo percepción (PIVA / IIBB) vinculada a una factura de mostrador.
 *
 * No altera el cálculo normal: solo actúa si el payload trae el FLAG.
 * Devolver = NC; cobrar = ND. Siempre fce_anulacion=N (ajuste, no anulación).
 */
final class ComprobanteAjustePercepcionSupport
{
    public const FLAG = 'ajuste_percepcion';

    public const FLAG_VENTA_ORIGEN = 'ajuste_percepcion_venta_origen_id';

    public const FLAG_ACCION = 'ajuste_percepcion_accion';

    public const FLAG_FILAS = 'ajuste_percepcion_filas';

    public const ACCION_DEVOLVER = 'devolver';

    public const ACCION_COBRAR = 'cobrar';

    /** AFIP factura => NC */
    private const NC_POR_FAC_AFIP = [
        1 => 3,
        6 => 8,
        11 => 13,
        51 => 53,
        201 => 203,
        206 => 208,
        211 => 213,
    ];

    /** AFIP factura => ND */
    private const ND_POR_FAC_AFIP = [
        1 => 2,
        6 => 7,
        11 => 12,
        51 => 52,
        201 => 202,
        206 => 207,
        211 => 212,
    ];

    /**
     * Preferidos del ajuste (B primero: alineado a Anita climov NDB/NCB).
     * El primero existente y compatible AFIP es el default del programa.
     */
    private const PREFERIDOS_NC = ['NCB', 'NCA', 'NCC', 'NCE', 'NCL'];

    private const PREFERIDOS_ND = ['NDB', 'NDA', 'NDC', 'NER', 'NDE'];

    /**
     * @param  array<string, mixed>  $data
     */
    public static function payloadEsAjuste(array $data): bool
    {
        return ! empty($data[self::FLAG]);
    }

    /**
     * @param  array<string, mixed>  $dataCliente
     */
    public static function activa(array $dataCliente): bool
    {
        return ! empty($dataCliente[self::FLAG]);
    }

    /**
     * @param  array<string, mixed>  $datosCliente
     * @param  array<string, mixed>  $data
     */
    public static function anexarEnDatosCliente(array &$datosCliente, array $data): void
    {
        if (! self::payloadEsAjuste($data)) {
            return;
        }

        $datosCliente[self::FLAG] = true;
        $datosCliente[self::FLAG_VENTA_ORIGEN] = (int) ($data[self::FLAG_VENTA_ORIGEN]
            ?? $data['venta_id']
            ?? 0);
        $accion = strtolower(trim((string) ($data[self::FLAG_ACCION] ?? self::ACCION_DEVOLVER)));
        $datosCliente[self::FLAG_ACCION] = $accion === self::ACCION_COBRAR
            ? self::ACCION_COBRAR
            : self::ACCION_DEVOLVER;
        $filas = $data[self::FLAG_FILAS] ?? [];
        $datosCliente[self::FLAG_FILAS] = is_array($filas) ? array_values($filas) : [];
        $datosCliente['fce_anulacion'] = 'N';
        $datosCliente[NotaCreditoPercepcionIibbSupport::FLAG_ES_NC] = $datosCliente[self::FLAG_ACCION] === self::ACCION_DEVOLVER;
        if ($datosCliente[self::FLAG_VENTA_ORIGEN] > 0) {
            $datosCliente[NotaCreditoPercepcionIibbSupport::FLAG_VENTA_ORIGEN] = $datosCliente[self::FLAG_VENTA_ORIGEN];
        }
    }

    public static function esFacturaAjustable(?Venta $venta): bool
    {
        if ($venta === null) {
            return false;
        }
        $venta->loadMissing(['tipotransacciones', 'gastronomiaEmision', 'estacionamientoEmision']);
        $tipo = $venta->tipotransacciones;
        if ($tipo === null) {
            return false;
        }
        if ($tipo->esNotaCredito() || $tipo->esNotaDebito()) {
            return false;
        }
        if ($venta->gastronomiaEmision !== null || $venta->estacionamientoEmision !== null) {
            return false;
        }
        if (RinBorradoFisicoSupport::es($venta)) {
            return false;
        }

        return abs((float) ($venta->total ?? 0)) >= 0.01;
    }

    public static function errorAlAbrir(?Venta $venta): ?string
    {
        if ($venta === null) {
            return 'La factura no existe.';
        }
        if (! self::esFacturaAjustable($venta)) {
            return 'Solo se puede ajustar percepción sobre una factura de mostrador (no NC/ND ni POS).';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function errorAlEmitir(?Venta $venta, array $data): ?string
    {
        $error = self::errorAlAbrir($venta);
        if ($error !== null) {
            return $error;
        }

        $accion = strtolower(trim((string) ($data[self::FLAG_ACCION] ?? '')));
        if (! in_array($accion, [self::ACCION_DEVOLVER, self::ACCION_COBRAR], true)) {
            return 'Indicá si el ajuste cobra o devuelve la percepción.';
        }

        $filas = self::normalizarFilasSolicitadas($data[self::FLAG_FILAS] ?? []);
        if ($filas === []) {
            return 'Elegí al menos una percepción con importe mayor a cero.';
        }

        if ($accion === self::ACCION_DEVOLVER) {
            $errorTope = self::errorTopeDevolucion((int) $venta->id, $filas, (string) ($data['fechafactura'] ?? ''));
            if ($errorTope !== null) {
                return $errorTope;
            }
        }

        foreach ($filas as $fila) {
            $concepto = (string) ($fila['concepto'] ?? '');
            if (RegimenPercepcionSupport::esConceptoPiva($concepto) || ($fila['tipo'] ?? '') === 'piva') {
                continue;
            }
            if ((int) ($fila['provincia_id'] ?? 0) <= 0 && (int) ($fila['jurisdiccion'] ?? 0) <= 0) {
                return 'La percepción IIBB «'.$concepto.'» necesita provincia o jurisdicción.';
            }
        }

        return null;
    }

    /**
     * Percepciones de la factura (PIVA / IIBB) con saldo para devolver y monto ya devuelto.
     * Las agotadas siguen en la lista (disponible 0) para poder cobrarlas de nuevo (ND).
     *
     * @return list<array<string, mixed>>
     */
    public static function filasDisponibles(int $ventaOrigenId, ?string $fechaNota = null): array
    {
        $origen = Venta::query()->with('venta_impuestos')->find($ventaOrigenId);
        if ($origen === null) {
            return [];
        }

        $yaDevuelto = self::importesYaAjustados($ventaOrigenId, self::ACCION_DEVOLVER);
        $fechaOrigen = self::fechaTexto($origen->fecha ?? null);
        $out = [];

        foreach ($origen->venta_impuestos as $item) {
            $fila = self::filaDesdeImpuesto($item);
            if ($fila === null) {
                continue;
            }
            $clave = self::claveFila($fila);
            $origenImp = round(abs((float) $fila['importe']), 2);
            $devuelto = round((float) ($yaDevuelto[$clave] ?? 0.0), 2);
            $disponible = round($origenImp - $devuelto, 2);
            if ($disponible < 0) {
                $disponible = 0.0;
            }

            if (self::esFilaIibb($fila)) {
                if (NotaCreditoPercepcionIibbSupport::esFilaCaba($fila)
                    && $fechaOrigen !== null
                    && $fechaNota !== null
                    && ! NotaCreditoPercepcionIibbSupport::cabaDentroDePlazo($fechaOrigen, $fechaNota)) {
                    $fila['bloqueada'] = true;
                    $fila['motivo_bloqueo'] = 'CABA 901: la nota está fuera de los dos períodos siguientes a la factura (AGIP RG 352/2022).';
                }
            }

            $fila['importe_origen'] = $origenImp;
            $fila['importe_devuelto'] = $devuelto;
            $fila['importe_disponible'] = $disponible;
            // Devolver: propone el saldo. Cobrar: propone lo ya devuelto (para revertir una NC).
            $fila['importe'] = $disponible >= 0.01 ? $disponible : $devuelto;
            $fila['clave'] = $clave;
            $out[] = $fila;
        }

        return $out;
    }

    /**
     * Filas a inyectar en ImpuestoService (importe ya validado).
     *
     * @param  array<string, mixed>  $dataCliente
     * @return list<array<string, mixed>>
     */
    public static function filasParaInyectar(array $dataCliente): array
    {
        if (! self::activa($dataCliente)) {
            return [];
        }

        $out = [];
        foreach (self::normalizarFilasSolicitadas($dataCliente[self::FLAG_FILAS] ?? []) as $fila) {
            $importe = round(abs((float) ($fila['importe'] ?? 0)), 2);
            if ($importe < 0.01) {
                continue;
            }
            $concepto = trim((string) ($fila['concepto'] ?? ''));
            if ($concepto === '') {
                continue;
            }
            $row = [
                'concepto' => $concepto,
                'tasa' => (float) ($fila['tasa'] ?? 0),
                'baseimponible' => abs((float) ($fila['baseimponible'] ?? 0)),
                'importe' => $importe,
                'impuesto_id' => (int) ($fila['impuesto_id'] ?? 0) ?: null,
            ];
            if (self::esFilaIibb($fila) || self::pareceIibb($fila)) {
                $provinciaId = (int) ($fila['provincia_id'] ?? 0);
                $jurisdiccion = (int) ($fila['jurisdiccion'] ?? 0);
                if ($jurisdiccion <= 0 && $provinciaId > 0) {
                    $jurisdiccion = (int) (Provincia::query()->whereKey($provinciaId)->value('jurisdiccion') ?? 0);
                }
                $row['provincia_id'] = $provinciaId > 0 ? $provinciaId : null;
                $row['jurisdiccion'] = $jurisdiccion > 0 ? $jurisdiccion : null;
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $dataCliente
     * @return list<array<string, mixed>>
     */
    public static function filasIibb(array $dataCliente): array
    {
        $out = [];
        foreach (self::filasParaInyectar($dataCliente) as $fila) {
            if (! isset($fila['jurisdiccion']) && ! isset($fila['provincia_id'])) {
                continue;
            }
            if (RegimenPercepcionSupport::esConceptoPiva((string) $fila['concepto'])
                || PercepcionNoCategorizadoSupport::esConcepto((string) $fila['concepto'])) {
                continue;
            }
            $out[] = $fila;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $dataCliente
     * @return list<array<string, mixed>>
     */
    public static function filasPercepcionNacional(array $dataCliente): array
    {
        $out = [];
        foreach (self::filasParaInyectar($dataCliente) as $fila) {
            $concepto = (string) $fila['concepto'];
            if (! RegimenPercepcionSupport::esConceptoPiva($concepto)
                && ! PercepcionNoCategorizadoSupport::esConcepto($concepto)) {
                continue;
            }
            $out[] = [
                'concepto' => $concepto,
                'tasa' => (float) $fila['tasa'],
                'baseimponible' => (float) $fila['baseimponible'],
                'importe' => (float) $fila['importe'],
                'impuesto_id' => $fila['impuesto_id'] ?? null,
            ];
        }

        return $out;
    }

    public static function tipoNotaCreditoPara(?Venta $factura): ?Tipotransaccion
    {
        $lista = self::tiposNotaCreditoPara($factura);

        return $lista[0] ?? null;
    }

    public static function tipoNotaDebitoPara(?Venta $factura): ?Tipotransaccion
    {
        $lista = self::tiposNotaDebitoPara($factura);

        return $lista[0] ?? null;
    }

    /**
     * Tipos NC activos compatibles con el código AFIP de la factura (preferidos primero).
     *
     * @return list<Tipotransaccion>
     */
    public static function tiposNotaCreditoPara(?Venta $factura): array
    {
        return self::tiposPorMapaAfip($factura, self::NC_POR_FAC_AFIP, true);
    }

    /**
     * Tipos ND activos compatibles con el código AFIP de la factura (preferidos primero).
     *
     * @return list<Tipotransaccion>
     */
    public static function tiposNotaDebitoPara(?Venta $factura): array
    {
        return self::tiposPorMapaAfip($factura, self::ND_POR_FAC_AFIP, false);
    }

    /**
     * Valida el tipo elegido (o el preferido si no mandan id) para la acción.
     */
    public static function resolverTipoElegido(?Venta $factura, string $accion, int $tipotransaccionId = 0): ?Tipotransaccion
    {
        $esDevolver = $accion === self::ACCION_DEVOLVER;
        $lista = $esDevolver
            ? self::tiposNotaCreditoPara($factura)
            : self::tiposNotaDebitoPara($factura);
        if ($lista === []) {
            return null;
        }
        if ($tipotransaccionId <= 0) {
            return $lista[0];
        }
        foreach ($lista as $tipo) {
            if ((int) $tipo->id === $tipotransaccionId) {
                return $tipo;
            }
        }

        return null;
    }

    /**
     * @param  array<int, int>  $mapa
     * @return list<Tipotransaccion>
     */
    private static function tiposPorMapaAfip(?Venta $factura, array $mapa, bool $esNc): array
    {
        if ($factura === null) {
            return [];
        }
        $factura->loadMissing('tipotransacciones');
        $afipFac = self::codigoAfipFactura($factura);
        $objetivo = $mapa[$afipFac] ?? 0;
        if ($objetivo <= 0) {
            return [];
        }

        $letra = self::letraDesdeCodigo((string) ($factura->codigo ?? ''));
        if ($letra === '') {
            $letra = 'A';
        }

        $preferidos = $esNc ? self::PREFERIDOS_NC : self::PREFERIDOS_ND;
        $rank = array_flip($preferidos);

        $candidatas = Tipotransaccion::query()->where('estado', 'A')->orderBy('abreviatura')->orderBy('id')->get();
        $preferidas = [];
        $otras = [];
        foreach ($candidatas as $tipo) {
            if ($esNc) {
                if (! $tipo->esNotaCredito()) {
                    continue;
                }
            } elseif (! $tipo->esNotaDebito()) {
                continue;
            }
            $emitido = TipotransaccionCodigoAfipSupport::codigoAfipParaEmision(
                (string) ($tipo->codigo ?? ''),
                $letra
            );
            $desdeTipo = ArcaFceNcMostradorSupport::codigoAfipDesdeTipo($tipo);
            if ($emitido !== $objetivo && $desdeTipo !== $objetivo) {
                continue;
            }
            $abrev = strtoupper(trim((string) ($tipo->abreviatura ?? '')));
            if (isset($rank[$abrev])) {
                $preferidas[] = $tipo;
            } else {
                $otras[] = $tipo;
            }
        }

        usort($preferidas, static function ($a, $b) use ($rank): int {
            $ra = $rank[strtoupper(trim((string) ($a->abreviatura ?? '')))] ?? 999;
            $rb = $rank[strtoupper(trim((string) ($b->abreviatura ?? '')))] ?? 999;
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }

            return ((int) $a->id) <=> ((int) $b->id);
        });

        return array_values(array_merge($preferidas, $otras));
    }

    private static function codigoAfipFactura(Venta $venta): int
    {
        $asoc = ArcaFceNcMostradorSupport::parsearCodigoComprobante(trim((string) ($venta->codigo ?? '')));
        $afip = (int) ($asoc['tipo'] ?? 0);
        if ($afip > 0) {
            return $afip;
        }
        $letra = self::letraDesdeCodigo((string) ($venta->codigo ?? ''));
        if ($letra === '') {
            $letra = 'A';
        }

        return TipotransaccionCodigoAfipSupport::codigoAfipDesdeVentaGrabada(
            (string) ($venta->tipotransacciones->codigo ?? ''),
            (string) ($venta->codigo ?? '')
        ) ?: TipotransaccionCodigoAfipSupport::codigoAfipParaEmision(
            (string) ($venta->tipotransacciones->codigo ?? ''),
            $letra
        );
    }

    private static function letraDesdeCodigo(string $codigo): string
    {
        if (preg_match('/^[A-Z]{3}\s+([A-Z])-/i', trim($codigo), $m) === 1) {
            return strtoupper($m[1]);
        }

        return '';
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     */
    private static function errorTopeDevolucion(int $ventaOrigenId, array $filas, string $fechaNota): ?string
    {
        $disponibles = [];
        foreach (self::filasDisponibles($ventaOrigenId, $fechaNota !== '' ? $fechaNota : null) as $disp) {
            if (! empty($disp['bloqueada'])) {
                $disponibles[self::claveFila($disp)] = [
                    'disponible' => 0.0,
                    'motivo' => (string) ($disp['motivo_bloqueo'] ?? 'Percepción bloqueada.'),
                ];
                continue;
            }
            $disponibles[self::claveFila($disp)] = [
                'disponible' => (float) $disp['importe_disponible'],
                'motivo' => null,
            ];
        }

        foreach ($filas as $fila) {
            $clave = self::claveFila($fila);
            $pide = round(abs((float) ($fila['importe'] ?? 0)), 2);
            if (! isset($disponibles[$clave])) {
                return 'La percepción «'.($fila['concepto'] ?? '').'» no está en la factura o ya fue devuelta.';
            }
            if ($disponibles[$clave]['motivo'] !== null) {
                return $disponibles[$clave]['motivo'];
            }
            if ($pide - $disponibles[$clave]['disponible'] > 0.009) {
                return 'El importe a devolver de «'.($fila['concepto'] ?? '').'» supera el saldo disponible ('
                    .number_format($disponibles[$clave]['disponible'], 2, ',', '.').').';
            }
        }

        return null;
    }

    /**
     * Neto aún "devuelto" sobre la factura (NC de solo percepción − ND que las revierten).
     *
     * @return array<string, float> clave => importe absoluto neto ya devuelto
     */
    private static function importesYaAjustados(int $ventaOrigenId, string $accion): array
    {
        // Neto aún devuelto = NC solo-percepción − ND que las revierten
        // (ND hija de la FAC por "Cobrar", o ND hija de la NC por reversión del index).
        // $accion se mantiene por firma; el neto sirve igual a devolver y cobrar.
        $hijas = Venta::query()
            ->with(['venta_impuestos', 'tipotransacciones'])
            ->where('venta_origen_id', $ventaOrigenId)
            ->get();

        $out = [];
        $ncIds = [];
        foreach ($hijas as $hija) {
            $tipo = $hija->tipotransacciones;
            if ($tipo === null || ! self::pareceAjusteSoloPercepcion($hija)) {
                continue;
            }
            if ($tipo->esNotaCredito()) {
                $ncIds[] = (int) $hija->id;
                self::acumularImportesPercepcion($out, $hija, 1.0);
            } elseif ($tipo->esNotaDebito()) {
                // ND emitida desde la FAC (ajuste "Cobrar"): restaura saldo.
                self::acumularImportesPercepcion($out, $hija, -1.0);
            }
        }

        // ND de reversión del index: venta_origen_id = la NCA, no la FAC.
        if ($ncIds !== []) {
            $reversionNd = Venta::query()
                ->with(['venta_impuestos', 'tipotransacciones'])
                ->whereIn('venta_origen_id', $ncIds)
                ->get();
            foreach ($reversionNd as $nd) {
                $tipo = $nd->tipotransacciones;
                if ($tipo === null || ! $tipo->esNotaDebito() || ! self::pareceAjusteSoloPercepcion($nd)) {
                    continue;
                }
                self::acumularImportesPercepcion($out, $nd, -1.0);
            }
        }

        foreach ($out as $clave => $importe) {
            $out[$clave] = round(max(0.0, (float) $importe), 2);
        }

        return $out;
    }

    /**
     * @param  array<string, float>  $out
     */
    private static function acumularImportesPercepcion(array &$out, Venta $venta, float $signo): void
    {
        foreach ($venta->venta_impuestos as $item) {
            $fila = self::filaDesdeImpuesto($item);
            if ($fila === null) {
                continue;
            }
            $clave = self::claveFila($fila);
            $out[$clave] = round(($out[$clave] ?? 0.0) + ($signo * abs((float) $fila['importe'])), 2);
        }
    }

    private static function pareceAjusteSoloPercepcion(Venta $venta): bool
    {
        $total = round(abs((float) ($venta->total ?? 0)), 2);
        if ($total < 0.01) {
            return false;
        }
        $sumaPerc = 0.0;
        foreach ($venta->venta_impuestos as $item) {
            $fila = self::filaDesdeImpuesto($item);
            if ($fila !== null) {
                $sumaPerc += abs((float) $fila['importe']);
            }
        }
        $sumaPerc = round($sumaPerc, 2);

        return abs($total - $sumaPerc) <= 0.05;
    }

    /**
     * @param  mixed  $filas
     * @return list<array<string, mixed>>
     */
    public static function normalizarFilasSolicitadas(mixed $filas): array
    {
        if (! is_array($filas)) {
            return [];
        }
        $out = [];
        foreach ($filas as $fila) {
            if (! is_array($fila)) {
                continue;
            }
            $importe = round(abs((float) ($fila['importe'] ?? 0)), 2);
            if ($importe < 0.01) {
                continue;
            }
            $concepto = trim((string) ($fila['concepto'] ?? ''));
            if ($concepto === '') {
                continue;
            }
            $out[] = [
                'concepto' => $concepto,
                'tasa' => (float) ($fila['tasa'] ?? 0),
                'baseimponible' => abs((float) ($fila['baseimponible'] ?? 0)),
                'importe' => $importe,
                'impuesto_id' => (int) ($fila['impuesto_id'] ?? 0) ?: null,
                'provincia_id' => (int) ($fila['provincia_id'] ?? 0) ?: null,
                'jurisdiccion' => (int) ($fila['jurisdiccion'] ?? 0) ?: null,
                'tipo' => (string) ($fila['tipo'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function filaDesdeImpuesto(mixed $item): ?array
    {
        $fila = is_array($item) ? $item : [
            'concepto' => (string) ($item->concepto ?? ''),
            'tasa' => (float) ($item->tasa ?? 0),
            'baseimponible' => (float) ($item->baseimponible ?? 0),
            'importe' => (float) ($item->importe ?? 0),
            'impuesto_id' => (int) ($item->impuesto_id ?? 0) ?: null,
            'provincia_id' => (int) ($item->provincia_id ?? 0) ?: null,
            'jurisdiccion' => (int) ($item->jurisdiccion ?? 0) ?: null,
        ];
        $concepto = trim((string) ($fila['concepto'] ?? ''));
        if ($concepto === '' || abs((float) ($fila['importe'] ?? 0)) < 0.01) {
            return null;
        }
        if (RegimenPercepcionSupport::esConceptoPiva($concepto)) {
            $fila['tipo'] = 'piva';

            return $fila;
        }
        if (PercepcionNoCategorizadoSupport::esConcepto($concepto)) {
            return null;
        }
        if (NotaCreditoPercepcionIibbSupport::esFilaIibb($fila) || SircipConceptoSupport::esConcepto($concepto)) {
            $fila['tipo'] = SircipConceptoSupport::esConcepto($concepto) ? 'sircip' : 'iibb';
            if (empty($fila['jurisdiccion']) && ! empty($fila['provincia_id'])) {
                $fila['jurisdiccion'] = (int) (Provincia::query()
                    ->whereKey((int) $fila['provincia_id'])
                    ->value('jurisdiccion') ?? 0) ?: null;
            }

            return $fila;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $fila
     */
    private static function esFilaIibb(array $fila): bool
    {
        return ($fila['tipo'] ?? '') === 'iibb'
            || ($fila['tipo'] ?? '') === 'sircip'
            || NotaCreditoPercepcionIibbSupport::esFilaIibb($fila);
    }

    /**
     * @param  array<string, mixed>  $fila
     */
    private static function pareceIibb(array $fila): bool
    {
        return ! empty($fila['provincia_id']) || ! empty($fila['jurisdiccion']);
    }

    /**
     * @param  array<string, mixed>  $fila
     */
    public static function claveFila(array $fila): string
    {
        if (RegimenPercepcionSupport::esConceptoPiva((string) ($fila['concepto'] ?? ''))
            || ($fila['tipo'] ?? '') === 'piva') {
            return 'piva:'.round((float) ($fila['tasa'] ?? 0), 2);
        }
        $jur = (int) ($fila['jurisdiccion'] ?? 0);
        $prov = (int) ($fila['provincia_id'] ?? 0);
        $concepto = mb_strtolower(trim((string) ($fila['concepto'] ?? '')));

        return 'iibb:'.$jur.':'.$prov.':'.$concepto;
    }

    private static function fechaTexto(mixed $fecha): ?string
    {
        if ($fecha === null || $fecha === '') {
            return null;
        }
        try {
            return \Carbon\Carbon::parse((string) $fecha)->toDateString();
        } catch (\Throwable) {
            return is_string($fecha) ? $fecha : null;
        }
    }
}
