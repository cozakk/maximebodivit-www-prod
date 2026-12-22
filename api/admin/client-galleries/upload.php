<?php

// Admin : envoi d'une photo HD (une par requete, le site envoie les fichiers les uns apres les autres)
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
  $gallery = find_client_gallery($pdo, (int) ($_POST['galleryId'] ?? 0));
  if (!$gallery) {
    send_json(['error' => 'gallery_not_found'], 404);
    exit;
  }
  $photo = store_client_gallery_photo($pdo, $gallery, $_FILES['photo'] ?? []);
  // Miniature preparee tout de suite : la galerie s'affiche vite a la premiere visite du client
  client_photo_variant($photo, 480);
  send_json(['ok' => true, 'photo' => serialize_client_photo($photo)]);
} catch (InvalidArgumentException $e) {
  send_json(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
  $payload = ['error' => 'client_photo_upload_failed'];
  if (get_app_env($config) === 'dev') {
    $payload['detail'] = $e->getMessage();
  }
  send_json($payload, 500);
}
