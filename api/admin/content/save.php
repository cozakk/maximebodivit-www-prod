<?php

$config = require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../content_store.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['POST']);
require_method('POST');
require_admin_auth($config);
require_csrf_token();

$body = get_json_body();
$page = (string) ($body['page'] ?? '');
$content = $body['content'] ?? null;
// publish (defaut, comportement historique) | draft | discard
$mode = (string) ($body['mode'] ?? 'publish');
if (!in_array($mode, ['publish', 'draft', 'discard'], true)) {
  send_json(['error' => 'invalid_mode'], 400);
  exit;
}
if ($mode !== 'discard' && !is_array($content)) {
  send_json(['error' => 'invalid_content'], 400);
  exit;
}

try {
  $pdo = db($config);
  ensure_page_content_schema($pdo);
  if ($mode === 'publish') {
    save_page_content($pdo, $page, $content);
  } elseif ($mode === 'draft') {
    save_page_draft($pdo, $page, $content);
  } else {
    discard_page_draft($pdo, $page);
  }
  $saved = get_page_content_with_draft($pdo, $page);
  send_json([
    'ok' => true,
    'mode' => $mode,
    'pageKey' => trim($page),
    'content' => $saved['content'] ?? null,
    'updatedAt' => $saved['updatedAt'] ?? null,
    'draft' => $saved['draft'] ?? null,
    'draftUpdatedAt' => $saved['draftUpdatedAt'] ?? null
  ]);
} catch (InvalidArgumentException $e) {
  send_json(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
  $payload = ['error' => 'content_save_failed'];
  if (($config['APP_ENV'] ?? 'prod') !== 'prod') {
    $payload['detail'] = $e->getMessage();
  }
  send_json($payload, 500);
}
