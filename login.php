<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

include '../db_connect.php'; // Ensure this path is correct

$redirect_url = ''; 

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $_POST['username'] ?? '';
    $password_input = $_POST['password'] ?? '';
    $ip_address = $_SERVER['REMOTE_ADDR'];

    // 1. الاستعلام المصحح: يربط بين جدولين ويتحقق من أن الحساب نشط
    $sql = "SELECT 
                e.employee_id, 
                e.username, 
                e.password, 
                e.full_name, 
                er.role_id
            FROM 
                Employees e
            LEFT JOIN 
                Employee_Roles er ON e.employee_id = er.employee_id
            WHERE 
                e.username = ? 
                AND e.is_active = 1 -- << الإضافة الجديدة للتحقق من أن الحساب غير مغلق
            LIMIT 1";
            
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        $error = "خطأ في النظام: لا يمكن تحضير الاستعلام.";
    } else {
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        $login_status = 'فشل';
        $employee_id_log = null;
        $full_name_log = null;

        if ($result->num_rows > 0) {
            $employee = $result->fetch_assoc();
            $full_name_log = $employee['full_name'];
            $employee_id_log = $employee['employee_id'];

            // يجب استخدام password_verify() في بيئة الإنتاج
            if ($password_input === $employee['password']) { // أو password_verify(...)
                
                // 2. التحقق من وجود دور للموظف
                if (is_null($employee['role_id'])) {
                    $error = "حسابك غير مرتبط بأي دور. يرجى التواصل مع المدير.";
                    $login_status = 'فشل (لا يوجد دور)';
                } else {
                    $login_status = 'نجاح';
                    $role_id = $employee['role_id'];

                    // =====> جلب كل صلاحيات المستخدم وتخزينها <=====
                    $permissions = [];
                    $sql_perms = "SELECT b.button_id, b.page_identifier 
                                  FROM button_permissions p
                                  JOIN dashboard_buttons b ON p.button_id = b.button_id
                                  WHERE p.role_id = ? AND b.is_active = 1";
                                  
                    $stmt_perms = $conn->prepare($sql_perms);
                    $stmt_perms->bind_param("i", $role_id);
                    $stmt_perms->execute();
                    $result_perms = $stmt_perms->get_result();
                    
                    while ($row = $result_perms->fetch_assoc()) {
                        $permissions[$row['page_identifier']][] = $row['button_id'];
                    }
                    $stmt_perms->close();
                    
                    // 3. إنشاء الجلسة بالبيانات الكاملة + الصلاحيات
                    session_regenerate_id(true); // للأمان
                    $_SESSION['employee_id'] = $employee['employee_id'];
                    $_SESSION['full_name'] = $employee['full_name'];
                    $_SESSION['role_id'] = $role_id;
                    $_SESSION['permissions'] = $permissions; // **تخزين مصفوفة الصلاحيات**

                    $success = "تم تسجيل الدخول بنجاح، جاري التوجيه...";
                    
                    // 4. توجيه جميع المستخدمين إلى dashboard.php
                    $redirect_url = '../dashboard.php';
                }

            } else {
                $error = "كلمة المرور غير صحيحة";
            }
        } else {
            // هذه الرسالة ستظهر الآن إذا كان اسم المستخدم غير موجود أو الحساب مغلق
            $error = "اسم المستخدم غير موجود أو الحساب مغلق.";
        }
        $stmt->close();
    }

    // تسجيل محاولة الدخول
    $log_sql = "INSERT INTO Login_Logs (employee_id, username, full_name, login_status, ip_address) VALUES (?, ?, ?, ?, ?)";
    $log_stmt = $conn->prepare($log_sql);
    if ($log_stmt) {
        $log_stmt->bind_param("issss", $employee_id_log, $username, $full_name_log, $login_status, $ip_address);
        $log_stmt->execute();
        $log_stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نظام المنهل | تسجيل الدخول</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
   <style>
        @font-face {
            font-family: 'KOSans';
            src: url('uploads/KOSans-ExtraLight.otf') format('opentype');
            font-weight: 200;
            font-style: normal;
        }
        @font-face {
            font-family: 'KOSans';
            src: url('uploads/KOSans-Thin.otf') format('opentype');
            font-weight: 300;
            font-style: normal;
        }
        @font-face {
            font-family: 'KOSans';
            src: url('uploads/KOSans-Light.otf') format('opentype');
            font-weight: 400;
            font-style: normal;
        }
        @font-face {
            font-family: 'KOSans';
            src: url('uploads/KOSans-Regular.otf') format('opentype');
            font-weight: 500;
            font-style: normal;
        }
        @font-face {
            font-family: 'KOSans';
            src: url('uploads/KOSans-Medium.otf') format('opentype');
            font-weight: 600;
            font-style: normal;
        }
        @font-face {
            font-family: 'KOSans';
            src: url('uploads/KOSans-SemiBold.otf') format('opentype');
            font-weight: 700;
            font-style: normal;
        }
        @font-face {
            font-family: 'KOSans';
            src: url('uploads/KOSans-Bold.otf') format('opentype');
            font-weight: 800;
            font-style: normal;
        }

        :root {
            --media-view-white: #FFFFFF;
            --media-view-gray-light: #F9FAFB;
            --media-view-gray-medium: #6B7280;
            --media-view-gray-dark: #1F2937;
            --media-view-beige: #D4A373;
            --media-view-beige-dark: #B68A5A;
            --media-view-gold: #FFD700;
            --media-view-transition: all 0.3s ease;
            --media-view-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
            --media-view-shadow-hover: 0 8px 20px rgba(0, 0, 0, 0.15);
            --success-color: #28a745;
            --error-color: #dc3545;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'KOSans', sans-serif;
            background: linear-gradient(135deg, var(--media-view-white), #FFF7ED);
            color: var(--media-view-gray-dark);
            direction: rtl;
            font-size: 16px;
            line-height: 1.6;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        body::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: url('https://www.transparenttextures.com/patterns/light-paper-fibers.png');
            opacity: 0.05;
            pointer-events: none;
            z-index: -1;
        }

        .login-container {
            width: 100%;
            max-width: 450px;
            background: var(--media-view-white);
            border-radius: 25px;
            box-shadow: var(--media-view-shadow);
            border-top: 5px solid var(--media-view-beige);
            padding: 40px;
            position: relative;
            overflow: hidden;
            transition: var(--media-view-transition);
            z-index: 1;
        }

        .login-header {
            text-align: center;
            margin-bottom: 40px;
            position: relative;
        }
        .login-header h1 {
            font-size: 3.2rem;
            font-weight: 800;
            color: var(--media-view-beige-dark);
            margin-bottom: 10px;
            line-height: 1.2;
        }
        .login-header h3 {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--media-view-gray-dark);
            margin-bottom: 10px;
            background: linear-gradient(90deg, var(--media-view-beige), var(--media-view-gray-dark));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .login-header h2::after {
            content: '';
            width: 60px;
            height: 4px;
            background: var(--media-view-gold);
            position: absolute;
            bottom: 0;
            left: 50%;
            transform: translateX(-50%);
            border-radius: 2px;
            transition: width 0.5s ease;
        }
        .login-header h2:hover::after {
            width: 100px;
        }
        .login-header p {
            color: var(--media-view-gray-medium);
            font-size: 0.95rem;
            font-weight: 400;
            margin-top: 10px;
        }
        .login-form {
            display: flex;
            flex-direction: column;
        }
        .form-group {
            position: relative;
            margin-bottom: 25px;
        }
        .form-group label {
            position: absolute;
            top: 12px;
            right: 15px;
            color: var(--media-view-gray-dark);
            font-weight: 600;
            transition: var(--media-view-transition);
            pointer-events: none;
            background: var(--media-view-white);
            padding: 0 5px;
        }
        .form-group input {
            width: 100%;
            padding: 15px 20px;
            border: 2px solid var(--media-view-gray-light);
            border-radius: 10px;
            font-family: 'KOSans', sans-serif;
            font-size: 16px;
            font-weight: 400;
            color: var(--media-view-gray-dark);
            transition: var(--media-view-transition);
            background: transparent;
        }
        .form-group input:focus {
            border-color: var(--media-view-beige);
            outline: none;
            box-shadow: 0 0 0 3px rgba(212, 163, 115, 0.2);
        }
        .form-group input:focus + label,
        .form-group input:not(:placeholder-shown) + label {
            top: -10px;
            right: 10px;
            font-size: 12px;
            color: var(--media-view-beige);
        }
        .form-group input::placeholder {
            color: transparent;
        }
        .form-group > i:not(.fa-eye):not(.fa-eye-slash) {
             position: absolute;
            top: 15px;
            right: 15px;
            color: var(--media-view-gray-medium);
            font-size: 1rem;
        }
        .password-toggle {
            position: absolute;
            top: 15px;
            left: 15px;
            color: var(--media-view-gray-medium);
            cursor: pointer;
            opacity: 0.7;
            transition: var(--media-view-transition);
        }
        .password-toggle:hover {
            opacity: 1;
            color: var(--media-view-beige);
        }
        .login-btn {
            background: linear-gradient(to left, var(--media-view-beige), var(--media-view-beige-dark));
            color: var(--media-view-white);
            border: none;
            padding: 15px;
            border-radius: 10px;
            font-family: 'KOSans', sans-serif;
            font-size: 18px;
            font-weight: 700;
            cursor: pointer;
            transition: var(--media-view-transition);
            box-shadow: 0 5px 15px rgba(212, 163, 115, 0.3);
            position: relative;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .login-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(212, 163, 115, 0.4);
        }
        .login-btn:active {
            transform: translateY(0);
        }
        .login-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: 0.5s;
        }
        .login-btn:hover::before {
            left: 100%;
        }
        .message {
            text-align: center;
            margin-bottom: 20px;
            padding: 10px;
            border-radius: 8px;
            font-weight: 600;
            animation: fadeInMsg 0.5s ease;
        }
        @keyframes fadeInMsg {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .error {
            background: rgba(220, 53, 69, 0.1);
            color: var(--error-color);
            border-right: 4px solid var(--error-color);
        }
        .success {
            background: rgba(40, 167, 69, 0.1);
            color: var(--success-color);
            border-right: 4px solid var(--success-color);
        }
        .login-footer {
            text-align: center;
            margin-top: 30px;
            color: var(--media-view-gray-medium);
            font-size: 0.9rem;
            font-weight: 400;
        }
        .created-by {
            margin-top: 15px;
            font-size: 0.8rem;
            font-weight: 500;
            color: #909090;
        }
        .login-footer a {
            color: var(--media-view-beige);
            text-decoration: none;
            font-weight: 600;
            transition: var(--media_view-transition);
        }
        .login-footer a:hover {
            color: var(--media-view-gold);
            text-decoration: underline;
        }

        @media (max-width: 768px) {
            .login-container { max-width: 90%; padding: 30px 20px; }
            .login-header h1 { font-size: 2.8rem; }
            .login-header h2 { font-size: 1.8rem; }
            .login-btn { font-size: 16px; padding: 12px; }
        }
        @media (max-width: 480px) {
            .login-header h1 { font-size: 2.2rem; }
            .login-header h2 { font-size: 1.5rem; }
            .login-header p { font-size: 0.85rem; }
            .form-group input { padding: 12px 15px; font-size: 14px; }
            .form-group > i:not(.fa-eye):not(.fa-eye-slash) { top: 13px; right: 12px; }
            .password-toggle { top: 13px; left: 12px; }
            .login-btn { font-size: 14px; padding: 10px; }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-header">
            <h1>المنهل</h1>
            <h3>تسجيل دخول الموظفين</h3>
            <p>الرجاء إدخال بيانات الاعتماد الخاصة بك للوصول إلى النظام</p>
        </div>
        
        <?php
        if (isset($error) && !empty($error)) { 
            echo "<div class='message error'><i class='fas fa-exclamation-circle' style='margin-left: 5px;'></i> $error</div>";
        }
        if (isset($success) && !empty($success)) { 
            echo "<div class='message success'><i class='fas fa-check-circle' style='margin-left: 5px;'></i> $success</div>";
        }
        ?>
        
        <form class="login-form" method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>">
            <div class="form-group">
                <input type="text" id="username" name="username" placeholder=" " required 
                       autocomplete="username"
                       value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                <label for="username">اسم المستخدم</label>
                <i class="fas fa-user"></i> 
            </div>
            
            <div class="form-group">
                <input type="password" id="password" name="password" placeholder=" " required
                       autocomplete="current-password">
                <label for="password">كلمة المرور</label>
                <i class="fas fa-lock"></i> 
                <span class="password-toggle" onclick="togglePassword()">
                    <i class="fas fa-eye"></i>
                </span>
            </div>
            
            <button type="submit" class="login-btn">
                <i class="fas fa-sign-in-alt"></i>
                <span>تسجيل الدخول</span>
            </button>
        </form>
        
        <div class="login-footer">
            <p>جميع الحقوق محفوظة للمعهد المتوسط للدراسات الإسلامية © <?php echo date('Y'); ?></p>
            <p class="created-by">تم انشاء هذا النظام بواسطة قسم التسجيل والدراسة والامتحانات بالمعهد المتوسط</p>
        </div>
    </div>
    
    <script>
        const passwordInput = document.getElementById('password');
        const eyeIcon = document.querySelector('.password-toggle i');

        function togglePassword() {
            if (passwordInput.type === 'password') { 
                passwordInput.type = 'text'; 
                eyeIcon.classList.remove('fa-eye');
                eyeIcon.classList.add('fa-eye-slash');
            } else { 
                passwordInput.type = 'password'; 
                eyeIcon.classList.remove('fa-eye-slash');
                eyeIcon.classList.add('fa-eye');
            }
        }

        <?php
        if (isset($success) && !empty($redirect_url)) {
            echo "setTimeout(function(){ window.location.href = '$redirect_url'; }, 1500);";
        }
        ?>
    </script>
</body>
</html>