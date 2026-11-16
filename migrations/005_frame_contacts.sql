-- Spec 007: Verlauf aller Meldungen (Batterie, Antwort, Schlafdauer)
CREATE TABLE frame_contacts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    frame_id BIGINT UNSIGNED NOT NULL,
    at DATETIME(3) NOT NULL,
    status SMALLINT NOT NULL,
    wake_s INT NOT NULL,
    battery_mv INT NULL,
    firmware_version VARCHAR(32) NULL,
    KEY idx_contacts_frame_at (frame_id, at),
    CONSTRAINT fk_contacts_frame FOREIGN KEY (frame_id) REFERENCES frames (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
