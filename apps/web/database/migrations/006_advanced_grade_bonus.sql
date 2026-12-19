-- Migration 006 : bonus progressif selon l'avance de classe.
-- Indépendante de ScreenGuard : la cagnotte reste sans plafond parental.
-- À appliquer après 004, une seule fois, après sauvegarde et préflight.
-- MariaDB DDL auto-commit ; ne jamais relancer après un échec partiel.
ALTER TABLE lp_screen_rule
    ADD COLUMN advanced_grade_bonus_minutes INT UNSIGNED NOT NULL DEFAULT 0
    AFTER bonus_minutes;

-- Le plafond de cagnotte avait été désactivé par le code depuis la version 004.
-- Les anciennes valeurs persistées n'ont jamais été appliquées : les mettre
-- explicitement à zéro avant de réintroduire ce réglage *facultatif*.
-- Cela préserve le comportement de chaque foyer.
UPDATE lp_screen_rule SET balance_cap = 0 WHERE balance_cap <> 0;

INSERT INTO lp_schema_migration(version) VALUES ('006_advanced_grade_bonus');
