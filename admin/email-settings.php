<?php
require_once '../includes/auth.php';
require_once '../includes/email.php';

// Verificar se é admin
requireAdmin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();
$emailSystem = getEmailSystem();

$message = '';
$error = '';

// Processar formulários
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'update_mailgun':
            $settings = [
                'mailgun_domain' => trim($_POST['mailgun_domain'] ?? ''),
                'mailgun_api_key' => trim($_POST['mailgun_api_key'] ?? ''),
                'from_email' => trim($_POST['from_email'] ?? ''),
                'from_name' => trim($_POST['from_name'] ?? '')
            ];
            
            try {
                foreach ($settings as $key => $value) {
                    $existing = $db->fetch("SELECT id FROM site_settings WHERE setting_key = ?", [$key]);
                    if ($existing) {
                        $db->update('site_settings', ['setting_value' => $value], 'setting_key = ?', [$key]);
                    } else {
                        $db->insert('site_settings', ['setting_key' => $key, 'setting_value' => $value]);
                    }
                }
                $message = 'Configurações do Mailgun atualizadas com sucesso!';
            } catch (Exception $e) {
                $error = 'Erro ao salvar configurações: ' . $e->getMessage();
            }
            break;
            
        case 'test_email':
            $testEmail = trim($_POST['test_email'] ?? '');
            
            if (filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
                $subject = 'Teste de Configuração - Gourmeria.jp';
                $htmlBody = "
                    <h2>Teste de Email - Gourmeria.jp</h2>
                    <p>Este é um email de teste enviado em " . date('d/m/Y H:i:s') . "</p>
                    <p>Se você recebeu este email, a configuração do Mailgun está funcionando corretamente!</p>
                    <hr>
                    <p><small>Gourmeria.jp - Chocolates Artesanais do Japão</small></p>
                ";
                
                if ($emailSystem->sendEmail($testEmail, $subject, $htmlBody, null, 'test_email')) {
                    $message = 'Email de teste enviado com sucesso para ' . $testEmail;
                } else {
                    $error = 'Falha ao enviar email de teste. Verifique as configurações do Mailgun.';
                }
            } else {
                $error = 'Email inválido para teste.';
            }
            break;
            
        case 'send_newsletter':
            $subject = trim($_POST['subject'] ?? '');
            $content = trim($_POST['content'] ?? '');
            
            if (!$subject || !$content) {
                $error = 'Assunto e conteúdo são obrigatórios.';
            } else {
                // Buscar todos os inscritos ativos
                $subscribers = $db->fetchAll(
                    "SELECT email, name FROM newsletter_subscribers WHERE status = 'active'"
                );
                
                if (empty($subscribers)) {
                    $error = 'Nenhum inscrito ativo encontrado.';
                } else {
                    $sent = 0;
                    $failed = 0;
                    
                    foreach ($subscribers as $subscriber) {
                        $personalizedContent = str_replace('{{name}}', $subscriber['name'] ?: 'Cliente', $content);
                        $htmlContent = nl2br($personalizedContent);
                        
                        if ($emailSystem->sendEmail($subscriber['email'], $subject, $htmlContent, null, 'newsletter')) {
                            $sent++;
                        } else {
                            $failed++;
                        }
                        
                        // Pequena pausa para evitar rate limiting
                        usleep(100000); // 0.1 segundo
                    }
                    
                    if ($failed > 0) {
                        $message = "Newsletter enviada! {$sent} enviados com sucesso, {$failed} falharam.";
                    } else {
                        $message = "Newsletter enviada com sucesso para {$sent} inscritos!";
                    }
                }
            }
            break;
    }
}

// Buscar configurações atuais
$currentSettings = [];
$settings = $db->fetchAll("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('mailgun_domain', 'mailgun_api_key', 'from_email', 'from_name')");
foreach ($settings as $setting) {
    $currentSettings[$setting['setting_key']] = $setting['setting_value'];
}

// Buscar estatísticas de email
$emailStats = $emailSystem->getEmailStats();

// Buscar últimos emails enviados
$recentEmails = $db->fetchAll(
    "SELECT * FROM email_logs ORDER BY sent_at DESC LIMIT 20"
);

// Buscar inscritos da newsletter
$newsletterStats = $db->fetch(
    "SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
        SUM(CASE WHEN status = 'unsubscribed' THEN 1 ELSE 0 END) as unsubscribed
     FROM newsletter_subscribers"
);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configurações de Email - Gourmeria.jp</title>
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
        
        .admin-layout {
            display: grid;
            grid-template-columns: 250px 1fr;
            min-height: 100vh;
        }
        
        /* Sidebar */
        .sidebar {
            background: linear-gradient(180deg, #2c1810 0%, #1a0e08 100%);
            color: white;
            padding: 2rem 0;
            overflow-y: auto;
        }
        
        .sidebar-header {
            padding: 0 2rem 2rem;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            margin-bottom: 2rem;
        }
        
        .sidebar-header h2 {
            color: #d4af37;
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
        }
        
        .sidebar-nav {
            padding: 0 1rem;
        }
        
        .nav-section {
            margin-bottom: 2rem;
        }
        
        .nav-section-title {
            color: #d4af37;
            font-size: 0.85rem;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 0.5rem;
            padding: 0 1rem;
        }
        
        .nav-menu {
            list-style: none;
        }
        
        .nav-menu li {
            margin-bottom: 0.25rem;
        }
        
        .nav-menu a {
            display: block;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            padding: 0.75rem 1rem;
            border-radius: 8px;
            transition: all 0.3s;
        }
        
        .nav-menu a:hover {
            background: rgba(255,255,255,0.1);
            color: white;
        }
        
        .nav-menu a.active {
            background: #d4af37;
            color: #2c1810;
            font-weight: bold;
        }
        
        .nav-menu i {
            width: 20px;
            margin-right: 0.5rem;
        }
        
        /* Main Content */
        .main-content {
            padding: 2rem;
            overflow-y: auto;
        }
        
        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid #e9ecef;
        }
        
        .page-title {
            font-size: 2rem;
            color: #2c1810;
            margin: 0;
        }
        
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
        
        /* Alerts */
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 2rem;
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
        
        /* Cards */
        .card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
            overflow: hidden;
        }
        
        .card-header {
            background: #2c1810;
            color: white;
            padding: 1.5rem;
            font-size: 1.25rem;
            font-weight: bold;
        }
        
        .card-body {
            padding: 2rem;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
            border-left: 4px solid #d4af37;
        }
        
        .stat-card .icon {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #d4af37, #f4d03f);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            margin: 0 auto 1rem;
        }
        
        .stat-card .value {
            font-size: 2rem;
            font-weight: bold;
            color: #2c1810;
            margin-bottom: 0.5rem;
        }
        
        .stat-card .label {
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Forms */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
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
        
        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e9ecef;
            border-radius: 5px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }
        
        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            outline: none;
            border-color: #d4af37;
        }
        
        .form-group textarea {
            resize: vertical;
            min-height: 120px;
        }
        
        .form-group small {
            color: #666;
            font-size: 0.85rem;
            margin-top: 0.25rem;
            display: block;
        }
        
        /* Tables */
        .table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }
        
        .table th,
        .table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #e9ecef;
        }
        
        .table th {
            background: #f8f9fa;
            font-weight: bold;
            color: #2c1810;
        }
        
        .table tbody tr:hover {
            background: #f8f9fa;
        }
        
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: bold;
        }
        
        .status-sent { background: #d4edda; color: #155724; }
        .status-failed { background: #f8d7da; color: #721c24; }
        .status-pending { background: #fff3cd; color: #856404; }
        
        /* Responsive */
        @media (max-width: 768px) {
            .admin-layout {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                display: none;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="admin-layout">
        <!-- Sidebar -->
        <aside class="sidebar">
            <div class="sidebar-header">
                <h2>Gourmeria.jp</h2>
                <p>Painel Administrativo</p>
            </div>
            
            <nav class="sidebar-nav">
                <div class="nav-section">
                    <div class="nav-section-title">Principal</div>
                    <ul class="nav-menu">
                        <li><a href="/admin/dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                        <li><a href="/admin/analytics.php"><i class="fas fa-chart-bar"></i> Analytics</a></li>
                        <li><a href="/admin/orders.php"><i class="fas fa-box"></i> Pedidos</a></li>
                        <li><a href="/admin/customers.php"><i class="fas fa-users"></i> Clientes</a></li>
                    </ul>
                </div>
                
                <div class="nav-section">
                    <div class="nav-section-title">Produtos</div>
                    <ul class="nav-menu">
                        <li><a href="/admin/products.php"><i class="fas fa-shopping-bag"></i> Produtos</a></li>
                        <li><a href="/admin/categories.php"><i class="fas fa-tags"></i> Categorias</a></li>
                        <li><a href="/admin/inventory.php"><i class="fas fa-warehouse"></i> Estoque</a></li>
                    </ul>
                </div>
                
                <div class="nav-section">
                    <div class="nav-section-title">Marketing</div>
                    <ul class="nav-menu">
                        <li><a href="/admin/newsletter.php"><i class="fas fa-envelope"></i> Newsletter</a></li>
                        <li><a href="/admin/promotions.php"><i class="fas fa-percentage"></i> Promoções</a></li>
                    </ul>
                </div>
                
                <div class="nav-section">
                    <div class="nav-section-title">Sistema</div>
                    <ul class="nav-menu">
                        <li><a href="/admin/settings.php"><i class="fas fa-cog"></i> Configurações</a></li>
                        <li><a href="/admin/email-settings.php" class="active"><i class="fas fa-mail-bulk"></i> Email (Mailgun)</a></li>
                        <li><a href="/admin/shipping.php"><i class="fas fa-truck"></i> Frete</a></li>
                        <li><a href="/admin/payments.php"><i class="fas fa-credit-card"></i> Pagamentos</a></li>
                    </ul>
                </div>
            </nav>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <div class="top-bar">
                <h1 class="page-title">Configurações de Email</h1>
                <a href="/admin/dashboard.php" class="btn">
                    <i class="fas fa-arrow-left"></i> Voltar ao Dashboard
                </a>
            </div>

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

            <!-- Estatísticas de Email -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="icon">
                        <i class="fas fa-paper-plane"></i>
                    </div>
                    <div class="value"><?= number_format($emailStats['today']) ?></div>
                    <div class="label">Emails Enviados Hoje</div>
                </div>
                
                <div class="stat-card">
                    <div class="icon">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div class="value"><?= number_format($emailStats['month']) ?></div>
                    <div class="label">Emails Este Mês</div>
                </div>
                
                <div class="stat-card">
                    <div class="icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="value"><?= number_format($newsletterStats['active']) ?></div>
                    <div class="label">Inscritos Ativos</div>
                </div>
                
                <div class="stat-card">
                    <div class="icon">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div class="value"><?= number_format($emailStats['failure_rate'], 1) ?>%</div>
                    <div class="label">Taxa de Falha (30d)</div>
                </div>
            </div>

            <!-- Configurações do Mailgun -->
            <div class="card">
                <div class="card-header">
                    <i class="fas fa-cog"></i> Configurações do Mailgun
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="update_mailgun">
                        
                        <div class="form-grid">
                            <div>
                                <div class="form-group">
                                    <label for="mailgun_domain">Domínio do Mailgun</label>
                                    <input type="text" id="mailgun_domain" name="mailgun_domain" 
                                           value="<?= htmlspecialchars($currentSettings['mailgun_domain'] ?? '') ?>" 
                                           placeholder="mg.gourmeria.jp">
                                    <small>Seu domínio configurado no Mailgun</small>
                                </div>
                                
                                <div class="form-group">
                                    <label for="mailgun_api_key">Chave API do Mailgun</label>
                                    <input type="password" id="mailgun_api_key" name="mailgun_api_key" 
                                           value="<?= htmlspecialchars($currentSettings['mailgun_api_key'] ?? '') ?>" 
                                           placeholder="key-xxxxxxxxxxxxxxxxxxxxxxxx">
                                    <small>Sua chave API privada do Mailgun</small>
                                </div>
                            </div>
                            
                            <div>
                                <div class="form-group">
                                    <label for="from_email">Email Remetente</label>
                                    <input type="email" id="from_email" name="from_email" 
                                           value="<?= htmlspecialchars($currentSettings['from_email'] ?? '') ?>" 
                                           placeholder="noreply@gourmeria.jp">
                                    <small>Email que aparecerá como remetente</small>
                                </div>
                                
                                <div class="form-group">
                                    <label for="from_name">Nome Remetente</label>
                                    <input type="text" id="from_name" name="from_name" 
                                           value="<?= htmlspecialchars($currentSettings['from_name'] ?? '') ?>" 
                                           placeholder="Gourmeria.jp">
                                    <small>Nome que aparecerá como remetente</small>
                                </div>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn">
                            <i class="fas fa-save"></i> Salvar Configurações
                        </button>
                    </form>
                </div>
            </div>

            <!-- Teste de Email -->
            <div class="card">
                <div class="card-header">
                    <i class="fas fa-flask"></i> Teste de Email
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="test_email">
                        
                        <div class="form-group">
                            <label for="test_email">Email para Teste</label>
                            <input type="email" id="test_email" name="test_email" 
                                   placeholder="seu-email@exemplo.com" required>
                            <small>Enviaremos um email de teste para este endereço</small>
                        </div>
                        
                        <button type="submit" class="btn btn-secondary">
                            <i class="fas fa-paper-plane"></i> Enviar Teste
                        </button>
                    </form>
                </div>
            </div>

            <!-- Enviar Newsletter -->
            <div class="card">
                <div class="card-header">
                    <i class="fas fa-bullhorn"></i> Enviar Newsletter
                </div>
                <div class="card-body">
                    <p><strong>Inscritos Ativos:</strong> <?= number_format($newsletterStats['active']) ?> pessoas</p>
                    
                    <form method="POST">
                        <input type="hidden" name="action" value="send_newsletter">
                        
                        <div class="form-group">
                            <label for="subject">Assunto</label>
                            <input type="text" id="subject" name="subject" 
                                   placeholder="Assunto da newsletter" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="content">Conteúdo</label>
                            <textarea id="content" name="content" 
                                      placeholder="Digite o conteúdo da newsletter. Use {{name}} para personalizar com o nome do cliente." required></textarea>
                            <small>Use {{name}} para personalizar com o nome do cliente. HTML básico é suportado.</small>
                        </div>
                        
                        <button type="submit" class="btn btn-danger" onclick="return confirm('Tem certeza que deseja enviar esta newsletter para todos os inscritos?')">
                            <i class="fas fa-bullhorn"></i> Enviar Newsletter
                        </button>
                    </form>
                </div>
            </div>

            <!-- Últimos Emails Enviados -->
            <div class="card">
                <div class="card-header">
                    <i class="fas fa-history"></i> Últimos Emails Enviados
                </div>
                <div class="card-body">
                    <?php if (!empty($recentEmails)): ?>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Data/Hora</th>
                                    <th>Para</th>
                                    <th>Assunto</th>
                                    <th>Tipo</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentEmails as $email): ?>
                                    <tr>
                                        <td><?= date('d/m/Y H:i', strtotime($email['sent_at'])) ?></td>
                                        <td><?= htmlspecialchars($email['to_email']) ?></td>
                                        <td><?= htmlspecialchars($email['subject']) ?></td>
                                        <td>
                                            <?php
                                            $types = [
                                                'welcome' => 'Boas-vindas',
                                                'order_confirmation' => 'Confirmação',
                                                'order_status' => 'Status Pedido',
                                                'newsletter' => 'Newsletter',
                                                'test_email' => 'Teste',
                                                'password_reset' => 'Reset Senha'
                                            ];
                                            echo $types[$email['email_type']] ?? ucfirst($email['email_type']);
                                            ?>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?= $email['status'] ?>">
                                                <?= ucfirst($email['status']) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p>Nenhum email foi enviado ainda.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Inscritos da Newsletter -->
            <div class="card">
                <div class="card-header">
                    <i class="fas fa-users"></i> Estatísticas da Newsletter
                </div>
                <div class="card-body">
                    <div class="stats-grid" style="grid-template-columns: repeat(3, 1fr);">
                        <div style="text-align: center;">
                            <div style="font-size: 2rem; font-weight: bold; color: #2c1810;">
                                <?= number_format($newsletterStats['total']) ?>
                            </div>
                            <div style="color: #666;">Total de Inscritos</div>
                        </div>
                        
                        <div style="text-align: center;">
                            <div style="font-size: 2rem; font-weight: bold; color: #28a745;">
                                <?= number_format($newsletterStats['active']) ?>
                            </div>
                            <div style="color: #666;">Ativos</div>
                        </div>
                        
                        <div style="text-align: center;">
                            <div style="font-size: 2rem; font-weight: bold; color: #dc3545;">
                                <?= number_format($newsletterStats['unsubscribed']) ?>
                            </div>
                            <div style="color: #666;">Cancelaram</div>
                        </div>
                    </div>
                    
                    <?php if ($newsletterStats['total'] > 0): ?>
                        <div style="margin-top: 1rem;">
                            <div style="background: #e9ecef; height: 10px; border-radius: 5px; overflow: hidden;">
                                <div style="background: #28a745; height: 100%; width: <?= ($newsletterStats['active'] / $newsletterStats['total']) * 100 ?>%;"></div>
                            </div>
                            <p style="margin-top: 0.5rem; color: #666; text-align: center;">
                                <?= number_format(($newsletterStats['active'] / $newsletterStats['total']) * 100, 1) ?>% dos inscritos estão ativos
                            </p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</body>
</html>