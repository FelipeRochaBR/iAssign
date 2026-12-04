<?php
$nomesLinguas = ['pt' => 'Português', 'en' => 'Inglês', 'fr' => 'Francês', 'it' => 'Italiano', 'es' => 'Espanhol'];
$difficultyNames = ['basic' => 'Básico', 'intermediate' => 'Intermédio', 'advanced' => 'Avançado'];
$nomesTipos   = ['PDF' => 'PDF (texto selecionável)', 'PDF_IMAGE' => 'PDF imagem (digitalizado — requer OCR)'];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Materiais Didáticos - iFrações</title>
    <link rel="stylesheet" href="<?php echo static_url('style/bootstrap/bootstrap.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/IFractions.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/professor-nav.css?v=5'); ?>">
    <style>
        .req { color: #c9302c; }
        .help-inline { font-size: 12px; color: #777; }
        #material-form .form-group { margin-bottom: 10px; }
        #materiais-list td { vertical-align: middle; }
    </style>
</head>
<body>

    <?php $this->load->view('professor/_nav', ['professor' => $professor, 'activeMenu' => 'materials']); ?>

    <div class="container" style="margin-top: 30px;">
        <div class="row">
            <div class="col-md-10 col-md-offset-1">

                <div class="panel panel-primary">
                    <div class="panel-heading">
                        <h3 class="panel-title" id="form-title">Cadastrar Material Didático</h3>
                    </div>
                    <div class="panel-body">

                        <form id="material-form" enctype="multipart/form-data" novalidate>
                            <input type="hidden" id="id" name="id" value="">

                            <!-- Identificação -->
                            <div class="row">
                                <div class="col-sm-8">
                                    <div class="form-group">
                                        <label for="title">Título <span class="req">*</span></label>
                                        <input type="text" class="form-control" id="title" name="title" maxlength="200" required>
                                    </div>
                                </div>
                                <div class="col-sm-4">
                                    <div class="form-group">
                                        <label for="author">Autor</label>
                                        <input type="text" class="form-control" id="author" name="author" maxlength="150">
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-sm-4">
                                    <div class="form-group">
                                        <label for="language">Língua <span class="req">*</span></label>
                                        <select class="form-control" id="language" name="language" required>
                                            <?php foreach ($languages as $l): ?>
                                                <option value="<?php echo $l; ?>" <?php echo $l === 'pt' ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($nomesLinguas[$l] ?? $l); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-sm-8">
                                    <div class="form-group">
                                        <label for="material_type">Tipo de material <span class="req">*</span></label>
                                        <select class="form-control" id="material_type" name="material_type" required>
                                            <?php foreach ($types as $t): ?>
                                                <option value="<?php echo $t; ?>" <?php echo $t === 'PDF' ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($nomesTipos[$t] ?? $t); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="file">Ficheiro PDF <span class="req" id="file-req">*</span></label>
                                <input type="file" class="form-control" id="file" name="file" accept="application/pdf,.pdf">
                                <span class="help-inline" id="file-help">Apenas PDF, até <?php echo round($max_upload / 1048576); ?> MB.</span>
                                <div id="file-atual" style="display:none; margin-top:6px;"></div>
                            </div>

                            <!-- Classificação pedagógica -->
                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label for="topic">Tema</label>
                                        <input type="text" class="form-control" id="topic" name="topic" maxlength="100" list="topics-suggested" placeholder="Ex.: Frações equivalentes">
                                        <datalist id="topics-suggested"></datalist>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label for="subtopic">Subtema</label>
                                        <input type="text" class="form-control" id="subtopic" name="subtopic" maxlength="100" placeholder="Ex.: Simplificação de frações">
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label for="school_level">Nível escolar</label>
                                        <input type="text" class="form-control" id="school_level" name="school_level" maxlength="50" placeholder="Ex.: 5º ano">
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label for="difficulty_level">Nível de dificuldade</label>
                                        <select class="form-control" id="difficulty_level" name="difficulty_level">
                                            <option value="">— Não definido —</option>
                                            <?php foreach ($difficulties as $d): ?>
                                                <option value="<?php echo htmlspecialchars($d); ?>"><?php echo htmlspecialchars($difficultyNames[$d] ?? $d); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-sm-7">
                                    <div class="form-group">
                                        <label for="learning_objective">Objetivo de aprendizagem</label>
                                        <textarea class="form-control" id="learning_objective" name="learning_objective" rows="2" placeholder="Competência que o material desenvolve"></textarea>
                                    </div>
                                </div>
                                <div class="col-sm-5">
                                    <div class="form-group">
                                        <label for="keywords">Palavras-chave</label>
                                        <input type="text" class="form-control" id="keywords" name="keywords" placeholder="fração, numerador, denominador">
                                    </div>
                                </div>
                            </div>

                            <div id="error-message" class="alert alert-danger" style="display:none;"></div>
                            <div id="success-message" class="alert alert-success" style="display:none;"></div>

                            <button type="submit" class="btn btn-primary btn-block" id="submit-btn">
                                <span class="glyphicon glyphicon-upload"></span>
                                <span id="submit-btn-text">Cadastrar Material</span>
                            </button>
                            <button type="button" class="btn btn-default btn-block" id="cancel-edit-btn" style="display:none; margin-top:10px;">
                                Cancelar Alteração
                            </button>
                        </form>

                    </div>
                </div>

                <div class="panel panel-default">
                    <div class="panel-heading">
                        <h3 class="panel-title">Materiais Cadastrados</h3>
                    </div>
                    <div class="panel-body table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Título</th>
                                    <th>Língua</th>
                                    <th>Tema / Subtema</th>
                                    <th>Dificuldade</th>
                                    <th>Indexação</th>
                                    <th>Importado em</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="materiais-list">
                                <tr><td colspan="7" class="text-muted">Carregando...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script>
        window.IFR_API = { professor: '<?php echo app_url("professor/"); ?>' };
        window.IFR_MAX_UPLOAD = <?php echo (int) $max_upload; ?>; // limite real do servidor (PHP), em bytes
        window.IFR_LINGUAS = <?php echo json_encode($nomesLinguas, JSON_UNESCAPED_UNICODE); ?>;
    </script>
    <script src="<?php echo static_url('js/professor-materiais-form.js?v=5'); ?>"></script>

</body>
</html>
