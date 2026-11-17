
<?php
session_start();
require_once 'database.php';
requireRole(1);

// ============================================================
// د شمسي کلیز دقیق توابع (لکه مخکې)
// ============================================================
function gregorianToJalali($g_y, $g_m, $g_d) {
    $g_days_in_month = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
    $j_days_in_month = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);
    
    $gy = $g_y - 1600;
    $gm = $g_m - 1;
    $gd = $g_d - 1;
    
    $g_day_no = 365 * $gy + floor(($gy + 3) / 4) - floor(($gy + 99) / 100) + floor(($gy + 399) / 400);
    
    for ($i = 0; $i < $gm; ++$i) {
        $g_day_no += $g_days_in_month[$i];
    }
    
    if ($gm > 1 && (($gy % 4 == 0 && $gy % 100 != 0) || ($gy % 400 == 0))) {
        $g_day_no++;
    }
    
    $g_day_no += $gd;
    
    $j_day_no = $g_day_no - 79;
    $j_np = floor($j_day_no / 12053);
    $j_day_no %= 12053;
    $jy = 979 + 33 * $j_np + 4 * floor($j_day_no / 1461);
    $j_day_no %= 1461;
    
    if ($j_day_no >= 366) {
        $jy += floor(($j_day_no - 1) / 365);
        $j_day_no = ($j_day_no - 1) % 365;
    }
    
    for ($i = 0; $i < 11 && $j_day_no >= $j_days_in_month[$i]; ++$i) {
        $j_day_no -= $j_days_in_month[$i];
    }
    
    $jm = $i + 1;
    $jd = $j_day_no + 1;
    
    return array($jy, $jm, $jd);
}

function jalaliToGregorian($j_y, $j_m, $j_d) {
    $g_days_in_month = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
    $j_days_in_month = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);
    
    $jy = $j_y - 979;
    $jm = $j_m - 1;
    $jd = $j_d - 1;
    
    $j_day_no = 365 * $jy + floor($jy / 33) * 8 + floor(($jy % 33 + 3) / 4);
    for ($i = 0; $i < $jm; ++$i) {
        $j_day_no += $j_days_in_month[$i];
    }
    $j_day_no += $jd;
    
    $g_day_no = $j_day_no + 79;
    $gy = 1600 + 400 * floor($g_day_no / 146097);
    $g_day_no %= 146097;
    
    $leap = true;
    if ($g_day_no >= 36525) {
        $g_day_no--;
        $gy += 100 * floor($g_day_no / 36524);
        $g_day_no %= 36524;
        if ($g_day_no >= 365) {
            $g_day_no++;
        } else {
            $leap = false;
        }
    }
    
    $gy += 4 * floor($g_day_no / 1461);
    $g_day_no %= 1461;
    
    if ($g_day_no >= 366) {
        $leap = false;
        $g_day_no--;
        $gy += floor($g_day_no / 365);
        $g_day_no %= 365;
    }
    
    for ($i = 0; $g_day_no >= $g_days_in_month[$i] + ($i == 1 && $leap); ++$i) {
        $g_day_no -= $g_days_in_month[$i] + ($i == 1 && $leap);
    }
    $gm = $i + 1;
    $gd = $g_day_no + 1;
    
    return array($gy, $gm, $gd);
}

function jalaliToGregorianFormat($j_y, $j_m, $j_d) {
    list($g_y, $g_m, $g_d) = jalaliToGregorian($j_y, $j_m, $j_d);
    return sprintf("%04d-%02d-%02d", $g_y, $g_m, $g_d);
}

function getTodayJalali() {
    date_default_timezone_set('Asia/Kabul');
    list($jy, $jm, $jd) = gregorianToJalali(date('Y'), date('m'), date('d'));
    return array($jy, $jm, $jd);
}

function displayJalaliDateWithWeekday($j_y, $j_m, $j_d) {
    $weekdays_pashto = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];
    if ($j_y <= 0 || $j_m <= 0 || $j_m > 12 || $j_d <= 0) {
        return sprintf("%04d-%02d-%02d (ناسمه نیټه)", $j_y, $j_m, $j_d);
    }
    list($g_y, $g_m, $g_d) = jalaliToGregorian($j_y, $j_m, $j_d);
    $timestamp = mktime(0, 0, 0, $g_m, $g_d, $g_y);
    if ($timestamp === false) {
        return sprintf("%04d-%02d-%02d (تېروتنه)", $j_y, $j_m, $j_d);
    }
    $weekday_index = date('w', $timestamp);
    $weekday_name = $weekdays_pashto[$weekday_index];
    return sprintf("%04d-%02d-%02d ورځ %s", $j_y, $j_m, $j_d, $weekday_name);
}

function displayJalaliDateShort($j_y, $j_m, $j_d) {
    return sprintf("%04d/%02d/%02d", $j_y, $j_m, $j_d);
}
// ============================================================

// ===== د فلټر نیټه (شمسي) له GET څخه =====
$filter_date_shamsi = isset($_GET['date']) ? trim($_GET['date']) : '';
if (empty($filter_date_shamsi)) {
    $today = getTodayJalali();
    $filter_date_shamsi = displayJalaliDateShort($today[0], $today[1], $today[2]);
}

// د شمسي نیټې د برخو جلا کول (بڼه: YYYY/MM/DD)
$parts = explode('/', $filter_date_shamsi);
if (count($parts) == 3) {
    $j_y = (int)$parts[0];
    $j_m = (int)$parts[1];
    $j_d = (int)$parts[2];
    $filter_date_jalali = sprintf('%04d-%02d-%02d', $j_y, $j_m, $j_d);
} else {
    $today = getTodayJalali();
    $filter_date_shamsi = displayJalaliDateShort($today[0], $today[1], $today[2]);
    $filter_date_jalali = sprintf('%04d-%02d-%02d', $today[0], $today[1], $today[2]);
}

$filter_status = isset($_GET['status']) ? $_GET['status'] : '';

// ============================================================
// ټول فعال استادان ترلاسه کول – اصلاح شوی query (د staff څخه مستقیم)
// ============================================================
$staffQuery = "SELECT s.staff_id, s.firstname, s.lastname
               FROM staff s
               JOIN users u ON u.staff_id = s.staff_id
               WHERE u.role_id = 2 AND u.is_active = 1
               ORDER BY s.firstname";
$staffStmt = $pdo->prepare($staffQuery);
$staffStmt->execute();
$allStaff = $staffStmt->fetchAll();

if (empty($allStaff)) {
    $errorMsg = "هیڅ فعال استاد شتون نلري. مهرباني وکړئ لومړی استادان ثبت کړئ.";
}

// ============================================================
// د دې نیټې لپاره د حاضري ریکارډونه (جلالي نیټه)
// ============================================================
$attQuery = "SELECT staff_id, status, remarks FROM attendance_staff WHERE attendance_date = ?";
$attStmt = $pdo->prepare($attQuery);
$attStmt->execute([$filter_date_jalali]);
$attendanceMap = [];
while ($row = $attStmt->fetch()) {
    $attendanceMap[$row['staff_id']] = ['status' => $row['status'], 'remarks' => $row['remarks']];
}

// ============================================================
// د هر استاد لپاره ډاټا جوړول – اوس نوم او تخلص سره یوځای کېږي
// ============================================================
$records = [];
foreach ($allStaff as $staff) {
    $sid = $staff['staff_id'];
    $fullName = $staff['firstname'] . ' ' . $staff['lastname'];
    if (isset($attendanceMap[$sid])) {
        $status = $attendanceMap[$sid]['status'];
        $remarks = $attendanceMap[$sid]['remarks'];
    } else {
        $status = 'Absent';
        $remarks = '';
    }
    $records[] = [
        'staff_id' => $sid,
        'full_name' => $fullName,
        'status' => $status,
        'remarks' => $remarks
    ];
}

// د وضعیت فلټر
if ($filter_status) {
    $records = array_filter($records, function($r) use ($filter_status) {
        return $r['status'] == $filter_status;
    });
}

// احصایې
$totalRecords = count($records);
$summary = ['Present' => 0, 'Absent' => 0, 'Late' => 0, 'Leave' => 0];
foreach ($records as $r) {
    if (isset($summary[$r['status']])) {
        $summary[$r['status']]++;
    }
}

// د ښودلو لپاره نیټه
$displayShamsi = $filter_date_shamsi;
$base = "staff_attendance_view.php?date=" . urlencode($filter_date_shamsi);
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>د کارکوونکو حاضري لیدنه</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/jalali-datepicker@latest/dist/css/jalali-datepicker.min.css" rel="stylesheet">
    <style>
        :root { --primary: #1a2e5a; --primary-light: #2550a8; --accent: #f0a500; --success: #1db87e; --danger: #e05260; --warning: #f59e0b; --info: #3b9ede; --bg: #eef1f7; --card-bg: #ffffff; --text: #1e2d45; --muted: #7a869a; --border: #dde3ed; --radius: 14px; --shadow: 0 4px 24px rgba(26,46,90,0.10); }
        * { box-sizing: border-box; }
        body { background: var(--bg); font-family: 'Poppins','Segoe UI',sans-serif; color:var(--text); min-height:100vh; }
        .topnav { background:var(--primary); padding:0 28px; height:62px; display:flex; align-items:center; justify-content:space-between; box-shadow:0 2px 12px rgba(26,46,90,0.18); position:sticky; top:0; z-index:100; }
        .topnav .brand { font-size:1.1rem; font-weight:600; color:#fff; text-decoration:none; display:flex; align-items:center; gap:10px; }
        .topnav .brand i { color:var(--accent); font-size:1.3rem; }
        .topnav .nav-right { display:flex; align-items:center; gap:14px; }
        .user-pill { background:rgba(255,255,255,0.12); border-radius:40px; padding:5px 14px; color:#fff; font-size:.82rem; display:flex; align-items:center; gap:7px; }
        .btn-logout { background:var(--danger); color:#fff; border:none; border-radius:8px; padding:6px 16px; font-size:.82rem; text-decoration:none; transition:background .2s; }
        .btn-logout:hover { background:#c0392b; color:#fff; }
        .page-header { background:linear-gradient(135deg,var(--primary) 0%,var(--primary-light) 100%); padding:36px 36px 28px; color:#fff; position:relative; overflow:hidden; }
        .page-header::after { content:'\f0c0'; font-family:'Font Awesome 6 Free'; font-weight:900; position:absolute; right:-10px; top:-10px; font-size:9rem; opacity:.05; }
        .page-header h1 { font-size:1.6rem; font-weight:700; margin:0 0 4px; }
        .date-badge { display:inline-flex; align-items:center; gap:7px; background:rgba(255,255,255,0.15); border-radius:20px; padding:5px 14px; font-size:.82rem; }
        .stats-row { display:flex; gap:16px; padding:20px 28px 0; flex-wrap:wrap; }
        .stat-card { background:var(--card-bg); border-radius:var(--radius); padding:16px 22px; flex:1; min-width:130px; box-shadow:var(--shadow); display:flex; align-items:center; gap:14px; border-bottom:4px solid transparent; cursor:pointer; transition:transform .15s, box-shadow .15s; text-decoration:none; color:inherit; }
        .stat-card:hover { transform:translateY(-3px); box-shadow:0 8px 28px rgba(26,46,90,0.16); }
        .stat-card.active { box-shadow:0 0 0 3px var(--primary-light), var(--shadow); }
        .stat-card.s-total   { border-color:var(--primary-light); }
        .stat-card.s-present { border-color:var(--success); }
        .stat-card.s-absent  { border-color:var(--danger); }
        .stat-card.s-leave   { border-color:var(--info); }
        .stat-card.s-late    { border-color:var(--warning); }
        .stat-icon { width:44px; height:44px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:1.1rem; }
        .stat-card.s-total   .stat-icon { background:#e8edfa; color:var(--primary-light); }
        .stat-card.s-present .stat-icon { background:#e0f7ef; color:var(--success); }
        .stat-card.s-absent  .stat-icon { background:#fde8ea; color:var(--danger); }
        .stat-card.s-leave   .stat-icon { background:#e2f2fd; color:var(--info); }
        .stat-card.s-late    .stat-icon { background:#fef3e2; color:var(--warning); }
        .stat-num   { font-size:1.5rem; font-weight:700; line-height:1; }
        .stat-label { font-size:.72rem; color:var(--muted); margin-top:2px; }
        .content-wrap { padding:24px 28px 40px; }
        .filter-card { background:var(--card-bg); border-radius:var(--radius); box-shadow:var(--shadow); padding:20px 24px; margin-bottom:20px; }
        .filter-card .row { align-items:flex-end; }
        .filter-label { font-size:.78rem; font-weight:600; color:var(--muted); text-transform:uppercase; letter-spacing:.05em; margin-bottom:6px; }
        .form-inp { border:1.5px solid var(--border); border-radius:9px; padding:9px 14px; font-size:.88rem; color:var(--text); background:#fff; width:100%; outline:none; transition:border-color .2s, box-shadow .2s; }
        .form-inp:focus { border-color:var(--primary-light); box-shadow:0 0 0 3px rgba(37,80,168,.12); }
        .btn-filter { background:linear-gradient(135deg,var(--primary),var(--primary-light)); color:#fff; border:none; border-radius:9px; padding:9px 24px; font-size:.88rem; font-weight:600; cursor:pointer; display:flex; align-items:center; gap:7px; transition:opacity .2s; }
        .btn-filter:hover { opacity:.9; }
        .btn-clear { background:#fff; color:var(--muted); border:1.5px solid var(--border); border-radius:9px; padding:9px 16px; font-size:.88rem; text-decoration:none; display:flex; align-items:center; gap:7px; transition:background .2s; }
        .btn-clear:hover { background:#f2f5fb; color:var(--text); }
        .btn-back  { background:#fff; color:var(--primary); border:1.5px solid var(--primary); border-radius:9px; padding:9px 20px; font-size:.88rem; text-decoration:none; display:flex; align-items:center; gap:7px; transition:background .2s, color .2s; }
        .btn-back:hover { background:var(--primary); color:#fff; }
        .table-card { background:var(--card-bg); border-radius:var(--radius); box-shadow:var(--shadow); overflow:hidden; }
        .table-card-header { background:var(--primary); color:#fff; padding:16px 24px; font-size:.95rem; font-weight:600; display:flex; align-items:center; gap:10px; }
        .table-card-header .badge-count { background:rgba(255,255,255,0.2); border-radius:20px; padding:3px 12px; font-size:.78rem; margin-right:auto; }
        .btn-print { background:rgba(255,255,255,0.15); color:#fff; border:1px solid rgba(255,255,255,0.3); border-radius:8px; padding:6px 16px; font-size:.8rem; cursor:pointer; transition:background .2s; }
        .btn-print:hover { background:rgba(255,255,255,0.25); }
        .tbl-search-wrap { position:relative; }
        .tbl-search-wrap input { background:rgba(255,255,255,0.15); border:1px solid rgba(255,255,255,0.25); border-radius:8px; color:#fff; padding:6px 14px 6px 36px; font-size:.82rem; outline:none; width:180px; }
        .tbl-search-wrap input::placeholder { color:rgba(255,255,255,0.6); }
        .tbl-search-icon { position:absolute; right:10px; top:50%; transform:translateY(-50%); color:rgba(255,255,255,0.7); font-size:.85rem; }
        .att-table { width:100%; border-collapse:collapse; }
        .att-table thead th { background:#f2f5fb; color:var(--muted); font-size:.78rem; font-weight:600; text-transform:uppercase; letter-spacing:.06em; padding:12px 20px; border-bottom:1px solid var(--border); text-align:right; }
        .att-table tbody tr { border-bottom:1px solid var(--border); transition:background .15s; }
        .att-table tbody tr:last-child { border-bottom:none; }
        .att-table tbody tr:hover { background:#f8fafd; }
        .att-table td { padding:13px 20px; vertical-align:middle; }
        .att-row.hidden { display:none; }
        .row-num { width:34px; height:34px; border-radius:50%; background:#eef1f7; color:var(--muted); font-size:.78rem; font-weight:600; display:inline-flex; align-items:center; justify-content:center; }
        .staff-name { display:flex; align-items:center; gap:12px; }
        .avatar { width:38px; height:38px; border-radius:50%; background:linear-gradient(135deg,var(--primary),var(--primary-light)); color:#fff; font-size:.85rem; font-weight:600; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
        .staff-fullname { font-size:.9rem; font-weight:500; }
        .status-badge { display:inline-flex; align-items:center; gap:6px; border-radius:20px; padding:5px 14px; font-size:.8rem; font-weight:600; }
        .s-present-badge { background:#e0f7ef; color:#0d6b4f; }
        .s-absent-badge  { background:#fde8ea; color:#a01c2b; }
        .s-late-badge    { background:#fef3e2; color:#8a5d00; }
        .s-leave-badge   { background:#e2f2fd; color:#1a6fa8; }
        .empty-state { text-align:center; padding:60px 20px; color:var(--muted); }
        .empty-state i { font-size:3rem; margin-bottom:14px; opacity:.35; }
        .empty-state p { font-size:.95rem; }
        .remark-pill { background:#f2f5fb; border-radius:6px; padding:4px 10px; font-size:.8rem; color:var(--muted); display:inline-block; }
        @media print { .topnav,.filter-card,.btn-back,.btn-print,.tbl-search-wrap { display:none!important; } body { background:#fff; } .page-header { -webkit-print-color-adjust:exact; print-color-adjust:exact; } }
        @media(max-width:768px){ .topnav { padding:0 16px; } .page-header { padding:24px 20px 20px; } .stats-row { padding:16px 16px 0; gap:10px; } .content-wrap { padding:16px 14px 30px; } }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="topnav">
    <a class="brand" href="admin_dashboard.php"><i class="fas fa-graduation-cap"></i><span>اډمین پینل</span></a>
    <div class="nav-right">
        <div class="user-pill"><i class="fas fa-user-circle"></i><?php echo htmlspecialchars($_SESSION['username']); ?></div>
        <a href="logout.php" class="btn-logout"><i class="fas fa-sign-out-alt"></i> وتل</a>
    </div>
</nav>

<!-- Page Header -->
<div class="page-header">
    <h1><i class="fas fa-history" style="color:var(--accent);margin-left:10px;"></i> د حاضري راپور</h1>
    <div class="date-badge mt-2"><i class="fas fa-calendar-day"></i><?php echo htmlspecialchars($displayShamsi); ?></div>
</div>

<!-- Stats Cards -->
<div class="stats-row">
    <?php $active = $filter_status; ?>
    <a href="<?php echo $base; ?>" class="stat-card s-total <?php echo (!$active)?'active':''; ?>">
        <div class="stat-icon"><i class="fas fa-users"></i></div>
        <div><div class="stat-num"><?php echo $totalRecords; ?></div><div class="stat-label">ټول استادان</div></div>
    </a>
    <a href="<?php echo $base.'&status=Present'; ?>" class="stat-card s-present <?php echo ($active==='Present')?'active':''; ?>">
        <div class="stat-icon"><i class="fas fa-user-check"></i></div>
        <div><div class="stat-num"><?php echo $summary['Present']; ?></div><div class="stat-label">حاضر</div></div>
    </a>
    <a href="<?php echo $base.'&status=Absent'; ?>" class="stat-card s-absent <?php echo ($active==='Absent')?'active':''; ?>">
        <div class="stat-icon"><i class="fas fa-user-times"></i></div>
        <div><div class="stat-num"><?php echo $summary['Absent']; ?></div><div class="stat-label">غائب</div></div>
    </a>
    <a href="<?php echo $base.'&status=Leave'; ?>" class="stat-card s-leave <?php echo ($active==='Leave')?'active':''; ?>">
        <div class="stat-icon"><i class="fas fa-umbrella-beach"></i></div>
        <div><div class="stat-num"><?php echo $summary['Leave']; ?></div><div class="stat-label">رخصت</div></div>
    </a>
    <a href="<?php echo $base.'&status=Late'; ?>" class="stat-card s-late <?php echo ($active==='Late')?'active':''; ?>">
        <div class="stat-icon"><i class="fas fa-user-clock"></i></div>
        <div><div class="stat-num"><?php echo $summary['Late']; ?></div><div class="stat-label">ناروغه</div></div>
    </a>
</div>

<div class="content-wrap">

    <!-- Filter Form -->
    <div class="filter-card">
        <form method="GET" id="filterForm">
            <div class="row g-3">
                <div class="col-md-3 col-6">
                    <div class="filter-label">نیټه</div>
                    <input type="text" name="date" class="form-inp" id="shamsiDatepicker"
                           value="<?php echo htmlspecialchars($filter_date_shamsi); ?>" autocomplete="off">
                </div>
                <div class="col-md-3 col-6">
                    <div class="filter-label">وضعیت</div>
                    <select name="status" class="form-inp" id="statusSelect">
                        <option value="">ټول وضعیتونه</option>
                        <option value="Present" <?php echo ($filter_status==='Present')?'selected':''; ?>>✅ حاضر</option>
                        <option value="Absent"  <?php echo ($filter_status==='Absent') ?'selected':''; ?>>❌ غائب</option>
                        <option value="Late"    <?php echo ($filter_status==='Late')   ?'selected':''; ?>>🕐 ناروغه</option>
                        <option value="Leave"   <?php echo ($filter_status==='Leave')  ?'selected':''; ?>>🏖 رخصت</option>
                    </select>
                </div>
                <div class="col-md-6 col-12 d-flex align-items-end gap-2 flex-wrap">
                    <button type="submit" class="btn-filter"><i class="fas fa-filter"></i> فلټر</button>
                    <a href="staff_attendance_view.php" class="btn-clear"><i class="fas fa-times"></i> پاکول</a>
                    <a href="staff_attendance_take.php" class="btn-back"><i class="fas fa-edit"></i> حاضري ثبتول</a>
                    <a href="staff.php" class="btn-filter" style="background:linear-gradient(135deg,#2d6a4f,#1b4332);">
                        <i class="fas fa-user-tie"></i> کارکوونکي
                    </a>
                    <button type="button" class="btn-filter" onclick="window.print()" style="background:linear-gradient(135deg,#555,#333);">
                        <i class="fas fa-print"></i> چاپ
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Table -->
    <div class="table-card">
        <div class="table-card-header">
            <i class="fas fa-list-ul"></i>
            <span>د حاضري لیست</span>
            <span class="badge-count"><?php echo count($records); ?> تن</span>
            <div class="tbl-search-wrap">
                <i class="fas fa-search tbl-search-icon"></i>
                <input type="text" id="viewSearch" placeholder="لټون...">
            </div>
            <button class="btn-print" onclick="window.print()"><i class="fas fa-print"></i></button>
        </div>

        <?php if (isset($errorMsg)): ?>
            <div class="alert alert-danger m-3"><?php echo $errorMsg; ?></div>
        <?php elseif (count($records) > 0): ?>
        <table class="att-table">
            <thead>
                <tr><th style="width:52px;">#</th><th>نوم او تخلص</th><th style="width:150px;">وضعیت</th><th>یادښت</th></tr>
            </thead>
            <tbody id="viewTable">
            <?php $counter = 1; foreach($records as $r):
                $initials = mb_substr($r['full_name'], 0, 2);
                $badgeClass = $badgeIcon = $badgeLabel = '';
                if($r['status']==='Present') { $badgeClass='s-present-badge'; $badgeIcon='fa-check-circle'; $badgeLabel='حاضر'; }
                elseif($r['status']==='Absent')  { $badgeClass='s-absent-badge';  $badgeIcon='fa-times-circle'; $badgeLabel='غائب'; }
                elseif($r['status']==='Late')    { $badgeClass='s-late-badge';    $badgeIcon='fa-clock';        $badgeLabel='ناروغه'; }
                else                             { $badgeClass='s-leave-badge';   $badgeIcon='fa-umbrella-beach';$badgeLabel='رخصت'; }
            ?>
            <tr class="att-row" data-name="<?php echo strtolower($r['full_name']); ?>">
                <td><span class="row-num"><?php echo $counter++; ?></span></td>
                <td><div class="staff-name"><div class="avatar"><?php echo htmlspecialchars($initials); ?></div><span class="staff-fullname"><?php echo htmlspecialchars($r['full_name']); ?></span></div></td>
                <td><span class="status-badge <?php echo $badgeClass; ?>"><i class="fas <?php echo $badgeIcon; ?>"></i><?php echo $badgeLabel; ?></span></td>
                <td><?php if(!empty($r['remarks'])): ?><span class="remark-pill"><i class="fas fa-sticky-note" style="margin-left:4px;"></i><?php echo htmlspecialchars($r['remarks']); ?></span><?php else: ?><span style="color:var(--border);">—</span><?php endif; ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
        <div class="empty-state"><i class="fas fa-inbox d-block"></i><p>د دې نیټې لپاره کوم استاد نشته چې فلټر سره سمون ولري.</p><a href="staff_attendance_take.php" class="btn-filter d-inline-flex mt-2" style="margin:auto;"><i class="fas fa-plus"></i> حاضري ثبت کړئ</a></div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jalali-datepicker@latest/dist/js/jalali-datepicker.min.js"></script>
<script>
document.getElementById('viewSearch').addEventListener('input', function() {
    const q = this.value.toLowerCase();
    document.querySelectorAll('#viewTable .att-row').forEach(row => {
        row.classList.toggle('hidden', !row.dataset.name.includes(q));
    });
});
document.addEventListener('DOMContentLoaded', function() {
    var dp = document.getElementById('shamsiDatepicker');
    if (dp) {
        jalaliDatepicker.startWatch({
            time: false,
            autoShow: true,
            format: 'yyyy/mm/dd',
            minDate: '1300/01/01',
            maxDate: '1500/12/29',
            separator: '/'
        });
    }
});
</script>
</body>
</html>