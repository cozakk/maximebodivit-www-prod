<?php

// Enregistrement des performances reelles d'un chargement de page (voir src/utils/webVitals.ts)
$config = require __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/web_vitals.php';

apply_security_headers();
apply_cors($config, false);
handle_options(['POST']);
require_method('POST');

$body = get_json_body();

// Valeurs bornees (une mesure aberrante ne fausse pas les statistiques)
$int = static function ($value, int $max): ?int {
  if (!is_numeric($value)) {
    return null;
  }
  $number = (int) round((float) $value);
  return $number >= 0 && $number <= $max ? $number : null;
};
$lcp = $int($body['lcp'] ?? null, 60000);
$inp = $int($body['inp'] ?? null, 30000);
$fcp = $int($body['fcp'] ?? null, 60000);
$ttfb = $int($body['ttfb'] ?? null, 60000);
$cls = is_numeric($body['cls'] ?? null) && (float) $body['cls'] >= 0 && (float) $body['cls'] <= 10 ? round((float) $body['cls'], 4) : null;

if ($lcp === null && $fcp === null && $ttfb === null) {
  send_json(['error' => 'no_metrics'], 400);
  exit;
}

$path = substr(sanitize_path((string) ($body['path'] ?? '/')), 0, 255);
$lang = ($body['lang'] ?? '') === 'en' ? 'en' : 'fr';
$connection = substr(preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($body['connection'] ?? ''))) ?? '', 0, 16);
$sessionId = substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($body['session_id'] ?? '')) ?? '', 0, 64);
$device = is_mobile_user_agent((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) ? 'mobile' : 'desktop';

try {
  $pdo = db($config);
  ensure_web_vitals_schema($pdo);
  $pdo->prepare(
    'INSERT INTO web_vitals (path, device, lang, connection, lcp, cls, inp, fcp, ttfb, session_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
  )->execute([$path, $device, $lang, $connection, $lcp, $cls, $inp, $fcp, $ttfb, $sessionId, (new DateTimeImmutable('now', stats_db_timezone()))->format('Y-m-d H:i:s')]);
  send_json(['ok' => true]);
} catch (Throwable $e) {
  send_json(['error' => 'db_error'], 500);
}
