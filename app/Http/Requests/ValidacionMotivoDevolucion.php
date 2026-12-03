<?php

namespace App\Http\Requests;

use App\Support\Ventas\Ferli\NotaCreditoMotivoFabricaSupport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ValidacionMotivoDevolucion extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $orden = $this->input('orden');
        if ($orden === '' || $orden === null) {
            $this->merge(['orden' => 0]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $id = (int) $this->route('id');
        $muestraNcMotivo = NotaCreditoMotivoFabricaSupport::habilitado();

        $rules = [
            'codigo' => [
                'required',
                'string',
                'max:40',
                Rule::unique('motivo_devolucion', 'codigo')->ignore($id),
            ],
            'nombre' => 'required|string|max:120',
            'vuelve_stock' => 'nullable|boolean',
            'activo' => 'nullable|boolean',
            'orden' => 'nullable|integer|min:0|max:9999',
        ];
        if ($muestraNcMotivo && Schema::hasColumn('motivo_devolucion', 'aplica_fabrica')) {
            $rules['aplica_fabrica'] = 'nullable|boolean';
        }
        if ($muestraNcMotivo && Schema::hasColumn('motivo_devolucion', 'deposito_id')) {
            $rules['deposito_id'] = 'nullable|integer|exists:depmae,id';
        }

        return $rules;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(): array
    {
        $data = $this->validated();
        $muestraNcMotivo = NotaCreditoMotivoFabricaSupport::habilitado();
        $out = [
            'codigo' => trim((string) $data['codigo']),
            'nombre' => trim((string) $data['nombre']),
            'vuelve_stock' => $this->boolean('vuelve_stock'),
            'activo' => $this->boolean('activo'),
            'orden' => (int) ($data['orden'] ?? 0),
        ];
        if ($muestraNcMotivo && Schema::hasColumn('motivo_devolucion', 'aplica_fabrica')) {
            $out['aplica_fabrica'] = $this->boolean('aplica_fabrica');
        }
        if ($muestraNcMotivo && Schema::hasColumn('motivo_devolucion', 'deposito_id')) {
            $depositoId = (int) ($data['deposito_id'] ?? 0);
            $out['deposito_id'] = $depositoId > 0 ? $depositoId : null;
        }

        return $out;
    }
}
