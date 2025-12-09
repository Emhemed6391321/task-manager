<?php
// الخطوة 1: بدء تشغيل التطبيق
require_once 'bootstrap.php';

// الخطوة 2: التحقق من معرّف المهمة الفريد (uid)
if (!isset($_GET['uid']) || empty(trim($_GET['uid']))) { die('خطأ: معرّف المهمة (uid) مفقود.'); }
$taskUid = trim($_GET['uid']);
$message = '';

// --- جلب المهمة الرئيسية والتحقق من صلاحيات الوصول ---
try {
    $sql_task = "SELECT t.*, b.branch_name, creator.full_name AS creator_name, creator.profile_picture_path AS creator_avatar
                 FROM tasks AS t 
                 LEFT JOIN Branches AS b ON t.branch_id = b.branch_id 
                 LEFT JOIN Employees AS creator ON t.created_by = creator.employee_id 
                 WHERE t.task_uid = :task_uid";
    $stmt_task = $pdo->prepare($sql_task);
    $stmt_task->execute(['task_uid' => $taskUid]);
    $task = $stmt_task->fetch();

    if (!$task) { die('المهمة المطلوبة غير موجودة.'); }
    $taskId = (int)$task['task_id'];

    $stmt_assigned = $pdo->prepare("SELECT e.employee_id FROM task_assignments ta JOIN Employees e ON ta.employee_id = e.employee_id WHERE ta.task_id = ?");
    $stmt_assigned->execute([$taskId]);
    $allInvolvedEmployeeIds = $stmt_assigned->fetchAll(PDO::FETCH_COLUMN);
    $allInvolvedEmployeeIds[] = $task['created_by'];
    $allInvolvedEmployeeIds = array_unique($allInvolvedEmployeeIds);

    $canView = in_array($_SESSION['employee_id'], $allInvolvedEmployeeIds) || (function_exists('can_full_control') && can_full_control());
    if (!$canView) { die('ليس لديك الصلاحية لعرض تفاصيل هذه المهمة.'); }

} catch (PDOException $e) { die('حدث خطأ أثناء جلب بيانات المهمة: ' . $e->getMessage()); }

// الخطوة 3: معالجة الإجراءات المرسلة عبر POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentUserId = $_SESSION['employee_id'];
    
    // معالجة إضافة تعليق
    if (isset($_POST['add_comment']) && !empty(trim($_POST['comment_content']))) {
        try {
            $pdo->beginTransaction();
            $sql = "INSERT INTO comments (task_id, employee_id, content) VALUES (:task_id, :employee_id, :content)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['task_id' => $taskId, 'employee_id' => $currentUserId, 'content' => $_POST['comment_content']]);
            $pdo->commit();
            
            $usersToNotify = array_filter($allInvolvedEmployeeIds, fn($id) => $id != $currentUserId);
            if (!empty($usersToNotify)) {
                $pusher = new Pusher\Pusher(PUSHER_APP_KEY, PUSHER_APP_SECRET, PUSHER_APP_ID, ['cluster' => PUSHER_APP_CLUSTER, 'useTLS' => true]);
                $data = ['title' => 'تعليق جديد', 'message' => 'أضاف ' . ($_SESSION['full_name'] ?? 'مستخدم') . ' تعليقًا على المهمة: "' . htmlspecialchars($task['title']) . '"', 'url' => 'task_details.php?uid=' . $taskUid];
                foreach ($usersToNotify as $userId) { $pusher->trigger('private-user-' . $userId, 'new-comment', $data); }
            }
            header("Location: task_details.php?uid=" . $taskUid); exit();
        } catch (Exception $e) { $pdo->rollBack(); $message = '<div class="alert alert-danger">فشل إضافة التعليق.</div>'; }
    }
    
    // معالجة تغيير الحالة
    if (isset($_POST['change_status_action'])) {
        $newStatus = $_POST['change_status_action'];
        $allowedStatuses = ['قيد التنفيذ', 'معلّقة', 'منجزة', 'مغلقة'];

        if (in_array($newStatus, $allowedStatuses)) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE tasks SET status = :new_status WHERE task_id = :task_id")->execute(['new_status' => $newStatus, 'task_id' => $taskId]);
                $pdo->prepare("INSERT INTO task_status_history (task_id, new_status, changed_by) VALUES (:task_id, :new_status, :changed_by)")->execute(['task_id' => $taskId, 'new_status' => $newStatus, 'changed_by' => $currentUserId]);
                $pdo->commit();
                header("Location: task_details.php?uid=" . $taskUid . "&status_changed=1"); exit();
            } catch (PDOException $e) {
                $pdo->rollBack();
                $message = '<div class="alert alert-danger">فشل تغيير حالة المهمة: ' . $e->getMessage() . '</div>';
            }
        }
    }
}

// الخطوة 4: جلب كل البيانات المرتبطة للعرض
try {
    $mainAssigneeStmt = $pdo->prepare("SELECT e.full_name, e.profile_picture_path AS avatar FROM task_assignments ta JOIN Employees e ON ta.employee_id = e.employee_id WHERE ta.task_id = ? AND ta.assignment_type = 'main_assignee'");
    $mainAssigneeStmt->execute([$taskId]);
    $mainAssignee = $mainAssigneeStmt->fetch();
    
    $concernedStmt = $pdo->prepare("SELECT e.full_name FROM task_assignments ta JOIN Employees e ON ta.employee_id = e.employee_id WHERE ta.task_id = ? AND ta.assignment_type = 'concerned'");
    $concernedStmt->execute([$taskId]);
    $concernedEmployees = $concernedStmt->fetchAll(PDO::FETCH_COLUMN);
    
    $commentsStmt = $pdo->prepare("SELECT c.content, c.created_at, e.full_name, e.profile_picture_path AS avatar FROM comments c JOIN Employees e ON c.employee_id = e.employee_id WHERE c.task_id = :task_id ORDER BY c.created_at ASC");
    $commentsStmt->execute(['task_id' => $taskId]);
    $comments = $commentsStmt->fetchAll();
    
    $stepsStmt = $pdo->prepare("SELECT * FROM task_steps WHERE task_id = :task_id ORDER BY step_id ASC");
    $stepsStmt->execute(['task_id' => $taskId]);
    $steps = $stepsStmt->fetchAll();
    $completedSteps = count(array_filter($steps, fn($step) => $step['is_completed']));
    $stepsProgress = count($steps) > 0 ? ($completedSteps / count($steps)) * 100 : 0;

    $timelineEvents = [];
    $timelineEvents[] = ['type' => 'creation', 'user' => $task['creator_name'], 'text' => 'أنشأ المهمة', 'date' => $task['created_at']];
    $historyStmt = $pdo->prepare("SELECT h.new_status, h.changed_at, e.full_name FROM task_status_history h JOIN Employees e ON h.changed_by = e.employee_id WHERE h.task_id = :task_id");
    $historyStmt->execute(['task_id' => $taskId]);
    foreach($historyStmt->fetchAll() as $item) { $timelineEvents[] = ['type' => 'status_change', 'user' => $item['full_name'], 'text' => 'غيّر الحالة إلى ' . $item['new_status'], 'date' => $item['changed_at']]; }
    foreach($comments as $comment) { $timelineEvents[] = ['type' => 'comment', 'user' => $comment['full_name'], 'text' => 'أضاف تعليقًا', 'date' => $comment['created_at']]; }
    usort($timelineEvents, fn($a, $b) => strtotime($b['date']) <=> strtotime($a['date']));

} catch (PDOException $e) { die('حدث خطأ أثناء جلب البيانات المرتبطة: ' . $e->getMessage()); }

function generate_avatar($path, $name) {
    if ($path && file_exists($path)) {
        return '<img src="' . htmlspecialchars($path) . '" alt="' . htmlspecialchars($name) . '" class="avatar">';
    } else {
        $initial = mb_substr($name, 0, 1);
        return '<div class="avatar-initials">' . htmlspecialchars($initial) . '</div>';
    }
}
$status_colors = ['جديدة' => 'primary', 'قيد التنفيذ' => 'warning', 'منجزة' => 'success', 'مغلقة' => 'dark', 'معلّقة' => 'danger'];
$current_status_color = $status_colors[$task['status']] ?? 'secondary';
$isAnyAssignee = in_array($_SESSION['employee_id'], $allInvolvedEmployeeIds);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <?php include_once 'templates/head.php'; ?>
    <title>تفاصيل المهمة - <?= htmlspecialchars($task['title']) ?></title>
    <style>
        body { background-color: #f4f7f9; }
        .avatar { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; }
        .avatar-initials { width: 40px; height: 40px; border-radius: 50%; background-color: #0d6efd; color: white; display: flex; align-items: center; justify-content: center; font-weight: bold; }
        .task-header { border-left: 5px solid var(--bs-<?= $current_status_color ?>); }
        .progress-bar { transition: width 0.6s ease; }
        .checklist-item { background-color: #fff; border-radius: .25rem; transition: all .2s ease-in-out; }
        .checklist-item:hover { background-color: #f8f9fa; }
        .checklist-item input:checked + .step-title { text-decoration: line-through; color: #6c757d; }
        .timeline { list-style: none; padding: 0; position: relative; }
        .timeline::before { content: ''; position: absolute; top: 0; bottom: 0; width: 2px; background: #e9ecef; right: 20px; }
        .timeline-item { position: relative; padding-bottom: 20px; }
        .timeline-icon { position: absolute; top: 5px; right: 20px; transform: translateX(50%); width: 42px; height: 42px; border-radius: 50%; background: #fff; border: 2px solid #e9ecef; display: flex; align-items: center; justify-content: center; z-index: 1; }
        .timeline-content { margin-right: 60px; padding: 0 10px; }
        .comment-feed .comment { display: flex; gap: 1rem; margin-bottom: 1rem; }
        .comment-feed .comment-body { background: #f8f9fa; border-radius: 10px; padding: 0.75rem 1rem; width: 100%; }
        @media print { .no-print { display: none !important; } .card { box-shadow: none !important; } }
    </style>
</head>
<body>
    <?php include_once 'templates/header.php'; ?>
    <main class="container-fluid mt-4 mb-5">
        <?php if ($message) echo $message; ?>
        <div class="row g-4">
            <!-- Main Content Column -->
            <div class="col-lg-8">
                <!-- Task Header Card -->
                <div class="card shadow-sm mb-4 task-header">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <span class="badge bg-<?= $current_status_color ?> mb-2"><?= htmlspecialchars($task['status']) ?></span>
                                <h2 class="mb-1"><?= htmlspecialchars($task['title']) ?></h2>
                                <p class="text-muted mb-0">المهمة رقم: <?= htmlspecialchars($task['task_uid']) ?></p>
                            </div>
                            <div class="d-flex align-items-center no-print">
                                <?= generate_avatar($task['creator_avatar'] ?? null, $task['creator_name']) ?>
                                <div class="ms-2">
                                    <div class="small text-muted">أنشأها</div>
                                    <strong class="d-block"><?= htmlspecialchars($task['creator_name']) ?></strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Description Card -->
                <div class="card shadow-sm mb-4">
                    <div class="card-header bg-white"><h5 class="mb-0"><i class="fas fa-file-alt text-secondary me-2"></i>الوصف والتفاصيل</h5></div>
                    <div class="card-body">
                        <p style="white-space: pre-wrap;"><?= nl2br(htmlspecialchars($task['description'] ?: 'لا يوجد وصف.')) ?></p>
                        <?php if(!empty($task['attachment_path'])): ?>
                            <hr><p><i class="fas fa-paperclip me-2"></i><strong>المرفق:</strong> <a href="<?= htmlspecialchars($task['attachment_path']) ?>" target="_blank" class="btn btn-outline-primary btn-sm ms-2">عرض الملف</a></p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Checklist Card -->
                <?php if (!empty($steps)): ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-header bg-white">
                        <h5 class="mb-0"><i class="fas fa-tasks text-secondary me-2"></i>خطوات التنفيذ (<span id="completed-steps-count"><?= $completedSteps ?></span>/<span id="total-steps-count"><?= count($steps) ?></span>)</h5>
                    </div>
                    <div class="card-body">
                        <div class="progress mb-3" style="height: 10px;">
                            <div id="steps-progress-bar" class="progress-bar bg-success" role="progressbar" style="width: <?= $stepsProgress ?>%;" aria-valuenow="<?= $stepsProgress ?>" aria-valuemin="0" aria-valuemax="100"></div>
                        </div>
                        <div id="task-steps-list" class="d-grid gap-2">
                            <?php foreach($steps as $step): ?>
                                <label class="checklist-item p-3 d-flex align-items-center <?= $isAnyAssignee ? 'cursor-pointer' : '' ?>">
                                    <input class="form-check-input me-3" type="checkbox" data-step-id="<?= $step['step_id'] ?>" <?= $step['is_completed'] ? 'checked' : '' ?> <?= !$isAnyAssignee ? 'disabled' : '' ?>>
                                    <span class="step-title flex-grow-1"><?= htmlspecialchars($step['title']) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Comments Card -->
                <div class="card shadow-sm">
                    <div class="card-header bg-white"><h5 class="mb-0"><i class="fas fa-comments text-secondary me-2"></i>التعليقات</h5></div>
                    <div class="card-body comment-feed" style="max-height: 400px; overflow-y: auto;">
                        <?php if(empty($comments)): ?>
                            <p class="text-center text-muted">لا توجد تعليقات بعد.</p>
                        <?php else: foreach($comments as $comment): ?>
                            <div class="comment">
                                <?= generate_avatar($comment['avatar'] ?? null, $comment['full_name']) ?>
                                <div class="comment-body">
                                    <div class="d-flex justify-content-between">
                                        <strong><?= htmlspecialchars($comment['full_name']) ?></strong>
                                        <small class="text-muted" title="<?= date('Y-m-d H:i', strtotime($comment['created_at'])) ?>"><?= date('d M Y', strtotime($comment['created_at'])) ?></small>
                                    </div>
                                    <p class="mb-0 mt-1"><?= nl2br(htmlspecialchars($comment['content'])) ?></p>
                                </div>
                            </div>
                        <?php endforeach; endif; ?>
                    </div>
                    <div class="card-footer no-print">
                        <form action="task_details.php?uid=<?= $taskUid ?>" method="POST" class="d-flex gap-2">
                            <textarea name="comment_content" class="form-control" rows="1" placeholder="أضف تعليقًا..." required></textarea>
                            <button type="submit" name="add_comment" class="btn btn-primary"><i class="fas fa-paper-plane"></i></button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Sidebar Column -->
            <div class="col-lg-4">
                <!-- Actions Card -->
                <div class="card shadow-sm mb-4 no-print">
                    <div class="card-header"><h5 class="mb-0"><i class="fas fa-bolt me-2"></i>إجراءات</h5></div>
                    <div class="card-body text-center d-grid gap-2">
                        <?php if (function_exists('can_create_tasks') && can_create_tasks()): ?>
                            <a href="edit_task.php?uid=<?= $taskUid ?>" class="btn btn-secondary"><i class="fas fa-edit me-2"></i>تعديل المهمة</a>
                        <?php endif; ?>
                        
                        <form method="POST" action="task_details.php?uid=<?= $taskUid ?>" class="d-grid gap-2">
                            <?php
                            if ($isAnyAssignee) {
                                if ($task['status'] == 'جديدة') echo '<button type="submit" name="change_status_action" value="قيد التنفيذ" class="btn btn-info"><i class="fas fa-play me-2"></i>بدء العمل</button>';
                                if (in_array($task['status'], ['قيد التنفيذ', 'معلّقة'])) echo '<button type="submit" name="change_status_action" value="منجزة" class="btn btn-success"><i class="fas fa-check-circle me-2"></i>تم الحل (للمراجعة)</button>';
                            }
                            if (function_exists('can_full_control') && can_full_control() && $task['status'] == 'منجزة') {
                                echo '<button type="submit" name="change_status_action" value="قيد التنفيذ" class="btn btn-warning"><i class="fas fa-undo me-2"></i>إعادة فتح</button>';
                                echo '<button type="submit" name="change_status_action" value="مغلقة" class="btn btn-dark"><i class="fas fa-archive me-2"></i>إغلاق نهائي</button>';
                            }
                            ?>
                        </form>

                    </div>
                </div>

                 <!-- Details Card -->
                <div class="card shadow-sm mb-4">
                    <div class="card-header"><h5 class="mb-0"><i class="fas fa-info-circle me-2"></i>بطاقة المعلومات</h5></div>
                    <ul class="list-group list-group-flush">
                        <li class="list-group-item"><strong>الأولوية:</strong> <span class="badge bg-<?= ['عالية' => 'danger', 'متوسطة' => 'warning', 'منخفضة' => 'success'][$task['priority']] ?? 'secondary' ?>"><?= htmlspecialchars($task['priority']) ?></span></li>
                        <li class="list-group-item"><strong>الفرع:</strong> <?= htmlspecialchars($task['branch_name'] ?? 'N/A') ?></li>
                        <li class="list-group-item"><strong>تاريخ الإنشاء:</strong> <?= date('Y-m-d', strtotime($task['created_at'])) ?></li>
                        <li class="list-group-item"><strong>تاريخ الاستحقاق:</strong> <?= $task['due_date'] ? date('Y-m-d', strtotime($task['due_date'])) : 'غير محدد' ?></li>
                         <li class="list-group-item"><strong>الموظف الرئيسي:</strong><br><?= htmlspecialchars($mainAssignee['full_name'] ?? 'غير محدد') ?></li>
                        <?php if (!empty($concernedEmployees)): ?><li class="list-group-item"><strong>معنيون:</strong><br><?= implode(', ', array_map('htmlspecialchars', $concernedEmployees)) ?></li><?php endif; ?>
                    </ul>
                </div>

                <!-- Timeline Card -->
                <div class="card shadow-sm">
                    <div class="card-header"><h5 class="mb-0"><i class="fas fa-history me-2"></i>الجدول الزمني</h5></div>
                    <div class="card-body" style="max-height: 400px; overflow-y: auto;">
                        <div class="timeline">
                            <?php foreach($timelineEvents as $event): 
                                $icon = ['creation' => 'fa-plus', 'status_change' => 'fa-exchange-alt', 'comment' => 'fa-comment'][$event['type']];
                                $color = ['creation' => 'text-success', 'status_change' => 'text-info', 'comment' => 'text-primary'][$event['type']];
                            ?>
                                <div class="timeline-item">
                                    <div class="timeline-icon"><i class="fas <?= $icon ?> <?= $color ?>"></i></div>
                                    <div class="timeline-content">
                                        <p class="mb-0 small"><strong><?= htmlspecialchars($event['user']) ?></strong> <?= htmlspecialchars($event['text']) ?></p>
                                        <small class="text-muted"><?= date('Y/m/d H:i', strtotime($event['date'])) ?></small>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const stepsList = document.getElementById('task-steps-list');
        const progressBar = document.getElementById('steps-progress-bar');
        const completedCountSpan = document.getElementById('completed-steps-count');
        const totalCountSpan = document.getElementById('total-steps-count');

        const updateProgress = () => {
            if (!stepsList) return;
            const checkboxes = stepsList.querySelectorAll('input[type="checkbox"]');
            const total = checkboxes.length;
            const completed = Array.from(checkboxes).filter(cb => cb.checked).length;
            const progress = total > 0 ? (completed / total) * 100 : 0;
            if (progressBar) progressBar.style.width = progress + '%';
            if (completedCountSpan) completedCountSpan.textContent = completed;
            if (totalCountSpan) totalCountSpan.textContent = total;
        };

        if (stepsList) {
            stepsList.addEventListener('change', async (event) => {
                if (event.target.matches('input[type="checkbox"]')) {
                    const checkbox = event.target;
                    const stepId = checkbox.dataset.stepId;
                    const stepTitleSpan = checkbox.nextElementSibling;
                    checkbox.disabled = true;
                    try {
                        const response = await fetch('api/toggle_step_status.php', {
                            method: 'POST',
                            headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                            body: JSON.stringify({ step_id: stepId })
                        });
                        if (!response.ok) throw new Error('فشل الاتصال بالخادم.');
                        const result = await response.json();
                        if (result.success) {
                            stepTitleSpan.classList.toggle('text-decoration-line-through', result.new_status);
                            stepTitleSpan.classList.toggle('text-muted', result.new_status);
                            updateProgress();
                        } else {
                            checkbox.checked = !checkbox.checked;
                            alert(result.message);
                        }
                    } catch (error) {
                        checkbox.checked = !checkbox.checked;
                        alert('حدث خطأ: ' + error.message);
                    } finally {
                        <?php if ($isAnyAssignee): ?> checkbox.disabled = false; <?php endif; ?>
                    }
                }
            });
        }
        
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    });
    </script>
</body>
</html>