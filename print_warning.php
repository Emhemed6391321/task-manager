<?php
require_once 'bootstrap.php';

// صلاحيات الوصول لهذه الصفحة للمشرفين فقط
if (!function_exists('isAdmin') || !isAdmin()) { 
    die('ليس لديك صلاحية الوصول لهذه الصفحة.'); 
}

// التحقق من وجود معرف المهمة
if (!isset($_GET['uid']) || empty($_GET['uid'])) {
    die('خطأ: معرف المهمة مفقود.');
}
$taskUid = $_GET['uid'];

// جلب كل تفاصيل المهمة والموظف المعني
try {
    $sql = "
        SELECT 
            t.*, 
            b.branch_name,
            creator.full_name AS creator_name,
            assignee.full_name AS assignee_name,
            assignee.job_title AS assignee_job_title,
            (SELECT COUNT(*) FROM task_warnings tw WHERE tw.task_id = t.task_id) as warnings_sent
        FROM tasks t
        LEFT JOIN Branches b ON t.branch_id = b.branch_id
        LEFT JOIN Employees creator ON t.created_by = creator.employee_id
        LEFT JOIN task_assignments ta ON t.task_id = ta.task_id AND ta.assignment_type = 'main_assignee'
        LEFT JOIN Employees assignee ON ta.employee_id = assignee.employee_id
        WHERE t.task_uid = :task_uid
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':task_uid' => $taskUid]);
    $task = $stmt->fetch();

    if (!$task) {
        die('المهمة المطلوبة غير موجودة.');
    }
} catch (PDOException $e) {
    die('خطأ في قاعدة البيانات: ' . $e->getMessage());
}

$days_overdue = (new DateTime($task['due_date']))->diff(new DateTime())->days;
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>طباعة إنذار - <?= htmlspecialchars($task['task_uid']) ?></title>
    <!-- Amiri Font for formal look -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Amiri:wght@400;700&display=swap" rel="stylesheet">
    <style>
        @page {
            size: A4 portrait; /* حجم الورق A4 بالطول */
            margin: 1cm;
        }
        body {
            font-family: 'Amiri', serif;
            background-color: #fff;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            line-height: 1.8;
            font-size: 12pt;
        }
        .page-container {
            width: 100%;
            height: 100%;
        }
        .header {
            text-align: center;
            padding-bottom: 15px;
            margin-bottom: 20px;
            border-bottom: 1px solid #000;
        }
        .header img {
            max-height: 40px;
            margin-bottom: 10px;
        }
        .header h1 { margin: 0; font-size: 18pt; font-weight: bold; }
        .header p { margin: 5px 0 0; font-size: 20pt; color: #555; }

        .memo-info {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            font-size: 11pt;
        }
        
        .content {
            flex-grow: 1;
        }
        .content .subject {
            text-align: center;
            font-weight: bold;
            font-size: 14pt;
            margin: 15px 0;
            text-decoration: underline;
        }
        .details-list {
            list-style-type: none;
            padding: 10px;
            margin: 20px 0;
            border: 1px solid #ccc;
            background-color: #f9f9f9;
        }
        .details-list li { padding: 5px 0; }
        .details-list strong { min-width: 100px; display: inline-block; }
        
        .footer {
            margin-top: 50px;
        }
        .footer .signature-area {
            text-align: center;
            font-weight: bold;
            float: left; /* لوضعها في اليسار */
        }
        .footer .copy-note {
            clear: both;
            padding-top: 10px;
            font-size: 8pt;
            color: #666;
        }
    </style>
</head>
<body onload="window.print(); window.onafterprint = function(){ window.close(); }">

    <div class="page-container">
        <div class="header">
            <img src="/task-manager/uploads/logo.png" alt="شعار المؤسسة">
            <p>إدارة الشؤون التعليمية</p>
        </div>

        <div class="memo-info">
            <div><strong>الرقم:</strong> ................</div>
            <div><strong>التاريخ:</strong> <?= date('Y/m/d') ?></div>
        </div>

        <div class="content">
            <p>
                <strong>السيد/ة:</strong> <?= htmlspecialchars($task['assignee_name']) ?> المحترم/ة
                <br>
                <strong>الوظيفة:</strong> <?= htmlspecialchars($task['assignee_job_title'] ?? 'غير محدد') ?>
            </p>
            
            <p class="subject">الموضوع: إنذار بشأن تأخير في إنجاز مهمة</p>

            <p>تحية طيبة وبعد،</p>
            <p>
                 بالإشارة إلى الموضوع أعلاه، وإلى المهام الموكلة إليكم بموجب نظام إدارة المهام، لوحظ تأخركم في إنجاز المهمة الموضحة تفاصيلها أدناه، والتي تجاوزت تاريخ استحقاقها المحدد.
            </p>

            <ul class="details-list">
                <li><strong>رقم المهمة:</strong> <?= htmlspecialchars($task['task_uid']) ?></li>
                <li><strong>عنوان المهمة:</strong> <?= htmlspecialchars($task['title']) ?></li>
                <li><strong>تاريخ الاستحقاق:</strong> <span style="color: red; font-weight: bold;"><?= date('Y-m-d', strtotime($task['due_date'])) ?></span></li>
                <li><strong>عدد أيام التأخير:</strong> <?= $days_overdue ?> أيام</li>
            </ul>

            <p>
                عليه، يعتبر هذا بمثابة **إنذار رسمي**، ويطلب منكم إيلاء الموضوع الأهمية القصوى والعمل على إنجاز المهمة فورًا. كما يطلب منكم تقديم إفادة مكتوبة توضح أسباب هذا التأخير إلى مدير الإدارة المباشر خلال 24 ساعة من تاريخه.
            </p>
            <p>
                <strong>آملين منكم الالتزام بالمواعيد النهائية للمهام في المستقبل.</strong>
            </p>
        </div>

        <div class="footer">
            <div class="signature-area">
                <br>إمحمد عادل الحاج<br>
                                <p>مدير إدارة الشؤون التعليمية</p>

                <p>...................................</p>
            </div>
            <div class="copy-note">
                <p>
                    <strong>نسخة منه إلى:</strong><br>
                    - ملف الموظف الإلكتروني. (تم رفع صورة ضوئية من هذا الإنذار للملف)
                </p>
            </div>
        </div>
    </div>

</body>
</html>