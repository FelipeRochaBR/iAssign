<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Api_exception
 * LInE - Free Education, Private Data
 *
 * Exceção de negócio padronizada, lançável de qualquer camada (service,
 * repository, controller). API_Controller::run_safely() a captura e converte
 * automaticamente no envelope de erro JSON padronizado.
 */
class Api_exception extends \RuntimeException {

    /** @var string Código de erro estável para o cliente (ex.: 'NOT_FOUND', 'VALIDATION_ERROR') */
    public $code;

    /** @var int Status HTTP correspondente */
    public $httpStatus;

    /** @var array|null Detalhes adicionais (ex.: erros de validação por campo) */
    public $details;

    public function __construct($code, $message, $httpStatus = 400, $details = null) {
        parent::__construct($message);
        $this->code = $code;
        $this->httpStatus = $httpStatus;
        $this->details = $details;
    }
}
