<?php
// /api/send_warning.php
require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !function_exists('isAdmin') || !isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'طلب غير صالح أو غير مصرح به.']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$taskId = $data['task_id'] ?? null;
$employeeId = $data['employee_id'] ?? null;
$senderId = $_SESSION['employee_id'];

if (!$taskId || !$employeeId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'بيانات ناقصة.']);
    exit;
}

try {
    global $pdo;
    $pdo->beginTransaction();

    // 1. تسجيل الإنذار في قاعدة البيانات
    $stmt = $pdo->prepare("INSERT INTO task_warnings (task_id, employee_id, sent_by_id) VALUES (?, ?, ?)");
    $stmt->execute([$taskId, $employeeId, $senderId]);

    // 2. إرسال إشعار Pusher
    $taskStmt = $pdo->prepare("SELECT title FROM tasks WHERE task_id = ?");
    $taskStmt->execute([$taskId]);
    $taskTitle = $taskStmt->fetchColumn();

    $pusher = new Pusher\Pusher(PUSHER_APP_KEY, PUSHER_APP_SECRET, PUSHER_APP_ID, ['cluster' => PUSHER_APP_CLUSTER, 'useTLS' => true]);
    $notificationData = [
        'title' => 'إنذار بتأخير مهمة',
        'message' => 'لديك تأخير في إنجاز المهمة: "' . htmlspecialchars($taskTitle) . '". يرجى المتابعة.',
        'url' => 'task_details.php?uid=' . ($pdo->query("SELECT task_uid FROM tasks WHERE task_id = $taskId")->fetchColumn()) // Note: simple query for UID
    ];
    $pusher->trigger('private-user-' . $employeeId, 'task-warning', $notificationData);

    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'تم إرسال الإنذار بنجاح.']);

} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'حدث خطأ أثناء إرسال الإنذار.', 'debug' => $e->getMessage()]);
}
?>