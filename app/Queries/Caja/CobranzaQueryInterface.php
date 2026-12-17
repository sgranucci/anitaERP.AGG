<?php

namespace App\Queries\Caja;

use Illuminate\Support\Collection;

interface CobranzaQueryInterface
{
    public function first();
    public function all();
    public function allQuery(array $campos);
    public function leeCobranza($busqueda, $caja_id, $flPaginando = null, ?string $fechaDesde = null, ?string $fechaHasta = null, ?array $qbe = null, string $origen = '', array $extra = []);

    /**
     * @param  array<string, mixed>  $extra
     * @return Collection<string, object>
     */
    public function totalesIndexPorReparto(string $busqueda, ?string $fechaDesde, ?string $fechaHasta, ?array $qbe, string $origen, array $extra): Collection;

    /**
     * @param  array<string, mixed>  $extra
     * @return object{cantidad_comprobantes: int, monto: float}
     */
    public function totalesIndexRango(string $busqueda, ?string $fechaDesde, ?string $fechaHasta, ?array $qbe, string $origen, array $extra): object;
}

