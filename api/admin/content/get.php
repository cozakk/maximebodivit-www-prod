<?php

$config = require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../content_store.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['GET']);
require_method('GET');
require_admin_auth($config);

$page = (string) ($_GET['page'] ?? '');

try {
  $pdo = db($config);
  ensure_page_content_schema($pdo);
  $content = get_page_content_with_draft($pdo, $page);
  send_json([
    'pageKey' => trim($page),
    'content' => $content['content'] ?? null,
    'updatedAt' => $content['updatedAt'] ?? null,
    'draft' => $content['draft'] ?? null,
    'draftUpdatedAt' => $content['draftUpdatedAt'] ?? null
  ]);
} catch (InvalidArgumentException $e) {
  send_json(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
  $payload = ['error' => 'content_fetch_failed'];
  if (($config['APP_ENV'] ?? 'prod') !== 'prod') {
    $payload['detail'] = $e->getMessage();
  }
  send_json($payload, 500);
}
