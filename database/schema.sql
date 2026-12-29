CREATE DATABASE ziki_radio CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ziki_radio;

CREATE TABLE administrators (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(64) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE login_limits (
    address VARBINARY(16) PRIMARY KEY,
    window_start DATETIME NOT NULL,
    attempts INT UNSIGNED NOT NULL
) ENGINE=InnoDB;

CREATE TABLE genres (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE tracks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type ENUM('song','dj_mix','jingle') NOT NULL,
    title VARCHAR(200) NOT NULL,
    artist VARCHAR(200) NULL,
    genre_id INT UNSIGNED NULL,
    file_path VARCHAR(512) NOT NULL UNIQUE,
    duration_seconds INT UNSIGNED NULL CHECK (duration_seconds > 0),
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (genre_id) REFERENCES genres(id) ON DELETE SET NULL,
    INDEX tracks_title (title),
    INDEX tracks_artist (artist)
) ENGINE=InnoDB;

CREATE TABLE playlists (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(160) NOT NULL UNIQUE,
    description VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE playlist_tracks (
    playlist_id INT UNSIGNED NOT NULL,
    position INT UNSIGNED NOT NULL CHECK (position > 0),
    track_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (playlist_id, position),
    FOREIGN KEY (playlist_id) REFERENCES playlists(id) ON DELETE CASCADE,
    FOREIGN KEY (track_id) REFERENCES tracks(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE broadcasting_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    track_id INT UNSIGNED NOT NULL,
    playlist_id INT UNSIGNED NULL,
    started_at DATETIME(3) NOT NULL,
    ended_at DATETIME(3) NULL,
    CHECK (ended_at IS NULL OR ended_at >= started_at),
    FOREIGN KEY (track_id) REFERENCES tracks(id) ON DELETE RESTRICT,
    FOREIGN KEY (playlist_id) REFERENCES playlists(id) ON DELETE SET NULL,
    INDEX history_time (started_at)
) ENGINE=InnoDB;

CREATE TABLE music_schedules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    playlist_id INT UNSIGNED NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    enabled BOOLEAN NOT NULL DEFAULT TRUE,
    CHECK (ends_at > starts_at),
    FOREIGN KEY (playlist_id) REFERENCES playlists(id) ON DELETE RESTRICT,
    INDEX schedule_time (enabled, starts_at, ends_at)
) ENGINE=InnoDB;

CREATE TABLE listener_statistics (
    sampled_at DATETIME PRIMARY KEY,
    listeners INT UNSIGNED NOT NULL,
    listener_peak INT UNSIGNED NULL
) ENGINE=InnoDB;

CREATE TABLE playback_state (
    station_id TINYINT UNSIGNED PRIMARY KEY CHECK (station_id = 1),
    track_id INT UNSIGNED NOT NULL,
    playlist_id INT UNSIGNED NULL,
    playlist_position INT UNSIGNED NULL CHECK (playlist_position > 0),
    elapsed_seconds INT UNSIGNED NOT NULL DEFAULT 0,
    saved_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    FOREIGN KEY (track_id) REFERENCES tracks(id) ON DELETE RESTRICT,
    FOREIGN KEY (playlist_id) REFERENCES playlists(id) ON DELETE RESTRICT,
    CHECK ((playlist_id IS NULL) = (playlist_position IS NULL))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS broadcast_control (
    station_id TINYINT UNSIGNED PRIMARY KEY CHECK (station_id = 1),
    running BOOLEAN NOT NULL DEFAULT TRUE,
    selected_playlist_id INT UNSIGNED NULL,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
    skips BIGINT UNSIGNED NOT NULL DEFAULT 0,
    heartbeat_at DATETIME NULL,
    snapshot JSON NULL,
    FOREIGN KEY (selected_playlist_id) REFERENCES playlists(id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO broadcast_control (station_id) VALUES (1);
