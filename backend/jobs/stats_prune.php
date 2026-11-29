<?php
/**
 * Background: delete statistics rows older than N days.
 * Usage: php backend/jobs/stats_prune.php [days]
 * Cron example (daily 03:25): 25 3 * * * php /path/to/backend/jobs/stats_prune.php 365
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

require_once dirname(__DIR__) . '/lib/db.php';
require_once dirname(__DIR__) . '/lib/stats.php';

$config = ad_config();
$days = isset($argv[1]) ? (int) $argv[1] : (int) ($config['stats_retention_days'] ?? 365);
if ($days < 1) {
    fwrite(STDERR, "Usage: stats_prune.php [days>=1]\n");
    exit(1);
}

try {
    $removed = ad_stats_prune($days);
} catch (Throwable $e) {
    fwrite(STDERR, 'stats prune failed: ' . $e->getMessage() . "\n");
    exit(1);
}

$cutoff = date('Y-m-d', strtotime('-' . $days . ' days'));
fwrite(STDOUT, sprintf("stats: removed %d rows older than %d days (before %s)\n", $removed, $days, $cutoff));
exit(0);
