<?php
// admin-orders.php
require_once 'conexao.php';

// Configurações iniciais
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Permitir CORS
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS, PUT, DELETE");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

function sendError($message, $code = 400) {
    http_response_code($code);
    die(json_encode(['success' => false, 'message' => $message]));
}

// Autenticação do admin
function authenticateAdmin() {
    $headers = getallheaders();
    $authHeader = $headers['Authorization'] ?? '';
    
    if (empty($authHeader) || !preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {
        sendError('Token de autenticação não fornecido', 401);
    }
    
    $token = $matches[1];
    $validToken = 'admin_raven_studio_token';
    
    if ($token !== $validToken) {
        sendError('Token de autenticação inválido', 403);
    }
    
    return true;
}

// Função para sanitizar inputs
function sanitizeInput($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

// Autenticar antes de qualquer operação
authenticateAdmin();

try {
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $response = [];
    
    if ($_SERVER['REQUEST_METHOD'] == 'GET') {
        // Consulta principal de pedidos
        $stmt = $conn->prepare("
            SELECT 
                o.id, 
                o.created_at as order_date,
                o.total_price, 
                o.payment_method, 
                o.status,
                o.delivery_address,
                o.frete,
                o.coupon_code,
                o.discount_amount,
                u.first_name, 
                u.last_name, 
                u.email,
                u.phone,
                (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) as item_count
            FROM orders o
            JOIN users u ON o.user_id = u.id
            ORDER BY o.created_at DESC
        ");
        $stmt->execute();
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Obter itens para cada pedido (removendo points_value que não existe)
        foreach ($orders as &$order) {
            $stmt = $conn->prepare("
                SELECT 
                    product_id, 
                    product_name, 
                    quantity, 
                    price
                    /* Removido points_value que não existe na tabela */
                FROM order_items
                WHERE order_id = ?
            ");
            $stmt->execute([$order['id']]);
            $order['items'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Decodificar endereço de entrega
            $order['delivery_address'] = !empty($order['delivery_address']) ? 
                json_decode($order['delivery_address'], true) : [];
        }
        
        $response = [
            'success' => true,
            'orders' => $orders
        ];
    } elseif ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            sendError('Dados JSON inválidos');
        }
        
        if (empty($input['action'])) {
            sendError('Parâmetro "action" não especificado');
        }
        
        switch ($input['action']) {
            case 'update_status':
                if (empty($input['orderId']) || empty($input['status'])) {
                    sendError('ID do pedido e status são obrigatórios');
                }
                
                $validStatuses = ['Pendente', 'Processando', 'Enviado', 'Entregue', 'Cancelado'];
                if (!in_array($input['status'], $validStatuses)) {
                    sendError('Status inválido');
                }
                
                $stmt = $conn->prepare("
                    UPDATE orders 
                    SET status = :status, updated_at = CURRENT_TIMESTAMP 
                    WHERE id = :id
                ");
                $stmt->bindParam(':status', $input['status']);
                $stmt->bindParam(':id', $input['orderId'], PDO::PARAM_INT);
                
                if (!$stmt->execute()) {
                    sendError('Erro ao atualizar status do pedido');
                }
                
                $response = [
                    'success' => true,
                    'message' => 'Status atualizado com sucesso'
                ];
                break;
                
            default:
                sendError('Ação inválida');
        }
    } else {
        sendError('Método não permitido', 405);
    }
    
    echo json_encode($response);

} catch (PDOException $e) {
    error_log("Erro PDO: " . $e->getMessage());
    sendError('Erro no banco de dados: ' . $e->getMessage());
} catch (Exception $e) {
    error_log("Erro geral: " . $e->getMessage());
    sendError($e->getMessage());
}

$conn = null;
?>