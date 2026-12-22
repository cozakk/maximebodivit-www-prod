<?php

// Telechargement ZIP des photos HD, via un lien signe et limite dans le temps (download-link.php)
$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../client_gallery.php';
require_once __DIR__ . '/../zip_stream.php';

apply_security_headers();
require_method('GET');
client_private_headers();

try {
  $galleryId = (int) ($_GET['g'] ?? 0);
  $scope = ($_GET['scope'] ?? '') === 'favorites' ? 'favorites' : 'all';
  $expires = (int) ($_GET['exp'] ?? 0);
  $signature = (string) ($_GET['sig'] ?? '');
  if (!client_verify_download($config, $galleryId, $scope, $expires, $signature)) {
    send_json(['error' => 'link_expired_or_invalid'], 403);
    exit;
  }

  $pdo = db($config);
  ensure_client_gallery_schema($pdo);
  $gallery = find_client_gallery($pdo, $galleryId);
  if (!$gallery || !client_gallery_is_open($gallery) || (int) $gallery['allow_download'] !== 1) {
    send_json(['error' => 'gallery_unavailable'], 410);
    exit;
  }

  // Fichiers de l'archive (noms uniques)
  $files = [];
  $used = [];
  foreach (list_client_gallery_photos($pdo, $galleryId, $scope === 'favorites') as $photo) {
    $path = client_photo_path($photo);
    if (!$path) {
      continue;
    }
    $name = (string) $photo['original_name'];
    $base = pathinfo($name, PATHINFO_FILENAME);
    $extension = pathinfo($name, PATHINFO_EXTENSION);
    for ($i = 2; isset($used[strtolower($name)]); $i++) {
      $name = $base . '-' . $i . ($extension !== '' ? '.' . $extension : '');
    }
    $used[strtolower($name)] = true;
    $files[] = [$path, $name];
  }
  if (!$files) {
    send_json(['error' => 'no_photos'], 404);
    exit;
  }

  @set_time_limit(0);
  while (ob_get_level()) {
    ob_end_clean();
  }

  $total = array_sum(array_map(static fn(array $file): int => (int) filesize($file[0]), $files));
  $zip = new ZipStream($total, count($files));
  $archiveName = (client_slugify((string) $gallery['title']) ?: 'galerie') . ($scope === 'favorites' ? '-selection' : '') . '.zip';
  ZipStream::sendHeaders($archiveName);
  header('Content-Length: ' . ZipStream::predictSize($files, $zip->isZip64()));
  foreach ($files as [$path, $name]) {
    $zip->addFile($path, $name);
  }
  $zip->finish();
  exit;
} catch (Throwable $e) {
  if (!headers_sent()) {
    send_json(['error' => 'client_zip_failed'], 500);
  }
}
