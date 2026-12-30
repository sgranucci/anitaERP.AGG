<?php

namespace App\Support\Ventas;

use App\ApiAnita;
use App\Models\Ventas\Cliente;
use App\Support\Database\SqlDialectSupport;
use RuntimeException;

/**
 * AGG: tres numeraciones de cliente.
 * Administración sigue ERP### (Anita + el mayor ya cargado en el ERP).
 * Gastronomía 7000–7999: clientes internos / directorio.
 * Gastronomía 2500–2599: invitaciones, eventos y centros internos.
 */
final class ClienteCodigoSecuenciaSupport
{
    public const ADMINISTRACION = 'administracion';

    public const GASTRONOMIA = 'gastronomia';

    public const GASTRONOMIA_2500 = 'gastronomia_2500';

    public static function habilitada(): bool
    {
        return config('app.empresa') === 'AGG'
            && self::desde() > 0
            && self::hasta() >= self::desde();
    }

    public static function habilitada2500(): bool
    {
        return config('app.empresa') === 'AGG'
            && self::desde2500() > 0
            && self::hasta2500() >= self::desde2500();
    }

    public static function esPedidoGastronomia(?string $secuencia): bool
    {
        return self::habilitada()
            && trim((string) $secuencia) === self::GASTRONOMIA;
    }

    public static function esPedidoGastronomia2500(?string $secuencia): bool
    {
        return self::habilitada2500()
            && trim((string) $secuencia) === self::GASTRONOMIA_2500;
    }

    public static function esGastronomia(?string $codigo): bool
    {
        return self::codigoEnRango($codigo, self::desde(), self::hasta(), self::habilitada());
    }

    public static function esGastronomia2500(?string $codigo): bool
    {
        return self::codigoEnRango($codigo, self::desde2500(), self::hasta2500(), self::habilitada2500());
    }

    public static function esAdministracionErp(?string $codigo): bool
    {
        return (bool) preg_match('/^ERP\d+$/i', trim((string) $codigo));
    }

    public static function secuenciaDeCodigo(?string $codigo): string
    {
        if (self::esGastronomia($codigo)) {
            return self::GASTRONOMIA;
        }
        if (self::esGastronomia2500($codigo)) {
            return self::GASTRONOMIA_2500;
        }

        return self::ADMINISTRACION;
    }

    /**
     * El selector se muestra al crear. En edición el código se cambia con Recodificar.
     */
    public static function muestraSelector(?string $codigo, bool $esAlta): bool
    {
        if (! self::habilitada() && ! self::habilitada2500()) {
            return false;
        }

        return $esAlta;
    }

    /**
     * Solo un código ERP puede pasar a la serie de gastronomía 7000 desde el combo de edición.
     * El resto de los cambios de código van por Recodificar.
     */
    public static function debeReasignarAGastronomia(?string $codigoActual, ?string $secuencia): bool
    {
        return self::esPedidoGastronomia($secuencia)
            && self::esAdministracionErp($codigoActual)
            && ! self::esGastronomia($codigoActual);
    }

    public static function proximoGastronomia(bool $bloquear = false): string
    {
        if (! self::habilitada()) {
            throw new RuntimeException('La secuencia de clientes de gastronomía no está habilitada.');
        }

        return self::proximoEnRango(self::desde(), self::hasta(), $bloquear, 'gastronomía');
    }

    public static function proximoGastronomia2500(bool $bloquear = false): string
    {
        if (! self::habilitada2500()) {
            throw new RuntimeException('La secuencia de clientes de gastronomía 2500 no está habilitada.');
        }

        return self::proximoEnRango(self::desde2500(), self::hasta2500(), $bloquear, 'gastronomía 2500');
    }

    public static function proximoAdministracion(): string
    {
        $numeroAnita = 0;
        try {
            $apiAnita = new ApiAnita;
            $dataAnita = json_decode($apiAnita->apiCall([
                'acc' => 'list',
                'tabla' => 'climae',
                'sistema' => 'ventas',
                'campos' => 'max(clim_cliente) as clim_cliente',
                'whereArmado' => " WHERE clim_cliente[1,3] = 'ERP' ",
            ]));
            $rawAnita = '';
            if (is_array($dataAnita) && isset($dataAnita[0]->clim_cliente)) {
                $rawAnita = (string) $dataAnita[0]->clim_cliente;
            }
            $numeroAnita = $rawAnita !== ''
                ? (int) filter_var($rawAnita, FILTER_SANITIZE_NUMBER_INT)
                : 0;
        } catch (\Throwable) {
            $numeroAnita = 0;
        }

        return self::proximoCodigoAdministracion($numeroAnita);
    }

    public static function proximoDeSecuencia(string $secuencia, bool $bloquear = false): string
    {
        $secuencia = trim($secuencia);
        if ($secuencia === self::GASTRONOMIA) {
            return self::proximoGastronomia($bloquear);
        }
        if ($secuencia === self::GASTRONOMIA_2500) {
            return self::proximoGastronomia2500($bloquear);
        }
        if ($secuencia === self::ADMINISTRACION) {
            return self::proximoAdministracion();
        }

        throw new RuntimeException('Secuencia de cliente inválida.');
    }

    /**
     * Siguiente ERP###. Toma el mayor entre Anita y los códigos ya grabados en el ERP
     * para no repetir un código que Anita todavía no devolvió.
     */
    public static function proximoCodigoAdministracion(int $ultimoNumeroAnita): string
    {
        $numero = max(0, $ultimoNumeroAnita, self::maxNumeroErpLocal()) + 1;

        do {
            $codigo = 'ERP'.str_pad((string) $numero, 3, '0', STR_PAD_LEFT);
            $numero++;
        } while (self::codigoOcupado($codigo));

        return $codigo;
    }

    public static function maxNumeroErpLocal(): int
    {
        $maximo = 0;
        $codigos = Cliente::withTrashed()
            ->where('codigo', 'like', 'ERP%')
            ->pluck('codigo');

        foreach ($codigos as $codigo) {
            if (preg_match('/^ERP(\d+)$/i', (string) $codigo, $coincidencias)) {
                $maximo = max($maximo, (int) $coincidencias[1]);
            }
        }

        return $maximo;
    }

    public static function codigoOcupado(string $codigo, ?int $exceptoClienteId = null): bool
    {
        $codigo = trim($codigo);
        if ($codigo === '') {
            return false;
        }

        $consulta = Cliente::withTrashed();
        if ($exceptoClienteId !== null && $exceptoClienteId > 0) {
            $consulta->where('id', '!=', $exceptoClienteId);
        }

        if (ctype_digit($codigo)) {
            $numero = (int) $codigo;
            $variantes = ClienteAnitaColisionSupport::variantesCodigoNumerico($numero);
            if ($variantes === []) {
                return false;
            }

            return $consulta->whereIn('codigo', $variantes)->exists();
        }

        return $consulta->where('codigo', $codigo)->exists();
    }

    public static function normalizarCodigo(string $codigo): string
    {
        $codigo = trim($codigo);
        if ($codigo === '') {
            throw new RuntimeException('Indique el código nuevo.');
        }
        if (strlen($codigo) > 10) {
            throw new RuntimeException('El código no puede superar 10 caracteres.');
        }
        if (preg_match('/^ERP\d+$/i', $codigo)) {
            return 'ERP'.str_pad((string) ((int) substr($codigo, 3)), 3, '0', STR_PAD_LEFT);
        }
        if (ctype_digit($codigo)) {
            $numero = (int) $codigo;
            if ($numero <= 0) {
                throw new RuntimeException('El código numérico tiene que ser mayor a cero.');
            }

            return (string) $numero;
        }
        if (! preg_match('/^[A-Za-z0-9]+$/', $codigo)) {
            throw new RuntimeException('El código solo admite letras y números.');
        }

        return strtoupper($codigo);
    }

    private static function proximoEnRango(int $desde, int $hasta, bool $bloquear, string $etiqueta): string
    {
        $cast = SqlDialectSupport::castEntero('codigo');

        $consulta = Cliente::withTrashed()
            ->whereRaw(SqlDialectSupport::coincideRegex('codigo'), ['^[0-9]+$'])
            ->whereRaw($cast.' BETWEEN ? AND ?', [$desde, $hasta]);
        if ($bloquear) {
            $consulta->lockForUpdate();
        }
        $ocupados = $consulta->pluck('codigo');

        $maximo = $desde - 1;
        foreach ($ocupados as $codigo) {
            $numero = (int) $codigo;
            if ($numero > $maximo) {
                $maximo = $numero;
            }
        }

        $siguiente = $maximo + 1;
        while ($siguiente <= $hasta && self::codigoOcupado((string) $siguiente)) {
            $siguiente++;
        }

        if ($siguiente > $hasta) {
            throw new RuntimeException(
                'No hay códigos libres en la secuencia de '.$etiqueta.' ('.$desde.'–'.$hasta.').'
            );
        }

        return (string) $siguiente;
    }

    private static function codigoEnRango(?string $codigo, int $desde, int $hasta, bool $habilitada): bool
    {
        if (! $habilitada || $desde <= 0 || ! ctype_digit(trim((string) $codigo))) {
            return false;
        }

        $numero = (int) $codigo;

        return $numero >= $desde && $numero <= $hasta;
    }

    private static function desde(): int
    {
        return (int) config('cliente.SECUENCIA_GASTRONOMIA_DESDE', 0);
    }

    private static function hasta(): int
    {
        return (int) config('cliente.SECUENCIA_GASTRONOMIA_HASTA', 0);
    }

    private static function desde2500(): int
    {
        return (int) config('cliente.SECUENCIA_GASTRONOMIA_2500_DESDE', 0);
    }

    private static function hasta2500(): int
    {
        return (int) config('cliente.SECUENCIA_GASTRONOMIA_2500_HASTA', 0);
    }
}
