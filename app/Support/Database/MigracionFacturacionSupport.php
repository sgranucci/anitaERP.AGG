<?php

namespace App\Support\Database;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Detecta, leyendo el archivo, si una migración pide locks sobre tablas de la facturación.
 * Ante un nombre de tabla que no se puede resolver (variable, constante), se decide por los
 * nombres de tabla que aparezcan en el archivo: es preferible frenar de más.
 */
final class MigracionFacturacionSupport
{
    /** Se habilita desde migraciones:aplicar, que ya hizo el filtro. */
    public static bool $filtroAplicado = false;

    public static function enVentana(CarbonInterface $ahora): bool
    {
        $desde = (string) config('migraciones_facturacion.desde', '06:00');
        $hasta = (string) config('migraciones_facturacion.hasta', '09:00');
        $hora = $ahora->format('H:i');

        return $desde <= $hasta
            ? $hora >= $desde && $hora < $hasta
            : $hora >= $desde || $hora < $hasta;
    }

    public static function frenoActivo(CarbonInterface $ahora): bool
    {
        return (bool) config('migraciones_facturacion.habilitado', true) && ! self::enVentana($ahora);
    }

    /** @return list<string> */
    public static function tablasNucleo(): array
    {
        return array_map('strtolower', (array) config('migraciones_facturacion.tablas', []));
    }

    /**
     * Tablas a las que apuntan las claves foráneas del núcleo: al grabar, MySQL también las toma.
     * Así entró centrocosto el 24/12 (referenciada por asiento_movimiento).
     *
     * @return list<string>
     */
    public static function tablasReferenciadas(): array
    {
        $nucleo = self::tablasNucleo();
        if ($nucleo === [] || ! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return [];
        }

        return DB::table('information_schema.key_column_usage')
            ->where('table_schema', DB::getDatabaseName())
            ->whereIn('table_name', $nucleo)
            ->whereNotNull('referenced_table_name')
            // Con alias: MySQL 8 devuelve en mayúsculas las columnas de information_schema.
            ->selectRaw('distinct referenced_table_name as tabla')
            ->pluck('tabla')
            ->map(static fn ($t) => strtolower((string) $t))
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $nucleo
     * @param  list<string>  $referenciadas
     * @return list<string>  tablas de facturación afectadas; vacío si se puede aplicar siempre
     */
    public static function tablasAfectadas(string $codigoPhp, array $nucleo, array $referenciadas): array
    {
        $a = self::analizar($codigoPhp);
        $todas = array_merge($nucleo, $referenciadas);

        $afectadas = array_merge(
            array_intersect($a['altera'], $todas),
            // Datos y claves foráneas nuevas: solo pesan sobre las tablas que escribe la emisión.
            array_intersect(array_merge($a['escribe'], $a['referencia']), $nucleo),
            $a['sin_resolver'] ? array_intersect($a['literales'], $todas) : [],
        );

        $afectadas = array_values(array_unique($afectadas));
        sort($afectadas);

        return $afectadas;
    }

    /**
     * Todas las tablas que usa la migración, para no adelantar una que dependa de otra frenada.
     *
     * @return list<string>
     */
    public static function tablasUsadas(string $codigoPhp): array
    {
        $a = self::analizar($codigoPhp);

        return array_values(array_unique(array_merge(
            $a['altera'],
            $a['crea'],
            $a['escribe'],
            $a['referencia'],
            $a['lee'],
        )));
    }

    /**
     * @return array{altera:list<string>,crea:list<string>,escribe:list<string>,referencia:list<string>,lee:list<string>,literales:list<string>,sin_resolver:bool}
     */
    private static function analizar(string $codigoPhp): array
    {
        $c = self::sinComentariosNiDown($codigoPhp);
        $sinResolver = (bool) preg_match('/MigrationDialectSupport::/', $c);
        $altera = $crea = $escribe = [];

        preg_match_all('/(?:Schema::|->)(table|create|rename|drop|dropIfExists)\(\s*([^,)]+)(?:,\s*[\'"](\w+)[\'"])?/', $c, $m, PREG_SET_ORDER);
        foreach ($m as $op) {
            $esSchema = str_starts_with($op[0], 'Schema::');
            if (! $esSchema && $op[1] !== 'table') {
                continue;
            }
            if (! preg_match('/^[\'"](\w+)[\'"]$/', trim($op[2]), $lit)) {
                $sinResolver = $sinResolver || $esSchema;

                continue;
            }
            if (! $esSchema) {
                continue;
            }
            if ($op[1] === 'create') {
                $crea[] = $lit[1];
            } else {
                $altera[] = $lit[1];
                if ($op[1] === 'rename' && ! empty($op[3])) {
                    $altera[] = $op[3];
                }
            }
        }

        // SQL directo. El nombre puede venir concatenado: 'ALTER TABLE '.$tabla
        $sql = '/\b(?:(alter|rename|drop|truncate|optimize)\s+table(?:\s+if\s+exists)?|create\s+(?:unique\s+|fulltext\s+)?index\s+\S+\s+on|drop\s+index\s+\S+\s+on)\s+([`"]?)(\w*)/i';
        preg_match_all($sql, $c, $m, PREG_SET_ORDER);
        foreach ($m as $op) {
            $op[3] !== '' ? $altera[] = $op[3] : $sinResolver = true;
        }
        preg_match_all('/\b(?:update|insert\s+(?:ignore\s+)?into|delete\s+from)\s+`?(\w+)`?\s*(?:\(|set\b|where\b|select\b|join\b|as\b|\w+\s+(?:set|join|inner|left)\b)/i', $c, $m);
        $escribe = array_merge($escribe, $m[1]);

        // DB::table('x')->...->update(...) hasta el fin de la sentencia.
        preg_match_all('/DB::table\(\s*([^)]+)\)([^;]*);/s', $c, $m, PREG_SET_ORDER);
        $lee = [];
        foreach ($m as $op) {
            $graba = (bool) preg_match('/->(?:update|delete|insert|insertGetId|insertOrIgnore|insertUsing|updateOrInsert|upsert|increment|decrement|truncate)\(/', $op[2]);
            if (! preg_match('/^[\'"](\w+)/', trim($op[1]), $lit)) {
                $sinResolver = $sinResolver || $graba;

                continue;
            }
            $graba ? $escribe[] = $lit[1] : $lee[] = $lit[1];
        }

        preg_match_all('/->(?:on|constrained)\(\s*[\'"](\w+)[\'"]/', $c, $m);
        $referencia = $m[1];
        preg_match_all('/foreignId\(\s*[\'"](\w+)_id[\'"]\s*\)(?:->\w+\([^)]*\))*?->constrained\(\s*\)/', $c, $m);
        foreach ($m[1] as $base) {
            $referencia[] = $base;
            $referencia[] = $base.'s';
        }

        preg_match_all('/[\'"](\w+)[\'"]/', $c, $m);

        $min = static fn (array $t): array => array_values(array_unique(array_map('strtolower', $t)));

        return [
            'altera' => $min($altera),
            'crea' => $min($crea),
            'escribe' => $min($escribe),
            'referencia' => $min($referencia),
            'lee' => $min($lee),
            'literales' => $min($m[1]),
            'sin_resolver' => $sinResolver,
        ];
    }

    /** Quita comentarios y el cuerpo de down(), que no corre al desplegar. */
    private static function sinComentariosNiDown(string $codigoPhp): string
    {
        $salida = '';
        $enDown = false;
        $nivel = 0;
        $tokens = token_get_all($codigoPhp);

        foreach ($tokens as $i => $token) {
            $id = is_array($token) ? $token[0] : null;
            $texto = is_array($token) ? $token[1] : $token;

            if ($id === T_COMMENT || $id === T_DOC_COMMENT) {
                continue;
            }

            if (! $enDown && $id === T_FUNCTION && is_array($tokens[$i + 2] ?? null) && strtolower($tokens[$i + 2][1]) === 'down') {
                $enDown = true;
                $nivel = 0;
            }

            if (! $enDown) {
                $salida .= $texto;

                continue;
            }

            if ($texto === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
                $nivel++;
            } elseif ($texto === '}' && --$nivel === 0) {
                $enDown = false;
            }
        }

        return $salida;
    }
}
