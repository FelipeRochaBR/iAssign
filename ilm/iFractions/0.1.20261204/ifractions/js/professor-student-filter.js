/**
 * Filtro de alunos das turmas do professor — Trilha Adaptativa e Histórico de Aprendizagem.
 * LInE - Free Education, Private Data
 *
 * Mesma barra da Análise de Erros: Turma, Ano, Semestre, Aluno + Filtrar.
 *   Ano / Semestre  limitam as turmas da lista
 *   Turma           limita os alunos da lista (professor/students/list?class_id=)
 *   Aluno           o aluno cujos dados a página mostra
 * Com allowAll (dashboard) o aluno é opcional: sem aluno vale toda a turma, ou todas as turmas.
 * A escolha fica guardada no navegador e vale nas outras páginas do professor, para
 * trocar de menu sem escolher o aluno outra vez. Só aparecem alunos das turmas do
 * professor (o servidor também confere a posse a cada consulta).
 *
 *   ProfStudentFilter.init({ onApply(ctx) })   ctx = {studentId, studentName, classId, className}
 *   ProfStudentFilter.reapply()                aplica de novo o filtro atual (botão "Atualizar")
 */
(function () {
    'use strict';
    const KEY = 'prof_student_filter';
    const $ = id => document.getElementById(id);
    const ud = (() => { try { return JSON.parse(localStorage.getItem('user_data') || '{}'); } catch (e) { return {}; } })();
    const api = () => (window.IFR_API && window.IFR_API.professor) || '';
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const allLabel = () => (window.i18n && i18n.t && i18n.t('common.all') !== 'common.all' ? i18n.t('common.all') : 'Todos');
    const opt = (v, t, sel) => `<option value="${esc(v)}"${sel ? ' selected' : ''}>${esc(t)}</option>`;

    let data = { classes: [], years: [], students: [] };
    let onApply = null;
    let allowAll = false;                 // dashboard: sem aluno escolhido = toda a turma / todas as turmas
    let placeholder = 'Selecione um aluno';

    function get(url) {
        return fetch(url, { credentials: 'include', headers: { 'Authorization': 'Bearer ' + ud.session_token } }).then(r => r.json());
    }
    function saved() { try { return JSON.parse(localStorage.getItem(KEY) || '{}'); } catch (e) { return {}; } }
    function current() {
        return { class_id: $('sf-class').value, year: $('sf-year').value, semester: $('sf-semester').value, student_id: $('sf-student').value };
    }
    function persist() { try { localStorage.setItem(KEY, JSON.stringify(current())); } catch (e) { /* sem armazenamento: segue sem lembrar */ } }

    function fillClasses(keep) {
        const y = $('sf-year').value, s = $('sf-semester').value;
        const list = data.classes.filter(c => (!y || String(c.school_year) === y) && (!s || String(c.semester) === s));
        $('sf-class').innerHTML = opt('', allLabel()) + list.map(c =>
            opt(c.id, `${c.name} (${c.school_year}/${c.semester})`, String(c.id) === String(keep))).join('');
        if (keep && !list.some(c => String(c.id) === String(keep))) $('sf-class').value = '';
    }

    function fillStudents(list, keep) {
        $('sf-student').innerHTML = opt('', list.length ? placeholder : 'Nenhum aluno nesta turma') +
            list.map(s => opt(s.id, s.full_name, String(s.id) === String(keep))).join('');
        if (keep && !list.some(s => String(s.id) === String(keep))) $('sf-student').value = '';
    }

    /** Alunos da turma escolhida; sem turma, todos os alunos das turmas do professor. */
    function studentsFor(classId) {
        if (!classId) return Promise.resolve(data.students);
        return get(api() + 'students/list?class_id=' + encodeURIComponent(classId))
            .then(r => (r.success && Array.isArray(r.data) ? r.data.map(s => ({ id: s.id, full_name: s.full_name })) : []))
            .catch(() => []);
    }

    function selectedLabel(sel) {
        const o = sel.options[sel.selectedIndex];
        return o && sel.value ? o.textContent : '';
    }

    function summary() {
        const name = selectedLabel($('sf-student')), cls = selectedLabel($('sf-class'));
        if (!name && allowAll) {
            const y = $('sf-year').value, s = $('sf-semester').value;
            const extra = [y, s ? s + 'º semestre' : ''].filter(Boolean).join(' · ');
            $('sf-summary').innerHTML = `Mostrando: <b>${esc(cls || 'Todas as turmas')}</b>${!cls && extra ? ` (${esc(extra)})` : ''} · <b>todos os alunos</b>`;
            return;
        }
        $('sf-summary').innerHTML = name
            ? `Aluno: <b>${esc(name)}</b>${cls ? ` · Turma: <b>${esc(cls)}</b>` : ''}`
            : 'Escolha uma turma e um aluno e clique em Filtrar.';
    }

    function apply() {
        persist();
        summary();
        if (typeof onApply === 'function') {
            onApply({
                studentId: $('sf-student').value ? parseInt($('sf-student').value, 10) : null,
                studentName: selectedLabel($('sf-student')),
                classId: $('sf-class').value ? parseInt($('sf-class').value, 10) : null,
                className: selectedLabel($('sf-class')),
            });
        }
    }

    function onClassChange() {
        studentsFor($('sf-class').value).then(list => {
            fillStudents(list, '');
            summary();
            if (allowAll) apply(); // dashboard: trocar a turma já atualiza os números
        });
    }

    /** opts: { onApply(ctx), allowAll?: boolean — sem aluno escolhido vale a turma/todas as turmas (dashboard) } */
    function init(opts) {
        onApply = opts && opts.onApply;
        allowAll = !!(opts && opts.allowAll);
        placeholder = allowAll ? 'Todos os alunos' : 'Selecione um aluno';
        $('sf-apply').addEventListener('click', apply);
        $('sf-year').addEventListener('change', () => { fillClasses(''); onClassChange(); });
        $('sf-semester').addEventListener('change', () => { fillClasses(''); onClassChange(); });
        $('sf-class').addEventListener('change', onClassChange);
        $('sf-student').addEventListener('change', apply); // escolher o aluno já mostra os dados

        get(api() + 'analytics/filters').then(resp => {
            if (!resp.success) throw new Error(resp.message || 'Não foi possível carregar os filtros');
            data = { classes: resp.data.classes || [], years: resp.data.school_years || [], students: resp.data.students || [] };
            const s = saved();
            $('sf-year').innerHTML = opt('', allLabel()) + data.years.map(y => opt(y, y, String(y) === String(s.year))).join('');
            if (s.semester) $('sf-semester').value = s.semester;
            fillClasses(s.class_id);
            return studentsFor($('sf-class').value).then(list => {
                fillStudents(list, s.student_id);
                summary();
                if ($('sf-student').value || allowAll) apply(); // volta ao aluno/turma que já estava escolhido
                else if (typeof onApply === 'function') onApply({ studentId: null, studentName: '', classId: null, className: '' });
            });
        }).catch(e => {
            $('sf-class').innerHTML = opt('', allLabel());
            $('sf-summary').textContent = 'Erro ao carregar os filtros: ' + e.message;
        });
    }

    window.ProfStudentFilter = { init: init, reapply: apply, current: current };
})();
