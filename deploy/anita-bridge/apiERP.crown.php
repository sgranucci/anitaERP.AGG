<?php
/**
 * Bridge HTTP Informix Crown (ac-server1).
 * Sin IFXConnection: ejecuta via sql(1) + UNLOAD (Debian etch / Informix SE).
 * PHP 5.2: sin [], sin ??, sin random_bytes, sin closures.
 *
 * 2026-12-04: limpieza garantizada de cmd_sql.* (incidente disco /usr2 lleno).
 * - register_shutdown_function borra .sql/.csv/.ret aunque PHP muera por memoria/tiempo
 * - stream JSON fila a fila (no acumula $dataArr): listados largos OK
 * - barre restos viejos de procesos matados (OOM/SIGKILL)
 */
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf8');

ini_set('memory_limit', '512M');
ini_set('display_errors', '0');

$data = json_decode(file_get_contents('php://input'), true);
if (! is_array($data) || empty($data['acc'])) {
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(array('Error' => 'Bridge: payload JSON inválido o sin acc'));
	exit;
}

if (array_key_exists('path_sistema', $data) && trim((string) $data['path_sistema']) !== '') {
	$path_sistema = rtrim((string) $data['path_sistema'], '/');
} elseif (! empty($data['IFX_DB_PATH'])) {
	$path_sistema = dirname(rtrim((string) $data['IFX_DB_PATH'], '/'));
} else {
	$path_sistema = '/usr2/casino';
}

$sistema = (array_key_exists('sistema', $data) && trim((string) $data['sistema']) !== '')
	? trim((string) $data['sistema'])
	: 'ventas';
$dir_trabajo = $path_sistema.'/'.$sistema;

// Nombre único por request (fopen 'x'): evita colisiones entre requests concurrentes.
$_nombre_file = null;
$fp1 = false;
for ($i = 0; $i < 5 && $_nombre_file === null; $i++) {
	$ts = str_replace('.', '', sprintf('%.6F', microtime(true))).'_'.getmypid().'_'.mt_rand(100000, 999999);
	$candidato = $dir_trabajo.'/cmd_sql.'.$ts.'.sql';
	$fpTry = @fopen($candidato, 'x');
	if ($fpTry !== false) {
		$_nombre_file = $candidato;
		$fp1 = $fpTry;
	}
}
if ($_nombre_file === null) {
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(array('Error' => 'Bridge: no se pudo crear el archivo SQL en '.$dir_trabajo.' (disco lleno o permisos)'));
	exit;
}
$_nombre_ret = substr($_nombre_file, 0, -4).'-'.$data['acc'].'.csv';
$_nombre_retorno = $_nombre_file.'.ret';

// Borra los temporales de este request pase lo que pase (error fatal, corte del cliente).
$GLOBALS['_bridge_temporales'] = array($_nombre_file, $_nombre_ret, $_nombre_retorno);
register_shutdown_function('bridge_borrar_temporales');
ignore_user_abort(true);

function bridge_borrar_temporales()
{
	if (empty($GLOBALS['_bridge_temporales']) || ! is_array($GLOBALS['_bridge_temporales'])) {
		return;
	}
	foreach ($GLOBALS['_bridge_temporales'] as $f) {
		if (is_string($f) && $f !== '' && is_file($f)) {
			@unlink($f);
		}
	}
}

// Restos de procesos matados (OOM/SIGKILL no corre shutdown): 1 de cada 50 requests
// barre cmd_sql.* con más de 1 hora.
if (mt_rand(1, 50) === 1) {
	$dh = @opendir($dir_trabajo);
	if ($dh !== false) {
		$limite = time() - 3600;
		while (($nom = readdir($dh)) !== false) {
			if (strpos($nom, 'cmd_sql.') !== 0) {
				continue;
			}
			$full = $dir_trabajo.'/'.$nom;
			$mt = @filemtime($full);
			if ($mt !== false && $mt < $limite) {
				@unlink($full);
			}
		}
		closedir($dh);
	}
}

if (array_key_exists('DB_NAME', $data)) {
	if (! empty($data['IFX_DB_PATH'])) {
		putenv('DBPATH='.$data['IFX_DB_PATH']);
	}
	if (! empty($data['IFX_SERVER'])) {
		putenv('INFORMIXSERVER='.$data['IFX_SERVER']);
	}
}

$data['where'] = (array_key_exists('where', $data) ? $data['where'] : '');
$data['campos'] = (array_key_exists('campos', $data) ? $data['campos'] : '');
$data['tabla'] = (array_key_exists('tabla', $data) ? $data['tabla'] : '');
$data['whereArmado'] = (array_key_exists('whereArmado', $data) ? $data['whereArmado'] : '');
$data['valores'] = (array_key_exists('valores', $data) ? $data['valores'] : '');

$orderByRaw = array_key_exists('orderBy', $data) ? trim((string) $data['orderBy']) : '';
if ($orderByRaw !== '' && stripos($orderByRaw, 'ORDER BY') === 0) {
	$data['orderBy'] = ' '.$orderByRaw;
} elseif ($orderByRaw !== '') {
	$data['orderBy'] = ' ORDER BY '.$orderByRaw;
} else {
	$data['orderBy'] = '';
}

$groupByRaw = array_key_exists('groupBy', $data) ? trim((string) $data['groupBy']) : '';
if ($groupByRaw !== '' && stripos($groupByRaw, 'GROUP BY') === 0) {
	$data['groupBy'] = ' '.$groupByRaw;
} elseif ($groupByRaw !== '') {
	$data['groupBy'] = ' GROUP BY '.$groupByRaw;
} else {
	$data['groupBy'] = '';
}

// Defensa: UPDATE/DELETE sin WHERE de clave.
$acc_safe = strtolower(trim($data['acc']));
if (($acc_safe == 'update' || $acc_safe == 'delete')
	&& empty($data['permitir_escritura_masiva'])) {
	$where_safe = trim($data['whereArmado']);
	$tabla_safe = strtolower(trim($data['tabla']));
	$err_where = '';
	if ($where_safe === '') {
		$err_where = 'UPDATE/DELETE Anita sin whereArmado: prohibido';
	} elseif (! preg_match('/\bwhere\b/i', $where_safe)) {
		$err_where = 'UPDATE/DELETE Anita: whereArmado debe incluir WHERE';
	} else {
		$sin_triv = preg_replace('/\bwhere\s+1\s*=\s*1\s*(and\s+)?/i', 'WHERE ', $where_safe);
		$sin_triv = trim($sin_triv);
		if ($sin_triv === '' || preg_match('/^\s*where\s*$/i', $sin_triv)) {
			$err_where = 'UPDATE/DELETE Anita: whereArmado solo WHERE 1=1';
		} elseif (! preg_match('/\b[a-z_][a-z0-9_]*\s*=\s*(\'[^\']*\'|\d+)/i', $sin_triv)) {
			$err_where = 'UPDATE/DELETE Anita: whereArmado sin predicado col=valor';
		}
	}
	$tablas_pk = array('venta','vengrav','vencae','venibr','comprob','compaux','climov','stkmov','subdiario','subhist');
	if ($err_where === '' && in_array($tabla_safe, $tablas_pk)) {
		$ok_pk = preg_match('/\b\w*_tipo\s*=/i', $where_safe)
			&& preg_match('/\b\w*_letra\s*=/i', $where_safe)
			&& preg_match('/\b\w*_sucursal\s*=/i', $where_safe)
			&& preg_match('/\b\w*_(nro|nro_fact)\s*=/i', $where_safe);
		if (! $ok_pk) {
			$err_where = 'UPDATE/DELETE Anita en '.$tabla_safe.': falta tipo+letra+sucursal+nro';
		}
	}
	if ($err_where !== '') {
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(array('Error' => $err_where));
		exit;
	}
}

switch ($data['acc']) {
	case 'list':
		// Informix SE de Crown: UNLOAD sin comillas ni DELIMITER (pipe por defecto).
		$sql = 'UNLOAD TO '.$_nombre_ret.' SELECT '.$data['campos'].' FROM '.$data['tabla'].' '.$data['whereArmado'].' '.$data['groupBy'].' '.$data['orderBy'];
		break;
	case 'insert':
		$sql = 'INSERT INTO '.$data['tabla'].' ('.$data['campos'].') VALUES ('.$data['valores'].')';
		break;
	case 'insertBatch':
		$tabla_batch = trim((string) $data['tabla']);
		$filas_batch = (array_key_exists('filas', $data) && is_array($data['filas'])) ? $data['filas'] : array();
		$err_batch = '';
		if ($tabla_batch === '' || ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $tabla_batch)) {
			$err_batch = 'insertBatch: tabla inválida';
		} elseif (count($filas_batch) < 1) {
			$err_batch = 'insertBatch: sin filas';
		} elseif (count($filas_batch) > 80) {
			$err_batch = 'insertBatch: máximo 80 filas';
		}
		if ($err_batch !== '') {
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode(array('Error' => $err_batch));
			exit;
		}
		$sql = '';
		foreach ($filas_batch as $valores_fila) {
			$sql .= 'INSERT INTO '.$tabla_batch.' ('.$data['campos'].') VALUES ('.$valores_fila.");\n";
		}
		break;
	case 'update':
		$sql = 'UPDATE '.$data['tabla'].' SET '.$data['valores'].' '.$data['whereArmado'];
		break;
	case 'delete':
		$sql = 'DELETE FROM '.$data['tabla'].' '.$data['whereArmado'];
		break;
	case 'customSql':
		$sql = 'UNLOAD TO '.$_nombre_ret.' '.$data['customSql'];
		break;
	default:
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(array('Error' => 'acc desconocido'));
		exit;
}

$escrito = fwrite($fp1, $sql);
fclose($fp1);
if ($escrito === false || $escrito < strlen($sql)) {
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(array('Error' => 'Bridge: no se pudo escribir el SQL completo (disco lleno)'));
	exit;
}

$ifxServer = (! empty($data['IFX_SERVER']) ? trim($data['IFX_SERVER']) : 'acncadmin');
$_cmdd = 'export LD_ASSUME_KERNEL=2.4.19;'
	.'export INFORMIXDIR=/home/informix;'
	.'export PATH=/home/informix/bin:$PATH;'
	.'export LD_LIBRARY_PATH=/home/informix/lib:/home/informix/lib/esql:/home/informix_esql/lib;'
	.'export INFORMIXSERVER='.$ifxServer.';'
	.'cd '.$dir_trabajo.';';

$_cmd = $_cmdd.'sql '.$sistema.' '.$_nombre_file.' 2>&1';
$arr = shell_exec($_cmd);

if ($data['acc'] == 'list' || $data['acc'] == 'customSql') {
	if (! is_readable($_nombre_ret)) {
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(array(
			'Error' => 'UNLOAD no generó el archivo CSV (revisar permisos, ruta o SQL Informix).',
			'csv_esperado' => $_nombre_ret,
			'sql_file' => $_nombre_file,
			'informix_server' => $ifxServer,
			'informix_output' => trim((string) $arr),
		));
		exit;
	}

	$archivo = fopen($_nombre_ret, 'r');
	if ($archivo === false) {
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(array('Error' => 'Bridge: no se pudo abrir el CSV'));
		exit;
	}

	// Stream JSON fila a fila: listados largos sin acumular $dataArr.
	$camposArr = explode(',', (string) $data['campos']);
	header('Content-Type: application/json; charset=utf-8');
	echo '[';
	$primero = true;
	while ($linea = fgets($archivo)) {
		$linea = preg_replace('/[\x00-\x1F\x7F-\xFF]/', '#', $linea);
		$registroAssoc = array();
		$lineaArr = explode('|', $linea);
		foreach ($camposArr as $key => $value) {
			$nombreAux = explode(' as ', $value);
			if (count($nombreAux) == 2) {
				$value = $nombreAux[1];
			} else {
				$nombreAux = explode(' AS ', $value);
				if (count($nombreAux) == 2) {
					$value = $nombreAux[1];
				}
			}
			$registroAssoc[trim($value)] = isset($lineaArr[$key]) ? $lineaArr[$key] : null;
		}
		if (! $primero) {
			echo ',';
		}
		$primero = false;
		echo json_encode($registroAssoc);
	}
	fclose($archivo);
	echo ']';
} else {
	$hayErrorRet = false;
	if (is_readable($_nombre_retorno)) {
		$hayErrorRet = filesize($_nombre_retorno) > 0;
	}
	header('Content-Type: text/plain; charset=utf-8');
	if ($hayErrorRet) {
		echo 'Error';
	} else {
		echo trim((string) $arr);
	}
}
