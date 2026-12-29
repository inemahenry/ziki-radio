<?php
declare(strict_types=1);

final class Dashboard
{
    public static function read(PDO $db, string $path): array
    {
        if ($path === '/admin/sample') {
            allowMethods('POST');
            if (!Station::sample($db)) throw new ApiError(409, 'No current listener measurement');
            return created(['recorded' => true]);
        }
        allowMethods('GET');
        if ($path === '/admin/activity') {
            return [
                'history' => query($db, 'SELECT h.started_at,h.ended_at,t.title,t.artist,p.name AS playlist
                    FROM broadcasting_history h JOIN tracks t ON t.id=h.track_id
                    LEFT JOIN playlists p ON p.id=h.playlist_id ORDER BY h.started_at DESC LIMIT 100')->fetchAll(),
                'events' => self::events(),
            ];
        }
        if ($path === '/admin/statistics') {
            return [
                'summary' => query($db, 'SELECT COUNT(*) AS samples, ROUND(AVG(listeners),2) AS average,
                    MAX(listeners) AS highest FROM listener_statistics
                    WHERE sampled_at >= UTC_TIMESTAMP() - INTERVAL 24 HOUR')->fetch(),
                'samples' => query($db, 'SELECT sampled_at,listeners,listener_peak FROM listener_statistics
                    WHERE sampled_at >= UTC_TIMESTAMP() - INTERVAL 24 HOUR ORDER BY sampled_at DESC LIMIT 120')->fetchAll(),
            ];
        }
        $control = Broadcast::state($db);
        try {
            $station = Broadcast::publicStatus(Station::read($control['engine']['mount'] ?? '/live.mp3'), $control);
        } catch (ApiError $e) {
            $station = null;
        }
        $disk = disk_free_space(__DIR__ . '/../../storage');
        return [
            'station' => $station,
            'broadcast' => $control,
            'catalog' => query($db, "SELECT COUNT(*) AS tracks, COUNT(CASE WHEN type='dj_mix' THEN 1 END) AS mixes,
                (SELECT COUNT(*) FROM playlists) AS playlists, (SELECT COUNT(*) FROM music_schedules WHERE enabled=1
                 AND ends_at > UTC_TIMESTAMP()) AS schedules FROM tracks")->fetch(),
            'server' => [
                'checked_at' => gmdate('c'), 'php' => PHP_VERSION, 'database' => $db->getAttribute(PDO::ATTR_SERVER_VERSION),
                'free_bytes' => $disk === false ? null : $disk, 'upload_limit' => Audio::limit(),
            ],
        ];
    }

    // Only expose bounded, structured Icecast events. Never return raw logs, addresses or request data.
    private static function events(): ?array
    {
        $path = __DIR__ . '/../../logs/error.log';
        if (!is_readable($path) || is_link($path)) return null;
        $file = fopen($path, 'rb');
        if (!$file) return null;
        $offset = max(0, fstat($file)['size'] - 65536);
        fseek($file, $offset);
        if ($offset) fgets($file);
        $lines = explode("\n", stream_get_contents($file, 65536));
        fclose($file);
        $events = [];
        foreach (array_reverse($lines) as $line) {
            if (!preg_match('/^\[([\d-]+)\s+([\d:]+)\]\s+(INFO|WARN|EROR|ERROR|DBUG|DEBUG|FATAL)\s+([\w-]+)\/[\w.-]+ (.*)$/', $line, $m)) continue;
            $message = match (true) {
                str_starts_with($m[5], 'No charset found') => 'Metadata character set unavailable',
                str_starts_with($m[5], 'event queue') => 'Event queued',
                str_starts_with($m[5], 'Source exiting') => 'Source disconnected',
                str_starts_with($m[5], 'Listener') => 'Listener event',
                default => 'Icecast ' . $m[4] . ' event',
            };
            $events[] = ['time' => "$m[1] $m[2]", 'level' => $m[3], 'component' => $m[4], 'message' => $message];
            if (count($events) === 60) break;
        }
        return $events;
    }
}
