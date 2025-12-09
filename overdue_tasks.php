<?php
require_once 'bootstrap.php';

// يمكن الوصول للصفحة للمستخدمين المسجلين (سيتم فلترة البيانات في API)
if (!isset($_SESSION['employee_id'])) {
    header('Location: login.php');
    exit;
}
// التحقق من دور المستخدم (مشرف أم لا) لتخصيص الواجهة
$is_admin = function_exists('isAdmin') && isAdmin();
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <?php include_once 'templates/head.php'; ?>
    <title>مراقبة المهام المتأخرة</title>
    <!-- CSS الخاص بمكتبة DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <style>
        .days-overdue { font-weight: bold; color: var(--bs-danger); font-size: 1.1rem; }
        .btn-group .btn {
            font-size: 0.8rem;
        }
    </style>
</head>
<body>
    <?php include_once 'templates/header.php'; ?>
    
    <main class="container my-5">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="mb-0"><i class="fas fa-business-time text-danger me-2"></i> 
                    <?= $is_admin ? 'مراقبة تأخير المهام' : 'مهامي المتأخرة' ?>
                </h2>
                <p class="text-muted">
                    <?= $is_admin ? 'عرض جميع المهام التي تجاوزت تاريخ استحقاقها وإرسال إنذارات.' : 'قائمة بالمهام الموكلة إليك والتي تجاوزت تاريخ استحقاقها.' ?>
                </p>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body">
                <div class="table-responsive">
                    <table id="overdue-tasks-table" class="table table-striped table-bordered" style="width:100%">
                        <thead>
                            <tr>
                                <th>المهمة</th>
                                <?php if ($is_admin): ?><th>الموظف الرئيسي</th><?php endif; ?>
                                <th>تاريخ الاستحقاق</th>
                                <th>أيام التأخير</th>
                                <th>الإنذارات السابقة</th>
                                <?php if ($is_admin): ?><th>إجراءات</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- سيتم تعبئة البيانات هنا بواسطة JavaScript -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
    
    <!-- مكتبات JavaScript -->
    <script src="https://code.jquery.com/jquery-3.7.0.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <!-- SweetAlert2 for better user feedback -->
    <script src="//cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
    $(document).ready(function() {
        const isAdmin = <?= json_encode($is_admin) ?>;
        
        // 1. تعريف الأعمدة بناءً على دور المستخدم
        let columns = [
            { 
                data: 'title', 
                render: (data, type, row) => `<a href="task_details.php?uid=${row.task_uid}" target="_blank">${data}</a> <small class='text-muted d-block'>(${row.task_uid})</small>` 
            },
            { data: 'due_date' },
            { data: 'days_overdue', className: 'days-overdue' },
            { data: 'warnings_sent', className: 'text-center' }
        ];

        if (isAdmin) {
            // إضافة عمود "الموظف" للمشرف
            columns.splice(1, 0, { data: 'assignee_name' });
            
            // إضافة عمود "الإجراءات" للمشرف
            columns.push({ 
                data: null, 
                orderable: false, 
                className: 'text-center',
                render: (data, type, row) => {
                    return `
                        <div class="btn-group" role="group">
                            <button class="btn btn-sm btn-warning send-warning-btn" data-task-id="${row.task_id}" data-assignee-id="${row.assignee_id}" title="إرسال إنذار إلكتروني">
                                <i class="fas fa-exclamation-triangle"></i> إرسال
                            </button>
                            <button class="btn btn-sm btn-outline-secondary print-warning-btn" data-uid="${row.task_uid}" title="طباعة إنذار ورقي">
                                <i class="fas fa-print"></i> طباعة
                            </button>
                        </div>
                    `;
                }
            });
        }

        // 2. تهيئة DataTable
        const table = $('#overdue-tasks-table').DataTable({
            ajax: { 
                url: 'api/overdue_tasks_list.php', 
                dataSrc: 'data' 
            },
            columns: columns,
            language: { url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/ar.json' },
            processing: true,
            serverSide: false,
            order: [[isAdmin ? 3 : 2, 'desc']] // الترتيب حسب أيام التأخير
        });

        // 3. معالج حدث إرسال الإنذار الإلكتروني
        $('#overdue-tasks-table tbody').on('click', '.send-warning-btn', async function () {
            const button = $(this);
            const taskId = button.data('task-id');
            const assigneeId = button.data('assignee-id');
            
            const confirmation = await Swal.fire({
                title: 'هل أنت متأكد؟',
                text: "سيتم إرسال إنذار إلكتروني فوري للموظف!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ffc107',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'نعم، أرسل الإنذار!',
                cancelButtonText: 'إلغاء'
            });

            if (!confirmation.isConfirmed) return;

            button.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');
            
            try {
                const response = await fetch('api/send_warning.php', { 
                    method: 'POST', 
                    headers: {'Content-Type': 'application/json'}, 
                    body: JSON.stringify({ task_id: taskId, employee_id: assigneeId }) 
                });
                const result = await response.json();
                if (result.success) {
                    Swal.fire('تم الإرسال!', 'تم إرسال الإنذار بنجاح.', 'success');
                    table.ajax.reload(null, false); // إعادة تحميل البيانات بدون إعادة تعيين الصفحة
                } else { 
                    throw new Error(result.message || 'فشل إرسال الإنذار'); 
                }
            } catch (error) {
                Swal.fire('خطأ!', 'حدث خطأ: ' + error.message, 'error');
                button.prop('disabled', false).html('<i class="fas fa-exclamation-triangle"></i> إرسال');
            }
        });

        // 4. معالج حدث طباعة الإنذار الورقي
        $('#overdue-tasks-table tbody').on('click', '.print-warning-btn', function () {
            const taskUid = $(this).data('uid');
            if (taskUid) {
                // فتح صفحة الطباعة في نافذة جديدة
                const printWindow = window.open(`print_warning.php?uid=${taskUid}`, '_blank', 'height=700,width=1000');
                
                // التأكد من أن النافذة تم فتحها قبل محاولة الطباعة
                if (printWindow) {
                    // ليس من الضروري استدعاء .print() هنا لأن الصفحة الجديدة ستقوم بذلك بنفسها
                    printWindow.focus(); 
                } else {
                    alert('يرجى السماح بالنوافذ المنبثقة لهذا الموقع لطباعة الإنذار.');
                }
            }
        });
    });
    </script>
</body>
</html>