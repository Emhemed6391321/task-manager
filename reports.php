<?php
require_once 'bootstrap.php';
if (!isAdmin()) { die('ليس لديك صلاحية الوصول لهذه الصفحة.'); }

// جلب البيانات اللازمة للفلاتر (الفروع، الموظفين، الحالات)
try {
    $branches = $pdo->query("SELECT branch_id, branch_name FROM Branches WHERE branch_status = 'نشط' ORDER BY branch_name")->fetchAll();
    $employees = $pdo->query("SELECT employee_id, full_name FROM Employees WHERE is_active = 1 ORDER BY full_name")->fetchAll();
    // جلب الحالات مباشرة من تعريف ENUM في قاعدة البيانات
    $statusResult = $pdo->query("SHOW COLUMNS FROM tasks LIKE 'status'")->fetch(PDO::FETCH_ASSOC);
    preg_match("/^enum\(\'(.*)\'\)$/", $statusResult['Type'], $matches);
    $statuses = explode("','", $matches[1]);
} catch(PDOException $e) {
    die("فشل تحميل بيانات الفلاتر: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <?php include_once 'templates/head.php'; ?>
    <title>تقارير المهام</title>
</head>
<body>
    <?php include_once 'templates/header.php'; ?>
    <main class="container mt-4 mb-5">
        <h3 class="mb-4"><i class="fas fa-file-alt"></i> تقارير المهام المتقدمة</h3>
        
        <!-- قسم الفلاتر -->
        <div class="card shadow-sm mb-4">
            <div class="card-header">
                <i class="fas fa-filter"></i> تحديد معايير التقرير
            </div>
            <div class="card-body">
                <form id="report-form">
                    <div class="row g-3">
                        <div class="col-md-3"><label for="branch_id" class="form-label">الفرع</label><select id="branch_id" name="branch_id" class="form-select"><option value="">كل الفروع</option><?php foreach($branches as $b): ?><option value="<?= $b['branch_id'] ?>"><?= htmlspecialchars($b['branch_name']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-3"><label for="employee_id" class="form-label">الموظف</label><select id="employee_id" name="employee_id" class="form-select"><option value="">كل الموظفين</option><?php foreach($employees as $e): ?><option value="<?= $e['employee_id'] ?>"><?= htmlspecialchars($e['full_name']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-3"><label for="status" class="form-label">الحالة</label><select id="status" name="status" class="form-select"><option value="">كل الحالات</option><?php foreach($statuses as $s): ?><option value="<?= $s ?>"><?= htmlspecialchars($s) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-3"><label for="start_date" class="form-label">من تاريخ</label><input type="date" id="start_date" name="start_date" class="form-control"></div>
                        <div class="col-md-3"><label for="end_date" class="form-label">إلى تاريخ</label><input type="date" id="end_date" name="end_date" class="form-control"></div>
                        <div class="col-md-3 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search"></i> عرض التقرير</button>
                            <button type="reset" class="btn btn-secondary w-100 ms-2" id="reset-btn">إعادة تعيين</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- قسم النتائج -->
        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-list-ul"></i> نتائج التقرير</span>
                <button id="export-csv-btn" class="btn btn-success btn-sm" disabled><i class="fas fa-file-csv"></i> تصدير إلى CSV</button>
            </div>
            <div class="card-body">
                <div id="report-results" class="table-responsive">
                    <p class="text-center text-muted">الرجاء تحديد معايير البحث ثم الضغط على "عرض التقرير".</p>
                </div>
                <div id="loading-spinner" class="text-center d-none"><div class="spinner-border"></div></div>
            </div>
        </div>
    </main>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('report-form');
        const resultsContainer = document.getElementById('report-results');
        const loadingSpinner = document.getElementById('loading-spinner');
        const exportBtn = document.getElementById('export-csv-btn');
        let reportDataCache = []; // لتخزين البيانات للتصدير

        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            loadingSpinner.classList.remove('d-none');
            resultsContainer.innerHTML = '';
            exportBtn.disabled = true;

            const formData = new FormData(form);
            const params = new URLSearchParams(formData);
            
            try {
                const response = await fetch(`api/generate_report.php?${params.toString()}`);
                if (!response.ok) throw new Error('فشل في جلب البيانات من الخادم.');
                const result = await response.json();
                
                if (result.success) {
                    reportDataCache = result.data;
                    renderTable(result.data);
                    if(result.data.length > 0) exportBtn.disabled = false;
                } else {
                    resultsContainer.innerHTML = `<div class="alert alert-warning">${result.message}</div>`;
                }
            } catch (error) {
                resultsContainer.innerHTML = `<div class="alert alert-danger">${error.message}</div>`;
            } finally {
                loadingSpinner.classList.add('d-none');
            }
        });
        
        document.getElementById('reset-btn').addEventListener('click', function() {
            resultsContainer.innerHTML = '<p class="text-center text-muted">الرجاء تحديد معايير البحث.</p>';
            exportBtn.disabled = true;
            reportDataCache = [];
        });

        exportBtn.addEventListener('click', function() {
            if (reportDataCache.length === 0) return;
            let csvContent = "data:text/csv;charset=utf-8,\uFEFF"; // \uFEFF for UTF-8 BOM
            const headers = Object.keys(reportDataCache[0]);
            csvContent += headers.join(",") + "\r\n";
            reportDataCache.forEach(row => {
                const values = headers.map(header => `"${(row[header] || '').toString().replace(/"/g, '""')}"`);
                csvContent += values.join(",") + "\r\n";
            });
            const encodedUri = encodeURI(csvContent);
            const link = document.createElement("a");
            link.setAttribute("href", encodedUri);
            link.setAttribute("download", "tasks_report.csv");
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        });

        function renderTable(data) {
            if (data.length === 0) {
                resultsContainer.innerHTML = '<p class="text-center text-muted">لا توجد نتائج تطابق معايير البحث.</p>';
                return;
            }
            const headers = { task_uid: 'رقم المهمة', title: 'العنوان', branch_name: 'الفرع', assignee_name: 'الموظف', status: 'الحالة', priority: 'الأولوية', due_date: 'تاريخ الاستحقاق' };
            let table = '<table class="table table-bordered table-hover"><thead><tr>';
            Object.values(headers).forEach(h => table += `<th>${h}</th>`);
            table += '</tr></thead><tbody>';
            data.forEach(row => {
                table += '<tr>';
                Object.keys(headers).forEach(key => table += `<td>${row[key] || '-'}</td>`);
                table += '</tr>';
            });
            table += '</tbody></table>';
            resultsContainer.innerHTML = table;
        }
    });
    </script>
</body>
</html>