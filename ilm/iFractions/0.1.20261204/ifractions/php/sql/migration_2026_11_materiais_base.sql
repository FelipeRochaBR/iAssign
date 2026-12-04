-- ============================================================================
-- iFrações — tabela base dos materiais didáticos (SOMENTE INSTALAÇÃO NOVA)
--
-- db_ifraction_schema.sql não cria `materiais_didaticos`, e as migrações
-- seguintes só a alteram (rag_materiais) e a renomeiam para `didactic_materials`
-- (didactic_materials_en). Execute logo depois do schema e antes de
-- migration_2026_11_rag_materiais.sql. Não execute num banco que já tenha
-- `didactic_materials`.
-- ============================================================================
CREATE TABLE IF NOT EXISTS `materiais_didaticos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `titulo` varchar(200) NOT NULL COMMENT 'Título do material',
  `autor` varchar(150) DEFAULT NULL COMMENT 'Autor',
  `lingua` varchar(5) NOT NULL DEFAULT 'pt' COMMENT 'pt, en, fr, it, es',
  `ficheiro` varchar(500) NOT NULL COMMENT 'Caminho do PDF',
  `tipos_materiais` varchar(30) NOT NULL DEFAULT 'PDF' COMMENT 'PDF ou PDF_IMAGEM',
  `tema` varchar(100) DEFAULT NULL COMMENT 'Tema principal',
  `subtema` varchar(100) DEFAULT NULL COMMENT 'Conteúdo específico',
  `nivel_escolar` varchar(50) DEFAULT NULL COMMENT 'Ano ou nível de ensino',
  `nivel_dificuldade` varchar(20) DEFAULT NULL COMMENT 'Básico, Intermédio, Avançado',
  `objetivo_aprendizagem` text DEFAULT NULL COMMENT 'Competência que o material desenvolve',
  `palavras_chave` text DEFAULT NULL COMMENT 'Termos para facilitar a pesquisa',
  `estado_indexacao` varchar(20) NOT NULL DEFAULT 'Pendente' COMMENT 'Pendente, Indexado, Erro',
  `data_importacao` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Data de importação',
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_ficheiro` (`ficheiro`),
  KEY `idx_tema_subtema` (`tema`,`subtema`),
  KEY `idx_lingua` (`lingua`),
  KEY `idx_estado_indexacao` (`estado_indexacao`),
  CONSTRAINT `chk_lingua` CHECK (`lingua` in ('pt','en','fr','it','es')),
  CONSTRAINT `chk_tipos_materiais` CHECK (`tipos_materiais` in ('PDF','PDF_IMAGEM')),
  CONSTRAINT `chk_nivel_dificuldade` CHECK (`nivel_dificuldade` is null or `nivel_dificuldade` in ('Básico','Intermédio','Avançado')),
  CONSTRAINT `chk_estado_indexacao` CHECK (`estado_indexacao` in ('Pendente','Indexado','Erro'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
