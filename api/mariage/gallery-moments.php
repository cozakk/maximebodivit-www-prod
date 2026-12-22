<?php

$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../mariage_gallery.php';

apply_security_headers();
apply_cors($config, false);
handle_options(['GET']);
require_method('GET');

try {
  $pdo = db($config);
  ensure_mariage_gallery_schema($pdo);

  send_json([
    'data' => list_gallery_moments($pdo, true)
  ]);
} catch (Throwable $e) {
  $payload = ['error' => 'gallery_fetch_failed'];
  if (($config['APP_ENV'] ?? 'prod') !== 'prod') {
    $payload['detail'] = $e->getMessage();
  }
  send_json($payload, 500);
}
