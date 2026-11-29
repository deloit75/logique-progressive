-- Version 002 : foyers familiaux et invitations de responsables.
-- A appliquer UNE SEULE FOIS avec un compte DBA, APRES sauvegarde et preflight.
-- MariaDB DDL auto-commit : ne pas relancer si une etape echoue.
-- La table d'origine lp_guardian_learner est conservee, aucune suppression.

CREATE TABLE lp_family (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_by_account_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    UNIQUE KEY uniq_family_initial_owner (created_by_account_id),
    CONSTRAINT fk_family_creator FOREIGN KEY (created_by_account_id)
        REFERENCES lp_account (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lp_family_member (
    family_id BIGINT UNSIGNED NOT NULL,
    account_id BIGINT UNSIGNED NOT NULL,
    joined_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (family_id, account_id),
    UNIQUE KEY uniq_family_member_account (account_id),
    CONSTRAINT fk_family_member_family FOREIGN KEY (family_id)
        REFERENCES lp_family (id) ON DELETE RESTRICT,
    CONSTRAINT fk_family_member_account FOREIGN KEY (account_id)
        REFERENCES lp_account (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lp_family_learner (
    family_id BIGINT UNSIGNED NOT NULL,
    learner_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (family_id, learner_id),
    UNIQUE KEY uniq_family_learner (learner_id),
    CONSTRAINT fk_family_learner_family FOREIGN KEY (family_id)
        REFERENCES lp_family (id) ON DELETE RESTRICT,
    CONSTRAINT fk_family_learner_learner FOREIGN KEY (learner_id)
        REFERENCES lp_learner (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lp_guardian_invitation (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    inviter_account_id BIGINT UNSIGNED NOT NULL,
    inviter_family_id BIGINT UNSIGNED NOT NULL,
    invitee_email VARCHAR(190) NOT NULL,
    join_mode VARCHAR(20) NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    candidate_account_id BIGINT UNSIGNED NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    expires_at DATETIME(6) NOT NULL,
    registered_at DATETIME(6) NULL,
    approved_at DATETIME(6) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_invitation_token (token_hash),
    UNIQUE KEY uniq_invitation_candidate (candidate_account_id),
    KEY idx_invitation_inviter_status (inviter_account_id, status),
    KEY idx_invitation_expiration (expires_at),
    CONSTRAINT fk_invite_inviter FOREIGN KEY (inviter_account_id)
        REFERENCES lp_account (id) ON DELETE RESTRICT,
    CONSTRAINT fk_invite_family FOREIGN KEY (inviter_family_id)
        REFERENCES lp_family (id) ON DELETE RESTRICT,
    CONSTRAINT fk_invite_candidate FOREIGN KEY (candidate_account_id)
        REFERENCES lp_account (id) ON DELETE RESTRICT,
    CONSTRAINT chk_invite_mode CHECK (join_mode IN ('shared', 'separate')),
    CONSTRAINT chk_invite_state CHECK (status IN ('pending', 'registered', 'approved', 'revoked'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un foyer par compte parent existant. Ne pas fusionner automatiquement
-- deux foyers a partir de liens parent/enfant potentiellement ambigus.
INSERT INTO lp_family (created_by_account_id)
SELECT id FROM lp_account WHERE role = 'guardian';

INSERT INTO lp_family_member (family_id, account_id)
SELECT f.id, f.created_by_account_id FROM lp_family f;

INSERT INTO lp_family_learner (family_id, learner_id)
SELECT fm.family_id, gl.learner_id
FROM lp_guardian_learner gl
JOIN lp_family_member fm ON fm.account_id = gl.guardian_account_id;

INSERT INTO lp_schema_migration (version) VALUES ('002_families_invitations');
