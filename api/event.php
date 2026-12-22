<?php

// Enregistrement d'un evenement de clic anonyme (voir analytics_events.php)
$config = require __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/analytics_events.php';

apply_security_headers();
apply_cors($config, false);
handle_options(['POST']);
require_method('POST');

$body = get_json_body();
$name = (string) ($body['name'] ?? '');
if (!in_array($name, analytics_event_names(), true)) {
  send_json(['error' => 'invalid_event'], 400);
  exit;
}

$label = trim(preg_replace('/\s+/u', ' ', (string) ($body['label'] ?? '')) ?? '');
// Pas de coordonnees dans les libelles (e-mail, telephone) : remplaces avant enregistrement
$label = preg_replace('/[^\s@]+@[^\s@]+\.[^\s@]+/u', '[e-mail]', $label) ?? '';
$label = preg_replace('/(\+?\d[\d .-]{7,}\d)/u', '[telephone]', $label) ?? '';
$label = mb_substr($label, 0, 300);
$path = substr(sanitize_path((string) ($body['path'] ?? '/')), 0, 255);
$lang = ($body['lang'] ?? '') === 'en' ? 'en' : 'fr';
$sessionId = substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($body['session_id'] ?? '')) ?? '', 0, 64);
$device = is_mobile_user_agent((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) ? 'mobile' : 'desktop';

try {
  $pdo = db($config);
  ensure_analytics_events_schema($pdo);
  $pdo->prepare('INSERT INTO analytics_events (name, label, path, device, lang, session_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
    ->execute([$name, $label, $path, $device, $lang, $sessionId, (new DateTimeImmutable('now', stats_db_timezone()))->format('Y-m-d H:i:s')]);
  send_json(['ok' => true]);
} catch (Throwable $e) {
  send_json(['error' => 'db_error'], 500);
}
