<?php
require_once '../includes/auth.php';

// Verificar se está logado
requireLogin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();

$success = '';
$error = '';

// Buscar dados completos do usuário
$userData = $db->fetch("SELECT * FROM users WHERE id = ?", [$user['id']]);

// Processar atualização do perfil
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $cpf = trim($_POST['cpf'] ?? '');
    $birthDate = $_POST['birth_date'] ?? '';
    
    $errors = [];
    
    // Validações
    if (!$name) {
        $errors[] = 'Nome é obrigatório';
    }
    
    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email válido é obrigatório';
    }
    
    // Verificar se email já existe (exceto o atual)
    if ($email !== $userData['email']) {
        $existingUser = $db->fetch("SELECT id FROM users WHERE email = ? AND id != ?", [$email, $user['id']]);
        if ($existingUser) {
            $errors[] = 'Este email já está sendo usado por outro usuário';
        }
    }
    
    if (empty($errors)) {
        try {
            $updateData = [
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'cpf' => $cpf,
                'birth_date' => $birthDate ?: null
            ];
            
            $db->update('users', $updateData, 'id = ?', [$user['id']]);
            
            // Atualizar dados da sessão
            $_SESSION['user_name'] = $name;
            $_SESSION['user_email'] = $email;
            
            $success = 'Perfil atualizado com sucesso!';
            
            // Recarregar dados do usuário
            $userData = $db->fetch("SELECT * FROM users WHERE id = ?", [$user['id']]);
            
        } catch (Exception $e) {
            $error = 'Erro ao atualizar perfil: ' . $e->getMessage();
        }
    } else {
        $error = implode('<br>', $errors);
    }
}

// Processar alteração de senha
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    
    $errors = [];
    
    if (!$currentPassword || !$newPassword || !$confirmPassword) {
        $errors[] = 'Todos os campos de senha são obrigatórios';
    }
    
    if ($newPassword !== $confirmPassword) {
        $errors[] = 'Nova senha e confirmação não coincidem';
    }
    
    if (strlen($newPassword) < 6) {
        $errors[] = 'Nova senha deve ter pelo menos 6 caracteres';
    }
    
    if (!password_verify($currentPassword, $userData['password'])) {
        $errors[] = 'Senha atual incorreta';
    }
    
    if (empty($errors)) {
        try {
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            $db->update('users', ['password' => $hashedPassword], 'id = ?', [$user['id']]);
            
            $success = 'Senha alterada com sucesso!';
            
        } catch (Exception $e) {
            $error = 'Erro ao alterar senha: ' . $e->getMessage();
        }
    } else {
        $error = implode('<br>', $errors);
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meu Perfil - Gourmeria.jp</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: #333;
            background-color: #faf9f6;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }
        
        /* Header */
        header {
            background: linear-gradient(135deg, #2c1810 0%, #5d3a2b 100%);
            color: white;
            padding: 1rem 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .logo {
            font-size: 1.8rem;
            font-weight: bold;
            color: #d4af37;
            text-decoration: none;
        }
        
        .header-actions a {
            color: white;
            text-decoration: none;
            margin-left: 1rem;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            transition: background 0.3s;
        }
        
        .header-actions a:hover {
            background: rgba(255,255,255,0.1);
        }
        
        main {
            padding: 2rem 0;
            min-height: 70vh;
        }
        
        .account-layout {
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: 2rem;
        }
        
        .sidebar {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            height: fit-content;
            position: sticky;
            top: 20px;
        }
        
        .user-info {
            text-align: center;
            margin-bottom: 2rem;
            padding-bottom: 2rem;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .user-avatar {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #d4af37, #b8941f);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            font-size: 2rem;
            color: white;
            font-weight: bold;
        }
        
        .nav-menu {
            list-style: none;
        }
        
        .nav-menu li {
            margin-bottom: 0.5rem;
        }
        
        .nav-menu a {
            display: block;
            padding: 1rem;
            color: #333;
            text-decoration: none;
            border-radius: 10px;
            transition: all 0.3s;
        }
        
        .nav-menu a:hover,
        .nav-menu a.active {
            background: linear-gradient(135deg, #d4af37, #b8941f);
            color: white;
        }
        
        .content {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        
        .page-title {
            color: #2c1810;
            font-size: 2rem;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .profile-sections {
            display: grid;
            gap: 2rem;
        }
        
        .section {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 2rem;
        }
        
        .section-title {
            color: #2c1810;
            font-size: 1.3rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        .form-group {
            margin-bottom: 1rem;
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
        
        .form-group input {
            width: 100%;
            padding: 0.8rem;
            border: 2px solid #e1e1e1;
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }
        
        .btn {
            background: #d4af37;
            color: white;
            border: none;
            padding: 1rem 2rem;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn:hover {
            background: #b8941f;
            transform: translateY(-2px);
        }
        
        .btn-danger {
            background: #e74c3c;
        }
        
        .btn-danger:hover {
            background: #c0392b;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }
        
        .alert.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .account-info {
            background: linear-gradient(135deg, #d4af37, #b8941f);
            color: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }
        
        @media (max-width: 768px) {
            .account-layout {
                grid-template-columns: 1fr;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <header>
        <div class="container">
            <div class="header-content">
                <a href="/" class="logo">Gourmeria.jp</a>
                <div class="header-actions">
                    <a href="/products.php"><i class="fas fa-shopping-bag"></i> Produtos</a>
                    <a href="/cart.php"><i class="fas fa-shopping-cart"></i> Carrinho</a>
                    <?php if (isAdmin()): ?>
                        <a href="/admin/dashboard.php"><i class="fas fa-cogs"></i> Admin</a>
                    <?php endif; ?>
                    <a href="/logout.php"><i class="fas fa-sign-out-alt"></i> Sair</a>
                </div>
            </div>
        </div>
    </header>

    <main>
        <div class="container">
            <div class="account-layout">
                <aside class="sidebar">
                    <div class="user-info">
                        <div class="user-avatar">
                            <?= strtoupper(substr($user['name'], 0, 1)) ?>
                        </div>
                        <div style="color: #2c1810; font-weight: bold; margin-bottom: 0.5rem;">
                            <?= htmlspecialchars($userData['name']) ?>
                        </div>
                        <div style="color: #666; font-size: 0.9rem;">
                            <?= htmlspecialchars($userData['email']) ?>
                        </div>
                    </div>
                    
                    <nav>
                        <ul class="nav-menu">
                            <li><a href="/account/dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                            <li><a href="/account/orders.php"><i class="fas fa-box"></i> Meus Pedidos</a></li>
                            <li><a href="/account/addresses.php"><i class="fas fa-map-marker-alt"></i> Endereços</a></li>
                            <li><a href="/account/profile.php" class="active"><i class="fas fa-user"></i> Meu Perfil</a></li>
                            <li><a href="/account/wishlist.php"><i class="fas fa-heart"></i> Lista de Desejos</a></li>
                            <li><a href="/account/security.php"><i class="fas fa-shield-alt"></i> Segurança</a></li>
                        </ul>
                    </nav>
                </aside>

                <div class="content">
                    <h1 class="page-title">
                        <i class="fas fa-user"></i> Meu Perfil
                    </h1>

                    <div class="account-info">
                        <h3><i class="fas fa-info-circle"></i> Informações da Conta</h3>
                        <p><strong>Membro desde:</strong> <?= date('d/m/Y', strtotime($userData['created_at'])) ?></p>
                        <p><strong>Tipo de conta:</strong> <?= ucfirst($userData['role']) ?></p>
                        <p><strong>Status:</strong> <?= ucfirst($userData['status']) ?></p>
                    </div>

                    <?php if ($success): ?>
                        <div class="alert success">
                            <i class="fas fa-check-circle"></i> <?= $success ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($error): ?>
                        <div class="alert error">
                            <i class="fas fa-exclamation-circle"></i> <?= $error ?>
                        </div>
                    <?php endif; ?>

                    <div class="profile-sections">
                        <!-- Dados Pessoais -->
                        <div class="section">
                            <h2 class="section-title">
                                <i class="fas fa-user-edit"></i> Dados Pessoais
                            </h2>
                            
                            <form method="POST">
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="name">Nome Completo *</label>
                                        <input type="text" id="name" name="name" 
                                               value="<?= htmlspecialchars($userData['name']) ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="email">E-mail *</label>
                                        <input type="email" id="email" name="email" 
                                               value="<?= htmlspecialchars($userData['email']) ?>" required>
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="phone">Telefone</label>
                                        <input type="tel" id="phone" name="phone" 
                                               value="<?= htmlspecialchars($userData['phone']) ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="cpf">CPF</label>
                                        <input type="text" id="cpf" name="cpf" 
                                               value="<?= htmlspecialchars($userData['cpf']) ?>"
                                               maxlength="14">
                                    </div>
                                </div>
                                
                                <div class="form-group full-width">
                                    <label for="birth_date">Data de Nascimento</label>
                                    <input type="date" id="birth_date" name="birth_date" 
                                           value="<?= $userData['birth_date'] ?>" style="max-width: 200px;">
                                </div>
                                
                                <button type="submit" name="update_profile" class="btn">
                                    <i class="fas fa-save"></i> Salvar Alterações
                                </button>
                            </form>
                        </div>

                        <!-- Alterar Senha -->
                        <div class="section">
                            <h2 class="section-title">
                                <i class="fas fa-lock"></i> Alterar Senha
                            </h2>
                            
                            <form method="POST">
                                <div class="form-group">
                                    <label for="current_password">Senha Atual *</label>
                                    <input type="password" id="current_password" name="current_password" required>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="new_password">Nova Senha *</label>
                                        <input type="password" id="new_password" name="new_password" 
                                               required minlength="6">
                                    </div>
                                    <div class="form-group">
                                        <label for="confirm_password">Confirmar Nova Senha *</label>
                                        <input type="password" id="confirm_password" name="confirm_password" 
                                               required minlength="6">
                                    </div>
                                </div>
                                
                                <button type="submit" name="change_password" class="btn btn-danger">
                                    <i class="fas fa-key"></i> Alterar Senha
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        // Máscara para CPF
        document.getElementById('cpf').addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            value = value.replace(/(\d{3})(\d)/, '$1.$2');
            value = value.replace(/(\d{3})(\d)/, '$1.$2');
            value = value.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
            e.target.value = value;
        });
        
        // Validar senhas coincidem
        document.getElementById('confirm_password').addEventListener('input', function() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = this.value;
            
            if (newPassword !== confirmPassword) {
                this.setCustomValidity('As senhas não coincidem');
            } else {
                this.setCustomValidity('');
            }
        });
    </script>
</body>
</html>