<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Matrícula de Alunos - iFrações</title>
    <link rel="stylesheet" href="<?php echo static_url('style/bootstrap/bootstrap.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/IFractions.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/professor-nav.css?v=5'); ?>">
    <style>
        #available-students-list {
            max-height: 260px; overflow: auto; border: 1px solid #dbe7f8;
            padding: 10px; border-radius: 10px; background: #f8fbff;
        }
        .transfer-select { width: auto; display: inline-block; margin-right: 5px; }
    </style>
</head>
<body>

    <?php $this->load->view('professor/_nav', ['professor' => $professor, 'activeMenu' => 'enrollment']); ?>

    <div class="container" style="margin-top: 30px;">
        <div class="row">
            <div class="col-md-10 col-md-offset-1">

                <div class="page-header">
                    <h1>Matrícula de Alunos <small>Gerenciar alunos nas turmas</small></h1>
                </div>

                <div class="panel panel-primary">
                    <div class="panel-heading">
                        <h3 class="panel-title">Selecionar Turma</h3>
                    </div>
                    <div class="panel-body">
                        <div class="form-group">
                            <label for="class-select">Turma</label>
                            <select class="form-control" id="class-select">
                                <option value="">Carregando turmas...</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div id="class-dependent-panels" style="display:none;">

                    <div class="panel panel-success">
                        <div class="panel-heading">
                            <h3 class="panel-title"><span class="glyphicon glyphicon-user"></span> Cadastrar Novo Estudante na Turma</h3>
                        </div>
                        <div class="panel-body">
                            <p class="text-muted" style="font-size:13px">
                                Cria a conta de um estudante <strong>vinculado a esta turma</strong>: a conta fica ativa
                                e o estudante entra com o usuário e a senha que definir aqui. Se o estudante já tem
                                conta (por exemplo, independente), use "Matricular Alunos" abaixo.
                            </p>
                            <form id="new-student-form" autocomplete="off">
                                <div class="row">
                                    <div class="col-sm-6 form-group">
                                        <label for="ns-full-name">Nome completo</label>
                                        <input type="text" class="form-control" id="ns-full-name" name="full_name" required>
                                    </div>
                                    <div class="col-sm-6 form-group">
                                        <label for="ns-email">E-mail</label>
                                        <input type="email" class="form-control" id="ns-email" name="email" required>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-sm-6 form-group">
                                        <label for="ns-username">Usuário</label>
                                        <input type="text" class="form-control" id="ns-username" name="username" minlength="3" pattern="[A-Za-z0-9._-]{3,100}" required>
                                    </div>
                                    <div class="col-sm-6 form-group">
                                        <label for="ns-password">Senha inicial</label>
                                        <input type="password" class="form-control" id="ns-password" name="password" minlength="8" autocomplete="new-password" required>
                                    </div>
                                </div>
                                <div id="new-student-message" class="alert" style="display:none;"></div>
                                <button type="submit" class="btn btn-success btn-block" id="new-student-btn">
                                    <span class="glyphicon glyphicon-plus"></span> Cadastrar e Matricular
                                </button>
                            </form>
                        </div>
                    </div>

                    <div class="panel panel-primary">
                        <div class="panel-heading">
                            <h3 class="panel-title">Matricular Alunos</h3>
                        </div>
                        <div class="panel-body">
                            <form id="enroll-form">
                                <div class="form-group">
                                    <label>Alunos Disponíveis</label>
                                    <div id="available-students-list">
                                        <p class="text-muted">Selecione uma turma para carregar alunos disponíveis.</p>
                                    </div>
                                </div>
                                <div id="enroll-error-message" class="alert alert-danger" style="display:none;"></div>
                                <div id="enroll-success-message" class="alert alert-success" style="display:none;"></div>
                                <button type="submit" class="btn btn-primary btn-block" id="enroll-submit-btn">
                                    <span class="glyphicon glyphicon-plus"></span> Matricular Selecionados
                                </button>
                            </form>
                        </div>
                    </div>

                    <div class="panel panel-primary">
                        <div class="panel-heading">
                            <h3 class="panel-title">Importar Alunos (CSV, XLSX ou XLS)</h3>
                        </div>
                        <div class="panel-body">
                            <form id="import-form" enctype="multipart/form-data">
                                <div class="form-group">
                                    <input type="file" class="form-control" id="import-file" name="import_file" accept=".csv,.xlsx,.xls" required>
                                    <small class="form-text text-muted">
                                        Formato: Nome, Email, Matrícula<br>
                                        Primeira linha será ignorada (header)
                                    </small>
                                </div>
                                <div id="import-progress" style="display:none;">
                                    <div class="progress">
                                        <div id="import-progress-bar" class="progress-bar" style="width:0%"></div>
                                    </div>
                                </div>
                                <div id="import-result" class="alert alert-info" style="display:none; white-space: pre-wrap;">
                                    <strong id="import-summary"></strong>
                                    <div id="import-error-list" style="margin-top: 10px;"></div>
                                </div>
                                <button type="submit" class="btn btn-primary btn-block" id="import-submit-btn">
                                    <span class="glyphicon glyphicon-upload"></span> Importar
                                </button>
                            </form>
                        </div>
                    </div>

                    <div class="panel panel-default">
                        <div class="panel-heading">
                            <h3 class="panel-title">Alunos Matriculados</h3>
                        </div>
                        <div class="panel-body">
                            <div id="transfer-error-message" class="alert alert-danger" style="display:none;"></div>
                            <div id="transfer-success-message" class="alert alert-success" style="display:none;"></div>
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Nome</th>
                                        <th>Email</th>
                                        <th>Exercícios</th>
                                        <th>Acertos</th>
                                        <th>Status</th>
                                        <th>Ações</th>
                                    </tr>
                                </thead>
                                <tbody id="enrolled-students-list">
                                    <tr><td colspan="6" class="text-muted">Carregando...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                </div>

            </div>
        </div>
    </div>

    <script>
        window.IFR_API = { professor: '<?php echo app_url("professor/"); ?>', shared: '<?php echo app_url(""); ?>' };
    </script>
    <script src="<?php echo static_url('js/professor-matricula-form.js?v=5'); ?>"></script>

</body>
</html>
