<?php
declare(strict_types=1);
require __DIR__ . '/provision.php';

$configPath = __DIR__ . '/../config/database.local.php';
try {
    if (file_exists($configPath)) {
        throw new RuntimeException('Configuration already exists');
    }
    $operator = operatorConnection();
    $config = newConfig(false);
    installSchema($operator, $config);
    $handle = fopen($configPath, 'xb');
    $contents = "<?php\nreturn " . var_export($config, true) . ";\n";
    if (!$handle || fwrite($handle, $contents) !== strlen($contents)) {
        throw new RuntimeException('Configuration write failed');
    }
    fclose($handle);
    chmod($configPath, 0600);
    echo "Created ziki_radio and its loopback API account. Connection verified.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Installation stopped. Check the local connection, privileges, existing ZIKI targets and config directory. Code " . $error->getCode() . "\n");
    exit(1);
}
