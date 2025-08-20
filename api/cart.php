<?php
// api/cart.php
// API para gerenciar carrinho de compras

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../includes/auth.php';
require_once '../includes/cart.php';

$cart = getCart();
$method = $_SERVER['REQUEST_METHOD'];

try {
    switch ($method) {
        case 'GET':
            handleGet();
            break;
        case 'POST':
            handlePost();
            break;
        case 'PUT':
            handlePut();
            break;
        case 'DELETE':
            handleDelete();
            break;
        default:
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Método não permitido']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro interno do servidor']);
}

function handleGet() {
    global $cart;
    
    $action = $_GET['action'] ?? 'items';
    
    switch ($action) {
        case 'items':
            $items = $cart->getItems();
            echo json_encode([
                'success' => true,
                'items' => $items,
                'count' => $cart->getCount(),
                'subtotal' => $cart->getTotal(),
                'discount' => $cart->getCouponDiscount(),
                'total' => $cart->getFinalTotal()
            ]);
            break;
            
        case 'count':
            echo json_encode([
                'success' => true,
                'count' => $cart->getCount()
            ]);
            break;
            
        case 'total':
            echo json_encode([
                'success' => true,
                'subtotal' => $cart->getTotal(),
                'discount' => $cart->getCouponDiscount(),
                'total' => $cart->getFinalTotal()
            ]);
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Ação inválida']);
    }
}

function handlePost() {
    global $cart;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Dados inválidos']);
        return;
    }
    
    $action = $input['action'] ?? '';
    
    switch ($action) {
        case 'add':
            $productId = $input['product_id'] ?? null;
            $quantity = $input['quantity'] ?? 1;
            
            if (!$productId || $quantity < 1) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Produto ou quantidade inválida']);
                return;
            }
            
            $result = $cart->addItem($productId, $quantity);
            echo json_encode($result);
            break;
            
        case 'apply_coupon':
            $couponCode = $input['coupon_code'] ?? '';
            
            if (!$couponCode) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Código do cupom é obrigatório']);
                return;
            }
            
            $result = $cart->applyCoupon($couponCode);
            if ($result['success']) {
                $result['new_total'] = $cart->getFinalTotal();
            }
            echo json_encode($result);
            break;
            
        case 'remove_coupon':
            $result = $cart->removeCoupon();
            if ($result['success']) {
                $result['new_total'] = $cart->getFinalTotal();
            }
            echo json_encode($result);
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Ação inválida']);
    }
}

function handlePut() {
    global $cart;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Dados inválidos']);
        return;
    }
    
    $productId = $input['product_id'] ?? null;
    $quantity = $input['quantity'] ?? null;
    
    if (!$productId || $quantity === null) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Produto ou quantidade inválida']);
        return;
    }
    
    $result = $cart->updateItem($productId, $quantity);
    if ($result['success']) {
        $result['new_total'] = $cart->getFinalTotal();
        $result['new_count'] = $cart->getCount();
    }
    echo json_encode($result);
}

function handleDelete() {
    global $cart;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Dados inválidos']);
        return;
    }
    
    $action = $input['action'] ?? '';
    
    switch ($action) {
        case 'remove_item':
            $productId = $input['product_id'] ?? null;
            
            if (!$productId) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'ID do produto é obrigatório']);
                return;
            }
            
            $result = $cart->removeItem($productId);
            if ($result['success']) {
                $result['new_total'] = $cart->getFinalTotal();
                $result['new_count'] = $cart->getCount();
            }
            echo json_encode($result);
            break;
            
        case 'clear':
            $result = $cart->clear();
            echo json_encode($result);
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Ação inválida']);
    }
}
?>