<?php

// Selection du client : coeur sur une photo (pour l'album, les retouches...)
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
  $gallery = require_client_gallery_access($pdo, trim((string) ($body['slug'] ?? '')));
  $photo = find_client_gallery_photo($pdo, (int) $gallery['id'], (int) ($body['photoId'] ?? 0));
  if (!$photo) {
    send_json(['error' => 'photo_not_found'], 404);
    exit;
  }
  $favorite = !empty($body['favorite']) ? 1 : 0;
  $pdo->prepare('UPDATE client_gallery_photos SET is_favorite = ? WHERE id = ?')->execute([$favorite, (int) $photo['id']]);
  $count = $pdo->prepare('SELECT COUNT(*) FROM client_gallery_photos WHERE gallery_id = ? AND is_favorite = 1');
  $count->execute([(int) $gallery['id']]);
  send_json(['ok' => true, 'photoId' => (int) $photo['id'], 'isFavorite' => $favorite === 1, 'favoritesCount' => (int) $count->fetchColumn()]);
} catch (Throwable $e) {
  send_json(['error' => 'client_favorite_failed'], 500);
}
