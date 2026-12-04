<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Ocr_service — OCR de páginas de PDF digitalizado (PDF_IMAGE) com Tesseract.
 *
 *   PDF ──pdftoppm (Poppler)──► PNG da página ──tesseract (TSV)──► texto + confiança média
 *
 * Opcional: se Tesseract/Poppler não estiverem instalados, `available()` devolve false e o indexador
 * mantém a mensagem de erro de sempre. Caminhos configuráveis em config/llphant.php (ocr_*);
 * sem configuração, procura nos locais padrão do Windows.
 */
class Ocr_service {

    /** Idioma do material (pt/en/es/fr/it) → pacote do Tesseract. */
    const LANG_MAP = ['pt' => 'por', 'en' => 'eng', 'es' => 'spa', 'fr' => 'fra', 'it' => 'ita'];

    private $CI;
    private $tesseract;
    private $pdftoppm;
    private $tessdata;
    private $dpi;
    private $tmpDir;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->config->load('llphant', false, true);
        $c = $this->CI->config;
        $this->tesseract = $this->find($c->item('ocr_tesseract_path'), [
            'C:\\Program Files\\Tesseract-OCR\\tesseract.exe',
            'C:\\Program Files (x86)\\Tesseract-OCR\\tesseract.exe',
            '/usr/bin/tesseract', '/usr/local/bin/tesseract',
        ]);
        $this->pdftoppm = $this->find($c->item('ocr_pdftoppm_path'), array_merge(
            $this->glob_winget_poppler(), ['/usr/bin/pdftoppm', '/usr/local/bin/pdftoppm']));
        $this->tessdata = (string) ($c->item('ocr_tessdata_dir') ?: '');
        $this->dpi      = (int) ($c->item('ocr_dpi') ?: 200);
        $this->tmpDir   = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'ifr_ocr';
    }

    public function available(): bool {
        return $this->tesseract !== null && $this->pdftoppm !== null && function_exists('proc_open');
    }

    /** Estado das ferramentas (diagnóstico para o painel/CLI). */
    public function status(): array {
        return ['tesseract' => $this->tesseract, 'pdftoppm' => $this->pdftoppm,
                'tessdata' => $this->tessdata ?: '(padrão)', 'dpi' => $this->dpi, 'available' => $this->available()];
    }

    /**
     * OCR das páginas indicadas.
     * @param int[]|null $pageNumbers null = todas (descobre o total pelo pdftoppm)
     * @return array<int,array{text:string,confidence:float}> [página => resultado]
     */
    public function ocr_pdf(string $absolutePdf, string $language, ?array $pageNumbers = null, int $maxPages = 300): array {
        if (!$this->available()) {
            throw new RuntimeException('OCR indisponível: instale o Tesseract e o Poppler (pdftoppm).');
        }
        if (!is_dir($this->tmpDir) && !@mkdir($this->tmpDir, 0775, true)) {
            throw new RuntimeException('Não foi possível criar a pasta temporária do OCR.');
        }
        $lang = self::LANG_MAP[$language] ?? 'por';
        $langArg = $lang === 'eng' ? 'eng' : $lang . '+eng';
        $prefix = $this->tmpDir . DIRECTORY_SEPARATOR . 'p' . bin2hex(random_bytes(6));

        $args = [$this->pdftoppm, '-r', (string) $this->dpi, '-png'];
        if ($pageNumbers) {
            $first = min($pageNumbers); $last = max($pageNumbers);
            array_push($args, '-f', (string) $first, '-l', (string) min($last, $first + $maxPages - 1));
        } else {
            array_push($args, '-f', '1', '-l', (string) $maxPages);
        }
        array_push($args, $absolutePdf, $prefix);
        $this->run($args, 600);

        $out = [];
        $files = glob($prefix . '-*.png') ?: [];
        natsort($files);
        foreach ($files as $png) {
            if (!preg_match('/-(\d+)\.png$/', $png, $m)) { @unlink($png); continue; }
            $page = (int) $m[1];
            if ($pageNumbers && !in_array($page, $pageNumbers, true)) { @unlink($png); continue; }
            try {
                $out[$page] = $this->recognize($png, $langArg);
            } finally {
                @unlink($png);
            }
        }
        return $out;
    }

    /** @return array{text:string,confidence:float} */
    private function recognize(string $png, string $langArg): array {
        $args = [$this->tesseract, $png, 'stdout', '-l', $langArg, '--psm', '3', 'tsv'];
        if ($this->tessdata !== '') array_splice($args, 1, 0, ['--tessdata-dir', $this->tessdata]);
        $tsv = $this->run($args, 180);
        // Sem a pasta tessdata/configs (instalação com --tessdata-dir próprio) o Tesseract devolve texto simples: aproveita-o.
        if (strpos($tsv, "\t") === false && trim($tsv) !== '') {
            return ['text' => trim($tsv), 'confidence' => 0.0];
        }
        return self::parse_tsv($tsv);
    }

    /** TSV do Tesseract → texto por linha + confiança média das palavras (0–100). */
    public static function parse_tsv(string $tsv): array {
        $lines = preg_split('/\r?\n/', trim($tsv));
        array_shift($lines); // cabeçalho
        $rows = []; $confs = [];
        foreach ($lines as $l) {
            $c = explode("\t", $l);
            if (count($c) < 12) continue;
            $conf = (float) $c[10];
            $word = trim(implode("\t", array_slice($c, 11)));
            if ($conf < 0 || $word === '') continue;
            $key = $c[2] . '.' . $c[3] . '.' . $c[4];          // bloco.parágrafo.linha
            $rows[$key][] = $word;
            $confs[] = $conf;
        }
        $text = []; $prevPar = null;
        foreach ($rows as $key => $words) {
            $par = substr($key, 0, strrpos($key, '.'));
            if ($prevPar !== null && $par !== $prevPar) $text[] = '';
            $text[] = implode(' ', $words);
            $prevPar = $par;
        }
        return ['text' => trim(implode("\n", $text)),
                'confidence' => $confs ? round(array_sum($confs) / count($confs), 1) : 0.0];
    }

    // ── Internos ─────────────────────────────────────────────────────────────

    private function run(array $args, int $timeout): string {
        $cmd = implode(' ', array_map('escapeshellarg', $args));
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) throw new RuntimeException('Falha ao iniciar o processo de OCR.');
        stream_set_blocking($pipes[1], false);
        $stdout = ''; $start = time();
        while (true) {
            $stdout .= stream_get_contents($pipes[1]);
            $st = proc_get_status($proc);
            if (!$st['running']) break;
            if (time() - $start > $timeout) { proc_terminate($proc); throw new RuntimeException('OCR excedeu o tempo limite.'); }
            usleep(50000);
        }
        $stdout .= stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code > 0 && $stdout === '' ) {
            throw new RuntimeException('Erro no OCR: ' . mb_substr(trim($stderr), 0, 200));
        }
        return $stdout;
    }

    private function find($configured, array $candidates): ?string {
        $list = array_filter(array_merge([(string) $configured], $candidates));
        foreach ($list as $p) {
            if ($p !== '' && @is_file($p)) return $p;
        }
        return null;
    }

    private function glob_winget_poppler(): array {
        $base = getenv('LOCALAPPDATA');
        if (!$base) return [];
        $hits = glob($base . '\\Microsoft\\WinGet\\Packages\\oschwartz10612.Poppler*\\poppler-*\\Library\\bin\\pdftoppm.exe') ?: [];
        return $hits;
    }
}
