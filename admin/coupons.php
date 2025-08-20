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

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add' || $action === 'edit') {
        $couponData = [
            'code' => strtoupper(trim($_POST['code'] ?? '')),
            'type' => $_POST['type'] ?? 'percentage',
            'value' => floatval($_POST['value'] ?? 0),
            'minimum_amount' => !empty($_POST['minimum_amount']) ? floatval($_POST['minimum_amount']) : 0,
            'maximum_discount' => !empty($_POST['maximum_discount']) ? floatval($_POST['maximum_discount']) : null,
            'usage_limit' => !empty($_POST['usage_limit']) ? intval($_POST['usage_limit']) : null,
            'valid_from' => $_POST['valid_from'] ?? date('Y-m-d'),
            'valid_until' => $_POST['valid_until'] ?? '',
            'status' => $_POST['status'] ?? 'active'
        ];
        
        // Validações
        if (empty($couponData['code']) || $couponData['value'] <= 0 || empty($couponData['valid_until'])) {
            $error = 'Por favor, preencha todos os campos obrigatórios.';
        } elseif ($couponData['type'] === 'percentage' && $couponData['value'] > 100) {
            $error = 'Desconto percentual não pode ser maior que 100%.';
        } elseif (strtotime($couponData['valid_from']) > strtotime($couponData['valid_until'])) {
            $error = 'Data de início deve ser anterior à data de fim.';
        } else {
            try {
                if ($action === 'add') {
                    // Verificar se código já existe
                    $existingCode = $db->fetch("SELECT id FROM coupons WHERE code = ?", [$couponData['code']]);
                    if ($existingCode) {
                        $error = 'Código do cupom já existe. Use um código único.';
                    } else {
                        $db->insert('coupons', $couponData);
                        $message = 'Cupom criado com sucesso!';
                        $action = 'list';
                    }
                } else {
                    // Verificar se código já existe (exceto o cupom atual)
                    $existingCode = $db->fetch("SELECT id FROM coupons WHERE code = ? AND id != ?", [$couponData['code'], $couponId]);
                    if ($existingCode) {
                        $error = 'Código do cupom já existe. Use um código único.';
                    } else {
                        $db->update('coupons', $couponData, 'id = ?', [$couponId]);
                        $message = 'Cupom atualizado com sucesso!';
                    }
                }
            } catch (Exception $e) {
                $error = 'Erro ao salvar cupom: ' . $e->getMessage();
            }
        }
    }
}

// Deletar cupom
if ($action === 'delete' && $couponId) {
    try {
        $db->update('coupons', ['status' => 'inactive'], 'id = ?', [$couponId]);
        $message = 'Cupom desativado com sucesso!';
        $action = 'list';
    } catch (Exception $e) {
        $error = 'Erro ao desativar cupom: ' . $e->getMessage();
    }
}

// Buscar dados do cupom para edição
$coupon = null;
if (($action === 'edit' || $action === 'view') && $couponId) {
    $coupon = $db->fetch("SELECT * FROM coupons WHERE id = ?", [$couponId]);
    if (!$coupon) {
        $error = 'Cupom não encontrado.';
        $action = 'list';
    }
}

// Buscar lista de cupons
$coupons = [];
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$type = $_GET['type'] ?? '';

if ($action === 'list') {
    $sql = "SELECT *, 
                   CASE 
                       WHEN valid_until < CURDATE() THEN 'expired'
                       WHEN valid_from > CURDATE() THEN 'scheduled'
                       ELSE status
                   END as display_status,
                   (CASE WHEN usage_limit IS NOT NULL THEN ROUND((used_count / usage_limit) * 100, 1) ELSE 0 END) as usage_percentage
            FROM coupons 
            WHERE 1=1";
    $params = [];
    
    if ($search) {
        $sql .= " AND code LIKE ?";
        $params[] = "%{$search}%";
    }
    
    if ($status) {
        if ($status === 'expired') {
            $sql .= " AND valid_until < CURDATE()";
        } elseif ($status === 'scheduled') {
            $sql .= " AND valid_from > CURDATE()";
        } else {
            $sql .= " AND status = ? AND valid_until >= CURDATE() AND valid_from <= CURDATE()";
            $params[] = $status;
        }
    }
    
    if ($type) {
        $sql .= " AND type = ?";
        $params[] = $type;
    }
    
    $sql .= " ORDER BY created_at DESC";
    
    $coupons = $db->fetchAll($sql, $params);
}

// Estatísticas
$stats = [];
if ($action === 'list') {
    $stats['total'] = $db->fetch("SELECT COUNT(*) as count FROM coupons")['count'];
    $stats['active'] = $db->fetch("SELECT COUNT(*) as count FROM coupons WHERE status = 'active' AND valid_from <= CURDATE() AND valid_until >= CURDATE()")['count'];
    $stats['expired'] = $db->fetch("SELECT COUNT(*) as count FROM coupons WHERE valid_until < CURDATE()")['count'];
    $stats['used_today'] = $db->fetch("SELECT SUM(used_count) as count FROM coupons WHERE DATE(created_at) = CURDATE()")['count'] ?: 0;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão de Cupons - Gourmeria.jp</title>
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
            text-align: center;
        }
        
        .admin-logo {
            font-size: 1.5rem;
            font-weight: bold;
            color: #d4af37;
            margin-bottom: 0.5rem;
        }
        
        .nav-menu {
            list-style: none;
            padding: 2rem 0;
        }
        
        .nav-menu li {
            margin-bottom: 0.25rem;
        }
        
        .nav-menu a {
            display: block;
            padding: 1rem 2rem;
            color: white;
            text-decoration: none;
            transition: all 0.3s;
            border-left: 3px solid transparent;
        }
        
        .nav-menu a:hover,
        .nav-menu a.active {
            background: rgba(212, 175, 55, 0.1);
            border-left-color: #d4af37;
            color: #d4af37;
        }
        
        .nav-menu i {
            width: 20px;
            margin-right: 0.5rem;
        }
        
        /* Main Content */
        .main-content {
            background: #f8f9fa;
            overflow-y: auto;
        }
        
        .top-bar {
            background: white;
            padding: 1rem 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .page-title {
            color: #2c1810;
            font-size: 1.5rem;
            font-weight: bold;
        }
        
        .top-actions a {
            display: inline-block;
            padding: 0.8rem 1.5rem;
            background: #d4af37;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.3s;
        }
        
        .top-actions a:hover {
            background: #b8941f;
            color: white;
            text-decoration: none;
        }
        
        .content-area {
            padding: 2rem;
        }
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            text-align: center;
            border-left: 4px solid #d4af37;
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: #2c1810;
            margin-bottom: 0.5rem;
        }
        
        .stat-label {
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Filters */
        .filters {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .filters-row {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto;
            gap: 1rem;
            align-items: end;
        }
        
        .form-group {
            margin-bottom: 0;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: #333;
            font-weight: 500;
            font-size: 0.9rem;
        }
        
        .form-group input,
        .form-group select {
            width: 100%;
            padding: 0.8rem;
            border: 2px solid #e1e1e1;
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s;
        }
        
        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }
        
        .btn {
            display: inline-block;
            padding: 0.8rem 1.5rem;
            background: #d4af37;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
        }
        
        .btn:hover {
            background: #b8941f;
            color: white;
            text-decoration: none;
        }
        
        .btn-secondary {
            background: #6c757d;
        }
        
        .btn-secondary:hover {
            background: #545b62;
        }
        
        .btn-danger {
            background: #e74c3c;
        }
        
        .btn-danger:hover {
            background: #c0392b;
        }
        
        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
        }
        
        /* Coupons Table */
        .coupons-table {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .table th,
        .table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .table th {
            background: #f8f9fa;
            color: #2c1810;
            font-weight: bold;
            font-size: 0.9rem;
        }
        
        .table tr:hover {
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
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }
        
        .status-expired {
            background: #e2e3e5;
            color: #383d41;
        }
        
        .status-scheduled {
            background: #cce5ff;
            color: #004085;
        }
        
        .coupon-code {
            font-family: 'Courier New', monospace;
            background: #f8f9fa;
            padding: 0.3rem 0.6rem;
            border-radius: 4px;
            font-weight: bold;
            color: #d4af37;
        }
        
        .usage-bar {
            width: 100px;
            height: 6px;
            background: #e1e1e1;
            border-radius: 3px;
            overflow: hidden;
            position: relative;
        }
        
        .usage-fill {
            height: 100%;
            background: #d4af37;
            transition: width 0.3s;
        }
        
        .discount-value {
            font-weight: bold;
            color: #27ae60;
        }
        
        /* Form Styles */
        .form-container {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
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
        }
        
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }
        
        .form-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-start;
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 1px solid #f0f0f0;
        }
        
        .alert {
            padding: 1rem 1.5rem;
            border-radius: 10px;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .help-text {
            font-size: 0.9rem;
            color: #666;
            margin-top: 0.25rem;
        }
        
        .required {
            color: #e74c3c;
        }
        
        .coupon-preview {
            background: linear-gradient(135deg, #d4af37, #b8941f);
            color: white;
            padding: 1.5rem;
            border-radius: 15px;
            text-align: center;
            margin-bottom: 1rem;
        }
        
        .coupon-preview .code {
            font-size: 1.5rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
            font-family: 'Courier New', monospace;
        }
        
        .coupon-preview .discount {
            font-size: 1.2rem;
            margin-bottom: 0.5rem;
        }
        
        .coupon-preview .validity {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        @media (max-width: 1024px) {
            .admin-layout {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                display: none;
            }
            
            .filters-row {
                grid-template-columns: 1fr;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            }
        }
    </style>
</head>
<body>
    <div class="admin-layout">
        <!-- Sidebar -->
        <aside class="sidebar">
            <div class="sidebar-header">
                <div class="admin-logo">Gourmeria</div>
            </div>
            
            <nav>
                <ul class="nav-menu">
                    <li><a href="/admin/dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                    <li><a href="/admin/orders.php"><i class="fas fa-box"></i> Pedidos</a></li>
                    <li><a href="/admin/products.php"><i class="fas fa-shopping-bag"></i> Produtos</a></li>
                    <li><a href="/admin/categories.php"><i class="fas fa-tags"></i> Categorias</a></li>
                    <li><a href="/admin/customers.php"><i class="fas fa-users"></i> Clientes</a></li>
                    <li><a href="/admin/coupons.php" class="active"><i class="fas fa-ticket-alt"></i> Cupons</a></li>
                    <li><a href="/admin/settings.php"><i class="fas fa-cog"></i> Configurações</a></li>
                </ul>
            </nav>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <div class="top-bar">
                <h1 class="page-title">
                    <i class="fas fa-ticket-alt"></i> 
                    <?php
                    switch ($action) {
                        case 'add': echo 'Criar Cupom'; break;
                        case 'edit': echo 'Editar Cupom'; break;
                        case 'view': echo 'Visualizar Cupom'; break;
                        default: echo 'Gestão de Cupons'; break;
                    }
                    ?>
                </h1>
                <div class="top-actions">
                    <?php if ($action === 'list'): ?>
                        <a href="/admin/coupons.php?action=add">
                            <i class="fas fa-plus"></i> Criar Cupom
                        </a>
                    <?php else: ?>
                        <a href="/admin/coupons.php">
                            <i class="fas fa-arrow-left"></i> Voltar à Lista
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="content-area">
                <!-- Alerts -->
                <?php if ($message): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i>
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-circle"></i>
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <?php if ($action === 'list'): ?>
                    <!-- Statistics -->
                    <div class="stats-grid">
                        <div class="stat-card">
                            <div class="stat-number"><?= $stats['total'] ?></div>
                            <div class="stat-label">Total de Cupons</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?= $stats['active'] ?></div>
                            <div class="stat-label">Cupons Ativos</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?= $stats['expired'] ?></div>
                            <div class="stat-label">Cupons Expirados</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?= $stats['used_today'] ?></div>
                            <div class="stat-label">Usos Hoje</div>
                        </div>
                    </div>

                    <!-- Filters -->
                    <div class="filters">
                        <form method="GET" action="">
                            <div class="filters-row">
                                <div class="form-group">
                                    <label for="search">Buscar Código</label>
                                    <input type="text" id="search" name="search" value="<?= htmlspecialchars($search) ?>" 
                                           placeholder="Código do cupom">
                                </div>
                                <div class="form-group">
                                    <label for="status">Status</label>
                                    <select id="status" name="status">
                                        <option value="">Todos os status</option>
                                        <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Ativo</option>
                                        <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inativo</option>
                                        <option value="expired" <?= $status === 'expired' ? 'selected' : '' ?>>Expirado</option>
                                        <option value="scheduled" <?= $status === 'scheduled' ? 'selected' : '' ?>>Agendado</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="type">Tipo</label>
                                    <select id="type" name="type">
                                        <option value="">Todos os tipos</option>
                                        <option value="percentage" <?= $type === 'percentage' ? 'selected' : '' ?>>Percentual</option>
                                        <option value="fixed" <?= $type === 'fixed' ? 'selected' : '' ?>>Valor Fixo</option>
                                    </select>
                                </div>
                                <div>
                                    <button type="submit" class="btn">
                                        <i class="fas fa-search"></i> Filtrar
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>

                    <!-- Coupons Table -->
                    <?php if (!empty($coupons)): ?>
                        <div class="coupons-table">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Código</th>
                                        <th>Tipo</th>
                                        <th>Desconto</th>
                                        <th>Validade</th>
                                        <th>Uso</th>
                                        <th>Status</th>
                                        <th>Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($coupons as $coup): ?>
                                    <tr>
                                        <td>
                                            <span class="coupon-code"><?= htmlspecialchars($coup['code']) ?></span>
                                        </td>
                                        <td>
                                            <?= $coup['type'] === 'percentage' ? 'Percentual' : 'Valor Fixo' ?>
                                        </td>
                                        <td>
                                            <span class="discount-value">
                                                <?php if ($coup['type'] === 'percentage'): ?>
                                                    <?= $coup['value'] ?>%
                                                <?php else: ?>
                                                    ¥<?= number_format($coup['value'], 0) ?>
                                                <?php endif; ?>
                                            </span>
                                            <?php if ($coup['minimum_amount'] > 0): ?>
                                                <br><small>Mín: ¥<?= number_format($coup['minimum_amount'], 0) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div><?= date('d/m/Y', strtotime($coup['valid_from'])) ?></div>
                                            <div><?= date('d/m/Y', strtotime($coup['valid_until'])) ?></div>
                                        </td>
                                        <td>
                                            <?php if ($coup['usage_limit']): ?>
                                                <div><?= $coup['used_count'] ?> / <?= $coup['usage_limit'] ?></div>
                                                <div class="usage-bar">
                                                    <div class="usage-fill" style="width: <?= min($coup['usage_percentage'], 100) ?>%"></div>
                                                </div>
                                            <?php else: ?>
                                                <div><?= $coup['used_count'] ?> usos</div>
                                                <small>Ilimitado</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?= $coup['display_status'] ?>">
                                                <?= ucfirst($coup['display_status']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="/admin/coupons.php?action=edit&id=<?= $coup['id'] ?>" class="btn btn-sm">
                                                <i class="fas fa-edit"></i> Editar
                                            </a>
                                            <button onclick="deleteCoupon(<?= $coup['id'] ?>)" class="btn btn-danger btn-sm">
                                                <i class="fas fa-trash"></i> Excluir
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div style="text-align: center; padding: 4rem; color: #666;">
                            <i class="fas fa-ticket-alt" style="font-size: 3rem; margin-bottom: 1rem; color: #ddd;"></i>
                            <h3>Nenhum cupom encontrado</h3>
                            <p>Crie seu primeiro cupom para oferecer descontos aos clientes.</p>
                            <a href="/admin/coupons.php?action=add" class="btn" style="margin-top: 1rem;">
                                <i class="fas fa-plus"></i> Criar Cupom
                            </a>
                        </div>
                    <?php endif; ?>

                <?php elseif ($action === 'add' || $action === 'edit'): ?>
                    <!-- Coupon Form -->
                    <div class="form-container">
                        <?php if ($action === 'edit' && $coupon): ?>
                            <!-- Preview do cupom -->
                            <div class="coupon-preview">
                                <div class="code"><?= htmlspecialchars($coupon['code']) ?></div>
                                <div class="discount">
                                    <?php if ($coupon['type'] === 'percentage'): ?>
                                        <?= $coupon['value'] ?>% de desconto
                                    <?php else: ?>
                                        ¥<?= number_format($coupon['value'], 0) ?> de desconto
                                    <?php endif; ?>
                                </div>
                                <div class="validity">
                                    Válido de <?= date('d/m/Y', strtotime($coupon['valid_from'])) ?> 
                                    até <?= date('d/m/Y', strtotime($coupon['valid_until'])) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="">
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="code">Código do Cupom <span class="required">*</span></label>
                                    <input type="text" id="code" name="code" required 
                                           value="<?= htmlspecialchars($coupon['code'] ?? '') ?>"
                                           style="text-transform: uppercase;">
                                    <div class="help-text">Use apenas letras e números (ex: DESCONTO10)</div>
                                </div>
                                <div class="form-group">
                                    <label for="type">Tipo de Desconto <span class="required">*</span></label>
                                    <select id="type" name="type" required onchange="updateDiscountType()">
                                        <option value="percentage" <?= ($coupon['type'] ?? 'percentage') === 'percentage' ? 'selected' : '' ?>>Percentual (%)</option>
                                        <option value="fixed" <?= ($coupon['type'] ?? '') === 'fixed' ? 'selected' : '' ?>>Valor Fixo (¥)</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="value">Valor do Desconto <span class="required">*</span></label>
                                    <input type="number" id="value" name="value" step="0.01" min="0" required 
                                           value="<?= $coupon['value'] ?? '' ?>">
                                    <div class="help-text" id="value-help">Digite o percentual de desconto (ex: 10 para 10%)</div>
                                </div>
                                <div class="form-group">
                                    <label for="minimum_amount">Valor Mínimo da Compra (¥)</label>
                                    <input type="number" id="minimum_amount" name="minimum_amount" step="0.01" min="0" 
                                           value="<?= $coupon['minimum_amount'] ?? '' ?>">
                                    <div class="help-text">Deixe 0 para não ter valor mínimo</div>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="maximum_discount">Desconto Máximo (¥)</label>
                                    <input type="number" id="maximum_discount" name="maximum_discount" step="0.01" min="0" 
                                           value="<?= $coupon['maximum_discount'] ?? '' ?>">
                                    <div class="help-text">Para cupons percentuais. Deixe vazio para ilimitado</div>
                                </div>
                                <div class="form-group">
                                    <label for="usage_limit">Limite de Uso</label>
                                    <input type="number" id="usage_limit" name="usage_limit" min="1" 
                                           value="<?= $coupon['usage_limit'] ?? '' ?>">
                                    <div class="help-text">Deixe vazio para uso ilimitado</div>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="valid_from">Data de Início <span class="required">*</span></label>
                                    <input type="date" id="valid_from" name="valid_from" required 
                                           value="<?= $coupon['valid_from'] ?? date('Y-m-d') ?>">
                                </div>
                                <div class="form-group">
                                    <label for="valid_until">Data de Fim <span class="required">*</span></label>
                                    <input type="date" id="valid_until" name="valid_until" required 
                                           value="<?= $coupon['valid_until'] ?? '' ?>">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="status">Status</label>
                                <select id="status" name="status">
                                    <option value="active" <?= ($coupon['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Ativo</option>
                                    <option value="inactive" <?= ($coupon['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inativo</option>
                                </select>
                            </div>
                            
                            <div class="form-actions">
                                <button type="submit" class="btn">
                                    <i class="fas fa-save"></i> 
                                    <?= $action === 'add' ? 'Criar Cupom' : 'Atualizar Cupom' ?>
                                </button>
                                <a href="/admin/coupons.php" class="btn btn-secondary">
                                    <i class="fas fa-times"></i> Cancelar
                                </a>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script>
        function deleteCoupon(couponId) {
            if (confirm('Tem certeza que deseja desativar este cupom?')) {
                window.location.href = `/admin/coupons.php?action=delete&id=${couponId}`;
            }
        }
        
        function updateDiscountType() {
            const type = document.getElementById('type').value;
            const valueHelp = document.getElementById('value-help');
            const valueInput = document.getElementById('value');
            
            if (type === 'percentage') {
                valueHelp.textContent = 'Digite o percentual de desconto (ex: 10 para 10%)';
                valueInput.setAttribute('max', '100');
            } else {
                valueHelp.textContent = 'Digite o valor fixo de desconto em ienes (ex: 500)';
                valueInput.removeAttribute('max');
            }
        }
        
        // Gerar código automaticamente
        function generateCouponCode() {
            const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
            let result = '';
            for (let i = 0; i < 8; i++) {
                result += chars.charAt(Math.floor(Math.random() * chars.length));
            }
            document.getElementById('code').value = result;
        }
        
        // Adicionar botão para gerar código
        document.addEventListener('DOMContentLoaded', function() {
            const codeInput = document.getElementById('code');
            if (codeInput && !codeInput.value) {
                const generateBtn = document.createElement('button');
                generateBtn.type = 'button';
                generateBtn.className = 'btn btn-secondary btn-sm';
                generateBtn.style.marginTop = '0.5rem';
                generateBtn.innerHTML = '<i class="fas fa-random"></i> Gerar Código';
                generateBtn.onclick = generateCouponCode;
                
                codeInput.parentNode.appendChild(generateBtn);
            }
            
            updateDiscountType();
        });
    </script>
</body>
</html>