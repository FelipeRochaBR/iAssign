<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Config do LLPhant (orquestrador de LLM em PHP para o Tutor Socrático via
 * Neo4j) — camada adicional, em paralelo ao Tutor IA em Python. Provedores
 * nativos no LLPhant: Ollama e Anthropic (Claude). Gemini não tem suporte
 * nativo — implementado via endpoint OpenAI-compatible do Google, sinalizado
 * como experimental (llphant_gemini_experimental).
 */

// Credenciais reais (ex.: chave da Anthropic) ficam isoladas em
// llphant_secrets.php, fora do config principal — inclui só se existir.
$llphant_secret_anthropic_key = null;
$llphant_secrets_file = __DIR__ . '/llphant_secrets.php';
if (file_exists($llphant_secrets_file)) {
    include $llphant_secrets_file;
}

// Padrão: LLM local (Ollama + llama3.2:3b). O caminho 'ollama' do Tutor IA usa
// libraries/Ollama_client.php (HTTP direto, PHP puro) — não depende do LLPhant,
// que exige PHP >= 8.2 (o XAMPP desta máquina roda 8.0).
$config['llphant_default_provider'] = getenv('LLPHANT_PROVIDER') ?: 'ollama'; // ollama | anthropic | gemini_experimental

$config['llphant_ollama_url']   = getenv('OLLAMA_URL') ?: 'http://localhost:11434/api/';
$config['llphant_ollama_model'] = getenv('LLPHANT_OLLAMA_MODEL') ?: 'llama3.2:3b';

// Parâmetros de geração do Tutor IA local (Ollama_client).
$config['ollama_num_ctx']     = 4096;   // janela de contexto (prompt + histórico + resposta)
$config['ollama_num_predict'] = 160;    // máx. de tokens por resposta (curto = mais focado e mais rápido no 3B)
$config['ollama_keep_alive']  = '8h';   // mantém os modelos carregados entre perguntas (um dia de aulas)
$config['ollama_timeout']     = 280;    // segundos (CPU sem GPU pode demorar); manter < 300 s, limite de espera de alguns navegadores

// RAG sobre didactic_materials (MaterialRag_service / MaterialIndexer_service).
// Embeddings são OPCIONAIS: a busca é lexical (BM25) e, se o modelo abaixo
// estiver disponível no Ollama (ex.: `ollama pull nomic-embed-text`), passa a
// ser híbrida (BM25 + similaridade de cosseno). Vazio = desativado.
$config['rag_embedding_model'] = getenv('RAG_EMBEDDING_MODEL') ?: 'nomic-embed-text'; // `ollama pull nomic-embed-text`; '' = desativa
// Se o modelo não estiver no Ollama, embed() devolve null e o RAG segue só com BM25.

// OCR de PDF digitalizado (Ocr_service): Tesseract + Poppler (pdftoppm). Vazio = procura nos locais padrão.
$config['ocr_tesseract_path'] = getenv('OCR_TESSERACT') ?: '';
$config['ocr_pdftoppm_path']  = getenv('OCR_PDFTOPPM') ?: '';
$config['ocr_tessdata_dir']   = getenv('OCR_TESSDATA') ?: (is_dir('C:\\xampp\\tessdata') ? 'C:\\xampp\\tessdata' : '');
$config['ocr_dpi']            = 200;
$config['rag_chunk_chars']     = 900;   // tamanho-alvo de cada excerto
$config['rag_chunk_overlap']   = 150;   // sobreposição entre excertos consecutivos
$config['rag_top_k']           = 3;     // excertos enviados ao LLM por pergunta
$config['rag_excerpt_chars']   = 650;   // máx. de caracteres de cada excerto no prompt

$config['llphant_anthropic_api_key'] = ifr_env('ANTHROPIC_API_KEY') ?: $llphant_secret_anthropic_key;
$config['llphant_anthropic_model']   = getenv('LLPHANT_ANTHROPIC_MODEL') ?: 'claude-3-5-sonnet-20241022'; // literal: este config é lido sem o autoload do LLPhant

// Experimental: Gemini via endpoint OpenAI-compatible do Google — não é suporte
// oficial do LLPhant, pode ter lacunas de streaming/uso reportado.
$config['llphant_gemini_experimental']  = (bool) (getenv('LLPHANT_GEMINI_ENABLED') ?: false);
$config['llphant_gemini_api_key']       = getenv('GEMINI_API_KEY') ?: null;
$config['llphant_gemini_base_url']      = 'https://generativelanguage.googleapis.com/v1beta/openai/';
$config['llphant_gemini_model']         = getenv('LLPHANT_GEMINI_MODEL') ?: 'gemini-1.5-flash';
