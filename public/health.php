<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

try {
    if (!row(database(), 'SELECT id FROM shop_settings WHERE id = 1')) {
        throw new RuntimeException('Missing shop settings.');
    }
    echo "ok\n";
} catch (Throwable $error) {
    error_log($error->getMessage());
    http_response_code(503);
    echo "unavailable\n";
}
