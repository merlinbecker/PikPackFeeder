-- Spec 002: Kachel-Pixel-Editor (siehe specs/002-pixel-editor/data-model.md)

ALTER TABLE images
    ADD COLUMN tileset BLOB NULL AFTER pipeline_version,
    ADD COLUMN tilemap BLOB NULL AFTER tileset,
    ADD COLUMN edited TINYINT(1) NOT NULL DEFAULT 0 AFTER tilemap;

CREATE TABLE pool_tiles (
    owner_id BIGINT UNSIGNED NOT NULL,
    slot TINYINT UNSIGNED NOT NULL,
    data BINARY(100) NOT NULL,
    created_at DATETIME(3) NOT NULL,
    PRIMARY KEY (owner_id, slot),
    UNIQUE KEY uq_pool_owner_data (owner_id, data),
    CONSTRAINT fk_pool_owner FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT chk_pool_slot CHECK (slot BETWEEN 1 AND 16)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
