-- ============================================================================
-- iFrações — Exercícios adaptativos no jogo (Trilha adaptativa → index.html)
-- Data: 2026-11-17
--
-- Cada linha é um exercício do PRÓPRIO JOGO recomendado ao estudante pelo
-- Graph KT (GraphKt_service::generate_game_exercises): jogo + modo + operação +
-- nível. Aparece no index.html em "Exercícios para você resolver". Quando o
-- estudante acerta uma jogada com a mesma configuração (Save.php /
-- GameResult_service), o exercício é marcado como concluído; erros só
-- incrementam as tentativas.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `adaptive_exercises` (
  `id`               INT(11)      NOT NULL AUTO_INCREMENT,
  `student_id`       INT(11)      NOT NULL,
  `concept_id`       INT(11)      NULL,
  `game_name`        VARCHAR(50)  NOT NULL                COMMENT 'game_name registrado em index.html',
  `game_mode`        VARCHAR(5)   NOT NULL DEFAULT 'a',
  `game_operation`   VARCHAR(10)  NOT NULL                COMMENT 'operação escolhida no menu do jogo',
  `result_operator`  VARCHAR(10)  NOT NULL                COMMENT 'operador gravado em game_results',
  `difficulty`       TINYINT(1)   NOT NULL DEFAULT 1,
  `tipo`             ENUM('reforco','desafio','confirmacao','progresso') NOT NULL DEFAULT 'progresso',
  `motivo`           VARCHAR(300) NULL,
  `status`           ENUM('pendente','concluido','dispensado') NOT NULL DEFAULT 'pendente',
  `tentativas`       INT(11)      NOT NULL DEFAULT 0,
  `game_result_id`   INT(11)      NULL                    COMMENT 'jogada que concluiu o exercício',
  `created_at`       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at`     TIMESTAMP    NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_student_status` (`student_id`, `status`),
  CONSTRAINT `fk_adaptive_ex_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_adaptive_ex_concept` FOREIGN KEY (`concept_id`) REFERENCES `knowledge_graph_nodes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_adaptive_ex_result`  FOREIGN KEY (`game_result_id`) REFERENCES `game_results` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
