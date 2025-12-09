<?php
// /api/overdue_tasks_list.php
require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['employee_id'])) {
    http_response_code(403);
    echo json_encode(['data' => [], 'message' => 'غير مصرح لك بالوصول.']);
    exit;
}
$currentUserId = $_SESSION['employee_id'];
$is_admin = function_exists('isAdmin') && isAdmin();

try {
    global $pdo;
    
    $sql = "
        SELECT
            t.task_id, t.task_uid, t.title, t.due_date,
            DATEDIFF(CURDATE(), t.due_date) AS days_overdue,
            e.employee_id as assignee_id, e.full_name as assignee_name,
            (SELECT COUNT(*) FROM task_warnings tw WHERE tw.task_id = t.task_id) as warnings_sent
        FROM tasks t
        JOIN task_assignments ta ON t.task_id = ta.task_id AND ta.assignment_type = 'main_assignee'
        JOIN Employees e ON ta.employee_id = e.employee_id
        WHERE
            t.due_date < CURDATE()
            AND t.status NOT IN ('منجزة', 'مغلقة', 'ملغاة')
    ";

    $params = [];
    // إذا لم يكن المستخدم مشرفًا، قم بفلترة المهام الخاصة به فقط
    if (!$is_admin) {
        $sql .= " AND ta.employee_id = :employee_id";
        $params[':employee_id'] = $currentUserId;
    }

    $sql .= " ORDER BY days_overdue DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['data' => $tasks]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['data' => [], 'message' => 'خطأ في قاعدة البيانات.', 'debug' => $e->getMessage()]);
}
?>