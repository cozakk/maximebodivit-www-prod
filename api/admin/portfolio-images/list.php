<?php

$config = require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../portfolio_gallery.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['GET']);
require_method('GET');
require_admin_auth($config);

try {
  $pdo = db($config);
  ensure_portfolio_gallery_schema($pdo);

  send_json([
    'data' => list_portfolio_images($pdo)
  ]);
} catch (Throwable $e) {
  $payload = ['error' => 'portfolio_fetch_failed'];
  if (($config['APP_ENV'] ?? 'prod') !== 'prod') {
    $payload['detail'] = $e->getMessage();
  }
  send_json($payload, 500);
}
