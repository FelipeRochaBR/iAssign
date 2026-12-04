<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Turmas - iFrações</title>
    <link rel="stylesheet" href="<?php echo static_url('style/bootstrap/bootstrap.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/IFractions.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/professor-nav.css?v=5'); ?>">
    <style>
        .readonly-field {
            border: 2px solid #cfd8e3;
            border-radius: 10px;
            padding: 10px 15px;
            font-size: 14px;
            background-color: #f8fbff;
            color: #555;
        }
    </style>
</head>
<body>

    <?php $this->load->view('professor/_nav', ['professor' => $professor, 'activeMenu' => 'classes']); ?>

    <div class="container" style="margin-top: 30px;">
        <div class="row">
            <div class="col-md-8 col-md-offset-2">

                <div class="page-header">
                    <h1>Turmas <small>Cadastrar nova turma</small></h1>
                </div>

                <div class="panel panel-primary">
                    <div class="panel-heading">
                        <h3 class="panel-title" id="form-title">Cadastrar Turma</h3>
                    </div>
                    <div class="panel-body">

                        <form id="class-form">
                            <input type="hidden" id="class_id" name="class_id" value="">

                            <div class="form-group">
                                <label>Professor</label>
                                <div class="readonly-field"><?php echo htmlspecialchars($professor['full_name']); ?></div>
                            </div>

                            <div class="form-group">
                                <label for="class_name">Nome</label>
                                <input type="text" class="form-control" id="class_name" name="class_name" required>
                            </div>

                            <div class="form-group">
                                <label for="description">Descrição</label>
                                <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                            </div>

                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label for="school_year">Ano Letivo</label>
                                        <input type="number" class="form-control" id="school_year" name="school_year" min="2000" max="2100" required>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label for="semester">Semestre</label>
                                        <select class="form-control" id="semester" name="semester" required>
                                            <option value="1">1</option>
                                            <option value="2">2</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div id="error-message" class="alert alert-danger" style="display:none;"></div>
                            <div id="success-message" class="alert alert-success" style="display:none;"></div>

                            <button type="submit" class="btn btn-primary btn-block" id="submit-btn">
                                <span class="glyphicon glyphicon-plus"></span>
                                <span id="submit-btn-text">Cadastrar Turma</span>
                            </button>
                            <button type="button" class="btn btn-default btn-block" id="cancel-edit-btn" style="display:none; margin-top:10px;">
                                Cancelar Alteração
                            </button>
                        </form>

                    </div>
                </div>

                <div class="panel panel-default">
                    <div class="panel-heading">
                        <h3 class="panel-title">Minhas Turmas</h3>
                    </div>
                    <div class="panel-body">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Nome</th>
                                    <th>Ano</th>
                                    <th>Semestre</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="classes-list">
                                <tr><td colspan="4" class="text-muted">Carregando...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script>
        window.IFR_API = { professor: '<?php echo app_url("professor/"); ?>' };
    </script>
    <script src="<?php echo static_url('js/professor-turma-form.js?v=3'); ?>"></script>

</body>
</html>
