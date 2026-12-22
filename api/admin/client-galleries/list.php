<?php

// Admin : liste des galeries clients avec nombre de photos, selection et poids
$config = require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../client_gallery.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['GET']);
require_method('GET');
require_admin_auth($config);
client_private_headers();

try {
  $pdo = db($config);
  ensure_client_gallery_schema($pdo);
  $rows = $pdo->query(
    'SELECT g.*, COUNT(p.id) AS photo_count, COALESCE(SUM(p.is_favorite), 0) AS favorite_count, COALESCE(SUM(p.file_size), 0) AS total_size
     FROM client_galleries g LEFT JOIN client_gallery_photos p ON p.gallery_id = g.id
     GROUP BY g.id ORDER BY g.created_at DESC, g.id DESC'
  )->fetchAll() ?: [];
  send_json([
    'data' => array_map(static fn(array $row): array => serialize_client_gallery($row, true) + [
      'photoCount' => (int) $row['photo_count'],
      'favoriteCount' => (int) $row['favorite_count'],
      'totalSize' => (int) $row['total_size']
    ], $rows),
    'uploadMaxBytes' => min(CLIENT_PHOTO_MAX_BYTES, client_ini_bytes((string) ini_get('upload_max_filesize')), client_ini_bytes((string) ini_get('post_max_size')))
  ]);
} catch (Throwable $e) {
  send_json(['error' => 'client_galleries_failed'], 500);
}
