<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/Source.php';
require_once __DIR__ . '/Rotation.php';
require_once __DIR__ . '/History.php';

final class Engine
{
    private Rotation $rotation;
    private History $history;
    public readonly Source $source;
    private array $plan = [];
    private array $lastRows = [];
    private ?array $selection = null;
    private int $sampleAt = 0;
    private int $nextStart = 0;
    private bool $wasRunning = false;

    public function __construct(private PDO $db, private ?int $testSeconds = null)
    {
        $database = query($db, 'SELECT DATABASE()')->fetchColumn();
        $this->source = new Source($database);
        if ($testSeconds !== null && $this->source->mount === '/live.mp3') {
            throw new RuntimeException('Short test clips require a test schema');
        }
        $this->rotation = new Rotation();
        $this->history = new History($db);
        if (!$this->source->running() && Station::read($this->source->mount)['status'] === 'live') {
            throw new RuntimeException('Mount already occupied. Existing source left running.');
        }
    }

    public function reconnect(PDO $db): void
    {
        $this->db = $db;
        $this->history = new History($db);
    }

    public function tick(): void
    {
        $source = $this->source;
        $control = query($this->db, 'SELECT running, selected_playlist_id, revision, skips
            FROM broadcast_control WHERE station_id=1')->fetch();
        $running = $source->running();
        $status = $running ? $source->status() : null;
        $this->history->sync($source, $status);
        if (!$running && $this->wasRunning) {
            $this->plan = [];
            $this->selection = null;
            $this->lastRows = [];
        }
        $this->wasRunning = $running;
        if (!$control['running']) {
            if ($running) $source->stop();
            $this->nextStart = 0;
            $this->report($control, $running, null);
            return;
        }

        $rotation = $this->rotation->select($this->db, $control['selected_playlist_id']);
        $rows = $rotation['rows'];
        // A default chosen during a scheduled set takes effect only after the slot.
        $selection = [$rotation['playlist'], $rotation['scheduled'], $rotation['scheduled'] ? null : $control['revision']];
        $current = $status['key'] ?? null;
        $cut = ($this->selection !== null && $selection !== $this->selection)
            || ($current && !isset($rows[$current]));
        if (!$this->plan || $selection !== $this->selection || $rows !== $this->lastRows) {
            $resume = !$running ? query($this->db, 'SELECT * FROM playback_state WHERE station_id=1')->fetch() : null;
            if (!$resume || $resume['playlist_id'] !== $rotation['playlist']) $resume = null;
            $this->plan = Rotation::plan($rows, $control, $resume, $current, $cut, $this->testSeconds);
            $this->lastRows = $rows;
            $this->selection = $selection;
        }
        $this->plan['skips'] = $control['skips'];
        $source->write($this->plan);
        if (!$running && time() >= $this->nextStart) {
            $this->nextStart = time() + 10;
            if (Station::read($source->mount)['status'] !== 'live') {
                $source->launch();
                $this->wasRunning = true;
            }
        }
        if (($status['generation'] ?? null) !== $this->plan['generation']) $status = null;
        $this->report($control, (bool)($status['connected'] ?? false), $status, $rotation);

        // Icecast can still report real counts during a private status file outage.
        if (($running || $this->wasRunning) && time() >= $this->sampleAt) {
            $this->sampleAt = time() + ($this->testSeconds ? 5 : 60);
            try {
                if (!Station::sample($this->db, $source->mount)) $this->sampleAt = time() + 2;
            } catch (ApiError) {
                // No measurements are inferred during an Icecast status outage.
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? 0) !== 1062) throw $e;
            }
        }
    }

    private function report(array $control, bool $running, ?array $status, array $rotation = []): void
    {
        $rows = $rotation['rows'] ?? [];
        $track = $rows[$status['key'] ?? ''] ?? null;
        $upcoming = [];
        if ($track && $status['connected']) {
            foreach ($status['upcoming'] as $key) {
                if (isset($rows[$key])) $upcoming[] = Rotation::publicTrack($rows[$key]);
            }
        }
        $snapshot = [
            'connected' => (bool)($status['connected'] ?? false),
            'running' => $running, 'mount' => $this->source->mount,
            'revision' => $control['revision'], 'skips' => $status['skips'] ?? $control['skips'],
            'track' => $track ? Rotation::publicTrack($track) : null,
            'upcoming' => $upcoming, 'playlist_id' => $rotation['playlist'] ?? null,
            'schedule_id' => $rotation['scheduled'] ?? null, 'fallback' => $rotation['fallback'] ?? null,
        ];
        query($this->db, 'UPDATE broadcast_control SET snapshot=?, heartbeat_at=UTC_TIMESTAMP() WHERE station_id=1',
            [json_encode($snapshot, JSON_THROW_ON_ERROR)]);
    }
}
