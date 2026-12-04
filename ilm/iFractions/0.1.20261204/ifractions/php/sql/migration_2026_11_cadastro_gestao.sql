-- ============================================================================
-- iFrações: cadastro de usuários no modelo de "sistema de gestão"
-- Data: 2026-11-17
-- Requer: migration_2026_11_perfis_usuarios.sql (coluna modalidade_acesso)
--
-- Regras (as mesmas de um sistema de gestão de vendas e estoque):
--  1. O autocadastro público NÃO escolhe o perfil: cria sempre a conta de
--     menor privilégio ('student', modalidade 'independente', ativa).
--  2. Professor, diretor pedagógico e administrador são criados ou promovidos
--     só pelo administrador (painel admin → Usuários).
--  3. Só o super_admin gere contas de administrador.
--  4. Cada conta criada pela equipe guarda quem a cadastrou (created_by),
--     para auditoria.
--  5. Contas não são apagadas, só desativadas (is_active = 0), para manter o
--     histórico de resultados e de quem as criou.
-- ============================================================================

-- 1) Perfil padrão no banco = menor privilégio (defesa extra além do PHP)
ALTER TABLE `users`
  MODIFY `role` ENUM('admin','super_admin','diretor_pedagogico','professor','student')
         NOT NULL DEFAULT 'student'
         COMMENT 'Autocadastro = student; demais perfis só atribuídos pelo administrador';

-- 2) Auditoria: quem cadastrou a conta (NULL = autocadastro público)
ALTER TABLE `users`
  ADD COLUMN `created_by` INT(11) NULL DEFAULT NULL
         COMMENT 'ID do admin/professor que criou a conta; NULL = autocadastro'
         AFTER `is_active`,
  ADD KEY `idx_created_by` (`created_by`),
  ADD CONSTRAINT `fk_users_created_by`
      FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
      ON DELETE SET NULL ON UPDATE CASCADE;

-- 3) Contas de equipe que ficaram pendentes do autocadastro antigo (quando o
--    formulário deixava escolher diretor/admin). Revise primeiro:
SELECT id, full_name, email, username, role, created_at
  FROM `users`
 WHERE role IN ('diretor_pedagogico','admin','super_admin')
   AND is_active = 0
   AND created_by IS NULL;

--    Pela nova regra, estas contas viram estudante. Descomente para aplicar
--    (o admin pode depois promovê-las no painel, se forem legítimas):
-- UPDATE `users`
--    SET role = 'student', modalidade_acesso = 'independente', is_active = 1
--  WHERE role IN ('diretor_pedagogico','admin','super_admin')
--    AND is_active = 0
--    AND created_by IS NULL;

-- 4) Administrador inicial (só se ainda não existir nenhum super_admin).
--    Como em sistemas de gestão, o primeiro administrador é criado na
--    instalação, nunca pelo formulário público. Gere o hash da senha com:
--      C:\xampp\php\php.exe -r "echo password_hash('SUA_SENHA_FORTE', PASSWORD_BCRYPT);"
--    cole-o abaixo no lugar de <HASH_BCRYPT> e descomente:
-- INSERT INTO `users` (email, username, password_hash, full_name, role, is_active)
-- SELECT 'admin@sua-escola.br', 'admin', '<HASH_BCRYPT>', 'Administrador do Sistema', 'super_admin', 1
--  WHERE NOT EXISTS (SELECT 1 FROM `users` WHERE role = 'super_admin');
