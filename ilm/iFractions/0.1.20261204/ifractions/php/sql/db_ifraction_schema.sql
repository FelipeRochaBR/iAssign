-- ============================================================
-- iFractions — schema consolidado do banco db_ifraction
-- LInE - Free Education, Private Data
--
-- Ficheiro único que substitui os 10 ficheiros anteriores em php/sql/
-- (BD_Ifraction.sql + 9 migrations incrementais). Rodado do zero contra
-- um banco vazio, produz exatamente o schema final de hoje — já com todas
-- as colunas/índices/FKs de cada migração aplicados direto nas 22 tabelas,
-- sem precisar rodar migração por migração.
--
-- AVISO: usa DROP TABLE IF EXISTS + CREATE TABLE (instalação limpa).
-- NÃO rode este ficheiro contra um banco de produção já populado — isso
-- apaga todos os dados existentes. Para produção, aplique apenas migrações
-- incrementais novas a partir daqui em diante.
--
-- De propósito, este ficheiro NÃO contém CREATE DATABASE nem USE — quem
-- rodar escolhe o banco de destino explicitamente na linha de comando,
-- nunca por um default embutido no script:
--   mysql -u root NOME_DO_BANCO < db_ifraction_schema.sql
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================
-- TABLE: users
-- ============================================================
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(255) NOT NULL UNIQUE,
  `username` VARCHAR(100) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(255) NOT NULL,
  `role` ENUM('super_admin', 'admin', 'professor', 'student') NOT NULL DEFAULT 'student',
  `is_active` TINYINT(1) DEFAULT 1,
  `failed_login_attempts` INT(11) NOT NULL DEFAULT 0,
  `locked_until` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_email` (`email`),
  KEY `idx_username` (`username`),
  KEY `idx_role` (`role`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: classes
-- ============================================================
DROP TABLE IF EXISTS `classes`;
CREATE TABLE `classes` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `professor_id` INT(11) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `description` TEXT,
  `school_year` VARCHAR(4),
  `semester` INT(1),
  `is_active` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `grade_level` VARCHAR(20) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`professor_id`) REFERENCES `users`(`id`) ON DELETE RESTRICT,
  KEY `idx_professor` (`professor_id`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: enrollments
-- ============================================================
DROP TABLE IF EXISTS `enrollments`;
CREATE TABLE `enrollments` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `class_id` INT(11) NOT NULL,
  `student_id` INT(11) NOT NULL,
  `enrollment_date` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `is_active` TINYINT(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_enrollment` (`class_id`, `student_id`),
  FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  KEY `idx_student` (`student_id`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: game_results
-- ============================================================
DROP TABLE IF EXISTS `game_results`;
CREATE TABLE `game_results` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `student_id` INT(11) NOT NULL,
  `class_id` INT(11),
  `game_name` VARCHAR(50) NOT NULL,
  `game_mode` VARCHAR(20),
  `game_difficulty` INT(1),
  `operator` VARCHAR(10),
  `result` ENUM('hit', 'error', 'timeout') NOT NULL,
  `time_spent` INT(11),
  `details` VARCHAR(500),
  `language` VARCHAR(10),
  `host_ip` VARCHAR(45),
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`) ON DELETE SET NULL,
  KEY `idx_student_created` (`student_id`, `created_at`),
  KEY `idx_game` (`game_name`),
  KEY `idx_result` (`result`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: knowledge_graph_nodes
-- ============================================================
DROP TABLE IF EXISTS `knowledge_graph_nodes`;
CREATE TABLE `knowledge_graph_nodes` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `label` VARCHAR(255) NOT NULL,
  `description` TEXT,
  `concept_type` VARCHAR(50),
  `level` INT(1),
  `is_active` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_label` (`label`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: knowledge_graph_edges
-- ============================================================
DROP TABLE IF EXISTS `knowledge_graph_edges`;
CREATE TABLE `knowledge_graph_edges` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `source_node_id` INT(11) NOT NULL,
  `target_node_id` INT(11) NOT NULL,
  `relationship_type` VARCHAR(100),
  `weight` FLOAT DEFAULT 1.0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_edge` (`source_node_id`, `target_node_id`),
  FOREIGN KEY (`source_node_id`) REFERENCES `knowledge_graph_nodes`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`target_node_id`) REFERENCES `knowledge_graph_nodes`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: error_patterns
-- ============================================================
DROP TABLE IF EXISTS `error_patterns`;
CREATE TABLE `error_patterns` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `game_result_id` INT(11) NOT NULL,
  `concept_id` INT(11),
  `error_type` VARCHAR(100),
  `error_category` ENUM('conceptual', 'procedural', 'careless') DEFAULT 'procedural',
  `classified_by` ENUM('rule', 'llm') NOT NULL DEFAULT 'rule',
  `llm_confidence` FLOAT NULL,
  `description` TEXT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`game_result_id`) REFERENCES `game_results`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`concept_id`) REFERENCES `knowledge_graph_nodes`(`id`) ON DELETE SET NULL,
  KEY `idx_concept` (`concept_id`),
  KEY `idx_error_category` (`error_category`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: ia_fraction_conversations
-- ============================================================
DROP TABLE IF EXISTS `ia_fraction_conversations`;
CREATE TABLE `ia_fraction_conversations` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `student_id` INT(11) NOT NULL,
  `game_result_id` INT(11),
  `session_id` VARCHAR(100),
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `hint_level` TINYINT NOT NULL DEFAULT 0,
  `turn_count` INT NOT NULL DEFAULT 0,
  `participant_role` ENUM('student', 'professor') NOT NULL DEFAULT 'student',
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_session_id` (`session_id`),
  FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`game_result_id`) REFERENCES `game_results`(`id`) ON DELETE SET NULL,
  KEY `idx_student` (`student_id`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: ia_fraction_messages
-- ============================================================
DROP TABLE IF EXISTS `ia_fraction_messages`;
CREATE TABLE `ia_fraction_messages` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `conversation_id` INT(11) NOT NULL,
  `sender_role` ENUM('student', 'professor', 'ia') NOT NULL DEFAULT 'student',
  `message` TEXT NOT NULL,
  `message_type` ENUM('question', 'hint', 'guidance', 'explanation', 'step') DEFAULT 'question',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`conversation_id`) REFERENCES `ia_fraction_conversations`(`id`) ON DELETE CASCADE,
  KEY `idx_conversation` (`conversation_id`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: error_recovery_attempts
-- Fecha o ciclo do chatbot socrático de recuperação de erros: quando a
-- conversa avança o suficiente (TutorIa_service::chat()), cria uma linha
-- 'pending'; quando o aluno joga de novo o mesmo jogo/operador
-- (GameResult_service::save() / Save.php), a linha é resolvida para
-- 'recovered' ou 'not_recovered' conforme o resultado da nova tentativa.
-- ============================================================
DROP TABLE IF EXISTS `error_recovery_attempts`;
CREATE TABLE `error_recovery_attempts` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `error_pattern_id` INT(11) NOT NULL,
  `conversation_id` INT(11) NOT NULL,
  `retry_game_result_id` INT(11) NULL,
  `status` ENUM('pending', 'recovered', 'not_recovered') NOT NULL DEFAULT 'pending',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `resolved_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  KEY `idx_error_pattern` (`error_pattern_id`),
  KEY `idx_conversation` (`conversation_id`),
  KEY `idx_status` (`status`),
  FOREIGN KEY (`error_pattern_id`) REFERENCES `error_patterns`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`conversation_id`) REFERENCES `ia_fraction_conversations`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`retry_game_result_id`) REFERENCES `game_results`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: bayesian_network
-- Probabilidade condicional de erro conjunto entre pares de conceitos,
-- calculada em lote sobre o histórico da turma (diferente do BKT abaixo,
-- que é o domínio de UM aluno em UMA habilidade, atualizado por resposta).
-- ============================================================
DROP TABLE IF EXISTS `bayesian_network`;
CREATE TABLE `bayesian_network` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `class_id` INT(11) NOT NULL,
  `concept_id` INT(11) NOT NULL,
  `dependency_concept_id` INT(11),
  `conditional_probability` FLOAT,
  `sample_size` INT(11) DEFAULT 0,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_dependency` (`class_id`, `concept_id`, `dependency_concept_id`),
  FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`concept_id`) REFERENCES `knowledge_graph_nodes`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`dependency_concept_id`) REFERENCES `knowledge_graph_nodes`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: user_sessions
-- Sessão do fluxo de login clássico (cookie/sessão CI3, Auth.php).
-- session_token é gravado com hash('sha256', ...), nunca em texto puro.
-- ============================================================
DROP TABLE IF EXISTS `user_sessions`;
CREATE TABLE `user_sessions` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) NOT NULL,
  `session_token` VARCHAR(255) NOT NULL UNIQUE,
  `ip_address` VARCHAR(45),
  `user_agent` VARCHAR(500),
  `login_time` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `last_activity` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `logout_time` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  KEY `idx_token` (`session_token`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: padroes_erro
-- Log bruto gravado a cada erro/timeout de jogo (Save.php /
-- GameResult_service::save()). Write-only: nenhuma tela lê este log hoje
-- (a UI de análise de erros usa error_patterns); mantido porque a escrita
-- continua ativa em produção.
-- ============================================================
DROP TABLE IF EXISTS `padroes_erro`;
CREATE TABLE `padroes_erro` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `student_id` INT(11) NULL,
  `game_name` VARCHAR(50) NULL,
  `etapa` VARCHAR(100) NULL,
  `tipo_erro` VARCHAR(100) NULL,
  `mensagem` TEXT NULL,
  `detalhes` TEXT NULL,
  `origem` VARCHAR(100) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  KEY `idx_student` (`student_id`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: imports_log
-- ============================================================
DROP TABLE IF EXISTS `imports_log`;
CREATE TABLE `imports_log` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `professor_id` INT(11) NOT NULL,
  `class_id` INT(11) NOT NULL,
  `import_type` ENUM('csv', 'excel', 'manual') NOT NULL,
  `file_name` VARCHAR(255),
  `total_records` INT(11),
  `successful_imports` INT(11),
  `failed_imports` INT(11),
  `errors` TEXT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`professor_id`) REFERENCES `users`(`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: ia_knowledge_chunks
-- Base de conhecimento para RAG (embeddings via qwen3-embedding:4b),
-- consultada a cada mensagem do Tutor IA (python/rag.py). População dos
-- embeddings é manual/offline via python/ingest_knowledge.py.
-- ============================================================
DROP TABLE IF EXISTS `ia_knowledge_chunks`;
CREATE TABLE `ia_knowledge_chunks` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `source_key` VARCHAR(150) NOT NULL,
  `concept_id` INT(11) DEFAULT NULL,
  `game_name` VARCHAR(50) DEFAULT NULL,
  `text` TEXT NOT NULL,
  `embedding` JSON DEFAULT NULL,
  `embedding_model` VARCHAR(100) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_source_key` (`source_key`),
  KEY `idx_concept` (`concept_id`),
  CONSTRAINT `ia_knowledge_chunks_ibfk_1` FOREIGN KEY (`concept_id`) REFERENCES `knowledge_graph_nodes`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fraction_materials
-- Materiais didáticos (livros, manuais, vídeos, imagens, artigos,
-- atividades) em pt/en/fr/es/it, cadastrados pelo professor para a sua
-- disciplina (classes). FractionRag_service recupera só materiais das
-- disciplinas do aluno e cruza com o conhecimento dele (BKT/erros) na busca.
-- ============================================================
DROP TABLE IF EXISTS `fraction_materials`;
CREATE TABLE `fraction_materials` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `class_id` INT(11) NOT NULL COMMENT 'Disciplina (classes) a que o material pertence',
  `professor_id` INT(11) NOT NULL COMMENT 'Professor que cadastrou',
  `title` VARCHAR(255) NOT NULL,
  `material_type` ENUM('book', 'manual', 'video', 'image', 'article', 'activity', 'other') NOT NULL,
  `language` ENUM('pt', 'en', 'fr', 'es', 'it') NOT NULL DEFAULT 'pt',
  `concept_id` INT(11) DEFAULT NULL COMMENT 'Tema do material (conceito do grafo), opcional',
  `author` VARCHAR(255) DEFAULT NULL,
  `description` TEXT COMMENT 'Resumo curto do material',
  `content` MEDIUMTEXT NOT NULL COMMENT 'Texto usado pelo RAG: excerto, transcrição do vídeo, descrição da imagem…',
  `keywords` VARCHAR(500) DEFAULT NULL,
  `url` VARCHAR(500) DEFAULT NULL COMMENT 'Link externo (vídeo, livro online…)',
  `file_path` VARCHAR(500) DEFAULT NULL COMMENT 'Arquivo enviado (uploads/materials/…)',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_class` (`class_id`),
  KEY `idx_concept` (`concept_id`),
  KEY `idx_language` (`language`),
  FULLTEXT KEY `ft_material` (`title`, `description`, `content`, `keywords`),
  CONSTRAINT `fraction_materials_class_fk` FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fraction_materials_professor_fk` FOREIGN KEY (`professor_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fraction_materials_concept_fk` FOREIGN KEY (`concept_id`) REFERENCES `knowledge_graph_nodes`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: api_request_logs
-- Log de requisições da API REST (api/v1/*) — gravado pelo API_Controller
-- em toda chamada: quem, o quê, quando, status e duração.
-- ============================================================
DROP TABLE IF EXISTS `api_request_logs`;
CREATE TABLE `api_request_logs` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) NULL,
  `role` VARCHAR(20) NULL,
  `method` VARCHAR(10) NOT NULL,
  `endpoint` VARCHAR(255) NOT NULL,
  `http_status` SMALLINT NOT NULL,
  `success` TINYINT(1) NOT NULL,
  `error_code` VARCHAR(50) NULL,
  `duration_ms` INT(11) NOT NULL,
  `ip_address` VARCHAR(45) NULL,
  `client` VARCHAR(30) NULL COMMENT 'web | mobile | moodle | unknown, do header X-Client-Type',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_created` (`created_at`),
  KEY `idx_endpoint` (`endpoint`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: api_refresh_tokens
-- Refresh tokens da API REST (api/v1/auth/*). O access token JWT é
-- stateless (não gravado aqui); só o refresh token é rastreado, para
-- permitir revogação em /auth/logout e rotação em /auth/refresh.
-- ============================================================
DROP TABLE IF EXISTS `api_refresh_tokens`;
CREATE TABLE `api_refresh_tokens` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) NOT NULL,
  `token_hash` CHAR(64) NOT NULL COMMENT 'sha256 do refresh token (nunca guardamos o token em texto puro)',
  `client` VARCHAR(30) NULL COMMENT 'web | mobile | moodle',
  `issued_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  `revoked_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_token_hash` (`token_hash`),
  KEY `idx_user` (`user_id`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: bkt_skill_params
-- Bayesian Knowledge Tracing — os 4 parâmetros fundamentais do BKT, por
-- habilidade (concept_id). Diferente de `bayesian_network` acima: aqui é
-- o domínio (P(L)) de UM aluno em UMA habilidade, atualizado a cada
-- resposta via Teorema de Bayes.
-- ============================================================
DROP TABLE IF EXISTS `bkt_skill_params`;
CREATE TABLE `bkt_skill_params` (
  `concept_id` INT(11) NOT NULL,
  `p_l0` FLOAT NOT NULL COMMENT 'Probabilidade inicial de já dominar a habilidade',
  `p_t`  FLOAT NOT NULL COMMENT 'Probabilidade de aprender a habilidade após uma tentativa',
  `p_g`  FLOAT NOT NULL COMMENT 'Probabilidade de acertar por adivinhação sem dominar',
  `p_s`  FLOAT NOT NULL COMMENT 'Probabilidade de errar apesar de dominar (slip)',
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`concept_id`),
  FOREIGN KEY (`concept_id`) REFERENCES `knowledge_graph_nodes`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: bkt_student_mastery
-- P(Ln) atual por aluno por habilidade — o estado "vivo" do BKT.
-- ============================================================
DROP TABLE IF EXISTS `bkt_student_mastery`;
CREATE TABLE `bkt_student_mastery` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `student_id` INT(11) NOT NULL,
  `concept_id` INT(11) NOT NULL,
  `p_know` FLOAT NOT NULL,
  `opportunities` INT(11) NOT NULL DEFAULT 0,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_student_concept` (`student_id`, `concept_id`),
  FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`concept_id`) REFERENCES `knowledge_graph_nodes`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: bkt_mastery_history
-- Log append-only de cada atualização de mastery — usado para a "evolução
-- do desempenho" (gráfico de linha em Diagnóstico IA).
-- ============================================================
DROP TABLE IF EXISTS `bkt_mastery_history`;
CREATE TABLE `bkt_mastery_history` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `student_id` INT(11) NOT NULL,
  `concept_id` INT(11) NOT NULL,
  `game_result_id` INT(11),
  `p_know_before` FLOAT NOT NULL,
  `p_know_after` FLOAT NOT NULL,
  `result` ENUM('hit', 'error', 'timeout') NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_student_concept_time` (`student_id`, `concept_id`, `created_at`),
  FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`concept_id`) REFERENCES `knowledge_graph_nodes`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`game_result_id`) REFERENCES `game_results`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: llm_diagnostics
-- Cache dos diagnósticos/recomendações gerados por LLM (sob demanda).
-- `kind` distingue a síntese de padrões (/analyze-patterns, só texto) do
-- diagnóstico completo (/generate-diagnostic, diagnosis + recommendations)
-- — o mesmo escopo pode ter as duas, cacheadas separadamente.
-- ============================================================
DROP TABLE IF EXISTS `llm_diagnostics`;
CREATE TABLE `llm_diagnostics` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `scope_type` ENUM('student', 'class', 'system') NOT NULL,
  `scope_id` INT(11) NULL COMMENT 'student_id ou class_id; NULL quando scope_type=system',
  `kind` ENUM('patterns', 'diagnostic') NOT NULL DEFAULT 'diagnostic',
  `diagnosis` TEXT,
  `recommendations` TEXT,
  `model_used` VARCHAR(50),
  `raw_context` JSON,
  `generated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_scope` (`scope_type`, `scope_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: llm_graph_suggestions
-- Relações de grafo sugeridas pelo LLM — NUNCA aplicadas automaticamente,
-- só viram aresta real em knowledge_graph_edges após aprovação de um admin.
-- ============================================================
DROP TABLE IF EXISTS `llm_graph_suggestions`;
CREATE TABLE `llm_graph_suggestions` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `source_concept_id` INT(11) NOT NULL,
  `target_concept_id` INT(11) NOT NULL,
  `relationship_type` VARCHAR(100),
  `rationale` TEXT,
  `confidence` FLOAT,
  `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  `suggested_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `reviewed_by` INT(11) NULL,
  `reviewed_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`),
  FOREIGN KEY (`source_concept_id`) REFERENCES `knowledge_graph_nodes`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`target_concept_id`) REFERENCES `knowledge_graph_nodes`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`reviewed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- SEED DATA
-- ============================================================

-- Taxonomia de conceitos do grafo de conhecimento (15 nós)
INSERT IGNORE INTO `knowledge_graph_nodes`
  (`id`, `label`, `description`, `concept_type`, `level`, `is_active`)
VALUES
  (1,  'Conceito de Fração',       'Uma fração representa uma parte de um inteiro.',                       'básico',        1, 1),
  (2,  'Numerador',                'O número de cima: indica quantas partes foram tomadas.',                        'básico',        1, 1),
  (3,  'Denominador',              'O número de baixo: em quantas partes iguais dividimos.',         'básico',        1, 1),
  (4,  'Frações Unitárias',        'Frações com numerador igual a 1 (ex.: 1/2, 1/3, 1/4).',          'básico',        2, 1),
  (5,  'Frações Próprias',         'Frações em que o numerador é menor que o denominador.',          'básico',        2, 1),
  (6,  'Adição de Frações',        'Como somar frações com mesmo ou diferentes denominadores.',      'intermediário', 3, 1),
  (7,  'Subtração de Frações',     'Como subtrair frações com mesmo ou diferentes denominadores.',   'intermediário', 3, 1),
  (8,  'Equivalência de Frações',  'Frações que representam o mesmo valor (ex.: 1/2 = 2/4).',        'intermediário', 3, 1),
  (9,  'Comparação de Frações',    'Descobrir qual fração é maior usando o denominador comum.',                 'intermediário', 3, 1),
  (10, 'MMC e Denominador Comum',  'Usar o Mínimo Múltiplo Comum (MMC) para somar frações com denominadores diferentes.',          'intermediário', 4, 1),
  (11, 'Frações no Plano',         'Representar frações na reta numérica e no plano.',              'intermediário', 4, 1),
  (12, 'Frações Mistas',           'Combinação de um número inteiro com uma fração (ex.: 1 1/2, lido «um inteiro e um meio»).',        'avançado',      5, 1),
  (13, 'Multiplicação de Frações', 'Multiplicar numerador por numerador e denominador por denominador.',              'avançado',      5, 1),
  (14, 'Divisão de Frações',       'Dividir frações multiplicando pela fração inversa.',                      'avançado',      5, 1),
  (15, 'Frações e Porcentagem',    'Relação entre fração, decimal e porcentagem.',                  'avançado',      6, 1);

-- Grafo de pré-requisitos entre conceitos (19 arestas)
INSERT IGNORE INTO `knowledge_graph_edges`
  (`source_node_id`, `target_node_id`, `relationship_type`, `weight`)
VALUES
  (1,  2,  'pré-requisito', 1.0),
  (1,  3,  'pré-requisito', 1.0),
  (2,  4,  'permite',       0.9),
  (3,  4,  'permite',       0.9),
  (4,  5,  'subtipo',       0.8),
  (5,  6,  'permite',       0.85),
  (5,  7,  'permite',       0.85),
  (5,  8,  'permite',       0.9),
  (5,  9,  'permite',       0.8),
  (8,  9,  'suporta',       0.75),
  (9,  10, 'leva-a',        0.7),
  (10, 6,  'necessário-para', 0.95),
  (10, 7,  'necessário-para', 0.95),
  (6,  12, 'permite',       0.8),
  (7,  12, 'permite',       0.75),
  (5,  11, 'permite',       0.7),
  (6,  13, 'pré-requisito', 0.7),
  (13, 14, 'pré-requisito', 0.85),
  (8,  15, 'relaciona',     0.65),
  (9,  15, 'relaciona',     0.6);

-- Parâmetros BKT: defaults de literatura (Corbett & Anderson 1994), variando
-- por nível de dificuldade do conceito — não calibrado por dados históricos
-- (volume de game_results atual é pequeno demais para um ajuste confiável).
INSERT INTO `bkt_skill_params` (`concept_id`, `p_l0`, `p_t`, `p_g`, `p_s`)
SELECT
  `id`,
  CASE WHEN `level` <= 2 THEN 0.50 WHEN `level` <= 4 THEN 0.35 ELSE 0.25 END,
  CASE WHEN `level` <= 2 THEN 0.25 WHEN `level` <= 4 THEN 0.20 ELSE 0.15 END,
  CASE WHEN `level` <= 2 THEN 0.30 WHEN `level` <= 4 THEN 0.25 ELSE 0.20 END,
  CASE WHEN `level` <= 2 THEN 0.10 WHEN `level` <= 4 THEN 0.12 ELSE 0.15 END
FROM `knowledge_graph_nodes`
WHERE `is_active` = 1;
