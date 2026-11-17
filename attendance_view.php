
<?php
session_start();
require_once 'database.php';

// ========== د شمسي نیټې تابع ==========
function getAfghanDate($date = null) {
    if ($date === null) {
        $date = date('Y-m-d');
    }
    $timestamp = strtotime($date);
    $gregorian = explode('-', date('Y-m-d', $timestamp));
    $year = (int)$gregorian[0];
    $month = (int)$gregorian[1];
    $day = (int)$gregorian[2];
    
    $months = [
        1 => 'وری', 2 => 'غویی', 3 => 'غبرګولی', 4 => 'چنګاښ',
        5 => 'زمری', 6 => 'وږی', 7 => 'تله', 8 => 'لړم',
        9 => 'لیندۍ', 10 => 'مرغومی', 11 => 'سلواغه', 12 => 'کب'
    ];
    
    $weekdays = [
        'Saturday' => 'شنبه', 'Sunday' => 'یکشنبه',
        'Monday' => 'دوشنبه', 'Tuesday' => 'سه‌شنبه',
        'Wednesday' => 'چهارشنبه', 'Thursday' => 'پنجشنبه',
        'Friday' => 'جمعه'
    ];
    
    $weekday = $weekdays[date('l', $timestamp)];
    
    $solar_year = $year - 621;
    $solar_month = $month;
    $solar_day = $day;
    $month_name = $months[(int)$solar_month] ?? $solar_month;
    $shamsi_short = sprintf("%04d/%02d/%02d", $solar_year, $solar_month, $solar_day);
    
    return [
        'gregorian'    => date('Y-m-d', $timestamp),
        'solar_year'   => $solar_year,
        'solar_month'  => $solar_month,
        'solar_day'    => $solar_day,
        'month_name'   => $month_name,
        'weekday'      => $weekday,
        'full_date'    => "{$weekday}، {$solar_day} {$month_name} {$solar_year}",
        'short_date'   => "{$solar_day}/{$solar_month}/{$solar_year}",
        'shamsi_short' => $shamsi_short,
    ];
}
// ===========================================

// ========== د نن ورځې شمسي نیټه او میاشت ==========
$afghan_today = getAfghanDate();
$today_shamsi = $afghan_today['shamsi_short'];
$current_month_year = sprintf("%04d/%02d", $afghan_today['solar_year'], $afghan_today['solar_month']);

// ========== د رول او نګران تشخیص ==========
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$is_admin = false;
$guardian_class_id    = null;
$guardian_section_id  = null;
$guardian_name_display = '';

$user_role = $_SESSION['role_id'] ?? $_SESSION['role'] ?? null;

if ($user_role == 1) {
    $is_admin = true;
} else {
    $stmt = $pdo->prepare("
        SELECT g.class_id, g.section_id, u.full_name
        FROM guardians g
        JOIN users u ON g.user_id = u.users_id
        WHERE g.user_id = ? AND g.is_active = 1
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $guardian = $stmt->fetch();

    if (!$guardian) {
        die("
        <!DOCTYPE html><html lang='ps'><head><meta charset='UTF-8'>
        <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'>
        </head><body class='d-flex justify-content-center align-items-center vh-100'>
        <div class='alert alert-danger text-center p-5'>
            <h4>⛔ اجازه نلرئ</h4>
            <p>تاسو د حاضري لیدلو اجازه نلرئ.</p>
            <a href='login.php' class='btn btn-primary'>بیرته ننوتل</a>
        </div></body></html>");
    }

    $guardian_class_id    = $guardian['class_id'];
    $guardian_section_id  = $guardian['section_id'];
    $guardian_name_display = $guardian['full_name'];
}

// ========== فلټرونه (شمسي) ==========
if ($is_admin) {
    $filter_class   = isset($_GET['class_id'])   ? (int)$_GET['class_id']   : 0;
    $filter_section = isset($_GET['section_id']) ? (int)$_GET['section_id'] : 0;
} else {
    $filter_class   = $guardian_class_id;
    $filter_section = $guardian_section_id;
}

$filter_date = isset($_GET['date']) && $_GET['date'] != '' ? trim($_GET['date']) : $today_shamsi;
$filter_status = isset($_GET['status']) && $_GET['status'] != '' ? $_GET['status'] : '';

$month_year = isset($_GET['month_year']) && $_GET['month_year'] != '' ? trim($_GET['month_year']) : $current_month_year;
$month_year_parts = explode('/', $month_year);
if (count($month_year_parts) == 2) {
    $year  = (int)$month_year_parts[0];
    $month = (int)$month_year_parts[1];
    $month_like = sprintf("%04d/%02d%%", $year, $month);
} else {
    $year  = $afghan_today['solar_year'];
    $month = $afghan_today['solar_month'];
    $month_like = sprintf("%04d/%02d%%", $year, $month);
}

// ========== اساسي ډاټا ==========
$classes = $pdo->query("SELECT class_id, class_name FROM classes ORDER BY class_name")->fetchAll();

$sections_raw = $pdo->query("SELECT section_id, section_name, class_id FROM sections ORDER BY class_id, section_name")->fetchAll();
$sections_by_class = [];
foreach ($sections_raw as $sec) {
    $sections_by_class[$sec['class_id']][] = $sec;
}

// ========== د حاضري ریکارډونه ==========
$query = "
    SELECT a.attendance_date, a.status,
           s.roll_no, s.student_id,
           u.full_name,
           c.class_name,
           sec.section_name
    FROM attendance_student a
    JOIN student s   ON a.student_id  = s.student_id
    JOIN users u     ON s.user_id     = u.users_id
    JOIN classes c   ON a.class_id    = c.class_id
    LEFT JOIN sections sec ON a.section_id = sec.section_id
    WHERE 1=1
";
$params = [];

if (!$is_admin) {
    $query .= " AND a.class_id = ? AND a.section_id = ?";
    $params[] = $guardian_class_id;
    $params[] = $guardian_section_id;
} else {
    if ($filter_class) {
        $query .= " AND a.class_id = ?";
        $params[] = $filter_class;
    }
    if ($filter_section) {
        $query .= " AND a.section_id = ?";
        $params[] = $filter_section;
    }
}

if ($filter_date) {
    $query .= " AND a.attendance_date = ?";
    $params[] = $filter_date;
}
if ($filter_status) {
    $valid = ['Present','Absent','Late','Leave'];
    if (in_array($filter_status, $valid)) {
        $query .= " AND a.status = ?";
        $params[] = $filter_status;
    }
}

$query .= " ORDER BY a.attendance_date DESC, s.roll_no ASC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$records = $stmt->fetchAll();

// ========== احصایې ==========
$total_present = $total_absent = $total_late = $total_leave = 0;
foreach ($records as $r) {
    match($r['status']) {
        'Present' => $total_present++,
        'Absent'  => $total_absent++,
        'Late'    => $total_late++,
        'Leave'   => $total_leave++,
        default   => null
    };
}
$total_all = count($records);

// ========== د میاشتني فیصدي ==========
$percentage_data  = [];
$percentage_error = '';

$perc_class   = $is_admin ? $filter_class   : $guardian_class_id;
$perc_section = $is_admin ? $filter_section : $guardian_section_id;

if ($perc_class > 0 && $perc_section > 0) {
    $studentStmt = $pdo->prepare("
        SELECT s.student_id, s.roll_no, u.full_name
        FROM student s
        JOIN users u ON s.user_id = u.users_id
        WHERE s.class_id = ? AND s.section_id = ?
        ORDER BY s.roll_no
    ");
    $studentStmt->execute([$perc_class, $perc_section]);
    $students_list = $studentStmt->fetchAll();

    $attStmt = $pdo->prepare("
        SELECT student_id, status
        FROM attendance_student
        WHERE class_id = ? AND section_id = ?
        AND attendance_date LIKE ?
    ");
    $attStmt->execute([$perc_class, $perc_section, $month_like]);
    $allAtt = $attStmt->fetchAll();

    $att_map = [];
    foreach ($allAtt as $a) {
        $att_map[$a['student_id']][] = $a['status'];
    }

    foreach ($students_list as $stu) {
        $sid   = $stu['student_id'];
        $days  = isset($att_map[$sid]) ? count($att_map[$sid]) : 0;
        $pres  = isset($att_map[$sid]) ? count(array_filter($att_map[$sid], fn($s) => $s == 'Present')) : 0;
        $late  = isset($att_map[$sid]) ? count(array_filter($att_map[$sid], fn($s) => $s == 'Late'))    : 0;
        $abs   = isset($att_map[$sid]) ? count(array_filter($att_map[$sid], fn($s) => $s == 'Absent'))  : 0;
        $pct   = ($days > 0) ? round(($pres / $days) * 100, 1) : 0;

        $percentage_data[] = [
            'roll_no'    => $stu['roll_no'],
            'full_name'  => $stu['full_name'],
            'student_id' => $sid,
            'present'    => $pres,
            'late'       => $late,
            'absent'     => $abs,
            'total_days' => $days,
            'percentage' => $pct
        ];
    }
} elseif ($perc_class > 0 && $perc_section == 0 && $is_admin) {
    $percentage_error = "د میاشتني فیصدۍ لیدلو لپاره مهرباني وکړئ یوه ځانګړې شعبه وټاکئ.";
}

// ========== د نګران د ټولګي/شعبې نومونه ==========
$guardian_class_name = $guardian_section_name = '';
if (!$is_admin) {
    $r = $pdo->prepare("SELECT class_name FROM classes WHERE class_id = ?");
    $r->execute([$guardian_class_id]);
    $guardian_class_name = $r->fetchColumn();

    $r2 = $pdo->prepare("SELECT section_name FROM sections WHERE section_id = ?");
    $r2->execute([$guardian_section_id]);
    $guardian_section_name = $r2->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>د حاضري لیدنه</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/jalali-datepicker@latest/dist/css/jalali-datepicker.min.css" rel="stylesheet">
    <style>
        body { background: #f4f6f9; font-family: 'Segoe UI', sans-serif; }
        .card { border-radius: 16px; box-shadow: 0 4px 15px rgba(0,0,0,0.07); border: none; }
        .stats-card { background: white; border-radius: 14px; padding: 18px; text-align: center; box-shadow: 0 2px 10px rgba(0,0,0,0.06); }
        .stats-number { font-size: 32px; font-weight: bold; }
        .table thead th { background: #1e3c72; color: white; vertical-align: middle; }
        .table tbody tr:hover { background: #f0f4ff; }
        .guardian-info { background: #e8f4fd; border-right: 4px solid #1e3c72; border-radius: 10px; padding: 12px 18px; }
        .progress { height: 22px; border-radius: 10px; }
        .progress-bar { font-size: 13px; font-weight: bold; }
        .danger-row { background: #fff0f0 !important; }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar navbar-dark bg-dark mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="admin_dashboard.php">
            <i class="fas fa-school me-2"></i>د ښوونځي مدیریت
        </a>
        <div>
            <a href="students.php" class="btn btn-info btn-sm me-2 text-white">
                <i class="fas fa-users"></i> زده‌کوونکي
            </a>
            <a href="attendance_take.php" class="btn btn-success btn-sm me-2">
                <i class="fas fa-calendar-check"></i> حاضري ثبت
            </a>
            <?php if ($is_admin): ?>
            <a href="guardians_mange.php" class="btn btn-warning btn-sm me-2">
                <i class="fas fa-user-shield"></i> نګران
            </a>
            <?php endif; ?>
            <a href="logout.php" class="btn btn-danger btn-sm">
                <i class="fas fa-sign-out-alt"></i> وتل
            </a>
        </div>
    </div>
</nav>

<div class="container">

    <!-- سرلیک -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="mb-0"><i class="fas fa-eye text-primary"></i> د حاضري لیدنه</h3>
        <a href="admin_dashboard.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-home"></i> ډشبورډ
        </a>
    </div>

    <!-- د نګران معلومات -->
    <?php if (!$is_admin): ?>
    <div class="guardian-info mb-4">
        <i class="fas fa-user-shield text-primary"></i>
        <strong>نګران:</strong> <?= htmlspecialchars($guardian_name_display) ?> |
        <strong>ټولګی:</strong> <?= htmlspecialchars($guardian_class_name) ?> |
        <strong>شعبه:</strong> <?= htmlspecialchars($guardian_section_name) ?>
        <br><small class="text-muted">تاسو یوازې د خپلې شعبې حاضري لیدلی شئ.</small>
    </div>
    <?php endif; ?>

    <!-- فلټر -->
    <div class="card p-3 mb-4">
        <form method="GET" class="row g-2 align-items-end">
            <?php if ($is_admin): ?>
            <div class="col-md-2">
                <label class="form-label fw-bold">ټولګی</label>
                <select name="class_id" id="classSelect" class="form-select">
                    <option value="">ټول ټولګي</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= $c['class_id'] ?>" <?= ($filter_class == $c['class_id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['class_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold">شعبه</label>
                <select name="section_id" id="sectionSelect" class="form-select">
                    <option value="">ټولې شعبې</option>
                    <?php if ($filter_class && !empty($sections_by_class[$filter_class])): ?>
                        <?php foreach ($sections_by_class[$filter_class] as $sec): ?>
                            <option value="<?= $sec['section_id'] ?>" <?= ($filter_section == $sec['section_id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($sec['section_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
            <?php else: ?>
            <input type="hidden" name="class_id" value="<?= $guardian_class_id ?>">
            <input type="hidden" name="section_id" value="<?= $guardian_section_id ?>">
            <?php endif; ?>

            <div class="col-md-2">
                <label class="form-label fw-bold">نیټه (شمسي)</label>
                <input type="text" name="date" id="shamsiDatepicker" class="form-control"
                       value="<?= htmlspecialchars($filter_date) ?>" autocomplete="off">
            </div>

            <div class="col-md-2">
                <label class="form-label fw-bold">حالت</label>
                <select name="status" class="form-select">
                    <option value="">ټول</option>
                    <option value="Present" <?= ($filter_status == 'Present') ? 'selected' : '' ?>>✅ حاضر</option>
                    <option value="Absent"  <?= ($filter_status == 'Absent')  ? 'selected' : '' ?>>❌ غائب</option>
                    <option value="Late"    <?= ($filter_status == 'Late')    ? 'selected' : '' ?>>⏰ ناوخته</option>
                    <option value="Leave"   <?= ($filter_status == 'Leave')   ? 'selected' : '' ?>>📋 رخصت</option>
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label fw-bold">میاشت (شمسي)</label>
                <input type="text" name="month_year" class="form-control"
                       value="<?= htmlspecialchars($month_year) ?>" placeholder="YYYY/MM">
            </div>

            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary flex-fill">
                    <i class="fas fa-search"></i> فلټر
                </button>
                <a href="attendance_view.php" class="btn btn-secondary">
                    <i class="fas fa-times"></i>
                </a>
            </div>
        </form>
    </div>

    <!-- احصایې کارتونه -->
    <div class="row mb-4 g-3">
        <div class="col-6 col-md-3">
            <div class="stats-card">
                <i class="fas fa-check-circle text-success fa-2x mb-1"></i>
                <div class="stats-number text-success"><?= $total_present ?></div>
                <div class="text-muted">حاضر</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stats-card">
                <i class="fas fa-times-circle text-danger fa-2x mb-1"></i>
                <div class="stats-number text-danger"><?= $total_absent ?></div>
                <div class="text-muted">غائب</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stats-card">
                <i class="fas fa-clock text-warning fa-2x mb-1"></i>
                <div class="stats-number text-warning"><?= $total_late ?></div>
                <div class="text-muted">ناوخته</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stats-card">
                <i class="fas fa-umbrella-beach text-info fa-2x mb-1"></i>
                <div class="stats-number text-info"><?= $total_leave ?></div>
                <div class="text-muted">رخصت</div>
            </div>
        </div>
    </div>

    <!-- د حاضري جدول -->
    <div class="card p-3 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0">
                <i class="fas fa-table text-primary"></i> حاضري ریکارډونه
                <span class="badge bg-secondary"><?= $total_all ?></span>
            </h5>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>نیټه (شمسي)</th>
                        <th>نوم</th>
                        <th>رول نمبر</th>
                        <?php if ($is_admin): ?>
                        <th>ټولګی</th>
                        <th>شعبه</th>
                        <?php endif; ?>
                        <th>حالت</th>
                        <th>تاریخچه</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($records) == 0): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">
                            <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                            هیڅ ریکارډ ونه موندل شو.
                        </td></tr>
                    <?php else: ?>
                        <?php $i = 1; foreach ($records as $r):
                            $rowClass = ($r['status'] == 'Absent') ? 'danger-row' : '';
                        ?>
                        <tr class="<?= $rowClass ?>">
                            <td class="text-muted"><?= $i++ ?></td>
                            <td><?= htmlspecialchars($r['attendance_date']) ?></td>
                            <td><?= htmlspecialchars($r['full_name']) ?></td>
                            <td><span class="badge bg-secondary"><?= htmlspecialchars($r['roll_no']) ?></span></td>
                            <?php if ($is_admin): ?>
                            <td><?= htmlspecialchars($r['class_name']) ?></td>
                            <td><?= htmlspecialchars($r['section_name'] ?? '-') ?></td>
                            <?php endif; ?>
                            <td>
                                <?php
                                $badges = [
                                    'Present' => ['bg-success',      '✅ حاضر'],
                                    'Absent'  => ['bg-danger',       '❌ غائب'],
                                    'Late'    => ['bg-warning text-dark', '⏰ ناوخته'],
                                    'Leave'   => ['bg-info text-dark','📋 رخصت'],
                                ];
                                $b = $badges[$r['status']] ?? ['bg-secondary', $r['status']];
                                echo "<span class='badge {$b[0]}'>{$b[1]}</span>";
                                ?>
                            </td>
                            <td>
                                <button class="btn btn-sm btn-outline-primary"
                                        onclick="loadHistory(<?= (int)$r['student_id'] ?>, '<?= htmlspecialchars($r['full_name'], ENT_QUOTES) ?>')">
                                    <i class="fas fa-history"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- د میاشتني فیصدي جدول -->
    <div class="card p-3 mb-4">
        <h5 class="mb-3"><i class="fas fa-chart-pie text-info"></i> د میاشتني فیصدي (شمسي میاشت: <?= htmlspecialchars($month_year) ?>)</h5>
        <?php if ($percentage_error): ?>
            <div class="alert alert-warning"><?= $percentage_error ?></div>
        <?php elseif (empty($percentage_data)): ?>
            <div class="alert alert-info">د دې ټولګي/شعبې لپاره هیڅ ډاټا نشته.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm table-bordered">
                    <thead>
                        <tr>
                            <th>رول</th>
                            <th>نوم</th>
                            <th>حاضر</th>
                            <th>ناوخته</th>
                            <th>غائب</th>
                            <th>ټول ورځې</th>
                            <th>فیصدي</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($percentage_data as $p): ?>
                        <tr>
                            <td><?= $p['roll_no'] ?></td>
                            <td><?= htmlspecialchars($p['full_name']) ?></td>
                            <td><?= $p['present'] ?></td>
                            <td><?= $p['late'] ?></td>
                            <td><?= $p['absent'] ?></td>
                            <td><?= $p['total_days'] ?></td>
                            <td>
                                <div class="progress">
                                    <div class="progress-bar <?= $p['percentage'] >= 80 ? 'bg-success' : ($p['percentage'] >= 60 ? 'bg-warning' : 'bg-danger') ?>"
                                         style="width: <?= $p['percentage'] ?>%;">
                                        <?= $p['percentage'] ?>%
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

</div>

<!-- ============================================= -->
<!--    مودال د زده‌کوونکي د حاضري تاریخچې لپاره   -->
<!-- ============================================= -->
<div class="modal fade" id="historyModal" tabindex="-1" aria-labelledby="historyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="historyModalLabel">
                    <i class="fas fa-history text-primary"></i> د حاضري تاریخچه
                    <span id="modalStudentName" class="fw-bold"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="historyModalBody">
                <!-- دلته به د Ajax پایلې راځي -->
                <div class="text-center p-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">لوډیږي...</span>
                    </div>
                    <p class="mt-2">د حاضري ریکارډونه ترلاسه کیږي...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">تړل</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jalali-datepicker@latest/dist/js/jalali-datepicker.min.js"></script>
<script>
const sectionsData = <?= json_encode($sections_by_class) ?>;

// د شعبې اپډیټ (یوازې اډمن)
const classSel = document.getElementById('classSelect');
const secSel   = document.getElementById('sectionSelect');

if (classSel && secSel) {
    classSel.addEventListener('change', function () {
        const cid = this.value;
        secSel.innerHTML = '<option value="">ټولې شعبې</option>';
        if (cid && sectionsData[cid]) {
            sectionsData[cid].forEach(sec => {
                const opt = document.createElement('option');
                opt.value = sec.section_id;
                opt.textContent = sec.section_name;
                secSel.appendChild(opt);
            });
        }
    });
}

// د شمسي نیټه پیکر پیلول
document.addEventListener('DOMContentLoaded', function() {
    const dp = document.getElementById('shamsiDatepicker');
    if (dp) {
        jalaliDatepicker.startWatch({
            id: 'shamsiDatepicker',
            time: false,
            autoShow: true,
            format: 'yyyy/mm/dd',
            minDate: '1300/01/01',
            maxDate: '1500/12/29',
            separator: '/'
        });
    }
});

// د زده‌کوونکي تاریخچه
function loadHistory(studentId, studentName) {
    document.getElementById('modalStudentName').textContent = studentName;
    document.getElementById('historyModalBody').innerHTML =
        '<div class="text-center p-4"><div class="spinner-border text-primary"></div><p class="mt-2">لوډیږي...</p></div>';

    const modal = new bootstrap.Modal(document.getElementById('historyModal'));
    modal.show();

    fetch('get_student_history.php?student_id=' + studentId)
        .then(r => {
            if (!r.ok) throw new Error('د سرور تېروتنه');
            return r.text();
        })
        .then(data => {
            document.getElementById('historyModalBody').innerHTML = data;
        })
        .catch(err => {
            document.getElementById('historyModalBody').innerHTML =
                '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> تېروتنه: ' + err.message + '</div>';
        });
}
</script>
</body>
</html>