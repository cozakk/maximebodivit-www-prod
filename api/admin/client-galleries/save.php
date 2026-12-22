<?php

// Admin : creation / modification d'une galerie client (mot de passe obligatoire a la creation)
$config = require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../client_gallery.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['POST']);
require_method('POST');
require_admin_auth($config);
require_csrf_token();
client_private_headers();

try {
  $pdo = db($config);
  ensure_client_gallery_schema($pdo);
  $body = get_json_body();
  $id = (int) ($body['id'] ?? 0);
  $title = trim((string) ($body['title'] ?? ''));
  $password = (string) ($body['password'] ?? '');
  $expiresAt = trim((string) ($body['expiresAt'] ?? ''));

  if ($title === '') {
    throw new InvalidArgumentException('title_required');
  }
  if ($expiresAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiresAt)) {
    throw new InvalidArgumentException('invalid_expiry');
  }
  if ($password !== '' && mb_strlen($password) < 6) {
    throw new InvalidArgumentException('password_too_short');
  }

  $fields = [
    'title' => mb_substr($title, 0, 190),
    'client_name' => mb_substr(trim((string) ($body['clientName'] ?? '')), 0, 190),
    'message' => mb_substr(trim((string) ($body['message'] ?? '')), 0, 2000),
    'expires_at' => $expiresAt !== '' ? $expiresAt : null,
    'allow_download' => !empty($body['allowDownload']) ? 1 : 0,
    'is_active' => array_key_exists('isActive', $body) ? (!empty($body['isActive']) ? 1 : 0) : 1
  ];
  $now = gmdate('Y-m-d H:i:s');

  if ($id > 0) {
    if (!find_client_gallery($pdo, $id)) {
      send_json(['error' => 'gallery_not_found'], 404);
      exit;
    }
    $sets = implode(', ', array_map(static fn(string $column): string => $column . ' = ?', array_keys($fields)));
    $values = array_values($fields);
    if ($password !== '') {
      $sets .= ', password_hash = ?';
      $values[] = password_hash($password, PASSWORD_DEFAULT);
    }
    $values[] = $now;
    $values[] = $id;
    $pdo->prepare('UPDATE client_galleries SET ' . $sets . ', updated_at = ? WHERE id = ?')->execute($values);
  } else {
    if ($password === '') {
      throw new InvalidArgumentException('password_required');
    }
    $fields['slug'] = client_generate_slug($pdo, $title);
    $fields['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
    $fields['created_at'] = $now;
    $fields['updated_at'] = $now;
    $columns = array_keys($fields);
    $pdo->prepare('INSERT INTO client_galleries (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')')
      ->execute(array_values($fields));
    $id = (int) $pdo->lastInsertId();
  }

  send_json(['ok' => true, 'gallery' => serialize_client_gallery(find_client_gallery($pdo, $id) ?? [], true)]);
} catch (InvalidArgumentException $e) {
  send_json(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
  $payload = ['error' => 'client_gallery_save_failed'];
  if (get_app_env($config) === 'dev') {
    $payload['detail'] = $e->getMessage();
  }
  send_json($payload, 500);
}
