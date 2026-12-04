<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Dashboard extends Auth_Controller {
    public function index() {
        $admin = $this->require_authentication(['admin', 'super_admin']);
        $this->load->view('admin/dashboard', ['admin' => $admin]);
    }
}
