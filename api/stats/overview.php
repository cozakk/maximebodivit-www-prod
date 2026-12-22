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
    'SELECT COUNT(*) AS views, COUNT(DISTINCT session_id) AS uniques FROM pageviews WHERE created_at >= ?'
  );
  $stmt->execute([$start]);
  $row = $stmt->fetch();

  $deviceStmt = $pdo->prepare(
    'SELECT device, COUNT(*) AS total FROM pageviews WHERE created_at >= ? GROUP BY device'
  );
  $deviceStmt->execute([$start]);
  $devices = ['mobile' => 0, 'desktop' => 0];
  foreach ($deviceStmt->fetchAll() as $deviceRow) {
    $devices[$deviceRow['device']] = (int) $deviceRow['total'];
  }

  $totalViews = (int) $row['views'];
  if ($totalViews === 0) {
    $mobilePct = 0;
    $desktopPct = 0;
  } else {
    $mobilePct = (int) round(($devices['mobile'] / $totalViews) * 100);
    $desktopPct = 100 - $mobilePct;
  }

  send_json([
    'rangeDays' => $rangeDays,
    'views' => (int) $row['views'],
    'uniques' => (int) $row['uniques'],
    'devices' => [
      'mobile' => $mobilePct,
      'desktop' => $desktopPct
    ]
  ]);
} catch (Throwable $e) {
  send_json(['error' => 'db_error'], 500);
}
