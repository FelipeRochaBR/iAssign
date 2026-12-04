/**
 * Formulário de Turma (Cadastrar)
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

let classesData = [];

document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('school_year').value = new Date().getFullYear();

    loadClasses();

    const form = document.getElementById('class-form');
    form.addEventListener('submit', handleSubmit);

    document.getElementById('cancel-edit-btn').addEventListener('click', resetForm);

    ['class_name', 'description', 'school_year', 'semester'].forEach(function(id) {
        document.getElementById(id).addEventListener('input', clearMessages);
    });
});

function loadClasses() {
    fetch(window.IFR_API.professor + 'classes/list', {
        headers: { 'Authorization': `Bearer ${userData.session_token}` }
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            classesData = data.data;
            renderClassesList(classesData);
        }
    })
    .catch(() => {
        document.getElementById('classes-list').innerHTML =
            '<tr><td colspan="4" class="text-danger">Erro ao carregar turmas.</td></tr>';
    });
}

function renderClassesList(classes) {
    const tbody = document.getElementById('classes-list');
    if (!classes.length) {
        tbody.innerHTML = '<tr><td colspan="4" class="text-muted">Nenhuma turma cadastrada ainda.</td></tr>';
        return;
    }
    tbody.innerHTML = classes.map(c => `
        <tr>
            <td>${escapeHtml(c.name)}</td>
            <td>${escapeHtml(String(c.school_year))}</td>
            <td>${escapeHtml(String(c.semester))}</td>
            <td>
                <button type="button" class="btn btn-xs btn-default" onclick="editClass(${c.id})">
                    <span class="glyphicon glyphicon-pencil"></span> Editar
                </button>
            </td>
        </tr>
    `).join('');
}

function editClass(id) {
    const cls = classesData.find(c => c.id === id);
    if (!cls) return;

    document.getElementById('class_id').value = cls.id;
    document.getElementById('class_name').value = cls.name;
    document.getElementById('description').value = cls.description || '';

    // Ano letivo e semestre não são editáveis (a API só altera nome/descrição)
    document.getElementById('school_year').disabled = true;
    document.getElementById('semester').disabled = true;

    document.getElementById('form-title').textContent = 'Alterar Turma';
    document.getElementById('submit-btn-text').textContent = 'Salvar Alteração';
    document.getElementById('cancel-edit-btn').style.display = 'block';

    clearMessages();
    document.getElementById('class-form').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function resetForm() {
    document.getElementById('class-form').reset();
    document.getElementById('class_id').value = '';
    document.getElementById('school_year').value = new Date().getFullYear();

    document.getElementById('school_year').disabled = false;
    document.getElementById('semester').disabled = false;

    document.getElementById('form-title').textContent = 'Cadastrar Turma';
    document.getElementById('submit-btn-text').textContent = 'Cadastrar Turma';
    document.getElementById('cancel-edit-btn').style.display = 'none';
    clearMessages();
}

function handleSubmit(e) {
    e.preventDefault();

    const classId = document.getElementById('class_id').value;
    const isEdit = !!classId;

    const submitBtn = document.getElementById('submit-btn');
    const originalHtml = submitBtn.innerHTML;

    if (isEdit) {
        const payload = {
            class_id: parseInt(classId, 10),
            class_name: document.getElementById('class_name').value.trim(),
            description: document.getElementById('description').value.trim()
        };

        if (!payload.class_name) {
            showError('Nome é obrigatório.');
            return;
        }

        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="glyphicon glyphicon-refresh spinning"></span> Salvando...';

        fetch(window.IFR_API.professor + 'classes/update', {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': `Bearer ${userData.session_token}`
            },
            body: JSON.stringify(payload)
        })
        .then(r => r.json())
        .then(data => {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalHtml;

            if (data.success) {
                showSuccess(data.message);
                resetForm();
                loadClasses();
            } else {
                showError(data.message);
            }
        })
        .catch(() => {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalHtml;
            showError('Erro ao conectar ao servidor. Tente novamente.');
        });
        return;
    }

    const payload = {
        class_name: document.getElementById('class_name').value.trim(),
        description: document.getElementById('description').value.trim(),
        school_year: document.getElementById('school_year').value,
        semester: document.getElementById('semester').value
    };

    if (!payload.class_name) {
        showError('Nome é obrigatório.');
        return;
    }

    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="glyphicon glyphicon-refresh spinning"></span> Cadastrando...';

    fetch(window.IFR_API.professor + 'classes/create', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Authorization': `Bearer ${userData.session_token}`
        },
        body: JSON.stringify(payload)
    })
    .then(r => r.json())
    .then(data => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalHtml;

        if (data.success) {
            showSuccess(data.message);
            document.getElementById('class-form').reset();
            document.getElementById('school_year').value = new Date().getFullYear();
            loadClasses();
        } else {
            showError(data.message);
        }
    })
    .catch(() => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalHtml;
        showError('Erro ao conectar ao servidor. Tente novamente.');
    });
}

function showError(message) {
    const errorDiv = document.getElementById('error-message');
    const successDiv = document.getElementById('success-message');
    errorDiv.textContent = message;
    errorDiv.style.display = 'block';
    successDiv.style.display = 'none';
    errorDiv.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function showSuccess(message) {
    const errorDiv = document.getElementById('error-message');
    const successDiv = document.getElementById('success-message');
    successDiv.textContent = message;
    successDiv.style.display = 'block';
    errorDiv.style.display = 'none';
}

function clearMessages() {
    document.getElementById('error-message').style.display = 'none';
    document.getElementById('success-message').style.display = 'none';
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}
