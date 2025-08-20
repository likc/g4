<?php
require_once 'includes/auth.php';
require_once 'includes/cart.php';

$auth = getAuth();
$cart = getCart();

// Verificar se há itens no carrinho
$cartItems = $cart->getItems();
if (empty($cartItems)) {
    header('Location: /cart.php');
    exit;
}

$db = getDB();
$user = null;
$addresses = [];

// Se usuário estiver logado, buscar endereços
if ($auth->isLoggedIn()) {
    $userId = $auth->getUser()['id'];
    $user = $db->fetch("SELECT * FROM users WHERE id = ?", [$userId]);
    $addresses = $db->fetchAll("SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, created_at DESC", [$userId]);
}

$subtotal = $cart->getTotal();
$discount = $cart->getCouponDiscount();
$appliedCoupon = isset($_SESSION['coupon']) ? $_SESSION['coupon'] : null;

// Calcular frete baseado no método selecionado
$shippingCost = 0;
$shippingMethod = $_POST['shipping_method'] ?? 'pickup';

if ($shippingMethod === 'yamato') {
    // Calcular frete baseado no peso/valor (simulação)
    $settings = $db->fetch("SELECT setting_value FROM site_settings WHERE setting_key = 'shipping_cost_per_kg'");
    $costPerKg = $settings ? $settings['setting_value'] : 2500;
    
    // Estimar peso baseado no número de itens (250g por item em média)
    $estimatedWeight = count($cartItems) * 0.25; // kg
    $shippingCost = ceil($estimatedWeight) * $costPerKg;
    
    // Verificar frete grátis
    $freeShippingMinimum = $db->fetch("SELECT setting_value FROM site_settings WHERE setting_key = 'free_shipping_minimum'");
    if ($freeShippingMinimum && $subtotal >= $freeShippingMinimum['setting_value']) {
        $shippingCost = 0;
    }
}

$total = $subtotal - $discount + $shippingCost;

// Processar checkout
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['place_order'])) {
    $errors = [];
    
    // Validar dados do formulário
    $customerData = [
        'name' => trim($_POST['customer_name'] ?? ''),
        'email' => trim($_POST['customer_email'] ?? ''),
        'phone' => trim($_POST['customer_phone'] ?? ''),
        'cpf' => trim($_POST['customer_cpf'] ?? '')
    ];
    
    $shippingAddress = [
        'name' => trim($_POST['shipping_name'] ?? ''),
        'zip_code' => trim($_POST['shipping_zip'] ?? ''),
        'address' => trim($_POST['shipping_address'] ?? ''),
        'number' => trim($_POST['shipping_number'] ?? ''),
        'complement' => trim($_POST['shipping_complement'] ?? ''),
        'neighborhood' => trim($_POST['shipping_neighborhood'] ?? ''),
        'city' => trim($_POST['shipping_city'] ?? ''),
        'state' => trim($_POST['shipping_state'] ?? ''),
        'country' => trim($_POST['shipping_country'] ?? 'Japan')
    ];
    
    $paymentMethod = $_POST['payment_method'] ?? '';
    $shippingMethod = $_POST['shipping_method'] ?? '';
    
    // Validações básicas
    if (!$customerData['name'] || !$customerData['email']) {
        $errors[] = 'Nome e email são obrigatórios';
    }
    
    if ($shippingMethod === 'yamato') {
        if (!$shippingAddress['name'] || !$shippingAddress['zip_code'] || !$shippingAddress['address']) {
            $errors[] = 'Dados de endereço são obrigatórios para entrega';
        }
    }
    
    if (!in_array($paymentMethod, ['skrill', 'paypay', 'bank_transfer'])) {
        $errors[] = 'Método de pagamento inválido';
    }
    
    if (!in_array($shippingMethod, ['pickup', 'yamato'])) {
        $errors[] = 'Método de entrega inválido';
    }
    
    if (empty($errors)) {
        try {
            $db->beginTransaction();
            
            // Gerar número do pedido
            $orderNumber = 'GJP' . date('Ymd') . sprintf('%04d', rand(1000, 9999));
            
            // Criar usuário se não estiver logado
            $customerId = null;
            if ($auth->isLoggedIn()) {
                $customerId = $auth->getUser()['id'];
            } else {
                // Verificar se email já existe
                $existingUser = $db->fetch("SELECT id FROM users WHERE email = ?", [$customerData['email']]);
                if ($existingUser) {
                    $customerId = $existingUser['id'];
                } else {
                    // Criar novo usuário
                    $customerId = $db->insert('users', [
                        'name' => $customerData['name'],
                        'email' => $customerData['email'],
                        'phone' => $customerData['phone'],
                        'cpf' => $customerData['cpf'],
                        'password' => password_hash(uniqid(), PASSWORD_DEFAULT), // Senha temporária
                        'role' => 'customer'
                    ]);
                }
            }
            
            // Criar pedido
            $orderData = [
                'order_number' => $orderNumber,
                'user_id' => $customerId,
                'status' => 'pending',
                'payment_method' => $paymentMethod,
                'payment_status' => 'pending',
                'shipping_method' => $shippingMethod,
                'shipping_cost' => $shippingCost,
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'total_amount' => $total,
                'coupon_code' => $appliedCoupon ? $appliedCoupon['code'] : null,
                'shipping_address' => json_encode($shippingAddress),
                'billing_address' => json_encode($shippingAddress) // Assumindo mesmo endereço
            ];
            
            $orderId = $db->insert('orders', $orderData);
            
            // Adicionar itens do pedido
            foreach ($cartItems as $item) {
                $db->insert('order_items', [
                    'order_id' => $orderId,
                    'product_id' => $item['product_id'],
                    'product_name' => $item['name'],
                    'product_sku' => 'SKU-' . $item['product_id'], // Assumindo SKU baseado no ID
                    'quantity' => $item['quantity'],
                    'price' => $item['price'],
                    'total' => $item['total']
                ]);
                
                // Atualizar estoque
                $db->query(
                    "UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND manage_stock = 1",
                    [$item['quantity'], $item['product_id']]
                );
            }
            
            // Atualizar uso do cupom
            if ($appliedCoupon) {
                $db->query(
                    "UPDATE coupons SET used_count = used_count + 1 WHERE code = ?",
                    [$appliedCoupon['code']]
                );
            }
            
            $db->commit();
            
            // Limpar carrinho
            $cart->clear();
            unset($_SESSION['coupon']);
            
            // Redirecionar para página de sucesso
            header('Location: /order-success.php?order=' . $orderNumber);
            exit;
            
        } catch (Exception $e) {
            $db->rollback();
            $errors[] = 'Erro ao processar pedido. Tente novamente.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finalizar Compra - Gourmeria.jp</title>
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
        
        .checkout-steps {
            display: flex;
            gap: 2rem;
            align-items: center;
        }
        
        .step {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            opacity: 0.5;
        }
        
        .step.active {
            opacity: 1;
            color: #d4af37;
        }
        
        .step.completed {
            opacity: 1;
            color: #27ae60;
        }
        
        main {
            padding: 2rem 0;
        }
        
        .page-title {
            text-align: center;
            margin-bottom: 2rem;
        }
        
        .page-title h1 {
            color: #2c1810;
            font-size: 2.5rem;
            margin-bottom: 0.5rem;
        }
        
        .checkout-content {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 2rem;
        }
        
        .checkout-form {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        
        .section {
            margin-bottom: 2rem;
            padding-bottom: 2rem;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .section:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }
        
        .section-title {
            color: #2c1810;
            font-size: 1.3rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        .form-group {
            margin-bottom: 1rem;
        }
        
        .form-group.full-width {
            grid-column: 1 / -1;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: #333;
            font-weight: 500;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 0.8rem;
            border: 2px solid #e1e1e1;
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s;
            background: #f8f9fa;
        }
        
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #d4af37;
            background: white;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }
        
        .radio-group {
            display: grid;
            gap: 1rem;
        }
        
        .radio-option {
            display: flex;
            align-items: center;
            padding: 1rem;
            border: 2px solid #e1e1e1;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .radio-option:hover {
            border-color: #d4af37;
        }
        
        .radio-option input[type="radio"] {
            margin-right: 1rem;
            width: auto;
        }
        
        .radio-option.selected {
            border-color: #d4af37;
            background: #fef9e7;
        }
        
        .option-content {
            flex: 1;
        }
        
        .option-title {
            font-weight: bold;
            color: #2c1810;
            margin-bottom: 0.5rem;
        }
        
        .option-description {
            color: #666;
            font-size: 0.9rem;
        }
        
        .option-price {
            font-weight: bold;
            color: #d4af37;
        }
        
        .payment-icons {
            display: flex;
            gap: 0.5rem;
            margin-top: 0.5rem;
        }
        
        .payment-icons i {
            font-size: 1.5rem;
            color: #666;
        }
        
        .address-selector {
            margin-bottom: 1rem;
        }
        
        .address-card {
            border: 2px solid #e1e1e1;
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 1rem;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .address-card:hover {
            border-color: #d4af37;
        }
        
        .address-card.selected {
            border-color: #d4af37;
            background: #fef9e7;
        }
        
        .address-card input[type="radio"] {
            margin-right: 1rem;
        }
        
        .new-address-toggle {
            color: #d4af37;
            text-decoration: none;
            font-weight: 500;
            cursor: pointer;
        }
        
        .new-address-toggle:hover {
            text-decoration: underline;
        }
        
        .new-address-form {
            display: none;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid #f0f0f0;
        }
        
        .order-summary {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            height: fit-content;
            position: sticky;
            top: 20px;
        }
        
        .summary-title {
            color: #2c1810;
            font-size: 1.5rem;
            margin-bottom: 1.5rem;
            text-align: center;
        }
        
        .order-items {
            margin-bottom: 1.5rem;
        }
        
        .order-item {
            display: flex;
            gap: 1rem;
            margin-bottom: 1rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .order-item:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }
        
        .item-image {
            width: 60px;
            height: 60px;
            background: linear-gradient(45deg, #d4af37, #b8941f);
            border-radius: 8px;
            overflow: hidden;
        }
        
        .item-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .item-details {
            flex: 1;
        }
        
        .item-name {
            font-weight: 500;
            color: #2c1810;
            font-size: 0.9rem;
            margin-bottom: 0.25rem;
        }
        
        .item-quantity {
            color: #666;
            font-size: 0.8rem;
        }
        
        .item-price {
            color: #d4af37;
            font-weight: bold;
            font-size: 0.9rem;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
            padding-bottom: 0.5rem;
        }
        
        .summary-row.total {
            border-top: 2px solid #f0f0f0;
            padding-top: 1rem;
            margin-top: 1rem;
            font-weight: bold;
            font-size: 1.2rem;
            color: #2c1810;
        }
        
        .place-order-btn {
            width: 100%;
            background: linear-gradient(135deg, #d4af37, #b8941f);
            color: white;
            border: none;
            padding: 1rem;
            border-radius: 10px;
            font-size: 1.1rem;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 1rem;
        }
        
        .place-order-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(212, 175, 55, 0.3);
        }
        
        .place-order-btn:disabled {
            background: #ccc;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .security-info {
            text-align: center;
            margin-top: 1rem;
            font-size: 0.9rem;
            color: #666;
        }
        
        .security-info i {
            color: #27ae60;
            margin-right: 0.5rem;
        }
        
        .error-alert {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }
        
        .loading {
            display: none;
            text-align: center;
            padding: 2rem;
        }
        
        .loading i {
            font-size: 2rem;
            color: #d4af37;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        @media (max-width: 768px) {
            .checkout-content {
                grid-template-columns: 1fr;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .checkout-steps {
                display: none;
            }
        }
    </style>
</head>
<body>
    <header>
        <div class="container">
            <div class="header-content">
                <a href="/" class="logo">Gourmeria.jp</a>
                <div class="checkout-steps">
                    <div class="step completed">
                        <i class="fas fa-shopping-cart"></i>
                        <span>Carrinho</span>
                    </div>
                    <div class="step active">
                        <i class="fas fa-credit-card"></i>
                        <span>Checkout</span>
                    </div>
                    <div class="step">
                        <i class="fas fa-check-circle"></i>
                        <span>Confirmação</span>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main>
        <div class="container">
            <div class="page-title">
                <h1><i class="fas fa-credit-card"></i> Finalizar Compra</h1>
                <p>Revise seus dados e finalize seu pedido</p>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="error-alert">
                    <strong>Erro ao processar pedido:</strong>
                    <ul style="margin-top: 0.5rem; margin-left: 1rem;">
                        <?php foreach ($errors as $error): ?>
                            <li><?= htmlspecialchars($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" id="checkoutForm">
                <div class="checkout-content">
                    <div class="checkout-form">
                        <!-- Dados do Cliente -->
                        <div class="section">
                            <h3 class="section-title">
                                <i class="fas fa-user"></i> Dados do Cliente
                            </h3>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="customer_name">Nome Completo *</label>
                                    <input type="text" id="customer_name" name="customer_name" 
                                           value="<?= htmlspecialchars($user['name'] ?? $_POST['customer_name'] ?? '') ?>" required>
                                </div>
                                <div class="form-group">
                                    <label for="customer_email">E-mail *</label>
                                    <input type="email" id="customer_email" name="customer_email" 
                                           value="<?= htmlspecialchars($user['email'] ?? $_POST['customer_email'] ?? '') ?>" required>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="customer_phone">Telefone</label>
                                    <input type="tel" id="customer_phone" name="customer_phone" 
                                           value="<?= htmlspecialchars($user['phone'] ?? $_POST['customer_phone'] ?? '') ?>">
                                </div>
                                <div class="form-group">
                                    <label for="customer_cpf">CPF (para entrega no Brasil)</label>
                                    <input type="text" id="customer_cpf" name="customer_cpf" 
                                           value="<?= htmlspecialchars($user['cpf'] ?? $_POST['customer_cpf'] ?? '') ?>">
                                </div>
                            </div>
                        </div>

                        <!-- Método de Entrega -->
                        <div class="section">
                            <h3 class="section-title">
                                <i class="fas fa-truck"></i> Método de Entrega
                            </h3>
                            
                            <div class="radio-group">
                                <label class="radio-option" onclick="selectShippingMethod('pickup')">
                                    <input type="radio" name="shipping_method" value="pickup" 
                                           <?= ($shippingMethod === 'pickup') ? 'checked' : '' ?>>
                                    <div class="option-content">
                                        <div class="option-title">Retirada no Local</div>
                                        <div class="option-description">Retire seu pedido em nosso ponto de coleta</div>
                                        <div class="option-price">Grátis</div>
                                    </div>
                                </label>
                                
                                <label class="radio-option" onclick="selectShippingMethod('yamato')">
                                    <input type="radio" name="shipping_method" value="yamato" 
                                           <?= ($shippingMethod === 'yamato') ? 'checked' : '' ?>>
                                    <div class="option-content">
                                        <div class="option-title">Yamato Kuroneko</div>
                                        <div class="option-description">Entrega via Yamato Transport com rastreamento</div>
                                        <div class="option-price" id="shipping-price">
                                            <?php if ($shippingCost > 0): ?>
                                                ¥<?= number_format($shippingCost, 0) ?>
                                            <?php else: ?>
                                                Grátis
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- Endereço de Entrega -->
                        <div class="section" id="shipping-address-section" style="<?= ($shippingMethod === 'pickup') ? 'display: none;' : '' ?>">
                            <h3 class="section-title">
                                <i class="fas fa-map-marker-alt"></i> Endereço de Entrega
                            </h3>
                            
                            <?php if (!empty($addresses)): ?>
                                <div class="address-selector">
                                    <?php foreach ($addresses as $address): ?>
                                        <label class="address-card">
                                            <input type="radio" name="existing_address" value="<?= $address['id'] ?>">
                                            <div>
                                                <strong><?= htmlspecialchars($address['name']) ?></strong><br>
                                                <?= htmlspecialchars($address['address']) ?>, <?= htmlspecialchars($address['number']) ?><br>
                                                <?= htmlspecialchars($address['neighborhood']) ?> - <?= htmlspecialchars($address['city']) ?><br>
                                                <?= htmlspecialchars($address['zip_code']) ?> - <?= htmlspecialchars($address['state']) ?>
                                            </div>
                                        </label>
                                    <?php endforeach; ?>
                                    
                                    <a href="#" class="new-address-toggle" onclick="toggleNewAddress()">
                                        <i class="fas fa-plus"></i> Usar novo endereço
                                    </a>
                                </div>
                            <?php endif; ?>
                            
                            <div class="new-address-form" id="new-address-form" <?= empty($addresses) ? 'style="display: block;"' : '' ?>>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="shipping_name">Nome do Destinatário *</label>
                                        <input type="text" id="shipping_name" name="shipping_name" 
                                               value="<?= htmlspecialchars($_POST['shipping_name'] ?? '') ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="shipping_zip">CEP *</label>
                                        <input type="text" id="shipping_zip" name="shipping_zip" 
                                               value="<?= htmlspecialchars($_POST['shipping_zip'] ?? '') ?>">
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="shipping_address">Endereço *</label>
                                        <input type="text" id="shipping_address" name="shipping_address" 
                                               value="<?= htmlspecialchars($_POST['shipping_address'] ?? '') ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="shipping_number">Número *</label>
                                        <input type="text" id="shipping_number" name="shipping_number" 
                                               value="<?= htmlspecialchars($_POST['shipping_number'] ?? '') ?>">
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="shipping_complement">Complemento</label>
                                        <input type="text" id="shipping_complement" name="shipping_complement" 
                                               value="<?= htmlspecialchars($_POST['shipping_complement'] ?? '') ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="shipping_neighborhood">Bairro *</label>
                                        <input type="text" id="shipping_neighborhood" name="shipping_neighborhood" 
                                               value="<?= htmlspecialchars($_POST['shipping_neighborhood'] ?? '') ?>">
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="shipping_city">Cidade *</label>
                                        <input type="text" id="shipping_city" name="shipping_city" 
                                               value="<?= htmlspecialchars($_POST['shipping_city'] ?? '') ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="shipping_state">Estado *</label>
                                        <input type="text" id="shipping_state" name="shipping_state" 
                                               value="<?= htmlspecialchars($_POST['shipping_state'] ?? '') ?>">
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label for="shipping_country">País</label>
                                    <select id="shipping_country" name="shipping_country">
                                        <option value="Japan">Japão</option>
                                        <option value="Brazil">Brasil</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Método de Pagamento -->
                        <div class="section">
                            <h3 class="section-title">
                                <i class="fas fa-credit-card"></i> Método de Pagamento
                            </h3>
                            
                            <div class="radio-group">
                                <label class="radio-option">
                                    <input type="radio" name="payment_method" value="skrill" required>
                                    <div class="option-content">
                                        <div class="option-title">Skrill</div>
                                        <div class="option-description">Pagamento online via Skrill</div>
                                        <div class="payment-icons">
                                            <i class="fab fa-cc-visa"></i>
                                            <i class="fab fa-cc-mastercard"></i>
                                            <i class="fab fa-paypal"></i>
                                        </div>
                                    </div>
                                </label>
                                
                                <label class="radio-option">
                                    <input type="radio" name="payment_method" value="paypay" required>
                                    <div class="option-content">
                                        <div class="option-title">PayPay</div>
                                        <div class="option-description">Pagamento via PayPay (Japão)</div>
                                        <div class="payment-icons">
                                            <i class="fas fa-mobile-alt"></i>
                                        </div>
                                    </div>
                                </label>
                                
                                <label class="radio-option">
                                    <input type="radio" name="payment_method" value="bank_transfer" required>
                                    <div class="option-content">
                                        <div class="option-title">Transferência Bancária</div>
                                        <div class="option-description">Correio Yuutyo Bank Transfer</div>
                                        <div class="payment-icons">
                                            <i class="fas fa-university"></i>
                                        </div>
                                    </div>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Resumo do Pedido -->
                    <div class="order-summary">
                        <h3 class="summary-title">Resumo do Pedido</h3>
                        
                        <div class="order-items">
                            <?php foreach ($cartItems as $item): ?>
                            <div class="order-item">
                                <div class="item-image">
                                    <?php if ($item['image']): ?>
                                        <img src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['name']) ?>">
                                    <?php endif; ?>
                                </div>
                                <div class="item-details">
                                    <div class="item-name"><?= htmlspecialchars($item['name']) ?></div>
                                    <div class="item-quantity">Qty: <?= $item['quantity'] ?></div>
                                </div>
                                <div class="item-price">¥<?= number_format($item['total'], 0) ?></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <div class="summary-row">
                            <span>Subtotal:</span>
                            <span>¥<?= number_format($subtotal, 0) ?></span>
                        </div>
                        
                        <?php if ($discount > 0): ?>
                        <div class="summary-row" style="color: #27ae60;">
                            <span>Desconto (<?= htmlspecialchars($appliedCoupon['code']) ?>):</span>
                            <span>-¥<?= number_format($discount, 0) ?></span>
                        </div>
                        <?php endif; ?>
                        
                        <div class="summary-row">
                            <span>Frete:</span>
                            <span id="shipping-cost-display">
                                <?= $shippingCost > 0 ? '¥' . number_format($shippingCost, 0) : 'Grátis' ?>
                            </span>
                        </div>
                        
                        <div class="summary-row total">
                            <span>Total:</span>
                            <span id="total-cost">¥<?= number_format($total, 0) ?></span>
                        </div>
                        
                        <button type="submit" name="place_order" class="place-order-btn">
                            <i class="fas fa-lock"></i> Finalizar Pedido
                        </button>
                        
                        <div class="security-info">
                            <i class="fas fa-shield-alt"></i>
                            Transação 100% segura e protegida
                        </div>
                    </div>
                </div>
            </form>

            <div class="loading" id="loading">
                <i class="fas fa-spinner"></i>
                <p>Processando seu pedido...</p>
            </div>
        </div>
    </main>

    <script>
        function selectShippingMethod(method) {
            const addressSection = document.getElementById('shipping-address-section');
            
            if (method === 'pickup') {
                addressSection.style.display = 'none';
            } else {
                addressSection.style.display = 'block';
            }
            
            // Atualizar preços
            updateShippingCost(method);
        }
        
        function updateShippingCost(method) {
            // Aqui você pode fazer uma chamada AJAX para calcular o frete
            // Por enquanto, valores simulados
            const shippingPrice = document.getElementById('shipping-price');
            const shippingCostDisplay = document.getElementById('shipping-cost-display');
            const totalCost = document.getElementById('total-cost');
            
            let cost = 0;
            if (method === 'yamato') {
                cost = <?= $shippingCost ?>;
            }
            
            if (cost > 0) {
                shippingPrice.textContent = '¥' + cost.toLocaleString();
                shippingCostDisplay.textContent = '¥' + cost.toLocaleString();
            } else {
                shippingPrice.textContent = 'Grátis';
                shippingCostDisplay.textContent = 'Grátis';
            }
            
            const newTotal = <?= $subtotal - $discount ?> + cost;
            totalCost.textContent = '¥' + newTotal.toLocaleString();
        }
        
        function toggleNewAddress() {
            const form = document.getElementById('new-address-form');
            form.style.display = form.style.display === 'none' ? 'block' : 'none';
        }
        
        // Máscara para CPF
        document.getElementById('customer_cpf').addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            value = value.replace(/(\d{3})(\d)/, '$1.$2');
            value = value.replace(/(\d{3})(\d)/, '$1.$2');
            value = value.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
            e.target.value = value;
        });
        
        // Máscara para CEP
        document.getElementById('shipping_zip').addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            value = value.replace(/(\d{5})(\d)/, '$1-$2');
            e.target.value = value;
        });
        
        // Selecionar opções de radio
        document.querySelectorAll('.radio-option').forEach(option => {
            option.addEventListener('click', function() {
                const radio = this.querySelector('input[type="radio"]');
                radio.checked = true;
                
                // Remover seleção anterior
                this.parentElement.querySelectorAll('.radio-option').forEach(opt => {
                    opt.classList.remove('selected');
                });
                
                // Adicionar seleção atual
                this.classList.add('selected');
            });
        });
        
        // Validação do formulário
        document.getElementById('checkoutForm').addEventListener('submit', function(e) {
            const loading = document.getElementById('loading');
            const form = this;
            
            // Mostrar loading
            loading.style.display = 'block';
            form.style.display = 'none';
            
            // Se houver erro, a página será recarregada pelo PHP
            // Então só mostramos o loading se não houver erros
        });
        
        // Inicializar estado dos métodos de entrega
        document.addEventListener('DOMContentLoaded', function() {
            const checkedShipping = document.querySelector('input[name="shipping_method"]:checked');
            if (checkedShipping) {
                selectShippingMethod(checkedShipping.value);
            }
            
            // Marcar opções selecionadas
            document.querySelectorAll('input[type="radio"]:checked').forEach(radio => {
                radio.closest('.radio-option').classList.add('selected');
            });
        });
    </script>
</body>
</html>