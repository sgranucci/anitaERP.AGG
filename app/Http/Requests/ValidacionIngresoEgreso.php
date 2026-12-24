<?php

namespace App\Http\Requests;

use App\Support\Caja\IngresoEgresoCanjeChequeSupport;
use App\Support\Caja\IngresoEgresoCotizacionMonedaSupport;
use App\Support\Caja\IngresoEgresoCuadreCajaAsientoSupport;
use App\Support\Caja\IngresoEgresoMonedaCuentaSupport;
use App\Support\Caja\IngresoEgresoOperacionVariaSupport;
use App\Support\Caja\IngresoEgresoSolicitudpagoSupport;
use App\Support\Caja\IngresoEgresoTransferenciaSupport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class ValidacionIngresoEgreso extends FormRequest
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
        ];
    }

    protected function prepareForValidation(): void
    {
        $data = $this->all();
        try {
            IngresoEgresoSolicitudpagoSupport::aplicarPagoDesdeSolicitud($data);
        } catch (InvalidArgumentException $e) {
            return;
        }
        $merge = [];
        if (isset($data['tipotransaccion_caja_id'])) {
            $merge['tipotransaccion_caja_id'] = $data['tipotransaccion_caja_id'];
        }
        if (isset($data['proveedor_id'])) {
            $merge['proveedor_id'] = $data['proveedor_id'];
        }
        if (isset($data['solicitudpago_id'])) {
            $merge['solicitudpago_id'] = $data['solicitudpago_id'];
        }
        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            try {
                IngresoEgresoTransferenciaSupport::assertCuentasDeLaEmpresa($this->all());
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('cuentacaja_ids', $e->getMessage());
            }

            try {
                IngresoEgresoMonedaCuentaSupport::assertMonedaDeLaCuenta($this->all());
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('moneda_ids', $e->getMessage());
            }

            try {
                IngresoEgresoTransferenciaSupport::assertBalanceado($this->all());
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('tipotransaccion_caja_id', $e->getMessage());
            }

            try {
                IngresoEgresoCanjeChequeSupport::assertTieneReemplazos($this->all());
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('cheque_anulado_ids', $e->getMessage());
            }

            try {
                IngresoEgresoOperacionVariaSupport::assertSinComprobantesIva($this->all());
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('comprobantes_ivacompra_json', $e->getMessage());
            }

            try {
                $alineado = IngresoEgresoCotizacionMonedaSupport::alinearCotizacionesConOperacion($this->all());
                $mergeCotiz = [];
                foreach ([
                    'cotizaciones',
                    'cotizacionasientos',
                    'cotizacioncheque_recibidos',
                    'cotizacioncheque_emitidos',
                    'cotizacioncheque_reemplazo',
                ] as $campo) {
                    if (array_key_exists($campo, $alineado)) {
                        $mergeCotiz[$campo] = $alineado[$campo];
                    }
                }
                if ($mergeCotiz !== []) {
                    $this->merge($mergeCotiz);
                }
                IngresoEgresoCotizacionMonedaSupport::assertCotizacionEnMonedaExtranjera($this->all());
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add(
                    IngresoEgresoCotizacionMonedaSupport::campoConError($this->all()),
                    $e->getMessage()
                );
            }

            try {
                $dataCuadre = $this->all();
                IngresoEgresoCuadreCajaAsientoSupport::prepararYAssertCuadre($dataCuadre);
                if (array_key_exists('montos', $dataCuadre)) {
                    $this->merge(['montos' => $dataCuadre['montos']]);
                }
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('montos', $e->getMessage());
            }

            try {
                IngresoEgresoSolicitudpagoSupport::assertMontoCoincideConSolicitud($this->all());
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('solicitudpago_id', $e->getMessage());
            }

            if (! $this->route('id') && ! $this->filled('id')) {
                try {
                    IngresoEgresoSolicitudpagoSupport::assertSolicitudDisponibleParaPagar($this->all());
                } catch (InvalidArgumentException $e) {
                    $validator->errors()->add('solicitudpago_id', $e->getMessage());
                }
            }

            try {
                $tmp = $this->all();
                IngresoEgresoSolicitudpagoSupport::aplicarPagoDesdeSolicitud($tmp);
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('tipotransaccion_caja_id', $e->getMessage());
            }
        });
    }
}
