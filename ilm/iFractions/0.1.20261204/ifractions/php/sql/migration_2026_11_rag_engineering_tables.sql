-- ============================================================================
-- iFrações — tabelas da engenharia de dados / RAG / avaliação (Fases 2–8 do analisafinal.md)
-- Data: 2026-11-22
-- Pré-requisito: migration_2026_11_didactic_materials_en.sql
-- ============================================================================

-- 1. Excertos: metadados ricos (ia_knowledge_chunks continua sendo a tabela de excertos)
ALTER TABLE `ia_knowledge_chunks`
  ADD COLUMN `page_to`      INT(11) NULL DEFAULT NULL COMMENT 'Última página do excerto (quando atravessa páginas)' AFTER `page_number`,
  ADD COLUMN `chunk_type`   VARCHAR(20) NOT NULL DEFAULT 'text' COMMENT 'definition, worked_example, exercise, figure, rule, text' AFTER `chunk_order`,
  ADD COLUMN `language`     VARCHAR(5) NULL DEFAULT NULL COMMENT 'Idioma do material de origem' AFTER `chunk_type`,
  ADD COLUMN `difficulty`   VARCHAR(20) NULL DEFAULT NULL COMMENT 'basic, intermediate, advanced' AFTER `language`,
  ADD COLUMN `numbers_json` TEXT NULL DEFAULT NULL COMMENT 'Frações/números que aparecem no excerto (JSON)' AFTER `difficulty`,
  ADD COLUMN `token_count`  INT(11) NOT NULL DEFAULT 0 AFTER `numbers_json`,
  ADD COLUMN `content_hash` CHAR(40) NULL DEFAULT NULL COMMENT 'sha1 do texto: reindexar só o que mudou' AFTER `token_count`,
  ADD KEY `idx_chunk_filter` (`language`, `chunk_type`),
  ADD KEY `idx_content_hash` (`content_hash`);

-- 2. Texto por página (antes do chunking)
CREATE TABLE IF NOT EXISTS `material_pages` (
  `id`                INT(11) NOT NULL AUTO_INCREMENT,
  `material_id`       INT(11) NOT NULL,
  `page_number`       INT(11) NOT NULL,
  `raw_text`          MEDIUMTEXT NULL,
  `clean_text`        MEDIUMTEXT NULL,
  `extraction_method` VARCHAR(10) NOT NULL DEFAULT 'native' COMMENT 'native | ocr',
  `ocr_confidence`    FLOAT NULL DEFAULT NULL,
  `has_figure`        TINYINT(1) NOT NULL DEFAULT 0,
  `char_count`        INT(11) NOT NULL DEFAULT 0,
  `content_hash`      CHAR(40) NULL DEFAULT NULL,
  `created_at`        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_material_page` (`material_id`, `page_number`),
  CONSTRAINT `material_pages_material_fk` FOREIGN KEY (`material_id`) REFERENCES `didactic_materials` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Vetores separados do texto (permite vários modelos de embedding)
CREATE TABLE IF NOT EXISTS `chunk_embeddings` (
  `chunk_id`   INT(11) NOT NULL,
  `model`      VARCHAR(100) NOT NULL,
  `dimensions` INT(11) NOT NULL,
  `vector`     MEDIUMTEXT NOT NULL COMMENT 'JSON normalizado (norma 1): cosseno = produto escalar',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`chunk_id`, `model`),
  CONSTRAINT `chunk_embeddings_chunk_fk` FOREIGN KEY (`chunk_id`) REFERENCES `ia_knowledge_chunks` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Material/excerto ↔ conceito do grafo
CREATE TABLE IF NOT EXISTS `material_concepts` (
  `id`          INT(11) NOT NULL AUTO_INCREMENT,
  `material_id` INT(11) NOT NULL,
  `chunk_id`    INT(11) NULL DEFAULT NULL COMMENT 'NULL = o material inteiro',
  `concept_id`  INT(11) NOT NULL,
  `weight`      FLOAT NOT NULL DEFAULT 1,
  `source`      VARCHAR(12) NOT NULL DEFAULT 'auto' COMMENT 'auto | professor',
  `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_material_chunk_concept` (`material_id`, `chunk_id`, `concept_id`),
  KEY `idx_concept` (`concept_id`),
  CONSTRAINT `material_concepts_material_fk` FOREIGN KEY (`material_id`) REFERENCES `didactic_materials` (`id`) ON DELETE CASCADE,
  CONSTRAINT `material_concepts_chunk_fk`    FOREIGN KEY (`chunk_id`)    REFERENCES `ia_knowledge_chunks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `material_concepts_concept_fk`  FOREIGN KEY (`concept_id`)  REFERENCES `knowledge_graph_nodes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Histórico de indexação por etapa
CREATE TABLE IF NOT EXISTS `indexing_jobs` (
  `id`          INT(11) NOT NULL AUTO_INCREMENT,
  `material_id` INT(11) NOT NULL,
  `stage`       VARCHAR(12) NOT NULL COMMENT 'extract | ocr | clean | chunk | embed | graph',
  `status`      VARCHAR(10) NOT NULL DEFAULT 'running' COMMENT 'running | done | error | skipped',
  `started_at`  DATETIME NOT NULL,
  `finished_at` DATETIME NULL DEFAULT NULL,
  `error`       VARCHAR(500) NULL DEFAULT NULL,
  `stats_json`  TEXT NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_material_stage` (`material_id`, `stage`),
  CONSTRAINT `indexing_jobs_material_fk` FOREIGN KEY (`material_id`) REFERENCES `didactic_materials` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Rastreabilidade das recuperações (uso interno / professor; nunca mostrado ao aluno)
CREATE TABLE IF NOT EXISTS `rag_queries` (
  `id`              INT(11) NOT NULL AUTO_INCREMENT,
  `session_id`      VARCHAR(100) NULL DEFAULT NULL,
  `student_id`      INT(11) NULL DEFAULT NULL,
  `query`           TEXT NOT NULL,
  `rewritten_query` TEXT NULL DEFAULT NULL,
  `concept_id`      INT(11) NULL DEFAULT NULL,
  `language`        VARCHAR(5) NULL DEFAULT NULL,
  `filters_json`    TEXT NULL DEFAULT NULL,
  `abstained`       TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = nada relevante nos materiais',
  `candidates`      INT(11) NOT NULL DEFAULT 0,
  `latency_ms`      INT(11) NOT NULL DEFAULT 0,
  `source`          VARCHAR(12) NOT NULL DEFAULT 'tutor' COMMENT 'tutor | eval | cli',
  `created_at`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_session` (`session_id`),
  KEY `idx_concept` (`concept_id`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rag_query_results` (
  `query_id`       INT(11) NOT NULL,
  `chunk_id`       INT(11) NOT NULL,
  `rank_position`  INT(11) NOT NULL,
  `score_bm25`     FLOAT NOT NULL DEFAULT 0,
  `score_vector`   FLOAT NOT NULL DEFAULT 0,
  `score_rerank`   FLOAT NOT NULL DEFAULT 0,
  `score_final`    FLOAT NOT NULL DEFAULT 0,
  `used_in_prompt` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`query_id`, `chunk_id`),
  KEY `idx_chunk` (`chunk_id`),
  CONSTRAINT `rag_query_results_query_fk` FOREIGN KEY (`query_id`) REFERENCES `rag_queries` (`id`) ON DELETE CASCADE,
  CONSTRAINT `rag_query_results_chunk_fk` FOREIGN KEY (`chunk_id`) REFERENCES `ia_knowledge_chunks` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Avaliação (conjunto de ouro, execuções, resultados)
CREATE TABLE IF NOT EXISTS `eval_questions` (
  `id`                 INT(11) NOT NULL AUTO_INCREMENT,
  `question`           TEXT NOT NULL,
  `equivalent_group`   VARCHAR(40) NULL DEFAULT NULL COMMENT 'Perguntas equivalentes (paráfrases) compartilham o grupo',
  `kind`               VARCHAR(12) NOT NULL DEFAULT 'answerable' COMMENT 'answerable | unanswerable',
  `expected_answer`    TEXT NULL DEFAULT NULL,
  `expected_keywords`  TEXT NULL DEFAULT NULL COMMENT 'JSON: termos/números que a resposta deve conter',
  `expected_chunk_id`  INT(11) NULL DEFAULT NULL,
  `expected_material_id` INT(11) NULL DEFAULT NULL,
  `concept_id`         INT(11) NULL DEFAULT NULL,
  `language`           VARCHAR(5) NOT NULL DEFAULT 'pt',
  `source_row_hash`    CHAR(40) NULL DEFAULT NULL COMMENT 'sha1 do excerto de origem',
  `reviewed`           TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = revisada pelo professor',
  `created_at`         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_question_hash` (`source_row_hash`, `equivalent_group`, `question`(120)),
  KEY `idx_group` (`equivalent_group`),
  KEY `idx_kind` (`kind`),
  CONSTRAINT `eval_questions_chunk_fk` FOREIGN KEY (`expected_chunk_id`) REFERENCES `ia_knowledge_chunks` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `eval_runs` (
  `id`              INT(11) NOT NULL AUTO_INCREMENT,
  `mode`            VARCHAR(10) NOT NULL DEFAULT 'retrieval' COMMENT 'retrieval | full',
  `llm_model`       VARCHAR(100) NULL DEFAULT NULL,
  `embedding_model` VARCHAR(100) NULL DEFAULT NULL,
  `prompt_version`  VARCHAR(40) NULL DEFAULT NULL,
  `config_json`     TEXT NULL DEFAULT NULL,
  `summary_json`    TEXT NULL DEFAULT NULL COMMENT 'Métricas agregadas da execução',
  `passed`          TINYINT(1) NULL DEFAULT NULL,
  `started_at`      DATETIME NOT NULL,
  `finished_at`     DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `eval_results` (
  `id`              INT(11) NOT NULL AUTO_INCREMENT,
  `run_id`          INT(11) NOT NULL,
  `question_id`     INT(11) NOT NULL,
  `rag_query_id`    INT(11) NULL DEFAULT NULL,
  `answer`          TEXT NULL DEFAULT NULL,
  `retrieved_ok`    TINYINT(1) NULL DEFAULT NULL COMMENT 'o excerto esperado voltou no top-k',
  `rank_of_expected` INT(11) NULL DEFAULT NULL,
  `accurate`        TINYINT(1) NULL DEFAULT NULL,
  `faithful`        TINYINT(1) NULL DEFAULT NULL,
  `traceable`       TINYINT(1) NULL DEFAULT NULL,
  `abstained`       TINYINT(1) NULL DEFAULT NULL,
  `abstention_ok`   TINYINT(1) NULL DEFAULT NULL,
  `math_ok`         TINYINT(1) NULL DEFAULT NULL,
  `pedagogy_score`  FLOAT NULL DEFAULT NULL,
  `source_relevance` FLOAT NULL DEFAULT NULL,
  `latency_ms`      INT(11) NOT NULL DEFAULT 0,
  `notes`           VARCHAR(500) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_run_question` (`run_id`, `question_id`),
  CONSTRAINT `eval_results_run_fk`      FOREIGN KEY (`run_id`)      REFERENCES `eval_runs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `eval_results_question_fk` FOREIGN KEY (`question_id`) REFERENCES `eval_questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `llm_judgements` (
  `id`        INT(11) NOT NULL AUTO_INCREMENT,
  `result_id` INT(11) NOT NULL,
  `criterion` VARCHAR(30) NOT NULL,
  `score`     FLOAT NOT NULL,
  `rationale` VARCHAR(500) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_result` (`result_id`),
  CONSTRAINT `llm_judgements_result_fk` FOREIGN KEY (`result_id`) REFERENCES `eval_results` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Tipos de relação adicionais no grafo (colunas já existem: relationship_type é VARCHAR)
--    Valores usados: prerequisite_of, confused_with, typical_error_of, explained_in

-- 9. Versão do prompt que gerou cada resposta (config/prompts/<versão>.php)
ALTER TABLE `tutor_events` ADD COLUMN `prompt_version` VARCHAR(30) NULL DEFAULT NULL AFTER `model`;

