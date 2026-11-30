<?php

declare(strict_types=1);

namespace App\Services\Configuracion;

use App\Models\Configuracion\Provincia;
use App\Support\Configuracion\ParametroSistemaSupport;
use App\Support\Configuracion\Sircip\SircipCampo7;
use App\Support\Configuracion\Sircip\SircipPadronLineaParser;
use App\Support\Configuracion\Sircip\SircipVigenciaSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Motor de percepción SIRCIP (Guía operativa COMARB, árbol de decisión).
 *
 * Solo calcula y devuelve; no graba nada. Recibe empresa, fecha, CUIT del cliente,
 * provincia de entrega y base (neto antes de impuestos, sin bienes de uso).
 *
 * - CUIT en el padrón: Regla 1 (alícuota de la letra, tipo 1; letra A = tipo 2 informativo)
 *   y, si el código de la jurisdicción de entrega es 2, Regla 2 (sobretasa, tipo 5).
 * - CUIT fuera del padrón y entrega en jurisdicción adherida: Regla 3 (tipo 4).
 * - Jurisdicción no adherida: fuera de SIRCIP (sigue el régimen actual).
 *
 * Solo opera donde la empresa es agente y está habilitada (SircipVigenciaSupport::habilitada).
 */
final class SircipPercepcionService
{
    public const TIPO_PADRON = 1;

    public const TIPO_INFORMATIVO = 2;

    public const TIPO_NO_INSCRIPTO = 4;

    public const TIPO_SOBRETASA = 5;

    /** @var array<string, string|null> */
    private array $periodoCache = [];

    /** @var array<string, string|null> */
    private array $campo7Muestra = [];

    /**
     * @return array{
     *   aplica: bool,
     *   motivo: string,
     *   jurisdiccion: int|null,
     *   provincia_id: int|null,
     *   periodo_padron: string|null,
     *   filas: list<array<string, mixed>>,
     *   registros: list<array<string, mixed>>
     * }
     */
    public function evaluar(int $empresaId, string $fecha, ?string $cuit, ?int $provinciaId, float $base, bool $ignorarHabilitacion = false): array
    {
        $salida = [
            'aplica' => false,
            'motivo' => '',
            'jurisdiccion' => null,
            'provincia_id' => null,
            'periodo_padron' => null,
            'filas' => [],
            'registros' => [],
        ];

        $fecha = substr($fecha, 0, 10);
        $provincia = ($provinciaId !== null && $provinciaId > 0) ? Provincia::query()->find($provinciaId) : null;
        $jur = $provincia !== null ? (int) $provincia->jurisdiccion : 0;
        if ($provincia === null || $jur <= 0) {
            $salida['motivo'] = 'sin_jurisdiccion_entrega';

            return $salida;
        }
        $salida['jurisdiccion'] = $jur;
        $salida['provincia_id'] = (int) $provincia->id;

        // $ignorarHabilitacion: solo el simulador de solo lectura (prueba sobre facturas anteriores a la vigencia).
        if (! $ignorarHabilitacion && ! SircipVigenciaSupport::habilitada($empresaId, $jur, $fecha)) {
            $salida['motivo'] = 'no_habilitada';

            return $salida;
        }

        $periodo = $this->periodoEfectivo($fecha);
        if ($periodo === null) {
            $salida['motivo'] = 'sin_padron';

            return $salida;
        }
        $salida['periodo_padron'] = $periodo;

        $cuitLimpio = preg_replace('/\D+/', '', (string) $cuit) ?? '';
        if (strlen($cuitLimpio) !== 11) {
            $salida['motivo'] = 'cuit_invalido';

            return $salida;
        }

        $fila = DB::table('padron_sircip')
            ->where('periodo', $periodo)
            ->where('cuit', $cuitLimpio)
            ->first(['crc', 'alicuota_letra', 'campo7']);

        $muestra = $fila !== null ? (string) $fila->campo7 : $this->campo7Muestra($periodo);
        if ($muestra === '' || ! SircipCampo7::adherida($muestra, $jur)) {
            // Entrega en una jurisdicción que no adhirió a SIRCIP en este padrón.
            $salida['motivo'] = 'no_adherida';

            return $salida;
        }

        $base = round($base, 2);
        $salida['aplica'] = true;
        $nombre = (string) $provincia->nombre;

        if ($fila === null) {
            $alicuota = ParametroSistemaSupport::decimal(ParametroSistemaSupport::CLAVE_SIRCIP_ALICUOTA_NO_INSCRIPTO, 2.0);
            $this->agregar($salida, self::TIPO_NO_INSCRIPTO, $jur, (int) $provincia->id, $periodo, null, null, $alicuota, $base,
                $this->leyenda(ParametroSistemaSupport::CLAVE_SIRCIP_LEYENDA_NO_INSCRIPTO, $nombre));
            $salida['motivo'] = 'no_inscripto';

            return $salida;
        }

        $letra = strtoupper((string) $fila->alicuota_letra);
        $porcentaje = SircipPadronLineaParser::porcentajeLetra($letra);
        $crc = (int) $fila->crc;
        if ($porcentaje === null) {
            $salida['aplica'] = false;
            $salida['motivo'] = 'letra_invalida';

            return $salida;
        }

        $this->agregar($salida, $porcentaje > 0 ? self::TIPO_PADRON : self::TIPO_INFORMATIVO, $jur, (int) $provincia->id,
            $periodo, $crc, $letra, $porcentaje, $base,
            $this->leyenda(ParametroSistemaSupport::CLAVE_SIRCIP_LEYENDA_PERCEPCION, $nombre));

        if (SircipCampo7::estado((string) $fila->campo7, $jur) === 2) {
            $sobretasa = ParametroSistemaSupport::decimal(ParametroSistemaSupport::CLAVE_SIRCIP_SOBRETASA_FALTA_ALTA, 1.0);
            $this->agregar($salida, self::TIPO_SOBRETASA, $jur, (int) $provincia->id, $periodo, $crc, $letra, $sobretasa, $base,
                $this->leyenda(ParametroSistemaSupport::CLAVE_SIRCIP_LEYENDA_FALTA_ALTA, $nombre));
        }
        $salida['motivo'] = 'en_padron';

        return $salida;
    }

    /**
     * Período de padrón a usar para la fecha de la factura: el de su mes si está cargado;
     * si no, el último cargado anterior (guía: «si falta, el último publicado»).
     */
    public function periodoEfectivo(string $fecha): ?string
    {
        $pedido = SircipVigenciaSupport::periodoDeFecha($fecha);
        if (array_key_exists($pedido, $this->periodoCache)) {
            return $this->periodoCache[$pedido];
        }

        $usado = null;
        try {
            if (Schema::hasTable('padron_sircip')) {
                if (SircipVigenciaSupport::periodoCargado($pedido)) {
                    $usado = $pedido;
                } else {
                    $anterior = DB::table('padron_sircip')->where('periodo', '<', $pedido)->max('periodo');
                    $usado = $anterior !== null ? (string) $anterior : null;
                }
            }
        } catch (Throwable) {
            $usado = null;
        }

        return $this->periodoCache[$pedido] = $usado;
    }

    private function campo7Muestra(string $periodo): string
    {
        if (! array_key_exists($periodo, $this->campo7Muestra)) {
            $this->campo7Muestra[$periodo] = DB::table('padron_sircip')->where('periodo', $periodo)->value('campo7');
        }

        return (string) $this->campo7Muestra[$periodo];
    }

    private function leyenda(string $clave, string $jurisdiccion): string
    {
        $texto = ParametroSistemaSupport::texto($clave, $this->leyendaDefault($clave));

        return str_replace('{jurisdiccion}', $jurisdiccion, $texto);
    }

    private function leyendaDefault(string $clave): string
    {
        return match ($clave) {
            ParametroSistemaSupport::CLAVE_SIRCIP_LEYENDA_FALTA_ALTA => 'Percepción SIRCIP por falta de alta en {jurisdiccion}',
            ParametroSistemaSupport::CLAVE_SIRCIP_LEYENDA_NO_INSCRIPTO => 'Percepción SIRCIP por no inscripto en {jurisdiccion}',
            default => 'Percepción SIRCIP',
        };
    }

    /**
     * @param  array<string, mixed>  $salida
     */
    private function agregar(
        array &$salida,
        int $tipo,
        int $jur,
        int $provinciaId,
        string $periodo,
        ?int $crc,
        ?string $letra,
        float $alicuota,
        float $base,
        string $leyenda,
    ): void {
        $importe = $tipo === self::TIPO_INFORMATIVO ? 0.0 : round($base * $alicuota / 100.0, 2);

        $salida['registros'][] = [
            'tipo_registro' => $tipo,
            'jurisdiccion' => $jur,
            'provincia_id' => $provinciaId,
            'periodo_padron' => $periodo,
            'crc' => $crc,
            'alicuota_letra' => $letra,
            'alicuota' => $alicuota,
            'base' => $base,
            'importe' => $importe,
            'concepto' => $leyenda,
        ];

        // Los registros con importe cero (letra A) no son un renglón de la factura: solo se informan.
        if ($importe <= 0.0) {
            return;
        }
        $salida['filas'][] = [
            'concepto' => $leyenda,
            'tasa' => $alicuota,
            'baseimponible' => $base,
            'jurisdiccion' => $jur,
            'provincia_id' => $provinciaId,
            'importe' => $importe,
            'sircip_tipo' => $tipo,
        ];
    }
}
