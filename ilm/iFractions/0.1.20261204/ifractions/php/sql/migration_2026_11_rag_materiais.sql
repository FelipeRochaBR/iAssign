-- ============================================================================
-- iFrações — RAG do Tutor IA sobre `materiais_didaticos`
-- Data: 2026-11-16
--
--  * ia_knowledge_chunks passa a guardar os excertos (chunks) dos PDFs de
--    materiais_didaticos: material_id (apaga em cascata com o material),
--    página e ordem do excerto.
--  * materiais_didaticos guarda o resultado da indexação.
-- ============================================================================

ALTER TABLE `ia_knowledge_chunks`
  ADD COLUMN `material_id` INT(11) NULL DEFAULT NULL COMMENT 'Material didático de origem do excerto' AFTER `source_key`,
  ADD COLUMN `pagina` INT(11) NULL DEFAULT NULL COMMENT 'Página do PDF (1 = primeira)' AFTER `material_id`,
  ADD COLUMN `ordem` INT(11) NULL DEFAULT NULL COMMENT 'Posição do excerto no material' AFTER `pagina`,
  ADD KEY `idx_material` (`material_id`),
  ADD CONSTRAINT `ia_knowledge_chunks_material_fk`
      FOREIGN KEY (`material_id`) REFERENCES `materiais_didaticos` (`id`) ON DELETE CASCADE;

ALTER TABLE `materiais_didaticos`
  ADD COLUMN `total_excertos` INT(11) NOT NULL DEFAULT 0 COMMENT 'Excertos gerados na última indexação' AFTER `estado_indexacao`,
  ADD COLUMN `erro_indexacao` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Motivo do estado Erro' AFTER `total_excertos`,
  ADD COLUMN `data_indexacao` DATETIME NULL DEFAULT NULL COMMENT 'Data da última indexação' AFTER `erro_indexacao`;
