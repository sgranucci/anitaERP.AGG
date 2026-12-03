<?php

namespace App\Http\Requests;

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\VentasListadoEtiquetasSupport;
use Illuminate\Foundation\Http\FormRequest;

class ValidacionCobranza extends FormRequest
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
            'empresa_id' => 'required',
            'tipotransaccion_caja_id' => 'required',
            'transporte_id' => EntornoEmpresaSupport::esElBierzo()
                ? 'required|integer|exists:transporte,id'
                : 'nullable',
        ];
    }

    public function attributes()
    {
        return [
            'transporte_id' => mb_strtolower(VentasListadoEtiquetasSupport::etiquetaTransporte()),
        ];
    }
}
