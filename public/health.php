<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

$recordTiming = null;
if (getenv('SHOP_DB_TIMING') === '1' && ($_GET['timing'] ?? null) === '1') {
    $timings = [];
    $recordTiming = static function (string $phase, int|float $nanoseconds) use (&$timings): void {
        $timings[] = sprintf('%s;dur=%.2F', $phase, $nanoseconds / 1_000_000);
    };
}

try {
    $db = database($recordTiming);
    $queryStart = hrtime(true);
    if (!row($db, 'SELECT id FROM shop_settings WHERE id = 1')) {
        throw new RuntimeException('Missing shop settings.');
    }
    if ($recordTiming !== null) {
        $recordTiming('db_query', hrtime(true) - $queryStart);
        header('Server-Timing: ' . implode(', ', $timings));
    }
    echo "ok\n";
} catch (Throwable $error) {
    error_log($error->getMessage());
    http_response_code(503);
    echo "unavailable\n";
}
