-- Tutor socrático por erros: estado de aprendizagem de cada erro (error_patterns) e ligação ao aluno/turma.
-- Incremental e reaproveitando tabelas existentes (nada duplicado):
--   error_patterns            + student_id, class_id, status, attempt_count, understanding, last_attempt_at, resolved_at
--   ia_fraction_conversations + concept_id (conceito em estudo), mastery_streak (avaliações "total" seguidas)
--   ia_fraction_messages      + understanding (avaliação do raciocínio do aluno nessa resposta)
-- O histórico de tentativas fica em ia_fraction_messages (+ error_recovery_attempts para o "tentar de novo" no jogo).

ALTER TABLE `error_patterns`
  ADD COLUMN `student_id`       INT(11) NULL AFTER `game_result_id`,
  ADD COLUMN `class_id`         INT(11) NULL AFTER `student_id`,
  ADD COLUMN `status`           ENUM('pendente','em_aprendizagem','superado') NOT NULL DEFAULT 'pendente' AFTER `description`,
  ADD COLUMN `attempt_count`    INT(11) NOT NULL DEFAULT 0 AFTER `status`,
  ADD COLUMN `understanding`    ENUM('insuficiente','parcial','total') NULL AFTER `attempt_count`,
  ADD COLUMN `last_attempt_at`  TIMESTAMP NULL DEFAULT NULL AFTER `understanding`,
  ADD COLUMN `resolved_at`      TIMESTAMP NULL DEFAULT NULL AFTER `last_attempt_at`,
  ADD KEY `idx_ep_student_status` (`student_id`, `status`),
  ADD KEY `idx_ep_student_concept` (`student_id`, `concept_id`),
  ADD CONSTRAINT `fk_ep_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_ep_class`   FOREIGN KEY (`class_id`)   REFERENCES `classes` (`id`) ON DELETE SET NULL;

-- Dados existentes: aluno e turma vêm da jogada que originou o erro
UPDATE `error_patterns` ep JOIN `game_results` gr ON gr.id = ep.game_result_id
   SET ep.student_id = gr.student_id, ep.class_id = gr.class_id;

-- Conceito que o aluno já domina (BKT ≥ 0,95): os erros antigos desse conceito contam como superados
UPDATE `error_patterns` ep JOIN `bkt_student_mastery` m ON m.student_id = ep.student_id AND m.concept_id = ep.concept_id
   SET ep.status = 'superado', ep.resolved_at = NOW()
 WHERE m.p_know >= 0.95;

ALTER TABLE `ia_fraction_conversations`
  ADD COLUMN `concept_id`      INT(11) NULL AFTER `game_result_id`,
  ADD COLUMN `mastery_streak`  TINYINT(4) NOT NULL DEFAULT 0 AFTER `turn_count`,
  ADD CONSTRAINT `fk_iaconv_concept` FOREIGN KEY (`concept_id`) REFERENCES `knowledge_graph_nodes` (`id`) ON DELETE SET NULL;

ALTER TABLE `ia_fraction_messages`
  ADD COLUMN `understanding` ENUM('insuficiente','parcial','total') NULL AFTER `message_type`;