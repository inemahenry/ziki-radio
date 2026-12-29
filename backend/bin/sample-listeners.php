<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
ini_set('display_errors', '0');
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Http.php';
require __DIR__ . '/../src/Station.php';

try {
    $db = Database::connect(require __DIR__ . '/../config/database.local.php');
    if (!Station::sample($db)) {
        fwrite(STDERR, "No live listener count available. No sample written.\n");
        exit(1);
    }
    echo "Stored one real Icecast listener sample.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Sample unavailable. Check Icecast, the database and the one-sample-per-second limit.\n");
    exit(1);
}
