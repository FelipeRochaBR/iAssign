<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pdf_text_extractor — extrai o texto de um PDF, página a página, com
 * smalot/pdfparser (já presente em vendor/).
 *
 * Carrega só as classes do smalot com um autoloader próprio (PSR-0), sem
 * vendor/autoload.php — o platform_check do Composer exige PHP >= 8.2 e
 * derruba o pedido no XAMPP (PHP 8.0). O smalot em si exige PHP >= 7.1.
 *
 * PDF_IMAGEM (digitalizado): o PDF não tem camada de texto; sem OCR instalado
 * a extração devolve páginas vazias e o indexador marca o material como Erro
 * com uma mensagem explicativa.
 */
class Pdf_text_extractor {

    private static $autoloaderRegistered = false;

    public function __construct() {
        if (!self::$autoloaderRegistered) {
            $base = FCPATH . '../vendor/smalot/pdfparser/src/';
            spl_autoload_register(function ($class) use ($base) {
                if (strpos($class, 'Smalot\\PdfParser\\') !== 0) return;
                $file = $base . str_replace('\\', '/', $class) . '.php';
                if (is_file($file)) require_once $file;
            });
            self::$autoloaderRegistered = true;
        }
    }

    /**
     * @return array<int, string> [nº da página (1..n) => texto]
     * @throws RuntimeException se o ficheiro não puder ser lido/interpretado
     */
    public function pages(string $absolutePath): array {
        if (!is_file($absolutePath) || !is_readable($absolutePath)) {
            throw new RuntimeException('Ficheiro PDF não encontrado no servidor');
        }
        $config = new \Smalot\PdfParser\Config();
        $config->setRetainImageContent(false);       // não carrega imagens em memória
        $config->setDecodeMemoryLimit(64 * 1024 * 1024);

        try {
            $pdf = (new \Smalot\PdfParser\Parser([], $config))->parseFile($absolutePath);
        } catch (\Throwable $e) {
            throw new RuntimeException('Não foi possível ler o PDF: ' . $e->getMessage());
        }

        $out = [];
        foreach ($pdf->getPages() as $i => $page) {
            try {
                $text = $page->getText();
            } catch (\Throwable $e) {
                $text = '';
            }
            $out[$i + 1] = $this->clean($text);
        }
        return $out;
    }

    /** Normaliza espaços, junta hifenização de fim de linha e remove lixo de controlo. */
    public function clean(string $text): string {
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
        }
        $text = preg_replace('/[^\P{C}\n\t]/u', ' ', $text);      // caracteres de controlo
        $text = preg_replace('/(\p{L})-\s*\n\s*(\p{Ll})/u', '$1$2', $text); // hifenização "fra-\nção"
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text);
        $text = preg_replace('/ *\n */u', "\n", $text);
        $text = preg_replace('/\n{3,}/u', "\n\n", $text);
        return trim($text);
    }
}
