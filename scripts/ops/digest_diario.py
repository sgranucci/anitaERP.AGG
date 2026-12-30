#!/usr/bin/env python3
"""
Digest diario de ops: slow queries MariaDB + tráfico Apache + errores Laravel.

Salida (por defecto): storage/logs/ops/YYYY-MM-DD/
  - resumen.txt
  - slow-queries.txt
  - traffic-top.txt
  - laravel-errores.txt

Uso:
  python3 scripts/ops/digest_diario.py
  python3 scripts/ops/digest_diario.py --fecha 2026-12-13
  python3 scripts/ops/digest_diario.py --hoy
"""

from __future__ import annotations

import argparse
import gzip
import os
import re
import sys
from collections import Counter, defaultdict
from datetime import date, datetime, timedelta, timezone
from pathlib import Path
from typing import Iterable, Iterator, Optional, TextIO
from zoneinfo import ZoneInfo


ROOT = Path(__file__).resolve().parents[2]
TZ_ART = ZoneInfo("America/Argentina/Buenos_Aires")
DEFAULT_OUT = ROOT / "storage" / "logs" / "ops"

# Paths fijos preferidos + descubrimiento. Cron corre como root (lee /var/log y /var/lib/mysql).
SLOW_LOG_CANDIDATES = [
    Path("/var/log/mysql/mariadb-slow.log"),  # drop-in scripts/ops/habilitar-slow-log-mysql.sh
    Path("/var/lib/mysql/anitanextgen-slow.log"),  # default MySQL 8 en AGG (datadir)
]
SLOW_LOG = SLOW_LOG_CANDIDATES[0]

APACHE_LOG_DIR = Path("/var/log/apache2")
# AGG + Crown/LAN fijos; discover_apache_access_logs suma anitaerp*access*.log (Ferli, Bierzo…).
APACHE_ACCESS_KNOWN = [
    Path("/var/log/apache2/access.log"),
    Path("/var/log/apache2/anitaERP-prod-ssl-ip-access.log"),
    Path("/var/log/apache2/server1ng.local.casinosdelrio.com.ar-access.log"),
    Path("/var/log/apache2/anitaerp-lan-access.log"),
]

# combined: IP - - [14/Dec/2026:09:15:01 -0300] "GET /path?x=1 HTTP/1.1" 200 1234 ...
RE_ACCESS = re.compile(
    r'^(\S+) \S+ \S+ \[([^\]]+)\] "(\S+) ([^"]*?) HTTP/[^"]*" (\d{3})'
)
RE_ACCESS_DATE = re.compile(r"^(\d{2})/(\w{3})/(\d{4}):")
MONTHS = {
    "Jan": 1, "Feb": 2, "Mar": 3, "Apr": 4, "May": 5, "Jun": 6,
    "Jul": 7, "Aug": 8, "Sep": 9, "Oct": 10, "Nov": 11, "Dec": 12,
}

RE_SLOW_TIME = re.compile(r"^# Time:\s+(\d{6})\s+(\d{1,2}:\d{2}:\d{2})")
# MySQL 8 / MariaDB reciente: # Time: 2026-12-17T08:35:00.582346Z
RE_SLOW_TIME_ISO = re.compile(
    r"^# Time:\s+(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2}:\d{2})(?:\.\d+)?(Z)?"
)
RE_SLOW_QTIME = re.compile(
    r"^# Query_time:\s+([\d.]+)\s+Lock_time:\s+([\d.]+)\s+"
    r"Rows_sent:\s+(\d+)\s+Rows_examined:\s+(\d+)"
)
RE_SLOW_SCHEMA = re.compile(r"Schema:\s+(\S+)")

RE_LARAVEL_TS = re.compile(r"^\[(\d{4}-\d{2}-\d{2})")
# Normaliza literales para agrupar fingerprints de SQL.
RE_SQL_NUM = re.compile(r"\b\d+\b")
RE_SQL_STR = re.compile(r"'([^']|'')*'")
RE_SQL_WS = re.compile(r"\s+")


def parse_args() -> argparse.Namespace:
    p = argparse.ArgumentParser(description="Digest diario ops anitaERP")
    g = p.add_mutually_exclusive_group()
    g.add_argument("--fecha", help="YYYY-MM-DD (default: ayer)")
    g.add_argument("--hoy", action="store_true", help="Usar la fecha de hoy")
    p.add_argument(
        "--out",
        type=Path,
        default=None,
        help="Directorio base de salida (default: storage/logs/ops)",
    )
    p.add_argument(
        "--slow-log",
        type=Path,
        default=None,
        help="Ruta del slow query log (default: primer candidato legible)",
    )
    p.add_argument(
        "--access-log",
        action="append",
        type=Path,
        default=None,
        help="Access log Apache (repetible). Default: AGG + Crown/LAN + autodetect anitaerp*",
    )
    p.add_argument("--top", type=int, default=25, help="Top N items (default 25, poco disco)")
    p.add_argument(
        "--retener-dias",
        type=int,
        default=int(os.environ.get("OPS_DIGEST_RETENER_DIAS", "7")),
        help="Borrar digests más viejos que N días (default 7). 0 = no purgar.",
    )
    return p.parse_args()


def resolve_fecha(args: argparse.Namespace) -> date:
    if args.hoy:
        return date.today()
    if args.fecha:
        return datetime.strptime(args.fecha, "%Y-%m-%d").date()
    return date.today() - timedelta(days=1)


def open_text_maybe_gz(path: Path) -> TextIO:
    if str(path).endswith(".gz"):
        return gzip.open(path, "rt", encoding="utf-8", errors="replace")
    return path.open("r", encoding="utf-8", errors="replace")


def path_readable(path: Path) -> bool:
    try:
        return path.exists() and path.is_file()
    except PermissionError:
        return False


def path_openable(path: Path) -> bool:
    """Existe y se puede abrir (root en cron; sergio si hay ACL)."""
    if not path_readable(path):
        return False
    try:
        with open(path, "rb"):
            return True
    except (PermissionError, OSError):
        return False


def resolve_slow_log(explicit: Optional[Path] = None) -> Path:
    """Elige slow log: --slow-log / OPS_DIGEST_SLOW_LOG / primer candidato openable."""
    if explicit is not None:
        return explicit
    env = (os.environ.get("OPS_DIGEST_SLOW_LOG") or "").strip()
    if env:
        return Path(env)
    for cand in SLOW_LOG_CANDIDATES:
        if path_openable(cand):
            return cand
    return SLOW_LOG_CANDIDATES[0]


def discover_apache_access_logs() -> list[Path]:
    """
    Access logs del ERP en este host.

    - Candidatos AGG + Crown/LAN (si faltan, digest_access los marca).
    - Descubre `*anitaerp*access*.log` / `*anita-erp*access*.log` (Ferli, Bierzo…).
    - OPS_DIGEST_ACCESS_LOG (CSV) se antepone.
    - Solo bases `.log` (sin `.1` / `.gz`): rotated_variants suma los rotados.
    """
    found: dict[str, Path] = {}
    for p in APACHE_ACCESS_KNOWN:
        found[str(p.resolve()) if p.exists() else str(p)] = p

    try:
        if APACHE_LOG_DIR.is_dir():
            for p in APACHE_LOG_DIR.iterdir():
                if not p.is_file():
                    continue
                name_l = p.name.lower()
                if "error" in name_l or "access" not in name_l:
                    continue
                # Solo el archivo vivo (…access.log), no rotados …log.1 / …log.gz
                if not name_l.endswith(".log"):
                    continue
                if "anitaerp" not in name_l and "anita-erp" not in name_l:
                    continue
                try:
                    key = str(p.resolve())
                except OSError:
                    key = str(p)
                found[key] = p
    except PermissionError:
        pass

    env = (os.environ.get("OPS_DIGEST_ACCESS_LOG") or "").strip()
    if env:
        for part in reversed(env.split(",")):
            part = part.strip()
            if not part:
                continue
            p = Path(part)
            try:
                key = str(p.resolve()) if p.exists() else str(p)
            except OSError:
                key = str(p)
            found.pop(key, None)
            # Anteponer: reconstruir dict con env primero
            found = {key: p, **found}

    return list(found.values())


def rotated_variants(base: Path) -> list[Path]:
    """Archivo actual + rotados típicos (.1, .1.gz, -YYYYMMDD, etc.)."""
    out: list[Path] = []
    if path_readable(base):
        out.append(base)
    for suffix in (".1", ".1.gz", ".2", ".2.gz"):
        cand = Path(str(base) + suffix)
        if path_readable(cand):
            out.append(cand)
    # logrotate dateext posible
    parent = base.parent
    name = base.name
    try:
        if parent.is_dir():
            for p in sorted(parent.glob(name + "*")):
                if p not in out and path_readable(p):
                    out.append(p)
    except PermissionError:
        # Sin rx en /var/log/apache2: solo intentamos el path base (root sí puede).
        if not out:
            try:
                # Si el archivo existe pero no pudimos listar el dir, igual lo probamos.
                with open_text_maybe_gz(base):
                    out.append(base)
            except (PermissionError, OSError, FileNotFoundError):
                pass
    return out


def normalize_sql(sql: str) -> str:
    s = sql.strip().rstrip(";")
    s = RE_SQL_STR.sub("'?'", s)
    s = RE_SQL_NUM.sub("?", s)
    s = RE_SQL_WS.sub(" ", s)
    return s[:500]


def path_from_request(uri: str) -> str:
    raw = uri.split("?", 1)[0]
    # Quitar prefijo de app si viene completo
    if raw.startswith("http"):
        # raro en combined, por las dudas
        raw = "/" + raw.split("/", 3)[-1] if raw.count("/") >= 3 else raw
    return raw or "/"


def access_line_date(ts: str) -> Optional[date]:
    m = RE_ACCESS_DATE.match(ts)
    if not m:
        return None
    day, mon, year = int(m.group(1)), MONTHS.get(m.group(2), 0), int(m.group(3))
    if mon == 0:
        return None
    try:
        return date(year, mon, day)
    except ValueError:
        return None


def _empresa_instalacion() -> str:
    env = (os.environ.get("EMPRESA") or "").strip().strip('"').strip("'")
    if env:
        return env
    ruta = ROOT / ".env"
    if not ruta.is_file():
        return ""
    try:
        for linea in ruta.read_text(encoding="utf-8", errors="replace").splitlines():
            if linea.startswith("EMPRESA="):
                return linea.split("=", 1)[1].strip().strip('"').strip("'")
    except OSError:
        return ""
    return ""


def ip_es_lan(ip: str) -> bool:
    if ip in ("::1", "localhost"):
        return True
    if ip.startswith("127.") or ip.startswith("10.") or ip.startswith("192.168."):
        return True
    if ip.startswith("172."):
        partes = ip.split(".")
        if len(partes) >= 2 and partes[1].isdigit() and 16 <= int(partes[1]) <= 31:
            return True
    # Ferli: oficina por 160.132.* y POS/planta por 30.30.30.*
    if "FERLI" in _empresa_instalacion().upper():
        if ip.startswith("160.132.") or ip.startswith("30.30.30."):
            return True
    return False


def es_emision(clave: str) -> bool:
    return clave.rstrip("/").endswith("/emitir")


def digest_access(
    paths: Iterable[Path],
    target: date,
    top_n: int,
) -> tuple[str, dict]:
    by_path: Counter[str] = Counter()
    by_status: Counter[str] = Counter()
    by_ip: Counter[str] = Counter()
    by_minute: Counter[str] = Counter()
    by_500: Counter[str] = Counter()
    by_404_lan: Counter[str] = Counter()
    by_419: Counter[str] = Counter()
    by_404_ext: Counter[str] = Counter()
    total = 0
    unreadable: list[str] = []
    files_used: list[str] = []

    for base in paths:
        try:
            variants = rotated_variants(base)
        except PermissionError:
            unreadable.append(f"{base} (sin permiso en directorio)")
            continue
        if not variants:
            unreadable.append(f"{base} (no existe o sin permiso)")
            continue
        for path in variants:
            try:
                with open_text_maybe_gz(path) as fh:
                    files_used.append(str(path))
                    for line in fh:
                        m = RE_ACCESS.match(line)
                        if not m:
                            continue
                        ip, ts, method, uri, status = m.groups()
                        d = access_line_date(ts)
                        if d != target:
                            continue
                        total += 1
                        pth = path_from_request(uri)
                        by_path[pth] += 1
                        by_status[status] += 1
                        by_ip[ip] += 1
                        if status == "500":
                            by_500[f"{method} {pth}"] += 1
                        if status == "419":
                            by_419[f"{method} {pth}"] += 1
                        if status == "404":
                            clave_404 = f"{method} {pth}"
                            if ip_es_lan(ip):
                                by_404_lan[clave_404] += 1
                            else:
                                by_404_ext[clave_404] += 1
                        # minuto para pico RPS aproximado
                        # ts: 14/Dec/2026:09:15:01 -0300
                        try:
                            minute = ts[12:18]  # HH:MM:
                            by_minute[minute.rstrip(":")] += 1
                        except Exception:
                            pass
            except PermissionError:
                unreadable.append(f"{path} (sin permiso)")
            except OSError as e:
                unreadable.append(f"{path} ({e})")

    peak_minute, peak_count = ("—", 0)
    if by_minute:
        peak_minute, peak_count = by_minute.most_common(1)[0]
        # RPS approx = count/60
    top_500 = by_500.most_common(min(15, top_n))
    # Emisiones primero: un 419 ahí es un comprobante que no salió en ese intento.
    top_419 = sorted(
        by_419.items(), key=lambda kv: (not es_emision(kv[0]), -kv[1], kv[0])
    )[: min(15, top_n)]
    n_419_emision = sum(n for key, n in by_419.items() if es_emision(key))
    n_404_lan = sum(by_404_lan.values())
    n_404_ext = sum(by_404_ext.values())
    top_404_lan = by_404_lan.most_common(min(15, top_n))
    lines = [
        f"Fecha: {target.isoformat()}",
        f"Total requests: {total}",
        f"Pico aproximado: {peak_count} req en el minuto {peak_minute} "
        f"(~{peak_count / 60:.1f} rps)",
        "",
        "Por status HTTP:",
    ]
    for st, n in by_status.most_common():
        lines.append(f"  {st}: {n}")
    if top_500:
        lines.append("")
        lines.append(f"HTTP 500 — top {len(top_500)} (método + path sin query):")
        for key, n in top_500:
            lines.append(f"  {n:7d}  {key}")
    if top_419:
        lines.append("")
        lines.append(
            f"HTTP 419 (token vencido): {sum(by_419.values())}, "
            f"en emisiones {n_419_emision}"
        )
        for key, n in top_419:
            lines.append(f"  {n:7d}  {key}")
    if n_404_lan or n_404_ext:
        lines.append("")
        lines.append(
            f"HTTP 404: LAN {n_404_lan} (app) / externos {n_404_ext} (scanners u orígenes fuera de LAN)"
        )
        if top_404_lan:
            lines.append(f"HTTP 404 LAN — top {len(top_404_lan)} (método + path sin query):")
            for key, n in top_404_lan:
                lines.append(f"  {n:7d}  {key}")
    lines.append("")
    lines.append(f"Top {top_n} URLs (sin query string):")
    for pth, n in by_path.most_common(top_n):
        lines.append(f"  {n:7d}  {pth}")
    lines.append("")
    lines.append(f"Top {min(15, top_n)} IPs:")
    for ip, n in by_ip.most_common(min(15, top_n)):
        lines.append(f"  {n:7d}  {ip}")
    if files_used:
        lines.append("")
        lines.append("Archivos leídos:")
        for f in files_used:
            lines.append(f"  - {f}")
    if unreadable:
        lines.append("")
        lines.append("No legibles:")
        for u in unreadable:
            lines.append(f"  - {u}")

    meta = {
        "total": total,
        "status_500": by_status.get("500", 0),
        "status_404": by_status.get("404", 0),
        "status_419": by_status.get("419", 0),
        "status_419_emision": n_419_emision,
        "top_419": top_419,
        "status_404_lan": n_404_lan,
        "status_404_ext": n_404_ext,
        "peak_minute": peak_minute,
        "peak_count": peak_count,
        "top_paths": by_path.most_common(10),
        "top_500": top_500,
        "top_404_lan": top_404_lan,
    }
    return "\n".join(lines) + "\n", meta


def parse_slow_time(yymmdd: str, hhmmss: str) -> Optional[datetime]:
    try:
        yy, mm, dd = int(yymmdd[0:2]), int(yymmdd[2:4]), int(yymmdd[4:6])
        year = 2000 + yy
        h, mi, s = [int(x) for x in hhmmss.split(":")]
        return datetime(year, mm, dd, h, mi, s)
    except (ValueError, IndexError):
        return None


def parse_slow_time_line(line: str) -> Optional[datetime]:
    """Acepta el formato clásico (# Time: 261217 8:35:00) y el ISO de MySQL 8."""
    m_iso = RE_SLOW_TIME_ISO.match(line)
    if m_iso:
        try:
            dt = datetime.strptime(
                f"{m_iso.group(1)} {m_iso.group(2)}",
                "%Y-%m-%d %H:%M:%S",
            )
        except ValueError:
            return None
        if m_iso.group(3) == "Z":
            # El log viene en UTC; el digest corta por día local del servidor.
            dt = dt.replace(tzinfo=timezone.utc).astimezone().replace(tzinfo=None)
        return dt
    m_old = RE_SLOW_TIME.match(line)
    if m_old:
        return parse_slow_time(m_old.group(1), m_old.group(2))
    return None


RE_MYSQLDUMP_SQL = re.compile(
    r"^\s*SELECT\s+/\*!\d+\s+SQL_NO_CACHE\s*\*/", re.IGNORECASE
)


def is_mysqldump_sql(sql: str) -> bool:
    return bool(RE_MYSQLDUMP_SQL.match(sql))


# La app lee audits por morph class exacto. LIKE '%Modelo%' es diagnóstico de
# consola (tinker / php -r / mysql) y escanea la tabla entera.
# Laravel cita las columnas: `auditable_type` like '?'
RE_AUDITS_TYPE_LIKE = re.compile(r"`?auditable_type`?\s+like\s+", re.IGNORECASE)


def is_console_sql(sql: str) -> bool:
    compact = sql.lower()
    return "audits" in compact and bool(RE_AUDITS_TYPE_LIKE.search(sql))


def digest_slow(path: Path, target: date, top_n: int) -> tuple[str, dict]:
    try:
        files = rotated_variants(path)
    except PermissionError:
        return (
            f"Sin permiso para acceder a {path}. Correr como root o dar ACL a sergio.\n",
            {"count": 0, "top": []},
        )
    if not files:
        try:
            exists = path.exists()
        except PermissionError:
            return (
                f"Sin permiso para acceder a {path}. Correr como root o dar ACL a sergio.\n",
                {"count": 0, "top": []},
            )
        if not exists:
            return f"Slow log no existe: {path}\n", {"count": 0, "top": []}
        return (
            f"Sin permiso para leer {path}. Correr como root o dar ACL a sergio.\n",
            {"count": 0, "top": []},
        )

    # fingerprint -> stats (separando app vs mysqldump)
    stats: dict[str, dict] = defaultdict(
        lambda: {"count": 0, "time_sum": 0.0, "time_max": 0.0, "rows_max": 0, "sample": ""}
    )
    dump_stats: dict[str, dict] = defaultdict(
        lambda: {"count": 0, "time_sum": 0.0, "time_max": 0.0, "rows_max": 0, "sample": ""}
    )
    console_stats: dict[str, dict] = defaultdict(
        lambda: {"count": 0, "time_sum": 0.0, "time_max": 0.0, "rows_max": 0, "sample": ""}
    )
    total_app = 0
    total_dump = 0
    total_console = 0
    dump_time_sum = 0.0
    console_time_sum = 0.0
    files_read: list[str] = []

    def consume(fh: TextIO) -> None:
        nonlocal total_app, total_dump, total_console, dump_time_sum, console_time_sum
        current_dt: Optional[datetime] = None
        current_qtime = 0.0
        current_rows = 0
        current_schema = ""
        collecting = False
        sql_buf: list[str] = []

        def flush() -> None:
            nonlocal total_app, total_dump, total_console, dump_time_sum, console_time_sum
            if not sql_buf or current_dt is None:
                return
            if current_dt.date() != target:
                return
            sql = " ".join(sql_buf).strip()
            if not sql or sql.upper().startswith("SET TIMESTAMP"):
                # a veces la línea SET queda suelta
                sql = "\n".join(
                    x for x in sql_buf if not x.upper().startswith("SET TIMESTAMP")
                ).strip()
            if not sql:
                return
            fp = normalize_sql(sql)
            if is_mysqldump_sql(sql):
                total_dump += 1
                dump_time_sum += current_qtime
                st = dump_stats[fp]
            elif is_console_sql(sql):
                total_console += 1
                console_time_sum += current_qtime
                st = console_stats[fp]
            else:
                total_app += 1
                st = stats[fp]
            st["count"] += 1
            st["time_sum"] += current_qtime
            st["time_max"] = max(st["time_max"], current_qtime)
            st["rows_max"] = max(st["rows_max"], current_rows)
            if not st["sample"]:
                st["sample"] = sql[:800]
                if current_schema:
                    st["schema"] = current_schema

        for line in fh:
            line = line.rstrip("\n")
            parsed_dt = parse_slow_time_line(line)
            if parsed_dt is not None or line.startswith("# Time:"):
                flush()
                sql_buf = []
                collecting = False
                current_dt = parsed_dt
                continue
            m_q = RE_SLOW_QTIME.match(line)
            if m_q:
                current_qtime = float(m_q.group(1))
                current_rows = int(m_q.group(4))
                continue
            if line.startswith("#"):
                m_s = RE_SLOW_SCHEMA.search(line)
                if m_s:
                    current_schema = m_s.group(1)
                continue
            if line.upper().startswith("SET TIMESTAMP"):
                collecting = True
                sql_buf = []
                continue
            if collecting:
                if line.startswith("#"):
                    flush()
                    sql_buf = []
                    collecting = False
                else:
                    sql_buf.append(line)
        flush()

    for slow_file in files:
        try:
            with open_text_maybe_gz(slow_file) as fh:
                files_read.append(str(slow_file))
                consume(fh)
        except PermissionError:
            continue
        except OSError:
            continue

    if not files_read:
        return (
            f"Sin permiso para leer {path}. Correr como root o dar ACL a sergio.\n",
            {"count": 0, "top": []},
        )

    ranked = sorted(
        stats.items(),
        key=lambda kv: (kv[1]["time_sum"], kv[1]["count"]),
        reverse=True,
    )
    dump_ranked = sorted(
        dump_stats.items(),
        key=lambda kv: (kv[1]["time_sum"], kv[1]["count"]),
        reverse=True,
    )
    console_ranked = sorted(
        console_stats.items(),
        key=lambda kv: (kv[1]["time_sum"], kv[1]["count"]),
        reverse=True,
    )
    total = total_app + total_dump + total_console

    lines = [
        f"Fecha: {target.isoformat()}",
        f"Slow log: {path}",
        "Archivos: " + (", ".join(files_read) if files_read else str(path)),
        (
            f"Consultas > long_query_time en el día: {total_app} app / "
            f"{total_dump} mysqldump / {total_console} consola (total {total})"
        ),
        f"Fingerprints distintos (app): {len(stats)}",
        "",
        f"Top {top_n} app por tiempo total (count × avg):",
        "",
    ]
    top_meta = []
    for i, (fp, st) in enumerate(ranked[:top_n], 1):
        avg = st["time_sum"] / st["count"] if st["count"] else 0
        lines.append(
            f"#{i}  count={st['count']}  sum={st['time_sum']:.2f}s  "
            f"avg={avg:.2f}s  max={st['time_max']:.2f}s  "
            f"rows_exam_max={st['rows_max']}"
        )
        lines.append(f"    {fp}")
        lines.append(f"    sample: {st['sample'][:240]}")
        lines.append("")
        top_meta.append(
            {
                "count": st["count"],
                "sum": round(st["time_sum"], 2),
                "max": round(st["time_max"], 2),
                "fp": fp[:200],
            }
        )

    if total_app == 0:
        lines.append("(sin consultas lentas de la app ese día, o el log no cubre la fecha)")

    if total_dump > 0:
        lines.extend(
            [
                "",
                f"Backup (mysqldump / SQL_NO_CACHE): {total_dump} consultas, {dump_time_sum:.2f}s totales",
                "",
            ]
        )
        for i, (fp, st) in enumerate(dump_ranked[:top_n], 1):
            avg = st["time_sum"] / st["count"] if st["count"] else 0
            lines.append(
                f"#{i}  count={st['count']}  sum={st['time_sum']:.2f}s  "
                f"avg={avg:.2f}s  max={st['time_max']:.2f}s  "
                f"rows_exam_max={st['rows_max']}"
            )
            lines.append(f"    {fp}")
            lines.append("")

    if total_console > 0:
        lines.extend(
            [
                "",
                (
                    "Consola (audits con auditable_type LIKE; tinker / php -r / mysql): "
                    f"{total_console} consultas, {console_time_sum:.2f}s totales — no cuentan en el total app"
                ),
                "",
            ]
        )
        for i, (fp, st) in enumerate(console_ranked[:top_n], 1):
            avg = st["time_sum"] / st["count"] if st["count"] else 0
            lines.append(
                f"#{i}  count={st['count']}  sum={st['time_sum']:.2f}s  "
                f"avg={avg:.2f}s  max={st['time_max']:.2f}s  "
                f"rows_exam_max={st['rows_max']}"
            )
            lines.append(f"    {fp}")
            lines.append("")

    return "\n".join(lines) + "\n", {
        "count": total_app,
        "dump_count": total_dump,
        "dump_sum": round(dump_time_sum, 2),
        "console_count": total_console,
        "console_sum": round(console_time_sum, 2),
        "top": top_meta,
    }


def _es_traza_tinker(texto: str) -> bool:
    """Tinker / php -r / artisan de diagnóstico: la marca va en el stack."""
    if (
        "Command line code" in texto
        or "eval()'d code" in texto
        or "Standard input code" in texto
    ):
        return True
    # php artisan test (typo) u otro comando inexistente: no es tráfico HTTP.
    if "CommandNotFoundException" in texto and "/artisan" in texto:
        return True
    # php -r que agota memoria: FatalError deja el stack en {main}.
    if (
        "Allowed memory size" in texto
        and "FatalError" in texto
        and "#0 {main}" in texto
        and "Illuminate\\Foundation\\Http" not in texto
        and "public/index.php" not in texto
    ):
        return True
    return False


def _eventos_laravel(log_path: Path) -> Iterator[tuple[str, str, str]]:
    """Agrupa cada evento warning+ con su stack (hasta el próximo encabezado)."""
    re_line = re.compile(
        r"^\[(\d{4}-\d{2}-\d{2})[^\]]*\]\s+\w+\.(\w+):\s*(.{0,160})"
    )
    fecha = ""
    level = ""
    cuerpo: list[str] = []

    def flush() -> Iterator[tuple[str, str, str]]:
        if fecha:
            yield fecha, level, "".join(cuerpo)

    with log_path.open("r", encoding="utf-8", errors="replace") as fh:
        for line in fh:
            m = re_line.match(line)
            if m:
                yield from flush()
                fecha = m.group(1)
                level = m.group(2).lower()
                cuerpo = [line]
                continue
            if cuerpo:
                cuerpo.append(line)
        yield from flush()


def digest_laravel(target: date, top_n: int) -> tuple[str, dict]:
    log_path = ROOT / "storage" / "logs" / f"laravel-{target.isoformat()}.log"
    if not log_path.exists():
        return f"No hay {log_path.name}\n", {"count": 0, "top": []}

    levels = Counter()
    messages: Counter[str] = Counter()
    total = 0
    re_msg = re.compile(
        r"^\[\d{4}-\d{2}-\d{2}[^\]]*\]\s+\w+\.\w+:\s*(.{0,160})"
    )

    try:
        for fecha, level, cuerpo in _eventos_laravel(log_path):
            if fecha != target.isoformat():
                continue
            if level not in ("error", "critical", "alert", "emergency", "warning"):
                continue
            if _es_traza_tinker(cuerpo):
                continue
            m = re_msg.match(cuerpo)
            msg = m.group(1).strip() if m else cuerpo.splitlines()[0][:160]
            total += 1
            levels[level] += 1
            msg_fp = RE_SQL_NUM.sub("N", msg)
            msg_fp = re.sub(r"[0-9a-f]{8,}", "H", msg_fp, flags=re.I)
            messages[f"{level}: {msg_fp}"] += 1
    except PermissionError:
        return f"Sin permiso para leer {log_path}\n", {"count": 0, "top": []}

    lines = [
        f"Fecha: {target.isoformat()}",
        f"Archivo: {log_path}",
        f"Eventos warning+: {total}",
        "",
        "Por nivel:",
    ]
    for lv, n in levels.most_common():
        lines.append(f"  {lv}: {n}")
    lines.append("")
    lines.append(f"Top {top_n} mensajes:")
    for msg, n in messages.most_common(top_n):
        lines.append(f"  {n:5d}  {msg}")

    return "\n".join(lines) + "\n", {"count": total, "top": messages.most_common(10)}


def write_file(path: Path, content: str) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(content, encoding="utf-8")
    try:
        os.chmod(path, 0o664)
    except OSError:
        pass


def purgar_viejos(out_base: Path, retener_dias: int, conservar: date) -> list[str]:
    """Borra carpetas YYYY-MM-DD más viejas que retener_dias. Devuelve rutas borradas."""
    if retener_dias <= 0:
        return []
    corte = date.today() - timedelta(days=retener_dias)
    borrados: list[str] = []
    if not out_base.is_dir():
        return borrados
    for child in out_base.iterdir():
        if not child.is_dir():
            continue
        if child.name == "latest":
            continue
        try:
            d = datetime.strptime(child.name, "%Y-%m-%d").date()
        except ValueError:
            continue
        if d < corte and d != conservar:
            try:
                for f in child.iterdir():
                    f.unlink(missing_ok=True)
                child.rmdir()
                borrados.append(str(child))
            except OSError:
                pass
    # cron.log: no dejar crecer (máx ~200 KiB)
    cron_log = out_base / "cron.log"
    try:
        if cron_log.is_file() and cron_log.stat().st_size > 200_000:
            data = cron_log.read_bytes()[-120_000:]
            cron_log.write_bytes(data)
    except OSError:
        pass
    return borrados


def main() -> int:
    args = parse_args()
    target = resolve_fecha(args)
    out_base = args.out or DEFAULT_OUT
    out_dir = out_base / target.isoformat()
    out_dir.mkdir(parents=True, exist_ok=True)
    try:
        os.chmod(out_base, 0o775)
        os.chmod(out_dir, 0o775)
    except OSError:
        pass

    access_logs = args.access_log or discover_apache_access_logs()
    slow_log = resolve_slow_log(args.slow_log)
    traffic_txt, traffic_meta = digest_access(access_logs, target, args.top)
    slow_txt, slow_meta = digest_slow(slow_log, target, args.top)
    laravel_txt, laravel_meta = digest_laravel(target, args.top)

    # Textos acotados: top corto + sin samples enormes → poco disco.
    write_file(out_dir / "traffic-top.txt", traffic_txt)
    write_file(out_dir / "slow-queries.txt", slow_txt)
    write_file(out_dir / "laravel-errores.txt", laravel_txt)

    resumen = [
        f"anitaERP ops digest — {target.isoformat()}",
        f"Generado: {datetime.now(TZ_ART).strftime('%Y-%m-%d %H:%M:%S')} ART",
        f"Host / proyecto: {ROOT}",
        "",
        "== Tráfico ==",
        f"  Requests: {traffic_meta.get('total', 0)}",
        f"  HTTP 500: {traffic_meta.get('status_500', 0)}",
        f"  HTTP 404: {traffic_meta.get('status_404', 0)} "
        f"(LAN {traffic_meta.get('status_404_lan', 0)} / externos {traffic_meta.get('status_404_ext', 0)})",
        f"  Pico: {traffic_meta.get('peak_count', 0)} req/min "
        f"({traffic_meta.get('peak_minute', '—')})",
    ]
    for key, n in traffic_meta.get("top_500", [])[:8]:
        resumen.append(f"    {n:4d}  {key}")
    if traffic_meta.get("status_419", 0):
        resumen.append(
            f"  HTTP 419 (token vencido): {traffic_meta['status_419']}, "
            f"en emisiones {traffic_meta.get('status_419_emision', 0)}"
        )
        for key, n in traffic_meta.get("top_419", [])[:5]:
            resumen.append(f"    {n:4d}  {key}")
    top_404_lan = traffic_meta.get("top_404_lan") or []
    if top_404_lan:
        resumen.append("  HTTP 404 LAN:")
        for key, n in top_404_lan[:8]:
            resumen.append(f"    {n:4d}  {key}")
    dump_count = slow_meta.get("dump_count", 0)
    console_count = slow_meta.get("console_count", 0)
    extra = []
    if dump_count:
        extra.append(f"{dump_count} mysqldump, {slow_meta.get('dump_sum', 0)}s")
    if console_count:
        extra.append(f"{console_count} consola, {slow_meta.get('console_sum', 0)}s")
    dump_suffix = f" (+ {'; '.join(extra)})" if extra else ""
    resumen.extend(
        [
            "",
            "== Slow queries (>1s) ==",
            f"  Log: {slow_log}",
            f"  Total: {slow_meta.get('count', 0)}{dump_suffix}",
        ]
    )
    for i, row in enumerate(slow_meta.get("top", [])[:5], 1):
        resumen.append(
            f"  #{i} count={row['count']} sum={row['sum']}s max={row['max']}s"
        )
        resumen.append(f"      {row['fp'][:160]}")
    resumen.extend(
        [
            "",
            "== Laravel warning+ ==",
            f"  Total: {laravel_meta.get('count', 0)}",
        ]
    )
    for msg, n in laravel_meta.get("top", [])[:5]:
        resumen.append(f"  {n:4d}  {msg[:140]}")
    resumen.extend(
        [
            "",
            "Archivos:",
            f"  {out_dir / 'resumen.txt'}",
            f"  {out_dir / 'slow-queries.txt'}",
            f"  {out_dir / 'traffic-top.txt'}",
            f"  {out_dir / 'laravel-errores.txt'}",
            "",
            "Prompt Cursor: docs/ops/digest-diario.md",
        ]
    )
    resumen_txt = "\n".join(resumen) + "\n"
    write_file(out_dir / "resumen.txt", resumen_txt)

    # También un symlink/copia "latest" para el prompt fijo
    latest = out_base / "latest"
    try:
        if latest.is_symlink() or latest.exists():
            if latest.is_symlink() or latest.is_file():
                latest.unlink()
            elif latest.is_dir() and not any(latest.iterdir()):
                latest.rmdir()
        if not latest.exists():
            latest.symlink_to(out_dir.name, target_is_directory=True)
    except OSError:
        # fallback: copiar resumen
        write_file(out_base / "latest-resumen.txt", resumen_txt)

    borrados = purgar_viejos(out_base, args.retener_dias, target)
    if borrados:
        sys.stdout.write(
            f"Purga: {len(borrados)} día(s) >{args.retener_dias}d eliminados\n"
        )

    sys.stdout.write(resumen_txt)
    return 0


if __name__ == "__main__":
    sys.exit(main())
