<?php
require_once '../includes/auth.php';

// Verificar se é admin
requireAdmin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();

$action = $_GET['action'] ?? 'list';
$categoryId = $_GET['id'] ?? null;
$message = '';
$error = '';

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add' || $action === 'edit') {
        $categoryData = [
            'name' => trim($_POST['name'] ?? ''),
            'slug' => trim($_POST['slug'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'image_url' => trim($_POST['image_url'] ?? ''),
            'parent_id' => !empty($_POST['parent_id']) ? intval($_POST['parent_id']) : null,
            'sort_order' => intval($_POST['sort_order'] ?? 0),
            'status' => $_POST['status'] ?? 'active',
            'meta_title' => trim($_POST['meta_title'] ?? ''),
            'meta_description' => trim($_POST['meta_description'] ?? '')
        ];
        
        // Gerar slug se não fornecido
        if (empty($categoryData['slug'])) {
            $categoryData['slug'] = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $categoryData['name'])));
        }
        
        // Validações
        if (empty($categoryData['name'])) {
            $error = 'Nome da categoria é obrigatório.';
        } else {
            try {
                if ($action === 'add') {
                    // Verificar se slug já existe
                    $existingSlug = $db->fetch("SELECT id FROM categories WHERE slug = ?", [$categoryData['slug']]);
                    if ($existingSlug) {
                        $error = 'Slug já existe. Use um slug único.';
                    } else {
                        $db->insert('categories', $categoryData);
                        $message = 'Categoria adicionada com sucesso!';
                        $action = 'list';
                    }
                } else {
                    // Verificar se slug já existe (exceto para a categoria atual)
                    $existingSlug = $db->fetch("SELECT id FROM categories WHERE slug = ? AND id != ?", [$categoryData['slug'], $categoryId]);
                    if ($existingSlug) {
                        $error = 'Slug já existe. Use um slug único.';
                    } else {
                        $db->update('categories', $categoryData, 'id = ?', [$categoryId]);
                        $message = 'Categoria atualizada com sucesso!';
                        $action = 'list';
                    }
                }
            } catch (Exception $e) {
                $error = 'Erro ao salvar categoria: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'delete') {
        $categoryId = $_POST['id'] ?? null;
        if ($categoryId) {
            try {
                // Verificar se há produtos nesta categoria
                $productsInCategory = $db->fetch("SELECT COUNT(*) as count FROM products WHERE category_id = ?", [$categoryId]);
                if ($productsInCategory['count'] > 0) {
                    $error = 'Não é possível excluir categoria que possui produtos. Mova os produtos primeiro.';
                } else {
                    // Verificar se há subcategorias
                    $subcategories = $db->fetch("SELECT COUNT(*) as count FROM categories WHERE parent_id = ?", [$categoryId]);
                    if ($subcategories['count'] > 0) {
                        $error = 'Não é possível excluir categoria que possui subcategorias.';
                    } else {
                        $db->query("DELETE FROM categories WHERE id = ?", [$categoryId]);
                        $message = 'Categoria excluída com sucesso!';
                    }
                }
            } catch (Exception $e) {
                $error = 'Erro ao excluir categoria: ' . $e->getMessage();
            }
        }
    }
}

// Buscar dados para exibição
if ($action === 'list') {
    $categories = $db->fetchAll("
        SELECT c.*, 
               p.name as parent_name,
               (SELECT COUNT(*) FROM products WHERE category_id = c.id) as product_count
        FROM categories c 
        LEFT JOIN categories p ON c.parent_id = p.id 
        ORDER BY c.sort_order, c.name
    ");
} elseif ($action === 'edit' && $categoryId) {
    $category = $db->fetch("SELECT * FROM categories WHERE id = ?", [$categoryId]);
    if (!$category) {
        $error = 'Categoria não encontrada.';
        $action = 'list';
    }
}

// Buscar categorias pai para os selects
$parentCategories = $db->fetchAll("SELECT * FROM categories WHERE parent_id IS NULL AND status = 'active' ORDER BY name");
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão de Categorias - Gourmeria.jp</title>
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
        
        .top-actions a {
            background: #d4af37;
            color: white;
            padding: 0.75rem 1.5rem;
            text-decoration: none;
            border-radius: 8px;
            transition: background 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .top-actions a:hover {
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
        
        /* Forms */
        .form-section {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
        }
        
        .form-group.full-width {
            grid-column: 1 / -1;
        }
        
        label {
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: #2c1810;
        }
        
        input, select, textarea {
            padding: 0.75rem;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }
        
        input:focus, select:focus, textarea:focus {
            outline: none;
            border-color: #d4af37;
        }
        
        textarea {
            resize: vertical;
            min-height: 100px;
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
        
        .btn-danger {
            background: #dc3545;
        }
        
        .btn-danger:hover {
            background: #c82333;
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
        
        /* Status badges */
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 500;
        }
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }
        
        /* Actions */
        .actions {
            display: flex;
            gap: 0.5rem;
        }
        
        .action-btn {
            padding: 0.5rem;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            color: white;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 35px;
            height: 35px;
        }
        
        .action-edit {
            background: #007bff;
        }
        
        .action-edit:hover {
            background: #0056b3;
        }
        
        .action-delete {
            background: #dc3545;
        }
        
        .action-delete:hover {
            background: #c82333;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .admin-layout {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                display: none;
            }
            
            .form-row {
                grid-template-columns: 1fr;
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
                    <li><a href="/admin/categories.php" class="active"><i class="fas fa-tags"></i> Categorias</a></li>
                    <li><a href="/admin/customers.php"><i class="fas fa-users"></i> Clientes</a></li>
                    <li><a href="/admin/coupons.php"><i class="fas fa-ticket-alt"></i> Cupons</a></li>
                    <li><a href="/admin/newsletter.php"><i class="fas fa-envelope"></i> Newsletter</a></li>
                    <li><a href="/admin/settings.php"><i class="fas fa-cog"></i> Configurações</a></li>
                </ul>
            </nav>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <div class="top-bar">
                <h1 class="page-title">
                    <i class="fas fa-tags"></i> 
                    <?php
                    switch ($action) {
                        case 'add': echo 'Adicionar Categoria'; break;
                        case 'edit': echo 'Editar Categoria'; break;
                        default: echo 'Gestão de Categorias'; break;
                    }
                    ?>
                </h1>
                <div class="top-actions">
                    <?php if ($action === 'list'): ?>
                        <a href="/admin/categories.php?action=add">
                            <i class="fas fa-plus"></i> Adicionar Categoria
                        </a>
                    <?php else: ?>
                        <a href="/admin/categories.php">
                            <i class="fas fa-arrow-left"></i> Voltar à Lista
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
                <!-- Lista de Categorias -->
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Nome</th>
                                <th>Slug</th>
                                <th>Categoria Pai</th>
                                <th>Produtos</th>
                                <th>Status</th>
                                <th>Ordem</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($categories)): ?>
                                <tr>
                                    <td colspan="7" style="text-align: center; padding: 2rem; color: #666;">
                                        Nenhuma categoria encontrada. <a href="/admin/categories.php?action=add">Criar primeira categoria</a>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($categories as $category): ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($category['name']) ?></strong>
                                            <?php if ($category['description']): ?>
                                                <br><small style="color: #666;"><?= htmlspecialchars(substr($category['description'], 0, 100)) ?><?= strlen($category['description']) > 100 ? '...' : '' ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><code><?= htmlspecialchars($category['slug']) ?></code></td>
                                        <td><?= $category['parent_name'] ? htmlspecialchars($category['parent_name']) : '-' ?></td>
                                        <td>
                                            <span class="status-badge status-active">
                                                <?= $category['product_count'] ?> produtos
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-badge <?= $category['status'] === 'active' ? 'status-active' : 'status-inactive' ?>">
                                                <?= ucfirst($category['status']) ?>
                                            </span>
                                        </td>
                                        <td><?= $category['sort_order'] ?></td>
                                        <td>
                                            <div class="actions">
                                                <a href="/admin/categories.php?action=edit&id=<?= $category['id'] ?>" 
                                                   class="action-btn action-edit" title="Editar">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <button onclick="deleteCategory(<?= $category['id'] ?>, '<?= addslashes($category['name']) ?>')" 
                                                        class="action-btn action-delete" title="Excluir">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            <?php elseif ($action === 'add' || $action === 'edit'): ?>
                <!-- Formulário de Categoria -->
                <form method="POST" class="form-section">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="name">Nome *</label>
                            <input type="text" id="name" name="name" 
                                   value="<?= $action === 'edit' ? htmlspecialchars($category['name']) : '' ?>" 
                                   required maxlength="255">
                        </div>
                        <div class="form-group">
                            <label for="slug">Slug</label>
                            <input type="text" id="slug" name="slug" 
                                   value="<?= $action === 'edit' ? htmlspecialchars($category['slug']) : '' ?>" 
                                   maxlength="255">
                            <small style="color: #666; margin-top: 0.25rem;">Deixe em branco para gerar automaticamente</small>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="parent_id">Categoria Pai</label>
                            <select id="parent_id" name="parent_id">
                                <option value="">Nenhuma (categoria principal)</option>
                                <?php foreach ($parentCategories as $parent): ?>
                                    <?php if ($action !== 'edit' || $parent['id'] != $categoryId): ?>
                                        <option value="<?= $parent['id'] ?>" 
                                                <?= ($action === 'edit' && $category['parent_id'] == $parent['id']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($parent['name']) ?>
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="sort_order">Ordem de Exibição</label>
                            <input type="number" id="sort_order" name="sort_order" 
                                   value="<?= $action === 'edit' ? $category['sort_order'] : '0' ?>" 
                                   min="0">
                        </div>
                    </div>
                    
                    <div class="form-group full-width">
                        <label for="description">Descrição</label>
                        <textarea id="description" name="description" rows="4"><?= $action === 'edit' ? htmlspecialchars($category['description']) : '' ?></textarea>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="image_url">URL da Imagem</label>
                            <input type="url" id="image_url" name="image_url" 
                                   value="<?= $action === 'edit' ? htmlspecialchars($category['image_url']) : '' ?>" 
                                   maxlength="500">
                        </div>
                        <div class="form-group">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="active" <?= ($action === 'edit' && $category['status'] === 'active') ? 'selected' : '' ?>>Ativo</option>
                                <option value="inactive" <?= ($action === 'edit' && $category['status'] === 'inactive') ? 'selected' : '' ?>>Inativo</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="meta_title">Meta Título (SEO)</label>
                            <input type="text" id="meta_title" name="meta_title" 
                                   value="<?= $action === 'edit' ? htmlspecialchars($category['meta_title']) : '' ?>" 
                                   maxlength="255">
                        </div>
                        <div class="form-group">
                            <label for="meta_description">Meta Descrição (SEO)</label>
                            <textarea id="meta_description" name="meta_description" rows="3" maxlength="500"><?= $action === 'edit' ? htmlspecialchars($category['meta_description']) : '' ?></textarea>
                        </div>
                    </div>
                    
                    <div style="margin-top: 2rem;">
                        <button type="submit" class="btn">
                            <i class="fas fa-save"></i>
                            <?= $action === 'add' ? 'Criar Categoria' : 'Atualizar Categoria' ?>
                        </button>
                        <a href="/admin/categories.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancelar
                        </a>
                    </div>
                </form>
            <?php endif; ?>
        </main>
    </div>

    <!-- Form para exclusão -->
    <form id="deleteForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" id="deleteId">
    </form>

    <script>
        // Gerar slug automaticamente
        document.getElementById('name').addEventListener('input', function() {
            const slugField = document.getElementById('slug');
            if (!slugField.value || slugField.dataset.autoGenerated) {
                const slug = this.value
                    .toLowerCase()
                    .trim()
                    .replace(/[^a-z0-9\s-]/g, '')
                    .replace(/\s+/g, '-')
                    .replace(/-+/g, '-');
                slugField.value = slug;
                slugField.dataset.autoGenerated = 'true';
            }
        });
        
        document.getElementById('slug').addEventListener('input', function() {
            if (this.value) {
                this.dataset.autoGenerated = 'false';
            }
        });
        
        // Função para excluir categoria
        function deleteCategory(id, name) {
            if (confirm(`Tem certeza que deseja excluir a categoria "${name}"?\n\nEsta ação não pode ser desfeita.`)) {
                document.getElementById('deleteId').value = id;
                document.getElementById('deleteForm').submit();
            }
        }
    </script>
</body>
</html>