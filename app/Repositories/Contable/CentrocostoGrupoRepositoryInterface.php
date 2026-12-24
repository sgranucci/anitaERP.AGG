<?php

namespace App\Repositories\Contable;

interface CentrocostoGrupoRepositoryInterface extends RepositoryInterface
{
    public function leeCentrocostoGrupo($filtros, bool $paginar);

    public function guardarAnita(array $data): void;

    public function actualizarAnita(array $data, string $codigoAnterior): void;

    public function eliminarAnita(string $codigo): void;
}
