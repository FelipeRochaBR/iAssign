-- Exercícios adaptativos: origem (Trilha × professor) e pedidos do aluno para continuar a praticar.
-- Regras do botão "Gerar novos exercícios" (index.html) — ver GraphKt_service::generate_button_state.
ALTER TABLE `adaptive_exercises`
  ADD COLUMN `origem` ENUM('trilha','professor') NOT NULL DEFAULT 'trilha' AFTER `tipo`;

CREATE TABLE IF NOT EXISTS `adaptive_exercise_requests` (
  `id`          INT(11)    NOT NULL AUTO_INCREMENT,
  `student_id`  INT(11)    NOT NULL,
  `tipo`        ENUM('mais','avancado') NOT NULL DEFAULT 'mais' COMMENT 'mais = continuar a praticar; avancado = nível mais difícil',
  `created_at`  TIMESTAMP  NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `atendido_at` TIMESTAMP  NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_req_student` (`student_id`, `atendido_at`),
  CONSTRAINT `fk_ex_req_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE adaptive_exercises MODIFY COLUMN tipo ENUM('reforco','desafio','confirmacao','progresso','avanco') NOT NULL DEFAULT 'progresso';
