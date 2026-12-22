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
  $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

  if ($driver === 'sqlite') {
    $stmt = $pdo->prepare('SELECT referrer FROM pageviews WHERE created_at >= ? AND referrer <> ""');
    $stmt->execute([$start]);
    $rows = $stmt->fetchAll();
    $counts = [];
    foreach ($rows as $row) {
      $referrer = $row['referrer'];
      $source = $referrer;
      if (str_starts_with($referrer, 'http://') || str_starts_with($referrer, 'https://')) {
        $host = parse_url($referrer, PHP_URL_HOST);
        if ($host) {
          $source = $host;
        }
      }
      if ($source === '') {
        continue;
      }
      $counts[$source] = ($counts[$source] ?? 0) + 1;
    }
    arsort($counts);
    $data = [];
    foreach (array_slice($counts, 0, 10, true) as $label => $views) {
      $data[] = ['label' => $label, 'views' => (int) $views];
    }
    send_json(['data' => $data]);
    exit;
  }

  $stmt = $pdo->prepare(
    "SELECT
        CASE
          WHEN referrer LIKE 'http%' THEN SUBSTRING_INDEX(SUBSTRING_INDEX(referrer,'//',-1),'/',1)
          ELSE referrer
        END AS source,
        COUNT(*) AS views
     FROM pageviews
     WHERE created_at >= ? AND referrer <> ''
     GROUP BY source
     ORDER BY views DESC
     LIMIT 10"
  );
  $stmt->execute([$start]);
  $rows = $stmt->fetchAll();

  $data = array_map(function ($row) {
    return [
      'label' => $row['source'],
      'views' => (int) $row['views']
    ];
  }, $rows);

  send_json(['data' => $data]);
} catch (Throwable $e) {
  send_json(['error' => 'db_error'], 500);
}
