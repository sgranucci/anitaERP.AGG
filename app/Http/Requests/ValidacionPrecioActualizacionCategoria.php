<?php

namespace App\Http\Requests;

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Foundation\Http\FormRequest;

class ValidacionPrecioActualizacionCategoria extends FormRequest
{
  public function authorize(): bool
  {
    return true;
  }

  public function rules(): array
  {
    return [
      'alcance' => 'required|in:categoria,articulo',
      'criterio' => 'required|in:rango,lista',
      'categoria_desde_id' => 'nullable|integer|exists:categoria,id',
      'categoria_hasta_id' => 'nullable|integer|exists:categoria,id',
      'articulo_desde_id' => 'nullable|integer|exists:articulo,id',
      'articulo_hasta_id' => 'nullable|integer|exists:articulo,id',
      'categoria_ids' => 'nullable|array|max:200',
      'categoria_ids.*' => 'integer|distinct|exists:categoria,id',
      'articulo_ids' => 'nullable|array|max:200',
      'articulo_ids.*' => 'integer|distinct|exists:articulo,id',
      'listaprecio_desde_id' => 'nullable|integer|exists:listaprecio,id',
      'listaprecio_hasta_id' => 'nullable|integer|exists:listaprecio,id',
      'fecha_referencia' => 'required|date_format:Y-m-d',
      'nueva_fechavigencia' => 'required|date_format:Y-m-d|after_or_equal:fecha_referencia',
      'porcentaje' => 'required|numeric|between:-99.99,999.99',
    ];
  }

  public function withValidator($validator): void
  {
    $validator->after(function ($validator) {
      $alcance = (string) $this->input('alcance');
      $criterio = (string) $this->input('criterio');

      if ($criterio === 'lista') {
        $key = $alcance === 'articulo' ? 'articulo_ids' : 'categoria_ids';
        $ids = array_filter(array_map('intval', (array) $this->input($key, [])));
        if ($ids === []) {
          $validator->errors()->add($key, 'Agregá al menos un código a la lista.');
        }

        return;
      }

      $desde = (int) $this->input($alcance === 'articulo' ? 'articulo_desde_id' : 'categoria_desde_id');
      $hasta = (int) $this->input($alcance === 'articulo' ? 'articulo_hasta_id' : 'categoria_hasta_id');
      if ($desde <= 0 && $hasta <= 0) {
        $validator->errors()->add('alcance', 'Indicá el código desde, el hasta, o los dos.');
      }
    });
  }

  public function messages(): array
  {
    $grupo = EntornoEmpresaSupport::esElBierzo();
    $que = $grupo ? 'grupo' : 'categoría';
    $plural = $grupo ? 'grupos' : 'categorías';

    return [
      'alcance.required' => 'Elegí si el ajuste es por '.$que.' o por artículo.',
      'criterio.required' => 'Elegí rango o lista.',
      'nueva_fechavigencia.after_or_equal' => 'La nueva vigencia debe ser igual o posterior a la fecha de referencia de precios.',
      'porcentaje.required' => 'Indicá el porcentaje de ajuste.',
      'porcentaje.between' => 'El porcentaje debe estar entre -99,99 y 999,99.',
      'categoria_ids.max' => 'La lista admite hasta 200 '.$plural.'. Para más, usá un rango.',
      'articulo_ids.max' => 'La lista admite hasta 200 artículos. Para más, usá un rango.',
    ];
  }
}
