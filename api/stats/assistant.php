<?php

// Statistiques de l'assistant virtuel (clics, questions, actions) sur la periode demandee
$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../analytics_events.php';

apply_security_headers();
apply_cors($config, true);
handle_options(['GET']);
require_method('GET');
require_admin_auth($config);

header('Cache-Control: no-store');

$rangeDays = parse_range_param($_GET['range'] ?? null);
$start = range_start_datetime($rangeDays);

try {
  $pdo = db($config);
  ensure_analytics_events_schema($pdo);

  $count = static function (string $name) use ($pdo, $start): int {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM analytics_events WHERE name = ? AND created_at >= ?');
    $stmt->execute([$name, $start]);
    return (int) $stmt->fetchColumn();
  };
  $top = static function (string $name, string $column = 'label', int $limit = 10) use ($pdo, $start): array {
    $stmt = $pdo->prepare(
      "SELECT {$column} AS label, COUNT(*) AS total FROM analytics_events WHERE name = ? AND created_at >= ? GROUP BY {$column} ORDER BY total DESC LIMIT {$limit}"
    );
    $stmt->execute([$name, $start]);
    return array_map(static fn(array $row): array => ['label' => (string) $row['label'], 'count' => (int) $row['total']], $stmt->fetchAll() ?: []);
  };

  $conversations = $pdo->prepare("SELECT COUNT(DISTINCT session_id) FROM analytics_events WHERE name = 'assistant_open' AND created_at >= ?");
  $conversations->execute([$start]);
  $visitors = $pdo->prepare('SELECT COUNT(DISTINCT session_id) FROM pageviews WHERE created_at >= ?');
  $visitors->execute([$start]);
  $visitorCount = (int) $visitors->fetchColumn();
  $opens = $count('assistant_open');

  $unanswered = $pdo->prepare("SELECT label, path, created_at FROM analytics_events WHERE name = 'assistant_unanswered' AND created_at >= ? ORDER BY created_at DESC LIMIT 40");
  $unanswered->execute([$start]);

  send_json([
    'totals' => [
      'opens' => $opens,
      'conversations' => (int) $conversations->fetchColumn(),
      'visitors' => $visitorCount,
      'teaserClicks' => $count('assistant_teaser'),
      'suggestionClicks' => $count('assistant_suggestion'),
      'questionsTyped' => $count('assistant_question'),
      'answered' => $count('assistant_answered'),
      'unanswered' => $count('assistant_unanswered'),
      'actionClicks' => $count('assistant_action'),
      'closedWithoutClick' => $count('assistant_close_no_click'),
      'quotesSent' => $count('assistant_quote_sent')
    ],
    'topSuggestions' => $top('assistant_suggestion'),
    'actions' => $top('assistant_action'),
    'openPages' => $top('assistant_open', 'path'),
    'devices' => $top('assistant_open', 'device', 2),
    'langs' => $top('assistant_open', 'lang', 2),
    'unansweredQuestions' => array_map(
      static fn(array $row): array => ['question' => (string) $row['label'], 'path' => (string) $row['path'], 'date' => (string) $row['created_at']],
      $unanswered->fetchAll() ?: []
    )
  ]);
} catch (Throwable $e) {
  send_json(['error' => 'db_error'], 500);
}
