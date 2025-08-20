<?php
require_once 'includes/auth.php';
require_once 'includes/cart.php';

$db = getDB();
$cart = getCart();

// Buscar produtos em destaque
$featuredProducts = $db->fetchAll(
    "SELECT p.*, 
            (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as image
     FROM products p 
     WHERE p.featured = 1 AND p.status = 'active' 
     ORDER BY p.created_at DESC 
     LIMIT 8"
);

// Buscar categorias
$categories = $db->fetchAll(
    "SELECT * FROM categories WHERE status = 'active' AND parent_id IS NULL ORDER BY sort_order, name"
);

// Buscar produtos mais vendidos (simulado por enquanto)
$bestSellers = $db->fetchAll(
    "SELECT p.*, 
            (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as image
     FROM products p 
     WHERE p.status = 'active' 
     ORDER BY RAND() 
     LIMIT 4"
);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gourmeria.jp - Chocolates Artesanais do Japão</title>
    <meta name="description" content="Chocolates artesanais japoneses de alta qualidade. Entregas para todo o Brasil com ingredientes premium do Japão.">
    
    <!-- CSS -->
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
        
        .header-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .logo {
            font-size: 2rem;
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
        
        /* Navigation */
        nav {
            background: rgba(0,0,0,0.1);
            padding: 0.5rem 0;
            border-radius: 8px;
        }
        
        nav ul {
            list-style: none;
            display: flex;
            justify-content: center;
            gap: 2rem;
        }
        
        nav a {
            color: white;
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            transition: all 0.3s;
        }
        
        nav a:hover {
            background: #d4af37;
            color: #2c1810;
        }
        
        /* Hero Section */
        .hero {
            background: linear-gradient(rgba(44,24,16,0.7), rgba(44,24,16,0.7)), 
                        url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 600"><rect fill="%23d4af37" width="1200" height="600"/><path fill="%235d3a2b" d="M0,400 Q300,200 600,400 T1200,400 V600 H0 Z"/></svg>');
            background-size: cover;
            background-position: center;
            color: white;
            padding: 4rem 0;
            text-align: center;
        }
        
        .hero h1 {
            font-size: 3.5rem;
            margin-bottom: 1rem;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.5);
        }
        
        .hero p {
            font-size: 1.3rem;
            margin-bottom: 2rem;
            opacity: 0.9;
        }
        
        .btn {
            display: inline-block;
            padding: 1rem 2rem;
            background: #d4af37;
            color: #2c1810;
            text-decoration: none;
            border-radius: 50px;
            font-weight: bold;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
        }
        
        .btn:hover {
            background: #b8941f;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        
        /* Sections */
        .section {
            padding: 4rem 0;
        }
        
        .section-title {
            text-align: center;
            font-size: 2.5rem;
            margin-bottom: 3rem;
            color: #2c1810;
        }
        
        /* Product Grid */
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 2rem;
            margin-bottom: 2rem;
        }
        
        .product-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: all 0.3s;
            position: relative;
        }
        
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        
        .product-image {
            width: 100%;
            height: 250px;
            background: linear-gradient(45deg, #d4af37, #b8941f);
            position: relative;
            overflow: hidden;
        }
        
        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .product-badge {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #e74c3c;
            color: white;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
        }
        
        .product-info {
            padding: 1.5rem;
        }
        
        .product-name {
            font-size: 1.2rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
            color: #2c1810;
        }
        
        .product-price {
            font-size: 1.5rem;
            color: #d4af37;
            font-weight: bold;
            margin-bottom: 1rem;
        }
        
        .product-price .old-price {
            font-size: 1rem;
            color: #999;
            text-decoration: line-through;
            margin-left: 0.5rem;
        }
        
        .add-to-cart {
            width: 100%;
            background: #2c1810;
            color: white;
            border: none;
            padding: 0.8rem;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
            font-weight: bold;
        }
        
        .add-to-cart:hover {
            background: #1a0e08;
        }
        
        /* Categories */
        .categories-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
        }
        
        .category-card {
            background: white;
            padding: 2rem;
            border-radius: 15px;
            text-align: center;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: all 0.3s;
            text-decoration: none;
            color: #333;
        }
        
        .category-card:hover {
            transform: translateY(-5px);
            color: #333;
            text-decoration: none;
        }
        
        .category-icon {
            font-size: 3rem;
            color: #d4af37;
            margin-bottom: 1rem;
        }
        
        /* Footer */
        footer {
            background: #2c1810;
            color: white;
            padding: 3rem 0 1rem;
        }
        
        .footer-content {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
            margin-bottom: 2rem;
        }
        
        .footer-section h3 {
            color: #d4af37;
            margin-bottom: 1rem;
        }
        
        .footer-section a {
            color: white;
            text-decoration: none;
            display: block;
            margin-bottom: 0.5rem;
            transition: color 0.3s;
        }
        
        .footer-section a:hover {
            color: #d4af37;
        }
        
        .footer-bottom {
            text-align: center;
            padding-top: 2rem;
            border-top: 1px solid #5d3a2b;
            opacity: 0.8;
        }
        
        /* Newsletter */
        .newsletter {
            background: linear-gradient(135deg, #d4af37, #b8941f);
            color: #2c1810;
            text-align: center;
        }
        
        .newsletter-form {
            display: flex;
            justify-content: center;
            gap: 1rem;
            margin-top: 2rem;
            max-width: 500px;
            margin-left: auto;
            margin-right: auto;
        }
        
        .newsletter-form input {
            flex: 1;
            padding: 1rem;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
        }
        
        .newsletter-form button {
            background: #2c1810;
            color: white;
            border: none;
            padding: 1rem 2rem;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
            transition: background 0.3s;
        }
        
        .newsletter-form button:hover {
            background: #1a0e08;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .header-top {
                flex-direction: column;
                gap: 1rem;
            }
            
            nav ul {
                flex-wrap: wrap;
                justify-content: center;
            }
            
            .hero h1 {
                font-size: 2.5rem;
            }
            
            .newsletter-form {
                flex-direction: column;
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
            <div class="header-top">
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
                    <li><a href="/products.php"><i class="fas fa-shopping-bag"></i> Produtos</a></li>
                    <?php foreach ($categories as $category): ?>
                        <li><a href="/category.php?slug=<?= $category['slug'] ?>"><?= htmlspecialchars($category['name']) ?></a></li>
                    <?php endforeach; ?>
                    <li><a href="/about.php"><i class="fas fa-info-circle"></i> Sobre</a></li>
                    <li><a href="/contact.php"><i class="fas fa-envelope"></i> Contato</a></li>
                </ul>
            </nav>
        </div>
    </header>

    <main>
        <!-- Hero Section -->
        <section class="hero">
            <div class="container">
                <h1>Chocolates Artesanais do Japão</h1>
                <p>Sabores únicos e ingredientes premium, direto do coração do Japão para o Brasil</p>
                <a href="/products.php" class="btn">Explorar Produtos</a>
            </div>
        </section>

        <!-- Featured Products -->
        <?php if ($featuredProducts): ?>
        <section class="section">
            <div class="container">
                <h2 class="section-title">Produtos em Destaque</h2>
                <div class="product-grid">
                    <?php foreach ($featuredProducts as $product): ?>
                    <div class="product-card">
                        <div class="product-image">
                            <?php if ($product['image']): ?>
                                <img src="<?= htmlspecialchars($product['image']) ?>" alt="<?= htmlspecialchars($product['name']) ?>">
                            <?php endif; ?>
                            <?php if ($product['sale_price']): ?>
                                <div class="product-badge">Oferta</div>
                            <?php endif; ?>
                        </div>
                        <div class="product-info">
                            <h3 class="product-name"><?= htmlspecialchars($product['name']) ?></h3>
                            <div class="product-price">
                                ¥<?= number_format($product['sale_price'] ?: $product['price'], 0) ?>
                                <?php if ($product['sale_price']): ?>
                                    <span class="old-price">¥<?= number_format($product['price'], 0) ?></span>
                                <?php endif; ?>
                            </div>
                            <button class="add-to-cart" onclick="addToCart(<?= $product['id'] ?>)">
                                <i class="fas fa-cart-plus"></i> Adicionar ao Carrinho
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div style="text-align: center;">
                    <a href="/products.php" class="btn">Ver Todos os Produtos</a>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <!-- Categories -->
        <section class="section" style="background: #f8f8f8;">
            <div class="container">
                <h2 class="section-title">Nossas Categorias</h2>
                <div class="categories-grid">
                    <?php 
                    $categoryIcons = [
                        'chocolates' => 'fas fa-cookie-bite',
                        'bombons' => 'fas fa-heart',
                        'truffas' => 'fas fa-circle',
                        'barras' => 'fas fa-bars',
                        'presentes' => 'fas fa-gift'
                    ];
                    ?>
                    <?php foreach ($categories as $category): ?>
                    <a href="/category.php?slug=<?= $category['slug'] ?>" class="category-card">
                        <div class="category-icon">
                            <i class="<?= $categoryIcons[$category['slug']] ?? 'fas fa-cookie' ?>"></i>
                        </div>
                        <h3><?= htmlspecialchars($category['name']) ?></h3>
                        <p><?= htmlspecialchars($category['description']) ?></p>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <!-- Newsletter -->
        <section class="section newsletter">
            <div class="container">
                <h2 class="section-title">Fique por Dentro das Novidades</h2>
                <p>Receba ofertas exclusivas e novidades sobre nossos chocolates artesanais</p>
                <form class="newsletter-form" onsubmit="subscribeNewsletter(event)">
                    <input type="email" name="email" placeholder="Seu melhor e-mail" required>
                    <button type="submit"><i class="fas fa-paper-plane"></i> Inscrever-se</button>
                </form>
            </div>
        </section>
    </main>

    <footer>
        <div class="container">
            <div class="footer-content">
                <div class="footer-section">
                    <h3>Gourmeria.jp</h3>
                    <p>Chocolates artesanais japoneses de alta qualidade, feitos com ingredientes premium e muito carinho.</p>
                    <div style="margin-top: 1rem;">
                        <i class="fas fa-map-marker-alt"></i> Japão<br>
                        <i class="fas fa-envelope"></i> contato@gourmeria.jp<br>
                        <i class="fas fa-phone"></i> +81-XX-XXXX-XXXX
                    </div>
                </div>
                <div class="footer-section">
                    <h3>Links Rápidos</h3>
                    <a href="/products.php">Produtos</a>
                    <a href="/about.php">Sobre Nós</a>
                    <a href="/shipping.php">Envio e Entrega</a>
                    <a href="/faq.php">FAQ</a>
                    <a href="/contact.php">Contato</a>
                </div>
                <div class="footer-section">
                    <h3>Atendimento</h3>
                    <a href="/account/orders.php">Meus Pedidos</a>
                    <a href="/account/profile.php">Minha Conta</a>
                    <a href="/returns.php">Trocas e Devoluções</a>
                    <a href="/privacy.php">Política de Privacidade</a>
                    <a href="/terms.php">Termos de Uso</a>
                </div>
                <div class="footer-section">
                    <h3>Formas de Pagamento</h3>
                    <p><i class="fab fa-cc-paypal"></i> PayPal</p>
                    <p><i class="fas fa-credit-card"></i> Skrill</p>
                    <p><i class="fas fa-university"></i> Transferência Bancária</p>
                    <p><i class="fas fa-truck"></i> Frete Customizável</p>
                    <p><i class="fas fa-store"></i> Retirada Gratuita</p>
                </div>
            </div>
            <div class="footer-bottom">
                <p>&copy; 2025 Gourmeria.jp - Todos os direitos reservados.</p>
            </div>
        </div>
    </footer>

    <!-- Scripts -->
    <script>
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
        
        // Newsletter
        async function subscribeNewsletter(event) {
            event.preventDefault();
            const formData = new FormData(event.target);
            
            try {
                const response = await fetch('/api/newsletter.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    showAlert('Inscrição realizada com sucesso!', 'success');
                    event.target.reset();
                } else {
                    showAlert(result.message, 'error');
                }
            } catch (error) {
                showAlert('Erro ao realizar inscrição', 'error');
            }
        }
        
        // Atualizar contador do carrinho
        async function updateCartCount() {
            try {
                const response = await fetch('/api/cart.php?action=count');
                const result = await response.json();
                
                document.querySelector('.cart-count').textContent = result.count;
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
                <button onclick="this.parentElement.remove()" style="float: right; background: none; border: none; font-size: 1.2rem; cursor: pointer;">&times;</button>
            `;
            
            document.body.appendChild(alert);
            
            setTimeout(() => alert.classList.add('show'), 100);
            setTimeout(() => {
                alert.classList.remove('show');
                setTimeout(() => alert.remove(), 300);
            }, 3000);
        }
        
        // Inicialização
        document.addEventListener('DOMContentLoaded', function() {
            updateCartCount();
        });
    </script>
</body>
</html>