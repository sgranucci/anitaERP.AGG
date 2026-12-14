<?php

namespace App\Support\Compras;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Fila del index unificado: OP de `pagoproveedor` o OPP de Ingresos/Egresos.
 */
final class PagoproveedorListadoFila
{
    public const ORIGEN_PAGOPROVEEDOR = 'pagoproveedor';

    public const ORIGEN_IE_OPP = 'ie_opp';

    public string $nombreempresa;

    public string $anitaSyncEstado = '';

    public string $anitaSyncError = '';

    public function __construct(
        public readonly string $origen,
        public readonly int $id,
        public readonly ?CarbonInterface $fecha,
        public readonly string $etiqueta,
        public readonly string $nombreEmpresa,
        public readonly string $nombreProveedor,
        public readonly float $monto,
        public readonly string $monedaAbreviatura,
        public readonly string $estado,
        public readonly string $detalle,
        public readonly ?int $solicitudpagoId = null,
        public readonly string $cuentasCaja = '',
        public readonly bool $revertible = false,
        public readonly bool $mailEnviado = false,
        public readonly ?CarbonInterface $horaEmision = null,
    ) {
        $this->nombreempresa = $this->nombreEmpresa;
    }

    /** @var array<string, string> alias calc_N => texto de la columna calculada */
    public array $calculadas = [];

    public function conExtrasDe(self $origen): self
    {
        $this->calculadas = $origen->calculadas;

        return $this;
    }

    public function esIeOpp(): bool
    {
        return $this->origen === self::ORIGEN_IE_OPP;
    }

    public function conCuentasCaja(string $cuentasCaja): self
    {
        $fila = new self(
            origen: $this->origen,
            id: $this->id,
            fecha: $this->fecha,
            etiqueta: $this->etiqueta,
            nombreEmpresa: $this->nombreEmpresa,
            nombreProveedor: $this->nombreProveedor,
            monto: $this->monto,
            monedaAbreviatura: $this->monedaAbreviatura,
            estado: $this->estado,
            detalle: $this->detalle,
            solicitudpagoId: $this->solicitudpagoId,
            cuentasCaja: trim($cuentasCaja),
            revertible: $this->revertible,
            mailEnviado: $this->mailEnviado,
            horaEmision: $this->horaEmision,
        );

        return $fila->conExtrasDe($this);
    }

    public function etiquetaComprobante(): string
    {
        return $this->etiqueta;
    }

    /** AOP: compensatorio de una OP revertida. La etiqueta ya empieza con "AOP". */
    public function esAop(): bool
    {
        return $this->origen === self::ORIGEN_PAGOPROVEEDOR
            && preg_match('/^AOP\b/i', trim($this->etiqueta)) === 1;
    }

    /** Orden de pago (no anticipo OPA ni compensatorio AOP). */
    public function esOpp(): bool
    {
        return preg_match('/^OPP\b/i', trim($this->etiqueta)) === 1;
    }

    /**
     * Descripción para grilla/export: la OPP revertida mantiene el texto original
     * ("Orden de pago Nro.…") mientras la AOP ya dice "ANULA OPP…". Prefija
     * "REVERTIDA:" en la original para que el listado sea legible de un vistazo.
     */
    public function detalleIndicativo(): string
    {
        return self::formatearDetalleIndicativo($this->detalle, $this->estado, $this->etiqueta);
    }

    public static function formatearDetalleIndicativo(
        string $detalle,
        string $estado,
        string $etiquetaComprobante = ''
    ): string {
        $detalle = trim($detalle);
        if (strtoupper(trim($estado)) !== 'REVERTIDA') {
            return $detalle;
        }

        // AOP / compensatorio: ya trae "ANULA OPP …".
        if (preg_match('/^AOP\b/i', trim($etiquetaComprobante)) === 1) {
            return $detalle;
        }

        if ($detalle === '') {
            return 'REVERTIDA';
        }

        if (preg_match('/^(REVERTIDA|ANULA)\b/iu', $detalle) === 1) {
            return $detalle;
        }

        return 'REVERTIDA: '.$detalle;
    }

    /**
     * Compatibilidad con vistas/export que usan relaciones Eloquent.
     */
    public function __get(string $name): mixed
    {
        return match ($name) {
            'empresas' => (object) ['nombre' => $this->nombreEmpresa],
            'proveedores' => (object) ['nombre' => $this->nombreProveedor],
            'monedas' => (object) ['abreviatura' => $this->monedaAbreviatura],
            'monto' => $this->monto,
            'estado' => $this->estado,
            'detalle' => $this->detalle,
            'fecha' => $this->fecha,
            'id' => $this->id,
            'nombreempresa' => $this->nombreempresa,
            'cuentasCaja' => $this->cuentasCaja,
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    public function cuentasCajaLista(): array
    {
        if (trim($this->cuentasCaja) === '') {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', explode(' | ', $this->cuentasCaja)),
            static fn (string $item): bool => $item !== ''
        ));
    }

    public function __isset(string $name): bool
    {
        return in_array($name, [
            'empresas', 'proveedores', 'monedas', 'monto', 'estado', 'detalle', 'fecha', 'id', 'nombreempresa', 'cuentasCaja',
        ], true);
    }

    public static function desdeUnionRow(object $row): self
    {
        $fecha = null;
        if (! empty($row->fecha)) {
            $fecha = $row->fecha instanceof CarbonInterface
                ? $row->fecha
                : Carbon::parse((string) $row->fecha)->startOfDay();
        }

        $horaEmision = null;
        if (! empty($row->hora_emision)) {
            $horaEmision = $row->hora_emision instanceof CarbonInterface
                ? $row->hora_emision
                : Carbon::parse((string) $row->hora_emision);
        }

        $origen = (string) $row->origen;
        $tipo = (string) ($row->tipocomprobante ?: ($origen === self::ORIGEN_IE_OPP ? 'OPP' : 'OP'));
        $sucursal = (int) ($row->sucursal ?? 0);
        if ($sucursal <= 0) {
            $sucursal = (int) ($row->empresa_id ?? 0);
        }
        $etiqueta = sprintf(
            '%s %d-%s',
            $tipo,
            $sucursal,
            (string) ($row->numerotransaccion ?? '')
        );

        $fila = new self(
            origen: $origen,
            id: (int) $row->pk_id,
            fecha: $fecha,
            etiqueta: trim($etiqueta),
            nombreEmpresa: (string) ($row->nombreempresa ?? ''),
            nombreProveedor: (string) ($row->nombreproveedor ?? ''),
            monto: (float) ($row->monto ?? 0),
            monedaAbreviatura: (string) ($row->moneda_abrev ?? ''),
            estado: (string) ($row->estado ?? ''),
            detalle: (string) ($row->detalle ?? ''),
            solicitudpagoId: isset($row->solicitudpago_id) && (int) $row->solicitudpago_id > 0
                ? (int) $row->solicitudpago_id
                : null,
            cuentasCaja: trim((string) ($row->cuentas_caja ?? '')),
            revertible: (int) ($row->revertible ?? 0) === 1,
            horaEmision: $horaEmision,
        );
        for ($i = 0; $i < 2; $i++) {
            $alias = 'calc_'.$i;
            if (isset($row->{$alias}) && $row->{$alias} !== null && $row->{$alias} !== '') {
                $fila->calculadas[$alias] = (string) $row->{$alias};
            }
        }

        return $fila;
    }
}
