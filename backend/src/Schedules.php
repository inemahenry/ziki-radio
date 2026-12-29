<?php
declare(strict_types=1);

final class Schedules
{
    private static function utc(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D', $value)) {
            throw new ApiError(422, 'Use UTC timestamps to the second');
        }
        $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));
        if (!$time || $time->format('Y-m-d\TH:i:s\Z') !== $value || (int)$time->format('Y') < 1000) {
            throw new ApiError(422, 'Use UTC timestamps to the second');
        }
        return $time->format('Y-m-d H:i:s');
    }

    public static function handle(PDO $db, ?int $id): array
    {
        if ($id === null) allowMethods('GET', 'POST');
        else allowMethods('PUT', 'DELETE');
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            return ['schedules' => query($db, 'SELECT s.*, p.name AS playlist FROM music_schedules s
                JOIN playlists p ON p.id=s.playlist_id ORDER BY s.starts_at, s.id')->fetchAll()];
        }
        if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
            if (!query($db, 'DELETE FROM music_schedules WHERE id=?', [$id])->rowCount()) {
                throw new ApiError(404, 'Schedule not found');
            }
            return ['deleted' => true];
        }
        $data = body(['playlist_id', 'starts_at', 'ends_at', 'enabled']);
        $playlist = positiveInt($data['playlist_id'] ?? null);
        $start = self::utc($data['starts_at'] ?? null);
        $end = self::utc($data['ends_at'] ?? null);
        if ($end <= $start || !is_bool($data['enabled'] ?? null)) {
            throw new ApiError(422, 'Choose a valid time range and enabled state');
        }
        $enabled = (int)$data['enabled'];
        $db->beginTransaction();
        if ($id && !query($db, 'SELECT id FROM music_schedules WHERE id=? FOR UPDATE', [$id])->fetch()) {
            throw new ApiError(404, 'Schedule not found');
        }
        if ($enabled && query($db, 'SELECT id FROM music_schedules WHERE enabled=1 AND starts_at < ?
            AND ends_at > ? AND id <> ? FOR UPDATE', [$end, $start, $id ?? 0])->fetch()) {
            throw new ApiError(409, 'This time overlaps another enabled schedule');
        }
        $params = [$playlist, $start, $end, $enabled];
        if ($id) {
            query($db, 'UPDATE music_schedules SET playlist_id=?, starts_at=?, ends_at=?, enabled=? WHERE id=?',
                [...$params, $id]);
        } else {
            query($db, 'INSERT INTO music_schedules (playlist_id,starts_at,ends_at,enabled) VALUES (?,?,?,?)', $params);
            $id = (int)$db->lastInsertId();
            http_response_code(201);
        }
        $db->commit();
        return ['id' => $id];
    }
}
