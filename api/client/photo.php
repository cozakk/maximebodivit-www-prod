<?php

// Photo d'une galerie client : ?w=480|960|1600 (affichage WebP) ou HD d'origine (?download=1, si autorise).
// Acces : session client de la galerie (aucune adresse publique pour les fichiers).
$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../client_gallery.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['GET']);
require_method('GET');

try {
  $pdo = db($config);
  ensure_client_gallery_schema($pdo);
  $gallery = require_client_gallery_access($pdo, trim((string) ($_GET['slug'] ?? '')));
  // La session n'est plus utile : liberee pour que les photos se chargent en parallele
  session_write_close();

  $photo = find_client_gallery_photo($pdo, (int) $gallery['id'], (int) ($_GET['id'] ?? 0));
  $path = $photo ? client_photo_path($photo) : null;
  if (!$photo || !$path) {
    send_json(['error' => 'photo_not_found'], 404);
    exit;
  }

  if (!empty($_GET['download'])) {
    if ((int) $gallery['allow_download'] !== 1) {
      send_json(['error' => 'download_disabled'], 403);
      exit;
    }
    client_send_file($path, (string) $photo['mime_type'], (string) $photo['original_name'], true);
  }

  $width = (int) ($_GET['w'] ?? 0);
  $baseName = pathinfo((string) $photo['original_name'], PATHINFO_FILENAME);
  $variant = $width > 0 ? client_photo_variant($photo, $width) : null;
  if ($variant) {
    client_send_file($variant, 'image/webp', $baseName . '-' . $width . '.webp', false);
  }
  // Taille non prevue : la plus grande taille d'affichage, jamais l'original
  $fallback = client_photo_variant($photo, 1600);
  if ($fallback) {
    client_send_file($fallback, 'image/webp', $baseName . '.webp', false);
  }
  // Sans GD sur le serveur : original affiche (toujours reserve a la session)
  client_send_file($path, (string) $photo['mime_type'], (string) $photo['original_name'], false);
} catch (Throwable $e) {
  send_json(['error' => 'client_photo_failed'], 500);
}
