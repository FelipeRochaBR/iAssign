<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Api_exception.php';

/**
 * api/Tutor_ia — chat do Tutor IA: o tutor socrático do aluno, também usado pelo
 * professor (professor/tutor). Sessão-cookie autenticada, mesmo padrão de api/Knowledge_graph.
 */
class Tutor_ia extends Auth_Controller {

    private $service;

    public function __construct() {
        parent::__construct();
        $this->require_authentication_api();
        $this->load->library('services/TutorIa_service', null, 'tutorService');
        $this->service = $this->tutorService;
    }

    /** POST body JSON: {question, session_id?, game_result_id?, scope?: {scope_type, scope_id}, language?} */
    public function chat() {
        $user = $this->check_authentication(['student', 'professor']);
        if (!$user) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        if ($this->input->method(true) !== 'POST') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }

        $this->release_session_lock(); // a resposta do Llama leva minutos em CPU: não travar o resto do site

        $body = json_decode($this->input->raw_input_stream, true) ?? [];
        $question = trim($body['question'] ?? '');
        // "opening": o aluno acabou de escolher um dos seus erros e o tutor abre a conversa (sem pergunta)
        $opening = !empty($body['opening']);
        if ($question === '' && !$opening) {
            $this->send_json(false, 'Pergunta obrigatória', null, 422);
        }
        $sessionId = $body['session_id'] ?? null;
        // Idioma da interface (js/i18n via i18n.getLang()) — a resposta do Tutor IA
        // segue este idioma, não a pergunta do usuário; normalizado em TutorIa_service.
        $language = is_string($body['language'] ?? null) ? $body['language'] : null;

        try {
            // Tutor socrático por erros: só ensina conceitos que constam dos erros registados do próprio
            // usuário (error_patterns); conceito de fora → 403. O antigo copiloto do professor (professor_chat)
            // saiu de uso.
            $gameResultId = isset($body['game_result_id']) && $body['game_result_id'] !== ''
                ? (int) $body['game_result_id'] : null;
            $conceptId = isset($body['concept_id']) && $body['concept_id'] !== '' ? (int) $body['concept_id'] : null;
            $result = $this->service->socratic_chat((int) $user['user_id'], $question, $sessionId, $conceptId, $gameResultId, $language, $opening, !empty($body['voice']));
            $this->send_json(true, 'Resposta gerada', $result);
        } catch (Api_exception $e) {
            $this->send_json(false, $e->getMessage(), ['code' => $e->code], $e->httpStatus);
        }
    }

    /**
     * POST {material_id, page, language?} — ao clicar numa página do menu de materiais: o tutor EXPLICA o conteúdo dela
     * (só texto, sem imagem), no mesmo formato da explicação dos erros para superar (Conceito / Explicação / Exemplo + pergunta).
     * A explicação vai para o quadro de orientação; o chat continua vazio até o aluno responder.
     */
    public function material_explain() {
        $user = $this->check_authentication(['student', 'professor']);
        if (!$user) $this->send_json(false, 'Acesso negado', null, 403);
        if ($this->input->method(true) !== 'POST') $this->send_json(false, 'Método não permitido', null, 405);
        $this->release_session_lock(); // o Llama pode levar minutos em CPU
        $body = json_decode($this->input->raw_input_stream, true) ?? [];
        $mid = (int) ($body['material_id'] ?? 0);
        $page = (int) ($body['page'] ?? 0);
        if ($mid <= 0 || $page <= 0) $this->send_json(false, 'Material e página obrigatórios', null, 422);
        try {
            $lang = is_string($body['language'] ?? null) ? $body['language'] : null;
            $this->send_json(true, 'Explicação da página', $this->service->explain_page((int) $user['user_id'], $mid, $page, $lang));
        } catch (Api_exception $e) {
            $this->send_json(false, $e->getMessage(), ['code' => $e->code], $e->httpStatus);
        }
    }
    /** GET ?concept_id=&language= — materiais da disciplina (com páginas) que o RAG encontra para o conceito. */
    public function materials() {
        $user = $this->check_authentication(['student', 'professor']);
        if (!$user) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        $this->release_session_lock();
        try {
            $lang = is_string($this->input->get('language')) ? $this->input->get('language') : null;
            $this->send_json(true, 'Materiais', ['materials' => $this->service->concept_materials((int) $user['user_id'], (int) $this->input->get('concept_id'), $lang)]);
        } catch (Api_exception $e) {
            $this->send_json(false, $e->getMessage(), ['code' => $e->code], $e->httpStatus);
        }
    }

    /** GET ?concept_id=&language= — figura de apoio do conceito (só conceitos dos erros do próprio aluno). */
    public function figure() {
        $user = $this->check_authentication(['student', 'professor']);
        if (!$user) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        $this->release_session_lock();
        try {
            $lang = is_string($this->input->get('language')) ? $this->input->get('language') : null;
            $this->send_json(true, 'Figura', ['figure' => $this->service->concept_figure((int) $user['user_id'], (int) $this->input->get('concept_id'), $lang)]);
        } catch (Api_exception $e) {
            $this->send_json(false, $e->getMessage(), ['code' => $e->code], $e->httpStatus);
        }
    }

    /** GET — erros do aluno ainda não superados (conceito, estado, tentativas) e quantos já foram superados. */
    public function errors() {
        $user = $this->check_authentication(['student', 'professor']);
        if (!$user) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        $this->release_session_lock();
        try {
            $this->send_json(true, 'Erros do aluno', $this->service->error_overview((int) $user['user_id']));
        } catch (Api_exception $e) {
            $this->send_json(false, $e->getMessage(), null, $e->httpStatus);
        }
    }

    /** GET ?session_id=xxx — histórico para retomar sessão. */
    public function history() {
        $user = $this->check_authentication(['student', 'professor']);
        if (!$user) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        $sessionId = $this->input->get('session_id');
        if (!$sessionId) {
            $this->send_json(false, 'session_id é obrigatório', null, 422);
        }
        try {
            $result = $this->service->history((int) $user['user_id'], $sessionId);
            $this->send_json(true, 'Histórico carregado', $result);
        } catch (Api_exception $e) {
            $this->send_json(false, $e->getMessage(), null, $e->httpStatus);
        }
    }

    // ── Revisões, memória, privacidade e métricas (Tutor.md) ─────────────────

    private function _ped() {
        $this->load->library('services/TutorPedagogy_service', null, 'tutorPed');
        return $this->tutorPed;
    }

    /** GET — revisões espaçadas do próprio aluno (vencidas e próximas). Revisão que falhou reabre o erro. */
    public function reviews() {
        $user = $this->check_authentication(['student']);
        if (!$user) $this->send_json(false, 'Acesso negado', null, 403);
        $this->release_session_lock();
        $this->send_json(true, 'Revisões', $this->_ped()->reviews((int) $user['user_id']));
    }

    /** GET — o que o tutor "lembra" sobre o próprio aluno (memória estruturada e limitada). */
    public function memory() {
        $user = $this->check_authentication(['student']);
        if (!$user) $this->send_json(false, 'Acesso negado', null, 403);
        $this->release_session_lock();
        $this->send_json(true, 'Memória do tutor', ['memoria' => $this->_ped()->memory((int) $user['user_id'])]);
    }

    /** GET — exportação dos dados do próprio aluno no tutor (LGPD: acesso e portabilidade). */
    public function my_data() {
        $user = $this->check_authentication(['student']);
        if (!$user) $this->send_json(false, 'Acesso negado', null, 403);
        $this->release_session_lock();
        $this->load->library('security_audit');
        $this->security_audit->log('lgpd_exportacao', 'info', ['escopo' => 'tutor'], (int) $user['user_id'], $user['role']);
        $this->send_json(true, 'Seus dados do Tutor IA', $this->_ped()->export((int) $user['user_id']));
    }

    /** POST {confirm: true} — apaga conversas, mensagens, memória, revisões e eventos do próprio aluno (LGPD: eliminação). */
    public function erase() {
        $user = $this->check_authentication(['student']);
        if (!$user) $this->send_json(false, 'Acesso negado', null, 403);
        if ($this->input->method(true) !== 'POST') $this->send_json(false, 'Método não permitido', null, 405);
        $body = json_decode($this->input->raw_input_stream, true) ?? [];
        if (empty($body['confirm'])) $this->send_json(false, 'Confirmação obrigatória', null, 422);
        $this->load->library('security_audit');
        $r = $this->_ped()->erase((int) $user['user_id']);
        $this->security_audit->log('lgpd_eliminacao', 'warning', $r, (int) $user['user_id'], $user['role']);
        $this->send_json(true, 'Seus dados do Tutor IA foram apagados', $r);
    }

    // ── Qualidade do tutor (Engenharia de Avaliação) — só professor/direção/admin ───────────────

    private function _quality_user() {
        $user = $this->check_authentication(['professor', 'diretor_pedagogico', 'admin', 'super_admin']);
        if (!$user) $this->send_json(false, 'Acesso negado', null, 403);
        $this->release_session_lock();
        require_once APPPATH . 'libraries/rag/EvalMetrics.php';
        return $user;
    }

    /** GET — painel: última avaliação (6 métricas), histórico, índice, estatísticas do RAG e qualidade pedagógica real. */
    public function quality() {
        $this->_quality_user();
        $this->load->library('services/TutorQuality_service', null, 'tutorQuality');
        $this->send_json(true, 'Qualidade do tutor', $this->tutorQuality->overview());
    }

    /** GET ?limit= — rastreabilidade das recuperações (material, página, pontuações). Uso interno. */
    public function quality_traces() {
        $this->_quality_user();
        $this->load->library('services/TutorQuality_service', null, 'tutorQuality');
        $this->send_json(true, 'Rastreabilidade', ['traces' => $this->tutorQuality->traces((int) $this->input->get('limit') ?: 25)]);
    }

    /** POST — gera o conjunto de ouro a partir dos materiais indexados. */
    public function quality_generate() {
        $this->_quality_user();
        if ($this->input->method(true) !== 'POST') $this->send_json(false, 'Método não permitido', null, 405);
        $this->load->library('services/EvalDataset_service', null, 'evalDataset');
        $this->send_json(true, 'Conjunto de ouro atualizado', ['created' => $this->evalDataset->generate(), 'dataset' => $this->evalDataset->counts()]);
    }

    /** POST — executa a avaliação de recuperação (sem LLM; ~1 min). Uma por vez. */
    public function quality_run() {
        $user = $this->_quality_user();
        if ($this->input->method(true) !== 'POST') $this->send_json(false, 'Método não permitido', null, 405);
        @set_time_limit(0);
        $running = $this->db->query("SELECT COUNT(*) n FROM eval_runs WHERE finished_at IS NULL AND started_at >= (NOW() - INTERVAL 10 MINUTE)")->row()->n;
        if ((int) $running > 0) $this->send_json(false, 'Já existe uma avaliação em andamento.', null, 409);
        $this->load->library('services/EvalRunner_service', null, 'evalRunner');
        $r = $this->evalRunner->run('retrieval');
        $this->load->library('security_audit');
        $this->security_audit->log('avaliacao_tutor', 'info', ['run_id' => $r['run_id'], 'passed' => $r['summary']['passed']], (int) $user['user_id'], $user['role']);
        $this->send_json(true, $r['summary']['passed'] ? 'Metas atingidas' : 'Há metas abaixo do esperado', $r);
    }

    /** GET — métricas pedagógicas: professor só vê as turmas dele; direção/admin veem tudo. */
    public function metrics() {
        $user = $this->check_authentication(['professor', 'diretor_pedagogico', 'admin', 'super_admin']);
        if (!$user) $this->send_json(false, 'Acesso negado', null, 403);
        $this->release_session_lock();
        $ids = null;
        if ($user['role'] === 'professor') {
            $rows = $this->db->query("SELECT DISTINCT e.student_id FROM enrollments e JOIN classes c ON c.id = e.class_id WHERE c.professor_id = ? AND e.is_active = 1", [(int) $user['user_id']])->result_array();
            $ids = array_map('intval', array_column($rows, 'student_id'));
        }
        $this->send_json(true, 'Métricas do tutor', $this->_ped()->metrics($ids));
    }
}