<?php

$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../db.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['GET']);
require_method('GET');
require_admin_auth($config);

header('Cache-Control: no-store');

$rangeDays = parse_range_param($_GET['range'] ?? null);
$start = range_start_datetime($rangeDays);

try {
  $pdo = db($config);
  $stmt = $pdo->prepare(
    'SELECT path, COUNT(*) AS views FROM pageviews WHERE created_at >= ? GROUP BY path ORDER BY views DESC LIMIT 10'
  );
  $stmt->execute([$start]);
  $rows = $stmt->fetchAll();

  $data = array_map(function ($row) {
    return [
      'label' => $row['path'],
      'views' => (int) $row['views']
    ];
  }, $rows);

  send_json(['data' => $data]);
} catch (Throwable $e) {
  send_json(['error' => 'db_error'], 500);
}
