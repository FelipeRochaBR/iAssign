<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/domain/ErrorClassifier.php'; // EC_GAME_CONCEPT_LABELS: jogo → operação → conceitos

/**
 * GameKnowledge_service — conhecimento dos JOGOS como fonte do tutor socrático.
 *
 * Além dos PDFs de `didactic_materials` (RAG), o tutor explica "conforme o jogo que o aluno jogou":
 * a documentação de cada jogo em js/games/*.js (personagem, tema, conceito, como as frações são
 * representadas, modos A/B, operações e dificuldades) é lida direto dos arquivos:
 *
 *   circleOne.js · squareOne.js · squareTwo.js · scaleOne.js · fractionKit.js ·
 *   squareThree.js · squareFour.js · planeOne.js · mixedOne.js
 *
 * Assim o tutor ensina com a mesma situação e a mesma figura que o aluno viu (o trator e os blocos, a
 * pipa e os arcos, as faixas da horta, a fita da padaria, o mapa do tesouro, as barras de chocolate)
 * e cobre assuntos que os PDFs não trazem (ex.: frações no plano). É conhecimento privado do tutor:
 * nunca é mostrado ao aluno como arquivo ou código.
 */
class GameKnowledge_service {

    const GAMES_DIR = 'js/games/';
    const MAX_CHARS = 1100;

    /** Apresentação em linguagem de aluno de cada jogo + arquivo da documentação. */
    const GAMES = [
        'squareOne'   => ['file' => 'squareOne.js',   'title' => 'Quadriláteros I (o trator na quinta)',          'kind' => 'soma e subtração com blocos'],
        'circleOne'   => ['file' => 'circleOne.js',   'title' => 'Círculos I (a pipa)',                           'kind' => 'soma e subtração com círculos e arcos'],
        'squareTwo'   => ['file' => 'squareTwo.js',   'title' => 'Quadriláteros II (retângulos equivalentes)',   'kind' => 'equivalência de frações'],
        'scaleOne'    => ['file' => 'scaleOne.js',    'title' => 'Balança (blocos de gelo)',                      'kind' => 'comparar frações pelo peso'],
        'squareThree' => ['file' => 'squareThree.js', 'title' => 'Quadriláteros III (a horta)',                   'kind' => 'multiplicação de frações'],
        'squareFour'  => ['file' => 'squareFour.js',  'title' => 'Quadriláteros IV (a padaria)',                  'kind' => 'divisão de frações'],
        'planeOne'    => ['file' => 'planeOne.js',    'title' => 'Plano I (o mapa do tesouro)',                   'kind' => 'frações no plano cartesiano'],
        'mixedOne'    => ['file' => 'mixedOne.js',    'title' => 'Misto I (as barras de chocolate)',              'kind' => 'números mistos e frações impróprias'],
    ];

    /** scaleOne está desativado (todo o código comentado): descrição fixa. */
    const SCALE_ONE = 'Jogo da balança (desativado no menu): blocos de gelo com frações são pesados nos dois pratos; o aluno compara qual lado pesa mais, ou se há equilíbrio, para comparar frações.';

    private static $cache = [];

    /**
     * Textos de conhecimento dos jogos relevantes: primeiro os dos jogos em que o aluno errou,
     * depois os que trabalham o mesmo conceito. Cada item: ['game' => nome, 'text' => ...].
     * @param array $errors linhas de StudentContext_service::build()['errors']
     */
    public function for_errors(array $errors, string $conceptLabel, int $max = 2): array {
        $names = [];
        foreach ($errors as $e) {
            if (!empty($e['game_name'])) $names[$e['game_name']] = true;
        }
        foreach ($this->games_for_concept($conceptLabel) as $g) $names[$g] = true;

        $out = [];
        foreach (array_keys($names) as $name) {
            $text = $this->describe($name);
            if ($text) $out[] = ['game' => $name, 'text' => $text];
            if (count($out) >= $max) break;
        }
        return $out;
    }

    /** Jogos que trabalham o conceito (pelo mapa do classificador de erros). */
    public function games_for_concept(string $conceptLabel): array {
        $games = [];
        foreach (EC_GAME_CONCEPT_LABELS as $game => $ops) {
            foreach ($ops as $labels) {
                if (in_array($conceptLabel, $labels, true)) { $games[$game] = true; break; }
            }
        }
        return array_keys($games);
    }

    /** Descrição do jogo (título, tema, conceito, representação, modos, operações, dificuldades). */
    public function describe(string $gameName): ?string {
        if (!isset(self::GAMES[$gameName])) return null;
        if (array_key_exists($gameName, self::$cache)) return self::$cache[$gameName];

        $meta = self::GAMES[$gameName];
        $head = "Jogo «{$meta['title']}» — trabalha {$meta['kind']}.";
        if ($gameName === 'scaleOne') {
            return self::$cache[$gameName] = $head . ' ' . self::SCALE_ONE;
        }
        $doc = $this->_doc_header(FCPATH . '../' . self::GAMES_DIR . $meta['file']);
        $text = $doc !== '' ? $head . "\n" . $doc : $head;
        $text = trim(preg_replace('/[ \t]+/u', ' ', $text));
        if (mb_strlen($text) > self::MAX_CHARS) $text = mb_substr($text, 0, self::MAX_CHARS) . '…';
        return self::$cache[$gameName] = $text;
    }

    /** Ferramentas comuns dos jogos novos (documentação de fractionKit.js). */
    public function toolkit(): string {
        if (isset(self::$cache['_kit'])) return self::$cache['_kit'];
        $f = FCPATH . '../' . self::GAMES_DIR . 'fractionKit.js';
        $out = '';
        if (is_file($f) && preg_match('~/\*{2,}\s*\n\s*\*\s*fractionKit\.js(.*?)\*{2,}/~s', (string) file_get_contents($f, false, null, 0, 3000), $m)) {
            $out = $this->_clean_doc($m[1]);
        }
        return self::$cache['_kit'] = $out;
    }

    // ── Internos ─────────────────────────────────────────────────────────────

    /** Primeiro bloco de documentação "[GAME STATE]" do arquivo, sem os diagramas ASCII. */
    private function _doc_header(string $file): string {
        if (!is_file($file)) return '';
        $src = (string) file_get_contents($file, false, null, 0, 6000);
        if (!preg_match('~/\*\*\s*\[GAME STATE\](.*?)\*/~s', $src, $m)) return '';
        return $this->_clean_doc($m[1]);
    }

    private function _clean_doc(string $block): string {
        $lines = [];
        foreach (preg_split('/\R/', $block) as $line) {
            $line = trim(preg_replace('/^\s*\*+\s?/', '', $line));
            if ($line === '' || $line === '@namespace') continue;
            if (preg_match('/=\s*game(Name|Mode|Operation|Difficulty)\b/', $line)) continue; // linhas do diagrama
            if (preg_match('/^[\.\/\\\\|\s,]+$/', $line)) continue;                         // só traços do diagrama
            if (preg_match('/^Requires\b/i', $line)) continue;
            $lines[] = $line;
        }
        return implode("\n", $lines);
    }
}
