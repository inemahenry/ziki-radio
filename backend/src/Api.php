<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Http.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Station.php';
require_once __DIR__ . '/Broadcast.php';
require_once __DIR__ . '/Catalog.php';
require_once __DIR__ . '/Audio.php';
require_once __DIR__ . '/Dashboard.php';
require_once __DIR__ . '/Schedules.php';

function dispatch(array $config): array
{
    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        || !preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?$/D', $host)) {
        throw new ApiError(403, 'Local access only');
    }
    $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
    if (isset($_SERVER['HTTP_ORIGIN']) && strtolower($_SERVER['HTTP_ORIGIN']) !== "$scheme://$host") {
        throw new ApiError(403, 'Same origin required');
    }

    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (!is_string($uri) || !str_starts_with($uri, '/api/')) {
        throw new ApiError(404, 'Route not found');
    }
    $path = substr($uri, 4);
    if (in_array($path, ['/station', '/now-playing', '/upcoming', '/listeners'], true)) {
        return Station::endpoint($path, $config);
    }
    $auth = in_array($path, ['/auth/session', '/auth/login', '/auth/logout'], true);
    $dashboard = in_array($path, ['/admin/overview', '/admin/activity', '/admin/statistics', '/admin/sample', '/admin/broadcast'], true);
    if (!$auth && !$dashboard && $path !== '/tracks/upload'
        && !preg_match('#^/(genres|tracks|playlists|schedules)(?:/([1-9][0-9]{0,9})(/tracks|/preview)?)?$#D', $path, $match)) {
        throw new ApiError(404, 'Route not found');
    }
    $db = Database::connect($config);
    Auth::start($config['database']);
    if ($auth) {
        return Auth::endpoint($db, $path);
    }
    Auth::requireAdmin($db);
    session_write_close();
    try {
        if ($path === '/admin/broadcast') return Broadcast::command($db);
        if ($dashboard) return Dashboard::read($db, $path);
        if ($path === '/tracks/upload') return Audio::upload($db);
        $id = isset($match[2]) ? positiveInt((int)$match[2]) : null;
        $suffix = $match[3] ?? '';
        if ($match[1] === 'tracks' && $suffix === '/preview') Audio::preview($db, $id);
        if (($match[1] === 'genres' && $id) || ($suffix && ($match[1] !== 'playlists' || $suffix !== '/tracks'))) {
            throw new ApiError(404, 'Route not found');
        }
        if ($match[1] === 'schedules') return Schedules::handle($db, $id);
        return (new Catalog($db))->handle($match[1], $id, $suffix === '/tracks');
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
}

function serve(string $configPath): void
{
    ini_set('display_errors', '0');
    ini_set('zend.exception_ignore_args', '1');
    header_remove('X-Powered-By');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    try {
        if (!is_file($configPath)) {
            throw new ApiError(503, 'API configuration unavailable');
        }
        $result = dispatch(require $configPath);
    } catch (ApiError $e) {
        http_response_code($e->status);
        $result = ['error' => $e->getMessage()];
    } catch (PDOException $e) {
        $driverCode = $e->errorInfo[1] ?? 0;
        [$status, $message] = match ($driverCode) {
            1062 => [409, 'Record already exists'],
            1451 => [409, 'Record is still referenced'],
            1452 => [422, 'Unknown related record'],
            1205, 1213 => [409, 'Concurrent change. Retry the request.'],
            default => [503, 'Database unavailable'],
        };
        http_response_code($status);
        $result = ['error' => $message];
    } catch (Throwable $e) {
        http_response_code(500);
        $result = ['error' => 'Internal server error'];
    }
    echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}
