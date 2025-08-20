
<?php
require_once 'includes/auth.php';

$auth = getAuth();
$error = '';
$success = '';

// Redirecionar se já estiver logado
if ($auth->isLoggedIn()) {
    header('Location: /account/dashboard.php');
    exit;
}

// Processar cadastro
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $phone = trim($_POST['phone'] ?? '');
    $cpf = trim($_POST['cpf'] ?? '');
    $birthDate = $_POST['birth_date'] ?? '';
    $terms = isset($_POST['terms']);
    
    // Validações
    if (!$name || !$email || !$password || !$confirmPassword) {
        $error = 'Por favor, preencha todos os campos obrigatórios.';
    } elseif ($password !== $confirmPassword) {
        $error = 'As senhas não coincidem.';
    } elseif (strlen($password) < 6) {
        $error = 'A senha deve ter pelo menos 6 caracteres.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Por favor, insira um e-mail válido.';
    } elseif (!$terms) {
        $error = 'Você deve aceitar os termos de uso.';
    } else {
        // Tentar criar a conta
        $userData = [
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'phone' => $phone,
            'cpf' => $cpf,
            'birth_date' => $birthDate ?: null
        ];
        
        $result = $auth->register($userData);
        
        if ($result['success']) {
            $success = $result['message'];
            // Redirecionar após 2 segundos
            header('refresh:2;url=/account/dashboard.php');
        } else {
            $error = $result['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cadastrar - Gourmeria.jp</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #2c1810 0%, #5d3a2b 50%, #d4af37 100%);
            min-height: 100vh;
            padding: 20px;
        }
        
        .register-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
            width: 100%;
            max-width: 1100px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: 1fr 1.2fr;
            min-height: 700px;
        }
        
        .register-image {
            background: linear-gradient(rgba(44,24,16,0.8), rgba(44,24,16,0.8)), 
                        url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 700"><rect fill="%23d4af37" width="400" height="700"/><circle fill="%235d3a2b" cx="100" cy="100" r="40"/><circle fill="%235d3a2b" cx="300" cy="180" r="35"/><rect fill="%235d3a2b" x="150" y="250" width="100" height="60" rx="15"/><circle fill="%235d3a2b" cx="80" cy="400" r="25"/><circle fill="%235d3a2b" cx="320" cy="450" r="30"/><circle fill="%235d3a2b" cx="200" cy="550" r="45"/></svg>');
            background-size: cover;
            background-position: center;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            color: white;
            text-align: center;
            padding: 3rem;
        }
        
        .register-form {
            padding: 2rem 3rem;
            overflow-y: auto;
            max-height: 700px;
        }
        
        .logo {
            font-size: 2.5rem;
            font-weight: bold;
            color: #d4af37;
            margin-bottom: 1rem;
            text-decoration: none;
        }
        
        .welcome-text h2 {
            font-size: 2rem;
            margin-bottom: 1rem;
        }
        
        .welcome-text p {
            font-size: 1.1rem;
            opacity: 0.9;
            line-height: 1.6;
        }
        
        .form-title {
            font-size: 2rem;
            color: #2c1810;
            margin-bottom: 0.5rem;
            text-align: center;
        }
        
        .form-subtitle {
            color: #666;
            text-align: center;
            margin-bottom: 2rem;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-group.full-width {
            grid-column: 1 / -1;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: #333;
            font-weight: 500;
        }
        
        .form-group label .required {
            color: #e74c3c;
        }
        
        .form-group input {
            width: 100%;
            padding: 1rem;
            border: 2px solid #e1e1e1;
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s;
            background: #f8f9fa;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: #d4af37;
            background: white;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }
        
        .password-strength {
            margin-top: 0.5rem;
            font-size: 0.9rem;
        }
        
        .strength-bar {
            height: 4px;
            background: #e1e1e1;
            border-radius: 2px;
            margin-top: 0.5rem;
            overflow: hidden;
        }
        
        .strength-fill {
            height: 100%;
            background: #e74c3c;
            transition: all 0.3s;
            width: 0%;
        }
        
        .strength-fill.weak { background: #e74c3c; width: 25%; }
        .strength-fill.medium { background: #f39c12; width: 50%; }
        .strength-fill.good { background: #27ae60; width: 75%; }
        .strength-fill.strong { background: #2ecc71; width: 100%; }
        
        .btn {
            width: 100%;
            padding: 1rem;
            background: linear-gradient(135deg, #d4af37, #b8941f);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 1.1rem;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
            margin: 1rem 0;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(212, 175, 55, 0.3);
        }
        
        .btn:disabled {
            background: #ccc;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .form-links {
            text-align: center;
            margin-top: 1rem;
        }
        
        .form-links a {
            color: #d4af37;
            text-decoration: none;
            font-weight: 500;
        }
        
        .form-links a:hover {
            text-decoration: underline;
        }
        
        .checkbox-group {
            display: flex;
            align-items: flex-start;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }
        
        .checkbox-group input[type="checkbox"] {
            width: auto;
            margin-top: 3px;
        }
        
        .checkbox-group label {
            margin-bottom: 0;
            font-size: 0.9rem;
            line-height: 1.4;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1rem;
            text-align: center;
        }
        
        .alert.error {
            background: #fee;
            color: #c33;
            border: 1px solid #fcc;
        }
        
        .alert.success {
            background: #efe;
            color: #3c3;
            border: 1px solid #cfc;
        }
        
        .back-home {
            position: absolute;
            top: 20px;
            left: 20px;
            color: white;
            text-decoration: none;
            padding: 0.5rem 1rem;
            background: rgba(255,255,255,0.1);
            border-radius: 10px;
            transition: all 0.3s;
        }
        
        .back-home:hover {
            background: rgba(255,255,255,0.2);
            color: white;
            text-decoration: none;
        }
        
        .input-help {
            font-size: 0.8rem;
            color: #666;
            margin-top: 0.25rem;
        }
        
        @media (max-width: 768px) {
            .register-container {
                grid-template-columns: 1fr;
                max-width: 500px;
            }
            
            .register-image {
                order: -1;
                min-height: 200px;
            }
            
            .register-form {
                padding: 2rem;
                max-height: none;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .welcome-text h2 {
                font-size: 1.5rem;
            }
            
            .form-title {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <a href="/" class="back-home">
        <i class="fas fa-arrow-left"></i> Voltar ao Início
    </a>
    
    <div class="register-container">
        <div class="register-image">
            <div class="welcome-text">
                <a href="/" class="logo">Gourmeria.jp</a>
                <h2>Junte-se a nós!</h2>
                <p>Crie sua conta e descubra um mundo de sabores únicos. Chocolates artesanais japoneses de alta qualidade aguardam por você.</p>
            </div>
        </div>
        
        <div class="register-form">
            <h1 class="form-title">Criar Conta</h1>
            <p class="form-subtitle">Preencha seus dados para começar</p>
            
            <?php if ($error): ?>
                <div class="alert error">
                    <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert success">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
                    <br><small>Redirecionando...</small>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="" id="registerForm">
                <div class="form-group">
                    <label for="name">
                        <i class="fas fa-user"></i> Nome Completo <span class="required">*</span>
                    </label>
                    <input 
                        type="text" 
                        id="name" 
                        name="name" 
                        required 
                        value="<?= htmlspecialchars($_POST['name'] ?? '') ?>"
                        placeholder="Seu nome completo"
                    >
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="email">
                            <i class="fas fa-envelope"></i> E-mail <span class="required">*</span>
                        </label>
                        <input 
                            type="email" 
                            id="email" 
                            name="email" 
                            required 
                            value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                            placeholder="seu@email.com"
                        >
                    </div>
                    
                    <div class="form-group">
                        <label for="phone">
                            <i class="fas fa-phone"></i> Telefone
                        </label>
                        <input 
                            type="tel" 
                            id="phone" 
                            name="phone" 
                            value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>"
                            placeholder="+81-XX-XXXX-XXXX"
                        >
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="cpf">
                            <i class="fas fa-id-card"></i> CPF
                        </label>
                        <input 
                            type="text" 
                            id="cpf" 
                            name="cpf" 
                            value="<?= htmlspecialchars($_POST['cpf'] ?? '') ?>"
                            placeholder="000.000.000-00"
                            maxlength="14"
                        >
                        <div class="input-help">Para facilitar a entrega no Brasil</div>
                    </div>
                    
                    <div class="form-group">
                        <label for="birth_date">
                            <i class="fas fa-calendar"></i> Data de Nascimento
                        </label>
                        <input 
                            type="date" 
                            id="birth_date" 
                            name="birth_date" 
                            value="<?= htmlspecialchars($_POST['birth_date'] ?? '') ?>"
                        >
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="password">
                            <i class="fas fa-lock"></i> Senha <span class="required">*</span>
                        </label>
                        <input 
                            type="password" 
                            id="password" 
                            name="password" 
                            required
                            placeholder="Mínimo 6 caracteres"
                            onkeyup="checkPasswordStrength()"
                        >
                        <div class="password-strength">
                            <span id="strength-text">Digite uma senha</span>
                            <div class="strength-bar">
                                <div class="strength-fill" id="strength-fill"></div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">
                            <i class="fas fa-lock"></i> Confirmar Senha <span class="required">*</span>
                        </label>
                        <input 
                            type="password" 
                            id="confirm_password" 
                            name="confirm_password" 
                            required
                            placeholder="Digite a senha novamente"
                            onkeyup="checkPasswordMatch()"
                        >
                        <div id="password-match" class="input-help"></div>
                    </div>
                </div>
                
                <div class="checkbox-group">
                    <input type="checkbox" id="newsletter" name="newsletter" value="1" checked>
                    <label for="newsletter">
                        Quero receber novidades e ofertas especiais por e-mail
                    </label>
                </div>
                
                <div class="checkbox-group">
                    <input type="checkbox" id="terms" name="terms" value="1" required>
                    <label for="terms">
                        Eu li e aceito os <a href="/terms.php" target="_blank">Termos de Uso</a> 
                        e a <a href="/privacy.php" target="_blank">Política de Privacidade</a> <span class="required">*</span>
                    </label>
                </div>
                
                <button type="submit" class="btn" id="submitBtn">
                    <i class="fas fa-user-plus"></i> Criar Minha Conta
                </button>
            </form>
            
            <div class="form-links">
                Já tem uma conta? 
                <a href="/login.php">Entre aqui</a>
            </div>
        </div>
    </div>
    
    <script>
        // Máscara para CPF
        document.getElementById('cpf').addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            value = value.replace(/(\d{3})(\d)/, '$1.$2');
            value = value.replace(/(\d{3})(\d)/, '$1.$2');
            value = value.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
            e.target.value = value;
        });
        
        // Verificar força da senha
        function checkPasswordStrength() {
            const password = document.getElementById('password').value;
            const strengthText = document.getElementById('strength-text');
            const strengthFill = document.getElementById('strength-fill');
            
            if (password.length === 0) {
                strengthText.textContent = 'Digite uma senha';
                strengthFill.className = 'strength-fill';
                return;
            }
            
            let score = 0;
            
            // Critérios de força
            if (password.length >= 6) score++;
            if (password.length >= 8) score++;
            if (/[A-Z]/.test(password)) score++;
            if (/[0-9]/.test(password)) score++;
            if (/[^A-Za-z0-9]/.test(password)) score++;
            
            const levels = [
                { score: 1, text: 'Muito fraca', class: 'weak' },
                { score: 2, text: 'Fraca', class: 'weak' },
                { score: 3, text: 'Média', class: 'medium' },
                { score: 4, text: 'Boa', class: 'good' },
                { score: 5, text: 'Forte', class: 'strong' }
            ];
            
            const level = levels[Math.min(score - 1, 4)];
            strengthText.textContent = level.text;
            strengthFill.className = `strength-fill ${level.class}`;
        }
        
        // Verificar se as senhas coincidem
        function checkPasswordMatch() {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            const matchDiv = document.getElementById('password-match');
            
            if (confirmPassword.length === 0) {
                matchDiv.textContent = '';
                return;
            }
            
            if (password === confirmPassword) {
                matchDiv.textContent = '✓ Senhas coincidem';
                matchDiv.style.color = '#27ae60';
            } else {
                matchDiv.textContent = '✗ Senhas não coincidem';
                matchDiv.style.color = '#e74c3c';
            }
        }
        
        // Validar formulário
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            const terms = document.getElementById('terms').checked;
            
            if (password !== confirmPassword) {
                e.preventDefault();
                alert('As senhas não coincidem.');
                return;
            }
            
            if (password.length < 6) {
                e.preventDefault();
                alert('A senha deve ter pelo menos 6 caracteres.');
                return;
            }
            
            if (!terms) {
                e.preventDefault();
                alert('Você deve aceitar os termos de uso.');
                return;
            }
        });
        
        // Animação de entrada
        document.addEventListener('DOMContentLoaded', function() {
            const container = document.querySelector('.register-container');
            container.style.opacity = '0';
            container.style.transform = 'translateY(20px)';
            
            setTimeout(() => {
                container.style.transition = 'all 0.5s ease';
                container.style.opacity = '1';
                container.style.transform = 'translateY(0)';
            }, 100);
        });
    </script>
</body>
</html>