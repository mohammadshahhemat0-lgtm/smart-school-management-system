<?php
session_start();
require_once 'database.php';
requireRole(1);

// ========== د افغانستان کلیز توابع ==========
function gregorian_to_jalali($gy, $gm, $gd) {
    $g_d_m = array(0,31,59,90,120,151,181,212,243,273,304,334);
    if($gy > 1600){
        $jy = 979;
        $gy -= 1600;
    } else {
        $jy = 0;
        $gy -= 621;
    }
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = (365 * $gy) + (int)(($gy2 + 3) / 4) - (int)(($gy2 + 99) / 100) + (int)(($gy2 + 399) / 400) - 80 + $gd + $g_d_m[$gm - 1];
    $jy += 33 * (int)($days / 12053);
    $days %= 12053;
    $jy += 4 * (int)($days / 1461);
    $days %= 1461;
    if($days > 365){
        $jy += (int)(($days - 1) / 365);
        $days = ($days - 1) % 365;
    }
    if($days < 186){
        $jm = 1 + (int)($days / 31);
        $jd = 1 + ($days % 31);
    } else {
        $jm = 7 + (int)(($days - 186) / 30);
        $jd = 1 + (($days - 186) % 30);
    }
    return array($jy, $jm, $jd);
}

function jalali_to_gregorian($jy, $jm, $jd) {
    if($jy > 979){
        $gy = 1600;
        $jy -= 979;
    } else {
        $gy = 621;
    }
    if($jm < 7){
        $days = ($jm - 1) * 31 + $jd;
    } else {
        $days = (($jm - 7) * 30) + $jd + 186;
    }
    $gy += 4 * (int)($jy / 33);
    $jy %= 33;
    if($jy > 0) $gy += 4;
    else $jy = 33;
    $days += 79 + (int)(($jy + 1) / 4);
    $days += 33 - (($jy + 1) % 4);
    $month_days = array(0,31,28,31,30,31,30,31,31,30,31,30,31);
    for($gm = 1; $gm <= 12; $gm++){
        if($days <= $month_days[$gm]) break;
        $days -= $month_days[$gm];
        if($gm == 2 && $gy % 4 == 0 && ($gy % 100 != 0 || $gy % 400 == 0)){
            if($days == 29) break;
            $days--;
        }
    }
    $gd = $days;
    return array($gy, $gm, $gd);
}

function jalali_to_gregorian_date($jalali_date) {
    list($jy, $jm, $jd) = explode('-', $jalali_date);
    list($gy, $gm, $gd) = jalali_to_gregorian((int)$jy, (int)$jm, (int)$jd);
    return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
}

function gregorian_to_jalali_date($gregorian_date) {
    list($gy, $gm, $gd) = explode('-', $gregorian_date);
    list($jy, $jm, $jd) = gregorian_to_jalali((int)$gy, (int)$gm, (int)$jd);
    return sprintf('%04d-%02d-%02d', $jy, $jm, $jd);
}

// د نن ورځې جلالي نیټه
list($jy, $jm, $jd) = gregorian_to_jalali(date('Y'), date('m'), date('d'));
$current_jalali_date = sprintf('%04d-%02d-%02d', $jy, $jm, $jd);

$months_names = [
    1 => "وری", 2 => "غویی", 3 => "غبرګولی", 4 => "چنګاښ",
    5 => "زمری", 6 => "وږی", 7 => "تله", 8 => "لړم",
    9 => "لیندۍ", 10 => "مرغومی", 11 => "سلواغه", 12 => "کب"
];

$current_month_name = $months_names[$jm];
$current_month = $jm;
$current_year = $jy;

// د میاشتې د پیل لپاره د LIKE شرط (مثلاً '1403-01%')
$month_like = sprintf('%04d-%02d%%', $current_year, $current_month);

// د جلالي میاشتې پیل او پای (د آرشیف او نورو لپاره)
$jalali_start_date = sprintf('%04d-%02d-01', $current_year, $current_month);
if ($current_month <= 6) {
    $last_day = 31;
} else {
    $last_day = 30;
}
if ($current_month == 12) {
    $leap = (($current_year + 1) % 4 == 0);
    $last_day = $leap ? 30 : 29;
}
$jalali_end_date = sprintf('%04d-%02d-%02d', $current_year, $current_month, $last_day);

// CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = htmlspecialchars($_SESSION['csrf_token']);

$greg_start = jalali_to_gregorian_date($jalali_start_date);
$greg_end   = jalali_to_gregorian_date($jalali_end_date);

// ===== عواید او لګښتونه (د LIKE سره) =====
// ټول عواید (لاسي)
$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM income WHERE income_date LIKE ?");
$stmt->execute([$month_like]);
$total_income_manual = (float) $stmt->fetchColumn();

// د فیس تادیات (میلادي)
$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount_paid), 0) FROM fees_payment WHERE DATE(payment_date) >= ? AND DATE(payment_date) <= ?");
$stmt->execute([$greg_start, $greg_end]);
$total_income_fees = (float) $stmt->fetchColumn();
$total_income = $total_income_manual + $total_income_fees;

// ټول لګښتونه (لاسي)
$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date LIKE ?");
$stmt->execute([$month_like]);
$total_expense_manual = (float) $stmt->fetchColumn();

// معاشونه (میلادي)
$stmt = $pdo->prepare("SELECT COALESCE(SUM(ask_amount),0) FROM salary_asking WHERE status='Paid' AND ask_date >= ? AND ask_date <= ?");
$stmt->execute([$greg_start, $greg_end]);
$total_expense_salaries = (float) $stmt->fetchColumn();

$total_expense = $total_expense_manual + $total_expense_salaries;
$net_income    = $total_income - $total_expense;

// لیست عواید (لاسي)
$stmt = $pdo->prepare("SELECT income_id AS id, title, amount, income_date AS date, source, description, 'manual' AS type FROM income WHERE income_date LIKE ? ORDER BY income_date DESC");
$stmt->execute([$month_like]);
$incomes_manual = $stmt->fetchAll(PDO::FETCH_ASSOC);

// د فیس تادیات (میلادي)
$stmt = $pdo->prepare("SELECT fp.payment_id AS id, CONCAT('د فیس تادیه - ', u.full_name) AS title, fp.amount_paid AS amount, DATE_FORMAT(fp.payment_date,'%Y-%m-%d') AS date, CONCAT('ټولګی: ', c.class_name, ' | شعبه: ', sec.section_name) AS source, CONCAT('رول نمبر: ', s.roll_no, ' | پاتې: ', fp.balance, ' AFN') AS description, 'fee' AS type FROM fees_payment fp JOIN fees f ON fp.fee_id = f.fee_id JOIN student s ON f.student_id = s.student_id JOIN users u ON s.user_id = u.users_id LEFT JOIN classes c ON s.class_id = c.class_id LEFT JOIN sections sec ON s.section_id = sec.section_id WHERE DATE(fp.payment_date) >= ? AND DATE(fp.payment_date) <= ? ORDER BY fp.payment_date DESC");
$stmt->execute([$greg_start, $greg_end]);
$incomes_fees = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($incomes_fees as &$fee) {
    $fee['date'] = gregorian_to_jalali_date($fee['date']);
}

$all_incomes = array_merge($incomes_manual, $incomes_fees);
usort($all_incomes, fn($a,$b) => strcmp($b['date'], $a['date']));

// لیست لګښتونه (لاسي)
$stmt = $pdo->prepare("SELECT expense_id AS id, COALESCE(title, description) AS description, amount, expense_date AS date, 'manual' AS type FROM expenses WHERE expense_date LIKE ? ORDER BY expense_date DESC");
$stmt->execute([$month_like]);
$expenses_manual = $stmt->fetchAll(PDO::FETCH_ASSOC);

// معاشونه (میلادي)
$stmt = $pdo->prepare("SELECT sa.ask_id AS id, CONCAT('معاش - ', st.firstname, ' ', st.lastname) AS description, sa.ask_amount AS amount, DATE_FORMAT(sa.ask_date,'%Y-%m-%d') AS date, 'salary' AS type FROM salary_asking sa JOIN staff st ON sa.staff_id = st.staff_id WHERE sa.status='Paid' AND sa.ask_date >= ? AND sa.ask_date <= ? ORDER BY sa.ask_date DESC");
$stmt->execute([$greg_start, $greg_end]);
$expenses_salaries = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($expenses_salaries as &$sal) {
    $sal['date'] = gregorian_to_jalali_date($sal['date']);
}

$all_expenses = array_merge($expenses_manual, $expenses_salaries);
usort($all_expenses, fn($a,$b) => strcmp($b['date'], $a['date']));

// چارټ
$chart_data = [];
$months_labels = [];
for ($i = 5; $i >= 0; $i--) {
    $m = $current_month - $i;
    $y = $current_year;
    if ($m <= 0) { $m += 12; $y -= 1; }
    $months_labels[] = $months_names[$m] . ' ' . $y;

    $month_pattern = sprintf('%04d-%02d%%', $y, $m);
    $start = sprintf('%04d-%02d-01', $y, $m);
    if ($m <= 6) $last = 31; else $last = 30;
    if ($m == 12) { $leap = (($y + 1) % 4 == 0); $last = $leap ? 30 : 29; }
    $end = sprintf('%04d-%02d-%02d', $y, $m, $last);

    $chart_data[$m . '-' . $y] = [
        'month' => $m,
        'year' => $y,
        'income' => 0,
        'expense' => 0,
        'start' => $start,
        'end' => $end,
        'month_pattern' => $month_pattern
    ];
}
foreach ($chart_data as &$data) {
    // لاسي عواید (جلالي) د LIKE سره
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM income WHERE income_date LIKE ?");
    $stmt->execute([$data['month_pattern']]);
    $data['income'] += (float) $stmt->fetchColumn();

    // فیس تادیات (میلادي)
    $g_start = jalali_to_gregorian_date($data['start']);
    $g_end   = jalali_to_gregorian_date($data['end']);
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount_paid),0) FROM fees_payment WHERE DATE(payment_date) >= ? AND DATE(payment_date) <= ?");
    $stmt->execute([$g_start, $g_end]);
    $data['income'] += (float) $stmt->fetchColumn();

    // لګښتونه (جلالي) د LIKE سره
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date LIKE ?");
    $stmt->execute([$data['month_pattern']]);
    $data['expense'] += (float) $stmt->fetchColumn();

    // معاشونه (میلادي)
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(ask_amount),0) FROM salary_asking WHERE status='Paid' AND ask_date >= ? AND ask_date <= ?");
    $stmt->execute([$g_start, $g_end]);
    $data['expense'] += (float) $stmt->fetchColumn();
}

$monthly_income = array_column(array_values($chart_data), 'income');
$monthly_expense = array_column(array_values($chart_data), 'expense');

// ===== میاشتنی بند (آرشیف) =====
if (isset($_POST['monthly_close'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = "د امنیت تکتیک ناکامه شو.";
        header('Location: finance.php');
        exit();
    }
    try {
        $archive_tables = ['income_archive' => 'income', 'expenses_archive' => 'expenses', 'fees_payment_archive' => 'fees_payment', 'salary_asking_archive' => 'salary_asking'];
        foreach ($archive_tables as $archive => $source) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `$archive` LIKE `$source`");
            try { $pdo->exec("ALTER TABLE `$archive` ADD COLUMN IF NOT EXISTS archived_date DATETIME"); } catch (PDOException $e) {}
        }
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO income_archive SELECT *, NOW() FROM income WHERE income_date LIKE ?")->execute([$month_like]);
        $pdo->prepare("DELETE FROM income WHERE income_date LIKE ?")->execute([$month_like]);

        $pdo->prepare("INSERT INTO expenses_archive SELECT *, NOW() FROM expenses WHERE expense_date LIKE ?")->execute([$month_like]);
        $pdo->prepare("DELETE FROM expenses WHERE expense_date LIKE ?")->execute([$month_like]);

        $pdo->prepare("INSERT INTO fees_payment_archive SELECT *, NOW() FROM fees_payment WHERE DATE(payment_date) >= ? AND DATE(payment_date) <= ?")->execute([$greg_start, $greg_end]);
        $pdo->prepare("DELETE FROM fees_payment WHERE DATE(payment_date) >= ? AND DATE(payment_date) <= ?")->execute([$greg_start, $greg_end]);

        $pdo->prepare("INSERT INTO salary_asking_archive SELECT *, NOW() FROM salary_asking WHERE status='Paid' AND ask_date >= ? AND ask_date <= ?")->execute([$greg_start, $greg_end]);
        $pdo->prepare("DELETE FROM salary_asking WHERE status='Paid' AND ask_date >= ? AND ask_date <= ?")->execute([$greg_start, $greg_end]);

        $pdo->commit();
        $_SESSION['success'] = "د میاشتې بند بریالی شو!";
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['error'] = "تېروتنه: " . $e->getMessage();
    }
    header('Location: finance.php');
    exit();
}

// ===== حذف، سمون، اضافه (بدون بدلون) =====
// ... (همان کوډ چې مخکې و، دلته نه راځي)
// د لنډون لپاره، دا برخې پاتې دي او باید د اصلي فایل سره یوځای شي

// ===== د لاسي عوایدو حذف =====
if (isset($_GET['delete_income']) && is_numeric($_GET['delete_income'])) {
    if (!isset($_GET['token']) || $_GET['token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = "غیر مجاز عملیه!";
        header('Location: finance.php');
        exit();
    }
    $id = (int)$_GET['delete_income'];
    $pdo->prepare("DELETE FROM income WHERE income_id = ?")->execute([$id]);
    $_SESSION['success'] = "عواید حذف شو!";
    header('Location: finance.php');
    exit();
}

// ===== د لاسي لګښتونو حذف =====
if (isset($_GET['delete_expense']) && is_numeric($_GET['delete_expense'])) {
    if (!isset($_GET['token']) || $_GET['token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = "غیر مجاز عملیه!";
        header('Location: finance.php');
        exit();
    }
    $id = (int)$_GET['delete_expense'];
    $pdo->prepare("DELETE FROM expenses WHERE expense_id = ?")->execute([$id]);
    $_SESSION['success'] = "لګښت حذف شو!";
    header('Location: finance.php');
    exit();
}

// ===== د عوایدو سمول =====
if (isset($_POST['edit_income'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = "غیر مجاز عملیه!";
        header('Location: finance.php');
        exit();
    }
    $id = (int)$_POST['income_id'];
    $title = trim($_POST['title']);
    $amount = (float)$_POST['amount'];
    $jalali_date = $_POST['income_date'];
    $source = trim($_POST['source']);
    $desc = trim($_POST['description']);

    if ($title === '' || $amount <= 0 || $jalali_date === '') {
        $_SESSION['error'] = "ټول اړین ساحې ډک کړئ!";
    } else {
        $pdo->prepare("UPDATE income SET title=?, amount=?, income_date=?, source=?, description=? WHERE income_id=?")
            ->execute([$title, $amount, $jalali_date, $source, $desc, $id]);
        $_SESSION['success'] = "عواید سم شو!";
    }
    header('Location: finance.php');
    exit();
}

// ===== د لګښتونو سمول =====
if (isset($_POST['edit_expense'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = "غیر مجاز عملیه!";
        header('Location: finance.php');
        exit();
    }
    $id = (int)$_POST['expense_id'];
    $desc = trim($_POST['description']);
    $amount = (float)$_POST['amount'];
    $jalali_date = $_POST['expense_date'];

    if ($desc === '' || $amount <= 0 || $jalali_date === '') {
        $_SESSION['error'] = "ټول اړین ساحې ډک کړئ!";
    } else {
        $pdo->prepare("UPDATE expenses SET description=?, amount=?, expense_date=? WHERE expense_id=?")
            ->execute([$desc, $amount, $jalali_date, $id]);
        $_SESSION['success'] = "لګښت سم شو!";
    }
    header('Location: finance.php');
    exit();
}

// ===== د عوایدو اضافه =====
if (isset($_POST['add_income'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = "غیر مجاز عملیه!";
        header('Location: finance.php');
        exit();
    }
    $title = trim($_POST['title']);
    $amount = (float)$_POST['amount'];
    $jalali_date = $_POST['income_date'];
    $source = trim($_POST['source']);
    $desc = trim($_POST['description']);

    if ($title === '' || $amount <= 0 || $jalali_date === '') {
        $_SESSION['error'] = "سرلیک، مقدار او نیټه اړینه ده!";
    } else {
        $pdo->prepare("INSERT INTO income (title, amount, income_date, source, description) VALUES (?,?,?,?,?)")
            ->execute([$title, $amount, $jalali_date, $source, $desc]);
        $_SESSION['success'] = "نوی عواید اضافه شو!";
    }
    header('Location: finance.php');
    exit();
}

// ===== د لګښتونو اضافه =====
if (isset($_POST['add_expense'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = "غیر مجاز عملیه!";
        header('Location: finance.php');
        exit();
    }
    $desc = trim($_POST['description']);
    $amount = (float)$_POST['amount'];
    $jalali_date = $_POST['expense_date'];

    if ($desc === '' || $amount <= 0 || $jalali_date === '') {
        $_SESSION['error'] = "شرح، مقدار او نیټه اړینه ده!";
    } else {
        $pdo->prepare("INSERT INTO expenses (description, amount, expense_date, title) VALUES (?,?,?,?)")
            ->execute([$desc, $amount, $jalali_date, $desc]);
        $_SESSION['success'] = "نوی لګښت اضافه شو!";
    }
    header('Location: finance.php');
    exit();
}

// ========== HTML ==========
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>مالیه | د ښوونځي مدیریت</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/jalali-datepicker@latest/dist/css/jalali-datepicker.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { background: #f4f6f9; direction: rtl; }
        .stat-card { background: white; border-radius: 15px; padding: 20px; box-shadow: 0 5px 15px rgba(0,0,0,0.08); margin-bottom: 20px; transition: transform .3s; }
        .stat-card:hover { transform: translateY(-5px); }
        .btn-primary  { background: #1e3c72; border: none; }
        .badge-manual { background: #17a2b8; }
        .badge-fee    { background: #28a745; }
        .badge-salary { background: #ffc107; color: #212529; }
        .table-actions { display: flex; gap: 5px; flex-wrap: wrap; }
        .month-tag { background: rgba(255,255,255,0.2); padding: 3px 10px; border-radius: 20px; font-size: .75rem; }
        .net-positive { color: #198754; }
        .net-negative { color: #dc3545; }
    </style>
</head>
<body>
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <a class="navbar-brand" href="admin_dashboard.php"><i class="fas fa-school"></i> اډمین پینل</a>
        <a href="logout.php" class="btn btn-danger btn-sm">وتل</a>
    </div>
</nav>

<div class="container-fluid p-4">

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible">
            <i class="fas fa-check-circle"></i> <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible">
            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h2><i class="fas fa-dollar-sign"></i> مالي مدیریت — <?= $current_month_name . ' ' . $current_year ?></h2>
        <div class="d-flex gap-2 flex-wrap">
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addIncomeModal">
                <i class="fas fa-plus"></i> نوی عواید (لاسي)
            </button>
            <button class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#addExpenseModal">
                <i class="fas fa-plus"></i> نوی لګښت (لاسي)
            </button>
            <form method="POST" style="display:inline-block;" onsubmit="return confirm('آیا ډاډمن یاست؟')">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <button type="submit" name="monthly_close" class="btn btn-warning">
                    <i class="fas fa-archive"></i> میاشتنی بند
                </button>
            </form>
            <a href="finance_reports.php" class="btn btn-info">
                <i class="fas fa-history"></i> تیر راپورونه
            </a>
        </div>
    </div>

    <!-- احصایه کارډونه -->
    <div class="row g-4">
        <div class="col-md-3 col-sm-6">
            <div class="stat-card text-center">
                <i class="fas fa-arrow-up fa-3x text-success"></i>
                <h3 class="mt-2"><?= number_format($total_income) ?> <small>AFN</small></h3>
                <p class="text-muted mb-0">ټول عواید (دې میاشتې)</p>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="stat-card text-center">
                <i class="fas fa-arrow-down fa-3x text-danger"></i>
                <h3 class="mt-2"><?= number_format($total_expense) ?> <small>AFN</small></h3>
                <p class="text-muted mb-0">ټول لګښتونه (دې میاشتې)</p>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="stat-card text-center">
                <i class="fas fa-balance-scale fa-3x <?= $net_income >= 0 ? 'text-primary' : 'text-danger' ?>"></i>
                <h3 class="mt-2 <?= $net_income >= 0 ? 'net-positive' : 'net-negative' ?>">
                    <?= number_format($net_income) ?> <small>AFN</small>
                </h3>
                <p class="text-muted mb-0">خالص عواید</p>
            </div>
        </div>
    </div>

    <!-- چارټ -->
    <div class="card mt-4">
        <div class="card-header bg-primary text-white">
            <i class="fas fa-chart-line"></i> تیر ۶ میاشتې — عواید او لګښتونه
        </div>
        <div class="card-body">
            <canvas id="incomeChart" height="80"></canvas>
        </div>
    </div>

    <!-- جدولونه -->
    <div class="row mt-4">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-coins"></i> د عوایدو لیست</span>
                    <span class="month-tag">لاسي: <?= count($incomes_manual) ?> | فیس: <?= count($incomes_fees) ?></span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover mb-0 table-sm">
                            <thead class="table-light">
                                <tr><th>سرلیک</th><th>مقدار</th><th>نیټه (جلالي)</th><th>سرچینه</th><th>ډول</th><th>عملیات</th></tr>
                            </thead>
                            <tbody>
                            <?php if (empty($all_incomes)): ?>
                                <tr><td colspan="6" class="text-center text-muted">هیڅ عواید نشته</td></tr>
                            <?php else: foreach ($all_incomes as $inc): ?>
                                <tr>
                                    <td><?= htmlspecialchars($inc['title']) ?></td>
                                    <td class="text-success fw-bold"><?= number_format($inc['amount']) ?></td>
                                    <td><?= htmlspecialchars($inc['date']) ?></td>
                                    <td><?= htmlspecialchars($inc['source'] ?? '') ?></td>
                                    <td><span class="badge <?= $inc['type'] === 'manual' ? 'badge-manual' : 'badge-fee' ?>"><?= $inc['type'] === 'manual' ? 'لاسي' : 'فیس' ?></span></td>
                                    <td>
                                        <?php if ($inc['type'] === 'manual'): ?>
                                            <button class="btn btn-sm btn-warning edit-income"
                                                data-id="<?= (int)$inc['id'] ?>"
                                                data-title="<?= htmlspecialchars($inc['title']) ?>"
                                                data-amount="<?= htmlspecialchars($inc['amount']) ?>"
                                                data-date="<?= htmlspecialchars($inc['date']) ?>"
                                                data-source="<?= htmlspecialchars($inc['source'] ?? '') ?>"
                                                data-description="<?= htmlspecialchars($inc['description'] ?? '') ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <a href="?delete_income=<?= (int)$inc['id'] ?>&token=<?= $csrf ?>"
                                               class="btn btn-sm btn-danger" onclick="return confirm('آیا حذف کول غواړئ؟')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted small">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-money-bill-wave"></i> د لګښتونو لیست</span>
                    <span class="month-tag">لاسي: <?= count($expenses_manual) ?> | معاش: <?= count($expenses_salaries) ?></span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover mb-0 table-sm">
                            <thead class="table-light">
                                <tr><th>شرح</th><th>مقدار</th><th>نیټه (جلالي)</th><th>ډول</th><th>عملیات</th></tr>
                            </thead>
                            <tbody>
                            <?php if (empty($all_expenses)): ?>
                                <tr><td colspan="5" class="text-center text-muted">هیڅ لګښت نشته</td></tr>
                            <?php else: foreach ($all_expenses as $exp): ?>
                                <tr>
                                    <td><?= htmlspecialchars($exp['description']) ?></td>
                                    <td class="text-danger fw-bold"><?= number_format($exp['amount']) ?></td>
                                    <td><?= htmlspecialchars($exp['date']) ?></td>
                                    <td><span class="badge <?= $exp['type'] === 'manual' ? 'badge-manual' : 'badge-salary' ?>"><?= $exp['type'] === 'manual' ? 'لاسي' : 'معاش' ?></span></td>
                                    <td>
                                        <?php if ($exp['type'] === 'manual'): ?>
                                            <button class="btn btn-sm btn-warning edit-expense"
                                                data-id="<?= (int)$exp['id'] ?>"
                                                data-description="<?= htmlspecialchars($exp['description']) ?>"
                                                data-amount="<?= htmlspecialchars($exp['amount']) ?>"
                                                data-date="<?= htmlspecialchars($exp['date']) ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <a href="?delete_expense=<?= (int)$exp['id'] ?>&token=<?= $csrf ?>"
                                               class="btn btn-sm btn-danger" onclick="return confirm('آیا حذف کول غواړئ؟')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted small">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ========== مودالونه ========== -->

<!-- 1. د عوایدو اضافه کول -->
<div class="modal fade" id="addIncomeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5><i class="fas fa-plus"></i> نوی لاسي عواید</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" novalidate>
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label">سرلیک <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control" required maxlength="200">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">مقدار (AFN) <span class="text-danger">*</span></label>
                        <input type="number" name="amount" class="form-control" min="1" step="0.01" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">نیټه (د افغانستان تقویم) <span class="text-danger">*</span></label>
                        <input type="text" name="income_date" id="add_income_date" class="form-control" value="<?= $current_jalali_date ?>" required autocomplete="off">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">سرچینه</label>
                        <input type="text" name="source" class="form-control" maxlength="200">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">تفصیل</label>
                        <textarea name="description" class="form-control" rows="2" maxlength="500"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">بند</button>
                    <button type="submit" name="add_income" class="btn btn-primary">ثبت</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 2. د لګښتونو اضافه کول -->
<div class="modal fade" id="addExpenseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5><i class="fas fa-plus"></i> نوی لاسي لګښت</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" novalidate>
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label">شرح <span class="text-danger">*</span></label>
                        <input type="text" name="description" class="form-control" required maxlength="300">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">مقدار (AFN) <span class="text-danger">*</span></label>
                        <input type="number" name="amount" class="form-control" min="1" step="0.01" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">نیټه (د افغانستان تقویم) <span class="text-danger">*</span></label>
                        <input type="text" name="expense_date" id="add_expense_date" class="form-control" value="<?= $current_jalali_date ?>" required autocomplete="off">
                    </div>
                    <input type="hidden" name="title" value="">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">بند</button>
                    <button type="submit" name="add_expense" class="btn btn-danger">ثبت</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 3. د عوایدو سمول -->
<div class="modal fade" id="editIncomeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5><i class="fas fa-edit"></i> عواید سمول</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" novalidate>
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="edit_income" value="1">
                <input type="hidden" name="income_id" id="edit_income_id">
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label">سرلیک</label>
                        <input type="text" name="title" id="edit_title" class="form-control" required maxlength="200">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">مقدار (AFN)</label>
                        <input type="number" name="amount" id="edit_amount" class="form-control" min="1" step="0.01" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">نیټه (د افغانستان تقویم)</label>
                        <input type="text" name="income_date" id="edit_date" class="form-control" required autocomplete="off">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">سرچینه</label>
                        <input type="text" name="source" id="edit_source" class="form-control" maxlength="200">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">تفصیل</label>
                        <textarea name="description" id="edit_description" class="form-control" rows="2" maxlength="500"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">بند</button>
                    <button type="submit" class="btn btn-warning">تازه کول</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 4. د لګښتونو سمول -->
<div class="modal fade" id="editExpenseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5><i class="fas fa-edit"></i> لګښت سمول</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" novalidate>
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="edit_expense" value="1">
                <input type="hidden" name="expense_id" id="edit_expense_id">
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label">شرح</label>
                        <input type="text" name="description" id="edit_expense_desc" class="form-control" required maxlength="300">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">مقدار (AFN)</label>
                        <input type="number" name="amount" id="edit_expense_amount" class="form-control" min="1" step="0.01" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">نیټه (د افغانستان تقویم)</label>
                        <input type="text" name="expense_date" id="edit_expense_date" class="form-control" required autocomplete="off">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">بند</button>
                    <button type="submit" class="btn btn-warning">تازه کول</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- د جاوا سکریپټ برخه -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jalali-datepicker@latest/dist/js/jalali-datepicker.min.js"></script>
<script>
    // ===== د عوایدو او لګښتونو سمولو لپاره ایونټونه =====
    document.querySelectorAll('.edit-income').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('edit_income_id').value    = this.dataset.id;
            document.getElementById('edit_title').value        = this.dataset.title;
            document.getElementById('edit_amount').value       = this.dataset.amount;
            document.getElementById('edit_date').value         = this.dataset.date;
            document.getElementById('edit_source').value       = this.dataset.source;
            document.getElementById('edit_description').value  = this.dataset.description;
            new bootstrap.Modal(document.getElementById('editIncomeModal')).show();
        });
    });

    document.querySelectorAll('.edit-expense').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('edit_expense_id').value     = this.dataset.id;
            document.getElementById('edit_expense_desc').value   = this.dataset.description;
            document.getElementById('edit_expense_amount').value = this.dataset.amount;
            document.getElementById('edit_expense_date').value   = this.dataset.date;
            new bootstrap.Modal(document.getElementById('editExpenseModal')).show();
        });
    });

    // ===== چارټ =====
    new Chart(document.getElementById('incomeChart'), {
        type: 'line',
        data: {
            labels: <?= json_encode($months_labels) ?>,
            datasets: [
                {
                    label: 'عواید (AFN)',
                    data: <?= json_encode($monthly_income) ?>,
                    borderColor: '#198754',
                    backgroundColor: 'rgba(25,135,84,0.1)',
                    fill: true,
                    tension: 0.3
                },
                {
                    label: 'لګښتونه (AFN)',
                    data: <?= json_encode($monthly_expense) ?>,
                    borderColor: '#dc3545',
                    backgroundColor: 'rgba(220,53,69,0.1)',
                    fill: true,
                    tension: 0.3
                }
            ]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { position: 'top' },
                tooltip: {
                    callbacks: {
                        label: ctx => ctx.dataset.label + ': ' + ctx.parsed.y.toLocaleString() + ' AFN'
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { callback: v => v.toLocaleString() }
                }
            }
        }
    });

    // ===== د شمسي نیټې پیکر پیلول =====
    document.addEventListener('DOMContentLoaded', function() {
        // د عوایدو اضافه
        const addIncomeDate = document.getElementById('add_income_date');
        if (addIncomeDate) {
            jalaliDatepicker.startWatch({
                id: 'add_income_date',
                format: 'yyyy-mm-dd',
                autoShow: true,
                separator: '-'
            });
        }

        // د لګښتونو اضافه
        const addExpenseDate = document.getElementById('add_expense_date');
        if (addExpenseDate) {
            jalaliDatepicker.startWatch({
                id: 'add_expense_date',
                format: 'yyyy-mm-dd',
                autoShow: true,
                separator: '-'
            });
        }

        // د عوایدو سمول – کله چې مودال خلاصیږي، پیکر پیل کړئ
        const editIncomeModal = document.getElementById('editIncomeModal');
        if (editIncomeModal) {
            editIncomeModal.addEventListener('shown.bs.modal', function() {
                const editDate = document.getElementById('edit_date');
                if (editDate) {
                    jalaliDatepicker.startWatch({
                        id: 'edit_date',
                        format: 'yyyy-mm-dd',
                        autoShow: true,
                        separator: '-'
                    });
                }
            });
        }

        // د لګښتونو سمول
        const editExpenseModal = document.getElementById('editExpenseModal');
        if (editExpenseModal) {
            editExpenseModal.addEventListener('shown.bs.modal', function() {
                const editExpenseDate = document.getElementById('edit_expense_date');
                if (editExpenseDate) {
                    jalaliDatepicker.startWatch({
                        id: 'edit_expense_date',
                        format: 'yyyy-mm-dd',
                        autoShow: true,
                        separator: '-'
                    });
                }
            });
        }
    });
</script>
</body>
</html>