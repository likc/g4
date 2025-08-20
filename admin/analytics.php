<?php
require_once '../includes/auth.php';

// Verificar se é admin
requireAdmin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();

// Buscar dados de analytics
$currentYear = date('Y');
$currentMonth = date('m');

// Vendas por mês (últimos 12 meses)
$salesByMonth = $db->fetchAll(
    "SELECT 
        YEAR(created_at) as year,
        MONTH(created_at) as month,
        COUNT(*) as orders,
        SUM(total_amount) as total_sales,
        AVG(total_amount) as avg_order_value
     FROM orders 
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
     AND status NOT IN ('cancelled')
     GROUP BY YEAR(created_at), MONTH(created_at)
     ORDER BY year DESC, month DESC"
);

// Produtos mais vendidos
$topProducts = $db->fetchAll(
    "SELECT 
        p.name,
        p.id,
        SUM(oi.quantity) as total_sold,
        SUM(oi.price * oi.quantity) as total_revenue,
        (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as image
     FROM order_items oi
     JOIN products p ON oi.product_id = p.id
     JOIN orders o ON oi.order_id = o.id
     WHERE o.created_at >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
     AND o.status NOT IN ('cancelled')
     GROUP BY p.id, p.name
     ORDER BY total_sold DESC
     LIMIT 10"
);

// Estatísticas gerais
$stats = [];

// Vendas hoje
$today = $db->fetch(
    "SELECT COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as sales
     FROM orders 
     WHERE DATE(created_at) = CURDATE() AND status NOT IN ('cancelled')"
);
$stats['today'] = $today;

// Vendas este mês
$thisMonth = $db->fetch(
    "SELECT COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as sales
     FROM orders 
     WHERE YEAR(created_at) = ? AND MONTH(created_at) = ? AND status NOT IN ('cancelled')",
    [$currentYear, $currentMonth]
);
$stats['this_month'] = $thisMonth;

// Clientes novos este mês
$newCustomers = $db->fetch(
    "SELECT COUNT(*) as count FROM users 
     WHERE role = 'customer' AND YEAR(created_at) = ? AND MONTH(created_at) = ?",
    [$currentYear, $currentMonth]
);
$stats['new_customers'] = $newCustomers['count'];

// Taxa de conversão (últimos 30 dias)
$visitors = $db->fetch(
    "SELECT COUNT(DISTINCT session_id) as visitors FROM page_views 
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)"
);
$conversionRate = $visitors['visitors'] > 0 ? ($thisMonth['orders'] / $visitors['visitors']) * 100 : 0;

// Análise por categoria
$categoryStats = $db->fetchAll(
    "SELECT 
        c.name as category,
        COUNT(DISTINCT oi.order_id) as orders,
        SUM(oi.quantity) as items_sold,
        SUM(oi.price * oi.quantity) as revenue
     FROM order_items oi
     JOIN products p ON oi.product_id = p.id
     JOIN categories c ON p.category_id = c.id
     JOIN orders o ON oi.order_id = o.id
     WHERE o.created_at >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
     AND o.status NOT IN ('cancelled')
     GROUP BY c.id, c.name
     ORDER BY revenue DESC"
);

// Status dos pedidos
$orderStatusStats = $db->fetchAll(
    "SELECT 
        status,
        COUNT(*) as count,
        SUM(total_amount) as total_value
     FROM orders 
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
     GROUP BY status
     ORDER BY count DESC"
);

$statusLabels = [
    'pending' => 'Pendente',
    'processing' => 'Processando',
    'paid' => 'Pago',
    'shipped' => 'Enviado',
    'delivered' => 'Entregue',
    'cancelled' => 'Cancelado'
];

// Métodos de pagamento
$paymentMethods = $db->fetchAll(
    "SELECT 
        payment_method,
        COUNT(*) as count,
        SUM(total_amount) as total_value
     FROM orders 
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
     AND status NOT IN ('cancelled')
     GROUP BY payment_method
     ORDER BY count DESC"
);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics - Gourmeria.jp</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
            transition: background 0.3s;
        }
        
        .btn:hover {
            background: #b8941f;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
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
            margin-bottom: 1rem;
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
        
        /* Charts */
        .charts-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }
        
        .chart-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .chart-title {
            font-size: 1.25rem;
            color: #2c1810;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #f8f9fa;
        }
        
        /* Tables */
        .table-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
            margin-bottom: 2rem;
        }
        
        .table-header {
            background: #2c1810;
            color: white;
            padding: 1rem 1.5rem;
            font-size: 1.25rem;
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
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
        
        .product-info {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .product-image {
            width: 40px;
            height: 40px;
            border-radius: 5px;
            object-fit: cover;
        }
        
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: bold;
        }
        
        .status-pending { background: #fff3cd; color: #856404; }
        .status-processing { background: #cce5ff; color: #004085; }
        .status-paid { background: #d4edda; color: #155724; }
        .status-shipped { background: #e2e3e5; color: #383d41; }
        .status-delivered { background: #d1ecf1; color: #0c5460; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        
        /* Responsive */
        @media (max-width: 768px) {
            .admin-layout {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                display: none;
            }
            
            .charts-grid {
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
                        <li><a href="/admin/analytics.php" class="active"><i class="fas fa-chart-bar"></i> Analytics</a></li>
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
                <h1 class="page-title">Analytics & Relatórios</h1>
                <a href="/admin/dashboard.php" class="btn">
                    <i class="fas fa-arrow-left"></i> Voltar ao Dashboard
                </a>
            </div>

            <!-- Estatísticas Principais -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="icon">
                        <i class="fas fa-yen-sign"></i>
                    </div>
                    <div class="value">¥<?= number_format($stats['today']['sales'], 0) ?></div>
                    <div class="label">Vendas Hoje (<?= $stats['today']['orders'] ?> pedidos)</div>
                </div>
                
                <div class="stat-card">
                    <div class="icon">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div class="value">¥<?= number_format($stats['this_month']['sales'], 0) ?></div>
                    <div class="label">Vendas Este Mês (<?= $stats['this_month']['orders'] ?> pedidos)</div>
                </div>
                
                <div class="stat-card">
                    <div class="icon">
                        <i class="fas fa-user-plus"></i>
                    </div>
                    <div class="value"><?= $stats['new_customers'] ?></div>
                    <div class="label">Novos Clientes Este Mês</div>
                </div>
                
                <div class="stat-card">
                    <div class="icon">
                        <i class="fas fa-percentage"></i>
                    </div>
                    <div class="value"><?= number_format($conversionRate, 2) ?>%</div>
                    <div class="label">Taxa de Conversão (30 dias)</div>
                </div>
            </div>

            <!-- Gráficos -->
            <div class="charts-grid">
                <div class="chart-card">
                    <h3 class="chart-title">Vendas por Mês (Últimos 12 meses)</h3>
                    <canvas id="salesChart" width="400" height="200"></canvas>
                </div>
                
                <div class="chart-card">
                    <h3 class="chart-title">Status dos Pedidos (30 dias)</h3>
                    <canvas id="statusChart" width="300" height="200"></canvas>
                </div>
            </div>

            <!-- Produtos Mais Vendidos -->
            <div class="table-card">
                <div class="table-header">
                    <i class="fas fa-trophy"></i> Produtos Mais Vendidos (3 meses)
                </div>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Produto</th>
                            <th>Quantidade Vendida</th>
                            <th>Receita Total</th>
                            <th>Receita Média</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topProducts as $product): ?>
                            <tr>
                                <td>
                                    <div class="product-info">
                                        <?php if ($product['image']): ?>
                                            <img src="<?= htmlspecialchars($product['image']) ?>" alt="<?= htmlspecialchars($product['name']) ?>" class="product-image">
                                        <?php else: ?>
                                            <div class="product-image" style="background: #f8f9fa; display: flex; align-items: center; justify-content: center;">
                                                <i class="fas fa-image" style="color: #ccc;"></i>
                                            </div>
                                        <?php endif; ?>
                                        <span><?= htmlspecialchars($product['name']) ?></span>
                                    </div>
                                </td>
                                <td><?= number_format($product['total_sold']) ?> un.</td>
                                <td>¥<?= number_format($product['total_revenue'], 0) ?></td>
                                <td>¥<?= number_format($product['total_revenue'] / $product['total_sold'], 0) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Análise por Categoria -->
            <div class="table-card">
                <div class="table-header">
                    <i class="fas fa-tags"></i> Análise por Categoria (3 meses)
                </div>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Categoria</th>
                            <th>Pedidos</th>
                            <th>Itens Vendidos</th>
                            <th>Receita</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categoryStats as $category): ?>
                            <tr>
                                <td><?= htmlspecialchars($category['category']) ?></td>
                                <td><?= number_format($category['orders']) ?></td>
                                <td><?= number_format($category['items_sold']) ?></td>
                                <td>¥<?= number_format($category['revenue'], 0) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Métodos de Pagamento -->
            <div class="table-card">
                <div class="table-header">
                    <i class="fas fa-credit-card"></i> Métodos de Pagamento (30 dias)
                </div>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Método</th>
                            <th>Transações</th>
                            <th>Valor Total</th>
                            <th>% do Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $totalPayments = array_sum(array_column($paymentMethods, 'total_value'));
                        foreach ($paymentMethods as $method): 
                            $percentage = $totalPayments > 0 ? ($method['total_value'] / $totalPayments) * 100 : 0;
                        ?>
                            <tr>
                                <td>
                                    <?php
                                    $methodLabels = [
                                        'skrill' => 'Skrill',
                                        'paypay' => 'PayPay',
                                        'bank_transfer' => 'Transferência Bancária',
                                        'cash' => 'Dinheiro (Retirada)'
                                    ];
                                    echo $methodLabels[$method['payment_method']] ?? ucfirst($method['payment_method']);
                                    ?>
                                </td>
                                <td><?= number_format($method['count']) ?></td>
                                <td>¥<?= number_format($method['total_value'], 0) ?></td>
                                <td><?= number_format($percentage, 1) ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>

    <script>
        // Gráfico de vendas mensais
        const salesCtx = document.getElementById('salesChart').getContext('2d');
        const salesData = <?= json_encode($salesByMonth) ?>;
        
        const salesChart = new Chart(salesCtx, {
            type: 'line',
            data: {
                labels: salesData.map(item => {
                    const months = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
                    return months[item.month - 1] + '/' + item.year;
                }),
                datasets: [{
                    label: 'Vendas (¥)',
                    data: salesData.map(item => item.total_sales),
                    borderColor: '#d4af37',
                    backgroundColor: 'rgba(212, 175, 55, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return '¥' + value.toLocaleString();
                            }
                        }
                    }
                }
            }
        });

        // Gráfico de status dos pedidos
        const statusCtx = document.getElementById('statusChart').getContext('2d');
        const statusData = <?= json_encode($orderStatusStats) ?>;
        const statusLabels = <?= json_encode($statusLabels) ?>;
        
        const statusChart = new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: statusData.map(item => statusLabels[item.status] || item.status),
                datasets: [{
                    data: statusData.map(item => item.count),
                    backgroundColor: [
                        '#d4af37',
                        '#f4d03f',
                        '#52c41a',
                        '#1890ff',
                        '#722ed1',
                        '#f5222d'
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
    </script>
</body>
</html>