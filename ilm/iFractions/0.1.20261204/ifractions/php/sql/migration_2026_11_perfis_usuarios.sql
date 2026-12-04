-- ============================================================================
-- iFrações — Perfis de usuário e modalidade de acesso do estudante
-- Data: 2026-11-16
--
--  * users.role passa a aceitar 'diretor_pedagogico' (e 'super_admin', que o
--    código já usava mas o ENUM não aceitava).
--  * users.modalidade_acesso (só para estudantes):
--       'independente' → conta própria, estuda sem turma, ativa na hora
--       'turma'        → cadastrado/matriculado e gerido por um professor
-- ============================================================================

ALTER TABLE `users`
  MODIFY `role` ENUM('admin','super_admin','diretor_pedagogico','professor','student')
         NOT NULL DEFAULT 'student',
  ADD COLUMN `modalidade_acesso` ENUM('independente','turma') NULL DEFAULT NULL
         COMMENT 'Só estudantes: independente (sem turma) ou turma (gerido pelo professor)'
         AFTER `role`;

-- Estudantes existentes: com matrícula ativa → 'turma'; sem matrícula → 'independente'
UPDATE `users` u
   SET u.`modalidade_acesso` = CASE
         WHEN EXISTS (SELECT 1 FROM `enrollments` e WHERE e.`student_id` = u.`id` AND e.`is_active` = 1)
         THEN 'turma' ELSE 'independente' END
 WHERE u.`role` = 'student';
