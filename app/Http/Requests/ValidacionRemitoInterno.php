<?php

namespace App\Http\Requests;

use App\Support\Ventas\FacturacionLocal\RemitoInternoTiposSupport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ValidacionRemitoInterno extends FormRequest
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
        foreach ($this->input('medios', []) as $medio) {
            if (! is_array($medio)) {
                continue;
            }
            if ((int) ($medio['cuentacaja_id'] ?? 0) <= 0) {
                continue;
            }
            $medios[] = $medio;
        }
        $tipo = strtoupper(trim((string) $this->input('tipo', RemitoInternoTiposSupport::RIN)));
        $this->merge([
            'lineas' => $lineas,
            'medios' => $medios,
            'tipo' => RemitoInternoTiposSupport::normalizar($tipo),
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
            'lineas' => $this->isMethod('post') ? 'required|array|min:1' : 'nullable|array',
            'lineas.*.id' => 'nullable|integer',
            'lineas.*.articulo_id' => 'required|integer|exists:articulo,id',
            'lineas.*.articulo_codigo' => 'nullable|string|max:40',
            'lineas.*.descripcion' => 'nullable|string|max:255',
            'lineas.*.combinacion_id' => 'nullable|integer',
            'lineas.*.talle_id' => 'nullable|integer',
            'lineas.*.color_id' => 'nullable|integer',
            'lineas.*.modulo_id' => 'nullable|integer',
            'lineas.*.cantidad' => 'required|numeric|min:0.0001',
            'lineas.*.precio' => $esRex ? 'nullable|numeric|min:0' : 'nullable|numeric',
            'lineas.*.combinacion_label' => 'nullable|string|max:120',
            'lineas.*.talle_label' => 'nullable|string|max:40',
            'medios' => 'nullable|array',
            'medios.*.id' => 'nullable|integer',
            'medios.*.cuentacaja_id' => 'nullable|integer|exists:cuentacaja,id',
            'medios.*.cuentacaja_codigo' => 'nullable|string|max:40',
            'medios.*.cuentacaja_nombre' => 'nullable|string|max:120',
            'medios.*.moneda_id' => 'nullable|integer',
            'medios.*.monto' => 'nullable|numeric|min:0',
            'medios.*.cotizacion' => 'nullable|numeric|min:0',
            'medios.*.observacion' => 'nullable|string|max:255',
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
            'lineas.*.articulo_id' => 'artículo',
            'lineas.*.cantidad' => 'cantidad',
            'lineas.*.precio' => 'precio',
            'medios' => 'medios de pago',
            'medios.*.cuentacaja_id' => 'cuenta de caja',
            'medios.*.monto' => 'monto',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function lineasNormalizadas(): array
    {
        $out = [];
        foreach ($this->input('lineas', []) as $linea) {
            if (! is_array($linea)) {
                continue;
            }
            $articuloId = (int) ($linea['articulo_id'] ?? 0);
            $cantidad = (float) ($linea['cantidad'] ?? 0);
            if ($articuloId <= 0 || $cantidad <= 0) {
                continue;
            }
            $out[] = [
                'id' => (int) ($linea['id'] ?? 0) ?: null,
                'articulo_id' => $articuloId,
                'descripcion' => $linea['descripcion'] ?? null,
                'combinacion_id' => (int) ($linea['combinacion_id'] ?? 0) ?: null,
                'talle_id' => (int) ($linea['talle_id'] ?? 0) ?: null,
                'color_id' => (int) ($linea['color_id'] ?? 0) ?: null,
                'modulo_id' => (int) ($linea['modulo_id'] ?? 0) ?: null,
                'cantidad' => $cantidad,
                'precio' => (float) ($linea['precio'] ?? 0),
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
                'id' => (int) ($medio['id'] ?? 0) ?: null,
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
