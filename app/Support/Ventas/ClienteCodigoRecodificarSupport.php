<?php

namespace App\Support\Ventas;

use App\Models\Ventas\Cliente;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Recodifica el código de cliente en el ERP.
 * En AGG el código ya no se replica a Anita: es un campo propio del ERP.
 */
final class ClienteCodigoRecodificarSupport
{
    public static function habilitada(): bool
    {
        return config('app.empresa') === 'AGG'
            && (ClienteCodigoSecuenciaSupport::habilitada() || ClienteCodigoSecuenciaSupport::habilitada2500());
    }

    /**
     * @return array{codigo_anterior: string, codigo: string}
     */
    public static function recodificar(int $clienteId, string $modo, ?string $secuencia, ?string $codigoManual): array
    {
        if (! self::habilitada()) {
            throw new RuntimeException('La recodificación de clientes no está habilitada.');
        }

        return DB::transaction(function () use ($clienteId, $modo, $secuencia, $codigoManual): array {
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($clienteId);
            $anterior = trim((string) $cliente->codigo);
            $modo = trim($modo);

            if ($modo === 'secuencia') {
                $secuencia = trim((string) $secuencia);
                if ($secuencia === '') {
                    throw new RuntimeException('Elija la secuencia nueva.');
                }
                if ($secuencia === ClienteCodigoSecuenciaSupport::secuenciaDeCodigo($anterior)
                    && (
                        ClienteCodigoSecuenciaSupport::esGastronomia($anterior)
                        || ClienteCodigoSecuenciaSupport::esGastronomia2500($anterior)
                        || ClienteCodigoSecuenciaSupport::esAdministracionErp($anterior)
                    )
                ) {
                    throw new RuntimeException('El cliente ya está en esa secuencia. Use un código manual si quiere otro número.');
                }
                $nuevo = ClienteCodigoSecuenciaSupport::proximoDeSecuencia($secuencia, true);
            } elseif ($modo === 'manual') {
                $nuevo = ClienteCodigoSecuenciaSupport::normalizarCodigo((string) $codigoManual);
            } else {
                throw new RuntimeException('Modo de recodificación inválido.');
            }

            if (strcasecmp($nuevo, $anterior) === 0) {
                throw new RuntimeException('El código nuevo es igual al actual.');
            }
            if (ClienteCodigoSecuenciaSupport::codigoOcupado($nuevo, (int) $cliente->id)) {
                throw new RuntimeException('El código '.$nuevo.' ya está asignado a otro cliente.');
            }

            $cliente->codigo = $nuevo;
            $cliente->save();

            return [
                'codigo_anterior' => $anterior,
                'codigo' => $nuevo,
            ];
        });
    }
}
