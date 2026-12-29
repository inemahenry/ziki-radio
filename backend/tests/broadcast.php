<?php
declare(strict_types=1);
require_once __DIR__ . '/../bin/Engine.php';

function testWorkerExit(PDO $db, string $mount): ?string
{
    $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $worker = proc_open([PHP_BINARY, __DIR__ . '/worker.php'],
        [['file', $null, 'r'], ['file', $null, 'w'], ['file', $null, 'w']],
        $pipes, null, null, ['bypass_shell' => true, 'create_no_window' => true]);
    check(is_resource($worker), 'Test worker started');
    try {
        $limit = time() + 12;
        do {
            usleep(250000);
            if (!proc_get_status($worker)['running']) break;
            if (empty(Broadcast::state($db)['engine']['track'])) continue;
            $start = Station::read($mount)['stream_started_at'];
            if ($start) return $start;
        } while (time() < $limit);
        return null;
    } finally {
        proc_terminate($worker);
        proc_close($worker);
    }
}

function broadcastTests(PDO $db, Closure $call, string $token, array $paths): void
{
    check(count($paths) >= 2, 'Two existing MP3s are required');
    $live = Station::read()['stream_started_at'];
    $key = getenv('ZIKI_TEST_KEY');
    check($key && query($db, 'SELECT DATABASE()')->fetchColumn() === "ziki_radio_test_$key", 'Private test schema');
    $mount = "/ziki-test-$key.mp3";
    $files = $ids = [];
    $control = fn(string $action, ?int $playlist = null) =>
        $call('POST', 'admin/broadcast', 202, ['action' => $action, 'playlist_id' => $playlist], $token);
    $wait = function (string $label, Closure $until, int $seconds = 13) use (&$engine, $db) {
        $limit = microtime(true) + $seconds;
        do {
            $engine->tick();
            $state = Broadcast::state($db);
            if (!$state['pending'] && $until($state['engine'])) {
                echo "PASS  $label\n";
                return $state['engine'];
            }
            usleep(300000);
        } while (microtime(true) < $limit);
        throw new RuntimeException("Timed out: $label");
    };
    try {
        foreach (['song','dj_mix','jingle'] as $i => $type) {
            $path = $paths[$i % count($paths)];
            $saved = $call('POST', 'tracks/upload', 201, [
                'type' => $type, 'audio' => new CURLFile($path, 'audio/mpeg', basename($path))
            ], $token);
            $ids[] = $id = $saved['id'];
            $row = $call('GET', 'tracks/' . $id, 200);
            check(Audio::managed($row['file_path'], $type), 'Test upload isolation');
            $files[] = __DIR__ . '/../../storage/' . $row['file_path'];
        }
        $list = $call('POST', 'playlists', 201, ['name' => 'Isolated order'], $token)['id'];
        $empty = $call('POST', 'playlists', 201, ['name' => 'Empty fallback test'], $token)['id'];
        $call('PUT', "playlists/$list/tracks", 200, ['track_ids' => [$ids[2], $ids[1], $ids[0]]], $token);
        $start = testWorkerExit($db, $mount);
        $engine = new Engine($db, 9);
        $source = $engine->source;
        check($start && $source->running() && $source->mount === $mount, 'Reattached to the orphaned test source');
        $has = fn($id) => fn($s) => ($s['track']['id'] ?? null) === $id;
        $first = $wait('Liquidsoap connected to the isolated mount', $has($ids[0]));
        check(Station::read($mount)['stream_started_at'] === $start, 'Test source stayed live across worker exit');
        $heartbeat = $source->status();
        $history = new History($db);
        $history->sync($source, $heartbeat);
        $history->sync($source, ['key'=>'', 'observed'=>$heartbeat['started']-0.1] + $heartbeat);
        $history->sync($source, $heartbeat);
        check((int)query($db, 'SELECT COUNT(*) FROM broadcasting_history')->fetchColumn() === 1, 'Single play at startup');
        echo "PASS  Worker replacement without interrupting audio or duplicating history\n";
        // A single unreadable plan must never kill the repeating Liquidsoap task.
        $path = $source->directory . '/plan.json';
        $plan = file_get_contents($path);
        try {
            file_put_contents($path, '{');
            usleep(1300000);
        } finally {
            file_put_contents($path, $plan);
        }
        $restored = microtime(true);
        $wait('Liquidsoap resumes polling after a transient private plan error', fn($s) =>
            ($source->status()['observed'] ?? 0) > $restored && $has($ids[0])($s), 4);
        check(Station::read($mount)['stream_started_at'] === $start, 'Source stayed up during plan errors');
        check(array_column($first['upcoming'], 'id') === [$ids[1],$ids[2],$ids[0],$ids[1]], 'Initial resolved order');
        $wait('Icecast publishes the test mount to the API', function () use ($call, $source) {
            $station = $call('GET', 'station', 200);
            return $station['source'] === 'liquidsoap' && $station['mount'] === $source->mount;
        });
        $status = $call('GET', 'station', 200);
        check(!isset($status['track']['file']) && $status['track']['title'] === $first['track']['title'], 'Public metadata');
        // Block atomic replacement for longer than the heartbeat lifetime, only on the test mount.
        $statusFile = $source->directory . '/status.json';
        check(rename($statusFile, $statusFile . '.old'), 'Move the test status file');
        check(mkdir($statusFile), 'Block test status updates');
        try {
            for ($i=0; $i<22; $i++) {
                $engine->tick();
                usleep(300000);
            }
            check($call('GET', 'station', 200)['source'] === 'icecast', 'No stale playback during status outage');
        } finally {
            rmdir($statusFile);
            unlink($statusFile . '.old');
        }
        $wait('Queue and control recover after blocked status updates', fn($s) => $s['track'] && $s['upcoming'], 5);
        check(Station::read($mount)['stream_started_at'] === $start, 'Status errors kept the mount online');
        $control('apply', $list);
        $wait('Applied playlist begins with uploaded jingle', $has($ids[2]));
        $queue = $call('GET', 'upcoming', 200);
        check($queue['available'] && $queue['tracks'][0]['id'] === $ids[1], 'Confirmed queue head');
        $control('skip');
        $wait('Authorized skip starts the queued DJ mix', $has($ids[1]));
        $wait('Automatic advance to the next song without browser polling', $has($ids[0]), 15);
        $checkpoint = $wait('Checkpoint is saved', fn($s) =>
            (int)query($db, 'SELECT elapsed_seconds FROM playback_state')->fetchColumn() >= 2);
        $control('stop');
        $wait('Admin stop releases only the test mount', fn($s) =>
            !$source->running() && Station::read($source->mount)['status'] === 'offline');
        $control('start');
        $wait('Admin restart recovers position and actual song', fn($s) =>
            $has($ids[0])($s) && ($source->status()['offset'] ?? 0) >= 2);
        $control('stop');
        $wait('Second stop releases the worker-owned source', fn($s) =>
            !$source->running() && Station::read($source->mount)['status'] === 'offline');
        $plays = (int)query($db, 'SELECT COUNT(*) FROM broadcasting_history')->fetchColumn();
        $control('start');
        $wait('Immediate restart reconnects the private source', $has($ids[0]));
        check((int)query($db, 'SELECT COUNT(*) FROM broadcasting_history')->fetchColumn() === $plays + 1,
            'Restart must add exactly one real play');
        $control('apply', $empty);
        $wait('Empty selection falls back to library', fn($s) => $s['fallback'] === 'library' && $s['track']);
        $slot = ['playlist_id'=>$list, 'starts_at'=>gmdate('Y-m-d\TH:i:s\Z', time()-1),
            'ends_at'=>gmdate('Y-m-d\TH:i:s\Z', time()+6), 'enabled'=>true];
        $call('POST', 'schedules', 201, $slot, $token);
        $wait('Scheduled playlist overrides normal rotation', fn($s) => $s['schedule_id'] && $has($ids[2])($s));
        $before = $source->status()['generation'];
        $control('apply', $empty);
        $engine->tick();
        usleep(800000);
        $engine->tick();
        check($source->status()['generation'] === $before, 'Default selection interrupted scheduled track');
        $wait('Normal rotation returns when the schedule ends', fn($s) => !$s['schedule_id'] && $s['fallback'] === 'library');
        // Windows keeps prefetched files open. Model a missing location in the isolated catalogue.
        query($db, "UPDATE tracks SET file_path=CONCAT('uploads/',type,'/',REPEAT('0',32),'.mp3') WHERE id=?", [$ids[1]]);
        $control('apply', $list);
        $wait('Missing file excluded from the resolved queue', fn($s) => $s['playlist_id'] === $list
            && $has($ids[2])($s) && ($s['upcoming'][0]['id'] ?? null) === $ids[0]);
        $activity = $call('GET', 'admin/activity', 200);
        check(count($activity['history']) >= 5, 'Transition history');
        check((int)query($db, 'SELECT COUNT(*) FROM listener_statistics')->fetchColumn() > 2, 'Periodic statistics');
        echo "PASS  Automatic history and periodic listener measurements\n";
        foreach ([$ids[0], $ids[2]] as $id) {
            query($db, "UPDATE tracks SET file_path=CONCAT('uploads/',type,'/',REPEAT('0',32),'.mp3') WHERE id=?", [$id]);
        }
        $wait('No usable files keeps a safe silent source', fn($s) => $s['fallback'] === 'silence'
            && $s['connected'] && !$s['track'] && !$s['upcoming']);
    } finally {
        if (isset($source)) {
            $source->stop();
            for ($i=0; $i<45 && $source->running(); $i++) usleep(200000);
            check(!$source->running(), 'Test Liquidsoap process exited');
            $directory = $source->directory;
            unset($wait, $source, $engine);
            if (basename($directory) === "ziki_radio_test_$key" && !is_link($directory)) {
                foreach (['plan.json','status.json','source.log','worker.lock'] as $name) {
                    if (is_file("$directory/$name")) unlink("$directory/$name");
                }
                foreach (glob("$directory/event-*.json") as $file) unlink($file);
                rmdir($directory);
            }
        }
        foreach ($files as $file) if (is_file($file)) unlink($file);
        check(Station::read()['stream_started_at'] === $live, 'Live source did not restart');
        echo "PASS  Original live mount uninterrupted\n";
    }
}
