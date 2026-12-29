USE ziki_radio;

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

GRANT SELECT, UPDATE ON ziki_radio.broadcast_control TO 'ziki_api'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE ON ziki_radio.playback_state TO 'ziki_api'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE ON ziki_radio.broadcasting_history TO 'ziki_api'@'127.0.0.1';
