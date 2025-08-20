<?php
// includes/init.php
// Arquivo de inicialização do sistema Gourmeria.jp
// Este arquivo deve ser incluído PRIMEIRO em todas as páginas

// Evitar múltiplas inclusões
if (defined('GOURMERIA_INIT_LOADED')) {
    return;
}
define('GOURMERIA_INIT_LOADED', true);

// Limpar qualquer output acidental antes de iniciar
if (ob_get_length()) {
    ob_clean();
}

// Verificar se não há headers enviados
if (!headers_sent()) {
    // Iniciar output buffering
    if (!ob_get_level()) {
        ob_start();
    }
    
    // Configurar headers básicos
    header('Content-Type: text/html; charset=utf-8');
    
    // Iniciar sessão se ainda não foi iniciada
    if (session_status() === PHP_SESSION_NONE) {
        // Configurações de sessão antes de iniciar
        ini_set('session.cookie_httponly', 1);
        ini_set('session.use_strict_mode', 1);
        ini_set('session.cookie_samesite', 'Lax');
        
        // Verificar se estamos em HTTPS
        if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
            ini_set('session.cookie_secure', 1);
        }
        
        session_start();
    }
}

// Carregar configurações
require_once __DIR__ . '/config.php';

// Verificar e criar estrutura de diretórios
$requiredDirs = [
    GOURMERIA_LOGS,
    GOURMERIA_UPLOADS,
    GOURMERIA_UPLOADS . '/products',
    GOURMERIA_UPLOADS . '/categories'
];

foreach ($requiredDirs as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

// Carregar classes principais
require_once __DIR__ . '/database.php';

// Verificar conexão com banco
try {
    $testDb = getDB();
    if (!$testDb) {
        throw new Exception('Falha na conexão com o banco de dados');
    }
} catch (Exception $e) {
    // Log do erro
    error_log('Erro de conexão DB: ' . $e->getMessage());
    
    // Exibir página de erro amigável em produção
    if (isProduction()) {
        http_response_code(503);
        include __DIR__ . '/../error-pages/database-error.html';
        exit;
    } else {
        die('Erro de conexão com o banco de dados: ' . $e->getMessage());
    }
}

// Função para registrar atividade de página
function trackPageView() {
    if (!isset($_SESSION['page_tracking_enabled'])) {
        $_SESSION['page_tracking_enabled'] = true;
        
        try {
            $db = getDB();
            $sessionId = session_id();
            $userId = $_SESSION['user_id'] ?? null;
            $pageUrl = $_SERVER['REQUEST_URI'] ?? '';
            $referrer = $_SERVER['HTTP_REFERER'] ?? null;
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
            
            // Não rastrear páginas de admin ou API
            if (!str_starts_with($pageUrl, '/admin/') && !str_starts_with($pageUrl, '/api/')) {
                $db->insert('page_views', [
                    'session_id' => $sessionId,
                    'user_id' => $userId,
                    'page_url' => $pageUrl,
                    'referrer' => $referrer,
                    'user_agent' => $userAgent,
                    'ip_address' => $ipAddress,
                    'created_at' => date('Y-m-d H:i:s')
                ]);
            }
        } catch (Exception $e) {
            // Falha silenciosa no tracking
            error_log('Erro no tracking: ' . $e->getMessage());
        }
    }
}

// Função para limpar sessões expiradas
function cleanupExpiredSessions() {
    // Executar limpeza ocasionalmente (1% das requisições)
    if (rand(1, 100) === 1) {
        try {
            $db = getDB();
            $expiredTime = date('Y-m-d H:i:s', time() - GOURMERIA_SESSION_TIMEOUT);
            
            // Limpar logs antigos (mais de 90 dias)
            $db->query("DELETE FROM page_views WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)");
            $db->query("DELETE FROM email_logs WHERE sent_at < DATE_SUB(NOW(), INTERVAL 90 DAY)");
            $db->query("DELETE FROM user_activity_log WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)");
            
        } catch (Exception $e) {
            error_log('Erro na limpeza: ' . $e->getMessage());
        }
    }
}

// Verificar se usuário está logado e atualizar última atividade
if (isset($_SESSION['user_id']) && isset($_SESSION['logged_in']) && $_SESSION['logged_in']) {
    $_SESSION['last_activity'] = time();
    
    // Verificar se sessão não expirou
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > GOURMERIA_SESSION_TIMEOUT) {
        session_destroy();
        if (!headers_sent()) {
            header('Location: /login.php?expired=1');
            exit;
        }
    }
}

// Configurar locale para formatação de números e datas
if (function_exists('setlocale')) {
    setlocale(LC_ALL, 'ja_JP.UTF-8', 'Japanese_Japan.932', 'ja_JP');
}

// Carregar funções auxiliares
require_once __DIR__ . '/helpers.php';

// Executar limpezas ocasionais
cleanupExpiredSessions();

// Rastrear visualização de página (apenas em páginas públicas)
if (!str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/admin/')) {
    trackPageView();
}

// Função para finalizar requisição adequadamente
function finalizeRequest() {
    // Garantir que todo output seja enviado
    if (ob_get_level()) {
        ob_end_flush();
    }
    
    // Finalizar sessão
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}

// Registrar função de finalização
register_shutdown_function('finalizeRequest');

// Log de depuração se ativado
if (GOURMERIA_DEBUG && isset($_SERVER['REQUEST_URI'])) {
    $requestInfo = [
        'uri' => $_SERVER['REQUEST_URI'],
        'method' => $_SERVER['REQUEST_METHOD'] ?? 'GET',
        'user_id' => $_SESSION['user_id'] ?? 'guest',
        'session_id' => session_id(),
        'memory' => memory_get_usage(true),
        'time' => microtime(true)
    ];
    
    logMessage('Request: ' . json_encode($requestInfo), 'DEBUG', 'requests.log');
}

// Definir constante indicando que a inicialização foi bem-sucedida
define('GOURMERIA_SYSTEM_READY', true);
?>