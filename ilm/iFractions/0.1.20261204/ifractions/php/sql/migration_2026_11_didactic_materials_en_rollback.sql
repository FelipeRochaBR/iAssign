-- Reversão de migration_2026_11_didactic_materials_en.sql
ALTER TABLE `ia_knowledge_chunks`
  CHANGE COLUMN `page_number` `pagina` INT(11) NULL DEFAULT NULL,
  CHANGE COLUMN `chunk_order` `ordem`  INT(11) NULL DEFAULT NULL;

ALTER TABLE `didactic_materials`
  DROP CONSTRAINT `chk_dm_language`, DROP CONSTRAINT `chk_dm_type`,
  DROP CONSTRAINT `chk_dm_difficulty`, DROP CONSTRAINT `chk_dm_status`,
  DROP INDEX `unique_file_path`, DROP INDEX `idx_topic_subtopic`, DROP INDEX `idx_language`, DROP INDEX `idx_indexing_status`;

ALTER TABLE `didactic_materials`
  CHANGE COLUMN `title` `titulo` VARCHAR(200) NOT NULL,
  CHANGE COLUMN `author` `autor` VARCHAR(150) NULL DEFAULT NULL,
  CHANGE COLUMN `language` `lingua` VARCHAR(5) NOT NULL DEFAULT 'pt',
  CHANGE COLUMN `file_path` `ficheiro` VARCHAR(500) NOT NULL,
  CHANGE COLUMN `material_type` `tipos_materiais` VARCHAR(30) NOT NULL DEFAULT 'PDF',
  CHANGE COLUMN `topic` `tema` VARCHAR(100) NULL DEFAULT NULL,
  CHANGE COLUMN `subtopic` `subtema` VARCHAR(100) NULL DEFAULT NULL,
  CHANGE COLUMN `school_level` `nivel_escolar` VARCHAR(50) NULL DEFAULT NULL,
  CHANGE COLUMN `difficulty_level` `nivel_dificuldade` VARCHAR(20) NULL DEFAULT NULL,
  CHANGE COLUMN `learning_objective` `objetivo_aprendizagem` TEXT NULL DEFAULT NULL,
  CHANGE COLUMN `keywords` `palavras_chave` TEXT NULL DEFAULT NULL,
  CHANGE COLUMN `indexing_status` `estado_indexacao` VARCHAR(20) NOT NULL DEFAULT 'Pendente',
  CHANGE COLUMN `chunk_count` `total_excertos` INT(11) NOT NULL DEFAULT 0,
  CHANGE COLUMN `indexing_error` `erro_indexacao` VARCHAR(500) NULL DEFAULT NULL,
  CHANGE COLUMN `indexed_at` `data_indexacao` DATETIME NULL DEFAULT NULL,
  CHANGE COLUMN `imported_at` `data_importacao` DATETIME NOT NULL DEFAULT current_timestamp();

RENAME TABLE `didactic_materials` TO `materiais_didaticos`;

UPDATE `materiais_didaticos` SET `tipos_materiais` = 'PDF_IMAGEM' WHERE `tipos_materiais` = 'PDF_IMAGE';
UPDATE `materiais_didaticos` SET `nivel_dificuldade` = CASE `nivel_dificuldade`
    WHEN 'basic' THEN 'Básico' WHEN 'intermediate' THEN 'Intermédio' WHEN 'advanced' THEN 'Avançado' ELSE NULL END;
UPDATE `materiais_didaticos` SET `estado_indexacao` = CASE `estado_indexacao`
    WHEN 'pending' THEN 'Pendente' WHEN 'indexed' THEN 'Indexado' WHEN 'error' THEN 'Erro' ELSE 'Pendente' END;

ALTER TABLE `materiais_didaticos`
  ADD UNIQUE KEY `unique_ficheiro` (`ficheiro`), ADD KEY `idx_tema_subtema` (`tema`,`subtema`),
  ADD KEY `idx_lingua` (`lingua`), ADD KEY `idx_estado_indexacao` (`estado_indexacao`),
  ADD CONSTRAINT `chk_lingua` CHECK (`lingua` in ('pt','en','fr','it','es')),
  ADD CONSTRAINT `chk_tipos_materiais` CHECK (`tipos_materiais` in ('PDF','PDF_IMAGEM')),
  ADD CONSTRAINT `chk_nivel_dificuldade` CHECK (`nivel_dificuldade` is null or `nivel_dificuldade` in ('Básico','Intermédio','Avançado')),
  ADD CONSTRAINT `chk_estado_indexacao` CHECK (`estado_indexacao` in ('Pendente','Indexado','Erro'));
