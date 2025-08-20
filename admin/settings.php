<?php
require_once '../includes/auth.php';

// Verificar se é admin
requireAdmin();

$auth = getAuth();
$user = $auth->getUser();
$db = getDB();

$tab = $_GET['tab'] ?? 'general';
$message = '';
$error = '';

// Processar formulários
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'update_general':
            $settings = [
                'site_name' => trim($_POST['site_name'] ?? ''),
                'site_description' => trim($_POST['site_description'] ?? ''),
                'contact_email' => trim($_POST['contact_email'] ?? ''),
                'contact_phone' => trim($_POST['contact_phone'] ?? ''),
                'currency' => $_POST['currency'] ?? 'JPY',
                'timezone' => $_POST['timezone'] ?? 'Asia/Tokyo'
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
                $message = 'Configurações gerais atualizadas com sucesso!';
            } catch (Exception $e) {
                $error = 'Erro ao salvar configurações: ' . $e->getMessage();
            }
            break;
            
        case 'update_email':
            $settings = [
                'mailgun_domain' => trim($_POST['mailgun_domain'] ?? ''),
                'mailgun_api_key' => trim($_POST['mailgun_api_key'] ?? ''),
                'from_email' => trim($_POST['from_email'] ?? ''),
                'from_name' => trim($_POST['from_name'] ?? '')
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
                $message = 'Configurações de email atualizadas com sucesso!';
            } catch (Exception $e) {
                $error = 'Erro ao salvar configurações de email: ' . $e->getMessage();
            }
            break;
            
        case 'update_shipping':
            $settings = [
                'shipping_cost_per_kg' => floatval($_POST['shipping_cost_per_kg'] ?? 0),
                'free_shipping_minimum' => floatval($_POST['free_shipping_minimum'] ?? 0),
                'pickup_address' => trim($_POST['pickup_address'] ?? ''),
                'pickup_instructions' => trim($_POST['pickup_instructions'] ?? '')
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
                $error = 'Erro ao salvar configurações de frete: ' . $e->getMessage();
            }
            break;
            
        case 'update_payments':
            $settings = [
                'skrill_email' => trim($_POST['skrill_email'] ?? ''),
                'paypay_merchant_id' => trim($_POST['paypay_merchant_id'] ?? ''),
                'bank_name' => trim($_POST['bank_name'] ?? ''),
                'bank_account' => trim($_POST['bank_account'] ?? ''),
                'bank_instructions' => trim($_POST['bank_instructions'] ?? '')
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
                $message = 'Configurações de pagamento atualizadas com sucesso!';
            } catch (Exception $e) {
                $error = 'Erro ao salvar configurações de pagamento: ' . $e->getMessage();
            }
            break;
            
        case 'test_email':
            require_once '../includes/email.php';
            $emailSystem = getEmailSystem();
            $testEmail = trim($_POST['test_email'] ?? '');
            
            if ($testEmail && filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
                $subject = 'Teste de Email - Gourmeria.jp';
                $htmlBody = "
                    <h2>Teste de Email</h2>
                    <p>Este é um email de teste enviado em " . date('d/m/Y H:i:s') . "</p>
                    <p>Se você recebeu este email, a configuração do Mailgun está funcionando corretamente!</p>
                ";
                
                if ($emailSystem->sendEmail($testEmail, $subject, $htmlBody, null, 'test_email')) {
                    $message = 'Email de teste enviado com sucesso para ' . $testEmail;
                } else {
                    $error = 'Falha ao enviar email de teste. Verifique as configurações do Mailgun.';
                }
            } else {
                $error = 'Email inválido para teste.';
            }
            break;
    }
}

// Buscar configurações atuais
$currentSettings = [];
$settings = $db->fetchAll("SELECT setting_key, setting_value FROM site_settings");
foreach ($settings as $setting) {
    $currentSettings[$setting['setting_key']] = $setting['setting_value'];
}

// Definir valores padrão
$defaults = [
    'site_name' => 'Gourmeria.jp',
    'site_description' => 'Chocolates artesanais do Japão para o Brasil',
    'contact_email' => 'contato@gourmeria.jp',
    'contact_phone' => '+81-XX-XXXX-XXXX',
    'currency' => 'JPY',
    'timezone' => 'Asia/Tokyo',
    'mailgun_domain' => '',
    'mailgun_api_key' => '',
    'from_email' => 'noreply@gourmeria.jp',
    'from_name' => 'Gourmeria.jp',
    'shipping_cost_per_kg' => '2500',
    'free_shipping_minimum' => '10000',
    'pickup_address' => '',
    'pickup_instructions' => '',
    'skrill_email' => '',
    'paypay_merchant_id' => '',
    'bank_name' => 'Correio Yuutyo (Japan Post Bank)',
    'bank_account' => '',
    'bank_instructions' => ''
];

foreach ($defaults as $key => $default) {
    if (!isset($currentSettings[$key])) {
        $currentSettings[$key] = $default;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configurações - Gourmeria.jp</title>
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
        
        .content-area {
            padding: 2rem;
        }
        
        /* Tabs */
        .tabs {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            margin-bottom: 2rem;
        }
        
        .tab-headers {
            display: flex;
            background: #f8f9fa;
            border-bottom: 1px solid #e1e1e1;
        }
        
        .tab-header {
            flex: 1;
            padding: 1rem 2rem;
            text-align: center;
            background: none;
            border: none;
            cursor: pointer;
            color: #666;
            font-weight: 500;
            transition: all 0.3s;
            text-decoration: none;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }
        
        .tab-header:hover,
        .tab-header.active {
            background: #d4af37;
            color: white;
        }
        
        .tab-content {
            padding: 2rem;
        }
        
        .tab-pane {
            display: none;
        }
        
        .tab-pane.active {
            display: block;
        }
        
        /* Forms */
        .form-section {
            margin-bottom: 2rem;
            padding-bottom: 2rem;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .form-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }
        
        .section-title {
            color: #2c1810;
            font-size: 1.3rem;
            font-weight: bold;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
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
        
        .help-text {
            font-size: 0.9rem;
            color: #666;
            margin-top: 0.25rem;
        }
        
        .required {
            color: #e74c3c;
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
            margin-right: 0.5rem;
            margin-bottom: 0.5rem;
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
        
        .btn-success {
            background: #27ae60;
        }
        
        .btn-success:hover {
            background: #229954;
        }
        
        .btn-danger {
            background: #e74c3c;
        }
        
        .btn-danger:hover {
            background: #c0392b;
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
        
        .alert-warning {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        .alert-info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #b8daff;
        }
        
        /* Special Sections */
        .test-email-section {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
            margin-top: 1.5rem;
        }
        
        .payment-method {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        .payment-method h4 {
            color: #2c1810;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .status-indicator {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 1rem;
        }
        
        .status-configured {
            background: #d4edda;
            color: #155724;
        }
        
        .status-not-configured {
            background: #f8d7da;
            color: #721c24;
        }
        
        .status-partial {
            background: #fff3cd;
            color: #856404;
        }
        
        .config-preview {
            background: #e3f2fd;
            border-radius: 10px;
            padding: 1.5rem;
            margin-top: 1.5rem;
        }
        
        .config-preview h4 {
            color: #1976d2;
            margin-bottom: 1rem;
        }
        
        .config-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
            padding: 0.5rem 0;
            border-bottom: 1px solid rgba(25, 118, 210, 0.1);
        }
        
        .config-item:last-child {
            border-bottom: none;
        }
        
        .config-label {
            color: #666;
            font-weight: 500;
        }
        
        .config-value {
            font-weight: bold;
            color: #1976d2;
        }
        
        @media (max-width: 1024px) {
            .admin-layout {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                display: none;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .tab-headers {
                flex-wrap: wrap;
            }
            
            .tab-header {
                flex: none;
                min-width: 150px;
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
                    <li><a href="/admin/settings.php" class="active"><i class="fas fa-cog"></i> Configurações</a></li>
                </ul>
            </nav>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <div class="top-bar">
                <h1 class="page-title">
                    <i class="fas fa-cog"></i> Configurações do Sistema
                </h1>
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

                <!-- Tabs -->
                <div class="tabs">
                    <div class="tab-headers">
                        <a href="?tab=general" class="tab-header <?= $tab === 'general' ? 'active' : '' ?>">
                            <i class="fas fa-home"></i> Geral
                        </a>
                        <a href="?tab=email" class="tab-header <?= $tab === 'email' ? 'active' : '' ?>">
                            <i class="fas fa-envelope"></i> Email & Mailgun
                        </a>
                        <a href="?tab=shipping" class="tab-header <?= $tab === 'shipping' ? 'active' : '' ?>">
                            <i class="fas fa-truck"></i> Frete & Entrega
                        </a>
                        <a href="?tab=payments" class="tab-header <?= $tab === 'payments' ? 'active' : '' ?>">
                            <i class="fas fa-credit-card"></i> Pagamentos
                        </a>
                    </div>

                    <div class="tab-content">
                        <!-- General Settings -->
                        <div class="tab-pane <?= $tab === 'general' ? 'active' : '' ?>">
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_general">
                                
                                <div class="form-section">
                                    <h3 class="section-title">
                                        <i class="fas fa-store"></i> Informações da Loja
                                    </h3>
                                    
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label for="site_name">Nome da Loja <span class="required">*</span></label>
                                            <input type="text" id="site_name" name="site_name" required
                                                   value="<?= htmlspecialchars($currentSettings['site_name']) ?>">
                                        </div>
                                        <div class="form-group">
                                            <label for="currency">Moeda</label>
                                            <select id="currency" name="currency">
                                                <option value="JPY" <?= $currentSettings['currency'] === 'JPY' ? 'selected' : '' ?>>Iene Japonês (¥)</option>
                                                <option value="USD" <?= $currentSettings['currency'] === 'USD' ? 'selected' : '' ?>>Dólar Americano ($)</option>
                                                <option value="BRL" <?= $currentSettings['currency'] === 'BRL' ? 'selected' : '' ?>>Real Brasileiro (R$)</option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="site_description">Descrição da Loja</label>
                                        <textarea id="site_description" name="site_description" rows="3"><?= htmlspecialchars($currentSettings['site_description']) ?></textarea>
                                        <div class="help-text">Descrição que aparece nos resultados de busca</div>
                                    </div>
                                </div>
                                
                                <div class="form-section">
                                    <h3 class="section-title">
                                        <i class="fas fa-phone"></i> Informações de Contato
                                    </h3>
                                    
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label for="contact_email">Email de Contato <span class="required">*</span></label>
                                            <input type="email" id="contact_email" name="contact_email" required
                                                   value="<?= htmlspecialchars($currentSettings['contact_email']) ?>">
                                        </div>
                                        <div class="form-group">
                                            <label for="contact_phone">Telefone de Contato</label>
                                            <input type="text" id="contact_phone" name="contact_phone"
                                                   value="<?= htmlspecialchars($currentSettings['contact_phone']) ?>">
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="form-section">
                                    <h3 class="section-title">
                                        <i class="fas fa-globe"></i> Configurações Regionais
                                    </h3>
                                    
                                    <div class="form-group">
                                        <label for="timezone">Fuso Horário</label>
                                        <select id="timezone" name="timezone">
                                            <option value="Asia/Tokyo" <?= $currentSettings['timezone'] === 'Asia/Tokyo' ? 'selected' : '' ?>>Asia/Tokyo (JST)</option>
                                            <option value="America/Sao_Paulo" <?= $currentSettings['timezone'] === 'America/Sao_Paulo' ? 'selected' : '' ?>>America/Sao_Paulo (BRT)</option>
                                            <option value="UTC" <?= $currentSettings['timezone'] === 'UTC' ? 'selected' : '' ?>>UTC</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <button type="submit" class="btn">
                                    <i class="fas fa-save"></i> Salvar Configurações Gerais
                                </button>
                            </form>
                        </div>

                        <!-- Email Settings -->
                        <div class="tab-pane <?= $tab === 'email' ? 'active' : '' ?>">
                            <?php
                            $mailgunConfigured = !empty($currentSettings['mailgun_domain']) && !empty($currentSettings['mailgun_api_key']);
                            ?>
                            
                            <div class="status-indicator <?= $mailgunConfigured ? 'status-configured' : 'status-not-configured' ?>">
                                <i class="fas fa-<?= $mailgunConfigured ? 'check-circle' : 'exclamation-triangle' ?>"></i>
                                Mailgun está <?= $mailgunConfigured ? 'configurado' : 'não configurado' ?>
                            </div>
                            
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_email">
                                
                                <div class="form-section">
                                    <h3 class="section-title">
                                        <i class="fab fa-mailchimp"></i> Configurações do Mailgun
                                    </h3>
                                    
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle"></i>
                                        O Mailgun é usado para enviar emails transacionais (confirmações de pedido, atualizações de status, newsletter).
                                        <a href="https://www.mailgun.com/" target="_blank">Criar conta no Mailgun</a>
                                    </div>
                                    
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label for="mailgun_domain">Domínio do Mailgun <span class="required">*</span></label>
                                            <input type="text" id="mailgun_domain" name="mailgun_domain"
                                                   value="<?= htmlspecialchars($currentSettings['mailgun_domain']) ?>"
                                                   placeholder="mg.gourmeria.jp">
                                            <div class="help-text">Domínio configurado no Mailgun</div>
                                        </div>
                                        <div class="form-group">
                                            <label for="mailgun_api_key">Chave API do Mailgun <span class="required">*</span></label>
                                            <input type="password" id="mailgun_api_key" name="mailgun_api_key"
                                                   value="<?= htmlspecialchars($currentSettings['mailgun_api_key']) ?>"
                                                   placeholder="key-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx">
                                            <div class="help-text">Chave privada da API do Mailgun</div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="form-section">
                                    <h3 class="section-title">
                                        <i class="fas fa-user"></i> Remetente dos Emails
                                    </h3>
                                    
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label for="from_name">Nome do Remetente</label>
                                            <input type="text" id="from_name" name="from_name"
                                                   value="<?= htmlspecialchars($currentSettings['from_name']) ?>"
                                                   placeholder="Gourmeria.jp">
                                        </div>
                                        <div class="form-group">
                                            <label for="from_email">Email do Remetente</label>
                                            <input type="email" id="from_email" name="from_email"
                                                   value="<?= htmlspecialchars($currentSettings['from_email']) ?>"
                                                   placeholder="noreply@gourmeria.jp">
                                        </div>
                                    </div>
                                </div>
                                
                                <button type="submit" class="btn">
                                    <i class="fas fa-save"></i> Salvar Configurações de Email
                                </button>
                            </form>
                            
                            <!-- Test Email Section -->
                            <div class="test-email-section">
                                <h4><i class="fas fa-paper-plane"></i> Testar Configuração de Email</h4>
                                <p>Envie um email de teste para verificar se as configurações estão funcionando corretamente.</p>
                                
                                <form method="POST" action="" style="margin-top: 1rem;">
                                    <input type="hidden" name="action" value="test_email">
                                    <div style="display: flex; gap: 1rem; align-items: end;">
                                        <div style="flex: 1;">
                                            <label for="test_email">Email para Teste</label>
                                            <input type="email" id="test_email" name="test_email" required
                                                   placeholder="seu@email.com">
                                        </div>
                                        <button type="submit" class="btn btn-secondary">
                                            <i class="fas fa-paper-plane"></i> Enviar Teste
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Shipping Settings -->
                        <div class="tab-pane <?= $tab === 'shipping' ? 'active' : '' ?>">
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_shipping">
                                
                                <div class="form-section">
                                    <h3 class="section-title">
                                        <i class="fas fa-truck"></i> Configurações de Frete
                                    </h3>
                                    
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label for="shipping_cost_per_kg">Custo por Kg (¥) <span class="required">*</span></label>
                                            <input type="number" id="shipping_cost_per_kg" name="shipping_cost_per_kg" 
                                                   step="0.01" min="0" required
                                                   value="<?= $currentSettings['shipping_cost_per_kg'] ?>">
                                            <div class="help-text">Custo de frete por quilograma via Yamato</div>
                                        </div>
                                        <div class="form-group">
                                            <label for="free_shipping_minimum">Frete Grátis a partir de (¥)</label>
                                            <input type="number" id="free_shipping_minimum" name="free_shipping_minimum" 
                                                   step="0.01" min="0"
                                                   value="<?= $currentSettings['free_shipping_minimum'] ?>">
                                            <div class="help-text">Valor mínimo para frete grátis (0 = desabilitado)</div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="form-section">
                                    <h3 class="section-title">
                                        <i class="fas fa-store"></i> Retirada no Local
                                    </h3>
                                    
                                    <div class="form-group">
                                        <label for="pickup_address">Endereço para Retirada</label>
                                        <textarea id="pickup_address" name="pickup_address" rows="3"><?= htmlspecialchars($currentSettings['pickup_address']) ?></textarea>
                                        <div class="help-text">Endereço onde os clientes podem retirar os pedidos</div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="pickup_instructions">Instruções de Retirada</label>
                                        <textarea id="pickup_instructions" name="pickup_instructions" rows="4"><?= htmlspecialchars($currentSettings['pickup_instructions']) ?></textarea>
                                        <div class="help-text">Instruções detalhadas sobre horários e procedimentos de retirada</div>
                                    </div>
                                </div>
                                
                                <button type="submit" class="btn">
                                    <i class="fas fa-save"></i> Salvar Configurações de Frete
                                </button>
                            </form>
                            
                            <!-- Shipping Preview -->
                            <div class="config-preview">
                                <h4><i class="fas fa-eye"></i> Prévia das Configurações de Frete</h4>
                                <div class="config-item">
                                    <span class="config-label">Custo por Kg:</span>
                                    <span class="config-value">¥<?= number_format($currentSettings['shipping_cost_per_kg'], 0) ?></span>
                                </div>
                                <div class="config-item">
                                    <span class="config-label">Frete grátis a partir de:</span>
                                    <span class="config-value">
                                        <?= $currentSettings['free_shipping_minimum'] > 0 ? '¥' . number_format($currentSettings['free_shipping_minimum'], 0) : 'Desabilitado' ?>
                                    </span>
                                </div>
                                <div class="config-item">
                                    <span class="config-label">Retirada no local:</span>
                                    <span class="config-value">
                                        <?= !empty($currentSettings['pickup_address']) ? 'Configurada' : 'Não configurada' ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Payment Settings -->
                        <div class="tab-pane <?= $tab === 'payments' ? 'active' : '' ?>">
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_payments">
                                
                                <!-- Skrill -->
                                <div class="payment-method">
                                    <h4><i class="fab fa-paypal"></i> Skrill</h4>
                                    <div class="status-indicator <?= !empty($currentSettings['skrill_email']) ? 'status-configured' : 'status-not-configured' ?>">
                                        <i class="fas fa-<?= !empty($currentSettings['skrill_email']) ? 'check-circle' : 'times-circle' ?>"></i>
                                        <?= !empty($currentSettings['skrill_email']) ? 'Configurado' : 'Não configurado' ?>
                                    </div>
                                    <div class="form-group">
                                        <label for="skrill_email">Email da Conta Skrill</label>
                                        <input type="email" id="skrill_email" name="skrill_email"
                                               value="<?= htmlspecialchars($currentSettings['skrill_email']) ?>"
                                               placeholder="seu@email.com">
                                        <div class="help-text">Email da conta Skrill para receber pagamentos</div>
                                    </div>
                                </div>
                                
                                <!-- PayPay -->
                                <div class="payment-method">
                                    <h4><i class="fas fa-mobile-alt"></i> PayPay</h4>
                                    <div class="status-indicator <?= !empty($currentSettings['paypay_merchant_id']) ? 'status-configured' : 'status-not-configured' ?>">
                                        <i class="fas fa-<?= !empty($currentSettings['paypay_merchant_id']) ? 'check-circle' : 'times-circle' ?>"></i>
                                        <?= !empty($currentSettings['paypay_merchant_id']) ? 'Configurado' : 'Não configurado' ?>
                                    </div>
                                    <div class="form-group">
                                        <label for="paypay_merchant_id">ID do Comerciante PayPay</label>
                                        <input type="text" id="paypay_merchant_id" name="paypay_merchant_id"
                                               value="<?= htmlspecialchars($currentSettings['paypay_merchant_id']) ?>"
                                               placeholder="PP-XXXXXXXXXXXX">
                                        <div class="help-text">ID do comerciante PayPay para receber pagamentos</div>
                                    </div>
                                </div>
                                
                                <!-- Bank Transfer -->
                                <div class="payment-method">
                                    <h4><i class="fas fa-university"></i> Transferência Bancária</h4>
                                    <div class="status-indicator <?= !empty($currentSettings['bank_account']) ? 'status-configured' : 'status-not-configured' ?>">
                                        <i class="fas fa-<?= !empty($currentSettings['bank_account']) ? 'check-circle' : 'times-circle' ?>"></i>
                                        <?= !empty($currentSettings['bank_account']) ? 'Configurado' : 'Não configurado' ?>
                                    </div>
                                    
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label for="bank_name">Nome do Banco</label>
                                            <input type="text" id="bank_name" name="bank_name"
                                                   value="<?= htmlspecialchars($currentSettings['bank_name']) ?>"
                                                   placeholder="Correio Yuutyo (Japan Post Bank)">
                                        </div>
                                        <div class="form-group">
                                            <label for="bank_account">Dados da Conta</label>
                                            <input type="text" id="bank_account" name="bank_account"
                                                   value="<?= htmlspecialchars($currentSettings['bank_account']) ?>"
                                                   placeholder="Agência: 001 | Conta: 12345-6">
                                        </div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="bank_instructions">Instruções para Transferência</label>
                                        <textarea id="bank_instructions" name="bank_instructions" rows="4"><?= htmlspecialchars($currentSettings['bank_instructions']) ?></textarea>
                                        <div class="help-text">Instruções detalhadas para o cliente realizar a transferência</div>
                                    </div>
                                </div>
                                
                                <button type="submit" class="btn">
                                    <i class="fas fa-save"></i> Salvar Configurações de Pagamento
                                </button>
                            </form>
                            
                            <!-- Payment Methods Summary -->
                            <div class="config-preview">
                                <h4><i class="fas fa-credit-card"></i> Resumo dos Métodos de Pagamento</h4>
                                <div class="config-item">
                                    <span class="config-label">Skrill:</span>
                                    <span class="config-value <?= !empty($currentSettings['skrill_email']) ? 'text-success' : 'text-danger' ?>">
                                        <?= !empty($currentSettings['skrill_email']) ? 'Ativo' : 'Inativo' ?>
                                    </span>
                                </div>
                                <div class="config-item">
                                    <span class="config-label">PayPay:</span>
                                    <span class="config-value <?= !empty($currentSettings['paypay_merchant_id']) ? 'text-success' : 'text-danger' ?>">
                                        <?= !empty($currentSettings['paypay_merchant_id']) ? 'Ativo' : 'Inativo' ?>
                                    </span>
                                </div>
                                <div class="config-item">
                                    <span class="config-label">Transferência Bancária:</span>
                                    <span class="config-value <?= !empty($currentSettings['bank_account']) ? 'text-success' : 'text-danger' ?>">
                                        <?= !empty($currentSettings['bank_account']) ? 'Ativo' : 'Inativo' ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Tab functionality is handled by CSS and URL parameters
        // No additional JavaScript needed for basic functionality
        
        // Show/hide API key
        function toggleApiKey() {
            const apiKeyInput = document.getElementById('mailgun_api_key');
            if (apiKeyInput.type === 'password') {
                apiKeyInput.type = 'text';
            } else {
                apiKeyInput.type = 'password';
            }
        }
        
        // Add show/hide button to API key field
        document.addEventListener('DOMContentLoaded', function() {
            const apiKeyGroup = document.getElementById('mailgun_api_key').parentNode;
            const toggleBtn = document.createElement('button');
            toggleBtn.type = 'button';
            toggleBtn.className = 'btn btn-secondary btn-sm';
            toggleBtn.style.marginTop = '0.5rem';
            toggleBtn.innerHTML = '<i class="fas fa-eye"></i> Mostrar/Ocultar';
            toggleBtn.onclick = toggleApiKey;
            
            apiKeyGroup.appendChild(toggleBtn);
        });
        
        // Form validation
        function validateEmailSettings() {
            const domain = document.getElementById('mailgun_domain').value;
            const apiKey = document.getElementById('mailgun_api_key').value;
            
            if (domain && !apiKey) {
                alert('Se o domínio do Mailgun foi preenchido, a chave API também é obrigatória.');
                return false;
            }
            
            if (!domain && apiKey) {
                alert('Se a chave API do Mailgun foi preenchida, o domínio também é obrigatório.');
                return false;
            }
            
            return true;
        }
        
        // Auto-save functionality (optional)
        let autoSaveTimer;
        function startAutoSave() {
            clearTimeout(autoSaveTimer);
            autoSaveTimer = setTimeout(() => {
                // Implementar auto-save se necessário
                console.log('Auto-save triggered');
            }, 30000); // 30 segundos
        }
        
        document.querySelectorAll('input, textarea, select').forEach(element => {
            element.addEventListener('change', startAutoSave);
        });
    </script>
</body>
</html>