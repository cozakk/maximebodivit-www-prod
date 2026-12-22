<?php

$config = require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../mariage_gallery.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['POST']);
require_method('POST');
require_admin_auth($config);
require_csrf_token();

$body = get_json_body();
$id = (int) ($body['id'] ?? 0);

if ($id <= 0) {
  send_json(['error' => 'invalid_id'], 400);
  exit;
}

try {
  $pdo = db($config);
  ensure_mariage_gallery_schema($pdo);
  $existing = find_gallery_moment($pdo, $id);

  if (!$existing) {
    send_json(['error' => 'not_found'], 404);
    exit;
  }

  $stmt = $pdo->prepare('DELETE FROM gallery_moments WHERE id = ?');
  $stmt->execute([$id]);
  delete_media_if_orphaned($pdo, (int) $existing['cover_media_id']);

  send_json(['ok' => true]);
} catch (Throwable $e) {
  $payload = ['error' => 'gallery_delete_failed'];
  if (($config['APP_ENV'] ?? 'prod') !== 'prod') {
    $payload['detail'] = $e->getMessage();
  }
  send_json($payload, 500);
}
