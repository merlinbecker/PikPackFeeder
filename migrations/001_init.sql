-- Spec 001: Rahmen-Verwaltung und Bildauslieferung (siehe specs/001-frame-management/data-model.md)

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(64) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at DATETIME(3) NOT NULL,
    UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE frames (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    public_id CHAR(22) NOT NULL,
    owner_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(64) NOT NULL,
    key_hash CHAR(64) NULL,
    key_hint VARCHAR(12) NULL,
    key_created_at DATETIME(3) NULL,
    timezone VARCHAR(64) NOT NULL DEFAULT 'Europe/Berlin',
    poll_interval_s INT NOT NULL DEFAULT 900,
    switch_mode ENUM('interval','manual') NOT NULL DEFAULT 'interval',
    switch_interval_s INT NOT NULL DEFAULT 3600,
    current_entry_id BIGINT UNSIGNED NULL,
    last_switch_at DATETIME(3) NULL,
    advance_requested TINYINT(1) NOT NULL DEFAULT 0,
    last_seen_at DATETIME(3) NULL,
    last_ip VARCHAR(45) NULL,
    battery_mv INT NULL,
    firmware_version VARCHAR(32) NULL,
    expected_next_at DATETIME(3) NULL,
    created_at DATETIME(3) NOT NULL,
    UNIQUE KEY uq_frames_public_id (public_id),
    UNIQUE KEY uq_frames_key_hash (key_hash),
    UNIQUE KEY uq_frames_owner_name (owner_id, name),
    CONSTRAINT fk_frames_owner FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT chk_frames_poll CHECK (poll_interval_s BETWEEN 60 AND 86400),
    CONSTRAINT chk_frames_switch CHECK (switch_interval_s >= 60)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE schedule_windows (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    frame_id BIGINT UNSIGNED NOT NULL,
    weekday TINYINT NOT NULL,
    start_minute SMALLINT NOT NULL,
    end_minute SMALLINT NOT NULL,
    KEY idx_windows_frame (frame_id),
    CONSTRAINT fk_windows_frame FOREIGN KEY (frame_id) REFERENCES frames (id) ON DELETE CASCADE,
    CONSTRAINT chk_windows_weekday CHECK (weekday BETWEEN 1 AND 7),
    CONSTRAINT chk_windows_start CHECK (start_minute BETWEEN 0 AND 1439),
    CONSTRAINT chk_windows_end CHECK (end_minute BETWEEN 1 AND 1440)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE images (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    public_id CHAR(22) NOT NULL,
    owner_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(128) NOT NULL,
    original_mime ENUM('image/jpeg','image/png') NOT NULL,
    original_bytes INT NOT NULL,
    original_width INT NOT NULL,
    original_height INT NOT NULL,
    fit_mode ENUM('crop','contain') NOT NULL DEFAULT 'crop',
    dither ENUM('atkinson','none') NOT NULL DEFAULT 'atkinson',
    frame_sha256 CHAR(64) NOT NULL,
    pipeline_version SMALLINT NOT NULL,
    created_at DATETIME(3) NOT NULL,
    UNIQUE KEY uq_images_public_id (public_id),
    KEY idx_images_owner (owner_id),
    CONSTRAINT fk_images_owner FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE playlist_entries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    frame_id BIGINT UNSIGNED NOT NULL,
    image_id BIGINT UNSIGNED NOT NULL,
    position INT NOT NULL,
    UNIQUE KEY uq_playlist_frame_image (frame_id, image_id),
    KEY idx_playlist_frame_pos (frame_id, position),
    CONSTRAINT fk_playlist_frame FOREIGN KEY (frame_id) REFERENCES frames (id) ON DELETE CASCADE,
    CONSTRAINT fk_playlist_image FOREIGN KEY (image_id) REFERENCES images (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE frames
    ADD CONSTRAINT fk_frames_current_entry FOREIGN KEY (current_entry_id)
        REFERENCES playlist_entries (id) ON DELETE SET NULL;

CREATE TABLE login_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    at DATETIME(3) NOT NULL,
    KEY idx_login_attempts_ip_at (ip, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE device_auth_failures (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    at DATETIME(3) NOT NULL,
    KEY idx_device_failures_ip_at (ip, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
