# ZIKI RADIO

## Project information

Project name: ZIKI
Founder: DJ DX
Slogan: Just tune in.
Purpose: Free community online radio.

## Technology stack

- React JS and Vite
- PHP REST API
- MySQL/MariaDB
- XAMPP
- Liquidsoap
- Icecast
- Windows 11
- Git and GitHub
- Windows Task Scheduler
- Tailscale Funnel for initial public testing

## Architecture

Build one continuous live radio station first.

Liquidsoap handles automatic music playback.
Icecast distributes the live audio stream.
React provides the listener website and admin dashboard.
PHP handles authentication, APIs and broadcast management.
MariaDB stores metadata, playlists, history and statistics.

Audio files must be stored locally, not in the database.
Listeners must join the current live broadcast.

## Design

Use lime green, black and white.
Create a modern and original radio interface.
Use the supplied ZIKI design reference.
Do not copy other music streaming platforms.
Support mobile and desktop devices.

## Listener features

- Live radio player
- Play and pause
- Volume control
- Current song and artist
- Upcoming songs
- Listener count
- Online/offline status
- Audio visualizer
- Automatic stream reconnection

Listeners cannot control the global playlist.

## Admin features

- Secure administrator login
- Multiple music uploads
- DJ mix uploads
- Song and genre management
- Playlist management
- Scheduling
- Global song skipping
- Start and stop broadcasting
- Listener statistics
- Server status and logs

## Development rules

- Keep code simple and maintainable.
- Follow the agreed technology stack.
- Work on one development phase at a time.
- Test every feature before proceeding.
- Explain important architectural changes.
- Do not introduce paid services.
- Do not expose databases or phpMyAdmin.
- Do not commit passwords or audio files.
- Use parameterized SQL queries.
- Validate and secure all uploads.
- Work only inside the ZIKI project.
- Do not modify unrelated workplace systems.
- Obtain approval before changing system services,
  firewall settings or public network access.

## Development roadmap

1. Development environment setup
2. Liquidsoap and Icecast configuration
3. Local broadcasting tests
4. Multiple listener tests
5. Listener interface
6. Database and PHP backend
7. Admin dashboard
8. System integration
9. Automatic startup and recovery
10. Secure public access
11. Final testing and launch

Do not implement future features before the
fundamental radio broadcasting system works.