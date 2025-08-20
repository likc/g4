<?php
require_once '../includes/auth.php';

// Verificar se está logado
requireLogin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();

// Parâmetros de paginação
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

$userId = $user['id'];

// Buscar pedidos do usuário
$orders = $db->fetchAll(
    "SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT {$limit} OFFSET {$offset}",
    [$userId]
);

// Contar total de pedidos para paginação
$totalOrders = $db->fetch("SELECT COUNT(*) as count FROM orders WHERE user_id = ?", [$userId])['count'];
$totalPages = ceil($totalOrders / $limit);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meus Pedidos - Gourmeria.jp</title>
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
        
        .orders-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 2rem;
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
        
        .status-pending { background: #fff3cd; color: #856404; }
        .status-processing { background: #cce5ff; color: #004085; }
        .status-paid { background: #d4edda; color: #155724; }
        .status-shipped { background: #e2e3e5; color: #383d41; }
        .status-delivered { background: #d1ecf1; color: #0c5460; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        
        .btn {
            display: inline-block;
            padding: 0.5rem 1rem;
            background: #d4af37;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-size: 0.9rem;
            transition: all 0.3s;
        }
        
        .btn:hover {
            background: #b8941f;
            color: white;
            text-decoration: none;
        }
        
        .btn-secondary {
            background: #6c757d;
        }
        
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            color: #666;
        }
        
        .empty-state i {
            font-size: 4rem;
            color: #ddd;
            margin-bottom: 2rem;
        }
        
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
            border: 1px solid #ddd;
            border-radius: 5px;
            text-decoration: none;
            color: #333;
        }
        
        .pagination a:hover {
            background: #d4af37;
            color: white;
            text-decoration: none;
        }
        
        .pagination .current {
            background: #d4af37;
            color: white;
        }
        
        @media (max-width: 768px) {
            .account-layout {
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
                <aside class="sidebar">
                    <div class="user-info">
                        <div class="user-avatar">
                            <?= strtoupper(substr($user['name'], 0, 1)) ?>
                        </div>
                        <div style="color: #2c1810; font-weight: bold; margin-bottom: 0.5rem;">
                            <?= htmlspecialchars($user['name']) ?>
                        </div>
                        <div style="color: #666; font-size: 0.9rem;">
                            <?= htmlspecialchars($user['email']) ?>
                        </div>
                    </div>
                    
                    <nav>
                        <ul class="nav-menu">
                            <li><a href="/account/dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                            <li><a href="/account/orders.php" class="active"><i class="fas fa-box"></i> Meus Pedidos</a></li>
                            <li><a href="/account/addresses.php"><i class="fas fa-map-marker-alt"></i> Endereços</a></li>
                            <li><a href="/account/profile.php"><i class="fas fa-user"></i> Meu Perfil</a></li>
                            <li><a href="/account/wishlist.php"><i class="fas fa-heart"></i> Lista de Desejos</a></li>
                            <li><a href="/account/security.php"><i class="fas fa-shield-alt"></i> Segurança</a></li>
                        </ul>
                    </nav>
                </aside>

                <div class="content">
                    <h1 class="page-title">
                        <i class="fas fa-box"></i> Meus Pedidos
                    </h1>

                    <?php if (!empty($orders)): ?>
                        <table class="orders-table">
                            <thead>
                                <tr>
                                    <th>Pedido</th>
                                    <th>Data</th>
                                    <th>Status</th>
                                    <th>Pagamento</th>
                                    <th>Total</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td>
                                        <strong>#<?= htmlspecialchars($order['order_number']) ?></strong>
                                    </td>
                                    <td>
                                        <?= date('d/m/Y H:i', strtotime($order['created_at'])) ?>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?= $order['status'] ?>">
                                            <?= ucfirst($order['status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?= $order['payment_status'] ?>">
                                            <?= ucfirst($order['payment_status']) ?>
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

                        <!-- Paginação -->
                        <?php if ($totalPages > 1): ?>
                            <div class="pagination">
                                <?php if ($page > 1): ?>
                                    <a href="?page=<?= $page - 1 ?>">
                                        <i class="fas fa-chevron-left"></i> Anterior
                                    </a>
                                <?php endif; ?>
                                
                                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                    <?php if ($i == $page): ?>
                                        <span class="current"><?= $i ?></span>
                                    <?php else: ?>
                                        <a href="?page=<?= $i ?>"><?= $i ?></a>
                                    <?php endif; ?>
                                <?php endfor; ?>
                                
                                <?php if ($page < $totalPages): ?>
                                    <a href="?page=<?= $page + 1 ?>">
                                        Próxima <i class="fas fa-chevron-right"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-shopping-bag"></i>
                            <h3>Você ainda não fez nenhum pedido</h3>
                            <p>Que tal explorar nossos deliciosos chocolates artesanais?</p>
                            <a href="/products.php" class="btn" style="margin-top: 1rem;">
                                <i class="fas fa-shopping-bag"></i> Explorar Produtos
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</body>
</html>