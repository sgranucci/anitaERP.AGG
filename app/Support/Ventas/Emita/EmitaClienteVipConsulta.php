<?php

namespace App\Support\Ventas\Emita;

use Illuminate\Support\Facades\Log;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Clientes VIP de Emita con última visita.
 * Un mismo texto busca en el nombre de la cuenta Wigos y en el alias.
 * El alias sin cuenta se lista al final y no se puede elegir.
 *
 * Una sola ida a SQL Server: página + total (COUNT OVER), con APPLY
 * por candidato en lugar de ventanas sobre kpi/alias enteros.
 */
final class EmitaClienteVipConsulta
{
    public const LONGITUD_MINIMA = 3;

    public const POR_PAGINA = 20;

    public const TOPE_EXPORTACION = 5000;

    /**
     * @return array{filas: list<array<string, string>>, total: int, truncado: bool}
     */
    public function pagina(string $texto, int $pagina, int $porPagina = self::POR_PAGINA): array
    {
        $like = $this->like($texto);
        $porPagina = max(1, min(100, $porPagina));
        $pagina = max(1, $pagina);
        $offset = ($pagina - 1) * $porPagina;

        return $this->consultar($like, $offset, $porPagina);
    }

    /**
     * @return array{filas: list<array<string, string>>, total: int, truncado: bool}
     */
    public function exportar(string $texto): array
    {
        $like = $this->like($texto);
        $resultado = $this->consultar($like, 0, self::TOPE_EXPORTACION);
        $resultado['truncado'] = $resultado['total'] > self::TOPE_EXPORTACION;

        return $resultado;
    }

    public static function textoValido(string $texto): bool
    {
        return mb_strlen(trim($texto)) >= self::LONGITUD_MINIMA;
    }

    /**
     * @return array{filas: list<array<string, string>>, total: int, truncado: bool}
     */
    private function consultar(string $like, int $offset, int $limite): array
    {
        $pdo = EmitaSqlServer::conectar();
        $sql = $this->sql().' OFFSET '.(int) $offset.' ROWS FETCH NEXT '.(int) $limite.' ROWS ONLY';

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($this->parametros($like));
            $filas = [];
            $total = 0;
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if (! is_array($row)) {
                    continue;
                }
                if ($total === 0) {
                    $total = (int) ($row['total_filas'] ?? 0);
                }
                $filas[] = $this->mapear($row);
            }

            return [
                'filas' => $filas,
                'total' => $total,
                'truncado' => false,
            ];
        } catch (RuntimeException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::warning('Consulta VIP Emita falló', ['mensaje' => $e->getMessage()]);

            throw new RuntimeException('No se pudo consultar la base de clientes VIP de Emita.');
        }
    }

    private function like(string $texto): string
    {
        $texto = trim($texto);
        if (mb_strlen($texto) < self::LONGITUD_MINIMA) {
            throw new RuntimeException('Indique al menos '.self::LONGITUD_MINIMA.' caracteres.');
        }
        if (mb_strlen($texto) > 80) {
            throw new RuntimeException('El texto de búsqueda es demasiado largo.');
        }

        $escapado = str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $texto);

        return '%'.$escapado.'%';
    }

    /**
     * @return list<string>
     */
    private function parametros(string $like): array
    {
        // hits titular, hits alias cliente, alias_hits, filtro titular, filtro alias mostrado, solo_alias
        return [$like, $like, $like, $like, $like, $like];
    }

    private function sql(): string
    {
        return <<<'SQL'
WITH hits AS (
    SELECT c.id, c.titular, c.alias, c.documento, c.numero_cuenta, c.sala_id, c.vip
    FROM dbo.clientes c
    WHERE NULLIF(LTRIM(RTRIM(c.titular)), '') IS NOT NULL
      AND (
          c.titular COLLATE Latin1_General_CI_AI LIKE ?
          OR ISNULL(c.alias, '') COLLATE Latin1_General_CI_AI LIKE ?
      )
),
alias_hits AS (
    SELECT DISTINCT ta.cliente_id
    FROM dbo.tracking_manual_alias ta
    WHERE ta.cliente_id IS NOT NULL
      AND ta.alias COLLATE Latin1_General_CI_AI LIKE ?
),
candidatos AS (
    SELECT id, titular, alias, documento, numero_cuenta, sala_id, vip FROM hits
    UNION
    SELECT c.id, c.titular, c.alias, c.documento, c.numero_cuenta, c.sala_id, c.vip
    FROM dbo.clientes c
    INNER JOIN alias_hits ah ON ah.cliente_id = c.id
    WHERE NULLIF(LTRIM(RTRIM(c.titular)), '') IS NOT NULL
),
wigos AS (
    SELECT
        s.nombre AS sala,
        CAST(N'Wigos' AS nvarchar(20)) AS origen,
        CONVERT(varchar(40), c.numero_cuenta) AS cuenta_wigos,
        c.titular AS nombre_apellido,
        c.documento AS documento,
        COALESCE(NULLIF(LTRIM(RTRIM(c.alias)), ''), av.alias) AS alias,
        kv.nivel AS nivel_tarjeta,
        CASE c.vip WHEN 1 THEN N'Sí' WHEN 0 THEN N'No' END AS vip,
        CONVERT(varchar(10), kv.ultima_visita, 103) AS ultima_visita
    FROM candidatos c
    INNER JOIN dbo.salas s ON s.id = c.sala_id
    OUTER APPLY (
        SELECT TOP 1 k.nivel, k.ultima_visita
        FROM dbo.kpi_clientes k
        WHERE k.cliente_id = c.id
          AND k.ultima_visita IS NOT NULL
        ORDER BY
            CASE WHEN k.anio IS NOT NULL THEN 0 ELSE 1 END,
            COALESCE(k.fecha_hasta, k.fecha_corte) DESC
    ) kv
    OUTER APPLY (
        SELECT TOP 1 ta.alias
        FROM dbo.tracking_manual_alias ta
        WHERE ta.cliente_id = c.id
        ORDER BY ta.fecha_creacion DESC, ta.id DESC
    ) av
    WHERE kv.ultima_visita IS NOT NULL
      AND (NULLIF(LTRIM(RTRIM(c.alias)), '') IS NOT NULL OR av.alias IS NOT NULL)
      AND (
          c.titular COLLATE Latin1_General_CI_AI LIKE ?
          OR COALESCE(NULLIF(LTRIM(RTRIM(c.alias)), ''), av.alias) COLLATE Latin1_General_CI_AI LIKE ?
      )
),
solo_alias AS (
    SELECT
        s.nombre AS sala,
        CAST(N'Solo alias' AS nvarchar(20)) AS origen,
        CAST(NULL AS varchar(40)) AS cuenta_wigos,
        CAST(NULL AS nvarchar(200)) AS nombre_apellido,
        ta.documento AS documento,
        ta.alias AS alias,
        CAST(NULL AS nvarchar(50)) AS nivel_tarjeta,
        CAST(NULL AS nvarchar(10)) AS vip,
        CONVERT(varchar(10), uv.ultima_visita, 103) AS ultima_visita
    FROM dbo.tracking_manual_alias ta
    INNER JOIN dbo.salas s ON s.id = ta.sala_id
    OUTER APPLY (
        SELECT MAX(r.fecha) AS ultima_visita
        FROM dbo.tracking_manual_registros r
        WHERE r.alias_id = ta.id
    ) uv
    WHERE ta.cliente_id IS NULL
      AND ta.alias COLLATE Latin1_General_CI_AI LIKE ?
      AND uv.ultima_visita IS NOT NULL
),
base AS (
    SELECT sala, origen, cuenta_wigos, nombre_apellido, documento, alias, nivel_tarjeta, vip, ultima_visita
    FROM wigos
    UNION ALL
    SELECT sala, origen, cuenta_wigos, nombre_apellido, documento, alias, nivel_tarjeta, vip, ultima_visita
    FROM solo_alias
),
ordenado AS (
    SELECT
        sala,
        origen,
        cuenta_wigos,
        nombre_apellido,
        documento,
        alias,
        nivel_tarjeta,
        vip,
        ultima_visita,
        COUNT(*) OVER () AS total_filas,
        ROW_NUMBER() OVER (
            ORDER BY
                CASE
                    WHEN NULLIF(LTRIM(RTRIM(nombre_apellido)), '') IS NOT NULL
                     AND NULLIF(LTRIM(RTRIM(cuenta_wigos)), '') IS NOT NULL THEN 0
                    ELSE 1
                END,
                sala,
                alias
        ) AS rn
    FROM base
)
SELECT
    sala,
    origen,
    cuenta_wigos,
    nombre_apellido,
    documento,
    alias,
    nivel_tarjeta,
    vip,
    ultima_visita,
    total_filas
FROM ordenado
ORDER BY rn
SQL;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, string>
     */
    private function mapear(array $row): array
    {
        $cuenta = $row['cuenta_wigos'] ?? null;
        $fecha = $row['ultima_visita'] ?? null;
        if ($fecha instanceof \DateTimeInterface) {
            $fechaTexto = $fecha->format('d/m/Y');
        } else {
            $fechaTexto = trim((string) $fecha);
        }

        return [
            'sala' => trim((string) ($row['sala'] ?? '')),
            'origen' => trim((string) ($row['origen'] ?? '')),
            'cuenta_wigos' => $cuenta === null || $cuenta === '' ? '' : (string) $cuenta,
            'nombre_apellido' => trim((string) ($row['nombre_apellido'] ?? '')),
            'documento' => trim((string) ($row['documento'] ?? '')),
            'alias' => trim((string) ($row['alias'] ?? '')),
            'nivel_tarjeta' => trim((string) ($row['nivel_tarjeta'] ?? '')),
            'vip' => trim((string) ($row['vip'] ?? '')),
            'ultima_visita' => $fechaTexto,
        ];
    }
}
