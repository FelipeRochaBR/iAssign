<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Matricula extends Auth_Controller {
    public function index() {
        $professor = $this->require_authentication('professor');
        $this->load->view('professor/matricula', ['professor' => $professor]);
    }
}
