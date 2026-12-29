<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/Api.php';
require __DIR__ . '/../vendor/autoload.php';

$db = Database::connect(require __DIR__ . '/../config/database.local.php');
$reader = new getID3();
$reader->option_save_attachments = getID3::ATTACHMENTS_NONE;
$added = 0;
foreach (glob(__DIR__ . '/../../storage/music/*') as $file) {
    $relative = 'music/' . basename($file);
    if (!is_file($file) || is_link($file) ||
        query($db, 'SELECT 1 FROM tracks WHERE file_path=?', [$relative])->fetchColumn()) continue;
    try {
        Catalog::audioPath('song', $relative);
        $info = $reader->analyze($file);
        if (!empty($info['error']) || empty($info['playtime_seconds'])) continue;
        $title = Audio::tag($info, 'title', 200);
        $artist = Audio::tag($info, 'artist', 200);
        if (!$title) {
            $stem = preg_replace('/\s*[\[(]official video[\])]\s*$/i', '', pathinfo($file, PATHINFO_FILENAME));
            // Keep ambiguous filenames intact. These two conventions occur in the station archive.
            $pair = explode(' - ', $stem, 2);
            if (!$artist && count($pair) === 2 && !str_contains($pair[1], ' - ')) {
                [$artist, $title] = preg_match('/\s(?:ft\.?|feat\.?)\s/i', $pair[1]) ? array_reverse($pair) : $pair;
            } else {
                $title = $stem;
            }
        }
        query($db, "INSERT INTO tracks (type,title,artist,file_path,duration_seconds) VALUES ('song',?,?,?,?)",
            [field($title, 200, 'title'), $artist ? field($artist, 200, 'artist') : null, $relative, max(1, round($info['playtime_seconds']))]);
        $added++;
    } catch (ApiError $e) {
        fwrite(STDERR, "Skipped an unsupported audio file.\n");
    }
}
echo "Registered $added local tracks. Existing rows and audio files were preserved.\n";
