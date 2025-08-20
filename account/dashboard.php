<?php
require_once '../includes/auth.php';

// Verificar se está logado
requireLogin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();

// Buscar estatísticas do cliente
$stats = [
    'total_orders' => 0,
    'total_spent' => 0,
    'pending_orders' => 0,
    'recent_orders' => []
];

$userId = $user['id'];

// Total de pedidos
$result = $db->fetch("SELECT COUNT(*) as count FROM orders WHERE user_id = ?", [$userId]);
$stats['total_orders'] = $result['count'];

// Total gasto
$result = $db->fetch("SELECT SUM(total_amount) as total FROM orders WHERE user_id = ? AND payment_status = 'paid'", [$userId]);
$stats['total_spent'] = $result['total'] ?: 0;

// Pedidos pendentes
$result = $db->fetch("SELECT COUNT(*) as count FROM orders WHERE user_id = ? AND status IN ('pending', 'processing')", [$userId]);
$stats['pending_orders'] = $result['count'];

// Pedidos recentes
$stats['recent_orders'] = $db->fetchAll(
    "SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 5",
    [$userId]
);

// Buscar endereços
$addresses = $db->fetchAll(
    "SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, created_at DESC",
    [$userId]
);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Minha Conta - Gourmeria.jp</title>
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
        
        .header-actions {
            display: flex;
            gap: 1rem;
            align-items: center;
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
        
        /* Main Layout */
        main {
            padding: 2rem 0;
            min-height: 70vh;
        }
        
        .account-layout {
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: 2rem;
        }
        
        /* Sidebar */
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
        
        .user-name {
            color: #2c1810;
            font-size: 1.2rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
        }
        
        .user-email {
            color: #666;
            font-size: 0.9rem;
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
        
        .nav-menu i {
            width: 20px;
            margin-right: 0.5rem;
        }
        
        /* Content Area */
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
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border-radius: 15px;
            padding: 1.5rem;
            text-align: center;
            border-left: 4px solid #d4af37;
        }
        
        .stat-icon {
            font-size: 2rem;
            color: #d4af37;
            margin-bottom: 0.5rem;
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
        
        /* Recent Orders */
        .recent-orders {
            margin-top: 2rem;
        }
        
        .section-title {
            color: #2c1810;
            font-size: 1.3rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .orders-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .orders-table th,
        .orders-table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .orders-table th {
            background: #f8f9fa;
            color: #2c1810;
            font-weight: bold;
        }
        
        .orders-table tr:hover {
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
        
        .btn-secondary {
            background: #6c757d;
        }
        
        .btn-secondary:hover {
            background: #545b62;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #666;
        }
        
        .empty-state i {
            font-size: 3rem;
            color: #ddd;
            margin-bottom: 1rem;
        }
        
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 2rem;
        }
        
        .action-card {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border-radius: 15px;
            padding: 1.5rem;
            text-align: center;
            text-decoration: none;
            color: #333;
            transition: all 0.3s;
        }
        
        .action-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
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
        
        .action-description {
            font-size: 0.9rem;
            color: #666;
        }
        
        @media (max-width: 768px) {
            .account-layout {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                position: static;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .orders-table {
                font-size: 0.9rem;
            }
            
            .orders-table th,
            .orders-table td {
                padding: 0.5rem;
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
                <!-- Sidebar -->
                <aside class="sidebar">
                    <div class="user-info">
                        <div class="user-avatar">
                            <?= strtoupper(substr($user['name'], 0, 1)) ?>
                        </div>
                        <div class="user-name"><?= htmlspecialchars($user['name']) ?></div>
                        <div class="user-email"><?= htmlspecialchars($user['email']) ?></div>
                    </div>
                    
                    <nav>
                        <ul class="nav-menu">
                            <li><a href="/account/dashboard.php" class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                            <li><a href="/account/orders.php"><i class="fas fa-box"></i> Meus Pedidos</a></li>
                            <li><a href="/account/addresses.php"><i class="fas fa-map-marker-alt"></i> Endereços</a></li>
                            <li><a href="/account/profile.php"><i class="fas fa-user"></i> Meu Perfil</a></li>
                            <li><a href="/account/wishlist.php"><i class="fas fa-heart"></i> Lista de Desejos</a></li>
                            <li><a href="/account/security.php"><i class="fas fa-shield-alt"></i> Segurança</a></li>
                        </ul>
                    </nav>
                </aside>

                <!-- Content -->
                <div class="content">
                    <h1 class="page-title">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </h1>
                    
                    <p style="color: #666; margin-bottom: 2rem;">
                        Bem-vindo de volta, <?= htmlspecialchars($user['name']) ?>! Aqui você pode acompanhar seus pedidos e gerenciar sua conta.
                    </p>

                    <!-- Statistics -->
                    <div class="stats-grid">
                        <div class="stat-card">
                            <div class="stat-icon">
                                <i class="fas fa-shopping-bag"></i>
                            </div>
                            <div class="stat-number"><?= $stats['total_orders'] ?></div>
                            <div class="stat-label">Total de Pedidos</div>
                        </div>
                        
                        <div class="stat-card">
                            <div class="stat-icon">
                                <i class="fas fa-yen-sign"></i>
                            </div>
                            <div class="stat-number">¥<?= number_format($stats['total_spent'], 0) ?></div>
                            <div class="stat-label">Total Gasto</div>
                        </div>
                        
                        <div class="stat-card">
                            <div class="stat-icon">
                                <i class="fas fa-clock"></i>
                            </div>
                            <div class="stat-number"><?= $stats['pending_orders'] ?></div>
                            <div class="stat-label">Pedidos Pendentes</div>
                        </div>
                        
                        <div class="stat-card">
                            <div class="stat-icon">
                                <i class="fas fa-map-marker-alt"></i>
                            </div>
                            <div class="stat-number"><?= count($addresses) ?></div>
                            <div class="stat-label">Endereços Salvos</div>
                        </div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="quick-actions">
                        <a href="/products.php" class="action-card">
                            <div class="action-icon">
                                <i class="fas fa-shopping-bag"></i>
                            </div>
                            <div class="action-title">Explorar Produtos</div>
                            <div class="action-description">Descubra nossos chocolates artesanais</div>
                        </a>
                        
                        <a href="/account/orders.php" class="action-card">
                            <div class="action-icon">
                                <i class="fas fa-box"></i>
                            </div>
                            <div class="action-title">Meus Pedidos</div>
                            <div class="action-description">Acompanhe o status dos seus pedidos</div>
                        </a>
                        
                        <a href="/account/addresses.php" class="action-card">
                            <div class="action-icon">
                                <i class="fas fa-map-marker-alt"></i>
                            </div>
                            <div class="action-title">Endereços</div>
                            <div class="action-description">Gerencie seus endereços de entrega</div>
                        </a>
                        
                        <a href="/account/profile.php" class="action-card">
                            <div class="action-icon">
                                <i class="fas fa-user-edit"></i>
                            </div>
                            <div class="action-title">Editar Perfil</div>
                            <div class="action-description">Atualize suas informações pessoais</div>
                        </a>
                    </div>

                    <!-- Recent Orders -->
                    <?php if (!empty($stats['recent_orders'])): ?>
                    <div class="recent-orders">
                        <h2 class="section-title">
                            <i class="fas fa-history"></i> Pedidos Recentes
                        </h2>
                        
                        <table class="orders-table">
                            <thead>
                                <tr>
                                    <th>Pedido</th>
                                    <th>Data</th>
                                    <th>Status</th>
                                    <th>Total</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($stats['recent_orders'] as $order): ?>
                                <tr>
                                    <td>
                                        <strong>#<?= htmlspecialchars($order['order_number']) ?></strong>
                                    </td>
                                    <td>
                                        <?= date('d/m/Y', strtotime($order['created_at'])) ?>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?= $order['status'] ?>">
                                            <?= ucfirst($order['status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <strong>¥<?= number_format($order['total_amount'], 0) ?></strong>
                                    </td>
                                    <td>
                                        <a href="/account/order-details.php?id=<?= $order['id'] ?>" class="btn">
                                            <i class="fas fa-eye"></i> Ver
                                        </a>
                                        <?php if ($order['tracking_number']): ?>
                                            <a href="https://track.kuronekoyamato.co.jp/?number=<?= urlencode($order['tracking_number']) ?>" 
                                               target="_blank" class="btn btn-secondary">
                                                <i class="fas fa-truck"></i> Rastrear
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        
                        <div style="text-align: center; margin-top: 1rem;">
                            <a href="/account/orders.php" class="btn">
                                <i class="fas fa-list"></i> Ver Todos os Pedidos
                            </a>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="recent-orders">
                        <h2 class="section-title">
                            <i class="fas fa-history"></i> Pedidos Recentes
                        </h2>
                        
                        <div class="empty-state">
                            <i class="fas fa-shopping-bag"></i>
                            <h3>Nenhum pedido encontrado</h3>
                            <p>Você ainda não fez nenhum pedido. Que tal explorar nossos produtos?</p>
                            <a href="/products.php" class="btn" style="margin-top: 1rem;">
                                <i class="fas fa-shopping-bag"></i> Explorar Produtos
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <script>
        // Atualizar estatísticas em tempo real (opcional)
        function updateStats() {
            // Implementar se necessário
        }
        
        // Animações de entrada
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.stat-card, .action-card');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                
                setTimeout(() => {
                    card.style.transition = 'all 0.5s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });
    </script>
</body>
</html>