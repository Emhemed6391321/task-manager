<?php
// الخطوة 1: بدء تشغيل التطبيق
require_once 'bootstrap.php';

// الخطوة 2: التحقق من الصلاحية
if (!can_create_tasks()) {
    die('ليس لديك الصلاحية لإنشاء المهام.');
}

// الخطوة 3: تهيئة المتغيرات
$message = '';
$posted_data = [];

// الخطوة 4: معالجة بيانات النموذج عند إرساله (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted_data = $_POST;
    if (empty($_POST['title']) || empty($_POST['main_assignee_id']) || empty($_POST['branch_id'])) {
        $message = '<div class="alert alert-danger">العنوان، الفرع، والموظف الرئيسي هي حقول مطلوبة.</div>';
    } else {
        // ... (منطق معالجة POST يبقى كما هو من الرد السابق) ...
        $attachmentPath = null;
        if (isset($_FILES['task_attachment']) && $_FILES['task_attachment']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['task_attachment'];
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'application/pdf']; $maxSize = 10 * 1024 * 1024;
            if (in_array($file['type'], $allowedTypes) && $file['size'] <= $maxSize) {
                $fileName = uniqid('task_') . '_' . basename(preg_replace('/[^A-Za-z0-9.\-_]/', '', $file['name']));
                $uploadDir = 'uploads/tasks/'; if (!is_dir($uploadDir)) { @mkdir($uploadDir, 0755, true); }
                $uploadFile = $uploadDir . $fileName;
                if (move_uploaded_file($file['tmp_name'], $uploadFile)) { $attachmentPath = $uploadFile; } 
                else { $message = '<div class="alert alert-danger">فشل نقل الملف المرفوع.</div>'; }
            } else { $message = '<div class="alert alert-danger">نوع الملف غير مسموح به أو حجمه كبير جدًا.</div>'; }
        }

        if (empty($message)) {
            try {
                $pdo->beginTransaction();
                $sql = "INSERT INTO tasks (title, reference_number, description, attachment_path, priority, status, due_date, created_by, branch_id) VALUES (:title, :ref_num, :descr, :attach_path, :priority, :status, :due_date, :created_by, :branch_id)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    ':title' => $_POST['title'], ':ref_num' => $_POST['reference_number'] ?? null, ':descr' => $_POST['description'], 
                    ':attach_path' => $attachmentPath, ':priority' => $_POST['priority'], ':status' => 'جديدة', 
                    ':due_date' => empty($_POST['due_date']) ? null : $_POST['due_date'], ':created_by' => $_SESSION['employee_id'], ':branch_id' => $_POST['branch_id']
                ]);
                $taskId = $pdo->lastInsertId();
                $taskUid = 'TSK-' . date('Y') . '-' . str_pad($taskId, 4, '0', STR_PAD_LEFT);
                $pdo->prepare("UPDATE tasks SET task_uid = ? WHERE task_id = ?")->execute([$taskUid, $taskId]);

                $mainAssigneeId = $_POST['main_assignee_id'];
                $concernedEmployeesIds = $_POST['concerned_employees'] ?? [];
                $pdo->prepare("INSERT INTO task_assignments (task_id, employee_id, assignment_type) VALUES (?, ?, 'main_assignee')")->execute([$taskId, $mainAssigneeId]);
                if (!empty($concernedEmployeesIds)) {
                    $concernedStmt = $pdo->prepare("INSERT INTO task_assignments (task_id, employee_id, assignment_type) VALUES (?, ?, 'concerned')");
                    foreach ($concernedEmployeesIds as $employeeId) { if ($employeeId != $mainAssigneeId) { $concernedStmt->execute([$taskId, $employeeId]); } }
                }
                
                if (!empty($_POST['related_task_id'])) { $pdo->prepare("INSERT INTO task_relations (source_task_id, related_task_id) VALUES (?, ?)")->execute([$taskId, $_POST['related_task_id']]); }
                $pdo->prepare("INSERT INTO task_status_history (task_id, new_status, changed_by) VALUES (?, 'جديدة', ?)")->execute([$taskId, $_SESSION['employee_id']]);
                
                if (isset($_POST['steps']) && is_array($_POST['steps'])) {
                    $stepStmt = $pdo->prepare("INSERT INTO task_steps (task_id, title) VALUES (?, ?)");
                    foreach ($_POST['steps'] as $stepTitle) { if (!empty(trim($stepTitle))) { $stepStmt->execute([$taskId, trim($stepTitle)]); } }
                }

                $pdo->commit();
                
                $usersToNotify = array_unique(array_filter(array_merge([$mainAssigneeId], $concernedEmployeesIds)));
                if (!empty($usersToNotify)) {
                    $pusher = new Pusher\Pusher(PUSHER_APP_KEY, PUSHER_APP_SECRET, PUSHER_APP_ID, ['cluster' => PUSHER_APP_CLUSTER, 'useTLS' => true]);
                    $data = ['title' => 'مهمة جديدة!', 'message' => 'تم تكليفك بمهمة: "' . htmlspecialchars($_POST['title']) . '"', 'url' => 'task_details.php?uid=' . $taskUid];
                    foreach ($usersToNotify as $userId) {
                        if ($userId != $_SESSION['employee_id']) { $pusher->trigger('private-user-' . $userId, 'new-task', $data); }
                    }
                }
                
                header("Location: task_details.php?uid=" . $taskUid);
                exit();
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $message = '<div class="alert alert-danger"><strong>فشل الحفظ!</strong> ' . $e->getMessage() . '</div>';
            }
        }
    }
}

// جلب البيانات اللازمة للنموذج
try {
    $branches = $pdo->query("SELECT branch_id, branch_name FROM Branches WHERE branch_status = 'نشط' ORDER BY branch_name ASC")->fetchAll();
    $allTasks = $pdo->query("SELECT task_id, task_uid, title FROM tasks ORDER BY created_at DESC LIMIT 200")->fetchAll();
} catch (PDOException $e) {
    $message = '<div class="alert alert-danger">فشل تحميل البيانات الأولية للصفحة.</div>';
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <?php include_once 'templates/head.php'; ?>
    <title>إنشاء مهمة جديدة</title>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
    <style>
        .wizard-step { display: none; }
        .wizard-step.active { display: block; animation: fadeIn 0.5s; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        .form-label { font-weight: 500; }
        .select2-container--bootstrap-5.is-invalid .select2-selection { border-color: #dc3545 !important; }
    </style>
</head>
<body class="bg-light">
    <?php include_once 'templates/header.php'; ?>
    <div class="container my-5">
        <div class="text-center mb-4">
            <h1 class="display-6">إنشاء مهمة جديدة</h1>
            <p class="lead text-muted">اتبع الخطوات التالية لتحديد تفاصيل المهمة وتكليفها للموظف المختص.</p>
        </div>
        
        <?php if ($message) echo $message; ?>

        <form action="create_task.php" method="POST" enctype="multipart/form-data" id="createTaskForm">
            <!-- Step 1: Task Details -->
            <div class="wizard-step active" id="step-1">
                <div class="card shadow-sm">
                    <div class="card-header bg-white py-3"><h4 class="mb-0"><span class="badge bg-primary me-2">1</span> تفاصيل المهمة</h4></div>
                    <div class="card-body p-4">
                        <div class="row">
                            <div class="col-md-8 mb-3"><label for="title" class="form-label">عنوان المهمة<span class="text-danger">*</span></label><input type="text" class="form-control" id="title" name="title" required></div>
                            <div class="col-md-4 mb-3"><label for="reference_number" class="form-label">رقم إشاري</label><input type="text" class="form-control" id="reference_number" name="reference_number"></div>
                        </div>
                        <div class="mb-3"><label for="description" class="form-label">الوصف</label><textarea class="form-control" id="description" name="description" rows="5"></textarea></div>
                        <div class="row">
                             <div class="col-md-6 mb-3"><label for="priority" class="form-label">الأولوية</label><select class="form-select" id="priority" name="priority"><option value="متوسطة" selected>متوسطة</option><option value="منخفضة">منخفضة</option><option value="عالية">عالية</option></select></div>
                             <div class="col-md-6 mb-3"><label for="due_date" class="form-label">تاريخ الاستحقاق</label><input type="date" class="form-control" id="due_date" name="due_date" min="<?= date('Y-m-d') ?>"></div>
                        </div>
                        <div class="mb-3"><label for="task_attachment" class="form-label">إرفاق ملف</label><input class="form-control" type="file" id="task_attachment" name="task_attachment"></div>
                         <div class="mb-3"><label for="related_task_id" class="form-label">ربط بمهمة سابقة (اختياري)</label><select class="form-select" id="related_task_id" name="related_task_id"><option value="">-- لا يوجد ربط --</option><?php foreach ($allTasks as $task): ?><option value="<?= $task['task_id'] ?>"><?= htmlspecialchars(($task['task_uid'] ?? $task['task_id']) . ' - ' . $task['title']) ?></option><?php endforeach; ?></select></div>
                    </div>
                </div>
            </div>

            <!-- Step 2: Assignment -->
            <div class="wizard-step" id="step-2">
                <div class="card shadow-sm">
                     <div class="card-header bg-white py-3"><h4 class="mb-0"><span class="badge bg-primary me-2">2</span> التكليف والفرع</h4></div>
                    <div class="card-body p-4">
                        <div class="alert alert-info">اختر الفرع أولاً ليتم تحميل قائمة الموظفين المتاحين للتكليف.</div>
                        <div class="mb-4">
                            <label for="branch_selector" class="form-label">الفرع<span class="text-danger">*</span></label>
                            <select class="form-select" id="branch_selector" name="branch_id" required>
                                <option value="" selected disabled>-- اختر فرعًا --</option>
                                <?php foreach ($branches as $branch): ?><option value="<?= $branch['branch_id'] ?>"><?= htmlspecialchars($branch['branch_name']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div id="employees-section" class="d-none">
                            <div class="mb-3"><label for="main_assignee_id" class="form-label">الموظف الرئيسي<span class="text-danger">*</span></label><select class="form-select" id="main_assignee_id" name="main_assignee_id" required></select></div>
                            <div class="mb-3"><label for="concerned_employees" class="form-label">موظفون معنيون (اختياري)</label><select class="form-select" id="concerned_employees" name="concerned_employees[]" multiple></select></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Step 3: Steps -->
            <div class="wizard-step" id="step-3">
                <div class="card shadow-sm">
                    <div class="card-header bg-white py-3"><h4 class="mb-0"><span class="badge bg-primary me-2">3</span> خطوات العمل (اختياري)</h4></div>
                    <div class="card-body p-4">
                        <p class="text-muted">قسّم المهمة إلى خطوات قابلة للتنفيذ. يمكنك إضافة المزيد لاحقًا.</p>
                        <div id="steps-container">
                            <div class="input-group mb-2"><input type="text" name="steps[]" class="form-control" placeholder="اكتب نص الخطوة الأولى..."><button class="btn btn-outline-danger" type="button" onclick="removeStep(this)">حذف</button></div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-success mt-2" onclick="addStep()"><i class="fas fa-plus"></i> إضافة خطوة أخرى</button>
                    </div>
                </div>
            </div>

            <!-- Navigation Buttons -->
            <div class="d-flex justify-content-between mt-4">
                <button type="button" class="btn btn-secondary" id="prevBtn" onclick="nextPrev(-1)" style="display: none;"><i class="fas fa-arrow-right me-2"></i>السابق</button>
                <button type="button" class="btn btn-primary" id="nextBtn" onclick="nextPrev(1)">التالي<i class="fas fa-arrow-left ms-2"></i></button>
                <button type="submit" class="btn btn-success btn-lg" id="submitBtn" style="display: none;"><i class="fas fa-save me-2"></i>حفظ المهمة</button>
            </div>
        </form>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        let currentStep = 0;
        const steps = document.querySelectorAll(".wizard-step");
        const form = document.getElementById('createTaskForm');

        showStep(currentStep);

        function showStep(n) {
            steps.forEach(step => step.style.display = "none");
            steps[n].style.display = "block";
            document.getElementById("prevBtn").style.display = n === 0 ? "none" : "inline";
            document.getElementById("nextBtn").style.display = n === (steps.length - 1) ? "none" : "inline";
            document.getElementById("submitBtn").style.display = n === (steps.length - 1) ? "inline" : "none";
        }

        function nextPrev(n) {
            if (n === 1 && !validateStep(currentStep)) {
                return false;
            }
            currentStep += n;
            showStep(currentStep);
        }

        function validateStep(n) {
            let valid = true;
            const stepElement = steps[n];
            const currentInputs = stepElement.querySelectorAll("input[required], select[required]");
            
            stepElement.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
            $(stepElement).find('.select2-container--bootstrap-5').removeClass('is-invalid');

            currentInputs.forEach(input => {
                if (!input.value) {
                    valid = false;
                    if ($(input).data('select2')) {
                        $(input).next('.select2-container').addClass('is-invalid');
                    } else {
                        input.classList.add('is-invalid');
                    }
                }
            });
            return valid;
        }

        // --- Final Submission Validation ---
        form.addEventListener('submit', function(event) {
            // Re-enable required on assignee before final submission
            $('#main_assignee_id').prop('required', true);

            for (let i = 0; i < steps.length; i++) {
                if (!validateStep(i)) {
                    event.preventDefault();
                    showStep(i);
                    alert('الرجاء التأكد من تعبئة جميع الحقول المطلوبة في كل الخطوات.');
                    return;
                }
            }
        });


        // --- Dynamic Employee Loading ---
        $('#branch_selector').on('change', async function() {
            const branchId = this.value;
            const employeesSection = document.getElementById('employees-section');
            const assigneeSelect = $('#main_assignee_id');
            const concernedSelect = $('#concerned_employees');

            employeesSection.classList.add('d-none');
            assigneeSelect.prop('disabled', true).empty();
            concernedSelect.prop('disabled', true).empty();
            
            if (!branchId) return;

            assigneeSelect.append(new Option('جاري تحميل الموظفين...', '')).trigger('change');
            
            try {
                const response = await fetch(`api/get_employees.php?branch_id=${branchId}`);
                const result = await response.json();
                
                assigneeSelect.empty().append(new Option('-- اختر موظفًا --', ''));
                concernedSelect.empty();

                if (result.success && result.data.length > 0) {
                    result.data.forEach(emp => {
                        assigneeSelect.append(new Option(emp.full_name, emp.employee_id));
                        concernedSelect.append(new Option(emp.full_name, emp.employee_id));
                    });
                    employeesSection.classList.remove('d-none');
                } else {
                    assigneeSelect.append(new Option('لا يوجد موظفون متاحون', ''));
                }
            } catch(error) {
                console.error("Fetch error:", error);
                assigneeSelect.empty().append(new Option('فشل تحميل الموظفين', '')).trigger('change');
            } finally {
                assigneeSelect.prop('disabled', false).trigger('change');
                concernedSelect.prop('disabled', false).trigger('change');
            }
        });

        // --- Other Scripts ---
        $(document).ready(function() {
            $('#branch_selector, #main_assignee_id, #concerned_employees, #related_task_id').select2({ theme: 'bootstrap-5', dir: 'rtl', width: '100%' });
        });
        
        function addStep() {
            const container = document.getElementById('steps-container');
            const newStep = document.createElement('div');
            newStep.className = 'input-group mb-2';
            newStep.innerHTML = `<input type="text" name="steps[]" class="form-control" placeholder="اكتب نص الخطوة التالية..."><button class="btn btn-outline-danger" type="button" onclick="removeStep(this)">حذف</button>`;
            container.appendChild(newStep);
        }

        function removeStep(button) {
            button.parentElement.remove();
        }
    </script>
</body>
</html>