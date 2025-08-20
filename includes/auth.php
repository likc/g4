<?php
// includes/auth.php
// Sistema de autenticação para Gourmeria

// Usar output buffering para capturar qualquer output acidental
if (!headers_sent()) {
    ob_start();
}

// Verificar se sessão já foi iniciada
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}

require_once dirname(__DIR__) . '/config/database.php';

class Auth {
    private $db;
    
    public function __construct() {
        $this->db = getDB();
    }
    
    public function login($email, $password) {
        $user = $this->db->fetch(
            "SELECT * FROM users WHERE email = ? AND status = 'active'",
            [$email]
        );
        
        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['logged_in'] = true;
            
            // Transferir carrinho de sessão para usuário logado
            $this->transferSessionCart();
            
            return true;
        }
        
        return false;
    }
    
    public function register($data) {
        // Verificar se email já existe
        $existingUser = $this->db->fetch(
            "SELECT id FROM users WHERE email = ?",
            [$data['email']]
        );
        
        if ($existingUser) {
            return ['success' => false, 'message' => 'Email já cadastrado'];
        }
        
        // Hash da senha
        $data['password'] = password_hash($data['password'], PASSWORD_DEFAULT);
        
        try {
            $userId = $this->db->insert('users', $data);
            
            // Login automático após registro
            $_SESSION['user_id'] = $userId;
            $_SESSION['user_name'] = $data['name'];
            $_SESSION['user_email'] = $data['email'];
            $_SESSION['user_role'] = 'customer';
            $_SESSION['logged_in'] = true;
            
            $this->transferSessionCart();
            
            return ['success' => true, 'message' => 'Conta criada com sucesso'];
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Erro ao criar conta'];
        }
    }
    
    public function logout() {
        session_destroy();
        return true;
    }
    
    public function isLoggedIn() {
        return isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
    }
    
    public function getUser() {
        if (!$this->isLoggedIn()) {
            return null;
        }
        
        return [
            'id' => $_SESSION['user_id'],
            'name' => $_SESSION['user_name'],
            'email' => $_SESSION['user_email'],
            'role' => $_SESSION['user_role']
        ];
    }
    
    public function isAdmin() {
        return $this->isLoggedIn() && $_SESSION['user_role'] === 'admin';
    }
    
    public function requireLogin() {
        if (!$this->isLoggedIn()) {
            header('Location: /login.php');
            exit;
        }
    }
    
    public function requireAdmin() {
        if (!$this->isAdmin()) {
            header('Location: /');
            exit;
        }
    }
    
    private function transferSessionCart() {
        if (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) {
            return;
        }
        
        $sessionId = session_id();
        $userId = $_SESSION['user_id'];
        
        // Transferir itens do carrinho da sessão para o usuário
        foreach ($_SESSION['cart'] as $productId => $quantity) {
            // Verificar se já existe no carrinho do usuário
            $existing = $this->db->fetch(
                "SELECT quantity FROM cart WHERE user_id = ? AND product_id = ?",
                [$userId, $productId]
            );
            
            if ($existing) {
                // Atualizar quantidade
                $this->db->update(
                    'cart',
                    ['quantity' => $existing['quantity'] + $quantity],
                    'user_id = ? AND product_id = ?',
                    [$userId, $productId]
                );
            } else {
                // Inserir novo item
                $this->db->insert('cart', [
                    'user_id' => $userId,
                    'product_id' => $productId,
                    'quantity' => $quantity
                ]);
            }
        }
        
        // Limpar carrinho da sessão
        unset($_SESSION['cart']);
    }
    
    public function getSessionId() {
        return session_id();
    }
    
    public function updateProfile($userId, $data) {
        try {
            unset($data['password']); // Remover senha dos dados gerais
            $this->db->update('users', $data, 'id = ?', [$userId]);
            
            // Atualizar dados da sessão
            $_SESSION['user_name'] = $data['name'];
            $_SESSION['user_email'] = $data['email'];
            
            return ['success' => true, 'message' => 'Perfil atualizado com sucesso'];
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Erro ao atualizar perfil'];
        }
    }
    
    public function changePassword($userId, $currentPassword, $newPassword) {
        $user = $this->db->fetch("SELECT password FROM users WHERE id = ?", [$userId]);
        
        if (!password_verify($currentPassword, $user['password'])) {
            return ['success' => false, 'message' => 'Senha atual incorreta'];
        }
        
        try {
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            $this->db->update('users', ['password' => $hashedPassword], 'id = ?', [$userId]);
            
            return ['success' => true, 'message' => 'Senha alterada com sucesso'];
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Erro ao alterar senha'];
        }
    }
}

// Função global para obter instância de Auth
function getAuth() {
    static $auth = null;
    if ($auth === null) {
        $auth = new Auth();
    }
    return $auth;
}

// Funções auxiliares
function isLoggedIn() {
    return getAuth()->isLoggedIn();
}

function isAdmin() {
    return getAuth()->isAdmin();
}

function getUser() {
    return getAuth()->getUser();
}

function requireLogin() {
    return getAuth()->requireLogin();
}

function requireAdmin() {
    return getAuth()->requireAdmin();
}
?>