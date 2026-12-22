<?php

$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../client_gallery.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['POST']);
require_method('POST');
client_private_headers();

start_client_session();
$_SESSION = [];
session_destroy();
send_json(['ok' => true]);
