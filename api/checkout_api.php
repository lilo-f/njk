<?php
require_once 'auth.php'; // Reutiliza a configuração existente

// Verifica se o usuário está logado
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    die(json_encode(['success' => false, 'message' => 'Você precisa estar logado para finalizar compras']));
}

header("Content-Type: application/json");

// Conexão com o banco de dados (já existe em auth.php)
// $conn já está disponível

// Endpoint para finalizar pedido
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    try {
        $conn->beginTransaction();
        
        // 1. Validar dados do pedido
        $requiredFields = ['items', 'shipping', 'payment_method', 'address'];
        foreach ($requiredFields as $field) {
            if (empty($input[$field])) {
                throw new Exception("O campo {$field} é obrigatório");
            }
        }
        
        $userId = $_SESSION['user_id'];
        $total = 0;
        $pointsEarned = 0;
        
        // 2. Calcular total e validar estoque
        foreach ($input['items'] as $item) {
            $stmt = $conn->prepare("SELECT price, stock FROM products WHERE id = ?");
            $stmt->execute([$item['product_id']]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$product) {
                throw new Exception("Produto ID {$item['product_id']} não encontrado");
            }
            
            if ($product['stock'] < $item['quantity']) {
                throw new Exception("Estoque insuficiente para o produto ID {$item['product_id']}");
            }
            
            $total += $product['price'] * $item['quantity'];
            $pointsEarned += floor($product['price'] * $item['quantity']); // 1 ponto por R$1 gasto
        }
        
        // 3. Adicionar custo de frete
        $total += $input['shipping']['cost'];
        
        // 4. Aplicar cupom de desconto se existir
        $discount = 0;
        if (!empty($input['coupon_code'])) {
            $stmt = $conn->prepare("SELECT discount_percent FROM coupons WHERE code = ? AND valid_until > NOW()");
            $stmt->execute([$input['coupon_code']]);
            $coupon = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($coupon) {
                $discount = $total * ($coupon['discount_percent'] / 100);
                $total -= $discount;
                
                // Registrar uso do cupom
                $stmt = $conn->prepare("INSERT INTO used_coupons (user_id, coupon_code) VALUES (?, ?)");
                $stmt->execute([$userId, $input['coupon_code']]]);
            }
        }
        
        // 5. Verificar pagamento com pontos (se aplicável)
        $pointsUsed = 0;
        if ($input['payment_method'] === 'points') {
            $stmt = $conn->prepare("SELECT loyalty_points FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $pointsRequired = $total * 100; // 100 pontos por R$1
            if ($user['loyalty_points'] < $pointsRequired) {
                throw new Exception("Pontos insuficientes para esta compra");
            }
            
            $pointsUsed = $pointsRequired;
            $total = 0; // Compra totalmente paga com pontos
        }
        
        // 6. Criar o pedido
        $stmt = $conn->prepare("
            INSERT INTO orders 
            (user_id, total, shipping_cost, payment_method, status, address, points_used, points_earned) 
            VALUES (?, ?, ?, ?, 'pending', ?, ?, ?)
        ");
        
        $addressJson = json_encode($input['address']);
        $stmt->execute([
            $userId,
            $total,
            $input['shipping']['cost'],
            $input['payment_method'],
            $addressJson,
            $pointsUsed,
            $pointsEarned
        ]);
        
        $orderId = $conn->lastInsertId();
        
        // 7. Adicionar itens do pedido
        foreach ($input['items'] as $item) {
            $stmt = $conn->prepare("
                INSERT INTO order_items 
                (order_id, product_id, quantity, unit_price) 
                VALUES (?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $orderId,
                $item['product_id'],
                $item['quantity'],
                $item['price']
            ]);
            
            // Atualizar estoque
            $stmt = $conn->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
            $stmt->execute([$item['quantity'], $item['product_id']]);
        }
        
        // 8. Atualizar pontos do usuário (se usado ou ganho)
        if ($pointsUsed > 0 || $pointsEarned > 0) {
            $stmt = $conn->prepare("
                UPDATE users 
                SET loyalty_points = loyalty_points - ? + ? 
                WHERE id = ?
            ");
            $stmt->execute([$pointsUsed, $pointsEarned, $userId]);
        }
        
        // 9. Limpar carrinho
        $stmt = $conn->prepare("DELETE FROM cart_items WHERE user_id = ?");
        $stmt->execute([$userId]);
        
        $conn->commit();
        
        // Resposta de sucesso
        echo json_encode([
            'success' => true,
            'order_id' => $orderId,
            'total' => $total,
            'points_earned' => $pointsEarned,
            'points_used' => $pointsUsed,
            'payment_method' => $input['payment_method']
        ]);
        
    } catch (Exception $e) {
        $conn->rollBack();
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

// Endpoint para obter opções de frete
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_shipping_options') {
    try {
        $cep = $_GET['cep'] ?? '';
        
        // Simulação de cálculo de frete (substituir por integração real com API de fretes)
        $options = [
            [
                'id' => 'standard',
                'name' => 'Entrega Padrão',
                'cost' => 15.00,
                'estimate' => '5-7 dias úteis'
            ],
            [
                'id' => 'express',
                'name' => 'Entrega Expressa',
                'cost' => 25.00,
                'estimate' => '2-3 dias úteis'
            ]
        ];
        
        echo json_encode(['success' => true, 'options' => $options]);
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}