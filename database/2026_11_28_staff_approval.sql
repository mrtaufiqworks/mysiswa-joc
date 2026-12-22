-- Jalankan SEKALI pada database (phpMyAdmin) SEBELUM memuat naik kod baharu.
-- Akaun sedia ada kekal diluluskan (DEFAULT 1).
ALTER TABLE users ADD COLUMN is_approved TINYINT(1) NOT NULL DEFAULT 1;
