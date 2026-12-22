<?php

function ensure_media_schema(PDO $pdo): void
{
  static $ensured = false;

  if ($ensured) {
    return;
  }

  $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

  if ($driver === 'sqlite') {
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS media (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        storage_key TEXT NOT NULL UNIQUE,
        original_name TEXT NOT NULL,
        mime_type TEXT NOT NULL,
        file_size INTEGER NOT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now'))
      )"
    );
  } else {
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS media (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        storage_key VARCHAR(255) NOT NULL UNIQUE,
        original_name VARCHAR(255) NOT NULL,
        mime_type VARCHAR(100) NOT NULL,
        file_size BIGINT UNSIGNED NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
  }

  $ensured = true;
}

function media_uploads_root(): string
{
  return __DIR__ . '/data/uploads';
}

function media_legacy_mariage_gallery_root(): string
{
  return __DIR__ . '/data/uploads/mariage-gallery';
}

function ensure_media_upload_scope_dir(string $scope): string
{
  $scope = trim($scope, '/');
  $dir = media_uploads_root() . '/' . $scope;

  if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
    throw new RuntimeException('upload_dir_unavailable');
  }

  return $dir;
}

function media_extension_from_mime(string $mimeType, string $fallback = 'jpg'): string
{
  $map = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'image/avif' => 'avif'
  ];

  return $map[$mimeType] ?? $fallback;
}

function slugify_media_name(string $value): string
{
  $normalized = trim($value);

  if ($normalized === '') {
    return 'image';
  }

  if (function_exists('iconv')) {
    $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $normalized);
    if ($ascii !== false) {
      $normalized = $ascii;
    }
  }

  $normalized = strtolower($normalized);
  $normalized = preg_replace('/[^a-z0-9]+/', '-', $normalized) ?? '';
  $normalized = trim($normalized, '-');

  return $normalized !== '' ? substr($normalized, 0, 120) : 'image';
}

function media_public_filename(string $originalName, string $mimeType): string
{
  $baseName = pathinfo($originalName, PATHINFO_FILENAME);
  $slug = slugify_media_name($baseName);
  $fallbackExtension = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
  $extension = media_extension_from_mime($mimeType, $fallbackExtension !== '' ? $fallbackExtension : 'jpg');

  return $slug . '.' . $extension;
}

function build_media_storage_key(string $originalName, string $mimeType, string $scope = 'mariage-gallery'): string
{
  $publicFilename = media_public_filename($originalName, $mimeType);
  $baseName = pathinfo($publicFilename, PATHINFO_FILENAME);
  $extension = pathinfo($publicFilename, PATHINFO_EXTENSION);
  $suffix = bin2hex(random_bytes(6));

  return trim($scope, '/') . '/' . date('Y/m') . '/' . $baseName . '-' . $suffix . '.' . $extension;
}

function media_public_url(int $mediaId, string $originalName, string $mimeType, string $segment = 'files'): string
{
  return '/media/' . trim($segment, '/') . '/' . $mediaId . '-' . media_public_filename($originalName, $mimeType);
}

function media_resolve_file_path(string $storageKey): ?string
{
  $normalized = ltrim($storageKey, '/');
  $candidates = [
    media_uploads_root() . '/' . $normalized,
    media_legacy_mariage_gallery_root() . '/' . $normalized
  ];

  foreach ($candidates as $candidate) {
    if (is_file($candidate)) {
      return $candidate;
    }
  }

  return null;
}

function media_delete_file_by_key(string $storageKey): void
{
  $path = media_resolve_file_path($storageKey);

  if ($path && is_file($path)) {
    @unlink($path);
  }
}

// ---- Tailles web a la demande (api/media/view.php?id=..&w=480&fmt=avif), mises en cache dans uploads/_variants

function media_variant_widths(): array
{
  return [32, 480, 960, 1600];
}

function media_variants_root(): string
{
  return media_uploads_root() . '/_variants';
}

function media_delete_variants(int $mediaId): void
{
  foreach (glob(media_variants_root() . '/' . $mediaId . '-*') ?: [] as $file) {
    @unlink($file);
  }
}

// Largeur / hauteur d'une image stockee (0 si inconnues)
function media_image_dimensions(string $storageKey): array
{
  $path = $storageKey !== '' ? media_resolve_file_path($storageKey) : null;
  $size = $path ? @getimagesize($path) : false;

  return [
    'width' => $size ? (int) $size[0] : 0,
    'height' => $size ? (int) $size[1] : 0
  ];
}

// Retourne [chemin, type mime] de la version redimensionnee, ou null (GD absent, format non lu...)
function media_build_variant(string $sourcePath, int $mediaId, int $width, string $format): ?array
{
  if (!function_exists('imagecreatefromstring') || !in_array($width, media_variant_widths(), true)) {
    return null;
  }

  if ($format === 'avif' && !function_exists('imageavif')) {
    $format = 'webp';
  }
  if ($format !== 'avif') {
    $format = 'webp';
  }
  if (!function_exists($format === 'avif' ? 'imageavif' : 'imagewebp')) {
    return null;
  }

  $mime = 'image/' . $format;
  $target = media_variants_root() . '/' . $mediaId . '-' . $width . '.' . $format;
  if (is_file($target) && filemtime($target) >= filemtime($sourcePath)) {
    return [$target, $mime];
  }

  $data = @file_get_contents($sourcePath);
  $source = $data !== false ? @imagecreatefromstring($data) : false;
  if (!$source) {
    return null;
  }

  $sourceWidth = imagesx($source);
  $sourceHeight = imagesy($source);
  $targetWidth = min($width, $sourceWidth);
  $targetHeight = max(1, (int) round($sourceHeight * $targetWidth / max(1, $sourceWidth)));

  $resized = imagecreatetruecolor($targetWidth, $targetHeight);
  imagealphablending($resized, false);
  imagesavealpha($resized, true);
  imagecopyresampled($resized, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);
  imagedestroy($source);

  if (!is_dir(media_variants_root()) && !@mkdir(media_variants_root(), 0775, true) && !is_dir(media_variants_root())) {
    imagedestroy($resized);
    return null;
  }

  // Ecriture dans un fichier temporaire puis renommage : pas de fichier a moitie ecrit servi a un autre visiteur
  $temporary = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
  $quality = $width <= 32 ? 40 : 74;
  $written = $format === 'avif' ? @imageavif($resized, $temporary, 52, 6) : @imagewebp($resized, $temporary, $quality);
  imagedestroy($resized);

  if (!$written || !is_file($temporary) || filesize($temporary) === 0) {
    @unlink($temporary);
    return null;
  }

  @rename($temporary, $target);

  return is_file($target) ? [$target, $mime] : null;
}

function store_uploaded_media(PDO $pdo, array $file, string $scope = 'mariage-gallery'): array
{
  ensure_media_schema($pdo);

  $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
  if ($error === UPLOAD_ERR_NO_FILE) {
    throw new InvalidArgumentException('image_required');
  }
  if ($error !== UPLOAD_ERR_OK) {
    throw new RuntimeException('image_upload_failed');
  }

  $tmpPath = (string) ($file['tmp_name'] ?? '');
  if ($tmpPath === '' || !is_file($tmpPath)) {
    throw new RuntimeException('image_temp_missing');
  }

  $size = (int) ($file['size'] ?? 0);
  if ($size <= 0) {
    throw new InvalidArgumentException('image_required');
  }
  if ($size > 12 * 1024 * 1024) {
    throw new InvalidArgumentException('image_too_large');
  }

  $finfo = new finfo(FILEINFO_MIME_TYPE);
  $mimeType = (string) ($finfo->file($tmpPath) ?: 'application/octet-stream');
  $allowedTypes = [
    'image/jpeg' => true,
    'image/png' => true,
    'image/webp' => true,
    'image/avif' => true
  ];

  if (!isset($allowedTypes[$mimeType])) {
    throw new InvalidArgumentException('image_type_not_supported');
  }

  $originalName = basename((string) ($file['name'] ?? 'image'));
  $originalName = mb_substr($originalName, 0, 255);
  $storageKey = build_media_storage_key($originalName, $mimeType, $scope);
  $targetPath = media_uploads_root() . '/' . $storageKey;
  $targetDir = dirname($targetPath);

  ensure_media_upload_scope_dir($scope);

  if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
    throw new RuntimeException('upload_dir_unavailable');
  }

  if (!move_uploaded_file($tmpPath, $targetPath)) {
    throw new RuntimeException('image_move_failed');
  }

  $stmt = $pdo->prepare('INSERT INTO media (storage_key, original_name, mime_type, file_size) VALUES (?, ?, ?, ?)');

  try {
    $stmt->execute([$storageKey, $originalName, $mimeType, $size]);
  } catch (Throwable $e) {
    @unlink($targetPath);
    throw $e;
  }

  $media = find_media_record($pdo, (int) $pdo->lastInsertId());

  if (!$media) {
    throw new RuntimeException('media_create_failed');
  }

  return $media;
}

function find_media_record(PDO $pdo, int $id): ?array
{
  ensure_media_schema($pdo);

  $stmt = $pdo->prepare('SELECT id, storage_key, original_name, mime_type, file_size, created_at FROM media WHERE id = ? LIMIT 1');
  $stmt->execute([$id]);
  $row = $stmt->fetch();

  return $row ?: null;
}

function serialize_media_record(array $row, string $segment = 'files'): array
{
  return [
    'id' => (int) $row['id'],
    'storageKey' => (string) $row['storage_key'],
    'originalName' => (string) $row['original_name'],
    'mimeType' => (string) $row['mime_type'],
    'fileSize' => (int) $row['file_size'],
    'imageUrl' => media_public_url((int) $row['id'], (string) $row['original_name'], (string) $row['mime_type'], $segment),
    'createdAt' => (string) ($row['created_at'] ?? '')
  ];
}
