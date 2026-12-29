<?php
declare(strict_types=1);

$key = getenv('ZIKI_TEST_KEY');
if (PHP_SAPI !== 'cli-server' || !$key || !preg_match('/^[a-f0-9]{12}$/D', $key)) {
    exit;
}
require __DIR__ . '/../src/Api.php';
serve(__DIR__ . "/../config/test-$key.local.php");
