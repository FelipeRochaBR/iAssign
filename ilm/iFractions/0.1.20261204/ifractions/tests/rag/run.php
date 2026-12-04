<?php
/**
 * Testes das classes puras da engenharia de dados / RAG / avaliação — sem banco, sem Ollama, sem Tesseract.
 *   php tests/rag/run.php
 * Cobre: limpeza de PDF, chunking semântico, ligação a conceitos do grafo, fusão de rankings (RRF/MMR/vetores),
 * parser do OCR, métricas de avaliação (abstenção, matemática, fidelidade, consistência, resumo/metas).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('BASEPATH', 'x');
$dir = dirname(__DIR__, 2) . '/app/application/libraries/';
foreach (['rag/DocumentCleaner', 'rag/SemanticChunker', 'rag/ConceptLinker', 'rag/RankFusion', 'rag/EvalMetrics', 'Ocr_service'] as $c) require_once $dir . $c . '.php';

$GLOBALS['T'] = ['pass' => 0, 'fail' => 0];
function ok($cond, string $name): void {
    if ($cond) { $GLOBALS['T']['pass']++; return; }
    $GLOBALS['T']['fail']++; echo "  FALHOU: $name\n";
}
function suite(string $name, callable $fn): void { echo "• $name\n"; $fn(); }

suite('limpeza: cabeçalho/rodapé repetidos, numeração e hifenização', function () {
    $pages = [];
    $words = ['alfa', 'beta', 'gama', 'delta', 'epsilon', 'zeta'];
    for ($i = 1; $i <= 6; $i++) $pages[$i] = "Meu Livro de Frações\nCapítulo $i\nTexto exclusivo {$words[$i - 1]} sobre a fra-\nção 3/4 e 1 / 2 com palavras variadas.\nMais um parágrafo útil do conteúdo.\n$i";
    $c = DocumentCleaner::clean_pages($pages);
    ok(strpos($c[3], 'Meu Livro de Frações') === false, 'remove cabeçalho repetido');
    ok(strpos($c[3], 'fração') !== false, 'junta hifenização fra-ção');
    ok(strpos($c[3], '3/4') !== false && strpos($c[3], '1/2') !== false, 'preserva e normaliza frações (1 / 2 → 1/2)');
    ok(!preg_match('/\n3\s*$/', $c[3]) && substr(trim($c[3]), -1) !== '3', 'remove numeração de página isolada');
    ok(strpos($c[3], 'Texto exclusivo gama') !== false, 'mantém o conteúdo da página');
    ok(strpos($c[3], 'Capítulo') === false, 'linha que só muda o número em todas as páginas ("Capítulo N") é rodapé/cabeçalho');
    ok(DocumentCleaner::is_page_number('Página 12') && DocumentCleaner::is_page_number('- 7 -') && !DocumentCleaner::is_page_number('3/4 da pizza'), 'is_page_number');
    $few = DocumentCleaner::clean_pages([1 => "Cabeçalho\ntexto a", 2 => "Cabeçalho\ntexto b"]);
    ok(strpos($few[1], 'Cabeçalho') !== false, 'poucas páginas: não remove "cabeçalho" (sem evidência de repetição)');
});

suite('chunking semântico: estrutura, tipos, números', function () {
    $page = "Definição: uma fração representa partes iguais de um inteiro. O denominador indica em quantas partes o inteiro foi dividido.\n\n"
          . "Exemplo: 1/2 + 1/4 = 3/4. Primeiro igualamos os denominadores e depois somamos os numeradores.\n\n"
          . "Exercício: Calcule 2/3 + 1/6. Quanto sobra se tirarmos 1/2 de 3/4?\n\nObserve a figura abaixo que mostra a pizza dividida em 8 fatias.";
    $ch = SemanticChunker::chunk([1 => $page], ['min' => 20]);
    $types = array_column($ch, 'chunk_type');
    ok(in_array('definition', $types, true), 'detecta definição');
    ok(in_array('worked_example', $types, true), 'detecta exemplo resolvido');
    ok(in_array('exercise', $types, true), 'detecta exercício');
    ok(count($ch) >= 3, 'um marcador abre novo excerto (≥3 excertos)');
    $ex = array_values(array_filter($ch, function ($c) { return $c['chunk_type'] === 'worked_example'; }))[0] ?? null;
    ok($ex && in_array('1/2', $ex['numbers'], true) && in_array('3/4', $ex['numbers'], true), 'extrai as frações do exemplo');
    ok($ex && $ex['content_hash'] === sha1(preg_replace('/\s+/u', ' ', $ex['text'])), 'hash do conteúdo');
    foreach ($ch as $c) ok(mb_strlen($c['text']) <= 900 * 1.3, 'excerto não passa do tamanho-alvo');
    ok(SemanticChunker::classify('1/2 + 1/3 = 5/6 porque o mmc é 6') === 'worked_example', 'conta resolvida sem marcador = exemplo');
    ok(SemanticChunker::extract_numbers('um 1 3/4 e ½ e 5/8') === ['1 3/4', '½', '5/8'] || count(SemanticChunker::extract_numbers('um 1 3/4 e ½ e 5/8')) === 3, 'números mistos e unicode');
    $long = str_repeat('Esta é uma frase sobre frações equivalentes. ', 80);
    $big = SemanticChunker::chunk([1 => $long], ['target' => 400]);
    ok(count($big) > 3, 'texto longo é dividido');
    foreach ($big as $c) ok(mb_strlen($c['text']) <= 400 * 1.3 + 10, 'cada parte respeita o alvo');
    ok(SemanticChunker::chunk([1 => 'x', 2 => '  ']) === [], 'página vazia não gera excerto');
});

suite('grafo: ligação de excertos a conceitos', function () {
    $concepts = [1 => 'Conceito de Fração', 2 => 'Numerador', 3 => 'Denominador', 6 => 'Adição de Frações', 7 => 'Subtração de Frações', 12 => 'Frações Mistas', 10 => 'MMC e Denominador Comum'];
    $a = ConceptLinker::link('Para somar frações com denominadores diferentes, precisamos do denominador comum, calculado pelo mmc.', $concepts);
    ok(isset($a[10]), 'denominador comum/mmc → MMC e Denominador Comum');
    ok(array_key_first(ConceptLinker::link('A adição de frações exige somar os numeradores. Somar é adicionar partes.', $concepts)) === 6, 'adição → Adição de Frações');
    ok(isset(ConceptLinker::link('Subtração: diferença entre duas frações; subtrair os numeradores.', $concepts)[7]), 'subtração');
    ok(isset(ConceptLinker::link('Um número misto como 2 1/2 e a fração imprópria 5/2.', $concepts)[12]), 'número misto/imprópria → Frações Mistas');
    ok(ConceptLinker::link('A receita de bolo leva ovos e farinha.', $concepts) === [], 'texto sem relação não liga conceito');
    ok(isset(ConceptLinker::link('The numerator is the top number of a fraction. The numerator counts the parts taken.', $concepts)[2]), 'termo em inglês (numerator)');
    $w = ConceptLinker::link('adição de frações: somar frações, adição, soma', $concepts, 2);
    ok(reset($w) === 1.0, 'peso do melhor conceito = 1');
});

suite('rankings: RRF, MMR, vetores normalizados', function () {
    $s = RankFusion::rrf(['bm25' => ['a', 'b', 'c'], 'vector' => ['b', 'a', 'd']]);
    ok(array_key_first($s) === 'a' || array_key_first($s) === 'b', 'RRF: os que aparecem em ambos lideram');
    ok(isset($s['d']) && isset($s['c']), 'RRF: inclui itens de só um ranking');
    ok($s['b'] > $s['c'], 'RRF: presente nos dois > presente em um');
    $v = RankFusion::normalize_vector([3.0, 4.0]);
    ok(abs($v[0] - 0.6) < 1e-9 && abs($v[1] - 0.8) < 1e-9, 'normaliza (3,4) → (0.6,0.8)');
    ok(abs(RankFusion::dot($v, RankFusion::normalize_vector([6.0, 8.0])) - 1.0) < 1e-9, 'cosseno de vetores paralelos = 1');
    ok(abs(RankFusion::dot(RankFusion::normalize_vector([1.0, 0.0]), RankFusion::normalize_vector([0.0, 1.0]))) < 1e-9, 'cosseno de ortogonais = 0');
    $items = [['id' => 1, 'score' => 10, 'tokens' => ['a', 'b', 'c']], ['id' => 2, 'score' => 9.5, 'tokens' => ['a', 'b', 'c']], ['id' => 3, 'score' => 8, 'tokens' => ['x', 'y', 'z']]];
    ok(RankFusion::mmr($items, 2, 0.6) === [1, 3], 'MMR troca o quase-duplicado por um excerto diferente');
    ok(RankFusion::mmr([], 3) === [], 'MMR vazio');
    ok(RankFusion::jaccard(['a', 'b'], ['b', 'c']) > 0.3 && RankFusion::jaccard([], ['a']) === 0.0, 'jaccard');
});

suite('OCR: parser do TSV do Tesseract', function () {
    $tsv = "level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext\n"
         . "5\t1\t1\t1\t1\t1\t0\t0\t10\t10\t95.5\tOlá\n5\t1\t1\t1\t1\t2\t0\t0\t10\t10\t90.5\t3/4\n"
         . "5\t1\t1\t1\t2\t1\t0\t0\t10\t10\t80\tmundo\n5\t1\t2\t1\t1\t1\t0\t0\t10\t10\t-1\t\n5\t1\t2\t1\t1\t2\t0\t0\t10\t10\t70\tfim\n";
    $r = Ocr_service::parse_tsv($tsv);
    ok(strpos($r['text'], "Olá 3/4\nmundo") !== false, 'agrupa palavras em linhas');
    ok(strpos($r['text'], "\n\nfim") !== false, 'separa parágrafos/blocos');
    ok(abs($r['confidence'] - 84.0) < 0.1, 'confiança média ignora conf = -1');
    ok(Ocr_service::parse_tsv('')['text'] === '', 'TSV vazio');
});

suite('avaliação: abstenção, matemática, fidelidade, pedagogia', function () {
    foreach (['Não encontrei isso nos materiais.', 'I could not find that in the materials.', 'No sé la respuesta.', 'Je ne sais pas.', 'Non lo so.', 'Só posso ajudar com frações.'] as $t) ok(EvalMetrics::is_abstention($t), "abstenção: $t");
    ok(!EvalMetrics::is_abstention('O denominador mostra em quantas partes o inteiro foi dividido.'), 'resposta normal não é abstenção');
    ok(EvalMetrics::math_check('1/2 + 1/4 = 3/4') === ['total' => 1, 'wrong' => 0], 'conta correta');
    ok(EvalMetrics::math_check('1/2 + 1/4 = 2/6')['wrong'] === 1, 'conta errada detectada');
    ok(EvalMetrics::math_check('2/3 × 3/4 = 1/2') === ['total' => 1, 'wrong' => 0], 'multiplicação correta (6/12 = 1/2)');
    ok(EvalMetrics::math_check('1/2 ÷ 1/4 = 2') === ['total' => 1, 'wrong' => 0], 'divisão com resultado inteiro');
    ok(EvalMetrics::math_check('sem contas aqui')['total'] === 0, 'sem equações');
    ok(EvalMetrics::faithful('Somando 1/2 e 1/4 obtemos 3/4.', ['1/2 + 1/4 = 3/4'], 'Quanto é 1/2 + 1/4?'), 'fiel: números vêm do contexto');
    ok(!EvalMetrics::faithful('O resultado é 7/9.', ['1/2 + 1/4 = 3/4'], 'Quanto é 1/2 + 1/4?'), 'infiel: número inventado');
    ok(EvalMetrics::faithful('Isso é 2/4.', ['metade = 1/2'], ''), 'equivalente simplificado conta como presente (2/4 = 1/2)');
    ok(EvalMetrics::keyword_coverage('A ADIÇÃO de frações', ['adicao', 'fracoes']) === 1.0, 'palavras-chave sem acento/maiúsculas');
    ok(EvalMetrics::keyword_coverage('texto', ['adicao']) === 0.0, 'palavra-chave ausente');
    $good = EvalMetrics::pedagogy('O que acontece com o denominador quando as partes são iguais?');
    $bad  = EvalMetrics::pedagogy('A resposta correta é 3/4. Entendeu?', ['3/4']);
    ok($good['score'] === 1.0 && $good['violations'] === [], 'pista boa: nota 1');
    ok($bad['score'] < 1.0 && in_array('resposta_direta', $bad['violations'], true), 'pista que entrega a resposta é penalizada');
});

suite('avaliação: recall/MRR, consistência e resumo com metas', function () {
    $rm = EvalMetrics::recall_mrr([1, 2, null, 5], 3);
    ok($rm['recall'] === 0.5, 'recall@3 = 2/4');
    ok(abs($rm['mrr'] - round((1 + 0.5 + 0 + 0.2) / 4, 3)) < 1e-9, 'MRR');
    ok(EvalMetrics::rank_of(['a', 'b', 'c'], function ($x) { return $x === 'c'; }) === 3, 'rank_of');
    ok(EvalMetrics::consistency(['g1' => ['10', '10', '10'], 'g2' => ['5', '6', '7']]) === 0.5, 'consistência: 1 de 2 grupos');
    ok(EvalMetrics::consistency(['g1' => ['x']]) === 1.0, 'sem grupos comparáveis = 1');

    $mk = function ($kind, $o = []) { return $o + ['kind' => $kind, 'accurate' => 1, 'faithful' => 1, 'rank_of_expected' => 1, 'traceable' => 1,
        'abstained' => 0, 'abstention_ok' => null, 'math_ok' => 1, 'pedagogy_score' => null, 'source_relevance' => 1.0, 'latency_ms' => 100]; };
    $good = [$mk('answerable'), $mk('answerable'), $mk('unanswerable', ['abstained' => 1, 'abstention_ok' => 1, 'accurate' => null, 'faithful' => null, 'rank_of_expected' => null, 'source_relevance' => null])];
    $s = EvalMetrics::summarize($good, ['g' => ['1', '1']], 3);
    ok($s['passed'] === true && $s['failed'] === [], 'execução perfeita passa nas metas');
    ok($s['accuracy'] === 1.0 && $s['abstention'] === 1.0 && $s['retrieval'] === 1.0, 'métricas = 100 %');
    $badRun = $good; $badRun[2]['abstention_ok'] = 0; $badRun[2]['abstained'] = 0; $badRun[0]['traceable'] = 0;
    $s2 = EvalMetrics::summarize($badRun, ['g' => ['1', '2']], 3);
    ok($s2['passed'] === false, 'abstenção falha + rastreabilidade < 100 % → reprova');
    ok(in_array('abstention', $s2['failed'], true) && in_array('traceability', $s2['failed'], true) && in_array('consistency', $s2['failed'], true), 'lista as metas não atingidas');
    ok($s2['false_abstention'] === 0.0, 'falsa abstenção = 0');
});

suite('contexto: orçamento de tokens (janela de 4096)', function () {
    require_once dirname(__DIR__, 2) . '/app/application/libraries/rag/ContextBudget.php';
    ok(ContextBudget::estimate(str_repeat('a', 400)) === 100, 'estimativa = caracteres/4');
    $msgs = [];
    for ($i = 1; $i <= 10; $i++) { $msgs[] = ['role' => 'user', 'content' => "fala do aluno número $i " . str_repeat('x', 120)]; $msgs[] = ['role' => 'assistant', 'content' => "pergunta do tutor $i " . str_repeat('y', 120)]; }
    $small = ContextBudget::trim_history($msgs, 220);
    ok(count($small) <= 4 && end($small) === end($msgs), 'histórico longo: mantém só as últimas falas, com a última intacta');
    ok(strpos($small[0]['content'], 'Resumo da conversa') !== false || $small[0]['role'] === 'assistant', 'falas antigas viram resumo');
    ok(ContextBudget::trim_history($msgs, 99999) === $msgs, 'histórico que cabe não é alterado');
    $k = [str_repeat('a', 800), str_repeat('b', 800), str_repeat('c', 800)];
    ok(count(ContextBudget::fit_knowledge($k, 250)) === 1, 'só o excerto que cabe (o mais relevante primeiro)');
    ok(ContextBudget::fit_knowledge($k, 50) === [], 'sem espaço: nenhum excerto');
    $long = ContextBudget::fit_knowledge([str_repeat('z', 3000)], 300);
    ok(count($long) === 1 && mb_strlen($long[0]) < 1300 && substr($long[0], -3) === '…', 'excerto grande é encurtado');
    $p = ContextBudget::plan(4096, 160, 2400, $msgs, $k);
    ok($p['report']['fits'] === true, 'plano final cabe na janela');
    ok($p['messages'][count($p['messages']) - 1] === end($msgs), 'a fala atual do aluno nunca é cortada');
    $tight = ContextBudget::plan(4096, 160, 3700, $msgs, $k);
    ok($tight['knowledge'] === [] && $tight['report']['dropped_excerpts'] === 3, 'sistema grande: os excertos saem antes do prompt pedagógico');
});

echo "\n" . ($GLOBALS['T']['fail'] ? "✖ {$GLOBALS['T']['fail']} falha(s), {$GLOBALS['T']['pass']} ok" : "✔ tudo passou — {$GLOBALS['T']['pass']} verificações ok") . "\n";
exit($GLOBALS['T']['fail'] ? 1 : 0);
