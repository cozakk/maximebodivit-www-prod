<?php

// Contenu d'une galerie ouverte : infos, photos, selection du client
$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../client_gallery.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['GET']);
require_method('GET');
client_private_headers();

try {
  $pdo = db($config);
  ensure_client_gallery_schema($pdo);
  $gallery = require_client_gallery_access($pdo, trim((string) ($_GET['slug'] ?? '')));
  $photos = array_map('serialize_client_photo', list_client_gallery_photos($pdo, (int) $gallery['id']));
  send_json([
    'gallery' => serialize_client_gallery($gallery),
    'photos' => $photos,
    'totalSize' => array_sum(array_column($photos, 'fileSize'))
  ]);
} catch (Throwable $e) {
  send_json(['error' => 'client_gallery_failed'], 500);
}
