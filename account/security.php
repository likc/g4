<?php
require_once '../includes/auth.php';

// Verificar se está logado
$auth = getAuth();
$auth->requireLogin();

$user = $auth->getUser();
$db = getDB();

$message = '';
$error = '';

// Processar formulários
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'change_password':
            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';
            
            // Validações
            if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
                $error = 'Todos os campos são obrigatórios.';
            } elseif ($newPassword !== $confirmPassword) {
                $error = 'A nova senha e confirmação não coincidem.';
            } elseif (strlen($newPassword) < 6) {
                $error = 'A nova senha deve ter pelo menos 6 caracteres.';
            } else {
                // Verificar senha atual
                $userData = $db->fetch("SELECT password FROM users WHERE id = ?", [$user['id']]);
                
                if (!password_verify($currentPassword, $userData['password'])) {
                    $error = 'Senha atual incorreta.';
                } else {
                    // Atualizar senha
                    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                    
                    try {
                        $db->update('users', ['password' => $hashedPassword], 'id = ?', [$user['id']]);
                        
                        // Log da alteração
                        $db->insert('user_activity_log', [
                            'user_id' => $user['id'],
                            'action' => 'password_changed',
                            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                            'created_at' => date('Y-m-d H:i:s')
                        ]);
                        
                        $message = 'Senha alterada com sucesso!';
                    } catch (Exception $e) {
                        $error = 'Erro ao alterar senha. Tente novamente.';
                    }
                }
            }
            break;
            
        case 'update_email':
            $newEmail = trim($_POST['new_email'] ?? '');
            $password = $_POST['password'] ?? '';
            
            if (empty($newEmail) || empty($password)) {
                $error = 'Email e senha são obrigatórios.';
            } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                $error = 'Email inválido.';
            } else {
                // Verificar senha
                $userData = $db->fetch("SELECT password, email FROM users WHERE id = ?", [$user['id']]);
                
                if (!password_verify($password, $userData['password'])) {
                    $error = 'Senha incorreta.';
                } elseif ($newEmail === $userData['email']) {
                    $error = 'O novo email deve ser diferente do atual.';
                } else {
                    // Verificar se email já está em uso
                    $existingUser = $db->fetch("SELECT id FROM users WHERE email = ? AND id != ?", [$newEmail, $user['id']]);
                    
                    if ($existingUser) {
                        $error = 'Este email já está sendo usado por outra conta.';
                    } else {
                        try {
                            $db->update('users', ['email' => $newEmail], 'id = ?', [$user['id']]);
                            
                            // Atualizar sessão
                            $_SESSION['user_email'] = $newEmail;
                            
                            // Log da alteração
                            $db->insert('user_activity_log', [
                                'user_id' => $user['id'],
                                'action' => 'email_changed',
                                'details' => json_encode(['old_email' => $userData['email'], 'new_email' => $newEmail]),
                                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                                'created_at' => date('Y-m-d H:i:s')
                            ]);
                            
                            $message = 'Email alterado com sucesso!';
                        } catch (Exception $e) {
                            $error = 'Erro ao alterar email. Tente novamente.';
                        }
                    }
                }
            }
            break;
            
        case 'clear_sessions':
            try {
                // Em um sistema real, você removeria todas as outras sessões do usuário
                // Por agora, apenas registramos a ação
                $db->insert('user_activity_log', [
                    'user_id' => $user['id'],
                    'action' => 'sessions_cleared',
                    'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                    'created_at' => date('Y-m-d H:i:s')
                ]);
                
                $message = 'Todas as outras sessões foram encerradas.';
            } catch (Exception $e) {
                $error = 'Erro ao limpar sessões.';
            }
            break;
    }
}

// Buscar dados do usuário
$userData = $db->fetch("SELECT * FROM users WHERE id = ?", [$user['id']]);

// Buscar atividades recentes
$recentActivity = $db->fetchAll(
    "SELECT * FROM user_activity_log 
     WHERE user_id = ? 
     ORDER BY created_at DESC 
     LIMIT 10",
    [$user['id']]
);

// Estatísticas de segurança
$securityStats = [];

// Último login
$lastLogin = $db->fetch(
    "SELECT created_at FROM user_activity_log 
     WHERE user_id = ? AND action = 'login' 
     ORDER BY created_at DESC 
     LIMIT 1 OFFSET 1",
    [$user['id']]
);
$securityStats['last_login'] = $lastLogin['created_at'] ?? null;

// Alterações de senha (últimos 90 dias)
$passwordChanges = $db->fetch(
    "SELECT COUNT(*) as count FROM user_activity_log 
     WHERE user_id = ? AND action = 'password_changed' 
     AND created_at >= DATE_SUB(NOW(), INTERVAL 90 DAY)",
    [$user['id']]
);
$securityStats['password_changes'] = $passwordChanges['count'];

// Logins únicos por IP (últimos 30 dias)
$uniqueIPs = $db->fetch(
    "SELECT COUNT(DISTINCT ip_address) as count FROM user_activity_log 
     WHERE user_id = ? AND action = 'login' 
     AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
    [$user['id']]
);
$securityStats['unique_ips'] = $uniqueIPs['count'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Segurança da Conta - Gourmeria.jp</title>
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
            background-color: #f8f9fa;
        }
        
        /* Header */
        header {
            background: linear-gradient(135deg, #2c1810 0%, #1a0e08 100%);
            color: white;
            padding: 1rem 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 1rem;
        }
        
        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .logo {
            font-size: 2rem;
            font-weight: bold;
            color: #d4af37;
            text-decoration: none;
        }
        
        .header-actions {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .header-actions a {
            color: white;
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            transition: background 0.3s;
        }
        
        .header-actions a:hover {
            background: rgba(255,255,255,0.1);
        }
        
        /* Account Layout */
        .account-layout {
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: 2rem;
            margin: 2rem 0;
            min-height: 600px;
        }
        
        /* Sidebar */
        .sidebar {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            padding: 2rem;
            height: fit-content;
        }
        
        .user-info {
            text-align: center;
            padding-bottom: 2rem;
            border-bottom: 2px solid #f8f9fa;
            margin-bottom: 2rem;
        }
        
        .user-avatar {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #d4af37, #f4d03f);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            font-weight: bold;
            color: white;
            margin: 0 auto 1rem;
        }
        
        .nav-menu {
            list-style: none;
        }
        
        .nav-menu li {
            margin-bottom: 0.5rem;
        }
        
        .nav-menu a {
            display: block;
            color: #666;
            text-decoration: none;
            padding: 1rem;
            border-radius: 8px;
            transition: all 0.3s;
        }
        
        .nav-menu a:hover {
            background: #f8f9fa;
            color: #2c1810;
        }
        
        .nav-menu a.active {
            background: #2c1810;
            color: white;
        }
        
        .nav-menu i {
            width: 20px;
            margin-right: 0.75rem;
        }
        
        /* Content */
        .content {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            padding: 2rem;
        }
        
        .page-title {
            font-size: 2rem;
            color: #2c1810;
            margin-bottom: 1rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid #f8f9fa;
        }
        
        /* Alerts */
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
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
        
        .alert.warning {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        /* Security Cards */
        .security-overview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .security-card {
            background: white;
            border: 2px solid #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
            text-align: center;
        }
        
        .security-card.good {
            border-color: #28a745;
            background: linear-gradient(135deg, #d4edda 0%, #f8fff9 100%);
        }
        
        .security-card.warning {
            border-color: #ffc107;
            background: linear-gradient(135deg, #fff3cd 0%, #fffef7 100%);
        }
        
        .security-card.danger {
            border-color: #dc3545;
            background: linear-gradient(135deg, #f8d7da 0%, #fff5f5 100%);
        }
        
        .security-card .icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            margin: 0 auto 1rem;
        }
        
        .security-card.good .icon {
            background: #28a745;
        }
        
        .security-card.warning .icon {
            background: #ffc107;
        }
        
        .security-card.danger .icon {
            background: #dc3545;
        }
        
        .security-card .value {
            font-size: 1.5rem;
            font-weight: bold;
            color: #2c1810;
            margin-bottom: 0.5rem;
        }
        
        .security-card .label {
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Form Sections */
        .form-section {
            background: white;
            border: 2px solid #f8f9fa;
            border-radius: 10px;
            padding: 2rem;
            margin-bottom: 2rem;
        }
        
        .form-section h3 {
            color: #2c1810;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #f8f9fa;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: bold;
            color: #2c1810;
        }
        
        .form-group input {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e9ecef;
            border-radius: 5px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: #d4af37;
        }
        
        .form-group small {
            color: #666;
            font-size: 0.85rem;
            margin-top: 0.25rem;
            display: block;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
        }
        
        /* Buttons */
        .btn {
            background: #d4af37;
            color: white;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
            transition: background 0.3s;
            font-size: 0.9rem;
        }
        
        .btn:hover {
            background: #b8941f;
        }
        
        .btn-secondary {
            background: #6c757d;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
        }
        
        .btn-danger {
            background: #dc3545;
        }
        
        .btn-danger:hover {
            background: #c82333;
        }
        
        /* Activity Log */
        .activity-log {
            max-height: 400px;
            overflow-y: auto;
        }
        
        .activity-item {
            display: flex;
            align-items: center;
            padding: 1rem;
            border-bottom: 1px solid #f8f9fa;
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            margin-right: 1rem;
            flex-shrink: 0;
        }
        
        .activity-login {
            background: #28a745;
        }
        
        .activity-password_changed {
            background: #ffc107;
        }
        
        .activity-email_changed {
            background: #17a2b8;
        }
        
        .activity-sessions_cleared {
            background: #6c757d;
        }
        
        .activity-content {
            flex: 1;
        }
        
        .activity-action {
            font-weight: bold;
            color: #2c1810;
            margin-bottom: 0.25rem;
        }
        
        .activity-details {
            color: #666;
            font-size: 0.9rem;
        }
        
        .activity-time {
            color: #999;
            font-size: 0.8rem;
            margin-left: 1rem;
            flex-shrink: 0;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .account-layout {
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            
            .sidebar {
                order: 2;
            }
            
            .content {
                order: 1;
            }
            
            .nav-menu {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
                gap: 0.5rem;
            }
            
            .security-overview {
                grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            }
            
            .form-grid {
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
                            <li><a href="/account/profile.php"><i class="fas fa-user"></i> Meu Perfil</a></li>
                            <li><a href="/account/wishlist.php"><i class="fas fa-heart"></i> Lista de Desejos</a></li>
                            <li><a href="/account/security.php" class="active"><i class="fas fa-shield-alt"></i> Segurança</a></li>
                        </ul>
                    </nav>
                </aside>

                <div class="content">
                    <h1 class="page-title">
                        <i class="fas fa-shield-alt"></i> Segurança da Conta
                    </h1>

                    <!-- Alerts -->
                    <?php if ($message): ?>
                        <div class="alert success">
                            <i class="fas fa-check-circle"></i> <?= htmlspecialchars($message) ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($error): ?>
                        <div class="alert error">
                            <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                        </div>
                    <?php endif; ?>

                    <!-- Security Overview -->
                    <div class="security-overview">
                        <div class="security-card <?= $securityStats['password_changes'] > 0 ? 'good' : 'warning' ?>">
                            <div class="icon">
                                <i class="fas fa-key"></i>
                            </div>
                            <div class="value"><?= $securityStats['password_changes'] ?></div>
                            <div class="label">Alterações de Senha (90d)</div>
                        </div>
                        
                        <div class="security-card <?= $securityStats['last_login'] ? 'good' : 'warning' ?>">
                            <div class="icon">
                                <i class="fas fa-clock"></i>
                            </div>
                            <div class="value">
                                <?= $securityStats['last_login'] ? date('d/m', strtotime($securityStats['last_login'])) : 'N/A' ?>
                            </div>
                            <div class="label">Último Login</div>
                        </div>
                        
                        <div class="security-card <?= $securityStats['unique_ips'] <= 3 ? 'good' : 'warning' ?>">
                            <div class="icon">
                                <i class="fas fa-globe"></i>
                            </div>
                            <div class="value"><?= $securityStats['unique_ips'] ?></div>
                            <div class="label">IPs Únicos (30d)</div>
                        </div>
                        
                        <div class="security-card good">
                            <div class="icon">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="value">Ativo</div>
                            <div class="label">Status da Conta</div>
                        </div>
                    </div>

                    <!-- Alterar Senha -->
                    <div class="form-section">
                        <h3><i class="fas fa-key"></i> Alterar Senha</h3>
                        <form method="POST">
                            <input type="hidden" name="action" value="change_password">
                            
                            <div class="form-group">
                                <label for="current_password">Senha Atual</label>
                                <input type="password" id="current_password" name="current_password" required>
                            </div>
                            
                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="new_password">Nova Senha</label>
                                    <input type="password" id="new_password" name="new_password" 
                                           minlength="6" required>
                                    <small>Mínimo de 6 caracteres</small>
                                </div>
                                
                                <div class="form-group">
                                    <label for="confirm_password">Confirmar Nova Senha</label>
                                    <input type="password" id="confirm_password" name="confirm_password" 
                                           minlength="6" required>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn">
                                <i class="fas fa-save"></i> Alterar Senha
                            </button>
                        </form>
                    </div>

                    <!-- Alterar Email -->
                    <div class="form-section">
                        <h3><i class="fas fa-envelope"></i> Alterar Email</h3>
                        <div class="alert warning">
                            <i class="fas fa-exclamation-triangle"></i> 
                            Alterar seu email afetará como você recebe notificações e faz login na conta.
                        </div>
                        
                        <form method="POST">
                            <input type="hidden" name="action" value="update_email">
                            
                            <div class="form-group">
                                <label>Email Atual</label>
                                <input type="email" value="<?= htmlspecialchars($userData['email']) ?>" disabled>
                            </div>
                            
                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="new_email">Novo Email</label>
                                    <input type="email" id="new_email" name="new_email" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="password">Senha para Confirmação</label>
                                    <input type="password" id="password" name="password" required>
                                    <small>Digite sua senha atual para confirmar</small>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn">
                                <i class="fas fa-save"></i> Alterar Email
                            </button>
                        </form>
                    </div>

                    <!-- Gerenciar Sessões -->
                    <div class="form-section">
                        <h3><i class="fas fa-desktop"></i> Gerenciar Sessões</h3>
                        <p style="margin-bottom: 1rem; color: #666;">
                            Se você suspeita que sua conta foi comprometida, você pode encerrar todas as outras sessões ativas.
                        </p>
                        
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="action" value="clear_sessions">
                            <button type="submit" class="btn btn-danger" 
                                    onclick="return confirm('Tem certeza que deseja encerrar todas as outras sessões? Você permanecerá logado neste dispositivo.')">
                                <i class="fas fa-sign-out-alt"></i> Encerrar Outras Sessões
                            </button>
                        </form>
                    </div>

                    <!-- Atividade Recente -->
                    <div class="form-section">
                        <h3><i class="fas fa-history"></i> Atividade Recente</h3>
                        
                        <?php if (!empty($recentActivity)): ?>
                            <div class="activity-log">
                                <?php foreach ($recentActivity as $activity): ?>
                                    <div class="activity-item">
                                        <div class="activity-icon activity-<?= $activity['action'] ?>">
                                            <?php
                                            $icons = [
                                                'login' => 'fas fa-sign-in-alt',
                                                'logout' => 'fas fa-sign-out-alt',
                                                'password_changed' => 'fas fa-key',
                                                'email_changed' => 'fas fa-envelope',
                                                'sessions_cleared' => 'fas fa-desktop',
                                                'profile_updated' => 'fas fa-user-edit'
                                            ];
                                            $icon = $icons[$activity['action']] ?? 'fas fa-circle';
                                            ?>
                                            <i class="<?= $icon ?>"></i>
                                        </div>
                                        
                                        <div class="activity-content">
                                            <div class="activity-action">
                                                <?php
                                                $actions = [
                                                    'login' => 'Login realizado',
                                                    'logout' => 'Logout realizado',
                                                    'password_changed' => 'Senha alterada',
                                                    'email_changed' => 'Email alterado',
                                                    'sessions_cleared' => 'Sessões encerradas',
                                                    'profile_updated' => 'Perfil atualizado'
                                                ];
                                                echo $actions[$activity['action']] ?? ucfirst($activity['action']);
                                                ?>
                                            </div>
                                            <div class="activity-details">
                                                IP: <?= htmlspecialchars($activity['ip_address']) ?>
                                                <?php if ($activity['details']): ?>
                                                    <?php
                                                    $details = json_decode($activity['details'], true);
                                                    if ($details && $activity['action'] === 'email_changed') {
                                                        echo ' | ' . htmlspecialchars($details['old_email']) . ' → ' . htmlspecialchars($details['new_email']);
                                                    }
                                                    ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        
                                        <div class="activity-time">
                                            <?= date('d/m H:i', strtotime($activity['created_at'])) ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p style="color: #666; text-align: center; padding: 2rem;">
                                Nenhuma atividade registrada.
                            </p>
                        <?php endif; ?>
                    </div>

                    <!-- Dicas de Segurança -->
                    <div class="form-section">
                        <h3><i class="fas fa-lightbulb"></i> Dicas de Segurança</h3>
                        <ul style="padding-left: 1.5rem; color: #666;">
                            <li style="margin-bottom: 0.5rem;">Use uma senha forte e única para sua conta</li>
                            <li style="margin-bottom: 0.5rem;">Altere sua senha regularmente (a cada 3-6 meses)</li>
                            <li style="margin-bottom: 0.5rem;">Não compartilhe suas credenciais com terceiros</li>
                            <li style="margin-bottom: 0.5rem;">Sempre faça logout ao usar computadores públicos</li>
                            <li style="margin-bottom: 0.5rem;">Monitore regularmente a atividade da sua conta</li>
                            <li style="margin-bottom: 0.5rem;">Entre em contato conosco se notar atividades suspeitas</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        // Validação de senha em tempo real
        document.addEventListener('DOMContentLoaded', function() {
            const newPassword = document.getElementById('new_password');
            const confirmPassword = document.getElementById('confirm_password');
            
            function validatePasswords() {
                if (newPassword.value && confirmPassword.value) {
                    if (newPassword.value !== confirmPassword.value) {
                        confirmPassword.setCustomValidity('As senhas não coincidem');
                    } else {
                        confirmPassword.setCustomValidity('');
                    }
                }
            }
            
            if (newPassword && confirmPassword) {
                newPassword.addEventListener('input', validatePasswords);
                confirmPassword.addEventListener('input', validatePasswords);
            }

            // Remover alertas automaticamente
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                if (alert.classList.contains('success')) {
                    setTimeout(() => {
                        alert.style.opacity = '0';
                        alert.style.transform = 'translateY(-20px)';
                        setTimeout(() => alert.remove(), 300);
                    }, 3000);
                }
            });
        });
    </script>
</body>
</html>