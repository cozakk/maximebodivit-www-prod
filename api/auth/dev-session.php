<?php

$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['POST']);
require_method('POST');

if (!is_dev_mode($config)) {
  send_json(['error' => 'forbidden'], 403);
  exit;
}

start_admin_session($config);

if (empty($_SESSION['admin_id'])) {
  $_SESSION['admin_id'] = -1;
  $_SESSION['admin_mode'] = 'dev';
}

$csrf = ensure_csrf_token();

send_json([
  'ok' => true,
  'mode' => 'dev',
  'csrfToken' => $csrf
]);
