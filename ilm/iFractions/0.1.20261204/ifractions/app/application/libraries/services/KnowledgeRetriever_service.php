<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * KnowledgeRetriever_service — "Knowledge Retriever (RAG)" do tutor socrático.
 *
 * Pesquisa em `didactic_materials` (excertos indexados em `ia_knowledge_chunks`, via
 * FractionRag_service → MaterialRag_service, BM25 + reforço por tema/idioma/nível) os conteúdos
 * que explicam o conceito do erro. Reaproveita a recuperação que já existia no projeto.
 *
 * O conhecimento recuperado é PRIVADO: serve só para fundamentar cientificamente as explicações
 * do tutor. Nunca sai daqui com título, autor, página, link ou referência — `digest()` devolve
 * apenas o texto, e `source_titles()` existe só para o filtro que apaga qualquer menção a
 * documentos na resposta (PedagogicalContext_service::sanitize).
 */
class KnowledgeRetriever_service {

    private $CI;
    private $rag;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->library('services/FractionRag_service', null, 'krRag');
        $this->rag = $this->CI->krRag;
    }

    /**
     * Excertos relevantes para explicar o conceito (pergunta do aluno + descrição do erro + conceito
     * e pré-requisitos frágeis do perfil).
     * @param array $profile saída de FractionRag_service::build_learner_profile (focado no conceito)
     * @return array excertos completos (uso interno)
     */
    public function retrieve(array $profile, string $question, ?string $errorDescription, string $language): array {
        $exercise = ['description' => $errorDescription];
        return $this->rag->retrieve($profile, $question, $exercise, $language);
    }

    /**
     * Texto limpo dos excertos, sem cabeçalhos, títulos nem páginas: é o "conhecimento de apoio".
     * @return string[]
     */
    public function digest(array $excerpts, int $maxChars = 650): array {
        $out = [];
        foreach ($excerpts as $e) {
            $text = preg_replace('/^\[[^\]]*\]\s*/u', '', (string) $e['text']); // cabeçalho técnico "[título — p. N]"
            $text = trim(preg_replace('/\s+/u', ' ', $text));
            if ($text === '') continue;
            $out[] = mb_strlen($text) > $maxChars ? mb_substr($text, 0, $maxChars) . '…' : $text;
        }
        return $out;
    }

    /**
     * Busca para o MENU do chat: mais páginas (até 8, 4 por material) onde o assunto e o exercício errado aparecem.
     */
    public function menu_materials(array $profile, string $conceptLabel, ?string $errorDescription, string $language, string $question = ''): array {
        $query = trim($question . ' ' . $conceptLabel . ' ' . $errorDescription . ' ' . $conceptLabel);
        $found = $this->CI->ragMaterialSearch->search([
            'query' => $query, 'focus_label' => $conceptLabel, 'language' => $language,
            'fallback_language' => $language === 'pt' ? 'en' : 'pt', 'mastery_band' => $profile['mastery_band'] ?? '',
            'limit' => 8, 'per_material' => 4,
        ]);
        return $this->public_list($found);
    }

    /**
     * Materiais da disciplina para o menu do chat: por material, as páginas onde o RAG encontrou o assunto
     * (cada página com link que abre o PDF nela) e se a página tem figura. É o que o aluno vê à esquerda do chat.
     * @return array<int, array{id:int,title:string,author:?string,language:string,pages:array<int,array{n:int,url:string,figure:bool}>}>
     */
    public function public_list(array $excerpts): array {
        $out = [];
        foreach ($excerpts as $e) {
            $id = (int) $e['material_id'];
            $page = (int) $e['page_number'];
            if (!isset($out[$id])) {
                $out[$id] = [
                    'id' => $id, 'title' => $e['title'], 'author' => $e['author'] ?? null, 'language' => $e['language'],
                    'file_url' => static_url($e['file_path']), 'pages' => [],
                ];
            }
            $out[$id]['pages'][$page] = [
                'n' => $page, 'url' => static_url($e['file_path']) . '#page=' . $page,
                'figure' => FractionRag_service::mentions_figure((string) $e['text']) || !empty($out[$id]['pages'][$page]['figure']),
            ];
        }
        foreach ($out as &$m) { ksort($m['pages']); $m['pages'] = array_values($m['pages']); }
        unset($m);
        return array_values($out);
    }

    /** Títulos e autores dos documentos usados — só para o filtro que os apaga da resposta. */
    public function source_titles(array $excerpts): array {
        $titles = [];
        foreach ($excerpts as $e) {
            foreach (['title', 'author'] as $k) {
                if (!empty($e[$k])) $titles[] = (string) $e[$k];
            }
        }
        return array_values(array_unique($titles));
    }
}
