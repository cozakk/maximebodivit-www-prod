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
$startTimestamp = strtotime('-' . ($rangeDays - 1) . ' days');
$startDate = date('Y-m-d 00:00:00', $startTimestamp);

try {
  $pdo = db($config);

  // Aujourd'hui : une valeur par heure, de minuit a l'heure courante
  if ($rangeDays === 1) {
    $stmt = $pdo->prepare('SELECT created_at, session_id FROM pageviews WHERE created_at >= ?');
    $stmt->execute([range_start_datetime(1)]);
    $now = new DateTimeImmutable('now', stats_display_timezone());
    $currentHour = (int) $now->format('G');
    $buckets = [];
    for ($hour = 0; $hour <= $currentHour; $hour++) {
      $buckets[$hour] = ['views' => 0, 'sessions' => []];
    }
    foreach ($stmt->fetchAll() as $row) {
      $hour = stats_display_hour((string) $row['created_at']);
      if (!isset($buckets[$hour])) {
        continue;
      }
      $buckets[$hour]['views']++;
      $buckets[$hour]['sessions'][(string) $row['session_id']] = true;
    }
    $today = $now->format('Y-m-d');
    $data = [];
    foreach ($buckets as $hour => $bucket) {
      $data[] = [
        'date' => sprintf('%s %02d:00', $today, $hour),
        'views' => $bucket['views'],
        'uniques' => count($bucket['sessions'])
      ];
    }
    send_json(['data' => $data]);
    return;
  }

  $stmt = $pdo->prepare(
    'SELECT DATE(created_at) AS day, COUNT(*) AS views, COUNT(DISTINCT session_id) AS uniques
     FROM pageviews
     WHERE created_at >= ?
     GROUP BY day
     ORDER BY day ASC'
  );
  $stmt->execute([$startDate]);
  $rows = $stmt->fetchAll();

  $map = [];
  foreach ($rows as $row) {
    $map[$row['day']] = [
      'date' => $row['day'],
      'views' => (int) $row['views'],
      'uniques' => (int) $row['uniques']
    ];
  }

  $data = [];
  for ($i = 0; $i < $rangeDays; $i++) {
    $day = date('Y-m-d', strtotime('+' . $i . ' days', $startTimestamp));
    $data[] = $map[$day] ?? [
      'date' => $day,
      'views' => 0,
      'uniques' => 0
    ];
  }

  send_json(['data' => $data]);
} catch (Throwable $e) {
  send_json(['error' => 'db_error'], 500);
}
