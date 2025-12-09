<?php
require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

if (!isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'ليس لديك صلاحية للوصول.']);
    exit;
}

try {
    // بناء الاستعلام لجلب المرفقات مع تفاصيل المهمة والموظف الذي قام بالرفع
    $sql = "SELECT 
                t.attachment_path,
                t.task_id,
                t.task_uid,
                t.title AS task_title,
                e.full_name AS uploader_name,
                t.created_at
            FROM tasks t
            JOIN Employees e ON t.created_by = e.employee_id
            WHERE t.attachment_path IS NOT NULL AND t.attachment_path != ''
            ORDER BY t.created_at DESC";

    $stmt = $pdo->query($sql);
    $attachments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'data' => $attachments]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'خطأ في الخادم: ' . $e->getMessage()]);
}