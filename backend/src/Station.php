<?php
declare(strict_types=1);

final class Station
{
    private const STATUS = 'http://127.0.0.1:8000/status-json.xsl';
    private const MOUNT = '/live.mp3';

    public static function read(string $mount = self::MOUNT): array
    {
        $request = curl_init(self::STATUS);
        curl_setopt_array($request, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => 800,
            CURLOPT_TIMEOUT_MS => 2500,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
        ]);
        $body = curl_exec($request);
        $code = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
        curl_close($request);
        if ($code !== 200 || $body === false) {
            throw new ApiError(503, 'Icecast status unavailable');
        }
        return self::parse(json_decode($body), $mount);
    }

    public static function parse(mixed $data, string $target = self::MOUNT): array
    {
        if (!is_object($data->icestats ?? null)) {
            throw new ApiError(503, 'Icecast status unavailable');
        }
        $source = $data->icestats->source ?? null;
        $result = [
            'status' => 'offline', 'mount' => $target, 'observed_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'name' => null, 'stream_started_at' => null,
            'listeners' => null, 'listener_peak' => null, 'track' => null,
        ];
        foreach (is_array($source) ? $source : [$source] as $stream) {
            $url = self::text($stream->listenurl ?? null);
            $mount = $stream->mount ?? ($url ? parse_url($url, PHP_URL_PATH) : null);
            if ($mount !== $target) {
                continue;
            }
            $result['status'] = 'live';
            $result['name'] = self::text($stream->server_name ?? null);
            $result['stream_started_at'] = self::text($stream->stream_start_iso8601 ?? null);
            foreach (['listeners', 'listener_peak'] as $key) {
                $value = $stream->$key ?? null;
                if ((is_int($value) || is_string($value)) && ctype_digit((string)$value)) {
                    $result[$key] = (int)$value;
                }
            }
            $title = self::text($stream->title ?? null) ?? self::text($stream->metadata->title ?? null);
            $artist = self::text($stream->artist ?? null) ?? self::text($stream->metadata->artist ?? null);
            $display = self::text($stream->{'display-title'} ?? null) ?? self::text($stream->metadata->x_icy_title ?? null);
            if ($title !== null || $display !== null) {
                $result['track'] = ['title' => $title ?? $display, 'artist' => $title !== null ? $artist : null];
            }
            break;
        }
        return $result;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public static function sample(PDO $db, string $mount = self::MOUNT): bool
    {
        $live = self::read($mount);
        if ($live['listeners'] === null) {
            return false;
        }
        query($db, 'INSERT INTO listener_statistics (sampled_at, listeners, listener_peak) VALUES (?, ?, ?)',
            [gmdate('Y-m-d H:i:s', strtotime($live['observed_at'])), $live['listeners'], $live['listener_peak']]);
        return true;
    }

    public static function endpoint(string $path, array $config): array
    {
        allowMethods('GET');
        $db = Database::connect($config);
        $control = Broadcast::state($db);
        $mount = $control['engine']['mount'] ?? self::MOUNT;
        $live = Broadcast::publicStatus(self::read($mount), $control);
        if ($path === '/upcoming') {
            return ['available' => $live['source'] === 'liquidsoap', 'tracks' => $live['upcoming']];
        }
        if ($path === '/now-playing') {
            return [
                'status' => $live['status'], 'observed_at' => $live['observed_at'],
                'track' => $live['track'], 'source' => $live['source'],
            ];
        }
        if ($path === '/listeners') {
            unset($live['track'], $live['upcoming']);
            $live['samples_24h'] = query($db,
                'SELECT COUNT(*) AS samples, MAX(listeners) AS highest, ROUND(AVG(listeners), 2) AS average
                 FROM listener_statistics WHERE sampled_at >= UTC_TIMESTAMP() - INTERVAL 1 DAY')->fetch();
            $average = $live['samples_24h']['average'];
            $live['samples_24h']['average'] = $average === null ? null : (float)$average;
        }
        return $live;
    }
}
