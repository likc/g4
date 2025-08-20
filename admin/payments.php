<?php
require_once '../includes/auth.php';

// Verificar se é admin
requireAdmin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();

$action = $_GET['action'] ?? 'overview';
$message = '';
$error = '';

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        switch ($_POST['action']) {
            case 'update_payment_settings':
                $settings = [
                    'skrill_email' => trim($_POST['skrill_email'] ?? ''),
                    'skrill_enabled' => isset($_POST['skrill_enabled']) ? 1 : 0,
                    'paypay_merchant_id' => trim($_POST['paypay_merchant_id'] ?? ''),
                    'paypay_enabled' => isset($_POST['paypay_enabled']) ? 1 : 0,
                    'bank_transfer_enabled' => isset($_POST['bank_transfer_enabled']) ? 1 : 0,
                    'bank_name' => trim($_POST['bank_name'] ?? ''),
                    'bank_account' => trim($_POST['bank_account'] ?? ''),
                    'bank_account_holder' => trim($_POST['bank_account_holder'] ?? ''),
                    'bank_swift' => trim($_POST['bank_swift'] ?? ''),
                    'bank_instructions' => trim($_POST['bank_instructions'] ?? ''),
                    'payment_timeout_hours' => intval($_POST['payment_timeout_hours'] ?? 24),
                    'auto_cancel_unpaid' => isset($_POST['auto_cancel_unpaid']) ? 1 : 0,
                    'require_payment_confirmation' => isset($_POST['require_payment_confirmation']) ? 1 : 0
                ];
                
                foreach ($settings as $key => $value) {
                    $existing = $db->fetch("SELECT id FROM site_settings WHERE setting_key = ?", [$key]);
                    if ($existing) {
                        $db->update('site_settings', ['setting_value' => $value], 'setting_key = ?', [$key]);
                    } else {
                        $db->insert('site_settings', ['setting_key' => $key, 'setting_value' => $value]);
                    }
                }
                
                $message = 'Configurações de pagamento atualizadas com sucesso!';
                break;
                
            case 'update_payment_status':
                $orderId = $_POST['order_id'] ?? null;
                $newStatus = $_POST['payment_status'] ?? '';
                $notes = trim($_POST['notes'] ?? '');
                
                if ($orderId && in_array($newStatus, ['pending', 'paid', 'failed', 'refunded'])) {
                    $db->update('orders', ['payment_status' => $newStatus], 'id = ?', [$orderId]);
                    
                    // Registrar log de pagamento
                    $db->insert('payment_logs', [
                        'order_id' => $orderId,
                        'status' => $newStatus,
                        'notes' => $notes,
                        'admin_id' => $user['id'],
                        'created_at' => date('Y-m-d H:i:s')
                    ]);
                    
                    $message = 'Status de pagamento atualizado com sucesso!';
                }
                break;
                
            case 'process_refund':
                $orderId = $_POST['order_id'] ?? null;
                $refundAmount = floatval($_POST['refund_amount'] ?? 0);
                $reason = trim($_POST['refund_reason'] ?? '');
                
                if ($orderId && $refundAmount > 0) {
                    // Atualizar status do pedido
                    $db->update('orders', ['payment_status' => 'refunded'], 'id = ?', [$orderId]);
                    
                    // Registrar reembolso
                    $db->insert('refunds', [
                        'order_id' => $orderId,
                        'amount' => $refundAmount,
                        'reason' => $reason,
                        'status' => 'processed',
                        'admin_id' => $user['id'],
                        'created_at' => date('Y-m-d H:i:s')
                    ]);
                    
                    $message = 'Reembolso processado com sucesso!';
                }
                break;
                
            case 'bulk_payment_update':
                $updates = $_POST['payment_updates'] ?? [];
                $successCount = 0;
                
                foreach ($updates as $orderId => $status) {
                    if (in_array($status, ['pending', 'paid', 'failed', 'refunded'])) {
                        $db->update('orders', ['payment_status' => $status], 'id = ?', [$orderId]);
                        $successCount++;
                    }
                }
                
                $message = "Status de pagamento atualizado em lote! {$successCount} pedidos atualizados.";
                break;
        }
    } catch (Exception $e) {
        $error = 'Erro ao processar ação: ' . $e->getMessage();
    }
}

// Criar tabelas se não existirem
try {
    $db->query("CREATE TABLE IF NOT EXISTS payment_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_id INT NOT NULL,
        status ENUM('pending', 'paid', 'failed', 'refunded') NOT NULL,
        amount DECIMAL(10,2) NULL,
        payment_method VARCHAR(50) NULL,
        transaction_id VARCHAR(255) NULL,
        notes TEXT NULL,
        admin_id INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
        FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_order (order_id),
        INDEX idx_status (status)
    )");
    
    $db->query("CREATE TABLE IF NOT EXISTS refunds (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_id INT NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        reason TEXT NULL,
        status ENUM('pending', 'processed', 'failed') DEFAULT 'pending',
        admin_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
        FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_order (order_id),
        INDEX idx_status (status)
    )");
} catch (Exception $e) {
    // Tabelas já existem
}

// Buscar configurações atuais
$currentSettings = [];
$settings = $db->fetchAll("SELECT setting_key, setting_value FROM site_settings");
foreach ($settings as $setting) {
    $currentSettings[$setting['setting_key']] = $setting['setting_value'];
}

// Definir valores padrão
$defaults = [
    'skrill_email' => '',
    'skrill_enabled' => '1',
    'paypay_merchant_id' => '',
    'paypay_enabled' => '1',
    'bank_transfer_enabled' => '1',
    'bank_name' => 'Correio Yuutyo (Japan Post Bank)',
    'bank_account' => '',
    'bank_account_holder' => '',
    'bank_swift' => '',
    'bank_instructions' => '',
    'payment_timeout_hours' => '24',
    'auto_cancel_unpaid' => '0',
    'require_payment_confirmation' => '1'
];

foreach ($defaults as $key => $default) {
    if (!isset($currentSettings[$key])) {
        $currentSettings[$key] = $default;
    }
}

// Buscar pedidos por status de pagamento
$paymentPendingOrders = $db->fetchAll("
    SELECT o.id, o.order_number, o.total_amount, o.payment_method, o.payment_status, o.created_at,
           u.name as customer_name, u.email as customer_email
    FROM orders o
    JOIN users u ON o.user_id = u.id
    WHERE o.payment_status = 'pending'
    ORDER BY o.created_at DESC
    LIMIT 25
");

$recentPayments = $db->fetchAll("
    SELECT o.id, o.order_number, o.total_amount, o.payment_method, o.payment_status, o.created_at,
           u.name as customer_name
    FROM orders o
    JOIN users u ON o.user_id = u.id
    WHERE o.payment_status IN ('paid', 'failed', 'refunded')
    ORDER BY o.created_at DESC
    LIMIT 25
");

// Estatísticas
$stats = [
    'pending_payments' => $db->fetch("SELECT COUNT(*) as count FROM orders WHERE payment_status = 'pending'")['count'],
    'paid_orders' => $db->fetch("SELECT COUNT(*) as count FROM orders WHERE payment_status = 'paid'")['count'],
    'failed_payments' => $db->fetch("SELECT COUNT(*) as count FROM orders WHERE payment_status = 'failed'")['count'],
    'total_revenue' => $db->fetch("SELECT COALESCE(SUM(total_amount), 0) as total FROM orders WHERE payment_status = 'paid'")['total'],
    'today_revenue' => $db->fetch("SELECT COALESCE(SUM(total_amount), 0) as total FROM orders WHERE payment_status = 'paid' AND DATE(created_at) = CURDATE()")['total'],
    'month_revenue' => $db->fetch("SELECT COALESCE(SUM(total_amount), 0) as total FROM orders WHERE payment_status = 'paid' AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())")['total']
];

// Buscar métodos de pagamento mais usados
$paymentMethods = $db->fetchAll("
    SELECT payment_method, COUNT(*) as count, SUM(total_amount) as total_amount
    FROM orders 
    WHERE payment_status = 'paid' 
    GROUP BY payment_method 
    ORDER BY count DESC
");
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão de Pagamentos - Gourmeria.jp</title>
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
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: #d4af37;
            margin-bottom: 0.5rem;
        }
        
        .stat-label {
            color: #666;
            font-size: 0.9rem;
        }
        
        .stat-card.warning .stat-number {
            color: #f0ad4e;
        }
        
        .stat-card.success .stat-number {
            color: #28a745;
        }
        
        .stat-card.danger .stat-number {
            color: #dc3545;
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
        
        /* Forms */
        .form-section {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
        }
        
        .form-group.full-width {
            grid-column: 1 / -1;
        }
        
        label {
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: #2c1810;
        }
        
        input, select, textarea {
            padding: 0.75rem;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }
        
        input:focus, select:focus, textarea:focus {
            outline: none;
            border-color: #d4af37;
        }
        
        textarea {
            resize: vertical;
            min-height: 100px;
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
        
        /* Table */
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
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        /* Status badges */
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 500;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-paid {
            background: #d4edda;
            color: #155724;
        }
        
        .status-failed {
            background: #f8d7da;
            color: #721c24;
        }
        
        .status-refunded {
            background: #e2e3e5;
            color: #6c757d;
        }
        
        /* Payment method badges */
        .payment-method {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 500;
            background: #e9ecef;
            color: #495057;
        }
        
        .payment-skrill {
            background: #6b46c1;
            color: white;
        }
        
        .payment-paypay {
            background: #ff6b6b;
            color: white;
        }
        
        .payment-bank {
            background: #4ecdc4;
            color: white;
        }
        
        /* Checkbox styling */
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin: 0.5rem 0;
        }
        
        .checkbox-group input[type="checkbox"] {
            width: auto;
            margin: 0;
        }
        
        /* Charts placeholder */
        .chart-container {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
            text-align: center;
            color: #666;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .admin-layout {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                display: none;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .nav-tabs {
                flex-direction: column;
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
                    <li><a href="/admin/payments.php" class="active"><i class="fas fa-credit-card"></i> Pagamentos</a></li>
                    <li><a href="/admin/newsletter.php"><i class="fas fa-envelope"></i> Newsletter</a></li>
                    <li><a href="/admin/settings.php"><i class="fas fa-cog"></i> Configurações</a></li>
                </ul>
            </nav>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <div class="top-bar">
                <h1 class="page-title">
                    <i class="fas fa-credit-card"></i> Gestão de Pagamentos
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
                <div class="stat-card warning">
                    <div class="stat-number"><?= number_format($stats['pending_payments']) ?></div>
                    <div class="stat-label">Pagamentos Pendentes</div>
                </div>
                <div class="stat-card success">
                    <div class="stat-number"><?= number_format($stats['paid_orders']) ?></div>
                    <div class="stat-label">Pagamentos Aprovados</div>
                </div>
                <div class="stat-card danger">
                    <div class="stat-number"><?= number_format($stats['failed_payments']) ?></div>
                    <div class="stat-label">Pagamentos Falhados</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number">¥<?= number_format($stats['total_revenue'], 0) ?></div>
                    <div class="stat-label">Receita Total</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number">¥<?= number_format($stats['today_revenue'], 0) ?></div>
                    <div class="stat-label">Receita Hoje</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number">¥<?= number_format($stats['month_revenue'], 0) ?></div>
                    <div class="stat-label">Receita este Mês</div>
                </div>
            </div>

            <!-- Navigation Tabs -->
            <div class="nav-tabs">
                <a href="?action=overview" class="nav-tab <?= $action === 'overview' ? 'active' : '' ?>">
                    <i class="fas fa-chart-pie"></i> Visão Geral
                </a>
                <a href="?action=pending" class="nav-tab <?= $action === 'pending' ? 'active' : '' ?>">
                    <i class="fas fa-clock"></i> Pendentes
                </a>
                <a href="?action=transactions" class="nav-tab <?= $action === 'transactions' ? 'active' : '' ?>">
                    <i class="fas fa-list"></i> Transações
                </a>
                <a href="?action=settings" class="nav-tab <?= $action === 'settings' ? 'active' : '' ?>">
                    <i class="fas fa-cog"></i> Configurações
                </a>
            </div>

            <!-- Tab Content -->
            <div class="tab-content">
                <!-- Overview Tab -->
                <div class="tab-pane <?= $action === 'overview' ? 'active' : '' ?>">
                    <h3 style="margin-bottom: 2rem; color: #2c1810;">
                        <i class="fas fa-chart-pie"></i> Visão Geral dos Pagamentos
                    </h3>
                    
                    <!-- Payment Methods Chart -->
                    <div class="chart-container">
                        <h4 style="margin-bottom: 1rem;">Métodos de Pagamento Mais Usados</h4>
                        <?php if (!empty($paymentMethods)): ?>
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Método</th>
                                            <th>Quantidade</th>
                                            <th>Valor Total</th>
                                            <th>Percentual</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $totalTransactions = array_sum(array_column($paymentMethods, 'count'));
                                        foreach ($paymentMethods as $method):
                                            $percentage = $totalTransactions > 0 ? ($method['count'] / $totalTransactions) * 100 : 0;
                                        ?>
                                            <tr>
                                                <td>
                                                    <span class="payment-method payment-<?= strtolower($method['payment_method']) ?>">
                                                        <?= ucfirst($method['payment_method']) ?>
                                                    </span>
                                                </td>
                                                <td><?= number_format($method['count']) ?></td>
                                                <td>¥<?= number_format($method['total_amount'], 0) ?></td>
                                                <td><?= number_format($percentage, 1) ?>%</td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p style="color: #666;">Nenhuma transação encontrada.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Pending Payments Tab -->
                <div class="tab-pane <?= $action === 'pending' ? 'active' : '' ?>">
                    <h3 style="margin-bottom: 2rem; color: #2c1810;">
                        <i class="fas fa-clock"></i> Pagamentos Pendentes
                    </h3>
                    
                    <?php if (!empty($paymentPendingOrders)): ?>
                        <form method="POST" class="form-section">
                            <input type="hidden" name="action" value="bulk_payment_update">
                            
                            <div style="margin-bottom: 1rem;">
                                <button type="submit" class="btn">
                                    <i class="fas fa-save"></i> Atualizar Status em Lote
                                </button>
                            </div>
                            
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Pedido</th>
                                            <th>Cliente</th>
                                            <th>Valor</th>
                                            <th>Método</th>
                                            <th>Data</th>
                                            <th>Status</th>
                                            <th>Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($paymentPendingOrders as $order): ?>
                                            <tr>
                                                <td>
                                                    <strong>#<?= htmlspecialchars($order['order_number']) ?></strong>
                                                </td>
                                                <td>
                                                    <?= htmlspecialchars($order['customer_name']) ?><br>
                                                    <small><?= htmlspecialchars($order['customer_email']) ?></small>
                                                </td>
                                                <td>¥<?= number_format($order['total_amount'], 0) ?></td>
                                                <td>
                                                    <span class="payment-method payment-<?= strtolower($order['payment_method']) ?>">
                                                        <?= ucfirst($order['payment_method']) ?>
                                                    </span>
                                                </td>
                                                <td><?= date('d/m/Y H:i', strtotime($order['created_at'])) ?></td>
                                                <td>
                                                    <select name="payment_updates[<?= $order['id'] ?>]" style="padding: 0.25rem;">
                                                        <option value="pending" <?= $order['payment_status'] === 'pending' ? 'selected' : '' ?>>Pendente</option>
                                                        <option value="paid">Pago</option>
                                                        <option value="failed">Falhado</option>
                                                        <option value="refunded">Reembolsado</option>
                                                    </select>
                                                </td>
                                                <td>
                                                    <button onclick="showPaymentDetails(<?= $order['id'] ?>)" class="btn btn-secondary" style="padding: 0.25rem 0.5rem; margin: 0;">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <button onclick="processRefund(<?= $order['id'] ?>, <?= $order['total_amount'] ?>)" class="btn btn-danger" style="padding: 0.25rem 0.5rem; margin: 0;">
                                                        <i class="fas fa-undo"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </form>
                    <?php else: ?>
                        <div style="text-align: center; padding: 2rem; color: #666; background: white; border-radius: 12px;">
                            Não há pagamentos pendentes no momento.
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Transactions Tab -->
                <div class="tab-pane <?= $action === 'transactions' ? 'active' : '' ?>">
                    <h3 style="margin-bottom: 2rem; color: #2c1810;">
                        <i class="fas fa-list"></i> Transações Recentes
                    </h3>
                    
                    <?php if (!empty($recentPayments)): ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Pedido</th>
                                        <th>Cliente</th>
                                        <th>Valor</th>
                                        <th>Método</th>
                                        <th>Status</th>
                                        <th>Data</th>
                                        <th>Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentPayments as $payment): ?>
                                        <tr>
                                            <td>
                                                <strong>#<?= htmlspecialchars($payment['order_number']) ?></strong>
                                            </td>
                                            <td><?= htmlspecialchars($payment['customer_name']) ?></td>
                                            <td>¥<?= number_format($payment['total_amount'], 0) ?></td>
                                            <td>
                                                <span class="payment-method payment-<?= strtolower($payment['payment_method']) ?>">
                                                    <?= ucfirst($payment['payment_method']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="status-badge status-<?= $payment['payment_status'] ?>">
                                                    <?= ucfirst($payment['payment_status']) ?>
                                                </span>
                                            </td>
                                            <td><?= date('d/m/Y H:i', strtotime($payment['created_at'])) ?></td>
                                            <td>
                                                <button onclick="showPaymentDetails(<?= $payment['id'] ?>)" class="btn btn-secondary" style="padding: 0.25rem 0.5rem; margin: 0;">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div style="text-align: center; padding: 2rem; color: #666; background: white; border-radius: 12px;">
                            Nenhuma transação encontrada.
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Settings Tab -->
                <div class="tab-pane <?= $action === 'settings' ? 'active' : '' ?>">
                    <form method="POST" class="form-section">
                        <input type="hidden" name="action" value="update_payment_settings">
                        
                        <h3 style="margin-bottom: 1.5rem; color: #2c1810;">
                            <i class="fas fa-cog"></i> Configurações de Pagamento
                        </h3>
                        
                        <!-- Skrill Settings -->
                        <h4 style="margin: 2rem 0 1rem; color: #2c1810;">Skrill</h4>
                        
                        <div class="checkbox-group">
                            <input type="checkbox" id="skrill_enabled" name="skrill_enabled" 
                                   <?= $currentSettings['skrill_enabled'] ? 'checked' : '' ?>>
                            <label for="skrill_enabled">Habilitar Skrill</label>
                        </div>
                        
                        <div class="form-group">
                            <label for="skrill_email">Email da Conta Skrill</label>
                            <input type="email" id="skrill_email" name="skrill_email" 
                                   value="<?= htmlspecialchars($currentSettings['skrill_email']) ?>" 
                                   placeholder="seu-email@skrill.com">
                        </div>
                        
                        <!-- PayPay Settings -->
                        <h4 style="margin: 2rem 0 1rem; color: #2c1810;">PayPay</h4>
                        
                        <div class="checkbox-group">
                            <input type="checkbox" id="paypay_enabled" name="paypay_enabled" 
                                   <?= $currentSettings['paypay_enabled'] ? 'checked' : '' ?>>
                            <label for="paypay_enabled">Habilitar PayPay</label>
                        </div>
                        
                        <div class="form-group">
                            <label for="paypay_merchant_id">ID do Comerciante PayPay</label>
                            <input type="text" id="paypay_merchant_id" name="paypay_merchant_id" 
                                   value="<?= htmlspecialchars($currentSettings['paypay_merchant_id']) ?>" 
                                   placeholder="Seu Merchant ID">
                        </div>
                        
                        <!-- Bank Transfer Settings -->
                        <h4 style="margin: 2rem 0 1rem; color: #2c1810;">Transferência Bancária</h4>
                        
                        <div class="checkbox-group">
                            <input type="checkbox" id="bank_transfer_enabled" name="bank_transfer_enabled" 
                                   <?= $currentSettings['bank_transfer_enabled'] ? 'checked' : '' ?>>
                            <label for="bank_transfer_enabled">Habilitar Transferência Bancária</label>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="bank_name">Nome do Banco</label>
                                <input type="text" id="bank_name" name="bank_name" 
                                       value="<?= htmlspecialchars($currentSettings['bank_name']) ?>" 
                                       placeholder="Correio Yuutyo (Japan Post Bank)">
                            </div>
                            <div class="form-group">
                                <label for="bank_account_holder">Titular da Conta</label>
                                <input type="text" id="bank_account_holder" name="bank_account_holder" 
                                       value="<?= htmlspecialchars($currentSettings['bank_account_holder']) ?>" 
                                       placeholder="Nome do titular">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="bank_account">Número da Conta</label>
                                <input type="text" id="bank_account" name="bank_account" 
                                       value="<?= htmlspecialchars($currentSettings['bank_account']) ?>" 
                                       placeholder="Número da conta bancária">
                            </div>
                            <div class="form-group">
                                <label for="bank_swift">Código SWIFT</label>
                                <input type="text" id="bank_swift" name="bank_swift" 
                                       value="<?= htmlspecialchars($currentSettings['bank_swift']) ?>" 
                                       placeholder="Código SWIFT/BIC">
                            </div>
                        </div>
                        
                        <div class="form-group full-width">
                            <label for="bank_instructions">Instruções para Transferência</label>
                            <textarea id="bank_instructions" name="bank_instructions" rows="4"><?= htmlspecialchars($currentSettings['bank_instructions']) ?></textarea>
                        </div>
                        
                        <!-- General Settings -->
                        <h4 style="margin: 2rem 0 1rem; color: #2c1810;">Configurações Gerais</h4>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="payment_timeout_hours">Timeout de Pagamento (horas)</label>
                                <input type="number" id="payment_timeout_hours" name="payment_timeout_hours" 
                                       value="<?= htmlspecialchars($currentSettings['payment_timeout_hours']) ?>" 
                                       min="1" max="168">
                            </div>
                            <div class="form-group">
                                <div style="margin-top: 2rem;">
                                    <div class="checkbox-group">
                                        <input type="checkbox" id="auto_cancel_unpaid" name="auto_cancel_unpaid" 
                                               <?= $currentSettings['auto_cancel_unpaid'] ? 'checked' : '' ?>>
                                        <label for="auto_cancel_unpaid">Cancelar automaticamente pedidos não pagos</label>
                                    </div>
                                    
                                    <div class="checkbox-group">
                                        <input type="checkbox" id="require_payment_confirmation" name="require_payment_confirmation" 
                                               <?= $currentSettings['require_payment_confirmation'] ? 'checked' : '' ?>>
                                        <label for="require_payment_confirmation">Exigir confirmação manual de pagamentos</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div style="margin-top: 2rem;">
                            <button type="submit" class="btn">
                                <i class="fas fa-save"></i> Salvar Configurações
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>

    <!-- Payment Details Modal (placeholder) -->
    <div id="paymentModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000;">
        <div style="background: white; margin: 5% auto; padding: 2rem; border-radius: 12px; max-width: 600px;">
            <h3>Detalhes do Pagamento</h3>
            <div id="paymentDetails"></div>
            <div style="margin-top: 2rem;">
                <button onclick="closePaymentModal()" class="btn btn-secondary">Fechar</button>
            </div>
        </div>
    </div>

    <script>
        function showPaymentDetails(orderId) {
            // Implementar modal com detalhes do pagamento
            document.getElementById('paymentModal').style.display = 'block';
            document.getElementById('paymentDetails').innerHTML = `
                <p>Carregando detalhes do pedido #${orderId}...</p>
                <p>Esta funcionalidade será implementada com AJAX para buscar os detalhes completos do pagamento.</p>
            `;
        }
        
        function closePaymentModal() {
            document.getElementById('paymentModal').style.display = 'none';
        }
        
        function processRefund(orderId, amount) {
            const reason = prompt('Motivo do reembolso:');
            if (reason !== null) {
                const refundAmount = prompt(`Valor do reembolso (máximo ¥${amount.toLocaleString()}):`, amount);
                if (refundAmount !== null && parseFloat(refundAmount) > 0) {
                    // Criar form e enviar
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.style.display = 'none';
                    
                    form.innerHTML = `
                        <input name="action" value="process_refund">
                        <input name="order_id" value="${orderId}">
                        <input name="refund_amount" value="${refundAmount}">
                        <input name="refund_reason" value="${reason}">
                    `;
                    
                    document.body.appendChild(form);
                    form.submit();
                }
            }
        }
        
        // Close modal when clicking outside
        document.getElementById('paymentModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closePaymentModal();
            }
        });
    </script>
</body>
</html>