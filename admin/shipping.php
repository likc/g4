<?php
require_once '../includes/auth.php';

// Verificar se é admin
requireAdmin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();

$message = '';
$error = '';

// Processar formulários
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'update_shipping':
            $settings = [
                'shipping_cost_per_kg' => floatval($_POST['shipping_cost_per_kg'] ?? 0),
                'free_shipping_minimum' => floatval($_POST['free_shipping_minimum'] ?? 0),
                'pickup_address' => trim($_POST['pickup_address'] ?? ''),
                'pickup_instructions' => trim($_POST['pickup_instructions'] ?? ''),
                'yamato_api_key' => trim($_POST['yamato_api_key'] ?? ''),
                'yamato_customer_code' => trim($_POST['yamato_customer_code'] ?? ''),
                'default_shipping_time' => intval($_POST['default_shipping_time'] ?? 7),
                'max_package_weight' => floatval($_POST['max_package_weight'] ?? 30),
                'handling_fee' => floatval($_POST['handling_fee'] ?? 0)
            ];
            
            try {
                foreach ($settings as $key => $value) {
                    $existing = $db->fetch("SELECT id FROM site_settings WHERE setting_key = ?", [$key]);
                    if ($existing) {
                        $db->update('site_settings', ['setting_value' => $value], 'setting_key = ?', [$key]);
                    } else {
                        $db->insert('site_settings', ['setting_key' => $key, 'setting_value' => $value]);
                    }
                }
                $message = 'Configurações de frete atualizadas com sucesso!';
            } catch (Exception $e) {
                $error = 'Erro ao salvar configurações: ' . $e->getMessage();
            }
            break;
            
        case 'add_shipping_zone':
            $zoneName = trim($_POST['zone_name'] ?? '');
            $zoneRegions = trim($_POST['zone_regions'] ?? '');
            $zonePrice = floatval($_POST['zone_price'] ?? 0);
            $zoneMinDays = intval($_POST['zone_min_days'] ?? 1);
            $zoneMaxDays = intval($_POST['zone_max_days'] ?? 7);
            
            if (empty($zoneName) || empty($zoneRegions)) {
                $error = 'Nome da zona e regiões são obrigatórios.';
            } else {
                try {
                    $db->insert('shipping_zones', [
                        'name' => $zoneName,
                        'regions' => $zoneRegions,
                        'price_per_kg' => $zonePrice,
                        'min_delivery_days' => $zoneMinDays,
                        'max_delivery_days' => $zoneMaxDays,
                        'status' => 'active',
                        'created_at' => date('Y-m-d H:i:s')
                    ]);
                    $message = 'Zona de entrega adicionada com sucesso!';
                } catch (Exception $e) {
                    $error = 'Erro ao adicionar zona: ' . $e->getMessage();
                }
            }
            break;
            
        case 'update_zone':
            $zoneId = intval($_POST['zone_id'] ?? 0);
            $zoneName = trim($_POST['zone_name'] ?? '');
            $zoneRegions = trim($_POST['zone_regions'] ?? '');
            $zonePrice = floatval($_POST['zone_price'] ?? 0);
            $zoneMinDays = intval($_POST['zone_min_days'] ?? 1);
            $zoneMaxDays = intval($_POST['zone_max_days'] ?? 7);
            $zoneStatus = $_POST['zone_status'] ?? 'active';
            
            if (!$zoneId || empty($zoneName) || empty($zoneRegions)) {
                $error = 'Dados da zona são obrigatórios.';
            } else {
                try {
                    $db->update('shipping_zones', [
                        'name' => $zoneName,
                        'regions' => $zoneRegions,
                        'price_per_kg' => $zonePrice,
                        'min_delivery_days' => $zoneMinDays,
                        'max_delivery_days' => $zoneMaxDays,
                        'status' => $zoneStatus
                    ], 'id = ?', [$zoneId]);
                    $message = 'Zona atualizada com sucesso!';
                } catch (Exception $e) {
                    $error = 'Erro ao atualizar zona: ' . $e->getMessage();
                }
            }
            break;
            
        case 'delete_zone':
            $zoneId = intval($_POST['zone_id'] ?? 0);
            if ($zoneId) {
                try {
                    $db->delete('shipping_zones', 'id = ?', [$zoneId]);
                    $message = 'Zona removida com sucesso!';
                } catch (Exception $e) {
                    $error = 'Erro ao remover zona: ' . $e->getMessage();
                }
            }
            break;
    }
}

// Buscar configurações atuais
$currentSettings = [];
$settings = $db->fetchAll("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('shipping_cost_per_kg', 'free_shipping_minimum', 'pickup_address', 'pickup_instructions', 'yamato_api_key', 'yamato_customer_code', 'default_shipping_time', 'max_package_weight', 'handling_fee')");
foreach ($settings as $setting) {
    $currentSettings[$setting['setting_key']] = $setting['setting_value'];
}

// Valores padrão
$defaults = [
    'shipping_cost_per_kg' => '2500',
    'free_shipping_minimum' => '10000',
    'pickup_address' => '',
    'pickup_instructions' => '',
    'yamato_api_key' => '',
    'yamato_customer_code' => '',
    'default_shipping_time' => '7',
    'max_package_weight' => '30',
    'handling_fee' => '500'
];

foreach ($defaults as $key => $default) {
    if (!isset($currentSettings[$key])) {
        $currentSettings[$key] = $default;
    }
}

// Buscar zonas de entrega
$shippingZones = $db->fetchAll("SELECT * FROM shipping_zones ORDER BY name");

// Estatísticas de entrega
$deliveryStats = [];

// Pedidos por método de entrega (últimos 30 dias)
$deliveryMethods = $db->fetchAll(
    "SELECT 
        shipping_method,
        COUNT(*) as count,
        AVG(shipping_cost) as avg_cost
     FROM orders 
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
     AND status NOT IN ('cancelled')
     GROUP BY shipping_method
     ORDER BY count DESC"
);

// Tempo médio de entrega
$avgDeliveryTime = $db->fetch(
    "SELECT AVG(DATEDIFF(delivered_at, shipped_at)) as avg_days
     FROM orders 
     WHERE delivered_at IS NOT NULL 
     AND shipped_at IS NOT NULL
     AND created_at >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)"
);

$deliveryStats['avg_delivery_days'] = round($avgDeliveryTime['avg_days'] ?? 0, 1);

// Custos de frete médios
$avgShippingCost = $db->fetch(
    "SELECT AVG(shipping_cost) as avg_cost
     FROM orders 
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
     AND shipping_cost > 0"
);

$deliveryStats['avg_shipping_cost'] = $avgShippingCost['avg_cost'] ?? 0;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configurações de Frete - Gourmeria.jp</title>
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
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
            transition: background 0.3s;
            font-size: 0.9rem;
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
        
        .btn-small {
            padding: 0.5rem 1rem;
            font-size: 0.8rem;
        }
        
        /* Alerts */
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 2rem;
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
        
        /* Cards */
        .card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
            overflow: hidden;
        }
        
        .card-header {
            background: #2c1810;
            color: white;
            padding: 1.5rem;
            font-size: 1.25rem;
            font-weight: bold;
        }
        
        .card-body {
            padding: 2rem;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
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
            margin: 0 auto 1rem;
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
        
        /* Forms */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: bold;
            color: #2c1810;
        }
        
        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e9ecef;
            border-radius: 5px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }
        
        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            outline: none;
            border-color: #d4af37;
        }
        
        .form-group small {
            color: #666;
            font-size: 0.85rem;
            margin-top: 0.25rem;
            display: block;
        }
        
        /* Tables */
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
        
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: bold;
        }
        
        .status-active { background: #d4edda; color: #155724; }
        .status-inactive { background: #e2e3e5; color: #383d41; }
        
        /* Modal */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 2rem;
            border-radius: 10px;
            width: 90%;
            max-width: 600px;
            max-height: 80vh;
            overflow-y: auto;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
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
        }
        
        .close:hover {
            color: #333;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .admin-layout {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                display: none;
            }
            
            .form-grid {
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
                        <li><a href="/admin/analytics.php"><i class="fas fa-chart-bar"></i> Analytics</a></li>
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
                        <li><a href="/admin/shipping.php" class="active"><i class="fas fa-truck"></i> Frete</a></li>
                        <li><a href="/admin/payments.php"><i class="fas fa-credit-card"></i> Pagamentos</a></li>
                    </ul>
                </div>
            </nav>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <div class="top-bar">
                <h1 class="page-title">Configurações de Frete</h1>
                <a href="/admin/dashboard.php" class="btn">
                    <i class="fas fa-arrow-left"></i> Voltar ao Dashboard
                </a>
            </div>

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

            <!-- Estatísticas -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="value"><?= $deliveryStats['avg_delivery_days'] ?></div>
                    <div class="label">Dias Médios de Entrega</div>
                </div>
                
                <div class="stat-card">
                    <div class="icon">
                        <i class="fas fa-yen-sign"></i>
                    </div>
                    <div class="value">¥<?= number_format($deliveryStats['avg_shipping_cost'], 0) ?></div>
                    <div class="label">Custo Médio de Frete</div>
                </div>
                
                <div class="stat-card">
                    <div class="icon">
                        <i class="fas fa-shipping-fast"></i>
                    </div>
                    <div class="value"><?= count($deliveryMethods) ?></div>
                    <div class="label">Métodos Ativos</div>
                </div>
                
                <div class="stat-card">
                    <div class="icon">
                        <i class="fas fa-map-marked-alt"></i>
                    </div>
                    <div class="value"><?= count($shippingZones) ?></div>
                    <div class="label">Zonas de Entrega</div>
                </div>
            </div>

            <!-- Configurações Gerais -->
            <div class="card">
                <div class="card-header">
                    <i class="fas fa-cog"></i> Configurações Gerais de Frete
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="update_shipping">
                        
                        <div class="form-grid">
                            <div>
                                <div class="form-group">
                                    <label for="shipping_cost_per_kg">Custo por Kg (¥)</label>
                                    <input type="number" id="shipping_cost_per_kg" name="shipping_cost_per_kg" 
                                           value="<?= htmlspecialchars($currentSettings['shipping_cost_per_kg']) ?>" 
                                           min="0" step="0.01">
                                    <small>Custo base de frete por quilograma</small>
                                </div>
                                
                                <div class="form-group">
                                    <label for="free_shipping_minimum">Frete Grátis Acima de (¥)</label>
                                    <input type="number" id="free_shipping_minimum" name="free_shipping_minimum" 
                                           value="<?= htmlspecialchars($currentSettings['free_shipping_minimum']) ?>" 
                                           min="0" step="0.01">
                                    <small>Valor mínimo para frete grátis (0 = desabilitado)</small>
                                </div>
                                
                                <div class="form-group">
                                    <label for="handling_fee">Taxa de Manuseio (¥)</label>
                                    <input type="number" id="handling_fee" name="handling_fee" 
                                           value="<?= htmlspecialchars($currentSettings['handling_fee']) ?>" 
                                           min="0" step="0.01">
                                    <small>Taxa fixa por pedido</small>
                                </div>
                                
                                <div class="form-group">
                                    <label for="max_package_weight">Peso Máximo por Pacote (kg)</label>
                                    <input type="number" id="max_package_weight" name="max_package_weight" 
                                           value="<?= htmlspecialchars($currentSettings['max_package_weight']) ?>" 
                                           min="1" step="0.1">
                                    <small>Peso máximo permitido por pacote</small>
                                </div>
                            </div>
                            
                            <div>
                                <div class="form-group">
                                    <label for="default_shipping_time">Tempo Padrão de Entrega (dias)</label>
                                    <input type="number" id="default_shipping_time" name="default_shipping_time" 
                                           value="<?= htmlspecialchars($currentSettings['default_shipping_time']) ?>" 
                                           min="1">
                                    <small>Prazo padrão para entrega</small>
                                </div>
                                
                                <div class="form-group">
                                    <label for="yamato_api_key">Chave API Yamato Kuroneko</label>
                                    <input type="password" id="yamato_api_key" name="yamato_api_key" 
                                           value="<?= htmlspecialchars($currentSettings['yamato_api_key']) ?>" 
                                           placeholder="Chave da API de rastreamento">
                                    <small>Para integração com rastreamento</small>
                                </div>
                                
                                <div class="form-group">
                                    <label for="yamato_customer_code">Código do Cliente Yamato</label>
                                    <input type="text" id="yamato_customer_code" name="yamato_customer_code" 
                                           value="<?= htmlspecialchars($currentSettings['yamato_customer_code']) ?>" 
                                           placeholder="Código fornecido pela Yamato">
                                    <small>Seu código de cliente na Yamato</small>
                                </div>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn">
                            <i class="fas fa-save"></i> Salvar Configurações
                        </button>
                    </form>
                </div>
            </div>

            <!-- Retirada Local -->
            <div class="card">
                <div class="card-header">
                    <i class="fas fa-map-marker-alt"></i> Retirada Local (Grátis)
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="update_shipping">
                        
                        <div class="form-group">
                            <label for="pickup_address">Endereço para Retirada</label>
                            <textarea id="pickup_address" name="pickup_address" rows="3" 
                                      placeholder="Digite o endereço completo onde os clientes podem retirar os produtos"><?= htmlspecialchars($currentSettings['pickup_address']) ?></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label for="pickup_instructions">Instruções de Retirada</label>
                            <textarea id="pickup_instructions" name="pickup_instructions" rows="4" 
                                      placeholder="Horário de funcionamento, instruções especiais, contato, etc."><?= htmlspecialchars($currentSettings['pickup_instructions']) ?></textarea>
                        </div>
                        
                        <button type="submit" class="btn">
                            <i class="fas fa-save"></i> Salvar Informações de Retirada
                        </button>
                    </form>
                </div>
            </div>

            <!-- Zonas de Entrega -->
            <div class="card">
                <div class="card-header">
                    <i class="fas fa-map-marked-alt"></i> Zonas de Entrega Personalizadas
                    <button type="button" class="btn btn-secondary" onclick="openZoneModal()" style="margin-left: auto;">
                        <i class="fas fa-plus"></i> Nova Zona
                    </button>
                </div>
                <div class="card-body">
                    <?php if (!empty($shippingZones)): ?>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Nome da Zona</th>
                                    <th>Regiões</th>
                                    <th>Preço/Kg</th>
                                    <th>Prazo</th>
                                    <th>Status</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($shippingZones as $zone): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($zone['name']) ?></td>
                                        <td><?= htmlspecialchars($zone['regions']) ?></td>
                                        <td>¥<?= number_format($zone['price_per_kg'], 0) ?></td>
                                        <td><?= $zone['min_delivery_days'] ?>-<?= $zone['max_delivery_days'] ?> dias</td>
                                        <td>
                                            <span class="status-badge status-<?= $zone['status'] ?>">
                                                <?= ucfirst($zone['status']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button type="button" class="btn btn-small" 
                                                    onclick="editZone(<?= htmlspecialchars(json_encode($zone)) ?>)">
                                                <i class="fas fa-edit"></i> Editar
                                            </button>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="action" value="delete_zone">
                                                <input type="hidden" name="zone_id" value="<?= $zone['id'] ?>">
                                                <button type="submit" class="btn btn-small btn-danger" 
                                                        onclick="return confirm('Remover esta zona de entrega?')">
                                                    <i class="fas fa-trash"></i> Remover
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p style="text-align: center; color: #666; padding: 2rem;">
                            Nenhuma zona de entrega personalizada configurada.
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Métodos de Entrega Utilizados -->
            <?php if (!empty($deliveryMethods)): ?>
                <div class="card">
                    <div class="card-header">
                        <i class="fas fa-chart-bar"></i> Métodos de Entrega Mais Utilizados (30 dias)
                    </div>
                    <div class="card-body">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Método</th>
                                    <th>Quantidade de Pedidos</th>
                                    <th>Custo Médio</th>
                                    <th>% do Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $totalOrders = array_sum(array_column($deliveryMethods, 'count'));
                                foreach ($deliveryMethods as $method): 
                                    $percentage = $totalOrders > 0 ? ($method['count'] / $totalOrders) * 100 : 0;
                                ?>
                                    <tr>
                                        <td>
                                            <?php
                                            $methodNames = [
                                                'shipping' => 'Entrega (Yamato)',
                                                'pickup' => 'Retirada Local',
                                                'express' => 'Entrega Expressa'
                                            ];
                                            echo $methodNames[$method['shipping_method']] ?? ucfirst($method['shipping_method']);
                                            ?>
                                        </td>
                                        <td><?= number_format($method['count']) ?></td>
                                        <td>¥<?= number_format($method['avg_cost'], 0) ?></td>
                                        <td><?= number_format($percentage, 1) ?>%</td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <!-- Modal para Zona de Entrega -->
    <div id="zoneModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title" id="modalTitle">Nova Zona de Entrega</h3>
                <button type="button" class="close" onclick="closeZoneModal()">&times;</button>
            </div>
            
            <form method="POST" id="zoneForm">
                <input type="hidden" name="action" value="add_shipping_zone" id="zoneAction">
                <input type="hidden" name="zone_id" value="" id="zoneId">
                
                <div class="form-group">
                    <label for="zone_name">Nome da Zona</label>
                    <input type="text" id="zone_name" name="zone_name" required 
                           placeholder="Ex: Região Metropolitana de Tokyo">
                </div>
                
                <div class="form-group">
                    <label for="zone_regions">Regiões Atendidas</label>
                    <textarea id="zone_regions" name="zone_regions" rows="3" required 
                              placeholder="Liste as cidades, bairros ou códigos postais separados por vírgula"></textarea>
                    <small>Separe múltiplas regiões por vírgula</small>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label for="zone_price">Preço por Kg (¥)</label>
                        <input type="number" id="zone_price" name="zone_price" 
                               min="0" step="0.01" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="zone_status">Status</label>
                        <select id="zone_status" name="zone_status">
                            <option value="active">Ativo</option>
                            <option value="inactive">Inativo</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label for="zone_min_days">Prazo Mínimo (dias)</label>
                        <input type="number" id="zone_min_days" name="zone_min_days" 
                               min="1" value="1" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="zone_max_days">Prazo Máximo (dias)</label>
                        <input type="number" id="zone_max_days" name="zone_max_days" 
                               min="1" value="7" required>
                    </div>
                </div>
                
                <div style="margin-top: 2rem;">
                    <button type="submit" class="btn">
                        <i class="fas fa-save"></i> Salvar Zona
                    </button>
                    <button type="button" class="btn btn-secondary" onclick="closeZoneModal()">
                        <i class="fas fa-times"></i> Cancelar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openZoneModal() {
            document.getElementById('modalTitle').textContent = 'Nova Zona de Entrega';
            document.getElementById('zoneAction').value = 'add_shipping_zone';
            document.getElementById('zoneForm').reset();
            document.getElementById('zoneModal').style.display = 'block';
        }
        
        function editZone(zone) {
            document.getElementById('modalTitle').textContent = 'Editar Zona de Entrega';
            document.getElementById('zoneAction').value = 'update_zone';
            document.getElementById('zoneId').value = zone.id;
            document.getElementById('zone_name').value = zone.name;
            document.getElementById('zone_regions').value = zone.regions;
            document.getElementById('zone_price').value = zone.price_per_kg;
            document.getElementById('zone_min_days').value = zone.min_delivery_days;
            document.getElementById('zone_max_days').value = zone.max_delivery_days;
            document.getElementById('zone_status').value = zone.status;
            document.getElementById('zoneModal').style.display = 'block';
        }
        
        function closeZoneModal() {
            document.getElementById('zoneModal').style.display = 'none';
        }
        
        // Fechar modal ao clicar fora
        window.onclick = function(event) {
            const modal = document.getElementById('zoneModal');
            if (event.target === modal) {
                closeZoneModal();
            }
        }
    </script>
</body>
</html>