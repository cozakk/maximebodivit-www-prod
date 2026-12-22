<?php

// Ouverture d'une galerie client : adresse (slug) + mot de passe
$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../client_gallery.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['POST']);
require_method('POST');
client_private_headers();

try {
  $pdo = db($config);
  ensure_client_gallery_schema($pdo);
  $body = get_json_body();
  $slug = trim((string) ($body['slug'] ?? ''));
  $password = (string) ($body['password'] ?? '');

  if (client_login_blocked($pdo, $config)) {
    send_json(['error' => 'too_many_attempts'], 429);
    exit;
  }

  $gallery = $slug !== '' ? find_client_gallery_by_slug($pdo, $slug) : null;
  // Meme reponse pour une galerie inconnue ou un mauvais mot de passe
  if (!$gallery || (int) $gallery['is_active'] !== 1 || $password === '' || !password_verify($password, (string) $gallery['password_hash'])) {
    client_record_failed_login($pdo, $config);
    send_json(['error' => 'invalid_credentials'], 401);
    exit;
  }
  if (client_gallery_is_expired($gallery)) {
    send_json(['error' => 'gallery_expired'], 410);
    exit;
  }

  client_session_grant((int) $gallery['id']);
  $pdo->prepare('UPDATE client_galleries SET last_visit_at = ? WHERE id = ?')->execute([gmdate('Y-m-d H:i:s'), (int) $gallery['id']]);
  send_json(['ok' => true, 'gallery' => serialize_client_gallery($gallery)]);
} catch (Throwable $e) {
  $payload = ['error' => 'client_login_failed'];
  if (get_app_env($config) === 'dev') {
    $payload['detail'] = $e->getMessage();
  }
  send_json($payload, 500);
}
