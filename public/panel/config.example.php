<?php
// Plantilla de configuración del panel privado ARM.
// Copia este archivo a config.php y pon tus credenciales reales.
// config.php NO se sube al repositorio (está en .gitignore).
// Este archivo está protegido por .htaccess (no se sirve por web).

define('PANEL_USER', 'TU_USUARIO');

// Opción 1 (simple): contraseña en texto.
define('PANEL_PASS', 'TU-CLAVE');

// Opción 2 (recomendada): comenta la línea de PANEL_PASS y descomenta esta,
// poniendo el hash que devuelve password_hash('tu-clave', PASSWORD_DEFAULT).
// define('PANEL_PASS_HASH', '$2y$10$...');

// Segunda capa opcional: si defines una clave aquí, el login pedirá también
// esa "clave de acceso". Déjala vacía para no usarla.
define('PANEL_ACCESS_KEY', '');

// Lista blanca opcional de IPs. Si tiene elementos, solo esas IPs entran.
define('PANEL_ALLOW_IPS', []);

// Minutos de inactividad antes de cerrar la sesión sola.
define('PANEL_IDLE_SECONDS', 2 * 60 * 60);

// Límite de intentos de login por IP.
define('LOGIN_MAX_FAILS', 6);
define('LOGIN_LOCK_BASE', 60); // segundos; crece con cada intento extra

define('SITE_URL', 'https://jose-alejandro-armenta-aguila.genesysarts.com');

define('DATA_DIR', __DIR__ . '/../data');
define('UPLOAD_DIR', __DIR__ . '/../uploads');
define('BACKUP_DIR', DATA_DIR . '/.backups');
define('SECURITY_DIR', DATA_DIR . '/.security');
define('TRASH_DIR', UPLOAD_DIR . '/.trash');

define('MAX_IMAGE_BYTES', 20 * 1024 * 1024); // 20 MB
define('MAX_VIDEO_BYTES', 96 * 1024 * 1024); // 96 MB
define('MAX_EDGE', 1600);
define('VARIANT_WIDTHS', [960, 480]);
define('JPEG_QUALITY', 82);
define('WEBP_QUALITY', 82);

// Cuántos respaldos se conservan por archivo de datos.
define('BACKUP_KEEP', 30);
