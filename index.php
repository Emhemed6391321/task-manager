<?php
// الخطوة 1: بدء تشغيل التطبيق
require_once 'bootstrap.php';

// الخطوة 2: جلب البيانات الأولية للصفحة (مثل الفروع)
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
    <title>إدارة المهام</title>
    <style>
        /* أنماط التصميم الجديد */
        .main-content { transition: margin-right 0.3s; }
        .sidebar { 
            position: fixed; 
            top: 0; 
            right: 0; 
            bottom: 0; 
            width: 340px; 
            background-color: #fff; 
            border-left: 1px solid #dee2e6; 
            z-index: 1040; 
            transform: translateX(100%); 
            transition: transform 0.3s ease-in-out; 
            padding-top: 56px; /* Adjust based on navbar height */
        }
        .sidebar.open { transform: translateX(0); }
        body.sidebar-open .main-content { 
            margin-right: 340px; 
        }
        @media (max-width: 992px) {
             body.sidebar-open .main-content { margin-right: 0; }
        }
        .sidebar .list-group-item { border-right: 3px solid transparent; }
        .sidebar .list-group-item:hover { background-color: #f8f9fa; }
        
        /* أنماط عرض خطوات المهمة */
        .task-steps-preview { font-size: 0.8rem; }
        .task-steps-preview .form-check-label { 
            display: -webkit-box;
            -webkit-line-clamp: 1;
            -webkit-box-orient: vertical;  
            overflow: hidden;
            text-overflow: ellipsis;
        }
    </style>
</head>
<body id="page-body">
    <?php include_once 'templates/header.php'; ?>
    
    <!-- Sidebar for Comments -->
    <div id="comments-sidebar" class="sidebar shadow-lg">
        <div class="d-flex justify-content-between align-items-center p-3 border-bottom bg-light">
            <h5 class="mb-0"><i class="fas fa-inbox me-2"></i>أحدث التعليقات</h5>
            <button class="btn-close" id="close-sidebar-btn" aria-label="Close"></button>
        </div>
        <div id="sidebar-comments-list" class="list-group list-group-flush" style="overflow-y: auto;">
            <div class="text-center p-5"><div class="spinner-border spinner-border-sm"></div></div>
        </div>
    </div>

    <div class="main-content">
        <main class="container-fluid mt-4 mb-5 px-4">
            <!-- Toolbar -->
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 pb-2 border-bottom">
                <div class="d-flex align-items-center">
                    <i class="fas fa-tasks fa-2x text-primary me-3"></i>
                    <div>
                        <h2 class="mb-0">قائمة المهام</h2>
                        <p class="text-muted mb-0">متابعة وعرض المهام الحالية.</p>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 mt-2 mt-md-0">
                    <button class="btn btn-sm btn-outline-secondary" id="toggle-comments-sidebar" title="عرض التعليقات الجديدة">
                        <i class="fas fa-comments"></i> التعليقات
                    </button>
                    <div class="btn-group view-switcher" role="group">
                        <button type="button" class="btn btn-sm btn-outline-secondary active" id="list-view-btn" title="عرض شبكي"><i class="fas fa-th-large"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="kanban-view-btn" title="عرض كانبان"><i class="fas fa-columns"></i></button>
                    </div>
                    <?php if (can_create_tasks()): ?>
                        <a href="create_task.php" class="btn btn-sm btn-primary"><i class="fas fa-plus"></i> مهمة جديدة</a>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Filters -->
            <div class="card mb-4 shadow-sm">
                <div class="card-body p-2">
                    <form id="filter-form" class="row g-2 align-items-center">
                        <div class="col-lg-3 col-md-6"><input type="text" class="form-control form-control-sm" name="search" id="search-input" placeholder="بحث في العنوان، الوصف، أو الرقم..."></div>
                        <div class="col-lg-2 col-md-6"><select id="branch-filter" name="branch_id" class="form-select form-select-sm"><option value="">كل الفروع</option><?php foreach($branches as $branch): ?><option value="<?= $branch['branch_id'] ?>"><?= htmlspecialchars($branch['branch_name']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-lg-2 col-md-6"><select id="employee-filter" name="employee_id" class="form-select form-select-sm" disabled><option value="">كل الموظفين</option></select></div>
                        <div class="col-lg-2 col-md-6"><select id="status-filter" name="status" class="form-select form-select-sm"><option value="">كل الحالات</option><option value="جديدة">جديدة</option><option value="قيد التنفيذ">قيد التنفيذ</option><option value="منجزة">منجزة</option><option value="معلقة">معلقة</option><option value="ملغاة">ملغاة</option></select></div>
                        <div class="col-lg-3 col-md-12 d-flex gap-2"><button type="submit" class="btn btn-sm btn-primary w-100">فلترة</button><button type="reset" class="btn btn-sm btn-outline-secondary w-100">إعادة تعيين</button></div>
                    </form>
                </div>
            </div>
            
            <!-- حاوية عرض الشبكة -->
            <div id="list-view-container">
                <div id="tasks-container" class="row">
                    <div class="col-12 text-center p-5"><div class="spinner-border text-primary" style="width: 3rem; height: 3rem;"></div></div>
                </div>
            </div>

            <!-- حاوية عرض كانبان -->
            <div id="kanban-view-container" class="d-none">
                <div id="kanban-board-container" class="kanban-board">
                    <div class="col-12 text-center p-5"><div class="spinner-border text-primary" style="width: 3rem; height: 3rem;"></div></div>
                </div>
            </div>
        </main>
    </div>
    
    <?php include_once 'templates/footer.php'; ?>
    <script src="assets/js/main.js"></script>
</body>
</html>