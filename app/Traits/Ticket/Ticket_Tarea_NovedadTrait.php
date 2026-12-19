<?php

namespace App\Traits\Ticket;

trait Ticket_Tarea_NovedadTrait {

	public static $enumEstado = [
		['id' => '1', 'valor' => 'P', 'nombre'  => 'Pendiente'],
		['id' => '2', 'valor' => 'E', 'nombre'  => 'En ejecución'],
		['id' => '3', 'valor' => 'F', 'nombre'  => 'Finalizada'],
		['id' => '4', 'valor' => 'W', 'nombre'  => 'En espera'],
		['id' => '5', 'valor' => 'S', 'nombre'  => 'Suspendida'],
		//['id' => '6', 'valor' => 'B', 'nombre'  => 'Baja'],
		['id' => '6', 'valor' => 'R', 'nombre'  => 'Reasignar'],
		['id' => '7', 'valor' => 'A', 'nombre'  => 'Asignada'],
			];

	/**
	 * El array es 0-based; el id de negocio no coincide con el índice.
	 */
	public static function nombreEstadoPorId(string|int $id): string
	{
		$buscado = (string) $id;
		foreach (self::$enumEstado as $fila) {
			if ((string) ($fila['id'] ?? '') === $buscado) {
				return (string) $fila['nombre'];
			}
		}

		throw new \InvalidArgumentException('Estado de novedad de ticket desconocido: '.$buscado);
	}
}

