<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
require_once __DIR__ . '/../src/Database.php';

function operatorConnection(): PDO
{
    $db = new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4',
        getenv('ZIKI_SETUP_USER') ?: 'root', getenv('ZIKI_SETUP_PASSWORD') ?: '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
            PDO::ATTR_TIMEOUT => 3,
        ]);
    $db->exec("SET SESSION time_zone = '+00:00'");
    return $db;
}

function newConfig(bool $test): array
{
    $suffix = $test ? '_test_' . bin2hex(random_bytes(6)) : '';
    return [
        'database' => 'ziki_radio' . $suffix,
        'user' => 'ziki_api' . $suffix,
        'password' => bin2hex(random_bytes(32)),
    ];
}

function createAdministrator(PDO $operator, string $username, #[SensitiveParameter] string $password): void
{
    if (!preg_match('/^[a-zA-Z0-9_.-]{3,64}$/D', $username)
        || !mb_check_encoding($password, 'UTF-8') || mb_strlen($password, 'UTF-8') < 12
        || strlen($password) > 512 || trim($password) === '' || str_contains($password, "\0")) {
        throw new InvalidArgumentException('Invalid account details');
    }
    $hash = password_hash($password, PASSWORD_ARGON2ID);
    query($operator, 'INSERT INTO administrators (username, password_hash) VALUES (?, ?)', [$username, $hash]);
}

function installSchema(PDO $operator, array $config): void
{
    $name = $config['database'];
    $user = $config['user'];
    if (!preg_match('/^ziki_radio(?:_test_[a-f0-9]{12})?$/D', $name)
        || $user !== str_replace('ziki_radio', 'ziki_api', $name)) {
        throw new RuntimeException('Invalid ZIKI installation target');
    }
    if (query($operator, 'SELECT 1 FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$name])->fetchColumn()
        || query($operator, 'SELECT 1 FROM mysql.user WHERE User = ?', [$user])->fetchColumn()) {
        throw new RuntimeException('ZIKI target already exists');
    }

    // MariaDB DDL uses fixed SQL and validated identifiers, never request data.
    $sql = file_get_contents(__DIR__ . '/../../database/schema.sql');
    foreach (explode(';', str_replace('ziki_radio', $name, $sql)) as $statement) {
        if (trim($statement) !== '') {
            $operator->exec($statement);
        }
    }

    $account = "'$user'@'127.0.0.1'";
    $operator->exec("CREATE USER $account IDENTIFIED BY " . $operator->quote($config['password']));
    $grants = [
        'administrators' => 'SELECT, UPDATE (last_login_at)',
        'login_limits' => 'SELECT, INSERT, UPDATE, DELETE',
        'genres' => 'SELECT, INSERT',
        'tracks' => 'SELECT, INSERT, UPDATE, DELETE',
        'playlists' => 'SELECT, INSERT, UPDATE, DELETE',
        'playlist_tracks' => 'SELECT, INSERT, DELETE',
        'listener_statistics' => 'SELECT, INSERT',
        'music_schedules' => 'SELECT, INSERT, UPDATE, DELETE',
        'broadcasting_history' => 'SELECT, INSERT, UPDATE',
        'playback_state' => 'SELECT, INSERT, UPDATE',
        'broadcast_control' => 'SELECT, UPDATE',
    ];
    foreach ($grants as $table => $permissions) {
        $operator->exec("GRANT $permissions ON $name.$table TO $account");
    }
    Database::connect($config);
}
