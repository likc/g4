<?php
require_once '../includes/auth.php';

// Verificar se é admin
requireAdmin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();

$action = $_GET['action'] ?? 'list';
$customerId = $_GET['id'] ?? null;
$message = '';
$error = '';

// Filtros
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 25;
$offset = ($page - 1) * $limit;

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'update_status') {
        $customerId = $_POST['customer_id'] ?? null;
        $newStatus = $_POST['status'] ?? '';
        
        if ($customerId && in_array($newStatus, ['active', 'inactive', 'banned'])) {
            try {
                $db->update('users', ['status' => $newStatus], 'id = ? AND role = ?', [$customerId, 'customer']);
                $message = 'Status do cliente atualizado com sucesso!';
            } catch (Exception $e) {
                $error = 'Erro ao atualizar status: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'add_note') {
        $customerId = $_POST['customer_id'] ?? null;
        $note = trim($_POST['note'] ?? '');
        
        if ($customerId && $note) {
            try {
                // Verificar se a tabela customer_notes existe, senão criar
                $db->query("CREATE TABLE IF NOT EXISTS customer_notes (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    customer_id INT NOT NULL,
                    admin_id INT NOT NULL,
                    note TEXT NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE,
                    FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE
                )");
                
                $db->insert('customer_notes', [
                    'customer_id' => $customerId,
                    'admin_id' => $user['id'],
                    'note' => $note
                ]);
                
                $message = 'Nota adicionada com sucesso!';
            } catch (Exception $e) {
                $error = 'Erro ao adicionar nota: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'export') {
        // Exportar clientes
        $customers = $db->fetchAll("
            SELECT u.id, u.name, u.email, u.phone, u.status, u.created_at, u.last_login,
                   COUNT(o.id) as total_orders,
                   COALESCE(SUM(o.total_amount), 0) as total_spent
            FROM users u
            LEFT JOIN orders o ON u.id = o.user_id
            WHERE u.role = 'customer'
            GROUP BY u.id
            ORDER BY u.created_at DESC
        ");
        
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="clientes_' . date('Y-m-d') . '.csv"');
        
        $output = fopen('php://output', 'w');
        fputcsv($output, ['ID', 'Nome', 'Email', 'Telefone', 'Status', 'Data Cadastro', 'Último Login', 'Total Pedidos', 'Total Gasto']);
        
        foreach ($customers as $customer) {
            fputcsv($output, [
                $customer['id'],
                $customer['name'],
                $customer['email'],
                $customer['phone'],
                $customer['status'],
                date('d/m/Y H:i', strtotime($customer['created_at'])),
                $customer['last_login'] ? date('d/m/Y H:i', strtotime($customer['last_login'])) : 'Nunca',
                $customer['total_orders'],
                '¥' . number_format($customer['total_spent'], 0)
            ]);
        }
        
        fclose($output);
        exit;
    }
}

// Buscar dados para exibição
if ($action === 'list') {
    $sql = "SELECT u.id, u.name, u.email, u.phone, u.status, u.created_at, u.last_login,
                   COUNT(o.id) as total_orders,
                   COALESCE(SUM(o.total_amount), 0) as total_spent
            FROM users u
            LEFT JOIN orders o ON u.id = o.user_id
            WHERE u.role = 'customer'";
    
    $params = [];
    
    if ($search) {
        $sql .= " AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
        $searchParam = "%{$search}%";
        $params[] = $searchParam;
        $params[] = $searchParam;
        $params[] = $searchParam;
    }
    
    if ($status) {
        $sql .= " AND u.status = ?";
        $params[] = $status;
    }
    
    if ($dateFrom) {
        $sql .= " AND DATE(u.created_at) >= ?";
        $params[] = $dateFrom;
    }
    
    if ($dateTo) {
        $sql .= " AND DATE(u.created_at) <= ?";
        $params[] = $dateTo;
    }
    
    $sql .= " GROUP BY u.id ORDER BY u.created_at DESC LIMIT {$limit} OFFSET {$offset}";
    
    $customers = $db->fetchAll($sql, $params);
    
    // Contar total para paginação
    $countSql = "SELECT COUNT(DISTINCT u.id) as total FROM users u WHERE u.role = 'customer'";
    $countParams = [];
    
    if ($search) {
        $countSql .= " AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
        $searchParam = "%{$search}%";
        $countParams[] = $searchParam;
        $countParams[] = $searchParam;
        $countParams[] = $searchParam;
    }
    
    if ($status) {
        $countSql .= " AND u.status = ?";
        $countParams[] = $status;
    }
    
    if ($dateFrom) {
        $countSql .= " AND DATE(u.created_at) >= ?";
        $countParams[] = $dateFrom;
    }
    
    if ($dateTo) {
        $countSql .= " AND DATE(u.created_at) <= ?";
        $countParams[] = $dateTo;
    }
    
    $totalCount = $db->fetch($countSql, $countParams)['total'];
    $totalPages = ceil($totalCount / $limit);
    
} elseif ($action === 'view' && $customerId) {
    // Buscar dados do cliente
    $customer = $db->fetch("
        SELECT u.*, 
               COUNT(o.id) as total_orders,
               COALESCE(SUM(o.total_amount), 0) as total_spent,
               MAX(o.created_at) as last_order_date
        FROM users u
        LEFT JOIN orders o ON u.id = o.user_id
        WHERE u.id = ? AND u.role = 'customer'
        GROUP BY u.id
    ", [$customerId]);
    
    if (!$customer) {
        $error = 'Cliente não encontrado.';
        $action = 'list';
    } else {
        // Buscar pedidos do cliente
        $orders = $db->fetchAll("
            SELECT o.*, 
                   COUNT(oi.id) as total_items
            FROM orders o
            LEFT JOIN order_items oi ON o.id = oi.order_id
            WHERE o.user_id = ?
            GROUP BY o.id
            ORDER BY o.created_at DESC
            LIMIT 10
        ", [$customerId]);
        
        // Buscar endereços do cliente
        $addresses = $db->fetchAll("SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, created_at DESC", [$customerId]);
        
        // Buscar notas do cliente
        $notes = $db->fetchAll("
            SELECT cn.*, au.name as admin_name
            FROM customer_notes cn
            JOIN users au ON cn.admin_id = au.id
            WHERE cn.customer_id = ?
            ORDER BY cn.created_at DESC
        ", [$customerId]);
    }
}

// Estatísticas gerais
$stats = [
    'total_customers' => $db->fetch("SELECT COUNT(*) as count FROM users WHERE role = 'customer'")['count'],
    'active_customers' => $db->fetch("SELECT COUNT(*) as count FROM users WHERE role = 'customer' AND status = 'active'")['count'],
    'new_this_month' => $db->fetch("SELECT COUNT(*) as count FROM users WHERE role = 'customer' AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())")['count'],
    'customers_with_orders' => $db->fetch("SELECT COUNT(DISTINCT user_id) as count FROM orders")['count']
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão de Clientes - Gourmeria.jp</title>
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
        
        .top-actions {
            display: flex;
            gap: 1rem;
        }
        
        .top-actions a, .top-actions button {
            background: #d4af37;
            color: white;
            padding: 0.75rem 1.5rem;
            text-decoration: none;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: background 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .top-actions a:hover, .top-actions button:hover {
            background: #b8941f;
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
        
        /* Filters */
        .filters-section {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }
        
        .filters-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        .filter-group {
            display: flex;
            flex-direction: column;
        }
        
        label {
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: #2c1810;
        }
        
        input, select {
            padding: 0.75rem;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }
        
        input:focus, select:focus {
            outline: none;
            border-color: #d4af37;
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
        
        /* Table */
        .table-container {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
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
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-inactive {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-banned {
            background: #f8d7da;
            color: #721c24;
        }
        
        /* Actions */
        .actions {
            display: flex;
            gap: 0.5rem;
        }
        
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
        }
        
        .action-view {
            background: #17a2b8;
        }
        
        .action-view:hover {
            background: #138496;
        }
        
        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 0.5rem;
            margin-top: 2rem;
        }
        
        .pagination a, .pagination span {
            padding: 0.5rem 0.75rem;
            text-decoration: none;
            border-radius: 6px;
            transition: background 0.3s;
        }
        
        .pagination a {
            background: white;
            color: #d4af37;
            border: 1px solid #d4af37;
        }
        
        .pagination a:hover {
            background: #d4af37;
            color: white;
        }
        
        .pagination .current {
            background: #d4af37;
            color: white;
        }
        
        /* Customer Detail */
        .customer-detail {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
        }
        
        .detail-section {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .section-title {
            font-size: 1.25rem;
            color: #2c1810;
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #e9ecef;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .admin-layout {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                display: none;
            }
            
            .filters-row {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .customer-detail {
                grid-template-columns: 1fr;
            }
            
            .top-bar {
                flex-direction: column;
                gap: 1rem;
                align-items: flex-start;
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
                    <li><a href="/admin/customers.php" class="active"><i class="fas fa-users"></i> Clientes</a></li>
                    <li><a href="/admin/coupons.php"><i class="fas fa-ticket-alt"></i> Cupons</a></li>
                    <li><a href="/admin/newsletter.php"><i class="fas fa-envelope"></i> Newsletter</a></li>
                    <li><a href="/admin/settings.php"><i class="fas fa-cog"></i> Configurações</a></li>
                </ul>
            </nav>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <div class="top-bar">
                <h1 class="page-title">
                    <i class="fas fa-users"></i> 
                    <?php
                    switch ($action) {
                        case 'view': echo 'Detalhes do Cliente'; break;
                        default: echo 'Gestão de Clientes'; break;
                    }
                    ?>
                </h1>
                <div class="top-actions">
                    <?php if ($action === 'list'): ?>
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="action" value="export">
                            <button type="submit" class="btn btn-secondary">
                                <i class="fas fa-download"></i> Exportar CSV
                            </button>
                        </form>
                    <?php else: ?>
                        <a href="/admin/customers.php">
                            <i class="fas fa-arrow-left"></i> Voltar à Lista
                        </a>
                    <?php endif; ?>
                </div>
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

            <?php if ($action === 'list'): ?>
                <!-- Stats -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-number"><?= number_format($stats['total_customers']) ?></div>
                        <div class="stat-label">Total de Clientes</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?= number_format($stats['active_customers']) ?></div>
                        <div class="stat-label">Clientes Ativos</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?= number_format($stats['new_this_month']) ?></div>
                        <div class="stat-label">Novos este Mês</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?= number_format($stats['customers_with_orders']) ?></div>
                        <div class="stat-label">Com Pedidos</div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="filters-section">
                    <form method="GET">
                        <div class="filters-row">
                            <div class="filter-group">
                                <label for="search">Buscar Cliente</label>
                                <input type="text" id="search" name="search" 
                                       value="<?= htmlspecialchars($search) ?>" 
                                       placeholder="Nome, email ou telefone">
                            </div>
                            <div class="filter-group">
                                <label for="status">Status</label>
                                <select id="status" name="status">
                                    <option value="">Todos</option>
                                    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Ativo</option>
                                    <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inativo</option>
                                    <option value="banned" <?= $status === 'banned' ? 'selected' : '' ?>>Banido</option>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label for="date_from">Data Inicial</label>
                                <input type="date" id="date_from" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>">
                            </div>
                            <div class="filter-group">
                                <label for="date_to">Data Final</label>
                                <input type="date" id="date_to" name="date_to" value="<?= htmlspecialchars($dateTo) ?>">
                            </div>
                        </div>
                        <button type="submit" class="btn">
                            <i class="fas fa-search"></i> Filtrar
                        </button>
                        <a href="/admin/customers.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Limpar
                        </a>
                    </form>
                </div>

                <!-- Lista de Clientes -->
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Cliente</th>
                                <th>Email / Telefone</th>
                                <th>Status</th>
                                <th>Pedidos</th>
                                <th>Total Gasto</th>
                                <th>Cadastro</th>
                                <th>Último Login</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($customers)): ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; padding: 2rem; color: #666;">
                                        Nenhum cliente encontrado.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($customers as $customer): ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($customer['name']) ?></strong>
                                            <br><small>ID: <?= $customer['id'] ?></small>
                                        </td>
                                        <td>
                                            <?= htmlspecialchars($customer['email']) ?>
                                            <?php if ($customer['phone']): ?>
                                                <br><small><?= htmlspecialchars($customer['phone']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?= $customer['status'] ?>">
                                                <?= ucfirst($customer['status']) ?>
                                            </span>
                                        </td>
                                        <td><?= $customer['total_orders'] ?></td>
                                        <td>¥<?= number_format($customer['total_spent'], 0) ?></td>
                                        <td><?= date('d/m/Y', strtotime($customer['created_at'])) ?></td>
                                        <td>
                                            <?= $customer['last_login'] ? date('d/m/Y H:i', strtotime($customer['last_login'])) : 'Nunca' ?>
                                        </td>
                                        <td>
                                            <div class="actions">
                                                <a href="/admin/customers.php?action=view&id=<?= $customer['id'] ?>" 
                                                   class="action-btn action-view" title="Ver Detalhes">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>&date_from=<?= urlencode($dateFrom) ?>&date_to=<?= urlencode($dateTo) ?>">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        <?php endif; ?>
                        
                        <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                            <?php if ($i == $page): ?>
                                <span class="current"><?= $i ?></span>
                            <?php else: ?>
                                <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>&date_from=<?= urlencode($dateFrom) ?>&date_to=<?= urlencode($dateTo) ?>"><?= $i ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                        
                        <?php if ($page < $totalPages): ?>
                            <a href="?page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>&date_from=<?= urlencode($dateFrom) ?>&date_to=<?= urlencode($dateTo) ?>">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

            <?php elseif ($action === 'view' && $customer): ?>
                <!-- Detalhes do Cliente -->
                <div class="customer-detail">
                    <!-- Informações Básicas -->
                    <div class="detail-section">
                        <h3 class="section-title">Informações Básicas</h3>
                        <p><strong>Nome:</strong> <?= htmlspecialchars($customer['name']) ?></p>
                        <p><strong>Email:</strong> <?= htmlspecialchars($customer['email']) ?></p>
                        <p><strong>Telefone:</strong> <?= $customer['phone'] ? htmlspecialchars($customer['phone']) : 'Não informado' ?></p>
                        <p><strong>Status:</strong> 
                            <span class="status-badge status-<?= $customer['status'] ?>">
                                <?= ucfirst($customer['status']) ?>
                            </span>
                        </p>
                        <p><strong>Data de Cadastro:</strong> <?= date('d/m/Y H:i', strtotime($customer['created_at'])) ?></p>
                        <p><strong>Último Login:</strong> 
                            <?= $customer['last_login'] ? date('d/m/Y H:i', strtotime($customer['last_login'])) : 'Nunca' ?>
                        </p>
                        
                        <!-- Alterar Status -->
                        <form method="POST" style="margin-top: 1.5rem;">
                            <input type="hidden" name="action" value="update_status">
                            <input type="hidden" name="customer_id" value="<?= $customer['id'] ?>">
                            <label for="new_status">Alterar Status:</label>
                            <select name="status" id="new_status" onchange="this.form.submit()">
                                <option value="active" <?= $customer['status'] === 'active' ? 'selected' : '' ?>>Ativo</option>
                                <option value="inactive" <?= $customer['status'] === 'inactive' ? 'selected' : '' ?>>Inativo</option>
                                <option value="banned" <?= $customer['status'] === 'banned' ? 'selected' : '' ?>>Banido</option>
                            </select>
                        </form>
                    </div>
                    
                    <!-- Estatísticas de Compras -->
                    <div class="detail-section">
                        <h3 class="section-title">Estatísticas de Compras</h3>
                        <p><strong>Total de Pedidos:</strong> <?= $customer['total_orders'] ?></p>
                        <p><strong>Total Gasto:</strong> ¥<?= number_format($customer['total_spent'], 0) ?></p>
                        <p><strong>Último Pedido:</strong> 
                            <?= $customer['last_order_date'] ? date('d/m/Y', strtotime($customer['last_order_date'])) : 'Nunca' ?>
                        </p>
                        <p><strong>Ticket Médio:</strong> 
                            ¥<?= $customer['total_orders'] > 0 ? number_format($customer['total_spent'] / $customer['total_orders'], 0) : '0' ?>
                        </p>
                    </div>
                </div>
                
                <!-- Pedidos Recentes -->
                <?php if (!empty($orders)): ?>
                    <div class="detail-section" style="margin-top: 2rem;">
                        <h3 class="section-title">Pedidos Recentes</h3>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Pedido</th>
                                        <th>Data</th>
                                        <th>Itens</th>
                                        <th>Status</th>
                                        <th>Total</th>
                                        <th>Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($orders as $order): ?>
                                        <tr>
                                            <td>#<?= htmlspecialchars($order['order_number']) ?></td>
                                            <td><?= date('d/m/Y H:i', strtotime($order['created_at'])) ?></td>
                                            <td><?= $order['total_items'] ?> itens</td>
                                            <td>
                                                <span class="status-badge status-<?= $order['status'] ?>">
                                                    <?= ucfirst($order['status']) ?>
                                                </span>
                                            </td>
                                            <td>¥<?= number_format($order['total_amount'], 0) ?></td>
                                            <td>
                                                <a href="/admin/orders.php?action=view&id=<?= $order['id'] ?>" 
                                                   class="action-btn action-view" title="Ver Pedido">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
                
                <!-- Endereços -->
                <?php if (!empty($addresses)): ?>
                    <div class="detail-section" style="margin-top: 2rem;">
                        <h3 class="section-title">Endereços</h3>
                        <?php foreach ($addresses as $address): ?>
                            <div style="border: 1px solid #e9ecef; padding: 1rem; border-radius: 8px; margin-bottom: 1rem;">
                                <p><strong><?= htmlspecialchars($address['title']) ?></strong>
                                    <?= $address['is_default'] ? '<span class="status-badge status-active">Padrão</span>' : '' ?>
                                </p>
                                <p><?= htmlspecialchars($address['address_line']) ?></p>
                                <p><?= htmlspecialchars($address['city']) ?>, <?= htmlspecialchars($address['state']) ?> <?= htmlspecialchars($address['postal_code']) ?></p>
                                <p><?= htmlspecialchars($address['country']) ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                
                <!-- Notas Administrativas -->
                <div class="detail-section" style="margin-top: 2rem;">
                    <h3 class="section-title">Notas Administrativas</h3>
                    
                    <!-- Adicionar Nota -->
                    <form method="POST" style="margin-bottom: 1.5rem;">
                        <input type="hidden" name="action" value="add_note">
                        <input type="hidden" name="customer_id" value="<?= $customer['id'] ?>">
                        <textarea name="note" placeholder="Adicionar nova nota..." rows="3" style="width: 100%; margin-bottom: 0.5rem;" required></textarea>
                        <button type="submit" class="btn">
                            <i class="fas fa-plus"></i> Adicionar Nota
                        </button>
                    </form>
                    
                    <!-- Lista de Notas -->
                    <?php if (!empty($notes)): ?>
                        <?php foreach ($notes as $note): ?>
                            <div style="border-left: 3px solid #d4af37; padding: 1rem; background: #f8f9fa; margin-bottom: 1rem;">
                                <p><?= nl2br(htmlspecialchars($note['note'])) ?></p>
                                <small style="color: #666;">
                                    Por <?= htmlspecialchars($note['admin_name']) ?> em <?= date('d/m/Y H:i', strtotime($note['created_at'])) ?>
                                </small>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="color: #666;">Nenhuma nota adicionada ainda.</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </main>
    </div>
</body>
</html>