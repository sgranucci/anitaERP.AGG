<?php

namespace App\Http\Requests;

use App\Models\Compras\Concepto_Ivacompra;
use App\Models\Contable\Cuentacontable;
use App\Models\Ventas\Puntoventa;
use App\Support\Configuracion\ParametroSistemaSupport;
use App\Support\Contable\CuentacontableArbolSupport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ValidacionConfiguracionGeneral extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $parametros = $this->input('parametros', []);
        if (! is_array($parametros)) {
            return;
        }
        foreach (ParametroSistemaSupport::definiciones() as $clave => $def) {
            if (! in_array($def['tipo'] ?? '', ['cuentacaja', 'concepto_ivacompra', 'cuentacontable', 'puntoventa'], true)) {
                continue;
            }
            if (! array_key_exists($clave, $parametros)) {
                continue;
            }
            $valor = $parametros[$clave];
            if ($valor === '' || $valor === null || (int) $valor <= 0) {
                $parametros[$clave] = null;
            }
        }
        $this->merge(['parametros' => $parametros]);
    }

    /** @return array<string, string> */
    public function rules(): array
    {
        $rules = [];
        foreach (ParametroSistemaSupport::definiciones() as $clave => $def) {
            $rules['parametros.'.$clave] = match ($def['tipo']) {
                'entero' => 'required|integer|min:0',
                'cuentacaja' => 'nullable|integer|min:1|exists:cuentacaja,id',
                'cuentacontable' => [
                    'nullable',
                    'integer',
                    'min:1',
                    Rule::exists('cuentacontable', 'id'),
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        if ((int) $value <= 0) {
                            return;
                        }
                        $cuenta = Cuentacontable::query()->find((int) $value);
                        if (! $cuenta) {
                            return;
                        }
                        if ((string) $cuenta->tipocuenta !== CuentacontableArbolSupport::TIPO_IMPUTABLE) {
                            $fail('La cuenta '.$cuenta->codigo.' no es imputable.');
                        }
                    },
                ],
                'puntoventa' => [
                    'nullable',
                    'integer',
                    'min:1',
                    Rule::exists('puntoventa', 'id')->whereNull('deleted_at'),
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        $pv = Puntoventa::query()->find((int) $value);
                        if (! $pv) {
                            return;
                        }
                        $estado = strtoupper(trim((string) ($pv->estado ?? 'A')));
                        if ($estado === 'I' || $estado === 'S') {
                            $fail('El punto de venta '.$pv->codigo.' está inactivo.');
                        }
                    },
                ],
                'concepto_ivacompra' => [
                    'nullable',
                    'integer',
                    'min:1',
                    Rule::exists('concepto_ivacompra', 'id'),
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        if ((int) $value <= 0) {
                            return;
                        }
                        $concepto = Concepto_Ivacompra::query()->find((int) $value);
                        if (! $concepto) {
                            return;
                        }
                        $retiene = strtoupper(trim((string) ($concepto->retieneganancia ?? 'N'))) === 'S'
                            || strtoupper(trim((string) ($concepto->retieneIIBB ?? 'N'))) === 'S';
                        if ($retiene) {
                            $fail('El concepto '.$concepto->codigo.' retiene ganancias o ingresos brutos. Elegí uno que no retenga.');
                        }
                    },
                ],
                'empresa' => 'required|integer|min:1|exists:empresa,id',
                'boolean' => 'required|in:0,1',
                'email' => 'nullable|email|max:255',
                'hora' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
                'emails' => ['nullable', 'string', 'max:255', function (string $attribute, mixed $value, \Closure $fail): void {
                    $raw = trim((string) $value);
                    if ($raw === '') {
                        return;
                    }
                    foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $parte) {
                        $mail = trim((string) $parte);
                        if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL) === false) {
                            $fail('«'.$mail.'» no es un correo válido.');
                        }
                    }
                }],
                'texto' => $clave === ParametroSistemaSupport::CLAVE_VENTAS_ARTICULO_FLETE_SKU
                    ? 'nullable|string|max:30'
                    : 'required|string|max:120',
                'select' => 'required|in:'.implode(',', array_keys($def['opciones'] ?? [])),
                default => 'required|numeric|min:0',
            };
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $attrs = [];
        foreach (ParametroSistemaSupport::definiciones() as $clave => $def) {
            $attrs['parametros.'.$clave] = $def['etiqueta'];
        }

        return $attrs;
    }
}
