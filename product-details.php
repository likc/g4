<?php
require_once 'includes/auth.php';
require_once 'includes/cart.php';

$db = getDB();
$cart = getCart();

// Obter slug do produto da URL
$slug = $_GET['slug'] ?? '';

if (!$slug) {
    header('Location: /products.php');
    exit;
}

// Buscar produto pelo slug
$product = $db->fetch(
    "SELECT p.*, c.name as category_name, c.slug as category_slug
     FROM products p 
     LEFT JOIN categories c ON p.category_id = c.id 
     WHERE p.slug = ? AND p.status = 'active'",
    [$slug]
);

if (!$product) {
    header('Location: /products.php');
    exit;
}

// Buscar imagens do produto
$productImages = $db->fetchAll(
    "SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC",
    [$product['id']]
);

// Buscar produtos relacionados (mesma categoria)
$relatedProducts = $db->fetchAll(
    "SELECT p.*, 
            (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as image
     FROM products p 
     WHERE p.category_id = ? AND p.id != ? AND p.status = 'active' 
     ORDER BY RAND() 
     LIMIT 4",
    [$product['category_id'], $product['id']]
);

// Calcular desconto se houver
$discount = 0;
if ($product['sale_price'] && $product['price'] > $product['sale_price']) {
    $discount = round((($product['price'] - $product['sale_price']) / $product['price']) * 100);
}

// Verificar se é produto novo (criado nos últimos 30 dias)
$isNew = strtotime($product['created_at']) > strtotime('-30 days');

// Meta tags para SEO
$pageTitle = $product['meta_title'] ?: $product['name'] . ' - Gourmeria.jp';
$pageDescription = $product['meta_description'] ?: $product['short_description'] ?: substr(strip_tags($product['description']), 0, 160);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <meta name="description" content="<?= htmlspecialchars($pageDescription) ?>">
    <meta name="keywords" content="chocolate artesanal, <?= htmlspecialchars($product['name']) ?>, <?= htmlspecialchars($product['category_name']) ?>, gourmeria">
    
    <!-- Open Graph -->
    <meta property="og:title" content="<?= htmlspecialchars($product['name']) ?>">
    <meta property="og:description" content="<?= htmlspecialchars($pageDescription) ?>">
    <meta property="og:image" content="<?= !empty($productImages) ? htmlspecialchars($productImages[0]['image_url']) : '' ?>">
    <meta property="og:type" content="product">
    
    <!-- Schema.org -->
    <script type="application/ld+json">
    {
        "@context": "https://schema.org/",
        "@type": "Product",
        "name": "<?= htmlspecialchars($product['name']) ?>",
        "image": "<?= !empty($productImages) ? htmlspecialchars($productImages[0]['image_url']) : '' ?>",
        "description": "<?= htmlspecialchars($pageDescription) ?>",
        "sku": "<?= htmlspecialchars($product['sku']) ?>",
        "category": "<?= htmlspecialchars($product['category_name']) ?>",
        "offers": {
            "@type": "Offer",
            "url": "<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>",
            "priceCurrency": "JPY",
            "price": "<?= $product['sale_price'] ?: $product['price'] ?>",
            "availability": "<?= ($product['manage_stock'] && $product['stock_quantity'] <= 0) ? 'OutOfStock' : 'InStock' ?>",
            "seller": {
                "@type": "Organization",
                "name": "Gourmeria.jp"
            }
        }
    }
    </script>
    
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
        
        .cart-icon {
            position: relative;
        }
        
        .cart-count {
            position: absolute;
            top: -8px;
            right: -8px;
            background: #e74c3c;
            color: white;
            border-radius: 50%;
            padding: 2px 6px;
            font-size: 0.8rem;
            min-width: 18px;
            text-align: center;
        }
        
        /* Main Content */
        main {
            padding: 2rem 0;
        }
        
        .breadcrumb {
            background: white;
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .breadcrumb a {
            color: #d4af37;
            text-decoration: none;
        }
        
        .breadcrumb a:hover {
            text-decoration: underline;
        }
        
        /* Product Details */
        .product-details {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            margin-bottom: 3rem;
        }
        
        .product-main {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0;
        }
        
        .product-gallery {
            position: relative;
            background: #f8f9fa;
        }
        
        .main-image {
            width: 100%;
            height: 500px;
            background: linear-gradient(45deg, #d4af37, #b8941f);
            position: relative;
            overflow: hidden;
        }
        
        .main-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.5s;
            cursor: zoom-in;
        }
        
        .main-image img:hover {
            transform: scale(1.1);
        }
        
        .product-badges {
            position: absolute;
            top: 20px;
            left: 20px;
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            z-index: 10;
        }
        
        .badge {
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-size: 0.9rem;
            font-weight: bold;
            text-transform: uppercase;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
        }
        
        .badge-featured {
            background: #e74c3c;
            color: white;
        }
        
        .badge-sale {
            background: #27ae60;
            color: white;
        }
        
        .badge-new {
            background: #3498db;
            color: white;
        }
        
        .image-thumbnails {
            display: flex;
            gap: 0.5rem;
            padding: 1rem;
            overflow-x: auto;
        }
        
        .thumbnail {
            width: 80px;
            height: 80px;
            border-radius: 8px;
            overflow: hidden;
            cursor: pointer;
            transition: all 0.3s;
            border: 2px solid transparent;
            flex-shrink: 0;
        }
        
        .thumbnail:hover,
        .thumbnail.active {
            border-color: #d4af37;
            transform: scale(1.05);
        }
        
        .thumbnail img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .product-info {
            padding: 3rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        
        .product-category {
            color: #d4af37;
            font-size: 0.9rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 0.5rem;
        }
        
        .product-title {
            font-size: 2.5rem;
            font-weight: bold;
            color: #2c1810;
            margin-bottom: 1rem;
            line-height: 1.2;
        }
        
        .product-description {
            color: #666;
            font-size: 1.1rem;
            line-height: 1.8;
            margin-bottom: 2rem;
        }
        
        .product-price {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .current-price {
            font-size: 2.5rem;
            font-weight: bold;
            color: #d4af37;
        }
        
        .old-price {
            font-size: 1.8rem;
            color: #999;
            text-decoration: line-through;
        }
        
        .discount-badge {
            background: #e74c3c;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-weight: bold;
            font-size: 1.1rem;
        }
        
        .product-meta {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 2rem;
            padding: 1.5rem;
            background: #f8f9fa;
            border-radius: 15px;
        }
        
        .meta-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .meta-label {
            color: #666;
            font-weight: 500;
        }
        
        .meta-value {
            color: #2c1810;
            font-weight: bold;
        }
        
        .stock-status {
            margin-bottom: 2rem;
            padding: 1rem;
            border-radius: 10px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .in-stock {
            background: #d4edda;
            color: #155724;
        }
        
        .low-stock {
            background: #fff3cd;
            color: #856404;
        }
        
        .out-of-stock {
            background: #f8d7da;
            color: #721c24;
        }
        
        .purchase-section {
            background: #f8f9fa;
            padding: 2rem;
            border-radius: 15px;
            margin-bottom: 2rem;
        }
        
        .quantity-selector {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        
        .quantity-label {
            font-weight: 600;
            color: #2c1810;
        }
        
        .quantity-controls {
            display: flex;
            align-items: center;
            background: white;
            border-radius: 10px;
            overflow: hidden;
            border: 2px solid #e1e1e1;
        }
        
        .quantity-btn {
            background: #d4af37;
            color: white;
            border: none;
            width: 40px;
            height: 40px;
            cursor: pointer;
            font-size: 1.2rem;
            transition: all 0.3s;
        }
        
        .quantity-btn:hover {
            background: #b8941f;
        }
        
        .quantity-btn:disabled {
            background: #ccc;
            cursor: not-allowed;
        }
        
        .quantity-input {
            width: 60px;
            height: 40px;
            text-align: center;
            border: none;
            font-weight: bold;
            font-size: 1.1rem;
            background: white;
        }
        
        .purchase-actions {
            display: flex;
            gap: 1rem;
        }
        
        .btn-add-cart {
            flex: 2;
            background: linear-gradient(135deg, #2c1810, #1a0e08);
            color: white;
            border: none;
            padding: 1rem 2rem;
            border-radius: 15px;
            font-size: 1.1rem;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }
        
        .btn-add-cart:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(44, 24, 16, 0.3);
        }
        
        .btn-add-cart:disabled {
            background: #ccc;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .btn-buy-now {
            flex: 1;
            background: linear-gradient(135deg, #d4af37, #b8941f);
            color: white;
            border: none;
            padding: 1rem 2rem;
            border-radius: 15px;
            font-size: 1.1rem;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }
        
        .btn-buy-now:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(212, 175, 55, 0.3);
            color: white;
            text-decoration: none;
        }
        
        /* Product Details Tabs */
        .product-tabs {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            margin-bottom: 3rem;
        }
        
        .tab-headers {
            display: flex;
            background: #f8f9fa;
            border-bottom: 1px solid #e1e1e1;
        }
        
        .tab-header {
            flex: 1;
            padding: 1.5rem;
            text-align: center;
            background: none;
            border: none;
            cursor: pointer;
            color: #666;
            font-weight: 600;
            transition: all 0.3s;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .tab-header:hover,
        .tab-header.active {
            background: #d4af37;
            color: white;
        }
        
        .tab-content {
            padding: 3rem;
        }
        
        .tab-pane {
            display: none;
        }
        
        .tab-pane.active {
            display: block;
        }
        
        /* Related Products */
        .related-products {
            background: white;
            border-radius: 20px;
            padding: 3rem;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
        }
        
        .section-title {
            color: #2c1810;
            font-size: 2rem;
            text-align: center;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }
        
        .products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
        }
        
        .product-card {
            background: #f8f9fa;
            border-radius: 15px;
            overflow: hidden;
            transition: all 0.3s;
            text-decoration: none;
            color: inherit;
        }
        
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(0,0,0,0.15);
            color: inherit;
            text-decoration: none;
        }
        
        .card-image {
            width: 100%;
            height: 200px;
            background: linear-gradient(45deg, #d4af37, #b8941f);
            overflow: hidden;
        }
        
        .card-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s;
        }
        
        .product-card:hover .card-image img {
            transform: scale(1.05);
        }
        
        .card-info {
            padding: 1.5rem;
        }
        
        .card-name {
            font-weight: bold;
            color: #2c1810;
            margin-bottom: 0.5rem;
        }
        
        .card-price {
            color: #d4af37;
            font-weight: bold;
            font-size: 1.1rem;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .product-main {
                grid-template-columns: 1fr;
            }
            
            .main-image {
                height: 300px;
            }
            
            .product-info {
                padding: 2rem;
            }
            
            .product-title {
                font-size: 2rem;
            }
            
            .current-price {
                font-size: 2rem;
            }
            
            .old-price {
                font-size: 1.4rem;
            }
            
            .product-meta {
                grid-template-columns: 1fr;
            }
            
            .purchase-actions {
                flex-direction: column;
            }
            
            .tab-headers {
                flex-wrap: wrap;
            }
            
            .tab-header {
                flex: none;
                min-width: 50%;
            }
            
            .tab-content {
                padding: 2rem;
            }
        }
        
        /* Alerts */
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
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
        </div>
    </header>

    <main>
        <div class="container">
            <!-- Breadcrumb -->
            <div class="breadcrumb">
                <i class="fas fa-home"></i>
                <a href="/">Início</a> /
                <a href="/products.php">Produtos</a> /
                <?php if ($product['category_name']): ?>
                    <a href="/products.php?category=<?= $product['category_id'] ?>"><?= htmlspecialchars($product['category_name']) ?></a> /
                <?php endif; ?>
                <span><?= htmlspecialchars($product['name']) ?></span>
            </div>

            <!-- Product Details -->
            <div class="product-details">
                <div class="product-main">
                    <!-- Product Gallery -->
                    <div class="product-gallery">
                        <div class="main-image">
                            <?php if (!empty($productImages)): ?>
                                <img id="mainImage" src="<?= htmlspecialchars($productImages[0]['image_url']) ?>" 
                                     alt="<?= htmlspecialchars($product['name']) ?>">
                            <?php endif; ?>
                            
                            <div class="product-badges">
                                <?php if ($product['featured']): ?>
                                    <span class="badge badge-featured">Destaque</span>
                                <?php endif; ?>
                                <?php if ($discount > 0): ?>
                                    <span class="badge badge-sale">-<?= $discount ?>%</span>
                                <?php endif; ?>
                                <?php if ($isNew): ?>
                                    <span class="badge badge-new">Novo</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <?php if (count($productImages) > 1): ?>
                            <div class="image-thumbnails">
                                <?php foreach ($productImages as $index => $image): ?>
                                    <div class="thumbnail <?= $index === 0 ? 'active' : '' ?>" 
                                         onclick="changeMainImage('<?= htmlspecialchars($image['image_url']) ?>', this)">
                                        <img src="<?= htmlspecialchars($image['image_url']) ?>" 
                                             alt="<?= htmlspecialchars($image['alt_text'] ?: $product['name']) ?>">
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Product Info -->
                    <div class="product-info">
                        <div class="product-category">
                            <?= htmlspecialchars($product['category_name']) ?>
                        </div>
                        
                        <h1 class="product-title"><?= htmlspecialchars($product['name']) ?></h1>
                        
                        <div class="product-description">
                            <?= htmlspecialchars($product['short_description']) ?>
                        </div>
                        
                        <div class="product-price">
                            <span class="current-price">¥<?= number_format($product['sale_price'] ?: $product['price'], 0) ?></span>
                            <?php if ($product['sale_price']): ?>
                                <span class="old-price">¥<?= number_format($product['price'], 0) ?></span>
                                <span class="discount-badge">-<?= $discount ?>%</span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="product-meta">
                            <div class="meta-item">
                                <span class="meta-label">SKU:</span>
                                <span class="meta-value"><?= htmlspecialchars($product['sku']) ?></span>
                            </div>
                            <?php if ($product['weight']): ?>
                                <div class="meta-item">
                                    <span class="meta-label">Peso:</span>
                                    <span class="meta-value"><?= $product['weight'] ?>kg</span>
                                </div>
                            <?php endif; ?>
                            <?php if ($product['dimensions']): ?>
                                <div class="meta-item">
                                    <span class="meta-label">Dimensões:</span>
                                    <span class="meta-value"><?= htmlspecialchars($product['dimensions']) ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="meta-item">
                                <span class="meta-label">Categoria:</span>
                                <span class="meta-value"><?= htmlspecialchars($product['category_name']) ?></span>
                            </div>
                        </div>
                        
                        <!-- Stock Status -->
                        <?php if ($product['manage_stock']): ?>
                            <div class="stock-status <?= $product['stock_quantity'] > 10 ? 'in-stock' : ($product['stock_quantity'] > 0 ? 'low-stock' : 'out-of-stock') ?>">
                                <?php if ($product['stock_quantity'] > 10): ?>
                                    <i class="fas fa-check-circle"></i> Em estoque (<?= $product['stock_quantity'] ?> unidades)
                                <?php elseif ($product['stock_quantity'] > 0): ?>
                                    <i class="fas fa-exclamation-triangle"></i> Últimas <?= $product['stock_quantity'] ?> unidades
                                <?php else: ?>
                                    <i class="fas fa-times-circle"></i> Fora de estoque
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Purchase Section -->
                        <div class="purchase-section">
                            <div class="quantity-selector">
                                <span class="quantity-label">Quantidade:</span>
                                <div class="quantity-controls">
                                    <button class="quantity-btn" onclick="changeQuantity(-1)">-</button>
                                    <input type="number" id="quantity" class="quantity-input" value="1" min="1" 
                                           max="<?= $product['manage_stock'] ? $product['stock_quantity'] : 99 ?>">
                                    <button class="quantity-btn" onclick="changeQuantity(1)">+</button>
                                </div>
                            </div>
                            
                            <div class="purchase-actions">
                                <button class="btn-add-cart" onclick="addToCart()"
                                        <?= ($product['manage_stock'] && $product['stock_quantity'] <= 0) ? 'disabled' : '' ?>>
                                    <i class="fas fa-cart-plus"></i>
                                    <?= ($product['manage_stock'] && $product['stock_quantity'] <= 0) ? 'Indisponível' : 'Adicionar ao Carrinho' ?>
                                </button>
                                <button class="btn-buy-now" onclick="buyNow()"
                                        <?= ($product['manage_stock'] && $product['stock_quantity'] <= 0) ? 'disabled' : '' ?>>
                                    <i class="fas fa-bolt"></i> Comprar Agora
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Product Tabs -->
            <div class="product-tabs">
                <div class="tab-headers">
                    <button class="tab-header active" onclick="showTab('description')">Descrição</button>
                    <button class="tab-header" onclick="showTab('specifications')">Especificações</button>
                    <button class="tab-header" onclick="showTab('shipping')">Entrega</button>
                </div>
                
                <div class="tab-content">
                    <div id="description" class="tab-pane active">
                        <h3 style="margin-bottom: 1rem; color: #2c1810;">Sobre este produto</h3>
                        <?php if ($product['description']): ?>
                            <div style="line-height: 1.8;">
                                <?= nl2br(htmlspecialchars($product['description'])) ?>
                            </div>
                        <?php else: ?>
                            <p>Delicioso chocolate artesanal japonês feito com ingredientes premium e muito carinho.</p>
                        <?php endif; ?>
                    </div>
                    
                    <div id="specifications" class="tab-pane">
                        <h3 style="margin-bottom: 1rem; color: #2c1810;">Especificações Técnicas</h3>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                            <div><strong>SKU:</strong> <?= htmlspecialchars($product['sku']) ?></div>
                            <?php if ($product['weight']): ?>
                                <div><strong>Peso:</strong> <?= $product['weight'] ?>kg</div>
                            <?php endif; ?>
                            <?php if ($product['dimensions']): ?>
                                <div><strong>Dimensões:</strong> <?= htmlspecialchars($product['dimensions']) ?></div>
                            <?php endif; ?>
                            <div><strong>Categoria:</strong> <?= htmlspecialchars($product['category_name']) ?></div>
                            <div><strong>Origem:</strong> Japão</div>
                            <div><strong>Tipo:</strong> Chocolate Artesanal</div>
                        </div>
                    </div>
                    
                    <div id="shipping" class="tab-pane">
                        <h3 style="margin-bottom: 1rem; color: #2c1810;">Informações de Entrega</h3>
                        <div style="line-height: 1.8;">
                            <p><strong>🚚 Yamato Kuroneko:</strong> Entrega rápida e segura com rastreamento completo.</p>
                            <p><strong>📦 Retirada no Local:</strong> Disponível gratuitamente em nosso ponto de coleta.</p>
                            <p><strong>⏱️ Prazo:</strong> 3-7 dias úteis para entrega via Yamato.</p>
                            <p><strong>📋 Rastreamento:</strong> Código de rastreamento enviado por email.</p>
                            <p><strong>💝 Embalagem:</strong> Produto cuidadosamente embalado para preservar a qualidade.</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Related Products -->
            <?php if (!empty($relatedProducts)): ?>
                <div class="related-products">
                    <h2 class="section-title">
                        <i class="fas fa-heart"></i> Produtos Relacionados
                    </h2>
                    
                    <div class="products-grid">
                        <?php foreach ($relatedProducts as $relatedProduct): ?>
                            <a href="/product-details.php?slug=<?= htmlspecialchars($relatedProduct['slug']) ?>" class="product-card">
                                <div class="card-image">
                                    <?php if ($relatedProduct['image']): ?>
                                        <img src="<?= htmlspecialchars($relatedProduct['image']) ?>" 
                                             alt="<?= htmlspecialchars($relatedProduct['name']) ?>">
                                    <?php endif; ?>
                                </div>
                                <div class="card-info">
                                    <div class="card-name"><?= htmlspecialchars($relatedProduct['name']) ?></div>
                                    <div class="card-price">
                                        ¥<?= number_format($relatedProduct['sale_price'] ?: $relatedProduct['price'], 0) ?>
                                        <?php if ($relatedProduct['sale_price']): ?>
                                            <span style="color: #999; text-decoration: line-through; font-size: 0.9rem; margin-left: 0.5rem;">
                                                ¥<?= number_format($relatedProduct['price'], 0) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script>
        const productId = <?= $product['id'] ?>;
        const maxQuantity = <?= $product['manage_stock'] ? $product['stock_quantity'] : 99 ?>;
        
        // Change main image
        function changeMainImage(imageUrl, thumbnail) {
            document.getElementById('mainImage').src = imageUrl;
            
            // Update active thumbnail
            document.querySelectorAll('.thumbnail').forEach(t => t.classList.remove('active'));
            thumbnail.classList.add('active');
        }
        
        // Change quantity
        function changeQuantity(delta) {
            const quantityInput = document.getElementById('quantity');
            const currentQuantity = parseInt(quantityInput.value);
            const newQuantity = currentQuantity + delta;
            
            if (newQuantity >= 1 && newQuantity <= maxQuantity) {
                quantityInput.value = newQuantity;
            }
        }
        
        // Add to cart
        async function addToCart() {
            const quantity = parseInt(document.getElementById('quantity').value);
            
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
        
        // Buy now
        async function buyNow() {
            await addToCart();
            setTimeout(() => {
                window.location.href = '/cart.php';
            }, 500);
        }
        
        // Show tab
        function showTab(tabName) {
            // Hide all tab panes
            document.querySelectorAll('.tab-pane').forEach(pane => {
                pane.classList.remove('active');
            });
            
            // Remove active class from all headers
            document.querySelectorAll('.tab-header').forEach(header => {
                header.classList.remove('active');
            });
            
            // Show selected tab
            document.getElementById(tabName).classList.add('active');
            event.target.classList.add('active');
        }
        
        // Update cart count
        async function updateCartCount() {
            try {
                const response = await fetch('/api/cart.php?action=count');
                const result = await response.json();
                
                document.querySelector('.cart-count').textContent = result.count;
            } catch (error) {
                console.error('Erro ao atualizar contador do carrinho');
            }
        }
        
        // Show alerts
        function showAlert(message, type = 'success') {
            const alert = document.createElement('div');
            alert.className = `alert ${type}`;
            alert.innerHTML = `
                ${message}
                <button onclick="this.parentElement.remove()" style="float: right; background: none; border: none; font-size: 1.2rem; cursor: pointer;">&times;</button>
            `;
            
            document.body.appendChild(alert);
            
            setTimeout(() => alert.classList.add('show'), 100);
            setTimeout(() => {
                alert.classList.remove('show');
                setTimeout(() => alert.remove(), 300);
            }, 3000);
        }
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            updateCartCount();
            
            // Validate quantity input
            document.getElementById('quantity').addEventListener('input', function() {
                const value = parseInt(this.value);
                if (isNaN(value) || value < 1) {
                    this.value = 1;
                } else if (value > maxQuantity) {
                    this.value = maxQuantity;
                }
            });
        });
        
        // Image zoom functionality
        document.getElementById('mainImage')?.addEventListener('click', function() {
            // Implementar zoom da imagem se necessário
            const imageUrl = this.src;
            const modal = document.createElement('div');
            modal.style.cssText = `
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: rgba(0,0,0,0.9);
                display: flex;
                align-items: center;
                justify-content: center;
                z-index: 10000;
                cursor: pointer;
            `;
            
            const img = document.createElement('img');
            img.src = imageUrl;
            img.style.cssText = `
                max-width: 90%;
                max-height: 90%;
                object-fit: contain;
            `;
            
            modal.appendChild(img);
            document.body.appendChild(modal);
            
            modal.addEventListener('click', () => modal.remove());
        });
    </script>
</body>
</html>