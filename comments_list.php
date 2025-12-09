<?php
require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['employee_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'User not authenticated.']);
    exit;
}

$currentUserId = $_SESSION['employee_id'];
$filter = $_GET['filter'] ?? 'all';
$markAsRead = isset($_GET['mark_as_read']) && $_GET['mark_as_read'] === 'true';

try {
    global $pdo;

    // ======== [ هذا هو الجزء الذي تم إصلاحه ] ========
    // الخطوة 1: جلب ID كل المهام التي يتابعها المستخدم
    // نستخدم علامات مؤقتة فريدة لكل شرط
    $tasksStmt = $pdo->prepare("
        SELECT DISTINCT t.task_id FROM tasks t
        LEFT JOIN task_assignments ta ON t.task_id = ta.task_id
        WHERE ta.employee_id = :userId1 OR t.created_by = :userId2
    ");
    // نمرر القيمة مرتين مع مفاتيح مختلفة
    $tasksStmt->execute([':userId1' => $currentUserId, ':userId2' => $currentUserId]);
    $taskIds = $tasksStmt->fetchAll(PDO::FETCH_COLUMN);
    // ===============================================

    if (empty($taskIds)) {
        echo json_encode(['success' => true, 'data' => []]);
        exit;
    }

    $inPlaceholders = implode(',', array_fill(0, count($taskIds), '?'));
    
    // الخطوة 2: تحديث التعليقات إلى "مقروءة"
    if ($markAsRead && $filter === 'all') {
        $updateSql = "UPDATE comments SET is_read = 1 WHERE is_read = 0 AND task_id IN ($inPlaceholders) AND employee_id != ?";
        $updateParams = $taskIds;
        $updateParams[] = $currentUserId;
        
        $updateStmt = $pdo->prepare($updateSql);
        $updateStmt->execute($updateParams);
    }
    
    // الخطوة 3: جلب التعليقات للعرض
    $sql = "SELECT 
                c.comment_id, c.content, c.created_at, c.is_read,
                e.full_name, e.profile_picture_path as avatar,
                t.task_uid, t.title AS task_title
            FROM comments c
            JOIN Employees e ON c.employee_id = e.employee_id
            JOIN tasks t ON c.task_id = t.task_id
            WHERE c.task_id IN ($inPlaceholders) 
              AND c.employee_id != ? ";

    $fetchParams = $taskIds;
    $fetchParams[] = $currentUserId;

    if ($filter === 'unread') {
        $sql .= " AND c.is_read = 0 ";
    }
    
    $sql .= " ORDER BY c.created_at DESC LIMIT 50";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($fetchParams);
    $comments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'data' => $comments]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error.', 'debug' => $e->getMessage()]);
}
?>