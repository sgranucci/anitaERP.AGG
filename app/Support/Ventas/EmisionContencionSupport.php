<?php

namespace App\Support\Ventas;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Transacción de emisión con reintento ante deadlock (1213) o espera de lock agotada (1205).
 *
 * El CAE se pide dentro de la transacción: si falla después, ARCA ya autorizó el número y el
 * rollback borra la venta. El reintento fuerza ese mismo número; ARCA contesta 10016 y
 * FacturacionService recupera el CAE en lugar de saltar al siguiente y dejar un hueco.
 *
 * Reintenta solo la transacción: nada posterior al commit puede volver a facturar.
 */
final class EmisionContencionSupport
{
    private const MAX_INTENTOS_DEADLOCK = 3;

    /** Cada 1205 ya esperó innodb_lock_wait_timeout (50 s): un solo reintento. */
    private const MAX_INTENTOS_ESPERA = 2;

    private const ESPERA_MS = 400;

    /** @var array{numero:int,cae:string}|null */
    private static ?array $caeOtorgado = null;

    /** Lo llama FacturacionService apenas ARCA devuelve (o confirma) el CAE. */
    public static function registrarCaeOtorgado(int $numero, string $cae): void
    {
        self::$caeOtorgado = $numero > 0 && $cae !== '' ? ['numero' => $numero, 'cae' => $cae] : null;
    }

    public static function esDeadlock(Throwable $e): bool
    {
        return self::contieneFrase($e, ['deadlock found when trying', 'deadlock detected']);
    }

    public static function esEsperaAgotada(Throwable $e): bool
    {
        return self::contieneFrase($e, ['lock wait timeout exceeded', 'canceling statement due to lock timeout']);
    }

    /**
     * @template T
     *
     * @param  callable(array<string, mixed>): T  $emitir  recibe el payload (con el número forzado en el reintento)
     * @param  array<string, mixed>  $payload
     * @return T
     */
    public static function transaccion(callable $emitir, array $payload, string $circuito, int $cuentaId): mixed
    {
        // Dentro de otra transacción el deadlock ya deshizo todo: reintentar acá no sirve.
        $puedeReintentar = DB::transactionLevel() === 0;
        $caePerdido = null;

        for ($intento = 1; ; $intento++) {
            self::$caeOtorgado = null;

            try {
                return DB::transaction(static fn () => $emitir($payload));
            } catch (Throwable $e) {
                if (self::$caeOtorgado !== null) {
                    $caePerdido = self::$caeOtorgado;
                    $payload['numerocomprobante_forzado'] = $caePerdido['numero'];
                }

                $maximo = match (true) {
                    self::esDeadlock($e) => self::MAX_INTENTOS_DEADLOCK,
                    self::esEsperaAgotada($e) => self::MAX_INTENTOS_ESPERA,
                    default => 1,
                };

                $contexto = [
                    'cuenta_id' => $cuentaId,
                    'intento' => $intento,
                    'numero_con_cae' => $caePerdido['numero'] ?? null,
                    'cae' => $caePerdido['cae'] ?? null,
                    'msg' => mb_substr($e->getMessage(), 0, 500),
                ];

                if (! $puedeReintentar || $intento >= $maximo) {
                    if ($caePerdido !== null) {
                        Log::error($circuito.'.emitir_factura.cae_sin_venta', $contexto);
                    }

                    throw $e;
                }

                Log::warning($circuito.'.emitir_factura.reintento_contencion', $contexto);
                usleep(self::ESPERA_MS * $intento * 1000);
            } finally {
                self::$caeOtorgado = null;
            }
        }
    }

    /**
     * Se busca la frase y no el código: "1213" puede ser parte de un CAE o de un id.
     *
     * @param  list<string>  $frases
     */
    private static function contieneFrase(Throwable $e, array $frases): bool
    {
        for ($actual = $e; $actual !== null; $actual = $actual->getPrevious()) {
            $mensaje = strtolower($actual->getMessage());
            foreach ($frases as $frase) {
                if (str_contains($mensaje, $frase)) {
                    return true;
                }
            }
        }

        return false;
    }
}
