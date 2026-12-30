<?php

namespace App\Http\Requests;

use App\Support\Contable\CentrocostoIntegridadSupport;
use Illuminate\Foundation\Http\FormRequest;

class ValidacionCentrocosto extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'nombre' => 'required|max:255|unique:centrocosto,nombre,' . $this->route('id'),
            'codigo' => ['nullable', 'max:30', function (string $attribute, mixed $value, \Closure $fail) {
                if (! is_scalar($value)) {
                    return;
                }
                $mensaje = CentrocostoIntegridadSupport::mensajeCodigoDuplicado($value, (int) $this->route('id') ?: null);
                if ($mensaje !== null) {
                    $fail($mensaje);
                }
            }],
            'centrocosto_grupo_id' => 'nullable|integer',
        ];
    }
}
