<?php

// Admin : miniature d'une photo de galerie client (?gallery=..&id=..&w=480)
$config = require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../client_gallery.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['GET']);
require_method('GET');
require_admin_auth($config);
session_write_close();

try {
  $pdo = db($config);
  ensure_client_gallery_schema($pdo);
  $photo = find_client_gallery_photo($pdo, (int) ($_GET['gallery'] ?? 0), (int) ($_GET['id'] ?? 0));
  $path = $photo ? client_photo_path($photo) : null;
  if (!$photo || !$path) {
    send_json(['error' => 'photo_not_found'], 404);
    exit;
  }
  $width = in_array((int) ($_GET['w'] ?? 480), CLIENT_VARIANT_WIDTHS, true) ? (int) $_GET['w'] : 480;
  $variant = client_photo_variant($photo, $width);
  if ($variant) {
    client_send_file($variant, 'image/webp', 'apercu.webp', false);
  }
  client_send_file($path, (string) $photo['mime_type'], (string) $photo['original_name'], false);
} catch (Throwable $e) {
  send_json(['error' => 'client_photo_failed'], 500);
}
