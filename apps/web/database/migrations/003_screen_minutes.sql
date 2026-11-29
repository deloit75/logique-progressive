-- Version 003 : bareme personnel, banque de minutes et journal de credits/debits.
-- DDL MariaDB non transactionnel : sauvegarde DBA et verification obligatoires.
-- Ne pas rejouer ce fichier s'il est interrompu. Aucune donnee anterieure n'est creditee.
-- Les trois tables sont additives ; la table des tentatives existante reste intacte.

CREATE TABLE lp_screen_rule (
    learner_id BIGINT UNSIGNED NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 0,
    minutes_3 TINYINT UNSIGNED NOT NULL DEFAULT 1,
    minutes_4 TINYINT UNSIGNED NOT NULL DEFAULT 3,
    minutes_5 TINYINT UNSIGNED NOT NULL DEFAULT 5,
    bonus_every TINYINT UNSIGNED NOT NULL DEFAULT 4,
    bonus_minutes TINYINT UNSIGNED NOT NULL DEFAULT 5,
    daily_minutes_cap SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    daily_exercise_cap TINYINT UNSIGNED NOT NULL DEFAULT 6,
    balance_cap SMALLINT UNSIGNED NOT NULL DEFAULT 240,
    allow_lower_grades TINYINT(1) NOT NULL DEFAULT 0,
    updated_by_account_id BIGINT UNSIGNED NOT NULL,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
        ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY (learner_id),
    CONSTRAINT fk_screen_rule_learner FOREIGN KEY (learner_id)
        REFERENCES lp_learner(id) ON DELETE RESTRICT,
    CONSTRAINT fk_screen_rule_author FOREIGN KEY (updated_by_account_id)
        REFERENCES lp_account(id) ON DELETE RESTRICT,
    CONSTRAINT chk_screen_rule_enabled CHECK (enabled IN (0,1)),
    CONSTRAINT chk_screen_rule_lower CHECK (allow_lower_grades IN (0,1)),
    CONSTRAINT chk_screen_rule_base CHECK (
        minutes_3 <= 30 AND minutes_4 <= 30 AND minutes_5 <= 30
    ),
    CONSTRAINT chk_screen_rule_bonus CHECK (
        bonus_every <= 20 AND bonus_minutes <= 60
    ),
    CONSTRAINT chk_screen_rule_caps CHECK (
        daily_minutes_cap <= 180 AND daily_exercise_cap BETWEEN 1 AND 20
        AND balance_cap BETWEEN 10 AND 1440
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lp_screen_wallet (
    learner_id BIGINT UNSIGNED NOT NULL,
    balance_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    earned_total INT UNSIGNED NOT NULL DEFAULT 0,
    spent_total INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (learner_id),
    CONSTRAINT fk_screen_wallet_learner FOREIGN KEY (learner_id)
        REFERENCES lp_learner(id) ON DELETE RESTRICT,
    CONSTRAINT chk_screen_wallet_totals CHECK (
        earned_total >= spent_total
        AND balance_minutes = earned_total - spent_total
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lp_screen_ledger (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    learner_id BIGINT UNSIGNED NOT NULL,
    kind VARCHAR(8) NOT NULL,
    amount_minutes SMALLINT NOT NULL,
    attempt_id BIGINT UNSIGNED NULL,
    template_slug VARCHAR(100) NULL,
    credit_day DATE NULL,
    stars TINYINT UNSIGNED NULL,
    base_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    bonus_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    actor_account_id BIGINT UNSIGNED NULL,
    note VARCHAR(140) NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    UNIQUE KEY uniq_screen_attempt (attempt_id),
    UNIQUE KEY uniq_screen_daily_model (learner_id,credit_day,template_slug),
    KEY idx_screen_ledger_learner_date (learner_id,created_at),
    CONSTRAINT fk_screen_ledger_learner FOREIGN KEY (learner_id)
        REFERENCES lp_learner(id) ON DELETE RESTRICT,
    CONSTRAINT fk_screen_ledger_attempt FOREIGN KEY (attempt_id)
        REFERENCES lp_attempt(id) ON DELETE RESTRICT,
    CONSTRAINT fk_screen_ledger_actor FOREIGN KEY (actor_account_id)
        REFERENCES lp_account(id) ON DELETE RESTRICT,
    CONSTRAINT chk_screen_ledger_kind CHECK (kind IN ('earn','spend')),
    CONSTRAINT chk_screen_ledger_shape CHECK (
       (kind = 'earn' AND amount_minutes >= 0 AND attempt_id IS NOT NULL
         AND template_slug IS NOT NULL AND credit_day IS NOT NULL AND stars IS NOT NULL
         AND actor_account_id IS NULL AND amount_minutes = base_minutes + bonus_minutes)
       OR
       (kind = 'spend' AND amount_minutes < 0 AND attempt_id IS NULL
         AND template_slug IS NULL AND credit_day IS NULL AND stars IS NULL
         AND actor_account_id IS NOT NULL AND base_minutes = 0 AND bonus_minutes = 0)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO lp_schema_migration(version) VALUES ('003_screen_minutes');
