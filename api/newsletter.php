<?php
// api/newsletter.php
// API para gerenciar newsletter

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, DELETE');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../includes/email.php';

$emailSystem = getEmailSystem();
$method = $_SERVER['REQUEST_METHOD'];

try {
    switch ($method) {
        case 'POST':
            handleSubscription();
            break;
        case 'DELETE':
            handleUnsubscription();
            break;
        case 'GET':
            handleUnsubscribeLink();
            break;
        default:
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Método não permitido']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro interno do servidor']);
}

function handleSubscription() {
    global $emailSystem;
    
    $email = trim($_POST['email'] ?? '');
    $name = trim($_POST['name'] ?? '');
    
    // Validações
    if (empty($email)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Email é obrigatório']);
        return;
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Email inválido']);
        return;
    }
    
    // Verificar se o email não é de um domínio temporário/descartável
    $disposableDomains = [
        '10minutemail.com', 'tempmail.org', 'guerrillamail.com', 
        'mailinator.com', 'yopmail.com', 'temp-mail.org'
    ];
    
    $emailDomain = substr(strrchr($email, "@"), 1);
    if (in_array(strtolower($emailDomain), $disposableDomains)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Email temporário não é permitido']);
        return;
    }
    
    // Verificar rate limit por IP (máximo 5 inscrições por hora)
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if ($ip) {
        $rateLimitKey = "newsletter_" . md5($ip);
        $rateLimitFile = sys_get_temp_dir() . "/{$rateLimitKey}";
        
        $attempts = [];
        if (file_exists($rateLimitFile)) {
            $attempts = json_decode(file_get_contents($rateLimitFile), true) ?: [];
        }
        
        // Limpar tentativas antigas (mais de 1 hora)
        $attempts = array_filter($attempts, function($time) {
            return time() - $time < 3600;
        });
        
        if (count($attempts) >= 5) {
            http_response_code(429);
            echo json_encode(['success' => false, 'message' => 'Muitas tentativas. Tente novamente em 1 hora.']);
            return;
        }
        
        $attempts[] = time();
        file_put_contents($rateLimitFile, json_encode($attempts));
    }
    
    // Processar inscrição
    $result = $emailSystem->subscribeNewsletter($email, $name);
    
    if ($result['success']) {
        echo json_encode($result);
    } else {
        http_response_code(400);
        echo json_encode($result);
    }
}

function handleUnsubscription() {
    global $emailSystem;
    
    $input = json_decode(file_get_contents('php://input'), true);
    $email = trim($input['email'] ?? '');
    
    if (empty($email)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Email é obrigatório']);
        return;
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Email inválido']);
        return;
    }
    
    $result = $emailSystem->unsubscribeNewsletter($email);
    echo json_encode($result);
}

function handleUnsubscribeLink() {
    global $emailSystem;
    
    $email = $_GET['email'] ?? '';
    
    if (empty($email)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Email é obrigatório']);
        return;
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Email inválido']);
        return;
    }
    
    // Se for uma requisição GET para cancelar inscrição via link no email
    if (isset($_GET['unsubscribe'])) {
        $result = $emailSystem->unsubscribeNewsletter($email);
        
        // Redirecionar para página de confirmação
        if ($result['success']) {
            header('Location: /unsubscribe-success.php');
        } else {
            header('Location: /unsubscribe-error.php');
        }
        exit;
    }
    
    echo json_encode(['success' => false, 'message' => 'Ação não reconhecida']);
}
?>