<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit;

final class Source
{
    public readonly string $directory;
    public readonly string $mount;
    private $process = null;
    private bool $attached = false;
    private $lock;
    private array $plan = [];

    public function __construct(string $database)
    {
        if (!preg_match('/^ziki_radio(?:_test_([a-f0-9]{12}))?$/D', $database, $m)) {
            throw new RuntimeException('Invalid station');
        }
        $this->mount = isset($m[1]) ? '/ziki-test-' . $m[1] . '.mp3' : '/live.mp3';
        $root = realpath(__DIR__ . '/../../storage/broadcast');
        if (!$root || is_link($root)) throw new RuntimeException('Create private storage/broadcast first');
        $this->directory = str_replace('\\', '/', $root) . '/' . $database;
        if (!is_dir($this->directory)) mkdir($this->directory, 0700);
        if (is_link($this->directory)) throw new RuntimeException('Invalid runtime folder');
        $this->lock = fopen($this->directory . '/worker.lock', 'c');
        if (!$this->lock || !flock($this->lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Worker already running');
        $status = $this->status();
        if ($status) {
            $plan = json_decode((string)@file_get_contents($this->directory . '/plan.json'), true);
            if (($plan['generation'] ?? null) === $status['generation'] && !$plan['stop']) {
                $this->attached = true;
                $this->plan = $plan;
            }
        }
    }

    public function status(): ?array
    {
        $file = $this->directory . '/status.json';
        $state = json_decode((string)@file_get_contents($file), true);
        if (!is_array($state) || abs(microtime(true) - ($state['observed'] ?? 0)) > 6) return null;
        return $state;
    }

    public function write(array $plan): void
    {
        if ($plan === $this->plan) return;
        $tmp = $this->directory . '/plan.new';
        $json = json_encode($plan, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, $this->directory . '/plan.json')) {
            throw new RuntimeException('Cannot publish playback plan');
        }
        $this->plan = $plan;
    }

    public function stop(): void
    {
        if (!$this->plan) {
            $this->plan = json_decode((string)@file_get_contents($this->directory . '/plan.json'), true) ?: [];
        }
        if ($this->plan) $this->write(['stop' => true] + $this->plan);
    }

    public function running(): bool
    {
        if ($this->attached) {
            // Keep the known source attached through a temporary status write failure.
            $this->attached = $this->status() !== null || Station::read($this->mount)['status'] === 'live';
            return $this->attached;
        }
        if (!$this->process) return false;
        if (proc_get_status($this->process)['running']) return true;
        proc_close($this->process);
        $this->process = null;
        return false;
    }

    public function launch(): void
    {
        if ($this->running() || !$this->plan || $this->plan['stop']) throw new RuntimeException('No start plan');
        // A quick restart can happen inside the previous heartbeat's six-second lifetime.
        // Only an incoming heartbeat from the new process can confirm a new play.
        $heartbeat = $this->directory . '/status.json';
        if (is_file($heartbeat) && !unlink($heartbeat)) throw new RuntimeException('Cannot clear stale source status');
        $base = dirname(__DIR__, 2);
        $script = $base . '/broadcasting/station.liq';
        $legacy = file_get_contents($base . '/broadcasting/radio.local.liq');
        $env = getenv();
        unset($env['ZIKI_SETUP_PASSWORD'], $env['ZIKI_SETUP_USER']);
        foreach (['user', 'password'] as $key) {
            if (!preg_match('/^\s*' . $key . '\s*=\s*"([^"]+)"/m', $legacy, $value)) {
                throw new RuntimeException('Source credentials unavailable');
            }
            $env['ZIKI_SOURCE_' . strtoupper($key)] = $value[1];
        }
        $env['ZIKI_RUNTIME'] = $this->directory;
        $env['ZIKI_MOUNT'] = $this->mount;
        $log = ['file', $this->directory . '/source.log', 'a'];
        $this->process = proc_open([$base . '/tools/liquidsoap/liquidsoap.exe', $script],
            [['file', 'NUL', 'r'], $log, $log], $pipes, $base, $env,
            ['bypass_shell' => true, 'create_no_window' => true]);
        if (!is_resource($this->process)) throw new RuntimeException('Could not launch Liquidsoap');
    }
}
