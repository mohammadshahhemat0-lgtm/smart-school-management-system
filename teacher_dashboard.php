
<?php
session_start();
require_once 'database.php';
requireLogin();

if (!isset($_SESSION['role_id']) || $_SESSION['role_id'] != 2) {
    header('Location: final_login.php');
    exit();
}

// ========================================================
// د شمسي کلیز توابع (افغانستان)
// ========================================================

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

function getTodayJalali() {
    date_default_timezone_set('Asia/Kabul');
    list($jy, $jm, $jd) = gregorianToJalali(date('Y'), date('m'), date('d'));
    return array($jy, $jm, $jd);
}

function displayJalaliDate($j_y, $j_m, $j_d) {
    $weekdays_pashto = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];
    $months_pashto = ['حمل', 'ثور', 'جوزا', 'سرطان', 'اسد', 'سنبله', 'میزان', 'عقرب', 'قوس', 'جدی', 'دلو', 'حوت'];
    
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
    
    $timestamp = mktime(0, 0, 0, $gm, $gd, $gy);
    $weekday_index = date('w', $timestamp);
    $weekday_name = $weekdays_pashto[$weekday_index];
    
    return $weekday_name . '، ' . $j_d . ' ' . $months_pashto[$j_m - 1] . ' ' . $j_y;
}

function displayJalaliDateShort($j_y, $j_m, $j_d) {
    return sprintf("%04d/%02d/%02d", $j_y, $j_m, $j_d);
}

// ========================================================
// نن ورځ په میلادي او شمسي کې
// ========================================================
$today_gregorian = date('Y-m-d');
$today_jalali = getTodayJalali();
$today_shamsi = displayJalaliDate($today_jalali[0], $today_jalali[1], $today_jalali[2]);
$today_shamsi_short = displayJalaliDateShort($today_jalali[0], $today_jalali[1], $today_jalali[2]);
$today_shamsi_db = sprintf("%04d-%02d-%02d", $today_jalali[0], $today_jalali[1], $today_jalali[2]);

// ========================================================
// staff_id
// ========================================================
$staff_id = $_SESSION['staff_id'] ?? null;

if (!$staff_id && isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT staff_id FROM users WHERE users_id = ? AND staff_id IS NOT NULL LIMIT 1");
    $stmt->execute([$_SESSION['user_id']]);
    $row = $stmt->fetch();
    if ($row && $row['staff_id']) {
        $staff_id = (int)$row['staff_id'];
        $_SESSION['staff_id'] = $staff_id;
    }
}

if (!$staff_id) {
    session_destroy();
    header('Location: final_login.php');
    exit();
}

// ========================================================
// د نن ورځې حاضري – یوازې شمسي چک
// ========================================================
$attendance_status = null;

$stmt = $pdo->prepare("SELECT status FROM attendance_staff WHERE staff_id = ? AND attendance_date = ?");
$stmt->execute([$staff_id, $today_shamsi_db]);
$status = $stmt->fetchColumn();
if ($status) {
    $attendance_status = $status;
}

// ========================================================
// د تشخیص لپاره: که حاضري ونه موندل شوه، د دې استاد وروستی ریکارډ وګورئ
// ========================================================
$debug_last_attendance = null;
if ($attendance_status === null) {
    $stmt = $pdo->prepare("SELECT attendance_date, status FROM attendance_staff WHERE staff_id = ? ORDER BY attendance_date DESC LIMIT 1");
    $stmt->execute([$staff_id]);
    $last = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($last) {
        $debug_last_attendance = "وروستی ثبت شوی ریکارډ: نیټه {$last['attendance_date']}، حالت {$last['status']}";
    } else {
        $debug_last_attendance = "د دې استاد لپاره هیڅ ریکارډ نه دی موندل شوی.";
    }
}

// د حالت نوم په پښتو
$todayAttendance = 'ثبت شوې نه ده';
if ($attendance_status) {
    $map = [
        'Present' => 'حاضر',
        'Absent' => 'غائب',
        'Late' => 'ناروغه',
        'Leave' => 'رخصت'
    ];
    $todayAttendance = $map[$attendance_status] ?? $attendance_status;
}

// =============================================
// د Supervisor دندې
// =============================================
$supervisor_assignments = [];
$is_supervisor = false;

$stmt = $pdo->prepare("
    SELECT ss.class_id, ss.section_id, c.class_name, sec.section_name
    FROM supervisor_scope ss
    JOIN classes  c   ON c.class_id     = ss.class_id
    JOIN sections sec ON sec.section_id = ss.section_id
    WHERE ss.teacher_id = ?
    ORDER BY c.class_name, sec.section_name
");
$stmt->execute([$staff_id]);
$supervisor_assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);
$is_supervisor = count($supervisor_assignments) > 0;

// Backup sync from guardians
if (!$is_supervisor && isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("
        SELECT g.class_id, g.section_id, c.class_name, sec.section_name
        FROM guardians g
        JOIN classes  c   ON c.class_id     = g.class_id
        JOIN sections sec ON sec.section_id = g.section_id
        WHERE g.user_id = ? AND g.is_active = 1
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $guardian_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($guardian_rows) > 0) {
        foreach ($guardian_rows as $gr) {
            try {
                $chk = $pdo->prepare("SELECT id FROM supervisor_scope WHERE teacher_id = ? AND class_id = ? AND section_id = ?");
                $chk->execute([$staff_id, $gr['class_id'], $gr['section_id']]);
                if (!$chk->fetch()) {
                    $pdo->prepare("
                        INSERT INTO supervisor_scope (teacher_id, class_id, section_id, assigned_by, created_at)
                        VALUES (?, ?, ?, ?, NOW())
                    ")->execute([$staff_id, $gr['class_id'], $gr['section_id'], $_SESSION['user_id']]);
                }
            } catch (PDOException $e) {
                // duplicate ignore
            }
        }

        $stmt = $pdo->prepare("
            SELECT ss.class_id, ss.section_id, c.class_name, sec.section_name
            FROM supervisor_scope ss
            JOIN classes  c   ON c.class_id     = ss.class_id
            JOIN sections sec ON sec.section_id = ss.section_id
            WHERE ss.teacher_id = ?
            ORDER BY c.class_name, sec.section_name
        ");
        $stmt->execute([$staff_id]);
        $supervisor_assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $is_supervisor = count($supervisor_assignments) > 0;
    }
}

// =============================================
// د استاد مضامین
// =============================================
$stmt = $pdo->prepare("
    SELECT s.subject_name, c.class_name, sec.section_name, sa.class_id, sa.section_id
    FROM subject_assignment sa
    JOIN subjects  s   ON sa.subject_id  = s.subject_id
    JOIN classes   c   ON sa.class_id    = c.class_id
    LEFT JOIN sections sec ON sa.section_id = sec.section_id
    WHERE sa.staff_id = ?
");
$stmt->execute([$staff_id]);
$subjects = $stmt->fetchAll();

// =============================================
// د ټولګیو او برخو لیست (د سوپروایزر او نورو لپاره اړین دی، خو دلته یې د احصایې لپاره نه کاروو)
// =============================================
$classes_for_attendance = [];
if ($is_supervisor) {
    foreach ($supervisor_assignments as $a) {
        $classes_for_attendance[] = [
            'class_id' => $a['class_id'],
            'section_id' => $a['section_id'],
            'class_name' => $a['class_name'],
            'section_name' => $a['section_name']
        ];
    }
} else {
    $seen = [];
    foreach ($subjects as $subj) {
        $key = $subj['class_id'] . '_' . $subj['section_id'];
        if (!isset($seen[$key])) {
            $seen[$key] = true;
            $classes_for_attendance[] = [
                'class_id' => $subj['class_id'],
                'section_id' => $subj['section_id'],
                'class_name' => $subj['class_name'],
                'section_name' => $subj['section_name'] ?? ''
            ];
        }
    }
}

// =============================================
// د زده کونکو شمېر (یوازې د کارت لپاره)
// =============================================
$myStudentsCount = 0;
if (count($classes_for_attendance) > 0) {
    $placeholders = implode(',', array_fill(0, count($classes_for_attendance), '(?,?)'));
    $params = [];
    foreach ($classes_for_attendance as $a) {
        $params[] = $a['class_id'];
        $params[] = $a['section_id'];
    }
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM student
        WHERE (class_id, section_id) IN ($placeholders)
    ");
    $stmt->execute($params);
    $myStudentsCount = (int)$stmt->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>د استاد ډشبورډ | <?php echo htmlspecialchars($_SESSION['username']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f0f2f5; font-family: 'Segoe UI', sans-serif; }
        .stat-card { background: white; border-radius: 15px; padding: 20px; box-shadow: 0 5px 15px rgba(0,0,0,0.08); transition: transform 0.3s; margin-bottom: 20px; }
        .stat-card:hover { transform: translateY(-5px); }
        .welcome-banner { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 15px; padding: 25px; margin-bottom: 25px; }
        .quick-link { background: white; border-radius: 15px; padding: 15px; text-align: center; transition: all 0.3s; text-decoration: none; display: block; margin-bottom: 15px; }
        .quick-link:hover { transform: translateY(-3px); box-shadow: 0 8px 20px rgba(0,0,0,0.1); }
        .supervisor-panel { background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%); border-radius: 15px; padding: 20px; margin-bottom: 25px; border-right: 5px solid #e74c3c; }
        .supervisor-title { color: #c0392b; font-weight: bold; margin-bottom: 15px; }
        .assignment-badge { background: #2c3e66; color: white; border-radius: 10px; padding: 12px; margin-bottom: 10px; transition: all 0.3s; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; }
        .assignment-badge:hover { background: #1a252f; transform: translateX(-5px); }
        .btn-attendance { background: #27ae60; color: white; padding: 5px 12px; border-radius: 20px; text-decoration: none; font-size: 12px; white-space: nowrap; }
        .btn-attendance:hover { background: #219a52; color: white; }
        .btn-report { background: #17a2b8; color: white; padding: 5px 12px; border-radius: 20px; text-decoration: none; font-size: 12px; white-space: nowrap; }
        .btn-report:hover { background: #138496; color: white; }
        .no-access-note { background: #fff3cd; border: 1px solid #ffc107; border-radius: 10px; padding: 10px 15px; font-size: 0.85rem; color: #856404; }
        .debug-info { background: #fff3cd; border: 1px solid #ffc107; border-radius: 5px; padding: 8px 12px; font-size: 0.85rem; margin-top: 10px; color: #856404; }
        @media (max-width: 768px) { .assignment-badge { flex-direction: column; align-items: stretch; } }
    </style>
</head>
<body>
   
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container-fluid">
        <a class="navbar-brand" href="#"><i class="fas fa-chalkboard-user"></i> د استاد پورټل</a>
        <div class="ms-auto">
            <span class="text-white me-3">
                <i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['username']); ?>
            </span>
            <a href="logout.php" class="btn btn-danger btn-sm">
                <i class="fas fa-sign-out-alt"></i> وتل
            </a>
        </div>
    </div>
</nav>

<div class="container-fluid p-4">
    <div class="welcome-banner">
        <h2>
            <i class="fas fa-hand-peace"></i>
            سلام استاد <?php echo htmlspecialchars($_SESSION['username']); ?>!
        </h2>
        <p class="mb-0">
            نن ورځ ستاسو حاضري: <strong><?php echo htmlspecialchars($todayAttendance); ?></strong>
            &nbsp;|&nbsp;
            <small>نن: <?php echo htmlspecialchars($today_shamsi); ?></small>
            &nbsp;|&nbsp;
            <small>Staff ID: <?php echo $staff_id; ?></small>
            &nbsp;|&nbsp;
            <small>شمسي نیټه (DB): <?php echo $today_shamsi_db; ?></small>
        </p>
        
        <?php if ($attendance_status === null): ?>
        <div class="mt-2" style="background:rgba(255,255,255,0.2);padding:5px 10px;border-radius:5px;font-size:0.85rem;">
            <i class="fas fa-info-circle"></i> د نن ورځې لپاره حاضري ریکارډ ونه موندل شو.
            <?php if ($debug_last_attendance): ?>
                <br><small><i class="fas fa-search"></i> <?php echo $debug_last_attendance; ?></small>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Supervisor Panel -->
    <?php if ($is_supervisor): ?>
    <div class="supervisor-panel">
        <div class="supervisor-title">
            <i class="fas fa-chalkboard"></i> د سوپروایزر پینل
            <span class="badge bg-danger ms-2">نظارتي واک</span>
        </div>
        <p>تاسو د لاندې ټولګیو او برخو لپاره د حاضري اخیستو مسؤلیت لرئ:</p>
        <div class="row">
            <?php foreach ($supervisor_assignments as $a): ?>
            <div class="col-md-6">
                <div class="assignment-badge">
                    <span>
                        <i class="fas fa-school me-1"></i>
                        <strong><?php echo htmlspecialchars($a['class_name']); ?></strong>
                        <i class="fas fa-layer-group ms-2 me-1"></i>
                        برخه: <?php echo htmlspecialchars($a['section_name']); ?>
                    </span>
                    <div>
                        <a href="supervisor_attendance.php?class_id=<?php echo (int)$a['class_id']; ?>&section_id=<?php echo (int)$a['section_id']; ?>"
                           class="btn-attendance">
                            <i class="fas fa-calendar-check"></i> حاضري واخلئ
                        </a>
                        <a href="attendance_report.php" class="btn-report">
                            <i class="fas fa-clipboard-list"></i> راپور
                        </a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php else: ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i> 
            تاسو ته د سوپروایزر کوم ټولګی یا برخه نه ده ټاکل شوې.
        </div>
    <?php endif; ?>

    <!-- ======================================== -->
    <!-- د زده کونکو د حاضري احصایه لرې شوه       -->
    <!-- ======================================== -->

    <!-- احصایوي کارډونه -->
    <div class="row g-4">
        <div class="col-md-4">
            <div class="stat-card text-center">
                <i class="fas fa-book fa-3x text-primary mb-2"></i>
                <h3><?php echo count($subjects); ?></h3>
                <p class="text-muted">ستاسو مضامین</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card text-center">
                <i class="fas fa-users fa-3x text-success mb-2"></i>
                <?php if ($myStudentsCount > 0): ?>
                    <h3><?php echo $myStudentsCount; ?></h3>
                    <p class="text-muted">ستاسو ټولګیو زده کونکي</p>
                <?php else: ?>
                    <h3><i class="fas fa-lock text-muted"></i></h3>
                    <p class="text-muted">لاسرسی نشته</p>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card text-center">
                <i class="fas fa-calendar-check fa-3x text-warning mb-2"></i>
                <h3><a href="my_attendance.php" class="text-decoration-none">وګورئ</a></h3>
                <p class="text-muted">زما حاضري</p>
            </div>
        </div>
    </div>

    <div class="row mt-4">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-primary text-white">ستاسو مضامین</div>
                <div class="card-body">
                    <?php if (count($subjects) > 0): ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($subjects as $subject): ?>
                            <li class="list-group-item">
                                <i class="fas fa-book-open text-primary me-2"></i>
                                <?php echo htmlspecialchars($subject['subject_name']); ?> —
                                ټولګی: <?php echo htmlspecialchars($subject['class_name']); ?>
                                <?php if ($subject['section_name']): ?>
                                    — برخه: <?php echo htmlspecialchars($subject['section_name']); ?>
                                <?php endif; ?>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <div class="alert alert-warning mb-0">
                            تاسو ته هیڅ مضمون نه دی ټاکل شوی
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-success text-white">چټک لینکونه</div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-6">
                            <a href="profile.php" class="quick-link">
                                <i class="fas fa-user-edit fa-2x text-primary"></i>
                                <p class="mt-2 mb-0">پروفایل</p>
                            </a>
                        </div>
                        <div class="col-6">
                            <a href="teacher_grades.php" class="quick-link">
                                <i class="fas fa-star fa-2x text-warning"></i>
                                <p class="mt-2 mb-0">نمرې ورکول</p>
                            </a>
                        </div>
                        <div class="col-6">
                            <a href="my_attendance.php" class="quick-link">
                                <i class="fas fa-calendar-check fa-2x text-success"></i>
                                <p class="mt-2 mb-0">زما حاضري</p>
                            </a>
                        </div>
                        <?php if ($is_supervisor): ?>
                        <div class="col-6">
                            <a href="attendance_report.php" class="quick-link" style="border: 2px solid #17a2b8;">
                                <i class="fas fa-clipboard-list fa-2x text-info"></i>
                                <p class="mt-2 mb-0">د حاضریو راپور</p>
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>