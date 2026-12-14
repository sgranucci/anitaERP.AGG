<?php

namespace App\Http\Requests;

use App\Models\Sueldos\Liquidacion_Sueldos;
use App\Support\Sueldos\LiquidacionAlcanceRecibo;
use App\Support\Sueldos\LiquidacionReplicaDestino;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ValidacionLiquidacion_Sueldos extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        $id = $this->route('id');
        $esAlta = $id === null;
        // En edición la empresa no cambia: unicidad del código Anita por empresa del registro.
        $empresaId = $esAlta
            ? $this->input('empresa_id')
            : (Liquidacion_Sueldos::query()->whereKey($id)->value('empresa_id') ?? $this->input('empresa_id'));

        return [
            'empresa_id' => [Rule::requiredIf($esAlta), 'integer', 'exists:empresa,id'],
            // Código Anita (mael_liquidacion). Vacío en alta => próximo automático.
            'numero' => [
                Rule::requiredIf(! $esAlta),
                'nullable',
                'integer',
                'min:1',
                Rule::unique('liquidacion_sueldos', 'numero')
                    ->where(fn ($q) => $q->where('empresa_id', $empresaId))
                    ->ignore($id),
            ],
            'alcance' => ['nullable', 'string', Rule::in(LiquidacionAlcanceRecibo::permitidos())],
            'descripcion' => 'required|string|max:60',
            'tipo' => ['required', 'string', Rule::in(array_keys(Liquidacion_Sueldos::TIPOS))],
            'tipo_vacaciones' => [
                Rule::requiredIf(fn () => (string) $this->input('tipo') === 'vacaciones'),
                'nullable',
                'integer',
                Rule::in(array_keys(Liquidacion_Sueldos::TIPOS_VACACIONES)),
            ],
            'motivoegreso_id' => 'nullable|integer|exists:motivoegreso_sueldos,id',
            'periodo' => ['required', 'regex:/^\d{4}-?\d{2}$/'],
            'periodo_desde' => 'nullable|date',
            'periodo_hasta' => 'nullable|date|after_or_equal:periodo_desde',
            'fecha_liquidacion' => 'nullable|date',
            'fecha_pago' => 'nullable|date',
            'lugar_pago' => 'nullable|string|max:60',
            'simulacion' => 'nullable|boolean',
            'acumula_novedades' => 'nullable|boolean',
            'banco_deposito' => 'nullable|string|max:60',
            'periodo_deposito' => 'nullable|string|max:15',
            'fecha_ultimo_deposito' => 'nullable|date',
            'observacion' => 'nullable|string|max:2000',
            'empleados_modo' => ['nullable', 'string', Rule::in(['todos', 'seleccion'])],
            'empleado_ids' => ['nullable', 'array'],
            'empleado_ids.*' => ['integer', 'exists:empleado_sueldos,id'],
            'destino_corrida' => ['nullable', 'string', Rule::in([
                LiquidacionReplicaDestino::SOLO_ACTUAL,
                LiquidacionReplicaDestino::ELEGIR,
            ])],
            'replica_empresa_ids' => ['nullable', 'array'],
            'replica_empresa_ids.*' => ['integer', 'exists:empresa,id'],
            'replicar_novedades' => ['nullable', 'boolean'],
            'novedad_empresas_elegidas' => ['nullable', 'boolean'],
            'novedad_empresa_ids' => ['nullable', 'array'],
            'novedad_empresa_ids.*' => ['integer', 'exists:empresa,id'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $modo = (string) $this->input('empleados_modo', 'todos');
            $ids = array_filter((array) $this->input('empleado_ids', []));
            if ($modo === 'seleccion' && $ids === []) {
                $v->errors()->add('empleado_ids', 'Seleccioná al menos un empleado, o usá «Todos los que correspondan».');
            }

            if (! $this->route('id')) {
                $this->validarReplicaEmpresas($v);
            }
        });
    }

    public function attributes()
    {
        return [
            'empresa_id' => 'empresa',
            'replica_empresa_ids' => 'empresas a replicar',
            'novedad_empresa_ids' => 'empresas para las novedades',
            'destino_corrida' => 'destino de la corrida',
            'numero' => 'código Anita',
            'descripcion' => 'descripción',
            'tipo' => 'tipo de liquidación',
            'tipo_vacaciones' => 'tipo de vacaciones (plus/adelanto/ambos)',
            'periodo' => 'período',
            'fecha_pago' => 'fecha de pago',
        ];
    }

    protected function prepareForValidation(): void
    {
        $numero = $this->input('numero');
        $tipo = (string) $this->input('tipo');
        $tipoVac = $this->input('tipo_vacaciones');
        $destino = (string) $this->input('destino_corrida');
        $destino = in_array($destino, [LiquidacionReplicaDestino::SOLO_ACTUAL, LiquidacionReplicaDestino::ELEGIR], true)
            ? $destino
            : LiquidacionReplicaDestino::SOLO_ACTUAL;
        $origenEmpresa = (int) $this->input('empresa_id');
        $replicas = array_values(array_unique(array_filter(array_map(
            'intval',
            (array) $this->input('replica_empresa_ids', [])
        ), fn (int $id) => $id > 0 && $id !== $origenEmpresa)));
        if ($destino !== LiquidacionReplicaDestino::ELEGIR) {
            $replicas = [];
        }
        $pidioListaNovedades = $this->boolean('novedad_empresas_elegidas') || $this->exists('novedad_empresa_ids');
        $novedadIds = null;
        if ($pidioListaNovedades) {
            $novedadIds = array_values(array_unique(array_filter(array_map(
                'intval',
                (array) $this->input('novedad_empresa_ids', [])
            ), fn (int $id) => $id > 0 && $id !== $origenEmpresa)));
        }

        $this->merge([
            'periodo' => preg_replace('/\D+/', '', (string) $this->input('periodo')),
            'numero' => ($numero === null || $numero === '') ? null : (int) preg_replace('/\D+/', '', (string) $numero),
            'tipo_vacaciones' => $tipo === 'vacaciones'
                ? (($tipoVac === null || $tipoVac === '') ? null : (int) $tipoVac)
                : null,
            'simulacion' => $this->boolean('simulacion'),
            'acumula_novedades' => $this->has('acumula_novedades') ? $this->boolean('acumula_novedades') : true,
            'alcance' => LiquidacionAlcanceRecibo::normalizar($this->input('alcance')),
            'empleados_modo' => in_array((string) $this->input('empleados_modo'), ['todos', 'seleccion'], true)
                ? (string) $this->input('empleados_modo')
                : 'todos',
            'empleado_ids' => array_values(array_unique(array_map(
                'intval',
                array_filter((array) $this->input('empleado_ids', []))
            ))),
            'motivoegreso_id' => $this->filled('motivoegreso_id') ? $this->input('motivoegreso_id') : null,
            'destino_corrida' => $destino,
            'replica_empresa_ids' => $replicas,
            'replicar_novedades' => $this->boolean('replicar_novedades'),
            'novedad_empresas_elegidas' => $this->boolean('novedad_empresas_elegidas'),
            'novedad_empresa_ids' => $novedadIds,
        ]);
    }

    private function validarReplicaEmpresas($validator): void
    {
        $destino = (string) $this->input('destino_corrida', LiquidacionReplicaDestino::SOLO_ACTUAL);
        $replicas = array_map('intval', (array) $this->input('replica_empresa_ids', []));
        if ($destino === LiquidacionReplicaDestino::ELEGIR && $replicas === []) {
            $validator->errors()->add('replica_empresa_ids', 'Elegí al menos una empresa para replicar la corrida.');
        }
        $novedades = array_map('intval', (array) $this->input('novedad_empresa_ids', []));
        if ($this->boolean('replicar_novedades') && $this->boolean('novedad_empresas_elegidas') && $novedades === []) {
            $validator->errors()->add('novedad_empresa_ids', 'Marcá al menos una empresa para copiar las novedades.');
        }

        $asignadas = collect(session('usuario_empresas', []))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->values()
            ->all();
        if ($asignadas === []) {
            return;
        }

        $origen = (int) $this->input('empresa_id');
        if ($origen > 0 && ! in_array($origen, $asignadas, true)) {
            $validator->errors()->add('empresa_id', 'La empresa no está asignada a tu usuario.');
        }
        foreach ($replicas as $id) {
            if (! in_array($id, $asignadas, true)) {
                $validator->errors()->add('replica_empresa_ids', 'Hay empresas que no están asignadas a tu usuario.');
                break;
            }
        }
        foreach ($novedades as $id) {
            if (! in_array($id, $asignadas, true)) {
                $validator->errors()->add('novedad_empresa_ids', 'Hay empresas que no están asignadas a tu usuario.');
                break;
            }
        }
    }
}
