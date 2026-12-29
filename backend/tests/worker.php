<?php
declare(strict_types=1);

// Exercise a real CLI worker exit without touching the production database or source.
$key = getenv('ZIKI_TEST_KEY');
if (PHP_SAPI !== 'cli' || !$key || !preg_match('/^[a-f0-9]{12}$/D', $key)) exit(1);
require __DIR__ . '/../src/Api.php';
require __DIR__ . '/../bin/Engine.php';
$config = require __DIR__ . "/../config/test-$key.local.php";
if ($config['database'] !== "ziki_radio_test_$key") exit(1);
$worker = new Engine(Database::connect($config), 9);
while (true) {
    $worker->tick();
    usleep(300000);
}
