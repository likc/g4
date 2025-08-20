<?php
require_once '../includes/auth.php';
require_once '../includes/email.php';

// Verificar se é admin
requireAdmin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();
$emailSystem = getEmailSystem();

$action = $_GET['action'] ?? 'list';
$orderId = $_GET['id'] ?? null;
$message = '';
$error = '';

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'update_status' && $orderId) {
        $newStatus = $_POST['status'] ?? '';
        $trackingNumber = trim($_POST['tracking_number'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        
        if (!in_array($newStatus, ['pending', 'processing', 'paid', 'shipped', 'delivered', 'cancelled'])) {
            $error = 'Status inválido.';
        } else {
            try {
                $updateData = ['status' => $newStatus];
                
                if ($trackingNumber) {
                    $updateData['tracking_number'] = $trackingNumber;
                }
                
                if ($newStatus === 'shipped' && !$trackingNumber) {
                    $error = 'Código de rastreamento é obrigatório para pedidos enviados.';
                } else {
                    // Atualizar timestamps específicos
                    switch ($newStatus) {
                        case 'paid':
                            $updateData['paid_at'] = date('Y-m-d H:i:s');
                            break;
                        case 'shipped':
                            $updateData['shipped_at'] = date('Y-m-d H:i:s');
                            break;
                        case 'delivered':
                            $updateData['delivered_at'] = date('Y-m-d H:i:s');
                            break;
                    }
                    
                    if ($notes) {
                        $updateData['notes'] = $notes;
                    }
                    
                    $db->update('orders', $updateData, 'id = ?', [$orderId]);
                    
                    // Buscar dados do pedido para enviar email
                    $order = $db->fetch(
                        "SELECT order_number FROM orders WHERE id = ?",
                        [$orderId]
                    );
                    
                    if ($order) {
                        // Enviar email de atualização
                        $emailSystem->sendOrderStatusUpdate($order['order_number'], $newStatus, $trackingNumber);
                    }
                    
                    $message = 'Status do pedido atualizado com sucesso!';
                }
            } catch (Exception $e) {
                $error = 'Erro ao atualizar pedido: ' . $e->getMessage();
            }
        }
    }
    
    if ($action === 'bulk_action') {
        $selectedOrders = $_POST['selected_orders'] ?? [];
        $bulkAction = $_POST['bulk_action'] ?? '';
        
        if (!empty($selectedOrders) && $bulkAction) {
            $successCount = 0;
            
            foreach ($selectedOrders as $orderIdBulk) {
                try {
                    switch ($bulkAction) {
                        case 'mark_processing':
                            $db->update('orders', ['status' => 'processing'], 'id = ?', [$orderIdBulk]);
                            $successCount++;
                            break;
                        case 'mark_paid':
                            $db->update('orders', ['status' => 'paid', 'paid_at' => date('Y-m-d H:i:s')], 'id = ?', [$orderIdBulk]);
                            $successCount++;
                            break;
                        case 'export_labels':
                            // Implementar exportação de etiquetas se necessário
                            break;
                    }
                } catch (Exception $e) {
                    // Log do erro mas continue processando outros pedidos
                }
            }
            
            if ($successCount > 0) {
                $message = "{$successCount} pedido(s) atualizado(s) com sucesso!";
            }
        }
    }
}

// Buscar dados do pedido específico
$order = null;
$orderItems = [];
if (($action === 'view' || $action === 'edit') && $orderId) {
    $order = $db->fetch(
        "SELECT o.*, u.name as customer_name, u.email as customer_email, u.phone as customer_phone 
         FROM orders o 
         JOIN users u ON o.user_id = u.id 
         WHERE o.id = ?",
        [$orderId]
    );
    
    if (!$order) {
        $error = 'Pedido não encontrado.';
        $action = 'list';
    } else {
        $orderItems = $db->fetchAll(
            "SELECT oi.*, p.name as product_name, p.sku as product_sku
             FROM order_items oi 
             LEFT JOIN products p ON oi.product_id = p.id 
             WHERE oi.order_id = ?",
            [$orderId]
        );
    }
}

// Buscar lista de pedidos
$orders = [];
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$payment_status = $_GET['payment_status'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

if ($action === 'list') {
    $sql = "SELECT o.*, u.name as customer_name, u.email as customer_email 
            FROM orders o 
            JOIN users u ON o.user_id = u.id 
            WHERE 1=1";
    $params = [];
    
    if ($search) {
        $sql .= " AND (o.order_number LIKE ? OR u.name LIKE ? OR u.email LIKE ?)";
        $searchParam = "%{$search}%";
        $params[] = $searchParam;
        $params[] = $searchParam;
        $params[] = $searchParam;
    }
    
    if ($status) {
        $sql .= " AND o.status = ?";
        $params[] = $status;
    }
    
    if ($payment_status) {
        $sql .= " AND o.payment_status = ?";
        $params[] = $payment_status;
    }
    
    if ($date_from) {
        $sql .= " AND DATE(o.created_at) >= ?";
        $params[] = $date_from;
    }
    
    if ($date_to) {
        $sql .= " AND DATE(o.created_at) <= ?";
        $params[] = $date_to;
    }
    
    $sql .= " ORDER BY o.created_at DESC LIMIT {$limit} OFFSET {$offset}";
    
    $orders = $db->fetchAll($sql, $params);
    
    // Contar total para paginação
    $countSql = str_replace(["SELECT o.*, u.name as customer_name, u.email as customer_email", "ORDER BY o.created_at DESC LIMIT {$limit} OFFSET {$offset}"], ["SELECT COUNT(*) as total", ""], $sql);
    $totalOrders = $db->fetch($countSql, $params)['total'];
    $totalPages = ceil($totalOrders / $limit);
}

// Estatísticas
$stats = [];
if ($action === 'list') {
    $stats['total'] = $db->fetch("SELECT COUNT(*) as count FROM orders")['count'];
    $stats['pending'] = $db->fetch("SELECT COUNT(*) as count FROM orders WHERE status = 'pending'")['count'];
    $stats['processing'] = $db->fetch("SELECT COUNT(*) as count FROM orders WHERE status = 'processing'")['count'];
    $stats['shipped'] = $db->fetch("SELECT COUNT(*) as count FROM orders WHERE status = 'shipped'")['count'];
    $stats['today_revenue'] = $db->fetch("SELECT COALESCE(SUM(total_amount), 0) as revenue FROM orders WHERE DATE(created_at) = CURDATE() AND payment_status = 'paid'")['revenue'];
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão de Pedidos - Gourmeria.jp</title>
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
            width: 20px;
            margin-right: 0.5rem;
        }
        
        /* Main Content */
        .main-content {
            background: #f8f9fa;
            overflow-y: auto;
        }
        
        .top-bar {
            background: white;
            padding: 1rem 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .page-title {
            color: #2c1810;
            font-size: 1.5rem;
            font-weight: bold;
        }
        
        .top-actions {
            display: flex;
            gap: 1rem;
        }
        
        .top-actions a,
        .top-actions button {
            display: inline-block;
            padding: 0.8rem 1.5rem;
            background: #d4af37;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
            font-size: 1rem;
        }
        
        .top-actions a:hover,
        .top-actions button:hover {
            background: #b8941f;
            color: white;
            text-decoration: none;
        }
        
        .content-area {
            padding: 2rem;
        }
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            text-align: center;
            border-left: 4px solid #d4af37;
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: #2c1810;
            margin-bottom: 0.5rem;
        }
        
        .stat-label {
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Filters */
        .filters {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .filters-row {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr 1fr auto;
            gap: 1rem;
            align-items: end;
        }
        
        .form-group {
            margin-bottom: 0;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: #333;
            font-weight: 500;
            font-size: 0.9rem;
        }
        
        .form-group input,
        .form-group select {
            width: 100%;
            padding: 0.8rem;
            border: 2px solid #e1e1e1;
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s;
        }
        
        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }
        
        .btn {
            display: inline-block;
            padding: 0.8rem 1.5rem;
            background: #d4af37;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
        }
        
        .btn:hover {
            background: #b8941f;
            color: white;
            text-decoration: none;
        }
        
        .btn-secondary {
            background: #6c757d;
        }
        
        .btn-secondary:hover {
            background: #545b62;
        }
        
        .btn-danger {
            background: #e74c3c;
        }
        
        .btn-danger:hover {
            background: #c0392b;
        }
        
        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
        }
        
        /* Orders Table */
        .orders-table {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .bulk-actions {
            background: #f8f9fa;
            padding: 1rem;
            border-bottom: 1px solid #e1e1e1;
            display: flex;
            gap: 1rem;
            align-items: center;
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .table th,
        .table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .table th {
            background: #f8f9fa;
            color: #2c1810;
            font-weight: bold;
            font-size: 0.9rem;
        }
        
        .table tr:hover {
            background: #f8f9fa;
        }
        
        .status-badge {
            display: inline-block;
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-processing {
            background: #cce5ff;
            color: #004085;
        }
        
        .status-paid {
            background: #d4edda;
            color: #155724;
        }
        
        .status-shipped {
            background: #e2e3e5;
            color: #383d41;
        }
        
        .status-delivered {
            background: #d1ecf1;
            color: #0c5460;
        }
        
        .status-cancelled {
            background: #f8d7da;
            color: #721c24;
        }
        
        .order-number {
            font-family: 'Courier New', monospace;
            font-weight: bold;
            color: #d4af37;
        }
        
        .payment-method {
            font-size: 0.9rem;
            color: #666;
        }
        
        /* Order Details */
        .order-details {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .details-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }
        
        .detail-section {
            margin-bottom: 2rem;
            padding-bottom: 2rem;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .detail-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }
        
        .section-title {
            color: #2c1810;
            font-size: 1.3rem;
            font-weight: bold;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .detail-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
            padding: 0.5rem 0;
        }
        
        .detail-label {
            color: #666;
            font-weight: 500;
        }
        
        .detail-value {
            color: #2c1810;
            font-weight: bold;
        }
        
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 1rem;
        }
        
        .items-table th,
        .items-table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .items-table th {
            background: #f8f9fa;
            color: #2c1810;
            font-weight: bold;
        }
        
        .total-section {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
            margin-top: 1rem;
        }
        
        .total-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
        }
        
        .total-row.final {
            border-top: 2px solid #ddd;
            padding-top: 1rem;
            margin-top: 1rem;
            font-size: 1.2rem;
            font-weight: bold;
            color: #2c1810;
        }
        
        .status-update-form {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 2rem;
        }
        
        .status-timeline {
            position: relative;
            padding-left: 2rem;
        }
        
        .timeline-item {
            position: relative;
            margin-bottom: 1.5rem;
            padding-bottom: 1.5rem;
            border-bottom: 1px solid #e1e1e1;
        }
        
        .timeline-item:last-child {
            border-bottom: none;
        }
        
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -2rem;
            top: 0.5rem;
            width: 12px;
            height: 12px;
            background: #d4af37;
            border-radius: 50%;
            border: 3px solid white;
            box-shadow: 0 0 0 3px #d4af37;
        }
        
        .timeline-item.completed::before {
            background: #27ae60;
            box-shadow: 0 0 0 3px #27ae60;
        }
        
        .timeline-date {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 0.25rem;
        }
        
        .timeline-status {
            font-weight: bold;
            color: #2c1810;
        }
        
        .timeline-description {
            color: #666;
            font-size: 0.9rem;
            margin-top: 0.25rem;
        }
        
        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            gap: 0.5rem;
            margin-top: 2rem;
        }
        
        .pagination a,
        .pagination span {
            padding: 0.5rem 1rem;
            background: white;
            border: 1px solid #e1e1e1;
            border-radius: 8px;
            text-decoration: none;
            color: #333;
            transition: all 0.3s;
        }
        
        .pagination a:hover {
            background: #d4af37;
            color: white;
            border-color: #d4af37;
        }
        
        .pagination .current {
            background: #d4af37;
            color: white;
            border-color: #d4af37;
        }
        
        .alert {
            padding: 1rem 1.5rem;
            border-radius: 10px;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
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
        
        @media (max-width: 1024px) {
            .admin-layout {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                display: none;
            }
            
            .filters-row {
                grid-template-columns: 1fr;
            }
            
            .details-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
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
                    <li><a href="/admin/orders.php" class="active"><i class="fas fa-box"></i> Pedidos</a></li>
                    <li><a href="/admin/products.php"><i class="fas fa-shopping-bag"></i> Produtos</a></li>
                    <li><a href="/admin/categories.php"><i class="fas fa-tags"></i> Categorias</a></li>
                    <li><a href="/admin/customers.php"><i class="fas fa-users"></i> Clientes</a></li>
                    <li><a href="/admin/coupons.php"><i class="fas fa-ticket-alt"></i> Cupons</a></li>
                    <li><a href="/admin/settings.php"><i class="fas fa-cog"></i> Configurações</a></li>
                </ul>
            </nav>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <div class="top-bar">
                <h1 class="page-title">
                    <i class="fas fa-box"></i> 
                    <?php
                    switch ($action) {
                        case 'view': echo 'Detalhes do Pedido'; break;
                        case 'edit': echo 'Editar Pedido'; break;
                        default: echo 'Gestão de Pedidos'; break;
                    }
                    ?>
                </h1>
                <div class="top-actions">
                    <?php if ($action === 'list'): ?>
                        <button onclick="exportOrders()" class="btn btn-secondary">
                            <i class="fas fa-download"></i> Exportar
                        </button>
                        <button onclick="refreshOrders()" class="btn">
                            <i class="fas fa-sync-alt"></i> Atualizar
                        </button>
                    <?php else: ?>
                        <a href="/admin/orders.php">
                            <i class="fas fa-arrow-left"></i> Voltar à Lista
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="content-area">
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

                <?php if ($action === 'list'): ?>
                    <!-- Statistics -->
                    <div class="stats-grid">
                        <div class="stat-card">
                            <div class="stat-number"><?= $stats['total'] ?></div>
                            <div class="stat-label">Total de Pedidos</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?= $stats['pending'] ?></div>
                            <div class="stat-label">Pendentes</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?= $stats['processing'] ?></div>
                            <div class="stat-label">Em Processamento</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?= $stats['shipped'] ?></div>
                            <div class="stat-label">Enviados</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number">¥<?= number_format($stats['today_revenue'], 0) ?></div>
                            <div class="stat-label">Receita Hoje</div>
                        </div>
                    </div>

                    <!-- Filters -->
                    <div class="filters">
                        <form method="GET" action="">
                            <div class="filters-row">
                                <div class="form-group">
                                    <label for="search">Buscar</label>
                                    <input type="text" id="search" name="search" value="<?= htmlspecialchars($search) ?>" 
                                           placeholder="Número do pedido, cliente ou email">
                                </div>
                                <div class="form-group">
                                    <label for="status">Status</label>
                                    <select id="status" name="status">
                                        <option value="">Todos os status</option>
                                        <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pendente</option>
                                        <option value="processing" <?= $status === 'processing' ? 'selected' : '' ?>>Processando</option>
                                        <option value="paid" <?= $status === 'paid' ? 'selected' : '' ?>>Pago</option>
                                        <option value="shipped" <?= $status === 'shipped' ? 'selected' : '' ?>>Enviado</option>
                                        <option value="delivered" <?= $status === 'delivered' ? 'selected' : '' ?>>Entregue</option>
                                        <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>Cancelado</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="payment_status">Pagamento</label>
                                    <select id="payment_status" name="payment_status">
                                        <option value="">Todos</option>
                                        <option value="pending" <?= $payment_status === 'pending' ? 'selected' : '' ?>>Pendente</option>
                                        <option value="paid" <?= $payment_status === 'paid' ? 'selected' : '' ?>>Pago</option>
                                        <option value="failed" <?= $payment_status === 'failed' ? 'selected' : '' ?>>Falhou</option>
                                        <option value="refunded" <?= $payment_status === 'refunded' ? 'selected' : '' ?>>Reembolsado</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="date_from">Data Inicial</label>
                                    <input type="date" id="date_from" name="date_from" value="<?= htmlspecialchars($date_from) ?>">
                                </div>
                                <div class="form-group">
                                    <label for="date_to">Data Final</label>
                                    <input type="date" id="date_to" name="date_to" value="<?= htmlspecialchars($date_to) ?>">
                                </div>
                                <div>
                                    <button type="submit" class="btn">
                                        <i class="fas fa-search"></i> Filtrar
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>

                    <!-- Orders Table -->
                    <?php if (!empty($orders)): ?>
                        <div class="orders-table">
                            <form id="bulkActionsForm" method="POST" action="">
                                <input type="hidden" name="action" value="bulk_action">
                                
                                <div class="bulk-actions">
                                    <input type="checkbox" id="selectAll" onchange="toggleSelectAll()">
                                    <label for="selectAll">Selecionar Todos</label>
                                    
                                    <select name="bulk_action" id="bulkAction">
                                        <option value="">Ações em lote</option>
                                        <option value="mark_processing">Marcar como Processando</option>
                                        <option value="mark_paid">Marcar como Pago</option>
                                        <option value="export_labels">Exportar Etiquetas</option>
                                    </select>
                                    
                                    <button type="button" onclick="executeBulkAction()" class="btn btn-sm">
                                        <i class="fas fa-play"></i> Executar
                                    </button>
                                </div>
                                
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th width="50"></th>
                                            <th>Pedido</th>
                                            <th>Cliente</th>
                                            <th>Data</th>
                                            <th>Status</th>
                                            <th>Pagamento</th>
                                            <th>Total</th>
                                            <th>Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($orders as $ord): ?>
                                        <tr>
                                            <td>
                                                <input type="checkbox" name="selected_orders[]" value="<?= $ord['id'] ?>" 
                                                       class="order-checkbox">
                                            </td>
                                            <td>
                                                <div class="order-number">#<?= htmlspecialchars($ord['order_number']) ?></div>
                                                <div class="payment-method">
                                                    <?php
                                                    $paymentMethods = [
                                                        'skrill' => 'Skrill',
                                                        'paypay' => 'PayPay',
                                                        'bank_transfer' => 'Transferência'
                                                    ];
                                                    echo $paymentMethods[$ord['payment_method']] ?? $ord['payment_method'];
                                                    ?>
                                                </div>
                                            </td>
                                            <td>
                                                <div><?= htmlspecialchars($ord['customer_name']) ?></div>
                                                <small><?= htmlspecialchars($ord['customer_email']) ?></small>
                                            </td>
                                            <td>
                                                <div><?= date('d/m/Y', strtotime($ord['created_at'])) ?></div>
                                                <small><?= date('H:i', strtotime($ord['created_at'])) ?></small>
                                            </td>
                                            <td>
                                                <span class="status-badge status-<?= $ord['status'] ?>">
                                                    <?= ucfirst($ord['status']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="status-badge status-<?= $ord['payment_status'] ?>">
                                                    <?= ucfirst($ord['payment_status']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <strong>¥<?= number_format($ord['total_amount'], 0) ?></strong>
                                            </td>
                                            <td>
                                                <a href="/admin/orders.php?action=view&id=<?= $ord['id'] ?>" class="btn btn-sm">
                                                    <i class="fas fa-eye"></i> Ver
                                                </a>
                                                <a href="/admin/orders.php?action=edit&id=<?= $ord['id'] ?>" class="btn btn-secondary btn-sm">
                                                    <i class="fas fa-edit"></i> Editar
                                                </a>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </form>
                        </div>

                        <!-- Pagination -->
                        <?php if ($totalPages > 1): ?>
                            <div class="pagination">
                                <?php if ($page > 1): ?>
                                    <a href="?page=<?= $page - 1 ?>&<?= http_build_query($_GET) ?>">
                                        <i class="fas fa-chevron-left"></i> Anterior
                                    </a>
                                <?php endif; ?>
                                
                                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                    <?php if ($i == $page): ?>
                                        <span class="current"><?= $i ?></span>
                                    <?php else: ?>
                                        <a href="?page=<?= $i ?>&<?= http_build_query($_GET) ?>"><?= $i ?></a>
                                    <?php endif; ?>
                                <?php endfor; ?>
                                
                                <?php if ($page < $totalPages): ?>
                                    <a href="?page=<?= $page + 1 ?>&<?= http_build_query($_GET) ?>">
                                        Próxima <i class="fas fa-chevron-right"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div style="text-align: center; padding: 4rem; color: #666;">
                            <i class="fas fa-box" style="font-size: 3rem; margin-bottom: 1rem; color: #ddd;"></i>
                            <h3>Nenhum pedido encontrado</h3>
                            <p>Não há pedidos que correspondam aos filtros selecionados.</p>
                        </div>
                    <?php endif; ?>

                <?php elseif (($action === 'view' || $action === 'edit') && $order): ?>
                    <!-- Order Details -->
                    <div class="details-grid">
                        <div class="order-details">
                            <!-- Order Information -->
                            <div class="detail-section">
                                <h3 class="section-title">
                                    <i class="fas fa-info-circle"></i> Informações do Pedido
                                </h3>
                                <div class="detail-item">
                                    <span class="detail-label">Número do Pedido:</span>
                                    <span class="detail-value order-number">#<?= htmlspecialchars($order['order_number']) ?></span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Data do Pedido:</span>
                                    <span class="detail-value"><?= date('d/m/Y H:i', strtotime($order['created_at'])) ?></span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Status:</span>
                                    <span class="status-badge status-<?= $order['status'] ?>">
                                        <?= ucfirst($order['status']) ?>
                                    </span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Status do Pagamento:</span>
                                    <span class="status-badge status-<?= $order['payment_status'] ?>">
                                        <?= ucfirst($order['payment_status']) ?>
                                    </span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Método de Pagamento:</span>
                                    <span class="detail-value">
                                        <?php
                                        $paymentMethods = [
                                            'skrill' => 'Skrill',
                                            'paypay' => 'PayPay',
                                            'bank_transfer' => 'Transferência Bancária (Correio Yuutyo)'
                                        ];
                                        echo $paymentMethods[$order['payment_method']] ?? $order['payment_method'];
                                        ?>
                                    </span>
                                </div>
                                <?php if ($order['tracking_number']): ?>
                                <div class="detail-item">
                                    <span class="detail-label">Código de Rastreamento:</span>
                                    <span class="detail-value">
                                        <a href="https://track.kuronekoyamato.co.jp/?number=<?= urlencode($order['tracking_number']) ?>" 
                                           target="_blank" style="color: #d4af37;">
                                            <?= htmlspecialchars($order['tracking_number']) ?>
                                            <i class="fas fa-external-link-alt"></i>
                                        </a>
                                    </span>
                                </div>
                                <?php endif; ?>
                            </div>

                            <!-- Customer Information -->
                            <div class="detail-section">
                                <h3 class="section-title">
                                    <i class="fas fa-user"></i> Informações do Cliente
                                </h3>
                                <div class="detail-item">
                                    <span class="detail-label">Nome:</span>
                                    <span class="detail-value"><?= htmlspecialchars($order['customer_name']) ?></span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Email:</span>
                                    <span class="detail-value">
                                        <a href="mailto:<?= htmlspecialchars($order['customer_email']) ?>" style="color: #d4af37;">
                                            <?= htmlspecialchars($order['customer_email']) ?>
                                        </a>
                                    </span>
                                </div>
                                <?php if ($order['customer_phone']): ?>
                                <div class="detail-item">
                                    <span class="detail-label">Telefone:</span>
                                    <span class="detail-value"><?= htmlspecialchars($order['customer_phone']) ?></span>
                                </div>
                                <?php endif; ?>
                            </div>

                            <!-- Shipping Address -->
                            <?php if ($order['shipping_method'] === 'yamato' && $order['shipping_address']): ?>
                                <?php $shippingAddress = json_decode($order['shipping_address'], true); ?>
                                <div class="detail-section">
                                    <h3 class="section-title">
                                        <i class="fas fa-map-marker-alt"></i> Endereço de Entrega
                                    </h3>
                                    <div class="detail-value">
                                        <?= htmlspecialchars($shippingAddress['name']) ?><br>
                                        <?= htmlspecialchars($shippingAddress['address']) ?>, <?= htmlspecialchars($shippingAddress['number']) ?><br>
                                        <?php if ($shippingAddress['complement']): ?>
                                            <?= htmlspecialchars($shippingAddress['complement']) ?><br>
                                        <?php endif; ?>
                                        <?= htmlspecialchars($shippingAddress['neighborhood']) ?> - <?= htmlspecialchars($shippingAddress['city']) ?><br>
                                        <?= htmlspecialchars($shippingAddress['zip_code']) ?> - <?= htmlspecialchars($shippingAddress['state']) ?><br>
                                        <?= htmlspecialchars($shippingAddress['country']) ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- Order Items -->
                            <div class="detail-section">
                                <h3 class="section-title">
                                    <i class="fas fa-shopping-bag"></i> Itens do Pedido
                                </h3>
                                <table class="items-table">
                                    <thead>
                                        <tr>
                                            <th>Produto</th>
                                            <th>SKU</th>
                                            <th>Qtd</th>
                                            <th>Preço Unit.</th>
                                            <th>Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($orderItems as $item): ?>
                                        <tr>
                                            <td>
                                                <strong><?= htmlspecialchars($item['product_name']) ?></strong>
                                            </td>
                                            <td><?= htmlspecialchars($item['product_sku']) ?></td>
                                            <td><?= $item['quantity'] ?></td>
                                            <td>¥<?= number_format($item['price'], 0) ?></td>
                                            <td><strong>¥<?= number_format($item['total'], 0) ?></strong></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>

                                <div class="total-section">
                                    <div class="total-row">
                                        <span>Subtotal:</span>
                                        <span>¥<?= number_format($order['subtotal'], 0) ?></span>
                                    </div>
                                    <?php if ($order['discount_amount'] > 0): ?>
                                    <div class="total-row" style="color: #27ae60;">
                                        <span>Desconto <?= $order['coupon_code'] ? '(' . htmlspecialchars($order['coupon_code']) . ')' : '' ?>:</span>
                                        <span>-¥<?= number_format($order['discount_amount'], 0) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <div class="total-row">
                                        <span>Frete:</span>
                                        <span><?= $order['shipping_cost'] > 0 ? '¥' . number_format($order['shipping_cost'], 0) : 'Grátis' ?></span>
                                    </div>
                                    <div class="total-row final">
                                        <span>Total:</span>
                                        <span>¥<?= number_format($order['total_amount'], 0) ?></span>
                                    </div>
                                </div>
                            </div>

                            <?php if ($order['notes']): ?>
                            <div class="detail-section">
                                <h3 class="section-title">
                                    <i class="fas fa-sticky-note"></i> Observações
                                </h3>
                                <div class="detail-value"><?= nl2br(htmlspecialchars($order['notes'])) ?></div>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- Status Update Form -->
                        <div class="status-update-form">
                            <h3 class="section-title">
                                <i class="fas fa-edit"></i> Atualizar Status
                            </h3>
                            
                            <?php if ($action === 'edit'): ?>
                                <form method="POST" action="">
                                    <input type="hidden" name="action" value="update_status">
                                    
                                    <div class="form-group">
                                        <label for="status">Status do Pedido</label>
                                        <select id="status" name="status" required>
                                            <option value="pending" <?= $order['status'] === 'pending' ? 'selected' : '' ?>>Pendente</option>
                                            <option value="processing" <?= $order['status'] === 'processing' ? 'selected' : '' ?>>Processando</option>
                                            <option value="paid" <?= $order['status'] === 'paid' ? 'selected' : '' ?>>Pago</option>
                                            <option value="shipped" <?= $order['status'] === 'shipped' ? 'selected' : '' ?>>Enviado</option>
                                            <option value="delivered" <?= $order['status'] === 'delivered' ? 'selected' : '' ?>>Entregue</option>
                                            <option value="cancelled" <?= $order['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelado</option>
                                        </select>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="tracking_number">Código de Rastreamento</label>
                                        <input type="text" id="tracking_number" name="tracking_number" 
                                               value="<?= htmlspecialchars($order['tracking_number'] ?? '') ?>"
                                               placeholder="Ex: 1234-5678-9012">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="notes">Observações Adicionais</label>
                                        <textarea id="notes" name="notes" rows="3"><?= htmlspecialchars($order['notes'] ?? '') ?></textarea>
                                    </div>
                                    
                                    <button type="submit" class="btn">
                                        <i class="fas fa-save"></i> Atualizar Status
                                    </button>
                                </form>
                            <?php endif; ?>

                            <!-- Status Timeline -->
                            <div style="margin-top: 2rem;">
                                <h4 style="margin-bottom: 1rem;">Histórico do Pedido</h4>
                                <div class="status-timeline">
                                    <div class="timeline-item completed">
                                        <div class="timeline-date"><?= date('d/m/Y H:i', strtotime($order['created_at'])) ?></div>
                                        <div class="timeline-status">Pedido Criado</div>
                                        <div class="timeline-description">Pedido realizado pelo cliente</div>
                                    </div>
                                    
                                    <?php if ($order['paid_at']): ?>
                                    <div class="timeline-item completed">
                                        <div class="timeline-date"><?= date('d/m/Y H:i', strtotime($order['paid_at'])) ?></div>
                                        <div class="timeline-status">Pagamento Confirmado</div>
                                        <div class="timeline-description">Pagamento processado com sucesso</div>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($order['shipped_at']): ?>
                                    <div class="timeline-item completed">
                                        <div class="timeline-date"><?= date('d/m/Y H:i', strtotime($order['shipped_at'])) ?></div>
                                        <div class="timeline-status">Pedido Enviado</div>
                                        <div class="timeline-description">
                                            Pedido enviado via Yamato Kuroneko
                                            <?php if ($order['tracking_number']): ?>
                                                <br>Código: <?= htmlspecialchars($order['tracking_number']) ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($order['delivered_at']): ?>
                                    <div class="timeline-item completed">
                                        <div class="timeline-date"><?= date('d/m/Y H:i', strtotime($order['delivered_at'])) ?></div>
                                        <div class="timeline-status">Pedido Entregue</div>
                                        <div class="timeline-description">Pedido entregue ao cliente</div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script>
        function toggleSelectAll() {
            const selectAll = document.getElementById('selectAll');
            const checkboxes = document.querySelectorAll('.order-checkbox');
            
            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAll.checked;
            });
        }
        
        function executeBulkAction() {
            const form = document.getElementById('bulkActionsForm');
            const bulkAction = document.getElementById('bulkAction').value;
            const selectedOrders = document.querySelectorAll('.order-checkbox:checked');
            
            if (!bulkAction) {
                alert('Por favor, selecione uma ação.');
                return;
            }
            
            if (selectedOrders.length === 0) {
                alert('Por favor, selecione pelo menos um pedido.');
                return;
            }
            
            if (confirm(`Tem certeza que deseja executar esta ação em ${selectedOrders.length} pedido(s)?`)) {
                form.submit();
            }
        }
        
        function exportOrders() {
            // Implementar exportação se necessário
            alert('Funcionalidade de exportação em desenvolvimento');
        }
        
        function refreshOrders() {
            window.location.reload();
        }
        
        // Auto-refresh a cada 2 minutos na lista de pedidos
        if (window.location.pathname.includes('orders.php') && !window.location.search.includes('action=')) {
            setInterval(() => {
                const now = new Date();
                if (document.hasFocus() && now.getMinutes() % 2 === 0 && now.getSeconds() === 0) {
                    refreshOrders();
                }
            }, 1000);
        }
    </script>
</body>
</html>