/**
 * Formulário de Materiais Didáticos (tabela didactic_materials)
 * LInE - Free Education, Private Data
 */

// Limite REAL do servidor (o menor entre 50 MB e o upload_max_filesize/post_max_size do PHP).
const MAX_PDF_BYTES = window.IFR_MAX_UPLOAD || 50 * 1024 * 1024;
const MAX_PDF_MB = Math.round(MAX_PDF_BYTES / 1048576);

/**
 * Lê a resposta como JSON mesmo que o PHP tenha impresso avisos em HTML antes
 * (ex.: "POST Content-Length exceeds the limit"). Sem isto, qualquer aviso fazia
 * a página mostrar "Erro ao conectar ao servidor".
 */
function readJson(r) {
    return r.text().then(text => {
        const start = text.indexOf('{');
        if (start >= 0) {
            try { return JSON.parse(text.slice(start)); } catch (e) { /* cai no erro abaixo */ }
        }
        if (/exceeds the limit|Content-Length/i.test(text)) {
            return { success: false, message: `O ficheiro é grande demais para o servidor (limite de ${MAX_PDF_MB} MB).` };
        }
        if (/Maximum execution time/i.test(text)) {
            return { success: false, message: 'O servidor demorou demais a processar o PDF. Tente de novo ou use um ficheiro menor.' };
        }
        const plain = text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
        return { success: false, message: `Resposta inesperada do servidor (HTTP ${r.status})${plain ? ': ' + plain.slice(0, 200) : ''}` };
    });
}
const FIELDS = ['title', 'author', 'language', 'material_type', 'topic', 'subtopic',
                'school_level', 'difficulty_level', 'learning_objective', 'keywords'];
const ESTADO_LABEL = { pending: 'label-warning', indexed: 'label-success', error: 'label-danger' };
const ESTADO_NOME = { pending: 'Pendente', indexed: 'Indexado', error: 'Erro' };
const NIVEL_NOME = { basic: 'Básico', intermediate: 'Intermédio', advanced: 'Avançado' };

let materiaisData = [];

document.addEventListener('DOMContentLoaded', function () {
    loadMateriais();
    document.getElementById('material-form').addEventListener('submit', handleSubmit);
    document.getElementById('cancel-edit-btn').addEventListener('click', resetForm);
    FIELDS.concat(['file']).forEach(id =>
        document.getElementById(id).addEventListener('input', clearMessages));
});

function loadMateriais() {
    fetch(window.IFR_API.professor + 'materiais/list', { credentials: 'same-origin' })
        .then(readJson)
        .then(data => {
            if (!data.success) throw new Error(data.message);
            materiaisData = data.data.materiais;
            renderList(materiaisData);
            document.getElementById('topics-suggested').innerHTML =
                data.data.topics.map(t => `<option value="${escapeHtml(t)}">`).join('');
        })
        .catch(() => {
            document.getElementById('materiais-list').innerHTML =
                '<tr><td colspan="7" class="text-danger">Erro ao carregar materiais.</td></tr>';
        });
}

function renderList(list) {
    const tbody = document.getElementById('materiais-list');
    if (!list.length) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-muted">Nenhum material cadastrado ainda.</td></tr>';
        return;
    }
    tbody.innerHTML = list.map(m => `
        <tr>
            <td>
                <a href="${escapeHtml(m.file_url)}" target="_blank" rel="noopener">${escapeHtml(m.title)}</a>
                ${m.author ? `<br><small class="text-muted">${escapeHtml(m.author)}</small>` : ''}
                ${m.material_type === 'PDF_IMAGE' ? '<br><span class="label label-default">PDF imagem</span>' : ''}
            </td>
            <td>${escapeHtml(window.IFR_LINGUAS[m.language] || m.language)}</td>
            <td>${escapeHtml(m.topic || '—')}${m.subtopic ? `<br><small class="text-muted">${escapeHtml(m.subtopic)}</small>` : ''}</td>
            <td>${escapeHtml(NIVEL_NOME[m.difficulty_level] || '—')}</td>
            <td>
                <span class="label ${ESTADO_LABEL[m.indexing_status] || 'label-default'}"
                      title="${escapeHtml(m.indexing_error || (m.indexing_status === 'indexed' ? m.chunk_count + ' excerto(s) para o Tutor IA' : ''))}">${escapeHtml(m.indexing_status)}</span>
                ${m.indexing_status === 'indexed' ? `<br><small class="text-muted">${m.chunk_count} excerto(s)</small>` : ''}
                ${m.indexing_status === 'error' && m.indexing_error ? `<br><small class="text-danger">${escapeHtml(m.indexing_error)}</small>` : ''}
            </td>
            <td><small>${escapeHtml(formatDate(m.imported_at))}</small></td>
            <td class="text-nowrap">
                <button type="button" class="btn btn-xs btn-default" onclick="editMaterial(${m.id})">
                    <span class="glyphicon glyphicon-pencil"></span> Editar
                </button>
                <button type="button" class="btn btn-xs btn-info" onclick="reindexMaterial(${m.id}, this)" title="Reextrair o texto do PDF para o Tutor IA">
                    <span class="glyphicon glyphicon-refresh"></span> Indexar
                </button>
                <button type="button" class="btn btn-xs btn-danger" onclick="deleteMaterial(${m.id})">
                    <span class="glyphicon glyphicon-trash"></span>
                </button>
            </td>
        </tr>
    `).join('');
}

function editMaterial(id) {
    const m = materiaisData.find(x => x.id === id);
    if (!m) return;

    document.getElementById('id').value = m.id;
    FIELDS.forEach(f => { document.getElementById(f).value = m[f] || ''; });
    document.getElementById('file').value = '';

    document.getElementById('file-req').style.display = 'none';
    document.getElementById('file-help').textContent =
        'Opcional: envie um novo PDF apenas se quiser substituir o atual (o material voltará a "Pendente").';
    const atual = document.getElementById('file-atual');
    atual.innerHTML = `<span class="glyphicon glyphicon-file"></span> Ficheiro atual: <a href="${escapeHtml(m.file_url)}" target="_blank" rel="noopener">abrir PDF</a>`;
    atual.style.display = 'block';

    document.getElementById('form-title').textContent = 'Alterar Material Didático';
    document.getElementById('submit-btn-text').textContent = 'Salvar Alteração';
    document.getElementById('cancel-edit-btn').style.display = 'block';

    clearMessages();
    document.getElementById('material-form').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function resetForm() {
    document.getElementById('material-form').reset();
    document.getElementById('id').value = '';
    document.getElementById('file-req').style.display = '';
    document.getElementById('file-help').textContent = `Apenas PDF, até ${MAX_PDF_MB} MB.`;
    document.getElementById('file-atual').style.display = 'none';
    document.getElementById('form-title').textContent = 'Cadastrar Material Didático';
    document.getElementById('submit-btn-text').textContent = 'Cadastrar Material';
    document.getElementById('cancel-edit-btn').style.display = 'none';
    clearMessages();
}

function validate(isEdit) {
    const titulo = document.getElementById('title').value.trim();
    if (!titulo) return 'Título é obrigatório.';

    const file = document.getElementById('file').files[0];
    if (!isEdit && !file) return 'Selecione o ficheiro PDF.';
    if (file) {
        if (!/\.pdf$/i.test(file.name)) return 'O ficheiro deve ser um PDF.';
        if (file.size > MAX_PDF_BYTES) {
            return `O ficheiro tem ${(file.size / 1048576).toFixed(1)} MB e o limite do servidor é ${MAX_PDF_MB} MB. Reduza ou divida o PDF.`;
        }
    }
    return null;
}

function handleSubmit(e) {
    e.preventDefault();
    const isEdit = !!document.getElementById('id').value;

    const err = validate(isEdit);
    if (err) { showError(err); return; }

    const form = document.getElementById('material-form');
    const fd = new FormData(form);
    if (!document.getElementById('file').files.length) fd.delete('file');

    // Só troca o ícone e o texto — NÃO substitui o innerHTML do botão: isso apagava
    // o <span id="submit-btn-text"> e o resetForm() do sucesso falhava ("Cannot set
    // properties of null"), mostrando "Erro ao conectar" mesmo com o material gravado.
    const btn = document.getElementById('submit-btn');
    const icon = btn.querySelector('.glyphicon');
    const textEl = document.getElementById('submit-btn-text');
    const previousText = textEl.textContent;
    btn.disabled = true;
    icon.className = 'glyphicon glyphicon-refresh spinning';
    textEl.textContent = 'A enviar e indexar...';

    fetch(window.IFR_API.professor + 'materiais/save', {
        method: 'POST',
        credentials: 'same-origin',
        body: fd
    })
        .then(readJson, () => ({ success: false, message: 'Não foi possível contactar o servidor. Verifique a ligação e tente novamente.' }))
        .then(data => {
            if (data.success) {
                resetForm();
                showSuccess(data.message || 'Material cadastrado com sucesso.');
                loadMateriais();
            } else {
                showError(data.message || 'Não foi possível gravar o material.');
            }
        })
        .catch(err => {
            // Erro de programação na página (não de rede): mostra o que foi, para não mascarar.
            console.error(err);
            showError('Ocorreu um erro na página: ' + (err && err.message ? err.message : err));
        })
        .finally(() => {
            btn.disabled = false;
            icon.className = 'glyphicon glyphicon-upload';
            // resetForm() já pôs o texto certo em caso de sucesso; senão, volta ao anterior.
            if (textEl.textContent === 'A enviar e indexar...') textEl.textContent = previousText;
        });
}

/** (Re)indexa o PDF para o RAG do Tutor IA. */
function reindexMaterial(id, btn) {
    btn.disabled = true;
    const original = btn.innerHTML;
    btn.innerHTML = '<span class="glyphicon glyphicon-refresh spinning"></span> A indexar...';
    fetch(window.IFR_API.professor + 'materiais/reindex', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id })
    })
        .then(readJson, () => ({ success: false, message: 'Não foi possível contactar o servidor. Verifique a ligação e tente novamente.' }))
        .then(data => { data.success ? showSuccess(data.message) : showError(data.message); loadMateriais(); })
        .catch(err => { console.error(err); showError('Ocorreu um erro na página: ' + (err && err.message ? err.message : err)); })
        .finally(() => { btn.disabled = false; btn.innerHTML = original; });
}

function deleteMaterial(id) {
    const m = materiaisData.find(x => x.id === id);
    if (!m || !confirm(`Remover o material "${m.title}"? O PDF e os excertos indexados também serão apagados.`)) return;

    fetch(window.IFR_API.professor + 'materiais/delete', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id })
    })
        .then(readJson, () => ({ success: false, message: 'Não foi possível contactar o servidor. Verifique a ligação e tente novamente.' }))
        .then(data => {
            if (data.success) {
                if (String(id) === document.getElementById('id').value) resetForm();
                showSuccess(data.message);
                loadMateriais();
            } else {
                showError(data.message);
            }
        })
        .catch(err => { console.error(err); showError('Ocorreu um erro na página: ' + (err && err.message ? err.message : err)); });
}

function formatDate(s) {
    if (!s) return '';
    const d = new Date(s.replace(' ', 'T'));
    return isNaN(d) ? s : d.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
}

function showError(message) {
    const el = document.getElementById('error-message');
    el.textContent = message;
    el.style.display = 'block';
    document.getElementById('success-message').style.display = 'none';
    el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function showSuccess(message) {
    const el = document.getElementById('success-message');
    el.textContent = message;
    el.style.display = 'block';
    document.getElementById('error-message').style.display = 'none';
}

function clearMessages() {
    document.getElementById('error-message').style.display = 'none';
    document.getElementById('success-message').style.display = 'none';
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
}
