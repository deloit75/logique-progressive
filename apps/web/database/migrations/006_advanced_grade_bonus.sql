-- Migration 006 : bonus progressif selon l'avance de classe.
-- Indépendante de ScreenGuard : la cagnotte reste sans plafond parental.
-- À appliquer après 004, une seule fois, après sauvegarde et préflight.
-- MariaDB DDL auto-commit ; ne jamais relancer après un échec partiel.
ALTER TABLE lp_screen_rule
    ADD COLUMN advanced_grade_bonus_minutes INT UNSIGNED NOT NULL DEFAULT 0
    AFTER bonus_minutes;

INSERT INTO lp_schema_migration(version) VALUES ('006_advanced_grade_bonus');
