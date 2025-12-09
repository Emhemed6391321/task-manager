<?php
require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

if (!isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'ليس لديك صلاحية للوصول.']);
    exit;
}

try {
    // بناء الاستعلام الأساسي
    $sql = "SELECT 
                t.task_uid, t.title, t.status, t.priority, t.due_date,
                b.branch_name,
                creator.full_name as creator_name,
                assignee.full_name as assignee_name
            FROM tasks t
            LEFT JOIN Branches AS b ON t.branch_id = b.branch_id
            LEFT JOIN Employees AS creator ON t.created_by = creator.employee_id
            LEFT JOIN task_assignments AS ta ON t.task_id = ta.task_id AND ta.assignment_type = 'main_assignee'
            LEFT JOIN Employees AS assignee ON ta.employee_id = assignee.employee_id
            ";
            
    $params = [];
    $whereClauses = [];

    // تطبيق الفلاتر بناءً على البيانات المرسلة من النموذج
    if (!empty($_GET['branch_id'])) {
        $whereClauses[] = "t.branch_id = :branch_id";
        $params[':branch_id'] = $_GET['branch_id'];
    }
    if (!empty($_GET['employee_id'])) {
        // البحث في الموظف الرئيسي والمعنيين
        $sql .= " JOIN task_assignments AS ta_filter ON t.task_id = ta_filter.task_id ";
        $whereClauses[] = "ta_filter.employee_id = :employee_id";
        $params[':employee_id'] = $_GET['employee_id'];
    }
    if (!empty($_GET['status'])) {
        $whereClauses[] = "t.status = :status";
        $params[':status'] = $_GET['status'];
    }
    if (!empty($_GET['start_date'])) {
        $whereClauses[] = "t.created_at >= :start_date";
        $params[':start_date'] = $_GET['start_date'];
    }
    if (!empty($_GET['end_date'])) {
        $whereClauses[] = "t.created_at <= :end_date";
        $params[':end_date'] = $_GET['end_date'] . ' 23:59:59';
    }

    if (!empty($whereClauses)) {
        $sql .= " WHERE " . implode(" AND ", $whereClauses);
    }
    
    $sql .= " ORDER BY t.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $reportData = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'data' => $reportData]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'خطأ في الخادم: ' . $e->getMessage()]);
}