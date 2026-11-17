
<?php  
session_start();  
require_once 'database.php';  
requireRole(1);  

// د فلټر پیرامیټرې  
$allowed_types = ['students','attendance','fees','teachers','books','financial','salary'];
$report_type = isset($_GET['type']) && in_array($_GET['type'], $allowed_types) ? $_GET['type'] : 'students';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-01');  
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');  
$class_filter = isset($_GET['class']) ? $_GET['class'] : '';  

// د نیټو اعتبار (که ناسمه نیټه راغله، اصلي ډیفالټ ته بیرته راګرځي)
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from) || !checkdate((int)substr($date_from,5,2), (int)substr($date_from,8,2), (int)substr($date_from,0,4))) {
    $date_from = date('Y-m-01');
}
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to) || !checkdate((int)substr($date_to,5,2), (int)substr($date_to,8,2), (int)substr($date_to,0,4))) {
    $date_to = date('Y-m-d');
}

$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;  
if($page < 1) $page = 1;
$per_page = 50;  

// د ټولګیو لیست  
$classes_list = [];  
$classes_data = $pdo->query("SELECT class_name FROM classes ORDER BY   
    FIELD(class_name, 'امادګی', 'لومړی', 'دوهم', 'دریم', 'څلورم', 'پنځم', 'شپږم', 'اووم', 'اتم', 'نهم', 'لسم', 'یوولسم', 'دولسم')")->fetchAll();  
foreach($classes_data as $c) {  
    $classes_list[] = $c['class_name'];  
}  

// ========== زده کونکي ==========  
$students_report = [];  
if($report_type == 'students') {  
    $sql = "SELECT s.student_id, s.roll_no, s.parent_phone, u.username, u.full_name, u.is_active, c.class_name, sec.section_name  
            FROM student s   
            JOIN users u ON s.user_id = u.users_id  
            LEFT JOIN classes c ON s.class_id = c.class_id  
            LEFT JOIN sections sec ON s.section_id = sec.section_id";  
    $params = [];  
    if($class_filter != '') {  
        $sql .= " WHERE c.class_name = ?";  
        $params[] = $class_filter;  
    }  
    $sql .= " ORDER BY FIELD(c.class_name, 'امادګی', 'لومړی', 'دوهم', 'دریم', 'څلورم', 'پنځم', 'شپږم', 'اووم', 'اتم', 'نهم', 'لسم', 'یوولسم', 'دولسم'), s.roll_no";  
    $stmt = $pdo->prepare($sql);  
    $stmt->execute($params);  
    $students_report = $stmt->fetchAll();  
}  

// ========== حاضري ==========  
$attendance_report = [];  
$total_present = $total_absent = $total_late = $total_leave = 0;  
$monthly_summary = [];  
$total_records = 0;  
$total_pages = 0;  

if($report_type == 'attendance') {  
    $count_sql = "SELECT COUNT(*) FROM attendance_student a  
                  JOIN student s ON a.student_id = s.student_id  
                  LEFT JOIN classes c ON s.class_id = c.class_id  
                  WHERE a.attendance_date BETWEEN ? AND ?";  
    $count_params = [$date_from, $date_to];  
    if($class_filter != '') {  
        $count_sql .= " AND c.class_name = ?";  
        $count_params[] = $class_filter;  
    }  
    $count_stmt = $pdo->prepare($count_sql);  
    $count_stmt->execute($count_params);  
    $total_records = (int)$count_stmt->fetchColumn();  
    $total_pages = (int)ceil($total_records / $per_page);  
    if($total_pages > 0 && $page > $total_pages) $page = $total_pages;
    $offset = ($page - 1) * $per_page;  

    $sql = "SELECT a.*, s.roll_no, u.full_name, c.class_name, sec.section_name  
            FROM attendance_student a  
            JOIN student s ON a.student_id = s.student_id  
            JOIN users u ON s.user_id = u.users_id  
            LEFT JOIN classes c ON s.class_id = c.class_id  
            LEFT JOIN sections sec ON s.section_id = sec.section_id  
            WHERE a.attendance_date BETWEEN ? AND ?";  
    $params = [$date_from, $date_to];  
    if($class_filter != '') {  
        $sql .= " AND c.class_name = ?";  
        $params[] = $class_filter;  
    }  
    $sql .= " ORDER BY a.attendance_date DESC, s.roll_no ASC LIMIT ? OFFSET ?";  
    $stmt = $pdo->prepare($sql);  
    $idx = 0;  
    $stmt->bindValue(++$idx, $params[0]);  
    $stmt->bindValue(++$idx, $params[1]);  
    if($class_filter != '') {  
        $stmt->bindValue(++$idx, $params[2]);  
    }  
    $stmt->bindValue(++$idx, (int)$per_page, PDO::PARAM_INT);  
    $stmt->bindValue(++$idx, (int)$offset, PDO::PARAM_INT);  
    $stmt->execute();  
    $attendance_report = $stmt->fetchAll();  

    $sum_sql = "SELECT a.status, COUNT(*) as cnt  
                FROM attendance_student a  
                JOIN student s ON a.student_id = s.student_id  
                LEFT JOIN classes c ON s.class_id = c.class_id  
                WHERE a.attendance_date BETWEEN ? AND ?";  
    $sum_params = [$date_from, $date_to];  
    if($class_filter != '') {  
        $sum_sql .= " AND c.class_name = ?";  
        $sum_params[] = $class_filter;  
    }  
    $sum_sql .= " GROUP BY a.status";  
    $sum_stmt = $pdo->prepare($sum_sql);  
    $sum_stmt->execute($sum_params);  
    $status_counts = $sum_stmt->fetchAll(PDO::FETCH_KEY_PAIR);  
    $total_present = $status_counts['Present'] ?? 0;  
    $total_absent  = $status_counts['Absent'] ?? 0;  
    $total_late    = $status_counts['Late'] ?? 0;  
    $total_leave   = $status_counts['Leave'] ?? 0;  

    $monthly_sql = "SELECT YEAR(a.attendance_date) as year, MONTH(a.attendance_date) as month,  
                           SUM(CASE WHEN a.status='Present' THEN 1 ELSE 0 END) as present,  
                           SUM(CASE WHEN a.status='Absent' THEN 1 ELSE 0 END) as absent,  
                           SUM(CASE WHEN a.status='Late' THEN 1 ELSE 0 END) as late,  
                           SUM(CASE WHEN a.status='Leave' THEN 1 ELSE 0 END) as leave_count,  
                           COUNT(*) as total  
                    FROM attendance_student a  
                    JOIN student s ON a.student_id = s.student_id  
                    LEFT JOIN classes c ON s.class_id = c.class_id  
                    WHERE a.attendance_date BETWEEN ? AND ?";  
    $monthly_params = [$date_from, $date_to];  
    if($class_filter != '') {  
        $monthly_sql .= " AND c.class_name = ?";  
        $monthly_params[] = $class_filter;  
    }  
    $monthly_sql .= " GROUP BY YEAR(a.attendance_date), MONTH(a.attendance_date)  
                      ORDER BY year DESC, month DESC";  
    $monthly_stmt = $pdo->prepare($monthly_sql);  
    $monthly_stmt->execute($monthly_params);  
    $monthly_summary = $monthly_stmt->fetchAll();  
}  

// ========== فیس راپور ==========  
$fees_report = [];  
$total_fees = $total_paid_fees = $pending_fees = 0;  
if($report_type == 'fees') {  
    $sql = "SELECT f.*, s.student_id, s.roll_no, u.full_name, c.class_name, sec.section_name  
            FROM fees f  
            JOIN student s ON f.student_id = s.student_id  
            JOIN users u ON s.user_id = u.users_id  
            LEFT JOIN classes c ON s.class_id = c.class_id  
            LEFT JOIN sections sec ON s.section_id = sec.section_id WHERE 1=1";  
    $params = [];  
    if($class_filter != '') {  
        $sql .= " AND c.class_name = ?";  
        $params[] = $class_filter;  
    }  
    $sql .= " ORDER BY FIELD(c.class_name, 'امادګی', 'لومړی', 'دوهم', 'دریم', 'څلورم', 'پنځم', 'شپږم', 'اووم', 'اتم', 'نهم', 'لسم', 'یوولسم', 'دولسم'), s.roll_no";  
    $stmt = $pdo->prepare($sql);  
    $stmt->execute($params);  
    $fees_report = $stmt->fetchAll();  

    $fee_ids = array_column($fees_report, 'fee_id');  
    if(count($fee_ids) > 0) {  
        $in_query = str_repeat('?,', count($fee_ids)-1) . '?';  
        $paid_sql = "SELECT COALESCE(SUM(amount_paid),0) FROM fees_payment WHERE fee_id IN ($in_query)";  
        $paid_stmt = $pdo->prepare($paid_sql);  
        $paid_stmt->execute($fee_ids);  
        $total_paid_fees = $paid_stmt->fetchColumn();  
    }  
    foreach($fees_report as $fee) $total_fees += $fee['fee_amount'];  
    $pending_fees = $total_fees - $total_paid_fees;  
}  

// ========== استادان ==========  
$teachers_report = [];  
if($report_type == 'teachers') {  
    $stmt = $pdo->query("SELECT s.*, u.username, u.full_name, u.is_active, s.firstname, s.lastname  
                         FROM staff s LEFT JOIN users u ON s.staff_id = u.staff_id ORDER BY s.firstname, s.lastname");  
    $teachers_report = $stmt->fetchAll();  
}  

// ========== کتابونه ==========  
$books_report = [];  
$total_books = 0;  
if($report_type == 'books') {  
    $stmt = $pdo->query("SELECT * FROM books ORDER BY title ASC");  
    $books_report = $stmt->fetchAll();  
    foreach($books_report as $book) $total_books += $book['quantity'];  
}  

// ========== مالي راپور ==========  
$total_income = $total_expense = $net_profit = 0;  
$expense_categories = [];  
if($report_type == 'financial') {  
    $income_sql = "SELECT COALESCE(SUM(amount),0) as total FROM income WHERE income_date BETWEEN ? AND ?";  
    $income_stmt = $pdo->prepare($income_sql);  
    $income_stmt->execute([$date_from, $date_to]);  
    $total_income = $income_stmt->fetchColumn() ?: 0;  

    $expense_sql = "SELECT COALESCE(SUM(amount),0) as total FROM expenses WHERE expense_date BETWEEN ? AND ?";  
    $expense_stmt = $pdo->prepare($expense_sql);  
    $expense_stmt->execute([$date_from, $date_to]);  
    $total_expense = $expense_stmt->fetchColumn() ?: 0;  

    $cat_sql = "SELECT title as category, SUM(amount) as total FROM expenses WHERE expense_date BETWEEN ? AND ? GROUP BY title ORDER BY total DESC";  
    $cat_stmt = $pdo->prepare($cat_sql);  
    $cat_stmt->execute([$date_from, $date_to]);  
    $expense_categories = $cat_stmt->fetchAll();  

    $net_profit = $total_income - $total_expense;  
}  

// ========== معاش راپور (اصلاح شوی) ==========  
$salary_report = [];  
$total_base_salary = 0;  
if($report_type == 'salary') {  
    // د نوم له مخې ترتیب شوی  
    $sql = "SELECT s.staff_id, s.firstname, s.lastname, s.position, COALESCE(bs.base_salary, 0) as base_salary  
            FROM staff s  
            LEFT JOIN (  
                SELECT staff_id, base_salary, effective_date  
                FROM staff_base_salary  
                WHERE effective_date = (SELECT MAX(effective_date) FROM staff_base_salary sb2 WHERE sb2.staff_id = staff_base_salary.staff_id)  
            ) bs ON s.staff_id = bs.staff_id  
            ORDER BY s.firstname, s.lastname";  
    $stmt = $pdo->query($sql);  
    $salary_report = $stmt->fetchAll();  
    foreach($salary_report as $s) $total_base_salary += $s['base_salary'];  
}  
?>  
<!DOCTYPE html>  
<html lang="ps" dir="rtl">  
<head>  
    <meta charset="UTF-8">  
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">  
    <title>راپورونه | د ښوونځي مدیریت</title>  
    <!-- Fonts & Icons -->  
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap" rel="stylesheet">  
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css" rel="stylesheet">  
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">  
    <style>  
        * {  
            margin: 0;  
            padding: 0;  
            box-sizing: border-box;  
        }  

        body {  
            background: radial-gradient(circle at 10% 20%, rgba(245, 248, 255, 1) 0%, rgba(230, 240, 255, 1) 100%);  
            font-family: 'Inter', 'Segoe UI', system-ui, sans-serif;  
            padding: 0 0 40px 0;  
            min-height: 100vh;  
        }  

        /* Modern Glass Navbar */  
        .navbar-glass {  
            background: rgba(15, 35, 55, 0.85);  
            backdrop-filter: blur(12px);  
            box-shadow: 0 8px 20px rgba(0,0,0,0.1);  
            border-bottom: 1px solid rgba(255,255,255,0.2);  
        }  
        .navbar-brand {  
            font-weight: 800;  
            font-size: 1.6rem;  
            letter-spacing: -0.5px;  
            background: linear-gradient(135deg, #FFF, #B0D4FF);  
            -webkit-background-clip: text;  
            background-clip: text;  
            color: transparent;  
        }  
        .btn-soft {  
            background: rgba(255,255,255,0.15);  
            backdrop-filter: blur(4px);  
            border: 1px solid rgba(255,255,255,0.3);  
            color: white;  
            transition: all 0.2s;  
        }  
        .btn-soft:hover {  
            background: white;  
            color: #1e4663;  
            transform: scale(1.02);  
        }  

        /* Main Container */  
        .container-custom {  
            max-width: 1600px;  
            margin: 0 auto;  
            padding: 1.5rem;  
        }  

        /* Glass Cards */  
        .glass-card {  
            background: rgba(255, 255, 255, 0.75);  
            backdrop-filter: blur(10px);  
            border-radius: 32px;  
            box-shadow: 0 20px 35px -12px rgba(0, 0, 0, 0.1), 0 1px 1px rgba(255,255,255,0.5) inset;  
            padding: 1.5rem;  
            margin-bottom: 2rem;  
            transition: all 0.3s ease;  
            border: 1px solid rgba(255,255,255,0.6);  
        }  
        .glass-card:hover {  
            transform: translateY(-4px);  
            box-shadow: 0 25px 45px -12px rgba(0, 0, 0, 0.2);  
            background: rgba(255, 255, 255, 0.85);  
        }  

        /* Tabs - Premium */  
        .tabs-premium {  
            gap: 12px;  
            flex-wrap: wrap;  
            margin-bottom: 2rem;  
        }  
        .tabs-premium .nav-link {  
            background: rgba(255,255,255,0.6);  
            backdrop-filter: blur(4px);  
            border-radius: 60px;  
            padding: 10px 24px;  
            font-weight: 600;  
            color: #1f3a4b;  
            border: none;  
            transition: 0.2s;  
            font-size: 0.95rem;  
        }  
        .tabs-premium .nav-link i {  
            margin-left: 8px;  
            font-size: 1rem;  
        }  
        .tabs-premium .nav-link:hover {  
            background: white;  
            transform: scale(1.02);  
            box-shadow: 0 5px 12px rgba(0,0,0,0.05);  
        }  
        .tabs-premium .nav-link.active {  
            background: linear-gradient(105deg, #1f6392, #0d3b57);  
            color: white;  
            box-shadow: 0 10px 20px -5px rgba(13,59,87,0.4);  
        }  

        /* Filter form */  
        .filter-glass {  
            background: rgba(255,255,255,0.65);  
            backdrop-filter: blur(8px);  
            border-radius: 48px;  
            padding: 1rem 1.8rem;  
            margin-bottom: 2rem;  
            border: 1px solid rgba(255,255,255,0.8);  
        }  
        .form-premium {  
            border-radius: 60px;  
            border: 1px solid #cbdbe2;  
            padding: 0.7rem 1.2rem;  
            background: white;  
            transition: 0.2s;  
        }  
        .form-premium:focus {  
            border-color: #1f6392;  
            box-shadow: 0 0 0 3px rgba(31,99,146,0.2);  
            outline: none;  
        }  
        .btn-grad {  
            background: linear-gradient(95deg, #1f6392, #0d3b57);  
            border: none;  
            border-radius: 60px;  
            padding: 0.7rem 1.2rem;  
            font-weight: 600;  
            color: white;  
            transition: 0.2s;  
        }  
        .btn-grad:hover {  
            transform: scale(1.02);  
            box-shadow: 0 8px 20px rgba(13,59,87,0.3);  
        }  

        /* Stat Boxes */  
        .stat-premium {  
            background: white;  
            border-radius: 30px;  
            padding: 1.3rem 0.8rem;  
            text-align: center;  
            transition: all 0.25s;  
            box-shadow: 0 12px 25px -10px rgba(0,0,0,0.05);  
            border: 1px solid rgba(0,0,0,0.03);  
            height: 100%;  
        }  
        .stat-premium i {  
            font-size: 2.5rem;  
            background: linear-gradient(135deg, #1f6392, #4ba0c9);  
            -webkit-background-clip: text;  
            background-clip: text;  
            color: transparent;  
            margin-bottom: 10px;  
        }  
        .stat-premium h3 {  
            font-size: 2rem;  
            font-weight: 800;  
            margin: 10px 0 5px;  
            color: #1f3a4b;  
        }  
        .stat-premium p {  
            color: #5e7a93;  
            font-weight: 500;  
        }  
        .stat-premium:hover {  
            transform: translateY(-5px);  
            box-shadow: 0 20px 30px -12px rgba(0,0,0,0.15);  
        }  

        /* Tables */  
        .table-wrapper {  
            overflow-x: auto;  
            border-radius: 24px;  
            background: white;  
            box-shadow: 0 4px 12px rgba(0,0,0,0.03);  
        }  
        .table-premium {  
            width: 100%;  
            border-collapse: collapse;  
            font-size: 0.9rem;  
        }  
        .table-premium th {  
            background: #f0f5fa;  
            padding: 14px 12px;  
            font-weight: 700;  
            color: #1e4663;  
            border-bottom: 2px solid #dce5ef;  
            text-align: right;  
        }  
        .table-premium td {  
            padding: 12px;  
            border-bottom: 1px solid #eef2f8;  
            vertical-align: middle;  
        }  
        .table-premium tr:last-child td {  
            border-bottom: none;  
        }  
        .table-premium tr:hover td {  
            background: #f8fbfe;  
        }  

        /* Badges */  
        .badge-glossy {  
            padding: 5px 14px;  
            border-radius: 40px;  
            font-weight: 600;  
            font-size: 0.75rem;  
            display: inline-block;  
        }  
        .badge-success { background: #2b9348; color: white; }  
        .badge-danger { background: #e63946; color: white; }  
        .badge-warning { background: #ffb703; color: #2b2d42; }  
        .badge-info { background: #4a9eff; color: white; }  

        /* Pagination */  
        .pagination-premium .page-link {  
            border-radius: 50px;  
            margin: 0 5px;  
            border: 1px solid #dee2e6;  
            color: #1e4663;  
            font-weight: 500;  
        }  
        .pagination-premium .page-item.active .page-link {  
            background: #1f6392;  
            border-color: #1f6392;  
            color: white;  
        }  

        /* Responsive */  
        @media (max-width: 768px) {  
            .container-custom { padding: 1rem; }  
            .glass-card { padding: 1rem; }  
            .tabs-premium .nav-link { padding: 6px 16px; font-size: 0.8rem; }  
            .stat-premium h3 { font-size: 1.4rem; }  
            .table-premium th, .table-premium td { padding: 8px 6px; font-size: 0.75rem; }  
            .filter-glass { padding: 1rem; border-radius: 28px; }  
        }  

        @media print {  
            .no-print, .navbar-glass, .tabs-premium, .filter-glass, .btn, .pagination-premium { display: none !important; }  
            body { background: white; }  
            .glass-card { background: white; backdrop-filter: none; box-shadow: none; border: 1px solid #ccc; }  
            .table-premium th { background: #eee; }  
        }  
    </style>  
</head>  
<body>  

<!-- Glass Navbar -->  
<nav class="navbar navbar-glass no-print">  
    <div class="container-fluid px-4">  
        <a class="navbar-brand" href="admin_dashboard.php">  
            <i class="fas fa-graduation-cap"></i> ښوونځی پلس  
        </a>  
        <div class="d-flex gap-2">  
            <button onclick="window.print()" class="btn btn-soft btn-sm rounded-pill px-3">  
                <i class="fas fa-print me-1"></i> چاپ  
            </button>  
            <a href="admin_dashboard.php" class="btn btn-soft btn-sm rounded-pill px-3">  
                <i class="fas fa-arrow-right me-1"></i> بیرته  
            </a>  
        </div>  
    </div>  
</nav>  

<div class="container-custom">  
    <div class="d-flex justify-content-between align-items-center flex-wrap mb-4">  
        <h2 class="fw-bold" style="color: #0d3b57;">  
            <i class="fas fa-chart-simple me-2"></i> د راپورونو مرکز  
        </h2>  
    </div>  

    <!-- Tabs -->  
    <ul class="nav tabs-premium no-print">  
        <li class="nav-item"><a class="nav-link <?php echo ($report_type=='fees')?'active':''; ?>" href="?type=fees"><i class="fas fa-dollar-sign"></i> فیس</a></li>  
        <li class="nav-item"><a class="nav-link <?php echo ($report_type=='teachers')?'active':''; ?>" href="?type=teachers"><i class="fas fa-chalkboard-user"></i> استادان</a></li>  
        <li class="nav-item"><a class="nav-link <?php echo ($report_type=='books')?'active':''; ?>" href="?type=books"><i class="fas fa-book"></i> کتابونه</a></li>  
    </ul>  

    <!-- Filter Form -->  
    <div class="filter-glass no-print">  
        <form method="GET" class="row g-3 align-items-end">  
            <input type="hidden" name="type" value="<?php echo htmlspecialchars($report_type); ?>">  
            <?php if($report_type != 'salary' && $report_type != 'financial'): ?>  
            <div class="col-md-3">  
                <label class="form-label fw-semibold">ټولګی</label>  
                <select name="class" class="form-select form-premium">  
                    <option value="">ټول</option>  
                    <?php foreach($classes_list as $c): ?>  
                        <option value="<?php echo htmlspecialchars($c); ?>" <?php echo ($class_filter==$c)?'selected':''; ?>><?php echo htmlspecialchars($c); ?></option>  
                    <?php endforeach; ?>  
                </select>  
            </div>  
            <?php endif; ?>  
            <?php if($report_type == 'attendance' || $report_type == 'financial'): ?>  
            <div class="col-md-3">  
                <label class="form-label fw-semibold">له نیټې</label>  
                <input type="date" name="date_from" class="form-control form-premium" value="<?php echo htmlspecialchars($date_from); ?>">  
            </div>  
            <div class="col-md-3">  
                <label class="form-label fw-semibold">تر نیټې</label>  
                <input type="date" name="date_to" class="form-control form-premium" value="<?php echo htmlspecialchars($date_to); ?>">  
            </div>  
            <?php endif; ?>  
            <div class="col-md-3">  
                <button type="submit" class="btn btn-grad w-100"><i class="fas fa-filter me-2"></i> فلټر</button>  
            </div>  
        </form>  
    </div>  

    <!-- ========== زده کونکي ========== -->  
    <?php if($report_type == 'students'): ?>  
    <div class="glass-card">  
        <div class="d-flex justify-content-between flex-wrap mb-3">  
            <h4 class="fw-bold"><i class="fas fa-users text-primary me-2"></i> زده کونکي</h4>  
            <span class="badge bg-secondary rounded-pill px-3">ټول: <?php echo count($students_report); ?></span>  
        </div>  
        <div class="table-wrapper">  
            <table class="table-premium">  
                <thead>  
                    <tr><th>ID</th><th>بشپړ نوم</th><th>کارن نوم</th><th>رول نمبر</th><th>ټولګی</th><th>شعبه</th><th>د مور/پلار تلیفون</th><th>حالت</th></tr>  
                </thead>  
                <tbody>  
                    <?php if(count($students_report) == 0): ?>  
                    <tr><td colspan="8" class="text-center py-3">هیڅ ریکارډ نشته</td></tr>  
                    <?php endif; ?>  
                    <?php foreach($students_report as $s): ?>  
                    <tr>  
                        <td><?php echo htmlspecialchars($s['student_id']); ?></td>  
                        <td><?php echo htmlspecialchars($s['full_name']); ?></td>  
                        <td><?php echo htmlspecialchars($s['username']); ?></td>  
                        <td><?php echo htmlspecialchars($s['roll_no']); ?></td>  
                        <td><?php echo !empty($s['class_name']) ? htmlspecialchars($s['class_name']) : '<span class="text-danger">نه ټاکل شوی</span>'; ?></td>  
                        <td><?php echo !empty($s['section_name']) ? htmlspecialchars($s['section_name']) : '<span class="text-danger">نه ټاکل شوی</span>'; ?></td>  
                        <td><?php echo htmlspecialchars($s['parent_phone']); ?></td>  
                        <td><?php echo ($s['is_active']=='yes') ? '<span class="badge-glossy badge-success">فعال</span>' : '<span class="badge-glossy badge-danger">غیر فعال</span>'; ?></td>  
                    </tr>  
                    <?php endforeach; ?>  
                </tbody>  
            </table>  
        </div>  
    </div>  
    <?php endif; ?>  

    <!-- ========== حاضري ========== -->  
    <?php if($report_type == 'attendance'): ?>  
    <div class="row g-3 mb-4">  
        <div class="col-md-3 col-6"><div class="stat-premium"><i class="fas fa-check-circle"></i><h3><?php echo $total_present; ?></h3><p>حاضر</p></div></div>  
        <div class="col-md-3 col-6"><div class="stat-premium"><i class="fas fa-times-circle"></i><h3><?php echo $total_absent; ?></h3><p>غائب</p></div></div>  
        <div class="col-md-3 col-6"><div class="stat-premium"><i class="fas fa-clock"></i><h3><?php echo $total_late; ?></h3><p>ننګ شوی</p></div></div>  
        <div class="col-md-3 col-6"><div class="stat-premium"><i class="fas fa-umbrella-beach"></i><h3><?php echo $total_leave; ?></h3><p>رخصت</p></div></div>  
    </div>  

    <?php if(count($monthly_summary) > 0): ?>  
    <div class="glass-card">  
        <h5 class="fw-bold mb-3"><i class="fas fa-chart-line me-2"></i> میاشتنی راپور</h5>  
        <div class="table-wrapper">  
            <table class="table-premium table-sm">  
                <thead><tr><th>کال</th><th>میاشت</th><th>حاضر</th><th>غائب</th><th>ننګ شوی</th><th>رخصت</th><th>ټول</th><th>سلنه</th></tr></thead>  
                <tbody>  
                    <?php $month_names = [1=>"جنوري","فبروري","مارچ","اپریل","مې","جون","جولای","اګست","سپتمبر","اکتوبر","نومبر","ډیسمبر"]; ?>  
                    <?php foreach($monthly_summary as $m): $percentage = ($m['total']>0) ? round(($m['present']/$m['total'])*100,1) : 0; ?>  
                    <tr>  
                        <td><?php echo $m['year']; ?></td>  
                        <td><?php echo $month_names[(int)$m['month']]; ?></td>  
                        <td><?php echo $m['present']; ?></td>  
                        <td><?php echo $m['absent']; ?></td>  
                        <td><?php echo $m['late']; ?></td>  
                        <td><?php echo $m['leave_count']; ?></td>  
                        <td><?php echo $m['total']; ?></td>  
                        <td><?php echo $percentage; ?>%</td>  
                    </tr>  
                    <?php endforeach; ?>  
                </tbody>  
            </table>  
        </div>  
    </div>  
    <?php endif; ?>  

        <?php if($total_pages > 1): ?>  
        <nav class="mt-3 no-print">  
            <ul class="pagination pagination-premium justify-content-center flex-wrap">  
                <?php for($i=1; $i<=$total_pages; $i++): ?>  
                <li class="page-item <?php echo ($i==$page)?'active':''; ?>">  
                    <a class="page-link" href="?type=attendance&class=<?php echo urlencode($class_filter); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&page=<?php echo $i; ?>"><?php echo $i; ?></a>  
                </li>  
                <?php endfor; ?>  
            </ul>  
        </nav>  
        <?php endif; ?>  
    </div>  
    <?php endif; ?>  

    <!-- ========== فیس ========== -->  
    <?php if($report_type == 'fees'): ?>  
    <div class="row g-3 mb-4">  
        <div class="col-md-4 col-sm-6"><div class="stat-premium"><i class="fas fa-chart-line"></i><h3><?php echo number_format($total_fees); ?> AFN</h3><p>ټول فیس</p></div></div>  
        <div class="col-md-4 col-sm-6"><div class="stat-premium"><i class="fas fa-money-bill-wave"></i><h3><?php echo number_format($total_paid_fees); ?> AFN</h3><p>تادیه شوی</p></div></div>  
        <div class="col-md-4 col-sm-6"><div class="stat-premium"><i class="fas fa-hourglass-half"></i><h3><?php echo number_format($pending_fees); ?> AFN</h3><p>پاتې</p></div></div>  
    </div>  
    <div class="glass-card">  
        <h4 class="fw-bold"><i class="fas fa-coins me-2"></i> د فیس راپور</h4>  
        <div class="table-wrapper mt-3">  
            <table class="table-premium">  
                <thead><tr><th>نوم</th><th>رول نمبر</th><th>ټولګی</th><th>شعبه</th><th>میاشتنی فیس</th><th>ټول فیس</th><th>حالت</th></tr></thead>  
                <tbody>  
                    <?php if(count($fees_report) == 0): ?>  
                    <tr><td colspan="7" class="text-center py-3">هیڅ ریکارډ نشته</td></tr>  
                    <?php endif; ?>  
                    <?php foreach($fees_report as $fee): ?>  
                    <tr>  
                        <td><?php echo htmlspecialchars($fee['full_name']); ?></td>  
                        <td><?php echo htmlspecialchars($fee['roll_no']); ?></td>  
                        <td><?php echo !empty($fee['class_name']) ? htmlspecialchars($fee['class_name']) : '-'; ?></td>  
                        <td><?php echo !empty($fee['section_name']) ? htmlspecialchars($fee['section_name']) : '-'; ?></td>  
                        <td><?php echo number_format($fee['monthly_fee']); ?> AFN</td>  
                        <td><?php echo number_format($fee['fee_amount']); ?> AFN</td>  
                        <td><?php   
                            if($fee['payment_status'] == 'Paid') echo '<span class="badge-glossy badge-success">پورې شوی</span>';  
                            elseif($fee['payment_status'] == 'Partial') echo '<span class="badge-glossy badge-warning">برخه پورې</span>';  
                            else echo '<span class="badge-glossy badge-danger">ورسته</span>';  
                        ?></td>  
                    </tr>  
                    <?php endforeach; ?>  
                </tbody>  
            </table>  
        </div>  
    </div>  
    <?php endif; ?>  

    <!-- ========== استادان ========== -->  
    <?php if($report_type == 'teachers'): ?>  
    <div class="glass-card">  
        <h4 class="fw-bold"><i class="fas fa-chalkboard-user me-2"></i> استادان</h4>  
        <div class="table-wrapper mt-3">  
            <table class="table-premium">  
                <thead><tr><th>ID</th><th>بشپړ نوم</th><th>کارن نوم</th><th>وظیفه</th><th>تلیفون</th><th>حالت</th></tr></thead>  
                <tbody>  
                    <?php if(count($teachers_report) == 0): ?>  
                    <tr><td colspan="6" class="text-center py-3">هیڅ ریکارډ نشته</td></tr>  
                    <?php endif; ?>  
                    <?php foreach($teachers_report as $t):  
                        $teacher_name = !empty($t['full_name']) ? $t['full_name'] : trim(($t['firstname'] ?? '') . ' ' . ($t['lastname'] ?? ''));  
                    ?>  
                    <tr>  
                        <td><?php echo htmlspecialchars($t['staff_id']); ?></td>  
                        <td><?php echo htmlspecialchars($teacher_name); ?></td>  
                        <td><?php echo htmlspecialchars($t['username'] ?? '-'); ?></td>  
                        <td><?php echo htmlspecialchars($t['position'] ?? '-'); ?></td>  
                        <td><?php echo htmlspecialchars($t['phone'] ?? '-'); ?></td>  
                        <td><?php echo ($t['is_active']=='yes') ? '<span class="badge-glossy badge-success">فعال</span>' : '<span class="badge-glossy badge-danger">غیر فعال</span>'; ?></td>  
                    </tr>  
                    <?php endforeach; ?>  
                </tbody>  
            </table>  
        </div>  
    </div>  
    <?php endif; ?>  

    <!-- ========== کتابونه ========== -->  
    <?php if($report_type == 'books'): ?>  
    <div class="glass-card">  
        <h4 class="fw-bold"><i class="fas fa-book-open me-2"></i> کتابونه</h4>  
        <div class="table-wrapper mt-3">  
            <table class="table-premium">  
                <thead><tr><th>ID</th><th>سرلیک</th><th>لیکوال</th><th>تعداد</th></tr></thead>  
                <tbody>  
                    <?php if(count($books_report) == 0): ?>  
                    <tr><td colspan="4" class="text-center py-3">هیڅ ریکارډ نشته</td></tr>  
                    <?php endif; ?>  
                    <?php foreach($books_report as $b): ?>  
                    <tr><td><?php echo htmlspecialchars($b['book_id']); ?></td><td><?php echo htmlspecialchars($b['title']); ?></td><td><?php echo htmlspecialchars($b['author']); ?></td><td><?php echo htmlspecialchars($b['quantity']); ?></td></tr>  
                    <?php endforeach; ?>  
                </tbody>  
            </table>  
        </div>  
    </div>  
    <?php endif; ?>  

    <!-- ========== معاش (اصلاح شوی) ========== -->  
    <?php if($report_type == 'salary'): ?>  
    <div class="row mb-4">  
        <div class="col-md-12"><div class="stat-premium"><i class="fas fa-wallet"></i><h3><?php echo number_format($total_base_salary); ?> AFN</h3><p>ټول بنسټیز معاشونه</p></div></div>  
    </div>  
    <div class="glass-card">  
        <h4 class="fw-bold"><i class="fas fa-user-graduate me-2"></i> د معاشونو راپور (اوسنی معاش)</h4>  
        <div class="table-wrapper mt-3">  
            <table class="table-premium">  
                <thead><tr><th>#</th><th>نوم</th><th>وظیفه</th><th>اصلي معاش (AFN)</th></tr></thead>  
                <tbody>  
                    <?php if(count($salary_report) == 0): ?>  
                    <tr><td colspan="4" class="text-center py-3">هیڅ ریکارډ نشته</td></tr>  
                    <?php else: ?>  
                    <?php $counter = 1; foreach($salary_report as $s): ?>  
                    <tr>  
                        <td><?php echo $counter++; ?></td>  
                        <td><?php echo htmlspecialchars(trim($s['firstname'] . ' ' . $s['lastname'])); ?></td>  
                        <td><?php echo htmlspecialchars($s['position'] ?? '-'); ?></td>  
                        <td><?php echo number_format($s['base_salary']); ?> AFN</td>  
                    </tr>  
                    <?php endforeach; ?>  
                    <!-- د مجموعې قطار -->  
                    <tr style="background: #f0f5fa; font-weight: bold;">  
                        <td colspan="3" class="text-left">ټول</td>  
                        <td><?php echo number_format($total_base_salary); ?> AFN</td>  
                    </tr>  
                    <?php endif; ?>  
                </tbody>  
            </table>  
        </div>  
    </div>  
    <?php endif; ?>  

    <div class="text-center text-secondary mt-4 no-print small">  
        <i class="fas fa-print me-1"></i> راپور د <?php echo date('Y-m-d H:i:s'); ?> چاپ شو  
    </div>  
</div>  

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>  
</body>  
</html>