<?php

namespace App\Support\Ventas\FacturacionLocal;

use App\ApiAnita;
use App\Models\Configuracion\SistemaNumerador;
use App\Models\Ventas\LocalVenta;
use App\Models\Ventas\RemitoInterno;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * Numeración remito de facturación local: serie ERP por tipo + sucursal
 * (ventas.rin.{sucursal} / ventas.rex.{sucursal}).
 * No consulta ni actualiza el Anita del local.
 */
final class RemitoInternoNumeracionSupport
{
    /** @deprecated Usar RemitoInternoTiposSupport::RIN */
    public const TIPO_ANITA = RemitoInternoTiposSupport::RIN;

    public const LETRA_ANITA = 'B';

    public const CODIGO_NUMERADOR_PREFIX_RIN = 'ventas.rin.';

    public const CODIGO_NUMERADOR_PREFIX_REX = 'ventas.rex.';

    /** @deprecated Usar CODIGO_NUMERADOR_PREFIX_RIN */
    public const CODIGO_NUMERADOR_PREFIX = self::CODIGO_NUMERADOR_PREFIX_RIN;

    /**
     * Reserva el siguiente número en sistema_numerador (anitaERP) para el tipo.
     * Debe llamarse dentro de una transacción DB.
     *
     * @param  bool  $actualizarAnita  Ignorado. El Anita del local ya no numera.
     */
    public static function reservarSiguiente(
        LocalVenta $local,
        string $tipo = RemitoInternoTiposSupport::RIN,
        bool $actualizarAnita = false
    ): int {
        unset($actualizarAnita);

        $tipo = RemitoInternoTiposSupport::normalizar($tipo);

        $sucursal = self::sucursalDesdeLocal($local);
        if ($sucursal === '') {
            throw new InvalidArgumentException(
                'El local no tiene punto de venta para numerar '.$tipo.' (configure PV default).'
            );
        }

        $empresaId = (int) ($local->empresa_id ?: 0);
        if ($empresaId <= 0) {
            throw new InvalidArgumentException('El local no tiene empresa asignada.');
        }

        $row = self::asegurarFilaNumerador($tipo, $sucursal, $empresaId, '', 0);

        /** @var SistemaNumerador $locked */
        $locked = SistemaNumerador::query()
            ->whereKey($row->id)
            ->lockForUpdate()
            ->firstOrFail();

        $pisoErpTabla = (int) RemitoInterno::query()
            ->where('local_venta_id', (int) $local->id)
            ->where('tipo', $tipo)
            ->lockForUpdate()
            ->max('numero');

        $siguiente = max((int) $locked->ultimo_numero, $pisoErpTabla) + 1;
        $locked->ultimo_numero = $siguiente;
        $locked->save();

        Log::info('remito_interno.numeracion.reservado', [
            'local_venta_id' => (int) $local->id,
            'tipo' => $tipo,
            'sucursal' => $sucursal,
            'piso_erp_tabla' => $pisoErpTabla,
            'asignado' => $siguiente,
        ]);

        return $siguiente;
    }

    /**
     * Solo lectura: próximo número ERP (sin reservar).
     *
     * @return array{proximo: int, etiqueta: string, sucursal: string}
     */
    public static function consultarProximo(
        LocalVenta $local,
        string $tipo = RemitoInternoTiposSupport::RIN
    ): array {
        $tipo = RemitoInternoTiposSupport::normalizar($tipo);
        $sucursal = self::sucursalDesdeLocal($local);
        if ($sucursal === '') {
            return ['proximo' => 0, 'etiqueta' => '—', 'sucursal' => ''];
        }

        $empresaId = (int) ($local->empresa_id ?: 0);
        $codigo = self::codigoNumerador($sucursal, $tipo);
        $ultimoNumerador = 0;
        if ($empresaId > 0) {
            $ultimoNumerador = (int) (SistemaNumerador::query()
                ->where('codigo', $codigo)
                ->where('empresa_id', $empresaId)
                ->value('ultimo_numero') ?? 0);
        }

        $pisoTabla = (int) RemitoInterno::query()
            ->where('local_venta_id', (int) $local->id)
            ->where('tipo', $tipo)
            ->max('numero');

        $proximo = max($ultimoNumerador, $pisoTabla) + 1;

        return [
            'proximo' => $proximo,
            'etiqueta' => self::codigoComprobante($tipo, $sucursal, $proximo),
            'sucursal' => $sucursal,
        ];
    }

    /**
     * Solo lectura: último número Anita LOCAL (sin incrementar).
     *
     * @return array{ultimo: int, clave: string, sucursal: string}
     */
    public static function consultarUltimoAnita(
        LocalVenta $local,
        string $tipo = RemitoInternoTiposSupport::RIN
    ): array {
        $tipo = RemitoInternoTiposSupport::normalizar($tipo);
        $sucursal = self::sucursalDesdeLocal($local);
        if ($sucursal === '') {
            return ['ultimo' => 0, 'clave' => '', 'sucursal' => ''];
        }

        $anita = self::leerUltimoAnitaLocal(
            $tipo,
            $sucursal,
            $local->anitaServidor(),
            $local->anitaIfxServer()
        );

        return [
            'ultimo' => (int) $anita['ultimo'],
            'clave' => (string) $anita['clave'],
            'sucursal' => $sucursal,
        ];
    }

    public static function sucursalDesdeLocal(LocalVenta $local): string
    {
        $pv = $local->puntoventaDefault();
        if ($pv === null) {
            return '';
        }
        $codigo = trim((string) ($pv->codigo ?? ''));
        if ($codigo === '') {
            return '';
        }
        if (ctype_digit($codigo)) {
            $sinCeros = ltrim($codigo, '0');

            return $sinCeros === '' ? '0' : $sinCeros;
        }

        return $codigo;
    }

    public static function codigoNumerador(string $sucursal, string $tipo = RemitoInternoTiposSupport::RIN): string
    {
        $tipo = RemitoInternoTiposSupport::normalizar($tipo);
        $prefix = $tipo === RemitoInternoTiposSupport::REX
            ? self::CODIGO_NUMERADOR_PREFIX_REX
            : self::CODIGO_NUMERADOR_PREFIX_RIN;

        return $prefix.$sucursal;
    }

    /**
     * Código de comprobante para movimiento de stock / PDF.
     */
    public static function codigoComprobante(string $tipo, string $sucursal, int $numero): string
    {
        $tipo = RemitoInternoTiposSupport::normalizar($tipo);
        $suc = $sucursal !== '' ? $sucursal : '0';

        return $tipo
            .'-'.self::LETRA_ANITA
            .'-'.$suc
            .'-'.str_pad((string) $numero, 8, '0', STR_PAD_LEFT);
    }

    /**
     * @return array{ultimo: int, clave: string}
     */
    private static function leerUltimoAnitaLocal(
        string $tipo,
        string $sucursal,
        string $servidor,
        string $ifx
    ): array {
        $tipo = RemitoInternoTiposSupport::normalizar($tipo);
        $api = new ApiAnita;
        $whereSuc = self::sqlSucursal('compe_sucursal', $sucursal);
        $payload = [
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'compemis',
            'campos' => 'compe_numero,compe_tipo,compe_letra,compe_sucursal',
            'whereArmado' => " WHERE compe_tipo='".$tipo."' AND compe_letra='".self::LETRA_ANITA."' AND ".$whereSuc,
            'servidor' => $servidor,
            'ifx_server' => $ifx,
        ];

        $raw = $api->apiCall($payload);
        $err = ApiAnita::extraerMensajeError($raw);
        if ($err !== null) {
            throw new RuntimeException('No se pudo leer compemis '.$tipo.' en Anita Local: '.$err);
        }

        $filaCompe = ApiAnita::primeraFilaLista((string) $raw);
        if ($filaCompe === null || ! isset($filaCompe->compe_numero)) {
            throw new RuntimeException(
                'No existe compemis '.$tipo.'/'.self::LETRA_ANITA.'/sucursal '.$sucursal.' en el bridge Local.'
            );
        }

        $clave = trim((string) $filaCompe->compe_numero);
        if ($clave === '') {
            throw new RuntimeException('compemis '.$tipo.' sin compe_numero (sucursal '.$sucursal.').');
        }

        $rawNum = $api->apiCall([
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'numerador',
            'campos' => 'num_clave,num_ult_numero',
            'whereArmado' => " WHERE num_clave='".str_replace("'", "''", $clave)."'",
            'servidor' => $servidor,
            'ifx_server' => $ifx,
        ]);
        $errNum = ApiAnita::extraerMensajeError($rawNum);
        if ($errNum !== null) {
            throw new RuntimeException('No se pudo leer numerador Anita Local (clave '.$clave.'): '.$errNum);
        }

        $filaNum = ApiAnita::primeraFilaLista((string) $rawNum);
        if ($filaNum === null || ! isset($filaNum->num_ult_numero)) {
            throw new RuntimeException('Numerador Anita Local inexistente (num_clave='.$clave.').');
        }

        return [
            'ultimo' => max(0, (int) $filaNum->num_ult_numero),
            'clave' => $clave,
        ];
    }

    private static function actualizarAnitaLocal(
        string $clave,
        int $numero,
        string $servidor,
        string $ifx,
        string $tipo = RemitoInternoTiposSupport::RIN
    ): void {
        if ($numero <= 0 || $clave === '') {
            return;
        }

        $tipo = RemitoInternoTiposSupport::normalizar($tipo);
        $api = new ApiAnita;
        $raw = $api->apiCall([
            'acc' => 'update',
            'sistema' => 'ventas',
            'tabla' => 'numerador',
            'valores' => 'num_ult_numero = '.(int) $numero,
            'whereArmado' => " WHERE num_clave = '".str_replace("'", "''", $clave)."'",
            'servidor' => $servidor,
            'ifx_server' => $ifx,
        ]);
        $err = ApiAnita::extraerMensajeError($raw);
        if ($err !== null) {
            Log::error('remito_interno.numeracion.anita_update_fail', [
                'tipo' => $tipo,
                'clave' => $clave,
                'numero' => $numero,
                'error' => $err,
            ]);
            throw new RuntimeException(
                'No se pudo actualizar numerador '.$tipo.' Anita Local (clave '.$clave.'): '.$err
            );
        }
    }

    private static function asegurarFilaNumerador(
        string $tipo,
        string $sucursal,
        int $empresaId,
        string $claveAnita,
        int $pisoAnita
    ): SistemaNumerador {
        $tipo = RemitoInternoTiposSupport::normalizar($tipo);
        $codigo = self::codigoNumerador($sucursal, $tipo);
        $existente = SistemaNumerador::query()
            ->where('codigo', $codigo)
            ->where('empresa_id', $empresaId)
            ->first();

        if ($existente !== null) {
            $dirty = false;
            if ($claveAnita !== '' && (string) $existente->anita_clave !== $claveAnita) {
                $existente->anita_sistema = 'ventas';
                $existente->anita_fuente = 'numerador';
                $existente->anita_clave = $claveAnita;
                $dirty = true;
            }
            if ($pisoAnita > (int) $existente->ultimo_numero) {
                $existente->ultimo_numero = $pisoAnita;
                $dirty = true;
            }
            if ($dirty) {
                $existente->save();
            }

            return $existente;
        }

        return SistemaNumerador::query()->create([
            'codigo' => $codigo,
            'nombre' => 'Remito '.$tipo.' sucursal '.$sucursal,
            'empresa_id' => $empresaId,
            'modulo' => 'ventas',
            'ultimo_numero' => max(0, $pisoAnita),
            'anita_sistema' => $claveAnita !== '' ? 'ventas' : null,
            'anita_fuente' => $claveAnita !== '' ? 'numerador' : null,
            'anita_clave' => $claveAnita !== '' ? $claveAnita : null,
            'activo' => true,
            'observacion' => 'Serie '.$tipo.' de facturación local. Numera en anitaERP.',
        ]);
    }

    private static function sqlSucursal(string $campo, string $sucursal): string
    {
        $sucursal = trim($sucursal);
        $variantes = [$sucursal];
        if ($sucursal !== '' && ctype_digit($sucursal)) {
            $sinCeros = ltrim($sucursal, '0');
            if ($sinCeros === '') {
                $sinCeros = '0';
            }
            $variantes[] = $sinCeros;
            $variantes[] = str_pad($sinCeros, 5, '0', STR_PAD_LEFT);
        }
        $variantes = array_values(array_unique(array_filter(
            $variantes,
            static fn ($v) => $v !== ''
        )));

        if (count($variantes) === 1) {
            return $campo." = '".str_replace("'", "''", $variantes[0])."'";
        }

        $in = implode(',', array_map(
            static fn ($v) => "'".str_replace("'", "''", $v)."'",
            $variantes
        ));

        return $campo.' IN ('.$in.')';
    }
}
