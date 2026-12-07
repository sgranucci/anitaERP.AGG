<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ValidacionSalida extends FormRequest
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

    protected function prepareForValidation(): void
    {
        $sinImpresion = $this->boolean('sin_impresion');
        $envioMail = $this->boolean('envio_mail');
        if ($envioMail) {
            $sinImpresion = false;
        }
        $sinCola = $sinImpresion || $envioMail;
        $this->merge([
            'sin_impresion' => $sinImpresion,
            'envio_mail' => $envioMail,
            'comando' => $sinCola ? '' : $this->input('comando'),
            'ubicacion_impresora_id' => $sinCola ? null : ($this->input('ubicacion_impresora_id') ?: null),
        ]);
    }

    public function rules()
    {
        $sinCola = $this->boolean('sin_impresion') || $this->boolean('envio_mail');

        return [
            'nombre' => 'required|max:255|unique:salida,nombre,'.$this->route('id'),
            'sin_impresion' => 'boolean',
            'envio_mail' => 'boolean',
            'ubicacion_impresora_id' => $sinCola
                ? 'nullable'
                : 'required|exists:ubicacion_impresora,id',
            'comando' => $sinCola ? 'nullable|max:255' : 'required|max:255',
            'uso_salida_impresora_ids' => 'nullable|array',
            'uso_salida_impresora_ids.*' => 'integer|exists:uso_salida_impresora,id',
        ];
    }
}
