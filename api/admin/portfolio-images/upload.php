<?php

$config = require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../portfolio_gallery.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['POST']);
require_method('POST');
require_admin_auth($config);
require_csrf_token();

$pdo = null;
$newMediaId = 0;

try {
  $pdo = db($config);
  ensure_portfolio_gallery_schema($pdo);

  $categoryKey = validate_portfolio_category_key((string) ($_POST['categoryKey'] ?? ''));
  $upload = store_uploaded_media($pdo, $_FILES['image'] ?? [], portfolio_media_scope($categoryKey));
  $newMediaId = (int) $upload['id'];

  $stmt = $pdo->prepare('INSERT INTO portfolio_images (category_key, media_id) VALUES (?, ?)');
  $stmt->execute([$categoryKey, $newMediaId]);

  $item = find_portfolio_image($pdo, (int) $pdo->lastInsertId());

  send_json([
    'ok' => true,
    'item' => $item ? serialize_portfolio_image($item) : null
  ]);
} catch (InvalidArgumentException $e) {
  if ($newMediaId > 0 && $pdo instanceof PDO) {
    delete_portfolio_media_if_orphaned($pdo, $newMediaId);
  }
  send_json(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
  if ($newMediaId > 0 && $pdo instanceof PDO) {
    delete_portfolio_media_if_orphaned($pdo, $newMediaId);
  }

  $payload = ['error' => 'portfolio_upload_failed'];
  if (($config['APP_ENV'] ?? 'prod') !== 'prod') {
    $payload['detail'] = $e->getMessage();
  }
  send_json($payload, 500);
}
