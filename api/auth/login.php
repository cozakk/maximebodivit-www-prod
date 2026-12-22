<?php

$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../db.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['POST']);
require_method('POST');

$body = get_json_body();
$username = trim((string) ($body['username'] ?? ''));
$password = (string) ($body['password'] ?? '');

if ($username === '' || $password === '') {
  send_json(['error' => 'invalid_credentials'], 400);
  exit;
}

try {
  $pdo = db($config);
  $stmt = $pdo->prepare('SELECT id, password_hash FROM admin_users WHERE username = ? LIMIT 1');
  $stmt->execute([$username]);
  $user = $stmt->fetch();

  if (!$user || !password_verify($password, $user['password_hash'])) {
    send_json(['error' => 'invalid_credentials'], 401);
    exit;
  }

  start_admin_session($config);
  $_SESSION['admin_id'] = (int) $user['id'];
  $csrf = issue_csrf_token();

  send_json(['ok' => true, 'csrfToken' => $csrf]);
} catch (Throwable $e) {
  $env = $config['APP_ENV'] ?? 'prod';
  $payload = ['error' => 'db_error'];
  if ($env !== 'prod') {
    $payload['detail'] = $e->getMessage();
  }
  send_json($payload, 500);
}
