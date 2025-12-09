<?php
// الخطوة 1: بدء تشغيل التطبيق (يضمن بدء الجلسة وتضمين كل شيء)
require_once 'bootstrap.php';

// الخطوة 2: تهيئة المتغيرات
$message_info = ''; // لرسائل نجاح تحديث البيانات
$error_info = '';
$message_pass = ''; // لرسائل نجاح تغيير كلمة المرور
$error_pass = '';

// الخطوة 3: جلب بيانات المستخدم الحالية للعرض
try {
    $stmt = $pdo->prepare("SELECT e.*, b.branch_name, r.role_name FROM Employees e LEFT JOIN Branches b ON e.branch_id = b.branch_id LEFT JOIN Roles r ON e.role_id = r.role_id WHERE e.employee_id = ?");
    $stmt->execute([$CURRENT_USER_ID]);
    $user = $stmt->fetch();
    if (!$user) { die("خطأ: لم يتم العثور على بيانات المستخدم."); }
} catch (PDOException $e) {
    die("خطأ فادح في جلب بيانات المستخدم: " . $e->getMessage());
}

// الخطوة 4: معالجة الإجراءات المرسلة عبر POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ---- أ) معالجة تحديث كلمة المرور ----
    if (isset($_POST['update_password'])) {
        $old_password = $_POST['old_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];

        // التحقق من صحة المدخلات
        if (empty($old_password) || empty($new_password) || empty($confirm_password)) {
            $error_pass = "جميع الحقول مطلوبة لتغيير كلمة المرور.";
        } elseif (!password_verify($old_password, $user['password'])) {
            $error_pass = "كلمة المرور الحالية غير صحيحة.";
        } elseif (strlen($new_password) < 8) {
            $error_pass = "كلمة المرور الجديدة يجب أن تكون 8 أحرف على الأقل.";
        } elseif ($new_password !== $confirm_password) {
            $error_pass = "كلمة المرور الجديدة وتأكيدها غير متطابقين.";
        } else {
            try {
                // تشفير كلمة المرور الجديدة
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $updateStmt = $pdo->prepare("UPDATE Employees SET password = ? WHERE employee_id = ?");
                $updateStmt->execute([$hashed_password, $CURRENT_USER_ID]);
                $message_pass = "تم تغيير كلمة المرور بنجاح.";
            } catch (PDOException $e) {
                $error_pass = "فشل تحديث كلمة المرور. يرجى المحاولة مرة أخرى.";
            }
        }
    }
    // يمكنك إضافة معالجة لتحديث بيانات أخرى (مثل الصورة الشخصية) هنا لاحقًا
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <?php include_once 'templates/head.php'; ?>
    <title>ملفي الشخصي</title>
</head>
<body>
    <?php include_once 'templates/header.php'; ?>
    <main class="container mt-4 mb-5">
        <h3 class="mb-4"><i class="fas fa-user-circle"></i> الملف الشخصي</h3>
        
        <div class="row g-4">
            <!-- عمود عرض البيانات -->
            <div class="col-md-5">
                <div class="card shadow-sm">
                    <div class="card-header">
                        <h5>بيانات الحساب</h5>
                    </div>
                    <div class="card-body">
                        <div class="text-center mb-4">
                            <!-- يمكنك إضافة عرض الصورة الشخصية هنا لاحقًا -->
                            <i class="fas fa-user-circle fa-6x text-secondary"></i>
                            <h4 class="mt-3"><?= htmlspecialchars($user['full_name']) ?></h4>
                            <p class="text-muted"><?= htmlspecialchars($user['job_title'] ?: 'غير محدد') ?></p>
                        </div>
                        
                        <ul class="list-group list-group-flush">
                            <li class="list-group-item d-flex justify-content-between">
                                <strong>اسم المستخدم:</strong>
                                <span><?= htmlspecialchars($user['username']) ?></span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between">
                                <strong>الدور:</strong>
                                <span><?= htmlspecialchars($user['role_name'] ?: 'غير محدد') ?></span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between">
                                <strong>الفرع:</strong>
                                <span><?= htmlspecialchars($user['branch_name'] ?: 'غير مرتبط بفرع') ?></span>
                            </li>
                             <li class="list-group-item d-flex justify-content-between">
                                <strong>تاريخ التعيين:</strong>
                                <span><?= $user['hire_date'] ? date('Y-m-d', strtotime($user['hire_date'])) : 'غير محدد' ?></span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- عمود تعديل كلمة المرور -->
            <div class="col-md-7">
                <div class="card shadow-sm">
                    <div class="card-header">
                        <h5>تغيير كلمة المرور</h5>
                    </div>
                    <div class="card-body">
                        <?php if ($message_pass) echo "<div class='alert alert-success'>$message_pass</div>"; ?>
                        <?php if ($error_pass) echo "<div class='alert alert-danger'>$error_pass</div>"; ?>

                        <form method="POST" action="profile.php">
                            <div class="mb-3">
                                <label for="old_password" class="form-label">كلمة المرور الحالية</label>
                                <input type="password" class="form-control" id="old_password" name="old_password" required>
                            </div>
                            <div class="mb-3">
                                <label for="new_password" class="form-label">كلمة المرور الجديدة</label>
                                <input type="password" class="form-control" id="new_password" name="new_password" required minlength="8">
                            </div>
                            <div class="mb-3">
                                <label for="confirm_password" class="form-label">تأكيد كلمة المرور الجديدة</label>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                            </div>
                            <button type="submit" name="update_password" class="btn btn-primary"><i class="fas fa-key"></i> تحديث كلمة المرور</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </main>
</body>
</html>