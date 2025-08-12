<?php
session_start();
header("Content-Type: application/json; charset=UTF-8");

// Configurações de CORS
$allowedOrigins = [
    "http://127.0.0.1:5500",
    "http://127.0.0.1:5501", 
    "http://127.0.0.1:5502",
    "http://localhost"
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (in_array($origin, $allowedOrigins)) {
    header("Access-Control-Allow-Origin: " . $origin);
}
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");
header("Access-Control-Allow-Credentials: true");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Funções auxiliares
function sendResponse($success, $message, $data = [], $code = 200) {
    http_response_code($code);
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);
    exit();
}

function sanitizeInput($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

// Conexão com o banco de dados
require_once 'conexao.php';

// Verifica se o usuário está logado
if (!isset($_SESSION['user_id'])) {
    sendResponse(false, 'Você precisa estar logado para finalizar o pedido', [], 401);
}

$userId = $_SESSION['user_id'];
$input = json_decode(file_get_contents('php://input'), true);

if (json_last_error() !== JSON_ERROR_NONE) {
    sendResponse(false, 'Dados JSON inválidos', [], 400);
}

try {
    // Valida os dados do pedido
    $requiredFields = [
        'payment_method', 'total_bruto', 'total_final',
        'customer', 'address', 'items'
    ];
    
    foreach ($requiredFields as $field) {
        if (!isset($input[$field])) {
            sendResponse(false, "Campo obrigatório faltando: $field", [], 400);
        }
    }

    // Inicia transação
    $conn->beginTransaction();

    // Insere o pedido principal
    $stmt = $conn->prepare("
        INSERT INTO pedidos (
            user_id, status, total_bruto, desconto_cupom, total_final, 
            cupom_codigo, payment_method, customer_name, customer_email, 
            customer_phone, customer_cpf, address_cep, address_street, 
            address_number, address_complement, address_neighborhood, 
            address_city, address_state
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
        )
    ");
    
    $cupomCodigo = $input['coupon'] ?? null;
    $desconto = $input['total_bruto'] - $input['total_final'];
    
    $stmt->execute([
        $userId,
        'pendente', // status
        $input['total_bruto'] * 100, // convertendo para centavos
        $desconto * 100, // convertendo para centavos
        $input['total_final'] * 100, // convertendo para centavos
        $cupomCodigo,
        $input['payment_method'],
        sanitizeInput($input['customer']['name']),
        sanitizeInput($input['customer']['email']),
        sanitizeInput($input['customer']['phone']),
        sanitizeInput($input['customer']['cpf']),
        sanitizeInput($input['address']['cep']),
        sanitizeInput($input['address']['street']),
        sanitizeInput($input['address']['number']),
        sanitizeInput($input['address']['complement'] ?? ''),
        sanitizeInput($input['address']['neighborhood']),
        sanitizeInput($input['address']['city']),
        sanitizeInput($input['address']['state'])
    ]);
    
    $orderId = $conn->lastInsertId();

    // Insere os itens do pedido
    $stmtItems = $conn->prepare("
        INSERT INTO pedido_itens (
            pedido_id, product_id, product_name, quantity, unit_price, total_price
        ) VALUES (?, ?, ?, ?, ?, ?)
    ");
    
    foreach ($input['items'] as $item) {
        $stmtItems->execute([
            $orderId,
            $item['id'],
            $item['name'],
            $item['quantity'],
            $item['price'] * 100, // convertendo para centavos
            ($item['price'] * $item['quantity']) * 100 // convertendo para centavos
        ]);
    }

    // Se o pagamento foi com pontos, deduz os pontos do usuário
    if ($input['payment_method'] === 'points') {
        $pointsUsed = $input['total_final'] * 100; // convertendo para centavos
        
        $stmtUser = $conn->prepare("
            UPDATE users SET loyalty_points = loyalty_points - ? 
            WHERE id = ? AND loyalty_points >= ?
        ");
        
        $stmtUser->execute([$pointsUsed, $userId, $pointsUsed]);
        
        if ($stmtUser->rowCount() === 0) {
            throw new Exception("Pontos insuficientes para completar a compra");
        }
    }

    // Limpa o carrinho
    $stmtClearCart = $conn->prepare("DELETE FROM cart_items WHERE user_id = ?");
    $stmtClearCart->execute([$userId]);

    // Confirma a transação
    $conn->commit();

    // Resposta de sucesso
    sendResponse(true, 'Pedido realizado com sucesso!', [
        'order_id' => $orderId,
        'payment_method' => $input['payment_method']
    ]);

} catch (Exception $e) {
    $conn->rollBack();
    sendResponse(false, $e->getMessage(), [], 400);
}