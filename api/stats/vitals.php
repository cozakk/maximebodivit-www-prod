<?php

// Statistiques des performances reelles (Core Web Vitals) : 75e centile, repartition bon / a ameliorer / mauvais,
// par appareil et par page, sur la periode demandee
$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../web_vitals.php';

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
  ensure_web_vitals_schema($pdo);
  $stmt = $pdo->prepare('SELECT path, device, lcp, cls, inp, fcp, ttfb FROM web_vitals WHERE created_at >= ? ORDER BY id DESC LIMIT 20000');
  $stmt->execute([$start]);
  $rows = $stmt->fetchAll() ?: [];
  $thresholds = web_vitals_thresholds();

  $summarize = static function (array $subset) use ($thresholds): array {
    $result = [];
    foreach ($thresholds as $metric => [$good, $poor]) {
      $values = array_values(array_map('floatval', array_filter(array_column($subset, $metric), static fn($value) => $value !== null && $value !== '')));
      $count = count($values);
      $goodCount = count(array_filter($values, static fn($value) => $value <= $good));
      $poorCount = count(array_filter($values, static fn($value) => $value > $poor));
      $result[$metric] = [
        'p75' => web_vitals_percentile($values, 0.75),
        'count' => $count,
        'good' => $count ? round($goodCount / $count * 100) : 0,
        'needsImprovement' => $count ? round(($count - $goodCount - $poorCount) / $count * 100) : 0,
        'poor' => $count ? round($poorCount / $count * 100) : 0
      ];
    }
    return $result;
  };

  $byDevice = [];
  foreach (['mobile', 'desktop'] as $device) {
    $subset = array_values(array_filter($rows, static fn(array $row) => $row['device'] === $device));
    $byDevice[$device] = ['count' => count($subset), 'metrics' => $summarize($subset)];
  }

  $pages = [];
  foreach ($rows as $row) {
    $pages[$row['path']][] = $row;
  }
  uasort($pages, static fn(array $a, array $b) => count($b) <=> count($a));
  $byPage = [];
  foreach (array_slice($pages, 0, 12, true) as $path => $subset) {
    $metrics = $summarize($subset);
    $byPage[] = [
      'path' => (string) $path,
      'count' => count($subset),
      'lcp' => $metrics['lcp']['p75'],
      'cls' => $metrics['cls']['p75'],
      'inp' => $metrics['inp']['p75']
    ];
  }

  send_json([
    'count' => count($rows),
    'thresholds' => $thresholds,
    'metrics' => $summarize($rows),
    'devices' => $byDevice,
    'pages' => $byPage
  ]);
} catch (Throwable $e) {
  send_json(['error' => 'db_error'], 500);
}
