<?php

function db(array $config): PDO
{
  static $pdo = null;

  if ($pdo instanceof PDO) {
    return $pdo;
  }

  $driver = $config['DB_DRIVER'] ?? '';
  $sqlitePath = $config['SQLITE_PATH'] ?? '';

  if ($driver === 'sqlite' || $sqlitePath !== '') {
    $path = $sqlitePath !== '' ? $sqlitePath : __DIR__ . '/data/local.db';
    $dsn = 'sqlite:' . $path;
    $pdo = new PDO($dsn, null, null, [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
    return $pdo;
  }

  if (empty($config['DB_PASSWORD'])) {
    throw new RuntimeException('Database password is missing.');
  }

  $dsn = sprintf(
    'mysql:host=%s;dbname=%s;charset=utf8mb4',
    $config['DB_HOST'],
    $config['DB_NAME']
  );

  $pdo = new PDO($dsn, $config['DB_USER'], $config['DB_PASSWORD'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
  ]);

  return $pdo;
}
