<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * admin/System_stats — porta php/admin/api/system-stats.php.
 */
class System_stats extends Auth_Controller {

    public function index() {
        $this->require_authentication_api(IFR_SUPERVISOR_ROLES);
        $conn = $this->db->conn_id;

        $stats = [];

        $roles_result = $conn->query("SELECT role, COUNT(*) as count FROM users GROUP BY role");
        $stats['users_by_role'] = [];
        while ($row = $roles_result->fetch_assoc()) {
            $stats['users_by_role'][$row['role']] = $row['count'];
        }

        $stats['classes_data'] = $conn->query(
            "SELECT COUNT(DISTINCT id) as total_classes,
                    (SELECT COUNT(*) FROM enrollments WHERE is_active = 1) as total_enrollments
               FROM classes WHERE is_active = 1"
        )->fetch_assoc();

        $stats['games_data'] = $conn->query(
            "SELECT COUNT(*) as total_exercises,
                    SUM(CASE WHEN result = 'hit' THEN 1 ELSE 0 END) as total_hits,
                    SUM(CASE WHEN result = 'error' THEN 1 ELSE 0 END) as total_errors,
                    COUNT(DISTINCT student_id) as unique_students
               FROM game_results"
        )->fetch_assoc();

        $stats['system_info'] = [
            'php_version'  => phpversion(),
            'server_time'  => date('Y-m-d H:i:s'),
            'db_name'      => 'db_ifraction',
            'environment'  => 'production',
        ];

        $this->send_json(true, 'Estatísticas do sistema', $stats);
    }
}
