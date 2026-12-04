/**
 * Materiais da Disciplina — CRUD do professor (professor/materials/*).
 * Os materiais cadastrados aqui são a base de conhecimento que o Tutor IA
 * consulta (RAG) para os alunos matriculados na disciplina.
 * Textos via js/i18n (chaves mat.*), nos 5 idiomas da interface.
 * LInE - Free Education, Private Data
 */
(function () {
    'use strict';

    const TYPE_ICONS = { book: '📖', manual: '📘', video: '🎬', image: '🖼️', article: '📰', activity: '✏️', other: '📄' };

    let state = { materials: [], classes: [], concepts: [] };
    let editing = null; // material em edição (null = novo)

    /** Texto localizado com fallback em português se a chave faltar ou o i18n não carregar. */
    function tr(key, fallback) {
        if (window.i18n && typeof i18n.t === 'function') {
            const val = i18n.t(key);
            if (val && val !== key) return val;
        }
        return fallback;
    }

    function typeLabel(type) {
        const fallback = { book: 'Livro', manual: 'Manual', video: 'Vídeo', image: 'Imagem', article: 'Artigo', activity: 'Atividade', other: 'Outro' };
        return tr('mat.type_' + type, fallback[type] || type);
    }

    function api(action) {
        return window.IFR_API.professor + 'materials/' + action;
    }

    function esc(text) {
        const div = document.createElement('div');
        div.textContent = text == null ? '' : String(text);
        return div.innerHTML;
    }

    function $id(id) { return document.getElementById(id); }

    /** Campo do formulário por nome — form.title/form.id seriam atributos do <form>, não os inputs. */
    function field(name) { return $id('mat-form').elements.namedItem(name); }

    function load() {
        const classId = $id('mat-filter-class').value;
        $id('mat-list').innerHTML = '<p class="text-muted">' + esc(tr('mat.loading', 'Carregando...')) + '</p>';
        return fetch(api('list') + (classId ? '?class_id=' + encodeURIComponent(classId) : ''), { credentials: 'include' })
            .then(r => r.json())
            .then(resp => {
                if (!resp.success) throw new Error(resp.message || tr('mat.load_error', 'Erro ao carregar materiais'));
                state = resp.data;
                fillSelects();
                renderList();
            })
            .catch(err => {
                $id('mat-list').innerHTML = '<div class="alert alert-danger">' + esc(err.message) + '</div>';
            });
    }

    function fillSelects() {
        const filter = $id('mat-filter-class');
        const current = filter.value;
        filter.innerHTML = '<option value="">' + esc(tr('mat.all_classes', 'Todas as disciplinas')) + '</option>' +
            state.classes.map(c => '<option value="' + c.id + '">' + esc(c.name) + '</option>').join('');
        filter.value = current;

        const classSel = field('class_id');
        const classVal = classSel.value;
        classSel.innerHTML = state.classes
            .filter(c => c.is_active)
            .map(c => '<option value="' + c.id + '">' + esc(c.name) + '</option>').join('');
        if (classVal) classSel.value = classVal;

        const conceptSel = field('concept_id');
        const conceptVal = conceptSel.value;
        conceptSel.innerHTML = '<option value="">' + esc(tr('mat.none', '— nenhum —')) + '</option>' +
            state.concepts.map(c => '<option value="' + c.id + '">' + esc(c.label) + '</option>').join('');
        conceptSel.value = conceptVal;
    }

    function renderList() {
        const box = $id('mat-list');
        if (!state.classes.length) {
            box.innerHTML = '<div class="alert alert-warning">' + esc(tr('mat.no_classes', 'Cadastre uma turma/disciplina antes de adicionar materiais.')) + '</div>';
            $id('mat-new-btn').disabled = true;
            return;
        }
        $id('mat-new-btn').disabled = false;
        if (!state.materials.length) {
            box.innerHTML = '<p class="text-muted">' + esc(tr('mat.empty', 'Nenhum material cadastrado ainda.')) + '</p>';
            return;
        }
        const editTip = esc(tr('mat.edit_tip', 'Editar'));
        const deleteTip = esc(tr('mat.delete_tip', 'Remover'));
        box.innerHTML =
            '<div class="table-responsive"><table class="table table-condensed table-hover" style="font-size:13px">' +
            '<thead><tr>' +
                '<th>' + esc(tr('mat.col_material', 'Material')) + '</th>' +
                '<th>' + esc(tr('mat.type', 'Tipo')) + '</th>' +
                '<th>' + esc(tr('mat.language', 'Idioma')) + '</th>' +
                '<th>' + esc(tr('mat.concept', 'Tema (conceito)')) + '</th>' +
                '<th>' + esc(tr('mat.class', 'Disciplina')) + '</th>' +
                '<th></th>' +
            '</tr></thead><tbody>' +
            state.materials.map(m => {
                const link = m.file_url || m.url;
                const title = link
                    ? '<a href="' + esc(link) + '" target="_blank" rel="noopener noreferrer">' + esc(m.title) + '</a>'
                    : esc(m.title);
                return '<tr>' +
                    '<td>' + (TYPE_ICONS[m.material_type] || '') + ' ' + title +
                        (m.author ? '<br><small class="text-muted">' + esc(m.author) + '</small>' : '') + '</td>' +
                    '<td>' + esc(typeLabel(m.material_type)) + '</td>' +
                    '<td>' + esc(String(m.language).toUpperCase()) + '</td>' +
                    '<td>' + esc(m.concept_label || '—') + '</td>' +
                    '<td>' + esc(m.class_name) + '</td>' +
                    '<td class="text-right" style="white-space:nowrap">' +
                        '<button type="button" class="btn btn-xs btn-default" data-edit="' + m.id + '" title="' + editTip + '"><span class="glyphicon glyphicon-pencil"></span></button> ' +
                        '<button type="button" class="btn btn-xs btn-danger" data-delete="' + m.id + '" title="' + deleteTip + '"><span class="glyphicon glyphicon-trash"></span></button>' +
                    '</td></tr>';
            }).join('') +
            '</tbody></table></div>';
    }

    function renderFormTexts() {
        $id('mat-form-title').textContent = editing ? tr('mat.edit', 'Editar material') : tr('mat.new', 'Novo material');
        const fileBox = $id('mat-current-file');
        const keepRemove = fileBox.querySelector('input[name="remove_file"]');
        const removeChecked = keepRemove ? keepRemove.checked : false;
        fileBox.innerHTML = '';
        if (editing && editing.file_url) {
            fileBox.innerHTML = esc(tr('mat.current_file', 'Atual:')) +
                ' <a href="' + esc(editing.file_url) + '" target="_blank" rel="noopener noreferrer">' + esc(tr('mat.file_word', 'arquivo')) + '</a> ' +
                '<label style="font-weight:normal;margin-left:8px"><input type="checkbox" name="remove_file" value="1"' +
                (removeChecked ? ' checked' : '') + '> ' + esc(tr('mat.remove_file', 'remover')) + '</label>';
        }
    }

    function showForm(material) {
        const form = $id('mat-form');
        form.reset();
        editing = material || null;
        $id('mat-form-error').style.display = 'none';
        $id('mat-current-file').innerHTML = '';
        field('id').value = material ? material.id : '';
        const filterClass = $id('mat-filter-class').value;
        if (material) {
            ['title', 'material_type', 'language', 'author', 'keywords', 'description', 'content', 'url'].forEach(f => {
                field(f).value = material[f] == null ? '' : material[f];
            });
            field('class_id').value = material.class_id;
            field('concept_id').value = material.concept_id || '';
        } else if (filterClass) {
            field('class_id').value = filterClass;
        }
        renderFormTexts();
        form.style.display = 'block';
        field('title').focus();
    }

    function hideForm() {
        editing = null;
        $id('mat-form').style.display = 'none';
    }

    function save(e) {
        e.preventDefault();
        const form = $id('mat-form');
        const btn = $id('mat-save-btn');
        const errBox = $id('mat-form-error');
        errBox.style.display = 'none';
        btn.disabled = true;

        fetch(api('save'), { method: 'POST', credentials: 'include', body: new FormData(form) })
            .then(r => r.json())
            .then(resp => {
                btn.disabled = false;
                if (!resp.success) {
                    errBox.textContent = resp.message || tr('mat.save_error', 'Erro ao salvar');
                    errBox.style.display = 'block';
                    return;
                }
                hideForm();
                load();
            })
            .catch(err => {
                btn.disabled = false;
                errBox.textContent = tr('mat.network_error', 'Erro de rede') + ': ' + err.message;
                errBox.style.display = 'block';
            });
    }

    function remove(id) {
        const m = state.materials.find(x => String(x.id) === String(id));
        if (!m || !confirm(tr('mat.confirm_delete', 'Remover o material') + ' "' + m.title + '"?')) return;
        fetch(api('delete'), {
            method: 'POST',
            credentials: 'include',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id: m.id }),
        })
            .then(r => r.json())
            .then(resp => {
                if (!resp.success) alert(resp.message || tr('mat.delete_error', 'Erro ao remover'));
                load();
            })
            .catch(err => alert(tr('mat.network_error', 'Erro de rede') + ': ' + err.message));
    }

    function bind() {
        $id('mat-filter-class').addEventListener('change', function () { hideForm(); load(); });
        $id('mat-new-btn').addEventListener('click', function () { showForm(null); });
        $id('mat-cancel-btn').addEventListener('click', hideForm);
        $id('mat-form').addEventListener('submit', save);
        $id('mat-list').addEventListener('click', function (e) {
            const edit = e.target.closest('[data-edit]');
            const del = e.target.closest('[data-delete]');
            if (edit) showForm(state.materials.find(x => String(x.id) === edit.dataset.edit));
            if (del) remove(del.dataset.delete);
        });
    }

    let bound = false;
    window.openMaterialsModal = function () {
        if (!bound) { bind(); bound = true; }
        hideForm();
        $('#materialsModal').modal('show');
        load();
    };

    /** Chamado por switchLang() no dashboard: redesenha o que é montado em JS (sem novo pedido ao backend). */
    window.materialsRelocalize = function () {
        if (!bound) return;
        fillSelects();
        renderList();
        if ($id('mat-form').style.display !== 'none') renderFormTexts();
    };
})();
