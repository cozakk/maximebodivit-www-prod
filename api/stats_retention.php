<?php

// Statistiques gardees 25 mois au plus (duree citee par la CNIL pour la mesure d'audience,
// et annoncee sur la page Mentions legales : src/content/legal.ts).
const STATS_RETENTION_MONTHS = 25;

function purge_old_stats(PDO $pdo): int
{
  $limit = (new DateTimeImmutable('-' . STATS_RETENTION_MONTHS . ' months', stats_db_timezone()))->format('Y-m-d H:i:s');
  $deleted = 0;
  foreach (['pageviews', 'analytics_events', 'web_vitals'] as $table) {
    try {
      $stmt = $pdo->prepare("DELETE FROM {$table} WHERE created_at < ?");
      $stmt->execute([$limit]);
      $deleted += $stmt->rowCount();
    } catch (Throwable $e) {
      // Table pas encore creee : rien a effacer
    }
  }
  return $deleted;
}
