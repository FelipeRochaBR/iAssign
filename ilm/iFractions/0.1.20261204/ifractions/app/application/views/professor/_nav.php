<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<nav class="navbar navbar-default professor-navbar">
    <div class="container">
        <div class="navbar-header">
        </div>
        <ul class="nav navbar-nav navbar-right professor-nav-menu">
            <li<?php echo $activeMenu === 'play' ? ' class="active"' : ''; ?>>
                <a href="<?php echo static_url('index.html'); ?>"><span class="glyphicon glyphicon-play"></span> <span data-i18n="nav.play">Jogar</span></a>
            </li>
            <li<?php echo $activeMenu === 'dashboard' ? ' class="active"' : ''; ?>>
                <a href="<?php echo app_url('professor/dashboard'); ?>"><span class="glyphicon glyphicon-th-large"></span> <span data-i18n="nav.dashboard">Dashboard</span></a>
            </li>
            <?php /* Mesma estrutura do menu do estudante; nas páginas de aluno o professor filtra turma/aluno. */ ?>
            <li<?php echo in_array($activeMenu, ['trail', 'student-performance'], true) ? ' class="active"' : ''; ?>>
                <a href="<?php echo app_url('professor/trilha'); ?>"><span class="glyphicon glyphicon-road"></span> <span data-i18n="nav.trail">Trilha das Conquistas</span></a>
            </li>
            <li<?php echo $activeMenu === 'analytics' ? ' class="active"' : ''; ?>>
                <a href="<?php echo app_url('professor/analise-erros'); ?>"><span class="glyphicon glyphicon-stats"></span> <span data-i18n="prof.analytics_title">Análise de Erros</span></a>
            </li>
            <li<?php echo $activeMenu === 'history' ? ' class="active"' : ''; ?>>
                <a href="<?php echo app_url('professor/historico'); ?>"><span class="glyphicon glyphicon-time"></span> <span data-i18n="nav.learning_history">Histórico de Aprendizagem</span></a>
            </li>
            <li>
                <a href="<?php echo static_url('index.html#exercicios'); ?>"><span class="glyphicon glyphicon-list-alt"></span> <span>Gerir Exercícios</span></a>
            </li>
            <li<?php echo $activeMenu === 'tutor' ? ' class="active"' : ''; ?>>
                <a href="<?php echo app_url('professor/tutor'); ?>"><span class="glyphicon glyphicon-comment"></span> <span data-i18n="nav.tutor_ia">Tutor IA</span></a>
            </li>
            <li class="dropdown professor-nav-dropdown<?php echo in_array($activeMenu, ['materials', 'enrollment'], true) ? ' active' : ''; ?>">
                <a href="#" class="dropdown-toggle" data-professor-dropdown-toggle aria-haspopup="true" aria-expanded="false">
                    <span class="glyphicon glyphicon-plus"></span> Cadastrar <span class="caret"></span>
                </a>
                <ul class="dropdown-menu">
                    <li<?php echo $activeMenu === 'materials' ? ' class="active"' : ''; ?>>
                        <a href="<?php echo app_url('professor/materiais'); ?>"><span class="glyphicon glyphicon-book"></span> <span data-i18n="prof.materials_link">Materiais da Disciplina (PDF)</span></a>
                    </li>
                    <li<?php echo $activeMenu === 'enrollment' ? ' class="active"' : ''; ?>>
                        <a href="<?php echo app_url('professor/matricula'); ?>"><span class="glyphicon glyphicon-education"></span> <span data-i18n="prof.enroll_students_link">Matrícula de Alunos</span></a>
                    </li>
                </ul>
            </li>
            <li>
                <a href="<?php echo app_url('professor/dashboard'); ?>#" onclick="if (typeof refreshData === 'function') { refreshData(); return false; }">
                    <span class="glyphicon glyphicon-refresh"></span> <span data-i18n="prof.refresh">Atualizar</span>
                </a>
            </li>
            <li class="dropdown professor-nav-dropdown professor-nav-user">
                <a href="#" class="dropdown-toggle" data-professor-dropdown-toggle aria-haspopup="true" aria-expanded="false">
                    <span class="glyphicon glyphicon-user"></span> <?php echo htmlspecialchars($professor['full_name'], ENT_QUOTES, 'UTF-8'); ?> <span class="caret"></span>
                </a>
                <ul class="dropdown-menu professor-user-menu">
                    <li>
                        <a href="#" data-professor-logout><span class="glyphicon glyphicon-log-out"></span> <span data-i18n="prof.logout">Sair</span></a>
                    </li>
                </ul>
            </li>
        </ul>
    </div>
</nav>
<script>
    (function() {
        document.querySelectorAll('[data-professor-dropdown-toggle]').forEach(function(toggle) {
            var dropdownItem = toggle.parentNode;
            function closeDropdown() {
                dropdownItem.classList.remove('open');
                toggle.setAttribute('aria-expanded', 'false');
            }
            toggle.addEventListener('click', function(event) {
                event.preventDefault();
                var isOpen = dropdownItem.classList.toggle('open');
                toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            });
            document.addEventListener('click', function(event) {
                if (!dropdownItem.contains(event.target)) closeDropdown();
            });
            dropdownItem.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    closeDropdown();
                    toggle.focus();
                }
            });
        });

        var link = document.querySelector('[data-professor-logout]');
        if (link) {
            link.addEventListener('click', function(event) {
                event.preventDefault();
                fetch('<?php echo app_url("auth/logout"); ?>', { method: 'POST', credentials: 'include' })
                    .finally(function() {
                        window.location.href = '<?php echo static_url("login.html"); ?>';
                    });
            });
        }
    })();
</script>
<script src="<?php echo static_url('js/navbar-toggle.js'); ?>"></script>