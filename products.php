<?php
// products.php - Página de produtos com mobile responsivo e visualização rápida

// Evitar headers já enviados
if (!headers_sent()) {
    ob_start();
}

// Verificar se sessão já foi iniciada
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'includes/auth.php';
require_once 'includes/cart.php';

$db = getDB();
$cart = getCart();

// Parâmetros de filtro
$category = $_GET['category'] ?? null;
$search = trim($_GET['search'] ?? '');
$sortBy = $_GET['sort'] ?? 'name';
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = 12;

// Construir query base
$whereConditions = ["p.status = 'active'"];
$params = [];

if ($category) {
    $whereConditions[] = "p.category_id = ?";
    $params[] = $category;
}

if ($search) {
    $whereConditions[] = "(p.name LIKE ? OR p.description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$whereClause = implode(' AND ', $whereConditions);

// Opções de ordenação
$sortOptions = [
    'name' => 'p.name ASC',
    'price_asc' => 'COALESCE(p.sale_price, p.price) ASC',
    'price_desc' => 'COALESCE(p.sale_price, p.price) DESC',
    'newest' => 'p.created_at DESC',
    'featured' => 'p.featured DESC, p.created_at DESC'
];

$orderBy = $sortOptions[$sortBy] ?? $sortOptions['name'];

// Contar total de produtos
$totalQuery = "SELECT COUNT(*) as total FROM products p WHERE $whereClause";
$totalResult = $db->fetch($totalQuery, $params);
$totalProducts = $totalResult['total'];
$totalPages = ceil($totalProducts / $perPage);

// Buscar produtos
$offset = ($page - 1) * $perPage;
$productsQuery = "
    SELECT p.*, 
           c.name as category_name,
           (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as image
    FROM products p 
    LEFT JOIN categories c ON p.category_id = c.id 
    WHERE $whereClause 
    ORDER BY $orderBy 
    LIMIT $perPage OFFSET $offset
";

$products = $db->fetchAll($productsQuery, $params);

// Buscar categorias para filtros
$categories = $db->fetchAll(
    "SELECT * FROM categories WHERE status = 'active' AND parent_id IS NULL ORDER BY sort_order, name"
);

// Buscar informações da categoria atual
$currentCategory = null;
if ($category) {
    $currentCategory = $db->fetch("SELECT * FROM categories WHERE id = ?", [$category]);
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $currentCategory ? htmlspecialchars($currentCategory['name']) . ' - ' : '' ?><?= $search ? 'Busca: ' . htmlspecialchars($search) . ' - ' : '' ?>Produtos - Gourmeria.jp</title>
    <meta name="description" content="<?= $currentCategory ? htmlspecialchars($currentCategory['description']) : 'Explore nossa seleção de chocolates artesanais japoneses de alta qualidade' ?>">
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
            position: sticky;
            top: 0;
            z-index: 100;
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
            flex-wrap: wrap;
        }
        
        .header-actions a {
            color: white;
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            transition: background 0.3s;
            white-space: nowrap;
        }
        
        .header-actions a:hover {
            background: rgba(255,255,255,0.1);
        }
        
        .cart-icon {
            position: relative;
        }
        
        .cart-count {
            position: absolute;
            top: -8px;
            right: -8px;
            background: #dc3545;
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            font-size: 0.8rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        /* Navigation */
        nav {
            background: rgba(255,255,255,0.1);
            padding: 0.5rem 0;
            margin-top: 1rem;
            border-radius: 10px;
        }
        
        nav ul {
            list-style: none;
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        
        nav a {
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            transition: all 0.3s;
            font-size: 0.9rem;
        }
        
        nav a:hover,
        nav a.active {
            background: #d4af37;
            color: #2c1810;
        }
        
        /* Main Content */
        main {
            padding: 2rem 0;
            min-height: 500px;
        }
        
        .page-header {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
            text-align: center;
        }
        
        .page-title {
            font-size: 2.5rem;
            color: #2c1810;
            margin-bottom: 1rem;
        }
        
        .page-description {
            color: #666;
            font-size: 1.1rem;
        }
        
        /* Filters and Controls */
        .controls {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }
        
        .controls-row {
            display: grid;
            grid-template-columns: 1fr auto auto;
            gap: 1rem;
            align-items: center;
        }
        
        .search-form {
            display: flex;
            gap: 0.5rem;
        }
        
        .search-input {
            flex: 1;
            padding: 0.75rem;
            border: 2px solid #e9ecef;
            border-radius: 5px;
            font-size: 1rem;
        }
        
        .search-input:focus {
            outline: none;
            border-color: #d4af37;
        }
        
        .sort-select {
            padding: 0.75rem;
            border: 2px solid #e9ecef;
            border-radius: 5px;
            font-size: 1rem;
            background: white;
        }
        
        .results-info {
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Buttons */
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
            font-size: 1rem;
            text-align: center;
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
        
        .btn-outline {
            background: transparent;
            color: #d4af37;
            border: 2px solid #d4af37;
        }
        
        .btn-outline:hover {
            background: #d4af37;
            color: white;
        }
        
        /* Products Grid */
        .products-section {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .products-header {
            background: #2c1810;
            color: white;
            padding: 1.5rem;
            font-size: 1.25rem;
            font-weight: bold;
        }
        
        .products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 1.5rem;
            padding: 2rem;
        }
        
        .product-card {
            background: white;
            border: 2px solid #f8f9fa;
            border-radius: 10px;
            overflow: hidden;
            transition: all 0.3s;
            position: relative;
        }
        
        .product-card:hover {
            border-color: #d4af37;
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
        }
        
        .product-image {
            width: 100%;
            height: 220px;
            object-fit: cover;
            background: #f8f9fa;
            transition: transform 0.3s;
        }
        
        .product-card:hover .product-image {
            transform: scale(1.05);
        }
        
        .product-badge {
            position: absolute;
            top: 10px;
            right: 10px;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
        }
        
        .badge-sale {
            background: #dc3545;
            color: white;
        }
        
        .badge-new {
            background: #28a745;
            color: white;
        }
        
        .badge-featured {
            background: #d4af37;
            color: white;
        }
        
        .product-info {
            padding: 1.5rem;
        }
        
        .product-category {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }
        
        .product-name {
            font-size: 1.1rem;
            font-weight: bold;
            color: #2c1810;
            margin-bottom: 0.75rem;
            line-height: 1.3;
            height: 2.6em;
            overflow: hidden;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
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
        
        .discount-badge {
            background: #dc3545;
            color: white;
            padding: 0.2rem 0.5rem;
            border-radius: 3px;
            font-size: 0.8rem;
            margin-left: 0.5rem;
        }
        
        .product-actions {
            display: flex;
            gap: 0.5rem;
        }
        
        .btn-add-cart {
            flex: 1;
            padding: 0.75rem;
            font-size: 0.9rem;
        }
        
        .btn-quick-view {
            background: #6c757d;
            color: white;
            border: none;
            padding: 0.75rem;
            border-radius: 5px;
            cursor: pointer;
            transition: background 0.3s;
        }
        
        .btn-quick-view:hover {
            background: #5a6268;
        }
        
        .stock-status {
            position: absolute;
            top: 10px;
            left: 10px;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
        }
        
        .stock-in { background: #d4edda; color: #155724; }
        .stock-low { background: #fff3cd; color: #856404; }
        .stock-out { background: #f8d7da; color: #721c24; }
        
        /* Quick View Modal */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.8);
            animation: fadeIn 0.3s;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        .modal-content {
            background-color: white;
            margin: 2% auto;
            padding: 0;
            border-radius: 10px;
            width: 90%;
            max-width: 800px;
            max-height: 90vh;
            overflow-y: auto;
            animation: slideIn 0.3s;
        }
        
        @keyframes slideIn {
            from { transform: translateY(-50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.5rem;
            border-bottom: 2px solid #f8f9fa;
        }
        
        .modal-title {
            font-size: 1.5rem;
            color: #2c1810;
            margin: 0;
        }
        
        .close {
            background: none;
            border: none;
            font-size: 2rem;
            cursor: pointer;
            color: #999;
            padding: 0;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            transition: all 0.3s;
        }
        
        .close:hover {
            background: #f8f9fa;
            color: #333;
        }
        
        .modal-body {
            padding: 2rem;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
        }
        
        .modal-image {
            width: 100%;
            height: 300px;
            object-fit: cover;
            border-radius: 10px;
            background: #f8f9fa;
        }
        
        .modal-info h3 {
            color: #2c1810;
            margin-bottom: 1rem;
            font-size: 1.5rem;
        }
        
        .modal-price {
            font-size: 1.5rem;
            font-weight: bold;
            color: #d4af37;
            margin: 1rem 0;
        }
        
        .modal-description {
            color: #666;
            margin-bottom: 1.5rem;
            line-height: 1.6;
        }
        
        .modal-actions {
            display: flex;
            gap: 1rem;
            margin-top: 1rem;
        }
        
        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 0.5rem;
            margin: 2rem 0;
        }
        
        .pagination a,
        .pagination span {
            padding: 0.75rem 1rem;
            border-radius: 5px;
            text-decoration: none;
            border: 2px solid #e9ecef;
            color: #666;
            transition: all 0.3s;
        }
        
        .pagination a:hover {
            border-color: #d4af37;
            color: #d4af37;
        }
        
        .pagination .current {
            background: #d4af37;
            color: white;
            border-color: #d4af37;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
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
        
        /* Alerts */
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1000;
            max-width: 300px;
            opacity: 0;
            transform: translateX(100%);
            transition: all 0.3s;
        }
        
        .alert.show {
            opacity: 1;
            transform: translateX(0);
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
        
        /* Mobile Responsive */
        @media (max-width: 768px) {
            .container {
                padding: 0 0.5rem;
            }
            
            .header-content {
                flex-direction: column;
                align-items: stretch;
                gap: 0.5rem;
            }
            
            .logo {
                font-size: 1.5rem;
                text-align: center;
            }
            
            .header-actions {
                justify-content: center;
                gap: 0.5rem;
            }
            
            .header-actions a {
                padding: 0.5rem;
                font-size: 0.9rem;
                flex: 1;
                text-align: center;
            }
            
            nav ul {
                justify-content: center;
            }
            
            nav a {
                padding: 0.5rem 0.75rem;
                font-size: 0.8rem;
            }
            
            .page-title {
                font-size: 2rem;
            }
            
            .controls-row {
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            
            .search-form {
                order: 1;
            }
            
            .sort-select {
                order: 2;
            }
            
            .results-info {
                order: 3;
                text-align: center;
            }
            
            .products-grid {
                grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
                gap: 1rem;
                padding: 1rem;
            }
            
            .product-card {
                border-radius: 8px;
            }
            
            .product-image {
                height: 180px;
            }
            
            .product-info {
                padding: 1rem;
            }
            
            .product-name {
                font-size: 1rem;
            }
            
            .product-actions {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .btn-quick-view {
                order: -1;
            }
            
            .modal-content {
                width: 95%;
                margin: 5% auto;
            }
            
            .modal-body {
                grid-template-columns: 1fr;
                gap: 1rem;
                padding: 1rem;
            }
            
            .modal-image {
                height: 250px;
            }
            
            .modal-actions {
                flex-direction: column;
            }
            
            .pagination {
                flex-wrap: wrap;
                gap: 0.25rem;
            }
            
            .pagination a,
            .pagination span {
                padding: 0.5rem 0.75rem;
                font-size: 0.9rem;
            }
        }
        
        @media (max-width: 480px) {
            .products-grid {
                grid-template-columns: 1fr;
                padding: 0.5rem;
            }
            
            .product-image {
                height: 200px;
            }
            
            .page-title {
                font-size: 1.5rem;
            }
            
            .modal-content {
                margin: 2% auto;
            }
            
            .controls {
                padding: 1rem;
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
                    <?php if (isLoggedIn()): ?>
                        <span>Olá, <?= htmlspecialchars(getUser()['name']) ?>!</span>
                        <a href="/account/dashboard.php"><i class="fas fa-user"></i> Minha Conta</a>
                        <?php if (isAdmin()): ?>
                            <a href="/admin/dashboard.php"><i class="fas fa-cogs"></i> Admin</a>
                        <?php endif; ?>
                        <a href="/logout.php"><i class="fas fa-sign-out-alt"></i> Sair</a>
                    <?php else: ?>
                        <a href="/login.php"><i class="fas fa-sign-in-alt"></i> Entrar</a>
                        <a href="/register.php"><i class="fas fa-user-plus"></i> Cadastrar</a>
                    <?php endif; ?>
                    <a href="/cart.php" class="cart-icon">
                        <i class="fas fa-shopping-cart"></i>
                        <span class="cart-count"><?= $cart->getCount() ?></span>
                    </a>
                </div>
            </div>
            <nav>
                <ul>
                    <li><a href="/"><i class="fas fa-home"></i> Início</a></li>
                    <li><a href="/products.php" class="<?= !$category ? 'active' : '' ?>">Todos os Produtos</a></li>
                    <?php foreach ($categories as $cat): ?>
                        <li><a href="/products.php?category=<?= $cat['id'] ?>" 
                               class="<?= $category == $cat['id'] ? 'active' : '' ?>">
                            <?= htmlspecialchars($cat['name']) ?>
                        </a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        </div>
    </header>

    <main>
        <div class="container">
            <!-- Page Header -->
            <div class="page-header">
                <h1 class="page-title">
                    <?php if ($currentCategory): ?>
                        <?= htmlspecialchars($currentCategory['name']) ?>
                    <?php elseif ($search): ?>
                        Resultados para "<?= htmlspecialchars($search) ?>"
                    <?php else: ?>
                        Todos os Produtos
                    <?php endif; ?>
                </h1>
                
                <?php if ($currentCategory && $currentCategory['description']): ?>
                    <p class="page-description"><?= htmlspecialchars($currentCategory['description']) ?></p>
                <?php elseif (!$search): ?>
                    <p class="page-description">Explore nossa seleção premium de chocolates artesanais japoneses</p>
                <?php endif; ?>
            </div>

            <!-- Controls -->
            <div class="controls">
                <div class="controls-row">
                    <form method="GET" class="search-form">
                        <?php if ($category): ?>
                            <input type="hidden" name="category" value="<?= $category ?>">
                        <?php endif; ?>
                        <input type="text" name="search" class="search-input" 
                               placeholder="Buscar produtos..." 
                               value="<?= htmlspecialchars($search) ?>">
                        <button type="submit" class="btn">
                            <i class="fas fa-search"></i>
                        </button>
                    </form>
                    
                    <form method="GET" onchange="this.submit()">
                        <?php if ($category): ?>
                            <input type="hidden" name="category" value="<?= $category ?>">
                        <?php endif; ?>
                        <?php if ($search): ?>
                            <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
                        <?php endif; ?>
                        <select name="sort" class="sort-select">
                            <option value="name" <?= $sortBy === 'name' ? 'selected' : '' ?>>Nome A-Z</option>
                            <option value="price_asc" <?= $sortBy === 'price_asc' ? 'selected' : '' ?>>Menor Preço</option>
                            <option value="price_desc" <?= $sortBy === 'price_desc' ? 'selected' : '' ?>>Maior Preço</option>
                            <option value="newest" <?= $sortBy === 'newest' ? 'selected' : '' ?>>Mais Novos</option>
                            <option value="featured" <?= $sortBy === 'featured' ? 'selected' : '' ?>>Em Destaque</option>
                        </select>
                    </form>
                    
                    <div class="results-info">
                        Mostrando <?= count($products) ?> de <?= $totalProducts ?> produtos
                    </div>
                </div>
            </div>

            <!-- Products -->
            <?php if (!empty($products)): ?>
                <div class="products-section">
                    <div class="products-header">
                        <i class="fas fa-shopping-bag"></i> Produtos Disponíveis
                    </div>
                    
                    <div class="products-grid">
                        <?php foreach ($products as $product): ?>
                            <div class="product-card">
                                <!-- Stock Status -->
                                <?php if ($product['manage_stock']): ?>
                                    <?php if ($product['stock_quantity'] <= 0): ?>
                                        <div class="stock-status stock-out">Esgotado</div>
                                    <?php elseif ($product['stock_quantity'] <= 5): ?>
                                        <div class="stock-status stock-low">Últimas unidades</div>
                                    <?php else: ?>
                                        <div class="stock-status stock-in">Em estoque</div>
                                    <?php endif; ?>
                                <?php endif; ?>

                                <!-- Product Badges -->
                                <?php if ($product['sale_price'] && $product['sale_price'] < $product['price']): ?>
                                    <?php
                                    $discount = round((($product['price'] - $product['sale_price']) / $product['price']) * 100);
                                    ?>
                                    <div class="product-badge badge-sale">-<?= $discount ?>%</div>
                                <?php elseif ($product['featured']): ?>
                                    <div class="product-badge badge-featured">Destaque</div>
                                <?php elseif (strtotime($product['created_at']) > strtotime('-30 days')): ?>
                                    <div class="product-badge badge-new">Novo</div>
                                <?php endif; ?>

                                <!-- Product Image -->
                                <?php if ($product['image']): ?>
                                    <img src="<?= htmlspecialchars($product['image']) ?>" 
                                         alt="<?= htmlspecialchars($product['name']) ?>" 
                                         class="product-image">
                                <?php else: ?>
                                    <div class="product-image" style="display: flex; align-items: center; justify-content: center; background: #f8f9fa;">
                                        <i class="fas fa-image" style="font-size: 3rem; color: #ddd;"></i>
                                    </div>
                                <?php endif; ?>

                                <div class="product-info">
                                    <?php if ($product['category_name']): ?>
                                        <div class="product-category">
                                            <i class="fas fa-tag"></i> <?= htmlspecialchars($product['category_name']) ?>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <h3 class="product-name"><?= htmlspecialchars($product['name']) ?></h3>
                                    
                                    <div class="product-price">
                                        <span class="current-price">
                                            ¥<?= number_format($product['sale_price'] ?: $product['price'], 0) ?>
                                        </span>
                                        <?php if ($product['sale_price'] && $product['sale_price'] < $product['price']): ?>
                                            <span class="original-price">
                                                ¥<?= number_format($product['price'], 0) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="product-actions">
                                        <?php if ($product['manage_stock'] && $product['stock_quantity'] <= 0): ?>
                                            <button class="btn" disabled style="opacity: 0.5;">
                                                <i class="fas fa-times"></i> Esgotado
                                            </button>
                                        <?php else: ?>
                                            <button onclick="addToCart(<?= $product['id'] ?>)" class="btn btn-add-cart">
                                                <i class="fas fa-shopping-cart"></i> Adicionar
                                            </button>
                                        <?php endif; ?>
                                        
                                        <button onclick="quickView(<?= $product['id'] ?>)" class="btn-quick-view" title="Visualização rápida">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
                                <i class="fas fa-chevron-left"></i> Anterior
                            </a>
                        <?php endif; ?>

                        <?php
                        $start = max(1, $page - 2);
                        $end = min($totalPages, $page + 2);
                        
                        if ($start > 1) {
                            echo '<a href="?' . http_build_query(array_merge($_GET, ['page' => 1])) . '">1</a>';
                            if ($start > 2) echo '<span>...</span>';
                        }
                        
                        for ($i = $start; $i <= $end; $i++) {
                            if ($i == $page) {
                                echo '<span class="current">' . $i . '</span>';
                            } else {
                                echo '<a href="?' . http_build_query(array_merge($_GET, ['page' => $i])) . '">' . $i . '</a>';
                            }
                        }
                        
                        if ($end < $totalPages) {
                            if ($end < $totalPages - 1) echo '<span>...</span>';
                            echo '<a href="?' . http_build_query(array_merge($_GET, ['page' => $totalPages])) . '">' . $totalPages . '</a>';
                        }
                        ?>

                        <?php if ($page < $totalPages): ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">
                                Próxima <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <!-- Empty State -->
                <div class="products-section">
                    <div class="empty-state">
                        <i class="fas fa-search"></i>
                        <h3>Nenhum produto encontrado</h3>
                        <p>
                            <?php if ($search): ?>
                                Tente buscar por outros termos.
                            <?php elseif ($category): ?>
                                Não há produtos disponíveis nesta categoria no momento.
                            <?php else: ?>
                                Não há produtos disponíveis no momento.
                            <?php endif; ?>
                        </p>
                        <a href="/products.php" class="btn">
                            <i class="fas fa-shopping-bag"></i> Ver Todos os Produtos
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Quick View Modal -->
    <div id="quickViewModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title" id="modalProductName">Carregando...</h3>
                <button type="button" class="close" onclick="closeQuickView()">&times;</button>
            </div>
            <div class="modal-body">
                <div>
                    <img id="modalProductImage" src="" alt="" class="modal-image">
                </div>
                <div class="modal-info">
                    <div id="modalProductCategory" class="product-category"></div>
                    <h3 id="modalProductNameFull"></h3>
                    <div id="modalProductPrice" class="modal-price"></div>
                    <div id="modalProductDescription" class="modal-description"></div>
                    <div class="modal-actions">
                        <button id="modalAddToCart" onclick="addToCartFromModal()" class="btn">
                            <i class="fas fa-shopping-cart"></i> Adicionar ao Carrinho
                        </button>
                        <a id="modalViewProduct" href="#" class="btn btn-outline">
                            <i class="fas fa-eye"></i> Ver Detalhes
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        let currentProductId = null;

        // Adicionar ao carrinho
        async function addToCart(productId, quantity = 1) {
            try {
                const response = await fetch('/api/cart.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        action: 'add',
                        product_id: productId,
                        quantity: quantity
                    })
                });
                
                const result = await response.json();
                
                if (result.success) {
                    showAlert('Produto adicionado ao carrinho!', 'success');
                    updateCartCount();
                } else {
                    showAlert(result.message, 'error');
                }
            } catch (error) {
                showAlert('Erro ao adicionar produto ao carrinho', 'error');
            }
        }

        // Visualização rápida
        async function quickView(productId) {
            currentProductId = productId;
            
            try {
                const response = await fetch(`/api/product.php?id=${productId}`);
                const product = await response.json();
                
                if (product.success) {
                    const p = product.data;
                    
                    document.getElementById('modalProductName').textContent = p.name;
                    document.getElementById('modalProductNameFull').textContent = p.name;
                    document.getElementById('modalProductCategory').innerHTML = p.category_name ? 
                        `<i class="fas fa-tag"></i> ${p.category_name}` : '';
                    
                    const modalImage = document.getElementById('modalProductImage');
                    if (p.image) {
                        modalImage.src = p.image;
                        modalImage.alt = p.name;
                        modalImage.style.display = 'block';
                    } else {
                        modalImage.style.display = 'none';
                    }
                    
                    let priceHtml = `¥${parseInt(p.sale_price || p.price).toLocaleString()}`;
                    if (p.sale_price && p.sale_price < p.price) {
                        priceHtml += ` <span style="color: #999; text-decoration: line-through; font-size: 0.8em;">¥${parseInt(p.price).toLocaleString()}</span>`;
                    }
                    document.getElementById('modalProductPrice').innerHTML = priceHtml;
                    
                    document.getElementById('modalProductDescription').textContent = p.description || 'Sem descrição disponível.';
                    
                    const addToCartBtn = document.getElementById('modalAddToCart');
                    if (p.manage_stock && p.stock_quantity <= 0) {
                        addToCartBtn.disabled = true;
                        addToCartBtn.innerHTML = '<i class="fas fa-times"></i> Esgotado';
                        addToCartBtn.style.opacity = '0.5';
                    } else {
                        addToCartBtn.disabled = false;
                        addToCartBtn.innerHTML = '<i class="fas fa-shopping-cart"></i> Adicionar ao Carrinho';
                        addToCartBtn.style.opacity = '1';
                    }
                    
                    document.getElementById('modalViewProduct').href = `/product.php?id=${productId}`;
                    
                    document.getElementById('quickViewModal').style.display = 'block';
                } else {
                    showAlert('Erro ao carregar produto', 'error');
                }
            } catch (error) {
                showAlert('Erro ao carregar visualização rápida', 'error');
            }
        }

        // Adicionar ao carrinho do modal
        function addToCartFromModal() {
            if (currentProductId) {
                addToCart(currentProductId);
            }
        }

        // Fechar modal
        function closeQuickView() {
            document.getElementById('quickViewModal').style.display = 'none';
            currentProductId = null;
        }

        // Atualizar contador do carrinho
        async function updateCartCount() {
            try {
                const response = await fetch('/api/cart.php?action=count');
                const result = await response.json();
                
                if (result.success) {
                    document.querySelector('.cart-count').textContent = result.count;
                }
            } catch (error) {
                console.error('Erro ao atualizar contador do carrinho');
            }
        }

        // Mostrar alertas
        function showAlert(message, type = 'success') {
            const alert = document.createElement('div');
            alert.className = `alert ${type}`;
            alert.innerHTML = `
                ${message}
                <button onclick="this.parentElement.remove()" style="float: right; background: none; border: none; font-size: 1.2rem; cursor: pointer; margin-left: 1rem;">&times;</button>
            `;
            
            document.body.appendChild(alert);
            
            setTimeout(() => alert.classList.add('show'), 100);
            setTimeout(() => {
                alert.classList.remove('show');
                setTimeout(() => alert.remove(), 300);
            }, 3000);
        }

        // Event listeners
        document.addEventListener('DOMContentLoaded', function() {
            updateCartCount();
            
            // Fechar modal ao clicar fora
            window.onclick = function(event) {
                const modal = document.getElementById('quickViewModal');
                if (event.target === modal) {
                    closeQuickView();
                }
            }
            
            // Fechar modal com ESC
            document.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    closeQuickView();
                }
            });

            // Animações dos cards
            const cards = document.querySelectorAll('.product-card');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                
                setTimeout(() => {
                    card.style.transition = 'all 0.5s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 50);
            });
        });
    </script>
</body>
</html>