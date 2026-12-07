<?php

/*
|--------------------------------------------------------------------------
| Búsqueda de combinaciones por foto
|--------------------------------------------------------------------------
| 1) Visión Gemini (describir + rankear candidatos del catálogo) — valor para local.
| 2) Fallback dHash + histograma RGB (índice local).
| Comando índice: php artisan stock:indexar-combinacion-fotos
*/

return [

    'habilitado' => filter_var(env('COMBINACION_BUSQUEDA_FOTO_HABILITADO', true), FILTER_VALIDATE_BOOLEAN),

    // Relativo a storage/app
    'indice_path' => env('COMBINACION_BUSQUEDA_FOTO_INDICE', 'stock/combinacion_foto_indice.json'),

    'top_k' => max(1, min(50, (int) env('COMBINACION_BUSQUEDA_FOTO_TOP_K', 12))),

    // Score mínimo [0..1] para devolver resultado (solo motor dHash)
    'score_minimo' => max(0.0, min(1.0, (float) env('COMBINACION_BUSQUEDA_FOTO_SCORE_MIN', 0.42))),

    // Peso dHash vs histograma de color (el resto va a hist)
    'peso_dhash' => max(0.0, min(1.0, (float) env('COMBINACION_BUSQUEDA_FOTO_PESO_DHASH', 0.40))),

    'max_upload_kb' => max(100, (int) env('COMBINACION_BUSQUEDA_FOTO_MAX_UPLOAD_KB', 8192)),

    /*
    | Visión (Gemini vía CI_LLM_GEMINI_*). Si falla, cae a dHash.
    */
    'vision_habilitado' => filter_var(env('COMBINACION_BUSQUEDA_FOTO_VISION', true), FILTER_VALIDATE_BOOLEAN),

    // Vacío = modelo de CI_LLM_GEMINI_MODEL
    'vision_model' => trim((string) env('COMBINACION_BUSQUEDA_FOTO_VISION_MODEL', '')),

    'vision_timeout' => max(30, (int) env('COMBINACION_BUSQUEDA_FOTO_VISION_TIMEOUT', 90)),

    // Candidatos textuales del catálogo antes de rankear
    'vision_candidatos_pool' => max(8, min(60, (int) env('COMBINACION_BUSQUEDA_FOTO_VISION_POOL', 24))),

    // Cuántos se mandan a Gemini para elegir (con foto)
    'vision_rank_max' => max(1, min(8, (int) env('COMBINACION_BUSQUEDA_FOTO_VISION_RANK_MAX', 6))),

    // Atajo: si el índice visual tiene un ganador claro, no llamar a Gemini para rankear
    'vision_atajo_min' => max(0.5, min(0.95, (float) env('COMBINACION_BUSQUEDA_FOTO_ATAJO_MIN', 0.65))),
    'vision_atajo_margen' => max(0.05, min(0.5, (float) env('COMBINACION_BUSQUEDA_FOTO_ATAJO_MARGEN', 0.08))),

    // Lado máximo al redimensionar para la API
    'vision_max_lado' => max(480, min(1600, (int) env('COMBINACION_BUSQUEDA_FOTO_VISION_MAX_LADO', 1024))),

    // Modelo para la elección final entre candidatos (vacío = vision_model)
    'vision_rank_model' => trim((string) env('COMBINACION_BUSQUEDA_FOTO_VISION_RANK_MODEL', '')),

    // local_o_stock | activas | todas
    'vision_universo' => trim((string) env('COMBINACION_BUSQUEDA_FOTO_UNIVERSO', 'local_o_stock')),

    // Índice visual: atributos de cada foto del catálogo (relativo a storage/app)
    'indice_visual_path' => env('COMBINACION_BUSQUEDA_FOTO_INDICE_VISUAL', 'stock/combinacion_foto_indice_visual.json'),

    // Candidatos que aporta el índice visual al pool
    'indice_visual_pool' => max(4, min(40, (int) env('COMBINACION_BUSQUEDA_FOTO_INDICE_VISUAL_POOL', 16))),

    // Fotos de góndola confirmadas con "Es este" (relativo a storage/app)
    'referencias_path' => env('COMBINACION_BUSQUEDA_FOTO_REFERENCIAS', 'stock/combinacion_foto_referencias'),

    'referencias_max_por_combinacion' => max(1, min(20, (int) env('COMBINACION_BUSQUEDA_FOTO_REFERENCIAS_MAX', 5))),
];
