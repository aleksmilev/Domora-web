CREATE TABLE admin_users (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email               VARCHAR(180) NOT NULL,
  name                VARCHAR(100) NOT NULL,
  password_hash       VARCHAR(255) NOT NULL,
  password_changed_at DATETIME NOT NULL,
  totp_secret_enc     VARBINARY(128) NULL,
  totp_enabled_at     DATETIME NULL,
  totp_last_step      BIGINT NULL,
  recovery_codes      LONGTEXT NULL CHECK (recovery_codes IS NULL OR JSON_VALID(recovery_codes)),
  is_active           TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at       DATETIME NULL,
  last_login_ip       VARBINARY(16) NULL,
  created_at          DATETIME NOT NULL,
  updated_at          DATETIME NOT NULL,
  UNIQUE KEY uq_admin_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
-- statement
CREATE TABLE login_attempts (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email       VARCHAR(180) NOT NULL,
  ip          VARBINARY(16) NOT NULL,
  stage       ENUM('password','totp') NOT NULL,
  success     TINYINT(1) NOT NULL,
  created_at  DATETIME NOT NULL,
  KEY ix_la_ip (ip, created_at),
  KEY ix_la_email (email, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
-- statement
CREATE TABLE audit_log (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_user_id  INT UNSIGNED NULL,
  action         VARCHAR(40) NOT NULL,
  entity         VARCHAR(40) NOT NULL,
  entity_id      INT UNSIGNED NULL,
  summary        VARCHAR(250) NOT NULL,
  ip             VARBINARY(16) NULL,
  created_at     DATETIME NOT NULL,
  KEY ix_audit_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
