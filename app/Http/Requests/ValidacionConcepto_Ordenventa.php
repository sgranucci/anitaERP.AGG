<?php

namespace App\Http\Requests;

use App\Models\Configuracion\Impuesto;
use App\Support\Ordenventa\ConceptoOrdenventaIvaSupport;
use Illuminate\Foundation\Http\FormRequest;

class ValidacionConcepto_Ordenventa extends FormRequest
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
            'nombre' => 'required|max:255|unique:concepto_ordenventa,nombre,' . $this->route('id'),
            'tipo_iva' => [
                'required',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $opcion = strtolower(trim((string) $value));
                    if ($opcion === ConceptoOrdenventaIvaSupport::OPCION_NO_GRAVADO) {
                        return;
                    }
                    $id = (int) $opcion;
                    if ($id <= 0 || ! Impuesto::query()->soloNacionales()->whereKey($id)->exists()) {
                        $fail('El tipo de IVA no es válido.');
                    }
                },
            ],
        ];
    }
}
