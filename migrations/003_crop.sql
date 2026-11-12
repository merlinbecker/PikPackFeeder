-- Spec 005: gewählter Bildausschnitt (siehe specs/005-upload-crop/contracts/crop.md)
-- Rechteck in Pixeln des richtig gedrehten Originals; NULL = Standard aus fit_mode (Bestandsdaten).

ALTER TABLE images
    ADD COLUMN crop_x DOUBLE NULL AFTER dither,
    ADD COLUMN crop_y DOUBLE NULL AFTER crop_x,
    ADD COLUMN crop_w DOUBLE NULL AFTER crop_y,
    ADD COLUMN crop_h DOUBLE NULL AFTER crop_w;
