<?php

// Espace client prive : galeries protegees par mot de passe (mariages, shootings).
// Photos HD stockees dans api/data/uploads/client-galleries/<id>/ (dossier interdit au web, voir api/data/.htaccess),
// servies uniquement par les scripts api/client/*.php apres verification de la session ou d'un lien signe.

require_once __DIR__ . '/media_store.php';

const CLIENT_SESSION_NAME = 'mb_client';
const CLIENT_LOGIN_MAX_ATTEMPTS = 8;
const CLIENT_LOGIN_WINDOW_MINUTES = 15;
const CLIENT_DOWNLOAD_LINK_MINUTES = 30;
const CLIENT_PHOTO_MAX_BYTES = 60 * 1024 * 1024;
const CLIENT_VARIANT_WIDTHS = [480, 960, 1600];

function ensure_client_gallery_schema(PDO $pdo): void
{
  static $ensured = false;

  if ($ensured) {
    return;
  }

  $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

  if ($driver === 'sqlite') {
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS client_galleries (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        slug TEXT NOT NULL UNIQUE,
        title TEXT NOT NULL,
        client_name TEXT NOT NULL DEFAULT '',
        message TEXT NOT NULL DEFAULT '',
        password_hash TEXT NOT NULL,
        expires_at TEXT NULL,
        allow_download INTEGER NOT NULL DEFAULT 1,
        is_active INTEGER NOT NULL DEFAULT 1,
        last_visit_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now')),
        updated_at TEXT NOT NULL DEFAULT (datetime('now'))
      )"
    );
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS client_gallery_photos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        gallery_id INTEGER NOT NULL,
        storage_key TEXT NOT NULL,
        original_name TEXT NOT NULL,
        mime_type TEXT NOT NULL,
        file_size INTEGER NOT NULL,
        width INTEGER NOT NULL DEFAULT 0,
        height INTEGER NOT NULL DEFAULT 0,
        sort_order INTEGER NOT NULL DEFAULT 0,
        is_favorite INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL DEFAULT (datetime('now'))
      )"
    );
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_client_gallery_photos_gallery ON client_gallery_photos (gallery_id, sort_order)');
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS client_gallery_attempts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ip_hash TEXT NOT NULL,
        attempted_at TEXT NOT NULL DEFAULT (datetime('now'))
      )"
    );
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_client_gallery_attempts_ip ON client_gallery_attempts (ip_hash, attempted_at)');
  } else {
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS client_galleries (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(80) NOT NULL UNIQUE,
        title VARCHAR(190) NOT NULL,
        client_name VARCHAR(190) NOT NULL DEFAULT '',
        message TEXT NULL,
        password_hash VARCHAR(255) NOT NULL,
        expires_at DATE NULL,
        allow_download TINYINT(1) NOT NULL DEFAULT 1,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        last_visit_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS client_gallery_photos (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        gallery_id BIGINT UNSIGNED NOT NULL,
        storage_key VARCHAR(255) NOT NULL,
        original_name VARCHAR(255) NOT NULL,
        mime_type VARCHAR(100) NOT NULL,
        file_size BIGINT UNSIGNED NOT NULL,
        width INT UNSIGNED NOT NULL DEFAULT 0,
        height INT UNSIGNED NOT NULL DEFAULT 0,
        sort_order INT NOT NULL DEFAULT 0,
        is_favorite TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_client_gallery_photos_gallery (gallery_id, sort_order),
        CONSTRAINT fk_client_gallery_photos_gallery FOREIGN KEY (gallery_id) REFERENCES client_galleries(id) ON DELETE CASCADE
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS client_gallery_attempts (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        ip_hash CHAR(64) NOT NULL,
        attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_client_gallery_attempts_ip (ip_hash, attempted_at)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
  }

  $ensured = true;
}

// ---- Reponses : jamais en cache partage, jamais indexees
function client_private_headers(): void
{
  header('X-Robots-Tag: noindex, nofollow, noarchive');
  header('Cache-Control: private, no-store');
}

function client_gallery_root(int $galleryId): string
{
  return media_uploads_root() . '/client-galleries/' . $galleryId;
}

function client_slugify(string $value): string
{
  $value = trim($value);
  if (function_exists('iconv')) {
    $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
    if ($ascii !== false) {
      $value = $ascii;
    }
  }
  $value = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $value));
  return substr(trim($value, '-'), 0, 60);
}

// Adresse difficile a deviner : nom lisible + suffixe aleatoire (ex. mariage-julie-thomas-7f3k2q)
function client_generate_slug(PDO $pdo, string $title): string
{
  $base = client_slugify($title) ?: 'galerie';
  for ($i = 0; $i < 5; $i++) {
    $slug = $base . '-' . substr(bin2hex(random_bytes(4)), 0, 6);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM client_galleries WHERE slug = ?');
    $stmt->execute([$slug]);
    if ((int) $stmt->fetchColumn() === 0) {
      return $slug;
    }
  }
  throw new RuntimeException('slug_generation_failed');
}

function find_client_gallery_by_slug(PDO $pdo, string $slug): ?array
{
  $stmt = $pdo->prepare('SELECT * FROM client_galleries WHERE slug = ? LIMIT 1');
  $stmt->execute([trim($slug)]);
  $row = $stmt->fetch();
  return $row ?: null;
}

function find_client_gallery(PDO $pdo, int $id): ?array
{
  $stmt = $pdo->prepare('SELECT * FROM client_galleries WHERE id = ? LIMIT 1');
  $stmt->execute([$id]);
  $row = $stmt->fetch();
  return $row ?: null;
}

function client_gallery_is_expired(array $gallery): bool
{
  $expires = trim((string) ($gallery['expires_at'] ?? ''));
  if ($expires === '') {
    return false;
  }
  // Valable jusqu'a la fin du jour indique
  return strtotime(substr($expires, 0, 10) . ' 23:59:59') < time();
}

function client_gallery_is_open(array $gallery): bool
{
  return (int) $gallery['is_active'] === 1 && !client_gallery_is_expired($gallery);
}

function list_client_gallery_photos(PDO $pdo, int $galleryId, bool $onlyFavorites = false): array
{
  $sql = 'SELECT * FROM client_gallery_photos WHERE gallery_id = ?' . ($onlyFavorites ? ' AND is_favorite = 1' : '') . ' ORDER BY sort_order ASC, id ASC';
  $stmt = $pdo->prepare($sql);
  $stmt->execute([$galleryId]);
  return $stmt->fetchAll() ?: [];
}

function find_client_gallery_photo(PDO $pdo, int $galleryId, int $photoId): ?array
{
  $stmt = $pdo->prepare('SELECT * FROM client_gallery_photos WHERE id = ? AND gallery_id = ? LIMIT 1');
  $stmt->execute([$photoId, $galleryId]);
  $row = $stmt->fetch();
  return $row ?: null;
}

function client_photo_path(array $photo): ?string
{
  $path = media_uploads_root() . '/' . ltrim((string) $photo['storage_key'], '/');
  return is_file($path) ? $path : null;
}

function serialize_client_photo(array $photo): array
{
  return [
    'id' => (int) $photo['id'],
    'name' => (string) $photo['original_name'],
    'width' => (int) $photo['width'],
    'height' => (int) $photo['height'],
    'fileSize' => (int) $photo['file_size'],
    'isFavorite' => (int) $photo['is_favorite'] === 1
  ];
}

function serialize_client_gallery(array $gallery, bool $forAdmin = false): array
{
  $data = [
    'slug' => (string) $gallery['slug'],
    'title' => (string) $gallery['title'],
    'clientName' => (string) $gallery['client_name'],
    'message' => (string) ($gallery['message'] ?? ''),
    'expiresAt' => $gallery['expires_at'] ? substr((string) $gallery['expires_at'], 0, 10) : null,
    'allowDownload' => (int) $gallery['allow_download'] === 1
  ];
  if ($forAdmin) {
    $data += [
      'id' => (int) $gallery['id'],
      'isActive' => (int) $gallery['is_active'] === 1,
      'isExpired' => client_gallery_is_expired($gallery),
      'lastVisitAt' => $gallery['last_visit_at'] ?? null,
      'createdAt' => (string) $gallery['created_at'],
      'updatedAt' => (string) $gallery['updated_at']
    ];
  }
  return $data;
}

// ---- Session client (separee de celle de l'admin)
function start_client_session(): void
{
  if (session_status() === PHP_SESSION_ACTIVE) {
    return;
  }
  session_name(CLIENT_SESSION_NAME);
  session_set_cookie_params(get_session_cookie_config());
  session_start();
}

function client_session_has_access(int $galleryId): bool
{
  start_client_session();
  $allowed = $_SESSION['client_galleries'] ?? [];
  return is_array($allowed) && !empty($allowed[$galleryId]);
}

function client_session_grant(int $galleryId): void
{
  start_client_session();
  session_regenerate_id(true);
  $allowed = is_array($_SESSION['client_galleries'] ?? null) ? $_SESSION['client_galleries'] : [];
  $allowed[$galleryId] = time();
  $_SESSION['client_galleries'] = $allowed;
}

// Galerie ouverte ET session autorisee, sinon reponse d'erreur et arret
function require_client_gallery_access(PDO $pdo, string $slug): array
{
  $gallery = $slug !== '' ? find_client_gallery_by_slug($pdo, $slug) : null;
  if (!$gallery || (int) $gallery['is_active'] !== 1) {
    send_json(['error' => 'gallery_not_found'], 404);
    exit;
  }
  if (client_gallery_is_expired($gallery)) {
    send_json(['error' => 'gallery_expired'], 410);
    exit;
  }
  if (!client_session_has_access((int) $gallery['id'])) {
    send_json(['error' => 'unauthorized'], 401);
    exit;
  }
  return $gallery;
}

// ---- Limite des essais de mot de passe (par adresse IP)
function client_ip_hash(array $config): string
{
  return hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . (string) ($config['ANALYTICS_SALT'] ?? ''));
}

function client_login_blocked(PDO $pdo, array $config): bool
{
  $since = gmdate('Y-m-d H:i:s', time() - CLIENT_LOGIN_WINDOW_MINUTES * 60);
  $stmt = $pdo->prepare('SELECT COUNT(*) FROM client_gallery_attempts WHERE ip_hash = ? AND attempted_at >= ?');
  $stmt->execute([client_ip_hash($config), $since]);
  return (int) $stmt->fetchColumn() >= CLIENT_LOGIN_MAX_ATTEMPTS;
}

function client_record_failed_login(PDO $pdo, array $config): void
{
  $pdo->prepare('INSERT INTO client_gallery_attempts (ip_hash, attempted_at) VALUES (?, ?)')->execute([client_ip_hash($config), gmdate('Y-m-d H:i:s')]);
  // Menage des vieux essais
  $pdo->prepare('DELETE FROM client_gallery_attempts WHERE attempted_at < ?')->execute([gmdate('Y-m-d H:i:s', time() - 86400)]);
}

// ---- Liens de telechargement temporaires (signes, sans session : utilisables par un gestionnaire de telechargement)
function client_download_secret(array $config): string
{
  $secret = (string) ($config['CLIENT_DOWNLOAD_SECRET'] ?? '');
  if ($secret !== '') {
    return $secret;
  }
  // Repli : derive des secrets deja presents dans la configuration
  return hash('sha256', 'client-downloads|' . (string) ($config['ANALYTICS_SALT'] ?? '') . '|' . (string) ($config['DB_PASSWORD'] ?? '') . '|' . __DIR__);
}

function client_sign_download(array $config, int $galleryId, string $scope, int $expires): string
{
  return hash_hmac('sha256', $galleryId . '|' . $scope . '|' . $expires, client_download_secret($config));
}

function client_verify_download(array $config, int $galleryId, string $scope, int $expires, string $signature): bool
{
  if ($expires < time()) {
    return false;
  }
  return hash_equals(client_sign_download($config, $galleryId, $scope, $expires), $signature);
}

// ---- Tailles d'affichage (WebP, cache dans le dossier de la galerie)
function client_photo_variant(array $photo, int $width): ?string
{
  if (!in_array($width, CLIENT_VARIANT_WIDTHS, true) || !function_exists('imagecreatefromstring') || !function_exists('imagewebp')) {
    return null;
  }
  $source = client_photo_path($photo);
  if (!$source) {
    return null;
  }
  $dir = client_gallery_root((int) $photo['gallery_id']) . '/_variants';
  $target = $dir . '/' . (int) $photo['id'] . '-' . $width . '.webp';
  if (is_file($target) && filemtime($target) >= filemtime($source)) {
    return $target;
  }
  if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
    return null;
  }
  $image = @imagecreatefromstring((string) @file_get_contents($source));
  if (!$image) {
    return null;
  }
  $image = client_apply_exif_orientation($image, $source);
  $sourceWidth = imagesx($image);
  $sourceHeight = imagesy($image);
  $targetWidth = min($width, $sourceWidth);
  $targetHeight = max(1, (int) round($sourceHeight * $targetWidth / max(1, $sourceWidth)));
  $resized = imagecreatetruecolor($targetWidth, $targetHeight);
  imagecopyresampled($resized, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);
  imagedestroy($image);
  $temporary = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
  $written = @imagewebp($resized, $temporary, $width <= 480 ? 72 : 80);
  imagedestroy($resized);
  if (!$written || !is_file($temporary)) {
    @unlink($temporary);
    return null;
  }
  @rename($temporary, $target);
  return is_file($target) ? $target : null;
}

// Photos d'appareil : l'orientation est souvent dans les donnees EXIF, pas dans les pixels
function client_apply_exif_orientation($image, string $path)
{
  if (!function_exists('exif_read_data')) {
    return $image;
  }
  $exif = @exif_read_data($path);
  $orientation = (int) ($exif['Orientation'] ?? 1);
  $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
  if ($angle !== 0) {
    $rotated = imagerotate($image, $angle, 0);
    if ($rotated) {
      imagedestroy($image);
      return $rotated;
    }
  }
  return $image;
}

// Envoie un fichier (affichage ou telechargement) puis arrete le script
function client_send_file(string $path, string $mime, string $filename, bool $attachment): void
{
  client_private_headers();
  // Tailles d'affichage : gardees dans le cache du navigateur du client uniquement (prive), le temps de la visite
  if (!$attachment && $mime === 'image/webp') {
    header('Cache-Control: private, max-age=86400');
  }
  header('Content-Type: ' . $mime);
  header('Content-Length: ' . filesize($path));
  $safeName = str_replace(['"', "\r", "\n"], '', $filename);
  header('Content-Disposition: ' . ($attachment ? 'attachment' : 'inline') . '; filename="' . $safeName . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
  if (ob_get_level()) {
    ob_end_clean();
  }
  readfile($path);
  exit;
}

// ---- Envoi d'une photo HD depuis l'admin
function store_client_gallery_photo(PDO $pdo, array $gallery, array $file): array
{
  $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
  if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
    throw new InvalidArgumentException('photo_too_large');
  }
  if ($error !== UPLOAD_ERR_OK) {
    throw new InvalidArgumentException('photo_required');
  }
  $tmpPath = (string) ($file['tmp_name'] ?? '');
  $size = (int) ($file['size'] ?? 0);
  if ($tmpPath === '' || !is_file($tmpPath) || $size <= 0) {
    throw new InvalidArgumentException('photo_required');
  }
  if ($size > CLIENT_PHOTO_MAX_BYTES) {
    throw new InvalidArgumentException('photo_too_large');
  }
  $mime = (string) ((new finfo(FILEINFO_MIME_TYPE))->file($tmpPath) ?: '');
  $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
  if (!isset($extensions[$mime])) {
    throw new InvalidArgumentException('photo_type_not_supported');
  }

  $originalName = mb_substr(basename((string) ($file['name'] ?? 'photo')), 0, 200);
  $baseName = client_slugify(pathinfo($originalName, PATHINFO_FILENAME)) ?: 'photo';
  $relative = 'client-galleries/' . (int) $gallery['id'] . '/' . $baseName . '-' . bin2hex(random_bytes(6)) . '.' . $extensions[$mime];
  $target = media_uploads_root() . '/' . $relative;
  if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
    throw new RuntimeException('upload_dir_unavailable');
  }
  if (!move_uploaded_file($tmpPath, $target)) {
    throw new RuntimeException('photo_move_failed');
  }

  $dimensions = @getimagesize($target) ?: [0, 0];
  // Photo tournee (EXIF 6 / 8) : largeur et hauteur inversees a l'affichage
  if (function_exists('exif_read_data') && $mime === 'image/jpeg') {
    $orientation = (int) ((@exif_read_data($target))['Orientation'] ?? 1);
    if (in_array($orientation, [5, 6, 7, 8], true)) {
      $dimensions = [$dimensions[1], $dimensions[0]];
    }
  }
  $order = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM client_gallery_photos WHERE gallery_id = ' . (int) $gallery['id'])->fetchColumn();

  $stmt = $pdo->prepare(
    'INSERT INTO client_gallery_photos (gallery_id, storage_key, original_name, mime_type, file_size, width, height, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
  );
  try {
    $stmt->execute([(int) $gallery['id'], $relative, $originalName, $mime, $size, (int) $dimensions[0], (int) $dimensions[1], $order]);
  } catch (Throwable $e) {
    @unlink($target);
    throw $e;
  }
  return find_client_gallery_photo($pdo, (int) $gallery['id'], (int) $pdo->lastInsertId()) ?? [];
}

function delete_client_photo_files(array $photo): void
{
  $path = client_photo_path($photo);
  if ($path) {
    @unlink($path);
  }
  foreach (glob(client_gallery_root((int) $photo['gallery_id']) . '/_variants/' . (int) $photo['id'] . '-*') ?: [] as $variant) {
    @unlink($variant);
  }
}

function delete_client_gallery_files(int $galleryId): void
{
  $root = client_gallery_root($galleryId);
  if (!is_dir($root)) {
    return;
  }
  $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
  foreach ($items as $item) {
    $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
  }
  @rmdir($root);
}

// "64M" (php.ini) -> octets
function client_ini_bytes(string $value): int
{
  $value = trim($value);
  if ($value === '') {
    return PHP_INT_MAX;
  }
  $number = (float) $value;
  $unit = strtolower(substr($value, -1));
  $factor = ['g' => 1024 ** 3, 'm' => 1024 ** 2, 'k' => 1024][$unit] ?? 1;
  return (int) ($number * $factor);
}
