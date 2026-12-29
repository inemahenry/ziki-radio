<?php
declare(strict_types=1);
require __DIR__ . '/provision.php';

$name = $argv[1] ?? '';
if ($argc !== 2 || !preg_match('/^[a-zA-Z0-9_.-]{3,64}$/D', $name) || stream_isatty(STDIN)) {
    fwrite(STDERR, "Pass a username and pipe the private password through stdin as described in docs/phase-6.md.\n");
    exit(1);
}
$password = rtrim((string)fgets(STDIN, 1024), "\r\n");
try {
    $operator = operatorConnection();
    $operator->exec('USE ziki_radio');
    createAdministrator($operator, $name, $password);
    unset($password);
    echo "ZIKI administrator created.\n";
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, "Use at least 12 characters and at most 512 UTF-8 bytes.\n");
    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR, "Administrator creation failed. Check setup privileges and username uniqueness.\n");
    exit(1);
}
