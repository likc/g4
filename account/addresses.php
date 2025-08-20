<?php
ob_start();

require_once '../includes/auth.php';

// Verificar se está logado
requireLogin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();

$action = $_GET['action'] ?? 'list';
$addressId = $_GET['id'] ?? null;
$message = '';
$error = '';

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        switch ($_POST['action']) {
            case 'add_address':
                $addressData = [
                    'user_id' => $user['id'],
                    'title' => trim($_POST['title'] ?? ''),
                    'recipient_name' => trim($_POST['recipient_name'] ?? ''),
                    'address_line' => trim($_POST['address_line'] ?? ''),
                    'city' => trim($_POST['city'] ?? ''),
                    'state' => trim($_POST['state'] ?? ''),
                    'postal_code' => trim($_POST['postal_code'] ?? ''),
                    'country' => trim($_POST['country'] ?? 'Brasil'),
                    'phone' => trim($_POST['phone'] ?? ''),
                    'is_default' => isset($_POST['is_default']) ? 1 : 0
                ];
                
                // Validações
                if (empty($addressData['title']) || empty($addressData['address_line']) || 
                    empty($addressData['city']) || empty($addressData['postal_code'])) {
                    $error = 'Todos os campos obrigatórios devem ser preenchidos.';
                } else {
                    // Se for endereço padrão, remover padrão dos outros
                    if ($addressData['is_default']) {
                        $db->update('addresses', ['is_default' => 0], 'user_id = ?', [$user['id']]);
                    }
                    
                    $db->insert('addresses', $addressData);
                    $message = 'Endereço adicionado com sucesso!';
                    $action = 'list';
                }
                break;
                
            case 'update_address':
                $addressId = $_POST['address_id'] ?? null;
                $addressData = [
                    'title' => trim($_POST['title'] ?? ''),
                    'recipient_name' => trim($_POST['recipient_name'] ?? ''),
                    'address_line' => trim($_POST['address_line'] ?? ''),
                    'city' => trim($_POST['city'] ?? ''),
                    'state' => trim($_POST['state'] ?? ''),
                    'postal_code' => trim($_POST['postal_code'] ?? ''),
                    'country' => trim($_POST['country'] ?? 'Brasil'),
                    'phone' => trim($_POST['phone'] ?? ''),
                    'is_default' => isset($_POST['is_default']) ? 1 : 0
                ];
                
                if ($addressId && !empty($addressData['title']) && !empty($addressData['address_line'])) {
                    // Verificar se o endereço pertence ao usuário
                    $existingAddress = $db->fetch("SELECT id FROM addresses WHERE id = ? AND user_id = ?", [$addressId, $user['id']]);
                    if ($existingAddress) {
                        // Se for endereço padrão, remover padrão dos outros
                        if ($addressData['is_default']) {
                            $db->update('addresses', ['is_default' => 0], 'user_id = ? AND id != ?', [$user['id'], $addressId]);
                        }
                        
                        $db->update('addresses', $addressData, 'id = ? AND user_id = ?', [$addressId, $user['id']]);
                        $message = 'Endereço atualizado com sucesso!';
                        $action = 'list';
                    } else {
                        $error = 'Endereço não encontrado.';
                    }
                }
                break;
                
            case 'delete_address':
                $addressId = $_POST['address_id'] ?? null;
                if ($addressId) {
                    // Verificar se o endereço pertence ao usuário
                    $existingAddress = $db->fetch("SELECT id, is_default FROM addresses WHERE id = ? AND user_id = ?", [$addressId, $user['id']]);
                    if ($existingAddress) {
                        $db->query("DELETE FROM addresses WHERE id = ? AND user_id = ?", [$addressId, $user['id']]);
                        
                        // Se era o endereço padrão, definir outro como padrão
                        if ($existingAddress['is_default']) {
                            $firstAddress = $db->fetch("SELECT id FROM addresses WHERE user_id = ? LIMIT 1", [$user['id']]);
                            if ($firstAddress) {
                                $db->update('addresses', ['is_default' => 1], 'id = ?', [$firstAddress['id']]);
                            }
                        }
                        
                        $message = 'Endereço excluído com sucesso!';
                    } else {
                        $error = 'Endereço não encontrado.';
                    }
                }
                break;
                
            case 'set_default':
                $addressId = $_POST['address_id'] ?? null;
                if ($addressId) {
                    // Verificar se o endereço pertence ao usuário
                    $existingAddress = $db->fetch("SELECT id FROM addresses WHERE id = ? AND user_id = ?", [$addressId, $user['id']]);
                    if ($existingAddress) {
                        // Remover padrão de todos os endereços do usuário
                        $db->update('addresses', ['is_default' => 0], 'user_id = ?', [$user['id']]);
                        // Definir como padrão
                        $db->update('addresses', ['is_default' => 1], 'id = ? AND user_id = ?', [$addressId, $user['id']]);
                        $message = 'Endereço padrão atualizado!';
                    }
                }
                break;
        }
    } catch (Exception $e) {
        $error = 'Erro ao processar ação: ' . $e->getMessage();
    }
}

// Buscar endereços do usuário
$addresses = $db->fetchAll("SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, created_at DESC", [$user['id']]);

// Buscar endereço específico para edição
if ($action === 'edit' && $addressId) {
    $editAddress = $db->fetch("SELECT * FROM addresses WHERE id = ? AND user_id = ?", [$addressId, $user['id']]);
    if (!$editAddress) {
        $error = 'Endereço não encontrado.';
        $action = 'list';
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meus Endereços - Gourmeria.jp</title>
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
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 1rem;
        }
        
        .account-layout {
            display: grid;
            grid-template-columns: 250px 1fr;
            gap: 2rem;
            margin-top: 2rem;
        }
        
        /* Sidebar */
        .account-sidebar {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            height: fit-content;
        }
        
        .sidebar-title {
            color: #2c1810;
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #e9ecef;
        }
        
        .sidebar-menu {
            list-style: none;
        }
        
        .sidebar-menu li {
            margin-bottom: 0.5rem;
        }
        
        .sidebar-menu a {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem;
            color: #666;
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.3s;
        }
        
        .sidebar-menu a:hover,
        .sidebar-menu a.active {
            background: #d4af37;
            color: white;
        }
        
        /* Main Content */
        .main-content {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .page-title {
            color: #2c1810;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid #e9ecef;
            display: flex;
            justify-content: space-between;
            align-items: center;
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
        
        /* Address Cards */
        .addresses-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .address-card {
            border: 2px solid #e9ecef;
            border-radius: 12px;
            padding: 1.5rem;
            position: relative;
            transition: all 0.3s;
        }
        
        .address-card:hover {
            border-color: #d4af37;
        }
        
        .address-card.default {
            border-color: #d4af37;
            background: #fff9e6;
        }
        
        .address-title {
            color: #2c1810;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .default-badge {
            background: #d4af37;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .address-info {
            color: #666;
            margin-bottom: 1rem;
            line-height: 1.5;
        }
        
        .address-actions {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        
        /* Forms */
        .form-section {
            margin-bottom: 2rem;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1rem;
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
            margin-right: 0.5rem;
            margin-bottom: 0.5rem;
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
        
        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
        }
        
        /* Checkbox */
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-top: 1rem;
        }
        
        .checkbox-group input[type="checkbox"] {
            width: auto;
            margin: 0;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .account-layout {
                grid-template-columns: 1fr;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .addresses-grid {
                grid-template-columns: 1fr;
            }
            
            .page-title {
                flex-direction: column;
                gap: 1rem;
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="account-layout">
            <!-- Sidebar -->
            <aside class="account-sidebar">
                <h3 class="sidebar-title">Minha Conta</h3>
                <ul class="sidebar-menu">
                    <li><a href="/account/profile.php"><i class="fas fa-user"></i> Perfil</a></li>
                    <li><a href="/account/orders.php"><i class="fas fa-box"></i> Meus Pedidos</a></li>
                    <li><a href="/account/addresses.php" class="active"><i class="fas fa-map-marker-alt"></i> Endereços</a></li>
                    <li><a href="/account/wishlist.php"><i class="fas fa-heart"></i> Lista de Desejos</a></li>
                    <li><a href="/logout.php"><i class="fas fa-sign-out-alt"></i> Sair</a></li>
                </ul>
            </aside>

            <!-- Main Content -->
            <main class="main-content">
                <div class="page-title">
                    <h1>
                        <i class="fas fa-map-marker-alt"></i> 
                        <?php
                        switch ($action) {
                            case 'add': echo 'Adicionar Endereço'; break;
                            case 'edit': echo 'Editar Endereço'; break;
                            default: echo 'Meus Endereços'; break;
                        }
                        ?>
                    </h1>
                    <?php if ($action === 'list'): ?>
                        <a href="?action=add" class="btn">
                            <i class="fas fa-plus"></i> Adicionar Endereço
                        </a>
                    <?php else: ?>
                        <a href="/account/addresses.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Voltar
                        </a>
                    <?php endif; ?>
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
                    <!-- Lista de Endereços -->
                    <?php if (!empty($addresses)): ?>
                        <div class="addresses-grid">
                            <?php foreach ($addresses as $address): ?>
                                <div class="address-card <?= $address['is_default'] ? 'default' : '' ?>">
                                    <div class="address-title">
                                        <strong><?= htmlspecialchars($address['title']) ?></strong>
                                        <?php if ($address['is_default']): ?>
                                            <span class="default-badge">Padrão</span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="address-info">
                                        <?php if ($address['recipient_name']): ?>
                                            <strong><?= htmlspecialchars($address['recipient_name']) ?></strong><br>
                                        <?php endif; ?>
                                        <?= htmlspecialchars($address['address_line']) ?><br>
                                        <?= htmlspecialchars($address['city']) ?>, <?= htmlspecialchars($address['state']) ?> <?= htmlspecialchars($address['postal_code']) ?><br>
                                        <?= htmlspecialchars($address['country']) ?>
                                        <?php if ($address['phone']): ?>
                                            <br>Tel: <?= htmlspecialchars($address['phone']) ?>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="address-actions">
                                        <a href="?action=edit&id=<?= $address['id'] ?>" class="btn btn-sm btn-secondary">
                                            <i class="fas fa-edit"></i> Editar
                                        </a>
                                        
                                        <?php if (!$address['is_default']): ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="action" value="set_default">
                                                <input type="hidden" name="address_id" value="<?= $address['id'] ?>">
                                                <button type="submit" class="btn btn-sm">
                                                    <i class="fas fa-star"></i> Definir como Padrão
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        
                                        <form method="POST" style="display: inline;" 
                                              onsubmit="return confirm('Tem certeza que deseja excluir este endereço?')">
                                            <input type="hidden" name="action" value="delete_address">
                                            <input type="hidden" name="address_id" value="<?= $address['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">
                                                <i class="fas fa-trash"></i> Excluir
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div style="text-align: center; padding: 3rem; color: #666;">
                            <i class="fas fa-map-marker-alt" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.3;"></i>
                            <h3>Nenhum endereço cadastrado</h3>
                            <p>Adicione um endereço para facilitar suas compras</p>
                            <a href="?action=add" class="btn" style="margin-top: 1rem;">
                                <i class="fas fa-plus"></i> Adicionar Primeiro Endereço
                            </a>
                        </div>
                    <?php endif; ?>

                <?php elseif ($action === 'add' || $action === 'edit'): ?>
                    <!-- Formulário de Endereço -->
                    <form method="POST" class="form-section">
                        <input type="hidden" name="action" value="<?= $action === 'add' ? 'add_address' : 'update_address' ?>">
                        <?php if ($action === 'edit'): ?>
                            <input type="hidden" name="address_id" value="<?= $editAddress['id'] ?>">
                        <?php endif; ?>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="title">Título do Endereço *</label>
                                <input type="text" id="title" name="title" 
                                       value="<?= $action === 'edit' ? htmlspecialchars($editAddress['title']) : '' ?>" 
                                       required placeholder="Ex: Casa, Trabalho, Casa da Vó">
                            </div>
                            <div class="form-group">
                                <label for="recipient_name">Nome do Destinatário</label>
                                <input type="text" id="recipient_name" name="recipient_name" 
                                       value="<?= $action === 'edit' ? htmlspecialchars($editAddress['recipient_name']) : htmlspecialchars($user['name']) ?>" 
                                       placeholder="Nome completo">
                            </div>
                        </div>
                        
                        <div class="form-group full-width">
                            <label for="address_line">Endereço Completo *</label>
                            <textarea id="address_line" name="address_line" rows="3" required 
                                      placeholder="Rua, número, complemento, bairro"><?= $action === 'edit' ? htmlspecialchars($editAddress['address_line']) : '' ?></textarea>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="city">Cidade *</label>
                                <input type="text" id="city" name="city" 
                                       value="<?= $action === 'edit' ? htmlspecialchars($editAddress['city']) : '' ?>" 
                                       required placeholder="Ex: São Paulo">
                            </div>
                            <div class="form-group">
                                <label for="state">Estado/Província</label>
                                <input type="text" id="state" name="state" 
                                       value="<?= $action === 'edit' ? htmlspecialchars($editAddress['state']) : '' ?>" 
                                       placeholder="Ex: SP">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="postal_code">CEP/Código Postal *</label>
                                <input type="text" id="postal_code" name="postal_code" 
                                       value="<?= $action === 'edit' ? htmlspecialchars($editAddress['postal_code']) : '' ?>" 
                                       required placeholder="Ex: 01234-567">
                            </div>
                            <div class="form-group">
                                <label for="country">País</label>
                                <select id="country" name="country">
                                    <option value="Brasil" <?= ($action === 'edit' && $editAddress['country'] === 'Brasil') ? 'selected' : 'selected' ?>>Brasil</option>
                                    <option value="Japão" <?= ($action === 'edit' && $editAddress['country'] === 'Japão') ? 'selected' : '' ?>>Japão</option>
                                    <option value="Outro" <?= ($action === 'edit' && !in_array($editAddress['country'], ['Brasil', 'Japão'])) ? 'selected' : '' ?>>Outro</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="phone">Telefone de Contato</label>
                            <input type="text" id="phone" name="phone" 
                                   value="<?= $action === 'edit' ? htmlspecialchars($editAddress['phone']) : '' ?>" 
                                   placeholder="Ex: (11) 99999-9999">
                        </div>
                        
                        <div class="checkbox-group">
                            <input type="checkbox" id="is_default" name="is_default" 
                                   <?= ($action === 'edit' && $editAddress['is_default']) ? 'checked' : '' ?>>
                            <label for="is_default">Definir como endereço padrão</label>
                        </div>
                        
                        <div style="margin-top: 2rem;">
                            <button type="submit" class="btn">
                                <i class="fas fa-save"></i>
                                <?= $action === 'add' ? 'Adicionar Endereço' : 'Atualizar Endereço' ?>
                            </button>
                            <a href="/account/addresses.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancelar
                            </a>
                        </div>
                    </form>
                <?php endif; ?>
            </main>
        </div>
    </div>
</body>
</html>
<?php ob_end_flush(); ?>