<?php
session_start();
header("Content-Type: application/json");
require_once 'conexao.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Não autenticado']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$pointsToDeduct = $input['pointsToDeduct'] ?? 0;

try {
    // Verifica saldo atual
    $stmt = $conn->prepare("SELECT loyalty_points FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $currentPoints = $stmt->fetchColumn();

    if ($currentPoints < $pointsToDeduct) {
        echo json_encode(['success' => false, 'message' => 'Pontos insuficientes']);
        exit;
    }

    // Atualiza os pontos
    $newPoints = $currentPoints - $pointsToDeduct;
    $stmt = $conn->prepare("UPDATE users SET loyalty_points = ? WHERE id = ?");
    $stmt->execute([$newPoints, $_SESSION['user_id']]);

    echo json_encode(['success' => true, 'newBalance' => $newPoints]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Erro no servidor']);
}
?>