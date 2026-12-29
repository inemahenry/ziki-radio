<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit;

final class Rotation
{
    private array $verified = [];

    private function file(array $track): ?string
    {
        $path = $track['file_path'];
        $folder = ['song' => 'music', 'dj_mix' => 'mixes', 'jingle' => 'jingles'][$track['type']];
        if (!Audio::managed($path, $track['type']) && !str_starts_with($path, "$folder/")) return null;
        if (preg_match('~[:\\\\\x00-\x1f]|(?:^|/)\.\.?(?:/|$)~', $path)) return null;
        $root = realpath(__DIR__ . '/../../storage');
        if (!$root) return null;
        $absolute = realpath($root . '/' . $path);
        if (!$absolute || !str_starts_with($absolute, $root . DIRECTORY_SEPARATOR) ||
            !is_file($absolute) || !is_readable($absolute)) return null;
        $stamp = filemtime($absolute) . ':' . filesize($absolute);
        if (($this->verified[$absolute] ?? null) !== $stamp) {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($absolute);
            $ext = strtolower(pathinfo($absolute, PATHINFO_EXTENSION));
            if (!in_array($mime, Audio::FORMATS[$ext] ?? [], true)) return null;
            $this->verified[$absolute] = $stamp;
        }
        return str_replace('\\', '/', $absolute);
    }

    public function select(PDO $db, ?int $selected): array
    {
        clearstatcache(true);
        $slot = query($db, 'SELECT id,playlist_id FROM music_schedules WHERE enabled=1
            AND starts_at <= UTC_TIMESTAMP() AND ends_at > UTC_TIMESTAMP()
            ORDER BY starts_at DESC, id DESC LIMIT 1')->fetch();
        $wanted = $slot['playlist_id'] ?? $selected;
        $rows = [];
        foreach ($wanted ? [$wanted, null] : [null] as $playlist) {
            $tracks = $playlist ? query($db, 'SELECT t.*, p.position FROM playlist_tracks p JOIN tracks t
                ON p.track_id=t.id WHERE p.playlist_id=? ORDER BY p.position', [$playlist])
                : query($db, 'SELECT *, NULL AS position FROM tracks ORDER BY id');
            foreach ($tracks as $track) {
                $file = $this->file($track);
                if (!$file) continue;
                $key = ($playlist ?? 0) . '-' . ($track['position'] ?? 0) . '-' . $track['id'];
                $rows[$key] = [
                    'id' => $track['id'], 'title' => $track['title'], 'artist' => $track['artist'],
                    'duration_seconds' => $track['duration_seconds'], 'type' => $track['type'],
                    'position' => $track['position'], 'file' => $file,
                ];
            }
            if ($rows) break;
        }
        return ['rows' => $rows, 'playlist' => $playlist, 'scheduled' => $slot['id'] ?? null,
            'fallback' => !$rows ? 'silence' : ($playlist !== $wanted ? 'library' : null)];
    }

    public static function plan(array $rows, array $control, ?array $resume, ?string $current,
        bool $cut, ?int $testSeconds): array
    {
        $keys = array_keys($rows);
        $start = $offset = 0;
        if ($keys && !$cut && $current !== null && isset($rows[$current])) {
            $start = (array_search($current, $keys, true) + 1) % count($keys);
        } elseif ($resume) {
            foreach ($rows as $key => $track) {
                if ($track['id'] !== $resume['track_id'] || $track['position'] !== $resume['playlist_position']) continue;
                $start = array_search($key, $keys, true);
                $offset = (int)$resume['elapsed_seconds'];
                $length = $testSeconds ?? $track['duration_seconds'];
                if ($length && $offset >= $length - 1) {
                    $start = ($start + 1) % count($keys);
                    $offset = 0;
                }
                break;
            }
        }
        $uris = [];
        foreach (array_merge(array_slice($keys, $start), array_slice($keys, 0, $start)) as $key) {
            $track = $rows[$key];
            $title = addcslashes($track['title'], "\\\"");
            $artist = addcslashes($track['artist'] ?? '', "\\\"");
            $cue = $testSeconds ? ",liq_cue_out=\"$testSeconds\"" : '';
            $uris[] = "annotate:ziki_key=\"$key\",ziki_title=\"$title\",ziki_artist=\"$artist\"$cue:" . $track['file'];
        }
        return [
            'tracks' => $uris, 'generation' => bin2hex(random_bytes(8)), 'cut' => $cut,
            'stop' => false, 'skips' => $control['skips'],
            'first' => $offset && $uris ? 'annotate:liq_cue_in="' . $offset . '",' . substr($uris[0], 9) : '',
        ];
    }

    public static function publicTrack(array $row): array
    {
        return array_intersect_key($row, array_flip(['id', 'type', 'title', 'artist', 'duration_seconds']));
    }
}
