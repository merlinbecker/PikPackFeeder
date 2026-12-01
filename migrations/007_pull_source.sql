-- Spec 014: externe Quelle je Rahmen (siehe specs/014-externe-quelle/data-model.md)

CREATE TABLE frame_pull_sources (
    frame_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    url VARCHAR(2048) NOT NULL,
    key_cipher VARCHAR(1024) NOT NULL,
    key_hint VARCHAR(8) NOT NULL,
    upstream_etag VARCHAR(128) NULL,
    last_fetch_at DATETIME(3) NULL,
    last_status VARCHAR(32) NULL,
    retry_after DATETIME(3) NULL,
    created_at DATETIME(3) NOT NULL,
    updated_at DATETIME(3) NOT NULL,
    CONSTRAINT fk_pull_sources_frame FOREIGN KEY (frame_id) REFERENCES frames (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
