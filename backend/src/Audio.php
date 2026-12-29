<?php
declare(strict_types=1);

final class Audio
{
    const TYPES = ['song', 'dj_mix', 'jingle'];
    const FORMATS = [
        'mp3' => ['audio/mpeg'], 'wav' => ['audio/wav', 'audio/x-wav', 'audio/vnd.wave'],
        'flac' => ['audio/flac', 'audio/x-flac'], 'ogg' => ['audio/ogg', 'application/ogg'],
        'aac' => ['audio/aac', 'audio/x-hx-aac-adts'], 'm4a' => ['audio/mp4', 'audio/x-m4a'],
    ];

    public static function limit(): int
    {
        $post = ini_parse_quantity(ini_get('post_max_size'));
        return min(512 * 1048576, ini_parse_quantity(ini_get('upload_max_filesize')),
            $post > 0 ? max(0, $post - 65536) : PHP_INT_MAX);
    }

    public static function managed(string $path, string $type): bool
    {
        return in_array($type, self::TYPES, true) && preg_match(
            '#^uploads/' . $type . '/[a-f0-9]{32}\.(mp3|flac|ogg|wav|aac|m4a)$#D', $path) === 1;
    }

    private static function folder(string $name): string
    {
        $root = realpath(__DIR__ . '/../../storage');
        if (!$root) throw new ApiError(503, 'Storage unavailable');
        foreach (explode('/', $name) as $segment) {
            $root .= DIRECTORY_SEPARATOR . $segment;
            if (!is_dir($root) && !mkdir($root, 0700) && !is_dir($root)) {
                throw new ApiError(503, 'Storage unavailable');
            }
            if (realpath($root) !== $root || is_link($root)) throw new ApiError(503, 'Unsafe storage folder');
        }
        return $root;
    }

    public static function tag(array $info, string $key, int $max): ?string
    {
        foreach ($info['tags'] ?? [] as $tags) {
            $text = $tags[$key][0] ?? null;
            if (!is_string($text) || !mb_check_encoding($text, 'UTF-8')) continue;
            $text = trim(preg_replace('/[\x00-\x1f\x7f]/', ' ', $text));
            if ($text !== '') return mb_substr($text, 0, $max, 'UTF-8');
        }
        return null;
    }

    public static function upload(PDO $db): array
    {
        allowMethods('POST');
        $file = $_FILES['audio'] ?? null;
        $type = $_POST['type'] ?? null;
        if (($_SERVER['CONTENT_LENGTH'] ?? 0) > self::limit() + 65536 ||
            in_array($file['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new ApiError(413, 'File exceeds the upload limit');
        }
        if (!in_array($type, self::TYPES, true) || count($_FILES) !== 1 || ($file['error'] ?? null) !== UPLOAD_ERR_OK
            || !is_uploaded_file($file['tmp_name']) || $file['size'] < 1 || $file['size'] > self::limit()) {
            throw new ApiError(422, 'Select one valid audio file and type');
        }
        $tmp = $file['tmp_name'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!in_array($mime, self::FORMATS[$ext] ?? [], true)) {
            throw new ApiError(422, 'File extension and audio format must match');
        }
        require_once __DIR__ . '/../vendor/autoload.php';
        $reader = new getID3();
        $reader->encoding = 'UTF-8';
        $reader->option_save_attachments = getID3::ATTACHMENTS_NONE;
        $info = $reader->analyze($tmp);
        $expected = ['wav' => 'riff', 'm4a' => 'mp4'][$ext] ?? $ext;
        $seconds = $info['playtime_seconds'] ?? 0;
        if (!empty($info['error']) || ($info['fileformat'] ?? '') !== $expected || empty($info['audio']['dataformat'])
            || !empty($info['video']['resolution_x']) || $seconds <= 0 || !is_finite((float)$seconds)) {
            throw new ApiError(422, 'Audio is damaged or unsupported');
        }
        $title = self::tag($info, 'title', 200) ?? mb_substr(pathinfo($file['name'], PATHINFO_FILENAME), 0, 200);
        $artist = self::tag($info, 'artist', 200);
        $genre = self::tag($info, 'genre', 100);
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        $target = self::folder("uploads/$type") . DIRECTORY_SEPARATOR . $name;
        $relative = "uploads/$type/$name";
        $moved = false;
        $db->beginTransaction();
        try {
            $genreId = null;
            if ($genre !== null) {
                try {
                    query($db, 'INSERT INTO genres (name) VALUES (?)', [$genre]);
                } catch (PDOException $e) {
                    if (($e->errorInfo[1] ?? 0) !== 1062) throw $e;
                }
                $genreId = query($db, 'SELECT id FROM genres WHERE name = ?', [$genre])->fetchColumn();
            }
            query($db, 'INSERT INTO tracks (type,title,artist,genre_id,file_path,duration_seconds) VALUES (?,?,?,?,?,?)',
                [$type, field($title, 200, 'title'), $artist, $genreId, $relative, max(1, (int)round($seconds))]);
            $id = (int)$db->lastInsertId();
            if (file_exists($target) || !move_uploaded_file($tmp, $target)) {
                throw new ApiError(503, 'Could not store audio');
            }
            $moved = true;
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            if ($moved) unlink($target);
            throw $error;
        }
        return created(['id' => $id, 'title' => $title, 'artist' => $artist, 'genre' => $genre]);
    }

    public static function remove(PDO $db, int $id): array
    {
        $db->beginTransaction();
        $track = query($db, 'SELECT type,file_path FROM tracks WHERE id = ? FOR UPDATE', [$id])->fetch();
        if (!$track) throw new ApiError(404, 'Track not found');
        // Check playlist, history and playback references before touching the file.
        query($db, 'DELETE FROM tracks WHERE id = ?', [$id]);
        $path = $track['file_path'];
        $managed = self::managed($path, $track['type']);
        if ($managed) {
            $original = self::folder(dirname($path)) . DIRECTORY_SEPARATOR . basename($path);
            $trash = self::folder('trash') . DIRECTORY_SEPARATOR . basename($path);
            if (!is_file($original) || is_link($original) || file_exists($trash) || !rename($original, $trash)) {
                throw new ApiError(409, 'Could not move audio to trash. Close any preview and retry.');
            }
        }
        try {
            $db->commit();
        } catch (Throwable $error) {
            if ($managed) rename($trash, $original);
            throw $error;
        }
        return ['deleted' => true, 'trashed' => $managed];
    }

    public static function preview(PDO $db, int $id): never
    {
        allowMethods('GET');
        $track = query($db, 'SELECT type,file_path FROM tracks WHERE id = ?', [$id])->fetch();
        if (!$track) throw new ApiError(404, 'Track not found');
        $path = $track['file_path'];
        if (!self::managed($path, $track['type'])) {
            Catalog::audioPath($track['type'], $path);
        }
        $file = realpath(__DIR__ . '/../../storage/' . $path);
        $root = realpath(__DIR__ . '/../../storage') . DIRECTORY_SEPARATOR;
        if (!$file || !str_starts_with($file, $root) || !is_file($file) || !is_readable($file)) {
            throw new ApiError(404, 'Audio unavailable');
        }
        $size = filesize($file);
        $start = 0;
        $end = $size - 1;
        header('Accept-Ranges: bytes');
        if (isset($_SERVER['HTTP_RANGE'])) {
            if (!preg_match('/^bytes=(\d*)-(\d*)$/D', $_SERVER['HTTP_RANGE'], $parts) ||
                ($parts[1] === '' && $parts[2] === '')) {
                header("Content-Range: bytes */$size");
                throw new ApiError(416, 'Invalid range');
            }
            $start = $parts[1] === '' ? max(0, $size - (int)$parts[2]) : (int)$parts[1];
            if ($parts[1] !== '' && $parts[2] !== '') $end = min($end, (int)$parts[2]);
            if ($start > $end) {
                header("Content-Range: bytes */$size");
                throw new ApiError(416, 'Invalid range');
            }
            http_response_code(206);
            header("Content-Range: bytes $start-$end/$size");
        }
        $stream = fopen($file, 'rb');
        if (!$stream) throw new ApiError(404, 'Audio unavailable');
        fseek($stream, $start);
        $remaining = $end - $start + 1;
        header('Content-Type: ' . self::FORMATS[strtolower(pathinfo($path, PATHINFO_EXTENSION))][0]);
        header('Content-Length: ' . $remaining);
        header('Content-Disposition: inline');
        header('Cross-Origin-Resource-Policy: same-origin');
        while ($remaining > 0 && !connection_aborted()) {
            $chunk = fread($stream, min(65536, $remaining));
            if ($chunk === false || $chunk === '') break;
            echo $chunk;
            $remaining -= strlen($chunk);
        }
        fclose($stream);
        exit;
    }
}
