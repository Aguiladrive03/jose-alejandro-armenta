<?php
declare(strict_types=1);

$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
	|| (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('ARMPANEL');
session_set_cookie_params([
	'lifetime' => 0,
	'path' => '/',
	'httponly' => true,
	'samesite' => 'Lax',
	'secure' => $secure,
]);
@ini_set('session.use_strict_mode', '1');
session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib.php';

panel_headers();
ensure_protection_files();
throttle_gc();
check_ip_allowlist();

function go(string $url): void { header('Location: ' . $url); exit; }

function text_has($haystack, $needle): bool {
	if ($needle === '') return true;
	return function_exists('mb_stripos')
		? mb_stripos((string)$haystack, (string)$needle) !== false
		: stripos((string)$haystack, (string)$needle) !== false;
}

function status_of(array $item): string {
	return (($item['status'] ?? 'published') === 'draft') ? 'draft' : 'published';
}

function status_select(string $current): string {
	$current = $current === 'draft' ? 'draft' : 'published';
	return '<select name="status">'
		. '<option value="published"' . ($current === 'published' ? ' selected' : '') . '>Publicado</option>'
		. '<option value="draft"' . ($current === 'draft' ? ' selected' : '') . '>Borrador (no aparece en el sitio)</option>'
		. '</select>';
}

function move_in_list(array &$items, string $field, string $value, int $dir): bool {
	$idx = null;
	foreach ($items as $i => $it) {
		if ((string)($it[$field] ?? '') === $value) { $idx = $i; break; }
	}
	if ($idx === null) return false;
	$new = $idx + $dir;
	if ($new < 0 || $new >= count($items)) return false;
	$tmp = $items[$idx];
	$items[$idx] = $items[$new];
	$items[$new] = $tmp;
	return true;
}

function apply_photo_order(array $photos, $order): array {
	if (!is_array($order)) return array_values($photos);
	$kept = [];
	foreach ($photos as $i => $p) $kept[(int)$i] = $p;
	$out = [];
	foreach ($order as $i) {
		$i = (int)$i;
		if (isset($kept[$i])) { $out[] = $kept[$i]; unset($kept[$i]); }
	}
	foreach ($kept as $p) $out[] = $p;
	return $out;
}

function write_post_redirect(string $oldSlug, string $newSlug): bool {
	$oldSlug = slugify($oldSlug);
	$newSlug = slugify($newSlug);
	if ($oldSlug === '' || $newSlug === '' || $oldSlug === $newSlug) return false;
	$dir = dirname(DATA_DIR) . DIRECTORY_SEPARATOR . 'bitacora' . DIRECTORY_SEPARATOR . $oldSlug;
	if (!ensure_dir($dir)) return false;
	$url = rtrim(SITE_URL, '/') . '/bitacora/' . $newSlug . '/';
	$html = "<!doctype html>\n<html lang=\"es\"><head><meta charset=\"utf-8\">"
		. "<title>Redirigiendo…</title><link rel=\"canonical\" href=\"" . h($url) . "\">"
		. "<meta http-equiv=\"refresh\" content=\"0; url=" . h($url) . "\">"
		. "<meta name=\"robots\" content=\"noindex\"><script>location.replace(" . json_encode($url) . ");</script>"
		. "</head><body><p>Esta entrada se movió. <a href=\"" . h($url) . "\">Continuar</a>.</p></body></html>";
	return @file_put_contents($dir . DIRECTORY_SEPARATOR . 'index.html', $html, LOCK_EX) !== false;
}

function pager_html(array $params, int $page, int $pages): string {
	if ($pages <= 1) return '';
	$out = '<div class="pager">';
	if ($page > 1) {
		$out .= '<a class="btn tiny" href="index.php?' . h(http_build_query(array_merge($params, ['page' => $page - 1]))) . '">← Anterior</a>';
	}
	$start = max(1, $page - 3);
	$end = min($pages, $page + 3);
	if ($start > 1) $out .= '<a class="btn tiny" href="index.php?' . h(http_build_query(array_merge($params, ['page' => 1]))) . '">1</a>';
	if ($start > 2) $out .= '<span class="muted small">…</span>';
	for ($i = $start; $i <= $end; $i++) {
		$out .= $i === $page
			? '<span class="btn tiny active">' . $i . '</span>'
			: '<a class="btn tiny" href="index.php?' . h(http_build_query(array_merge($params, ['page' => $i]))) . '">' . $i . '</a>';
	}
	if ($end < $pages - 1) $out .= '<span class="muted small">…</span>';
	if ($end < $pages) $out .= '<a class="btn tiny" href="index.php?' . h(http_build_query(array_merge($params, ['page' => $pages]))) . '">' . $pages . '</a>';
	if ($page < $pages) {
		$out .= '<a class="btn tiny" href="index.php?' . h(http_build_query(array_merge($params, ['page' => $page + 1]))) . '">Siguiente →</a>';
	}
	return $out . '</div>';
}

/* ------------------------------------------------------------ POST excedido */
if (request_exceeded_post_max()) {
	$l = upload_limits();
	flash('La subida supera el límite del servidor (post_max_size = ' . format_bytes($l['post_max_size']) . '). Sube menos fotos a la vez o reduce su tamaño.', 'err');
	go('index.php');
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$section = (string)($_GET['section'] ?? $_POST['section'] ?? 'bitacora');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/* ------------------------------------------------------------------ logout */
if ($action === 'logout') {
	if ($method === 'POST') check_csrf();
	panel_logout();
	go('index.php');
}

/* ------------------------------------------------------------------- login */
if ($action === 'login') {
	check_csrf();
	$th = throttle_status();
	if (!$th['allowed']) {
		$mins = max(1, (int)ceil($th['wait'] / 60));
		flash('Demasiados intentos. Espera ' . $mins . ' minuto(s) antes de volver a probar.', 'err');
		go('index.php');
	}
	$u = trim((string)($_POST['user'] ?? ''));
	$p = (string)($_POST['pass'] ?? '');
	$key = (string)($_POST['access_key'] ?? '');
	$userOk = hash_equals(PANEL_USER, $u);
	$passOk = defined('PANEL_PASS_HASH') && PANEL_PASS_HASH
		? password_verify($p, PANEL_PASS_HASH)
		: (defined('PANEL_PASS') && PANEL_PASS !== '' && hash_equals(PANEL_PASS, $p));
	$keyOk = !defined('PANEL_ACCESS_KEY') || PANEL_ACCESS_KEY === '' || hash_equals(PANEL_ACCESS_KEY, $key);
	if ($userOk && $passOk && $keyOk) {
		session_regenerate_id(true);
		$_SESSION['panel_ok'] = true;
		$_SESSION['panel_user'] = $u;
		$_SESSION['panel_ua'] = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
		$_SESSION['panel_last'] = time();
		$_SESSION['csrf'] = bin2hex(random_bytes(16));
		throttle_reset();
		log_change('login', 'IP ' . client_ip());
		go('index.php?section=bitacora');
	}
	$state = throttle_fail();
	$lock = (int)($state['lock_until'] ?? 0);
	$wait = max(0, $lock - time());
	if ($wait > 0) {
		flash('Usuario o contraseña incorrectos. Acceso bloqueado ' . max(1, (int)ceil($wait / 60)) . ' minuto(s) por intentos fallidos.', 'err');
	} else {
		$left = max(0, LOGIN_MAX_FAILS - (int)$state['fails']);
		flash('Usuario o contraseña incorrectos.' . ($left > 0 ? ' Te quedan ' . $left . ' intento(s).' : ''), 'err');
	}
	usleep(400000);
	go('index.php');
}

$logged = !empty($_SESSION['panel_ok']);

/* ------------------------------------------------------- vigencia de sesión */
if ($logged) {
	$ua = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
	if (($_SESSION['panel_ua'] ?? '') !== $ua) {
		panel_logout();
		session_start();
		flash('La sesión cambió de dispositivo o navegador. Vuelve a entrar.', 'err');
		$logged = false;
	} elseif (time() - (int)($_SESSION['panel_last'] ?? time()) > PANEL_IDLE_SECONDS) {
		panel_logout();
		session_start();
		flash('La sesión se cerró por inactividad.', 'err');
		$logged = false;
	} else {
		$_SESSION['panel_last'] = time();
	}
}

$bitacoraFile = rtrim(DATA_DIR, '/\\') . '/bitacora.json';
$exposFile = rtrim(DATA_DIR, '/\\') . '/exposiciones.json';
$mappingFile = rtrim(DATA_DIR, '/\\') . '/mapping.json';

/* --------------------------------------------------------------- acciones */
if ($logged && $method === 'POST') {
	check_csrf();
	try {
		/* ---------------------------------------------------------- bitácora */
		if ($action === 'save_bitacora') {
			$posts = read_json($bitacoraFile, []);
			$orig = trim((string)($_POST['original_slug'] ?? ''));
			$slug = slugify((string)($_POST['slug'] ?? '') !== '' ? (string)$_POST['slug'] : (string)($_POST['title'] ?? ''));
			$title = trim((string)($_POST['title'] ?? ''));
			if ($title === '') throw new RuntimeException('El título es obligatorio.');
			foreach ($posts as $p) {
				if (($p['slug'] ?? '') === $slug && ($p['slug'] ?? '') !== $orig) {
					throw new RuntimeException('Ya existe una entrada con el slug "' . $slug . '". Usa otro.');
				}
			}
			$item = [
				'slug' => $slug,
				'title' => $title,
				'date' => trim((string)($_POST['date'] ?? date('Y-m-d'))) ?: date('Y-m-d'),
				'description' => trim((string)($_POST['description'] ?? '')),
				'series' => trim((string)($_POST['series'] ?? '')),
				'tags' => array_values(array_filter(array_map('trim', explode(',', (string)($_POST['tags'] ?? ''))))),
				'body' => (string)($_POST['body'] ?? ''),
				'source' => 'panel',
				'status' => ((string)($_POST['status'] ?? '') === 'draft') ? 'draft' : 'published',
				'imageAlt' => trim((string)($_POST['imageAlt'] ?? '')),
			];
			$current = null;
			foreach ($posts as $p) {
				if (($p['slug'] ?? '') === $orig) { $current = $p; break; }
			}
			$oldImage = (string)($current['image'] ?? '');
			$newImage = save_uploaded_image('image', 'bitacora', $slug);
			if ($newImage) {
				$item['image'] = $newImage['src'];
				$item['imageWidth'] = $newImage['width'];
				$item['imageHeight'] = $newImage['height'];
				$item['imageSrcset'] = $newImage['srcset'];
			} elseif (!empty($_POST['remove_image'])) {
				$item['image'] = '';
				$item['imageWidth'] = 0;
				$item['imageHeight'] = 0;
				$item['imageSrcset'] = '';
			}
			$found = false;
			foreach ($posts as $i => $p) {
				if (($orig !== '' && ($p['slug'] ?? '') === $orig) || ($orig === '' && ($p['slug'] ?? '') === $slug)) {
					$item['source'] = $p['source'] ?? 'panel';
					$item['image'] = $item['image'] ?? (string)($p['image'] ?? '');
					$posts[$i] = array_merge($p, $item);
					$found = true;
					break;
				}
			}
			if (!$found) {
				$item['image'] = $item['image'] ?? '';
				array_unshift($posts, $item);
			}
			write_json($bitacoraFile, $posts, 'guardar_bitacora', $title . ' (' . $slug . ')');
			if ($oldImage !== '' && $oldImage !== (string)($item['image'] ?? '') && strpos($oldImage, '/uploads/') === 0) {
				delete_upload($oldImage);
			}
			if ($orig !== '' && $orig !== $slug && !empty($_POST['make_redirect'])) {
				write_post_redirect($orig, $slug);
			}
			flash('Publicación guardada.');
			go('index.php?section=bitacora&edit=' . urlencode($slug));
		}

		if ($action === 'delete_bitacora') {
			$posts = read_json($bitacoraFile, []);
			$slug = (string)($_POST['slug'] ?? '');
			foreach ($posts as $p) {
				if (($p['slug'] ?? '') === $slug) delete_upload((string)($p['image'] ?? ''));
			}
			$posts = array_values(array_filter($posts, fn($p) => ($p['slug'] ?? '') !== $slug));
			write_json($bitacoraFile, $posts, 'eliminar_bitacora', $slug);
			flash('Publicación eliminada (la imagen quedó en la papelera).');
			go('index.php?section=bitacora');
		}

		if ($action === 'move_bitacora') {
			$posts = read_json($bitacoraFile, []);
			if (move_in_list($posts, 'slug', (string)($_POST['slug'] ?? ''), (int)($_POST['dir'] ?? 0))) {
				write_json($bitacoraFile, $posts, 'reordenar_bitacora', (string)($_POST['slug'] ?? ''));
				flash('Orden actualizado.');
			}
			go('index.php?section=bitacora&q=' . urlencode((string)($_POST['q'] ?? '')) . '&page=' . (int)($_POST['page'] ?? 1));
		}

		/* ----------------------------------------------------------- mapping */
		if ($action === 'save_mapping') {
			$data = read_json($mappingFile, ['cinta' => [], 'proyectos' => []]);
			$projects = $data['proyectos'] ?? [];
			$orig = trim((string)($_POST['original_key'] ?? ''));
			$key = slugify((string)($_POST['key'] ?? '') !== '' ? (string)$_POST['key'] : (string)($_POST['titulo'] ?? ''));
			$titulo = trim((string)($_POST['titulo'] ?? ''));
			if ($titulo === '') throw new RuntimeException('El título es obligatorio.');
			foreach ($projects as $p) {
				if (($p['key'] ?? '') === $key && ($p['key'] ?? '') !== $orig) {
					throw new RuntimeException('Ya existe un proyecto con la clave "' . $key . '". Usa otra.');
				}
			}

			$existing = json_decode((string)($_POST['existing_fotos'] ?? '[]'), true);
			if (!is_array($existing)) $existing = [];
			if (isset($_POST['foto_nombre']) && is_array($_POST['foto_nombre'])) {
				foreach ($_POST['foto_nombre'] as $i => $nombre) {
					if (isset($existing[(int)$i])) {
						$existing[(int)$i]['nombre'] = trim((string)$nombre);
						$existing[(int)$i]['nota'] = trim((string)($_POST['foto_nota'][$i] ?? ''));
						$existing[(int)$i]['alt'] = trim((string)($_POST['foto_alt'][$i] ?? ''));
					}
				}
			}
			$remove = array_map('strval', (array)($_POST['remove_foto'] ?? []));
			$kept = [];
			foreach ($existing as $i => $f) {
				$src = is_array($f) ? (string)($f['src'] ?? '') : (string)$f;
				if (in_array((string)$i, $remove, true)) { delete_upload($src); continue; }
				$kept[(int)$i] = is_array($f) ? $f : ['src' => $src];
			}
			$order = json_decode((string)($_POST['foto_order'] ?? '[]'), true);
			$fotos = apply_photo_order($kept, $order);

			$newName = trim((string)($_POST['new_foto_name'] ?? ''));
			$newAlt = trim((string)($_POST['new_foto_alt'] ?? ''));
			$uploaded = upload_multiple('fotos', 'mapping/' . $key, $key, [
				'nombre' => $newName,
				'nota' => '',
				'alt' => $newAlt !== '' ? $newAlt : $newName,
			]);
			foreach ($uploaded as $u) $fotos[] = $u;

			$item = [
				'key' => $key,
				'num' => trim((string)($_POST['num'] ?? '')),
				'titulo' => $titulo,
				'meta' => trim((string)($_POST['meta'] ?? '')),
				'desc' => (string)($_POST['desc'] ?? ''),
				'fotos' => array_values($fotos),
				'status' => ((string)($_POST['status'] ?? '') === 'draft') ? 'draft' : 'published',
			];

			$current = null;
			foreach ($projects as $p) {
				if (($p['key'] ?? '') === $orig) { $current = $p; break; }
			}
			$oldVideo = (string)($current['video'] ?? '');
			$oldPoster = (string)($current['poster'] ?? '');

			$video = normalize_media_url((string)($_POST['video_url'] ?? ''));
			$videoUploaded = save_uploaded_video('video_file', 'mapping/' . $key . '/video', $key);
			if ($videoUploaded) $video = $videoUploaded;
			if (!empty($_POST['remove_video'])) $video = '';
			$item['video'] = $video;

			$poster = normalize_media_url((string)($_POST['poster_url'] ?? ''));
			$posterMeta = save_uploaded_image('poster_file', 'mapping/' . $key . '/poster', $key);
			if (!$posterMeta) $posterMeta = save_data_url_image((string)($_POST['poster_data'] ?? ''), 'mapping/' . $key . '/poster', $key);
			if ($posterMeta) $poster = $posterMeta['src'];
			if (!empty($_POST['remove_video'])) $poster = '';
			$item['poster'] = $poster;

			$found = false;
			foreach ($projects as $i => $p) {
				if (($orig !== '' && ($p['key'] ?? '') === $orig) || ($orig === '' && ($p['key'] ?? '') === $key)) {
					$projects[$i] = array_merge($p, $item);
					$found = true;
					break;
				}
			}
			if (!$found) array_unshift($projects, $item);
			$data['proyectos'] = $projects;
			write_json($mappingFile, $data, 'guardar_mapping', $titulo . ' (' . $key . ')');
			if ($oldVideo !== '' && $oldVideo !== $video && strpos($oldVideo, '/uploads/') === 0) delete_upload($oldVideo);
			if ($oldPoster !== '' && $oldPoster !== $poster && strpos($oldPoster, '/uploads/') === 0) delete_upload($oldPoster);
			flash('Proyecto de mapping guardado.');
			go('index.php?section=mapping&edit=' . urlencode($key));
		}

		if ($action === 'delete_mapping') {
			$data = read_json($mappingFile, ['cinta' => [], 'proyectos' => []]);
			$key = (string)($_POST['key'] ?? '');
			foreach (($data['proyectos'] ?? []) as $p) {
				if (($p['key'] ?? '') === $key) {
					foreach (($p['fotos'] ?? []) as $f) delete_upload(is_array($f) ? (string)($f['src'] ?? '') : (string)$f);
					if (!empty($p['video'])) delete_upload((string)$p['video']);
					if (!empty($p['poster'])) delete_upload((string)$p['poster']);
				}
			}
			$data['proyectos'] = array_values(array_filter($data['proyectos'] ?? [], fn($p) => ($p['key'] ?? '') !== $key));
			write_json($mappingFile, $data, 'eliminar_mapping', $key);
			flash('Proyecto eliminado (archivos en la papelera).');
			go('index.php?section=mapping');
		}

		if ($action === 'move_mapping') {
			$data = read_json($mappingFile, ['cinta' => [], 'proyectos' => []]);
			$projects = $data['proyectos'] ?? [];
			if (move_in_list($projects, 'key', (string)($_POST['key'] ?? ''), (int)($_POST['dir'] ?? 0))) {
				$data['proyectos'] = $projects;
				write_json($mappingFile, $data, 'reordenar_mapping', (string)($_POST['key'] ?? ''));
				flash('Orden actualizado.');
			}
			go('index.php?section=mapping&q=' . urlencode((string)($_POST['q'] ?? '')));
		}

		/* ------------------------------------------------------ exposiciones */
		if ($action === 'save_expo') {
			$data = read_json($exposFile, ['fotos' => [], 'venues' => []]);
			$venues = $data['venues'] ?? [];
			$venueId = (string)($_POST['venue_id'] ?? '');
			$expoIndex = (string)($_POST['expo_index'] ?? '');
			$title = trim((string)($_POST['title'] ?? ''));
			if ($title === '') throw new RuntimeException('El título es obligatorio.');
			$expo = [
				'title' => $title,
				'date' => trim((string)($_POST['date'] ?? '')),
				'desc' => (string)($_POST['desc'] ?? ''),
				'tags' => array_values(array_filter(array_map('trim', explode(',', (string)($_POST['tags'] ?? ''))))),
				'status' => ((string)($_POST['status'] ?? '') === 'draft') ? 'draft' : 'published',
			];
			if (!empty($_POST['featured'])) $expo['featured'] = true;
			if (!empty($_POST['cartelera'])) $expo['cartelera'] = true;

			$fotoKey = trim((string)($_POST['foto_key'] ?? '')) ?: $title;
			$oldFotoKey = trim((string)($_POST['original_foto_key'] ?? ''));
			$fotos = $data['fotos'] ?? [];
			$existing = json_decode((string)($_POST['existing_fotos'] ?? '[]'), true);
			if (!is_array($existing)) $existing = [];
			if (isset($_POST['foto_name']) && is_array($_POST['foto_name'])) {
				foreach ($_POST['foto_name'] as $i => $nm) {
					if (isset($existing[(int)$i])) {
						$existing[(int)$i]['name'] = trim((string)$nm);
						$existing[(int)$i]['alt'] = trim((string)($_POST['foto_alt'][$i] ?? ''));
					}
				}
			}
			$remove = array_map('strval', (array)($_POST['remove_foto'] ?? []));
			$kept = [];
			foreach ($existing as $i => $f) {
				$src = is_array($f) ? (string)($f['src'] ?? '') : (string)$f;
				if (in_array((string)$i, $remove, true)) { delete_upload($src); continue; }
				$kept[(int)$i] = is_array($f) ? $f : ['src' => $src, 'name' => ''];
			}
			$order = json_decode((string)($_POST['foto_order'] ?? '[]'), true);
			$ordered = apply_photo_order($kept, $order);

			$newName = trim((string)($_POST['new_foto_name'] ?? '')) ?: 'Montaje';
			$newAlt = trim((string)($_POST['new_foto_alt'] ?? ''));
			$uploaded = upload_multiple('fotos', 'exposiciones/' . slugify($fotoKey), slugify($fotoKey), [
				'name' => $newName,
				'alt' => $newAlt !== '' ? $newAlt : $newName,
			]);
			foreach ($uploaded as $u) $ordered[] = $u;

			if ($oldFotoKey !== '' && $oldFotoKey !== $fotoKey) unset($fotos[$oldFotoKey]);
			if (count($ordered)) $fotos[$fotoKey] = array_values($ordered);
			else unset($fotos[$fotoKey]);
			$expo['fotoKey'] = $fotoKey;

			$venueFound = false;
			foreach ($venues as $vi => $v) {
				if (($v['id'] ?? '') === $venueId) {
					$venueFound = true;
					$exps = $v['exhibitions'] ?? [];
					if ($expoIndex !== '' && isset($exps[(int)$expoIndex])) {
						$exps[(int)$expoIndex] = array_merge($exps[(int)$expoIndex], $expo);
					} else {
						array_unshift($exps, $expo);
					}
					$venues[$vi]['exhibitions'] = $exps;
					break;
				}
			}
			if (!$venueFound) throw new RuntimeException('Recinto no encontrado.');
			$data['venues'] = $venues;
			$data['fotos'] = $fotos;
			write_json($exposFile, $data, 'guardar_exposicion', $title . ' (' . $venueId . ')');
			flash('Exposición guardada.');
			go('index.php?section=exposiciones&venue=' . urlencode($venueId));
		}

		if ($action === 'delete_expo') {
			$data = read_json($exposFile, ['fotos' => [], 'venues' => []]);
			$venueId = (string)($_POST['venue_id'] ?? '');
			$expoIndex = (int)($_POST['expo_index'] ?? -1);
			foreach (($data['venues'] ?? []) as $vi => $v) {
				if (($v['id'] ?? '') === $venueId && isset($v['exhibitions'][$expoIndex])) {
					$expo = $v['exhibitions'][$expoIndex];
					$fotoKey = $expo['fotoKey'] ?? ($expo['title'] ?? '');
					foreach (($data['fotos'][$fotoKey] ?? []) as $f) delete_upload(is_array($f) ? (string)($f['src'] ?? '') : (string)$f);
					unset($data['fotos'][$fotoKey]);
					array_splice($data['venues'][$vi]['exhibitions'], $expoIndex, 1);
					break;
				}
			}
			write_json($exposFile, $data, 'eliminar_exposicion', $venueId . ' #' . $expoIndex);
			flash('Exposición eliminada (fotos en la papelera).');
			go('index.php?section=exposiciones&venue=' . urlencode($venueId));
		}

		if ($action === 'move_expo') {
			$data = read_json($exposFile, ['fotos' => [], 'venues' => []]);
			$venueId = (string)($_POST['venue_id'] ?? '');
			$idx = (int)($_POST['expo_index'] ?? -1);
			$dir = (int)($_POST['dir'] ?? 0);
			foreach (($data['venues'] ?? []) as $vi => $v) {
				if (($v['id'] ?? '') === $venueId) {
					$exps = $v['exhibitions'] ?? [];
					$new = $idx + $dir;
					if (isset($exps[$idx]) && isset($exps[$new])) {
						$tmp = $exps[$idx]; $exps[$idx] = $exps[$new]; $exps[$new] = $tmp;
						$data['venues'][$vi]['exhibitions'] = $exps;
						write_json($exposFile, $data, 'reordenar_exposicion', $venueId . ' #' . $idx);
						flash('Orden actualizado.');
					}
					break;
				}
			}
			go('index.php?section=exposiciones&venue=' . urlencode($venueId) . '&q=' . urlencode((string)($_POST['q'] ?? '')));
		}

		/* --------------------------------------------------- respaldos / medios */
		if ($action === 'backup_now') {
			$base = (string)($_POST['base'] ?? '');
			$f = data_file_for_base($base);
			backup_file($f);
			log_change('respaldo_manual', $base);
			flash('Respaldo creado.');
			go('index.php?section=diagnostico');
		}

		if ($action === 'restore_backup') {
			restore_backup((string)($_POST['base'] ?? ''), (string)($_POST['backup'] ?? ''));
			flash('Respaldo restaurado. Se guardó una copia del estado anterior.');
			go('index.php?section=diagnostico');
		}

		if ($action === 'trash_media') {
			$src = (string)($_POST['src'] ?? '');
			if (strpos($src, '/uploads/') !== 0) throw new RuntimeException('Archivo no válido.');
			if (src_usage_count($src) > 0) throw new RuntimeException('Ese archivo está en uso por una entrada. Quita primero la referencia.');
			delete_upload($src);
			log_change('mover_papelera', $src);
			flash('Archivo movido a la papelera.');
			go('index.php?section=medios');
		}

		if ($action === 'restore_trash') {
			restore_trash((string)($_POST['rel'] ?? ''));
			flash('Archivo restaurado.');
			go('index.php?section=medios');
		}

		if ($action === 'purge_trash') {
			$n = purge_trash();
			flash('Papelera vaciada (' . $n . ' archivo(s)).');
			go('index.php?section=medios');
		}
	} catch (Throwable $e) {
		flash($e->getMessage(), 'err');
		go('index.php?section=' . urlencode($section));
	}
}

$flash = get_flash();
$csrf = csrf_token();

function nav_active(string $s, string $section): string { return $s === $section ? ' active' : ''; }
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Panel — José Alejandro Armenta</title>
<style>
  :root { --bg:#0b0a0d; --surface:#151318; --line:#40313b; --text:#e8e6e3; --muted:#a9a3a6; --primary:#b84a63; --ok:#5fa37a; --err:#d46a6a; --warn:#d8a657; }
  *{box-sizing:border-box} body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:var(--bg);color:var(--text);line-height:1.45}
  a{color:var(--primary)} .wrap{max-width:1200px;margin:0 auto;padding:24px}
  .top{display:flex;justify-content:space-between;gap:16px;align-items:center;margin-bottom:24px;border-bottom:1px solid var(--line);padding-bottom:16px}
  h1{margin:0;font-size:22px;font-weight:600} h2{margin:0 0 16px;font-size:18px;font-weight:600} h3{margin:0 0 10px;font-size:15px;font-weight:600}
  .muted{color:var(--muted)} .small{font-size:13px} .tiny{font-size:12px;padding:6px 9px !important}
  .nav{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px}
  .nav a,.btn{display:inline-block;padding:10px 14px;border:1px solid var(--line);background:var(--surface);color:var(--text);text-decoration:none;font-size:13px;cursor:pointer}
  .nav a.active,.btn.primary,.btn.active{background:var(--primary);border-color:var(--primary);color:#fff}
  .btn.danger{border-color:#7a3333;color:#f0b0b0;background:transparent}
  .btn.ghost{background:transparent}
  .grid{display:grid;grid-template-columns:350px 1fr;gap:24px}
  @media(max-width:900px){.grid{grid-template-columns:1fr}}
  .card{background:var(--surface);border:1px solid var(--line);padding:18px}
  label{display:block;font-size:13px;color:var(--muted);margin:0 0 6px}
  input[type=text],input[type=password],input[type=date],input[type=url],input[type=search],textarea,select{width:100%;padding:10px 12px;background:#0f0d11;color:var(--text);border:1px solid var(--line);font:inherit;font-size:14px}
  input[type=file]{font-size:13px;color:var(--muted);max-width:100%}
  textarea{min-height:140px;resize:vertical} textarea.body{min-height:300px;font-family:ui-monospace,monospace;font-size:13px}
  .field{margin-bottom:14px} .row{display:grid;grid-template-columns:1fr 1fr;gap:14px}
  @media(max-width:700px){.row{grid-template-columns:1fr}}
  .list{list-style:none;margin:0;padding:0}
  .list li{border-bottom:1px solid var(--line);display:flex;align-items:flex-start;gap:8px;padding:8px 0}
  .list a{display:block;padding:2px 0;color:var(--text);text-decoration:none;flex:1;min-width:0}
  .list a:hover{color:var(--primary)} .list .meta{font-size:12px;color:var(--muted)}
  .flash{padding:12px 14px;margin-bottom:16px;border:1px solid var(--line)}
  .flash.ok{border-color:#2f5a3f;color:#b8e0c7;background:#122018} .flash.err{border-color:#6a3333;color:#f1caca;background:#201212}
  .thumb{max-width:220px;max-height:160px;object-fit:cover;border:1px solid var(--line);display:block;margin-top:8px}
  .photos{display:flex;flex-wrap:wrap;gap:10px;margin-top:8px}
  .photo{width:165px;background:#100e13;border:1px solid var(--line);padding:8px}
  .photo img{width:100%;height:96px;object-fit:cover;border:1px solid var(--line);display:block;margin-bottom:6px}
  .photo label{font-size:11px;margin-top:4px}
  .actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:16px}
  .login{max-width:440px;margin:10vh auto}
  .note{padding:12px;background:#121016;border:1px solid var(--line);font-size:13px;color:var(--muted);margin-bottom:16px}
  .tag,.pill{display:inline-block;padding:2px 7px;border:1px solid var(--line);font-size:11px;text-transform:uppercase;letter-spacing:.06em}
  .pill.draft,.tag.draft{border-color:#7a6633;color:#e4c780}
  .pill.ok{border-color:#2f5a3f;color:#9fd3b1}.pill.bad{border-color:#6a3333;color:#f1caca}.pill.warn{border-color:#7a6633;color:#e4c780}
  .pager{display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-top:14px}
  .orderbtns{display:flex;gap:4px;margin-bottom:6px}
  .orderbtns button{padding:2px 7px;background:#0f0d11;color:var(--text);border:1px solid var(--line);cursor:pointer;font-size:12px}
  .warn{margin:6px 0 0;padding:8px 10px;border:1px solid #7a6633;background:#1c180f;color:#e4c780;font-size:12px}
  .diag{width:100%;border-collapse:collapse;font-size:13px}
  .diag th,.diag td{border-bottom:1px solid var(--line);padding:7px 6px;text-align:left;vertical-align:top}
  .diag th{color:var(--muted);font-weight:500}
  .media-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px;margin-top:12px}
  .media{border:1px solid var(--line);background:#100e13;padding:8px;font-size:11px;word-break:break-all}
  .media img{width:100%;height:100px;object-fit:cover;display:block;margin-bottom:6px}
  .trash-row{display:flex;gap:10px;align-items:center;border-bottom:1px solid var(--line);padding:6px 0;font-size:12px}
  .trash-row .grow{flex:1;min-width:0;word-break:break-all}
  details.backup{margin:8px 0;border:1px solid var(--line);padding:8px}
  details.backup summary{cursor:pointer;font-size:13px}
  .split{display:grid;grid-template-columns:1fr 1fr;gap:24px}
  @media(max-width:860px){.split{grid-template-columns:1fr}}
  .video-preview{max-width:360px;width:100%;border:1px solid var(--line);display:block;margin-top:8px}
</style>
</head>
<body>
<div class="wrap">
  <div class="top">
    <div>
      <h1>Panel · José Alejandro Armenta</h1>
      <div class="muted small">Contenido sin recompilar · fotos optimizadas al subir · respaldos automáticos</div>
    </div>
    <?php if ($logged): ?>
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <a class="btn ghost tiny" href="/" target="_blank" rel="noopener">Ver sitio ↗</a>
        <form method="post" style="margin:0"><input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="action" value="logout"><button class="btn tiny" type="submit">Salir</button></form>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($flash): ?><div class="flash <?php echo h($flash['type']); ?>"><?php echo h($flash['msg']); ?></div><?php endif; ?>

<?php if (!$logged): ?>
  <div class="card login">
    <h2>Entrar</h2>
    <p class="muted small" style="margin-top:-6px;margin-bottom:16px">Panel privado. Cambia la contraseña en <code>panel/config.php</code>.</p>
    <form method="post" autocomplete="on">
      <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
      <input type="hidden" name="action" value="login">
      <div class="field"><label>Usuario</label><input type="text" name="user" autocomplete="username" required></div>
      <div class="field"><label>Contraseña</label><input type="password" name="pass" autocomplete="current-password" required></div>
      <?php if (defined('PANEL_ACCESS_KEY') && PANEL_ACCESS_KEY !== ''): ?>
        <div class="field"><label>Clave de acceso (segunda capa)</label><input type="password" name="access_key" autocomplete="off" required></div>
      <?php endif; ?>
      <button class="btn primary" type="submit">Entrar</button>
    </form>
  </div>
<?php else: ?>
  <?php
    // Conteos rápidos para el encabezado.
    $navPosts = read_json($bitacoraFile, []);
    $navExpos = read_json($exposFile, ['venues' => []]);
    $navVenues = $navExpos['venues'] ?? [];
    $navTotalExpo = 0;
    foreach ($navVenues as $v) $navTotalExpo += count($v['exhibitions'] ?? []);
    $navMap = read_json($mappingFile, ['proyectos' => []]);
  ?>
  <div class="nav">
    <a class="<?php echo nav_active('bitacora', $section); ?>" href="index.php?section=bitacora">Bitácora · <?php echo count($navPosts); ?></a>
    <a class="<?php echo nav_active('exposiciones', $section); ?>" href="index.php?section=exposiciones">Exposiciones · <?php echo $navTotalExpo; ?></a>
    <a class="<?php echo nav_active('mapping', $section); ?>" href="index.php?section=mapping">Mapping · <?php echo count($navMap['proyectos'] ?? []); ?></a>
    <a class="<?php echo nav_active('medios', $section); ?>" href="index.php?section=medios">Medios y papelera</a>
    <a class="<?php echo nav_active('diagnostico', $section); ?>" href="index.php?section=diagnostico">Diagnóstico</a>
  </div>
  <div class="note">
    Las fotos se enderezan (EXIF), se reducen a 1600 px y se guardan en WebP con variantes 960/480; los datos se respaldan antes de cada cambio.
    Límite actual de subida: <strong><?php echo h(format_bytes(upload_limits()['effective_image_cap'])); ?></strong>.
    Los borradores no aparecen en el sitio, pero el JSON público los contiene: no los uses para material confidencial.
  </div>

<?php
  // ============================================================ BITÁCORA
  if ($section === 'bitacora'):
    $posts = read_json($bitacoraFile, []);
    $q = trim((string)($_GET['q'] ?? ''));
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per = 20;
    $filtered = [];
    foreach ($posts as $p) {
      $hay = ($p['title'] ?? '') . ' ' . ($p['slug'] ?? '') . ' ' . ($p['date'] ?? '') . ' ' . ($p['series'] ?? '');
      if (text_has($hay, $q)) $filtered[] = $p;
    }
    $total = count($filtered);
    $pages = max(1, (int)ceil($total / $per));
    if ($page > $pages) $page = $pages;
    $slice = array_slice($filtered, ($page - 1) * $per, $per);
    $editSlug = (string)($_GET['edit'] ?? '');
    $current = null;
    foreach ($posts as $p) { if (($p['slug'] ?? '') === $editSlug) { $current = $p; break; } }
    if ($editSlug === 'new') $current = ['slug' => '', 'title' => '', 'date' => date('Y-m-d'), 'description' => '', 'image' => '', 'series' => '', 'tags' => [], 'body' => '', 'status' => 'published', 'imageAlt' => ''];
    $params = ['section' => 'bitacora', 'q' => $q];
?>
  <div class="grid">
    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;gap:8px">
        <h2 style="margin:0">Entradas</h2>
        <a class="btn primary tiny" href="index.php?section=bitacora&edit=new">+ Nueva</a>
      </div>
      <form method="get" class="field" style="display:flex;gap:6px;margin-bottom:12px">
        <input type="hidden" name="section" value="bitacora">
        <input type="search" name="q" value="<?php echo h($q); ?>" placeholder="Buscar título, slug, serie…">
        <button class="btn tiny" type="submit">Buscar</button>
      </form>
      <p class="muted small" style="margin:0 0 8px"><?php echo $total; ?> entrada(s)<?php echo $q !== '' ? ' para “' . h($q) . '”' : ''; ?><?php echo $pages > 1 ? ' · página ' . $page . ' de ' . $pages : ''; ?></p>
      <ul class="list">
        <?php foreach ($slice as $p): $st = status_of($p); ?>
          <li>
            <a href="index.php?section=bitacora&edit=<?php echo urlencode((string)$p['slug']); ?>">
              <div><?php echo h($p['title'] ?? $p['slug']); ?> <?php if ($st === 'draft'): ?><span class="tag draft">borrador</span><?php endif; ?></div>
              <div class="meta"><?php echo h($p['date'] ?? ''); ?> <?php echo !empty($p['series']) ? '· ' . h($p['series']) : ''; ?></div>
            </a>
            <form method="post" style="margin:0;display:flex;gap:3px">
              <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="action" value="move_bitacora">
              <input type="hidden" name="slug" value="<?php echo h($p['slug']); ?>"><input type="hidden" name="dir" value="-1"><input type="hidden" name="q" value="<?php echo h($q); ?>"><input type="hidden" name="page" value="<?php echo $page; ?>">
              <button class="btn tiny" type="submit" title="Subir">↑</button>
            </form>
            <form method="post" style="margin:0;display:flex;gap:3px">
              <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="action" value="move_bitacora">
              <input type="hidden" name="slug" value="<?php echo h($p['slug']); ?>"><input type="hidden" name="dir" value="1"><input type="hidden" name="q" value="<?php echo h($q); ?>"><input type="hidden" name="page" value="<?php echo $page; ?>">
              <button class="btn tiny" type="submit" title="Bajar">↓</button>
            </form>
          </li>
        <?php endforeach; ?>
        <?php if (!count($slice)): ?><li><span class="muted small">Sin resultados.</span></li><?php endif; ?>
      </ul>
      <?php echo pager_html($params, $page, $pages); ?>
    </div>

    <div class="card">
      <h2><?php echo $current ? (($editSlug === 'new') ? 'Nueva publicación' : 'Editar publicación') : 'Selecciona una entrada'; ?></h2>
      <?php if ($current): ?>
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
        <input type="hidden" name="action" value="save_bitacora">
        <input type="hidden" name="section" value="bitacora">
        <input type="hidden" name="original_slug" value="<?php echo h($editSlug === 'new' ? '' : $current['slug']); ?>">
        <input type="hidden" name="existing_image" value="<?php echo h($current['image'] ?? ''); ?>">
        <div class="row">
          <div class="field"><label>Título *</label><input type="text" name="title" required value="<?php echo h($current['title'] ?? ''); ?>"></div>
          <div class="field"><label>Slug (URL)</label><input type="text" name="slug" data-original="<?php echo h($current['slug'] ?? ''); ?>" data-warn-target="slug-warn" value="<?php echo h($current['slug'] ?? ''); ?>" placeholder="se-genera-del-titulo">
            <p class="warn" id="slug-warn" hidden>Cambiar el slug crea una URL nueva. La anterior seguirá existiendo como página estática: marca abajo “Crear redirección” si quieres que apunte a la nueva.</p>
          </div>
        </div>
        <div class="row">
          <div class="field"><label>Fecha</label><input type="date" name="date" value="<?php echo h($current['date'] ?? date('Y-m-d')); ?>"></div>
          <div class="field"><label>Serie</label><input type="text" name="series" value="<?php echo h($current['series'] ?? ''); ?>" placeholder="Proceso, Mapping, Exposiciones..."></div>
        </div>
        <div class="row">
          <div class="field"><label>Estado</label><?php echo status_select(status_of($current)); ?></div>
          <div class="field"><label>Texto alternativo de la imagen</label><input type="text" name="imageAlt" value="<?php echo h($current['imageAlt'] ?? ''); ?>" placeholder="Describe la imagen para accesibilidad y SEO"></div>
        </div>
        <div class="field"><label>Descripción corta</label><textarea name="description"><?php echo h($current['description'] ?? ''); ?></textarea></div>
        <div class="field"><label>Etiquetas (separadas por coma)</label><input type="text" name="tags" value="<?php echo h(implode(', ', $current['tags'] ?? [])); ?>"></div>
        <div class="field"><label>Imagen principal (se endereza y optimiza al subir)</label><input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/avif,image/heic,image/heif">
          <?php if (!empty($current['image'])): ?>
            <img class="thumb" src="<?php echo h($current['image']); ?>" alt="">
            <label style="margin-top:8px"><input type="checkbox" name="remove_image" value="1"> Quitar imagen actual</label>
            <?php if (!empty($current['imageWidth'])): ?><div class="muted tiny"><?php echo (int)$current['imageWidth']; ?> × <?php echo (int)$current['imageHeight']; ?> px</div><?php endif; ?>
          <?php endif; ?>
        </div>
        <div class="field"><label>Contenido (Markdown simple: ## subtítulo, **negrita**, *cursiva*, &gt; cita, ![alt](url))</label><textarea class="body" name="body"><?php echo h($current['body'] ?? ''); ?></textarea></div>
        <?php if ($editSlug !== 'new' && $editSlug !== '' && ($current['slug'] ?? '') !== ''): ?>
          <label class="small"><input type="checkbox" name="make_redirect" value="1"> Crear redirección si cambio el slug</label>
        <?php endif; ?>
        <div class="actions">
          <button class="btn primary" type="submit">Guardar publicación</button>
          <?php $previewSlug = $current['slug'] ?? ''; if ($previewSlug !== ''): ?>
            <?php if (status_of($current) === 'published'): ?>
              <a class="btn" href="/bitacora/<?php echo h($previewSlug); ?>/" target="_blank" rel="noopener">Vista pública ↗</a>
            <?php else: ?>
              <a class="btn" href="/bitacora/post/?slug=<?php echo urlencode($previewSlug); ?>" target="_blank" rel="noopener">Vista previa del borrador ↗</a>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </form>
      <?php if ($editSlug !== 'new' && $editSlug !== ''): ?>
        <div class="actions" style="margin-top:10px">
          <form method="post" onsubmit="return confirm('¿Eliminar esta publicación? La imagen irá a la papelera.');" style="margin:0">
            <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
            <input type="hidden" name="action" value="delete_bitacora">
            <input type="hidden" name="section" value="bitacora">
            <input type="hidden" name="slug" value="<?php echo h($current['slug']); ?>">
            <button class="btn danger" type="submit">Eliminar</button>
          </form>
        </div>
      <?php endif; ?>
      <?php else: ?>
        <p class="muted">Elige una entrada a la izquierda o crea una nueva.</p>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php
  // ============================================================ MAPPING
  if ($section === 'mapping'):
    $data = read_json($mappingFile, ['cinta' => [], 'proyectos' => []]);
    $projects = $data['proyectos'] ?? [];
    $q = trim((string)($_GET['q'] ?? ''));
    $filtered = [];
    foreach ($projects as $p) {
      $hay = ($p['titulo'] ?? '') . ' ' . ($p['key'] ?? '') . ' ' . ($p['meta'] ?? '');
      if (text_has($hay, $q)) $filtered[] = $p;
    }
    $editKey = (string)($_GET['edit'] ?? '');
    $current = null;
    foreach ($projects as $p) { if (($p['key'] ?? '') === $editKey) { $current = $p; break; } }
    if ($editKey === 'new') $current = ['key' => '', 'num' => '', 'titulo' => '', 'meta' => '', 'desc' => '', 'fotos' => [], 'videoDir' => '', 'video' => '', 'poster' => '', 'status' => 'published'];
?>
  <div class="grid">
    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;gap:8px">
        <h2 style="margin:0">Proyectos</h2>
        <a class="btn primary tiny" href="index.php?section=mapping&edit=new">+ Nuevo</a>
      </div>
      <form method="get" class="field" style="display:flex;gap:6px;margin-bottom:12px">
        <input type="hidden" name="section" value="mapping">
        <input type="search" name="q" value="<?php echo h($q); ?>" placeholder="Buscar proyecto…">
        <button class="btn tiny" type="submit">Buscar</button>
      </form>
      <ul class="list">
        <?php foreach ($filtered as $p): $st = status_of($p); ?>
          <li>
            <a href="index.php?section=mapping&edit=<?php echo urlencode((string)$p['key']); ?>">
              <div><?php echo h($p['titulo'] ?? $p['key']); ?> <?php if ($st === 'draft'): ?><span class="tag draft">borrador</span><?php endif; ?></div>
              <div class="meta"><?php echo h($p['meta'] ?? ''); ?> · <?php echo count($p['fotos'] ?? []); ?> fotos</div>
            </a>
            <form method="post" style="margin:0"><input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="action" value="move_mapping"><input type="hidden" name="key" value="<?php echo h($p['key']); ?>"><input type="hidden" name="dir" value="-1"><input type="hidden" name="q" value="<?php echo h($q); ?>"><button class="btn tiny" type="submit" title="Subir">↑</button></form>
            <form method="post" style="margin:0"><input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="action" value="move_mapping"><input type="hidden" name="key" value="<?php echo h($p['key']); ?>"><input type="hidden" name="dir" value="1"><input type="hidden" name="q" value="<?php echo h($q); ?>"><button class="btn tiny" type="submit" title="Bajar">↓</button></form>
          </li>
        <?php endforeach; ?>
        <?php if (!count($filtered)): ?><li><span class="muted small">Sin resultados.</span></li><?php endif; ?>
      </ul>
    </div>

    <div class="card">
      <h2><?php echo $current ? (($editKey === 'new') ? 'Nuevo proyecto' : 'Editar proyecto') : 'Selecciona un proyecto'; ?></h2>
      <?php if ($current): $fotos = $current['fotos'] ?? []; ?>
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
        <input type="hidden" name="action" value="save_mapping">
        <input type="hidden" name="section" value="mapping">
        <input type="hidden" name="original_key" value="<?php echo h($editKey === 'new' ? '' : $current['key']); ?>">
        <input type="hidden" name="existing_fotos" value="<?php echo h(json_encode($fotos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>">
        <input type="hidden" name="foto_order" value="<?php echo h(json_encode(array_keys($fotos))); ?>">
        <div class="row">
          <div class="field"><label>Título *</label><input type="text" name="titulo" required value="<?php echo h($current['titulo'] ?? ''); ?>"></div>
          <div class="field"><label>Clave (URL interna)</label><input type="text" name="key" data-original="<?php echo h($current['key'] ?? ''); ?>" data-warn-target="key-warn" value="<?php echo h($current['key'] ?? ''); ?>" placeholder="se-genera-del-titulo">
            <p class="warn" id="key-warn" hidden>Cambiar la clave modifica el ancla /mapping/#… y la carpeta de fotos nuevas. No borra los archivos existentes.</p>
          </div>
        </div>
        <div class="row">
          <div class="field"><label>Número</label><input type="text" name="num" value="<?php echo h($current['num'] ?? ''); ?>" placeholder="00"></div>
          <div class="field"><label>Meta / lugar / fecha</label><input type="text" name="meta" value="<?php echo h($current['meta'] ?? ''); ?>" placeholder="MAT · PRÓXIMA EXPOSICIÓN"></div>
        </div>
        <div class="row">
          <div class="field"><label>Estado</label><?php echo status_select(status_of($current)); ?></div>
          <div class="field"><label>Carpeta de video antigua (solo referencia)</label><input type="text" name="videoDir" value="<?php echo h($current['videoDir'] ?? ''); ?>" placeholder="mapping/mi-proyecto"></div>
        </div>
        <div class="field"><label>Descripción</label><textarea name="desc"><?php echo h($current['desc'] ?? ''); ?></textarea></div>

        <h3>Video y poster</h3>
        <p class="muted small" style="margin-top:-4px">Sube un MP4 <strong>ya optimizado</strong> (960 px, H.264) o pega su URL. El hosting no recomprime video. Si subes el MP4 sin poster, se intentará tomar un fotograma automáticamente en tu navegador.</p>
        <div class="row">
          <div class="field"><label>URL del video (MP4/WebM)</label><input type="text" name="video_url" value="<?php echo h($current['video'] ?? ''); ?>" placeholder="/videos/mapping/mi-proyecto.mp4 o https://…"></div>
          <div class="field"><label>URL del poster</label><input type="text" name="poster_url" value="<?php echo h($current['poster'] ?? ''); ?>" placeholder="/img/… o /uploads/…"></div>
        </div>
        <div class="row">
          <div class="field"><label>O subir video MP4/WebM (máx. <?php echo h(format_bytes(MAX_VIDEO_BYTES)); ?>)</label><input type="file" name="video_file" accept="video/mp4,video/webm" data-video-input></div>
          <div class="field"><label>O subir poster (se optimiza)</label><input type="file" name="poster_file" accept="image/jpeg,image/png,image/webp"></div>
        </div>
        <input type="hidden" name="poster_data" value="">
        <p class="muted tiny" data-poster-status></p>
        <?php if (!empty($current['video'])): ?>
          <video class="video-preview" controls preload="metadata" poster="<?php echo h($current['poster'] ?? ''); ?>" src="<?php echo h($current['video']); ?>"></video>
          <label style="margin-top:8px"><input type="checkbox" name="remove_video" value="1"> Quitar video y poster actuales</label>
        <?php endif; ?>

        <h3 style="margin-top:22px">Fotos del proyecto</h3>
        <div class="photos photo-grid">
          <?php foreach ($fotos as $i => $f): $src = is_array($f) ? ($f['src'] ?? '') : $f; $nom = is_array($f) ? ($f['nombre'] ?? '') : ''; $nota = is_array($f) ? ($f['nota'] ?? '') : ''; $alt = is_array($f) ? ($f['alt'] ?? '') : ''; ?>
            <div class="photo" data-idx="<?php echo (int)$i; ?>">
              <img src="<?php echo h($src); ?>" alt="">
              <div class="orderbtns"><button type="button" class="mv" data-dir="-1" title="Mover antes">←</button><button type="button" class="mv" data-dir="1" title="Mover después">→</button></div>
              <label>Nombre</label><input type="text" name="foto_nombre[<?php echo (int)$i; ?>]" value="<?php echo h($nom); ?>">
              <label>Alt (accesibilidad)</label><input type="text" name="foto_alt[<?php echo (int)$i; ?>]" value="<?php echo h($alt); ?>">
              <label>Nota</label><input type="text" name="foto_nota[<?php echo (int)$i; ?>]" value="<?php echo h($nota); ?>">
              <label><input type="checkbox" name="remove_foto[]" value="<?php echo (int)$i; ?>"> Quitar</label>
            </div>
          <?php endforeach; ?>
          <?php if (!count($fotos)): ?><p class="muted small" style="margin:0">Sin fotos todavía.</p><?php endif; ?>
        </div>
        <div class="row" style="margin-top:12px">
          <div class="field"><label>Agregar fotos (varias; se optimizan al subir)</label><input type="file" name="fotos[]" accept="image/jpeg,image/png,image/webp,image/avif,image/heic,image/heif" multiple></div>
          <div class="field"><label>Nombre para las fotos nuevas</label><input type="text" name="new_foto_name" value="" placeholder="Montaje"></div>
        </div>
        <div class="field"><label>Alt para las fotos nuevas (si lo dejas vacío se usa el nombre)</label><input type="text" name="new_foto_alt" value=""></div>
        <div class="actions">
          <button class="btn primary" type="submit">Guardar proyecto</button>
          <?php if (($current['key'] ?? '') !== ''): ?><a class="btn" href="/mapping/#<?php echo h($current['key']); ?>" target="_blank" rel="noopener">Ver en el sitio ↗</a><?php endif; ?>
        </div>
      </form>
      <?php if ($editKey !== 'new' && $editKey !== ''): ?>
        <div class="actions" style="margin-top:10px">
          <form method="post" onsubmit="return confirm('¿Eliminar este proyecto? Sus archivos irán a la papelera.');" style="margin:0">
            <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
            <input type="hidden" name="action" value="delete_mapping">
            <input type="hidden" name="section" value="mapping">
            <input type="hidden" name="key" value="<?php echo h($current['key']); ?>">
            <button class="btn danger" type="submit">Eliminar</button>
          </form>
        </div>
      <?php endif; ?>
      <?php else: ?>
        <p class="muted">Elige un proyecto o crea uno nuevo.</p>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php
  // ============================================================ EXPOSICIONES
  if ($section === 'exposiciones'):
    $data = read_json($exposFile, ['fotos' => [], 'venues' => []]);
    $venues = $data['venues'] ?? [];
    $fotosAll = $data['fotos'] ?? [];
    $q = trim((string)($_GET['q'] ?? ''));
    $venueId = (string)($_GET['venue'] ?? ($venues[0]['id'] ?? ''));
    $currentVenue = null;
    foreach ($venues as $v) { if (($v['id'] ?? '') === $venueId) { $currentVenue = $v; break; } }
    if (!$currentVenue && count($venues)) { $currentVenue = $venues[0]; $venueId = (string)($currentVenue['id'] ?? ''); }
    $expoIndex = isset($_GET['expo']) ? (string)$_GET['expo'] : '';
    $isNew = ($expoIndex === 'new');
    $current = null;
    if ($isNew) {
      $current = ['title' => '', 'date' => '', 'desc' => '', 'tags' => [], 'fotoKey' => '', 'status' => 'published'];
    } elseif ($expoIndex !== '' && $currentVenue && isset($currentVenue['exhibitions'][(int)$expoIndex])) {
      $current = $currentVenue['exhibitions'][(int)$expoIndex];
    }
    $fotoKey = $current['fotoKey'] ?? ($current['title'] ?? '');
    $currentFotos = ($fotoKey !== '' && isset($fotosAll[$fotoKey]) && is_array($fotosAll[$fotoKey])) ? $fotosAll[$fotoKey] : [];
?>
  <div class="grid">
    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;gap:8px">
        <h2 style="margin:0">Recintos</h2>
        <a class="btn primary tiny" href="index.php?section=exposiciones&venue=<?php echo urlencode($venueId); ?>&expo=new">+ Nueva</a>
      </div>
      <form method="get" class="field" style="display:flex;gap:6px;margin-bottom:12px">
        <input type="hidden" name="section" value="exposiciones">
        <input type="hidden" name="venue" value="<?php echo h($venueId); ?>">
        <input type="search" name="q" value="<?php echo h($q); ?>" placeholder="Buscar exposición…">
        <button class="btn tiny" type="submit">Buscar</button>
      </form>
      <?php foreach ($venues as $v): $vid = (string)($v['id'] ?? ''); $exps = $v['exhibitions'] ?? []; ?>
        <div style="margin-bottom:18px">
          <div style="display:flex;justify-content:space-between;gap:10px;align-items:baseline;border-bottom:1px solid var(--line);padding-bottom:6px;margin-bottom:6px">
            <a href="index.php?section=exposiciones&venue=<?php echo urlencode($vid); ?>" style="color:var(--text);text-decoration:none"><strong><?php echo h($v['short'] ?? $vid); ?></strong> <span class="small muted"><?php echo h($v['name'] ?? ''); ?></span></a>
            <span class="meta small muted"><?php echo count($exps); ?></span>
          </div>
          <ul class="list">
            <?php foreach ($exps as $i => $e): $hay = ($e['title'] ?? '') . ' ' . ($e['date'] ?? '') . ' ' . implode(' ', $e['tags'] ?? []); if (!text_has($hay, $q)) continue; $st = status_of($e); ?>
              <li>
                <a href="index.php?section=exposiciones&venue=<?php echo urlencode($vid); ?>&expo=<?php echo $i; ?>" style="<?php echo ($vid === $venueId && (string)$i === $expoIndex) ? 'color:var(--primary)' : ''; ?>">
                  <div><?php echo h($e['title'] ?? 'Sin título'); ?><?php echo !empty($e['cartelera']) ? ' <span class="small muted">· cartelera</span>' : ''; ?><?php if ($st === 'draft'): ?> <span class="tag draft">borrador</span><?php endif; ?></div>
                  <div class="meta"><?php echo h($e['date'] ?? ''); ?></div>
                </a>
                <form method="post" style="margin:0"><input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="action" value="move_expo"><input type="hidden" name="venue_id" value="<?php echo h($vid); ?>"><input type="hidden" name="expo_index" value="<?php echo $i; ?>"><input type="hidden" name="dir" value="-1"><input type="hidden" name="q" value="<?php echo h($q); ?>"><button class="btn tiny" type="submit" title="Subir">↑</button></form>
                <form method="post" style="margin:0"><input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="action" value="move_expo"><input type="hidden" name="venue_id" value="<?php echo h($vid); ?>"><input type="hidden" name="expo_index" value="<?php echo $i; ?>"><input type="hidden" name="dir" value="1"><input type="hidden" name="q" value="<?php echo h($q); ?>"><button class="btn tiny" type="submit" title="Bajar">↓</button></form>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="card">
      <?php if (!$currentVenue): ?>
        <p class="muted">No hay recintos en el archivo de datos.</p>
      <?php else: ?>
        <h2>
          <?php echo $isNew ? 'Nueva exposición' : ($current ? 'Editar exposición' : 'Selecciona una exposición'); ?>
          <span class="small muted" style="font-weight:400">· <?php echo h($currentVenue['short'] ?? ''); ?></span>
        </h2>
        <?php if ($current): ?>
        <form method="post" enctype="multipart/form-data">
          <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
          <input type="hidden" name="action" value="save_expo">
          <input type="hidden" name="section" value="exposiciones">
          <input type="hidden" name="venue_id" value="<?php echo h($venueId); ?>">
          <input type="hidden" name="expo_index" value="<?php echo $isNew ? '' : h($expoIndex); ?>">
          <input type="hidden" name="original_title" value="<?php echo h($current['title'] ?? ''); ?>">
          <input type="hidden" name="original_foto_key" value="<?php echo h($fotoKey); ?>">
          <input type="hidden" name="existing_fotos" value="<?php echo h(json_encode($currentFotos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>">
          <input type="hidden" name="foto_order" value="<?php echo h(json_encode(array_keys($currentFotos))); ?>">
          <div class="field"><label>Título *</label><input type="text" name="title" required value="<?php echo h($current['title'] ?? ''); ?>"></div>
          <div class="row">
            <div class="field"><label>Fecha / sede (texto)</label><input type="text" name="date" value="<?php echo h($current['date'] ?? ''); ?>" placeholder="MAT / OCT 2023 — ENE 2024"></div>
            <div class="field"><label>Clave de fotos</label><input type="text" name="foto_key" data-original="<?php echo h($fotoKey); ?>" data-warn-target="fotokey-warn" value="<?php echo h($fotoKey); ?>" placeholder="Se genera del título si se deja vacío">
              <p class="warn" id="fotokey-warn" hidden>Cambiar la clave reasigna las fotos a otra clave. Las fotos existentes se conservan, pero revisa que la nueva clave no choque con otra exposición.</p>
            </div>
          </div>
          <div class="row">
            <div class="field"><label>Estado</label><?php echo status_select(status_of($current)); ?></div>
            <div class="field"><label>Etiquetas (separadas por coma)</label><input type="text" name="tags" value="<?php echo h(implode(', ', $current['tags'] ?? [])); ?>"></div>
          </div>
          <div class="field"><label>Descripción</label><textarea name="desc"><?php echo h($current['desc'] ?? ''); ?></textarea></div>
          <div class="row">
            <div class="field"><label><input type="checkbox" name="featured" value="1" <?php echo !empty($current['featured']) ? 'checked' : ''; ?>> Destacada</label></div>
            <div class="field"><label><input type="checkbox" name="cartelera" value="1" <?php echo !empty($current['cartelera']) ? 'checked' : ''; ?>> En cartelera</label></div>
          </div>

          <div class="field"><label>Fotos actuales (marca para quitar)</label>
            <div class="photos photo-grid">
              <?php foreach ($currentFotos as $i => $f): $src = is_array($f) ? ($f['src'] ?? '') : $f; $name = is_array($f) ? ($f['name'] ?? '') : ''; $alt = is_array($f) ? ($f['alt'] ?? '') : ''; ?>
                <div class="photo" data-idx="<?php echo (int)$i; ?>">
                  <img src="<?php echo h($src); ?>" alt="">
                  <div class="orderbtns"><button type="button" class="mv" data-dir="-1" title="Mover antes">←</button><button type="button" class="mv" data-dir="1" title="Mover después">→</button></div>
                  <label>Nombre</label><input type="text" name="foto_name[<?php echo (int)$i; ?>]" value="<?php echo h($name); ?>">
                  <label>Alt (accesibilidad)</label><input type="text" name="foto_alt[<?php echo (int)$i; ?>]" value="<?php echo h($alt); ?>">
                  <label><input type="checkbox" name="remove_foto[]" value="<?php echo (int)$i; ?>"> Quitar</label>
                </div>
              <?php endforeach; ?>
              <?php if (!count($currentFotos)): ?><p class="muted small" style="margin:0">Sin fotos todavía.</p><?php endif; ?>
            </div>
          </div>
          <div class="row">
            <div class="field"><label>Agregar fotos (varias; se optimizan al subir)</label><input type="file" name="fotos[]" accept="image/jpeg,image/png,image/webp,image/avif,image/heic,image/heif" multiple></div>
            <div class="field"><label>Nombre para las fotos nuevas</label><input type="text" name="new_foto_name" value="Montaje" placeholder="Montaje"></div>
          </div>
          <div class="field"><label>Alt para las fotos nuevas (si lo dejas vacío se usa el nombre)</label><input type="text" name="new_foto_alt" value=""></div>

          <div class="actions">
            <button class="btn primary" type="submit">Guardar exposición</button>
            <?php if (!$isNew && $expoIndex !== ''): ?><a class="btn" href="/exposiciones/#seccion-<?php echo h($venueId); ?>" target="_blank" rel="noopener">Ver en el sitio ↗</a><?php endif; ?>
          </div>
        </form>
        <?php if (!$isNew && $expoIndex !== ''): ?>
          <div class="actions" style="margin-top:10px">
            <form method="post" onsubmit="return confirm('¿Eliminar esta exposición? Sus fotos irán a la papelera.');" style="margin:0">
              <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
              <input type="hidden" name="action" value="delete_expo">
              <input type="hidden" name="section" value="exposiciones">
              <input type="hidden" name="venue_id" value="<?php echo h($venueId); ?>">
              <input type="hidden" name="expo_index" value="<?php echo h($expoIndex); ?>">
              <button class="btn danger" type="submit">Eliminar</button>
            </form>
          </div>
        <?php endif; ?>
        <?php else: ?>
          <p class="muted">Elige una exposición de la izquierda o crea una nueva.</p>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php
  // ============================================================ MEDIOS
  if ($section === 'medios'):
    $media = media_library();
    $corpus = '';
    foreach (['bitacora', 'exposiciones', 'mapping'] as $base) {
      $f = data_file_for_base($base);
      if (is_file($f)) $corpus .= @file_get_contents($f) . "\n";
    }
    $q = trim((string)($_GET['q'] ?? ''));
    if ($q !== '') $media = array_values(array_filter($media, fn($m) => text_has($m['rel'], $q)));
    $trash = list_trash();
    $trashSize = 0;
    foreach ($trash as $t) $trashSize += (int)$t['size'];
?>
  <div class="split">
    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px">
        <h2 style="margin:0">Biblioteca de medios</h2>
        <form method="get" style="display:flex;gap:6px;margin:0">
          <input type="hidden" name="section" value="medios">
          <input type="search" name="q" value="<?php echo h($q); ?>" placeholder="Filtrar archivo…">
          <button class="btn tiny" type="submit">Filtrar</button>
        </form>
      </div>
      <p class="muted small"><?php echo count($media); ?> archivo(s) en /uploads/. Solo puedes mover a la papelera los que no estén referenciados en bitácora, exposiciones o mapping.</p>
      <div class="media-grid">
        <?php foreach ($media as $m): $uses = src_usage_count($m['src'], $corpus); ?>
          <div class="media">
            <?php if ($m['isImage']): ?><a href="<?php echo h($m['src']); ?>" target="_blank" rel="noopener"><img src="<?php echo h($m['src']); ?>" alt="" loading="lazy"></a><?php endif; ?>
            <div><?php echo h($m['rel']); ?></div>
            <div class="muted"><?php echo h(format_bytes($m['size'])); ?> · <?php echo date('d/m/Y H:i', (int)$m['mtime']); ?></div>
            <div><?php echo $uses > 0 ? '<span class="pill ok">en uso (' . $uses . ')</span>' : '<span class="pill warn">sin referencia</span>'; ?></div>
            <?php if ($uses === 0): ?>
              <form method="post" onsubmit="return confirm('¿Mover este archivo a la papelera?');" style="margin-top:6px">
                <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="action" value="trash_media"><input type="hidden" name="section" value="medios"><input type="hidden" name="src" value="<?php echo h($m['src']); ?>">
                <button class="btn danger tiny" type="submit">Mover a papelera</button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <?php if (!count($media)): ?><p class="muted small">No hay archivos.</p><?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px">
        <h2 style="margin:0">Papelera</h2>
        <?php if (count($trash)): ?>
          <form method="post" onsubmit="return confirm('¿Vaciar la papelera definitivamente? No se puede deshacer.');" style="margin:0">
            <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="action" value="purge_trash"><input type="hidden" name="section" value="medios">
            <button class="btn danger tiny" type="submit">Vaciar papelera</button>
          </form>
        <?php endif; ?>
      </div>
      <p class="muted small"><?php echo count($trash); ?> archivo(s) · <?php echo h(format_bytes($trashSize)); ?>. Nada se borra de golpe: puedes restaurar.</p>
      <?php foreach ($trash as $t): ?>
        <div class="trash-row">
          <div class="grow"><?php echo h($t['original']); ?><br><span class="muted"><?php echo h(format_bytes($t['size'])); ?> · <?php echo date('d/m/Y H:i', (int)$t['mtime']); ?></span></div>
          <form method="post" style="margin:0">
            <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="action" value="restore_trash"><input type="hidden" name="section" value="medios"><input type="hidden" name="rel" value="<?php echo h($t['path']); ?>">
            <button class="btn tiny" type="submit">Restaurar</button>
          </form>
        </div>
      <?php endforeach; ?>
      <?php if (!count($trash)): ?><p class="muted small">La papelera está vacía.</p><?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php
  // ============================================================ DIAGNÓSTICO
  if ($section === 'diagnostico'):
    $d = diagnostics();
    $warn = [];
    if (!$d['gd']) $warn[] = 'GD no está habilitado: el panel no puede optimizar imágenes.';
    if ($d['gd'] && !$d['gd_webp']) $warn[] = 'GD no tiene WebP: se guardará JPG (sin variantes 480/960).';
    if (!$d['exif']) $warn[] = 'EXIF no está disponible: las fotos verticales de celular pueden salir acostadas.';
    if (!$d['imagick']) $warn[] = 'Imagick no está disponible: no se podrán subir HEIC/HEIF de iPhone (convierte a JPG).';
    elseif (!$d['imagick_heic']) $warn[] = 'Imagick no reporta soporte HEIC: sube JPG si la foto viene de iPhone.';
    if (!$d['data_writable']) $warn[] = 'La carpeta data/ no tiene escritura: no se podrá guardar ni respaldar.';
    if (!$d['uploads_writable']) $warn[] = 'La carpeta uploads/ no tiene escritura: no se podrán subir fotos.';
    if ($d['limits']['upload_max_filesize'] > 0 && $d['limits']['upload_max_filesize'] < 8 * 1024 * 1024) $warn[] = 'upload_max_filesize es bajo (' . format_bytes($d['limits']['upload_max_filesize']) . '). Recomendado: 12M o más.';
    if ($d['limits']['post_max_size'] > 0 && $d['limits']['post_max_size'] < 24 * 1024 * 1024) $warn[] = 'post_max_size es bajo (' . format_bytes($d['limits']['post_max_size']) . '). Recomendado: 24M o más para varias fotos.';
    if (!$d['https']) $warn[] = 'La conexión no se detecta como HTTPS. El hosting debería forzarlo.';
    if ($d['plain_pass']) $warn[] = 'La contraseña está en texto en config.php. Mejor usa PANEL_PASS_HASH con password_hash().';
    if (!$d['access_key']) $warn[] = 'No hay clave de acceso extra (PANEL_ACCESS_KEY). Es opcional, pero añade una segunda capa.';
?>
  <div class="card">
    <h2>Diagnóstico del servidor</h2>
    <?php if (count($warn)): ?>
      <div class="flash err" style="margin-bottom:16px">
        <strong>Revisa esto:</strong>
        <ul style="margin:8px 0 0 18px"><?php foreach ($warn as $w): ?><li><?php echo h($w); ?></li><?php endforeach; ?></ul>
      </div>
    <?php else: ?>
      <div class="flash ok">Todo lo esencial está en orden.</div>
    <?php endif; ?>

    <div class="split">
      <div>
        <h3>Entorno</h3>
        <table class="diag">
          <tr><th>PHP</th><td><?php echo h($d['php']); ?> · <?php echo h($d['sapi']); ?></td></tr>
          <tr><th>Servidor</th><td><?php echo h($d['server']); ?></td></tr>
          <tr><th>HTTPS</th><td><?php echo $d['https'] ? '<span class="pill ok">sí</span>' : '<span class="pill bad">no</span>'; ?></td></tr>
          <tr><th>Ruta del panel</th><td><?php echo h($d['panel_path']); ?></td></tr>
          <tr><th>Espacio libre</th><td><?php echo $d['free_space'] === false ? 'desconocido' : h(format_bytes($d['free_space'])); ?></td></tr>
          <tr><th>Clave extra / IPs</th><td><?php echo $d['access_key'] ? 'clave activa' : 'sin clave'; ?> · <?php echo $d['allow_ips'] ? 'lista de IPs activa' : 'sin lista de IPs'; ?></td></tr>
        </table>
      </div>
      <div>
        <h3>Extensiones</h3>
        <table class="diag">
          <tr><th>GD</th><td><?php echo $d['gd'] ? '<span class="pill ok">sí</span>' : '<span class="pill bad">no</span>'; ?></td></tr>
          <tr><th>GD WebP / AVIF</th><td><?php echo $d['gd_webp'] ? 'WebP sí' : 'WebP no'; ?> · <?php echo $d['gd_avif'] ? 'AVIF sí' : 'AVIF no'; ?></td></tr>
          <tr><th>Imagick</th><td><?php echo $d['imagick'] ? '<span class="pill ok">sí</span>' : '<span class="pill bad">no</span>'; ?> · HEIC <?php echo $d['imagick_heic'] ? 'sí' : 'no'; ?> · AVIF <?php echo $d['imagick_avif'] ? 'sí' : 'no'; ?></td></tr>
          <tr><th>EXIF</th><td><?php echo $d['exif'] ? '<span class="pill ok">sí</span>' : '<span class="pill bad">no</span>'; ?></td></tr>
          <tr><th>Fileinfo / mbstring</th><td><?php echo $d['fileinfo'] ? 'sí' : 'no'; ?> / <?php echo $d['mbstring'] ? 'sí' : 'no'; ?></td></tr>
        </table>
      </div>
    </div>

    <h3 style="margin-top:22px">Límites de subida</h3>
    <table class="diag">
      <tr><th>upload_max_filesize</th><td><?php echo h(format_bytes($d['limits']['upload_max_filesize'])); ?></td></tr>
      <tr><th>post_max_size</th><td><?php echo h(format_bytes($d['limits']['post_max_size'])); ?></td></tr>
      <tr><th>Máximo efectivo por imagen</th><td><strong><?php echo h(format_bytes($d['limits']['effective_image_cap'])); ?></strong></td></tr>
      <tr><th>max_file_uploads</th><td><?php echo (int)$d['limits']['max_file_uploads']; ?></td></tr>
      <tr><th>memory_limit / max_execution_time</th><td><?php echo h(format_bytes($d['limits']['memory_limit'])); ?> / <?php echo (int)$d['limits']['max_execution_time']; ?> s</td></tr>
    </table>

    <h3 style="margin-top:22px">Archivos de datos</h3>
    <table class="diag">
      <tr><th>Archivo</th><th>Estado</th><th>JSON</th><th>Escritura</th><th>Tamaño</th><th>Respaldos</th><th></th></tr>
      <?php foreach ($d['data'] as $row): ?>
        <tr>
          <td><?php echo h($row['base']); ?>.json</td>
          <td><?php echo $row['exists'] ? '<span class="pill ok">ok</span>' : '<span class="pill bad">falta</span>'; ?></td>
          <td><?php echo $row['valid'] ? 'válido' : '<span class="pill bad">inválido</span>'; ?></td>
          <td><?php echo $row['writable'] ? 'sí' : '<span class="pill bad">no</span>'; ?></td>
          <td><?php echo h(format_bytes($row['size'])); ?></td>
          <td><?php echo (int)$row['backups']; ?></td>
          <td>
            <?php if ($row['exists']): ?>
              <form method="post" style="margin:0"><input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="action" value="backup_now"><input type="hidden" name="base" value="<?php echo h($row['base']); ?>"><button class="btn tiny" type="submit">Respaldar ahora</button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>

    <h3 style="margin-top:22px">Respaldos</h3>
    <?php foreach (['bitacora', 'exposiciones', 'mapping'] as $base): $backups = list_backups($base); ?>
      <details class="backup">
        <summary><?php echo h($base); ?>.json · <?php echo count($backups); ?> respaldo(s)</summary>
        <?php foreach (array_slice($backups, 0, 12) as $b): ?>
          <div class="trash-row">
            <div class="grow"><?php echo h($b['name']); ?><br><span class="muted"><?php echo date('d/m/Y H:i:s', (int)$b['mtime']); ?> · <?php echo h(format_bytes($b['size'])); ?></span></div>
            <form method="post" onsubmit="return confirm('¿Restaurar este respaldo? El estado actual se guardará antes.');" style="margin:0">
              <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="action" value="restore_backup"><input type="hidden" name="section" value="diagnostico"><input type="hidden" name="base" value="<?php echo h($base); ?>"><input type="hidden" name="backup" value="<?php echo h($b['name']); ?>">
              <button class="btn tiny" type="submit">Restaurar</button>
            </form>
          </div>
        <?php endforeach; ?>
        <?php if (!count($backups)): ?><p class="muted small">Todavía no hay respaldos.</p><?php endif; ?>
      </details>
    <?php endforeach; ?>

    <h3 style="margin-top:22px">Últimos cambios</h3>
    <div style="max-height:320px;overflow:auto">
      <table class="diag">
        <tr><th>Fecha</th><th>Acción</th><th>Detalle</th><th>Usuario</th></tr>
        <?php foreach (read_changes(40) as $c): ?>
          <tr>
            <td><?php echo h(date('d/m/Y H:i', strtotime((string)($c['at'] ?? 'now')))); ?></td>
            <td><?php echo h($c['action'] ?? ''); ?></td>
            <td><?php echo h($c['detail'] ?? ''); ?></td>
            <td><?php echo h($c['user'] ?? ''); ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!count(read_changes(1))): ?><tr><td colspan="4" class="muted">Sin cambios registrados.</td></tr><?php endif; ?>
      </table>
    </div>
  </div>
<?php endif; ?>
<?php endif; ?>
</div>

<script>
(function(){
  // Aviso al cambiar slug / clave / fotoKey.
  document.querySelectorAll('[data-warn-target]').forEach(function(inp){
    var target = document.getElementById(inp.dataset.warnTarget);
    if (!target) return;
    var original = inp.dataset.original || '';
    var update = function(){
      target.hidden = original === '' || inp.value.trim() === original;
    };
    inp.addEventListener('input', update);
    update();
  });

  // Reordenar fotos dentro del formulario.
  document.querySelectorAll('.photo-grid').forEach(function(grid){
    var form = grid.closest('form');
    var orderInput = form ? form.querySelector('input[name="foto_order"]') : null;
    function sync(){
      if (!orderInput) return;
      var order = Array.prototype.map.call(grid.querySelectorAll('.photo[data-idx]'), function(el){ return Number(el.dataset.idx); });
      orderInput.value = JSON.stringify(order);
    }
    grid.addEventListener('click', function(ev){
      var btn = ev.target.closest('.mv');
      if (!btn) return;
      ev.preventDefault();
      var card = btn.closest('.photo');
      var dir = Number(btn.dataset.dir);
      if (!card) return;
      if (dir < 0 && card.previousElementSibling) grid.insertBefore(card, card.previousElementSibling);
      if (dir > 0 && card.nextElementSibling) grid.insertBefore(card.nextElementSibling, card);
      sync();
    });
    if (form) form.addEventListener('submit', sync);
  });

  // Poster automático desde el primer fotograma del video elegido.
  var vf = document.querySelector('[data-video-input]');
  if (vf) {
    var form = vf.closest('form');
    var pd = form ? form.querySelector('input[name="poster_data"]') : null;
    var status = form ? form.querySelector('[data-poster-status]') : null;
    vf.addEventListener('change', function(){
      var file = vf.files && vf.files[0];
      if (!file || !pd) return;
      if (status) status.textContent = 'Generando poster desde el video…';
      var v = document.createElement('video');
      v.preload = 'metadata';
      v.muted = true;
      v.playsInline = true;
      var url = URL.createObjectURL(file);
      v.src = url;
      v.addEventListener('loadeddata', function(){
        try { v.currentTime = Math.min(1, (v.duration || 2) / 3); } catch (e) {}
      });
      v.addEventListener('seeked', function(){
        try {
          var w = Math.min(1600, v.videoWidth || 1280);
          var h = Math.max(1, Math.round(w * (v.videoHeight || 720) / (v.videoWidth || 1280)));
          var c = document.createElement('canvas');
          c.width = w; c.height = h;
          c.getContext('2d').drawImage(v, 0, 0, w, h);
          pd.value = c.toDataURL('image/jpeg', 0.86);
          if (status) status.textContent = 'Poster generado. Se guardará al enviar el formulario (si no subes otro poster).';
        } catch (e) {
          if (status) status.textContent = 'No se pudo generar el poster automáticamente; sube una imagen de poster.';
        }
        URL.revokeObjectURL(url);
      });
      v.addEventListener('error', function(){
        if (status) status.textContent = 'No se pudo leer el video para generar el poster; sube una imagen de poster.';
        URL.revokeObjectURL(url);
      });
    });
  }
})();
</script>
</body>
</html>
