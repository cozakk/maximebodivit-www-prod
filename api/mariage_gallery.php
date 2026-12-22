<?php

require_once __DIR__ . '/media_store.php';

function ensure_mariage_gallery_schema(PDO $pdo): void
{
  static $ensured = false;

  if ($ensured) {
    return;
  }

  ensure_media_schema($pdo);
  $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

  if ($driver === 'sqlite') {
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS gallery_moments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT NOT NULL,
        gallery_url TEXT NOT NULL,
        cover_media_id INTEGER NOT NULL,
        sort_order INTEGER NOT NULL DEFAULT 0,
        is_published INTEGER NOT NULL DEFAULT 1 CHECK (is_published IN (0, 1)),
        created_at TEXT NOT NULL DEFAULT (datetime('now')),
        updated_at TEXT NOT NULL DEFAULT (datetime('now')),
        FOREIGN KEY (cover_media_id) REFERENCES media(id) ON DELETE RESTRICT
      )"
    );

    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_gallery_moments_sort_order ON gallery_moments (sort_order)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_gallery_moments_published ON gallery_moments (is_published)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_gallery_moments_cover_media_id ON gallery_moments (cover_media_id)");
  } else {
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS gallery_moments (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(190) NOT NULL,
        gallery_url VARCHAR(512) NOT NULL,
        cover_media_id BIGINT UNSIGNED NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        is_published TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_gallery_moments_sort_order (sort_order),
        KEY idx_gallery_moments_published (is_published),
        KEY idx_gallery_moments_cover_media_id (cover_media_id),
        CONSTRAINT fk_gallery_moments_cover_media FOREIGN KEY (cover_media_id) REFERENCES media(id) ON DELETE RESTRICT
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
  }

  $ensured = true;
}

function normalize_gallery_url(string $value): string
{
  $url = trim($value);

  if ($url === '') {
    throw new InvalidArgumentException('gallery_url_required');
  }

  if (preg_match('/^https?:\/\//i', $url)) {
    return $url;
  }

  if ($url[0] === '/') {
    return $url;
  }

  throw new InvalidArgumentException('invalid_gallery_url');
}

function validate_gallery_title(string $value): string
{
  $title = trim($value);

  if ($title === '') {
    throw new InvalidArgumentException('title_required');
  }

  return mb_substr($title, 0, 190);
}

function delete_media_if_orphaned(PDO $pdo, int $mediaId): void
{
  if ($mediaId <= 0) {
    return;
  }

  $countStmt = $pdo->prepare('SELECT COUNT(*) FROM gallery_moments WHERE cover_media_id = ?');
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

function find_gallery_moment(PDO $pdo, int $id): ?array
{
  $stmt = $pdo->prepare(
    'SELECT gm.id, gm.title, gm.gallery_url, gm.cover_media_id, gm.sort_order, gm.is_published, gm.created_at, gm.updated_at,
            m.original_name, m.mime_type, m.file_size, m.storage_key
     FROM gallery_moments gm
     LEFT JOIN media m ON m.id = gm.cover_media_id
     WHERE gm.id = ?
     LIMIT 1'
  );
  $stmt->execute([$id]);
  $row = $stmt->fetch();

  return $row ?: null;
}

function list_gallery_moments(PDO $pdo, bool $publishedOnly = true): array
{
  $sql =
    'SELECT gm.id, gm.title, gm.gallery_url, gm.cover_media_id, gm.sort_order, gm.is_published, gm.created_at, gm.updated_at,
            m.original_name, m.mime_type, m.file_size, m.storage_key
     FROM gallery_moments gm
     LEFT JOIN media m ON m.id = gm.cover_media_id';

  if ($publishedOnly) {
    $sql .= ' WHERE gm.is_published = 1';
  }

  $sql .= ' ORDER BY gm.sort_order ASC, gm.id ASC';
  $rows = $pdo->query($sql)->fetchAll();

  return array_map(static fn(array $row): array => serialize_gallery_moment($row), $rows ?: []);
}

function serialize_gallery_moment(array $row): array
{
  $mediaId = (int) ($row['cover_media_id'] ?? 0);

  return [
    'id' => (int) $row['id'],
    'title' => (string) $row['title'],
    'galleryUrl' => (string) $row['gallery_url'],
    'imageUrl' => $mediaId > 0
      ? media_public_url($mediaId, (string) ($row['original_name'] ?? ''), (string) ($row['mime_type'] ?? ''), 'mariage-gallery')
      : '',
    'mediaId' => $mediaId,
    'sortOrder' => (int) $row['sort_order'],
    'isPublished' => (bool) $row['is_published'],
    'originalName' => (string) ($row['original_name'] ?? ''),
    'mimeType' => (string) ($row['mime_type'] ?? ''),
    'fileSize' => (int) ($row['file_size'] ?? 0),
    'createdAt' => (string) ($row['created_at'] ?? ''),
    'updatedAt' => (string) ($row['updated_at'] ?? '')
  ];
}
