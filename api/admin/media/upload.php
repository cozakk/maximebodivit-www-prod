<?php

$config = require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../media_store.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['POST']);
require_method('POST');
require_admin_auth($config);
require_csrf_token();

try {
  $pdo = db($config);
  ensure_media_schema($pdo);

  $scope = trim((string) ($_POST['scope'] ?? 'site-content'));
  if ($scope === '') {
    $scope = 'site-content';
  }

  $media = store_uploaded_media($pdo, $_FILES['file'] ?? [], $scope);

  send_json([
    'ok' => true,
    'item' => serialize_media_record($media, 'files')
  ]);
} catch (InvalidArgumentException $e) {
  send_json(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
  $payload = ['error' => 'media_upload_failed'];
  if (($config['APP_ENV'] ?? 'prod') !== 'prod') {
    $payload['detail'] = $e->getMessage();
  }
  send_json($payload, 500);
}
