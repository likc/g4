<?php
// api/product.php
// API para buscar informações de produtos (usado na visualização rápida)

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../includes/auth.php';

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method !== 'GET') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Método não permitido']);
        exit;
    }
    
    $productId = intval($_GET['id'] ?? 0);
    
    if (!$productId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID do produto é obrigatório']);
        exit;
    }
    
    $db = getDB();
    
    // Buscar informações completas do produto
    $product = $db->fetch(
        "SELECT p.*, 
                c.name as category_name,
                (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as image
         FROM products p 
         LEFT JOIN categories c ON p.category_id = c.id 
         WHERE p.id = ? AND p.status = 'active'",
        [$productId]
    );
    
    if (!$product) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Produto não encontrado']);
        exit;
    }
    
    // Buscar todas as imagens do produto
    $images = $db->fetchAll(
        "SELECT image_url, is_primary FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, id ASC",
        [$productId]
    );
    
    // Buscar atributos/variações do produto (se houver)
    $attributes = $db->fetchAll(
        "SELECT name, value FROM product_attributes WHERE product_id = ? ORDER BY name",
        [$productId]
    );
    
    // Buscar produtos relacionados
    $relatedProducts = [];
    if ($product['category_id']) {
        $relatedProducts = $db->fetchAll(
            "SELECT p.id, p.name, p.price, p.sale_price,
                    (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as image
             FROM products p 
             WHERE p.category_id = ? AND p.id != ? AND p.status = 'active' 
             ORDER BY RAND() 
             LIMIT 4",
            [$product['category_id'], $productId]
        );
    }
    
    // Calcular desconto se houver
    $discount_percentage = 0;
    if ($product['sale_price'] && $product['sale_price'] < $product['price']) {
        $discount_percentage = round((($product['price'] - $product['sale_price']) / $product['price']) * 100);
    }
    
    // Determinar status do estoque
    $stock_status = 'in_stock';
    if ($product['manage_stock']) {
        if ($product['stock_quantity'] <= 0) {
            $stock_status = 'out_of_stock';
        } elseif ($product['stock_quantity'] <= 5) {
            $stock_status = 'low_stock';
        }
    }
    
    // Verificar se é produto novo (criado nos últimos 30 dias)
    $is_new = strtotime($product['created_at']) > strtotime('-30 days');
    
    // Montar resposta
    $response = [
        'success' => true,
        'data' => [
            'id' => $product['id'],
            'name' => $product['name'],
            'description' => $product['description'],
            'short_description' => $product['short_description'],
            'price' => floatval($product['price']),
            'sale_price' => $product['sale_price'] ? floatval($product['sale_price']) : null,
            'current_price' => floatval($product['sale_price'] ?: $product['price']),
            'discount_percentage' => $discount_percentage,
            'sku' => $product['sku'],
            'weight' => floatval($product['weight']),
            'dimensions' => $product['dimensions'],
            'category_id' => $product['category_id'],
            'category_name' => $product['category_name'],
            'manage_stock' => (bool)$product['manage_stock'],
            'stock_quantity' => intval($product['stock_quantity']),
            'stock_status' => $stock_status,
            'featured' => (bool)$product['featured'],
            'is_new' => $is_new,
            'status' => $product['status'],
            'image' => $product['image'],
            'images' => array_map(function($img) {
                return [
                    'url' => $img['image_url'],
                    'is_primary' => (bool)$img['is_primary']
                ];
            }, $images),
            'attributes' => array_reduce($attributes, function($carry, $attr) {
                $carry[$attr['name']] = $attr['value'];
                return $carry;
            }, []),
            'related_products' => array_map(function($p) {
                return [
                    'id' => $p['id'],
                    'name' => $p['name'],
                    'price' => floatval($p['price']),
                    'sale_price' => $p['sale_price'] ? floatval($p['sale_price']) : null,
                    'current_price' => floatval($p['sale_price'] ?: $p['price']),
                    'image' => $p['image']
                ];
            }, $relatedProducts),
            'created_at' => $product['created_at'],
            'updated_at' => $product['updated_at']
        ]
    ];
    
    // Cache headers para melhor performance
    header('Cache-Control: public, max-age=300'); // 5 minutos
    header('ETag: "' . md5(json_encode($response)) . '"');
    
    echo json_encode($response);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'message' => 'Erro interno do servidor',
        'error' => $e->getMessage() // Remover em produção
    ]);
}
?>