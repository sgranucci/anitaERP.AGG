<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Rules\EmailsMultiples;
use App\Rules\Ventas\RuleCliente;
use App\Rules\Ventas\RuleClienteDocumentoUnico;
use App\Models\Ventas\Cliente;
use App\Rules\Ventas\RuleClienteCodigoUnico;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\LocalidadProvinciaSupport;
use App\Support\Ventas\ClienteAnitaNumeracionSupport;
use App\Support\Ventas\ClienteCuentacontableDefaultSupport;

class ValidacionCliente extends FormRequest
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
        $excluirClienteId = $this->route('id') ? (int) $this->route('id') : null;
        $paisId = (int) $this->input('pais_id');
        $reglaDocumentoUnico = new RuleClienteDocumentoUnico(
            $excluirClienteId,
            $paisId > 0 ? $paisId : null,
        );

        if (config('app.empresa') == 'Calzados Ferli')
            return [
                'nombre' => 'required|max:255|',
                'domicilio' => 'required|max:255|',
                'descuento' => 'numeric|nullable|max:100',
                'localidad_id' => ['integer', 'nullable'],
                'provincia_id' => 'required',
                'provincia_iibb_id' => ['nullable', 'integer', 'exists:provincia,id'],
                'pais_id' => 'required',
                'zonavta_id' => ['integer', 'nullable'],
                'subzonavta_id' => ['integer', 'nullable'],
                'vendedor_id' => ['integer', 'nullable'],
                'cobrador_id' => ['integer', 'nullable'],
                'condicioniva_id' => ['integer', 'nullable'],
                'condicionventa_id' => ['integer', 'nullable'],
                'listaprecio_id' => ['integer', 'nullable'],
                'cuentacontable_id' => 'required',
                'numerodocumento' => ['required', new RuleCliente('numerodocumento'), $reglaDocumentoUnico],
                'retieneiva' => ['required', new RuleCliente('retieneiva')],
                'condicioniibb_id' => 'required',
                'vaweb' => ['required', new RuleCliente('vaweb')],
                'enviar_factura_mail' => 'nullable|boolean',
                'email' => ['nullable', 'string', 'max:255', new EmailsMultiples],
            ];
        else {
            $reglas = [
                'nombre' => 'required|max:255|',
                'domicilio' => 'required|max:255|',
                'descuento' => 'numeric|nullable|max:100',
                'localidad_id' => ['integer', 'nullable'],
                'provincia_id' => 'required',
                'provincia_iibb_id' => ['nullable', 'integer', 'exists:provincia,id'],
                'pais_id' => 'required',
                'zonavta_id' => ['integer', 'nullable'],
                'subzonavta_id' => ['integer', 'nullable'],
                'vendedor_id' => ['integer', 'nullable'],
                'cobrador_id' => ['integer', 'nullable'],
                'condicioniva_id' => ['integer', 'nullable'],
                'condicionventa_id' => ['integer', 'nullable'],
                'listaprecio_id' => ['integer', 'nullable'],
                'cuentacontable_id' => 'required',
                'numerodocumento' => ['required', new RuleCliente('numerodocumento'), $reglaDocumentoUnico],
                'retieneiva' => ['required', new RuleCliente('retieneiva')],
                'condicioniibb_id' => 'required',
                'enviar_factura_mail' => 'nullable|boolean',
                'email' => ['nullable', 'string', 'max:255', new EmailsMultiples],
            ];

            $reglas['secuencia_codigo'] = 'nullable|in:administracion,gastronomia,gastronomia_2500,cliente,empleado';

            if (ClienteAnitaNumeracionSupport::codigoManual()) {
                $reglas['codigo'] = [
                    'required',
                    'max:20',
                    new RuleClienteCodigoUnico($excluirClienteId),
                ];
            } elseif ($excluirClienteId !== null) {
                // Edición: el código no se cambia, pero si viene en el POST no puede chocar.
                $reglas['codigo'] = [
                    'nullable',
                    'max:20',
                    new RuleClienteCodigoUnico($excluirClienteId),
                ];
            }

            if (EntornoEmpresaSupport::esElBierzo()) {
                $reglas['emitecertificado'] = 'nullable|in:S,N,Emite Certificado,No Emite Certificado';
            }

            return $reglas;
        }
    }

    protected function prepareForValidation(): void
    {
        $localidadId = LocalidadProvinciaSupport::idConFallback(
            $this->input('localidad_id'),
            $this->input('localidad_id_previa')
        );
        if ($localidadId !== null) {
            $this->merge(['localidad_id' => $localidadId]);
        }

        $provinciaIibb = $this->input('provincia_iibb_id');
        if ($provinciaIibb === '' || $provinciaIibb === null || (int) $provinciaIibb <= 0) {
            $this->merge(['provincia_iibb_id' => null]);
        }

        $clienteId = $this->route('id') ? (int) $this->route('id') : null;
        $cuentaId = ClienteCuentacontableDefaultSupport::idParaGrabadoAbm(
            $clienteId,
            $this->input('cuentacontable_id')
        );
        if ($cuentaId !== null) {
            $this->merge(['cuentacontable_id' => $cuentaId]);
        }
    }
}
