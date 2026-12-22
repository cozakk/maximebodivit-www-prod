<?php

$config = require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../mariage_gallery.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['POST']);
require_method('POST');
require_admin_auth($config);
require_csrf_token();

$pdo = null;
$newMediaId = 0;

try {
  $pdo = db($config);
  ensure_mariage_gallery_schema($pdo);

  $id = (int) ($_POST['id'] ?? 0);
  $title = validate_gallery_title((string) ($_POST['title'] ?? ''));
  $galleryUrl = normalize_gallery_url((string) ($_POST['galleryUrl'] ?? ''));
  $sortOrder = (int) ($_POST['sortOrder'] ?? 0);
  $isPublished = ((string) ($_POST['isPublished'] ?? '1')) === '0' ? 0 : 1;
  $existing = $id > 0 ? find_gallery_moment($pdo, $id) : null;

  if ($id > 0 && !$existing) {
    send_json(['error' => 'not_found'], 404);
    exit;
  }

  $hasUpload = isset($_FILES['image']) && (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

  if ($hasUpload) {
    $upload = store_uploaded_media($pdo, $_FILES['image']);
    $newMediaId = (int) $upload['id'];
  }

  $coverMediaId = $newMediaId > 0 ? $newMediaId : (int) ($existing['cover_media_id'] ?? 0);

  if ($coverMediaId <= 0) {
    throw new InvalidArgumentException('image_required');
  }

  if ($existing) {
    $stmt = $pdo->prepare(
      'UPDATE gallery_moments
       SET title = ?, gallery_url = ?, cover_media_id = ?, sort_order = ?, is_published = ?, updated_at = CURRENT_TIMESTAMP
       WHERE id = ?'
    );
    $stmt->execute([$title, $galleryUrl, $coverMediaId, $sortOrder, $isPublished, $id]);
    $momentId = $id;
  } else {
    $stmt = $pdo->prepare(
      'INSERT INTO gallery_moments (title, gallery_url, cover_media_id, sort_order, is_published)
       VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$title, $galleryUrl, $coverMediaId, $sortOrder, $isPublished]);
    $momentId = (int) $pdo->lastInsertId();
  }

  if ($existing && $newMediaId > 0 && (int) $existing['cover_media_id'] !== $newMediaId) {
    delete_media_if_orphaned($pdo, (int) $existing['cover_media_id']);
  }

  $moment = find_gallery_moment($pdo, $momentId);

  send_json([
    'ok' => true,
    'item' => $moment ? serialize_gallery_moment($moment) : null
  ]);
} catch (InvalidArgumentException $e) {
  if ($newMediaId > 0 && $pdo instanceof PDO) {
    delete_media_if_orphaned($pdo, $newMediaId);
  }
  send_json(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
  if ($newMediaId > 0 && $pdo instanceof PDO) {
    delete_media_if_orphaned($pdo, $newMediaId);
  }

  $payload = ['error' => 'gallery_save_failed'];
  if (($config['APP_ENV'] ?? 'prod') !== 'prod') {
    $payload['detail'] = $e->getMessage();
  }
  send_json($payload, 500);
}
