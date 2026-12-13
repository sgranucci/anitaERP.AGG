<?php

namespace App\Http\Requests;

use App\Support\Ventas\FacturacionLocal\FacturacionLocalSplitFacNcSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoTiposSupport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Emisión JSON del remito estilo POS (crear + confirmar).
 */
class ValidacionRemitoInternoPos extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $lineas = [];
        foreach ($this->input('lineas', []) as $linea) {
            if (! is_array($linea)) {
                continue;
            }
            if ((int) ($linea['articulo_id'] ?? 0) <= 0) {
                continue;
            }
            $lineas[] = $linea;
        }

        $medios = [];
        foreach ($this->input('medios', $this->input('medios_pago', [])) as $medio) {
            if (! is_array($medio)) {
                continue;
            }
            if ((int) ($medio['cuentacaja_id'] ?? 0) <= 0) {
                continue;
            }
            $cupon = trim((string) ($medio['numerocupon'] ?? ''));
            if ($cupon !== '' && trim((string) ($medio['observacion'] ?? '')) === '') {
                $medio['observacion'] = 'Cupón: '.$cupon;
            }
            $medios[] = $medio;
        }

        $tipo = strtoupper(trim((string) $this->input('tipo', RemitoInternoTiposSupport::RIN)));
        $this->merge([
            'lineas' => $lineas,
            'medios' => $medios,
            'tipo' => RemitoInternoTiposSupport::normalizar($tipo),
            'fecha' => $this->input('fecha') ?: now()->toDateString(),
            'local_venta_id' => (int) $this->input('local_venta_id', $this->input('local_id', 0)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $esRex = RemitoInternoTiposSupport::normalizar((string) $this->input('tipo')) === RemitoInternoTiposSupport::REX;

        return [
            'tipo' => ['required', 'string', Rule::in(array_keys(RemitoInternoTiposSupport::ETIQUETAS))],
            'fecha' => 'required|date',
            'local_venta_id' => 'required|integer|exists:local_venta,id',
            'destinatario' => 'nullable|string|max:160',
            'leyenda' => 'nullable|string|max:255',
            'observacion' => 'nullable|string|max:2000',
            'lineas' => 'required|array|min:1',
            'lineas.*.articulo_id' => 'required|integer|exists:articulo,id',
            'lineas.*.descripcion' => 'nullable|string|max:255',
            'lineas.*.combinacion_id' => 'nullable|integer',
            'lineas.*.talle_id' => 'nullable|integer',
            'lineas.*.color_id' => 'nullable|integer',
            // REX: cantidad firmada (+ venta / − cambio-devolución). RIN: solo positiva.
            'lineas.*.cantidad' => $esRex
                ? 'required|numeric|not_in:0'
                : 'required|numeric|min:0.0001',
            'lineas.*.precio' => $esRex ? 'nullable|numeric|min:0' : 'nullable|numeric',
            'lineas.*.descuento' => 'nullable|numeric|min:0|max:100',
            'lineas.*.descuento_importe' => 'nullable|numeric|min:0',
            'medios' => 'nullable|array',
            'medios.*.cuentacaja_id' => 'nullable|integer|exists:cuentacaja,id',
            'medios.*.moneda_id' => 'nullable|integer',
            'medios.*.monto' => 'nullable|numeric|min:0',
            'medios.*.cotizacion' => 'nullable|numeric|min:0',
            'medios.*.observacion' => 'nullable|string|max:255',
            'medios.*.numerocupon' => 'nullable|string|max:40',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tipo' => 'tipo de remito',
            'fecha' => 'fecha',
            'local_venta_id' => 'local',
            'lineas' => 'líneas',
            'medios' => 'medios de pago',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function lineasNormalizadas(): array
    {
        $esRex = RemitoInternoTiposSupport::normalizar((string) $this->input('tipo')) === RemitoInternoTiposSupport::REX;
        $out = [];
        foreach ($this->input('lineas', []) as $linea) {
            if (! is_array($linea)) {
                continue;
            }
            $articuloId = (int) ($linea['articulo_id'] ?? 0);
            $cantidad = (float) ($linea['cantidad'] ?? 0);
            if ($articuloId <= 0 || abs($cantidad) < 0.0001) {
                continue;
            }
            if (! $esRex && $cantidad <= 0) {
                continue;
            }

            $precio = (float) ($linea['precio'] ?? 0);
            $descuento = max(0.0, (float) ($linea['descuento'] ?? 0));
            $descuentoImporte = abs((float) ($linea['descuento_importe'] ?? 0));
            if ($esRex && $descuentoImporte > 0.00001) {
                $bruto = round(abs($cantidad) * $precio * (1 - $descuento / 100), 2);
                $neto = max(0.0, round($bruto - $descuentoImporte, 2));
                $precio = FacturacionLocalSplitFacNcSupport::precioUnitarioParaNeto(abs($cantidad), $neto);
                $descuento = 0.0;
                $descuentoImporte = 0.0;
            } elseif ($esRex && $descuento > 0.00001) {
                $precio = round($precio * (1 - $descuento / 100), 4);
                $descuento = 0.0;
            }

            $out[] = [
                'id' => null,
                'articulo_id' => $articuloId,
                'descripcion' => $linea['descripcion'] ?? null,
                'combinacion_id' => (int) ($linea['combinacion_id'] ?? 0) ?: null,
                'talle_id' => (int) ($linea['talle_id'] ?? 0) ?: null,
                'color_id' => (int) ($linea['color_id'] ?? 0) ?: null,
                'modulo_id' => (int) ($linea['modulo_id'] ?? 0) ?: null,
                'cantidad' => $cantidad,
                'precio' => $precio,
                'descuento' => $descuento,
                'descuento_importe' => $descuentoImporte,
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function mediosNormalizados(): array
    {
        $out = [];
        foreach ($this->input('medios', []) as $medio) {
            if (! is_array($medio)) {
                continue;
            }
            $cuentacajaId = (int) ($medio['cuentacaja_id'] ?? 0);
            $monto = round((float) ($medio['monto'] ?? 0), 2);
            if ($cuentacajaId <= 0 || $monto <= 0) {
                continue;
            }
            $out[] = [
                'id' => null,
                'cuentacaja_id' => $cuentacajaId,
                'moneda_id' => (int) ($medio['moneda_id'] ?? 1) ?: 1,
                'monto' => $monto,
                'cotizacion' => (float) ($medio['cotizacion'] ?? 1) ?: 1,
                'observacion' => $medio['observacion'] ?? null,
            ];
        }

        return $out;
    }
}
