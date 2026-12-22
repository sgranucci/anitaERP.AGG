<?php

namespace App\Support\Sueldos;

use App\Models\Sueldos\Concepto_Sueldos;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Identifica el concepto de ajuste por redondeo sin códigos fijos.
 *
 * Anita no usa el mismo número en todos los clientes y, en varios, la fórmula
 * del haber viene vacía (el REDON lo aplica p-liquidacion). La marca vive en
 * el maestro (`es_ajuste_redondeo`); si todavía no está, se reconoce por la
 * fórmula ERP del techo del neto o por la descripción / fórmula Anita.
 */
final class ConceptoAjusteRedondeoSupport
{
    /** @var list<int>|null */
    private static ?array $codigosCache = null;

    public static function olvidarCache(): void
    {
        self::$codigosCache = null;
    }

    public static function esDescripcion(?string $descripcion): bool
    {
        $texto = self::normalizarTexto((string) $descripcion);

        return $texto !== '' && str_contains($texto, 'REDONDEO');
    }

    public static function esFormulaAnita(?string $formula): bool
    {
        $texto = strtoupper(trim((string) $formula));

        return $texto !== '' && preg_match('/\bREDON\s*\(/', $texto) === 1;
    }

    public static function esFormulaErp(?string $formula): bool
    {
        $actual = self::normalizarFormula((string) $formula);
        if ($actual === '') {
            return false;
        }
        if ($actual === self::normalizarFormula(ConceptoAnitaMapeo::FORMULA_AJUSTE_REDONDEO)) {
            return true;
        }

        return str_contains($actual, 'TECHO(') && str_contains($actual, 'ACUM("NETO")');
    }

    /**
     * @param  list<string>  $formulasAnita
     */
    public static function esDesdeAnita(object $row, array $formulasAnita = []): bool
    {
        if (self::esDescripcion((string) ($row->hab_desc ?? ''))) {
            return true;
        }
        foreach ([
            $row->hab_formula ?? null,
            $row->hab_formula_cant ?? null,
            $row->hab_formula_valor ?? null,
        ] as $cab) {
            if (self::esFormulaAnita(is_string($cab) || is_numeric($cab) ? (string) $cab : null)) {
                return true;
            }
        }
        foreach ($formulasAnita as $linea) {
            if (self::esFormulaAnita((string) $linea)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  object|array<string, mixed>|null  $concepto
     */
    public static function esConcepto(object|array|null $concepto): bool
    {
        if ($concepto === null) {
            return false;
        }
        $flag = is_array($concepto)
            ? ($concepto['es_ajuste_redondeo'] ?? null)
            : ($concepto->es_ajuste_redondeo ?? null);
        if ((bool) $flag) {
            return true;
        }

        $formula = is_array($concepto)
            ? ($concepto['formula'] ?? null)
            : ($concepto->formula ?? null);
        if (self::esFormulaErp(is_string($formula) ? $formula : null)) {
            return true;
        }

        $descripcion = is_array($concepto)
            ? ($concepto['descripcion'] ?? null)
            : ($concepto->descripcion ?? null);

        return self::esDescripcion(is_string($descripcion) ? $descripcion : null);
    }

    public static function esCodigo(int $codigo): bool
    {
        if ($codigo <= 0) {
            return false;
        }

        return in_array($codigo, self::codigos(), true);
    }

    /**
     * @return list<int>
     */
    public static function codigos(): array
    {
        if (self::$codigosCache !== null) {
            return self::$codigosCache;
        }

        self::$codigosCache = [];
        try {
            if (! Schema::hasTable('concepto_sueldos')) {
                return self::$codigosCache;
            }
        } catch (\Throwable) {
            return self::$codigosCache;
        }

        foreach (self::conceptosQuery()->get() as $concepto) {
            if (self::esConcepto($concepto)) {
                self::$codigosCache[] = (int) $concepto->codigo;
            }
        }
        self::$codigosCache = array_values(array_unique(self::$codigosCache));

        return self::$codigosCache;
    }

    /**
     * @return Collection<int, Concepto_Sueldos>
     */
    public static function conceptosActivos(): Collection
    {
        return self::conceptosIdentificados()
            ->filter(fn ($c) => (bool) $c->activo && (string) $c->momento !== 'no_liquida')
            ->values();
    }

    /**
     * @return Collection<int, Concepto_Sueldos>
     */
    public static function conceptosIdentificados(): Collection
    {
        return self::conceptosQuery()
            ->get()
            ->filter(fn ($c) => self::esConcepto($c))
            ->values();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<\App\Models\Sueldos\Concepto_Sueldos>
     */
    private static function conceptosQuery()
    {
        $cols = ['id', 'codigo', 'descripcion', 'tipo', 'formula', 'momento', 'activo', 'orden'];
        if (Schema::hasColumn('concepto_sueldos', 'es_ajuste_redondeo')) {
            $cols[] = 'es_ajuste_redondeo';
        }
        if (Schema::hasColumn('concepto_sueldos', 'formula_local_protegida')) {
            $cols[] = 'formula_local_protegida';
        }

        return Concepto_Sueldos::query()->orderBy('orden')->orderBy('codigo')->select($cols);
    }

    private static function normalizarTexto(string $texto): string
    {
        $texto = strtoupper(trim($texto));
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto);

        return $ascii !== false ? $ascii : $texto;
    }

    private static function normalizarFormula(string $formula): string
    {
        return strtoupper(preg_replace('/\s+/', '', $formula) ?? '');
    }
}
