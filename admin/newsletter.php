<?php
// Garantir que não há output antes dos headers
ob_start();

require_once '../includes/auth.php';
require_once '../includes/email.php';

// Verificar se é admin
requireAdmin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();
$emailSystem = getEmailSystem();

$action = $_GET['action'] ?? 'dashboard';
$message = '';
$error = '';

// Processar action=send via GET antes de qualquer output
if ($action === 'send' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    // Tratar envio via GET
    $subject = $_GET['subject'] ?? '';
    $content = $_GET['content'] ?? '';
    $recipientType = $_GET['recipient_type'] ?? 'test';
    
    if (!empty($subject) && !empty($content)) {
        try {
            $recipients = [];
            
            if ($recipientType === 'all') {
                $recipients = $db->fetchAll(
                    "SELECT email, name FROM newsletter_subscribers WHERE status = 'active'"
                );
            } elseif ($recipientType === 'customers') {
                $recipients = $db->fetchAll(
                    "SELECT email, name FROM users WHERE role = 'customer'"
                );
            } else {
                $recipients = [
                    ['email' => $user['email'], 'name' => $user['name']]
                ];
            }
            
            if (!empty($recipients)) {
                $result = $emailSystem->sendNewsletter($subject, $content, $recipients);
                
                if ($result['success'] > 0) {
                    $message = "Newsletter enviada com sucesso! {$result['success']} emails enviados";
                    if ($result['failed'] > 0) {
                        $message .= ", {$result['failed']} falharam.";
                    }
                } else {
                    $error = 'Falha ao enviar newsletter. Verifique as configurações de email.';
                }
            } else {
                $error = 'Nenhum destinatário encontrado.';
            }
        } catch (Exception $e) {
            $error = 'Erro ao enviar newsletter: ' . $e->getMessage();
        }
    } else {
        $error = 'Parâmetros insuficientes para envio da newsletter.';
    }
    
    // Redirecionar para evitar reenvio
    $redirectUrl = '/admin/newsletter.php?action=dashboard';
    if ($message) {
        $redirectUrl .= '&message=' . urlencode($message);
    } elseif ($error) {
        $redirectUrl .= '&error=' . urlencode($error);
    }
    
    header('Location: ' . $redirectUrl);
    exit;
}

// Capturar mensagens da URL
if (isset($_GET['message'])) {
    $message = $_GET['message'];
}
if (isset($_GET['error'])) {
    $error = $_GET['error'];
}

// Processar ações POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    switch ($_POST['action']) {
        case 'send_newsletter':
            $subject = trim($_POST['subject'] ?? '');
            $content = trim($_POST['content'] ?? '');
            $recipientType = $_POST['recipient_type'] ?? 'all';
            
            if (empty($subject) || empty($content)) {
                $error = 'Assunto e conteúdo são obrigatórios.';
            } else {
                try {
                    // Preparar lista de destinatários
                    $recipients = [];
                    
                    if ($recipientType === 'all') {
                        $recipients = $db->fetchAll(
                            "SELECT email, name FROM newsletter_subscribers WHERE status = 'active'"
                        );
                    } elseif ($recipientType === 'customers') {
                        $recipients = $db->fetchAll(
                            "SELECT email, name FROM users WHERE role = 'customer'"
                        );
                    } elseif ($recipientType === 'test') {
                        $recipients = [
                            ['email' => $user['email'], 'name' => $user['name']]
                        ];
                    }
                    
                    if (empty($recipients)) {
                        $error = 'Nenhum destinatário encontrado.';
                    } else {
                        // Enviar newsletter
                        $result = $emailSystem->sendNewsletter($subject, $content, $recipients);
                        
                        if ($result['success'] > 0) {
                            $message = "Newsletter enviada com sucesso! {$result['success']} emails enviados";
                            if ($result['failed'] > 0) {
                                $message .= ", {$result['failed']} falharam.";
                            }
                        } else {
                            $error = 'Falha ao enviar newsletter. Verifique as configurações de email.';
                        }
                    }
                } catch (Exception $e) {
                    $error = 'Erro ao enviar newsletter: ' . $e->getMessage();
                }
            }
            break;
            
        case 'export_subscribers':
            $subscribers = $db->fetchAll(
                "SELECT email, name, subscribed_at, status FROM newsletter_subscribers ORDER BY subscribed_at DESC"
            );
            
            // Limpar buffer antes de enviar headers
            ob_clean();
            
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="newsletter_subscribers_' . date('Y-m-d') . '.csv"');
            
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Email', 'Nome', 'Data de Inscrição', 'Status']);
            
            foreach ($subscribers as $subscriber) {
                fputcsv($output, [
                    $subscriber['email'],
                    $subscriber['name'],
                    date('d/m/Y H:i', strtotime($subscriber['subscribed_at'])),
                    $subscriber['status']
                ]);
            }
            
            fclose($output);
            exit;
            
        case 'remove_subscriber':
            $email = trim($_POST['email'] ?? '');
            if ($email) {
                try {
                    $db->update('newsletter_subscribers', ['status' => 'unsubscribed'], 'email = ?', [$email]);
                    $message = 'Assinante removido da newsletter.';
                } catch (Exception $e) {
                    $error = 'Erro ao remover assinante.';
                }
            }
            break;
    }
}

// Buscar estatísticas
$stats = $emailSystem->getEmailStats();

$newsletterStats = [
    'total_subscribers' => $db->fetch("SELECT COUNT(*) as count FROM newsletter_subscribers WHERE status = 'active'")['count'],
    'total_unsubscribed' => $db->fetch("SELECT COUNT(*) as count FROM newsletter_subscribers WHERE status = 'unsubscribed'")['count'],
    'new_today' => $db->fetch("SELECT COUNT(*) as count FROM newsletter_subscribers WHERE DATE(subscribed_at) = CURDATE() AND status = 'active'")['count'],
    'new_week' => $db->fetch("SELECT COUNT(*) as count FROM newsletter_subscribers WHERE subscribed_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND status = 'active'")['count']
];

// Buscar assinantes recentes
$recentSubscribers = $db->fetchAll(
    "SELECT * FROM newsletter_subscribers ORDER BY subscribed_at DESC LIMIT 10"
);

// Buscar histórico de emails
$emailHistory = $db->fetchAll(
    "SELECT * FROM email_logs WHERE template = 'newsletter' ORDER BY sent_at DESC LIMIT 20"
);

// Limpar buffer de output
ob_end_clean();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão de Newsletter - Gourmeria.jp</title>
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
            text-align: center;
        }
        
        .admin-logo {
            font-size: 1.5rem;
            font-weight: bold;
            color: #d4af37;
            margin-bottom: 0.5rem;
        }
        
        .nav-menu {
            list-style: none;
            padding: 2rem 0;
        }
        
        .nav-menu li {
            margin-bottom: 0.25rem;
        }
        
        .nav-menu a {
            display: block;
            padding: 1rem 2rem;
            color: white;
            text-decoration: none;
            transition: all 0.3s;
            border-left: 3px solid transparent;
        }
        
        .nav-menu a:hover,
        .nav-menu a.active {
            background: rgba(212, 175, 55, 0.1);
            border-left-color: #d4af37;
            color: #d4af37;
        }
        
        .nav-menu i {
            margin-right: 0.75rem;
            width: 1.2rem;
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
            font-size: 1.75rem;
            color: #2c1810;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        /* Alerts */
        .alert {
            padding: 1rem 1.5rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: linear-gradient(135deg, #fff 0%, #f8f9fa 100%);
            padding: 2rem;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            text-align: center;
            border: 1px solid #e9ecef;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.1);
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            color: #d4af37;
            margin-bottom: 0.5rem;
        }
        
        .stat-label {
            color: #666;
            font-size: 1rem;
            margin-bottom: 0.5rem;
        }
        
        .stat-icon {
            font-size: 3rem;
            color: #d4af37;
            opacity: 0.3;
            margin-bottom: 1rem;
        }
        
        /* Navigation Tabs */
        .nav-tabs {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 2rem;
            border-bottom: 2px solid #e9ecef;
        }
        
        .nav-tab {
            padding: 1rem 2rem;
            background: none;
            border: none;
            border-bottom: 3px solid transparent;
            cursor: pointer;
            color: #666;
            font-weight: 500;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
        }
        
        .nav-tab.active,
        .nav-tab:hover {
            color: #d4af37;
            border-bottom-color: #d4af37;
        }
        
        /* Tab Content */
        .tab-content {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .tab-pane {
            display: none;
        }
        
        .tab-pane.active {
            display: block;
        }
        
        /* Forms */
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: #2c1810;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }
        
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #d4af37;
        }
        
        .help-text {
            font-size: 0.9rem;
            color: #666;
            margin-top: 0.25rem;
        }
        
        .required {
            color: #dc3545;
        }
        
        /* Buttons */
        .btn {
            background: #d4af37;
            color: white;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: background 0.3s;
            margin-right: 1rem;
            font-size: 1rem;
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
        
        .btn-success {
            background: #28a745;
        }
        
        .btn-success:hover {
            background: #218838;
        }
        
        .btn-danger {
            background: #dc3545;
        }
        
        .btn-danger:hover {
            background: #c82333;
        }
        
        /* Tables */
        .table-container {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th {
            background: #f8f9fa;
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            color: #2c1810;
            border-bottom: 2px solid #e9ecef;
        }
        
        td {
            padding: 1rem;
            border-bottom: 1px solid #e9ecef;
            vertical-align: top;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        /* Status badges */
        .status-badge {
            display: inline-block;
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-unsubscribed {
            background: #f8d7da;
            color: #721c24;
        }
        
        .status-sent {
            background: #d4edda;
            color: #155724;
        }
        
        .status-failed {
            background: #f8d7da;
            color: #721c24;
        }
        
        /* Newsletter Editor */
        .newsletter-editor {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .editor-toolbar {
            margin-bottom: 1rem;
            padding: 1rem;
            background: #f8f9fa;
            border-radius: 8px;
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        
        .editor-btn {
            background: #d4af37;
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.9rem;
            transition: all 0.3s;
        }
        
        .editor-btn:hover {
            background: #b8941f;
        }
        
        .template-section {
            margin-bottom: 2rem;
        }
        
        .template-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
        }
        
        .template-card {
            background: #f8f9fa;
            border: 2px solid #e1e1e1;
            border-radius: 10px;
            padding: 1rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .template-card:hover,
        .template-card.selected {
            border-color: #d4af37;
            background: #fff9e6;
        }
        
        .template-card h4 {
            margin: 0.5rem 0;
            color: #2c1810;
        }
        
        .template-card p {
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Preview */
        .preview-section {
            margin-top: 2rem;
            border-top: 2px solid #e9ecef;
            padding-top: 2rem;
        }
        
        .preview-title {
            color: #2c1810;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .preview-content {
            border: 2px solid #e9ecef;
            border-radius: 8px;
            padding: 2rem;
            background: #f8f9fa;
            min-height: 200px;
        }
        
        /* Action buttons */
        .action-btn {
            padding: 0.5rem;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            color: white;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 35px;
            height: 35px;
            margin: 0 0.25rem;
        }
        
        .action-remove {
            background: #dc3545;
        }
        
        .action-remove:hover {
            background: #c82333;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .admin-layout {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                display: none;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .nav-tabs {
                flex-direction: column;
            }
            
            .template-grid {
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
                <div class="admin-logo">Gourmeria</div>
            </div>
            
            <nav>
                <ul class="nav-menu">
                    <li><a href="/admin/dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                    <li><a href="/admin/orders.php"><i class="fas fa-box"></i> Pedidos</a></li>
                    <li><a href="/admin/products.php"><i class="fas fa-shopping-bag"></i> Produtos</a></li>
                    <li><a href="/admin/categories.php"><i class="fas fa-tags"></i> Categorias</a></li>
                    <li><a href="/admin/customers.php"><i class="fas fa-users"></i> Clientes</a></li>
                    <li><a href="/admin/coupons.php"><i class="fas fa-ticket-alt"></i> Cupons</a></li>
                    <li><a href="/admin/newsletter.php" class="active"><i class="fas fa-envelope"></i> Newsletter</a></li>
                    <li><a href="/admin/settings.php"><i class="fas fa-cog"></i> Configurações</a></li>
                </ul>
            </nav>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <div class="top-bar">
                <h1 class="page-title">
                    <i class="fas fa-envelope"></i> Gestão de Newsletter
                </h1>
            </div>

            <!-- Alerts -->
            <?php if ($message): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                    <div class="stat-number"><?= number_format($newsletterStats['total_subscribers']) ?></div>
                    <div class="stat-label">Assinantes Ativos</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-user-plus"></i></div>
                    <div class="stat-number"><?= number_format($newsletterStats['new_today']) ?></div>
                    <div class="stat-label">Novos Hoje</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-paper-plane"></i></div>
                    <div class="stat-number"><?= number_format($stats['today']) ?></div>
                    <div class="stat-label">Emails Enviados Hoje</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-chart-line"></i></div>
                    <div class="stat-number"><?= number_format($stats['failure_rate'], 1) ?>%</div>
                    <div class="stat-label">Taxa de Falha</div>
                </div>
            </div>

            <!-- Navigation Tabs -->
            <div class="nav-tabs">
                <a href="?action=dashboard" class="nav-tab <?= $action === 'dashboard' ? 'active' : '' ?>">
                    <i class="fas fa-chart-pie"></i> Dashboard
                </a>
                <a href="?action=send" class="nav-tab <?= $action === 'send' ? 'active' : '' ?>">
                    <i class="fas fa-edit"></i> Criar Newsletter
                </a>
                <a href="?action=subscribers" class="nav-tab <?= $action === 'subscribers' ? 'active' : '' ?>">
                    <i class="fas fa-users"></i> Assinantes
                </a>
                <a href="?action=history" class="nav-tab <?= $action === 'history' ? 'active' : '' ?>">
                    <i class="fas fa-history"></i> Histórico
                </a>
            </div>

            <!-- Tab Content -->
            <div class="tab-content">
                <!-- Dashboard -->
                <div class="tab-pane <?= $action === 'dashboard' ? 'active' : '' ?>">
                    <div class="content-grid">
                        <div class="stats-overview">
                            <h3 style="margin-bottom: 1rem; color: #2c1810;">
                                <i class="fas fa-chart-bar"></i> Estatísticas Gerais
                            </h3>
                            <div class="table-container">
                                <table>
                                    <tr>
                                        <td><strong>Total de Assinantes Ativos</strong></td>
                                        <td><?= number_format($newsletterStats['total_subscribers']) ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Assinantes Removidos</strong></td>
                                        <td><?= number_format($newsletterStats['total_unsubscribed']) ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Novos esta Semana</strong></td>
                                        <td><?= number_format($newsletterStats['new_week']) ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Emails Enviados este Mês</strong></td>
                                        <td><?= number_format($stats['month']) ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <div class="recent-activity">
                            <h3 style="margin-bottom: 1rem; color: #2c1810;">
                                <i class="fas fa-clock"></i> Assinantes Recentes
                            </h3>
                            <?php if (!empty($recentSubscribers)): ?>
                                <div class="table-container">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th>Email</th>
                                                <th>Nome</th>
                                                <th>Data</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach (array_slice($recentSubscribers, 0, 5) as $subscriber): ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($subscriber['email']) ?></td>
                                                    <td><?= htmlspecialchars($subscriber['name'] ?: 'Não informado') ?></td>
                                                    <td><?= date('d/m/Y', strtotime($subscriber['subscribed_at'])) ?></td>
                                                    <td>
                                                        <span class="status-badge status-<?= $subscriber['status'] ?>">
                                                            <?= ucfirst($subscriber['status']) ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <p style="color: #666;">Nenhum assinante encontrado.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Send Newsletter -->
                <div class="tab-pane <?= $action === 'send' ? 'active' : '' ?>">
                    <div class="newsletter-editor">
                        <h3 style="margin-bottom: 1rem; color: #2c1810;">
                            <i class="fas fa-edit"></i> Criar Nova Newsletter
                        </h3>
                        
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="send_newsletter">
                            
                            <div class="form-group">
                                <label for="subject">Assunto <span class="required">*</span></label>
                                <input type="text" id="subject" name="subject" required
                                       placeholder="Digite o assunto da newsletter">
                            </div>
                            
                            <div class="form-group">
                                <label for="recipient_type">Destinatários</label>
                                <select id="recipient_type" name="recipient_type">
                                    <option value="all">Todos os Assinantes da Newsletter</option>
                                    <option value="customers">Todos os Clientes Cadastrados</option>
                                    <option value="test">Apenas Email de Teste (meu email)</option>
                                </select>
                                <div class="help-text">Escolha quem receberá a newsletter</div>
                            </div>
                            
                            <!-- Template Selection -->
                            <div class="template-section">
                                <label>Templates Disponíveis</label>
                                <div class="template-grid">
                                    <div class="template-card" onclick="selectTemplate('promotional')">
                                        <i class="fas fa-percentage" style="font-size: 2rem; color: #d4af37; margin-bottom: 0.5rem;"></i>
                                        <h4>Promocional</h4>
                                        <p>Para ofertas e descontos</p>
                                    </div>
                                    <div class="template-card" onclick="selectTemplate('product')">
                                        <i class="fas fa-shopping-bag" style="font-size: 2rem; color: #d4af37; margin-bottom: 0.5rem;"></i>
                                        <h4>Novo Produto</h4>
                                        <p>Lançamento de produtos</p>
                                    </div>
                                    <div class="template-card" onclick="selectTemplate('news')">
                                        <i class="fas fa-newspaper" style="font-size: 2rem; color: #d4af37; margin-bottom: 0.5rem;"></i>
                                        <h4>Notícias</h4>
                                        <p>Novidades gerais</p>
                                    </div>
                                    <div class="template-card selected" onclick="selectTemplate('custom')">
                                        <i class="fas fa-palette" style="font-size: 2rem; color: #d4af37; margin-bottom: 0.5rem;"></i>
                                        <h4>Personalizado</h4>
                                        <p>Criar do zero</p>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Editor Toolbar -->
                            <div class="editor-toolbar">
                                <button type="button" class="editor-btn" onclick="insertText('<strong>', '</strong>')" title="Negrito">
                                    <i class="fas fa-bold"></i>
                                </button>
                                <button type="button" class="editor-btn" onclick="insertText('<em>', '</em>')" title="Itálico">
                                    <i class="fas fa-italic"></i>
                                </button>
                                <button type="button" class="editor-btn" onclick="insertText('<h2>', '</h2>')" title="Título">
                                    <i class="fas fa-heading"></i>
                                </button>
                                <button type="button" class="editor-btn" onclick="insertText('<a href=\"#\">', '</a>')" title="Link">
                                    <i class="fas fa-link"></i>
                                </button>
                                <button type="button" class="editor-btn" onclick="insertText('<ul><li>', '</li></ul>')" title="Lista">
                                    <i class="fas fa-list"></i>
                                </button>
                            </div>
                            
                            <div class="form-group">
                                <label for="content">Conteúdo da Newsletter <span class="required">*</span></label>
                                <textarea id="content" name="content" rows="15" required
                                          onkeyup="updatePreview()"
                                          placeholder="Digite o conteúdo da sua newsletter. Use HTML para formatação."></textarea>
                                <div class="help-text">
                                    Use {{name}} para inserir o nome do destinatário e {{email}} para o email.
                                    HTML é suportado para formatação.
                                </div>
                            </div>
                            
                            <!-- Preview -->
                            <div class="preview-section">
                                <h4 class="preview-title">
                                    <i class="fas fa-eye"></i> Prévia da Newsletter
                                </h4>
                                <div class="preview-content" id="preview-content">
                                    <p style="color: #666;">Digite o conteúdo acima para ver a prévia...</p>
                                </div>
                            </div>
                            
                            <div style="margin-top: 2rem; display: flex; gap: 1rem;">
                                <button type="submit" class="btn btn-success">
                                    <i class="fas fa-paper-plane"></i> Enviar Newsletter
                                </button>
                                <button type="submit" name="recipient_type" value="test" class="btn btn-secondary">
                                    <i class="fas fa-vial"></i> Enviar Teste
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Subscribers -->
                <div class="tab-pane <?= $action === 'subscribers' ? 'active' : '' ?>">
                    <div class="subscribers-section">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
                            <h3 style="color: #2c1810;">
                                <i class="fas fa-users"></i> Lista de Assinantes
                            </h3>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="action" value="export_subscribers">
                                <button type="submit" class="btn btn-secondary">
                                    <i class="fas fa-download"></i> Exportar CSV
                                </button>
                            </form>
                        </div>
                        
                        <?php if (!empty($recentSubscribers)): ?>
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Email</th>
                                            <th>Nome</th>
                                            <th>Data de Inscrição</th>
                                            <th>Status</th>
                                            <th>Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentSubscribers as $subscriber): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($subscriber['email']) ?></td>
                                                <td><?= htmlspecialchars($subscriber['name'] ?: 'Não informado') ?></td>
                                                <td><?= date('d/m/Y H:i', strtotime($subscriber['subscribed_at'])) ?></td>
                                                <td>
                                                    <span class="status-badge status-<?= $subscriber['status'] ?>">
                                                        <?= ucfirst($subscriber['status']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ($subscriber['status'] === 'active'): ?>
                                                        <form method="POST" style="display: inline;">
                                                            <input type="hidden" name="action" value="remove_subscriber">
                                                            <input type="hidden" name="email" value="<?= htmlspecialchars($subscriber['email']) ?>">
                                                            <button type="submit" class="action-btn action-remove" 
                                                                    onclick="return confirm('Tem certeza que deseja remover este assinante?')"
                                                                    title="Remover assinante">
                                                                <i class="fas fa-trash"></i>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p style="text-align: center; color: #666; padding: 2rem;">Nenhum assinante encontrado.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- History -->
                <div class="tab-pane <?= $action === 'history' ? 'active' : '' ?>">
                    <div class="history-section">
                        <h3 style="margin-bottom: 2rem; color: #2c1810;">
                            <i class="fas fa-history"></i> Histórico de Envios
                        </h3>
                        
                        <?php if (!empty($emailHistory)): ?>
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Assunto</th>
                                            <th>Destinatário</th>
                                            <th>Status</th>
                                            <th>Data de Envio</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($emailHistory as $email): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($email['subject'] ?: 'Newsletter') ?></td>
                                                <td><?= htmlspecialchars($email['recipient_email']) ?></td>
                                                <td>
                                                    <span class="status-badge status-<?= $email['status'] ?>">
                                                        <?= ucfirst($email['status']) ?>
                                                    </span>
                                                </td>
                                                <td><?= date('d/m/Y H:i', strtotime($email['sent_at'])) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p style="text-align: center; color: #666; padding: 2rem;">Nenhum email foi enviado ainda.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Template selection
        function selectTemplate(type) {
            document.querySelectorAll('.template-card').forEach(card => {
                card.classList.remove('selected');
            });
            event.target.closest('.template-card').classList.add('selected');
            
            const contentArea = document.getElementById('content');
            
            const templates = {
                promotional: `<h2>🎉 Oferta Especial!</h2>
<p>Olá {{name}},</p>
<p>Temos uma oferta imperdível para você! Aproveite <strong>20% de desconto</strong> em todos os nossos chocolates artesanais.</p>
<p>Use o cupom: <strong>CHOCOLATE20</strong></p>
<p><a href="https://gourmeria.jp/products.php">Ver Produtos</a></p>
<p>Oferta válida até o final do mês!</p>`,
                
                product: `<h2>🍫 Novo Produto Disponível!</h2>
<p>Olá {{name}},</p>
<p>Estamos felizes em apresentar nosso mais novo chocolate artesanal!</p>
<p>Feito com ingredientes premium importados diretamente do Japão.</p>
<p><a href="https://gourmeria.jp/products.php">Conhecer o Produto</a></p>
<p>Seja um dos primeiros a experimentar!</p>`,
                
                news: `<h2>📰 Novidades da Gourmeria</h2>
<p>Olá {{name}},</p>
<p>Queremos compartilhar algumas novidades importantes com você:</p>
<ul>
<li>Nova linha de chocolates premium</li>
<li>Frete grátis para pedidos acima de ¥10.000</li>
<li>Novo ponto de retirada disponível</li>
</ul>
<p><a href="https://gourmeria.jp">Visitar Site</a></p>`,
                
                custom: ''
            };
            
            contentArea.value = templates[type];
            updatePreview();
        }
        
        // Editor functions
        function insertText(openTag, closeTag) {
            const textarea = document.getElementById('content');
            const start = textarea.selectionStart;
            const end = textarea.selectionEnd;
            const selectedText = textarea.value.substring(start, end);
            const replacement = openTag + selectedText + closeTag;
            
            textarea.value = textarea.value.substring(0, start) + replacement + textarea.value.substring(end);
            textarea.focus();
            textarea.setSelectionRange(start + openTag.length, start + openTag.length + selectedText.length);
            updatePreview();
        }
        
        // Preview function
        function updatePreview() {
            const content = document.getElementById('content').value;
            const preview = document.getElementById('preview-content');
            
            if (content.trim() === '') {
                preview.innerHTML = '<p style="color: #666;">Digite o conteúdo acima para ver a prévia...</p>';
                return;
            }
            
            // Substituir variáveis para preview
            let previewContent = content
                .replace(/{{name}}/g, 'João Silva')
                .replace(/{{email}}/g, 'joao@exemplo.com');
            
            preview.innerHTML = previewContent;
        }
        
        // Form validation
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.querySelector('form[action=""]');
            if (form) {
                form.addEventListener('submit', function(e) {
                    const recipientType = document.getElementById('recipient_type').value;
                    
                    if (recipientType === 'all') {
                        if (!confirm('Tem certeza que deseja enviar para TODOS os assinantes? Esta ação não pode ser desfeita.')) {
                            e.preventDefault();
                        }
                    }
                });
            }
        });
    </script>
</body>
</html>