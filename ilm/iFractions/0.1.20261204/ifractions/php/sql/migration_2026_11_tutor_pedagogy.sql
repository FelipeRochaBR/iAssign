-- Tutor IA: trajetória diagnóstica, rubricas, revisões espaçadas, observabilidade, memória e auditoria de segurança.
-- Idempotente: pode rodar mais de uma vez. (O TutorPedagogy_service também aplica o mesmo esquema sozinho.)

ALTER TABLE ia_fraction_conversations
    ADD COLUMN IF NOT EXISTS plan_stage    VARCHAR(20)  NOT NULL DEFAULT 'diagnostico',
    ADD COLUMN IF NOT EXISTS stage_fails   TINYINT      NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS diagnosis     VARCHAR(40)  NULL,
    ADD COLUMN IF NOT EXISTS problem_json  TEXT         NULL,
    ADD COLUMN IF NOT EXISTS problem_stage VARCHAR(20)  NULL,
    ADD COLUMN IF NOT EXISTS transfer_ok   TINYINT(1)   NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS fixed_replies TINYINT      NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS plan_reason   VARCHAR(200) NULL;

CREATE TABLE IF NOT EXISTS tutor_events (
    id               BIGINT AUTO_INCREMENT PRIMARY KEY,
    conversation_id  INT NOT NULL,
    student_id       INT NOT NULL,
    concept_id       INT NULL,
    turn_no          INT NOT NULL DEFAULT 0,
    stage            VARCHAR(20) NULL,
    cognitive_goal   VARCHAR(20) NULL,
    plan_reason      VARCHAR(200) NULL,
    hint_level       TINYINT NOT NULL DEFAULT 0,
    llm_level        ENUM('insuficiente','parcial','total') NULL,
    rubric_level     ENUM('insuficiente','parcial','total') NULL,
    final_level      ENUM('insuficiente','parcial','total') NULL,
    disagree         TINYINT(1) NOT NULL DEFAULT 0,
    numeric_ok       TINYINT(1) NULL,
    behavior         VARCHAR(30) NULL,
    safety           VARCHAR(120) NULL,
    rag_confidence   DECIMAL(4,2) NULL,
    model            VARCHAR(80) NULL,
    provider_local   TINYINT(1) NOT NULL DEFAULT 1,
    latency_ms       INT NULL,
    voice            TINYINT(1) NOT NULL DEFAULT 0,
    overcome         TINYINT(1) NOT NULL DEFAULT 0,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_student (student_id, created_at),
    KEY idx_concept (concept_id, created_at),
    KEY idx_conv (conversation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tutor_review_schedule (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    student_id  INT NOT NULL,
    concept_id  INT NOT NULL,
    step_no     TINYINT NOT NULL DEFAULT 0,
    due_at      DATETIME NOT NULL,
    status      ENUM('pendente','aprovada','falhou','cancelada') NOT NULL DEFAULT 'pendente',
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    done_at     DATETIME NULL,
    KEY idx_due (student_id, status, due_at),
    KEY idx_concept (student_id, concept_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tutor_student_memory (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    student_id  INT NOT NULL,
    mkey        VARCHAR(40) NOT NULL,
    mvalue      TEXT NOT NULL,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_student_key (student_id, mkey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS security_audit_log (
    id          BIGINT AUTO_INCREMENT PRIMARY KEY,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    user_id     INT NULL,
    role        VARCHAR(30) NULL,
    ip          VARCHAR(45) NULL,
    event       VARCHAR(60) NOT NULL,
    severity    ENUM('info','warning','high','critical') NOT NULL DEFAULT 'info',
    route       VARCHAR(160) NULL,
    detail      TEXT NULL,
    user_agent  VARCHAR(200) NULL,
    KEY idx_event (event, created_at),
    KEY idx_user (user_id, created_at),
    KEY idx_sev (severity, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
