<?php

namespace App\Http\Requests;

use App\Support\Contable\CentrocostoGrupoSupport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ValidacionCentrocostoGrupo extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'codigo' => CentrocostoGrupoSupport::codigoCanonico((string) $this->input('codigo', '')),
            'nombre' => trim((string) $this->input('nombre', '')),
        ]);
    }

    public function rules()
    {
        $id = $this->route('id');

        return [
            'codigo' => [
                'required',
                'max:10',
                'not_in:0',
                Rule::unique('centrocosto_grupo', 'codigo')->ignore($id),
            ],
            'nombre' => 'required|max:80',
            'centrocosto_ids_sync' => 'nullable|boolean',
            'centrocosto_ids' => 'nullable|array',
            'centrocosto_ids.*' => 'integer|min:1',
        ];
    }

    public function messages()
    {
        return [
            'codigo.not_in' => 'El código 0 queda reservado para centros sin grupo.',
            'codigo.unique' => 'Ya existe un grupo con ese código.',
        ];
    }
}
