# ZIKI Radio live station

[Listen locally](http://localhost:5173/) · [Open administration](http://localhost:5173/admin) · [Check station JSON](http://localhost:5173/api/station)

The station is one continuous [Icecast stream](http://127.0.0.1:8000/live.mp3). The PHP CLI worker and Liquidsoap run independently of React, the administrator session and the PHP web server. Closing a tab leaves the broadcast running. This phase uses manual process startup. There is no boot task, public tunnel or new Windows service.

## Operate the station

1. If the dashboard says setup is required, [create the first administrator locally](phase-7.md#create-the-first-account). There is no seeded login. Use the masked prompt on the ZIKI PC and keep credentials private.
2. Sign in at `/admin`. In **Audio library**, upload songs, DJ mixes or jingles. Review titles, artists and types. The entire library plays in registration order by default. A new upload can enter this rotation immediately.
3. In **Playlists**, save the desired order, including any repeats. In **Overview** or **Server status**, select the default rotation and choose **Apply playlist**. This replaces the current track when broadcasting outside a scheduled slot. Choose **Entire library** to clear the selection. Saving changes to the active rotation updates the queue. Removing the current entry can advance playback.
4. **Skip** advances the station for everyone. **Stop** takes the mount offline and leaves the worker ready. **Start** resumes from the last matching saved position. A stopped station stays stopped across schedules and worker restarts. The listener's play, pause, mute and volume only affect that tab.
5. In **Schedule**, enter times in the browser's local zone. The database uses UTC. An enabled slot takes priority from its start time up to its end time. It starts the scheduled playlist immediately, including when the slot begins mid-song. The current default returns when the slot ends. A default chosen during the slot waits until then. Overlapping enabled slots are rejected.
6. Use **History & logs** for actual plays and **Listeners** for measured samples. Counts are Icecast connections at a point in time. One listener can open several connections. A recorded zero is valid.

An empty playlist or a playlist with no readable supported files falls back to the available library. Missing files drop out of rotation. Liquidsoap skips requests it cannot resolve. If there is no playable audio, the mount sends silence and the listener has no announced tracks. Correct or replace missing files through the library. Silence keeps clients connected while the library is repaired.

## Setup and private configuration

Use PowerShell in `C:\ZIKI`. The switch on this checkout used the existing local MariaDB, XAMPP PHP CLI, Liquidsoap executable in `tools\liquidsoap` and loopback Icecast on port 8000. The original source and database were backed up in `backups\pre-phase8-20261229-073101` before the switch. The original `broadcasting\radio.local.liq` is unchanged. That file and its backup contain secrets. Keep the entire backup folder private and excluded from Git.

- **Already upgraded** — This installation has the migration and station record. Keep its current database and configuration.
- **Fresh checkout** — Follow the [Phase 6 installation](phase-6.md#local-installation) and [Phase 7 dependencies](phase-7.md#fresh-checkout-or-phase-6-upgrade). The installer includes the [current schema](../database/schema.sql) and table grants.
- **Existing Phase 7 system** — Back up only `ziki_radio` and the local source configuration before upgrading. With the ZIKI database operator, apply [phase-8.sql](../database/phase-8.sql) once. The following command prompts for the database password. Use the local operator name.

```powershell
$operator = Read-Host 'ZIKI database operator'
& C:\xampp\mysql\bin\mysql.exe --protocol=TCP --host=127.0.0.1 --port=3306 "--user=$operator" --password --database=ziki_radio --execute="source C:/ZIKI/database/phase-8.sql"
```

Review [protect-local.ps1](../backend/bin/protect-local.ps1) to create and restrict `storage\broadcast` and the other private directories to trusted local accounts. The web document root is `backend\public`. Never serve the repository root, backups, runtime files, configuration or audio folders. Keep operator credentials out of the web and worker environments.

The worker reads `backend\config\database.local.php` and extracts the existing double-quoted `user` and `password` assignments from the local Liquidsoap configuration. The child receives them via `ZIKI_SOURCE_USER` and `ZIKI_SOURCE_PASSWORD` along with `ZIKI_RUNTIME` and `ZIKI_MOUNT`. Launch [station.liq](../broadcasting/station.liq) through the worker. No control socket, telnet server or public command handler is enabled. Only the PHP worker writes plans. The dashboard sends authenticated API requests and cannot specify a filename, process command or mount.

To register an existing archive in `storage\music`, run the optional import once. It skips registered paths and adds playable files as songs without moving them. Embedded tags take priority. Review inferred artist and title pairs from filenames in the library. The three original ZIKI recordings were registered this way.

```powershell
& C:\xampp\php\php.exe backend\bin\import-music.php
```

## Manual start

Check that MariaDB and Icecast are available first. Inspect the current processes and mount before launching anything. Do not replace an active source without approval. The two PHP processes serve different purposes.

```powershell
Set-Location -LiteralPath C:\ZIKI
Get-Process -Name php,liquidsoap,icecast -ErrorAction SilentlyContinue
(Invoke-RestMethod http://127.0.0.1:8000/status-json.xsl).icestats.source |
    Select-Object listenurl,stream_start,listeners
```

Run each missing component in its own terminal. Leave the worker terminal running. The current local switch started the worker hidden, with output in `storage\broadcast\worker.log` and `worker-errors.log`.

**Station worker** — Use one process. It refuses a competing lock or an occupied mount it cannot associate with its private status.

```powershell
& C:\xampp\php\php.exe backend\bin\broadcast.php --live
```

**Web API** — Use the existing upload limits and private temporary folder.

```powershell
& C:\xampp\php\php.exe -d upload_tmp_dir=C:/ZIKI/storage/incoming -d upload_max_filesize=512M -d post_max_size=513M -d display_errors=0 -S 127.0.0.1:8081 -t backend/public backend/public/index.php
```

**React** — Start the existing local Vite proxy.

```powershell
Set-Location -LiteralPath C:\ZIKI\frontend
npm.cmd run dev
```

Check `Invoke-RestMethod http://localhost:5173/api/station`. With playable media, expect `status` of `live`, `source` of `liquidsoap` and a populated `track` and `upcoming`. A listener may hear metadata changes slightly later due to client buffering.

## How playback and recovery work

- [Engine.php](../backend/bin/Engine.php) checks the database roughly every 650 ms. [Rotation.php](../backend/bin/Rotation.php) resolves the current selection against private local files. [Source.php](../backend/bin/Source.php) owns the worker lock and publishes a replacement plan atomically when it changes.
- Liquidsoap reads the plan about twice per second, pre-resolves requests, repeats the rotation and reports its actual current and queued entries. The listener polls the read-only station endpoint every two seconds. Up to four upcoming entries can include repetitions in a short rotation. A skip, playlist change or scheduled boundary can replace these entries. Icecast receives the current artist and title. Private paths stay out of public track objects.
- [History.php](../backend/bin/History.php) consumes track-start events and heartbeats. It closes the prior play and saves the current track, playlist, position and elapsed time about every two seconds. The next start seeks to the saved position when the entry still matches. Near the end it advances. Seeking precision depends on the audio format. The worker samples the mount's measured listener count about every 60 seconds. It never fills gaps with estimates.
- If the web API stops, the listener can still read Icecast directly. There is no confirmed upcoming list until the API returns. If the worker heartbeat is older than ten seconds, commands become unavailable. Liquidsoap can continue its last plan while the worker or MariaDB is unavailable. Schedule changes, history processing and new samples require the worker and database.
- A Liquidsoap status file older than six seconds is stale. The listener hides the queue and uses Icecast metadata. Liquidsoap retries private file operations on the next poll, while the worker can still measure listeners from Icecast. A brief issue should clear without a restart. Check that the timestamp below is advancing if the listener remains on the Icecast fallback.

```powershell
Get-Item -LiteralPath C:\ZIKI\storage\broadcast\ziki_radio\status.json | Select-Object LastWriteTime
Invoke-RestMethod http://127.0.0.1:8081/api/station | Select-Object status,source,stream_started_at
```

- If only the CLI worker exits, restart it with the same `--live` command. A fresh matching private heartbeat lets it reattach to Liquidsoap without replacing the stream. If the source process exits while the station is enabled, the worker checks the mount before launching another source. Failed launch attempts are spaced at least ten seconds apart. The worker retries database connections after errors.
- For a stale or occupied mount, inspect `storage\broadcast\ziki_radio\source.log` locally and verify the actual process identities. Keep raw logs private. Never clear the lock, edit the runtime JSON or kill all PHP or Liquidsoap processes. If the dashboard shows a deliberate stop, use **Start**.

### Replace a source that has stopped processing commands

When the API reports Icecast metadata but no queue, compare the worker and Liquidsoap heartbeats before taking action. If the private status has stopped changing for more than ten seconds, check the free space and write permissions of the runtime directory. Allow the polling task to recover. During an outage, an operator can take a current listener measurement with `C:\xampp\php\php.exe backend\bin\sample-listeners.php`. Never enter estimates for missed measurements.

If the source needs replacement, **obtain approval for the interruption** first. Verify the replacement with the isolated tests below. Back up the current script and database. The command below identifies the station processes without printing command lines or credentials.

```powershell
Get-CimInstance Win32_Process -Filter "Name='php.exe' OR Name='liquidsoap.exe'" |
    Where-Object {
        ($_.ExecutablePath -eq 'C:\xampp\php\php.exe' -and $_.CommandLine -match 'backend[\\/]bin[\\/]broadcast\.php\s+--live') -or
        ($_.ExecutablePath -eq 'C:\ZIKI\tools\liquidsoap\liquidsoap.exe' -and $_.CommandLine -match 'broadcasting[\\/]station\.liq')
    } | Select-Object ProcessId,Name,CreationDate
```

1. Match the Liquidsoap PID to its established connection to `127.0.0.1:8000`. Check the worker's working directory and ensure there is only one production worker. Never select processes by executable name alone.
2. If controls are working, use **Stop**. Otherwise, stop only the verified ZIKI CLI worker first, then the verified station source. Wait for the mount to disappear. Keep the web API and Icecast running.
3. Start the updated CLI worker with the manual command above. It uses the last saved checkpoint, which can predate a status failure. Choose **Start** if the station was stopped from the dashboard.
4. Check Icecast, `/api/station`, queue order, status updates, listener sampling and audio. If playback fails, use the legacy rollback below during the approved maintenance window.

## Roll back the source

Obtain approval for the interruption first. Stop the broadcast from the dashboard, wait until `/live.mp3` is absent from Icecast, then exit the specific ZIKI CLI worker. For a hidden worker, identify it by its executable and `backend/bin/broadcast.php --live` arguments before stopping that PID. Leave the API, MariaDB, Icecast and unrelated processes alone. If the worker is unavailable and audio is still playing, verify the exact ZIKI source process before stopping it as part of the approved rollback.

From `C:\ZIKI`, use the private backup for this installation. Verify the mount and playback afterward.

```powershell
& .\tools\liquidsoap\liquidsoap.exe C:/ZIKI/backups/pre-phase8-20261229-073101/radio.local.liq
```

The legacy source has no Phase 8 queue or controls. Its audio works with the Icecast fallback. The SQL backup is for separate database recovery only. Restoring it would discard newer ZIKI data. A source rollback needs no database restore. To return to Phase 8 after an approved cutover, release the legacy mount, launch the worker and use **Start** if the saved state is stopped.

## API contract

The [session and CSRF rules](phase-6.md#administrator-sessions) apply to every administrative operation. The Vite proxy and PHP API stay local. `POST /api/admin/broadcast` requires an active administrator, same origin, session cookie, `X-CSRF-Token` and `Content-Type: application/json`.

| Request body | Operation |
| --- | --- |
| `{"action":"start"}` | Enable broadcasting and resume the matching saved entry |
| `{"action":"stop"}` | Stop the station, including during scheduled programming |
| `{"action":"skip"}` | Advance the current live entry |
| `{"action":"apply","playlist_id":7}` | Select an existing playlist by its integer ID |
| `{"action":"apply","playlist_id":null}` | Return to the entire library |

HTTP 202 acknowledges a request. Poll `GET /api/admin/overview` and check `broadcast.ready`, `running`, `pending`, `selected_playlist_id` and `engine` for confirmation. The engine lists connection state, active playlist, schedule, fallback, current track and queue. Missing authentication returns 401, invalid origin or token 403, conflicting changes 409, invalid actions 422 and an unavailable worker 503. Administrator reports use `GET /api/admin/activity` and `GET /api/admin/statistics`.

| Listener GET | Data |
| --- | --- |
| `/api/station` | Icecast status, mount, counts, observation time, metadata source, current track and resolved queue |
| `/api/now-playing` | Status, observation time, source and current track or null |
| `/api/upcoming` | Availability flag and ordered track list. Unconfirmed entries are omitted |
| `/api/listeners` | Current counts and 24-hour aggregate of recorded samples |

## Verification

Use the local operator described in Phase 6. The integration suite needs a running live mount, at least two existing MP3 files, the private source configuration and the local Liquidsoap binary. It creates a temporary database, account, upload copies and a separate loopback Icecast mount named `/ziki-test-<random>.mp3`. It uses shortened test requests, executes real controls and checks that the production stream start time stays unchanged. It removes the temporary test resources on normal completion.

```powershell
Set-Location -LiteralPath C:\ZIKI
& C:\xampp\php\php.exe backend\tests\run.php --broadcast
Get-ChildItem -LiteralPath backend\bin,backend\src,backend\tests,backend\public -Filter *.php -File |
    ForEach-Object { & C:\xampp\php\php.exe -l $_.FullName }
Set-Location -LiteralPath C:\ZIKI\frontend
npm.cmd test
npm.cmd run test:live
npm.cmd run test:reconnect
npm.cmd run lint
npm.cmd run build
```

`test:live` uses the running Vite proxy and a real live station snapshot to check the React listener in jsdom. It needs actual playback and a resolved queue. It opens no audio connection.

`test:reconnect` exercises the listener's playback controller with a Node HTTP adapter. It opens a local Icecast listener, drops only that socket, checks for a fresh MP3 connection and verifies that pause cancels retries. The test connections can appear in Icecast counts. For a separate browser listening check, open the local listener and use Play. Compare the title, next entry and live count with the station JSON. Verify that pausing this tab leaves another listener playing.

### Local verification on 29 December 2026

- The isolated suite passed authentication, CSRF, upload, management, start, stop, skip, ordered playback of all three upload types, schedule priority and return, automatic transitions, saved position, worker replacement, immediate restart, missing files, empty selection, silence, history and listener sampling. The production mount start time stayed unchanged during each isolated run.
- The approved changeover completed in about two seconds. Icecast reported the new source at 08:20:06 Kigali time. The local MP3 request returned HTTP 200 and `audio/mpeg`. The three original songs completed a full rotation. The public metadata matched Icecast and the upcoming entries matched the private queue. An anonymous command returned 401.
- An early heartbeat caused a duplicate startup play. The two rows were backed up and consolidated against Liquidsoap's actual start time. Regression tests cover a delayed status update and two successive stop and start cycles.
- During extended operation an error in the original Liquidsoap polling task left audio playing with stale status. The updated script handles errors inside each polling iteration. The isolated suite deliberately supplied malformed plan data and then blocked status writes for over six seconds. It verified automatic recovery of control and the queue without a mount restart.
- All 15 standard frontend tests, the live snapshot check, lint, the Vite production build and PHP syntax checks passed. The React checks used jsdom. A visual review in a desktop or phone browser remains separate.
