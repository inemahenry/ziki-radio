<?php
declare(strict_types=1);

final class Auth
{
    private const IDLE = 1800;
    private const LIFETIME = 28800;

    public static function start(string $database): void
    {
        $directory = __DIR__ . '/../../storage/sessions/' . $database;
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Session storage unavailable');
        }
        session_save_path($directory);
        session_name('ZIKIADMIN');
        $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/api/', 'secure' => $secure,
            'httponly' => true, 'samesite' => 'Strict',
        ]);
        if (!session_start([
            'use_strict_mode' => 1, 'use_only_cookies' => 1, 'use_trans_sid' => 0,
            'gc_maxlifetime' => self::IDLE,
        ])) {
            throw new RuntimeException('Session start failed');
        }
        if (isset($_SESSION['id']) &&
            (time() - $_SESSION['seen'] >= self::IDLE || time() - $_SESSION['since'] >= self::LIFETIME)) {
            self::rotate();
        }
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    private static function rotate(): void
    {
        $_SESSION = [];
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Session renewal failed');
        }
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    public static function checkCsrf(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET' &&
            !hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
            throw new ApiError(403, 'Invalid session token');
        }
    }

    private static function current(PDO $db): ?array
    {
        if (!isset($_SESSION['id'])) {
            return null;
        }
        $admin = query($db, 'SELECT id, username FROM administrators WHERE id = ? AND active = 1',
            [$_SESSION['id']])->fetch();
        if (!$admin) {
            self::rotate();
            return null;
        }
        // Dashboard polling must not extend an unattended session.
        if (!in_array(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), ['/api/admin/overview', '/api/admin/statistics'], true)) {
            $_SESSION['seen'] = time();
        }
        return $admin;
    }

    public static function requireAdmin(PDO $db): void
    {
        if (!self::current($db)) {
            throw new ApiError(401, 'Administrator login required');
        }
        self::checkCsrf();
    }

    private static function login(PDO $db): void
    {
        $data = body(['username', 'password']);
        $name = field($data['username'] ?? null, 64, 'username');
        $password = $data['password'] ?? null;
        if (!is_string($password) || strlen($password) > 512 || $password === '') {
            throw new ApiError(422, 'Invalid login fields');
        }
        $address = inet_pton($_SERVER['REMOTE_ADDR']);
        query($db, 'INSERT INTO login_limits (address, window_start, attempts) VALUES (?, UTC_TIMESTAMP(), 1)
            ON DUPLICATE KEY UPDATE
              attempts = IF(window_start <= UTC_TIMESTAMP() - INTERVAL 10 MINUTE, 1, attempts + 1),
              window_start = IF(attempts = 1, UTC_TIMESTAMP(), window_start)', [$address]);
        if (query($db, 'SELECT attempts FROM login_limits WHERE address = ?', [$address])->fetchColumn() > 8) {
            throw new ApiError(429, 'Too many login attempts. Try again later.');
        }

        $admin = query($db, 'SELECT id, password_hash, active FROM administrators WHERE username = ?', [$name])->fetch();
        if ($admin) {
            $valid = password_verify($password, $admin['password_hash']);
        } else {
            // Perform comparable work even for a name that has never been registered.
            password_hash($password, PASSWORD_ARGON2ID);
            $valid = false;
        }
        if (!$valid || !$admin['active']) {
            throw new ApiError(401, 'Invalid credentials');
        }
        query($db, 'DELETE FROM login_limits WHERE address = ?', [$address]);
        query($db, 'UPDATE administrators SET last_login_at = UTC_TIMESTAMP() WHERE id = ?', [$admin['id']]);
        self::rotate();
        $_SESSION['id'] = $admin['id'];
        $_SESSION['since'] = $_SESSION['seen'] = time();
    }

    public static function endpoint(PDO $db, string $path): array
    {
        allowMethods($path === '/auth/session' ? 'GET' : 'POST');
        self::checkCsrf();
        if ($path === '/auth/login') {
            self::login($db);
        } elseif ($path === '/auth/logout') {
            $_SESSION = [];
            $cookie = session_get_cookie_params();
            setcookie(session_name(), '', [
                'path' => $cookie['path'], 'secure' => $cookie['secure'], 'httponly' => true,
                'samesite' => 'Strict', 'expires' => 1,
            ]);
            session_destroy();
            return ['authenticated' => false];
        }
        $admin = self::current($db);
        return ['authenticated' => $admin !== null, 'administrator' => $admin, 'csrf_token' => $_SESSION['csrf'],
            'setup_required' => !$admin && !query($db, 'SELECT 1 FROM administrators LIMIT 1')->fetchColumn()];
    }
}
