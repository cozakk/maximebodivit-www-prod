<?php

// Performances reelles des visiteurs (Core Web Vitals) : une ligne par chargement de page mesure

function ensure_web_vitals_schema(PDO $pdo): void
{
  static $ensured = false;

  if ($ensured) {
    return;
  }

  if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS web_vitals (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        path TEXT NOT NULL DEFAULT '/',
        device TEXT NOT NULL DEFAULT 'desktop',
        lang TEXT NOT NULL DEFAULT 'fr',
        connection TEXT NOT NULL DEFAULT '',
        lcp INTEGER NULL,
        cls REAL NULL,
        inp INTEGER NULL,
        fcp INTEGER NULL,
        ttfb INTEGER NULL,
        session_id TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL DEFAULT (datetime('now'))
      )"
    );
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_web_vitals_date ON web_vitals (created_at)');
  } else {
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS web_vitals (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        path VARCHAR(255) NOT NULL DEFAULT '/',
        device VARCHAR(16) NOT NULL DEFAULT 'desktop',
        lang VARCHAR(4) NOT NULL DEFAULT 'fr',
        connection VARCHAR(16) NOT NULL DEFAULT '',
        lcp INT UNSIGNED NULL,
        cls DECIMAL(8,4) NULL,
        inp INT UNSIGNED NULL,
        fcp INT UNSIGNED NULL,
        ttfb INT UNSIGNED NULL,
        session_id VARCHAR(64) NOT NULL DEFAULT '',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_web_vitals_date (created_at)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
  }

  $ensured = true;
}

// Seuils de Google : [bon jusqu'a, mauvais au-dela]
function web_vitals_thresholds(): array
{
  return [
    'lcp' => [2500, 4000],
    'cls' => [0.1, 0.25],
    'inp' => [200, 500],
    'fcp' => [1800, 3000],
    'ttfb' => [800, 1800]
  ];
}

function web_vitals_percentile(array $values, float $percentile): ?float
{
  if (!$values) {
    return null;
  }
  sort($values);
  $index = (int) ceil($percentile * count($values)) - 1;
  return (float) $values[max(0, min(count($values) - 1, $index))];
}
