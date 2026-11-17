
<?php
session_start();
require_once 'database.php';
requireLogin();

// یوازې استاد یا کارکوونکي ته اجازه (role_id = 2)
if(!isset($_SESSION['role_id']) || $_SESSION['role_id'] != 2) {
    header('Location: index.php');
    exit();
}

$staff_id = $_SESSION['staff_id'];

// ============================================================
// د شمسي کلیز دقیق توابع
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

function getJalaliMonthName($month) {
    $months = ['حمل', 'ثور', 'جوزا', 'سرطان', 'اسد', 'سنبله', 'میزان', 'عقرب', 'قوس', 'جدی', 'دلو', 'حوت'];
    return $months[$month - 1] ?? 'نامعلوم';
}

// ============================================================
// د نیټې د سمولو لپاره اصلاح شوې تابع
// ============================================================
function fixAndDisplayDate($date_str) {
    $date_str = trim($date_str);
    
    // که د ' ' (فضا) سره وي، لومړۍ برخه واخلئ
    if (strpos($date_str, ' ') !== false) {
        $parts = explode(' ', $date_str);
        $date_str = $parts[0];
    }
    
    // ۱) که د '/' سره وي – شمسي بڼه
    if (strpos($date_str, '/') !== false) {
        $parts = explode('/', $date_str);
        if (count($parts) == 3) {
            $j_y = (int)$parts[0];
            $j_m = (int)$parts[1];
            $j_d = (int)$parts[2];
            if ($j_y >= 1300 && $j_y <= 1500 && $j_m >= 1 && $j_m <= 12 && $j_d >= 1 && $j_d <= 31) {
                return displayJalaliDateWithWeekday($j_y, $j_m, $j_d);
            }
        }
    }
    
    // ۲) که د '-' سره وي – کیدای شي میلادي وي یا شمسي
    if (strpos($date_str, '-') !== false) {
        $parts = explode('-', $date_str);
        if (count($parts) == 3) {
            $y = (int)$parts[0];
            $m = (int)$parts[1];
            $d = (int)$parts[2];
            
            // که کال د ۱۳۰۰ او ۱۵۰۰ ترمنځ وي، نو شمسي ده
            if ($y >= 1300 && $y <= 1500 && $m >= 1 && $m <= 12 && $d >= 1 && $d <= 31) {
                return displayJalaliDateWithWeekday($y, $m, $d);
            }
            
            // که کال د ۱۹۰۰ او ۲۱۰۰ ترمنځ وي، نو میلادي ده، یې شمسي کړئ
            if ($y >= 1900 && $y <= 2100 && checkdate($m, $d, $y)) {
                list($j_y, $j_m, $j_d) = gregorianToJalali($y, $m, $d);
                return displayJalaliDateWithWeekday($j_y, $j_m, $j_d);
            }
        }
    }
    
    // ۳) که هیڅ هم سم نه و، نو د خطا پیغام
    return $date_str . ' (ناسمه نیټه)';
}

// ============================================================
// د حاضري ریکارډونه راوړل (پرته له فلټر څخه)
// ============================================================
$query = "SELECT staff_attendance_id, attendance_date, status, remarks 
          FROM attendance_staff 
          WHERE staff_id = ?
          ORDER BY attendance_date DESC";
$stmt = $pdo->prepare($query);
$stmt->execute([$staff_id]);
$attendance_records = $stmt->fetchAll();

// ============================================================
// احصایې
// ============================================================
$total_days = count($attendance_records);
$present_count = $absent_count = $late_count = $leave_count = 0;
foreach ($attendance_records as $rec) {
    switch($rec['status']) {
        case 'Present': $present_count++; break;
        case 'Absent': $absent_count++; break;
        case 'Late': $late_count++; break;
        case 'Leave': $leave_count++; break;
    }
}

$today = getTodayJalali();
$today_display = displayJalaliDateWithWeekday($today[0], $today[1], $today[2]);
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>زما حاضري | د استاد پورټل</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f0f2f5; font-family: 'Segoe UI', Tahoma, sans-serif; direction: rtl; }
        .card { border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.08); border: none; }
        .table th { background: #1e3c72; color: white; font-weight: 600; }
        .table td { vertical-align: middle; }
        .status-present { color: #059669; font-weight: 700; background: #d1fae5; padding: 4px 12px; border-radius: 20px; display: inline-block; }
        .status-absent { color: #dc2626; font-weight: 700; background: #fee2e2; padding: 4px 12px; border-radius: 20px; display: inline-block; }
        .status-late { color: #d97706; font-weight: 700; background: #fef3c7; padding: 4px 12px; border-radius: 20px; display: inline-block; }
        .status-leave { color: #2563eb; font-weight: 700; background: #dbeafe; padding: 4px 12px; border-radius: 20px; display: inline-block; }
        .stats-card { background: white; border-radius: 12px; padding: 15px 20px; text-align: center; box-shadow: 0 2px 8px rgba(0,0,0,0.06); border-right: 4px solid #1e3c72; }
        .stats-number { font-size: 2rem; font-weight: 700; color: #1e3c72; }
        .stats-label { color: #6b7280; font-size: 0.85rem; }
        .btn-primary { background: #1e3c72; border: none; }
        .btn-primary:hover { background: #152d55; }
        .empty-state { text-align: center; padding: 40px 20px; color: #6b7280; }
        .empty-state i { font-size: 3rem; opacity: 0.3; margin-bottom: 15px; }
        .attendance-date { font-weight: 600; color: #1e293b; }
        .remarks-text { color: #6b7280; font-size: 0.9rem; }
    </style>
</head>
<body>
<nav class="navbar navbar-dark bg-dark sticky-top shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="teacher_dashboard.php">
            <i class="fas fa-chalkboard-user me-2"></i> د استاد پورټل
        </a>
        <div class="d-flex align-items-center">
            <span class="text-light me-3 d-none d-sm-inline">
                <i class="fas fa-calendar-day me-1"></i> 
                <?php echo htmlspecialchars($today_display); ?>
            </span>
            <a href="logout.php" class="btn btn-danger btn-sm px-3">
                <i class="fas fa-sign-out-alt"></i> وتل
            </a>
        </div>
    </div>
</nav>

<div class="container mt-4">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold text-dark">
                <i class="fas fa-calendar-check text-primary me-2"></i> زما حاضري
            </h2>
            <p class="text-muted mb-0">
                <i class="fas fa-clock me-1"></i> نن: <?php echo htmlspecialchars($today_display); ?>
            </p>
        </div>
        <div>
            <a href="teacher_dashboard.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-right me-1"></i> بیرته ډشبورډ
            </a>
        </div>
    </div>

    <!-- احصایې -->
    <?php if ($total_days > 0): ?>
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="stats-card">
                <div class="stats-number"><?php echo $total_days; ?></div>
                <div class="stats-label">ټول ورځې</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stats-card" style="border-right-color: #059669;">
                <div class="stats-number" style="color: #059669;"><?php echo $present_count; ?></div>
                <div class="stats-label">حاضر</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stats-card" style="border-right-color: #dc2626;">
                <div class="stats-number" style="color: #dc2626;"><?php echo $absent_count; ?></div>
                <div class="stats-label">غائب</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stats-card" style="border-right-color: #d97706;">
                <div class="stats-number" style="color: #d97706;"><?php echo $late_count + $leave_count; ?></div>
                <div class="stats-label">ناروغه / رخصت</div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- د حاضري جدول -->
    <div class="card">
        <div class="card-header bg-primary text-white py-3">
            <div class="d-flex justify-content-between align-items-center flex-wrap">
                <div>
                    <i class="fas fa-list me-2"></i> د حاضري ریکارډونه
                    <span class="badge bg-light text-dark ms-2"><?php echo $total_days; ?> ثبت</span>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <?php if(count($attendance_records) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th><i class="fas fa-calendar-day me-1"></i> نیټه (شمسي)</th>
                                <th><i class="fas fa-info-circle me-1"></i> حالت</th>
                                <th><i class="fas fa-pencil me-1"></i> یادښت</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $counter = 1;
                            foreach($attendance_records as $rec): 
                                $date_display = fixAndDisplayDate($rec['attendance_date']);
                                
                                $status_class = '';
                                $status_text = '';
                                switch($rec['status']) {
                                    case 'Present': $status_class = 'status-present'; $status_text = 'حاضر'; break;
                                    case 'Absent':  $status_class = 'status-absent';  $status_text = 'غائب'; break;
                                    case 'Late':    $status_class = 'status-late';    $status_text = 'ناروغه'; break;
                                    case 'Leave':   $status_class = 'status-leave';   $status_text = 'رخصت'; break;
                                    default:        $status_class = ''; $status_text = htmlspecialchars($rec['status']);
                                }
                            ?>
                            <tr>
                                <td><?php echo $counter++; ?></td>
                                <td class="attendance-date">
                                    <i class="fas fa-calendar-alt text-muted me-1"></i>
                                    <?php echo htmlspecialchars($date_display); ?>
                                </td>
                                <td>
                                    <span class="<?php echo $status_class; ?>">
                                        <?php echo $status_text; ?>
                                    </span>
                                </td>
                                <td class="remarks-text">
                                    <?php if ($rec['remarks']): ?>
                                        <i class="fas fa-comment text-muted me-1"></i>
                                        <?php echo htmlspecialchars($rec['remarks']); ?>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-calendar-times"></i>
                    <h5>هیڅ حاضري ریکارډ نشته</h5>
                    <p class="text-muted">ستاسو لپاره تر اوسه هیڅ حاضري ریکارډ نه دی موندل شوی.</p>
                </div>
            <?php endif; ?>
        </div>
        <?php if(count($attendance_records) > 0): ?>
        <div class="card-footer bg-light py-2 text-muted small">
            <div class="d-flex justify-content-between flex-wrap">
                <span><i class="fas fa-check-circle text-success me-1"></i> حاضر: <?php echo $present_count; ?></span>
                <span><i class="fas fa-times-circle text-danger me-1"></i> غائب: <?php echo $absent_count; ?></span>
                <span><i class="fas fa-clock text-warning me-1"></i> ناروغه: <?php echo $late_count; ?></span>
                <span><i class="fas fa-umbrella-beach text-primary me-1"></i> رخصت: <?php echo $leave_count; ?></span>
                <span><i class="fas fa-calendar-alt me-1"></i> ټول: <?php echo $total_days; ?></span>
            </div>
        </div>
        <?php endif; ?>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>