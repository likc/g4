<?php
require_once 'includes/auth.php';

$orderNumber = $_GET['order'] ?? '';

if (!$orderNumber) {
    header('Location: /');
    exit;
}

$db = getDB();

// Buscar dados do pedido
$order = $db->fetch(
    "SELECT o.*, u.name as customer_name, u.email as customer_email 
     FROM orders o 
     JOIN users u ON o.user_id = u.id 
     WHERE o.order_number = ?",
    [$orderNumber]
);

if (!$order) {
    header('Location: /');
    exit;
}

// Buscar itens do pedido
$orderItems = $db->fetchAll(
    "SELECT * FROM order_items WHERE order_id = ?",
    [$order['id']]
);

$shippingAddress = json_decode($order['shipping_address'], true);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pedido Confirmado - Gourmeria.jp</title>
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
            background: linear-gradient(135deg, #faf9f6 0%, #f0f8ff 100%);
            min-height: 100vh;
        }
        
        .container {
            max-width: 800px;
            margin: 0 auto;
            padding: 2rem 20px;
        }
        
        .success-header {
            text-align: center;
            margin-bottom: 3rem;
            animation: fadeInUp 0.8s ease;
        }
        
        .success-icon {
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, #27ae60, #2ecc71);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 2rem;
            box-shadow: 0 10px 30px rgba(39, 174, 96, 0.3);
            animation: pulse 2s infinite;
        }
        
        .success-icon i {
            font-size: 3rem;
            color: white;
        }
        
        .success-title {
            color: #2c1810;
            font-size: 2.5rem;
            margin-bottom: 1rem;
        }
        
        .success-subtitle {
            color: #666;
            font-size: 1.2rem;
            margin-bottom: 2rem;
        }
        
        .order-number {
            background: linear-gradient(135deg, #d4af37, #b8941f);
            color: white;
            padding: 1rem 2rem;
            border-radius: 50px;
            font-size: 1.1rem;
            font-weight: bold;
            display: inline-block;
            margin-bottom: 1rem;
        }
        
        .order-details {
            background: white;
            border-radius: 20px;
            padding: 2rem;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
            animation: fadeInUp 0.8s ease 0.2s both;
        }
        
        .detail-section {
            margin-bottom: 2rem;
            padding-bottom: 2rem;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .detail-section:last-child {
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
        
        .detail-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }
        
        .detail-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
        }
        
        .detail-label {
            color: #666;
            font-weight: 500;
        }
        
        .detail-value {
            color: #2c1810;
            font-weight: bold;
        }
        
        .order-items {
            margin-top: 1rem;
        }
        
        .order-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem;
            background: #f8f9fa;
            border-radius: 10px;
            margin-bottom: 0.5rem;
        }
        
        .order-item:last-child {
            margin-bottom: 0;
        }
        
        .item-info {
            flex: 1;
        }
        
        .item-name {
            font-weight: bold;
            color: #2c1810;
            margin-bottom: 0.25rem;
        }
        
        .item-details {
            color: #666;
            font-size: 0.9rem;
        }
        
        .item-total {
            color: #d4af37;
            font-weight: bold;
            font-size: 1.1rem;
        }
        
        .total-section {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 1.5rem;
            margin-top: 1rem;
        }
        
        .total-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
        }
        
        .total-row.final {
            border-top: 2px solid #ddd;
            padding-top: 1rem;
            margin-top: 1rem;
            font-size: 1.2rem;
            font-weight: bold;
            color: #2c1810;
        }
        
        .status-badge {
            display: inline-block;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-paid {
            background: #d4edda;
            color: #155724;
        }
        
        .actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 2rem;
            animation: fadeInUp 0.8s ease 0.4s both;
        }
        
        .btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            padding: 1rem 2rem;
            border-radius: 15px;
            text-decoration: none;
            font-weight: bold;
            text-align: center;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #d4af37, #b8941f);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(212, 175, 55, 0.3);
            color: white;
            text-decoration: none;
        }
        
        .btn-secondary {
            background: white;
            color: #2c1810;
            border: 2px solid #d4af37;
        }
        
        .btn-secondary:hover {
            background: #d4af37;
            color: white;
            text-decoration: none;
        }
        
        .payment-info {
            background: linear-gradient(135deg, #e3f2fd, #bbdefb);
            border-radius: 15px;
            padding: 2rem;
            text-align: center;
            margin-bottom: 2rem;
            animation: fadeInUp 0.8s ease 0.3s both;
        }
        
        .payment-info h3 {
            color: #1976d2;
            margin-bottom: 1rem;
        }
        
        .payment-instructions {
            color: #333;
            line-height: 1.8;
        }
        
        .tracking-info {
            background: linear-gradient(135deg, #fff8e1, #ffecb3);
            border-radius: 15px;
            padding: 2rem;
            text-align: center;
            margin-bottom: 2rem;
            animation: fadeInUp 0.8s ease 0.4s both;
        }
        
        .tracking-info h3 {
            color: #f57c00;
            margin-bottom: 1rem;
        }
        
        .footer-note {
            text-align: center;
            color: #666;
            margin-top: 3rem;
            padding-top: 2rem;
            border-top: 1px solid #f0f0f0;
            animation: fadeInUp 0.8s ease 0.5s both;
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        @keyframes pulse {
            0% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
            100% {
                transform: scale(1);
            }
        }
        
        @media (max-width: 768px) {
            .success-title {
                font-size: 2rem;
            }
            
            .detail-grid {
                grid-template-columns: 1fr;
            }
            
            .order-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="success-header">
            <div class="success-icon">
                <i class="fas fa-check"></i>
            </div>
            <h1 class="success-title">Pedido Confirmado!</h1>
            <p class="success-subtitle">Obrigado por escolher a Gourmeria.jp</p>
            <div class="order-number">
                Pedido #<?= htmlspecialchars($orderNumber) ?>
            </div>
        </div>

        <div class="order-details">
            <!-- Informações do Pedido -->
            <div class="detail-section">
                <h3 class="section-title">
                    <i class="fas fa-info-circle"></i> Informações do Pedido
                </h3>
                <div class="detail-grid">
                    <div>
                        <div class="detail-item">
                            <span class="detail-label">Data do Pedido:</span>
                            <span class="detail-value"><?= date('d/m/Y H:i', strtotime($order['created_at'])) ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Status:</span>
                            <span class="status-badge status-<?= $order['status'] ?>">
                                <?= ucfirst($order['status']) ?>
                            </span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Pagamento:</span>
                            <span class="status-badge status-<?= $order['payment_status'] ?>">
                                <?= ucfirst($order['payment_status']) ?>
                            </span>
                        </div>
                    </div>
                    <div>
                        <div class="detail-item">
                            <span class="detail-label">Cliente:</span>
                            <span class="detail-value"><?= htmlspecialchars($order['customer_name']) ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">E-mail:</span>
                            <span class="detail-value"><?= htmlspecialchars($order['customer_email']) ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Método de Pagamento:</span>
                            <span class="detail-value">
                                <?php
                                $paymentMethods = [
                                    'skrill' => 'Skrill',
                                    'paypay' => 'PayPay',
                                    'bank_transfer' => 'Transferência Bancária'
                                ];
                                echo $paymentMethods[$order['payment_method']] ?? $order['payment_method'];
                                ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Itens do Pedido -->
            <div class="detail-section">
                <h3 class="section-title">
                    <i class="fas fa-shopping-bag"></i> Itens do Pedido
                </h3>
                <div class="order-items">
                    <?php foreach ($orderItems as $item): ?>
                    <div class="order-item">
                        <div class="item-info">
                            <div class="item-name"><?= htmlspecialchars($item['product_name']) ?></div>
                            <div class="item-details">
                                Quantidade: <?= $item['quantity'] ?> × ¥<?= number_format($item['price'], 0) ?>
                            </div>
                        </div>
                        <div class="item-total">¥<?= number_format($item['total'], 0) ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="total-section">
                    <div class="total-row">
                        <span>Subtotal:</span>
                        <span>¥<?= number_format($order['subtotal'], 0) ?></span>
                    </div>
                    <?php if ($order['discount_amount'] > 0): ?>
                    <div class="total-row" style="color: #27ae60;">
                        <span>Desconto <?= $order['coupon_code'] ? '(' . htmlspecialchars($order['coupon_code']) . ')' : '' ?>:</span>
                        <span>-¥<?= number_format($order['discount_amount'], 0) ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="total-row">
                        <span>Frete:</span>
                        <span><?= $order['shipping_cost'] > 0 ? '¥' . number_format($order['shipping_cost'], 0) : 'Grátis' ?></span>
                    </div>
                    <div class="total-row final">
                        <span>Total:</span>
                        <span>¥<?= number_format($order['total_amount'], 0) ?></span>
                    </div>
                </div>
            </div>

            <!-- Endereço de Entrega -->
            <?php if ($order['shipping_method'] === 'yamato' && $shippingAddress): ?>
            <div class="detail-section">
                <h3 class="section-title">
                    <i class="fas fa-map-marker-alt"></i> Endereço de Entrega
                </h3>
                <div class="detail-value">
                    <?= htmlspecialchars($shippingAddress['name']) ?><br>
                    <?= htmlspecialchars($shippingAddress['address']) ?>, <?= htmlspecialchars($shippingAddress['number']) ?><br>
                    <?php if ($shippingAddress['complement']): ?>
                        <?= htmlspecialchars($shippingAddress['complement']) ?><br>
                    <?php endif; ?>
                    <?= htmlspecialchars($shippingAddress['neighborhood']) ?> - <?= htmlspecialchars($shippingAddress['city']) ?><br>
                    <?= htmlspecialchars($shippingAddress['zip_code']) ?> - <?= htmlspecialchars($shippingAddress['state']) ?><br>
                    <?= htmlspecialchars($shippingAddress['country']) ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Informações de Pagamento -->
        <?php if ($order['payment_method'] === 'bank_transfer' && $order['payment_status'] === 'pending'): ?>
        <div class="payment-info">
            <h3><i class="fas fa-university"></i> Instruções para Transferência Bancária</h3>
            <div class="payment-instructions">
                <strong>Dados para Transferência (Correio Yuutyo):</strong><br>
                Banco: Correio Yuutyo (Japan Post Bank)<br>
                Agência: 001<br>
                Conta: 12345-6<br>
                Titular: Gourmeria Co. Ltd<br><br>
                <strong>Valor:</strong> ¥<?= number_format($order['total_amount'], 0) ?><br>
                <strong>Referência:</strong> <?= htmlspecialchars($orderNumber) ?><br><br>
                <em>Após a transferência, envie o comprovante para: pagamento@gourmeria.jp</em>
            </div>
        </div>
        <?php endif; ?>

        <!-- Informações de Rastreamento -->
        <?php if ($order['shipping_method'] === 'yamato'): ?>
        <div class="tracking-info">
            <h3><i class="fas fa-truck"></i> Rastreamento da Entrega</h3>
            <p>
                Seu pedido será enviado via Yamato Kuroneko.<br>
                <?php if ($order['tracking_number']): ?>
                    <strong>Código de Rastreamento:</strong> <?= htmlspecialchars($order['tracking_number']) ?><br>
                    <a href="https://track.kuronekoyamato.co.jp/?number=<?= urlencode($order['tracking_number']) ?>" target="_blank" class="btn btn-secondary" style="display: inline-flex; margin-top: 1rem;">
                        <i class="fas fa-external-link-alt"></i> Rastrear Pedido
                    </a>
                <?php else: ?>
                    O código de rastreamento será enviado por e-mail em breve.
                <?php endif; ?>
            </p>
        </div>
        <?php endif; ?>

        <div class="actions">
            <?php if (isLoggedIn()): ?>
                <a href="/account/orders.php" class="btn btn-primary">
                    <i class="fas fa-list"></i> Meus Pedidos
                </a>
            <?php endif; ?>
            
            <a href="/products.php" class="btn btn-secondary">
                <i class="fas fa-shopping-bag"></i> Continuar Comprando
            </a>
            
            <button onclick="window.print()" class="btn btn-secondary">
                <i class="fas fa-print"></i> Imprimir Pedido
            </button>
        </div>

        <div class="footer-note">
            <p>
                <i class="fas fa-envelope"></i>
                Você receberá um e-mail de confirmação em <strong><?= htmlspecialchars($order['customer_email']) ?></strong><br>
                Para dúvidas, entre em contato: <a href="mailto:contato@gourmeria.jp">contato@gourmeria.jp</a>
            </p>
        </div>
    </div>

    <script>
        // Animação de confetti (opcional)
        function createConfetti() {
            const colors = ['#d4af37', '#b8941f', '#27ae60', '#e74c3c', '#3498db'];
            
            for (let i = 0; i < 50; i++) {
                const confetti = document.createElement('div');
                confetti.style.position = 'fixed';
                confetti.style.width = '10px';
                confetti.style.height = '10px';
                confetti.style.backgroundColor = colors[Math.floor(Math.random() * colors.length)];
                confetti.style.left = Math.random() * 100 + '%';
                confetti.style.top = '-10px';
                confetti.style.zIndex = '9999';
                confetti.style.pointerEvents = 'none';
                confetti.style.borderRadius = '50%';
                
                document.body.appendChild(confetti);
                
                const animation = confetti.animate([
                    { transform: 'translateY(-10px) rotateZ(0deg)', opacity: 1 },
                    { transform: `translateY(${window.innerHeight + 10}px) rotateZ(720deg)`, opacity: 0 }
                ], {
                    duration: 3000 + Math.random() * 2000,
                    easing: 'cubic-bezier(0.25, 0.46, 0.45, 0.94)'
                });
                
                animation.onfinish = () => confetti.remove();
            }
        }
        
        // Criar confetti quando a página carregar
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(createConfetti, 500);
        });
    </script>
</body>
</html>