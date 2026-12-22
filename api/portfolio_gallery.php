<?php

require_once __DIR__ . '/media_store.php';

function ensure_portfolio_gallery_schema(PDO $pdo): void
{
  static $ensured = false;

  if ($ensured) {
    return;
  }

  ensure_media_schema($pdo);
  $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

  if ($driver === 'sqlite') {
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS portfolio_images (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        category_key TEXT NOT NULL,
        media_id INTEGER NOT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now')),
        FOREIGN KEY (media_id) REFERENCES media(id) ON DELETE RESTRICT
      )"
    );

    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_portfolio_images_category_key ON portfolio_images (category_key)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_portfolio_images_media_id ON portfolio_images (media_id)");
  } else {
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS portfolio_images (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        category_key VARCHAR(120) NOT NULL,
        media_id BIGINT UNSIGNED NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_portfolio_images_category_key (category_key),
        KEY idx_portfolio_images_media_id (media_id),
        CONSTRAINT fk_portfolio_images_media FOREIGN KEY (media_id) REFERENCES media(id) ON DELETE RESTRICT
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
  }

  $ensured = true;
}

function slugify_portfolio_category_key(string $value, string $fallback = ''): string
{
  $normalized = trim($value);

  if ($normalized === '') {
    return $fallback;
  }

  if (function_exists('iconv')) {
    $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $normalized);
    if ($ascii !== false) {
      $normalized = $ascii;
    }
  }

  $normalized = strtolower($normalized);
  $normalized = preg_replace('/[^a-z0-9]+/', '-', $normalized) ?? '';
  $normalized = trim($normalized, '-');

  if ($normalized === '') {
    return $fallback;
  }

  return substr($normalized, 0, 120);
}

function validate_portfolio_category_key(string $value): string
{
  $categoryKey = slugify_portfolio_category_key($value);

  if ($categoryKey === '' || $categoryKey === 'all') {
    throw new InvalidArgumentException('invalid_category_key');
  }

  return $categoryKey;
}

function portfolio_media_scope(string $categoryKey): string
{
  return 'portfolio/' . validate_portfolio_category_key($categoryKey);
}

function portfolio_media_segment(string $categoryKey): string
{
  $normalized = slugify_portfolio_category_key($categoryKey, 'portfolio');
  return $normalized !== 'all' ? $normalized : 'portfolio';
}

function find_portfolio_image(PDO $pdo, int $id): ?array
{
  $stmt = $pdo->prepare(
    'SELECT pi.id, pi.category_key, pi.media_id, pi.created_at,
            m.original_name, m.mime_type, m.file_size, m.storage_key
     FROM portfolio_images pi
     LEFT JOIN media m ON m.id = pi.media_id
     WHERE pi.id = ?
     LIMIT 1'
  );
  $stmt->execute([$id]);
  $row = $stmt->fetch();

  return $row ?: null;
}

function list_portfolio_images(PDO $pdo, ?string $categoryKey = null): array
{
  $sql =
    'SELECT pi.id, pi.category_key, pi.media_id, pi.created_at,
            m.original_name, m.mime_type, m.file_size, m.storage_key
     FROM portfolio_images pi
     LEFT JOIN media m ON m.id = pi.media_id';

  $params = [];

  if ($categoryKey !== null && trim($categoryKey) !== '') {
    $sql .= ' WHERE pi.category_key = ?';
    $params[] = validate_portfolio_category_key($categoryKey);
  }

  $sql .= ' ORDER BY pi.category_key ASC, pi.id DESC';
  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);

  $rows = $stmt->fetchAll();

  return array_map(static fn(array $row): array => serialize_portfolio_image($row), $rows ?: []);
}

function serialize_portfolio_image(array $row): array
{
  $mediaId = (int) ($row['media_id'] ?? 0);
  $categoryKey = portfolio_media_segment((string) ($row['category_key'] ?? ''));

  return array_merge([
    'id' => (int) $row['id'],
    'categoryKey' => $categoryKey,
    'imageUrl' => $mediaId > 0
      ? media_public_url($mediaId, (string) ($row['original_name'] ?? ''), (string) ($row['mime_type'] ?? ''), $categoryKey)
      : '',
    'mediaId' => $mediaId,
    'originalName' => (string) ($row['original_name'] ?? ''),
    'mimeType' => (string) ($row['mime_type'] ?? ''),
    'fileSize' => (int) ($row['file_size'] ?? 0),
    'createdAt' => (string) ($row['created_at'] ?? '')
  ], media_image_dimensions((string) ($row['storage_key'] ?? ''))); // dimensions : place reservee avant chargement
}

function delete_portfolio_media_if_orphaned(PDO $pdo, int $mediaId): void
{
  if ($mediaId <= 0) {
    return;
  }

  $countStmt = $pdo->prepare('SELECT COUNT(*) FROM portfolio_images WHERE media_id = ?');
  $countStmt->execute([$mediaId]);

  if ((int) $countStmt->fetchColumn() > 0) {
    return;
  }

  $media = find_media_record($pdo, $mediaId);

  if (!$media) {
    return;
  }

  $deleteStmt = $pdo->prepare('DELETE FROM media WHERE id = ?');
  $deleteStmt->execute([$mediaId]);
  media_delete_file_by_key((string) $media['storage_key']);
  media_delete_variants($mediaId);
}
