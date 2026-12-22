<?php

// Admin : suppression d'une galerie client et de toutes ses photos (fichiers compris)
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
  $id = (int) (get_json_body()['id'] ?? 0);
  if (!find_client_gallery($pdo, $id)) {
    send_json(['error' => 'gallery_not_found'], 404);
    exit;
  }
  $pdo->prepare('DELETE FROM client_gallery_photos WHERE gallery_id = ?')->execute([$id]);
  $pdo->prepare('DELETE FROM client_galleries WHERE id = ?')->execute([$id]);
  delete_client_gallery_files($id);
  send_json(['ok' => true]);
} catch (Throwable $e) {
  send_json(['error' => 'client_gallery_delete_failed'], 500);
}
