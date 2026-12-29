# ZIKI Radio database and PHP API

For the current station, use the [Phase 8 broadcast guide](phase-8.md) alongside these installation and session instructions. Phase 8 connects catalogue edits, playlists, history and schedules to the live source.

Phase 6 adds a local MariaDB catalogue and a PHP API for the single live station. The React player connects to Icecast. The Phase 8 worker applies changes to the active rotation.

## Local installation

This checkout has already been provisioned. On a new Windows checkout, use PowerShell in `C:\ZIKI`. The tested XAMPP versions are PHP 8.2 and MariaDB 10.4. PHP needs pdo_mysql, curl, fileinfo, mbstring, sessions and Argon2id. The installer expects MariaDB on loopback port 3306.

1. Keep `backend/config` and `storage/sessions` private. On Windows, [protect-local.ps1](../backend/bin/protect-local.ps1) creates the session folder and limits access to the checkout owner, the current account, system and administrators. Review its account list first. If local script execution is disabled, use the equivalent folder permissions in Windows. Run PHP as the ZIKI project owner. No global execution policy or service change is required.
2. Use a local database operator with permission to create the ZIKI schema, user and table grants for initial setup. If the operator requires credentials, set `ZIKI_SETUP_USER` and `ZIKI_SETUP_PASSWORD` only for that PowerShell session. These variables are for CLI provisioning, administrator creation and isolated tests. Clear them before running the web server. Never put operator credentials in frontend settings or command arguments.
3. Run the installer once on a **fresh** installation. It executes [database/schema.sql](../database/schema.sql), generates a random password and writes an ignored `backend/config/database.local.php` outside the public directory. It checks the connection and refuses an existing schema, account or configuration. MariaDB DDL commits immediately. Inspect any partially created ZIKI objects before retrying a failed install. Do not run the SQL separately when using the installer.

```powershell
$php = 'C:\xampp\php\php.exe'
& $php backend\bin\install.php
```

The application connects as a dedicated loopback account. Its grants are limited to individual ZIKI tables. It can read administrator records and update the last login time. Creating an administrator requires the CLI operator. The API account has no schema administration or server management permissions.

### Create the first administrator

No default administrator is seeded. The CLI takes a username as its only argument and reads the password from standard input. Use 3–64 letters, digits, underscores, dots or hyphens for the username. Use a unique password of at least 12 characters and at most 512 UTF-8 bytes. The following PowerShell commands keep the password out of the command line and terminal output.

```powershell
$php = 'C:\xampp\php\php.exe'
$name = Read-Host 'ZIKI username'
$secure = Read-Host 'New ZIKI administrator password' -AsSecureString
$previousEncoding = $OutputEncoding
try {
    $OutputEncoding = [System.Text.UTF8Encoding]::new($false)
    $credential = [System.Management.Automation.PSCredential]::new($name, $secure)
    $credential.GetNetworkCredential().Password | & $php backend\bin\create-admin.php $name
} finally {
    $OutputEncoding = $previousEncoding
    $secure.Dispose()
    Remove-Variable secure,credential -ErrorAction SilentlyContinue
}
```

### Run locally

```powershell
Remove-Item Env:ZIKI_SETUP_USER,Env:ZIKI_SETUP_PASSWORD -ErrorAction SilentlyContinue
& C:\xampp\php\php.exe -S 127.0.0.1:8081 -t backend/public backend/public/index.php
```

The API base is `http://127.0.0.1:8081/api`. Use [station status](http://127.0.0.1:8081/api/station) as a read-only check. Ctrl+C in this terminal stops only this PHP development server. When using an existing dedicated local Apache virtual host instead, the document root must be `backend/public` with the included rewrite rules enabled. Only the PHP loopback server was used for HTTP tests. Keep PHP source, configuration, storage and SQL outside the document root. No public deployment, firewall changes, phpMyAdmin exposure or Apache service changes are part of Phase 6.

## API contract

All responses are JSON. Send JSON request bodies using `Content-Type: application/json`, up to 64 KiB. Errors contain an `error` string. API routes accept loopback requests only and reject cross-origin browser requests. Use one origin consistently so that the session cookie is retained.

### Listener reads

| Method and route | Response |
| --- | --- |
| `GET /api/station` | Icecast status and counts for `/live.mp3`, with the current track and queue when the worker has confirmed them |
| `GET /api/now-playing` | Status, time, source and a track with title and nullable artist. Returns `track: null` when metadata is absent |
| `GET /api/upcoming` | `available` and ordered `tracks` from the Liquidsoap queue, or false and an empty list when unavailable |
| `GET /api/listeners` | Current station counts plus `samples_24h` with sample count, highest count and arithmetic mean of stored samples |

A reachable Icecast server without the selected mount is offline. Missing counts are null. Zero is an actual measurement. A failed Icecast request returns HTTP 503, independently of the audio stream. The peak reported by Icecast is separate from the highest saved sample.

The Phase 8 worker records listener samples automatically. For a manual observation, run the command below. It skips absent counts and accepts one observation per UTC second. Reads have no sampling side effects.

```powershell
& C:\xampp\php\php.exe backend\bin\sample-listeners.php
```

### Administrator sessions

| Method and route | Action |
| --- | --- |
| `GET /api/auth/session` | Start or resume a session and return `authenticated`, `administrator` and `csrf_token` |
| `POST /api/auth/login` | Send `username` and `password`. Keep the renewed session cookie and replacement token returned on success |
| `POST /api/auth/logout` | Destroy the session and expire the cookie |

Send the current token in the `X-CSRF-Token` header on **every write**, including login and logout. Retain cookies between requests. The local session uses strict cookie-only IDs, HttpOnly and SameSite Strict. The Secure flag is enabled over HTTPS. The idle limit is 30 minutes and the absolute lifetime is eight hours. A disabled administrator loses access on the next protected request. Eight login attempts per address are allowed within ten minutes. Successful login clears the counter.

For a PowerShell client, this example obtains a session, signs in and reads the catalogue. Run it with the local API already running in a separate terminal. Keep the session and token private.

```powershell
$base = 'http://127.0.0.1:8081/api'
$session = Invoke-RestMethod "$base/auth/session" -SessionVariable cookies
$login = Get-Credential -Message 'ZIKI administrator'
$headers = @{ 'X-CSRF-Token' = $session.csrf_token }
$payload = @{ username = $login.UserName; password = $login.GetNetworkCredential().Password }
try {
    $session = Invoke-RestMethod "$base/auth/login" -Method Post -WebSession $cookies -Headers $headers -ContentType 'application/json' -Body ([Text.Encoding]::UTF8.GetBytes(($payload | ConvertTo-Json)))
} finally {
    Remove-Variable login,payload
}
$headers = @{ 'X-CSRF-Token' = $session.csrf_token }
Invoke-RestMethod "$base/tracks" -WebSession $cookies
Invoke-RestMethod "$base/auth/logout" -Method Post -WebSession $cookies -Headers $headers
Remove-Variable headers,session,cookies
```

The implementation uses [PHP password hashing](https://www.php.net/manual/en/function.password-hash.php) with Argon2id, [PHP session controls](https://www.php.net/manual/en/session.security.ini.php) and the [OWASP synchronizer-token pattern](https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html).

### Protected catalogue

All routes in this section require an active administrator, including reads. Replace `{id}` with a positive integer. Collection reads for tracks and playlists return up to 100 rows in ascending ID order. Pass `?after=` with the previous page's last ID to continue.

| Method and route | Data or behavior |
| --- | --- |
| `GET /api/genres`, `POST /api/genres` | List genres or create one with a unique `name`, up to 100 characters |
| `GET /api/tracks`, `POST /api/tracks` | List or register existing local audio |
| `GET /api/tracks/{id}`, `PATCH /api/tracks/{id}`, `DELETE /api/tracks/{id}` | Read, edit supplied fields or remove catalogue metadata. Files are never deleted |
| `GET /api/playlists`, `POST /api/playlists` | List or create with a unique `name` up to 160 characters and optional nullable `description` up to 500 |
| `GET /api/playlists/{id}`, `PATCH /api/playlists/{id}`, `DELETE /api/playlists/{id}` | Read with ordered tracks, edit metadata or delete the playlist and its membership rows |
| `PUT /api/playlists/{id}/tracks` | Replace order atomically with a JSON object containing `track_ids`, an array of up to 1000 existing positive integer IDs. Repeats are allowed. An empty list clears membership. Positions start at one |

Track creation requires `title` (up to 200 characters), `type` and `file_path`. Optional fields are nullable `artist` (up to 200 characters), `genre_id` and positive integer `duration_seconds`. PATCH accepts a nonempty subset. File paths are unique, use forward slashes and are relative to `storage/`. The type determines the permitted folder.

| Type | Folder |
| --- | --- |
| `song` | `music/` |
| `dj_mix` | `mixes/` |
| `jingle` | `jingles/` |

The service checks containment, existence, readability, extension and MIME type. Supported extensions are MP3, WAV, FLAC, M4A, AAC and OGG when PHP detects a matching media type. There is no upload operation. No bytes, absolute paths or remote URLs are stored as tracks.

Successful creation returns 201. Other successes return 200. Errors include 400 for malformed JSON, 401 for a missing login or rejected credentials, 403 for origin or token rejection, 404 for unknown routes or records, 405 for an unsupported method, 409 for duplicates or referenced records, 413 for oversized bodies, 415 for a wrong media type, 422 for invalid input, 429 for throttling and 503 for unavailable dependencies.

## Data ownership and broadcast integration

All catalogue timestamps use UTC. Icecast stream start retains its supplied time zone. The database contains administrators, login limits, genres, tracks, playlists, ordered playlist tracks, broadcasting history, music schedules, listener statistics and single-station playback state. The installation seeds no accounts or songs.

The [Phase 8 worker](phase-8.md) records transitions, runs schedules, restores the saved position and supplies the queue confirmed by Liquidsoap. The `broadcast_control` table holds the desired station state, the worker heartbeat and the last station snapshot.

## Verification

```powershell
& C:\xampp\php\php.exe backend\tests\run.php
Get-ChildItem backend -Recurse -Filter '*.php' | ForEach-Object { & C:\xampp\php\php.exe -l $_.FullName }
```

The suite needs a local operator with create and cleanup privileges, a running Icecast mount, and at least one existing MP3 under `storage/music`. It creates a randomly named, isolated ZIKI test schema and loopback account, runs a temporary HTTP server and removes its test resources. It reads local files without copying or modifying them. It verifies real Icecast data, failure states, login and session protection, protected CRUD, ordering, rollback, reference checks and database constraints. Test data stays out of the installed catalogue.
