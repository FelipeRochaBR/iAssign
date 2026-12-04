<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Turma extends Auth_Controller {
    public function index() {
        $this->require_authentication('professor');
        redirect('professor/matricula');
    }
}
