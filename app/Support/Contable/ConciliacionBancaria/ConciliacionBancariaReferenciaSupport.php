<?php

namespace App\Support\Contable\ConciliacionBancaria;

/**
 * Referencias cruzables entre mayor analítico e Interbanking (validado cuenta 127 Macro).
 */
final class ConciliacionBancariaReferenciaSupport
{
    /**
     * @param  array<string, mixed>  $contable
     */
    public static function extraerChequeContable(array $contable): ?string
    {
        foreach (['cheque_ref', 'numerocheque', 'numero_cheque'] as $clave) {
            $raw = trim((string) ($contable[$clave] ?? ''));
            if ($raw !== '') {
                $n = self::normalizarNumero($raw);
                if ($n !== null && $n !== '' && $n !== '0') {
                    return $n;
                }
            }
        }

        $desc = (string) ($contable['descripcion'] ?? '');
        if (preg_match('/\bCh:\s*(\d{5,12})\b/i', $desc, $m)) {
            return self::normalizarNumero($m[1]);
        }
        // Histórico mal tipado: «Ch 79179690» sin dos puntos.
        if (preg_match('/\bCh\s+(\d{5,12})\b/i', $desc, $m)) {
            return self::normalizarNumero($m[1]);
        }

        // IEV Anita: «REEMPLAZO DE ECHEQ NRO 7580341» (a veces sin el último dígito).
        $reemplazo = ConciliacionBancariaReemplazoEcheqSupport::numeroChequeDelMovimiento($contable);
        if ($reemplazo !== null) {
            return $reemplazo;
        }

        return null;
    }

    /**
     * Cheque anulado citado en un canje de Ingreso/Egreso:
     * "Canje: ch. propio N° 82048538 …" / "ch. terceros N° …".
     * No usa el formato "Ch: N" del mayor de OPP ni el vigente ("reemplazado por Ch N°").
     *
     * @param  array<string, mixed>  $contable
     */
    public static function extraerChequeCanjeContable(array $contable): ?string
    {
        $desc = (string) ($contable['descripcion'] ?? '');
        if ($desc === '' || ! self::esCanjeChequeContable($contable)) {
            return null;
        }
        if (preg_match('/\bch\.\s*(?:propio|terceros)\s*N[°ºo]?\s*(\d{5,12})\b/iu', $desc, $m)) {
            return self::normalizarNumero($m[1]);
        }

        return null;
    }

    /**
     * Cheque vigente en texto de canje: "… reemplazado por Ch N° 82048654".
     * Null si el canje fue por transferencia o el texto no lo trae.
     *
     * @param  array<string, mixed>  $contable
     */
    public static function extraerChequeCanjeVigenteContable(array $contable): ?string
    {
        $desc = (string) ($contable['descripcion'] ?? '');
        if ($desc === '' || ! self::esCanjeChequeContable($contable)) {
            return null;
        }
        if (preg_match('/\breemplazado\s+por\s+Ch\s*N[°ºo]?\s*(\d{5,12})\b/iu', $desc, $m)) {
            return self::normalizarNumero($m[1]);
        }

        return null;
    }

    /**
     * Referencia de cheque para cruce contable sin banco: "Ch: N" o canje "ch. propio/terceros N°".
     *
     * @param  array<string, mixed>  $contable
     */
    public static function extraerChequeParaAnulacion(array $contable): ?string
    {
        return self::extraerChequeContable($contable) ?? self::extraerChequeCanjeContable($contable);
    }

    /**
     * Movimiento de canje de cheques (tipo CAN / texto "Canje: …").
     *
     * @param  array<string, mixed>  $contable
     */
    public static function esCanjeChequeContable(array $contable): bool
    {
        $tipo = strtoupper(trim((string) ($contable['tipo_comp'] ?? '')));
        if (in_array($tipo, ['CAN', 'CANJE'], true)) {
            return true;
        }

        $desc = (string) ($contable['descripcion'] ?? '');

        return $desc !== '' && preg_match('/\bCanje\s*:/i', $desc) === 1;
    }

    /**
     * Anulación de transferencia: "ANULA TRA 4079 Trf …", "ANULA EGR 15267 Trf …" o
     * "ANULA ING 54559 Trf …" (lado ingreso de la misma transferencia entre cuentas).
     * Devuelve el número anulado. Null si no es una anulación de transferencia.
     *
     * @param  array<string, mixed>  $contable
     */
    public static function extraerTransferenciaAnulada(array $contable): ?string
    {
        $desc = (string) ($contable['descripcion'] ?? '');
        if (preg_match('/\bANULA\s+TRA\s+0*(\d+)\b/i', $desc, $m)) {
            return $m[1];
        }

        if (preg_match('/\bANULA\s+(EGR|ING)\s+0*(\d+)\b/i', $desc, $m) && self::esDescripcionTransferencia($desc)) {
            return $m[2];
        }

        return null;
    }

    /**
     * Referencia común de una transferencia y su anulación: la TRA original (4079), el EGR/ING
     * "Trf …" original (su nro) o, en la anulación, el número que dice anular. Null si no es transferencia.
     *
     * @param  array<string, mixed>  $contable
     */
    public static function extraerReferenciaTransferencia(array $contable): ?string
    {
        $anulada = self::extraerTransferenciaAnulada($contable);
        if ($anulada !== null) {
            return $anulada;
        }

        $tipo = strtoupper(trim((string) ($contable['tipo_comp'] ?? '')));
        $desc = (string) ($contable['descripcion'] ?? '');
        $esTransferencia = $tipo === 'TRA'
            || (in_array($tipo, ['EGR', 'ING'], true) && self::esDescripcionTransferencia($desc));
        if (! $esTransferencia) {
            return null;
        }
        $nro = ltrim(preg_replace('/\D/', '', (string) ($contable['nro'] ?? '')) ?? '', '0');

        return $nro !== '' ? $nro : null;
    }

    /**
     * Descripción de transferencia ("Trf bsa a rsa", "TRANSFERENCIA …").
     */
    private static function esDescripcionTransferencia(string $desc): bool
    {
        return preg_match('/\b(TRF|TRANSF|TRANSFERENCIA)\b/i', $desc) === 1;
    }

    /**
     * Anulación de egreso/ingreso común (no transferencia): "ANULA EGR 10317 comision".
     * Las ANULA EGR/ING con "Trf" siguen por extraerTransferenciaAnulada.
     *
     * @param  array<string, mixed>  $contable
     */
    public static function extraerEgresoIngresoAnulado(array $contable): ?string
    {
        $desc = (string) ($contable['descripcion'] ?? '');
        if ($desc === '' || self::esDescripcionTransferencia($desc)) {
            return null;
        }
        if (preg_match('/\bANULA\s+(EGR|ING)\s+0*(\d+)\b/i', $desc, $m)) {
            return self::normalizarNumero($m[2]);
        }

        return null;
    }

    /**
     * Referencia común de un EGR/ING y su "ANULA EGR|ING" (comisiones, gastos, etc.).
     * En la anulación: el número que dice anular. En el original: nro del mayor (anita_nro).
     * No aplica a transferencias (esas van por extraerReferenciaTransferencia).
     *
     * @param  array<string, mixed>  $contable
     */
    public static function extraerReferenciaEgresoIngreso(array $contable): ?string
    {
        $anulada = self::extraerEgresoIngresoAnulado($contable);
        if ($anulada !== null) {
            return $anulada;
        }

        $tipo = strtoupper(trim((string) ($contable['tipo_comp'] ?? '')));
        if (! in_array($tipo, ['EGR', 'ING'], true)) {
            return null;
        }

        $desc = (string) ($contable['descripcion'] ?? '');
        if ($desc !== '' && (preg_match('/\bANULA\b/i', $desc) || self::esDescripcionTransferencia($desc))) {
            return null;
        }

        $nro = ltrim(preg_replace('/\D/', '', (string) ($contable['nro'] ?? '')) ?? '', '0');

        return $nro !== '' ? $nro : null;
    }

    /**
     * Número de orden de pago: "#122853", "Orden de pago Nro. 122853",
     * cola del comprobante (00122853) o, en OPP/OPA del mayor, el campo nro (anita_nro).
     *
     * @param  array<string, mixed>  $contable
     */
    public static function extraerOrdenPagoContable(array $contable): ?string
    {
        $desc = (string) ($contable['descripcion'] ?? '');
        if (preg_match('/#\s*(\d{4,10})\b/', $desc, $m)) {
            return self::normalizarNumero($m[1]);
        }
        if (preg_match('/\bOrden de pago\s+Nro\.?\s*(\d{4,10})\b/i', $desc, $m)) {
            return self::normalizarNumero($m[1]);
        }

        $comp = preg_replace('/\D/', '', (string) ($contable['comprobante'] ?? ''));
        if (strlen($comp) >= 6) {
            return self::normalizarNumero(substr($comp, -8));
        }

        return null;
    }

    /**
     * Anulación de orden de pago: "ANULA OPP 126282 …" / "ANULA OPA 126282 …".
     * Devuelve el número de OP anulado. Null si no es esa anulación.
     *
     * @param  array<string, mixed>  $contable
     */
    public static function extraerOrdenPagoAnulada(array $contable): ?string
    {
        $desc = (string) ($contable['descripcion'] ?? '');
        if (preg_match('/\bANULA\s+OP[PA]?\s+0*(\d+)\b/i', $desc, $m)) {
            return self::normalizarNumero($m[1]);
        }

        return null;
    }

    /**
     * Referencia común de una OPP/OPA y su "ANULA OPP": el número de orden de pago.
     * En la anulación sale de "ANULA OPP N"; en el original, de "#N", "Orden de pago Nro. N",
     * cola del comprobante o el nro del mayor (anita_nro). Hay OPP sin "#" en la descripción
     * (p. ej. "Orden de pago BANCO MACRO S.A.") que igual traen el número en nro/comprobante.
     * No exige Ch: ni TRA (pagos sin cheque / sin texto de transferencia).
     *
     * @param  array<string, mixed>  $contable
     */
    public static function extraerReferenciaOrdenPago(array $contable): ?string
    {
        $anulada = self::extraerOrdenPagoAnulada($contable);
        if ($anulada !== null) {
            return $anulada;
        }

        $tipo = strtoupper(trim((string) ($contable['tipo_comp'] ?? '')));
        if (! in_array($tipo, ['OPP', 'OPA', 'OP'], true)) {
            return null;
        }

        $desc = (string) ($contable['descripcion'] ?? '');
        if ($desc !== '' && preg_match('/\bANULA\b/i', $desc)) {
            return null;
        }

        $desdeTexto = self::extraerOrdenPagoContable($contable);
        if ($desdeTexto !== null) {
            return $desdeTexto;
        }

        // Mayor ERP: nro = anita_nro (número de OP). Sin esto, las OPP cuyo detalle
        // no trae "#N" (solo "Orden de pago BANCO…") no cruzaban con su ANULA OPP.
        $nro = ltrim(preg_replace('/\D/', '', (string) ($contable['nro'] ?? '')) ?? '', '0');

        return $nro !== '' ? $nro : null;
    }

    /**
     * @param  array<string, mixed>  $contable
     */
    public static function extraerCuitContable(array $contable): ?string
    {
        $cuit = preg_replace('/\D/', '', (string) ($contable['cuit'] ?? ''));

        return strlen($cuit) >= 10 ? $cuit : null;
    }

    /**
     * @param  array<string, mixed>  $banco
     */
    public static function extraerChequeBanco(array $banco): ?string
    {
        $voucher = (string) ($banco['voucher_number'] ?? '');
        if ($voucher !== '' && preg_match('/^\d{5,12}$/', self::normalizarNumero($voucher))) {
            return self::normalizarNumero($voucher);
        }

        $desc = strtoupper((string) ($banco['code_description_ib'] ?? ''));
        if (! self::esConceptoCheque($desc)) {
            return null;
        }

        return $voucher !== '' ? self::normalizarNumero($voucher) : null;
    }

    /**
     * @param  array<string, mixed>  $banco
     */
    public static function extraerCuitBanco(array $banco): ?string
    {
        $cuit = preg_replace('/\D/', '', (string) ($banco['customer_cuit'] ?? ''));

        return strlen($cuit) >= 10 ? $cuit : null;
    }

    /**
     * Número de cheque del mayor para cruce con banco: Ch: N, canje, o vigente post-canje.
     *
     * @param  array<string, mixed>  $contable
     */
    public static function extraerChequeContableParaBanco(array $contable): ?string
    {
        // La pata debe del IEV anula el cheque viejo: el banco no lo debita.
        if (ConciliacionBancariaReemplazoEcheqSupport::esPataAnulacion($contable)) {
            return self::extraerChequeParaAnulacion($contable);
        }

        $vigente = self::normalizarNumero((string) ($contable['cheque_vigente'] ?? ''));
        if ($vigente !== '' && $vigente !== '0') {
            return $vigente;
        }

        $vigenteTexto = self::extraerChequeCanjeVigenteContable($contable);
        if ($vigenteTexto !== null) {
            return $vigenteTexto;
        }

        return self::extraerChequeParaAnulacion($contable);
    }

    /**
     * @param  array<string, mixed>  $contable
     * @param  array<string, mixed>  $banco
     */
    public static function coincideCheque(array $contable, array $banco): bool
    {
        $chC = self::extraerChequeContableParaBanco($contable);
        $chB = self::extraerChequeBanco($banco);
        if ($chC === null || $chB === null) {
            return false;
        }
        if ($chC === $chB) {
            return true;
        }

        // Canje: OPP/CAN del cheque viejo vs extracto del cheque nuevo (o al revés).
        return self::sonEquivalentesPorCanje($chC, $chB);
    }

    /**
     * El mayor trae un cheque (Ch: N / canje) y el banco no tiene ese mismo número
     * ni el del canje. El cruce automático no puede usar solo el importe.
     *
     * @param  array<string, mixed>  $contable
     * @param  array<string, mixed>  $banco
     */
    public static function chequeNoCoincideConBanco(array $contable, array $banco): bool
    {
        if (self::extraerChequeContableParaBanco($contable) === null) {
            return false;
        }

        return ! self::coincideCheque($contable, $banco);
    }

    /**
     * ¿a y b son el mismo cheque vía canje (cheque_reemplaza_id)?
     */
    public static function sonEquivalentesPorCanje(string $a, string $b): bool
    {
        $a = self::normalizarNumero($a);
        $b = self::normalizarNumero($b);
        if ($a === '' || $a === '0' || $b === '' || $b === '0' || $a === $b) {
            return $a === $b && $a !== '' && $a !== '0';
        }

        static $cache = [];
        $clave = $a < $b ? $a.'|'.$b : $b.'|'.$a;
        if (array_key_exists($clave, $cache)) {
            return $cache[$clave];
        }

        static $hayCanje = null;
        $hayCanje ??= \Illuminate\Support\Facades\Schema::hasTable('cheque')
            && \Illuminate\Support\Facades\Schema::hasColumn('cheque', 'cheque_reemplaza_id');
        if (! $hayCanje) {
            return false;
        }

        $nuevos = \App\Models\Caja\Cheque::query()
            ->whereIn('numerocheque', [$a, $b])
            ->where('origen', 'E')
            ->whereNotNull('cheque_reemplaza_id')
            ->where('cheque_reemplaza_id', '>', 0)
            ->get(['id', 'numerocheque', 'cheque_reemplaza_id']);

        foreach ($nuevos as $nuevo) {
            $nNew = self::normalizarNumero((string) $nuevo->numerocheque);
            $old = \App\Models\Caja\Cheque::query()
                ->where('id', (int) $nuevo->cheque_reemplaza_id)
                ->value('numerocheque');
            if ($old === null) {
                continue;
            }
            $nOld = self::normalizarNumero((string) $old);
            if (($nOld === $a && $nNew === $b) || ($nOld === $b && $nNew === $a)) {
                return $cache[$clave] = true;
            }
        }

        return $cache[$clave] = false;
    }

    /**
     * Mapa número reemplazado → número vigente (canje). El vigente se mapea a sí mismo.
     *
     * @param  list<string>  $nros
     * @return array<string, string>
     */
    public static function mapaChequeVigentePorCanje(array $nros, int $empresaId = 0, int $cuentacajaId = 0): array
    {
        $nros = array_values(array_unique(array_filter(array_map(
            static fn ($n) => self::normalizarNumero((string) $n),
            $nros,
        ), static fn (string $n) => $n !== '' && $n !== '0')));

        if ($nros === []
            || ! \Illuminate\Support\Facades\Schema::hasTable('cheque')
            || ! \Illuminate\Support\Facades\Schema::hasColumn('cheque', 'cheque_reemplaza_id')) {
            return [];
        }

        $q = \App\Models\Caja\Cheque::query()
            ->where('origen', 'E')
            ->whereNotNull('cheque_reemplaza_id')
            ->where('cheque_reemplaza_id', '>', 0)
            ->where(function ($q): void {
                $q->whereNull('estado')->orWhere('estado', '<>', 'A');
            });
        if ($empresaId > 0) {
            $q->where('empresa_id', $empresaId);
        }
        if ($cuentacajaId > 0) {
            $q->where('cuentacaja_id', $cuentacajaId);
        }

        $mapa = [];
        foreach ($q->get(['numerocheque', 'cheque_reemplaza_id']) as $nuevo) {
            $nNew = self::normalizarNumero((string) $nuevo->numerocheque);
            $old = \App\Models\Caja\Cheque::query()
                ->where('id', (int) $nuevo->cheque_reemplaza_id)
                ->value('numerocheque');
            if ($old === null || $nNew === '' || $nNew === '0') {
                continue;
            }
            $nOld = self::normalizarNumero((string) $old);
            if ($nOld === '' || $nOld === '0') {
                continue;
            }
            // Solo si el caller mencionó alguno de los dos (o nros vacío = no filtrar más).
            if ($nros !== [] && ! in_array($nOld, $nros, true) && ! in_array($nNew, $nros, true)) {
                continue;
            }
            $mapa[$nOld] = $nNew;
            $mapa[$nNew] = $nNew;
        }

        return $mapa;
    }

    /**
     * @param  array<string, mixed>  $contable
     * @param  array<string, mixed>  $banco
     */
    public static function coincideCuit(array $contable, array $banco): bool
    {
        $cC = self::extraerCuitContable($contable);
        $cB = self::extraerCuitBanco($banco);

        return $cC !== null && $cB !== null && $cC === $cB;
    }

    /**
     * @param  array<string, mixed>  $contable
     * @param  array<string, mixed>  $banco
     */
    public static function coincideVoucherEnTextoContable(array $contable, array $banco): bool
    {
        $ref = self::normalizarNumero((string) ($banco['voucher_number'] ?? ''));
        if ($ref === '' || $ref === '0' || strlen($ref) < 5) {
            return false;
        }

        $textoDigitos = preg_replace(
            '/\D/',
            '',
            (string) ($contable['descripcion'] ?? '').(string) ($contable['comprobante'] ?? '')
        ) ?? '';

        return $textoDigitos !== '' && str_contains($textoDigitos, $ref);
    }

    /**
     * @param  array<string, mixed>  $contable
     * @param  array<string, mixed>  $banco
     */
    public static function tipoCompCompatibleConBanco(array $contable, array $banco): bool
    {
        $tipo = strtoupper(trim((string) ($contable['tipo_comp'] ?? '')));
        if ($tipo === '') {
            return false;
        }

        $concepto = strtoupper(trim((string) ($banco['code_description_ib'] ?? '')));
        $descBanco = strtoupper(trim((string) ($banco['code_description_bank'] ?? '')));
        $textoBanco = $concepto.' '.$descBanco;

        $mapa = ConciliacionBancariaDocumentoConfigSupport::tipoCompConceptosBanco();
        $patrones = $mapa[$tipo] ?? null;
        if (! is_array($patrones) || $patrones === []) {
            return false;
        }

        foreach ($patrones as $patron) {
            if ($patron !== '' && str_contains($textoBanco, strtoupper((string) $patron))) {
                return true;
            }
        }

        return false;
    }

    public static function esConceptoCheque(string $conceptoIb): bool
    {
        $c = strtoupper(trim($conceptoIb));

        foreach (['CH DEP', 'CH/PAG', 'CH/RECIB', 'CHEQUE', 'CHP', 'CHD'] as $p) {
            if (str_contains($c, $p)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $contable
     * @param  array<string, mixed>  $banco
     */
    public static function diasToleranciaFecha(array $contable, array $banco, int $default): int
    {
        if (self::coincideCheque($contable, $banco) || self::esConceptoCheque((string) ($banco['code_description_ib'] ?? ''))) {
            return max($default, (int) config('conciliacion_bancaria.dias_tolerancia_fecha_cheque', 30));
        }

        if (self::coincideCuit($contable, $banco) || self::coincideVoucherEnTextoContable($contable, $banco)) {
            return max($default, (int) config('conciliacion_bancaria.dias_tolerancia_fecha_pago', 7));
        }

        if (self::tipoCompCompatibleConBanco($contable, $banco)) {
            return max($default, (int) config('conciliacion_bancaria.dias_tolerancia_fecha_pago', 7));
        }

        return $default;
    }

    /**
     * @param  array<string, mixed>  $contable
     * @param  array<string, mixed>  $banco
     */
    public static function puntajeReferencia(array $contable, array $banco): int
    {
        $score = 0;

        if (self::coincideCheque($contable, $banco)) {
            $score += 80;
        }

        if (self::coincideCuit($contable, $banco)) {
            $score += 50;
        }

        if (self::coincideVoucherEnTextoContable($contable, $banco)) {
            $score += 40;
        }

        $orden = self::extraerOrdenPagoContable($contable);
        if ($orden !== null) {
            $comp = preg_replace('/\D/', '', (string) ($contable['comprobante'] ?? ''));
            if ($comp !== '' && str_ends_with($comp, $orden)) {
                $score += 15;
            }
        }

        if (self::tipoCompCompatibleConBanco($contable, $banco)) {
            $score += 20;
        }

        $refB = self::normalizarNumero((string) ($banco['voucher_number'] ?? ''));
        $textoDigitos = preg_replace(
            '/\D/',
            '',
            (string) ($contable['descripcion'] ?? '').(string) ($contable['comprobante'] ?? '')
        ) ?? '';
        if ($refB !== '' && $refB !== '0' && strlen($refB) >= 5 && str_contains($textoDigitos, $refB)) {
            $score += 25;
        }

        $descC = (string) ($contable['descripcion'] ?? '');
        $concepto = strtoupper((string) ($banco['code_description_ib'] ?? ''));
        if ($concepto !== '' && str_contains(strtoupper($descC), $concepto)) {
            $score += 10;
        }

        return $score;
    }

    private static function normalizarNumero(string $valor): string
    {
        $d = preg_replace('/\D/', '', $valor) ?? '';

        return ltrim($d, '0') !== '' ? ltrim($d, '0') : '0';
    }
}
