<?php
declare(strict_types=1);

final class Broadcast
{
    public static function state(PDO $db, bool $lock = false): array
    {
        $row = query($db, 'SELECT *, heartbeat_at >= UTC_TIMESTAMP() - INTERVAL 10 SECOND AS fresh
            FROM broadcast_control WHERE station_id=1' . ($lock ? ' FOR UPDATE' : ''))->fetch();
        if (!$row) throw new ApiError(503, 'Broadcast configuration unavailable');
        $snapshot = $row['fresh'] ? json_decode($row['snapshot'] ?? '', true) : null;
        return [
            'ready' => $snapshot !== null,
            'running' => (bool)$row['running'],
            'selected_playlist_id' => $row['selected_playlist_id'],
            'pending' => $snapshot && ($snapshot['revision'] !== $row['revision'] || $snapshot['skips'] !== $row['skips']
                || $snapshot['running'] !== (bool)$row['running']),
            'engine' => $snapshot,
        ];
    }

    public static function command(PDO $db): array
    {
        allowMethods('POST');
        $data = body(['action', 'playlist_id']);
        $action = $data['action'] ?? null;
        if (!in_array($action, ['start', 'stop', 'apply', 'skip'], true)) {
            throw new ApiError(422, 'Unknown station action');
        }
        $db->beginTransaction();
        $control = self::state($db, true);
        if (!$control['ready']) throw new ApiError(503, 'The private station worker is offline');
        if ($control['pending'] && $action !== 'stop') throw new ApiError(409, 'A station change is in progress');
        if ($action === 'apply') {
            if (!array_key_exists('playlist_id', $data)) throw new ApiError(422, 'Choose a playlist or library');
            $playlist = $data['playlist_id'] === null ? null : positiveInt($data['playlist_id']);
            query($db, 'UPDATE broadcast_control SET selected_playlist_id=?, revision=revision+1 WHERE station_id=1', [$playlist]);
        } elseif ($action === 'skip') {
            if (!$control['running'] || empty($control['engine']['track'])) {
                throw new ApiError(409, 'There is no track to skip');
            }
            query($db, 'UPDATE broadcast_control SET skips=skips+1 WHERE station_id=1');
        } else {
            query($db, 'UPDATE broadcast_control SET running=? WHERE station_id=1', [(int)($action === 'start')]);
        }
        $db->commit();
        http_response_code(202);
        return ['accepted' => $action];
    }

    public static function publicStatus(array $live, array $control): array
    {
        $engine = $control['engine'];
        $confirmed = $live['status'] === 'live' && ($engine['connected'] ?? false) &&
            $live['mount'] === $engine['mount'] && !$control['pending'];
        $live['source'] = $confirmed ? 'liquidsoap' : 'icecast';
        if ($confirmed) $live['track'] = $engine['track'];
        $live['upcoming'] = $confirmed ? $engine['upcoming'] : [];
        return $live;
    }
}
