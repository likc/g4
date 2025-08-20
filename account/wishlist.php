<?php
require_once '../includes/auth.php';
require_once '../includes/cart.php';

// Verificar se está logado
$auth = getAuth();
$auth->requireLogin();

$user = $auth->getUser();
$db = getDB();
$cart = getCart();

$message = '';
$error = '';

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $productId = $_POST['product_id'] ?? null;
    
    switch ($action) {
        case 'remove':
            if ($productId) {
                try {
                    $db->delete('wishlist', 'user_id = ? AND product_id = ?', [$user['id'], $productId]);
                    $message = 'Produto removido da lista de desejos.';
                } catch (Exception $e) {
                    $error = 'Erro ao remover produto da lista de desejos.';
                }
            }
            break;
            
        case 'add_to_cart':
            if ($productId) {
                $result = $cart->addItem($productId, 1);
                if ($result['success']) {
                    $message = 'Produto adicionado ao carrinho!';
                } else {
                    $error = $result['message'];
                }
            }
            break;
            
        case 'clear_wishlist':
            try {
                $db->delete('wishlist', 'user_id = ?', [$user['id']]);
                $message = 'Lista de desejos limpa com sucesso.';
            } catch (Exception $e) {
                $error = 'Erro ao limpar lista de desejos.';
            }
            break;
    }
}

// Buscar itens da lista de desejos
$wishlistItems = $db->fetchAll(
    "SELECT 
        w.id as wishlist_id,
        w.created_at as added_at,
        p.id,
        p.name,
        p.price,
        p.sale_price,
        p.stock_quantity,
        p.manage_stock,
        p.status,
        (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as image,
        c.name as category_name
     FROM wishlist w
     JOIN products p ON w.product_id = p.id
     LEFT JOIN categories c ON p.category_id = c.id
     WHERE w.user_id = ?
     ORDER BY w.created_at DESC",
    [$user['id']]
);

// Buscar dados do usuário
$userData = $db->fetch("SELECT * FROM users WHERE id = ?", [$user['id']]);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lista de Desejos - Gourmeria.jp</title>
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
        
        /* Wishlist Grid */
        .wishlist-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 10px;
            text-align: center;
            border-left: 4px solid #d4af37;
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
        
        .wishlist-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 1.5rem;
        }
        
        .wishlist-card {
            background: white;
            border: 2px solid #f8f9fa;
            border-radius: 10px;
            overflow: hidden;
            transition: all 0.3s;
            position: relative;
        }
        
        .wishlist-card:hover {
            border-color: #d4af37;
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        
        .product-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
            background: #f8f9fa;
        }
        
        .product-info {
            padding: 1.5rem;
        }
        
        .product-name {
            font-size: 1.1rem;
            font-weight: bold;
            color: #2c1810;
            margin-bottom: 0.5rem;
            line-height: 1.3;
        }
        
        .product-category {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 0.75rem;
        }
        
        .product-price {
            margin-bottom: 1rem;
        }
        
        .current-price {
            font-size: 1.25rem;
            font-weight: bold;
            color: #d4af37;
        }
        
        .original-price {
            font-size: 1rem;
            color: #999;
            text-decoration: line-through;
            margin-left: 0.5rem;
        }
        
        .product-actions {
            display: flex;
            gap: 0.5rem;
        }
        
        .btn {
            flex: 1;
            background: #d4af37;
            color: white;
            padding: 0.75rem;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            cursor: pointer;
            transition: background 0.3s;
            font-size: 0.9rem;
            text-align: center;
        }
        
        .btn:hover {
            background: #b8941f;
        }
        
        .btn-secondary {
            background: #6c757d;
            flex: 0 0 auto;
            padding: 0.75rem;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
        }
        
        .btn-danger {
            background: #dc3545;
            flex: 0 0 auto;
            padding: 0.75rem;
        }
        
        .btn-danger:hover {
            background: #c82333;
        }
        
        .stock-status {
            position: absolute;
            top: 10px;
            right: 10px;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
        }
        
        .stock-in { background: #d4edda; color: #155724; }
        .stock-low { background: #fff3cd; color: #856404; }
        .stock-out { background: #f8d7da; color: #721c24; }
        
        .added-date {
            color: #666;
            font-size: 0.85rem;
            margin-bottom: 1rem;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #666;
        }
        
        .empty-state i {
            font-size: 4rem;
            color: #ddd;
            margin-bottom: 1rem;
        }
        
        .empty-state h3 {
            margin-bottom: 1rem;
            color: #2c1810;
        }
        
        .wishlist-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            padding: 1rem;
            background: #f8f9fa;
            border-radius: 10px;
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
            
            .wishlist-grid {
                grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            }
            
            .wishlist-actions {
                flex-direction: column;
                gap: 1rem;
                align-items: stretch;
            }
            
            .product-actions {
                flex-direction: column;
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
                            <li><a href="/account/wishlist.php" class="active"><i class="fas fa-heart"></i> Lista de Desejos</a></li>
                            <li><a href="/account/security.php"><i class="fas fa-shield-alt"></i> Segurança</a></li>
                        </ul>
                    </nav>
                </aside>

                <div class="content">
                    <h1 class="page-title">
                        <i class="fas fa-heart"></i> Minha Lista de Desejos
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

                    <?php if (!empty($wishlistItems)): ?>
                        <!-- Estatísticas -->
                        <div class="wishlist-stats">
                            <div class="stat-card">
                                <div class="value"><?= count($wishlistItems) ?></div>
                                <div class="label">Produtos na Lista</div>
                            </div>
                            
                            <div class="stat-card">
                                <div class="value">
                                    ¥<?= number_format(array_sum(array_map(function($item) {
                                        return $item['sale_price'] ?: $item['price'];
                                    }, $wishlistItems)), 0) ?>
                                </div>
                                <div class="label">Valor Total</div>
                            </div>
                            
                            <div class="stat-card">
                                <div class="value">
                                    <?= count(array_filter($wishlistItems, function($item) {
                                        return $item['status'] === 'active' && (!$item['manage_stock'] || $item['stock_quantity'] > 0);
                                    })) ?>
                                </div>
                                <div class="label">Disponíveis</div>
                            </div>
                        </div>

                        <!-- Ações da Lista -->
                        <div class="wishlist-actions">
                            <div>
                                <strong><?= count($wishlistItems) ?></strong> produto(s) na sua lista de desejos
                            </div>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="action" value="clear_wishlist">
                                <button type="submit" class="btn btn-danger" 
                                        onclick="return confirm('Tem certeza que deseja limpar toda a lista de desejos?')">
                                    <i class="fas fa-trash"></i> Limpar Lista
                                </button>
                            </form>
                        </div>

                        <!-- Grid de Produtos -->
                        <div class="wishlist-grid">
                            <?php foreach ($wishlistItems as $item): ?>
                                <div class="wishlist-card">
                                    <!-- Status do Estoque -->
                                    <?php if ($item['status'] !== 'active'): ?>
                                        <div class="stock-status stock-out">Indisponível</div>
                                    <?php elseif ($item['manage_stock']): ?>
                                        <?php if ($item['stock_quantity'] <= 0): ?>
                                            <div class="stock-status stock-out">Esgotado</div>
                                        <?php elseif ($item['stock_quantity'] <= 5): ?>
                                            <div class="stock-status stock-low">Últimas unidades</div>
                                        <?php else: ?>
                                            <div class="stock-status stock-in">Em estoque</div>
                                        <?php endif; ?>
                                    <?php endif; ?>

                                    <!-- Imagem do Produto -->
                                    <?php if ($item['image']): ?>
                                        <img src="<?= htmlspecialchars($item['image']) ?>" 
                                             alt="<?= htmlspecialchars($item['name']) ?>" 
                                             class="product-image">
                                    <?php else: ?>
                                        <div class="product-image" style="display: flex; align-items: center; justify-content: center; background: #f8f9fa;">
                                            <i class="fas fa-image" style="font-size: 3rem; color: #ddd;"></i>
                                        </div>
                                    <?php endif; ?>

                                    <div class="product-info">
                                        <h3 class="product-name"><?= htmlspecialchars($item['name']) ?></h3>
                                        
                                        <?php if ($item['category_name']): ?>
                                            <div class="product-category">
                                                <i class="fas fa-tag"></i> <?= htmlspecialchars($item['category_name']) ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <div class="added-date">
                                            <i class="fas fa-calendar-plus"></i> 
                                            Adicionado em <?= date('d/m/Y', strtotime($item['added_at'])) ?>
                                        </div>

                                        <div class="product-price">
                                            <span class="current-price">
                                                ¥<?= number_format($item['sale_price'] ?: $item['price'], 0) ?>
                                            </span>
                                            <?php if ($item['sale_price'] && $item['sale_price'] < $item['price']): ?>
                                                <span class="original-price">
                                                    ¥<?= number_format($item['price'], 0) ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                        <div class="product-actions">
                                            <?php if ($item['status'] === 'active' && (!$item['manage_stock'] || $item['stock_quantity'] > 0)): ?>
                                                <form method="POST" style="flex: 1;">
                                                    <input type="hidden" name="action" value="add_to_cart">
                                                    <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
                                                    <button type="submit" class="btn">
                                                        <i class="fas fa-shopping-cart"></i> Adicionar
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <button class="btn" disabled style="opacity: 0.5;">
                                                    <i class="fas fa-times"></i> Indisponível
                                                </button>
                                            <?php endif; ?>
                                            
                                            <a href="/products.php?id=<?= $item['id'] ?>" class="btn btn-secondary">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="action" value="remove">
                                                <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
                                                <button type="submit" class="btn btn-danger" 
                                                        onclick="return confirm('Remover este produto da lista de desejos?')">
                                                    <i class="fas fa-heart-broken"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                    <?php else: ?>
                        <!-- Estado Vazio -->
                        <div class="empty-state">
                            <i class="fas fa-heart-broken"></i>
                            <h3>Sua lista de desejos está vazia</h3>
                            <p>Que tal explorar nossos produtos e adicionar alguns favoritos?</p>
                            <br>
                            <a href="/products.php" class="btn">
                                <i class="fas fa-shopping-bag"></i> Explorar Produtos
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <script>
        // Função para mostrar alertas temporários
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.opacity = '0';
                    alert.style.transform = 'translateY(-20px)';
                    setTimeout(() => alert.remove(), 300);
                }, 3000);
            });

            // Animação dos cards
            const cards = document.querySelectorAll('.wishlist-card');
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