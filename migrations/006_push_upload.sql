-- Spec 008: Push-Upload-API und Modus je Rahmen (siehe specs/008-push-upload-api/data-model.md)

ALTER TABLE frames
    ADD COLUMN mode ENUM('images','push') NOT NULL DEFAULT 'images' AFTER name;

ALTER TABLE images
    ADD COLUMN source ENUM('upload','push') NOT NULL DEFAULT 'upload' AFTER owner_id,
    ADD COLUMN frame_id BIGINT UNSIGNED NULL AFTER source,
    ADD UNIQUE KEY uq_images_push_frame (frame_id),
    ADD CONSTRAINT fk_images_push_frame FOREIGN KEY (frame_id) REFERENCES frames (id) ON DELETE CASCADE;

CREATE TABLE frame_upload_keys (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    frame_id BIGINT UNSIGNED NOT NULL,
    key_hash CHAR(64) NOT NULL,
    key_hint VARCHAR(12) NOT NULL,
    created_at DATETIME(3) NOT NULL,
    last_used_at DATETIME(3) NULL,
    revoked TINYINT(1) NOT NULL DEFAULT 0,
    UNIQUE KEY uq_upload_keys_hash (key_hash),
    KEY idx_upload_keys_frame (frame_id, revoked),
    CONSTRAINT fk_upload_keys_frame FOREIGN KEY (frame_id) REFERENCES frames (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE push_auth_failures (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    at DATETIME(3) NOT NULL,
    KEY idx_push_failures_ip_at (ip, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
