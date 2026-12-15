<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Models\Stock\Listaprecio;
use App\Support\Configuracion\EntornoEmpresaSupport;

/**
 * Flag incluyeimpuesto de una lista, o default seguro si no hay precio / lista.
 *
 * 1 = precio final (IVA incluido); 2 / N = neto.
 * Sin lista: Ferli mayorista asume neto; el resto asume final (legado POS/AGG).
 */
final class ListaprecioIncluyeImpuestoSupport
{
    public static function flagParaLista(?int $listaprecioId): string
    {
        if ($listaprecioId !== null && $listaprecioId > 0) {
            $raw = Listaprecio::query()->whereKey($listaprecioId)->value('incluyeimpuesto');
            $flag = trim((string) ($raw ?? ''));
            if ($flag !== '') {
                return $flag;
            }
        }

        return self::defaultSinLista();
    }

    public static function defaultSinLista(): string
    {
        return EntornoEmpresaSupport::esFerli() ? '2' : '1';
    }
}
