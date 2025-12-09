<?php
require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_GET['branch_id']) || !is_numeric($_GET['branch_id'])) {
    echo json_encode(['success' => false, 'message' => 'Branch ID is missing or invalid.']);
    exit;
}

$branchId = (int)$_GET['branch_id'];
$employees = [];

try {
    // نفترض أن لديك دالة can_assign_to() معرفة
    $current_user_role_id = $_SESSION['role_id'] ?? null;
    
    $stmt = $pdo->prepare("SELECT employee_id, full_name, role_id FROM Employees WHERE branch_id = :branch_id AND is_active = 1 ORDER BY full_name ASC");
    $stmt->execute([':branch_id' => $branchId]);
    $allEmployees = $stmt->fetchAll();

    foreach ($allEmployees as $employee) {
        if (can_assign_to($employee['role_id'], $current_user_role_id)) {
            $employees[] = ['employee_id' => $employee['employee_id'], 'full_name' => $employee['full_name']];
        }
    }

    echo json_encode(['success' => true, 'data' => $employees]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error.', 'debug' => $e->getMessage()]);
}
?>