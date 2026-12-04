-- ============================================================
-- iFrações — Materiais didáticos de frações por disciplina (RAG)
--
--   mysql -u root db_ifraction < php/sql/fraction_materials.sql
--
-- O professor cadastra os materiais da sua disciplina (classes) no
-- dashboard do professor (professor/materials). A tabela guarda só os
-- atributos do material; o conhecimento do aluno (BKT, erros) é cruzado
-- na hora da busca por FractionRag_service, que só recupera materiais
-- das disciplinas em que o aluno está matriculado.
--
-- AVISO: recria a tabela (DROP + CREATE).
-- ============================================================

SET NAMES utf8mb4;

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
