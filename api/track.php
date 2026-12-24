<?php

$config = require __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/stats_retention.php';

apply_security_headers();
apply_cors($config, false);
handle_options(['POST']);
require_method('POST');

if (empty($config['ANALYTICS_SALT'])) {
  send_json(['error' => 'analytics_salt_missing'], 500);
  exit;
}

$body = get_json_body();
$path = sanitize_path((string) ($body['path'] ?? '/'));
$referrer = trim((string) ($body['referrer'] ?? ''));
$ua = trim((string) ($body['ua'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? '')));
$sessionId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($body['session_id'] ?? ''));

if ($sessionId === '') {
  send_json(['error' => 'session_required'], 400);
  exit;
}

if (strlen($referrer) > 512) {
  $referrer = substr($referrer, 0, 512);
}

if (strlen($ua) > 512) {
  $ua = substr($ua, 0, 512);
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$ipHash = hash('sha256', $ip . $config['ANALYTICS_SALT']);
$device = is_mobile_user_agent($ua) ? 'mobile' : 'desktop';

try {
  $pdo = db($config);

  $rateSeconds = 30;
  $stmt = $pdo->prepare('SELECT created_at FROM pageviews WHERE session_id = ? AND path = ? ORDER BY created_at DESC LIMIT 1');
  $stmt->execute([$sessionId, $path]);
  $last = $stmt->fetchColumn();

  if ($last && strtotime($last) > time() - $rateSeconds) {
    send_json(['ok' => true, 'skipped' => true]);
    exit;
  }

  $insert = $pdo->prepare(
    'INSERT INTO pageviews (path, referrer, ua, device, ip_hash, session_id) VALUES (?, ?, ?, ?, ?, ?)'
  );
  $insert->execute([$path, $referrer, $ua, $device, $ipHash, $sessionId]);

  // De temps en temps (une visite sur vingt), les statistiques trop anciennes sont effacees
  if (random_int(1, 20) === 1) {
    purge_old_stats($pdo);
  }

  send_json(['ok' => true]);
} catch (Throwable $e) {
  send_json(['error' => 'db_error'], 500);
}
