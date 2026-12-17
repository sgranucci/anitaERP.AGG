<?php

namespace App\Repositories\Caja;

interface ChequeRepositoryInterface extends RepositoryInterface
{

    public function all();

    /**
     * @param  array<string, mixed>|string|null  $filtros
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Database\Eloquent\Collection<int, \App\Models\Caja\Cheque>
     */
    public function leeCheque($filtros, bool $flPaginando = true);

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function cortesCheque(array $filtros): array;

    /**
     * Cantidad y suma de monto del filtro completo, partido por moneda.
     *
     * @param  array<string, mixed>  $filtros
     * @return array{cantidad: int, por_moneda: list<array{moneda: string, cantidad: int, monto: float}>}
     */
    public function totalesPorMoneda(array $filtros): array;

    public function sincronizarConAnita();

    /**
     * @param  list<string>|null  $estados  null = abiertos (espacio/N)
     * @return array{leidos: int, creados: int, existentes: int, omitidos: int}
     */
    public function sincronizarCpromaeConAnita(?int $fechaDesdeYmd = null, ?array $estados = null): array;

    public function sincronizarCtermaeConAnita(bool $soloCartera = false): void;

    /**
     * Trae un cheque de terceros de Anita por cter_nro_interno, con el estado actual (incluye dados de baja).
     *
     * @return array{cheque: \App\Models\Caja\Cheque, ya_existia: bool, estado_conservado: bool}
     */
    public function traerCtermaePorNroInterno(int $nroInterno): array;
    public function traerRegistroDeAnita($key1, $key2, $key3);
	public function guardarAnita($request);
	public function actualizarAnita($request, $id);
	public function eliminarAnita($origen, $cuenta, $numeroCheque);
    public function findPorNumeroCheque($codigo);
    public function findPorNroInternoAnita(int $nroInterno): ?\App\Models\Caja\Cheque;
    public function vincularNroInternoAnita(int $chequeId, int $nroInterno): void;

    public function reservarNrosInternosAnitaCobranza(int $cobranzaId): void;

    /**
     * @return list<array{id:int,numerocheque:string,nro_interno:int,banco:string,monto:float,fechapago:string}>
     */
    public function listarChequesInternosCobranza(int $cobranzaId): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function guardarChequeIngresoEgreso(array $data, string $funcion, int $cajaMovimientoId);

}

