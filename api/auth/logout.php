<?php

$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['POST']);
require_method('POST');

require_admin_auth($config);
require_csrf_token();

$_SESSION = [];
if (session_id() !== '') {
  session_destroy();
}

send_json(['ok' => true]);
