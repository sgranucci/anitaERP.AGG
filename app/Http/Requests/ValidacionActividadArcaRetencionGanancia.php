<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Compras\Actividad_Arca_Retencion_Ganancia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ValidacionActividadArcaRetencionGanancia extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $id = (int) $this->route('id');

        return [
            'actividad_id' => [
                'required',
                'integer',
                'min:1',
                Rule::unique('actividad_arca_retencion_ganancia', 'actividad_id')
                    ->where(fn ($q) => $q->where('tipo_persona', $this->input('tipo_persona')))
                    ->ignore($id > 0 ? $id : null),
            ],
            'nombre' => ['required', 'string', 'max:255'],
            'tipo_persona' => ['required', Rule::in(array_keys(Actividad_Arca_Retencion_Ganancia::$enumTipoPersona))],
            'retiene' => ['nullable', Rule::in(['S', 'N'])],
            'condicion_ganancia' => ['nullable', Rule::in(['I', 'N'])],
            'retencionganancia_id' => ['nullable', 'integer', 'exists:retencionganancia,id'],
            'accion' => ['required', Rule::in(array_keys(Actividad_Arca_Retencion_Ganancia::$enumAccion))],
            'activo' => ['nullable'],
            'observacion' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'actividad_id.unique' => 'Ya existe un mapeo para esa actividad y tipo de persona.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function datosNormalizados(): array
    {
        $validated = $this->validated();

        return [
            'actividad_id' => (int) $validated['actividad_id'],
            'nombre' => trim((string) $validated['nombre']),
            'tipo_persona' => (string) $validated['tipo_persona'],
            'retiene' => ($validated['retiene'] ?? null) !== null && $validated['retiene'] !== ''
                ? (string) $validated['retiene']
                : null,
            'condicion_ganancia' => ($validated['condicion_ganancia'] ?? null) !== null && $validated['condicion_ganancia'] !== ''
                ? (string) $validated['condicion_ganancia']
                : null,
            'retencionganancia_id' => ! empty($validated['retencionganancia_id'])
                ? (int) $validated['retencionganancia_id']
                : null,
            'accion' => (string) $validated['accion'],
            'activo' => $this->boolean('activo'),
            'observacion' => trim((string) ($validated['observacion'] ?? '')) ?: null,
        ];
    }
}
