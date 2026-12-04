<?php

/*
|--------------------------------------------------------------------------
| Búsqueda de combinaciones por foto (huella visual local)
|--------------------------------------------------------------------------
| Indexa fotos de combinacion (fotos_articulos) con dHash + histograma RGB.
| No requiere CLIP/Ollama. Comando: php artisan stock:indexar-combinacion-fotos
*/

return [

    'habilitado' => filter_var(env('COMBINACION_BUSQUEDA_FOTO_HABILITADO', true), FILTER_VALIDATE_BOOLEAN),

    // Relativo a storage/app
    'indice_path' => env('COMBINACION_BUSQUEDA_FOTO_INDICE', 'stock/combinacion_foto_indice.json'),

    'top_k' => max(1, min(50, (int) env('COMBINACION_BUSQUEDA_FOTO_TOP_K', 12))),

    // Score mínimo [0..1] para devolver resultado
    'score_minimo' => max(0.0, min(1.0, (float) env('COMBINACION_BUSQUEDA_FOTO_SCORE_MIN', 0.42))),

    // Peso dHash vs histograma de color (el resto va a hist)
    'peso_dhash' => max(0.0, min(1.0, (float) env('COMBINACION_BUSQUEDA_FOTO_PESO_DHASH', 0.40))),

    'max_upload_kb' => max(100, (int) env('COMBINACION_BUSQUEDA_FOTO_MAX_UPLOAD_KB', 8192)),
];
