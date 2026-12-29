<?php
declare(strict_types=1);

final class Catalog
{
    private const FOLDERS = ['song' => 'music', 'dj_mix' => 'mixes', 'jingle' => 'jingles'];
    private const TRACK_FIELDS = ['type', 'title', 'artist', 'genre_id', 'file_path', 'duration_seconds'];

    public function __construct(private PDO $db) {}

    public function handle(string $resource, ?int $id, bool $order): array
    {
        if ($resource === 'genres') {
            allowMethods('GET', 'POST');
            if ($_SERVER['REQUEST_METHOD'] === 'GET') {
                return ['genres' => query($this->db, 'SELECT id, name FROM genres ORDER BY name')->fetchAll()];
            }
            $name = field(body(['name'])['name'] ?? null, 100, 'name');
            query($this->db, 'INSERT INTO genres (name) VALUES (?)', [$name]);
            return created(['id' => (int)$this->db->lastInsertId(), 'name' => $name]);
        }

        // These are the only two table identifiers used by the generic operations.
        $table = $resource === 'tracks' ? 'tracks' : 'playlists';
        if ($order) {
            allowMethods('PUT');
            return $this->replaceOrder($id);
        }
        $method = $_SERVER['REQUEST_METHOD'];
        if ($id === null) {
            allowMethods('GET', 'POST');
            if ($method === 'GET') {
                $after = filter_var($_GET['after'] ?? 0, FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 0, 'max_range' => 4294967295]]);
                if ($after === false) {
                    throw new ApiError(422, 'Invalid pagination cursor');
                }
                return [$table => query($this->db,
                    "SELECT * FROM $table WHERE id > ? ORDER BY id LIMIT 100", [$after])->fetchAll()];
            }
            $this->save($table, null, []);
            return created($this->find($table, (int)$this->db->lastInsertId()));
        }

        allowMethods('GET', 'PATCH', 'DELETE');
        if ($method === 'GET') {
            return $this->find($table, $id);
        }
        if ($method === 'DELETE') {
            if ($table === 'tracks') {
                return Audio::remove($this->db, $id);
            }
            if (!query($this->db, 'DELETE FROM playlists WHERE id = ?', [$id])->rowCount()) {
                throw new ApiError(404, 'Record not found');
            }
            return ['deleted' => true];
        }
        $this->db->beginTransaction();
        $old = $this->find($table, $id, true);
        $this->save($table, $id, $old);
        $updated = $this->find($table, $id);
        $this->db->commit();
        return $updated;
    }

    private function find(string $table, int $id, bool $lock = false): array
    {
        $row = query($this->db, "SELECT * FROM $table WHERE id = ?" . ($lock ? ' FOR UPDATE' : ''), [$id])->fetch();
        if (!$row) {
            throw new ApiError(404, 'Record not found');
        }
        if ($table === 'playlists' && !$lock) {
            $row['tracks'] = query($this->db,
                'SELECT pt.position, pt.track_id, t.title, t.artist, t.type
                 FROM playlist_tracks pt JOIN tracks t ON t.id = pt.track_id
                 WHERE pt.playlist_id = ? ORDER BY pt.position', [$id])->fetchAll();
        }
        return $row;
    }

    private function save(string $table, ?int $id, array $old): void
    {
        $isTrack = $table === 'tracks';
        $input = body($isTrack ? self::TRACK_FIELDS : ['name', 'description']);
        if (!$input) {
            throw new ApiError(422, 'No fields provided');
        }
        $row = $input + $old;
        if ($isTrack) {
            $type = $row['type'] ?? null;
            if (!is_string($type) || !isset(self::FOLDERS[$type])) {
                throw new ApiError(422, 'Invalid track type');
            }
            $managed = $old && Audio::managed($old['file_path'], $old['type']);
            if ($managed && ($row['file_path'] !== $old['file_path'] || $type !== $old['type'])) {
                throw new ApiError(422, 'The stored file and upload type cannot be replaced');
            }
            $values = [
                $type,
                field($row['title'] ?? null, 200, 'title'),
                isset($row['artist']) ? field($row['artist'], 200, 'artist') : null,
                isset($row['genre_id']) ? positiveInt($row['genre_id']) : null,
                $managed ? $old['file_path'] : self::audioPath($type, $row['file_path'] ?? null),
                isset($row['duration_seconds']) ? positiveInt($row['duration_seconds']) : null,
            ];
            $sql = 'tracks SET type = ?, title = ?, artist = ?, genre_id = ?, file_path = ?, duration_seconds = ?';
        } else {
            $values = [
                field($row['name'] ?? null, 160, 'name'),
                isset($row['description']) ? field($row['description'], 500, 'description') : null,
            ];
            $sql = 'playlists SET name = ?, description = ?';
        }
        if ($id === null) {
            query($this->db, "INSERT INTO $sql", $values);
        } else {
            query($this->db, "UPDATE $sql WHERE id = ?", [...$values, $id]);
        }
    }

    public static function audioPath(string $type, mixed $input): string
    {
        $path = field($input, 512, 'file_path');
        $parts = explode('/', $path);
        if (array_shift($parts) !== self::FOLDERS[$type] || !$parts) {
            throw new ApiError(422, 'Incorrect audio folder');
        }
        foreach ($parts as $part) {
            if ($part === '' || strpbrk($part, "\\:*?\"<>|") !== false || str_ends_with($part, '.')
                || trim($part) !== $part || preg_match('/^(con|prn|aux|nul|com\d|lpt\d)(\.|$)/i', $part)) {
                throw new ApiError(422, 'Invalid local audio path');
            }
        }
        $allowed = Audio::FORMATS;
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $storage = realpath(__DIR__ . '/../../storage');
        $folder = $storage . DIRECTORY_SEPARATOR . self::FOLDERS[$type] . DIRECTORY_SEPARATOR;
        $actual = $storage ? realpath($storage . DIRECTORY_SEPARATOR . $path) : false;
        if (!$actual || !isset($allowed[$extension]) || !str_starts_with($actual, $folder)
            || !is_file($actual) || !is_readable($actual)
            || !in_array((new finfo(FILEINFO_MIME_TYPE))->file($actual), $allowed[$extension], true)) {
            throw new ApiError(422, 'Expected a supported local audio file');
        }
        return $path;
    }

    private function replaceOrder(int $id): array
    {
        $tracks = body(['track_ids'])['track_ids'] ?? null;
        if (!is_array($tracks) || count($tracks) > 1000) {
            throw new ApiError(422, 'Expected an array of up to 1000 track IDs');
        }
        foreach ($tracks as $track) {
            positiveInt($track);
        }
        $this->db->beginTransaction();
        $this->find('playlists', $id, true);
        query($this->db, 'DELETE FROM playlist_tracks WHERE playlist_id = ?', [$id]);
        $insert = $this->db->prepare('INSERT INTO playlist_tracks (playlist_id, position, track_id) VALUES (?, ?, ?)');
        foreach ($tracks as $index => $track) {
            $insert->execute([$id, $index + 1, $track]);
        }
        query($this->db, 'UPDATE playlists SET updated_at = UTC_TIMESTAMP() WHERE id = ?', [$id]);
        $result = $this->find('playlists', $id);
        $this->db->commit();
        return $result;
    }
}
