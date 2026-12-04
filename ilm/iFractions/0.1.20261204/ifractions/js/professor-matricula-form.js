/**
 * Matrícula de Alunos nas Turmas
 * LInE - Free Education, Private Data
 */

const userData = (() => {
    try {
        return JSON.parse(localStorage.getItem('user_data') || '{}');
    } catch (e) {
        console.warn('Invalid user_data in localStorage, using empty object.', e);
        return {};
    }
})();

let allClasses = [];
let currentClassId = '';

document.addEventListener('DOMContentLoaded', function() {
    loadClassOptions();

    document.getElementById('class-select').addEventListener('change', function() {
        currentClassId = this.value;
        clearAllMessages();
        if (currentClassId) {
            document.getElementById('class-dependent-panels').style.display = 'block';
            loadAvailableStudents();
            loadEnrolledStudents();
        } else {
            document.getElementById('class-dependent-panels').style.display = 'none';
        }
    });

    document.getElementById('enroll-form').addEventListener('submit', handleEnrollSubmit);
    document.getElementById('import-form').addEventListener('submit', handleImportSubmit);
    document.getElementById('new-student-form').addEventListener('submit', handleNewStudentSubmit);
});

/** Professor cadastra um estudante vinculado: conta ativa + matrícula imediata na turma. */
function handleNewStudentSubmit(e) {
    e.preventDefault();
    const form = e.target;
    const box = document.getElementById('new-student-message');
    const show = (ok, msg) => {
        box.className = 'alert ' + (ok ? 'alert-success' : 'alert-danger');
        box.textContent = msg;
        box.style.display = 'block';
    };
    const payload = {
        full_name: form.elements['full_name'].value.trim(),
        email:     form.elements['email'].value.trim(),
        username:  form.elements['username'].value.trim(),
        password:  form.elements['password'].value
    };
    if (!payload.full_name || !payload.email || !payload.username || !payload.password) {
        show(false, 'Preencha nome, e-mail, usuário e senha.');
        return;
    }
    if (payload.password.length < 8) {
        show(false, 'A senha deve ter pelo menos 8 caracteres.');
        return;
    }

    const btn = document.getElementById('new-student-btn');
    const originalHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="glyphicon glyphicon-refresh spinning"></span> Cadastrando...';

    fetch(window.IFR_API.professor + `students/create?class_id=${currentClassId}`, {
        method: 'POST',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
    })
    .then(r => r.json())
    .then(data => {
        show(data.success, data.message);
        if (data.success) {
            form.reset();
            loadEnrolledStudents();
        }
    })
    .catch(() => show(false, 'Erro ao conectar ao servidor. Tente novamente.'))
    .finally(() => { btn.disabled = false; btn.innerHTML = originalHtml; });
}

function loadClassOptions() {
    fetch(window.IFR_API.professor + 'classes/list', {
        headers: { 'Authorization': `Bearer ${userData.session_token}` }
    })
    .then(r => r.json())
    .then(data => {
        const select = document.getElementById('class-select');
        if (data.success && data.data.length) {
            allClasses = data.data;
            select.innerHTML = '<option value="">Escolha uma turma...</option>' +
                allClasses.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');
        } else {
            select.innerHTML = '<option value="">Nenhuma turma cadastrada</option>';
        }
    })
    .catch(() => {
        document.getElementById('class-select').innerHTML = '<option value="">Erro ao carregar turmas</option>';
    });
}

function loadAvailableStudents() {
    const listContainer = document.getElementById('available-students-list');
    listContainer.innerHTML = '<p class="text-muted">Carregando alunos disponíveis...</p>';

    fetch(window.IFR_API.professor + `students/available?class_id=${currentClassId}`, {
        headers: { 'Authorization': `Bearer ${userData.session_token}` }
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            renderAvailableStudents(data.data);
        } else {
            listContainer.innerHTML = `<p class="text-danger">Erro ao carregar alunos: ${escapeHtml(data.message)}</p>`;
        }
    })
    .catch(() => {
        listContainer.innerHTML = '<p class="text-danger">Erro de conexão ao carregar alunos.</p>';
    });
}

function renderAvailableStudents(students) {
    const listContainer = document.getElementById('available-students-list');
    if (!students || students.length === 0) {
        listContainer.innerHTML = '<p class="text-muted">Nenhum aluno disponível para matricular nesta turma.</p>';
        return;
    }
    listContainer.innerHTML = students.map(student => `
        <div class="checkbox">
            <label>
                <input type="checkbox" name="student_ids[]" value="${student.id}"> ${escapeHtml(student.full_name)} (${escapeHtml(student.email)})
                ${Number(student.is_active) === 0 ? '<span class="label label-warning">pendente de ativação</span>' : ''}
                ${student.modalidade_acesso === 'independente' ? '<span class="label label-info" title="Estuda sem turma; ao matricular passa a ser vinculado">independente</span>' : ''}
            </label>
        </div>
    `).join('');
}

function handleEnrollSubmit(e) {
    e.preventDefault();

    const studentIds = Array.from(document.querySelectorAll('#available-students-list input[name="student_ids[]"]:checked'))
        .map(el => parseInt(el.value, 10));

    if (!studentIds.length) {
        showEnrollError('Selecione ao menos um aluno.');
        return;
    }

    const submitBtn = document.getElementById('enroll-submit-btn');
    const originalHtml = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="glyphicon glyphicon-refresh spinning"></span> Matriculando...';

    fetch(window.IFR_API.professor + `students/enroll?class_id=${currentClassId}`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Authorization': `Bearer ${userData.session_token}`
        },
        body: JSON.stringify({ student_ids: studentIds })
    })
    .then(r => r.json())
    .then(data => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalHtml;

        if (data.success) {
            showEnrollSuccess(data.message);
            loadAvailableStudents();
            loadEnrolledStudents();
        } else {
            showEnrollError(data.message);
        }
    })
    .catch(() => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalHtml;
        showEnrollError('Erro ao conectar ao servidor. Tente novamente.');
    });
}

function handleImportSubmit(e) {
    e.preventDefault();

    const fileInput = document.getElementById('import-file');
    if (!fileInput.files.length) {
        return;
    }

    const submitBtn = document.getElementById('import-submit-btn');
    const originalHtml = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="glyphicon glyphicon-refresh spinning"></span> Importando...';
    document.getElementById('import-progress').style.display = 'block';
    document.getElementById('import-progress-bar').style.width = '0%';

    const formData = new FormData();
    formData.append('class_id', currentClassId);
    formData.append('import_file', fileInput.files[0]);

    fetch(window.IFR_API.shared + 'api/import_csv', {
        method: 'POST',
        headers: { 'Authorization': `Bearer ${userData.session_token}` },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        document.getElementById('import-progress-bar').style.width = '100%';
        const resultBox = document.getElementById('import-result');
        const summary = document.getElementById('import-summary');
        const errorList = document.getElementById('import-error-list');
        resultBox.style.display = 'block';

        if (data.success) {
            summary.textContent = `Importação concluída: ${data.data.success}/${data.data.total} importados, ${data.data.errors} falhas.`;
            if (Array.isArray(data.data.error_list) && data.data.error_list.length) {
                errorList.innerHTML = '<strong>Erros:</strong><ul>' + data.data.error_list.map(e => `<li>${escapeHtml(e)}</li>`).join('') + '</ul>';
                resultBox.className = 'alert alert-warning';
            } else {
                errorList.innerHTML = '<strong>Nenhum erro encontrado.</strong>';
                resultBox.className = 'alert alert-success';
            }
            document.getElementById('import-form').reset();
            loadAvailableStudents();
            loadEnrolledStudents();
        } else {
            summary.textContent = `Erro: ${data.message}`;
            errorList.innerHTML = '';
            resultBox.className = 'alert alert-danger';
        }
    })
    .catch(() => {
        const resultBox = document.getElementById('import-result');
        resultBox.style.display = 'block';
        resultBox.className = 'alert alert-danger';
        document.getElementById('import-summary').textContent = 'Erro de conexão ao importar alunos.';
        document.getElementById('import-error-list').innerHTML = '';
    })
    .finally(() => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalHtml;
        document.getElementById('import-progress').style.display = 'none';
    });
}

function loadEnrolledStudents() {
    const tbody = document.getElementById('enrolled-students-list');
    tbody.innerHTML = '<tr><td colspan="6" class="text-muted">Carregando...</td></tr>';

    fetch(window.IFR_API.professor + `students/list?class_id=${currentClassId}`, {
        headers: { 'Authorization': `Bearer ${userData.session_token}` }
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            renderEnrolledStudents(data.data);
        } else {
            tbody.innerHTML = `<tr><td colspan="6" class="text-danger">Erro ao carregar alunos: ${escapeHtml(data.message)}</td></tr>`;
        }
    })
    .catch(() => {
        tbody.innerHTML = '<tr><td colspan="6" class="text-danger">Erro de conexão ao carregar alunos.</td></tr>';
    });
}

function renderEnrolledStudents(students) {
    const tbody = document.getElementById('enrolled-students-list');
    if (!students || students.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" class="text-muted">Nenhum aluno matriculado nesta turma.</td></tr>';
        return;
    }

    const otherClasses = allClasses.filter(c => String(c.id) !== String(currentClassId));
    const transferOptions = otherClasses.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');

    tbody.innerHTML = students.map(s => {
        const isActive = Number(s.is_active) === 1;
        return `
        <tr>
            <td>${escapeHtml(s.full_name)}</td>
            <td>${escapeHtml(s.email)}</td>
            <td>${s.exercises}</td>
            <td>${s.hits}</td>
            <td>
                <span class="label ${isActive ? 'label-success' : 'label-warning'}">${isActive ? 'Ativo' : 'Pendente'}</span>
            </td>
            <td>
                <button type="button" class="btn btn-xs ${isActive ? 'btn-default' : 'btn-success'}" onclick="handleActivate(${s.id}, ${!isActive})">
                    <span class="glyphicon glyphicon-${isActive ? 'ban-circle' : 'ok'}"></span> ${isActive ? 'Desativar' : 'Ativar'}
                </button>
                ${otherClasses.length ? `
                    <select class="form-control transfer-select" id="transfer-select-${s.enrollment_id}">
                        ${transferOptions}
                    </select>
                    <button type="button" class="btn btn-xs btn-default" onclick="handleTransfer(${s.enrollment_id})">
                        <span class="glyphicon glyphicon-transfer"></span> Transferir
                    </button>
                ` : ''}
                <button type="button" class="btn btn-xs btn-danger" onclick="handleRemove(${s.enrollment_id})">
                    <span class="glyphicon glyphicon-remove"></span> Remover
                </button>
            </td>
        </tr>
    `;
    }).join('');
}

function handleTransfer(enrollmentId) {
    const select = document.getElementById(`transfer-select-${enrollmentId}`);
    const newClassId = parseInt(select.value, 10);
    if (!newClassId) {
        return;
    }

    fetch(window.IFR_API.professor + 'students/update', {
        method: 'PUT',
        headers: {
            'Content-Type': 'application/json',
            'Authorization': `Bearer ${userData.session_token}`
        },
        body: JSON.stringify({ enrollment_id: enrollmentId, new_class_id: newClassId })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showTransferSuccess(data.message);
            loadAvailableStudents();
            loadEnrolledStudents();
        } else {
            showTransferError(data.message);
        }
    })
    .catch(() => showTransferError('Erro de conexão ao transferir aluno.'));
}

function handleActivate(studentId, active) {
    fetch(window.IFR_API.professor + 'students/activate', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Authorization': `Bearer ${userData.session_token}`
        },
        body: JSON.stringify({ student_id: studentId, active: active })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showTransferSuccess(data.message);
            loadEnrolledStudents();
        } else {
            showTransferError(data.message);
        }
    })
    .catch(() => showTransferError('Erro de conexão ao ativar/desativar aluno.'));
}

function handleRemove(enrollmentId) {
    if (!confirm('Remover este aluno da turma?')) {
        return;
    }

    fetch(window.IFR_API.professor + `students/remove?enrollment_id=${enrollmentId}`, {
        method: 'DELETE',
        headers: { 'Authorization': `Bearer ${userData.session_token}` }
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showTransferSuccess(data.message);
            loadAvailableStudents();
            loadEnrolledStudents();
        } else {
            showTransferError(data.message);
        }
    })
    .catch(() => showTransferError('Erro de conexão ao remover aluno.'));
}

function showEnrollError(message) {
    const errorDiv = document.getElementById('enroll-error-message');
    const successDiv = document.getElementById('enroll-success-message');
    errorDiv.textContent = message;
    errorDiv.style.display = 'block';
    successDiv.style.display = 'none';
}

function showEnrollSuccess(message) {
    const errorDiv = document.getElementById('enroll-error-message');
    const successDiv = document.getElementById('enroll-success-message');
    successDiv.textContent = message;
    successDiv.style.display = 'block';
    errorDiv.style.display = 'none';
}

function showTransferError(message) {
    const errorDiv = document.getElementById('transfer-error-message');
    const successDiv = document.getElementById('transfer-success-message');
    errorDiv.textContent = message;
    errorDiv.style.display = 'block';
    successDiv.style.display = 'none';
}

function showTransferSuccess(message) {
    const errorDiv = document.getElementById('transfer-error-message');
    const successDiv = document.getElementById('transfer-success-message');
    successDiv.textContent = message;
    successDiv.style.display = 'block';
    errorDiv.style.display = 'none';
}

function clearAllMessages() {
    ['enroll-error-message', 'enroll-success-message', 'transfer-error-message', 'transfer-success-message'].forEach(id => {
        document.getElementById(id).style.display = 'none';
    });
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}
