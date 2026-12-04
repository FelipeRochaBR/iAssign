/**
 * Login Form Handler
 * LInE - Free Education, Private Data
 */

document.addEventListener('DOMContentLoaded', function() {
    const loginForm = document.getElementById('login-form');
    if (loginForm) {
        loginForm.addEventListener('submit', function(e) {
            e.preventDefault();
            handleLogin();
        });
    }

    // Clear login error when user starts typing
    document.getElementById('user-input')?.addEventListener('input', clearError);
    document.getElementById('password')?.addEventListener('input', clearError);

    // Change password form
    const cpForm = document.getElementById('change-password-form');
    if (cpForm) {
        cpForm.addEventListener('submit', handleChangePassword);

        // Clear messages while typing
        ['cp-user-input', 'cp-current-password', 'cp-new-password', 'cp-confirm-password'].forEach(function(id) {
            document.getElementById(id)?.addEventListener('input', clearCpMessages);
        });
    }
});

function handleLogin() {
    const userInput = document.getElementById('user-input').value;
    const password = document.getElementById('password').value;
    const rememberMe = document.querySelector('input[name="remember_me"]').checked;

    // Show loading state
    const submitBtn = document.querySelector('button[type="submit"]');
    const originalText = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="glyphicon glyphicon-refresh spinning"></span> Entrando...';

    // Prepare form data
    const formData = new FormData();
    formData.append('user_input', userInput);
    formData.append('password', password);
    if (rememberMe) {
        formData.append('remember_me', '1');
    }
    const otpEl = document.getElementById('otp-input');
    if (otpEl && otpEl.value.trim()) formData.append('otp', otpEl.value.trim());

    // Send login request
    fetch('./app/index.php/auth/login', {
        method: 'POST',
        credentials: 'same-origin',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Store user data in localStorage
            localStorage.setItem('user_data', JSON.stringify({
                user_id: data.data.user_id,
                email: data.data.email,
                username: data.data.username,
                full_name: data.data.full_name,
                role: data.data.role,
                session_token: data.data.session_token
            }));

            // Redirect to appropriate page
            if (data.data.mfa_setup_required) { startMfaSetup(data.data.redirect_url); return; }
            window.location.href = data.data.redirect_url;
        } else {
            // verificação em duas etapas: pede o código do aplicativo autenticador
            if (data.data && data.data.mfa_required) showOtpField();
            showError(data.message);
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalText;
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showError('Erro ao conectar ao servidor. Tente novamente.');
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalText;
    });
}

function showError(message) {
    const errorDiv = document.getElementById('error-message');
    if (errorDiv) {
        errorDiv.textContent = message;
        errorDiv.style.display = 'block';
        errorDiv.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}

function clearError() {
    const errorDiv = document.getElementById('error-message');
    if (errorDiv) {
        errorDiv.style.display = 'none';
    }
}

// Check if already logged in
function checkAuthStatus() {
    const userData = localStorage.getItem('user_data');
    if (userData) {
        try {
            const user = JSON.parse(userData);
            return user;
        } catch (e) {
            localStorage.removeItem('user_data');
            return null;
        }
    }
    return null;
}

// Logout function
function logout() {
    localStorage.removeItem('user_data');
    sessionStorage.clear();
    window.location.href = './login.html';
}

// ─── Alterar Senha ────────────────────────────────────────────────────────────

function toggleChangePassword() {
    const panel = document.getElementById('change-password-panel');
    const link  = document.getElementById('toggle-change-password-link');

    if (panel.style.display === 'none') {
        panel.style.display = 'block';
        link.innerHTML = '<span class="glyphicon glyphicon-remove"></span> Cancelar alteração';
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } else {
        panel.style.display = 'none';
        link.innerHTML = '<span class="glyphicon glyphicon-lock"></span> Alterar senha';
        document.getElementById('change-password-form').reset();
        clearCpMessages();
    }
}

function handleChangePassword(e) {
    e.preventDefault();

    const userInput       = document.getElementById('cp-user-input').value.trim();
    const currentPassword = document.getElementById('cp-current-password').value;
    const newPassword     = document.getElementById('cp-new-password').value;
    const confirmPassword = document.getElementById('cp-confirm-password').value;

    // Client-side validation
    if (!userInput || !currentPassword || !newPassword || !confirmPassword) {
        showCpError('Preencha todos os campos.');
        return;
    }
    if (newPassword.length < 10) {
        showCpError('A nova senha deve ter pelo menos 10 caracteres.');
        return;
    }
    if (newPassword !== confirmPassword) {
        showCpError('A nova senha e a confirmação não coincidem.');
        return;
    }
    if (newPassword === currentPassword) {
        showCpError('A nova senha deve ser diferente da senha atual.');
        return;
    }

    const btn          = document.getElementById('cp-submit-btn');
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="glyphicon glyphicon-refresh spinning"></span> Alterando...';

    const formData = new FormData();
    formData.append('user_input',       userInput);
    formData.append('current_password', currentPassword);
    formData.append('new_password',     newPassword);
    formData.append('confirm_password', confirmPassword);

    fetch('./app/index.php/auth/change_password', { method: 'POST', body: formData })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            btn.disabled = false;
            btn.innerHTML = originalText;

            if (data.success) {
                showCpSuccess(data.message + ' Redirecionando para o login...');
                document.getElementById('change-password-form').reset();
                setTimeout(function() {
                    toggleChangePassword();
                    // Pre-fill login username for convenience
                    const loginInput = document.getElementById('user-input');
                    if (loginInput) loginInput.value = userInput;
                }, 3000);
            } else {
                showCpError(data.message);
            }
        })
        .catch(function() {
            btn.disabled = false;
            btn.innerHTML = originalText;
            showCpError('Erro ao conectar ao servidor. Tente novamente.');
        });
}

function showCpError(msg) {
    const err = document.getElementById('cp-error');
    const suc = document.getElementById('cp-success');
    err.textContent = msg;
    err.style.display = 'block';
    suc.style.display = 'none';
    err.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function showCpSuccess(msg) {
    const err = document.getElementById('cp-error');
    const suc = document.getElementById('cp-success');
    suc.textContent = msg;
    suc.style.display = 'block';
    err.style.display = 'none';
}

function clearCpMessages() {
    document.getElementById('cp-error').style.display  = 'none';
    document.getElementById('cp-success').style.display = 'none';
}

// ─── Verificação em duas etapas (MFA/TOTP) ────────────────────────────────────

function showOtpField() {
    if (document.getElementById('otp-input')) { document.getElementById('otp-input').focus(); return; }
    const pwdGroup = document.getElementById('password').closest('.form-group');
    const g = document.createElement('div');
    g.className = 'form-group'; g.id = 'otp-group';
    g.innerHTML = '<label for="otp-input">Código de verificação em duas etapas</label>' +
        '<input type="text" class="form-control" id="otp-input" name="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="20" placeholder="6 dígitos do aplicativo (ou código de recuperação)">' +
        '<small class="form-text text-muted">Abra o aplicativo autenticador e digite o código atual.</small>';
    pwdGroup.parentNode.insertBefore(g, pwdGroup.nextSibling);
    document.getElementById('otp-input').focus();
}

function mfaCall(action, fields) {
    const fd = new FormData();
    Object.keys(fields || {}).forEach(function (k) { fd.append(k, fields[k]); });
    return fetch('./app/index.php/auth/' + action, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); });
}

/** Assistente de configuração do MFA: segredo/URI → primeiro código → códigos de recuperação → painel. */
function startMfaSetup(next) {
    const form = document.getElementById('login-form');
    const box = document.createElement('div');
    box.id = 'mfa-setup'; box.className = 'well';
    box.innerHTML = '<h4>Ative a verificação em duas etapas</h4>' +
        '<p>O seu perfil exige uma segunda verificação. Instale um aplicativo autenticador (Google Authenticator, Microsoft Authenticator, Authy…) e adicione esta conta.</p>' +
        '<p id="mfa-secret-box"><em>Gerando…</em></p>' +
        '<div class="form-group"><label for="mfa-code">Digite o primeiro código de 6 dígitos</label><input type="text" id="mfa-code" class="form-control" inputmode="numeric" autocomplete="one-time-code" maxlength="8"></div>' +
        '<div id="mfa-msg" class="alert alert-danger" style="display:none"></div>' +
        '<button type="button" id="mfa-go" class="btn btn-primary btn-block">Ativar</button>';
    form.style.display = 'none'; form.parentNode.insertBefore(box, form);
    mfaCall('mfa_setup').then(function (r) {
        const el = document.getElementById('mfa-secret-box');
        if (!r.success) { el.textContent = r.message; return; }
        el.innerHTML = 'Chave de configuração: <code style="font-size:15px;user-select:all">' + String(r.data.secret).replace(/[^A-Z2-7]/g, '') + '</code><br>' +
            '<small>Ou abra o endereço: <a href="' + encodeURI(r.data.otpauth_uri) + '">adicionar no aplicativo</a></small>';
    });
    document.getElementById('mfa-go').addEventListener('click', function () {
        const msg = document.getElementById('mfa-msg'); msg.style.display = 'none';
        mfaCall('mfa_enable', { code: document.getElementById('mfa-code').value }).then(function (r) {
            if (!r.success) { msg.textContent = r.message; msg.style.display = 'block'; return; }
            const list = (r.data.recovery_codes || []).map(function (c) { return '<li><code>' + c.replace(/[^0-9a-f-]/g, '') + '</code></li>'; }).join('');
            box.innerHTML = '<h4>Verificação em duas etapas ativada ✔</h4>' +
                '<p><strong>Guarde estes códigos de recuperação em lugar seguro.</strong> Cada um vale uma vez e não será mostrado de novo.</p>' +
                '<ul style="columns:2">' + list + '</ul><button type="button" id="mfa-done" class="btn btn-success btn-block">Continuar</button>';
            document.getElementById('mfa-done').addEventListener('click', function () {
                if (next && next !== './login.html') { window.location.href = next; return; }
                fetch('./app/index.php/auth/current_user', { credentials: 'same-origin' }).then(function (x) { return x.json(); }).then(function (u) {
                    const m = { professor: 'professor/dashboard', admin: 'admin/dashboard', super_admin: 'admin/dashboard', diretor_pedagogico: 'diretor/dashboard', student: 'student/dashboard' };
                    window.location.href = './app/index.php/' + (m[(u.data || {}).role] || 'student/dashboard');
                }).catch(function () { window.location.href = './login.html'; });
            });
        });
    });
}

// voltando para concluir a configuração do MFA (sessão já aberta, mas pendente)
document.addEventListener('DOMContentLoaded', function () {
    if (/[?&]mfa=setup\b/.test(window.location.search) && document.getElementById('login-form')) startMfaSetup('./login.html');
});