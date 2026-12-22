<?php

// Mots de passe et sel : jamais ici (ce fichier est public sur la branche production),
// seulement dans config.prod.php (serveur) ou config.local.php (developpement).
$config = [
  'DB_HOST' => getenv('DB_HOST') ?: 'maximebohlmaxbod.mysql.db',
  'DB_NAME' => getenv('DB_NAME') ?: 'maximebohlmaxbod',
  'DB_USER' => getenv('DB_USER') ?: 'maximebohlmaxbod',
  'DB_PASSWORD' => getenv('DB_PASSWORD') ?: '',
  'ALLOWED_ORIGINS' => getenv('ALLOWED_ORIGINS') ?: [
    'https://www.maximebodivit.com',
    'https://maximebodivit.com',
    'http://localhost',
    'https://localhost'
  ],
  'ANALYTICS_SALT' => getenv('ANALYTICS_SALT') ?: '',
  'APP_ENV' => getenv('APP_ENV') ?: 'prod',
  'ADMIN_SESSION_NAME' => getenv('ADMIN_SESSION_NAME') ?: 'admin',
  'CONTACT_TO' => getenv('CONTACT_TO') ?: 'hello@maximebodivit.com',
  'CONTACT_FROM' => getenv('CONTACT_FROM') ?: 'no-reply@maximebodivit.com',
  'SMTP_HOST' => getenv('SMTP_HOST') ?: 'ssl0.ovh.net',
  'SMTP_PORT' => getenv('SMTP_PORT') ?: 465,
  'SMTP_SECURE' => getenv('SMTP_SECURE') ?: 'ssl',
  'SMTP_USER' => getenv('SMTP_USER') ?: 'hello@maximebodivit.com',
  'SMTP_PASS' => getenv('SMTP_PASS') ?: ''
];

$prodPath = __DIR__ . '/config.prod.php';
if (file_exists($prodPath)) {
  $prod = require $prodPath;
  if (is_array($prod)) {
    $config = array_merge($config, $prod);
  }
}

$localPath = __DIR__ . '/config.local.php';
if (file_exists($localPath)) {
  $local = require $localPath;
  if (is_array($local)) {
    $config = array_merge($config, $local);
  }
}

return $config;
