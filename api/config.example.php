<?php

$config = [
  'DB_HOST' => 'mysql127.eu001',
  'DB_NAME' => 'maximebohlmaxbod',
  'DB_USER' => 'maximebohlmaxbod',
  'DB_PASSWORD' => 'CHANGE_ME',
  'ALLOWED_ORIGINS' => [
    'https://example.com',
    'http://localhost',
    'https://localhost'
  ],
  'ANALYTICS_SALT' => 'CHANGE_ME_RANDOM_SALT',
  // Signature des liens de telechargement de l'espace client (facultatif : derive des autres secrets si absent)
  'CLIENT_DOWNLOAD_SECRET' => 'CHANGE_ME_RANDOM_SECRET',
  'APP_ENV' => 'prod',
  // Fuseau des dates CURRENT_TIMESTAMP de la base (UTC en SQLite ; en MySQL, celui du serveur)
  'DB_TIMEZONE' => 'UTC',
  'ADMIN_SESSION_NAME' => 'mb_admin',
  'CONTACT_TO' => 'hello@maximebodivit.com',
  'CONTACT_FROM' => 'no-reply@example.com'
];

return $config;
