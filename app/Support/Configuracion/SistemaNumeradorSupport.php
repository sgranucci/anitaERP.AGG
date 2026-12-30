<?php

namespace App\Support\Configuracion;

use App\ApiAnita;
use App\Models\Caja\Caja_Movimiento;
use App\Models\Caja\Tipotransaccion_Caja;
use App\Models\Compras\Pagoproveedor;
use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\SistemaNumerador;
use App\Support\Caja\IngresoEgresoAnitaNumeracionSupport;
use App\Support\Database\SqlDialectSupport;
use App\Support\Caja\IngresoEgresoTransferenciaSupport;
use App\Support\Contable\Sicore\SicoreEmpresaAnitaSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Numeradores de documento globales del ERP (tabla sistema_numerador).
 * Punto único para reservar/actualizar; opcionalmente sincroniza Anita.
 */
final class SistemaNumeradorSupport
{
    public static function codigoCaja(string $abreviatura): string
    {
        return 'caja.'.strtoupper(trim($abreviatura));
    }

    public const CODIGO_BOLETA_DEPOSITO_CHEQUE = 'cheque.boleta_deposito';

    /**
     * Siguiente nro. de boleta de depósito CHT. Solo ERP: no consulta Anita.
     * Arranca después del mayor número ya grabado en cheques de esa empresa.
     */
    public static function reservarSiguienteBoletaDeposito(int $empresaId): int
    {
        if ($empresaId <= 0) {
            throw new \RuntimeException('Empresa inválida para numerar la boleta de depósito.');
        }

        $row = self::asegurarFilaBoletaDeposito($empresaId);

        return (int) DB::transaction(function () use ($row, $empresaId): int {
            /** @var SistemaNumerador $locked */
            $locked = SistemaNumerador::query()
                ->whereKey($row->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->activo) {
                throw new \RuntimeException(
                    'El numerador '.$locked->codigo.' (empresa '.$locked->empresa_id.') está inactivo.'
                );
            }

            $siguiente = (int) $locked->ultimo_numero;
            $saltos = 0;
            do {
                $siguiente++;
                $saltos++;
                if ($saltos > 200) {
                    throw new \RuntimeException(
                        'No hay número libre en el numerador de boletas de depósito (empresa '.$empresaId.').'
                    );
                }
            } while (self::boletaDepositoOcupada($empresaId, $siguiente));

            $locked->ultimo_numero = $siguiente;
            $locked->save();

            Log::info('sistema_numerador.reservado', [
                'id' => $locked->id,
                'codigo' => $locked->codigo,
                'empresa_id' => $empresaId,
                'asignado' => $siguiente,
                'sync_anita' => false,
                'numera_en_erp' => true,
            ]);

            return $siguiente;
        });
    }

    public static function codigoStockTransferencia(): string
    {
        $codigo = trim((string) config('stock.transferencia_numerador_codigo', 'stock.transferencia'));

        return $codigo !== '' ? $codigo : 'stock.transferencia';
    }

    /**
     * Reserva el siguiente número de transferencia de mercadería (secuencia global).
     */
    public static function reservarSiguienteStockTransferencia(int $pisoErp = 0): int
    {
        $row = self::asegurarFilaStockTransferencia();

        return self::reservarSiguiente($row->id, $pisoErp);
    }

    public static function aplicaTipoCaja(int $tipotransaccionCajaId): bool
    {
        $abrev = IngresoEgresoAnitaNumeracionSupport::abreviaturaTipo($tipotransaccionCajaId);

        return $abrev !== '' && isset(IngresoEgresoAnitaNumeracionSupport::mapaSemillas()[$abrev]);
    }

    /**
     * Reserva el siguiente número para un tipo de caja con semilla dedicada.
     * Debe llamarse dentro del lock de CobranzaNumeracionTransaccion::conExclusividad.
     */
    public static function reservarSiguienteCaja(int $empresaId, int $tipotransaccionCajaId, int $pisoErp = 0): string
    {
        $abrev = IngresoEgresoAnitaNumeracionSupport::abreviaturaTipo($tipotransaccionCajaId);
        if ($abrev === '') {
            throw new \RuntimeException('Tipo de transacción de caja sin abreviatura para numerador.');
        }

        $codigo = self::codigoCaja($abrev);
        $row = self::asegurarFilaCaja($codigo, $abrev, $empresaId, $tipotransaccionCajaId);

        if ($row->numera_en_erp) {
            return (string) self::reservarSoloErp($row->id);
        }

        return (string) self::reservarSiguiente($row->id, $pisoErp);
    }

    /**
     * Devuelve el correlativo de caja si sigue siendo el último y no hay comprobante con ese número.
     */
    public static function devolverCajaSiUltimo(int $empresaId, string $abreviatura, int $numero): bool
    {
        $abrev = strtoupper(substr(trim($abreviatura), 0, 3));
        if ($empresaId <= 0 || $abrev === '' || $numero <= 0) {
            return false;
        }

        $codigo = self::codigoCaja($abrev);
        $row = SistemaNumerador::query()
            ->where('codigo', $codigo)
            ->where('empresa_id', $empresaId)
            ->where('activo', true)
            ->where('numera_en_erp', true)
            ->first();
        if ($row === null) {
            return false;
        }

        return (bool) DB::transaction(function () use ($row, $empresaId, $abrev, $numero): bool {
            /** @var SistemaNumerador $locked */
            $locked = SistemaNumerador::query()
                ->whereKey($row->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $locked->ultimo_numero !== $numero) {
                Log::info('sistema_numerador.devolucion_omitida', [
                    'id' => $locked->id,
                    'motivo' => 'ya_no_es_el_ultimo',
                    'numero' => $numero,
                    'ultimo' => (int) $locked->ultimo_numero,
                ]);

                return false;
            }

            if (self::numeroCajaOcupado($empresaId, $abrev, $numero)) {
                Log::warning('sistema_numerador.devolucion_omitida', [
                    'id' => $locked->id,
                    'motivo' => 'numero_ocupado',
                    'numero' => $numero,
                ]);

                return false;
            }

            $locked->ultimo_numero = $numero - 1;
            $locked->save();
            Log::info('sistema_numerador.devuelto', [
                'id' => $locked->id,
                'codigo' => $locked->codigo,
                'empresa_id' => $empresaId,
                'numero' => $numero,
                'ultimo' => $numero - 1,
            ]);

            return true;
        });
    }

    /**
     * La empresa numera este tipo de caja en el ERP (último + 1), sin Anita ni el máximo grabado.
     */
    public static function numeraDocumentoCajaEnErp(int $empresaId, string $abreviatura): bool
    {
        $abrev = strtoupper(substr(trim($abreviatura), 0, 3));
        if ($empresaId <= 0 || $abrev === '') {
            return false;
        }

        return SistemaNumerador::query()
            ->where('codigo', self::codigoCaja($abrev))
            ->where('empresa_id', $empresaId)
            ->where('activo', true)
            ->where('numera_en_erp', true)
            ->exists();
    }

    /**
     * Siguiente número = último del ERP + 1. No consulta Anita ni salta al máximo de comprobantes.
     */
    public static function reservarSoloErp(int $sistemaNumeradorId): int
    {
        return (int) DB::transaction(function () use ($sistemaNumeradorId): int {
            /** @var SistemaNumerador $row */
            $row = SistemaNumerador::query()
                ->whereKey($sistemaNumeradorId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $row->activo) {
                throw new \RuntimeException(
                    'El numerador '.$row->codigo.' (empresa '.$row->empresa_id.') está inactivo.'
                );
            }

            $abrev = '';
            $codigo = (string) $row->codigo;
            if (str_starts_with($codigo, 'caja.')) {
                $abrev = strtoupper(substr($codigo, 5, 3));
            }

            $siguiente = (int) $row->ultimo_numero;
            $saltos = 0;
            do {
                $siguiente++;
                $saltos++;
                if ($saltos > 50) {
                    throw new \RuntimeException(
                        'No hay número libre en el numerador '.$row->codigo.' (empresa '.$row->empresa_id.').'
                    );
                }
            } while ($abrev !== '' && self::numeroCajaOcupado((int) $row->empresa_id, $abrev, $siguiente));

            $row->ultimo_numero = $siguiente;
            $row->save();

            Log::info('sistema_numerador.reservado', [
                'id' => $row->id,
                'codigo' => $row->codigo,
                'empresa_id' => $row->empresa_id,
                'asignado' => $siguiente,
                'sync_anita' => false,
                'numera_en_erp' => true,
            ]);

            return $siguiente;
        });
    }

    /**
     * Reserva en una conexión propia: el avance se commitea solo y no retiene el lock de la
     * fila mientras dura la transacción del comprobante (facturas en paralelo no se encolan).
     * Si el comprobante hace rollback queda un hueco, igual que con el numerador de Anita.
     * Devuelve null si no hay fila activa con numera_en_erp (el caller sigue con su circuito).
     *
     * @param  (callable(int): bool)|null  $ocupado  true si el número ya está usado (se salta)
     */
    public static function reservarAutonomoSiNumeraEnErp(
        string $codigo,
        int $empresaId,
        int $pisoExterno = 0,
        ?callable $ocupado = null,
    ): ?int {
        if ($empresaId <= 0 || ! self::numeraEnErp($codigo, $empresaId)) {
            return null;
        }

        $conexion = self::conexionAutonoma();

        return (int) DB::connection($conexion)->transaction(function () use ($conexion, $codigo, $empresaId, $pisoExterno, $ocupado): int {
            /** @var SistemaNumerador $row */
            $row = SistemaNumerador::on($conexion)
                ->where('codigo', $codigo)
                ->where('empresa_id', $empresaId)
                ->lockForUpdate()
                ->firstOrFail();

            $siguiente = max((int) $row->ultimo_numero, max(0, $pisoExterno));
            $saltados = [];
            do {
                $siguiente++;
                if (count($saltados) >= 500) {
                    throw new \RuntimeException(
                        'No hay número libre en el numerador '.$codigo.' (empresa '.$empresaId.').'
                    );
                }
                $libre = $ocupado === null || ! $ocupado($siguiente);
                if (! $libre) {
                    $saltados[] = $siguiente;
                }
            } while (! $libre);

            $row->ultimo_numero = $siguiente;
            $row->save();

            Log::info('sistema_numerador.reservado', [
                'id' => $row->id,
                'codigo' => $codigo,
                'empresa_id' => $empresaId,
                'piso_externo' => $pisoExterno,
                'asignado' => $siguiente,
                'saltados' => $saltados,
                'sync_anita' => false,
                'numera_en_erp' => true,
                'autonomo' => true,
            ]);

            return $siguiente;
        });
    }

    public static function numeraEnErp(string $codigo, int $empresaId): bool
    {
        return SistemaNumerador::query()
            ->where('codigo', $codigo)
            ->where('empresa_id', $empresaId)
            ->where('activo', true)
            ->where('numera_en_erp', true)
            ->exists();
    }

    /**
     * Misma base que la conexión default, otro PDO. SQLite :memory: no se comparte entre
     * conexiones: ahí se usa la default.
     */
    private static function conexionAutonoma(): string
    {
        $default = (string) config('database.default');
        $base = config('database.connections.'.$default);
        if (! is_array($base) || ($base['driver'] ?? '') === 'sqlite') {
            return $default;
        }

        $nombre = 'sistema_numerador_autonomo';
        if (config('database.connections.'.$nombre) === null) {
            config(['database.connections.'.$nombre => $base]);
        }

        return $nombre;
    }

    /**
     * Avanza ultimo_numero = max(ERP, Anita si aplica, piso) + 1.
     */
    public static function reservarSiguiente(int $sistemaNumeradorId, int $pisoExterno = 0): int
    {
        return (int) DB::transaction(function () use ($sistemaNumeradorId, $pisoExterno): int {
            /** @var SistemaNumerador $row */
            $row = SistemaNumerador::query()
                ->whereKey($sistemaNumeradorId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $row->activo) {
                throw new \RuntimeException(
                    'El numerador '.$row->codigo.' (empresa '.$row->empresa_id.') está inactivo.'
                );
            }

            $pisoAnita = 0;
            $syncAnita = self::debeSincronizarAnita($row);
            if ($syncAnita) {
                $pisoAnita = self::leerUltimoAnita($row);
            }

            $siguiente = max((int) $row->ultimo_numero, $pisoAnita, max(0, $pisoExterno)) + 1;
            $row->ultimo_numero = $siguiente;
            $row->save();

            if ($syncAnita) {
                self::actualizarAnita($row, $siguiente);
            }

            Log::info('sistema_numerador.reservado', [
                'id' => $row->id,
                'codigo' => $row->codigo,
                'empresa_id' => $row->empresa_id,
                'piso_anita' => $pisoAnita,
                'piso_externo' => $pisoExterno,
                'asignado' => $siguiente,
                'sync_anita' => $syncAnita,
            ]);

            return $siguiente;
        });
    }

    public static function sincronizarDesdeAnita(int $sistemaNumeradorId): int
    {
        /** @var SistemaNumerador $row */
        $row = SistemaNumerador::query()->findOrFail($sistemaNumeradorId);
        if (! self::tienePuenteAnita($row)) {
            throw new \RuntimeException(
                'El numerador no tiene puente Anita (sistema/fuente/clave).'
            );
        }

        $ultimo = self::leerUltimoAnita($row);
        $row->ultimo_numero = $ultimo;
        $row->save();

        return $ultimo;
    }

    public static function debeSincronizarAnita(SistemaNumerador $row): bool
    {
        return IngresoEgresoAnitaNumeracionSupport::estaHabilitada()
            && self::tienePuenteAnita($row);
    }

    public static function tienePuenteAnita(SistemaNumerador $row): bool
    {
        return trim((string) $row->anita_sistema) !== ''
            && trim((string) $row->anita_fuente) !== ''
            && trim((string) $row->anita_clave) !== '';
    }

    public static function leerUltimoAnita(SistemaNumerador $row): int
    {
        $sistema = trim((string) $row->anita_sistema);
        $fuente = strtolower(trim((string) $row->anita_fuente));
        $clave = trim((string) $row->anita_clave);

        if ($fuente !== 'numerador') {
            throw new \RuntimeException(
                'Fuente Anita no soportada en numerador ERP: '.$fuente.' (solo numerador).'
            );
        }

        $api = new ApiAnita;
        $raw = $api->apiCallEscritura([
            'acc' => 'list',
            'sistema' => $sistema,
            'tabla' => 'numerador',
            'campos' => 'num_ult_numero',
            'whereArmado' => ' WHERE num_clave = '.self::escSqlLiteral($clave),
        ], 'sistema_numerador lectura '.$row->codigo);

        $err = ApiAnita::extraerMensajeError($raw);
        if ($err !== null) {
            throw new \RuntimeException(
                'No se pudo leer numerador Anita ('.$sistema.'/'.$clave.'): '.$err
            );
        }

        $fila = ApiAnita::primeraFilaLista((string) $raw);
        if ($fila === null || ! isset($fila->num_ult_numero)) {
            throw new \RuntimeException(
                'Numerador Anita inexistente (sistema='.$sistema.', num_clave='.$clave.').'
            );
        }

        return max(0, (int) $fila->num_ult_numero);
    }

    public static function actualizarAnita(SistemaNumerador $row, int $numero): void
    {
        if ($numero <= 0) {
            throw new \InvalidArgumentException('Número de numerador inválido.');
        }

        $sistema = trim((string) $row->anita_sistema);
        $clave = trim((string) $row->anita_clave);

        $api = new ApiAnita;
        $raw = $api->apiCallEscritura([
            'acc' => 'update',
            'sistema' => $sistema,
            'tabla' => 'numerador',
            'valores' => 'num_ult_numero = '.(int) $numero,
            'whereArmado' => ' WHERE num_clave = '.self::escSqlLiteral($clave),
        ], 'sistema_numerador update '.$row->codigo);

        $err = ApiAnita::extraerMensajeError($raw);
        if ($err !== null) {
            Log::error('sistema_numerador.anita_update_fail', [
                'id' => $row->id,
                'codigo' => $row->codigo,
                'clave' => $clave,
                'numero' => $numero,
                'error' => $err,
            ]);
            throw new \RuntimeException(
                'No se pudo actualizar numerador Anita ('.$sistema.'/'.$clave.'): '.$err
            );
        }
    }

    private static function asegurarFilaCaja(
        string $codigo,
        string $abrev,
        int $empresaId,
        int $tipotransaccionCajaId,
    ): SistemaNumerador {
        $existente = SistemaNumerador::query()
            ->where('codigo', $codigo)
            ->where('empresa_id', $empresaId)
            ->first();

        if ($existente !== null && $existente->numera_en_erp) {
            return $existente;
        }

        $clave = null;
        $sinPuenteDocumento = EntornoEmpresaSupport::esFerli()
            && strtoupper($abrev) === IngresoEgresoTransferenciaSupport::ABREV_TRA;

        if (! $sinPuenteDocumento) {
            try {
                $claveInt = IngresoEgresoAnitaNumeracionSupport::claveNumerador($empresaId, $tipotransaccionCajaId);
                if ($claveInt > 0) {
                    $clave = (string) $claveInt;
                }
            } catch (\Throwable $e) {
                // Sin semilla Anita: igual se crea/conserva fila ERP.
            }
        }

        if ($existente !== null) {
            // Ferli y Crown: alinear semilla AGG (346/361/223) a tctes/t_comp.
            // Ferli TRA no tiene numerador de documento: se le quita el puente.
            // AGG: no tocar claves ya grabadas.
            if (EntornoEmpresaSupport::esFerli() || EntornoEmpresaSupport::esCrown()) {
                if ($sinPuenteDocumento && self::tienePuenteAnita($existente)) {
                    $existente->anita_sistema = null;
                    $existente->anita_fuente = null;
                    $existente->anita_clave = null;
                    $existente->save();
                } elseif ($clave !== null
                    && $clave !== ''
                    && (string) $existente->anita_clave !== $clave
                ) {
                    $existente->anita_sistema = IngresoEgresoAnitaNumeracionSupport::sistemaNumerador();
                    $existente->anita_fuente = 'numerador';
                    $existente->anita_clave = $clave;
                    $existente->save();
                }
            }

            return $existente;
        }

        $empresaAnita = SicoreEmpresaAnitaSupport::codigoEmpresaAnita($empresaId);

        return SistemaNumerador::query()->create([
            'codigo' => $codigo,
            'nombre' => 'Caja '.$abrev.' (auto)',
            'empresa_id' => $empresaId,
            'modulo' => 'caja',
            'ultimo_numero' => 0,
            'anita_sistema' => $clave !== null ? IngresoEgresoAnitaNumeracionSupport::sistemaNumerador() : null,
            'anita_fuente' => $clave !== null ? 'numerador' : null,
            'anita_clave' => $clave,
            'activo' => true,
            'observacion' => $empresaAnita > 0
                ? 'Creado automáticamente al numerar (empresa Anita '.$empresaAnita.').'
                : 'Creado automáticamente al numerar.',
        ]);
    }

    private static function asegurarFilaStockTransferencia(): SistemaNumerador
    {
        $codigo = self::codigoStockTransferencia();
        $empresaId = self::empresaIdNumeradorStock();

        $existente = SistemaNumerador::query()
            ->where('codigo', $codigo)
            ->where('empresa_id', $empresaId)
            ->first();

        if ($existente !== null) {
            return $existente;
        }

        return SistemaNumerador::query()->create([
            'codigo' => $codigo,
            'nombre' => 'Transferencia de mercadería',
            'empresa_id' => $empresaId,
            'modulo' => 'stock',
            'ultimo_numero' => 0,
            'anita_sistema' => null,
            'anita_fuente' => null,
            'anita_clave' => null,
            'activo' => true,
            'observacion' => 'Secuencia única global (el código TR- es unique).',
        ]);
    }

    private static function empresaIdNumeradorStock(): int
    {
        $cfg = (int) config('stock.transferencia_numerador_empresa_id', 1);
        if ($cfg > 0 && Empresa::query()->whereKey($cfg)->exists()) {
            return $cfg;
        }

        return (int) (Empresa::query()->orderBy('id')->value('id') ?: 1);
    }

    private static function asegurarFilaBoletaDeposito(int $empresaId): SistemaNumerador
    {
        $codigo = self::CODIGO_BOLETA_DEPOSITO_CHEQUE;
        $existente = SistemaNumerador::query()
            ->where('codigo', $codigo)
            ->where('empresa_id', $empresaId)
            ->first();

        if ($existente !== null) {
            return $existente;
        }

        $fila = new SistemaNumerador([
            'codigo' => $codigo,
            'nombre' => 'Boleta depósito cheques de terceros',
            'empresa_id' => $empresaId,
            'modulo' => 'caja',
            'ultimo_numero' => self::pisoBoletaDeposito($empresaId),
            'anita_sistema' => null,
            'anita_fuente' => null,
            'anita_clave' => null,
            'activo' => true,
            'observacion' => 'Numerador nativo del ERP. Vacío al depositar toma el siguiente.',
        ]);
        if (Schema::hasColumn('sistema_numerador', 'numera_en_erp')) {
            $fila->numera_en_erp = true;
        }
        $fila->save();

        return $fila;
    }

    private static function pisoBoletaDeposito(int $empresaId): int
    {
        $max = DB::table('cheque')
            ->where('empresa_id', $empresaId)
            ->where('origen', 'R')
            ->whereRaw(SqlDialectSupport::coincideRegex('nro_boleta_deposito'), ['^[0-9]+$'])
            ->max(DB::raw(SqlDialectSupport::castEntero('nro_boleta_deposito')));

        return max(0, (int) $max);
    }

    private static function boletaDepositoOcupada(int $empresaId, int $numero): bool
    {
        if ($numero <= 0) {
            return true;
        }

        return DB::table('cheque')
            ->where('empresa_id', $empresaId)
            ->where('origen', 'R')
            ->where('nro_boleta_deposito', (string) $numero)
            ->exists();
    }

    private static function numeroCajaOcupado(int $empresaId, string $abreviatura, int $numero): bool
    {
        if ($numero <= 0) {
            return true;
        }

        $nro = (string) $numero;
        $tipoId = (int) Tipotransaccion_Caja::query()
            ->where('abreviatura', $abreviatura)
            ->value('id');

        if ($tipoId > 0 && Caja_Movimiento::query()
            ->where('empresa_id', $empresaId)
            ->where('tipotransaccion_caja_id', $tipoId)
            ->where('numerotransaccion', $nro)
            ->exists()) {
            return true;
        }

        return Pagoproveedor::query()
            ->where('empresa_id', $empresaId)
            ->where('tipocomprobante', $abreviatura)
            ->where('numerotransaccion', $nro)
            ->exists();
    }

    private static function escSqlLiteral(string $valor): string
    {
        return "'".str_replace("'", "''", $valor)."'";
    }
}
