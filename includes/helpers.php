<?php
// includes/helpers.php
// Funções auxiliares para o sistema Gourmeria.jp

// Evitar múltiplas inclusões
if (defined('GOURMERIA_HELPERS_LOADED')) {
    return;
}
define('GOURMERIA_HELPERS_LOADED', true);

/**
 * Funções de Autenticação Rápida
 */
function isLoggedIn() {
    return isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
}

function getUser() {
    if (!isLoggedIn()) {
        return null;
    }
    
    return [
        'id' => $_SESSION['user_id'] ?? null,
        'name' => $_SESSION['user_name'] ?? '',
        'email' => $_SESSION['user_email'] ?? '',
        'role' => $_SESSION['user_role'] ?? 'customer'
    ];
}

function isAdmin() {
    return isLoggedIn() && ($_SESSION['user_role'] ?? '') === 'admin';
}

function requireLogin() {
    if (!isLoggedIn()) {
        safeRedirect('/login.php');
    }
}

function requireAdmin() {
    if (!isAdmin()) {
        safeRedirect('/');
    }
}

/**
 * Funções de Template e Exibição
 */
function getPageTitle($title = '', $siteName = 'Gourmeria.jp') {
    return $title ? $title . ' - ' . $siteName : $siteName;
}

function getMetaDescription($description = '') {
    $default = 'Chocolates artesanais japoneses de alta qualidade. Entregas para todo o Brasil com ingredientes premium do Japão.';
    return $description ?: $default;
}

function showFlashMessage($key = 'message') {
    if (isset($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }
    return null;
}

function setFlashMessage($message, $type = 'success', $key = 'message') {
    $_SESSION[$key] = [
        'text' => $message,
        'type' => $type,
        'time' => time()
    ];
}

/**
 * Funções de Validação
 */
function validateRequired($value, $field = 'Campo') {
    if (empty(trim($value))) {
        return $field . ' é obrigatório';
    }
    return null;
}

function validateEmail($email) {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Email inválido';
    }
    return null;
}

function validatePassword($password, $minLength = 6) {
    if (strlen($password) < $minLength) {
        return "Senha deve ter pelo menos {$minLength} caracteres";
    }
    return null;
}

function validatePrice($price) {
    if (!is_numeric($price) || $price < 0) {
        return 'Preço deve ser um valor válido';
    }
    return null;
}

function validateQuantity($quantity) {
    if (!is_numeric($quantity) || $quantity < 1) {
        return 'Quantidade deve ser um número positivo';
    }
    return null;
}

/**
 * Funções de Formatação
 */
function formatCurrency($amount, $currency = '¥') {
    return $currency . number_format($amount, 0);
}

function formatDate($date, $format = 'd/m/Y') {
    if (is_string($date)) {
        $date = new DateTime($date);
    }
    return $date instanceof DateTime ? $date->format($format) : '';
}

function formatDateTime($datetime, $format = 'd/m/Y H:i') {
    return formatDate($datetime, $format);
}

function formatFileSize($bytes) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    
    $bytes /= (1 << (10 * $pow));
    
    return round($bytes, 2) . ' ' . $units[$pow];
}

function formatPercentage($value, $decimals = 1) {
    return number_format($value, $decimals) . '%';
}

/**
 * Funções de Array e Dados
 */
function arrayGet($array, $key, $default = null) {
    return isset($array[$key]) ? $array[$key] : $default;
}

function arrayOnly($array, $keys) {
    return array_intersect_key($array, array_flip($keys));
}

function arrayExcept($array, $keys) {
    return array_diff_key($array, array_flip($keys));
}

function groupBy($array, $key) {
    $grouped = [];
    foreach ($array as $item) {
        $groupKey = is_callable($key) ? $key($item) : $item[$key];
        $grouped[$groupKey][] = $item;
    }
    return $grouped;
}

/**
 * Funções de String
 */
function str_starts_with($haystack, $needle) {
    return strpos($haystack, $needle) === 0;
}

function str_ends_with($haystack, $needle) {
    $length = strlen($needle);
    return $length === 0 || substr($haystack, -$length) === $needle;
}

function str_contains($haystack, $needle) {
    return strpos($haystack, $needle) !== false;
}

function str_limit($value, $limit = 100, $end = '...') {
    if (mb_strwidth($value, 'UTF-8') <= $limit) {
        return $value;
    }
    return rtrim(mb_strimwidth($value, 0, $limit, '', 'UTF-8')) . $end;
}

function camelCase($string) {
    return lcfirst(str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $string))));
}

function kebabCase($string) {
    return strtolower(preg_replace('/[^A-Za-z0-9]/', '-', $string));
}

/**
 * Funções de URL e Roteamento
 */
function url($path = '', $parameters = []) {
    $url = rtrim(GOURMERIA_BASE_URL, '/') . '/' . ltrim($path, '/');
    
    if (!empty($parameters)) {
        $url .= '?' . http_build_query($parameters);
    }
    
    return $url;
}

function adminUrl($path = '', $parameters = []) {
    return url('admin/' . ltrim($path, '/'), $parameters);
}

function currentUrl() {
    return url($_SERVER['REQUEST_URI'] ?? '');
}

function isCurrentPath($path) {
    return str_starts_with($_SERVER['REQUEST_URI'] ?? '', $path);
}

/**
 * Funções de Configuração
 */
function config($key, $default = null) {
    static $settings = null;
    
    if ($settings === null) {
        try {
            $db = getDB();
            $dbSettings = $db->fetchAll("SELECT setting_key, setting_value FROM site_settings");
            $settings = array_column($dbSettings, 'setting_value', 'setting_key');
        } catch (Exception $e) {
            $settings = [];
        }
    }
    
    return $settings[$key] ?? $default;
}

function updateConfig($key, $value) {
    try {
        $db = getDB();
        $existing = $db->fetch("SELECT id FROM site_settings WHERE setting_key = ?", [$key]);
        
        if ($existing) {
            $db->update('site_settings', ['setting_value' => $value], 'setting_key = ?', [$key]);
        } else {
            $db->insert('site_settings', ['setting_key' => $key, 'setting_value' => $value]);
        }
        
        return true;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Funções de Cache Simples
 */
function cache_get($key) {
    $cacheFile = GOURMERIA_LOGS . '/cache_' . md5($key) . '.tmp';
    
    if (!file_exists($cacheFile)) {
        return null;
    }
    
    $data = unserialize(file_get_contents($cacheFile));
    
    if ($data['expires'] < time()) {
        unlink($cacheFile);
        return null;
    }
    
    return $data['value'];
}

function cache_set($key, $value, $duration = 300) {
    $cacheFile = GOURMERIA_LOGS . '/cache_' . md5($key) . '.tmp';
    $data = [
        'value' => $value,
        'expires' => time() + $duration
    ];
    
    return file_put_contents($cacheFile, serialize($data)) !== false;
}

function cache_forget($key) {
    $cacheFile = GOURMERIA_LOGS . '/cache_' . md5($key) . '.tmp';
    return file_exists($cacheFile) ? unlink($cacheFile) : true;
}

function cache_clear() {
    $cacheFiles = glob(GOURMERIA_LOGS . '/cache_*.tmp');
    foreach ($cacheFiles as $file) {
        unlink($file);
    }
    return true;
}

/**
 * Funções de Segurança
 */
function generateRandomString($length = 32) {
    return bin2hex(random_bytes($length / 2));
}

function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

function encrypt($data, $key = null) {
    $key = $key ?: 'gourmeria_' . ($_SESSION['user_id'] ?? 'guest');
    $key = hash('sha256', $key);
    $iv = openssl_random_pseudo_bytes(16);
    $encrypted = openssl_encrypt($data, 'AES-256-CBC', $key, 0, $iv);
    return base64_encode($encrypted . '::' . $iv);
}

function decrypt($data, $key = null) {
    $key = $key ?: 'gourmeria_' . ($_SESSION['user_id'] ?? 'guest');
    $key = hash('sha256', $key);
    
    list($encrypted_data, $iv) = explode('::', base64_decode($data), 2);
    return openssl_decrypt($encrypted_data, 'AES-256-CBC', $key, 0, $iv);
}

/**
 * Funções de Produto
 */
function getProductPrice($product) {
    return $product['sale_price'] ?: $product['price'];
}

function hasDiscount($product) {
    return !empty($product['sale_price']) && $product['sale_price'] < $product['price'];
}

function getDiscountPercentage($product) {
    if (!hasDiscount($product)) {
        return 0;
    }
    
    return round((($product['price'] - $product['sale_price']) / $product['price']) * 100);
}

function isInStock($product) {
    if (!$product['manage_stock']) {
        return true;
    }
    
    return $product['stock_quantity'] > 0;
}

function isLowStock($product) {
    if (!$product['manage_stock']) {
        return false;
    }
    
    return $product['stock_quantity'] <= GOURMERIA_LOW_STOCK_THRESHOLD && $product['stock_quantity'] > 0;
}

/**
 * Funções de Pedido
 */
function getOrderStatusLabel($status) {
    $labels = [
        'pending' => 'Pendente',
        'processing' => 'Processando',
        'paid' => 'Pago',
        'shipped' => 'Enviado',
        'delivered' => 'Entregue',
        'cancelled' => 'Cancelado'
    ];
    
    return $labels[$status] ?? ucfirst($status);
}

function getOrderStatusClass($status) {
    $classes = [
        'pending' => 'warning',
        'processing' => 'info',
        'paid' => 'success',
        'shipped' => 'primary',
        'delivered' => 'success',
        'cancelled' => 'danger'
    ];
    
    return $classes[$status] ?? 'secondary';
}

function getPaymentMethodLabel($method) {
    $methods = GOURMERIA_PAYMENT_METHODS;
    return $methods[$method] ?? ucfirst(str_replace('_', ' ', $method));
}

function getShippingMethodLabel($method) {
    $methods = GOURMERIA_SHIPPING_METHODS;
    return $methods[$method] ?? ucfirst(str_replace('_', ' ', $method));
}

/**
 * Funções de Debug
 */
function dump($data) {
    if (GOURMERIA_DEBUG) {
        echo '<pre>';
        var_dump($data);
        echo '</pre>';
    }
}

function dd($data) {
    dump($data);
    die();
}

function logDebug($message, $data = null) {
    if (GOURMERIA_DEBUG) {
        $logMessage = $message;
        if ($data !== null) {
            $logMessage .= ' | Data: ' . json_encode($data);
        }
        logMessage($logMessage, 'DEBUG');
    }
}

/**
 * Funções de Response
 */
function abort($code = 404, $message = null) {
    http_response_code($code);
    
    $messages = [
        404 => 'Página não encontrada',
        403 => 'Acesso negado',
        500 => 'Erro interno do servidor'
    ];
    
    $message = $message ?: ($messages[$code] ?? 'Erro');
    
    if (isAjaxRequest()) {
        jsonResponse(['error' => $message], $code);
    }
    
    // Incluir página de erro se existir
    $errorPage = GOURMERIA_ROOT . "/error-pages/{$code}.html";
    if (file_exists($errorPage)) {
        include $errorPage;
    } else {
        echo "<h1>Erro {$code}</h1><p>{$message}</p>";
    }
    
    exit;
}

function success($message = 'Operação realizada com sucesso', $data = null) {
    if (isAjaxRequest()) {
        jsonResponse(['success' => true, 'message' => $message, 'data' => $data]);
    }
    
    setFlashMessage($message, 'success');
    return true;
}

function error($message = 'Ocorreu um erro', $data = null) {
    if (isAjaxRequest()) {
        jsonResponse(['success' => false, 'message' => $message, 'data' => $data], 400);
    }
    
    setFlashMessage($message, 'error');
    return false;
}

/**
 * Funções de Asset
 */
function asset($path) {
    return url('assets/' . ltrim($path, '/'));
}

function mix($path) {
    // Para uso futuro com Laravel Mix ou similar
    return asset($path);
}

function css($path) {
    return asset('css/' . ltrim($path, '/'));
}

function js($path) {
    return asset('js/' . ltrim($path, '/'));
}

function img($path) {
    return asset('images/' . ltrim($path, '/'));
}
?>