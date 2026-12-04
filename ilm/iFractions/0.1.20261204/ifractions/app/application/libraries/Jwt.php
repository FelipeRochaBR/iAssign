<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'third_party/php-jwt/JWTExceptionWithPayloadInterface.php';
require_once APPPATH . 'third_party/php-jwt/BeforeValidException.php';
require_once APPPATH . 'third_party/php-jwt/ExpiredException.php';
require_once APPPATH . 'third_party/php-jwt/SignatureInvalidException.php';
require_once APPPATH . 'third_party/php-jwt/Key.php';
require_once APPPATH . 'third_party/php-jwt/JWT.php';

use Firebase\JWT\JWT as FirebaseJWT;
use Firebase\JWT\Key;

/**
 * Jwt
 * LInE - Free Education, Private Data
 *
 * Wrapper fino sobre firebase/php-jwt (baixado manualmente para
 * application/third_party/php-jwt — este ambiente não tem a extensão zip do
 * PHP disponível para o Composer instalar dependências via dist).
 *
 * Emite dois tokens por login: access token (curta duração, usado em todo
 * request da API) e refresh token (longa duração, usado só em /auth/refresh).
 */
class Jwt {

    protected $CI;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->config->load('jwt');
    }

    /**
     * @param array $claims Ex.: ['sub' => $userId, 'role' => 'professor', 'email' => ...]
     */
    public function issue_access_token(array $claims) {
        return $this->_encode($claims, $this->CI->config->item('jwt_access_ttl'), 'access');
    }

    public function issue_refresh_token(array $claims) {
        return $this->_encode($claims, $this->CI->config->item('jwt_refresh_ttl'), 'refresh');
    }

    private function _encode(array $claims, $ttl, $type) {
        $now = time();
        $payload = array_merge($claims, [
            'iss'  => $this->CI->config->item('jwt_issuer'),
            'iat'  => $now,
            'nbf'  => $now,
            'exp'  => $now + $ttl,
            'type' => $type,
        ]);
        return FirebaseJWT::encode($payload, $this->CI->config->item('jwt_secret'), $this->CI->config->item('jwt_algo'));
    }

    /**
     * @return object|false Payload decodificado (stdClass) ou false se inválido/expirado.
     */
    public function decode($token) {
        try {
            $key = new Key($this->CI->config->item('jwt_secret'), $this->CI->config->item('jwt_algo'));
            return FirebaseJWT::decode($token, $key);
        } catch (\Throwable $e) {
            log_message('debug', 'JWT decode falhou: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Extrai o token do header "Authorization: Bearer <token>".
     */
    public function bearer_from_headers() {
        $CI =& get_instance();
        $header = $CI->input->get_request_header('Authorization', true);
        if (!$header || stripos($header, 'Bearer ') !== 0) {
            return null;
        }
        return trim(substr($header, 7));
    }
}
