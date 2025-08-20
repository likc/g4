<?php
require_once '../includes/auth.php';

// Verificar se é admin
requireAdmin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();

$action = $_GET['action'] ?? 'list';
$couponId = $_GET['id'] ?? null;
$message = '';
$error = '';

// Processar formulários
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formAction = $_POST['action'] ?? '';
    
    switch ($formAction) {
        case 'create_coupon':
            $data = [
                'code' => strtoupper(trim($_POST['code'] ?? '')),
                'name' => trim($_POST['name'] ?? ''),
                'description' => trim($_POST['description'] ?? ''),
                'type' => $_POST['type'] ?? 'percentage',
                'value' => floatval($_POST['value'] ?? 0),
                'minimum_amount' => floatval($_POST['minimum_amount'] ?? 0),
                'maximum_discount' => $_POST['maximum_discount'] ? floatval($_POST['maximum_discount']) : null,
                'usage_limit' => $_POST['usage_limit'] ? intval($_POST['usage_limit']) : null,
                'usage_limit_per_customer' => $_POST['usage_limit_per_customer'] ? intval($_POST['usage_limit_per_customer']) : null,
                'valid_from' => $_POST['valid_from'] ?? date('Y-m-d'),
                'valid_until' => $_POST['valid_until'] ?? null,
                'status' => $_POST['status'] ?? 'active',
                'created_at' => date('Y-m-d H:i:s')
            ];
            
            // Validações
            if (empty($data['code']) || empty($data['name'])) {
                $error = 'Código e nome são obrigatórios.';
            } elseif ($data['value'] <= 0) {
                $error = 'Valor deve ser maior que zero.';
            } elseif ($data['type'] === 'percentage' && $data['value'] > 100) {
                $error = 'Desconto percentual não pode ser maior que 100%.';
            } else {
                // Verificar se código já existe
                $existing = $db->fetch("SELECT id FROM coupons WHERE code = ?", [$data['code']]);
                if ($existing) {
                    $error = 'Código de cupom já existe.';
                } else {
                    try {
                        $db->insert('coupons', $data);
                        $message = 'Cupom criado com sucesso!';
                        $action = 'list';
                    } catch (Exception $e) {
                        $error = 'Erro ao criar cupom: ' . $e->getMessage();
                    }
                }
            }
            break;
            
        case 'update_coupon':
            $data = [
                'name' => trim($_POST['name'] ?? ''),
                'description' => trim($_POST['description'] ?? ''),
                'type' => $_POST['type'] ?? 'percentage',
                'value' => floatval($_POST['value'] ?? 0),
                'minimum_amount' => floatval($_POST['minimum_amount'] ?? 0),
                'maximum_discount' => $_POST['maximum_discount'] ? floatval($_POST['maximum_discount']) : null,
                'usage_limit' => $_POST['usage_limit'] ? intval($_POST['usage_limit']) : null,
                'usage_limit_per_customer' => $_POST['usage_limit_per_customer'] ? intval($_POST['usage_limit_per_customer']) : null,
                'valid_from' => $_POST['valid_from'] ?? date('Y-m-d'),
                'valid_until' => $_POST['valid_until'] ?? null,
                'status' => $_POST['status'] ?? 'active'
            ];
            
            if (empty($data['name'])) {
                $error = 'Nome é obrigatório.';
            } elseif ($data['value'] <= 0) {
                $error = 'Valor deve ser maior que zero.';
            } elseif ($data['type'] === 'percentage' && $data['value'] > 100) {
                $error = 'Desconto percentual não pode ser maior que 100%.';
            } else {
                try {
                    $db->update('coupons', $data, 'id = ?', [$couponId]);
                    $message = 'Cupom atualizado com sucesso!';
                    $action = 'list';
                } catch (Exception $e) {
                    $error = 'Erro ao atualizar cupom: ' . $e->getMessage();
                }
            }
            break;
            
        case 'delete_coupon':
            try {
                $db->delete('coupons', 'id = ?', [$couponId]);
                $message = 'Cupom excluído com sucesso!';
                $action = 'list';
            } catch (Exception $e) {
                $error = 'Erro ao excluir cupom: ' . $e->getMessage();
            }
            break;
            
        case 'generate_code':
            // Gerar código aleatório
            $characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
            do {
                $code = '';
                for ($i = 0; $i < 8; $i++) {
                    $code .= $characters[rand(0, strlen($characters) - 1)];
                }
            } while ($db->fetch("SELECT id FROM coupons WHERE code = ?", [$code]));
            
            echo json_encode(['code' => $code]);
            exit;
    }
}

// Buscar dados baseado na ação
switch ($action) {
    case 'edit':
        if ($couponId) {
            $coupon = $db->fetch("SELECT * FROM coupons WHERE id = ?", [$couponId]);
            if (!$coupon) {
                $error = 'Cupom não encontrado.';
                $action = 'list';
            }
        }
        break;
        
    case 'view':
        if ($couponId) {
            $coupon = $db->fetch("SELECT * FROM coupons WHERE id = ?", [$couponId]);
            if (!$coupon) {
                $error = 'Cupom não encontrado.';
                $action = 'list';
            } else {
                // Buscar estatísticas de uso
                $usageStats = $db->fetch(
                    "SELECT 
                        COUNT(*) as total_uses,
                        COUNT(DISTINCT user_id) as unique_users,
                        SUM(discount_amount) as total_discount
                     FROM order_coupons oc
                     JOIN orders o ON oc.order_id = o.id
                     WHERE oc.coupon_id = ? AND o.status NOT IN ('cancelled')",
                    [$couponId]
                );
                
                // Buscar últimos usos
                $recentUses = $db->fetchAll(
                    "SELECT 
                        o.order_number,
                        u.name as customer_name,
                        u.email as customer_email,
                        oc.discount_amount,
                        o.created_at
                     FROM order_coupons oc
                     JOIN orders o ON oc.order_id = o.id
                     JOIN users u ON o.user_id = u.id
                     WHERE oc.coupon_id = ?
                     ORDER BY o.created_at DESC
                     LIMIT 10",
                    [$couponId]
                );
            }
        }
        break;
        
    default:
        // Listar cupons
        $coupons = $db->fetchAll(
            "SELECT 
                c.*,
                COALESCE(usage.used_count, 0) as used_count,
                COALESCE(usage.total_discount, 0) as total_discount
             FROM coupons c
             LEFT JOIN (
                 SELECT 
                     coupon_id,
                     COUNT(*) as used_count,
                     SUM(discount_amount) as total_discount
                 FROM order_coupons oc
                 JOIN orders o ON oc.order_id = o.id
                 WHERE o.status NOT IN ('cancelled')
                 GROUP BY coupon_id
             ) usage ON c.id = usage.coupon_id
             ORDER BY c.created_at DESC"
        );
        break;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Promoções e Cupons - Gourmeria.jp</title>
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
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 0.5rem;
            align-items: end;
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
        .status-expired { background: #f8d7da; color: #721c24; }
        
        .coupon-code {
            font-family: 'Courier New', monospace;
            background: #f8f9fa;
            padding: 0.25rem 0.5rem;
            border-radius: 3px;
            font-weight: bold;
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
            
            .form-row {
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
                        <li><a href="/admin/promotions.php" class="active"><i class="fas fa-percentage"></i> Promoções</a></li>
                    </ul>
                </div>
                
                <div class="nav-section">
                    <div class="nav-section-title">Sistema</div>
                    <ul class="nav-menu">
                        <li><a href="/admin/settings.php"><i class="fas fa-cog"></i> Configurações</a></li>
                        <li><a href="/admin/email-settings.php"><i class="fas fa-mail-bulk"></i> Email (Mailgun)</a></li>
                        <li><a href="/admin/shipping.php"><i class="fas fa-truck"></i> Frete</a></li>
                        <li><a href="/admin/payments.php"><i class="fas fa-credit-card"></i> Pagamentos</a></li>
                    </ul>
                </div>
            </nav>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <div class="top-bar">
                <h1 class="page-title">
                    <?php if ($action === 'create'): ?>
                        Criar Cupom
                    <?php elseif ($action === 'edit'): ?>
                        Editar Cupom
                    <?php elseif ($action === 'view'): ?>
                        Detalhes do Cupom
                    <?php else: ?>
                        Promoções e Cupons
                    <?php endif; ?>
                </h1>
                
                <div>
                    <?php if ($action !== 'list'): ?>
                        <a href="/admin/promotions.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Voltar
                        </a>
                    <?php endif; ?>
                    
                    <?php if ($action === 'list'): ?>
                        <a href="/admin/promotions.php?action=create" class="btn">
                            <i class="fas fa-plus"></i> Novo Cupom
                        </a>
                    <?php endif; ?>
                </div>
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

            <?php if ($action === 'list'): ?>
                <!-- Lista de Cupons -->
                <div class="card">
                    <div class="card-header">
                        <i class="fas fa-percentage"></i> Cupons de Desconto
                    </div>
                    <div class="card-body">
                        <?php if (!empty($coupons)): ?>
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Código</th>
                                        <th>Nome</th>
                                        <th>Tipo</th>
                                        <th>Valor</th>
                                        <th>Válido Até</th>
                                        <th>Usos</th>
                                        <th>Status</th>
                                        <th>Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($coupons as $coupon): ?>
                                        <?php
                                        $status = 'active';
                                        if ($coupon['status'] === 'inactive') {
                                            $status = 'inactive';
                                        } elseif ($coupon['valid_until'] && strtotime($coupon['valid_until']) < time()) {
                                            $status = 'expired';
                                        } elseif ($coupon['usage_limit'] && $coupon['used_count'] >= $coupon['usage_limit']) {
                                            $status = 'expired';
                                        }
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="coupon-code"><?= htmlspecialchars($coupon['code']) ?></span>
                                            </td>
                                            <td><?= htmlspecialchars($coupon['name']) ?></td>
                                            <td>
                                                <?= $coupon['type'] === 'percentage' ? 'Percentual' : 'Valor Fixo' ?>
                                            </td>
                                            <td>
                                                <?php if ($coupon['type'] === 'percentage'): ?>
                                                    <?= number_format($coupon['value'], 1) ?>%
                                                <?php else: ?>
                                                    ¥<?= number_format($coupon['value'], 0) ?>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?= $coupon['valid_until'] ? date('d/m/Y', strtotime($coupon['valid_until'])) : 'Sem prazo' ?>
                                            </td>
                                            <td>
                                                <?= number_format($coupon['used_count']) ?>
                                                <?php if ($coupon['usage_limit']): ?>
                                                    / <?= number_format($coupon['usage_limit']) ?>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="status-badge status-<?= $status ?>">
                                                    <?php
                                                    $statusLabels = [
                                                        'active' => 'Ativo',
                                                        'inactive' => 'Inativo',
                                                        'expired' => 'Expirado'
                                                    ];
                                                    echo $statusLabels[$status];
                                                    ?>
                                                </span>
                                            </td>
                                            <td>
                                                <a href="/admin/promotions.php?action=view&id=<?= $coupon['id'] ?>" 
                                                   class="btn btn-small btn-secondary">
                                                    <i class="fas fa-eye"></i> Ver
                                                </a>
                                                <a href="/admin/promotions.php?action=edit&id=<?= $coupon['id'] ?>" 
                                                   class="btn btn-small">
                                                    <i class="fas fa-edit"></i> Editar
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <p>Nenhum cupom criado ainda.</p>
                            <a href="/admin/promotions.php?action=create" class="btn">
                                <i class="fas fa-plus"></i> Criar Primeiro Cupom
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

            <?php elseif ($action === 'create' || $action === 'edit'): ?>
                <!-- Formulário de Cupom -->
                <div class="card">
                    <div class="card-header">
                        <i class="fas fa-<?= $action === 'create' ? 'plus' : 'edit' ?>"></i> 
                        <?= $action === 'create' ? 'Criar Novo Cupom' : 'Editar Cupom' ?>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="action" value="<?= $action === 'create' ? 'create_coupon' : 'update_coupon' ?>">
                            
                            <div class="form-grid">
                                <div>
                                    <?php if ($action === 'create'): ?>
                                        <div class="form-group">
                                            <label for="code">Código do Cupom</label>
                                            <div class="form-row">
                                                <input type="text" id="code" name="code" 
                                                       value="<?= htmlspecialchars($_POST['code'] ?? '') ?>" 
                                                       placeholder="DESCONTO20" style="text-transform: uppercase;" required>
                                                <button type="button" class="btn btn-secondary" onclick="generateCode()">
                                                    <i class="fas fa-random"></i> Gerar
                                                </button>
                                            </div>
                                            <small>Código único que o cliente digitará</small>
                                        </div>
                                    <?php else: ?>
                                        <div class="form-group">
                                            <label>Código do Cupom</label>
                                            <input type="text" value="<?= htmlspecialchars($coupon['code']) ?>" disabled>
                                            <small>Código não pode ser alterado</small>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="form-group">
                                        <label for="name">Nome do Cupom</label>
                                        <input type="text" id="name" name="name" 
                                               value="<?= htmlspecialchars($_POST['name'] ?? $coupon['name'] ?? '') ?>" 
                                               placeholder="Desconto de Primeira Compra" required>
                                        <small>Nome interno para identificação</small>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="description">Descrição</label>
                                        <textarea id="description" name="description" 
                                                  placeholder="Descrição opcional do cupom"><?= htmlspecialchars($_POST['description'] ?? $coupon['description'] ?? '') ?></textarea>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="type">Tipo de Desconto</label>
                                        <select id="type" name="type" onchange="updateValueLabel()">
                                            <option value="percentage" <?= ($_POST['type'] ?? $coupon['type'] ?? '') === 'percentage' ? 'selected' : '' ?>>
                                                Percentual (%)
                                            </option>
                                            <option value="fixed" <?= ($_POST['type'] ?? $coupon['type'] ?? '') === 'fixed' ? 'selected' : '' ?>>
                                                Valor Fixo (¥)
                                            </option>
                                        </select>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="value" id="value-label">Valor do Desconto</label>
                                        <input type="number" id="value" name="value" 
                                               value="<?= htmlspecialchars($_POST['value'] ?? $coupon['value'] ?? '') ?>" 
                                               min="0" step="0.01" required>
                                        <small id="value-help">Digite o valor do desconto</small>
                                    </div>
                                </div>
                                
                                <div>
                                    <div class="form-group">
                                        <label for="minimum_amount">Valor Mínimo do Pedido (¥)</label>
                                        <input type="number" id="minimum_amount" name="minimum_amount" 
                                               value="<?= htmlspecialchars($_POST['minimum_amount'] ?? $coupon['minimum_amount'] ?? '0') ?>" 
                                               min="0" step="0.01">
                                        <small>Valor mínimo para usar o cupom (0 = sem mínimo)</small>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="maximum_discount">Desconto Máximo (¥)</label>
                                        <input type="number" id="maximum_discount" name="maximum_discount" 
                                               value="<?= htmlspecialchars($_POST['maximum_discount'] ?? $coupon['maximum_discount'] ?? '') ?>" 
                                               min="0" step="0.01">
                                        <small>Valor máximo de desconto (apenas para percentual)</small>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="usage_limit">Limite de Uso Total</label>
                                        <input type="number" id="usage_limit" name="usage_limit" 
                                               value="<?= htmlspecialchars($_POST['usage_limit'] ?? $coupon['usage_limit'] ?? '') ?>" 
                                               min="1">
                                        <small>Quantas vezes pode ser usado (vazio = ilimitado)</small>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="usage_limit_per_customer">Limite por Cliente</label>
                                        <input type="number" id="usage_limit_per_customer" name="usage_limit_per_customer" 
                                               value="<?= htmlspecialchars($_POST['usage_limit_per_customer'] ?? $coupon['usage_limit_per_customer'] ?? '') ?>" 
                                               min="1">
                                        <small>Quantas vezes cada cliente pode usar (vazio = ilimitado)</small>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="valid_from">Válido A Partir De</label>
                                        <input type="date" id="valid_from" name="valid_from" 
                                               value="<?= htmlspecialchars($_POST['valid_from'] ?? $coupon['valid_from'] ?? date('Y-m-d')) ?>">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="valid_until">Válido Até</label>
                                        <input type="date" id="valid_until" name="valid_until" 
                                               value="<?= htmlspecialchars($_POST['valid_until'] ?? $coupon['valid_until'] ?? '') ?>">
                                        <small>Deixe vazio para sem data de expiração</small>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="status">Status</label>
                                        <select id="status" name="status">
                                            <option value="active" <?= ($_POST['status'] ?? $coupon['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>
                                                Ativo
                                            </option>
                                            <option value="inactive" <?= ($_POST['status'] ?? $coupon['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>
                                                Inativo
                                            </option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            
                            <div style="margin-top: 2rem;">
                                <button type="submit" class="btn">
                                    <i class="fas fa-save"></i> <?= $action === 'create' ? 'Criar Cupom' : 'Salvar Alterações' ?>
                                </button>
                                
                                <a href="/admin/promotions.php" class="btn btn-secondary">
                                    <i class="fas fa-times"></i> Cancelar
                                </a>
                                
                                <?php if ($action === 'edit'): ?>
                                    <button type="submit" name="action" value="delete_coupon" 
                                            class="btn btn-danger" 
                                            onclick="return confirm('Tem certeza que deseja excluir este cupom?')">
                                        <i class="fas fa-trash"></i> Excluir
                                    </button>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>

            <?php elseif ($action === 'view' && isset($coupon)): ?>
                <!-- Detalhes do Cupom -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="value"><?= number_format($usageStats['total_uses']) ?></div>
                        <div class="label">Total de Usos</div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="value"><?= number_format($usageStats['unique_users']) ?></div>
                        <div class="label">Clientes Únicos</div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="value">¥<?= number_format($usageStats['total_discount'], 0) ?></div>
                        <div class="label">Desconto Total Aplicado</div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="value">
                            <?php if ($coupon['usage_limit']): ?>
                                <?= number_format((($usageStats['total_uses'] / $coupon['usage_limit']) * 100), 1) ?>%
                            <?php else: ?>
                                ∞
                            <?php endif; ?>
                        </div>
                        <div class="label">% do Limite Usado</div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <i class="fas fa-info-circle"></i> Informações do Cupom: <?= htmlspecialchars($coupon['code']) ?>
                    </div>
                    <div class="card-body">
                        <div class="form-grid">
                            <div>
                                <h4>Configurações</h4>
                                <p><strong>Código:</strong> <span class="coupon-code"><?= htmlspecialchars($coupon['code']) ?></span></p>
                                <p><strong>Nome:</strong> <?= htmlspecialchars($coupon['name']) ?></p>
                                <?php if ($coupon['description']): ?>
                                    <p><strong>Descrição:</strong> <?= htmlspecialchars($coupon['description']) ?></p>
                                <?php endif; ?>
                                <p><strong>Tipo:</strong> <?= $coupon['type'] === 'percentage' ? 'Percentual' : 'Valor Fixo' ?></p>
                                <p><strong>Valor:</strong> 
                                    <?php if ($coupon['type'] === 'percentage'): ?>
                                        <?= number_format($coupon['value'], 1) ?>%
                                    <?php else: ?>
                                        ¥<?= number_format($coupon['value'], 0) ?>
                                    <?php endif; ?>
                                </p>
                                <?php if ($coupon['minimum_amount'] > 0): ?>
                                    <p><strong>Valor Mínimo:</strong> ¥<?= number_format($coupon['minimum_amount'], 0) ?></p>
                                <?php endif; ?>
                                <?php if ($coupon['maximum_discount']): ?>
                                    <p><strong>Desconto Máximo:</strong> ¥<?= number_format($coupon['maximum_discount'], 0) ?></p>
                                <?php endif; ?>
                            </div>
                            
                            <div>
                                <h4>Validade e Limites</h4>
                                <p><strong>Válido de:</strong> <?= date('d/m/Y', strtotime($coupon['valid_from'])) ?></p>
                                <p><strong>Válido até:</strong> <?= $coupon['valid_until'] ? date('d/m/Y', strtotime($coupon['valid_until'])) : 'Sem prazo' ?></p>
                                <p><strong>Limite de uso:</strong> <?= $coupon['usage_limit'] ? number_format($coupon['usage_limit']) : 'Ilimitado' ?></p>
                                <p><strong>Limite por cliente:</strong> <?= $coupon['usage_limit_per_customer'] ? number_format($coupon['usage_limit_per_customer']) : 'Ilimitado' ?></p>
                                <p><strong>Status:</strong> 
                                    <?php
                                    $status = 'active';
                                    if ($coupon['status'] === 'inactive') {
                                        $status = 'inactive';
                                    } elseif ($coupon['valid_until'] && strtotime($coupon['valid_until']) < time()) {
                                        $status = 'expired';
                                    } elseif ($coupon['usage_limit'] && $usageStats['total_uses'] >= $coupon['usage_limit']) {
                                        $status = 'expired';
                                    }
                                    
                                    $statusLabels = [
                                        'active' => 'Ativo',
                                        'inactive' => 'Inativo',
                                        'expired' => 'Expirado'
                                    ];
                                    ?>
                                    <span class="status-badge status-<?= $status ?>">
                                        <?= $statusLabels[$status] ?>
                                    </span>
                                </p>
                                <p><strong>Criado em:</strong> <?= date('d/m/Y H:i', strtotime($coupon['created_at'])) ?></p>
                            </div>
                        </div>
                        
                        <div style="margin-top: 2rem;">
                            <a href="/admin/promotions.php?action=edit&id=<?= $coupon['id'] ?>" class="btn">
                                <i class="fas fa-edit"></i> Editar Cupom
                            </a>
                        </div>
                    </div>
                </div>

                <?php if (!empty($recentUses)): ?>
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-history"></i> Últimos Usos
                        </div>
                        <div class="card-body">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Pedido</th>
                                        <th>Cliente</th>
                                        <th>Desconto Aplicado</th>
                                        <th>Data</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentUses as $use): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($use['order_number']) ?></td>
                                            <td>
                                                <?= htmlspecialchars($use['customer_name']) ?><br>
                                                <small><?= htmlspecialchars($use['customer_email']) ?></small>
                                            </td>
                                            <td>¥<?= number_format($use['discount_amount'], 0) ?></td>
                                            <td><?= date('d/m/Y H:i', strtotime($use['created_at'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </main>
    </div>

    <script>
        function updateValueLabel() {
            const type = document.getElementById('type').value;
            const label = document.getElementById('value-label');
            const help = document.getElementById('value-help');
            
            if (type === 'percentage') {
                label.textContent = 'Percentual de Desconto (%)';
                help.textContent = 'Digite o percentual (ex: 20 para 20%)';
            } else {
                label.textContent = 'Valor do Desconto (¥)';
                help.textContent = 'Digite o valor em ienes (ex: 1000)';
            }
        }
        
        async function generateCode() {
            try {
                const response = await fetch('/admin/promotions.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'action=generate_code'
                });
                
                const result = await response.json();
                document.getElementById('code').value = result.code;
            } catch (error) {
                console.error('Erro ao gerar código:', error);
            }
        }
        
        // Inicializar
        document.addEventListener('DOMContentLoaded', function() {
            updateValueLabel();
        });
    </script>
</body>
</html>