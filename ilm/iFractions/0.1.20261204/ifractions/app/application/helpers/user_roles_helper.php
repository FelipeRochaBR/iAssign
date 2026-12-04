<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Perfis de usuário e modalidade de acesso do estudante — regra única usada
 * pelo cadastro web (Auth), pela API REST (Auth_service), pela gestão de
 * usuários do administrador e pelo cadastro de alunos feito pelo professor.
 *
 *   student             Estudante — 'independente' (conta própria, sem turma)
 *                                   ou 'turma' (gerido por um professor)
 *   professor           Professor — turmas, alunos, resultados
 *   diretor_pedagogico  Diretor pedagógico — supervisão e análise (só leitura)
 *   admin / super_admin Administrador do sistema
 */

const IFR_ROLES = ['student', 'professor', 'diretor_pedagogico', 'admin', 'super_admin'];
/**
 * Regra de sistema de gestão: o autocadastro público NÃO escolhe perfil — cria
 * sempre a conta de menor privilégio (estudante). Professor, diretor e
 * administrador são criados/promovidos só pelo administrador (admin/Users).
 */
const IFR_SELF_REGISTER_ROLES = ['student'];
const IFR_ADMIN_ROLES = ['admin', 'super_admin'];
/** Quem vê a análise global (somente leitura para o diretor). */
const IFR_SUPERVISOR_ROLES = ['admin', 'super_admin', 'diretor_pedagogico'];
const IFR_MODALIDADES = ['independente', 'turma'];

if (!function_exists('ifr_role_label')) {
    function ifr_role_label(string $role): string {
        return [
            'student'            => 'Estudante',
            'professor'          => 'Professor',
            'diretor_pedagogico' => 'Diretor Pedagógico',
            'admin'              => 'Administrador do Sistema',
            'super_admin'        => 'Super Administrador',
        ][$role] ?? $role;
    }
}

if (!function_exists('ifr_dashboard_path')) {
    /** Caminho (relativo à raiz estática) do painel de cada perfil. */
    function ifr_dashboard_path(string $role): string {
        return [
            'super_admin'        => 'app/index.php/admin/dashboard',
            'admin'              => 'app/index.php/admin/dashboard',
            'diretor_pedagogico' => 'app/index.php/diretor/dashboard',
            'professor'          => 'app/index.php/professor/dashboard',
            'student'            => 'app/index.php/student/dashboard',
        ][$role] ?? 'welcome.html';
    }
}

if (!function_exists('ifr_self_registration_policy')) {
    /**
     * Política do autocadastro público (cadastro.html e POST /api/v1/auth/register).
     *
     * Como num sistema de gestão de vendas e estoque, o usuário não escolhe o
     * próprio perfil: qualquer 'role' ou 'modalidade_acesso' enviados pelo
     * cliente são IGNORADOS. A conta nasce sempre como estudante independente,
     * ativa. A partir daí:
     *  - o professor vincula o aluno a uma turma (modalidade passa a 'turma');
     *  - o administrador cria contas de equipe ou promove o perfil em admin/Users.
     *
     * @return array{role:string, modalidade_acesso:?string, is_active:int, message:string}
     */
    function ifr_self_registration_policy(): array {
        return [
            'role'              => 'student',
            'modalidade_acesso' => 'independente',
            'is_active'         => 1,
            'message'           => 'Conta criada com sucesso! Você já pode entrar e estudar no seu ritmo.',
        ];
    }
}

if (!function_exists('ifr_inactive_account_message')) {
    /** Mensagem de login para conta inativa, conforme quem deve ativá-la. */
    function ifr_inactive_account_message(array $user): string {
        if (($user['role'] ?? '') === 'student' && ($user['modalidade_acesso'] ?? null) !== 'independente') {
            return 'Sua conta ainda não foi ativada pelo professor da sua turma. Aguarde a ativação para poder entrar.';
        }
        if (in_array($user['role'] ?? '', ['diretor_pedagogico', 'admin', 'super_admin'], true)) {
            return 'Seu perfil aguarda aprovação de um administrador do sistema.';
        }
        return 'Sua conta está desativada. Contacte o administrador do sistema.';
    }
}
