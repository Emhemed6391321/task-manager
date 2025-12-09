<?php
// الخطوة 1: بدء تشغيل التطبيق (يضمن بدء الجلسة وتضمين كل شيء)
require_once __DIR__ . '/../bootstrap.php';

// الخطوة 2: تعيين هيدر الاستجابة ليكون JSON
header('Content-Type: application/json; charset=utf-8');

// الخطوة 3: قراءة البيانات المرسلة
$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['step_id']) || !is_numeric($input['step_id'])) {
    http_response_code(400); // Bad Request
    echo json_encode(['success' => false, 'message' => 'معرف الخطوة مفقود أو غير صالح.']);
    exit;
}
$stepId = (int)$input['step_id'];

try {
    $pdo = getDbConnection();

    // 1. جلب الخطوة والمهمة للتحقق من الصلاحيات
    $stmt = $pdo->prepare(
        "SELECT ts.step_id, ts.is_completed, t.task_id 
         FROM task_steps ts
         JOIN tasks t ON ts.task_id = t.task_id
         WHERE ts.step_id = ?"
    );
    $stmt->execute([$stepId]);
    $stepData = $stmt->fetch();

    if (!$stepData) {
        http_response_code(404); // Not Found
        echo json_encode(['success' => false, 'message' => 'الخطوة غير موجودة.']);
        exit;
    }

    $taskId = $stepData['task_id'];

    // 2. التحقق من الصلاحية (أي موظف معين للمهمة أو مشرف)
    $assigneesStmt = $pdo->prepare("SELECT employee_id FROM task_assignments WHERE task_id = ?");
    $assigneesStmt->execute([$taskId]);
    $assignedEmployeeIds = $assigneesStmt->fetchAll(PDO::FETCH_COLUMN);
    if (!isAdmin() && !in_array($CURRENT_USER_ID, $assignedEmployeeIds)) {
        http_response_code(403); // Forbidden
        echo json_encode(['success' => false, 'message' => 'ليس لديك صلاحية لتغيير حالة هذه الخطوة.']);
        exit;
    }
    
    // =================== التعديل الرئيسي هنا ===================
    // 3. تحديد الحالة الجديدة وتحويلها إلى عدد صحيح
    $newStatusBoolean = !$stepData['is_completed']; // هذه ستكون true أو false
    $newStatusInt = (int)$newStatusBoolean;         // هذه ستكون 1 أو 0

    $completedBy = $newStatusBoolean ? $CURRENT_USER_ID : null;
    $completedAt = $newStatusBoolean ? date('Y-m-d H:i:s') : null;
    
    // 4. تحديث قاعدة البيانات بالقيمة العددية الصحيحة
    $updateStmt = $pdo->prepare(
        "UPDATE task_steps SET is_completed = ?, completed_by = ?, completed_at = ? WHERE step_id = ?"
    );
    $updateStmt->execute([$newStatusInt, $completedBy, $completedAt, $stepId]);
    // =========================================================

    // 5. إرسال استجابة نجاح بصيغة JSON (نرسل القيمة المنطقية مرة أخرى لـ JS)
    echo json_encode([
        'success' => true,
        'message' => 'تم تحديث حالة الخطوة بنجاح.',
        'new_status' => $newStatusBoolean 
    ]);

} catch (PDOException $e) {
    http_response_code(500); // Internal Server Error
    echo json_encode(['success' => false, 'message' => 'خطأ في الخادم: ' . $e->getMessage()]);
}