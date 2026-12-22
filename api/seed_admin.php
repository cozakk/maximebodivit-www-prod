<?php

if (php_sapi_name() !== 'cli') {
  http_response_code(403);
  echo "CLI only.\n";
  exit;
}

if ($argc < 3) {
  echo "Usage: php seed_admin.php <username> <password>\n";
  exit(1);
}

$config = require __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

$username = trim($argv[1]);
$password = $argv[2];

if ($username === '' || $password === '') {
  echo "Username and password required.\n";
  exit(1);
}

$hash = password_hash($password, PASSWORD_BCRYPT);

try {
  $pdo = db($config);
  $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
  if ($driver === 'sqlite') {
    $stmt = $pdo->prepare(
      'INSERT INTO admin_users (username, password_hash) VALUES (?, ?)
       ON CONFLICT(username) DO UPDATE SET password_hash = excluded.password_hash'
    );
  } else {
    $stmt = $pdo->prepare(
      'INSERT INTO admin_users (username, password_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)'
    );
  }
  $stmt->execute([$username, $hash]);
  echo "Admin user created/updated.\n";
} catch (Throwable $e) {
  echo "Error: " . $e->getMessage() . "\n";
  exit(1);
}
