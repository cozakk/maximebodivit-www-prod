<?php

function ensure_page_content_schema(PDO $pdo): void
{
  static $ensured = false;

  if ($ensured) {
    return;
  }

  $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

  if ($driver === 'sqlite') {
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS page_contents (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        page_key TEXT NOT NULL UNIQUE,
        content_json TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now')),
        updated_at TEXT NOT NULL DEFAULT (datetime('now'))
      )"
    );
  } else {
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS page_contents (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        page_key VARCHAR(64) NOT NULL UNIQUE,
        content_json JSON NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
  }

  // Brouillon : ajout automatique des colonnes sur les bases existantes
  $columns = [];
  if ($driver === 'sqlite') {
    foreach ($pdo->query('PRAGMA table_info(page_contents)') as $column) {
      $columns[] = (string) $column['name'];
    }
  } else {
    foreach ($pdo->query('SHOW COLUMNS FROM page_contents') as $column) {
      $columns[] = (string) $column['Field'];
    }
  }
  if (!in_array('draft_json', $columns, true)) {
    $pdo->exec($driver === 'sqlite'
      ? 'ALTER TABLE page_contents ADD COLUMN draft_json TEXT NULL'
      : 'ALTER TABLE page_contents ADD COLUMN draft_json LONGTEXT NULL');
  }
  if (!in_array('draft_updated_at', $columns, true)) {
    $pdo->exec($driver === 'sqlite'
      ? 'ALTER TABLE page_contents ADD COLUMN draft_updated_at TEXT NULL'
      : 'ALTER TABLE page_contents ADD COLUMN draft_updated_at TIMESTAMP NULL');
  }

  $ensured = true;
}

function allowed_page_content_keys(): array
{
  $pages = ['global', 'home', 'mariage', 'entreprises', 'portfolio', 'portfolioVideo', 'blog', 'about', 'contact', 'assistant', 'lieux', 'coulisses'];

  // "<page>_en" : traductions anglaises de la page (version /en du site)
  return array_merge($pages, array_map(static fn(string $page): string => $page . '_en', $pages));
}

function validate_page_content_key(string $pageKey): string
{
  $value = trim($pageKey);

  if (!in_array($value, allowed_page_content_keys(), true)) {
    throw new InvalidArgumentException('invalid_page_key');
  }

  return $value;
}

function get_page_content(PDO $pdo, string $pageKey): ?array
{
  ensure_page_content_schema($pdo);
  $validatedKey = validate_page_content_key($pageKey);

  $stmt = $pdo->prepare('SELECT page_key, content_json, created_at, updated_at FROM page_contents WHERE page_key = ? LIMIT 1');
  $stmt->execute([$validatedKey]);
  $row = $stmt->fetch();

  if (!$row) {
    return null;
  }

  $decoded = json_decode((string) $row['content_json'], true);
  if (!is_array($decoded)) {
    $decoded = [];
  }

  return [
    'pageKey' => (string) $row['page_key'],
    'content' => $decoded,
    'createdAt' => (string) ($row['created_at'] ?? ''),
    'updatedAt' => (string) ($row['updated_at'] ?? '')
  ];
}

function encode_page_content(array $content): string
{
  $json = json_encode($content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  if ($json === false) {
    throw new RuntimeException('content_encode_failed');
  }
  return $json;
}

// Version publiee + brouillon eventuel (pour l'admin et l'apercu)
function get_page_content_with_draft(PDO $pdo, string $pageKey): ?array
{
  ensure_page_content_schema($pdo);
  $validatedKey = validate_page_content_key($pageKey);

  $stmt = $pdo->prepare('SELECT page_key, content_json, draft_json, updated_at, draft_updated_at FROM page_contents WHERE page_key = ? LIMIT 1');
  $stmt->execute([$validatedKey]);
  $row = $stmt->fetch();

  if (!$row) {
    return null;
  }

  $published = json_decode((string) $row['content_json'], true);
  $draft = $row['draft_json'] !== null ? json_decode((string) $row['draft_json'], true) : null;

  return [
    'pageKey' => (string) $row['page_key'],
    'content' => is_array($published) && $published !== [] ? $published : null,
    'draft' => is_array($draft) ? $draft : null,
    'updatedAt' => (string) ($row['updated_at'] ?? ''),
    'draftUpdatedAt' => $row['draft_updated_at'] !== null ? (string) $row['draft_updated_at'] : null
  ];
}

// Enregistre un brouillon sans toucher a la version publiee
function save_page_draft(PDO $pdo, string $pageKey, array $content): array
{
  ensure_page_content_schema($pdo);
  $validatedKey = validate_page_content_key($pageKey);
  $json = encode_page_content($content);
  $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

  if ($driver === 'sqlite') {
    $stmt = $pdo->prepare(
      "INSERT INTO page_contents (page_key, content_json, draft_json, draft_updated_at)
       VALUES (?, '{}', ?, datetime('now'))
       ON CONFLICT(page_key) DO UPDATE SET draft_json = excluded.draft_json, draft_updated_at = datetime('now')"
    );
  } else {
    $stmt = $pdo->prepare(
      "INSERT INTO page_contents (page_key, content_json, draft_json, draft_updated_at)
       VALUES (?, '{}', ?, CURRENT_TIMESTAMP)
       ON DUPLICATE KEY UPDATE draft_json = VALUES(draft_json), draft_updated_at = CURRENT_TIMESTAMP, updated_at = updated_at"
    );
  }
  $stmt->execute([$validatedKey, $json]);

  $saved = get_page_content_with_draft($pdo, $validatedKey);
  if (!$saved) {
    throw new RuntimeException('draft_save_failed');
  }
  return $saved;
}

// Supprime le brouillon : la page revient a sa version publiee
function discard_page_draft(PDO $pdo, string $pageKey): ?array
{
  ensure_page_content_schema($pdo);
  $validatedKey = validate_page_content_key($pageKey);
  $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
  $pdo->prepare($driver === 'sqlite'
    ? 'UPDATE page_contents SET draft_json = NULL, draft_updated_at = NULL WHERE page_key = ?'
    : 'UPDATE page_contents SET draft_json = NULL, draft_updated_at = NULL, updated_at = updated_at WHERE page_key = ?')
    ->execute([$validatedKey]);

  return get_page_content_with_draft($pdo, $validatedKey);
}

// Publie le contenu : il devient la version en ligne et le brouillon est supprime
function save_page_content(PDO $pdo, string $pageKey, array $content): array
{
  ensure_page_content_schema($pdo);
  $validatedKey = validate_page_content_key($pageKey);
  $json = encode_page_content($content);
  $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

  if ($driver === 'sqlite') {
    $stmt = $pdo->prepare(
      "INSERT INTO page_contents (page_key, content_json, updated_at)
       VALUES (?, ?, datetime('now'))
       ON CONFLICT(page_key) DO UPDATE SET content_json = excluded.content_json, updated_at = datetime('now'),
         draft_json = NULL, draft_updated_at = NULL"
    );
  } else {
    $stmt = $pdo->prepare(
      'INSERT INTO page_contents (page_key, content_json)
       VALUES (?, ?)
       ON DUPLICATE KEY UPDATE content_json = VALUES(content_json), updated_at = CURRENT_TIMESTAMP,
         draft_json = NULL, draft_updated_at = NULL'
    );
  }

  $stmt->execute([$validatedKey, $json]);

  $saved = get_page_content($pdo, $validatedKey);
  if (!$saved) {
    throw new RuntimeException('content_save_failed');
  }

  return $saved;
}
