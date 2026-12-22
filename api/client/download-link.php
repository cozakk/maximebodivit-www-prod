<?php

// Lien de telechargement ZIP temporaire (30 min) : toute la galerie ou la selection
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
  if ((int) $gallery['allow_download'] !== 1) {
    send_json(['error' => 'download_disabled'], 403);
    exit;
  }
  $scope = ($body['scope'] ?? '') === 'favorites' ? 'favorites' : 'all';
  $expires = time() + CLIENT_DOWNLOAD_LINK_MINUTES * 60;
  $query = http_build_query([
    'g' => (int) $gallery['id'],
    'scope' => $scope,
    'exp' => $expires,
    'sig' => client_sign_download($config, (int) $gallery['id'], $scope, $expires)
  ]);
  send_json(['url' => '/api/client/zip.php?' . $query, 'expiresAt' => gmdate('c', $expires)]);
} catch (Throwable $e) {
  send_json(['error' => 'client_download_link_failed'], 500);
}
