-- Segurança: MFA (TOTP), limitador de requisições e tentativas de login. Idempotente.

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS mfa_secret_enc    TEXT         NULL,
    ADD COLUMN IF NOT EXISTS mfa_enabled       TINYINT(1)   NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS mfa_recovery_hash TEXT         NULL,
    ADD COLUMN IF NOT EXISTS mfa_last_step     BIGINT       NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS mfa_enrolled_at   DATETIME     NULL,
    ADD COLUMN IF NOT EXISTS password_changed_at DATETIME   NULL;

CREATE TABLE IF NOT EXISTS security_rate_limits (
    rkey  VARCHAR(120) NOT NULL PRIMARY KEY,
    win   BIGINT NOT NULL,
    hits  INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
