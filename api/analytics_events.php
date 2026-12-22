<?php

// Evenements de clic anonymes (assistant virtuel...) : nom, libelle, page, appareil, langue.
// Enregistres seulement si le visiteur a accepte les statistiques (controle cote site, comme les pages vues).

function ensure_analytics_events_schema(PDO $pdo): void
{
  static $ensured = false;

  if ($ensured) {
    return;
  }

  if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS analytics_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        label TEXT NOT NULL DEFAULT '',
        path TEXT NOT NULL DEFAULT '/',
        device TEXT NOT NULL DEFAULT 'desktop',
        lang TEXT NOT NULL DEFAULT 'fr',
        session_id TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL DEFAULT (datetime('now'))
      )"
    );
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_analytics_events_name_date ON analytics_events (name, created_at)');
  } else {
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS analytics_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(64) NOT NULL,
        label VARCHAR(300) NOT NULL DEFAULT '',
        path VARCHAR(255) NOT NULL DEFAULT '/',
        device VARCHAR(16) NOT NULL DEFAULT 'desktop',
        lang VARCHAR(4) NOT NULL DEFAULT 'fr',
        session_id VARCHAR(64) NOT NULL DEFAULT '',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_analytics_events_name_date (name, created_at)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
  }

  $ensured = true;
}

// Noms autorises (evite de remplir la base avec n'importe quoi)
function analytics_event_names(): array
{
  return [
    'assistant_open',
    'assistant_teaser',
    'assistant_suggestion',
    'assistant_question',
    'assistant_answered',
    'assistant_unanswered',
    'assistant_action',
    'assistant_close_no_click',
    'assistant_quote_sent'
  ];
}
