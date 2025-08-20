<?php
require_once '../includes/auth.php';

// Verificar se é admin
requireAdmin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();

// Buscar estatísticas do dashboard
$stats = [];

// Estatísticas de vendas
$today = date('Y-m-d');
$thisMonth = date('Y-m');
$thisYear = date('Y');

// Vendas de hoje
$result = $db->fetch(
    "SELECT COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as revenue 
     FROM orders 
     WHERE DATE(created_at) = ? AND payment_status = 'paid'",
    [$today]
);
$stats['today'] = $result;

// Vendas do mês
$result = $db->fetch(
    "SELECT COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as revenue 
     FROM orders 
     WHERE DATE_FORMAT(created_at, '%Y-%m') = ? AND payment_status = 'paid'",
    [$thisMonth]
);
$stats['month'] = $result;

// Vendas do ano
$result = $db->fetch(
    "SELECT COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as revenue 
     FROM orders 
     WHERE YEAR(created_at) = ? AND payment_status = 'paid'",
    [$thisYear]
);
$stats['year'] = $result;

// Total de clientes
$result = $db->fetch("SELECT COUNT(*) as count FROM users WHERE role = 'customer'");
$stats['total_customers'] = $result['count'];

// Total de produtos
$result = $db->fetch("SELECT COUNT(*) as count FROM products WHERE status = 'active'");
$stats['total_products'] = $result['count'];

// Pedidos pendentes
$result = $db->fetch("SELECT COUNT(*) as count FROM orders WHERE status IN ('pending', 'processing')");
$stats['pending_orders'] = $result['count'];

// Produtos com estoque baixo
$result = $db->fetch("SELECT COUNT(*) as count FROM products WHERE manage_stock = 1 AND stock_quantity <= 5 AND status = 'active'");
$stats['low_stock'] = $result['count'];

// Pedidos recentes
$recentOrders = $db->fetchAll(
    "SELECT o.*, u.name as customer_name 
     FROM orders o 
     JOIN users u ON o.user_id = u.id 
     ORDER BY o.created_at DESC 
     LIMIT 10"
);

// Produtos mais vendidos
$topProducts = $db->fetchAll(
    "SELECT p.name, SUM(oi.quantity) as total_sold, SUM(oi.total) as revenue
     FROM order_items oi
     JOIN products p ON oi.product_id = p.id
     JOIN orders o ON oi.order_id = o.id
     WHERE o.payment_status = 'paid'
     GROUP BY oi.product_id
     ORDER BY total_sold DESC
     LIMIT 5"
);

// Gráfico de vendas dos últimos 7 dias
$salesChart = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-{$i} days"));
    $result = $db->fetch(
        "SELECT COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as revenue 
         FROM orders 
         WHERE DATE(created_at) = ? AND payment_status = 'paid'",
        [$date]
    );
    $salesChart[] = [
        'date' => date('d/m', strtotime($date)),
        'orders' => $result['orders'],
        'revenue' => $result['revenue']
    ];
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Administrativo - Gourmeria.jp</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"></script>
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
        
        .admin-subtitle {
            font-size: 0.9rem;
            opacity: 0.8;
        }
        
        .sidebar-nav {
            padding: 2rem 0;
        }
        
        .nav-section {
            margin-bottom: 2rem;
        }
        
        .nav-section-title {
            padding: 0 2rem;
            font-size: 0.8rem;
            text-transform: uppercase;
            color: #d4af37;
            font-weight: bold;
            margin-bottom: 1rem;
            letter-spacing: 1px;
        }
        
        .nav-menu {
            list-style: none;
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
        
        .badge {
            background: #e74c3c;
            color: white;
            padding: 0.2rem 0.5rem;
            border-radius: 10px;
            font-size: 0.7rem;
            margin-left: auto;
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
            align-items: center;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #d4af37, #b8941f);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
        }
        
        .content-area {
            padding: 2rem;
        }
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            border-left: 4px solid #d4af37;
            transition: all 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }
        
        .stat-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .stat-title {
            color: #666;
            font-size: 0.9rem;
            text-transform: uppercase;
            font-weight: 600;
        }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #d4af37, #b8941f);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            color: #2c1810;
            margin-bottom: 0.5rem;
        }
        
        .stat-change {
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }
        
        .stat-change.positive {
            color: #27ae60;
        }
        
        .stat-change.negative {
            color: #e74c3c;
        }
        
        /* Charts and Tables */
        .dashboard-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }
        
        .chart-card,
        .table-card {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .card-title {
            color: #2c1810;
            font-size: 1.3rem;
            font-weight: bold;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .chart-container {
            position: relative;
            height: 300px;
        }
        
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .data-table th,
        .data-table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .data-table th {
            background: #f8f9fa;
            color: #2c1810;
            font-weight: bold;
            font-size: 0.9rem;
        }
        
        .data-table tr:hover {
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
        
        .btn {
            display: inline-block;
            padding: 0.5rem 1rem;
            background: #d4af37;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-size: 0.9rem;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
        }
        
        .btn:hover {
            background: #b8941f;
            color: white;
            text-decoration: none;
        }
        
        .btn-sm {
            padding: 0.3rem 0.8rem;
            font-size: 0.8rem;
        }
        
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
        }
        
        .action-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            text-align: center;
            text-decoration: none;
            color: #333;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            transition: all 0.3s;
        }
        
        .action-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            color: #333;
            text-decoration: none;
        }
        
        .action-icon {
            font-size: 2rem;
            color: #d4af37;
            margin-bottom: 1rem;
        }
        
        .action-title {
            font-weight: bold;
            margin-bottom: 0.5rem;
        }
        
        .alert {
            padding: 1rem 1.5rem;
            border-radius: 10px;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .alert-warning {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        .alert-info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #b8daff;
        }
        
        @media (max-width: 1024px) {
            .admin-layout {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                display: none;
            }
            
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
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
                <div class="admin-subtitle">Painel Administrativo</div>
            </div>
            
            <nav class="sidebar-nav">
                <div class="nav-section">
                    <div class="nav-section-title">Principal</div>
                    <ul class="nav-menu">
                        <li><a href="/admin/dashboard.php" class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                        <li><a href="/admin/analytics.php"><i class="fas fa-chart-line"></i> Analytics</a></li>
                    </ul>
                </div>
                
                <div class="nav-section">
                    <div class="nav-section-title">Vendas</div>
                    <ul class="nav-menu">
                        <li>
                            <a href="/admin/orders.php">
                                <i class="fas fa-box"></i> Pedidos
                                <?php if ($stats['pending_orders'] > 0): ?>
                                    <span class="badge"><?= $stats['pending_orders'] ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li><a href="/admin/customers.php"><i class="fas fa-users"></i> Clientes</a></li>
                        <li><a href="/admin/coupons.php"><i class="fas fa-ticket-alt"></i> Cupons</a></li>
                    </ul>
                </div>
                
                <div class="nav-section">
                    <div class="nav-section-title">Catálogo</div>
                    <ul class="nav-menu">
                        <li>
                            <a href="/admin/products.php">
                                <i class="fas fa-shopping-bag"></i> Produtos
                                <?php if ($stats['low_stock'] > 0): ?>
                                    <span class="badge"><?= $stats['low_stock'] ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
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
                        <li><a href="/admin/email-settings.php"><i class="fas fa-mail-bulk"></i> Email (Mailgun)</a></li>
                        <li><a href="/admin/shipping.php"><i class="fas fa-truck"></i> Frete</a></li>
                        <li><a href="/admin/payments.php"><i class="fas fa-credit-card"></i> Pagamentos</a></li>
                    </ul>
                </div>
            </nav>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <div class="top-bar">
                <h1 class="page-title">Dashboard</h1>
                <div class="top-actions">
                    <a href="/" class="btn" target="_blank">
                        <i class="fas fa-eye"></i> Ver Site
                    </a>
                    <div class="user-info">
                        <div class="user-avatar">
                            <?= strtoupper(substr($user['name'], 0, 1)) ?>
                        </div>
                        <div>
                            <div style="font-weight: bold; font-size: 0.9rem;"><?= htmlspecialchars($user['name']) ?></div>
                            <div style="font-size: 0.8rem; color: #666;">Administrador</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="content-area">
                <!-- Alerts -->
                <?php if ($stats['low_stock'] > 0): ?>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span><?= $stats['low_stock'] ?> produto(s) com estoque baixo. <a href="/admin/inventory.php">Verificar agora</a></span>
                    </div>
                <?php endif; ?>
                
                <?php if ($stats['pending_orders'] > 0): ?>
                    <div class="alert alert-info">
                        <i class="fas fa-clock"></i>
                        <span><?= $stats['pending_orders'] ?> pedido(s) pendente(s) precisam de atenção. <a href="/admin/orders.php">Ver pedidos</a></span>
                    </div>
                <?php endif; ?>

                <!-- Stats Cards -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-header">
                            <div class="stat-title">Vendas Hoje</div>
                            <div class="stat-icon">
                                <i class="fas fa-calendar-day"></i>
                            </div>
                        </div>
                        <div class="stat-number">¥<?= number_format($stats['today']['revenue'], 0) ?></div>
                        <div class="stat-change positive">
                            <i class="fas fa-arrow-up"></i>
                            <?= $stats['today']['orders'] ?> pedidos
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-header">
                            <div class="stat-title">Vendas do Mês</div>
                            <div class="stat-icon">
                                <i class="fas fa-calendar-alt"></i>
                            </div>
                        </div>
                        <div class="stat-number">¥<?= number_format($stats['month']['revenue'], 0) ?></div>
                        <div class="stat-change positive">
                            <i class="fas fa-arrow-up"></i>
                            <?= $stats['month']['orders'] ?> pedidos
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-header">
                            <div class="stat-title">Total de Clientes</div>
                            <div class="stat-icon">
                                <i class="fas fa-users"></i>
                            </div>
                        </div>
                        <div class="stat-number"><?= number_format($stats['total_customers']) ?></div>
                        <div class="stat-change positive">
                            <i class="fas fa-user-plus"></i>
                            Clientes ativos
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-header">
                            <div class="stat-title">Produtos Ativos</div>
                            <div class="stat-icon">
                                <i class="fas fa-shopping-bag"></i>
                            </div>
                        </div>
                        <div class="stat-number"><?= number_format($stats['total_products']) ?></div>
                        <div class="stat-change">
                            <i class="fas fa-box"></i>
                            No catálogo
                        </div>
                    </div>
                </div>

                <!-- Charts and Tables -->
                <div class="dashboard-grid">
                    <!-- Sales Chart -->
                    <div class="chart-card">
                        <h3 class="card-title">
                            <i class="fas fa-chart-line"></i> Vendas dos Últimos 7 Dias
                        </h3>
                        <div class="chart-container">
                            <canvas id="salesChart"></canvas>
                        </div>
                    </div>

                    <!-- Top Products -->
                    <div class="table-card">
                        <h3 class="card-title">
                            <i class="fas fa-star"></i> Produtos Mais Vendidos
                        </h3>
                        <?php if (!empty($topProducts)): ?>
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Produto</th>
                                        <th>Vendidos</th>
                                        <th>Receita</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($topProducts as $product): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($product['name']) ?></td>
                                        <td><?= $product['total_sold'] ?></td>
                                        <td>¥<?= number_format($product['revenue'], 0) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <p style="text-align: center; color: #666; padding: 2rem;">
                                Nenhuma venda registrada ainda.
                            </p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Recent Orders -->
                <div class="table-card">
                    <h3 class="card-title">
                        <i class="fas fa-clock"></i> Pedidos Recentes
                    </h3>
                    <?php if (!empty($recentOrders)): ?>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Pedido</th>
                                    <th>Cliente</th>
                                    <th>Data</th>
                                    <th>Status</th>
                                    <th>Total</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentOrders as $order): ?>
                                <tr>
                                    <td><strong>#<?= htmlspecialchars($order['order_number']) ?></strong></td>
                                    <td><?= htmlspecialchars($order['customer_name']) ?></td>
                                    <td><?= date('d/m/Y H:i', strtotime($order['created_at'])) ?></td>
                                    <td>
                                        <span class="status-badge status-<?= $order['status'] ?>">
                                            <?= ucfirst($order['status']) ?>
                                        </span>
                                    </td>
                                    <td><strong>¥<?= number_format($order['total_amount'], 0) ?></strong></td>
                                    <td>
                                        <a href="/admin/order-details.php?id=<?= $order['id'] ?>" class="btn btn-sm">
                                            <i class="fas fa-eye"></i> Ver
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p style="text-align: center; color: #666; padding: 2rem;">
                            Nenhum pedido encontrado.
                        </p>
                    <?php endif; ?>
                </div>

                <!-- Quick Actions -->
                <div class="quick-actions">
                    <a href="/admin/products.php?action=add" class="action-card">
                        <div class="action-icon">
                            <i class="fas fa-plus"></i>
                        </div>
                        <div class="action-title">Adicionar Produto</div>
                    </a>
                    
                    <a href="/admin/coupons.php?action=add" class="action-card">
                        <div class="action-icon">
                            <i class="fas fa-ticket-alt"></i>
                        </div>
                        <div class="action-title">Criar Cupom</div>
                    </a>
                    
                    <a href="/admin/newsletter.php?action=send" class="action-card">
                        <div class="action-icon">
                            <i class="fas fa-paper-plane"></i>
                        </div>
                        <div class="action-title">Enviar Newsletter</div>
                    </a>
                    
                    <a href="/admin/settings.php" class="action-card">
                        <div class="action-icon">
                            <i class="fas fa-cog"></i>
                        </div>
                        <div class="action-title">Configurações</div>
                    </a>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Gráfico de vendas
        const ctx = document.getElementById('salesChart').getContext('2d');
        const salesData = <?= json_encode($salesChart) ?>;
        
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: salesData.map(item => item.date),
                datasets: [{
                    label: 'Receita (¥)',
                    data: salesData.map(item => item.revenue),
                    borderColor: '#d4af37',
                    backgroundColor: 'rgba(212, 175, 55, 0.1)',
                    tension: 0.4,
                    fill: true
                }, {
                    label: 'Pedidos',
                    data: salesData.map(item => item.orders),
                    borderColor: '#2c1810',
                    backgroundColor: 'rgba(44, 24, 16, 0.1)',
                    tension: 0.4,
                    yAxisID: 'y1'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                    }
                },
                scales: {
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        ticks: {
                            callback: function(value) {
                                return '¥' + value.toLocaleString();
                            }
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        grid: {
                            drawOnChartArea: false,
                        }
                    }
                }
            }
        });
        
        // Atualizar dados em tempo real (opcional)
        function refreshStats() {
            // Implementar se necessário
        }
        
        // Auto-refresh a cada 5 minutos
        setInterval(refreshStats, 300000);
    </script>
</body>
</html>