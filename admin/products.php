<?php
require_once '../includes/auth.php';

// Verificar se é admin
requireAdmin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();

$action = $_GET['action'] ?? 'list';
$productId = $_GET['id'] ?? null;
$message = '';
$error = '';

// Buscar categorias para os selects
$categories = $db->fetchAll("SELECT * FROM categories WHERE status = 'active' ORDER BY name");

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add' || $action === 'edit') {
        $productData = [
            'name' => trim($_POST['name'] ?? ''),
            'slug' => trim($_POST['slug'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'short_description' => trim($_POST['short_description'] ?? ''),
            'sku' => trim($_POST['sku'] ?? ''),
            'price' => floatval($_POST['price'] ?? 0),
            'sale_price' => !empty($_POST['sale_price']) ? floatval($_POST['sale_price']) : null,
            'cost_price' => !empty($_POST['cost_price']) ? floatval($_POST['cost_price']) : null,
            'weight' => !empty($_POST['weight']) ? floatval($_POST['weight']) : null,
            'dimensions' => trim($_POST['dimensions'] ?? ''),
            'category_id' => intval($_POST['category_id'] ?? 0),
            'stock_quantity' => intval($_POST['stock_quantity'] ?? 0),
            'stock_status' => $_POST['stock_status'] ?? 'in_stock',
            'manage_stock' => isset($_POST['manage_stock']) ? 1 : 0,
            'featured' => isset($_POST['featured']) ? 1 : 0,
            'status' => $_POST['status'] ?? 'active',
            'meta_title' => trim($_POST['meta_title'] ?? ''),
            'meta_description' => trim($_POST['meta_description'] ?? '')
        ];
        
        // Gerar slug se não fornecido
        if (empty($productData['slug'])) {
            $productData['slug'] = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $productData['name'])));
        }
        
        // Validações
        if (empty($productData['name']) || empty($productData['sku']) || $productData['price'] <= 0 || $productData['category_id'] <= 0) {
            $error = 'Por favor, preencha todos os campos obrigatórios.';
        } else {
            try {
                if ($action === 'add') {
                    // Verificar se SKU já existe
                    $existingSku = $db->fetch("SELECT id FROM products WHERE sku = ?", [$productData['sku']]);
                    if ($existingSku) {
                        $error = 'SKU já existe. Use um SKU único.';
                    } else {
                        $newProductId = $db->insert('products', $productData);
                        $message = 'Produto adicionado com sucesso!';
                        $action = 'edit';
                        $productId = $newProductId;
                    }
                } else {
                    // Verificar se SKU já existe (exceto o produto atual)
                    $existingSku = $db->fetch("SELECT id FROM products WHERE sku = ? AND id != ?", [$productData['sku'], $productId]);
                    if ($existingSku) {
                        $error = 'SKU já existe. Use um SKU único.';
                    } else {
                        $db->update('products', $productData, 'id = ?', [$productId]);
                        $message = 'Produto atualizado com sucesso!';
                    }
                }
            } catch (Exception $e) {
                $error = 'Erro ao salvar produto: ' . $e->getMessage();
            }
        }
    }
}

// Deletar produto
if ($action === 'delete' && $productId) {
    try {
        $db->update('products', ['status' => 'inactive'], 'id = ?', [$productId]);
        $message = 'Produto removido com sucesso!';
        $action = 'list';
    } catch (Exception $e) {
        $error = 'Erro ao remover produto: ' . $e->getMessage();
    }
}

// Buscar dados do produto para edição
$product = null;
if (($action === 'edit' || $action === 'view') && $productId) {
    $product = $db->fetch("SELECT * FROM products WHERE id = ?", [$productId]);
    if (!$product) {
        $error = 'Produto não encontrado.';
        $action = 'list';
    }
}

// Buscar lista de produtos
$products = [];
$search = $_GET['search'] ?? '';
$category = $_GET['category'] ?? '';
$status = $_GET['status'] ?? '';

if ($action === 'list') {
    $sql = "SELECT p.*, c.name as category_name 
            FROM products p 
            LEFT JOIN categories c ON p.category_id = c.id 
            WHERE 1=1";
    $params = [];
    
    if ($search) {
        $sql .= " AND (p.name LIKE ? OR p.sku LIKE ?)";
        $params[] = "%{$search}%";
        $params[] = "%{$search}%";
    }
    
    if ($category) {
        $sql .= " AND p.category_id = ?";
        $params[] = $category;
    }
    
    if ($status) {
        $sql .= " AND p.status = ?";
        $params[] = $status;
    } else {
        $sql .= " AND p.status != 'deleted'";
    }
    
    $sql .= " ORDER BY p.created_at DESC";
    
    $products = $db->fetchAll($sql, $params);
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão de Produtos - Gourmeria.jp</title>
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
        
        /* Sidebar (mesmo estilo do dashboard) */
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
            grid-template-columns: 2fr 1fr 1fr 1fr auto;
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
        
        /* Products Grid */
        .products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 1.5rem;
        }
        
        .product-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            transition: all 0.3s;
        }
        
        .product-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }
        
        .product-image {
            width: 100%;
            height: 200px;
            background: linear-gradient(45deg, #d4af37, #b8941f);
            position: relative;
            overflow: hidden;
        }
        
        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .product-badges {
            position: absolute;
            top: 10px;
            right: 10px;
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        
        .badge {
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .badge-featured {
            background: #e74c3c;
            color: white;
        }
        
        .badge-sale {
            background: #27ae60;
            color: white;
        }
        
        .badge-inactive {
            background: #95a5a6;
            color: white;
        }
        
        .product-info {
            padding: 1.5rem;
        }
        
        .product-name {
            font-size: 1.1rem;
            font-weight: bold;
            color: #2c1810;
            margin-bottom: 0.5rem;
        }
        
        .product-category {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }
        
        .product-price {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }
        
        .current-price {
            font-size: 1.2rem;
            font-weight: bold;
            color: #d4af37;
        }
        
        .old-price {
            font-size: 1rem;
            color: #999;
            text-decoration: line-through;
        }
        
        .product-meta {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.5rem;
            margin-bottom: 1rem;
            font-size: 0.9rem;
            color: #666;
        }
        
        .product-actions {
            display: flex;
            gap: 0.5rem;
        }
        
        .product-actions a,
        .product-actions button {
            flex: 1;
            text-align: center;
            padding: 0.5rem;
            font-size: 0.9rem;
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
        
        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }
        
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }
        
        .checkbox-group input[type="checkbox"] {
            width: auto;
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
            
            .products-grid {
                grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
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
                <div class="admin-logo">Gourmeria</div>
            </div>
            
            <nav>
                <ul class="nav-menu">
                    <li><a href="/admin/dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                    <li><a href="/admin/orders.php"><i class="fas fa-box"></i> Pedidos</a></li>
                    <li><a href="/admin/products.php" class="active"><i class="fas fa-shopping-bag"></i> Produtos</a></li>
                    <li><a href="/admin/categories.php"><i class="fas fa-tags"></i> Categorias</a></li>
                    <li><a href="/admin/customers.php"><i class="fas fa-users"></i> Clientes</a></li>
                    <li><a href="/admin/coupons.php"><i class="fas fa-ticket-alt"></i> Cupons</a></li>
                    <li><a href="/admin/settings.php"><i class="fas fa-cog"></i> Configurações</a></li>
                </ul>
            </nav>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <div class="top-bar">
                <h1 class="page-title">
                    <i class="fas fa-shopping-bag"></i> 
                    <?php
                    switch ($action) {
                        case 'add': echo 'Adicionar Produto'; break;
                        case 'edit': echo 'Editar Produto'; break;
                        case 'view': echo 'Visualizar Produto'; break;
                        default: echo 'Gestão de Produtos'; break;
                    }
                    ?>
                </h1>
                <div class="top-actions">
                    <?php if ($action === 'list'): ?>
                        <a href="/admin/products.php?action=add">
                            <i class="fas fa-plus"></i> Adicionar Produto
                        </a>
                    <?php else: ?>
                        <a href="/admin/products.php">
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
                    <!-- Filters -->
                    <div class="filters">
                        <form method="GET" action="">
                            <div class="filters-row">
                                <div class="form-group">
                                    <label for="search">Buscar</label>
                                    <input type="text" id="search" name="search" value="<?= htmlspecialchars($search) ?>" 
                                           placeholder="Nome ou SKU do produto">
                                </div>
                                <div class="form-group">
                                    <label for="category">Categoria</label>
                                    <select id="category" name="category">
                                        <option value="">Todas as categorias</option>
                                        <?php foreach ($categories as $cat): ?>
                                            <option value="<?= $cat['id'] ?>" <?= $category == $cat['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($cat['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="status">Status</label>
                                    <select id="status" name="status">
                                        <option value="">Todos os status</option>
                                        <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Ativo</option>
                                        <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inativo</option>
                                        <option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>Rascunho</option>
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

                    <!-- Products Grid -->
                    <?php if (!empty($products)): ?>
                        <div class="products-grid">
                            <?php foreach ($products as $prod): ?>
                            <div class="product-card">
                                <div class="product-image">
                                    <div class="product-badges">
                                        <?php if ($prod['featured']): ?>
                                            <span class="badge badge-featured">Destaque</span>
                                        <?php endif; ?>
                                        <?php if ($prod['sale_price']): ?>
                                            <span class="badge badge-sale">Oferta</span>
                                        <?php endif; ?>
                                        <?php if ($prod['status'] !== 'active'): ?>
                                            <span class="badge badge-inactive"><?= ucfirst($prod['status']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <div class="product-info">
                                    <h3 class="product-name"><?= htmlspecialchars($prod['name']) ?></h3>
                                    <div class="product-category"><?= htmlspecialchars($prod['category_name']) ?></div>
                                    
                                    <div class="product-price">
                                        <span class="current-price">¥<?= number_format($prod['sale_price'] ?: $prod['price'], 0) ?></span>
                                        <?php if ($prod['sale_price']): ?>
                                            <span class="old-price">¥<?= number_format($prod['price'], 0) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="product-meta">
                                        <div><strong>SKU:</strong> <?= htmlspecialchars($prod['sku']) ?></div>
                                        <div><strong>Estoque:</strong> <?= $prod['stock_quantity'] ?></div>
                                    </div>
                                    
                                    <div class="product-actions">
                                        <a href="/admin/products.php?action=view&id=<?= $prod['id'] ?>" class="btn btn-secondary btn-sm">
                                            <i class="fas fa-eye"></i> Ver
                                        </a>
                                        <a href="/admin/products.php?action=edit&id=<?= $prod['id'] ?>" class="btn btn-sm">
                                            <i class="fas fa-edit"></i> Editar
                                        </a>
                                        <button onclick="deleteProduct(<?= $prod['id'] ?>)" class="btn btn-danger btn-sm">
                                            <i class="fas fa-trash"></i> Excluir
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div style="text-align: center; padding: 4rem; color: #666;">
                            <i class="fas fa-shopping-bag" style="font-size: 3rem; margin-bottom: 1rem; color: #ddd;"></i>
                            <h3>Nenhum produto encontrado</h3>
                            <p>Crie seu primeiro produto para começar.</p>
                            <a href="/admin/products.php?action=add" class="btn" style="margin-top: 1rem;">
                                <i class="fas fa-plus"></i> Adicionar Produto
                            </a>
                        </div>
                    <?php endif; ?>

                <?php elseif ($action === 'add' || $action === 'edit'): ?>
                    <!-- Product Form -->
                    <div class="form-container">
                        <form method="POST" action="">
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="name">Nome do Produto <span class="required">*</span></label>
                                    <input type="text" id="name" name="name" required 
                                           value="<?= htmlspecialchars($product['name'] ?? '') ?>">
                                </div>
                                <div class="form-group">
                                    <label for="slug">Slug (URL)</label>
                                    <input type="text" id="slug" name="slug" 
                                           value="<?= htmlspecialchars($product['slug'] ?? '') ?>">
                                    <div class="help-text">Deixe em branco para gerar automaticamente</div>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="short_description">Descrição Curta</label>
                                <textarea id="short_description" name="short_description" rows="3"><?= htmlspecialchars($product['short_description'] ?? '') ?></textarea>
                            </div>
                            
                            <div class="form-group">
                                <label for="description">Descrição Completa</label>
                                <textarea id="description" name="description" rows="6"><?= htmlspecialchars($product['description'] ?? '') ?></textarea>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="sku">SKU <span class="required">*</span></label>
                                    <input type="text" id="sku" name="sku" required 
                                           value="<?= htmlspecialchars($product['sku'] ?? '') ?>">
                                </div>
                                <div class="form-group">
                                    <label for="category_id">Categoria <span class="required">*</span></label>
                                    <select id="category_id" name="category_id" required>
                                        <option value="">Selecione uma categoria</option>
                                        <?php foreach ($categories as $cat): ?>
                                            <option value="<?= $cat['id'] ?>" 
                                                    <?= ($product['category_id'] ?? '') == $cat['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($cat['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="price">Preço Regular (¥) <span class="required">*</span></label>
                                    <input type="number" id="price" name="price" step="0.01" min="0" required 
                                           value="<?= $product['price'] ?? '' ?>">
                                </div>
                                <div class="form-group">
                                    <label for="sale_price">Preço Promocional (¥)</label>
                                    <input type="number" id="sale_price" name="sale_price" step="0.01" min="0" 
                                           value="<?= $product['sale_price'] ?? '' ?>">
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="cost_price">Preço de Custo (¥)</label>
                                    <input type="number" id="cost_price" name="cost_price" step="0.01" min="0" 
                                           value="<?= $product['cost_price'] ?? '' ?>">
                                </div>
                                <div class="form-group">
                                    <label for="weight">Peso (kg)</label>
                                    <input type="number" id="weight" name="weight" step="0.001" min="0" 
                                           value="<?= $product['weight'] ?? '' ?>">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="dimensions">Dimensões (C x L x A em cm)</label>
                                <input type="text" id="dimensions" name="dimensions" 
                                       value="<?= htmlspecialchars($product['dimensions'] ?? '') ?>"
                                       placeholder="Ex: 10 x 5 x 3">
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="stock_quantity">Quantidade em Estoque</label>
                                    <input type="number" id="stock_quantity" name="stock_quantity" min="0" 
                                           value="<?= $product['stock_quantity'] ?? 0 ?>">
                                </div>
                                <div class="form-group">
                                    <label for="stock_status">Status do Estoque</label>
                                    <select id="stock_status" name="stock_status">
                                        <option value="in_stock" <?= ($product['stock_status'] ?? 'in_stock') === 'in_stock' ? 'selected' : '' ?>>Em Estoque</option>
                                        <option value="out_of_stock" <?= ($product['stock_status'] ?? '') === 'out_of_stock' ? 'selected' : '' ?>>Fora de Estoque</option>
                                        <option value="on_backorder" <?= ($product['stock_status'] ?? '') === 'on_backorder' ? 'selected' : '' ?>>Pré-venda</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="status">Status do Produto</label>
                                    <select id="status" name="status">
                                        <option value="active" <?= ($product['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Ativo</option>
                                        <option value="inactive" <?= ($product['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inativo</option>
                                        <option value="draft" <?= ($product['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Rascunho</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <div class="checkbox-group">
                                        <input type="checkbox" id="manage_stock" name="manage_stock" value="1"
                                               <?= ($product['manage_stock'] ?? 1) ? 'checked' : '' ?>>
                                        <label for="manage_stock">Gerenciar Estoque</label>
                                    </div>
                                    <div class="checkbox-group">
                                        <input type="checkbox" id="featured" name="featured" value="1"
                                               <?= ($product['featured'] ?? 0) ? 'checked' : '' ?>>
                                        <label for="featured">Produto em Destaque</label>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="meta_title">Título SEO</label>
                                    <input type="text" id="meta_title" name="meta_title" 
                                           value="<?= htmlspecialchars($product['meta_title'] ?? '') ?>">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="meta_description">Descrição SEO</label>
                                <textarea id="meta_description" name="meta_description" rows="3"><?= htmlspecialchars($product['meta_description'] ?? '') ?></textarea>
                            </div>
                            
                            <div class="form-actions">
                                <button type="submit" class="btn">
                                    <i class="fas fa-save"></i> 
                                    <?= $action === 'add' ? 'Adicionar Produto' : 'Atualizar Produto' ?>
                                </button>
                                <a href="/admin/products.php" class="btn btn-secondary">
                                    <i class="fas fa-times"></i> Cancelar
                                </a>
                            </div>
                        </form>
                    </div>

                <?php elseif ($action === 'view' && $product): ?>
                    <!-- Product View -->
                    <div class="form-container">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Nome do Produto</label>
                                <div style="padding: 0.8rem; background: #f8f9fa; border-radius: 8px;">
                                    <?= htmlspecialchars($product['name']) ?>
                                </div>
                            </div>
                            <div class="form-group">
                                <label>SKU</label>
                                <div style="padding: 0.8rem; background: #f8f9fa; border-radius: 8px;">
                                    <?= htmlspecialchars($product['sku']) ?>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-actions">
                            <a href="/admin/products.php?action=edit&id=<?= $product['id'] ?>" class="btn">
                                <i class="fas fa-edit"></i> Editar Produto
                            </a>
                            <a href="/admin/products.php" class="btn btn-secondary">
                                <i class="fas fa-arrow-left"></i> Voltar à Lista
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script>
        function deleteProduct(productId) {
            if (confirm('Tem certeza que deseja remover este produto?')) {
                window.location.href = `/admin/products.php?action=delete&id=${productId}`;
            }
        }
        
        // Auto-gerar slug a partir do nome
        document.getElementById('name')?.addEventListener('input', function() {
            const slugField = document.getElementById('slug');
            if (slugField && !slugField.value) {
                const slug = this.value
                    .toLowerCase()
                    .trim()
                    .replace(/[^a-z0-9 -]/g, '')
                    .replace(/\s+/g, '-')
                    .replace(/-+/g, '-');
                slugField.value = slug;
            }
        });
    </script>
</body>
</html>