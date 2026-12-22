<?php

function apply_security_headers(): void
{
  header('X-Content-Type-Options: nosniff');
  header('X-Frame-Options: SAMEORIGIN');
  header('Referrer-Policy: strict-origin-when-cross-origin');
  header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}

function apply_cors(array $config, bool $allowCredentials = true): void
{
  $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
  if ($origin) {
    $allowed = $config['ALLOWED_ORIGINS'] ?? ($config['ALLOWED_ORIGIN'] ?? '');
    if (is_string($allowed)) {
      $allowedList = array_filter(array_map('trim', explode(',', $allowed)));
    } elseif (is_array($allowed)) {
      $allowedList = $allowed;
    } else {
      $allowedList = [];
    }

    if (!in_array($origin, $allowedList, true)) {
      send_json(['error' => 'origin_not_allowed'], 403);
      exit;
    }
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    if ($allowCredentials) {
      header('Access-Control-Allow-Credentials: true');
    }
    header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
  }
}

function handle_options(array $allowedMethods): void
{
  if ($_SERVER['REQUEST_METHOD'] !== 'OPTIONS') {
    return;
  }

  header('Access-Control-Max-Age: 86400');
  header('Allow: ' . implode(', ', $allowedMethods));
  http_response_code(204);
  exit;
}

function send_json(array $data, int $status = 200): void
{
  http_response_code($status);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($data);
}

function require_method(string $method): void
{
  if ($_SERVER['REQUEST_METHOD'] !== $method) {
    send_json(['error' => 'method_not_allowed'], 405);
    exit;
  }
}

function get_json_body(): array
{
  $raw = file_get_contents('php://input');
  if (!$raw) {
    return [];
  }
  $decoded = json_decode($raw, true);
  return is_array($decoded) ? $decoded : [];
}

function sanitize_path(string $path): string
{
  $trimmed = trim($path);
  if ($trimmed === '') {
    return '/';
  }
  $parsed = parse_url($trimmed, PHP_URL_PATH);
  if (!$parsed) {
    return '/';
  }
  if ($parsed[0] !== '/') {
    $parsed = '/' . $parsed;
  }
  return substr($parsed, 0, 255);
}

function is_mobile_user_agent(string $ua): bool
{
  return (bool) preg_match('/Android|iPhone|iPad|iPod|Mobile/i', $ua);
}

function is_secure_request(): bool
{
  if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    return true;
  }

  if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
    return true;
  }

  return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function get_session_cookie_config(): array
{
  return [
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => is_secure_request(),
    'path' => '/'
  ];
}

function start_admin_session(array $config): void
{
  if (session_status() === PHP_SESSION_ACTIVE) {
    return;
  }

  session_name($config['ADMIN_SESSION_NAME']);
  session_set_cookie_params(get_session_cookie_config());

  session_start();
}

function get_app_env(array $config): string
{
  $value = strtolower(trim((string) ($config['APP_ENV'] ?? 'prod')));
  return in_array($value, ['dev', 'development', 'local'], true) ? 'dev' : 'prod';
}

function is_dev_mode(array $config): bool
{
  return get_app_env($config) === 'dev';
}

function require_admin_auth(array $config): void
{
  start_admin_session($config);
  if (empty($_SESSION['admin_id'])) {
    send_json(['error' => 'unauthorized'], 401);
    exit;
  }
}

function issue_csrf_token(): string
{
  $token = bin2hex(random_bytes(32));
  $_SESSION['csrf_token'] = $token;
  return $token;
}

function ensure_csrf_token(): string
{
  $token = $_SESSION['csrf_token'] ?? '';
  if (is_string($token) && $token !== '') {
    return $token;
  }

  return issue_csrf_token();
}

function require_csrf_token(): void
{
  $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
  $token = $_SESSION['csrf_token'] ?? '';
  if (!$header || !$token || !hash_equals($token, $header)) {
    send_json(['error' => 'invalid_csrf'], 403);
    exit;
  }
}

function parse_range_param(?string $range): int
{
  $value = (int) ($range ?? 30);
  // 1 = aujourd'hui (depuis minuit)
  $allowed = [1, 7, 30, 90];
  if (!in_array($value, $allowed, true)) {
    return 30;
  }
  return $value;
}

// Fuseau des dates enregistrees par la base (CURRENT_TIMESTAMP : UTC en SQLite,
// fuseau du serveur en MySQL) et fuseau d'affichage des statistiques.
function stats_db_timezone(): DateTimeZone
{
  static $timezone = null;
  if ($timezone === null) {
    $config = require __DIR__ . '/config.php';
    $timezone = new DateTimeZone($config['DB_TIMEZONE'] ?? 'UTC');
  }
  return $timezone;
}

function stats_display_timezone(): DateTimeZone
{
  return new DateTimeZone('Europe/Paris');
}

// Debut de periode au format de la base. 1 = aujourd'hui depuis minuit (heure de Paris).
function range_start_datetime(int $rangeDays): string
{
  if ($rangeDays === 1) {
    $start = new DateTimeImmutable('today', stats_display_timezone());
  } else {
    $start = new DateTimeImmutable('-' . $rangeDays . ' days', stats_display_timezone());
  }
  return $start->setTimezone(stats_db_timezone())->format('Y-m-d H:i:s');
}

// Heure (0-23, heure de Paris) d'une date enregistree par la base
function stats_display_hour(string $dbDatetime): int
{
  $date = new DateTimeImmutable($dbDatetime, stats_db_timezone());
  return (int) $date->setTimezone(stats_display_timezone())->format('G');
}
