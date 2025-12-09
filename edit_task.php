<?php
// الخطوة 1: بدء تشغيل التطبيق
require_once 'bootstrap.php';

// الخطوة 2: التحقق من معرّف المهمة الفريد (uid) والصلاحيات
if (!isset($_GET['uid']) || empty(trim($_GET['uid']))) { 
    die('خطأ: معرّف المهمة (uid) غير صالح.'); 
}
$taskUid = trim($_GET['uid']);
$message = '';

// التحقق من صلاحية الوصول (فقط من يمكنه إنشاء المهام يمكنه التعديل)
if (!function_exists('can_create_tasks') || !can_create_tasks()) {
    die('ليس لديك الصلاحية لتعديل هذه المهمة.');
}

// جلب ID المهمة من UID أولاً
$stmt = $pdo->prepare("SELECT task_id FROM tasks WHERE task_uid = ?");
$stmt->execute([$taskUid]);
$taskId = $stmt->fetchColumn();
if (!$taskId) {
    die('المهمة المطلوبة غير موجودة.');
}

// الخطوة 3: معالجة الإجراءات المرسلة عبر POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ---- أ) معالجة تحديث البيانات الأساسية ----
    if (isset($_POST['update_task'])) {
        try {
            // معالجة رفع مرفق جديد
            $attachmentPath = $_POST['current_attachment'];
            if (isset($_FILES['task_attachment']) && $_FILES['task_attachment']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['task_attachment'];
                $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
                $maxSize = 10 * 1024 * 1024;
                if (in_array($file['type'], $allowedTypes) && $file['size'] <= $maxSize) {
                    if (!empty($attachmentPath) && file_exists($attachmentPath)) { @unlink($attachmentPath); }
                    $fileName = uniqid('task_') . '_' . basename(preg_replace('/[^A-Za-z0-9.\-_]/', '', $file['name']));
                    $uploadDir = 'uploads/tasks/'; if (!is_dir($uploadDir)) { mkdir($uploadDir, 0755, true); }
                    $uploadFile = $uploadDir . $fileName;
                    if (move_uploaded_file($file['tmp_name'], $uploadFile)) { $attachmentPath = $uploadFile; } 
                    else { throw new Exception("فشل نقل الملف المرفوع."); }
                } else { throw new Exception("نوع الملف غير مسموح به أو حجمه كبير جدًا."); }
            }

            $pdo->beginTransaction();
            
            $sql = "UPDATE tasks SET title = :title, reference_number = :ref_num, description = :descr, attachment_path = :attach_path, priority = :priority, due_date = :due_date, branch_id = :branch_id WHERE task_id = :task_id";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':title' => $_POST['title'], 
                ':ref_num' => $_POST['reference_number'], 
                ':descr' => $_POST['description'], 
                ':attach_path' => $attachmentPath, 
                ':priority' => $_POST['priority'], 
                ':due_date' => empty($_POST['due_date']) ? null : $_POST['due_date'], 
                ':branch_id' => $_POST['branch_id'], 
                ':task_id' => $taskId
            ]);

            // تحديث الموظفين - حذف الكل ثم إعادة الإضافة
            $pdo->prepare("DELETE FROM task_assignments WHERE task_id = ?")->execute([$taskId]);
            if (!empty($_POST['main_assignee_id'])) {
                $pdo->prepare("INSERT INTO task_assignments (task_id, employee_id, assignment_type) VALUES (?, ?, 'main_assignee')")->execute([$taskId, $_POST['main_assignee_id']]);
            }
            if (isset($_POST['concerned_employees']) && is_array($_POST['concerned_employees'])) {
                $concernedStmt = $pdo->prepare("INSERT INTO task_assignments (task_id, employee_id, assignment_type) VALUES (?, ?, 'concerned')");
                foreach ($_POST['concerned_employees'] as $empId) {
                    if ($empId != ($_POST['main_assignee_id'] ?? null)) { 
                        $concernedStmt->execute([$taskId, $empId]); 
                    }
                }
            }

            // تحديث المهام المرتبطة
            $pdo->prepare("DELETE FROM task_relations WHERE source_task_id = ?")->execute([$taskId]);
            if (!empty($_POST['related_task_id'])) {
                $pdo->prepare("INSERT INTO task_relations (source_task_id, related_task_id) VALUES (?, ?)")->execute([$taskId, $_POST['related_task_id']]);
            }

            $pdo->commit();
            $message = '<div class="alert alert-success">تم تحديث بيانات المهمة بنجاح.</div>';
        } catch (Exception $e) {
            $pdo->rollBack();
            $message = '<div class="alert alert-danger">فشل تحديث البيانات: ' . $e->getMessage() . '</div>';
        }
    }
    // ---- ب) معالجة إضافة وحذف الخطوات ----
    if (isset($_POST['add_step']) && !empty(trim($_POST['step_title']))) {
        $pdo->prepare("INSERT INTO task_steps (task_id, title) VALUES (?, ?)")->execute([$taskId, $_POST['step_title']]);
        header("Location: edit_task.php?uid=".$taskUid); exit();
    }
    if (isset($_POST['delete_step']) && !empty($_POST['step_id'])) {
        $pdo->prepare("DELETE FROM task_steps WHERE step_id = ? AND task_id = ?")->execute([$_POST['step_id'], $taskId]);
        header("Location: edit_task.php?uid=".$taskUid); exit();
    }
}

// الخطوة 4: جلب أحدث البيانات لعرضها في النموذج
try {
    $taskStmt = $pdo->prepare("SELECT t.*, ta.employee_id AS assignee_id FROM tasks t LEFT JOIN task_assignments ta ON t.task_id = ta.task_id AND ta.assignment_type = 'main_assignee' WHERE t.task_id = ?");
    $taskStmt->execute([$taskId]);
    $task = $taskStmt->fetch();

    $steps = $pdo->prepare("SELECT * FROM task_steps WHERE task_id = ? ORDER BY step_id ASC"); $steps->execute([$taskId]); $steps = $steps->fetchAll();
    $branches = $pdo->query("SELECT branch_id, branch_name FROM Branches WHERE branch_status = 'نشط'")->fetchAll();
    $employeesInBranch = $pdo->prepare("SELECT employee_id, full_name FROM Employees WHERE branch_id = ? AND is_active = 1 ORDER BY full_name ASC"); $employeesInBranch->execute([$task['branch_id']]); $employees = $employeesInBranch->fetchAll();
    $allTasks = $pdo->query("SELECT task_id, task_uid, title FROM tasks WHERE task_id != $taskId ORDER BY created_at DESC LIMIT 200")->fetchAll();
    $concernedResult = $pdo->prepare("SELECT employee_id FROM task_assignments WHERE task_id = ? AND assignment_type = 'concerned'"); $concernedResult->execute([$taskId]); $concernedIds = $concernedResult->fetchAll(PDO::FETCH_COLUMN);
    $relatedResult = $pdo->prepare("SELECT related_task_id FROM task_relations WHERE source_task_id = ?"); $relatedResult->execute([$taskId]); $relatedTaskId = $relatedResult->fetchColumn();
} catch (PDOException $e) { die("خطأ فادح: لا يمكن جلب بيانات الصفحة. " . $e->getMessage()); }
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <?php include_once 'templates/head.php'; ?>
    <title>تعديل المهمة</title>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
</head>
<body>
    <?php include_once 'templates/header.php'; ?>
    <main class="container mt-4 mb-5">
        <div class="d-flex justify-content-between align-items-center">
            <h3><i class="fas fa-edit"></i> تعديل المهمة: <?= htmlspecialchars($task['task_uid'] ?? $task['title']) ?></h3>
            <a href="task_details.php?uid=<?= $taskUid ?>" class="btn btn-secondary">العودة للتفاصيل</a>
        </div>
        <hr>
        <?php if ($message) echo $message; ?>
        <div class="row g-4">
            <div class="col-md-7">
                <div class="card shadow-sm">
                    <div class="card-header">البيانات الأساسية</div>
                    <div class="card-body">
                        <form id="editTaskForm" method="POST" action="edit_task.php?uid=<?= $taskUid ?>" enctype="multipart/form-data">
                            <input type="hidden" name="current_attachment" value="<?= htmlspecialchars($task['attachment_path'] ?? '') ?>">
                            <div class="row">
                                <div class="col-md-8 mb-3"><label for="title" class="form-label fw-bold">العنوان</label><input type="text" class="form-control" id="title" name="title" value="<?= htmlspecialchars($task['title']) ?>" required></div>
                                <div class="col-md-4 mb-3"><label for="reference_number" class="form-label">رقم إشاري</label><input type="text" class="form-control" id="reference_number" name="reference_number" value="<?= htmlspecialchars($task['reference_number'] ?? '') ?>"></div>
                            </div>
                            <div class="mb-3"><label for="description" class="form-label">الوصف</label><textarea class="form-control" id="description" name="description" rows="5"><?= htmlspecialchars($task['description'] ?? '') ?></textarea></div>
                            <div class="mb-3"><label for="task_attachment" class="form-label">تغيير المرفق (PDF, DOC, صور)</label><input class="form-control" type="file" id="task_attachment" name="task_attachment" accept=".pdf,.doc,.docx,image/*">
                                <?php if (!empty($task['attachment_path'])): ?><small class="form-text text-muted">المرفق الحالي: <a href="<?= htmlspecialchars($task['attachment_path']) ?>" target="_blank">عرض الملف</a></small><?php endif; ?>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3"><label for="branch_id_selector" class="form-label fw-bold">الفرع</label><select class="form-select" id="branch_id_selector" name="branch_id" required><?php foreach($branches as $branch): ?><option value="<?= $branch['branch_id'] ?>" <?= ($task['branch_id'] == $branch['branch_id']) ? 'selected' : '' ?>><?= htmlspecialchars($branch['branch_name']) ?></option><?php endforeach; ?></select></div>
                                <div class="col-md-6 mb-3"><label for="main_assignee_id" class="form-label fw-bold">الموظف الرئيسي</label><select class="form-select" id="main_assignee_id" name="main_assignee_id" required><?php foreach($employees as $employee): ?><option value="<?= $employee['employee_id'] ?>" <?= ($task['assignee_id'] == $employee['employee_id']) ? 'selected' : '' ?>><?= htmlspecialchars($employee['full_name']) ?></option><?php endforeach; ?></select></div>
                            </div>
                            <div class="mb-3"><label for="concerned_employees" class="form-label">موظفون معنيون</label><select class="form-select" id="concerned_employees" name="concerned_employees[]" multiple><?php foreach($employees as $employee): ?><option value="<?= $employee['employee_id'] ?>" <?= in_array($employee['employee_id'], $concernedIds) ? 'selected' : '' ?>><?= htmlspecialchars($employee['full_name']) ?></option><?php endforeach; ?></select></div>
                            <div class="row">
                                <div class="col-md-6 mb-3"><label for="related_task_id" class="form-label">ربط بمهمة سابقة</label><select class="form-select" id="related_task_id" name="related_task_id"><option value="">-- لا يوجد ربط --</option><?php foreach ($allTasks as $relTask): ?><option value="<?= $relTask['task_id'] ?>" <?= ($relatedTaskId == $relTask['task_id']) ? 'selected' : '' ?>><?= htmlspecialchars(($relTask['task_uid'] ?? $relTask['task_id']) . ' - ' . $relTask['title']) ?></option><?php endforeach; ?></select></div>
                                <div class="col-md-6 mb-3">
                                    <label for="priority" class="form-label">الأولوية</label>
                                    <select class="form-select" id="priority" name="priority">
                                        <?php $priorities = ['منخفضة', 'متوسطة', 'عالية']; ?>
                                        <?php foreach($priorities as $p): ?><option value="<?= $p ?>" <?= ($task['priority'] == $p) ? 'selected' : '' ?>><?= $p ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="mb-3"><label for="due_date" class="form-label">تاريخ الاستحقاق</label><input type="date" class="form-control" id="due_date" name="due_date" value="<?= htmlspecialchars($task['due_date'] ?? '') ?>"></div>
                            <button type="submit" name="update_task" class="btn btn-primary"><i class="fas fa-save"></i> حفظ التغييرات</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-md-5">
                <div class="card shadow-sm">
                    <div class="card-header">خطوات المهمة (قائمة التحقق)</div>
                    <ul class="list-group list-group-flush">
                        <?php if(empty($steps)): ?><li class="list-group-item text-muted">لا توجد خطوات مضافة.</li>
                        <?php else: foreach($steps as $step): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <?= htmlspecialchars($step['title']) ?>
                                <form method="POST" action="edit_task.php?uid=<?= $taskUid ?>" onsubmit="return confirm('هل أنت متأكد من حذف هذه الخطوة؟');">
                                    <input type="hidden" name="step_id" value="<?= $step['step_id'] ?>">
                                    <button type="submit" name="delete_step" class="btn btn-sm btn-outline-danger" title="حذف الخطوة"><i class="fas fa-trash"></i></button>
                                </form>
                            </li>
                        <?php endforeach; endif; ?>
                    </ul>
                    <div class="card-body">
                        <form method="POST" action="edit_task.php?uid=<?= $taskUid ?>" class="d-flex">
                            <input type="text" name="step_title" class="form-control me-2" placeholder="أضف خطوة جديدة..." required>
                            <button type="submit" name="add_step" class="btn btn-success"><i class="fas fa-plus"></i> إضافة</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </main>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        $(document).ready(function() {
            $('#branch_id_selector, #main_assignee_id, #concerned_employees, #related_task_id').select2({ theme: 'bootstrap-5', dir: 'rtl' });
        });

        document.getElementById('branch_id_selector').addEventListener('change', async function() {
            const branchId = this.value;
            const assigneeSelect = document.getElementById('main_assignee_id');
            const concernedSelect = document.getElementById('concerned_employees');
            const originalAssigneeValue = $(assigneeSelect).val();
            const originalConcernedValue = $(concernedSelect).val();

            // Disable selects and show loading state
            $(assigneeSelect).prop('disabled', true).empty().append(new Option('جاري التحميل...', '')).trigger('change');
            $(concernedSelect).prop('disabled', true).empty().trigger('change');
            
            try {
                const response = await fetch(`api/get_employees.php?branch_id=${branchId}`);
                if (!response.ok) throw new Error('Network error');
                const result = await response.json();
                
                $(assigneeSelect).empty().append(new Option('-- اختر موظف --', ''));
                $(concernedSelect).empty();

                if (result.success && result.data.length > 0) {
                    result.data.forEach(emp => {
                        assigneeSelect.add(new Option(emp.full_name, emp.employee_id));
                        concernedSelect.add(new Option(emp.full_name, emp.employee_id));
                    });
                } else {
                    assigneeSelect.add(new Option('لا يوجد موظفون في هذا الفرع', ''));
                }
            } catch(error) {
                console.error("Fetch error:", error);
                $(assigneeSelect).empty().append(new Option('فشل تحميل الموظفين', '')).trigger('change');
            } finally {
                $(assigneeSelect).prop('disabled', false).val(originalAssigneeValue).trigger('change');
                $(concernedSelect).prop('disabled', false).val(originalConcernedValue).trigger('change');
            }
        });
    </script>
</body>
</html>