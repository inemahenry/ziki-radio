<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
require __DIR__ . '/../src/Api.php';
require __DIR__ . '/Engine.php';

if ($argc !== 2 || $argv[1] !== '--live') {
    fwrite(STDERR, "Run with --live only after the legacy source has released /live.mp3.\n");
    exit(1);
}
$config = require __DIR__ . '/../config/database.local.php';
try {
    if ($config['database'] !== 'ziki_radio') throw new RuntimeException('Incorrect database');
    $engine = new Engine(Database::connect($config));
} catch (Throwable $e) {
    fwrite(STDERR, "Cannot acquire the live station. Check the worker lock, mount, database and Icecast.\n");
    exit(1);
}
echo "ZIKI worker active on /live.mp3\n";
while (true) {
    try {
        $engine->tick();
        usleep(650000);
    } catch (Throwable $e) {
        // The standalone Liquidsoap queue continues playing if MariaDB disconnects.
        fwrite(STDERR, gmdate('c') . ' Worker tick failed: ' . get_class($e) . ' ' . $e->getCode() . "\n");
        sleep(3);
        if ($e instanceof PDOException) {
            try {
                $engine->reconnect(Database::connect($config));
            } catch (Throwable) {
                // Try again on the next tick.
            }
        }
    }
}
