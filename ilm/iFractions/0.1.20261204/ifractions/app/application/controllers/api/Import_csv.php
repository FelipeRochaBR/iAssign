<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * api/Import_csv — porta php/api/import-csv.php.
 */
class Import_csv extends Auth_Controller {

    public function index() {
        $this->load->helper('xls_parser');
        $auth = $this->require_authentication_api('professor');
        $professor_id = (int) $auth['user_id'];
        $conn = $this->db->conn_id;

        $class_id = (int) ($this->input->post('class_id') ?? 0);

        $verify_stmt = $conn->prepare("SELECT professor_id FROM classes WHERE id = ?");
        $verify_stmt->bind_param("i", $class_id);
        $verify_stmt->execute();
        $verify_result = $verify_stmt->get_result();

        if ($verify_result->num_rows === 0) {
            $this->send_json(false, 'Turma não encontrada', null, 404);
        }
        $class_row = $verify_result->fetch_assoc();
        if ((int) $class_row['professor_id'] !== $professor_id) {
            $this->send_json(false, 'Acesso negado à turma selecionada', null, 403);
        }

        if ($this->input->method() !== 'post' || empty($_FILES['import_file'])) {
            $this->send_json(false, 'Arquivo não fornecido', null, 400);
        }

        if (($_FILES['import_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->send_json(false, 'Erro no upload (código ' . ($_FILES['import_file']['error'] ?? '?') . ')', null, 400);
        }
        if (($_FILES['import_file']['size'] ?? 0) > 10 * 1024 * 1024) {
            $this->send_json(false, 'Arquivo muito grande (máx 10 MB)', null, 400);
        }

        $file = $_FILES['import_file']['tmp_name'];
        $filename = $_FILES['import_file']['name'];

        if (!is_uploaded_file($file)) {
            $this->send_json(false, 'Erro ao fazer upload', null, 500);
        }

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if ($ext === 'csv') {
            $rows = readCSV($file);
        } elseif ($ext === 'xlsx') {
            $rows = readXlsx($file);
        } elseif ($ext === 'xls') {
            $rows = readXls($file);
        } else {
            $this->send_json(false, 'Formato de arquivo não suportado. Envie CSV, XLSX ou XLS.', null, 400);
        }

        if (empty($rows)) {
            $this->send_json(false, 'O arquivo está vazio ou o formato não pôde ser lido.', null, 400);
        }

        $success_count = 0;
        $error_count = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            if ($index === 0) continue;

            $full_name = trim($row[0] ?? '');
            $email = trim($row[1] ?? '');

            if (empty($full_name) || empty($email)) {
                $error_count++;
                $errors[] = "Linha " . ($index + 1) . ": dados incompletos";
                continue;
            }

            $user_stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $user_stmt->bind_param("s", $email);
            $user_stmt->execute();
            $user_result = $user_stmt->get_result();

            if ($user_result->num_rows > 0) {
                $user_id = $user_result->fetch_assoc()['id'];
            } else {
                $username = strtolower(preg_replace('/\s+/', '.', $full_name));
                $temp_password = bin2hex(random_bytes(4));
                $password_hash = password_hash($temp_password, PASSWORD_BCRYPT);

                $create_stmt = $conn->prepare(
                    "INSERT INTO users (email, username, full_name, password_hash, role, is_active)
                     VALUES (?, ?, ?, ?, 'student', 1)"
                );
                $create_stmt->bind_param("ssss", $email, $username, $full_name, $password_hash);

                if (!$create_stmt->execute()) {
                    $error_count++;
                    $errors[] = "Linha " . ($index + 1) . ": erro ao criar usuário";
                    continue;
                }

                $user_id = $conn->insert_id;
            }

            $enroll_stmt = $conn->prepare("INSERT IGNORE INTO enrollments (class_id, student_id, is_active) VALUES (?, ?, 1)");
            $enroll_stmt->bind_param("ii", $class_id, $user_id);

            if ($enroll_stmt->execute()) {
                $success_count++;
            } else {
                $error_count++;
                $errors[] = "Linha " . ($index + 1) . ": erro ao inscrever";
            }
        }

        $log_stmt = $conn->prepare(
            "INSERT INTO imports_log (professor_id, class_id, import_type, file_name, total_records, successful_imports, failed_imports, errors)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $errors_str = implode("; ", $errors);
        $total = count($rows) - 1;
        $log_stmt->bind_param("iissiiis", $professor_id, $class_id, $ext, $filename, $total, $success_count, $error_count, $errors_str);
        $log_stmt->execute();

        $this->send_json(true, 'Importação concluída', [
            'total'      => $total,
            'success'    => $success_count,
            'errors'     => $error_count,
            'error_list' => $errors,
        ]);
    }
}
