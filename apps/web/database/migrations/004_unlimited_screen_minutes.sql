-- Migration 004 : suppression des plafonds arbitraires du bareme parental.
-- A appliquer APRES 003, sauvegarde DBA et preflight en lecture seule.
-- DDL MariaDB non transactionnel : ne jamais relancer apres echec partiel.
-- Les trois plafonds a 0 signifient desormais « illimite ».
-- Anciennes regles a plafond journalier 0 (signifiant auparavant aucun gain) :
-- desactivation prudente pour eviter tout credit involontaire.

UPDATE lp_screen_rule SET enabled = 0
WHERE enabled = 1 AND daily_minutes_cap = 0;

ALTER TABLE lp_screen_rule
    DROP CONSTRAINT chk_screen_rule_base,
    DROP CONSTRAINT chk_screen_rule_bonus,
    DROP CONSTRAINT chk_screen_rule_caps,
    MODIFY COLUMN minutes_3 INT UNSIGNED NOT NULL DEFAULT 1,
    MODIFY COLUMN minutes_4 INT UNSIGNED NOT NULL DEFAULT 3,
    MODIFY COLUMN minutes_5 INT UNSIGNED NOT NULL DEFAULT 5,
    MODIFY COLUMN bonus_every INT UNSIGNED NOT NULL DEFAULT 4,
    MODIFY COLUMN bonus_minutes INT UNSIGNED NOT NULL DEFAULT 5,
    MODIFY COLUMN daily_minutes_cap INT UNSIGNED NOT NULL DEFAULT 30,
    MODIFY COLUMN daily_exercise_cap INT UNSIGNED NOT NULL DEFAULT 6,
    MODIFY COLUMN balance_cap INT UNSIGNED NOT NULL DEFAULT 240;

-- Le journal initial est en SMALLINT signe et bloque les credits >32767.
-- Les trois montants deviennent INT (borne technique seulement).
ALTER TABLE lp_screen_ledger
    MODIFY COLUMN amount_minutes INT NOT NULL,
    MODIFY COLUMN base_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    MODIFY COLUMN bonus_minutes INT UNSIGNED NOT NULL DEFAULT 0;

INSERT INTO lp_schema_migration(version) VALUES ('004_unlimited_screen_minutes');
