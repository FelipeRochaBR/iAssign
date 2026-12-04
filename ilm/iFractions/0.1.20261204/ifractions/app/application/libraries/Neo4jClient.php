<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Neo4jClient — cliente mínimo da API HTTP transacional do Neo4j
 * (POST /db/{database}/tx/commit), só com cURL + JSON.
 *
 * Substitui o wrapper sobre laudis/neo4j-php-client: o vendor/ do Composer
 * exige PHP >= 8.2 e o XAMPP roda 8.0, então qualquer require do autoload era
 * fatal e o Neo4j nunca chegava a ser usado. Mantém a mesma interface usada
 * por Neo4jKnowledgeGraph_service (run() → resultado com count()/first()/
 * foreach, e cada linha com get('coluna')).
 *
 * Disponibilidade: se o servidor não responder, a falha fica em cache por
 * DOWN_CACHE_SECONDS — a gravação de cada jogada (Save.php) não espera de novo
 * pelo timeout de conexão a cada tentativa.
 */
class Neo4jClient {

    const DOWN_CACHE_SECONDS = 60;
    const CONNECT_TIMEOUT    = 2;
    const QUERY_TIMEOUT      = 20;

    private $endpoint;
    private $auth;
    private static $available = null;

    public function __construct() {
        $ci =& get_instance();
        $ci->config->load('neo4j', TRUE);

        $http = $ci->config->item('neo4j_http_url', 'neo4j');
        if (!$http) {
            // Deriva a URL HTTP da bolt:// configurada (mesmo host, porta 7474).
            $bolt = $ci->config->item('neo4j_uri', 'neo4j') ?: 'bolt://127.0.0.1:7687';
            $host = parse_url($bolt, PHP_URL_HOST) ?: '127.0.0.1';
            $http = "http://{$host}:7474";
        }
        $db = $ci->config->item('neo4j_database', 'neo4j') ?: 'neo4j';
        $this->endpoint = rtrim($http, '/') . '/db/' . rawurlencode($db) . '/tx/commit';
        $this->auth = ($ci->config->item('neo4j_user', 'neo4j') ?: 'neo4j') . ':' . ($ci->config->item('neo4j_password', 'neo4j') ?: '');
    }

    /** Executa um statement Cypher. Lança RuntimeException se o Neo4j estiver indisponível ou a query falhar. */
    public function run(string $cypher, array $params = []): Neo4jHttpResult {
        return $this->runMany([[$cypher, $params]])[0];
    }

    /**
     * Vários statements numa única transação (tudo ou nada).
     * @param array $statements [[cypher, params], ...]
     * @return Neo4jHttpResult[]
     */
    public function runMany(array $statements): array {
        if (!$this->isAvailable()) {
            throw new RuntimeException('Neo4j indisponível');
        }
        $payload = ['statements' => array_map(function ($s) {
            $st = ['statement' => $s[0], 'resultDataContents' => ['row']];
            if (!empty($s[1])) $st['parameters'] = $s[1];
            return $st;
        }, $statements)];

        $resp = $this->_post($payload, self::QUERY_TIMEOUT);
        if (!empty($resp['errors'])) {
            $e = $resp['errors'][0];
            throw new RuntimeException('Neo4j: ' . ($e['code'] ?? '') . ' — ' . ($e['message'] ?? 'erro'));
        }
        return array_map(function ($r) { return new Neo4jHttpResult($r['columns'] ?? [], $r['data'] ?? []); }, $resp['results'] ?? []);
    }

    public function writeTransaction(callable $work) { return $work($this); }
    public function readTransaction(callable $work)  { return $work($this); }

    public function verifyConnectivity(): bool {
        self::$available = null;
        @unlink($this->_down_flag());
        return $this->isAvailable();
    }

    /** true se o Neo4j responde (resultado guardado por requisição e, se estiver fora do ar, por 60 s em disco). */
    public function isAvailable(): bool {
        if (self::$available !== null) return self::$available;

        $flag = $this->_down_flag();
        if (is_file($flag) && (time() - filemtime($flag)) < self::DOWN_CACHE_SECONDS) {
            return self::$available = false;
        }
        try {
            $resp = $this->_post(['statements' => [['statement' => 'RETURN 1']]], 5);
            self::$available = empty($resp['errors']);
        } catch (\Throwable $e) {
            self::$available = false;
        }
        if (self::$available) {
            @unlink($flag);
        } else {
            @touch($flag);
        }
        return self::$available;
    }

    private function _down_flag(): string {
        return APPPATH . 'cache/neo4j_down.flag';
    }

    private function _post(array $payload, int $timeout): array {
        $ch = curl_init($this->endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json;charset=UTF-8'],
            CURLOPT_USERPWD        => $this->auth,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
            CURLOPT_TIMEOUT        => $timeout,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            throw new RuntimeException("Neo4j HTTP indisponível: {$err}");
        }
        if ($code === 401) {
            throw new RuntimeException('Neo4j: usuário ou senha inválidos (config/neo4j.php)');
        }
        $json = json_decode($body, true);
        if (!is_array($json)) {
            throw new RuntimeException("Neo4j respondeu HTTP {$code} com corpo inválido");
        }
        return $json;
    }
}

/** Resultado de um statement: Countable + iterável; cada linha é um Neo4jHttpRow. */
class Neo4jHttpResult implements IteratorAggregate, Countable {
    private $rows = [];

    public function __construct(array $columns, array $data) {
        foreach ($data as $d) {
            $this->rows[] = new Neo4jHttpRow(array_combine($columns, $d['row'] ?? array_fill(0, count($columns), null)) ?: []);
        }
    }

    public function count(): int { return count($this->rows); }

    public function first(): ?Neo4jHttpRow { return $this->rows[0] ?? null; }

    public function getIterator(): ArrayIterator { return new ArrayIterator($this->rows); }

    public function toArray(): array { return array_map(function ($r) { return $r->toArray(); }, $this->rows); }
}

class Neo4jHttpRow {
    private $values;
    public function __construct(array $values) { $this->values = $values; }
    public function get(string $key) { return $this->values[$key] ?? null; }
    public function toArray(): array { return $this->values; }
}
