<?php
// includes/config.php
// Configuração global do sistema Gourmeria.jp

// Evitar múltiplas inclusões
if (defined('GOURMERIA_CONFIG_LOADED')) {
    return;
}
define('GOURMERIA_CONFIG_LOADED', true);

// Configuração de erro e debug
error_reporting(E_ALL);
ini_set('display_errors', 0); // Desabilitar em produção
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../logs/php_errors.log');

// Configurações de sessão
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) ? 1 : 0);
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_samesite', 'Lax');

// Configuração de timezone
date_default_timezone_set('Asia/Tokyo');

// Configuração de encoding
mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');

// Evitar output acidental
if (!headers_sent()) {
    ob_start();
}

// Definir constantes do sistema
define('GOURMERIA_VERSION', '1.0.0');
define('GOURMERIA_ROOT', dirname(__DIR__));
define('GOURMERIA_INCLUDES', __DIR__);
define('GOURMERIA_UPLOADS', GOURMERIA_ROOT . '/uploads');
define('GOURMERIA_LOGS', GOURMERIA_ROOT . '/logs');

// URLs base
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'gourmeria.jp';
define('GOURMERIA_BASE_URL', $protocol . '://' . $host);
define('GOURMERIA_ADMIN_URL', GOURMERIA_BASE_URL . '/admin');

// Configurações de upload
define('GOURMERIA_MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5MB
define('GOURMERIA_ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif', 'webp']);

// Configurações de cache
define('GOURMERIA_CACHE_ENABLED', true);
define('GOURMERIA_CACHE_DURATION', 300); // 5 minutos

// Configurações de email
define('GOURMERIA_EMAIL_FROM_NAME', 'Gourmeria.jp');
define('GOURMERIA_EMAIL_FROM_ADDRESS', 'noreply@gourmeria.jp');

// Configurações de segurança
define('GOURMERIA_SESSION_TIMEOUT', 3600 * 24); // 24 horas
define('GOURMERIA_CSRF_TOKEN_NAME', '_token');
define('GOURMERIA_PASSWORD_MIN_LENGTH', 6);

// Configurações de paginação
define('GOURMERIA_PRODUCTS_PER_PAGE', 12);
define('GOURMERIA_ORDERS_PER_PAGE', 20);
define('GOURMERIA_CUSTOMERS_PER_PAGE', 50);

// Configurações de moeda
define('GOURMERIA_CURRENCY', 'JPY');
define('GOURMERIA_CURRENCY_SYMBOL', '¥');
define('GOURMERIA_DECIMAL_PLACES', 0);

// Configurações de frete
define('GOURMERIA_DEFAULT_SHIPPING_COST', 2500);
define('GOURMERIA_FREE_SHIPPING_MINIMUM', 10000);
define('GOURMERIA_DEFAULT_WEIGHT', 0.5); // 500g

// Configurações de estoque
define('GOURMERIA_LOW_STOCK_THRESHOLD', 5);
define('GOURMERIA_OUT_OF_STOCK_THRESHOLD', 0);

// Status de pedidos
define('GOURMERIA_ORDER_STATUS_PENDING', 'pending');
define('GOURMERIA_ORDER_STATUS_PROCESSING', 'processing');
define('GOURMERIA_ORDER_STATUS_PAID', 'paid');
define('GOURMERIA_ORDER_STATUS_SHIPPED', 'shipped');
define('GOURMERIA_ORDER_STATUS_DELIVERED', 'delivered');
define('GOURMERIA_ORDER_STATUS_CANCELLED', 'cancelled');

// Métodos de pagamento
define('GOURMERIA_PAYMENT_METHODS', [
    'skrill' => 'Skrill',
    'paypay' => 'PayPay',
    'bank_transfer' => 'Transferência Bancária (Correio Yuutyo)',
    'cash_pickup' => 'Dinheiro na Retirada'
]);

// Métodos de entrega
define('GOURMERIA_SHIPPING_METHODS', [
    'shipping' => 'Entrega (Yamato Kuroneko)',
    'pickup' => 'Retirada Local (Grátis)',
    'express' => 'Entrega Expressa'
]);

// Função para verificar se estamos em desenvolvimento
function isDevelopment() {
    return in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1', 'gourmeria.local']) 
           || defined('GOURMERIA_ENV') && GOURMERIA_ENV === 'development';
}

// Função para verificar se estamos em produção
function isProduction() {
    return !isDevelopment();
}

// Função para log personalizado
function logMessage($message, $level = 'INFO', $file = 'application.log') {
    $logDir = GOURMERIA_LOGS;
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[{$timestamp}] [{$level}] {$message}" . PHP_EOL;
    
    file_put_contents($logDir . '/' . $file, $logEntry, FILE_APPEND | LOCK_EX);
}

// Função para sanitizar entrada
function sanitizeInput($input) {
    if (is_array($input)) {
        return array_map('sanitizeInput', $input);
    }
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

// Função para formatar preço
function formatPrice($price, $symbol = true) {
    $formatted = number_format($price, GOURMERIA_DECIMAL_PLACES);
    return $symbol ? GOURMERIA_CURRENCY_SYMBOL . $formatted : $formatted;
}

// Função para formatar peso
function formatWeight($weight) {
    return number_format($weight, 1) . ' kg';
}

// Função para gerar token CSRF
function generateCSRFToken() {
    if (!isset($_SESSION[GOURMERIA_CSRF_TOKEN_NAME])) {
        $_SESSION[GOURMERIA_CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
    }
    return $_SESSION[GOURMERIA_CSRF_TOKEN_NAME];
}

// Função para verificar token CSRF
function verifyCSRFToken($token) {
    return isset($_SESSION[GOURMERIA_CSRF_TOKEN_NAME]) 
           && hash_equals($_SESSION[GOURMERIA_CSRF_TOKEN_NAME], $token);
}

// Função para redirecionar com segurança
function safeRedirect($url, $statusCode = 302) {
    if (!headers_sent()) {
        // Verificar se é URL interna
        $parsedUrl = parse_url($url);
        if (isset($parsedUrl['host']) && $parsedUrl['host'] !== $_SERVER['HTTP_HOST']) {
            $url = '/'; // Redirecionar para home se for URL externa
        }
        
        header('Location: ' . $url, true, $statusCode);
        exit;
    }
}

// Função para verificar se é request AJAX
function isAjaxRequest() {
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) 
           && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

// Função para resposta JSON
function jsonResponse($data, $statusCode = 200) {
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Função para escape de atributos HTML
function escapeAttr($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

// Função para escape de HTML
function escapeHtml($value) {
    return htmlspecialchars($value, ENT_NOQUOTES, 'UTF-8');
}

// Função para truncar texto
function truncateText($text, $length = 100, $suffix = '...') {
    if (mb_strlen($text) <= $length) {
        return $text;
    }
    return mb_substr($text, 0, $length) . $suffix;
}

// Função para validar email
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Função para gerar slug
function generateSlug($text) {
    $text = preg_replace('/[^\p{L}\p{Nd}]+/u', '-', $text);
    $text = trim($text, '-');
    return mb_strtolower($text);
}

// Função para upload de arquivo
function uploadFile($file, $uploadDir = 'products', $allowedTypes = null) {
    if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Erro no upload do arquivo'];
    }
    
    $allowedTypes = $allowedTypes ?: GOURMERIA_ALLOWED_EXTENSIONS;
    $uploadPath = GOURMERIA_UPLOADS . '/' . $uploadDir;
    
    if (!is_dir($uploadPath)) {
        mkdir($uploadPath, 0755, true);
    }
    
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, $allowedTypes)) {
        return ['success' => false, 'message' => 'Tipo de arquivo não permitido'];
    }
    
    if ($file['size'] > GOURMERIA_MAX_UPLOAD_SIZE) {
        return ['success' => false, 'message' => 'Arquivo muito grande'];
    }
    
    $fileName = uniqid() . '_' . time() . '.' . $extension;
    $filePath = $uploadPath . '/' . $fileName;
    
    if (move_uploaded_file($file['tmp_name'], $filePath)) {
        return [
            'success' => true,
            'filename' => $fileName,
            'url' => '/uploads/' . $uploadDir . '/' . $fileName,
            'path' => $filePath
        ];
    }
    
    return ['success' => false, 'message' => 'Falha ao salvar arquivo'];
}

// Configuração específica para desenvolvimento
if (isDevelopment()) {
    ini_set('display_errors', 1);
    define('GOURMERIA_DEBUG', true);
} else {
    define('GOURMERIA_DEBUG', false);
}

// Configuração de headers de segurança
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('X-XSS-Protection: 1; mode=block');
    
    if (isProduction()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

// Auto-criar diretórios necessários
$requiredDirs = [
    GOURMERIA_LOGS,
    GOURMERIA_UPLOADS,
    GOURMERIA_UPLOADS . '/products',
    GOURMERIA_UPLOADS . '/categories',
    GOURMERIA_UPLOADS . '/users',
    GOURMERIA_UPLOADS . '/temp'
];

foreach ($requiredDirs as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}

// Verificar se as constantes de banco estão definidas
if (!defined('DB_HOST')) {
    define('DB_HOST', 'localhost');
    define('DB_NAME', 'minec761_gourmeria2');
    define('DB_USER', 'minec761_gourmeria2');
    define('DB_PASS', 'n7m4xxccvry9');
    define('DB_CHARSET', 'utf8mb4');
}

// Registrar handler de shutdown para limpar output buffer
register_shutdown_function(function() {
    while (ob_get_level()) {
        ob_end_flush();
    }
});

// Definir função de autoload simples se não existir Composer
if (!function_exists('gourmeria_autoload')) {
    function gourmeria_autoload($className) {
        $classFile = GOURMERIA_INCLUDES . '/classes/' . $className . '.php';
        if (file_exists($classFile)) {
            require_once $classFile;
        }
    }
    spl_autoload_register('gourmeria_autoload');
}

// Log de inicialização
if (GOURMERIA_DEBUG) {
    logMessage('Sistema inicializado - ' . $_SERVER['REQUEST_URI'] ?? 'CLI', 'INFO', 'system.log');
}
?>