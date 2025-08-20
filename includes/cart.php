<?php
// includes/cart.php
// Sistema de carrinho de compras para Gourmeria

require_once 'config/database.php';
require_once 'includes/auth.php';

class Cart {
    private $db;
    private $auth;
    
    public function __construct() {
        $this->db = getDB();
        $this->auth = getAuth();
    }
    
    public function addItem($productId, $quantity = 1) {
        // Verificar se produto existe e está ativo
        $product = $this->db->fetch(
            "SELECT * FROM products WHERE id = ? AND status = 'active'",
            [$productId]
        );
        
        if (!$product) {
            return ['success' => false, 'message' => 'Produto não encontrado'];
        }
        
        // Verificar estoque
        if ($product['manage_stock'] && $product['stock_quantity'] < $quantity) {
            return ['success' => false, 'message' => 'Quantidade indisponível em estoque'];
        }
        
        if ($this->auth->isLoggedIn()) {
            // Usuário logado - salvar no banco
            $userId = $this->auth->getUser()['id'];
            
            // Verificar se já existe no carrinho
            $existing = $this->db->fetch(
                "SELECT quantity FROM cart WHERE user_id = ? AND product_id = ?",
                [$userId, $productId]
            );
            
            if ($existing) {
                $newQuantity = $existing['quantity'] + $quantity;
                
                // Verificar estoque novamente
                if ($product['manage_stock'] && $product['stock_quantity'] < $newQuantity) {
                    return ['success' => false, 'message' => 'Quantidade total excede o estoque'];
                }
                
                $this->db->update(
                    'cart',
                    ['quantity' => $newQuantity],
                    'user_id = ? AND product_id = ?',
                    [$userId, $productId]
                );
            } else {
                $this->db->insert('cart', [
                    'user_id' => $userId,
                    'product_id' => $productId,
                    'quantity' => $quantity
                ]);
            }
        } else {
            // Usuário não logado - salvar na sessão
            if (!isset($_SESSION['cart'])) {
                $_SESSION['cart'] = [];
            }
            
            if (isset($_SESSION['cart'][$productId])) {
                $newQuantity = $_SESSION['cart'][$productId] + $quantity;
                
                // Verificar estoque
                if ($product['manage_stock'] && $product['stock_quantity'] < $newQuantity) {
                    return ['success' => false, 'message' => 'Quantidade total excede o estoque'];
                }
                
                $_SESSION['cart'][$productId] = $newQuantity;
            } else {
                $_SESSION['cart'][$productId] = $quantity;
            }
        }
        
        return ['success' => true, 'message' => 'Item adicionado ao carrinho'];
    }
    
    public function updateItem($productId, $quantity) {
        if ($quantity <= 0) {
            return $this->removeItem($productId);
        }
        
        // Verificar estoque
        $product = $this->db->fetch(
            "SELECT * FROM products WHERE id = ? AND status = 'active'",
            [$productId]
        );
        
        if ($product['manage_stock'] && $product['stock_quantity'] < $quantity) {
            return ['success' => false, 'message' => 'Quantidade indisponível em estoque'];
        }
        
        if ($this->auth->isLoggedIn()) {
            $userId = $this->auth->getUser()['id'];
            $this->db->update(
                'cart',
                ['quantity' => $quantity],
                'user_id = ? AND product_id = ?',
                [$userId, $productId]
            );
        } else {
            if (isset($_SESSION['cart'][$productId])) {
                $_SESSION['cart'][$productId] = $quantity;
            }
        }
        
        return ['success' => true, 'message' => 'Carrinho atualizado'];
    }
    
    public function removeItem($productId) {
        if ($this->auth->isLoggedIn()) {
            $userId = $this->auth->getUser()['id'];
            $this->db->delete('cart', 'user_id = ? AND product_id = ?', [$userId, $productId]);
        } else {
            if (isset($_SESSION['cart'][$productId])) {
                unset($_SESSION['cart'][$productId]);
            }
        }
        
        return ['success' => true, 'message' => 'Item removido do carrinho'];
    }
    
    public function getItems() {
        $items = [];
        
        if ($this->auth->isLoggedIn()) {
            $userId = $this->auth->getUser()['id'];
            $cartItems = $this->db->fetchAll(
                "SELECT c.*, p.name, p.price, p.sale_price, p.image_url, p.stock_quantity, p.manage_stock,
                        (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as image
                 FROM cart c 
                 JOIN products p ON c.product_id = p.id 
                 WHERE c.user_id = ? AND p.status = 'active'
                 ORDER BY c.created_at DESC",
                [$userId]
            );
            
            foreach ($cartItems as $item) {
                $items[] = [
                    'product_id' => $item['product_id'],
                    'name' => $item['name'],
                    'price' => $item['sale_price'] ?: $item['price'],
                    'original_price' => $item['price'],
                    'quantity' => $item['quantity'],
                    'image' => $item['image'],
                    'stock_quantity' => $item['stock_quantity'],
                    'manage_stock' => $item['manage_stock'],
                    'total' => ($item['sale_price'] ?: $item['price']) * $item['quantity']
                ];
            }
        } else {
            if (isset($_SESSION['cart']) && !empty($_SESSION['cart'])) {
                $productIds = array_keys($_SESSION['cart']);
                $placeholders = str_repeat('?,', count($productIds) - 1) . '?';
                
                $products = $this->db->fetchAll(
                    "SELECT p.*, 
                            (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as image
                     FROM products p 
                     WHERE p.id IN ($placeholders) AND p.status = 'active'",
                    $productIds
                );
                
                foreach ($products as $product) {
                    $quantity = $_SESSION['cart'][$product['id']];
                    $items[] = [
                        'product_id' => $product['id'],
                        'name' => $product['name'],
                        'price' => $product['sale_price'] ?: $product['price'],
                        'original_price' => $product['price'],
                        'quantity' => $quantity,
                        'image' => $product['image'],
                        'stock_quantity' => $product['stock_quantity'],
                        'manage_stock' => $product['manage_stock'],
                        'total' => ($product['sale_price'] ?: $product['price']) * $quantity
                    ];
                }
            }
        }
        
        return $items;
    }
    
    public function getCount() {
        $count = 0;
        
        if ($this->auth->isLoggedIn()) {
            $userId = $this->auth->getUser()['id'];
            $result = $this->db->fetch(
                "SELECT SUM(quantity) as total FROM cart WHERE user_id = ?",
                [$userId]
            );
            $count = $result['total'] ?: 0;
        } else {
            if (isset($_SESSION['cart'])) {
                $count = array_sum($_SESSION['cart']);
            }
        }
        
        return $count;
    }
    
    public function getTotal() {
        $items = $this->getItems();
        $total = 0;
        
        foreach ($items as $item) {
            $total += $item['total'];
        }
        
        return $total;
    }
    
    public function clear() {
        if ($this->auth->isLoggedIn()) {
            $userId = $this->auth->getUser()['id'];
            $this->db->delete('cart', 'user_id = ?', [$userId]);
        } else {
            unset($_SESSION['cart']);
        }
        
        return ['success' => true, 'message' => 'Carrinho limpo'];
    }
    
    public function applyCoupon($couponCode) {
        $coupon = $this->db->fetch(
            "SELECT * FROM coupons 
             WHERE code = ? AND status = 'active' 
             AND valid_from <= CURDATE() AND valid_until >= CURDATE()
             AND (usage_limit IS NULL OR used_count < usage_limit)",
            [$couponCode]
        );
        
        if (!$coupon) {
            return ['success' => false, 'message' => 'Cupom inválido ou expirado'];
        }
        
        $subtotal = $this->getTotal();
        
        if ($subtotal < $coupon['minimum_amount']) {
            return [
                'success' => false, 
                'message' => 'Valor mínimo de ¥' . number_format($coupon['minimum_amount'], 0) . ' não atingido'
            ];
        }
        
        $discount = 0;
        if ($coupon['type'] === 'percentage') {
            $discount = ($subtotal * $coupon['value']) / 100;
            if ($coupon['maximum_discount'] && $discount > $coupon['maximum_discount']) {
                $discount = $coupon['maximum_discount'];
            }
        } else {
            $discount = $coupon['value'];
        }
        
        $_SESSION['coupon'] = [
            'code' => $coupon['code'],
            'type' => $coupon['type'],
            'value' => $coupon['value'],
            'discount' => $discount
        ];
        
        return [
            'success' => true, 
            'message' => 'Cupom aplicado com sucesso',
            'discount' => $discount
        ];
    }
    
    public function removeCoupon() {
        unset($_SESSION['coupon']);
        return ['success' => true, 'message' => 'Cupom removido'];
    }
    
    public function getCouponDiscount() {
        return isset($_SESSION['coupon']) ? $_SESSION['coupon']['discount'] : 0;
    }
    
    public function getFinalTotal() {
        return $this->getTotal() - $this->getCouponDiscount();
    }
}

// Função global para obter instância do carrinho
function getCart() {
    static $cart = null;
    if ($cart === null) {
        $cart = new Cart();
    }
    return $cart;
}
?>