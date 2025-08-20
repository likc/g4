<?php
// cart.php - Carrinho de compras corrigido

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

$auth = getAuth();
$cart = getCart();
$db = getDB();

$message = '';
$error = '';

// Processar ações do carrinho
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'update':
            $productId = intval($_POST['product_id'] ?? 0);
            $quantity = intval($_POST['quantity'] ?? 0);
            
            if ($productId > 0) {
                if ($quantity <= 0) {
                    $result = $cart->removeItem($productId);
                } else {
                    $result = $cart->updateItem($productId, $quantity);
                }
                
                if ($result['success']) {
                    $message = $result['message'];
                } else {
                    $error = $result['message'];
                }
            }
            break;
            
        case 'remove':
            $productId = intval($_POST['product_id'] ?? 0);
            if ($productId > 0) {
                $result = $cart->removeItem($productId);
                if ($result['success']) {
                    $message = $result['message'];
                } else {
                    $error = $result['message'];
                }
            }
            break;
            
        case 'clear':
            $result = $cart->clear();
            if ($result['success']) {
                $message = 'Carrinho limpo com sucesso!';
            } else {
                $error = $result['message'];
            }
            break;
            
        case 'apply_coupon':
            $couponCode = trim($_POST['coupon_code'] ?? '');
            if (!empty($couponCode)) {
                $result = $cart->applyCoupon($couponCode);
                if ($result['success']) {
                    $message = $result['message'];
                } else {
                    $error = $result['message'];
                }
            }
            break;
            
        case 'remove_coupon':
            $result = $cart->removeCoupon();
            if ($result['success']) {
                $message = $result['message'];
            }
            break;
    }
    
    // Redirect para evitar resubmissão
    if (!headers_sent()) {
        header('Location: /cart.php');
        exit;
    }
}

// Buscar itens do carrinho
$cartItems = $cart->getItems();
$itemCount = $cart->getCount();
$subtotal = $cart->getTotal();
$couponDiscount = $cart->getCouponDiscount();
$total = $cart->getFinalTotal();

// Calcular frete estimado
$estimatedShipping = 0;
$freeShippingMinimum = 10000; // ¥10,000 para frete grátis

if ($total < $freeShippingMinimum && !empty($cartItems)) {
    // Calcular peso total
    $totalWeight = 0;
    foreach ($cartItems as $item) {
        $product = $db->fetch("SELECT weight FROM products WHERE id = ?", [$item['product_id']]);
        $weight = $product['weight'] ?? 0.5; // peso padrão 500g
        $totalWeight += $weight * $item['quantity'];
    }
    
    $shippingRate = 2500; // ¥2500 por kg
    $estimatedShipping = max(500, $totalWeight * $shippingRate); // mínimo ¥500
}

$finalTotal = $total + $estimatedShipping;

// Buscar produtos relacionados (sugestões)
$relatedProducts = [];
if (!empty($cartItems)) {
    $categoryIds = [];
    foreach ($cartItems as $item) {
        $product = $db->fetch("SELECT category_id FROM products WHERE id = ?", [$item['product_id']]);
        if ($product && $product['category_id']) {
            $categoryIds[] = $product['category_id'];
        }
    }
    
    if (!empty($categoryIds)) {
        $placeholders = str_repeat('?,', count($categoryIds) - 1) . '?';
        $relatedProducts = $db->fetchAll(
            "SELECT p.*, 
                    (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as image
             FROM products p 
             WHERE p.category_id IN ($placeholders) 
             AND p.status = 'active'
             AND p.id NOT IN (SELECT product_id FROM " . ($auth->isLoggedIn() ? "cart WHERE user_id = " . $auth->getUser()['id'] : "'' WHERE 1=0") . ")
             ORDER BY RAND() 
             LIMIT 4",
            $categoryIds
        );
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Carrinho de Compras - Gourmeria.jp</title>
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
        
        /* Main Content */
        main {
            padding: 2rem 0;
            min-height: 500px;
        }
        
        .page-title {
            font-size: 2.5rem;
            color: #2c1810;
            margin-bottom: 2rem;
            text-align: center;
        }
        
        /* Alerts */
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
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
        
        /* Cart Layout */
        .cart-layout {
            display: grid;
            grid-template-columns: 1fr 350px;
            gap: 2rem;
            margin-bottom: 2rem;
        }
        
        /* Cart Items */
        .cart-items {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .cart-header {
            background: #2c1810;
            color: white;
            padding: 1.5rem;
            font-size: 1.25rem;
            font-weight: bold;
        }
        
        .cart-item {
            display: grid;
            grid-template-columns: 80px 1fr auto auto auto;
            gap: 1rem;
            padding: 1.5rem;
            border-bottom: 1px solid #f8f9fa;
            align-items: center;
        }
        
        .cart-item:last-child {
            border-bottom: none;
        }
        
        .item-image {
            width: 80px;
            height: 80px;
            border-radius: 8px;
            object-fit: cover;
            background: #f8f9fa;
        }
        
        .item-info h3 {
            color: #2c1810;
            margin-bottom: 0.5rem;
            font-size: 1.1rem;
        }
        
        .item-price {
            color: #d4af37;
            font-weight: bold;
        }
        
        .item-original-price {
            color: #999;
            text-decoration: line-through;
            font-size: 0.9rem;
        }
        
        .quantity-controls {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            border: 2px solid #e9ecef;
            border-radius: 5px;
            overflow: hidden;
        }
        
        .quantity-btn {
            background: #f8f9fa;
            border: none;
            padding: 0.5rem;
            cursor: pointer;
            transition: background 0.3s;
            width: 35px;
            height: 35px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .quantity-btn:hover {
            background: #e9ecef;
        }
        
        .quantity-input {
            border: none;
            text-align: center;
            width: 50px;
            padding: 0.5rem;
            font-size: 1rem;
        }
        
        .item-total {
            font-weight: bold;
            color: #2c1810;
            font-size: 1.1rem;
        }
        
        .remove-btn {
            background: #dc3545;
            color: white;
            border: none;
            padding: 0.5rem;
            border-radius: 5px;
            cursor: pointer;
            transition: background 0.3s;
        }
        
        .remove-btn:hover {
            background: #c82333;
        }
        
        /* Cart Summary */
        .cart-summary {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            height: fit-content;
            position: sticky;
            top: 2rem;
        }
        
        .summary-header {
            background: #2c1810;
            color: white;
            padding: 1.5rem;
            font-size: 1.25rem;
            font-weight: bold;
        }
        
        .summary-content {
            padding: 1.5rem;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            padding: 0.75rem 0;
            border-bottom: 1px solid #f8f9fa;
        }
        
        .summary-row:last-child {
            border-bottom: none;
            font-weight: bold;
            font-size: 1.1rem;
            color: #2c1810;
        }
        
        .summary-discount {
            color: #28a745 !important;
        }
        
        .summary-shipping {
            color: #6c757d;
        }
        
        /* Cupom */
        .coupon-section {
            margin: 1.5rem 0;
            padding: 1.5rem;
            background: #f8f9fa;
            border-radius: 8px;
        }
        
        .coupon-form {
            display: flex;
            gap: 0.5rem;
        }
        
        .coupon-input {
            flex: 1;
            padding: 0.75rem;
            border: 2px solid #e9ecef;
            border-radius: 5px;
            font-size: 1rem;
        }
        
        .coupon-input:focus {
            outline: none;
            border-color: #d4af37;
        }
        
        .applied-coupon {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #d4edda;
            padding: 0.75rem;
            border-radius: 5px;
            margin-top: 0.5rem;
        }
        
        .applied-coupon .remove-coupon {
            background: none;
            border: none;
            color: #721c24;
            cursor: pointer;
            padding: 0.25rem;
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
            justify-content: center;
            gap: 0.5rem;
            cursor: pointer;
            transition: background 0.3s;
            font-size: 1rem;
            text-align: center;
            width: 100%;
            margin-bottom: 1rem;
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
        
        .btn-danger {
            background: #dc3545;
        }
        
        .btn-danger:hover {
            background: #c82333;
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
        
        /* Empty Cart */
        .empty-cart {
            text-align: center;
            padding: 4rem 2rem;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .empty-cart i {
            font-size: 4rem;
            color: #ddd;
            margin-bottom: 1rem;
        }
        
        .empty-cart h2 {
            color: #2c1810;
            margin-bottom: 1rem;
        }
        
        .empty-cart p {
            color: #666;
            margin-bottom: 2rem;
        }
        
        /* Related Products */
        .related-products {
            margin-top: 3rem;
        }
        
        .section-title {
            font-size: 2rem;
            color: #2c1810;
            margin-bottom: 2rem;
            text-align: center;
        }
        
        .products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 1.5rem;
        }
        
        .product-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.15);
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
        
        .product-price {
            color: #d4af37;
            font-weight: bold;
            font-size: 1.1rem;
            margin-bottom: 1rem;
        }
        
        .free-shipping-notice {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
            padding: 1rem;
            border-radius: 8px;
            margin: 1rem 0;
            text-align: center;
            font-weight: bold;
        }
        
        .shipping-progress {
            margin: 1rem 0;
        }
        
        .shipping-progress-bar {
            background: #e9ecef;
            height: 8px;
            border-radius: 4px;
            overflow: hidden;
            margin: 0.5rem 0;
        }
        
        .shipping-progress-fill {
            background: linear-gradient(90deg, #d4af37, #f4d03f);
            height: 100%;
            transition: width 0.3s;
        }
        
        /* Responsive Design */
        @media (max-width: 768px) {
            .container {
                padding: 0 0.5rem;
            }
            
            .page-title {
                font-size: 2rem;
            }
            
            .cart-layout {
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            
            .cart-summary {
                order: -1;
                position: static;
            }
            
            .cart-item {
                grid-template-columns: 60px 1fr;
                gap: 1rem;
                grid-template-areas: 
                    "image info"
                    "image price"
                    "controls controls"
                    "total remove";
                padding: 1rem;
            }
            
            .item-image {
                grid-area: image;
                width: 60px;
                height: 60px;
            }
            
            .item-info {
                grid-area: info;
            }
            
            .item-price-mobile {
                grid-area: price;
                margin-top: 0.5rem;
            }
            
            .quantity-controls {
                grid-area: controls;
                justify-self: start;
                margin: 1rem 0;
            }
            
            .item-total {
                grid-area: total;
                justify-self: start;
            }
            
            .remove-btn {
                grid-area: remove;
                justify-self: end;
            }
            
            .header-actions {
                gap: 0.5rem;
            }
            
            .header-actions a {
                padding: 0.5rem;
                font-size: 0.9rem;
            }
            
            .products-grid {
                grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
                gap: 1rem;
            }
            
            .coupon-form {
                flex-direction: column;
            }
            
            .btn {
                padding: 1rem 1.5rem;
                font-size: 1.1rem;
            }
        }
        
        @media (max-width: 480px) {
            .page-title {
                font-size: 1.5rem;
            }
            
            .products-grid {
                grid-template-columns: 1fr;
            }
            
            .cart-item {
                padding: 0.75rem;
            }
            
            .summary-content {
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
                    <a href="/products.php"><i class="fas fa-shopping-bag"></i> Produtos</a>
                    <?php if (isLoggedIn()): ?>
                        <span>Olá, <?= htmlspecialchars(getUser()['name']) ?>!</span>
                        <a href="/account/dashboard.php"><i class="fas fa-user"></i> Conta</a>
                        <?php if (isAdmin()): ?>
                            <a href="/admin/dashboard.php"><i class="fas fa-cogs"></i> Admin</a>
                        <?php endif; ?>
                        <a href="/logout.php"><i class="fas fa-sign-out-alt"></i> Sair</a>
                    <?php else: ?>
                        <a href="/login.php"><i class="fas fa-sign-in-alt"></i> Entrar</a>
                        <a href="/register.php"><i class="fas fa-user-plus"></i> Cadastrar</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </header>

    <main>
        <div class="container">
            <h1 class="page-title">
                <i class="fas fa-shopping-cart"></i> Carrinho de Compras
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

            <?php if (!empty($cartItems)): ?>
                <div class="cart-layout">
                    <!-- Cart Items -->
                    <div class="cart-items">
                        <div class="cart-header">
                            <i class="fas fa-shopping-cart"></i> Seus Produtos (<?= $itemCount ?>)
                        </div>
                        
                        <?php foreach ($cartItems as $item): ?>
                            <div class="cart-item">
                                <!-- Image -->
                                <?php if ($item['image']): ?>
                                    <img src="<?= htmlspecialchars($item['image']) ?>" 
                                         alt="<?= htmlspecialchars($item['name']) ?>" 
                                         class="item-image">
                                <?php else: ?>
                                    <div class="item-image" style="display: flex; align-items: center; justify-content: center; background: #f8f9fa;">
                                        <i class="fas fa-image" style="color: #ddd;"></i>
                                    </div>
                                <?php endif; ?>
                                
                                <!-- Info -->
                                <div class="item-info">
                                    <h3><?= htmlspecialchars($item['name']) ?></h3>
                                    <div class="item-price-mobile">
                                        <span class="item-price">¥<?= number_format($item['price'], 0) ?></span>
                                        <?php if ($item['price'] != $item['original_price']): ?>
                                            <span class="item-original-price">¥<?= number_format($item['original_price'], 0) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <!-- Price (Desktop) -->
                                <div style="display: none;">
                                    <span class="item-price">¥<?= number_format($item['price'], 0) ?></span>
                                    <?php if ($item['price'] != $item['original_price']): ?>
                                        <br><span class="item-original-price">¥<?= number_format($item['original_price'], 0) ?></span>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Quantity Controls -->
                                <form method="POST" class="quantity-controls">
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="product_id" value="<?= $item['product_id'] ?>">
                                    <button type="submit" name="quantity" value="<?= max(1, $item['quantity'] - 1) ?>" class="quantity-btn">
                                        <i class="fas fa-minus"></i>
                                    </button>
                                    <input type="number" name="quantity" value="<?= $item['quantity'] ?>" 
                                           min="1" max="<?= $item['manage_stock'] ? $item['stock_quantity'] : 999 ?>"
                                           class="quantity-input" onchange="this.form.submit()">
                                    <button type="submit" name="quantity" value="<?= $item['quantity'] + 1 ?>" class="quantity-btn"
                                            <?= $item['manage_stock'] && $item['quantity'] >= $item['stock_quantity'] ? 'disabled' : '' ?>>
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </form>
                                
                                <!-- Total -->
                                <div class="item-total">
                                    ¥<?= number_format($item['total'], 0) ?>
                                </div>
                                
                                <!-- Remove -->
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="product_id" value="<?= $item['product_id'] ?>">
                                    <button type="submit" class="remove-btn" 
                                            onclick="return confirm('Remover este produto do carrinho?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Cart Summary -->
                    <div class="cart-summary">
                        <div class="summary-header">
                            <i class="fas fa-calculator"></i> Resumo do Pedido
                        </div>
                        
                        <div class="summary-content">
                            <div class="summary-row">
                                <span>Subtotal:</span>
                                <span>¥<?= number_format($subtotal, 0) ?></span>
                            </div>
                            
                            <?php if ($couponDiscount > 0): ?>
                                <div class="summary-row summary-discount">
                                    <span>Desconto:</span>
                                    <span>-¥<?= number_format($couponDiscount, 0) ?></span>
                                </div>
                            <?php endif; ?>
                            
                            <div class="summary-row summary-shipping">
                                <span>Frete:</span>
                                <span>
                                    <?php if ($estimatedShipping > 0): ?>
                                        ¥<?= number_format($estimatedShipping, 0) ?>
                                    <?php else: ?>
                                        Grátis
                                    <?php endif; ?>
                                </span>
                            </div>
                            
                            <div class="summary-row">
                                <span>Total:</span>
                                <span>¥<?= number_format($finalTotal, 0) ?></span>
                            </div>
                            
                            <!-- Free Shipping Progress -->
                            <?php if ($total < $freeShippingMinimum): ?>
                                <?php 
                                $remaining = $freeShippingMinimum - $total;
                                $progress = ($total / $freeShippingMinimum) * 100;
                                ?>
                                <div class="shipping-progress">
                                    <p style="font-size: 0.9rem; color: #666; margin-bottom: 0.5rem;">
                                        Falta <strong>¥<?= number_format($remaining, 0) ?></strong> para frete grátis!
                                    </p>
                                    <div class="shipping-progress-bar">
                                        <div class="shipping-progress-fill" style="width: <?= min(100, $progress) ?>%"></div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="free-shipping-notice">
                                    <i class="fas fa-check-circle"></i> Você ganhou frete grátis!
                                </div>
                            <?php endif; ?>
                            
                            <!-- Coupon Section -->
                            <div class="coupon-section">
                                <?php if ($couponDiscount > 0): ?>
                                    <div class="applied-coupon">
                                        <span><i class="fas fa-ticket-alt"></i> Cupom aplicado</span>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="action" value="remove_coupon">
                                            <button type="submit" class="remove-coupon">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <form method="POST" class="coupon-form">
                                        <input type="hidden" name="action" value="apply_coupon">
                                        <input type="text" name="coupon_code" class="coupon-input" 
                                               placeholder="Código do cupom" required>
                                        <button type="submit" class="btn" style="width: auto; margin: 0;">
                                            Aplicar
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Action Buttons -->
                            <a href="/checkout.php" class="btn">
                                <i class="fas fa-credit-card"></i> Finalizar Compra
                            </a>
                            
                            <a href="/products.php" class="btn btn-outline">
                                <i class="fas fa-arrow-left"></i> Continuar Comprando
                            </a>
                            
                            <form method="POST" style="margin-top: 1rem;">
                                <input type="hidden" name="action" value="clear">
                                <button type="submit" class="btn btn-danger" 
                                        onclick="return confirm('Limpar todo o carrinho?')">
                                    <i class="fas fa-trash"></i> Limpar Carrinho
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Related Products -->
                <?php if (!empty($relatedProducts)): ?>
                    <section class="related-products">
                        <h2 class="section-title">Você também pode gostar</h2>
                        <div class="products-grid">
                            <?php foreach ($relatedProducts as $product): ?>
                                <div class="product-card">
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
                                        <h3 class="product-name"><?= htmlspecialchars($product['name']) ?></h3>
                                        <div class="product-price">
                                            ¥<?= number_format($product['sale_price'] ?: $product['price'], 0) ?>
                                            <?php if ($product['sale_price'] && $product['sale_price'] < $product['price']): ?>
                                                <span style="color: #999; text-decoration: line-through; font-size: 0.9rem; margin-left: 0.5rem;">
                                                    ¥<?= number_format($product['price'], 0) ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <button onclick="addToCart(<?= $product['id'] ?>)" class="btn">
                                            <i class="fas fa-plus"></i> Adicionar
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>

            <?php else: ?>
                <!-- Empty Cart -->
                <div class="empty-cart">
                    <i class="fas fa-shopping-cart"></i>
                    <h2>Seu carrinho está vazio</h2>
                    <p>Que tal explorar nossos deliciosos chocolates artesanais?</p>
                    <a href="/products.php" class="btn">
                        <i class="fas fa-shopping-bag"></i> Explorar Produtos
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script>
        // Adicionar produto ao carrinho (para produtos relacionados)
        async function addToCart(productId) {
            try {
                const response = await fetch('/api/cart.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        action: 'add',
                        product_id: productId,
                        quantity: 1
                    })
                });
                
                const result = await response.json();
                
                if (result.success) {
                    location.reload(); // Recarregar para mostrar o novo item
                } else {
                    alert(result.message || 'Erro ao adicionar produto');
                }
            } catch (error) {
                alert('Erro ao adicionar produto ao carrinho');
            }
        }
        
        // Auto-submit quantity forms on change (mobile)
        document.addEventListener('DOMContentLoaded', function() {
            const quantityInputs = document.querySelectorAll('.quantity-input');
            quantityInputs.forEach(input => {
                let timeout;
                input.addEventListener('input', function() {
                    clearTimeout(timeout);
                    timeout = setTimeout(() => {
                        this.form.submit();
                    }, 1000); // Submit after 1 second of no typing
                });
            });
            
            // Remove alerts after 3 seconds
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.opacity = '0';
                    alert.style.transform = 'translateY(-20px)';
                    setTimeout(() => alert.remove(), 300);
                }, 3000);
            });
        });
    </script>
</body>
</html>