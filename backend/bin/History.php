<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit;

final class History
{
    private ?float $started = null;
    private ?int $saved = null;
    private bool $open = true;

    public function __construct(private PDO $db) {}

    private function timestamp(float $time): string
    {
        return gmdate('Y-m-d H:i:s', (int)$time) . sprintf('.%03d', (int)($time * 1000) % 1000);
    }

    public function close(): void
    {
        if (!$this->open) return;
        query($this->db, 'UPDATE broadcasting_history SET ended_at=GREATEST(started_at,UTC_TIMESTAMP(3)) WHERE ended_at IS NULL');
        $this->open = false;
        $this->saved = null;
    }

    private function begin(array $event): void
    {
        $start = (float)$event['started'];
        if ($this->started !== null && ($start < $this->started || ($start === $this->started && $this->open))) return;
        if (!preg_match('/^(\d+)-(\d+)-(\d+)$/D', $event['key'], $parts)) return;
        $when = $this->timestamp($start === $this->started ? microtime(true) : $start);
        $this->db->beginTransaction();
        try {
            $existing = query($this->db, 'SELECT id FROM broadcasting_history WHERE track_id=? AND started_at=?
                AND ended_at IS NULL', [$parts[3], $when])->fetchColumn();
            if (!$existing) {
                query($this->db, 'UPDATE broadcasting_history SET ended_at=GREATEST(started_at,?) WHERE ended_at IS NULL', [$when]);
                query($this->db, 'INSERT INTO broadcasting_history (track_id,playlist_id,started_at)
                    SELECT t.id, p.id, ? FROM tracks t LEFT JOIN playlists p ON p.id=? WHERE t.id=?',
                    [$when, (int)$parts[1], (int)$parts[3]]);
            }
            $this->db->commit();
            $this->started = $start;
            $this->saved = null;
            $this->open = true;
        } finally {
            if ($this->db->inTransaction()) $this->db->rollBack();
        }
    }

    public function sync(Source $source, ?array $status): void
    {
        $events = [];
        foreach (glob($source->directory . '/event-*.json') as $file) {
            $event = json_decode((string)file_get_contents($file), true);
            if (isset($event['key'], $event['started'])) $events[$file] = $event;
        }
        uasort($events, fn($a,$b) => $a['started'] <=> $b['started']);
        foreach ($events as $file => $event) {
            $this->begin($event);
            unlink($file);
        }
        // A track event can reach disk before the next queue heartbeat.
        // An older heartbeat must not close or checkpoint the new play.
        if ($this->started !== null && $status && $status['observed'] < $this->started) return;
        if (!$status && $source->running()) return;
        if (empty($status['connected']) || empty($status['key'])) {
            $this->close();
            return;
        }
        $this->begin($status);
        if (!preg_match('/^(\d+)-(\d+)-(\d+)$/D', $status['key'], $parts)) return;
        $seconds = max(0, (int)($status['elapsed'] + $status['offset']));
        if ($this->saved !== null && abs($seconds - $this->saved) < 2) return;
        query($this->db, 'INSERT INTO playback_state (station_id,track_id,playlist_id,playlist_position,elapsed_seconds)
            VALUES (1,?,?,?,?) ON DUPLICATE KEY UPDATE track_id=VALUES(track_id), playlist_id=VALUES(playlist_id),
            playlist_position=VALUES(playlist_position), elapsed_seconds=VALUES(elapsed_seconds), saved_at=UTC_TIMESTAMP(3)',
            [(int)$parts[3], (int)$parts[1] ?: null, (int)$parts[2] ?: null, $seconds]);
        $this->saved = $seconds;
    }
}
