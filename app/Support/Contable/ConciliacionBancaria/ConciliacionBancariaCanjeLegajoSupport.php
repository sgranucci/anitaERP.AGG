<?php

declare(strict_types=1);

namespace App\Support\Contable\ConciliacionBancaria;

/**
 * Legajo de un cheque canjeado: OP/cheque original, las dos patas del canje
 * y el débito del banco (cheque nuevo o transferencia del mismo importe).
 */
final class ConciliacionBancariaCanjeLegajoSupport
{
    /**
     * @param  list<array<string, mixed>>  $contables
     * @param  list<array<string, mixed>>  $banco
     * @param  array<string, string>  $canjeAlias  cheque viejo → vigente
     * @param  array<string, true>  $hashesBancoConciliados
     * @return array{contables: list<array<string, mixed>>, banco: list<array<string, mixed>>}
     */
    public static function anotar(
        array $contables,
        array $banco,
        array $canjeAlias = [],
        array $hashesBancoConciliados = [],
    ): array {
        $familias = self::familias($contables, $canjeAlias);
        if ($familias === []) {
            return ['contables' => $contables, 'banco' => $banco];
        }

        foreach ($contables as $i => $mov) {
            $legajo = self::legajoDeContable($mov, $familias);
            if ($legajo !== '') {
                $contables[$i]['canje_legajo'] = $legajo;
            }
        }

        $chequesDelTablero = self::chequesDelTablero($contables);
        $legajoPorImporte = self::legajoUnicoPorImporte($familias);

        foreach ($banco as $i => $mov) {
            $legajo = self::legajoDeBanco(
                $mov,
                $familias,
                $legajoPorImporte,
                $chequesDelTablero,
                $hashesBancoConciliados,
            );
            if ($legajo !== '') {
                $banco[$i]['canje_legajo'] = $legajo;
            }
        }

        return ['contables' => $contables, 'banco' => $banco];
    }

    /**
     * Cheques de canje del tablero cuyo pago original todavía no está cargado.
     *
     * @param  list<array<string, mixed>>  $contables
     * @return list<string>
     */
    public static function chequesCanjeSinOriginal(array $contables): array
    {
        $canjes = [];
        $originales = [];
        foreach ($contables as $mov) {
            if (! is_array($mov)) {
                continue;
            }
            $cheque = self::chequeDeContable($mov);
            if ($cheque === '') {
                continue;
            }
            if (ConciliacionBancariaReferenciaSupport::esCanjeChequeContable($mov)) {
                $canjes[$cheque] = true;
            } else {
                $originales[$cheque] = true;
            }
        }

        $faltan = [];
        foreach (array_keys($canjes) as $cheque) {
            if (! isset($originales[$cheque])) {
                $faltan[] = (string) $cheque;
            }
        }

        return $faltan;
    }

    /**
     * @param  array<string, mixed>  $mov
     */
    public static function movimientoEsOriginalDeCheque(array $mov, string $cheque): bool
    {
        $cheque = self::normalizar($cheque);
        if ($cheque === '' || ConciliacionBancariaReferenciaSupport::esCanjeChequeContable($mov)) {
            return false;
        }

        return self::chequeDeContable($mov) === $cheque;
    }

    /**
     * @param  list<array<string, mixed>>  $contables
     * @param  array<string, string>  $canjeAlias
     * @return array<string, array{cheques: array<string, true>, importe: float, tiene_vigente: bool}>
     */
    private static function familias(array $contables, array $canjeAlias): array
    {
        $familias = [];
        foreach ($contables as $mov) {
            if (! is_array($mov) || ! ConciliacionBancariaReferenciaSupport::esCanjeChequeContable($mov)) {
                continue;
            }
            $cheque = self::chequeDeContable($mov);
            if ($cheque === '') {
                continue;
            }
            if (! isset($familias[$cheque])) {
                $familias[$cheque] = [
                    'cheques' => [$cheque => true],
                    'importe' => 0.0,
                    'tiene_vigente' => false,
                ];
            }
            $vigente = self::normalizar((string) ($canjeAlias[$cheque] ?? ''));
            if ($vigente === '' || $vigente === $cheque) {
                $vigente = self::normalizar((string) (ConciliacionBancariaReferenciaSupport::extraerChequeCanjeVigenteContable($mov) ?? ''));
            }
            if ($vigente !== '' && $vigente !== $cheque) {
                $familias[$cheque]['cheques'][$vigente] = true;
                $familias[$cheque]['tiene_vigente'] = true;
            }
            $imp = round((float) ($mov['importe'] ?? 0), 2);
            if ($imp < 0 && $familias[$cheque]['importe'] === 0.0) {
                $familias[$cheque]['importe'] = $imp;
            }
        }

        foreach ($contables as $mov) {
            if (! is_array($mov) || ConciliacionBancariaReferenciaSupport::esCanjeChequeContable($mov)) {
                continue;
            }
            $cheque = self::chequeDeContable($mov);
            if ($cheque === '' || ! isset($familias[$cheque])) {
                continue;
            }
            $imp = round((float) ($mov['importe'] ?? 0), 2);
            if ($imp === 0.0) {
                $imp = ConciliacionBancariaHashSupport::importeFirmadoContable($mov);
            }
            if ($imp < 0) {
                $familias[$cheque]['importe'] = $imp;
            }
        }

        return $familias;
    }

    /**
     * @param  array<string, array{cheques: array<string, true>, importe: float, tiene_vigente: bool}>  $familias
     * @return array<string, string>  clave de importe → legajo, solo si un único canje sin cheque nuevo tiene ese importe
     */
    private static function legajoUnicoPorImporte(array $familias): array
    {
        $porImporte = [];
        foreach ($familias as $legajo => $fam) {
            if (! empty($fam['tiene_vigente']) || (float) $fam['importe'] >= 0) {
                continue;
            }
            $clave = self::claveImporte((float) $fam['importe']);
            $porImporte[$clave][] = (string) $legajo;
        }

        $unicos = [];
        foreach ($porImporte as $clave => $legajos) {
            if (count($legajos) === 1) {
                $unicos[$clave] = $legajos[0];
            }
        }

        return $unicos;
    }

    /**
     * @param  array<string, mixed>  $mov
     * @param  array<string, array{cheques: array<string, true>, importe: float, tiene_vigente: bool}>  $familias
     */
    private static function legajoDeContable(array $mov, array $familias): string
    {
        $cheque = self::chequeDeContable($mov);
        if ($cheque === '') {
            return '';
        }
        if (isset($familias[$cheque])) {
            return $cheque;
        }
        foreach ($familias as $legajo => $fam) {
            if (isset($fam['cheques'][$cheque])) {
                return (string) $legajo;
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $mov
     * @param  array<string, array{cheques: array<string, true>, importe: float, tiene_vigente: bool}>  $familias
     * @param  array<string, string>  $legajoPorImporte
     * @param  array<string, true>  $chequesDelTablero
     * @param  array<string, true>  $hashesBancoConciliados
     */
    private static function legajoDeBanco(
        array $mov,
        array $familias,
        array $legajoPorImporte,
        array $chequesDelTablero,
        array $hashesBancoConciliados,
    ): string {
        $voucher = self::normalizar((string) ($mov['voucher_number'] ?? ''));
        if ($voucher !== '') {
            foreach ($familias as $legajo => $fam) {
                if (isset($fam['cheques'][$voucher])) {
                    return (string) $legajo;
                }
            }
        }

        $hash = (string) ($mov['hash'] ?? '');
        if ($hash !== '' && isset($hashesBancoConciliados[$hash])) {
            return '';
        }
        // Un débito de otro cheque del tablero no se arrastra por importe.
        if ($voucher !== '' && isset($chequesDelTablero[$voucher])) {
            return '';
        }

        $imp = round((float) ($mov['importe'] ?? $mov['amount'] ?? 0), 2);
        if ($imp >= 0) {
            return '';
        }

        return $legajoPorImporte[self::claveImporte($imp)] ?? '';
    }

    /**
     * @param  list<array<string, mixed>>  $contables
     * @return array<string, true>
     */
    private static function chequesDelTablero(array $contables): array
    {
        $out = [];
        foreach ($contables as $mov) {
            if (! is_array($mov)) {
                continue;
            }
            $cheque = self::chequeDeContable($mov);
            if ($cheque !== '') {
                $out[$cheque] = true;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $mov
     */
    private static function chequeDeContable(array $mov): string
    {
        $cheque = ConciliacionBancariaReferenciaSupport::extraerChequeParaAnulacion($mov);
        if ($cheque !== null && $cheque !== '') {
            return self::normalizar($cheque);
        }
        $vigente = self::normalizar((string) ($mov['cheque_vigente'] ?? ''));

        return $vigente !== '0' ? $vigente : '';
    }

    private static function normalizar(string $valor): string
    {
        return ltrim(preg_replace('/\D/', '', $valor) ?? '', '0');
    }

    private static function claveImporte(float $importe): string
    {
        return number_format(round($importe, 2), 2, '.', '');
    }
}
