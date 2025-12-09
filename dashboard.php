<?php
require_once 'bootstrap.php';
// تأكد من وجود دالة isAdmin() أو ما يعادلها في auth_check.php
if (!function_exists('isAdmin') || !isAdmin()) { 
    die('ليس لديك صلاحية الوصول لهذه الصفحة.'); 
}

// جلب الفروع لملء القائمة المنسدلة
try {
    $branches = $pdo->query("SELECT branch_id, branch_name FROM Branches WHERE branch_status = 'نشط' ORDER BY branch_name")->fetchAll();
} catch (PDOException $e) {
    $branches = [];
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <?php include_once 'templates/head.php'; ?>
    <title>لوحة التحكم والتقارير</title>
    <!-- مكتبات CSS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-adapter-date-fns/dist/chartjs-adapter-date-fns.bundle.min.js"></script>
    <style>
        body { background-color: #f8f9fa; }
        .stat-card { transition: all 0.2s ease-in-out; }
        .stat-card:hover { transform: translateY(-4px); box-shadow: 0 0.5rem 1rem rgba(0,0,0,.15)!important; }
        .kpi-value { font-size: 2.5rem; font-weight: 700; color: #212529; }
        .kpi-label { font-size: 0.9rem; color: #6c757d; }
        .kpi-icon { font-size: 3.5rem; opacity: 0.1; position: absolute; left: 15px; top: 50%; transform: translateY(-50%); }
        .chart-container { position: relative; height: 350px; }
        .loading-overlay { position: absolute; inset: 0; background: rgba(255,255,255,0.7); display: flex; align-items: center; justify-content: center; z-index: 10; border-radius: .375rem; }
        
        .score { font-weight: bold; font-size: 1.1rem; padding: 0.25rem 0.5rem; border-radius: 0.25rem; color: #fff; }
        .score-high { background-color: var(--bs-success); }
        .score-medium { background-color: var(--bs-warning); color: #000 !important; }
        .score-low { background-color: var(--bs-danger); }

        @media print {
            body { background-color: #fff !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            .no-print { display: none !important; }
            .card { border: 1px solid #dee2e6 !important; box-shadow: none !important; }
            .container-fluid { max-width: 100% !important; margin: 0; padding: 0; }
            .tab-content .tab-pane { display: block !important; opacity: 1 !important; }
            .printable-title { text-align: center; margin-bottom: 20px; }
            .page-break { page-break-after: always; }
        }
    </style>
</head>
<body>
    <?php include_once 'templates/header.php'; ?>
    
    <main class="container-fluid mt-4 mb-5">
        
        <div class="card mb-4 no-print">
            <div class="card-body d-flex flex-wrap justify-content-between align-items-center p-2">
                <div class="d-flex align-items-center">
                    <i class="fas fa-chart-pie fa-2x text-primary me-3"></i>
                    <div><h4 class="mb-0">لوحة التحكم والتقارير</h4></div>
                </div>
                <div class="d-flex align-items-center gap-2 mt-2 mt-md-0">
                    <select id="branch-filter" class="form-select form-select-sm" style="width: 200px;"><option value="all">كل الفروع</option><?php foreach($branches as $branch): ?><option value="<?= $branch['branch_id'] ?>"><?= htmlspecialchars($branch['branch_name']) ?></option><?php endforeach; ?></select>
                    <div class="btn-group btn-group-sm" id="period-filter"><button type="button" class="btn btn-outline-secondary" data-period="day">اليوم</button><button type="button" class="btn btn-outline-secondary" data-period="week">7 أيام</button><button type="button" class="btn btn-outline-secondary active" data-period="month">30 يوم</button><button type="button" class="btn btn-outline-secondary" data-period="all">الكل</button></div>
                    <button class="btn btn-sm btn-light border" onclick="window.print();"><i class="fas fa-print me-1"></i> طباعة</button>
                </div>
            </div>
        </div>

        <div class="d-none d-print-block"><h2 class="printable-title" id="print-title">تقرير إحصائيات المهام</h2></div>

        <!-- Main Tabs -->
        <ul class="nav nav-tabs nav-fill mb-4 no-print" id="main-tabs" role="tablist">
            <li class="nav-item" role="presentation"><button class="nav-link active" id="dashboard-tab" data-bs-toggle="tab" data-bs-target="#dashboard-panel" type="button"><i class="fas fa-tachometer-alt me-2"></i>لوحة التحكم</button></li>
            <li class="nav-item" role="presentation"><button class="nav-link" id="reports-tab" data-bs-toggle="tab" data-bs-target="#reports-panel" type="button"><i class="fas fa-file-alt me-2"></i>التقارير المفصلة</button></li>
        </ul>

        <div class="tab-content" id="main-tabs-content">
            <!-- Dashboard Panel -->
            <div class="tab-pane fade show active" id="dashboard-panel" role="tabpanel">
                <div id="dashboard-content"><div class="loading-overlay"><div class="spinner-border text-primary" style="width: 3rem; height: 3rem;"></div></div></div>
            </div>
            <!-- Reports Panel -->
            <div class="tab-pane fade" id="reports-panel" role="tabpanel">
                <div class="card shadow-sm">
                    <div class="card-header no-print">
                        <ul class="nav nav-pills card-header-pills" id="reports-pills-tab">
                            <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#pills-all-tasks">التقرير الشامل</button></li>
                            <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#pills-performance">تقييم الأداء</button></li>
                        </ul>
                    </div>
                    <div class="card-body tab-content">
                        <div class="tab-pane fade show active" id="pills-all-tasks" role="tabpanel">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h5 class="mb-0 printable-title">كشف شامل للمهام</h5>
                                <button class="btn btn-sm btn-success no-print" id="export-excel-btn"><i class="fas fa-file-excel me-2"></i>تصدير إلى Excel</button>
                            </div>
                            <div class="table-responsive"><table id="tasks-table" class="table table-striped table-bordered w-100"><thead><tr><th>الرقم</th><th>العنوان</th><th>الفرع</th><th>الموظف</th><th>الحالة</th><th>الأولوية</th><th>الإنشاء</th><th>الاستحقاق</th></tr></thead><tbody></tbody></table></div>
                        </div>
                        <div class="tab-pane fade" id="pills-performance" role="tabpanel">
                             <h5 class="mb-3 printable-title">كشف تقييم أداء الموظفين</h5>
                            <div class="table-responsive"><table id="performance-table" class="table table-striped table-bordered w-100"><thead><tr><th>الموظف</th><th>المنجزة</th><th>قيد التنفيذ</th><th>المتأخرة</th><th>المعاد فتحها</th><th>التقييم</th></tr></thead><tbody></tbody></table></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Template for Dashboard Content -->
    <template id="dashboard-template">
        <div class="row g-4">
            <div class="col-xl-3 col-md-6"><div class="card shadow-sm stat-card"><div class="card-body"><div class="kpi-value" data-kpi="total_tasks">0</div><div class="kpi-label">إجمالي المهام</div><i class="fas fa-tasks kpi-icon"></i></div></div></div>
            <div class="col-xl-3 col-md-6"><div class="card shadow-sm stat-card"><div class="card-body"><div class="kpi-value" data-kpi="completed_tasks">0</div><div class="kpi-label">المهام المنجزة</div><i class="fas fa-check-circle kpi-icon"></i></div></div></div>
            <div class="col-xl-3 col-md-6"><div class="card shadow-sm stat-card"><div class="card-body"><div class="kpi-value" data-kpi="avg_completion_time">N/A</div><div class="kpi-label">متوسط وقت الإنجاز (أيام)</div><i class="fas fa-hourglass-half kpi-icon"></i></div></div></div>
            <div class="col-xl-3 col-md-6"><div class="card shadow-sm stat-card"><div class="card-body"><div class="kpi-value" data-kpi="on_time_completion_rate">0%</div><div class="kpi-label">الإنجاز في الوقت المحدد</div><i class="fas fa-calendar-check kpi-icon"></i></div></div></div>
        </div>
        <div class="row g-4 mt-2">
            <div class="col-lg-8"><div class="card shadow-sm h-100"><div class="card-header">انسياب المهام (المنشأة مقابل المنجزة)</div><div class="card-body chart-container"><canvas id="taskFlowChart"></canvas></div></div></div>
            <div class="col-lg-4"><div class="card shadow-sm h-100"><div class="card-header">المهام حسب الحالة</div><div class="card-body chart-container"><canvas id="statusChart"></canvas></div></div></div>
        </div>
    </template>
    
    <script src="https://code.jquery.com/jquery-3.7.0.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    
    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const branchFilter = document.getElementById('branch-filter');
        const periodFilter = document.getElementById('period-filter');
        const dashboardContent = document.getElementById('dashboard-content');
        const template = document.getElementById('dashboard-template');
        let charts = {};
        let dashboardData = null;
        let tasksTable = null;
        let performanceTable = null;

        const fetchDataAndRender = async () => {
            const branchId = branchFilter.value;
            const period = periodFilter.querySelector('.active').dataset.period;
            
            dashboardContent.innerHTML = '<div class="loading-overlay"><div class="spinner-border text-primary"></div></div>';
            if (tasksTable) { $('#tasks-table_processing').show(); }
            if (performanceTable) { $('#performance-table_processing').show(); }

            try {
                const response = await fetch(`api/dashboard_stats.php?branch_id=${branchId}&period=${period}&include_tasks=true&include_performance=true`);
                if (!response.ok) throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                const result = await response.json();
                if (!result.success) throw new Error(result.message || 'خطأ في جلب البيانات.');
                
                dashboardData = result.data;
                
                const content = template.content.cloneNode(true);
                dashboardContent.innerHTML = '';
                dashboardContent.appendChild(content);
                renderDashboard(dashboardData.dashboard);
                
                renderTasksTable(dashboardData.tasks_report);
                renderPerformanceTable(dashboardData.performance_report);

            } catch (error) {
                console.error('Dashboard Error:', error);
                dashboardContent.innerHTML = `<div class="alert alert-danger mx-3"><strong>فشل تحميل البيانات:</strong> ${error.message}</div>`;
            }
        };

        const renderDashboard = (data) => {
            if (!data || !data.kpis) return;
            document.querySelector('[data-kpi="total_tasks"]').textContent = data.kpis.total_tasks;
            document.querySelector('[data-kpi="completed_tasks"]').textContent = data.kpis.completed_tasks;
            document.querySelector('[data-kpi="avg_completion_time"]').textContent = data.kpis.avg_completion_time !== null ? parseFloat(data.kpis.avg_completion_time).toFixed(1) : 'N/A';
            document.querySelector('[data-kpi="on_time_completion_rate"]').textContent = `${parseFloat(data.kpis.on_time_completion_rate).toFixed(1)}%`;
            
            const branchName = branchFilter.options[branchFilter.selectedIndex].text;
            const periodName = periodFilter.querySelector('.active').textContent;
            document.getElementById('print-title').textContent = `تقرير المهام الشامل - ${branchName} (الفترة: ${periodName})`;
            
            renderLineChart('taskFlowChart', data.charts.task_flow);
            renderDoughnutChart('statusChart', data.charts.status_distribution);
        };

        const renderTasksTable = (tasks) => {
            if ($.fn.DataTable.isDataTable('#tasks-table')) {
                tasksTable.clear().rows.add(tasks || []).draw();
            } else {
                tasksTable = $('#tasks-table').DataTable({
                    data: tasks || [],
                    columns: [ { data: 'task_uid', render: (d,t,r) => `<a href="task_details.php?uid=${d}" target="_blank">${d}</a>` }, { data: 'title' }, { data: 'branch_name' }, { data: 'assignee_name', defaultContent: '<em>-</em>' }, { data: 'status' }, { data: 'priority' }, { data: 'created_at' }, { data: 'due_date', defaultContent: '<em>-</em>' } ],
                    language: { url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/ar.json' },
                    processing: true, serverSide: false, responsive: true, order: [[6, 'desc']]
                });
            }
        };

        const renderPerformanceTable = (employees) => {
            if ($.fn.DataTable.isDataTable('#performance-table')) {
                performanceTable.clear().rows.add(employees || []).draw();
            } else {
                performanceTable = $('#performance-table').DataTable({
                    data: employees || [],
                    columns: [
                        { data: 'full_name' },
                        { data: 'completed' },
                        { data: 'in_progress' },
                        { data: 'overdue' },
                        { data: 'reopened' },
                        { 
                            data: 'score',
                            render: function(data, type, row) {
                                let scoreClass = 'score-medium';
                                if (data >= 85) scoreClass = 'score-high';
                                if (data < 60) scoreClass = 'score-low';
                                return `<span class="score ${scoreClass}">${data.toFixed(1)} %</span>`;
                            }
                        }
                    ],
                    language: { url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/ar.json' },
                    processing: true, paging: true, info: true, searching: true,
                    order: [[5, 'desc']] // ترتيب حسب التقييم
                });
            }
        };
        
        const renderDoughnutChart = (canvasId, data) => {
            if (charts[canvasId]) charts[canvasId].destroy();
            const ctx = document.getElementById(canvasId).getContext('2d');
            charts[canvasId] = new Chart(ctx, { type: 'doughnut', data: { labels: data.labels, datasets: [{ data: data.values, backgroundColor: ['#0d6efd', '#198754', '#ffc107', '#dc3545', '#6c757d', '#0dcaf0'] }] }, options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } } });
        };

        const renderLineChart = (canvasId, data) => {
            if (charts[canvasId]) charts[canvasId].destroy();
            const ctx = document.getElementById(canvasId).getContext('2d');
            charts[canvasId] = new Chart(ctx, { type: 'line', data: { labels: data.labels, datasets: [ { label: 'المهام المنشأة', data: data.created, borderColor: '#0d6efd', fill: false, tension: 0.1 }, { label: 'المهام المنجزة', data: data.completed, borderColor: '#198754', fill: false, tension: 0.1 } ] }, options: { responsive: true, maintainAspectRatio: false, scales: { x: { type: 'time', time: { unit: 'day', tooltipFormat: 'yyyy-MM-dd' } }, y: { beginAtZero: true, ticks: { precision: 0 } } } } });
        };
        
        document.getElementById('export-excel-btn').addEventListener('click', () => {
            if (!dashboardData || !dashboardData.tasks_report) { alert('لا توجد بيانات للتصدير.'); return; }
            const headers = ['الرقم المرجعي', 'العنوان', 'الفرع', 'الموظف الرئيسي', 'الحالة', 'الأولوية', 'تاريخ الإنشاء', 'تاريخ الاستحقاق'];
            let csvContent = "data:text/csv;charset=utf-8,\uFEFF" + headers.join(",") + "\n";
            dashboardData.tasks_report.forEach(row => {
                const rowData = [row.task_uid, `"${(row.title || '').replace(/"/g, '""')}"`, row.branch_name || '', row.assignee_name || '', row.status, row.priority, row.created_at, row.due_date || ''];
                csvContent += rowData.join(",") + "\n";
            });
            const encodedUri = encodeURI(csvContent);
            const link = document.createElement("a");
            link.setAttribute("href", encodedUri);
            link.setAttribute("download", `report_${new Date().toISOString().slice(0,10)}.csv`);
            document.body.appendChild(link); link.click(); document.body.removeChild(link);
        });

        branchFilter.addEventListener('change', fetchDataAndRender);
        periodFilter.addEventListener('click', (e) => {
            if (e.target.tagName === 'BUTTON') {
                periodFilter.querySelector('.active').classList.remove('active');
                e.target.classList.add('active');
                fetchDataAndRender();
            }
        });
        
        fetchDataAndRender();
    });
    </script>
</body>
</html>