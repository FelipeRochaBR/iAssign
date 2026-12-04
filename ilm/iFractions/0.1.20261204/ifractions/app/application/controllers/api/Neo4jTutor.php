<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Api_exception.php';

/**
 * api/Neo4jTutor — Tutor Socrático via Neo4j + LLPhant. Caminho ADICIONAL ao
 * Tutor IA em Python (api/Tutor_ia.php), que continua intocado — mesma
 * autenticação por sessão-cookie (Auth_Controller), mesmo padrão de resposta.
 */
class Neo4jTutor extends Auth_Controller {

    private $tutorService;
    private $neo4jKg;

    public function __construct() {
        parent::__construct();
        $this->require_authentication_api();
        // O tutor LLPhant (só usado em chat()) exige vendor/ do Composer = PHP >= 8.2.
        // Carregá-lo aqui derrubava TODAS as rotas deste controller no PHP 8.0 do
        // XAMPP, inclusive graph() — por isso ele é carregado só em chat().
        $this->load->library('services/Neo4jKnowledgeGraph_service', null, 'neo4jKgSvc');
        $this->load->library('services/Class_service', null, 'classService');
        $this->load->model('repositories/Enrollment_repository', 'enrollmentsRepo');
        $this->load->model('repositories/User_repository', 'usersRepo');
        $this->neo4jKg = $this->neo4jKgSvc;
    }

    /** POST body JSON: {question, concept_id?, provider?} */
    public function chat() {
        $user = $this->check_authentication(['student', 'professor']);
        if (!$user) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        if ($this->input->method(true) !== 'POST') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }

        $body = json_decode($this->input->raw_input_stream, true) ?? [];
        $question = trim($body['question'] ?? '');
        if ($question === '') {
            $this->send_json(false, 'Pergunta obrigatória', null, 422);
        }
        $conceptId = isset($body['concept_id']) && $body['concept_id'] !== '' ? (int) $body['concept_id'] : null;
        $provider = is_string($body['provider'] ?? null) ? $body['provider'] : null;

        try {
            if (PHP_VERSION_ID < 80200) {
                throw new RuntimeException('O Tutor Socrático via LLPhant precisa de PHP 8.2 ou superior (o servidor usa ' . PHP_VERSION . '). Use o Tutor IA, que funciona nesta versão.');
            }
            $this->load->library('services/SocraticTutorLlphant_service', null, 'llphantTutor');
            $this->tutorService = $this->llphantTutor;
            $result = $this->tutorService->responder((int) $user['user_id'], $question, $conceptId, $provider);
            $this->send_json(true, 'Resposta gerada', $result);
        } catch (Api_exception $e) {
            $this->send_json(false, $e->getMessage(), null, $e->httpStatus);
        } catch (RuntimeException $e) {
            $this->send_json(false, $e->getMessage(), null, 503);
        } catch (\Throwable $e) {
            // Erros de transporte do provedor de LLM (timeout/conexão do Guzzle, etc.) não são
            // Api_exception nem RuntimeException — sem isto, viram 500 cru em vez de JSON limpo.
            log_message('error', 'Neo4jTutor::chat falhou: ' . $e->getMessage());
            $this->send_json(false, 'Serviço de IA indisponível no momento', null, 503);
        }
    }

    /** GET ?student_id= — grafo de domínio do aluno, reshape {nodes, links} para D3. */
    public function graph() {
        $user = $this->check_authentication(array_merge(['student', 'professor'], IFR_SUPERVISOR_ROLES));
        if (!$user) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        $studentId = (int) ($this->input->get('student_id') ?: $user['user_id']);
        if ($user['role'] === 'student' && $studentId !== (int) $user['user_id']) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        if (in_array($user['role'], IFR_SUPERVISOR_ROLES, true) && !$this->input->get('student_id')) {
            $this->send_json(false, 'student_id é obrigatório', null, 422);
        }
        // Faltava esta checagem: um professor conseguia pedir o grafo de qualquer
        // aluno, mesmo fora das próprias turmas — só checa quando student_id vem
        // explícito (sem isso, o fallback pro próprio id do professor sempre
        // reprovaria, já que professor não é matriculado em turma nenhuma).
        if ($user['role'] === 'professor' && $this->input->get('student_id')
            && !$this->enrollmentsRepo->professor_can_view_student((int) $user['user_id'], $studentId)) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }

        try {
            $graph = $this->neo4jKg->getGraphForVisualization($studentId);
            // Regras do Graph KT (pré-requisito não atendido × a verificar) calculadas num só
            // lugar (GraphKt_service) — o mapa só desenha. Falha aqui não derruba o mapa.
            try {
                $this->load->library('services/GraphKt_service', null, 'graphKtMap');
                $graph['graph_kt'] = $this->graphKtMap->concept_rules($studentId);
            } catch (\Throwable $e) {
                log_message('error', 'Mapa de conceitos sem regras do Graph KT: ' . $e->getMessage());
            }
            $this->send_json(true, 'Grafo carregado', $graph);
        } catch (RuntimeException $e) {
            $this->send_json(false, $e->getMessage(), null, 503);
        }
    }

    /**
     * GET ?class_id=&operator= — grafo agregado (avg_p_know + erros mais frequentes)
     * de vários alunos de uma vez, no lugar do grafo de 1 aluno de graph(). Quem pode
     * ver o quê:
     *  - student: só turma(s) em que está matriculado (class_id vazio = todas as suas).
     *  - professor: só turma(s) que ele leciona (class_id vazio = todas as dele).
     *  - admin/super_admin: qualquer turma; class_id vazio = sistema inteiro.
     */
    public function class_graph() {
        $user = $this->check_authentication(array_merge(['student', 'professor'], IFR_SUPERVISOR_ROLES));
        if (!$user) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        $classId = (int) $this->input->get('class_id');
        $operator = $this->input->get('operator') ?: null;
        $userId = (int) $user['user_id'];

        try {
            $alunoIds = $this->resolve_aggregate_student_ids($user['role'], $userId, $classId);
        } catch (Api_exception $e) {
            $this->send_json(false, $e->getMessage(), null, $e->httpStatus);
        }

        try {
            $graph = $this->neo4jKg->getGraphForVisualizationAggregate($alunoIds, $operator);
            $this->send_json(true, 'Grafo agregado carregado', $graph);
        } catch (RuntimeException $e) {
            $this->send_json(false, $e->getMessage(), null, 503);
        }
    }

    /** @return int[] */
    private function resolve_aggregate_student_ids(string $role, int $userId, int $classId): array {
        if ($role === 'professor') {
            if ($classId > 0) {
                $this->classService->assert_owner($classId, $userId);
                return $this->enrollmentsRepo->student_ids_in_class($classId);
            }
            $classIds = array_column($this->classService->list_for_professor($userId), 'id');
            return $this->union_students_in_classes($classIds);
        }
        if ($role === 'student') {
            if ($classId > 0) {
                $this->classService->assert_student_member($classId, $userId);
                return $this->enrollmentsRepo->student_ids_in_class($classId);
            }
            $classIds = array_column($this->classService->list_for_student($userId), 'id');
            return $this->union_students_in_classes($classIds);
        }
        // admin / super_admin / diretor_pedagogico — sem restrição de posse (leitura).
        if ($classId > 0) {
            return $this->enrollmentsRepo->student_ids_in_class($classId);
        }
        return $this->usersRepo->active_student_ids();
    }

    /** @param int[] $classIds @return int[] */
    private function union_students_in_classes(array $classIds): array {
        $ids = [];
        foreach ($classIds as $classId) {
            $ids = array_merge($ids, $this->enrollmentsRepo->student_ids_in_class((int) $classId));
        }
        return array_values(array_unique($ids));
    }

    /** GET ?concept_id= — pré-requisitos ainda não dominados do aluno logado para esse conceito. */
    public function prerequisites() {
        $user = $this->check_authentication(array_merge(['student', 'professor'], IFR_SUPERVISOR_ROLES));
        if (!$user) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        $conceptId = (int) $this->input->get('concept_id');
        if (!$conceptId) {
            $this->send_json(false, 'concept_id é obrigatório', null, 422);
        }
        // Mesma regra de autorização de graph(): professor/admin podem consultar
        // outro aluno via student_id; aluno só pode consultar a si mesmo. Antes
        // disto, sempre usava o id de quem estava logado, então um professor
        // nunca conseguia ver os pré-requisitos pendentes de um aluno específico.
        $studentId = (int) ($this->input->get('student_id') ?: $user['user_id']);
        if ($user['role'] === 'student' && $studentId !== (int) $user['user_id']) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        if (in_array($user['role'], IFR_SUPERVISOR_ROLES, true) && !$this->input->get('student_id')) {
            $this->send_json(false, 'student_id é obrigatório', null, 422);
        }

        try {
            $pendentes = $this->neo4jKg->getUnmetPrerequisites($studentId, $conceptId);
            $this->send_json(true, 'Pré-requisitos carregados', $pendentes);
        } catch (RuntimeException $e) {
            $this->send_json(false, $e->getMessage(), null, 503);
        }
    }
}
