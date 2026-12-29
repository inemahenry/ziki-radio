<?php
declare(strict_types=1);

function dashboardTests(Closure $call, string $token, PDO $db, string $path): void
{
    $overview = $call('GET', 'admin/overview', 200);
    check($overview['station']['status'] === 'live' && $overview['server']['free_bytes'] > 0, 'Real server overview');
    $activity = $call('GET', 'admin/activity', 200);
    check($activity['history'] === [] && array_key_exists('events', $activity), 'Activity lists');
    foreach ($activity['events'] ?? [] as $entry) {
        check(array_keys($entry) === ['time', 'level', 'component', 'message'], 'Structured log only');
    }
    $call('POST', 'admin/sample', 403);
    $call('POST', 'admin/sample', 201, null, $token);
    $stats = $call('GET', 'admin/statistics', 200);
    check(count($stats['samples']) === 2 && $stats['summary']['samples'] === 2, 'Real sample report');
    $call('POST', 'admin/skip', 404, null, $token);
    echo "PASS  Overview, listener reports, log projection and rejection of unregistered control paths\n";

    $playlist = $call('POST', 'playlists', 201, ['name' => 'Schedule test'], $token);
    $slot = ['playlist_id' => $playlist['id'], 'starts_at' => '2030-01-01T00:00:00Z',
        'ends_at' => '2030-01-01T01:00:00Z', 'enabled' => true];
    $call('POST', 'schedules', 403, $slot);
    $call('POST', 'schedules', 422, ['starts_at' => '2030-02-31T01:00:00Z'] + $slot, $token);
    $call('POST', 'schedules', 422, ['ends_at' => $slot['starts_at']] + $slot, $token);
    $saved = $call('POST', 'schedules', 201, $slot, $token);
    $call('POST', 'schedules', 409, $slot, $token);
    $call('DELETE', 'playlists/' . $playlist['id'], 409, null, $token);
    $call('PUT', 'schedules/' . $saved['id'], 200, ['enabled' => false] + $slot, $token);
    $rows = $call('GET', 'schedules', 200)['schedules'];
    check(count($rows) === 1 && !$rows[0]['enabled'] && $rows[0]['playlist'] === $playlist['name'], 'Schedule edit');
    $call('DELETE', 'schedules/' . $saved['id'], 200, null, $token);
    echo "PASS  Scheduling, time validation, overlap rejection and playlist protection\n";

    $input = ['type' => 'song', 'audio' => new CURLFile($path, 'audio/mpeg', 'audio.mp3')];
    $call('POST', 'tracks/upload', 403, $input);
    $call('POST', 'tracks/upload', 422, ['type' => 'other'] + $input, $token);
    $call('POST', 'tracks/upload', 422, ['audio' => new CURLFile(__FILE__, 'audio/mpeg', 'audio.mp3')] + $input, $token);
    $call('POST', 'tracks/upload', 422, ['audio' => new CURLFile($path, 'audio/mpeg', 'wrong.flac')] + $input, $token);
    require_once __DIR__ . '/../vendor/autoload.php';
    $info = (new getID3())->analyze($path);
    $files = [];
    try {
        foreach (['song','dj_mix','jingle'] as $type) {
            $saved = $call('POST', 'tracks/upload', 201, ['type' => $type] + $input, $token);
            $resource = 'tracks/' . $saved['id'];
            $track = $call('GET', $resource, 200);
            check(Audio::managed($track['file_path'], $type), 'Random managed file path');
            $original = __DIR__ . '/../../storage/' . $track['file_path'];
            $trash = __DIR__ . '/../../storage/trash/' . basename($original);
            $files[] = $original;
            $files[] = $trash;
            check(is_file($original) && filesize($original) === filesize($path), 'Stored file');
            check($track['duration_seconds'] === (int)round($info['playtime_seconds']), 'Extracted duration');
            foreach (['title', 'artist', 'genre'] as $key) {
                $tag = $info['tags']['id3v2'][$key][0] ?? null;
                if (is_string($tag) && trim($tag) !== '') {
                    check($saved[$key] === trim($tag), "Extracted $key");
                }
            }
            $preview = $call('GET', "$resource/preview", 206, null, null, ['Range: bytes=0-127']);
            check($preview['length'] === 128 && $preview['range'], 'Preview range');
            $call('GET', "$resource/preview", 416, null, null, ['Range: bytes=9999999999-']);
            $call('PATCH', $resource, 422, ['file_path' => 'music/' . basename($path)], $token);
            $updated = $call('PATCH', $resource, 200, ['title' => 'Temporary', 'artist' => 'Local', 'genre_id' => null], $token);
            check($updated['title'] === 'Temporary', 'Uploaded metadata editing');
            $order = 'playlists/' . $playlist['id'] . '/tracks';
            $call('PUT', $order, 200, ['track_ids' => [$track['id']]], $token);
            $call('DELETE', $resource, 409, null, $token);
            check(is_file($original), 'Referenced upload preserved');
            $call('PUT', $order, 200, ['track_ids' => []], $token);
            $call('DELETE', $resource, 200, null, $token);
            clearstatcache();
            check(is_file($trash) && !is_file($original) && is_file($path), 'Private trash');
            $call('GET', "$resource/preview", 404);
        }
    } finally {
        foreach ($files as $file) {
            if (is_file($file)) unlink($file);
        }
    }
    $call('DELETE', 'playlists/' . $playlist['id'], 200, null, $token);
    check(!query($db, 'SELECT 1 FROM tracks LIMIT 1')->fetchColumn(), 'No remaining test tracks');
    echo "PASS  Three upload types, MIME validation, tag extraction, ranged preview, edits and reversible deletion\n";
}
