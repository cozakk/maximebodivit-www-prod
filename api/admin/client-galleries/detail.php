<?php

// Admin : une galerie, ses photos et la selection du client
$config = require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../client_gallery.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['GET']);
require_method('GET');
require_admin_auth($config);
client_private_headers();

try {
  $pdo = db($config);
  ensure_client_gallery_schema($pdo);
  $gallery = find_client_gallery($pdo, (int) ($_GET['id'] ?? 0));
  if (!$gallery) {
    send_json(['error' => 'gallery_not_found'], 404);
    exit;
  }
  send_json([
    'gallery' => serialize_client_gallery($gallery, true),
    'photos' => array_map('serialize_client_photo', list_client_gallery_photos($pdo, (int) $gallery['id']))
  ]);
} catch (Throwable $e) {
  send_json(['error' => 'client_gallery_detail_failed'], 500);
}
