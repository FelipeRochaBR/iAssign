<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/domain/ExerciseReconstructor.php';

/**
 * TutorIa_service — orquestra o chat do Tutor IA: resolve/cria a conversa,
 * monta o contexto e chama o LLM em PHP — sem o serviço Python.
 *
 * LLM: provedor 'ollama' (padrão, local: llama3.2:3b) via Ollama_client (cURL
 * puro). Outros provedores (anthropic, gemini) passam pelo LLPhant
 * (Llm_chat_factory), que só é carregado sob demanda porque exige PHP >= 8.2.
 *
 * Aluno (diálogo socrático): FractionRag_service faz o RAG sobre os excertos
 * dos PDFs de `didactic_materials` (MaterialRag_service) e a engenharia de
 * contexto (perfil BKT do aluno + estratégia pedagógica + materiais
 * recuperados + exercício + nível de dica), que vira o prompt de sistema.
 * Professor (copiloto): estatísticas de turma/aluno via
 * LlmAnalysis_service::build_context_for_chat.
 *
 * Diferente de LlmAnalysis_service: o chat nunca é cacheado (é conversacional,
 * cada pergunta é uma chamada nova) — só o Diagnóstico IA sob demanda cacheia.
 */
class TutorIa_service {

    const MAX_HISTORY_MESSAGES = 8;
    const LLM_TIME_LIMIT = 320;   // > ollama_timeout (280 s): modelo local em CPU pode ser lento
    // Escada de dicas: sobe 1 nível a cada TURNS_PER_HINT_LEVEL trocas, ou na hora
    // se o aluno pedir explicitamente uma dica/ajuda (máx. FractionRag_service::MAX_HINT_LEVEL).
    const TURNS_PER_HINT_LEVEL = 2;
    const HINT_REQUEST_PATTERN = '/\b(dica|ajuda|não sei|nao sei|hint|help|indice|aide|pista|ayuda|aiuto|suggerimento)\b/iu';
    // Mesmos 5 idiomas de js/i18n/translations.js — a resposta do Tutor IA segue o
    // idioma da interface (enviado pelo frontend via i18n.getLang()), nunca fixo em pt.
    const ALLOWED_LANGUAGES = ['pt', 'en', 'fr', 'es', 'it'];
    // Nº de trocas socráticas antes de sugerir "tentar de novo" — limiar simples,
    // não uma decisão do LLM (turn_count já é mantido por TutorConversation_repository).
    const RETRY_SUGGESTION_TURN_COUNT = 3;

    private $CI;
    private $convRepo;
    private $gameResults;
    private $llmAnalysisRepo;
    private $llmAnalysisService;
    private $recoveryRepo;
    private $rag;
    private $provider;
    private $ollama;
    private $chatFactory = null;   // LLPhant — só para provedores remotos, carregado sob demanda

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->config->load('llphant', false, true);
        $this->CI->load->model('repositories/TutorConversation_repository', 'tutorConvRepo');
        $this->CI->load->model('repositories/GameResult_repository', 'tutorGameResults');
        $this->CI->load->model('repositories/LlmAnalysis_repository', 'tutorLlmAnalysisRepo');
        $this->CI->load->model('repositories/ErrorRecoveryAttempt_repository', 'tutorRecoveryRepo');
        $this->CI->load->library('services/LlmAnalysis_service', null, 'tutorLlmAnalysisService');
        $this->CI->load->library('services/FractionRag_service', null, 'tutorRag');
        $this->CI->load->library('Ollama_client', null, 'tutorOllama');

        $this->convRepo = $this->CI->tutorConvRepo;
        $this->gameResults = $this->CI->tutorGameResults;
        $this->llmAnalysisRepo = $this->CI->tutorLlmAnalysisRepo;
        $this->llmAnalysisService = $this->CI->tutorLlmAnalysisService;
        $this->recoveryRepo = $this->CI->tutorRecoveryRepo;
        $this->rag = $this->CI->tutorRag;
        $this->ollama = $this->CI->tutorOllama;
        $this->provider = (string) ($this->CI->config->item('llphant_default_provider') ?: 'ollama');
    }

    private function _model_name(): string {
        return $this->provider === 'ollama' ? $this->ollama->model_name() : $this->_chat_factory()->model_name();
    }

    private function _chat_factory() {
        if ($this->chatFactory === null) {
            $this->CI->load->library('Llm_chat_factory', null, 'tutorChatFactory');
            $this->chatFactory = $this->CI->tutorChatFactory;
        }
        return $this->chatFactory;
    }

    // ── Aluno: tutor socrático ───────────────────────────────────────────────

    /**
     * Tutor socrático por erros (SocraticTutor_service): só ensina os conceitos que constam dos erros
     * registados do aluno (error_patterns), com RAG privado sobre didactic_materials, avaliação do
     * raciocínio e atualização do estado do erro. $conceptId = conceito escolhido no chat; $opening =
     * o aluno acabou de escolher o conceito e o tutor abre a conversa.
     */
    public function socratic_chat(int $studentId, string $question, ?string $sessionId, ?int $conceptId, ?int $gameResultId, ?string $language = null, bool $opening = false, bool $voice = false): array {
        $this->_socratic()->set_voice($voice);
        return $this->_socratic()->chat($studentId, $question, $sessionId, $conceptId, $gameResultId, $language, $opening);
    }

    /** Explicação (texto) de uma página de material escolhida no menu de materiais. */
    public function explain_page(int $studentId, int $materialId, int $page, ?string $language = null): array {
        return $this->_socratic()->explain_page($studentId, $materialId, $page, $language);
    }

    /** Materiais e páginas encontrados pelo RAG para o conceito (menu do chat). */
    public function concept_materials(int $studentId, int $conceptId, ?string $language = null): array {
        return $this->_socratic()->materials($studentId, $conceptId, $language);
    }

    /** Figura de apoio do conceito escolhido (painel fixo do chat). */
    public function concept_figure(int $studentId, int $conceptId, ?string $language = null): array {
        return $this->_socratic()->figure($studentId, $conceptId, $language);
    }

    /** Lista de erros ainda não superados (e quantos já foram superados) do aluno. */
    public function error_overview(int $studentId): array {
        return $this->_socratic()->overview($studentId);
    }

    private $socratic = null;
    private function _socratic() {
        if ($this->socratic === null) {
            $this->CI->load->library('services/SocraticTutor_service', null, 'tutorSocratic');
            $this->socratic = $this->CI->tutorSocratic;
        }
        return $this->socratic;
    }

    /** Usado por SocraticTutor_service: chamada ao LLM (texto ou JSON) com histórico. */
    public function generate_text(string $systemPrompt, array $messages, float $temperature, ?string $format = null, array $options = []): string {
        return $this->_generate($systemPrompt, $messages, $temperature, $format, $options);
    }

    public function history_messages(int $conversationId): array {
        return $this->_history_messages($conversationId);
    }

    public function model_name(): string {
        return $this->_model_name();
    }

    public function chat(int $studentId, string $question, ?string $sessionId, ?int $gameResultId, ?string $language = null): array {
        $language = $this->_normalize_language($language);
        $conv = $this->_resolve_conversation($studentId, $sessionId, $gameResultId, 'student');

        $exerciseDescription = null;
        $exerciseImage = null;
        $conceptId = null;
        $errorCategory = null;
        $row = null;
        $pattern = null;
        if ($gameResultId !== null) {
            $row = $this->gameResults->find_owned_by_student($gameResultId, $studentId);
            if (!$row) {
                throw new Api_exception('NOT_FOUND', 'Exercício não encontrado ou não pertence a este aluno', 404);
            }
            $exerciseDescription = er_describe($row);
            $exerciseImage = er_describe_image($row); // a figura do jogo em palavras (o Llama só lê texto)
            $pattern = $this->llmAnalysisRepo->find_error_pattern_by_game_result($gameResultId);
            if ($pattern) {
                $conceptId = $pattern['concept_id'] !== null ? (int) $pattern['concept_id'] : null;
                $errorCategory = $pattern['error_category'] ?? null;
            }
        }

        $this->convRepo->save_message($conv['id'], 'student', $question, 'question');

        // Estado do diálogo (antes era decidido pelo grafo LangGraph em Python).
        $turnCountAfter = (int) $conv['turn_count'] + 1;
        $hintLevelAfter = $this->_next_hint_level((int) $conv['hint_level'], $turnCountAfter, $question);

        // RAG + engenharia de contexto: perfil do aluno → materiais → prompt de sistema.
        $ctx = $this->rag->prepare($studentId, $question, [
            'description'    => $exerciseDescription,
            'image'          => $exerciseImage,
            'concept_id'     => $conceptId,
            'error_category' => $errorCategory,
            'game_name'      => $row['game_name'] ?? null,
        ], $language, $hintLevelAfter);

        // Modelos locais pequenos (llama3.2:3b) "esquecem" regras de um prompt de
        // sistema longo: um lembrete curto colado à última mensagem do aluno (só
        // enviado ao LLM, não gravado) melhora muito a obediência.
        $messages = $this->_history_messages($conv['id']);
        $lastIdx = count($messages) - 1;
        if ($lastIdx >= 0 && $messages[$lastIdx]['role'] === 'user') {
            $messages[$lastIdx]['content'] .= "\n\n" . $this->rag->turn_reminder($language, $hintLevelAfter, (bool) $ctx['materials']);
        }

        $response = $this->_generate($ctx['system_prompt'], $messages, 0.3);
        $response = $this->rag->postprocess_socratic($response, $language);

        $this->convRepo->save_message($conv['id'], 'ia', $response, $hintLevelAfter > 0 ? 'hint' : 'guidance');
        $this->convRepo->update_dialogue_state($conv['id'], $hintLevelAfter, $turnCountAfter);
        $this->convRepo->touch($conv['id']);

        // Barra de fração visual: só quando a conversa está escopada a um exercício
        // (er_parse retorna null se o jogo não for suportado ou os valores não puderem
        // ser lidos — nesse caso simplesmente não há visual, sem erro).
        $visualData = $row ? er_parse($row) : null;

        // Sugestão de "tentar de novo": só uma vez por conversa, só quando há um
        // error_pattern real por trás (senão não há o que "recuperar"), e só depois
        // de um número mínimo de trocas socráticas.
        $suggestRetry = false;
        if ($pattern && $turnCountAfter >= self::RETRY_SUGGESTION_TURN_COUNT
            && !$this->recoveryRepo->exists_for_conversation($conv['id'])) {
            $this->recoveryRepo->create((int) $pattern['id'], (int) $conv['id']);
            $suggestRetry = true;
        }

        return [
            'session_id'      => $conv['session_id'],
            'conversation_id' => (int) $conv['id'],
            'response'        => $response,
            'model_used'      => $this->_model_name(),
            'hint_level'      => $hintLevelAfter,
            'mastery_band'    => $ctx['profile']['mastery_band'],
            'focus_concept'   => $ctx['profile']['focus_concept']['label'] ?? null,
            'materials'       => $this->rag->public_materials($ctx['materials']),
            'visual_data'     => $visualData,
            'suggest_retry'   => $suggestRetry,
            'retry_game_name' => $suggestRetry ? ($row['game_name'] ?? null) : null,
            'retry_operator'  => $suggestRetry ? ($row['operator'] ?? null) : null,
            'retry_game_difficulty' => $suggestRetry ? (int) ($row['game_difficulty'] ?? 1) : null,
        ];
    }

    public function history(int $userId, string $sessionId): array {
        $conv = $this->convRepo->find_by_session($sessionId);
        if (!$conv) {
            throw new Api_exception('NOT_FOUND', 'Conversa não encontrada', 404);
        }
        $this->convRepo->assert_owned((int) $conv['id'], $userId);
        $messages = $this->convRepo->messages_for_conversation((int) $conv['id']);
        return [
            'session_id'      => $conv['session_id'],
            'conversation_id' => (int) $conv['id'],
            'concept_id'      => isset($conv['concept_id']) && $conv['concept_id'] !== null ? (int) $conv['concept_id'] : null,
            'messages'        => array_map(fn($m) => [
                'sender_role'  => $m['sender_role'],
                'message'      => $m['message'],
                'message_type' => $m['message_type'],
                'understanding' => $m['understanding'] ?? null,
                'created_at'   => $m['created_at'],
            ], $messages),
        ];
    }

    // ── Professor: copiloto pedagógico ──────────────────────────────────────

    /** @param array $scope ['scope_type' => 'class'|'student'|null, 'scope_id' => int|null] */
    public function professor_chat(int $professorId, string $question, ?string $sessionId, array $scope, ?string $language = null): array {
        $language = $this->_normalize_language($language);
        $conv = $this->_resolve_conversation($professorId, $sessionId, null, 'professor');

        $classContext = null;
        $scopeType = $scope['scope_type'] ?? null;
        $scopeId = $scope['scope_id'] ?? null;
        if ($scopeType === 'class' && $scopeId) {
            $this->llmAnalysisService->assert_can_view_class('professor', $professorId, $scopeId);
            $classContext = $this->_format_class_context($this->llmAnalysisService->build_context_for_chat('class', $scopeId));
        } elseif ($scopeType === 'student' && $scopeId) {
            $this->llmAnalysisService->assert_can_view_student('professor', $professorId, $scopeId);
            $classContext = $this->_format_class_context($this->llmAnalysisService->build_context_for_chat('student', $scopeId));
        }

        $this->convRepo->save_message($conv['id'], 'professor', $question, 'question');

        $langName = FractionRag_service::LANGUAGE_NAMES[$language] ?? FractionRag_service::LANGUAGE_NAMES['pt'];
        $system = "Você é o copiloto pedagógico do iFrações para professores de matemática (frações). " .
            "Dê conselhos diretos, práticos e baseados nos dados fornecidos; não invente números. " .
            "Seja conciso (até 6 frases ou uma lista curta). Responda sempre em {$langName}.";
        if ($classContext) {
            $system .= "\n\n## DADOS DO ESCOPO (calculados pelo sistema)\n" . $classContext;
        }

        $response = $this->_generate($system, $this->_history_messages($conv['id']), 0.4);

        $this->convRepo->save_message($conv['id'], 'ia', $response, 'explanation');
        $this->convRepo->touch($conv['id']);

        return [
            'session_id'      => $conv['session_id'],
            'conversation_id' => (int) $conv['id'],
            'response'        => $response,
            'model_used'      => $this->_model_name(),
        ];
    }

    // ── Internos ─────────────────────────────────────────────────────────────

    /** Normaliza para um dos 5 idiomas suportados pela interface (js/i18n); default 'pt'. */
    private function _normalize_language(?string $language): string {
        $language = strtolower(substr((string) $language, 0, 2));
        return in_array($language, self::ALLOWED_LANGUAGES, true) ? $language : 'pt';
    }

    private function _resolve_conversation(int $userId, ?string $sessionId, ?int $gameResultId, string $participantRole): array {
        if ($sessionId) {
            $conv = $this->convRepo->find_by_session($sessionId);
            if ($conv && (int) $conv['student_id'] === $userId) {
                return $conv;
            }
        }
        $newSessionId = bin2hex(random_bytes(16));
        $id = $this->convRepo->create($userId, $newSessionId, $gameResultId, $participantRole);
        return [
            'id' => $id, 'student_id' => $userId, 'session_id' => $newSessionId,
            'game_result_id' => $gameResultId, 'participant_role' => $participantRole,
            'hint_level' => 0, 'turn_count' => 0,
        ];
    }

    /** Sobe a escada de dicas com o avanço da conversa ou quando o aluno pede ajuda. */
    private function _next_hint_level(int $current, int $turnCount, string $question): int {
        $byTurns = intdiv($turnCount - 1, self::TURNS_PER_HINT_LEVEL);
        $level = max($current, $byTurns);
        if (preg_match(self::HINT_REQUEST_PATTERN, $question)) {
            $level = max($level, $current + 1);
        }
        return min(FractionRag_service::MAX_HINT_LEVEL, $level);
    }

    /**
     * Últimas MAX_HISTORY_MESSAGES mensagens (inclui a pergunta atual, já gravada)
     * como mensagens LLPhant. Mensagens seguidas do mesmo lado são unidas e o
     * histórico começa sempre por 'user' (exigência da API da Anthropic).
     */
    private function _history_messages(int $conversationId): array {
        $all = $this->convRepo->messages_for_conversation($conversationId);
        usort($all, fn($a, $b) => [$a['created_at'], (int) $a['id']] <=> [$b['created_at'], (int) $b['id']]);
        $recent = array_slice($all, -self::MAX_HISTORY_MESSAGES);

        $turns = [];
        foreach ($recent as $m) {
            $role = $m['sender_role'] === 'ia' ? 'assistant' : 'user';
            if (!$turns && $role === 'assistant') continue;
            $last = count($turns) - 1;
            if ($last >= 0 && $turns[$last]['role'] === $role) {
                $turns[$last]['content'] .= "\n" . $m['message'];
            } else {
                $turns[] = ['role' => $role, 'content' => $m['message']];
            }
        }
        return $turns;   // [['role' => 'user'|'assistant', 'content' => …], …]
    }

    /**
     * Chama o LLM com prompt de sistema + histórico; falhas viram 503 LLM_UNAVAILABLE.
     * 'ollama' → Ollama_client (local, PHP puro); outros → LLPhant (sob demanda).
     */
    private function _generate(string $systemPrompt, array $messages, float $temperature, ?string $format = null, array $options = []): string {
        set_time_limit(self::LLM_TIME_LIMIT);
        try {
            if ($this->provider === 'ollama') {
                $response = $this->ollama->chat($systemPrompt, $messages, ['temperature' => $temperature] + $options, $format);
            } else {
                $chat = $this->_chat_factory()->build();
                $chat->setSystemMessage($systemPrompt);
                $chat->setModelOption('temperature', $temperature);
                $llphantMessages = array_map(fn($t) => $t['role'] === 'user'
                    ? \LLPhant\Chat\Message::user($t['content'])
                    : \LLPhant\Chat\Message::assistant($t['content']), $messages);
                $response = trim($chat->generateChat($llphantMessages));
            }
        } catch (Api_exception $e) {
            throw $e;
        } catch (\Throwable $e) {
            log_message('error', 'TutorIa LLM: ' . $e->getMessage());
            throw new Api_exception('LLM_UNAVAILABLE', 'Serviço de IA indisponível no momento', 503);
        }
        if ($response === '') {
            throw new Api_exception('LLM_UNAVAILABLE', 'O serviço de IA não devolveu resposta', 503);
        }
        return $response;
    }

    private function _format_class_context(array $ctx): string {
        $lines = ["Escopo: {$ctx['label']}"];
        foreach ($ctx['concept_stats'] as $s) {
            if ((int) $s['total_attempts'] === 0) continue;
            $lines[] = sprintf(
                // error_rate já vem em % (0-100) de compute_concept_stats() — não multiplicar de novo.
                '- %s: %d tentativas, taxa de erro %s, domínio médio (BKT) %s, %d aluno(s) afetado(s)',
                $s['label'], $s['total_attempts'],
                $s['error_rate'] !== null ? round($s['error_rate'], 1) . '%' : 'n/d',
                $s['avg_p_know'] !== null ? round($s['avg_p_know'], 2) : 'n/d',
                $s['students_affected']
            );
        }
        return implode("\n", $lines);
    }
}
