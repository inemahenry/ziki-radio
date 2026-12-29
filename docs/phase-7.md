# ZIKI Radio administration

The [Phase 8 guide](phase-8.md) supersedes the original restrictions on live controls, scheduling, history and statistics. The first-account procedure below is still current.

Open [the local dashboard](http://localhost:5173/admin). The [listener](http://localhost:5173/) remains a separate React view. The dashboard uses the existing PHP API and MariaDB. It is local to the ZIKI computer. Keep the API, Vite development server and admin route private.

## Create the first account

There is no default administrator. Use PowerShell in `C:\ZIKI` with the local database operator described in [Phase 6](phase-6.md#local-installation). Choose a username of 3–64 letters, numbers, dots, underscores or hyphens, then enter a unique password of at least 12 characters. The prompt masks the password. The CLI stores an Argon2id hash.

```powershell
$name = Read-Host 'ZIKI username'
$secure = Read-Host 'New ZIKI password' -AsSecureString
$previousEncoding = $OutputEncoding
try {
    $OutputEncoding = [System.Text.UTF8Encoding]::new($false)
    $credential = [System.Management.Automation.PSCredential]::new($name, $secure)
    $credential.GetNetworkCredential().Password | & C:\xampp\php\php.exe backend\bin\create-admin.php $name
} finally {
    $OutputEncoding = $previousEncoding
    $secure.Dispose()
    Remove-Variable secure,credential -ErrorAction SilentlyContinue
}
```

Return to the dashboard and sign in. Account creation stays on the command line. Administrator sessions expire after 30 minutes of inactivity or eight hours total. Automatic overview and statistics polling do not renew an idle session.

## Start the local servers after a restart

The existing ZIKI installation already has the dependencies and grants. Run these commands only when the corresponding servers are stopped. No changes to XAMPP services, global PHP settings, the firewall or Liquidsoap are needed.

From `C:\ZIKI`, start PHP in one PowerShell terminal.

```powershell
& C:\xampp\php\php.exe -d upload_tmp_dir=C:/ZIKI/storage/incoming -d upload_max_filesize=512M -d post_max_size=513M -d display_errors=0 -S 127.0.0.1:8081 -t backend/public backend/public/index.php
```

In another terminal, start Vite from `C:\ZIKI\frontend` using `npm.cmd run dev`. Open `http://localhost:5173/admin`. The Vite proxy keeps the browser on the same origin and passes requests under `/api/` to PHP. The PHP API still enforces loopback, session and CSRF checks independently.

## Dashboard behavior

- **Overview** checks Icecast and local server information about every 2.5 seconds. A missing listener count stays unknown. Zero is a valid measurement. The player link opens the listener independently.
- **Audio library** accepts multiple selections or dragged files, one authenticated upload at a time. Choose Song, DJ mix or Jingle before adding files. Each row reports its outcome. Supported extensions are MP3, WAV, FLAC, OGG, M4A and AAC when PHP and getID3 recognize a matching audio format. The local launcher allows up to 512 MiB per file. Embedded title, artist, genre and duration are read where available. The file stem supplies a missing title. Review the tags before adding a track to a playlist.
- **Private storage** keeps temporary uploads in `storage/incoming` and accepted files under random names in `storage/uploads/{song,dj_mix,jingle}`. These folders are outside the public directory. The Phase 8 worker reads registered database tracks and streams their local files.
- **Preview and delete** use the authenticated API. Play previews locally. Stop a preview before deleting. Database references protect tracks used by playlists, history or playback state. Deleting an uploaded track moves its audio to `storage/trash` and removes the catalogue entry. Pre-existing files registered through Phase 6 are left in place. There is no automatic purge. To recover a trashed recording, upload it again and check its tags. Old database IDs and edited metadata do not return automatically.
- **Playlists** support name and description edits, adding and removing tracks, dragging, up/down controls, repeats and shuffling. Use **Save order** before leaving. Use **Apply playlist** in Overview to select the default rotation. Saved edits to an active playlist affect the live queue.
- **Schedule** edits time slots in the browser's local time zone. PHP stores UTC. Enabled slots cannot overlap. The Phase 8 worker executes enabled slots while the station is running.
- **Listeners** shows live Icecast data and aggregates all recorded samples over 24 hours. The graph shows up to 120 recent measurements in time order. Use **Record sample** to add a real observation. The Phase 8 worker also records periodic samples while connected.
- **History & logs** reads the last 100 stored broadcast entries and up to 60 structured events from the last 64 KiB of the local Icecast error log. Raw log lines, credentials, IP addresses and requests are excluded. Event times are server local. The Phase 8 worker records actual track changes.
- **Server status** reports Icecast reachability, PHP, the database and free space. Start, stop, skip and playlist selection use the authenticated [broadcast API](phase-8.md#api-contract).

## Fresh checkout or Phase 6 upgrade

1. Follow [the Phase 6 database instructions](phase-6.md) for a fresh installation only. The updated installer includes Phase 7 grants. For an existing Phase 6 installation, apply [phase-7.sql](../database/phase-7.sql) once using the local operator. It grants the existing account schedule CRUD and history reads on ZIKI only.
2. Review [protect-local.ps1](../backend/bin/protect-local.ps1) and limit access to configuration, sessions, incoming files, uploads and trash to the ZIKI owner and trusted local service accounts. Create these directories before starting PHP. If script execution is disabled, apply the equivalent folder permissions directly without changing policy.
3. Install dependencies using the lockfiles. Use Composer 2 with the XAMPP PHP CLI. On this checkout, Composer is available locally as `tools/composer.phar`. Run `C:\xampp\php\php.exe -d extension=zip tools\composer.phar install --working-dir=backend --no-dev --no-scripts --no-plugins` from the project root. Run `npm.cmd ci` in `frontend`. The PHP package [getID3](https://packagist.org/packages/james-heinrich/getid3) handles media analysis. jsdom is a test-only dependency.
4. Start the local servers and sign in. Do not place the entire repository under a public document root. The upload flow uses multiple checks described in the [OWASP file upload guidance](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html). Only trusted administrators should supply audio.

## API changes

All routes below require an active administrator. Send the current `X-CSRF-Token` on writes as described in [the API contract](phase-6.md#administrator-sessions).

| Route | Behavior |
| --- | --- |
| `GET /api/admin/overview` | Icecast snapshot, server checks, upload limit and catalogue counts |
| `GET /api/admin/statistics` | Stored samples and summary for the last 24 hours |
| `POST /api/admin/sample` | Record the current real count, limited to one observation per UTC second |
| `GET /api/admin/activity` | Broadcast history and filtered Icecast log events |
| `POST /api/tracks/upload` | Multipart form with one `audio` file and `type` of `song`, `dj_mix` or `jingle` |
| `GET /api/tracks/{id}/preview` | Authorized audio stream with single byte-range support |
| `DELETE /api/tracks/{id}` | Remove metadata, trash only a managed upload and report `trashed` |
| `GET /api/schedules` | List slots with playlist names |
| `POST /api/schedules`, `PUT /api/schedules/{id}` | JSON with `playlist_id`, `starts_at`, `ends_at` in UTC YYYY-MM-DDTHH:mm:ssZ and Boolean `enabled` |
| `DELETE /api/schedules/{id}` | Remove a stored slot |

## Tests

In the project root run `C:\xampp\php\php.exe backend\tests\run.php`. The [isolated integration suite](../backend/tests/run.php) needs the local operator, a live mount and at least one existing MP3. It sends temporary upload copies through PHP, uses a separate randomly named test database and removes the test resources. From `frontend`, run `npm.cmd test`, `npm.cmd run lint` and `npm.cmd run build`. The React tests use a simulated DOM and isolated fixtures. The live API tests use actual Icecast measurements.
