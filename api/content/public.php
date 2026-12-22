<?php

$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../content_store.php';

apply_security_headers();
apply_cors($config, false);
handle_options(['GET']);
require_method('GET');

$page = (string) ($_GET['page'] ?? '');

try {
  $pdo = db($config);
  ensure_page_content_schema($pdo);
  $content = get_page_content($pdo, $page);
  // Apercu du brouillon : reserve a un admin connecte (?preview=1)
  if (($_GET['preview'] ?? '') === '1') {
    start_admin_session($config);
    if (!empty($_SESSION['admin_id'])) {
      $withDraft = get_page_content_with_draft($pdo, $page);
      if ($withDraft && $withDraft['draft'] !== null) {
        header('Cache-Control: no-store');
        send_json([
          'pageKey' => trim($page),
          'content' => $withDraft['draft'],
          'updatedAt' => $withDraft['draftUpdatedAt'],
          'isDraft' => true
        ]);
        exit;
      }
    }
  }
  send_json([
    'pageKey' => trim($page),
    'content' => $content['content'] ?? null,
    'updatedAt' => $content['updatedAt'] ?? null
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
