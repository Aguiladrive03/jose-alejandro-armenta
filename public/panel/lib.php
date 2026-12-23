<?php
/**
 * Librería del panel ARM.
 * Se incluye desde index.php; no debe servirse por web.
 */

/* ---------------------------------------------------------------- básicos */

function h($s) {
	return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function ensure_dir($p) {
	if (!is_dir($p)) @mkdir($p, 0775, true);
	return is_dir($p);
}

function panel_headers() {
	header('X-Frame-Options: DENY');
	header('X-Content-Type-Options: nosniff');
	header('Referrer-Policy: no-referrer');
	header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
	header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
	header('Pragma: no-cache');
	header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; media-src 'self' blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
}

function json_error() {
	switch (json_last_error()) {
		case JSON_ERROR_NONE: return 'sin error';
		case JSON_ERROR_DEPTH: return 'profundidad excedida';
		case JSON_ERROR_STATE_MISMATCH: return 'estado inconsistente';
		case JSON_ERROR_CTRL_CHAR: return 'carácter de control';
		case JSON_ERROR_SYNTAX: return 'sintaxis inválida';
		case JSON_ERROR_UTF8: return 'UTF-8 inválido';
		default: return 'error ' . json_last_error();
	}
}

function read_json($file, $fallback) {
	if (!is_file($file)) return $fallback;
	$raw = @file_get_contents($file);
	if ($raw === false || trim($raw) === '') return $fallback;
	$data = json_decode($raw, true);
	return $data === null ? $fallback : $data;
}

function read_json_raw($file) {
	if (!is_file($file)) return null;
	$raw = @file_get_contents($file);
	if ($raw === false) return null;
	$data = json_decode($raw, true);
	return $data;
}

/* --------------------------------------------------------------- seguridad */

function client_ip() {
	return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function ensure_protection_files() {
	$deny = "Options -Indexes\n\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n";
	foreach ([BACKUP_DIR, SECURITY_DIR] as $dir) {
		if (ensure_dir($dir)) {
			$f = $dir . '/.htaccess';
			if (!is_file($f)) @file_put_contents($f, $deny, LOCK_EX);
		}
	}
	if (ensure_dir(UPLOAD_DIR)) {
		$f = UPLOAD_DIR . '/.htaccess';
		if (!is_file($f)) {
			@file_put_contents($f, "Options -Indexes\n\n<FilesMatch \"\\.(php|phtml|phar|pl|py|cgi|sh|asp|aspx|jsp)$\">\n\t<IfModule mod_authz_core.c>\n\t\tRequire all denied\n\t</IfModule>\n\t<IfModule !mod_authz_core.c>\n\t\tDeny from all\n\t</IfModule>\n</FilesMatch>\n", LOCK_EX);
		}
	}
	ensure_dir(TRASH_DIR);
}

function check_ip_allowlist() {
	if (!defined('PANEL_ALLOW_IPS') || !is_array(PANEL_ALLOW_IPS) || !count(PANEL_ALLOW_IPS)) return true;
	$ip = client_ip();
	foreach (PANEL_ALLOW_IPS as $allowed) {
		if (trim($allowed) === $ip) return true;
	}
	http_response_code(403);
	header('Content-Type: text/plain; charset=utf-8');
	echo "Acceso restringido.\n";
	exit;
}

function throttle_file() {
	$hash = hash('sha256', client_ip());
	return rtrim(SECURITY_DIR, '/\\') . DIRECTORY_SEPARATOR . $hash . '.json';
}

function throttle_read() {
	$f = throttle_file();
	$d = read_json($f, []);
	return is_array($d) ? $d : [];
}

function throttle_status() {
	$d = throttle_read();
	$now = time();
	$lock = (int)($d['lock_until'] ?? 0);
	return [
		'allowed' => $now >= $lock,
		'wait' => max(0, $lock - $now),
		'fails' => (int)($d['fails'] ?? 0),
	];
}

function throttle_fail() {
	ensure_dir(SECURITY_DIR);
	$d = throttle_read();
	$now = time();
	$fails = (int)($d['fails'] ?? 0) + 1;
	$lock = 0;
	if ($fails >= LOGIN_MAX_FAILS) {
		$extra = $fails - LOGIN_MAX_FAILS;
		$lock = $now + min(3600, LOGIN_LOCK_BASE * (int)pow(2, min(6, $extra)));
	}
	$data = ['fails' => $fails, 'first' => (int)($d['first'] ?? $now), 'last' => $now, 'lock_until' => $lock];
	@file_put_contents(throttle_file(), json_encode($data), LOCK_EX);
	return $data;
}

function throttle_reset() {
	@unlink(throttle_file());
}

function throttle_gc() {
	// Limpieza oportunista de archivos de intentos con más de 3 días.
	if (mt_rand(1, 50) !== 1) return;
	foreach ((array)glob(rtrim(SECURITY_DIR, '/\\') . '/*.json') as $f) {
		if (@filemtime($f) < time() - 3 * 86400) @unlink($f);
	}
}

/* ---------------------------------------------------------------- respaldos */

function backup_base($file) {
	return preg_replace('/\.json$/', '', basename($file));
}

function backup_file($file) {
	if (!is_file($file)) return null;
	ensure_dir(BACKUP_DIR);
	$base = backup_base($file);
	// No dupliques si el contenido es idéntico al último respaldo.
	$existing = glob(rtrim(BACKUP_DIR, '/\\') . '/' . $base . '.*.json') ?: [];
	usort($existing, fn($a, $b) => filemtime($b) <=> filemtime($a));
	if ($existing) {
		$last = $existing[0];
		if (@filesize($last) === @filesize($file) && @md5_file($last) === @md5_file($file)) return $last;
	}
	$name = $base . '.' . date('Y-m-d-His') . '.' . substr(bin2hex(random_bytes(3)), 0, 6) . '.json';
	$dest = rtrim(BACKUP_DIR, '/\\') . '/' . $name;
	if (!@copy($file, $dest)) return null;
	// Rotación: conserva los últimos BACKUP_KEEP por archivo.
	$all = glob(rtrim(BACKUP_DIR, '/\\') . '/' . $base . '.*.json') ?: [];
	usort($all, fn($a, $b) => filemtime($b) <=> filemtime($a));
	foreach (array_slice($all, BACKUP_KEEP) as $old) @unlink($old);
	return $dest;
}

function write_json($file, $data, $action = '', $detail = '') {
	ensure_dir(dirname($file));
	$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
	if ($json === false) throw new RuntimeException('No se pudo codificar JSON: ' . json_error() . '.');
	// Respalda el estado anterior antes de sobrescribir (deduplica si no cambió).
	if (is_file($file)) backup_file($file);
	$tmp = $file . '.tmp';
	if (@file_put_contents($tmp, $json, LOCK_EX) === false) {
		throw new RuntimeException('No se pudo escribir el archivo temporal. Revisa permisos de la carpeta data/.');
	}
	if (!@rename($tmp, $file)) {
		@unlink($tmp);
		throw new RuntimeException('No se pudo guardar el archivo de datos. Revisa permisos de la carpeta data/.');
	}
	if ($action !== '') log_change($action, $detail);
}

function log_change($action, $detail = '') {
	ensure_dir(BACKUP_DIR);
	$line = json_encode([
		'at' => date('c'),
		'action' => (string)$action,
		'detail' => (string)$detail,
		'user' => (string)($_SESSION['panel_user'] ?? ''),
	], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	if ($line !== false) @file_put_contents(rtrim(BACKUP_DIR, '/\\') . '/changes.log', $line . "\n", FILE_APPEND | LOCK_EX);
}

function read_changes($limit = 60) {
	$f = rtrim(BACKUP_DIR, '/\\') . '/changes.log';
	if (!is_file($f)) return [];
	$lines = @file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
	$out = [];
	foreach (array_reverse($lines) as $line) {
		$d = json_decode($line, true);
		if (is_array($d)) $out[] = $d;
		if (count($out) >= $limit) break;
	}
	return $out;
}

function list_backups($base) {
	$files = glob(rtrim(BACKUP_DIR, '/\\') . '/' . $base . '.*.json') ?: [];
	usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a));
	$out = [];
	foreach ($files as $f) {
		$out[] = ['name' => basename($f), 'size' => (int)@filesize($f), 'mtime' => (int)@filemtime($f)];
	}
	return $out;
}

function valid_data_base($base) {
	return in_array($base, ['bitacora', 'exposiciones', 'mapping'], true);
}

function data_file_for_base($base) {
	if (!valid_data_base($base)) throw new RuntimeException('Archivo de datos no válido.');
	return rtrim(DATA_DIR, '/\\') . '/' . $base . '.json';
}

function restore_backup($base, $name) {
	if (!valid_data_base($base)) throw new RuntimeException('Archivo de datos no válido.');
	if (!preg_match('/^' . preg_quote($base, '/') . '\.[A-Za-z0-9._-]+\.json$/', $name)) {
		throw new RuntimeException('Nombre de respaldo no válido.');
	}
	$src = rtrim(BACKUP_DIR, '/\\') . '/' . $name;
	$real = realpath($src);
	$baseDir = realpath(BACKUP_DIR);
	if (!$real || !$baseDir || strpos($real, $baseDir) !== 0 || !is_file($real)) {
		throw new RuntimeException('El respaldo ya no existe.');
	}
	$test = read_json_raw($real);
	if (!is_array($test)) throw new RuntimeException('Ese respaldo no contiene JSON válido.');
	$target = data_file_for_base($base);
	backup_file($target);
	$tmp = $target . '.tmp';
	if (!@copy($real, $tmp) || !@rename($tmp, $target)) {
		@unlink($tmp);
		throw new RuntimeException('No se pudo restaurar el respaldo.');
	}
	log_change('restaurar_respaldo', $base . ' ← ' . $name);
}

/* ------------------------------------------------------------------- slugs */

function slugify($s) {
	$s = trim((string)$s);
	$s = mb_strtolower($s, 'UTF-8');
	$map = ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n','à'=>'a','è'=>'e','ì'=>'i','ò'=>'o','ù'=>'u','â'=>'a','ê'=>'e','î'=>'i','ô'=>'o','û'=>'u','ç'=>'c'];
	$s = strtr($s, $map);
	$s = preg_replace('/[^a-z0-9]+/', '-', $s);
	$s = trim((string)$s, '-');
	return $s ?: ('item-' . date('Ymd-His'));
}

function safe_rel_path($rel) {
	$rel = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string)$rel);
	$rel = ltrim($rel, DIRECTORY_SEPARATOR);
	if ($rel === '' || strpos($rel, '..') !== false) return null;
	return $rel;
}

function media_url($subfolder, $file) {
	return '/uploads/' . trim(str_replace('\\', '/', $subfolder), '/') . '/' . $file;
}

/* --------------------------------------------------------- sesión / mensajes */

function csrf_token() {
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	return $_SESSION['csrf'];
}

function check_csrf() {
	$ok = isset($_POST['csrf']) && hash_equals($_SESSION['csrf'] ?? '', (string)$_POST['csrf']);
	if (!$ok) {
		http_response_code(400);
		die('CSRF inválido. Recarga la página e inténtalo de nuevo.');
	}
}

function flash($msg, $type = 'ok') {
	$_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
}

function get_flash() {
	$f = $_SESSION['flash'] ?? null;
	unset($_SESSION['flash']);
	return $f;
}

function panel_logout() {
	$_SESSION = [];
	if (ini_get('session.use_cookies')) {
		$p = session_get_cookie_params();
		setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
	}
	@session_destroy();
}

/* -------------------------------------------------------------- conversión */

function ini_bytes($value) {
	$value = trim((string)$value);
	if ($value === '' || $value === '-1') return -1;
	$unit = strtolower(substr($value, -1));
	$num = (float)$value;
	switch ($unit) {
		case 'g': $num *= 1024;
		case 'm': $num *= 1024;
		case 'k': $num *= 1024;
	}
	return (int)$num;
}

function format_bytes($b) {
	$b = (int)$b;
	if ($b < 0) return 'sin límite';
	if ($b < 1024) return $b . ' B';
	if ($b < 1024 * 1024) return round($b / 1024, 1) . ' KB';
	if ($b < 1024 * 1024 * 1024) return round($b / 1024 / 1024, 1) . ' MB';
	return round($b / 1024 / 1024 / 1024, 2) . ' GB';
}

function upload_limits() {
	$u = ini_bytes(ini_get('upload_max_filesize'));
	$p = ini_bytes(ini_get('post_max_size'));
	$m = ini_bytes(ini_get('memory_limit'));
	$cap = MAX_IMAGE_BYTES;
	foreach ([$u, $p] as $v) if ($v > 0 && $v < $cap) $cap = $v;
	return [
		'upload_max_filesize' => $u,
		'post_max_size' => $p,
		'memory_limit' => $m,
		'max_file_uploads' => (int)ini_get('max_file_uploads'),
		'max_execution_time' => (int)ini_get('max_execution_time'),
		'max_input_time' => (int)ini_get('max_input_time'),
		'effective_image_cap' => $cap,
	];
}

function upload_error_message($code) {
	$l = upload_limits();
	switch ((int)$code) {
		case UPLOAD_ERR_INI_SIZE:
			return 'El archivo supera el límite del servidor (upload_max_filesize = ' . format_bytes($l['upload_max_filesize']) . ').';
		case UPLOAD_ERR_FORM_SIZE:
			return 'El archivo supera el límite del formulario.';
		case UPLOAD_ERR_PARTIAL:
			return 'La subida se interrumpió. Inténtalo de nuevo con mejor conexión.';
		case UPLOAD_ERR_NO_FILE:
			return 'No se seleccionó ningún archivo.';
		case UPLOAD_ERR_NO_TMP_DIR:
			return 'El servidor no tiene carpeta temporal para subidas. Contacta al hosting.';
		case UPLOAD_ERR_CANT_WRITE:
			return 'El servidor no pudo escribir el archivo. Revisa permisos.';
		case UPLOAD_ERR_EXTENSION:
			return 'Una extensión de PHP bloqueó la subida.';
		default:
			return 'Error desconocido al subir (código ' . (int)$code . ').';
	}
}

function request_exceeded_post_max() {
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return false;
	$len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
	$limits = upload_limits();
	return $len > 0 && $limits['post_max_size'] > 0 && $len > $limits['post_max_size'] && empty($_POST) && empty($_FILES);
}

function gd_supports($fmt) {
	switch ($fmt) {
		case 'jpeg': return function_exists('imagecreatefromjpeg') && function_exists('imagejpeg');
		case 'png': return function_exists('imagecreatefrompng') && function_exists('imagepng');
		case 'webp': return function_exists('imagecreatefromwebp') && function_exists('imagewebp');
		case 'gif': return function_exists('imagecreatefromgif');
		case 'avif': return function_exists('imagecreatefromavif') && function_exists('imageavif');
	}
	return false;
}

function imagick_supports($needle) {
	if (!class_exists('Imagick')) return false;
	try {
		$formats = Imagick::queryFormats();
		foreach ($formats as $f) if (strcasecmp($f, $needle) === 0) return true;
	} catch (Throwable $e) {
		return false;
	}
	return false;
}

function mime_from_finfo($path) {
	if (!function_exists('finfo_open')) return '';
	$fi = @finfo_open(FILEINFO_MIME_TYPE);
	if (!$fi) return '';
	$m = @finfo_file($fi, $path);
	@finfo_close($fi);
	return is_string($m) ? strtolower($m) : '';
}

/**
 * Convierte HEIC/HEIF/AVIF a un JPEG temporal (auto-orientado) usando Imagick.
 */
function imagick_normalize_to_jpeg($path, $label = 'HEIC/AVIF') {
	if (!class_exists('Imagick')) {
		throw new RuntimeException('El servidor no tiene Imagick, necesario para leer ' . $label . '. Convierte la foto a JPG antes de subirla.');
	}
	try {
		$im = new Imagick($path);
	} catch (Throwable $e) {
		throw new RuntimeException('No se pudo leer ' . $label . '. Puede faltar el soporte en Imagick; convierte la foto a JPG antes de subirla.');
	}
	try {
		if (method_exists($im, 'autoOrient')) {
			$im->autoOrient();
		} elseif (defined('Imagick::ORIENTATION_TOPLEFT')) {
			$im->setImageOrientation(Imagick::ORIENTATION_TOPLEFT);
		}
		$im->setImageColorspace(Imagick::COLORSPACE_SRGB);
		$im->stripImage();
		$im->setImageFormat('jpeg');
		$im->setImageCompressionQuality(92);
		$tmp = tempnam(sys_get_temp_dir(), 'armimg');
		if ($tmp === false) throw new RuntimeException('No se pudo crear el archivo temporal.');
		$jpg = $tmp . '.jpg';
		$im->writeImage($jpg);
		$im->clear();
		$im->destroy();
		@unlink($tmp);
		return $jpg;
	} catch (Throwable $e) {
		try { $im->clear(); } catch (Throwable $e2) {}
		throw new RuntimeException('No se pudo convertir ' . $label . ' a JPG: ' . $e->getMessage());
	}
}

function apply_exif_orientation($img, $path, $mime) {
	if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) return $img;
	$exif = @exif_read_data($path);
	if (!is_array($exif)) return $img;
	$o = (int)($exif['Orientation'] ?? 1);
	$angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
	if (!$angle) return $img;
	$rot = @imagerotate($img, $angle, 0);
	if ($rot) {
		imagedestroy($img);
		return $rot;
	}
	return $img;
}

function panel_save_scaled($src, $nw, $nh, $path, $ext) {
	$nw = max(1, (int)$nw);
	$nh = max(1, (int)$nh);
	$dst = imagecreatetruecolor($nw, $nh);
	if (!$dst) return false;
	$white = imagecolorallocate($dst, 255, 255, 255);
	imagefilledrectangle($dst, 0, 0, $nw, $nh, $white);
	imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, imagesx($src), imagesy($src));
	$ok = false;
	if ($ext === 'webp') {
		$ok = function_exists('imagewebp') && imagewebp($dst, $path, WEBP_QUALITY);
	} elseif ($ext === 'avif') {
		$ok = function_exists('imageavif') && imageavif($dst, $path, WEBP_QUALITY);
	} else {
		$ok = imagejpeg($dst, $path, JPEG_QUALITY);
	}
	imagedestroy($dst);
	return (bool)$ok;
}

/**
 * Procesa una imagen subida:
 * - corrige orientación EXIF
 * - acepta JPG/PNG/WebP/GIF y HEIC/HEIF/AVIF (si hay Imagick)
 * - limita el lado mayor a MAX_EDGE
 * - genera variantes 960/480 en WebP (o JPG si no hay WebP)
 * Devuelve ['file','width','height','variants'=>[width=>file],'ext'].
 */
function convert_image($file, $destDir, $baseName) {
	if (!function_exists('imagecreatetruecolor')) {
		throw new RuntimeException('El servidor no tiene la extensión GD de PHP habilitada; el panel no puede optimizar imágenes.');
	}
	if (!isset($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
	if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) throw new RuntimeException(upload_error_message($file['error']));
	$size = (int)($file['size'] ?? 0);
	if ($size <= 0) throw new RuntimeException('El archivo está vacío.');
	if ($size > MAX_IMAGE_BYTES) throw new RuntimeException('La imagen pesa ' . format_bytes($size) . ' y el máximo del panel es ' . format_bytes(MAX_IMAGE_BYTES) . '.');

	$tmp = $file['tmp_name'];
	$name = (string)($file['name'] ?? 'imagen');
	$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
	$mime = mime_from_finfo($tmp);
	$cleanup = [];

	$heicLike = in_array($mime, ['image/heic', 'image/heif', 'image/avif'], true) || in_array($ext, ['heic', 'heif', 'avif'], true);
	if ($heicLike) {
		if (!($mime === 'image/avif' && gd_supports('avif'))) {
			$label = in_array($ext, ['heic', 'heif'], true) || in_array($mime, ['image/heic', 'image/heif'], true) ? 'HEIC/HEIF' : 'AVIF';
			$tmp = imagick_normalize_to_jpeg($tmp, $label);
			$cleanup[] = $tmp;
			$mime = 'image/jpeg';
		}
	}

	// Normaliza el MIME si finfo no lo detectó.
	if ($mime === '' || $mime === 'application/octet-stream') {
		$info = @getimagesize($tmp);
		$mime = is_array($info) ? strtolower((string)($info['mime'] ?? '')) : '';
	}

	$src = null;
	switch ($mime) {
		case 'image/jpeg':
		case 'image/jpg':
			$src = @imagecreatefromjpeg($tmp);
			break;
		case 'image/png':
			$src = @imagecreatefrompng($tmp);
			break;
		case 'image/webp':
			$src = gd_supports('webp') ? @imagecreatefromwebp($tmp) : null;
			if (!$src) throw new RuntimeException('El servidor no puede leer WebP. Guarda la imagen como JPG y súbela de nuevo.');
			break;
		case 'image/gif':
			$src = @imagecreatefromgif($tmp);
			break;
		case 'image/avif':
			$src = gd_supports('avif') ? @imagecreatefromavif($tmp) : null;
			break;
	}
	if (!$src) {
		foreach ($cleanup as $c) @unlink($c);
		throw new RuntimeException('Formato no soportado. Usa JPG, PNG, WebP o AVIF (HEIC/HEIF si el servidor tiene Imagick).');
	}

	$src = apply_exif_orientation($src, $tmp, $mime);
	$w = imagesx($src);
	$h = imagesy($src);
	$scale = min(1, MAX_EDGE / max($w, $h));
	$pw = max(1, (int)round($w * $scale));
	$ph = max(1, (int)round($h * $scale));

	$useWebp = gd_supports('webp');
	$outExt = $useWebp ? 'webp' : 'jpg';
	ensure_dir($destDir);
	$stem = slugify($baseName) . '-' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
	$primary = $stem . '.' . $outExt;
	$primaryPath = rtrim($destDir, '/\\') . DIRECTORY_SEPARATOR . $primary;
	if (!panel_save_scaled($src, $pw, $ph, $primaryPath, $outExt)) {
		imagedestroy($src);
		foreach ($cleanup as $c) @unlink($c);
		throw new RuntimeException('No se pudo guardar la imagen optimizada. Revisa permisos de /uploads/.');
	}

	$variants = [];
	if ($useWebp) {
		foreach (VARIANT_WIDTHS as $target) {
			$tw = (int)$target;
			if ($tw >= $pw) continue;
			$th = max(1, (int)round($h * ($tw / $w)));
			$vName = $stem . '-' . $tw . '.webp';
			$vPath = rtrim($destDir, '/\\') . DIRECTORY_SEPARATOR . $vName;
			if (panel_save_scaled($src, $tw, $th, $vPath, 'webp')) $variants[$tw] = $vName;
		}
	}

	imagedestroy($src);
	foreach ($cleanup as $c) @unlink($c);

	return [
		'file' => $primary,
		'width' => $pw,
		'height' => $ph,
		'variants' => $variants,
		'ext' => $outExt,
	];
}

function build_srcset($subfolder, $meta) {
	if (!$meta) return '';
	$items = [];
	$url = media_url($subfolder, $meta['file']);
	foreach ($meta['variants'] as $w => $f) {
		$items[(int)$w] = media_url($subfolder, $f) . ' ' . (int)$w . 'w';
	}
	$items[(int)$meta['width']] = $url . ' ' . (int)$meta['width'] . 'w';
	ksort($items);
	return implode(', ', $items);
}

function image_meta_record($subfolder, $meta, $extra = []) {
	$src = media_url($subfolder, $meta['file']);
	return array_merge($extra, [
		'src' => $src,
		'width' => (int)$meta['width'],
		'height' => (int)$meta['height'],
		'srcset' => build_srcset($subfolder, $meta),
	]);
}

function save_uploaded_image($field, $subfolder, $baseName, $extra = []) {
	if (!isset($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
	$dest = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . $subfolder;
	$meta = convert_image($_FILES[$field], $dest, $baseName);
	return $meta ? image_meta_record($subfolder, $meta, $extra) : null;
}

function save_data_url_image($dataUrl, $subfolder, $baseName, $extra = []) {
	$dataUrl = trim((string)$dataUrl);
	if ($dataUrl === '' || !preg_match('#^data:image/(jpeg|jpg|png|webp);base64,#i', $dataUrl, $m)) return null;
	$raw = base64_decode(substr($dataUrl, strpos($dataUrl, ',') + 1), true);
	if ($raw === false || strlen($raw) < 100) return null;
	if (strlen($raw) > MAX_IMAGE_BYTES) throw new RuntimeException('El poster generado supera el tamaño máximo.');
	$tmp = tempnam(sys_get_temp_dir(), 'armposter');
	if ($tmp === false) return null;
	$tmpFile = $tmp . '.' . ($m[1] === 'png' ? 'png' : 'jpg');
	if (@file_put_contents($tmpFile, $raw) === false) { @unlink($tmp); return null; }
	@unlink($tmp);
	try {
		$fake = ['name' => 'poster.' . ($m[1] === 'png' ? 'png' : 'jpg'), 'type' => $m[1], 'tmp_name' => $tmpFile, 'error' => UPLOAD_ERR_OK, 'size' => strlen($raw)];
		$dest = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . $subfolder;
		$meta = convert_image($fake, $dest, $baseName);
		return $meta ? image_meta_record($subfolder, $meta, $extra) : null;
	} finally {
		@unlink($tmpFile);
	}
}

function upload_multiple($field, $subfolder, $baseName, $extra = []) {
	$out = [];
	if (!isset($_FILES[$field])) return $out;
	$f = $_FILES[$field];
	$count = is_array($f['name']) ? count($f['name']) : 0;
	for ($i = 0; $i < $count; $i++) {
		if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
		$one = [
			'name' => $f['name'][$i],
			'type' => $f['type'][$i] ?? '',
			'tmp_name' => $f['tmp_name'][$i] ?? '',
			'error' => $f['error'][$i] ?? UPLOAD_ERR_NO_FILE,
			'size' => $f['size'][$i] ?? 0,
		];
		try {
			$dest = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . $subfolder;
			$meta = convert_image($one, $dest, $baseName . '-' . ($i + 1));
			if ($meta) $out[] = image_meta_record($subfolder, $meta, $extra);
		} catch (Throwable $e) {
			throw new RuntimeException(($one['name'] ?: 'Archivo ' . ($i + 1)) . ': ' . $e->getMessage());
		}
	}
	return $out;
}

function save_uploaded_video($field, $subfolder, $baseName) {
	if (!isset($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
	$f = $_FILES[$field];
	if (($f['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) throw new RuntimeException(upload_error_message($f['error']));
	$size = (int)($f['size'] ?? 0);
	if ($size <= 0) throw new RuntimeException('El video está vacío.');
	if ($size > MAX_VIDEO_BYTES) throw new RuntimeException('El video pesa ' . format_bytes($size) . ' y el máximo es ' . format_bytes(MAX_VIDEO_BYTES) . '. Recomprímelo antes de subirlo.');
	$ext = strtolower(pathinfo((string)($f['name'] ?? ''), PATHINFO_EXTENSION));
	$mime = mime_from_finfo($f['tmp_name']);
	$allowed = ['mp4' => 'video/mp4', 'webm' => 'video/webm'];
	if (!isset($allowed[$ext]) || ($mime && $mime !== $allowed[$ext] && $mime !== 'application/octet-stream')) {
		throw new RuntimeException('Formato de video no admitido. Sube MP4 (H.264) o WebM ya optimizado.');
	}
	ensure_dir(rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . $subfolder);
	$stem = slugify($baseName) . '-' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
	$fileName = $stem . '.' . $ext;
	$dest = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . $subfolder . DIRECTORY_SEPARATOR . $fileName;
	$moved = is_uploaded_file($f['tmp_name']) ? @move_uploaded_file($f['tmp_name'], $dest) : @rename($f['tmp_name'], $dest);
	if (!$moved) throw new RuntimeException('No se pudo guardar el video. Revisa permisos de /uploads/.');
	return media_url($subfolder, $fileName);
}

function normalize_media_url($url) {
	$url = trim((string)$url);
	if ($url === '') return '';
	if (preg_match('#^https?://#i', $url)) return $url;
	if (preg_match('#^/#', $url)) return $url;
	if (preg_match('#^[\w./-]+$#', $url)) return '/' . ltrim($url, '/');
	return '';
}

/* ---------------------------------------------------------------- papelera */

function delete_upload($src) {
	$src = (string)$src;
	if ($src === '' || strpos($src, '/uploads/') !== 0) return false;
	$rel = safe_rel_path(substr($src, strlen('/uploads/')));
	if ($rel === null) return false;
	$path = realpath(UPLOAD_DIR . DIRECTORY_SEPARATOR . $rel);
	$base = realpath(UPLOAD_DIR);
	if (!$path || !$base || strpos($path, $base) !== 0 || !is_file($path)) return false;
	$batch = date('Ymd-His') . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
	$dest = rtrim(TRASH_DIR, '/\\') . DIRECTORY_SEPARATOR . $batch . DIRECTORY_SEPARATOR . $rel;
	ensure_dir(dirname($dest));
	if (@rename($path, $dest)) return true;
	return @unlink($path); // si no se puede mover, al menos no deja basura referenciada
}

function list_trash() {
	$root = rtrim(TRASH_DIR, '/\\');
	if (!is_dir($root)) return [];
	$out = [];
	$it = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::LEAVES_ONLY
	);
	foreach ($it as $f) {
		if (!$f->isFile()) continue;
		$path = $f->getPathname();
		$rel = str_replace('\\', '/', substr($path, strlen($root) + 1));
		$parts = explode('/', $rel, 2);
		if (count($parts) < 2) continue;
		$out[] = [
			'batch' => $parts[0],
			'original' => $parts[1],
			'name' => $f->getFilename(),
			'size' => $f->getSize(),
			'mtime' => $f->getMTime(),
			'path' => $rel,
		];
	}
	usort($out, fn($a, $b) => $b['mtime'] <=> $a['mtime']);
	return $out;
}

function restore_trash($rel) {
	$rel = safe_rel_path($rel);
	if ($rel === null) throw new RuntimeException('Ruta de papelera no válida.');
	$src = rtrim(TRASH_DIR, '/\\') . DIRECTORY_SEPARATOR . $rel;
	$base = realpath(TRASH_DIR);
	$real = realpath($src);
	if (!$base || !$real || strpos($real, $base) !== 0 || !is_file($real)) throw new RuntimeException('Ese archivo ya no está en la papelera.');
	$parts = explode(DIRECTORY_SEPARATOR, $rel, 2);
	if (count($parts) < 2) throw new RuntimeException('Ruta de papelera no válida.');
	$original = $parts[1];
	$dest = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . $original;
	ensure_dir(dirname($dest));
	if (!@rename($real, $dest)) throw new RuntimeException('No se pudo restaurar el archivo.');
	@rmdir(dirname($real));
	log_change('restaurar_papelera', $original);
}

function purge_trash() {
	$root = rtrim(TRASH_DIR, '/\\');
	if (!is_dir($root)) return 0;
	$count = 0;
	$it = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ($it as $f) {
		if ($f->isDir()) { @rmdir($f->getPathname()); }
		else { if (@unlink($f->getPathname())) $count++; }
	}
	log_change('purgar_papelera', $count . ' archivos');
	return $count;
}

function media_library() {
	$root = rtrim(UPLOAD_DIR, '/\\');
	if (!is_dir($root)) return [];
	$out = [];
	$it = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::LEAVES_ONLY
	);
	foreach ($it as $f) {
		if (!$f->isFile()) continue;
		$path = str_replace('\\', '/', $f->getPathname());
		$rel = str_replace('\\', '/', substr($path, strlen($root) + 1));
		if (strpos($rel, '.trash/') === 0) continue;
		if (preg_match('#(^|/)\.#', $rel)) continue;
		$out[] = [
			'src' => '/uploads/' . $rel,
			'rel' => $rel,
			'name' => $f->getFilename(),
			'size' => $f->getSize(),
			'mtime' => $f->getMTime(),
			'isImage' => (bool)preg_match('/\.(jpe?g|png|webp|gif|avif)$/i', $rel),
		];
	}
	usort($out, fn($a, $b) => $b['mtime'] <=> $a['mtime']);
	return $out;
}

function src_usage_count($src, $rawCorpus = null) {
	if ($rawCorpus === null) {
		$rawCorpus = '';
		foreach (['bitacora', 'exposiciones', 'mapping'] as $base) {
			$f = data_file_for_base($base);
			if (is_file($f)) $rawCorpus .= @file_get_contents($f) . "\n";
		}
	}
	return substr_count($rawCorpus, (string)$src);
}

/* --------------------------------------------------------------- diagnóstico */

function diagnostics() {
	$limits = upload_limits();
	$data = [];
	foreach (['bitacora', 'exposiciones', 'mapping'] as $base) {
		$f = data_file_for_base($base);
		$parsed = read_json_raw($f);
		$data[] = [
			'base' => $base,
			'exists' => is_file($f),
			'writable' => is_file($f) ? is_writable($f) : is_writable(dirname($f)),
			'size' => is_file($f) ? filesize($f) : 0,
			'valid' => is_array($parsed),
			'backups' => count(list_backups($base)),
		];
	}
	return [
		'php' => PHP_VERSION,
		'sapi' => PHP_SAPI,
		'server' => $_SERVER['SERVER_SOFTWARE'] ?? '',
		'https' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
		'gd' => extension_loaded('gd'),
		'gd_jpeg' => gd_supports('jpeg'),
		'gd_png' => gd_supports('png'),
		'gd_webp' => gd_supports('webp'),
		'gd_avif' => gd_supports('avif'),
		'imagick' => class_exists('Imagick'),
		'imagick_heic' => imagick_supports('heic') || imagick_supports('heif'),
		'imagick_avif' => imagick_supports('avif'),
		'exif' => function_exists('exif_read_data'),
		'fileinfo' => function_exists('finfo_open'),
		'mbstring' => function_exists('mb_strtolower'),
		'data_writable' => is_writable(DATA_DIR),
		'uploads_writable' => is_writable(UPLOAD_DIR),
		'backups_writable' => is_writable(BACKUP_DIR) || is_writable(DATA_DIR),
		'trash_writable' => is_writable(TRASH_DIR) || is_writable(UPLOAD_DIR),
		'limits' => $limits,
		'data' => $data,
		'free_space' => @disk_free_space(DATA_DIR),
		'panel_path' => strtok($_SERVER['REQUEST_URI'] ?? '', '?'),
		'access_key' => defined('PANEL_ACCESS_KEY') && PANEL_ACCESS_KEY !== '',
		'allow_ips' => defined('PANEL_ALLOW_IPS') && is_array(PANEL_ALLOW_IPS) && count(PANEL_ALLOW_IPS) > 0,
		'plain_pass' => defined('PANEL_PASS') && PANEL_PASS !== '',
	];
}
