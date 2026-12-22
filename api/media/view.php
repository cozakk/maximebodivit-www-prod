<?php

$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../mariage_gallery.php';

apply_security_headers();
apply_cors($config, false);
handle_options(['GET']);
require_method('GET');

$id = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
  send_json(['error' => 'invalid_id'], 400);
  exit;
}

try {
  $pdo = db($config);
  ensure_media_schema($pdo);
  $media = find_media_record($pdo, $id);

  if (!$media) {
    send_json(['error' => 'not_found'], 404);
    exit;
  }

  $path = media_resolve_file_path((string) $media['storage_key']);
  if (!$path || !is_file($path)) {
    send_json(['error' => 'file_not_found'], 404);
    exit;
  }

  $publicFilename = media_public_filename((string) $media['original_name'], (string) $media['mime_type']);
  $mimeType = (string) $media['mime_type'];

  // Taille web demandee (?w=480 / 960 / 1600, ?fmt=avif) : generee une fois puis servie depuis le cache
  $requestedWidth = (int) ($_GET['w'] ?? 0);
  if ($requestedWidth > 0) {
    $variant = media_build_variant($path, $id, $requestedWidth, strtolower((string) ($_GET['fmt'] ?? 'webp')));
    if ($variant) {
      [$path, $mimeType] = $variant;
      $publicFilename = pathinfo($publicFilename, PATHINFO_FILENAME) . '-' . $requestedWidth . '.' . pathinfo($path, PATHINFO_EXTENSION);
    }
  }

  header('Content-Type: ' . $mimeType);
  header('Content-Length: ' . filesize($path));
  header('Cache-Control: public, max-age=31536000');
  header('Content-Disposition: inline; filename="' . $publicFilename . '"');
  readfile($path);
  exit;
} catch (Throwable $e) {
  $payload = ['error' => 'media_fetch_failed'];
  if (($config['APP_ENV'] ?? 'prod') !== 'prod') {
    $payload['detail'] = $e->getMessage();
  }
  send_json($payload, 500);
}
