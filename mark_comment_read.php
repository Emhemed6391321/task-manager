<?php
// /api/mark_comment_read.php
require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['employee_id'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'طلب غير صالح.']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$commentId = $data['comment_id'] ?? null;

if (!$commentId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'معرف التعليق مفقود.']);
    exit;
}

try {
    global $pdo;
    $stmt = $pdo->prepare("UPDATE comments SET is_read = 1 WHERE comment_id = ?");
    $stmt->execute([$commentId]);
    
    echo json_encode(['success' => true]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'خطأ في قاعدة البيانات.']);
}
?>