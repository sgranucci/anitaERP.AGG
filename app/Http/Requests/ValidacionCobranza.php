<?php

namespace App\Http\Requests;

use App\Models\Caja\Cobranza;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\VentasListadoEtiquetasSupport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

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

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $id = (int) $this->route('id');
            if ($id <= 0) {
                return;
            }

            $cobranza = Cobranza::query()->find($id);
            if ($cobranza === null) {
                return;
            }

            $clienteRequest = (int) $this->input('cliente_id', 0);
            $clienteGrabado = (int) ($cobranza->cliente_id ?? 0);
            if ($clienteRequest > 0 && $clienteGrabado > 0 && $clienteRequest !== $clienteGrabado) {
                $validator->errors()->add(
                    'cliente_id',
                    'No se puede cambiar el cliente de una cobranza ya grabada. Revierta o anule y cargue una nueva.'
                );
            }
        });
    }
}
