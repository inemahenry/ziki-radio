<?php
declare(strict_types=1);

require __DIR__ . '/../bin/provision.php';
require __DIR__ . '/../src/Api.php';
require __DIR__ . '/dashboard.php';
require __DIR__ . '/broadcast.php';

function check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
}

function requestApi(CurlHandle $client, string $base, string $method, string $path, int $status,
    ?array $body = null, ?string $token = null, array $headers = []): array
{
    $multipart = isset($body['audio']) && $body['audio'] instanceof CURLFile;
    if (!$multipart) $headers[] = 'Content-Type: application/json';
    if ($token !== null) {
        $headers[] = 'X-CSRF-Token: ' . $token;
    }
    curl_setopt_array($client, [
        CURLOPT_URL => $base . '/api/' . $path, CURLOPT_POSTFIELDS => $multipart ? $body : ($body === null ? '' : json_encode($body)),
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 6, CURLOPT_HEADER => true,
    ]);
    $raw = curl_exec($client);
    $code = curl_getinfo($client, CURLINFO_RESPONSE_CODE);
    check($raw !== false && $code === $status, "$method $path returned $code, expected $status");
    $size = curl_getinfo($client, CURLINFO_HEADER_SIZE);
    $response = substr($raw, $size);
    check(!str_contains($response, 'password_hash') && !str_contains($response, 'SQLSTATE'), 'Unexpected internal details');
    if ($path === 'auth/login' && $status === 200) {
        $cookie = strtolower(substr($raw, 0, $size));
        check(str_contains($cookie, 'httponly') && str_contains($cookie, 'samesite=strict'), 'Cookie attributes');
    }
    if ($status === 206) return ['length' => strlen($response), 'range' => str_contains($raw, 'Content-Range: bytes ')];
    $decoded = json_decode($response, true, 16);
    check(is_array($decoded), "$method $path returned invalid JSON ($status, " . strlen($response) . " bytes)");
    return $decoded;
}

function startServer(string $key, string $router): array
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    putenv("ZIKI_TEST_KEY=$key");
    putenv('ZIKI_SETUP_PASSWORD');
    $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $temp = __DIR__ . '/../../storage/incoming';
    if (!is_dir($temp)) mkdir($temp, 0700);
    $server = proc_open([PHP_BINARY, '-d', 'upload_tmp_dir=' . realpath($temp), '-d', 'display_errors=0',
        '-S', $address, '-t', __DIR__ . '/../public', $router],
        [['file', $null, 'r'], ['file', $null, 'w'], ['file', $null, 'w']],
        $pipes, null, null, ['bypass_shell' => true, 'create_no_window' => true]);
    check(is_resource($server), 'Local test server failed');
    for ($i = 0; $i < 60; $i++) {
        $probe = @stream_socket_client('tcp://' . $address, $err, $message, 0.15);
        if ($probe) {
            fclose($probe);
            return [$server, 'http://' . $address];
        }
        usleep(50000);
    }
    proc_terminate($server);
    proc_close($server);
    throw new RuntimeException('Local test server timed out');
}

function runTests(PDO $op, array $config, string $base): void
{
    $client = curl_init();
    curl_setopt($client, CURLOPT_COOKIEFILE, '');
    $call = fn(...$args) => requestApi($client, $base, ...$args);
    $db = Database::connect($config);
    $live = $call('GET', 'station', 200);
    check($live['status'] === 'live' && $live['mount'] === '/live.mp3', 'Live mount');
    check(is_int($live['listeners']), 'Live listener count');
    $now = $call('GET', 'now-playing', 200);
    check(array_key_exists('track', $now) && $now['source'] === 'icecast', 'Metadata source');
    $upcoming = $call('GET', 'upcoming', 200);
    check(!$upcoming['available'] && $upcoming['tracks'] === [], 'No invented queue');
    check(Station::sample($db), 'Record real snapshot');
    $stats = $call('GET', 'listeners', 200);
    check($stats['samples_24h']['samples'] === 1 && is_int($stats['listeners']), 'Listener statistics');
    $other = (object)['mount' => '/other.mp3'];
    $zero = (object)['listenurl' => 'http://localhost:8000/live.mp3', 'listeners' => 0];
    $parse = fn($source) => Station::parse((object)['icestats' => (object)['source' => $source]]);
    check($parse($other)['status'] === 'offline', 'Missing mount');
    check($parse([$other, $zero])['listeners'] === 0 && $parse($zero)['track'] === null, 'Zero and absent metadata');
    $zero->title = 'Title';
    $zero->artist = 'Artist';
    check($parse($zero)['track'] === ['title' => 'Title', 'artist' => 'Artist'], 'Metadata mapping');
    try {
        Station::parse(null);
        check(false, 'Missing status must fail');
    } catch (ApiError $e) {
        check($e->status === 503, 'Unavailable status');
    }
    echo "PASS  Live Icecast routes, sample storage, zero/offline/missing metadata and queue states\n";

    $name = 'test-' . bin2hex(random_bytes(6));
    $password = bin2hex(random_bytes(20));
    createAdministrator($op, $name, $password);
    $hash = query($op, 'SELECT password_hash FROM administrators WHERE username = ?', [$name])->fetchColumn();
    check(password_get_info($hash)['algoName'] === 'argon2id' && password_verify($password, $hash), 'Password storage');
    $account = ['username' => $name, 'password' => $password];
    $call('GET', 'tracks', 401);
    $call('POST', 'playlists', 401);
    $call('GET', 'genres', 401);
    foreach (['admin/overview','admin/statistics','admin/activity','schedules','tracks/1/preview'] as $path) {
        $call('GET', $path, 401);
    }
    $call('POST', 'tracks/upload', 401);
    $call('POST', 'admin/sample', 401);
    $call('POST', 'admin/broadcast', 401, ['action' => 'stop']);
    $call('POST', 'station', 405);
    $call('GET', 'unknown', 404);
    $call('GET', 'auth/session', 403, null, null, ['Origin: https://other.invalid']);
    $before = $call('GET', 'auth/session', 200);
    $pre = $before['csrf_token'];
    $cookies = curl_getinfo($client, CURLINFO_COOKIELIST);
    check(!$before['authenticated'], 'Unauthenticated session');
    $call('POST', 'auth/login', 403, $account);
    $call('POST', 'auth/login', 401, ['username' => $name, 'password' => bin2hex(random_bytes(18))], $pre);
    $session = $call('POST', 'auth/login', 200, $account, $pre);
    $token = $session['csrf_token'];
    check($token !== $pre && $cookies !== curl_getinfo($client, CURLINFO_COOKIELIST), 'Session renewal');
    check($session['authenticated'] && $session['administrator']['username'] === $name, 'Login');
    check($call('GET', 'auth/session', 200)['authenticated'], 'Session continuity');
    $call('POST', 'tracks', 403, [], $pre);
    $call('DELETE', 'playlists/1', 403);
    echo "PASS  Authentication, origin restrictions, cookie flags, session rotation, CSRF and authorization\n";

    $genre = $call('POST', 'genres', 201, ['name' => 'Test only'], $token);
    check(count($call('GET', 'genres', 200)['genres']) === 1, 'Genres');
    $paths = glob(__DIR__ . '/../../storage/music/*.mp3');
    check(count($paths) >= 1, 'At least one existing local MP3 is required');
    $song = ['type' => 'song', 'file_path' => 'music/' . basename($paths[0]),
        'title' => pathinfo($paths[0], PATHINFO_FILENAME), 'genre_id' => $genre['id']];
    foreach (['music/../private.mp3', 'music/file.php', 'C:/file.mp3', 'https://other.invalid/file.mp3', 'music/missing.mp3'] as $path) {
        $call('POST', 'tracks', 422, ['file_path' => $path] + $song, $token);
    }
    $call('POST', 'tracks', 422, ['type' => 'dj_mix'] + $song, $token);
    $call('POST', 'tracks', 422, ['type' => 'jingle'] + $song, $token);
    $track = $call('POST', 'tracks', 201, $song, $token);
    $id = $track['id'];
    $call('POST', 'tracks', 409, $song, $token);
    $call('PATCH', "tracks/$id", 200, ['genre_id' => null, 'artist' => "O'Neil"], $token);
    $edited = $call('GET', "tracks/$id", 200);
    check($edited['artist'] === "O'Neil" && $edited['genre_id'] === null, 'Track update');
    check(count($call('GET', 'tracks', 200)['tracks']) === 1, 'Track list');
    $ids = [$id];
    if (isset($paths[1])) {
        $second = $call('POST', 'tracks', 201, [
            'file_path' => 'music/' . basename($paths[1]), 'title' => pathinfo($paths[1], PATHINFO_FILENAME),
        ] + $song, $token);
        $ids[] = $second['id'];
    }
    echo "PASS  Genres, local MP3 registration, track reads and updates, rejected paths and duplicates\n";

    $playlist = $call('POST', 'playlists', 201, ['name' => 'Temporary playlist'], $token);
    $path = 'playlists/' . $playlist['id'];
    $call('PATCH', $path, 200, ['description' => 'Temporary'], $token);
    check(count($call('GET', 'playlists', 200)['playlists']) === 1, 'Playlist list');
    $order = [...array_reverse($ids), $id];
    $saved = $call('PUT', "$path/tracks", 200, ['track_ids' => $order], $token);
    check(array_column($saved['tracks'], 'track_id') === $order, 'Saved order');
    check(array_column($saved['tracks'], 'position') === range(1, count($order)), 'Positions');
    $call('PUT', "$path/tracks", 422, ['track_ids' => [$id, 4000000000]], $token);
    check($call('GET', $path, 200)['tracks'] === $saved['tracks'], 'Rollback on invalid ID');
    $call('DELETE', "tracks/$id", 409, null, $token);
    $op->beginTransaction();
    try {
        query($op, 'INSERT INTO music_schedules (playlist_id, starts_at, ends_at)
            VALUES (?, UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL 1 HOUR)', [$playlist['id']]);
        query($op, 'INSERT INTO broadcasting_history (track_id, playlist_id, started_at)
            VALUES (?, ?, UTC_TIMESTAMP())', [$id, $playlist['id']]);
        query($op, 'INSERT INTO playback_state (station_id, track_id, playlist_id, playlist_position)
            VALUES (1, ?, ?, 1)', [$order[0], $playlist['id']]);
        foreach ([
            'UPDATE music_schedules SET ends_at = starts_at',
            'UPDATE broadcasting_history SET ended_at = started_at - INTERVAL 1 SECOND',
            'UPDATE playback_state SET station_id = 2',
            'UPDATE playback_state SET playlist_position = NULL',
        ] as $statement) {
            try {
                $op->exec($statement);
                check(false, 'Missing database constraint');
            } catch (PDOException $e) {
                check(($e->errorInfo[1] ?? 0) === 4025, 'Expected MariaDB CHECK constraint');
            }
        }
    } finally {
        $op->rollBack();
    }
    echo "PASS  Schedule intervals, history timestamps and single-station playback constraints\n";
    $call('PUT', "$path/tracks", 200, ['track_ids' => []], $token);
    $call('DELETE', $path, 200, null, $token);
    foreach ($ids as $trackId) {
        $call('DELETE', "tracks/$trackId", 200, null, $token);
    }
    $call('GET', "tracks/$id", 404);
    check(is_file($paths[0]), 'Audio must survive deletion');
    dashboardTests($call, $token, $db, $paths[0]);
    $call('POST', 'admin/broadcast', 403, ['action' => 'skip']);
    $call('POST', 'admin/broadcast', 503, ['action' => 'start'], $token);
    if (in_array('--broadcast', $_SERVER['argv'], true)) broadcastTests($db, $call, $token, $paths);
    echo "PASS  Playlist CRUD, ordered repeats, rollback, protected references and metadata-only deletion\n";

    $call('POST', 'auth/logout', 200, null, $token);
    $call('GET', 'playlists', 401);
    $new = $call('GET', 'auth/session', 200);
    $call('POST', 'auth/login', 200, $account, $new['csrf_token']);
    query($op, 'UPDATE administrators SET active = 0 WHERE username = ?', [$name]);
    $call('GET', 'tracks', 401);
    $new = $call('GET', 'auth/session', 200);
    query($op, 'INSERT INTO login_limits (address, window_start, attempts) VALUES (?, UTC_TIMESTAMP(), 8)',
        [inet_pton('127.0.0.1')]);
    $call('POST', 'auth/login', 429, $account, $new['csrf_token']);
    echo "PASS  Logout, disabled account revocation and login throttling\n";
}

$config = newConfig(true);
$key = substr($config['database'], -12);
$path = __DIR__ . "/../config/test-$key.local.php";
$directory = __DIR__ . '/../../storage/sessions/' . $config['database'];
$installed = false;
$exit = 0;
try {
    $op = operatorConnection();
    installSchema($op, $config);
    $installed = true;
    check($op->query('SELECT DATABASE()')->fetchColumn() === $config['database'], 'Expected isolated test schema');
    check(file_put_contents($path, "<?php\nreturn " . var_export($config, true) . ";\n") !== false, 'Test config');
    [$server, $base] = startServer($key, __DIR__ . '/router.php');
    runTests($op, $config, $base);
} catch (Throwable $e) {
    $safe = get_class($e) === RuntimeException::class ? $e->getMessage() : get_class($e) . ' ' . $e->getCode();
    fwrite(STDERR, "FAIL  $safe on line " . $e->getLine() . "\n");
    $exit = 1;
} finally {
    if (isset($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    if ($installed && preg_match('/^[a-f0-9]{12}$/D', $key)
        && $config['database'] === "ziki_radio_test_$key" && $config['user'] === "ziki_api_test_$key") {
        if (is_file($path)) unlink($path);
        foreach (glob("$directory/sess_*") as $session) unlink($session);
        if (is_dir($directory)) rmdir($directory);
        $op->exec("DROP USER 'ziki_api_test_$key'@'127.0.0.1'");
        $op->exec("DROP DATABASE ziki_radio_test_$key");
        echo "Removed the temporary ZIKI schema and test account.\n";
    }
}
exit($exit);
