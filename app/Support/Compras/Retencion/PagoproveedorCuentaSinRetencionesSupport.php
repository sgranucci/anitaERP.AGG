<?php

namespace App\Support\Compras\Retencion;

use App\Models\Caja\Cuentacaja;
use App\Support\Numerico\NumeroDecimalLocalSupport;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Cuenta de caja con tilde "pago sin retenciones" (ej. tarjeta corporativa): la OP pagada
 * con ella no genera Ganancias/IVA/SUSS/IIBB y no admite otras cuentas ni cheques.
 */
final class PagoproveedorCuentaSinRetencionesSupport
{
    private static ?bool $columnaDisponible = null;

    /**
     * Cuenta sin retenciones entre los medios del payload de la OP (form o reconstruido).
     *
     * @param  array<string, mixed>  $data
     */
    public static function cuentaDelPago(array $data): ?Cuentacaja
    {
        return self::cuentaEntre(array_merge(
            self::idsCuentas($data['cuentacaja_ids'] ?? []),
            self::idsCuentas($data['cuentacaja_emitido_ids'] ?? []),
        ));
    }

    /**
     * @param  list<int|string|null>  $cuentacajaIds
     */
    public static function cuentaEntre(array $cuentacajaIds): ?Cuentacaja
    {
        $ids = self::idsCuentas($cuentacajaIds);
        if ($ids === [] || ! self::columnaDisponible()) {
            return null;
        }

        return Cuentacaja::query()
            ->whereIn('id', $ids)
            ->where('sin_retenciones', true)
            ->orderBy('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException
     */
    public static function assertMediosValidos(array $data): void
    {
        self::assertMedios(
            self::idsCuentas($data['cuentacaja_ids'] ?? []),
            self::hayCheques($data),
            self::idsCuentas($data['cuentacaja_emitido_ids'] ?? []),
        );
    }

    /**
     * Con una cuenta sin retenciones el pago va solo por esa cuenta: ni otras cuentas ni cheques.
     *
     * @param  list<int|string|null>  $cuentacajaIds  Renglones de la solapa Cuentas
     * @param  list<int|string|null>  $cuentasChequesEmitidos
     *
     * @throws InvalidArgumentException
     */
    public static function assertMedios(array $cuentacajaIds, bool $hayCheques, array $cuentasChequesEmitidos = []): void
    {
        $ids = array_values(array_unique(self::idsCuentas($cuentacajaIds)));
        $cuenta = self::cuentaEntre(array_merge($ids, self::idsCuentas($cuentasChequesEmitidos)));
        if ($cuenta === null) {
            return;
        }

        if ($hayCheques) {
            throw new InvalidArgumentException(
                'La cuenta de caja '.self::etiqueta($cuenta).' paga sin retenciones: la orden de pago'
                .' tiene que salir solo por esa cuenta. Quite los cheques (emitidos o de terceros) de la solapa Cheques.'
            );
        }

        $otras = array_values(array_filter($ids, static fn (int $id) => $id !== (int) $cuenta->id));
        if ($otras !== []) {
            $nombres = Cuentacaja::query()->whereIn('id', $otras)->orderBy('nombre')->get()
                ->map(static fn (Cuentacaja $c) => self::etiqueta($c))
                ->implode(', ');

            throw new InvalidArgumentException(
                'La cuenta de caja '.self::etiqueta($cuenta).' paga sin retenciones: la orden de pago'
                .' tiene que salir solo por esa cuenta. Quite '.$nombres.' de la solapa Cuentas.'
            );
        }
    }

    /**
     * Apaga el cálculo de las cuatro retenciones si el pago usa una cuenta sin retenciones.
     *
     * @param  array<string, mixed>  $overrides
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function aplicarAOverrides(array $overrides, array $data): array
    {
        if (self::cuentaDelPago($data) === null) {
            return $overrides;
        }

        return array_merge($overrides, [
            'calcular_ganancias' => false,
            'calcular_iva' => false,
            'calcular_suss' => false,
            'calcular_iibb' => false,
        ]);
    }

    public static function mensaje(Cuentacaja $cuenta): string
    {
        return 'Pago con la cuenta '.self::etiqueta($cuenta)
            .': no se generan retenciones de Ganancias, IIBB, IVA ni SUSS.';
    }

    /**
     * @return array{cuentacaja_id:int,codigo:string,nombre:string,mensaje:string}
     */
    public static function payload(Cuentacaja $cuenta): array
    {
        return [
            'cuentacaja_id' => (int) $cuenta->id,
            'codigo' => (string) $cuenta->codigo,
            'nombre' => (string) $cuenta->nombre,
            'mensaje' => self::mensaje($cuenta),
        ];
    }

    /**
     * Cuentas marcadas, para que la pantalla de OP avise sin ir al servidor.
     *
     * @return list<array{id:int,codigo:string,nombre:string}>
     */
    public static function listaParaFormulario(): array
    {
        if (! self::columnaDisponible()) {
            return [];
        }

        return Cuentacaja::query()
            ->where('sin_retenciones', true)
            ->orderBy('nombre')
            ->get(['id', 'codigo', 'nombre'])
            ->map(static fn (Cuentacaja $c) => [
                'id' => (int) $c->id,
                'codigo' => (string) $c->codigo,
                'nombre' => (string) $c->nombre,
            ])
            ->values()
            ->all();
    }

    public static function etiqueta(Cuentacaja $cuenta): string
    {
        return trim($cuenta->codigo.' '.$cuenta->nombre);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function hayCheques(array $data): bool
    {
        foreach (['montocheque_emitidos', 'montocheque_recibidos'] as $clave) {
            foreach ((array) ($data[$clave] ?? []) as $monto) {
                if (abs(NumeroDecimalLocalSupport::aFloat($monto)) > 0.000001) {
                    return true;
                }
            }
        }

        return self::idsCuentas($data['cheque_recibido_ids'] ?? []) !== [];
    }

    /**
     * @return list<int>
     */
    private static function idsCuentas(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter(
            array_map('intval', $raw),
            static fn (int $id) => $id > 0
        ));
    }

    private static function columnaDisponible(): bool
    {
        return self::$columnaDisponible ??= Schema::hasColumn('cuentacaja', 'sin_retenciones');
    }
}
