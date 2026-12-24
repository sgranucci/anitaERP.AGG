<?php

namespace App\Repositories\Contable;

interface CentroCostoRepositoryInterface extends RepositoryInterface
{

    public function all();
    public function sincronizarConAnita();
    public function traerRegistroDeAnita($key);
	public function guardarAnita($request);
	public function actualizarAnita($request, $id);
    public function actualizarGrupoAnita(string $codigoCentrocosto, string $grupoCodigo): void;
	public function eliminarAnita($id);
    public function findPorId($id);
    public function findPorCodigo($codigo);

}

