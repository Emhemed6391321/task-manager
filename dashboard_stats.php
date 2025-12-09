<?php
// /task-manager/api/dashboard_stats.php

require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

if (!function_exists('isAdmin') || !isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'غير مصرح لك بالوصول.']);
    exit;
}

try {
    global $pdo;

    // --- فلترة البيانات ---
    $branchId = $_GET['branch_id'] ?? 'all';
    $period = $_GET['period'] ?? 'month';
    $includeTasks = isset($_GET['include_tasks']);
    $includePerformance = isset($_GET['include_performance']);

    $params = [];
    $whereClauses = [];
    if ($branchId !== 'all' && filter_var($branchId, FILTER_VALIDATE_INT)) {
        $whereClauses[] = "t.branch_id = :branch_id";
        $params[':branch_id'] = $branchId;
    }
    switch ($period) {
        case 'day': $whereClauses[] = "t.created_at >= CURDATE()"; break;
        case 'week': $whereClauses[] = "t.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)"; break;
        case 'month': $whereClauses[] = "t.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)"; break;
    }
    $whereSql = count($whereClauses) > 0 ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

    // تهيئة مصفوفات البيانات
    $dashboard_data = [];
    $tasks_report = [];
    $performance_report = [];

    // --- 1. جلب بيانات لوحة التحكم ---
    $stmt = $pdo->prepare("
        SELECT 
            t.status, t.priority, t.created_at, t.due_date,
            (SELECT tsh.changed_at FROM task_status_history tsh WHERE tsh.task_id = t.task_id AND tsh.new_status = 'منجزة' ORDER BY tsh.changed_at DESC LIMIT 1) AS completion_date
        FROM tasks t
        $whereSql
    ");
    $stmt->execute($params);
    $analysis_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // معالجة بيانات لوحة التحكم (Dashboard)
    $kpis = ['total_tasks' => count($analysis_results), 'completed_tasks' => 0, 'on_time_tasks' => 0, 'total_completion_days' => 0];
    $charts = [
        'status_distribution' => array_fill_keys(['جديدة', 'قيد التنفيذ', 'معلّقة', 'منجزة', 'مغلقة'], 0),
        'priority_distribution' => array_fill_keys(['عالية', 'متوسطة', 'منخفضة'], 0),
        'task_flow' => [],
    ];
    $task_flow_temp = [];

    foreach($analysis_results as $row) {
        if ($row['status'] === 'منجزة') {
            $kpis['completed_tasks']++;
            if ($row['completion_date'] && $row['due_date'] && $row['completion_date'] <= $row['due_date']) { $kpis['on_time_tasks']++; }
            if ($row['completion_date']) { $kpis['total_completion_days'] += (new DateTime($row['created_at']))->diff(new DateTime($row['completion_date']))->days; }
        }
        if (isset($charts['status_distribution'][$row['status']])) $charts['status_distribution'][$row['status']]++;
        if (isset($charts['priority_distribution'][$row['priority']])) $charts['priority_distribution'][$row['priority']]++;
        
        $created_date = date('Y-m-d', strtotime($row['created_at']));
        $task_flow_temp[$created_date]['created'] = ($task_flow_temp[$created_date]['created'] ?? 0) + 1;
        if ($row['completion_date']) {
            $completed_date = date('Y-m-d', strtotime($row['completion_date']));
            $task_flow_temp[$completed_date]['completed'] = ($task_flow_temp[$completed_date]['completed'] ?? 0) + 1;
        }
    }

    $kpis['avg_completion_time'] = ($kpis['completed_tasks'] > 0) ? $kpis['total_completion_days'] / $kpis['completed_tasks'] : null;
    $kpis['on_time_completion_rate'] = ($kpis['completed_tasks'] > 0) ? ($kpis['on_time_tasks'] / $kpis['completed_tasks']) * 100 : 0;
    
    $charts['status_distribution'] = ['labels' => array_keys($charts['status_distribution']), 'values' => array_values($charts['status_distribution'])];
    $charts['priority_distribution'] = ['labels' => array_keys($charts['priority_distribution']), 'values' => array_values($charts['priority_distribution'])];
    
    ksort($task_flow_temp);
    $charts['task_flow'] = ['labels' => [], 'created' => [], 'completed' => []];
    foreach($task_flow_temp as $date => $counts) {
        $charts['task_flow']['labels'][] = $date;
        $charts['task_flow']['created'][] = $counts['created'] ?? 0;
        $charts['task_flow']['completed'][] = $counts['completed'] ?? 0;
    }
    
    $dashboard_data = ['kpis' => $kpis, 'charts' => $charts];

    // --- 2. جلب التقرير الشامل (إذا طُلب) ---
    if ($includeTasks) {
        $report_stmt = $pdo->prepare("
            SELECT t.task_uid, t.title, b.branch_name, e_assign.full_name as assignee_name, t.status, t.priority, DATE(t.created_at) as created_at, t.due_date
            FROM tasks t
            LEFT JOIN Branches b ON t.branch_id = b.branch_id
            LEFT JOIN task_assignments ta ON t.task_id = ta.task_id AND ta.assignment_type = 'main_assignee'
            LEFT JOIN Employees e_assign ON ta.employee_id = e_assign.employee_id
            $whereSql ORDER BY t.created_at DESC
        ");
        $report_stmt->execute($params);
        $tasks_report = $report_stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // --- 3. جلب وحساب تقرير تقييم الأداء (إذا طُلب) ---
    if ($includePerformance) {
        $perf_params = $params; // استخدام نفس الفلاتر
        
        $perf_stmt = $pdo->prepare("
            SELECT
                e.employee_id,
                e.full_name,
                t.task_id,
                t.status,
                t.due_date,
                (SELECT COUNT(*) FROM task_status_history th WHERE th.task_id = t.task_id AND th.new_status = 'قيد التنفيذ' AND th.old_status = 'منجزة') as reopened_count
            FROM Employees e
            JOIN task_assignments ta ON e.employee_id = ta.employee_id
            JOIN tasks t ON ta.task_id = t.task_id
            $whereSql 
            AND e.is_active = 1
        ");
        $perf_stmt->execute($perf_params);
        $all_assigned_tasks = $perf_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $employeePerformance = [];

        foreach ($all_assigned_tasks as $task) {
            $empId = $task['employee_id'];
            if (!isset($employeePerformance[$empId])) {
                $employeePerformance[$empId] = [
                    'full_name' => $task['full_name'],
                    'completed' => 0, 'in_progress' => 0, 'overdue' => 0, 'reopened' => 0
                ];
            }

            if ($task['status'] === 'منجزة') $employeePerformance[$empId]['completed']++;
            if (in_array($task['status'], ['جديدة', 'قيد التنفيذ', 'معلّقة'])) $employeePerformance[$empId]['in_progress']++;
            if ($task['due_date'] < date('Y-m-d') && in_array($task['status'], ['جديدة', 'قيد التنفيذ', 'معلّقة'])) $employeePerformance[$empId]['overdue']++;
            if ($task['reopened_count'] > 0) {
                // نستخدم task_id لضمان عدم جمع نفس المهمة المعاد فتحها عدة مرات
                if (!isset($employeePerformance[$empId]['reopened_tasks'][$task['task_id']])) {
                    $employeePerformance[$empId]['reopened'] += $task['reopened_count'];
                    $employeePerformance[$empId]['reopened_tasks'][$task['task_id']] = true;
                }
            }
        }

        foreach ($employeePerformance as &$employee) {
            $score = 0;
            $totalTasks = $employee['completed'] + $employee['in_progress'] + $employee['overdue'];
            if ($totalTasks > 0) {
                $score += $employee['completed'] * 5;
                $score -= $employee['overdue'] * 3;
                $score -= $employee['reopened'] * 5;
            }
            $potential_score = $totalTasks * 5;
            $employee['score'] = ($potential_score > 0) ? max(0, min(100, ($score / $potential_score) * 100)) : 0;
            unset($employee['reopened_tasks']); // إزالة المصفوفة المساعدة
        }
        $performance_report = array_values($employeePerformance);
    }
    
    // --- إرسال الاستجابة النهائية ---
    echo json_encode(['success' => true, 'data' => [
        'dashboard' => $dashboard_data,
        'tasks_report' => $tasks_report,
        'performance_report' => $performance_report
    ]]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'خطأ في قاعدة البيانات.', 'debug' => $e->getMessage()]);
}
?>