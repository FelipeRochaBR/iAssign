-- ============================================================
-- Migração: cria `error_recovery_attempts` se ainda não existir.
--
-- Sem esta tabela o Tutor IA falhava na 3ª mensagem de uma conversa sobre um
-- exercício com erro registrado: TutorIa_service::chat() consulta
-- error_recovery_attempts, o banco devolvia erro e o CodeIgniter respondia com
-- uma página HTML (500). O navegador mostrava:
--   "Erro de rede: Unexpected token '<', "<!DOCTYPE "... is not valid JSON"
--
-- Mesma definição de db_ifraction_schema.sql, mas SEM DROP TABLE: pode ser
-- executada em um banco que já tem dados.
-- ============================================================
CREATE TABLE IF NOT EXISTS `error_recovery_attempts` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
