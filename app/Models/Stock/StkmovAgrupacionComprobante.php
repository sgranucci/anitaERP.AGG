<?php

namespace App\Models\Stock;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Comprobantes que entran al reporte de movimientos por agrupación (El Bierzo).
 * Signo S suma al saldo (salida). Signo R resta (entrada / nota de crédito).
 */
class StkmovAgrupacionComprobante extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    public const SIGNO_SUMA = 'S';

    public const SIGNO_RESTA = 'R';

    protected $table = 'stkmov_agrupacion_comprobante';

    protected $fillable = [
        'codigo',
        'signo',
        'orden',
    ];

    /**
     * @return array<string, int> código => +1 suma / -1 resta
     */
    public static function mapaSignos(): array
    {
        $mapa = [];
        foreach (self::query()->orderBy('orden')->orderBy('codigo')->get(['codigo', 'signo']) as $fila) {
            $codigo = strtoupper(trim((string) $fila->codigo));
            if ($codigo === '') {
                continue;
            }
            $mapa[$codigo] = strtoupper((string) $fila->signo) === self::SIGNO_RESTA ? -1 : 1;
        }

        return $mapa;
    }
}
