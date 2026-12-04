/**
 * Student Dashboard JavaScript
 * LInE - Free Education, Private Data
 */

// Get user data from localStorage
const userData = JSON.parse(localStorage.getItem('user_data') || '{}');
const studentId = userData.user_id;

/**
 * Escape HTML to prevent XSS
 */
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text == null ? '' : String(text);
    return div.innerHTML;
}

function studentGameLabel(name) {
    const labels = {
        squareOne: 'Quadrado I', circleOne: 'Círculo I', squareTwo: 'Quadrado II',
        squareThree: 'Quadrado III', squareFour: 'Quadrado IV',
        planeOne: 'Plano I', mixedOne: 'Misto I',
    };
    return labels[name] || String(name || '').replace(/([a-z])([A-Z])/g, '$1 $2');
}

function studentOperationLabel(gameName, operator) {
    if (gameName === 'mixedOne' && operator === 'mixed') return 'Frações mistas';
    if (gameName === 'planeOne') {
        if (operator === 'first') return '1º quadrante';
        if (operator === 'full') return '4 quadrantes';
        if (operator === 'plane') return 'Plano cartesiano';
    }
    return ({
        plus: 'Adição', minus: 'Subtração', equal: 'Equivalência',
        mixed: 'Operação mista', times: 'Multiplicação',
        divide: 'Divisão', div: 'Divisão',
    })[operator] || String(operator || '');
}

/**
 * Load overall student statistics
 */
function loadStudentData() {
    fetch(window.IFR_API.student + 'stats', {
        method: 'GET',
        headers: {
            'X-Student-ID': studentId,
            'Authorization': `Bearer ${userData.session_token}`
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            document.getElementById('total-attempts').textContent = data.data.total_attempts;
            document.getElementById('total-hits').textContent = data.data.total_hits;
            document.getElementById('total-errors').textContent = data.data.total_errors;
            document.getElementById('success-rate').textContent = 
                Math.round((data.data.total_hits / (data.data.total_attempts || 1)) * 100) + '%';
        }
    })
    .catch(error => console.error('Erro ao carregar dados:', error));
}

/**
 * Load performance by game
 */
function loadGamePerformance() {
    fetch(window.IFR_API.student + 'game_performance', {
        method: 'GET',
        headers: {
            'X-Student-ID': studentId,
            'Authorization': `Bearer ${userData.session_token}`
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success && data.data.length > 0) {
            let html = '';
            data.data.forEach(game => {
                const successRate = Math.round((game.hits / (game.total || 1)) * 100);
                html += `
                    <div class="game-stat-item">
                        <div class="game-name">${escapeHtml(studentGameLabel(game.game_name))}</div>
                        <div class="progress">
                            <div class="progress-bar progress-bar-success" style="width: ${successRate}%">
                                ${successRate}%
                            </div>
                        </div>
                        <small>${game.hits} acertos de ${game.total}</small>
                    </div>
                `;
            });
            document.getElementById('game-performance').innerHTML = html;
        }
    })
    .catch(error => console.error('Erro ao carregar performance:', error));
}

/**
 * Load recent activities
 */
function loadRecentActivities() {
    fetch(window.IFR_API.student + 'recent_activities?limit=5', {
        method: 'GET',
        headers: {
            'X-Student-ID': studentId,
            'Authorization': `Bearer ${userData.session_token}`
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success && data.data.length > 0) {
            let html = '<ul class="list-group">';
            data.data.forEach(activity => {
                const resultClass = activity.result === 'hit' ? 'success' : 'danger';
                const resultText = activity.result === 'hit' ? '✓ Acertou' : '✗ Errou';
                const time = new Date(activity.created_at).toLocaleDateString('pt-BR');
                
                html += `
                    <li class="list-group-item">
                        <span class="label label-${resultClass}">${resultText}</span>
                        <strong>${escapeHtml(studentGameLabel(activity.game_name))}</strong> - ${escapeHtml(studentOperationLabel(activity.game_name, activity.operator))}
                        <br>
                        <small class="text-muted">Nível ${activity.game_difficulty} • ${time}</small>
                    </li>
                `;
            });
            html += '</ul>';
            document.getElementById('recent-activities').innerHTML = html;
        }
    })
    .catch(error => console.error('Erro ao carregar atividades:', error));
}

/**
 * Load my classes
 */
function loadMyClasses() {
    fetch(window.IFR_API.student + 'my_classes', {
        method: 'GET',
        headers: {
            'X-Student-ID': studentId,
            'Authorization': `Bearer ${userData.session_token}`
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success && data.data.length > 0) {
            let html = '<ul class="list-group">';
            data.data.forEach(cls => {
                html += `
                    <li class="list-group-item">
                        <strong>${escapeHtml(cls.class_name)}</strong>
                        <br>
                        <small class="text-muted">Prof. ${escapeHtml(cls.professor_name)}</small>
                    </li>
                `;
            });
            html += '</ul>';
            document.getElementById('my-classes').innerHTML = html;
        } else {
            document.getElementById('my-classes').innerHTML = 
                '<p class="text-muted">Nenhuma disciplina ainda.</p>';
        }
    })
    .catch(error => console.error('Erro ao carregar disciplinas:', error));
}

/**
 * Load daily study tip
 */
function loadDailyTip() {
    const tips = [
        '💡 Dica: Pratique com dificuldades diferentes para dominar frações!',
        '📚 Dica: Revise os exercícios que você errou para entender onde travou.',
        '🎯 Dica: Quanto mais você treina, mais fácil fica resolver frações!',
        '⚡ Dica: Revise os conceitos que você está achando mais difíceis.',
        '🏆 Dica: Complete os desafios diários para ganhar pontos!'
    ];
    
    const randomTip = tips[Math.floor(Math.random() * tips.length)];
    document.getElementById('daily-tip').innerHTML = `<p>${randomTip}</p>`;
}

/**
 * Logout function
 */
function logout() {
    const userData = JSON.parse(localStorage.getItem('user_data') || '{}');
    
    fetch(window.IFR_API.auth + 'logout', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ session_token: userData.session_token })
    }).finally(() => {
        localStorage.removeItem('user_data');
        window.location.href = '../../login.html';
    });
}
