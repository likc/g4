<?php
require_once '../includes/auth.php';

// Verificar se é admin
requireAdmin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();

$action = $_GET['action'] ?? 'list';
$productId = $_GET['product_id'] ?? null;
$message = '';
$error = '';

// Filtros
$search = $_GET['search'] ?? '';
$category = $_GET['category'] ?? '';
$stockStatus = $_GET['stock_status'] ?? '';
$lowStock = $_GET['low_stock'] ?? '';

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        switch ($_POST['action']) {
            case 'update_stock':
                $productId = $_POST['product_id'] ?? null;
                $newQuantity = intval($_POST['quantity'] ?? 0);
                $reason = trim($_POST['reason'] ?? '');
                
                if ($productId && $newQuantity >= 0) {
                    // Buscar quantidade atual
                    $currentProduct = $db->fetch("SELECT stock_quantity, name FROM products WHERE id = ?", [$productId]);
                    if ($currentProduct) {
                        $oldQuantity = $currentProduct['stock_quantity'];
                        $difference = $newQuantity - $oldQuantity;
                        
                        // Atualizar quantidade no produto
                        $db->update('products', ['stock_quantity' => $newQuantity], 'id = ?', [$productId]);
                        
                        // Registrar movimento de estoque
                        $db->insert('stock_movements', [
                            'product_id' => $productId,
                            'type' => $difference > 0 ? 'in' : 'out',
                            'quantity' => abs($difference),
                            'reason' => $reason ?: ($difference > 0 ? 'Ajuste de entrada' : 'Ajuste de saída'),
                            'admin_id' => $user['id'],
                            'created_at' => date('Y-m-d H:i:s')
                        ]);
                        
                        $message = "Estoque atualizado com sucesso! {$currentProduct['name']}: {$oldQuantity} → {$newQuantity}";
                    }
                }
                break;
                
            case 'bulk_update':
                $updates = $_POST['bulk_updates'] ?? [];
                $reason = trim($_POST['bulk_reason'] ?? 'Atualização em lote');
                $successCount = 0;
                
                foreach ($updates as $productId => $newQuantity) {
                    if (is_numeric($newQuantity) && $newQuantity >= 0) {
                        $currentProduct = $db->fetch("SELECT stock_quantity FROM products WHERE id = ?", [$productId]);
                        if ($currentProduct) {
                            $oldQuantity = $currentProduct['stock_quantity'];
                            $difference = intval($newQuantity) - $oldQuantity;
                            
                            if ($difference != 0) {
                                $db->update('products', ['stock_quantity' => intval($newQuantity)], 'id = ?', [$productId]);
                                
                                $db->insert('stock_movements', [
                                    'product_id' => $productId,
                                    'type' => $difference > 0 ? 'in' : 'out',
                                    'quantity' => abs($difference),
                                    'reason' => $reason,
                                    'admin_id' => $user['id'],
                                    'created_at' => date('Y-m-d H:i:s')
                                ]);
                                
                                $successCount++;
                            }
                        }
                    }
                }
                
                $message = "Atualização em lote concluída! {$successCount} produtos atualizados.";
                break;
                
            case 'set_low_stock_alert':
                $productId = $_POST['product_id'] ?? null;
                $lowStockThreshold = intval($_POST['low_stock_threshold'] ?? 0);
                
                if ($productId) {
                    $db->update('products', ['low_stock_threshold' => $lowStockThreshold], 'id = ?', [$productId]);
                    $message = 'Alerta de estoque baixo configurado com sucesso!';
                }
                break;
                
            case 'export_stock':
                $products = $db->fetchAll("
                    SELECT p.*, c.name as category_name
                    FROM products p
                    LEFT JOIN categories c ON p.category_id = c.id
                    WHERE p.status != 'deleted'
                    ORDER BY p.name
                ");
                
                header('Content-Type: text/csv');
                header('Content-Disposition: attachment; filename="estoque_' . date('Y-m-d') . '.csv"');
                
                $output = fopen('php://output', 'w');
                fputcsv($output, ['SKU', 'Produto', 'Categoria', 'Estoque Atual', 'Alerta Baixo Estoque', 'Status Estoque', 'Preço']);
                
                foreach ($products as $product) {
                    $stockStatus = 'Em Estoque';
                    if ($product['stock_quantity'] <= 0) {
                        $stockStatus = 'Sem Estoque';
                    } elseif ($product['stock_quantity'] <= ($product['low_stock_threshold'] ?: 5)) {
                        $stockStatus = 'Estoque Baixo';
                    }
                    
                    fputcsv($output, [
                        $product['sku'],
                        $product['name'],
                        $product['category_name'],
                        $product['stock_quantity'],
                        $product['low_stock_threshold'] ?: 5,
                        $stockStatus,
                        '¥' . number_format($product['price'], 0)
                    ]);
                }
                
                fclose($output);
                exit;
        }
    } catch (Exception $e) {
        $error = 'Erro ao processar ação: ' . $e->getMessage();
    }
}

// Criar tabela de movimentos de estoque se não existir
try {
    $db->query("CREATE TABLE IF NOT EXISTS stock_movements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_id INT NOT NULL,
        type ENUM('in', 'out') NOT NULL,
        quantity INT NOT NULL,
        reason VARCHAR(255) NOT NULL,
        admin_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
        FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE
    )");
} catch (Exception $e) {
    // Tabela já existe ou erro na criação
}

// Buscar dados para exibição
$sql = "SELECT p.*, c.name as category_name,
               (SELECT COUNT(*) FROM stock_movements sm WHERE sm.product_id = p.id) as movement_count
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.status != 'deleted'";
$params = [];

if ($search) {
    $sql .= " AND (p.name LIKE ? OR p.sku LIKE ?)";
    $searchParam = "%{$search}%";
    $params[] = $searchParam;
    $params[] = $searchParam;
}

if ($category) {
    $sql .= " AND p.category_id = ?";
    $params[] = $category;
}

if ($stockStatus === 'out_of_stock') {
    $sql .= " AND p.stock_quantity <= 0";
} elseif ($stockStatus === 'low_stock') {
    $sql .= " AND p.stock_quantity > 0 AND p.stock_quantity <= COALESCE(p.low_stock_threshold, 5)";
} elseif ($stockStatus === 'in_stock') {
    $sql .= " AND p.stock_quantity > COALESCE(p.low_stock_threshold, 5)";
}

if ($lowStock === '1') {
    $sql .= " AND p.stock_quantity <= COALESCE(p.low_stock_threshold, 5)";
}

$sql .= " ORDER BY p.stock_quantity ASC, p.name";

$products = $db->fetchAll($sql, $params);

// Buscar categorias para filtros
$categories = $db->fetchAll("SELECT * FROM categories WHERE status = 'active' ORDER BY name");

// Estatísticas
$stats = [
    'total_products' => $db->fetch("SELECT COUNT(*) as count FROM products WHERE status != 'deleted'")['count'],
    'out_of_stock' => $db->fetch("SELECT COUNT(*) as count FROM products WHERE stock_quantity <= 0 AND status != 'deleted'")['count'],
    'low_stock' => $db->fetch("SELECT COUNT(*) as count FROM products WHERE stock_quantity > 0 AND stock_quantity <= COALESCE(low_stock_threshold, 5) AND status != 'deleted'")['count'],
    'total_value' => $db->fetch("SELECT COALESCE(SUM(stock_quantity * price), 0) as total FROM products WHERE status != 'deleted'")['total']
];

// Buscar movimentos recentes se estiver vendo detalhes
if ($action === 'movements' && $productId) {
    $product = $db->fetch("SELECT * FROM products WHERE id = ?", [$productId]);
    $movements = $db->fetchAll("
        SELECT sm.*, u.name as admin_name
        FROM stock_movements sm
        JOIN users u ON sm.admin_id = u.id
        WHERE sm.product_id = ?
        ORDER BY sm.created_at DESC
        LIMIT 50
    ", [$productId]);
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão de Estoque - Gourmeria.jp</title>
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
            margin-right: 0.75rem;
            width: 1.2rem;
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
            font-size: 1.75rem;
            color: #2c1810;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .top-actions {
            display: flex;
            gap: 1rem;
        }
        
        .top-actions a, .top-actions button {
            background: #d4af37;
            color: white;
            padding: 0.75rem 1.5rem;
            text-decoration: none;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: background 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .top-actions a:hover, .top-actions button:hover {
            background: #b8941f;
        }
        
        /* Alerts */
        .alert {
            padding: 1rem 1.5rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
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
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: #d4af37;
            margin-bottom: 0.5rem;
        }
        
        .stat-label {
            color: #666;
            font-size: 0.9rem;
        }
        
        .stat-card.warning .stat-number {
            color: #f0ad4e;
        }
        
        .stat-card.danger .stat-number {
            color: #d9534f;
        }
        
        /* Filters */
        .filters-section {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }
        
        .filters-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        .filter-group {
            display: flex;
            flex-direction: column;
        }
        
        label {
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: #2c1810;
        }
        
        input, select {
            padding: 0.75rem;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }
        
        input:focus, select:focus {
            outline: none;
            border-color: #d4af37;
        }
        
        /* Buttons */
        .btn {
            background: #d4af37;
            color: white;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: background 0.3s;
            margin-right: 1rem;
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
        
        .btn-warning {
            background: #f0ad4e;
        }
        
        .btn-warning:hover {
            background: #ec971f;
        }
        
        /* Table */
        .table-container {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th {
            background: #f8f9fa;
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            color: #2c1810;
            border-bottom: 2px solid #e9ecef;
        }
        
        td {
            padding: 1rem;
            border-bottom: 1px solid #e9ecef;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        /* Stock status badges */
        .stock-status {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 500;
        }
        
        .stock-in {
            background: #d4edda;
            color: #155724;
        }
        
        .stock-low {
            background: #fff3cd;
            color: #856404;
        }
        
        .stock-out {
            background: #f8d7da;
            color: #721c24;
        }
        
        /* Quick edit */
        .quick-edit {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .quick-edit input {
            width: 80px;
            padding: 0.25rem 0.5rem;
            margin: 0;
        }
        
        .quick-edit button {
            padding: 0.25rem 0.5rem;
            font-size: 0.875rem;
        }
        
        /* Movements table */
        .movement-in {
            color: #28a745;
        }
        
        .movement-out {
            color: #dc3545;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .admin-layout {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                display: none;
            }
            
            .filters-row {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .top-bar {
                flex-direction: column;
                gap: 1rem;
                align-items: flex-start;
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
                    <li><a href="/admin/coupons.php"><i class="fas fa-ticket-alt"></i> Cupons</a></li>
                    <li><a href="/admin/inventory.php" class="active"><i class="fas fa-warehouse"></i> Estoque</a></li>
                    <li><a href="/admin/newsletter.php"><i class="fas fa-envelope"></i> Newsletter</a></li>
                    <li><a href="/admin/settings.php"><i class="fas fa-cog"></i> Configurações</a></li>
                </ul>
            </nav>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <div class="top-bar">
                <h1 class="page-title">
                    <i class="fas fa-warehouse"></i> 
                    <?php
                    switch ($action) {
                        case 'movements': echo 'Movimentações de Estoque'; break;
                        default: echo 'Gestão de Estoque'; break;
                    }
                    ?>
                </h1>
                <div class="top-actions">
                    <?php if ($action === 'list'): ?>
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="action" value="export_stock">
                            <button type="submit" class="btn btn-secondary">
                                <i class="fas fa-download"></i> Exportar Estoque
                            </button>
                        </form>
                        <button onclick="toggleBulkEdit()" class="btn btn-warning">
                            <i class="fas fa-edit"></i> Edição em Lote
                        </button>
                    <?php else: ?>
                        <a href="/admin/inventory.php">
                            <i class="fas fa-arrow-left"></i> Voltar ao Estoque
                        </a>
                    <?php endif; ?>
                </div>
            </div>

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
                <!-- Stats -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-number"><?= number_format($stats['total_products']) ?></div>
                        <div class="stat-label">Total de Produtos</div>
                    </div>
                    <div class="stat-card danger">
                        <div class="stat-number"><?= number_format($stats['out_of_stock']) ?></div>
                        <div class="stat-label">Sem Estoque</div>
                    </div>
                    <div class="stat-card warning">
                        <div class="stat-number"><?= number_format($stats['low_stock']) ?></div>
                        <div class="stat-label">Estoque Baixo</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number">¥<?= number_format($stats['total_value'], 0) ?></div>
                        <div class="stat-label">Valor Total do Estoque</div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="filters-section">
                    <form method="GET">
                        <div class="filters-row">
                            <div class="filter-group">
                                <label for="search">Buscar Produto</label>
                                <input type="text" id="search" name="search" 
                                       value="<?= htmlspecialchars($search) ?>" 
                                       placeholder="Nome ou SKU">
                            </div>
                            <div class="filter-group">
                                <label for="category">Categoria</label>
                                <select id="category" name="category">
                                    <option value="">Todas</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= $cat['id'] ?>" <?= $category == $cat['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($cat['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label for="stock_status">Status do Estoque</label>
                                <select id="stock_status" name="stock_status">
                                    <option value="">Todos</option>
                                    <option value="in_stock" <?= $stockStatus === 'in_stock' ? 'selected' : '' ?>>Em Estoque</option>
                                    <option value="low_stock" <?= $stockStatus === 'low_stock' ? 'selected' : '' ?>>Estoque Baixo</option>
                                    <option value="out_of_stock" <?= $stockStatus === 'out_of_stock' ? 'selected' : '' ?>>Sem Estoque</option>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label>&nbsp;</label>
                                <div>
                                    <input type="checkbox" id="low_stock" name="low_stock" value="1" <?= $lowStock ? 'checked' : '' ?>>
                                    <label for="low_stock" style="margin-bottom: 0;">Apenas Estoque Baixo</label>
                                </div>
                            </div>
                        </div>
                        <button type="submit" class="btn">
                            <i class="fas fa-search"></i> Filtrar
                        </button>
                        <a href="/admin/inventory.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Limpar
                        </a>
                    </form>
                </div>

                <!-- Bulk Edit Form -->
                <div id="bulkEditForm" style="display: none;" class="filters-section">
                    <h3 style="color: #2c1810; margin-bottom: 1rem;">
                        <i class="fas fa-edit"></i> Edição em Lote
                    </h3>
                    <form method="POST">
                        <input type="hidden" name="action" value="bulk_update">
                        <div class="filter-group" style="margin-bottom: 1rem;">
                            <label for="bulk_reason">Motivo da Atualização</label>
                            <input type="text" id="bulk_reason" name="bulk_reason" 
                                   placeholder="Ex: Inventário mensal, Correção de estoque" required>
                        </div>
                        <div id="bulkUpdateInputs"></div>
                        <div style="margin-top: 1rem;">
                            <button type="submit" class="btn">
                                <i class="fas fa-save"></i> Salvar Alterações
                            </button>
                            <button type="button" onclick="toggleBulkEdit()" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancelar
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Lista de Produtos -->
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Produto</th>
                                <th>SKU</th>
                                <th>Categoria</th>
                                <th>Estoque Atual</th>
                                <th>Alerta</th>
                                <th>Status</th>
                                <th>Preço</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($products)): ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; padding: 2rem; color: #666;">
                                        Nenhum produto encontrado.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($products as $product): ?>
                                    <?php
                                    $stockStatus = 'Em Estoque';
                                    $stockClass = 'stock-in';
                                    $lowThreshold = $product['low_stock_threshold'] ?: 5;
                                    
                                    if ($product['stock_quantity'] <= 0) {
                                        $stockStatus = 'Sem Estoque';
                                        $stockClass = 'stock-out';
                                    } elseif ($product['stock_quantity'] <= $lowThreshold) {
                                        $stockStatus = 'Estoque Baixo';
                                        $stockClass = 'stock-low';
                                    }
                                    ?>
                                    <tr data-product-id="<?= $product['id'] ?>">
                                        <td>
                                            <strong><?= htmlspecialchars($product['name']) ?></strong>
                                        </td>
                                        <td><code><?= htmlspecialchars($product['sku']) ?></code></td>
                                        <td><?= htmlspecialchars($product['category_name'] ?: 'Sem categoria') ?></td>
                                        <td>
                                            <span class="stock-quantity" style="font-weight: bold; font-size: 1.1em;">
                                                <?= $product['stock_quantity'] ?>
                                            </span>
                                        </td>
                                        <td><?= $lowThreshold ?></td>
                                        <td>
                                            <span class="stock-status <?= $stockClass ?>">
                                                <?= $stockStatus ?>
                                            </span>
                                        </td>
                                        <td>¥<?= number_format($product['price'], 0) ?></td>
                                        <td>
                                            <div class="quick-edit">
                                                <input type="number" class="stock-input" 
                                                       value="<?= $product['stock_quantity'] ?>" 
                                                       min="0" style="width: 70px;">
                                                <button onclick="updateStock(<?= $product['id'] ?>, this)" 
                                                        class="btn" style="padding: 0.25rem 0.5rem; margin: 0;">
                                                    <i class="fas fa-save"></i>
                                                </button>
                                                <a href="?action=movements&product_id=<?= $product['id'] ?>" 
                                                   class="btn btn-secondary" style="padding: 0.25rem 0.5rem; margin: 0;">
                                                    <i class="fas fa-history"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            <?php elseif ($action === 'movements' && $product): ?>
                <!-- Movimentações do Produto -->
                <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); margin-bottom: 2rem;">
                    <h3 style="color: #2c1810; margin-bottom: 1rem;">
                        Produto: <?= htmlspecialchars($product['name']) ?>
                    </h3>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                        <div><strong>SKU:</strong> <?= htmlspecialchars($product['sku']) ?></div>
                        <div><strong>Estoque Atual:</strong> <?= $product['stock_quantity'] ?></div>
                        <div><strong>Alerta Estoque Baixo:</strong> <?= $product['low_stock_threshold'] ?: 5 ?></div>
                        <div><strong>Preço:</strong> ¥<?= number_format($product['price'], 0) ?></div>
                    </div>
                </div>

                <?php if (!empty($movements)): ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Tipo</th>
                                    <th>Quantidade</th>
                                    <th>Motivo</th>
                                    <th>Administrador</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($movements as $movement): ?>
                                    <tr>
                                        <td><?= date('d/m/Y H:i', strtotime($movement['created_at'])) ?></td>
                                        <td>
                                            <span class="movement-<?= $movement['type'] ?>">
                                                <i class="fas fa-arrow-<?= $movement['type'] === 'in' ? 'up' : 'down' ?>"></i>
                                                <?= $movement['type'] === 'in' ? 'Entrada' : 'Saída' ?>
                                            </span>
                                        </td>
                                        <td>
                                            <strong class="movement-<?= $movement['type'] ?>">
                                                <?= $movement['type'] === 'in' ? '+' : '-' ?><?= $movement['quantity'] ?>
                                            </strong>
                                        </td>
                                        <td><?= htmlspecialchars($movement['reason']) ?></td>
                                        <td><?= htmlspecialchars($movement['admin_name']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div style="text-align: center; padding: 2rem; color: #666; background: white; border-radius: 12px;">
                        Nenhuma movimentação encontrada para este produto.
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </main>
    </div>

    <script>
        function updateStock(productId, button) {
            const row = button.closest('tr');
            const input = row.querySelector('.stock-input');
            const newQuantity = input.value;
            
            if (newQuantity < 0) {
                alert('A quantidade não pode ser negativa.');
                return;
            }
            
            const reason = prompt('Motivo da alteração de estoque:');
            if (reason === null) return;
            
            // Criar form e enviar
            const form = document.createElement('form');
            form.method = 'POST';
            form.style.display = 'none';
            
            form.innerHTML = `
                <input name="action" value="update_stock">
                <input name="product_id" value="${productId}">
                <input name="quantity" value="${newQuantity}">
                <input name="reason" value="${reason}">
            `;
            
            document.body.appendChild(form);
            form.submit();
        }
        
        function toggleBulkEdit() {
            const form = document.getElementById('bulkEditForm');
            const inputsContainer = document.getElementById('bulkUpdateInputs');
            
            if (form.style.display === 'none') {
                // Mostrar formulário de edição em lote
                form.style.display = 'block';
                
                // Criar inputs para cada produto visível
                inputsContainer.innerHTML = '';
                const rows = document.querySelectorAll('tbody tr[data-product-id]');
                
                rows.forEach(row => {
                    const productId = row.dataset.productId;
                    const productName = row.querySelector('td:first-child strong').textContent;
                    const currentStock = row.querySelector('.stock-quantity').textContent;
                    
                    const div = document.createElement('div');
                    div.style.cssText = 'display: grid; grid-template-columns: 2fr 1fr; gap: 1rem; align-items: center; margin-bottom: 0.5rem; padding: 0.5rem; border: 1px solid #e9ecef; border-radius: 6px;';
                    div.innerHTML = `
                        <label>${productName} (atual: ${currentStock})</label>
                        <input type="number" name="bulk_updates[${productId}]" value="${currentStock}" min="0" style="margin: 0;">
                    `;
                    inputsContainer.appendChild(div);
                });
            } else {
                // Esconder formulário
                form.style.display = 'none';
            }
        }
    </script>
</body>
</html>