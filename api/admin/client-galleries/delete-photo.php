<?php

// Admin : suppression d'une photo d'une galerie client
$config = require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../client_gallery.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['POST']);
require_method('POST');
require_admin_auth($config);
require_csrf_token();
client_private_headers();

try {
  $pdo = db($config);
  ensure_client_gallery_schema($pdo);
  $body = get_json_body();
  $photo = find_client_gallery_photo($pdo, (int) ($body['galleryId'] ?? 0), (int) ($body['photoId'] ?? 0));
  if (!$photo) {
    send_json(['error' => 'photo_not_found'], 404);
    exit;
  }
  $pdo->prepare('DELETE FROM client_gallery_photos WHERE id = ?')->execute([(int) $photo['id']]);
  delete_client_photo_files($photo);
  send_json(['ok' => true]);
} catch (Throwable $e) {
  send_json(['error' => 'client_photo_delete_failed'], 500);
}
