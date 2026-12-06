<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Models\Caja\Cuentacaja;
use App\Models\Caja\Tipotransaccion_Caja;
use App\Models\Configuracion\Parametro_Sistema;
use App\Support\Configuracion\ParametroSistemaSupport;
use App\Support\Numerico\NumeroDecimalLocalSupport;
use InvalidArgumentException;
use RuntimeException;

/**
 * IMC — Ingreso Multicheque.
 *
 * Pata 2 del clearing Multicheque: cheques recibidos a cartera (Debe Valores a
 * depositar) contra Haber de la cuenta de caja Multicheque configurada.
 * Conciliación por saldo; no vincula cobranzas.
 *
 * Se habilita por flag de configuración (`ie_muestra_multicheque` + cuenta),
 * en cualquier entorno — mismo criterio que cobranza de tarjeta en Ferli.
 */
final class IngresoEgresoMultichequeSupport
{
    public const ABREV_IMC = 'IMC';

    public const OPERACION = 'I';

    public const NOMBRE = 'Ingreso Multicheque';

    public const CLAVE_CUENTACAJA = 'ie_multicheque_cuentacaja_id';

    public const CLAVE_MUESTRA = 'ie_muestra_multicheque';

    /** Código sugerido si no hay parámetro (p. ej. El Bierzo: Cheque multiples sucursales). */
    public const CODIGO_CUENTACAJA_DEFAULT = '341';

    /**
     * Alta nueva: muestra el escenario IMC en I/E (igual que cobranza de tarjeta).
     * Un movimiento IMC ya grabado se puede seguir editando con la opción oculta.
     */
    public static function muestraMulticheque(): bool
    {
        return ParametroSistemaSupport::boolean(self::CLAVE_MUESTRA, false);
    }

    public static function valorFormularioMuestra(): string
    {
        return self::muestraMulticheque() ? '1' : '0';
    }

    public static function guardarMuestra(bool $muestra): void
    {
        Parametro_Sistema::query()->updateOrCreate(
            ['clave' => self::CLAVE_MUESTRA],
            [
                'grupo' => 'Caja / Ingresos y egresos',
                'etiqueta' => 'Ingreso Multicheque',
                'ayuda' => 'Si está activa, al cargar un ingreso o egreso aparece la opción Ingreso Multicheque (IMC).',
                'tipo' => 'boolean',
                'valor' => $muestra ? '1' : '0',
                'orden' => 15,
            ]
        );

        ParametroSistemaSupport::olvidarCache();
    }

    /**
     * Con la opción apagada no se puede armar un IMC nuevo.
     * Un movimiento que ya es IMC se puede seguir guardando.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException
     */
    public static function assertPuedeGrabarNuevo(array $data, ?int $cajaMovimientoId = null): void
    {
        if (! self::esMultichequeDesdeData($data)) {
            return;
        }

        if (self::muestraMulticheque()) {
            return;
        }

        if ($cajaMovimientoId !== null && $cajaMovimientoId > 0 && self::movimientoEsImc($cajaMovimientoId)) {
            return;
        }

        throw new InvalidArgumentException(
            'Ingreso Multicheque no está habilitado. Se activa en Configuración, Caja, Configuración de ingresos y egresos.'
        );
    }

    public static function movimientoEsImc(int $cajaMovimientoId): bool
    {
        if ($cajaMovimientoId <= 0) {
            return false;
        }

        $tipoId = (int) (\App\Models\Caja\Caja_Movimiento::query()
            ->whereKey($cajaMovimientoId)
            ->value('tipotransaccion_caja_id') ?? 0);

        return self::esMultichequePorId($tipoId);
    }

    public static function esMulticheque(?Tipotransaccion_Caja $tipo): bool
    {
        if (! $tipo) {
            return false;
        }

        return strtoupper(trim((string) ($tipo->abreviatura ?? ''))) === self::ABREV_IMC;
    }

    public static function esMultichequePorId(null|int|string $tipoId): bool
    {
        $id = (int) $tipoId;
        if ($id <= 0) {
            return false;
        }

        $tipo = Tipotransaccion_Caja::query()->find($id);

        return self::esMulticheque($tipo);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function esMultichequeDesdeData(array $data): bool
    {
        return self::esMultichequePorId($data['tipotransaccion_caja_id'] ?? null);
    }

    public static function cuentacajaId(): int
    {
        $id = (int) ParametroSistemaSupport::texto(self::CLAVE_CUENTACAJA, '0');
        if ($id > 0 && Cuentacaja::query()->whereKey($id)->exists()) {
            return $id;
        }

        $porCodigo = Cuentacaja::query()
            ->where('codigo', self::CODIGO_CUENTACAJA_DEFAULT)
            ->orderBy('id')
            ->value('id');

        return (int) ($porCodigo ?? 0);
    }

    public static function cuentacaja(): ?Cuentacaja
    {
        $id = self::cuentacajaId();
        if ($id <= 0) {
            return null;
        }

        return Cuentacaja::query()->find($id);
    }

    public static function guardarCuentacajaId(int $cuentacajaId): void
    {
        if ($cuentacajaId <= 0 || ! Cuentacaja::query()->whereKey($cuentacajaId)->exists()) {
            throw new RuntimeException('Debe indicar una cuenta de caja Multicheque válida.');
        }

        Parametro_Sistema::query()->updateOrCreate(
            ['clave' => self::CLAVE_CUENTACAJA],
            [
                'grupo' => 'Caja / Ingresos y egresos',
                'etiqueta' => 'Cuenta Multicheque',
                'ayuda' => 'Cuenta de caja clearing contra la que se cargan cobranzas Multicheque y el I/E IMC (cheques recibidos).',
                'tipo' => 'cuentacaja',
                'valor' => (string) $cuentacajaId,
                'orden' => 20,
            ]
        );

        ParametroSistemaSupport::olvidarCache();
    }

    /**
     * Fuerza la línea de caja Haber = Multicheque por el total de cheques recibidos
     * y valida el circuito IMC.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException
     */
    public static function prepararYAssert(array &$data): void
    {
        if (! self::esMultichequeDesdeData($data)) {
            return;
        }

        $cuentaId = self::cuentacajaId();
        if ($cuentaId <= 0) {
            throw new InvalidArgumentException(
                'No hay cuenta Multicheque configurada. Defínala en Configuración de ingresos y egresos.'
            );
        }

        self::assertSoloChequesRecibidos($data);

        $totalCheques = self::totalChequesRecibidos($data);
        if ($totalCheques <= IngresoEgresoCuadreCajaAsientoSupport::TOLERANCIA) {
            throw new InvalidArgumentException(
                'Ingreso Multicheque: debe cargar al menos un cheque recibido con importe.'
            );
        }

        // Una sola línea: Multicheque en Haber (monto negativo; signo conservado como TRA).
        $data['cuentacaja_ids'] = [$cuentaId];
        $data['montos'] = [round(-1 * $totalCheques, 2)];
        $data['moneda_ids'] = [(int) (($data['monedacheque_recibido_ids'][0] ?? null) ?: 1)];
        $data['cotizaciones'] = [
            NumeroDecimalLocalSupport::aFloat($data['cotizacioncheque_recibidos'][0] ?? 1) ?: 1.0,
        ];
        $data['observaciones'] = ['Ingreso Multicheque'];

        // Sin emitidos ni canje.
        $data['numerocheque_emitidos'] = [];
        $data['montocheque_emitidos'] = [];
        $data['cheque_anulado_ids'] = [];
        $data['montocheque_reemplazo'] = [];
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException
     */
    public static function assertSoloChequesRecibidos(array $data): void
    {
        foreach ((array) ($data['montocheque_emitidos'] ?? []) as $m) {
            if (NumeroDecimalLocalSupport::aFloat($m) > 0.000001) {
                throw new InvalidArgumentException(
                    'Ingreso Multicheque: no admite cheques emitidos. Solo cheques recibidos.'
                );
            }
        }

        $anulados = array_values((array) ($data['cheque_anulado_ids'] ?? []));
        foreach ($anulados as $id) {
            if ((int) $id > 0) {
                throw new InvalidArgumentException(
                    'Ingreso Multicheque: no admite canje / reemplazo de cheques.'
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function totalChequesRecibidos(array $data): float
    {
        $total = 0.0;
        foreach ((array) ($data['montocheque_recibidos'] ?? []) as $m) {
            $v = NumeroDecimalLocalSupport::aFloat($m);
            if ($v > 0) {
                $total += $v;
            }
        }

        // Preview AJAX a veces solo manda el JSON de cheques.
        if ($total <= 0.000001 && ! empty($data['datoscheques_recibidos'])) {
            $raw = $data['datoscheques_recibidos'];
            $filas = is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);
            foreach ($filas as $fila) {
                if (! is_array($fila) && ! is_object($fila)) {
                    continue;
                }
                $fila = (array) $fila;
                $v = NumeroDecimalLocalSupport::aFloat($fila['montos'] ?? $fila['montocheque_recibidos'] ?? 0);
                if ($v > 0) {
                    $total += $v;
                }
            }
        }

        return round($total, 2);
    }

    /**
     * Payload para el front (cuenta precargada, ids).
     * `muestra` = card en alta; `disponible` = hay cuenta para sync (también al editar IMC oculto).
     *
     * @return array{disponible: bool, muestra: bool, tipo_abrev: string, cuentacaja_id: int, codigo: string, nombre: string}
     */
    public static function metaUi(): array
    {
        $cuenta = self::cuentacaja();
        $tieneCuenta = $cuenta !== null;

        return [
            'disponible' => $tieneCuenta,
            'muestra' => self::muestraMulticheque() && $tieneCuenta,
            'tipo_abrev' => self::ABREV_IMC,
            'cuentacaja_id' => (int) ($cuenta->id ?? 0),
            'codigo' => (string) ($cuenta->codigo ?? ''),
            'nombre' => (string) ($cuenta->nombre ?? ''),
        ];
    }
}
