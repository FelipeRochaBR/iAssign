<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Api_exception.php';

/**
 * api/Graph_kt — BKT + Graph Knowledge Tracing + recomendações do Llama.
 * Sessão-cookie (Auth_Controller), mesmo padrão de api/Knowledge_graph.
 *
 *   GET  status                        Neo4j / Llama disponíveis, origem do grafo
 *   GET  student?student_id=           estado do aluno: domínio, trilha, previsão, raiz dos erros, explicações
 *   GET  turma?class_id=               alertas precoces + gargalos do currículo (professor/direção/admin)
 *   GET  dashboard?class_id=&student_id=&school_year=&semester=   dashboard do professor (turma, todas as turmas ou um aluno)
 *   GET  next_activity?student_id=     teste adaptativo: próxima questão recomendada
 *   GET  validation                    validação offline BKT × Graph KT (Brier / log-loss)
 *   POST recommendation {student_id? | class_id?, force?, language?}   feedback / recomendações do Llama
 *   POST explain_error {student_id?, concept_id}   explicação socrática do erro (Llama)
 *   POST exercise {student_id?, concept_id?}       exercício adaptativo gerado pelo Llama
 *   POST sync_neo4j                    (admin) projeta conceitos, pré-requisitos e domínio no Neo4j
 *
 * Permissões: o aluno só vê a si mesmo; o professor só vê alunos das suas
 * turmas; diretor pedagógico e administrador veem tudo.
 */
class Graph_kt extends Auth_Controller {

    private $user;

    public function __construct() {
        parent::__construct();
        $this->user = $this->require_authentication_api();
        $this->release_session_lock(); // chamadas ao Llama não podem bloquear o resto do site
        $this->load->library('services/GraphKt_service', null, 'graphKt');
        $this->load->model('repositories/Enrollment_repository', 'gktEnroll');
    }

    public function status() {
        $this->load->library('Neo4jClient', null, 'neo4jStatus');
        $neo4j = $this->neo4jStatus->isAvailable();
        $graph = $this->graphKt->graph();

        $this->config->load('llphant', false, true);
        $llamaUrl = rtrim((string) $this->config->item('llphant_ollama_url'), '/') . '/tags';
        $ch = curl_init($llamaUrl);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 3]);
        $body = curl_exec($ch);
        curl_close($ch);
        $model = (string) $this->config->item('llphant_ollama_model');
        $models = $body ? array_column(json_decode($body, true)['models'] ?? [], 'name') : [];

        $this->send_json(true, 'Status do Graph KT', [
            'neo4j_disponivel' => $neo4j,
            'graph_source'     => $graph['source'],
            'conceitos'        => count($graph['nodes']),
            'pre_requisitos'   => count($graph['edges']),
            'llama_disponivel' => in_array($model, $models, true),
            'llama_modelo'     => $model,
        ]);
    }

    public function student() {
        // sem student_id: o próprio usuário (Histórico › Mapa do percurso também para professor)
        $sid = $this->_self_or_student($this->input->get('student_id'));
        $this->_run(function () use ($sid) {
            $this->send_json(true, 'Estado de conhecimento do aluno', $this->graphKt->student_state($sid));
        });
    }

    public function next_activity() {
        $sid = $this->_student_id_from_request($this->input->get('student_id'));
        $this->_run(function () use ($sid) {
            $this->send_json(true, 'Próxima atividade', $this->graphKt->next_activity($sid));
        });
    }

    public function turma() {
        $this->_require_role(['professor', 'diretor_pedagogico', 'admin', 'super_admin']);
        [$classId, $ids] = $this->_class_students($this->input->get('class_id'), $this->input->get('school_year'), $this->input->get('semester'));
        $this->_run(function () use ($classId, $ids) {
            $data = $this->graphKt->class_state($ids);
            $data['class_id'] = $classId;
            // Turmas que o usuário pode escolher no seletor do painel
            $this->db->select('c.id, c.name, c.school_year, c.semester, u.full_name AS professor')
                     ->from('classes c')->join('users u', 'u.id = c.professor_id')->where('c.is_active', 1);
            if ($this->user['role'] === 'professor') $this->db->where('c.professor_id', (int) $this->user['user_id']);
            $data['turmas'] = $this->db->order_by('c.name')->get()->result_array();
            $this->send_json(true, 'Estado da turma', $data);
        });
    }

    /**
     * GET ?class_id=&student_id=&school_year=&semester= — dashboard do professor, no mesmo formato
     * do dashboard do estudante: {scope, stats, state, perf}.
     *   student_id  um aluno das turmas do professor
     *   class_id    toda a turma
     *   (nenhum)    todas as turmas do professor (Ano/Semestre limitam quais)
     */
    public function dashboard() {
        $this->_require_role(['professor', 'diretor_pedagogico', 'admin', 'super_admin']);
        $studentId = (int) $this->input->get('student_id');
        $year = $this->input->get('school_year');
        $semester = $this->input->get('semester');
        $classIdParam = $this->input->get('class_id');

        $sid = $studentId > 0 ? $this->_student_id_from_request($studentId) : 0;
        [$classId, $ids] = $sid ? [null, [$sid]] : $this->_class_students($classIdParam, $year, $semester);

        $this->_run(function () use ($sid, $classId, $ids, $year, $semester) {
            $this->load->library('services/DashboardStats_service', null, 'gktDashStats');
            if ($sid) {
                $name = $this->db->select('full_name')->where('id', $sid)->get('users')->row_array();
                $state = $this->graphKt->student_state($sid);
                $perf = $this->graphKt->error_analysis($sid);
                $scope = ['tipo' => 'aluno', 'rotulo' => $name['full_name'] ?? ('Aluno #' . $sid), 'alunos' => 1];
            } else {
                $group = $this->graphKt->class_dashboard($ids);
                $state = $group['state'];
                $perf = $group['perf'];
                if ($classId) {
                    $c = $this->db->select('name, school_year, semester')->where('id', $classId)->get('classes')->row_array();
                    $rotulo = ($c['name'] ?? 'Turma') . (!empty($c['school_year']) ? ' (' . $c['school_year'] . '/' . $c['semester'] . ')' : '');
                    $scope = ['tipo' => 'turma', 'rotulo' => $rotulo, 'alunos' => count($ids)];
                } else {
                    $extra = array_filter([$year ? $year : null, $semester ? $semester . 'º semestre' : null]);
                    $scope = ['tipo' => 'todas', 'rotulo' => 'Todas as turmas' . ($extra ? ' · ' . implode(' · ', $extra) : ''), 'alunos' => count($ids)];
                }
            }
            $this->send_json(true, 'Dashboard', [
                'scope' => $scope,
                'stats' => $this->gktDashStats->stats_for($ids),
                'state' => $state,
                'perf'  => $perf,
            ]);
        });
    }

    public function recommendation() {
        if ($this->input->method(true) !== 'POST') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }
        $body  = json_decode($this->input->raw_input_stream, true) ?? [];
        $force = !empty($body['force']);
        $advisor = $this->_advisor($body['language'] ?? null);

        if (!empty($body['class_id']) || !empty($body['scope_class'])) {
            $this->_require_role(['professor', 'diretor_pedagogico', 'admin', 'super_admin']);
            [$classId, $ids] = $this->_class_students($body['class_id'] ?? null);
            $this->_run(function () use ($advisor, $classId, $ids, $force) {
                $this->send_json(true, 'Recomendações para a turma', $advisor->for_class($classId, $ids, $force));
            });
        }

        $sid = $this->_student_id_from_request($body['student_id'] ?? null);
        $audience = $this->user['role'] === 'student' ? 'student' : 'professor';
        $this->_run(function () use ($advisor, $sid, $audience, $force) {
            $this->send_json(true, 'Recomendações personalizadas', $advisor->for_student($sid, $audience, $force));
        });
    }

    public function sync_neo4j() {
        $this->_require_role(IFR_ADMIN_ROLES);
        if ($this->input->method(true) !== 'POST') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }
        $this->_run(function () {
            $this->load->library('services/Neo4jKnowledgeGraph_service', null, 'gktNeo4jSvc');
            $graph   = $this->gktNeo4jSvc->syncFromMysql();
            $mastery = $this->gktNeo4jSvc->syncMasteryFromMysql();
            $this->send_json(true, 'Grafo sincronizado com o Neo4j', array_merge($graph, $mastery));
        });
    }

    /**
     * Exercícios adaptativos do jogo (aparecem no index.html):
     *   GET  game_exercises?student_id=           lista pendentes + concluídos recentes
     *   POST game_exercises {student_id?, max?}   gera novos a partir do Graph KT
     */
    public function game_exercises() {
        $method = $this->input->method(true);
        $body = $method === 'POST' ? (json_decode($this->input->raw_input_stream, true) ?? []) : [];
        $requested = $method === 'POST' ? ($body['student_id'] ?? null) : $this->input->get('student_id');
        // Professor jogando no index.html, sem student_id: exercícios dele mesmo — as jogadas
        // dele também são gravadas e alimentam o BKT (Save.php grava para qualquer papel).
        $sid = ($this->user['role'] === 'professor' && empty($requested))
            ? (int) $this->user['user_id']
            : $this->_student_id_from_request($requested);
        $this->_run(function () use ($method, $body, $sid) {
            if ($method === 'POST') {
                // Regras do botão: sem necessidade real (ou sem pedido/atribuição) o servidor também recusa
                $state = $this->graphKt->generate_button_state($sid);
                if (!$state['mostrar'] && empty($state['sem_erros'])) { // sem erros: a seção #exercicios gera o degrau seguinte
                    $this->send_json(false, 'Por agora não há exercícios novos para você: resolva as partidas ou peça mais exercícios na Trilha.', ['botao' => $state], 403);
                }
                $r = $this->graphKt->generate_for_student_request($sid, max(1, min(3, (int) ($body['max'] ?? 3))));
                $msg = $r['criados'] > 0 ? "{$r['criados']} exercício(s) novo(s) adicionados ao jogo"
                     : ($r['limite_atingido'] ? 'Você já tem exercícios pendentes — resolva-os primeiro' : 'Nenhum exercício novo para agora');
                $this->send_json(true, $msg, $r);
            }
            $this->send_json(true, 'Exercícios do jogo', ['exercicios' => $this->graphKt->list_game_exercises($sid), 'botao' => $this->graphKt->generate_button_state($sid)]);
        });
    }

    /**
     * Gestão de exercícios pelo professor (index.html#exercicios):
     *   GET  manage_exercises?class_id=&school_year=&semester=&student_id=
     *        exercícios de um aluno, de uma turma ou de todas as turmas (Ano/Semestre limitam quais)
     *   POST manage_exercises {acao:'gerar', student_id|class_id|school_year/semester, max?}
     *        gera exercícios para o aluno, a turma ou todas as turmas do escopo
     *   POST manage_exercises {acao:'dispensar', id, student_id}   retira um exercício pendente
     *   POST manage_exercises {acao:'dispensar_pendentes', ...escopo}  retira os pendentes do escopo
     */
    public function manage_exercises() {
        $this->_require_role(['professor', 'diretor_pedagogico', 'admin', 'super_admin']);
        $method = $this->input->method(true);
        $body = $method === 'POST' ? (json_decode($this->input->raw_input_stream, true) ?? []) : [];
        $get = function ($k) use ($method, $body) { return $method === 'POST' ? ($body[$k] ?? null) : $this->input->get($k); };

        $studentId = (int) $get('student_id');
        $sid = $studentId > 0 ? $this->_student_id_from_request($studentId) : 0;
        [$classId, $ids] = $sid ? [null, [$sid]] : $this->_class_students($get('class_id'), $get('school_year'), $get('semester'));

        $this->_run(function () use ($method, $body, $ids) {
            if ($method === 'POST') {
                $acao = (string) ($body['acao'] ?? '');
                if ($acao === 'dispensar') {
                    $one = $this->_student_id_from_request($body['student_id'] ?? null);
                    $ok = $this->graphKt->dismiss_game_exercise($one, (int) ($body['id'] ?? 0));
                    $this->send_json($ok, $ok ? 'Exercício retirado' : 'Exercício não encontrado ou já concluído', null, $ok ? 200 : 404);
                }
                if ($acao === 'dispensar_pendentes') {
                    $n = 0;
                    foreach ($ids as $s) {
                        foreach ($this->graphKt->list_game_exercises($s) as $e) {
                            if ($e['status'] === 'pendente' && $this->graphKt->dismiss_game_exercise($s, $e['id'])) $n++;
                        }
                    }
                    $this->send_json(true, "$n exercício(s) pendente(s) retirado(s)", ['retirados' => $n]);
                }
                if ($acao === 'gerar') {
                    if (count($ids) > 80) {
                        $this->send_json(false, 'Escolha uma turma (ou filtre por ano/semestre): são alunos demais para gerar de uma vez.', null, 400);
                    }
                    $max = max(1, min(3, (int) ($body['max'] ?? 3)));
                    $criados = 0; $alunos = 0;
                    foreach ($ids as $s) {
                        $r = $this->graphKt->generate_game_exercises($s, $max, 'professor');
                        if ($r['criados'] > 0) { $criados += $r['criados']; $alunos++; }
                    }
                    $this->send_json(true, $criados ? "$criados exercício(s) criado(s) para $alunos aluno(s)" : 'Nenhum exercício novo agora (limite de pendentes ou nada a gerar)',
                        ['criados' => $criados, 'alunos' => $alunos]);
                }
                $this->send_json(false, 'Ação inválida', null, 400);
            }
            $this->send_json(true, 'Exercícios', ['alunos' => count($ids), 'exercicios' => $this->graphKt->list_exercises_for($ids)]);
        });
    }

    /**
     * GET — travas de operação/nível para o menu do jogo (js/menus/menu_custom.js), pela
     * sessão do navegador. A rota antiga (api/v1/bkt/game-locks) exige JWT, mas o jogo
     * mandava o session_token — respondia sempre 401 e as travas nunca eram aplicadas.
     * Regras do Graph KT: só trava por pré-requisito com lacuna comprovada.
     */
    public function game_locks() {
        $sid = $this->_student_id_from_request($this->input->get('student_id'));
        $this->_run(function () use ($sid) {
            $this->load->library('services/Bkt_service', null, 'gktBktLocks');
            $this->send_json(true, 'Travas do jogo', $this->gktBktLocks->get_game_locks($sid));
        });
    }

    /** POST {tipo: 'mais'|'avancado'} — o aluno pede mais exercícios; isso faz o botão "Gerar novos exercícios" aparecer no jogo. */
    public function exercise_request() {
        $this->_require_method('POST');
        $body = json_decode($this->input->raw_input_stream, true) ?? [];
        $sid = (int) $this->user['user_id'];
        $this->_run(function () use ($sid, $body) {
            $this->graphKt->request_more_exercises($sid, (string) ($body['tipo'] ?? 'mais'));
            $this->send_json(true, 'Pedido registrado: o botão "Gerar novos exercícios" já aparece no jogo.', ['botao' => $this->graphKt->generate_button_state($sid)]);
        });
    }

    /** POST {id} — o estudante dispensa um exercício pendente. */
    public function dismiss_exercise() {
        $this->_require_method('POST');
        $body = json_decode($this->input->raw_input_stream, true) ?? [];
        $sid = $this->_student_id_from_request($body['student_id'] ?? null);
        $this->_run(function () use ($sid, $body) {
            $ok = $this->graphKt->dismiss_game_exercise($sid, (int) ($body['id'] ?? 0));
            $this->send_json($ok, $ok ? 'Exercício dispensado' : 'Exercício não encontrado', null, $ok ? 200 : 404);
        });
    }

    /** GET (professor/direção/admin) — validação offline BKT × Graph KT; ?fresh=1 recalcula. */
    public function validation() {
        $this->_require_role(['professor', 'diretor_pedagogico', 'admin', 'super_admin']);
        $this->_run(function () {
            $this->send_json(true, 'Validação do modelo', [
                'estrutura' => $this->graphKt->validate_structure(),
                'preditiva' => $this->graphKt->validate((bool) $this->input->get('fresh')),
            ]);
        });
    }

    /** POST {student_id?, concept_id, language?, force?} — explicação socrática do erro (Llama). */
    public function explain_error() {
        $this->_require_method('POST');
        $body = json_decode($this->input->raw_input_stream, true) ?? [];
        $sid = $this->_student_id_from_request($body['student_id'] ?? null);
        $advisor = $this->_advisor($body['language'] ?? null);
        $this->_run(function () use ($advisor, $sid, $body) {
            $this->send_json(true, 'Explicação do erro', $advisor->explain_error($sid, (int) ($body['concept_id'] ?? 0), !empty($body['force'])));
        });
    }

    /**
     * GET ?student_id= — Análise de erros (grafo-conhecimento.html#erros): taxas por
     * conceito, erros recorrentes, tipos de dificuldade, relação com pré-requisitos e
     * recomendações. Sem student_id: do próprio usuário logado.
     */
    public function error_analysis() {
        $sid = $this->_self_or_student($this->input->get('student_id'));
        $this->_run(function () use ($sid) {
            $this->send_json(true, 'Análise de erros', $this->graphKt->error_analysis($sid));
        });
    }

    /** GET ?student_id= — «Minha Aprendizagem»: visão geral da Trilha (indicadores, mapa de conceitos, atenção, evolução, conquistas). */
    public function trail_overview() {
        $sid = $this->_self_or_student($this->input->get('student_id'));
        $this->_run(function () use ($sid) {
            $this->send_json(true, 'Minha aprendizagem', $this->graphKt->learning_overview($sid));
        });
    }

    /** GET ?student_id= — conceitos, pré-requisitos e etapas (1–4) de cada conceito, com as regras de progressão. */
    public function trail_stages() {
        $sid = $this->_self_or_student($this->input->get('student_id'));
        $this->_run(function () use ($sid) {
            $this->send_json(true, 'Etapas de aprendizagem', $this->graphKt->stage_plan($sid));
        });
    }

    /** POST {concept_id, acao: 'avancada'|'personalizada'} — o próprio aluno pede a etapa 4 ou exercícios personalizados. */
    public function stage_request() {
        $this->_require_method('POST');
        $body = json_decode($this->input->raw_input_stream, true) ?? [];
        $sid = (int) $this->user['user_id'];
        $this->_run(function () use ($sid, $body) {
            $this->send_json(true, 'Pedido atendido: os novos exercícios já estão na sua lista e no jogo.',
                $this->graphKt->stage_request($sid, (int) ($body['concept_id'] ?? 0), (string) ($body['acao'] ?? '')));
        });
    }

    /** GET ?student_id= — Trilha adaptativa em 6 componentes (grafo-conhecimento.html#trilha). */
    public function trail() {
        $sid = $this->_self_or_student($this->input->get('student_id'));
        $this->_run(function () use ($sid) {
            $this->send_json(true, 'Trilha adaptativa', $this->graphKt->trail_plan($sid));
        });
    }

    /** POST {concept_id, student_id?, force?, language?} — diagnóstico pedagógico do Llama para os erros de um conceito. */
    public function error_ai() {
        $this->_require_method('POST');
        $body = json_decode($this->input->raw_input_stream, true) ?? [];
        $sid = $this->_self_or_student($body['student_id'] ?? null);
        $advisor = $this->_advisor($body['language'] ?? null);
        $audience = $this->user['role'] === 'student' || $sid === (int) $this->user['user_id'] ? 'student' : 'professor';
        $this->_run(function () use ($advisor, $sid, $body, $audience) {
            $this->send_json(true, 'Diagnóstico da IA', $advisor->error_concept($sid, (int) ($body['concept_id'] ?? 0), $audience, !empty($body['force'])));
        });
    }

    /** Sem student_id: o próprio usuário (qualquer papel joga e tem os próprios dados). Com: regras de _student_id_from_request. */
    private function _self_or_student($requested): int {
        return empty($requested) ? (int) $this->user['user_id'] : $this->_student_id_from_request($requested);
    }

    /** POST {student_id?, concept_id?, language?} — exercício adaptativo gerado pelo Llama. */
    public function exercise() {
        $this->_require_method('POST');
        $body = json_decode($this->input->raw_input_stream, true) ?? [];
        $sid = $this->_student_id_from_request($body['student_id'] ?? null);
        $advisor = $this->_advisor($body['language'] ?? null);
        $this->_run(function () use ($advisor, $sid, $body) {
            $cid = !empty($body['concept_id']) ? (int) $body['concept_id'] : null;
            $this->send_json(true, 'Exercício gerado', $advisor->exercise($sid, $cid));
        });
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function _advisor(?string $language) {
        if (!isset($this->gktAdvisor)) {
            $this->load->library('services/GraphKtAdvisor_service', null, 'gktAdvisor');
        }
        $this->gktAdvisor->set_language(is_string($language) ? $language : null);
        return $this->gktAdvisor;
    }

    private function _require_method($m) {
        if ($this->input->method(true) !== $m) {
            $this->send_json(false, 'Método não permitido', null, 405);
        }
    }

    private function _run(callable $fn) {
        try {
            $fn();
        } catch (Api_exception $e) {
            $this->send_json(false, $e->getMessage(), ['code' => $e->code], $e->httpStatus ?: 400);
        } catch (\Throwable $e) {
            log_message('error', '[graph_kt] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            $this->send_json(false, 'Erro no Graph KT: ' . $e->getMessage(), null, 500);
        }
    }

    private function _require_role(array $roles) {
        if (!in_array($this->user['role'], $roles, true)) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
    }

    /** Aluno: sempre ele próprio. Professor: só alunos das suas turmas. Direção/admin: qualquer aluno. */
    private function _student_id_from_request($requested): int {
        $role = $this->user['role'];
        if ($role === 'student') {
            return (int) $this->user['user_id'];
        }
        $sid = (int) $requested;
        if ($sid <= 0) {
            $this->send_json(false, 'Informe o aluno (student_id)', null, 400);
        }
        if ($role === 'professor' && !$this->gktEnroll->professor_can_view_student((int) $this->user['user_id'], $sid)) {
            $this->send_json(false, 'Este aluno não está em nenhuma das suas turmas', null, 403);
        }
        if (!in_array($role, ['professor', 'diretor_pedagogico', 'admin', 'super_admin'], true)) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        return $sid;
    }

    /** @return array{0: ?int, 1: int[]} [class_id, ids dos alunos] — sem turma: todas as do professor / todo o sistema. */
    private function _class_students($classId, $year = null, $semester = null): array {
        $classId = (int) $classId ?: null;
        $isProfessor = $this->user['role'] === 'professor';

        if ($classId) {
            $class = $this->db->select('professor_id')->where('id', $classId)->get('classes')->row_array();
            if (!$class) {
                $this->send_json(false, 'Turma não encontrada', null, 404);
            }
            if ($isProfessor && (int) $class['professor_id'] !== (int) $this->user['user_id']) {
                $this->send_json(false, 'Esta turma não é sua', null, 403);
            }
            return [$classId, $this->gktEnroll->student_ids_in_class($classId)];
        }

        if ($isProfessor) {
            // todas as turmas do professor; Ano e Semestre (opcionais) limitam quais turmas entram
            $sql = "SELECT DISTINCT e.student_id FROM enrollments e JOIN classes c ON c.id = e.class_id
                     WHERE c.professor_id = ? AND c.is_active = 1 AND e.is_active = 1";
            $bind = [(int) $this->user['user_id']];
            if ($year !== null && $year !== '')     { $sql .= ' AND c.school_year = ?'; $bind[] = (int) $year; }
            if ($semester !== null && $semester !== '') { $sql .= ' AND c.semester = ?'; $bind[] = (int) $semester; }
            $rows = $this->db->query($sql, $bind)->result_array();
            return [null, array_map('intval', array_column($rows, 'student_id'))];
        }

        $rows = $this->db->select('id')->where('role', 'student')->where('is_active', 1)->get('users')->result_array();
        return [null, array_map('intval', array_column($rows, 'id'))];
    }
}
