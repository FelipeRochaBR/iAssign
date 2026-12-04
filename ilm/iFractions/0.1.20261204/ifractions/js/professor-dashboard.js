/**
 * Professor Dashboard JavaScript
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
const professorId = userData.user_id || 0;

const classesPageSize = 5;
let classesCurrentPage = 1;
let classesData = [];
let classSearchTerm = '';
let classFilterSemester = '';
let classFilterYear = '';
let classFilterStatus = '';
let classSortOrder = 'name_asc';

const studentsPageSize = 8;
let studentsCurrentPage = 1;
let studentsData = [];
let currentClassForStudents = 0;

/**
 * Load all professor data
 */
function loadProfessorData() {
    loadClasses();
}

/**
 * Load professor's classes
 */
function loadClasses() {
    fetch(window.IFR_API.professor + 'classes/list', {
        headers: { 'Authorization': `Bearer ${userData.session_token}` }
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            classesData = data.data;
            classesCurrentPage = 1;
            renderClassesPage();
            if (typeof window.populateDashboardGraphClassFilter === 'function') {
                window.populateDashboardGraphClassFilter(data.data);
            }
            updateImportClassSelect(data.data);
            populateYearFilter(data.data);
            const totalClasses = document.getElementById('total-classes');
            if (totalClasses) totalClasses.textContent = data.data.length;
        }
    })
    .catch(e => console.error('Erro:', e));
}

/**
 * Render classes page
 */
function renderClassesPage() {
    if (!document.getElementById('classes-list')) return;

    const filtered = classesData.filter(cls => {
        if (classSearchTerm) {
            const search = classSearchTerm.toLowerCase();
            if (!cls.name.toLowerCase().includes(search)) {
                return false;
            }
        }

        if (classFilterSemester && String(cls.semester) !== String(classFilterSemester)) {
            return false;
        }

        if (classFilterYear && String(cls.school_year) !== String(classFilterYear)) {
            return false;
        }

        if (classFilterStatus) {
            const isActive = String(cls.is_active) === '1';
            if (classFilterStatus === 'active' && !isActive) return false;
            if (classFilterStatus === 'inactive' && isActive) return false;
        }

        return true;
    });

    const sorted = filtered.slice();
    if (classSortOrder === 'name_asc') {
        sorted.sort((a, b) => a.name.localeCompare(b.name));
    } else if (classSortOrder === 'name_desc') {
        sorted.sort((a, b) => b.name.localeCompare(a.name));
    } else if (classSortOrder === 'students_asc') {
        sorted.sort((a, b) => a.student_count - b.student_count);
    } else if (classSortOrder === 'students_desc') {
        sorted.sort((a, b) => b.student_count - a.student_count);
    } else if (classSortOrder === 'created_asc') {
        sorted.sort((a, b) => new Date(a.created_at) - new Date(b.created_at));
    } else if (classSortOrder === 'created_desc') {
        sorted.sort((a, b) => new Date(b.created_at) - new Date(a.created_at));
    }

    const start = (classesCurrentPage - 1) * classesPageSize;
    const pageItems = sorted.slice(start, start + classesPageSize);
    renderClasses(pageItems);
    renderPagination('classes-pagination', sorted.length, classesCurrentPage, classesPageSize, page => {
        classesCurrentPage = page;
        renderClassesPage();
    });
}

/**
 * Render classes
 */
function renderClasses(classes) {
    const t = window.i18n ? window.i18n.t : (key => key);
    const html = classes.length > 0 ? classes.map(cls => {
        const statusLabel = String(cls.is_active) === '1'
            ? `<span class="label label-success">${t('prof.status_active')}</span>`
            : `<span class="label label-default">${t('prof.status_inactive')}</span>`;

        return `
        <div class="list-group-item class-card">
            <div class="row">
                <div class="col-md-8">
                    <h4>${escapeHtml(cls.name)}</h4>
                    <small>
                        <span class="label label-info">${cls.school_year} / ${cls.semester}º ${t('prof.semester_suffix')}</span>
                        ${statusLabel}
                        <span class="badge">${cls.student_count} ${t('prof.students_suffix')}</span>
                        <span class="badge">${cls.total_exercises} ${t('prof.exercises_suffix')}</span>
                    </small>
                </div>
                <div class="col-md-4 text-right">
                    <div class="class-card-actions">
                        <button class="btn btn-sm btn-primary" onclick="manageClass(${cls.id})">
                            <span class="glyphicon glyphicon-cog"></span> ${t('prof.manage_btn')}
                        </button>
                        <button class="btn btn-sm btn-default" onclick="viewAnalytics(${cls.id})">
                            <span class="glyphicon glyphicon-stats"></span> ${t('prof.analytics')}
                        </button>
                        <button class="btn btn-sm btn-default" onclick="toggleClassStatus(${cls.id}, ${cls.is_active})">
                            <span class="glyphicon glyphicon-refresh"></span> ${String(cls.is_active) === '1' ? t('prof.deactivate_btn') : t('prof.activate_btn')}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    }).join('') : `<p class="text-muted">${t('prof.no_classes_yet')}</p>`;

    document.getElementById('classes-list').innerHTML = html;
}

/**
 * Update import class select
 */
function updateImportClassSelect(classes) {
    const t = window.i18n ? window.i18n.t : (key => key);
    const select = document.getElementById('import-class-select');
    select.innerHTML = `<option value="">${t('prof.choose_class_placeholder')}</option>` +
        classes.map(cls => `<option value="${cls.id}">${escapeHtml(cls.name)}</option>`).join('');
}

function populateYearFilter(classes) {
    const t = window.i18n ? window.i18n.t : (key => key);
    const select = document.getElementById('class-year-filter');
    if (!select) return;

    const yearSet = new Set();
    classes.forEach(cls => {
        if (cls.school_year) {
            yearSet.add(String(cls.school_year));
        }
    });

    const years = Array.from(yearSet).sort((a, b) => Number(b) - Number(a));
    const options = [`<option value="">${t('prof.all_years')}</option>`];
    years.forEach(year => {
        options.push(`<option value="${year}">${year}</option>`);
    });

    select.innerHTML = options.join('');
}

/**
 * Load statistics
 */
function renderPagination(containerId, totalItems, currentPage, pageSize, onPageChange) {
    const totalPages = Math.ceil(totalItems / pageSize);
    const container = document.getElementById(containerId);
    if (!container) return;

    if (totalPages <= 1) {
        container.innerHTML = '';
        return;
    }

    const pageItems = [];
    const startPage = Math.max(1, currentPage - 2);
    const endPage = Math.min(totalPages, currentPage + 2);

    if (currentPage > 1) {
        pageItems.push(`<li><a href="#" data-page="${currentPage - 1}">&laquo;</a></li>`);
    } else {
        pageItems.push('<li class="disabled"><span>&laquo;</span></li>');
    }

    for (let page = startPage; page <= endPage; page++) {
        const active = page === currentPage ? 'class="active"' : '';
        pageItems.push(`<li ${active}><a href="#" data-page="${page}">${page}</a></li>`);
    }

    if (currentPage < totalPages) {
        pageItems.push(`<li><a href="#" data-page="${currentPage + 1}">&raquo;</a></li>`);
    } else {
        pageItems.push('<li class="disabled"><span>&raquo;</span></li>');
    }

    container.innerHTML = pageItems.join('');
    container.querySelectorAll('a[data-page]').forEach(link => {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            const page = parseInt(this.dataset.page, 10);
            if (!Number.isNaN(page) && page !== currentPage) {
                onPageChange(page);
            }
        });
    });
}

window.showEnrollModalInternal = function() {
    populateEnrollClassSelect(classesData);
    const listContainer = document.getElementById('enroll-students-list');
    if (listContainer) {
        const t = window.i18n ? window.i18n.t : (key => key);
        listContainer.innerHTML = `<p class="text-muted">${t('prof.select_class_to_load_students')}</p>`;
    }
    $('#enrollModal').modal('show');
};

function populateEnrollClassSelect(classes) {
    const t = window.i18n ? window.i18n.t : (key => key);
    const select = document.getElementById('enroll-class-select');
    if (!select) return;
    select.innerHTML = `<option value="">${t('prof.choose_class_placeholder')}</option>` +
        classes.map(cls => `<option value="${cls.id}">${escapeHtml(cls.name)}</option>`).join('');
}

function updateImportClassSelect(classes) {
    const t = window.i18n ? window.i18n.t : (key => key);
    const select = document.getElementById('import-class-select');
    select.innerHTML = `<option value="">${t('prof.choose_class_placeholder')}</option>` +
        classes.map(cls => `<option value="${cls.id}">${escapeHtml(cls.name)}</option>`).join('');
    updateEnrollClassSelect(classes);
}

function updateEnrollClassSelect(classes) {
    const t = window.i18n ? window.i18n.t : (key => key);
    const select = document.getElementById('enroll-class-select');
    if (!select) return;
    select.innerHTML = `<option value="">${t('prof.choose_class_placeholder')}</option>` +
        classes.map(cls => `<option value="${cls.id}">${escapeHtml(cls.name)}</option>`).join('');
}

function loadAvailableStudentsForClass(classId) {
    const listContainer = document.getElementById('enroll-students-list');
    if (!listContainer) return;
    listContainer.innerHTML = '<p class="text-muted">Carregando alunos disponíveis...</p>';
    fetch(window.IFR_API.professor + `students/available?class_id=${classId}`, {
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
    const listContainer = document.getElementById('enroll-students-list');
    if (!listContainer) return;
    if (!students || students.length === 0) {
        listContainer.innerHTML = '<p class="text-muted">Nenhum aluno disponível para matricular nesta turma.</p>';
        return;
    }
    listContainer.innerHTML = students.map(student => `
        <div class="checkbox">
            <label>
                <input type="checkbox" name="student_ids[]" value="${student.id}"> ${escapeHtml(student.full_name)} (${escapeHtml(student.email)})
            </label>
        </div>
    `).join('');
}

document.addEventListener('DOMContentLoaded', function() {
    const enrollClassSelect = document.getElementById('enroll-class-select');
    if (enrollClassSelect) {
        enrollClassSelect.addEventListener('change', function() {
            const classId = this.value;
            if (classId) {
                loadAvailableStudentsForClass(classId);
            } else {
                const listContainer = document.getElementById('enroll-students-list');
                if (listContainer) {
                    const t = window.i18n ? window.i18n.t : (key => key);
                    listContainer.innerHTML = `<p class="text-muted">${t('prof.select_class_to_load_students')}</p>`;
                }
            }
        });
    }

    const enrollForm = document.getElementById('enrollForm');
    if (enrollForm) {
        enrollForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const submitButton = this.querySelector('button[type="submit"]');
            submitButton.disabled = true;
            submitButton.textContent = 'Matriculando...';

            const classId = this.elements['class_id'].value;
            const selectedStudentIds = Array.from(this.querySelectorAll('input[name="student_ids[]"]:checked')).map(el => el.value);

            if (!classId || selectedStudentIds.length === 0) {
                alert('Selecione uma turma e pelo menos um aluno para matricular.');
                submitButton.disabled = false;
                submitButton.textContent = 'Matricular Selecionados';
                return;
            }

            fetch(window.IFR_API.professor + `students/enroll?class_id=${classId}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${userData.session_token}`
                },
                body: JSON.stringify({ student_ids: selectedStudentIds })
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    alert('Alunos matriculados com sucesso!');
                    $('#enrollModal').modal('hide');
                    loadClasses();
                } else {
                    alert('Erro: ' + data.message);
                }
            })
            .catch(() => alert('Erro de conexão ao matricular alunos.'))
            .finally(() => {
                submitButton.disabled = false;
                submitButton.textContent = 'Matricular Selecionados';
            });
        });
    }

    // Import form
    const searchInput = document.getElementById('class-search');
    const semesterFilter = document.getElementById('class-semester-filter');
    const sortOrderSelect = document.getElementById('class-sort-order');

    if (searchInput) {
        searchInput.addEventListener('input', function() {
            classSearchTerm = this.value.trim();
            classesCurrentPage = 1;
            renderClassesPage();
        });
    }

    if (semesterFilter) {
        semesterFilter.addEventListener('change', function() {
            classFilterSemester = this.value;
            classesCurrentPage = 1;
            renderClassesPage();
        });
    }

    const yearFilter = document.getElementById('class-year-filter');
    if (yearFilter) {
        yearFilter.addEventListener('change', function() {
            classFilterYear = this.value;
            classesCurrentPage = 1;
            renderClassesPage();
        });
    }

    const statusFilter = document.getElementById('class-status-filter');
    if (statusFilter) {
        statusFilter.addEventListener('change', function() {
            classFilterStatus = this.value;
            classesCurrentPage = 1;
            renderClassesPage();
        });
    }

    if (sortOrderSelect) {
        sortOrderSelect.addEventListener('change', function() {
            classSortOrder = this.value;
            classesCurrentPage = 1;
            renderClassesPage();
        });
    }

    const importForm = document.getElementById('importForm');
    if (importForm) {
        const importResult = document.getElementById('import-result');
        const importSummary = document.getElementById('import-summary');
        const importErrorList = document.getElementById('import-error-list');

        function clearImportResult() {
            if (importResult) {
                importResult.style.display = 'none';
                importSummary.textContent = '';
                importErrorList.innerHTML = '';
                importResult.className = 'alert alert-info';
            }
        }

        $('#importModal').on('show.bs.modal', clearImportResult);

        importForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const submitButton = this.querySelector('button[type="submit"]');
            const classId = this.elements['class_id'].value;
            const fileInput = this.elements['import_file'];
            
            if (!classId) {
                alert('Selecione uma turma para importar os alunos.');
                return;
            }
            if (!fileInput.files.length) {
                alert('Selecione um arquivo para importar.');
                return;
            }
            
            submitButton.disabled = true;
            submitButton.textContent = 'Importando...';
            document.getElementById('import-progress').style.display = 'block';
            document.getElementById('import-progress-bar').style.width = '0%';
            
            const formData = new FormData();
            formData.append('class_id', classId);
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
                    loadClasses();
                } else {
                    summary.textContent = `Erro: ${data.message}`;
                    errorList.innerHTML = '';
                    resultBox.className = 'alert alert-danger';
                }
            })
            .catch(() => {
                const resultBox = document.getElementById('import-result');
                const summary = document.getElementById('import-summary');
                const errorList = document.getElementById('import-error-list');
                resultBox.style.display = 'block';
                resultBox.className = 'alert alert-danger';
                summary.textContent = 'Erro de conexão ao importar alunos.';
                errorList.innerHTML = '';
            })
            .finally(() => {
                submitButton.disabled = false;
                submitButton.textContent = 'Importar';
                document.getElementById('import-progress').style.display = 'none';
            });
        });
    }
});

/**
 * Manage class students
 */
function manageClass(classId) {
    // Load students and show modal
    fetch(window.IFR_API.professor + `students/list?class_id=${classId}`, {
        headers: { 'Authorization': `Bearer ${userData.session_token}` }
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            studentsData = data.data;
            studentsCurrentPage = 1;
            currentClassForStudents = classId;
            showStudentsModal(data.data, classId);
        }
    });
}

function showStudentsModal(students, classId) {
    currentClassForStudents = classId;
    studentsData = students;
    studentsCurrentPage = 1;
    document.getElementById('students-modal-title').textContent = `Alunos da Turma ${classId}`;
    renderStudentsPage();
    $('#studentsModal').modal('show');
}

function renderStudentsPage() {
    const start = (studentsCurrentPage - 1) * studentsPageSize;
    const pageItems = studentsData.slice(start, start + studentsPageSize);
    const html = pageItems.length > 0 ? `
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>Nome</th>
                    <th>Email</th>
                    <th>Exercícios</th>
                    <th>Acertos</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                ${pageItems.map(s => `
                    <tr>
                        <td>${escapeHtml(s.full_name)}</td>
                        <td>${escapeHtml(s.email)}</td>
                        <td>${s.exercises}</td>
                        <td>${s.hits}</td>
                        <td>
                            <button class="btn btn-sm btn-danger" onclick="removeStudent(${s.enrollment_id}, ${currentClassForStudents})">
                                Remover
                            </button>
                        </td>
                    </tr>
                `).join('')}
            </tbody>
        </table>
    ` : '<p>Nenhum aluno inscrito ainda.</p>';

    document.getElementById('students-table-container').innerHTML = html;
    renderPagination('students-pagination', studentsData.length, studentsCurrentPage, studentsPageSize, page => {
        studentsCurrentPage = page;
        renderStudentsPage();
    });
}

function removeStudent(enrollmentId, classId) {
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
            studentsData = studentsData.filter(s => s.enrollment_id !== enrollmentId);
            renderStudentsPage();
            loadClasses();
        } else {
            alert('Erro ao remover aluno: ' + data.message);
        }
    })
    .catch(() => alert('Erro de conexão ao remover aluno.'));
}

/**
 * View class analytics
 */
function viewAnalytics(classId) {
    fetch(window.IFR_API.professor + `class_analytics?class_id=${classId}`, {
        headers: { 'Authorization': `Bearer ${userData.session_token}` }
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showAnalyticsModal(data.data);
        }
    });
}

function toggleClassStatus(classId, currentStatus) {
    const isActive = currentStatus === 1 || currentStatus === '1';
    const actionText = isActive ? 'desativar' : 'ativar';
    if (!confirm(`Deseja realmente ${actionText} esta turma?`)) {
        return;
    }

    fetch(window.IFR_API.professor + `classes/update`, {
        method: 'PUT',
        headers: {
            'Content-Type': 'application/json',
            'Authorization': `Bearer ${userData.session_token}`
        },
        body: JSON.stringify({
            class_id: classId,
            is_active: isActive ? 0 : 1,
            class_name: '',
            description: ''
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert(`Turma ${isActive ? 'desativada' : 'ativada'} com sucesso.`);
            loadClasses();
        } else {
            alert('Erro ao atualizar status da turma: ' + data.message);
        }
    })
    .catch(() => alert('Erro de conexão ao atualizar status da turma.'));
}

/**
 * Show students modal
 */
/**
 * Show analytics modal
 */
function showAnalyticsModal(analytics) {
    const stats = analytics.class_stats;
    const msg = `
Análise da Turma:
- Alunos: ${stats.total_students}
- Exercícios: ${stats.total_exercises}
- Acertos: ${stats.total_hits}
- Erros: ${stats.total_errors}
- Taxa de Sucesso: ${Math.round(stats.avg_success_rate || 0)}%
    `;
    alert(msg);
}

/**
 * Refresh data
 */
function refreshData() {
    loadProfessorData();
    alert('Dados atualizados!');
}

/**
 * Escape HTML
 */
function escapeHtml(text) {
    const map = {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'};
    return text.replace(/[&<>"']/g, m => map[m]);
}
