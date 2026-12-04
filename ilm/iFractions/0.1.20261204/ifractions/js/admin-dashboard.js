/**
 * Admin Dashboard JavaScript
 * LInE - Free Education, Private Data
 */

const userData = JSON.parse(localStorage.getItem('user_data') || '{}');
const isSuperAdmin = userData.role === 'super_admin';
// 'diretor' = painel do Diretor Pedagógico (só acompanhamento/análise, sem gestão de usuários)
const isDirectorMode = window.IFR_MODE === 'diretor';

const ROLE_LABELS = {
    student: 'Estudante',
    professor: 'Professor',
    diretor_pedagogico: 'Diretor Pedagógico',
    admin: 'Administrador',
    super_admin: 'Super Administrador'
};
const ROLE_CLASS = {
    student: 'label-info', professor: 'label-primary', diretor_pedagogico: 'label-warning',
    admin: 'label-danger', super_admin: 'label-danger'
};

/**
 * Load admin data
 */
function loadAdminData() {
    loadSystemStats();
    loadSupervision();
    if (isDirectorMode) return;
    loadUsers();
    // Só super_admin pode criar/editar/desativar conta de admin/super_admin —
    // esconde essas opções do formulário pra admin comum (o backend já
    // bloqueia, isto só evita mostrar uma opção que sempre vai dar 403).
    if (!isSuperAdmin) {
        const roleSelect = document.querySelector('#createUserForm select[name="role"]');
        if (roleSelect) {
            Array.from(roleSelect.options).forEach(opt => {
                if (opt.value === 'admin' || opt.value === 'super_admin') opt.remove();
            });
        }
    }
}

/**
 * Load system statistics
 */
function loadSystemStats() {
    fetch(window.IFR_API.admin + 'system_stats', {
        headers: { 'Authorization': `Bearer ${userData.session_token}` }
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const stats = data.data;
            // COUNT(*) chega como string do mysqli — usar parseInt para somar, não concatenar.
            const professorCount = parseInt(stats.users_by_role.professor, 10) || 0;
            const studentCount = parseInt(stats.users_by_role.student, 10) || 0;
            const totalUsers = Object.values(stats.users_by_role).reduce((s, n) => s + (parseInt(n, 10) || 0), 0);
            document.getElementById('total-users').textContent = totalUsers;
            document.getElementById('total-professors').textContent = professorCount;
            document.getElementById('total-students').textContent = studentCount;
            document.getElementById('total-classes').textContent = stats.classes_data.total_classes || 0;
        }
    });
}

/**
 * Load users list
 */
function loadUsers() {
    fetch(window.IFR_API.admin + 'users/list', {
        headers: { 'Authorization': `Bearer ${userData.session_token}` }
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            renderUsersList(data.data);
        }
    });
}

/**
 * Render users table
 */
function renderUsersList(users) {
    // Perfis de diretor/admin vindos do autocadastro nascem inativos e aguardam aprovação.
    const pending = users.filter(u => !u.is_active && u.role !== 'student').length;
    const html = users.length > 0 ? `
        ${pending ? `<div class="alert alert-warning"><span class="glyphicon glyphicon-time"></span>
            ${pending} perfil(is) de Diretor/Administrador aguardam aprovação — use "Aprovar".</div>` : ''}
        <table class="table table-striped table-hover">
            <thead>
                <tr>
                    <th>Nome</th>
                    <th>Email</th>
                    <th>Perfil</th>
                    <th>Status</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                ${users.map(u => {
                    const isAdminLevel = u.role === 'admin' || u.role === 'super_admin';
                    // Admin comum não gerencia conta de admin/super_admin — o backend já
                    // bloqueia, então nem mostra o botão pra evitar um 403 confuso.
                    const canManage = (!isAdminLevel || isSuperAdmin) && u.id !== parseInt(userData.user_id, 10);
                    const modalidade = u.role === 'student' && u.modalidade_acesso
                        ? `<br><small class="text-muted">${u.modalidade_acesso === 'turma' ? 'Vinculado a turma' : 'Independente'}</small>`
                        : '';
                    const status = u.is_active
                        ? '<span class="label label-success">Ativo</span>'
                        : (u.role === 'student'
                            ? '<span class="label label-default">Inativo</span>'
                            : '<span class="label label-warning">Aguarda aprovação</span>');
                    return `
                    <tr>
                        <td>${escapeHtml(u.full_name)}</td>
                        <td>${escapeHtml(u.email)}</td>
                        <td><span class="label ${ROLE_CLASS[u.role] || 'label-default'}">${escapeHtml(ROLE_LABELS[u.role] || u.role)}</span>${modalidade}</td>
                        <td>${status}</td>
                        <td>
                            ${canManage ? (u.is_active ?
                                `<button class="btn btn-sm btn-danger" onclick="deleteUser(${u.id})">
                                    <span class="glyphicon glyphicon-ban-circle"></span> Desativar
                                </button>` :
                                `<button class="btn btn-sm btn-success" onclick="activateUser(${u.id}, true)">
                                    <span class="glyphicon glyphicon-ok"></span> ${u.role === 'student' ? 'Ativar' : 'Aprovar'}
                                </button>`)
                            : `<span class="text-muted" style="font-size:12px">${isAdminLevel ? 'Só super admin' : ''}</span>`}
                        </td>
                    </tr>
                `;
                }).join('')}
            </tbody>
        </table>
    ` : '<p class="text-muted">Nenhum usuário encontrado.</p>';

    document.getElementById('users-list').innerHTML = html;
}

/**
 * Aprova / ativa uma conta (perfis pendentes do autocadastro ou contas desativadas)
 */
function activateUser(userId, active) {
    fetch(window.IFR_API.admin + 'users/activate', {
        method: 'POST',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ user_id: userId, active: active })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            loadUsers();
            loadSystemStats();
        } else {
            alert('Erro: ' + data.message);
        }
    })
    .catch(() => alert('Erro de comunicação com o servidor.'));
}

/**
 * Professores e Turmas — visão de supervisão pedagógica (admin e diretor)
 */
function loadSupervision() {
    const box = document.getElementById('classes-list');
    if (!box) return;
    fetch(window.IFR_API.diretor + 'supervisao/overview?dias=0', { credentials: 'include' })
        .then(r => r.json())
        .then(data => {
            if (!data.success) throw new Error(data.message);
            box.innerHTML = renderSupervision(data.data);
        })
        .catch(() => { box.innerHTML = '<p class="text-danger">Erro ao carregar a visão de supervisão.</p>'; });
}

function rateCell(rate) {
    if (rate === null || rate === undefined) return '<span class="text-muted">—</span>';
    const cls = rate >= 70 ? 'text-success' : (rate >= 50 ? 'text-warning' : 'text-danger');
    return `<strong class="${cls}">${rate}%</strong>`;
}

function renderSupervision(d) {
    const ind = d.independentes || {};
    const profRows = d.professores.map(p => `
        <tr>
            <td>${escapeHtml(p.full_name)}${p.is_active ? '' : ' <span class="label label-default">Inativo</span>'}</td>
            <td>${p.turmas}</td><td>${p.alunos}</td><td>${p.exercicios}</td><td>${rateCell(p.taxa_acerto)}</td>
        </tr>`).join('') || '<tr><td colspan="5" class="text-muted">Nenhum professor cadastrado.</td></tr>';
    const turmaRows = d.turmas.map(c => `
        <tr${c.is_active ? '' : ' class="text-muted"'}>
            <td>${escapeHtml(c.name)}${c.is_active ? '' : ' <small>(inativa)</small>'}</td>
            <td>${escapeHtml(c.professor || '')}</td>
            <td>${escapeHtml(String(c.school_year || ''))}${c.semester ? '/' + c.semester : ''}</td>
            <td>${c.alunos}</td><td>${c.exercicios}</td><td>${rateCell(c.taxa_acerto)}</td>
            <td><small>${c.ultima_atividade ? escapeHtml(c.ultima_atividade) : '—'}</small></td>
        </tr>`).join('') || '<tr><td colspan="7" class="text-muted">Nenhuma turma cadastrada.</td></tr>';

    return `
        <div class="panel panel-info">
            <div class="panel-heading"><h3 class="panel-title">
                <span class="glyphicon glyphicon-user"></span> Estudantes independentes (sem turma)
            </h3></div>
            <div class="panel-body">
                <strong>${ind.alunos || 0}</strong> estudante(s), ${ind.ativos || 0} ativo(s) ·
                <strong>${ind.exercicios || 0}</strong> exercício(s) · taxa de acerto ${rateCell(ind.taxa_acerto)}
            </div>
        </div>
        <div class="panel panel-default">
            <div class="panel-heading"><h3 class="panel-title">Professores</h3></div>
            <div class="table-responsive"><table class="table table-striped" style="margin:0">
                <thead><tr><th>Professor</th><th>Turmas ativas</th><th>Alunos</th><th>Exercícios</th><th>Taxa de acerto</th></tr></thead>
                <tbody>${profRows}</tbody>
            </table></div>
        </div>
        <div class="panel panel-default">
            <div class="panel-heading"><h3 class="panel-title">Turmas</h3></div>
            <div class="table-responsive"><table class="table table-striped" style="margin:0">
                <thead><tr><th>Turma</th><th>Professor</th><th>Ano/Sem.</th><th>Alunos</th><th>Exercícios</th><th>Taxa de acerto</th><th>Última atividade</th></tr></thead>
                <tbody>${turmaRows}</tbody>
            </table></div>
        </div>`;
}

/**
 * Create user form submission
 */
document.addEventListener('DOMContentLoaded', function() {
    const createUserForm = document.getElementById('createUserForm');
    if (createUserForm) {
        // Modalidade só se aplica ao perfil Estudante
        const roleSel = createUserForm.elements['role'];
        const syncModalidade = () => {
            document.getElementById('create-modalidade-group').style.display = roleSel.value === 'student' ? '' : 'none';
        };
        roleSel.addEventListener('change', syncModalidade);
        syncModalidade();

        createUserForm.addEventListener('submit', function(e) {
            e.preventDefault();

            const data = {
                full_name: this.elements['full_name'].value,
                email: this.elements['email'].value,
                username: this.elements['username'].value,
                password: this.elements['password'].value,
                role: this.elements['role'].value,
                modalidade_acesso: this.elements['role'].value === 'student' ? this.elements['modalidade_acesso'].value : null
            };
            
            fetch(window.IFR_API.admin + 'users/create', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${userData.session_token}`
                },
                body: JSON.stringify(data)
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    alert('Usuário criado com sucesso!');
                    $('#createUserModal').modal('hide');
                    loadUsers();
                    createUserForm.reset();
                    syncModalidade();
                } else {
                    alert('Erro: ' + data.message);
                }
            });
        });
    }
});

/**
 * Edit user
 */
function editUser(userId) {
    alert('Funcionalidade de edição em desenvolvimento');
}

/**
 * Delete user
 */
function deleteUser(userId) {
    if (confirm('Tem certeza que deseja desativar este usuário?')) {
        fetch(window.IFR_API.admin + `users/delete?user_id=${userId}`, {
            method: 'DELETE',
            headers: { 'Authorization': `Bearer ${userData.session_token}` }
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                alert('Usuário desativado');
                loadUsers();
            } else {
                alert('Erro: ' + data.message);
            }
        });
    }
}

/**
 * Refresh data
 */
function refreshData() {
    loadAdminData();
}

/**
 * Escape HTML
 */
function escapeHtml(text) {
    const map = {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'};
    return String(text == null ? '' : text).replace(/[&<>"']/g, m => map[m]);
}

/**
 * Logout
 */
function logout() {
    localStorage.removeItem('user_data');
    window.location.href = '../../login.html';
}

// ─── Backup & Restore ────────────────────────────────────────────────────────
// Toda a regra fica no servidor (Backup_service): backup de segurança automático
// antes de restaurar, rollback em caso de falha e trava contra operações simultâneas.

const BACKUP_ICON_SAVE = '<span class="glyphicon glyphicon-floppy-disk"></span> Salvar Backup no Servidor';
let pendingRestore = null; // { label, run: () => Promise }

function backupApi(action, options) {
    return fetch(window.IFR_API.admin + 'backup/' + action, Object.assign({ credentials: 'include' }, options))
        .then(r => r.json().catch(() => ({ success: false, message: 'Resposta inválida do servidor (HTTP ' + r.status + ')' })));
}

// Bootstrap 3 dispara eventos de aba via jQuery — addEventListener nativo não os recebe.
$(function() {
    $('#backup-tab-link').on('shown.bs.tab', refreshBackupPanel);

    const input = document.getElementById('restore-confirm-input');
    const btn = document.getElementById('restore-confirm-btn');
    if (input && btn) {
        input.addEventListener('input', () => { btn.disabled = input.value.trim().toUpperCase() !== 'RESTAURAR'; });
        btn.addEventListener('click', runPendingRestore);
        $('#restoreConfirmModal').on('shown.bs.modal', () => input.focus());
    }
});

function refreshBackupPanel() {
    loadBackupStatus();
    loadBackupList();
}

/** Cartões de status + alerta quando o último backup é antigo (ou não existe). */
function loadBackupStatus() {
    backupApi('status').then(data => {
        if (!data.success) return;
        const s = data.data;
        const last = s.last_backup;
        document.getElementById('bs-last').textContent = last
            ? (last.age_days === 0 ? 'Hoje' : (last.age_days === 1 ? 'Ontem' : `Há ${last.age_days} dias`))
            : 'Nenhum';
        document.getElementById('bs-last-sub').textContent = last ? last.created_at : 'nenhum backup manual';
        document.getElementById('bs-last').parentElement.classList.toggle('stale', !!s.is_stale);
        document.getElementById('bs-count').textContent = s.backups_count;
        document.getElementById('bs-count-sub').textContent = `${s.manual_count} manual(is) · ${s.safety_count} de segurança`;
        document.getElementById('bs-dbsize').textContent = s.db_size_human;
        document.getElementById('bs-dbsize-sub').textContent = `${s.db_tables} tabelas · ~${s.db_approx_rows.toLocaleString('pt-BR')} registros`;
        document.getElementById('bs-space').textContent = s.backups_size_human;

        const alertBox = document.getElementById('backup-stale-alert');
        alertBox.style.display = s.is_stale ? '' : 'none';
        document.getElementById('backup-stale-text').textContent = last
            ? `O último backup tem ${last.age_days} dias. Recomenda-se fazer um backup pelo menos a cada ${s.stale_after_days} dias.`
            : 'Ainda não existe nenhum backup salvo no servidor. Faça o primeiro agora.';
    }).catch(() => {});
}

/** Abre o endpoint de export — o navegador faz o download diretamente. */
function downloadBackup() {
    window.location.href = window.IFR_API.admin + 'backup/export';
}

/** Salva o backup no servidor e atualiza o painel. */
function saveBackupToServer() {
    const btn = document.getElementById('save-server-btn');
    btn.disabled = true;
    btn.innerHTML = '<span class="glyphicon glyphicon-refresh spinning"></span> Salvando...';

    backupApi('save', { method: 'POST' })
        .then(data => {
            if (data.success) {
                showBackupNotice('success', `Backup salvo: ${data.data.filename} (${data.data.size_human}).`);
                refreshBackupPanel();
            } else {
                showBackupNotice('danger', 'Erro: ' + data.message);
            }
        })
        .catch(() => showBackupNotice('danger', 'Erro de comunicação com o servidor.'))
        .finally(() => { btn.disabled = false; btn.innerHTML = BACKUP_ICON_SAVE; });
}

/** Lista os backups salvos no servidor. */
function loadBackupList() {
    const container = document.getElementById('backup-list-container');
    if (!container) return;
    container.innerHTML = '<p class="text-muted"><span class="glyphicon glyphicon-refresh spinning"></span> Carregando...</p>';

    backupApi('list').then(data => {
        if (!data.success) {
            container.innerHTML = '<p class="text-danger">Erro ao carregar lista de backups: ' + escapeHtml(data.message) + '</p>';
            return;
        }
        if (data.data.length === 0) {
            container.innerHTML = '<p class="text-muted">Nenhum backup salvo no servidor ainda.</p>';
            return;
        }

        const rows = data.data.map(b => {
            const f = encodeURIComponent(b.filename);
            const type = b.type === 'safety'
                ? '<span class="label label-default" title="Gravado automaticamente antes de uma restauração">Segurança</span>'
                : '<span class="label label-primary">Manual</span>';
            return `<tr>
                <td><span class="glyphicon glyphicon-file"></span> ${escapeHtml(b.filename)}</td>
                <td>${type}</td>
                <td>${escapeHtml(b.size_human)}</td>
                <td>${escapeHtml(b.created_at)}</td>
                <td style="white-space:nowrap">
                    <a href="${window.IFR_API.admin}backup/download?file=${f}" class="btn btn-xs btn-primary">
                        <span class="glyphicon glyphicon-download-alt"></span> Baixar</a>
                    <button class="btn btn-xs btn-warning" data-restore="${escapeHtml(b.filename)}">
                        <span class="glyphicon glyphicon-repeat"></span> Restaurar</button>
                    <button class="btn btn-xs btn-danger" data-delete="${escapeHtml(b.filename)}">
                        <span class="glyphicon glyphicon-trash"></span> Excluir</button>
                </td>
            </tr>`;
        }).join('');

        container.innerHTML =
            '<div class="table-responsive"><table class="table table-striped table-hover" style="margin:0">' +
            '<thead><tr><th>Arquivo</th><th>Tipo</th><th>Tamanho</th><th>Data</th><th>Ações</th></tr></thead>' +
            '<tbody>' + rows + '</tbody></table></div>';

        // Delegação de eventos — evita montar onclick com o nome do arquivo dentro de JS inline.
        container.querySelectorAll('[data-restore]').forEach(el =>
            el.addEventListener('click', () => restoreFromServer(el.getAttribute('data-restore'))));
        container.querySelectorAll('[data-delete]').forEach(el =>
            el.addEventListener('click', () => deleteBackup(el.getAttribute('data-delete'))));
    }).catch(() => {
        container.innerHTML = '<p class="text-danger">Erro de comunicação com o servidor.</p>';
    });
}

/** Abre a confirmação forte (digitar RESTAURAR) antes de qualquer restauração. */
function askRestoreConfirmation(label, run) {
    pendingRestore = { label, run };
    document.getElementById('restore-source-label').textContent = label;
    document.getElementById('restore-confirm-input').value = '';
    document.getElementById('restore-confirm-input').disabled = false;
    document.getElementById('restore-confirm-btn').disabled = true;
    document.getElementById('restore-cancel-btn').disabled = false;
    document.getElementById('restore-progress').style.display = 'none';
    $('#restoreConfirmModal').modal('show');
}

function runPendingRestore() {
    if (!pendingRestore) return;
    const btn = document.getElementById('restore-confirm-btn');
    btn.disabled = true;
    document.getElementById('restore-cancel-btn').disabled = true;
    document.getElementById('restore-confirm-input').disabled = true;
    document.getElementById('restore-progress').style.display = '';

    pendingRestore.run()
        .then(data => {
            $('#restoreConfirmModal').modal('hide');
            if (data.success) {
                const safety = data.data && data.data.safety_backup ? `\n\nBackup de segurança do estado anterior: ${data.data.safety_backup}` : '';
                alert('Banco restaurado com sucesso!' + safety + '\n\nA página será recarregada. Se a sessão tiver sido encerrada, entre de novo.');
                window.location.reload();
            } else {
                showBackupNotice('danger', 'Restauração não concluída: ' + data.message);
                refreshBackupPanel();
            }
        })
        .catch(() => {
            $('#restoreConfirmModal').modal('hide');
            showBackupNotice('danger', 'Erro de comunicação com o servidor. Confira a lista de backups e o estado do banco antes de tentar de novo.');
        })
        .finally(() => { pendingRestore = null; });
}

/** Restaura a partir de um backup salvo no servidor. */
function restoreFromServer(filename) {
    askRestoreConfirmation(filename, () => backupApi('restore_file', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ filename: filename })
    }));
}

/** Restaura a partir de um arquivo .sql enviado pelo administrador. */
function restoreFromUpload() {
    const fileInput = document.getElementById('backup-file-input');
    if (!fileInput || !fileInput.files.length) {
        showBackupNotice('warning', 'Selecione um arquivo .sql de backup.');
        return;
    }
    const file = fileInput.files[0];
    if (!/\.sql$/i.test(file.name)) {
        showBackupNotice('warning', 'Apenas arquivos .sql são aceitos.');
        return;
    }
    if (file.size > 50 * 1024 * 1024) {
        showBackupNotice('warning', 'Arquivo muito grande (máx 50 MB).');
        return;
    }
    askRestoreConfirmation(`arquivo enviado "${file.name}"`, () => {
        const formData = new FormData();
        formData.append('backup_file', file);
        return backupApi('restore_upload', { method: 'POST', body: formData });
    });
}

/** Exclui um backup do servidor. */
function deleteBackup(filename) {
    if (!confirm('Excluir o backup "' + filename + '"? Esta ação não pode ser desfeita.')) return;

    backupApi('delete?file=' + encodeURIComponent(filename), { method: 'DELETE' })
        .then(data => {
            if (data.success) {
                refreshBackupPanel();
            } else {
                showBackupNotice('danger', 'Erro: ' + data.message);
            }
        })
        .catch(() => showBackupNotice('danger', 'Erro de comunicação com o servidor.'));
}

/** Aviso no topo da aba Backup (em vez de alert() bloqueante). */
function showBackupNotice(type, message) {
    const tab = document.getElementById('backup-tab');
    if (!tab) return alert(message);
    let box = document.getElementById('backup-notice');
    if (!box) {
        box = document.createElement('div');
        box.id = 'backup-notice';
        tab.insertBefore(box, tab.firstChild);
    }
    box.className = 'alert alert-' + type + ' alert-dismissible';
    box.innerHTML = '<button type="button" class="close" onclick="this.parentElement.style.display=\'none\'">&times;</button>';
    box.appendChild(document.createTextNode(message));
    box.style.display = '';
    box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

