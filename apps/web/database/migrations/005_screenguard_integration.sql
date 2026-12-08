-- Apply once after 004, using DBA after backup. DDL auto commits.
CREATE TABLE lp_sg_controller (
 family_id BIGINT UNSIGNED PRIMARY KEY,
 enabled TINYINT NOT NULL DEFAULT 0,
 token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE,
 last_seen DATETIME NULL,
 FOREIGN KEY (family_id) REFERENCES lp_family(id)
) ENGINE=InnoDB;
CREATE TABLE lp_sg_profile (
 learner_id BIGINT UNSIGNED PRIMARY KEY,
 family_id BIGINT UNSIGNED NOT NULL,
 profile_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 daily_cap INT UNSIGNED NOT NULL DEFAULT 0,
 UNIQUE KEY (family_id,profile_id),
 FOREIGN KEY (family_id,learner_id) REFERENCES lp_family_learner(family_id,learner_id)
) ENGINE=InnoDB;
CREATE TABLE lp_sg_transfer (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 family_id BIGINT UNSIGNED NOT NULL,
 learner_id BIGINT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 profile_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 target_date DATE NOT NULL,
 minutes INT UNSIGNED NOT NULL,
 state ENUM('pending','dispatched','confirmed','cancelled','uncertain') NOT NULL,
 remote_id VARCHAR(36) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY (learner_id,state,target_date),
 KEY (family_id,state),
 FOREIGN KEY (family_id,learner_id) REFERENCES lp_family_learner(family_id,learner_id),
 FOREIGN KEY (actor_id) REFERENCES lp_account(id),
 CHECK (minutes BETWEEN 1 AND 1440)
) ENGINE=InnoDB;
INSERT INTO lp_schema_migration(version) VALUES ('005_screenguard_integration');
