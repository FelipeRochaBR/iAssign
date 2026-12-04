/**
 * Registration Form Handler
 * LInE - Free Education, Private Data
 *
 * Regra de sistema de gestão: o usuário NÃO escolhe o seu perfil. O autocadastro
 * cria sempre uma conta de estudante (independente); professor, diretor
 * pedagógico e administrador são criados/promovidos pelo administrador do
 * sistema, e a vinculação a uma turma é feita pelo professor.
 * O perfil é decidido no servidor (helpers/user_roles_helper.php) — este
 * formulário não envia 'role' nem 'modalidade_acesso'.
 */

document.addEventListener('DOMContentLoaded', function() {
    const registerForm = document.getElementById('register-form');
    if (!registerForm) return;

    registerForm.addEventListener('submit', function(e) {
        e.preventDefault();
        handleRegister();
    });

    ['full-name', 'email', 'username', 'password', 'confirm-password'].forEach(function(id) {
        document.getElementById(id)?.addEventListener('input', clearMessages);
    });
});

function handleRegister() {
    const fullName        = document.getElementById('full-name').value.trim();
    const email           = document.getElementById('email').value.trim();
    const username        = document.getElementById('username').value.trim();
    const password        = document.getElementById('password').value;
    const confirmPassword = document.getElementById('confirm-password').value;

    // Validação no cliente (o servidor valida de novo)
    if (!fullName || !email || !username || !password || !confirmPassword) {
        showError('Preencha todos os campos.');
        return;
    }
    if (!/^[a-zA-Z0-9._-]{3,100}$/.test(username)) {
        showError('O nome de usuário deve ter entre 3 e 100 caracteres (letras, números, ".", "_" ou "-").');
        return;
    }
    if (password.length < 10) {
        showError('A senha deve ter pelo menos 10 caracteres.');
        return;
    }
    if (password !== confirmPassword) {
        showError('A senha e a confirmação não coincidem.');
        return;
    }

    const submitBtn = document.getElementById('register-submit-btn');
    const originalText = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="glyphicon glyphicon-refresh spinning"></span> Criando conta...';

    const formData = new FormData();
    formData.append('full_name', fullName);
    formData.append('email', email);
    formData.append('username', username);
    formData.append('password', password);
    formData.append('confirm_password', confirmPassword);

    fetch('./app/index.php/auth/register', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalText;

        if (data.success) {
            showSuccess(data.message + ' Redirecionando para o login...');
            document.getElementById('register-form').reset();
            setTimeout(function() {
                window.location.href = './login.html';
            }, 2000);
        } else {
            showError(data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalText;
        showError('Erro ao conectar ao servidor. Tente novamente.');
    });
}

function showError(message) {
    const errorDiv = document.getElementById('error-message');
    const successDiv = document.getElementById('success-message');
    if (errorDiv) {
        errorDiv.textContent = message;
        errorDiv.style.display = 'block';
        errorDiv.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    if (successDiv) {
        successDiv.style.display = 'none';
    }
}

function showSuccess(message) {
    const errorDiv = document.getElementById('error-message');
    const successDiv = document.getElementById('success-message');
    if (successDiv) {
        successDiv.textContent = message;
        successDiv.style.display = 'block';
        successDiv.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    if (errorDiv) {
        errorDiv.style.display = 'none';
    }
}

function clearMessages() {
    const errorDiv = document.getElementById('error-message');
    const successDiv = document.getElementById('success-message');
    if (errorDiv) errorDiv.style.display = 'none';
    if (successDiv) successDiv.style.display = 'none';
}
