
<?php
session_start();
require_once 'database.php';

// ========== د افغانستان وخت ==========
date_default_timezone_set('Asia/Kabul');

// ========== د افغانستان نیټه (شمسي) ==========
function getAfghanDate($date = null) {
    if ($date === null) {
        $date = date('Y-m-d');
    }
    $timestamp = strtotime($date);
    
    $gregorian = explode('-', date('Y-m-d', $timestamp));
    $year = $gregorian[0];
    $month = $gregorian[1];
    $day = $gregorian[2];
    
    $months = [
        '1' => 'وری', '2' => 'غویی', '3' => 'غبرګولی',
        '4' => 'چنګاښ', '5' => 'زمری', '6' => 'وږی',
        '7' => 'تله', '8' => 'لړم', '9' => 'لیندۍ',
        '10' => 'مرغومی', '11' => 'سلواغه', '12' => 'کب'
    ];
    
    $weekdays = [
        'Saturday' => 'شنبه', 'Sunday' => 'یکشنبه',
        'Monday' => 'دوشنبه', 'Tuesday' => 'سه‌شنبه',
        'Wednesday' => 'چهارشنبه', 'Thursday' => 'پنجشنبه',
        'Friday' => 'جمعه'
    ];
    
    $weekday = $weekdays[date('l', $timestamp)];
    
    // ساده شمسی بدلون (د attendance_take.php سره سم)
    $solar_year = $year - 621;
    $solar_month = $month;
    $solar_day = $day;
    $month_name = $months[(int)$solar_month] ?? $solar_month;
    
    $shamsi_short = sprintf("%04d/%02d/%02d", $solar_year, $solar_month, $solar_day);
    
    return [
        'gregorian' => date('Y-m-d', $timestamp),
        'solar_year' => $solar_year,
        'solar_month' => $solar_month,
        'solar_day' => $solar_day,
        'month_name' => $month_name,
        'weekday' => $weekday,
        'full_date' => "{$weekday}، {$solar_day} {$month_name} {$solar_year}",
        'short_date' => "{$solar_day}/{$solar_month}/{$solar_year}",
        'shamsi_short' => $shamsi_short,
    ];
}

$afghan_date = getAfghanDate();
$today_shamsi = $afghan_date['shamsi_short']; // شمسي نن ورځ په بڼه YYYY/MM/DD

// ========== امنیتي چک ==========
if (!isset($_SESSION['user_id'])) {
    header("Location: final_login.php");
    exit();
}

if (!isset($_SESSION['role_id']) || $_SESSION['role_id'] != 2) {
    header("Location: final_login.php");
    exit();
}

// ========== staff_id — session یا database نه ==========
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
    die("<div class='alert alert-danger'>د استاد ID ونه موندل شو. له ادمین سره اړیکه ونیسئ.</div>");
}

// ========== URL نه class_id او section_id ==========
$class_id   = isset($_GET['class_id'])   ? (int)$_GET['class_id']   : 0;
$section_id = isset($_GET['section_id']) ? (int)$_GET['section_id'] : 0;

if (!$class_id || !$section_id) {
    die("<div class='alert alert-danger'>ټولګی یا شعبه مشخص نه ده.</div>");
}

// ========== ✅ لاسرسي چک: ایا دا استاد د دې ټولګي/شعبې نګران دی؟ ==========
$authCheck = $pdo->prepare("
    SELECT id FROM supervisor_scope
    WHERE teacher_id = ? AND class_id = ? AND section_id = ?
    LIMIT 1
");
$authCheck->execute([$staff_id, $class_id, $section_id]);
if (!$authCheck->fetch()) {
    die("
    <!DOCTYPE html><html lang='ps' dir='rtl'>
    <head><meta charset='UTF-8'>
    <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'>
    </head><body class='d-flex justify-content-center align-items-center vh-100 bg-light'>
    <div class='alert alert-danger text-center p-5 rounded-4 shadow'>
        <h4>⛔ لاسرسی نشته</h4>
        <p>تاسو د دې ټولګي/شعبې د حاضري اخیستو واک نه لرئ.</p>
        <a href='teacher_dashboard.php' class='btn btn-primary mt-2'>بیرته ډشبورډ ته</a>
    </div></body></html>");
}

// ========== د ټولګي او شعبې نوم ==========
$classInfo = $pdo->prepare("
    SELECT c.class_name, s.section_name
    FROM classes c
    JOIN sections s ON s.section_id = ?
    WHERE c.class_id = ?
");
$classInfo->execute([$section_id, $class_id]);
$info = $classInfo->fetch(PDO::FETCH_ASSOC);
$class_name   = $info['class_name']   ?? 'نامعلوم';
$section_name = $info['section_name'] ?? 'نامعلوم';

// ========== نن ورځ (شمسي) ==========
$today = $today_shamsi; // اوس شمسي ده

// ====== ⚡ نوی بدلون: چک کول چې ایا نن دمخه حاضري اخیستل شوې که نه؟ ======
$checkAlreadyTaken = $pdo->prepare("
    SELECT COUNT(*) FROM attendance_student 
    WHERE class_id = ? AND section_id = ? AND attendance_date = ?
");
$checkAlreadyTaken->execute([$class_id, $section_id, $today]);
$is_attendance_taken = $checkAlreadyTaken->fetchColumn() > 0;

// ========== ✅ FIX: student جدول کې student_name نشته ==========
$studentsStmt = $pdo->prepare("
    SELECT
        st.student_id,
        st.roll_no,
        st.father_name,
        st.gender,
        COALESCE(u.full_name, CONCAT(st.father_name, ' زوی/لور')) AS student_name,
        COALESCE(sa.status, 'present') AS today_status
    FROM student st
    LEFT JOIN users u ON u.users_id = st.user_id
    LEFT JOIN attendance_student sa
        ON sa.student_id = st.student_id
        AND sa.attendance_date = ?
    WHERE st.class_id = ? AND st.section_id = ?
    ORDER BY st.roll_no, student_name
");
$studentsStmt->execute([$today, $class_id, $section_id]);
$students = $studentsStmt->fetchAll(PDO::FETCH_ASSOC);

// ========== حاضري خوندي کول ==========
$message = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_attendance'])) {

    // ✅ دوباره لاسرسي چک — POST جعل نه شي
    $authCheck2 = $pdo->prepare("SELECT id FROM supervisor_scope WHERE teacher_id = ? AND class_id = ? AND section_id = ? LIMIT 1");
    $authCheck2->execute([$staff_id, $class_id, $section_id]);
    
    if (!$authCheck2->fetch()) {
        $error = "⛔ تاسو د دې ټولګي حاضري اخیستو واک نه لرئ!";
    } elseif ($is_attendance_taken) {
        // ⚡ که د POST په وخت کې چا هڅه وکړه بیا یې خوندي کړي:
        $error = "⛔ د نن ورځې حاضري وار د مخه ثبت شوې ده او دوهم ځل نشي ثبت کیدای.";
    } else {
        try {
            $pdo->beginTransaction();

            $statuses = $_POST['status'] ?? [];

            foreach ($statuses as $student_id => $status) {
                $student_id = (int)$student_id;
                $status     = in_array($status, ['present','absent','late','leave']) ? $status : 'present';

                // چک: ایا نن ورځ دمخه ثبت شوی دی؟
                $chk = $pdo->prepare("
                    SELECT student_attendance_id FROM attendance_student
                    WHERE student_id = ? AND attendance_date = ?
                ");
                $chk->execute([$student_id, $today]);
                $existing = $chk->fetch();

                if ($existing) {
                    $pdo->prepare("
                        UPDATE attendance_student
                        SET status = ?
                        WHERE student_id = ? AND attendance_date = ?
                    ")->execute([$status, $student_id, $today]);
                } else {
                    $pdo->prepare("
                        INSERT INTO attendance_student
                            (student_id, attendance_date, status, class_id, section_id)
                        VALUES (?, ?, ?, ?, ?)
                    ")->execute([$student_id, $today, $status, $class_id, $section_id]);
                }
            }

            $pdo->commit();
            
            // پاڼه بیا لوډ کړه چې تازه data ښکاره شي
            header("Location: supervisor_attendance.php?class_id={$class_id}&section_id={$section_id}&msg=1");
            exit();

        } catch (PDOException $e) {
            $pdo->rollback();
            $error = "د ډیټابیس تېروتنه: " . $e->getMessage();
        }
    }
}

if (isset($_GET['msg']) && $_GET['msg'] == 1) {
    $message = "✅ حاضري بریالۍ خوندي شوه!";
}

// ========== د نن ورځ احصایه ==========
$presentCount = 0; $absentCount = 0; $lateCount = 0; $leaveCount = 0;
foreach ($students as $s) {
    switch ($s['today_status']) {
        case 'present': $presentCount++; break;
        case 'absent':  $absentCount++;  break;
        case 'late':    $lateCount++;    break;
        case 'leave':   $leaveCount++;   break;
    }
}
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>حاضري اخیستل | <?= htmlspecialchars($class_name) ?> - <?= htmlspecialchars($section_name) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f4f6f9; font-family: 'Segoe UI', sans-serif; }
        .page-header {
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            color: white; border-radius: 16px;
            padding: 20px 25px; margin-bottom: 25px;
        }
        .stat-box {
            border-radius: 12px; padding: 15px;
            text-align: center; color: white;
            font-weight: bold;
        }
        .stat-present { background: #27ae60; }
        .stat-absent  { background: #e74c3c; }
        .stat-late    { background: #f39c12; }
        .stat-leave   { background: #3498db; }

        .attendance-table thead th {
            background: #1e3c72; color: white;
            vertical-align: middle; text-align: center;
        }
        .attendance-table tbody tr:hover { background: #f0f4ff; }
        .attendance-table tbody td { vertical-align: middle; }

        .status-btn-group .btn {
            border-radius: 20px !important;
            font-size: 13px;
            padding: 4px 12px;
            margin: 2px;
            border: 2px solid transparent;
        }
        .btn-present { background: #d4edda; color: #155724; border-color: #c3e6cb; }
        .btn-absent  { background: #f8d7da; color: #721c24; border-color: #f5c6cb; }
        .btn-late    { background: #fff3cd; color: #856404; border-color: #ffeeba; }
        .btn-leave   { background: #cce5ff; color: #004085; border-color: #b8daff; }

        .btn-present.active, input[value="present"]:checked ~ .btn-present { background: #28a745; color: white; }
        .btn-absent.active  { background: #dc3545; color: white; }
        .btn-late.active    { background: #ffc107; color: #212529; }
        .btn-leave.active   { background: #007bff; color: white; }

        .radio-status { display: none; }

        /* ✅ د انتخاب شوي status رنګ */
        .status-row-present { border-right: 4px solid #28a745; }
        .status-row-absent  { border-right: 4px solid #dc3545; }
        .status-row-late    { border-right: 4px solid #ffc107; }
        .status-row-leave   { border-right: 4px solid #007bff; }

        .save-bar {
            position: sticky; bottom: 0;
            background: white;
            border-top: 2px solid #dee2e6;
            padding: 15px 20px;
            box-shadow: 0 -4px 15px rgba(0,0,0,0.1);
            z-index: 100;
        }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar navbar-dark bg-dark mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="teacher_dashboard.php">
            <i class="fas fa-chalkboard-user"></i> د استاد پورټل
        </a>
        <div>
            <a href="teacher_dashboard.php" class="btn btn-outline-light btn-sm">
                <i class="fas fa-home"></i> ډشبورډ
            </a>
            <a href="logout.php" class="btn btn-danger btn-sm ms-2">
                <i class="fas fa-sign-out-alt"></i> وتل
            </a>
        </div>
    </div>
</nav>

<div class="container-fluid px-4">

    <!-- سرلیک -->
    <div class="page-header">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h4 class="mb-1">
                    <i class="fas fa-calendar-check"></i>
                    د حاضري اخیستل
                </h4>
                <p class="mb-0">
                    <i class="fas fa-school"></i> ټولګی: <strong><?= htmlspecialchars($class_name) ?></strong>
                    &nbsp;|&nbsp;
                    <i class="fas fa-layer-group"></i> شعبه: <strong><?= htmlspecialchars($section_name) ?></strong>
                    &nbsp;|&nbsp;
                    <i class="fas fa-calendar"></i> <strong><?= $afghan_date['full_date'] ?></strong>
                </p>
            </div>
            <span class="badge bg-warning text-dark fs-6">
                ټول: <?= count($students) ?> زده کونکي
            </span>
        </div>
    </div>

    <!-- پیغامونه -->
    <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-3">
            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- ⚡ که حاضري وار د مخه اخیستل شوي وي نو دا خبرداری ښکاره کړه -->
    <?php if ($is_attendance_taken && !isset($_GET['msg'])): ?>
        <div class="alert alert-warning text-center p-4 rounded-3 shadow-sm mb-4">
            <i class="fas fa-exclamation-triangle fa-2x text-warning mb-2"></i>
            <h5>د نن ورځې حاضري وار د مخه اخیستل شوې ده!</h5>
            <p class="mb-0 text-muted">تاسو نشئ کولی په یوه ورځ کې دوه ځلي حاضري ثبت کړئ.</p>
        </div>
    <?php endif; ?>

    <!-- احصایه -->
    <!-- <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="stat-box stat-present">
                <div class="fs-4"><?= $presentCount ?></div>
                <div><i class="fas fa-check"></i> حاضر</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-box stat-absent">
                <div class="fs-4"><?= $absentCount ?></div>
                <div><i class="fas fa-times"></i> غایب</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-box stat-late">
                <div class="fs-4"><?= $lateCount ?></div>
                <div><i class="fas fa-clock"></i> ناوخته</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-box stat-leave">
                <div class="fs-4"><?= $leaveCount ?></div>
                <div><i class="fas fa-calendar-minus"></i> رخصتي</div>
            </div>
        </div>
    </div> -->

    <!-- حاضري فورم -->
    <?php if (empty($students)): ?>
        <div class="alert alert-warning text-center py-5">
            <i class="fas fa-inbox fa-3x d-block mb-3"></i>
            <h5>دې ټولګي/شعبې کې هیڅ زده کونکی نشته</h5>
        </div>
    <?php else: ?>

    <!-- ⚡ که حاضري نه وي اخیستل شوي نو فورم خلاص کړه، که نه نو پټ یې کړه -->
    <?php if (!$is_attendance_taken): ?>
        <div class="d-flex gap-2 mb-3 flex-wrap">
            <button type="button" class="btn btn-success btn-sm" onclick="setAll('present')">
                <i class="fas fa-check-double"></i> ټول حاضر
            </button>
            <button type="button" class="btn btn-danger btn-sm" onclick="setAll('absent')">
                <i class="fas fa-times-circle"></i> ټول غایب
            </button>
        </div>

        <form method="POST" id="attendanceForm">
            <input type="hidden" name="save_attendance" value="1">

            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table attendance-table mb-0">
                            <thead>
                                <tr>
                                    <th style="width:50px">#</th>
                                    <th>د زده کونکي نوم</th>
                                    <th>د پلار نوم</th>
                                    <th style="width:80px">رول نمبر</th>
                                    <th>حاضري وضعیت</th>
                                </tr>
                            </thead>
                            <tbody id="attendanceBody">
                                <?php $i = 1; foreach ($students as $s):
                                    $currentStatus = $s['today_status'] ?? 'present';
                                ?>
                                <tr class="status-row-<?= $currentStatus ?>" id="row-<?= $s['student_id'] ?>">
                                    <td class="text-center text-muted"><?= $i++ ?></td>
                                    <td>
                                        <i class="fas fa-user-graduate text-primary me-1"></i>
                                        <strong><?= htmlspecialchars($s['student_name']) ?></strong>
                                    </td>
                                    <td>
                                        <small class="text-muted"><?= htmlspecialchars($s['father_name']) ?></small>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-secondary"><?= htmlspecialchars($s['roll_no'] ?? '-') ?></span>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php
                                            $statuses = [
                                                'present' => ['label' => 'حاضر',   'icon' => 'fa-check',         'cls' => 'btn-success'],
                                                'absent'  => ['label' => 'غایب',   'icon' => 'fa-times',         'cls' => 'btn-danger'],
                                                'late'    => ['label' => 'ناوخته', 'icon' => 'fa-clock',         'cls' => 'btn-warning'],
                                                'leave'   => ['label' => 'رخصتي', 'icon' => 'fa-calendar-minus', 'cls' => 'btn-info'],
                                            ];
                                            foreach ($statuses as $val => $opt):
                                                $isActive = ($currentStatus === $val) ? 'active' : '';
                                            ?>
                                            <button type="button"
                                                    class="btn btn-sm <?= $opt['cls'] ?> <?= $isActive ?> status-btn"
                                                    data-student="<?= $s['student_id'] ?>"
                                                    data-status="<?= $val ?>"
                                                    style="border-radius:20px; font-size:12px; padding:3px 10px; <?= $isActive ? '' : 'opacity:0.5;' ?>">
                                                <i class="fas <?= $opt['icon'] ?>"></i> <?= $opt['label'] ?>
                                            </button>
                                            <?php endforeach; ?>
                                            <!-- hidden input د ارزښت لپاره -->
                                            <input type="hidden"
                                                   name="status[<?= $s['student_id'] ?>]"
                                                   id="status-<?= $s['student_id'] ?>"
                                                   value="<?= $currentStatus ?>">
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- د خوندي کولو بار -->
            <div class="save-bar d-flex justify-content-between align-items-center mt-3">
                <div class="text-muted small">
                    <i class="fas fa-info-circle"></i>
                    د حاضري اخیستو نیټه: <strong><?= $afghan_date['full_date'] ?></strong>
                    | ټول زده کونکي: <strong><?= count($students) ?></strong>
                </div>
                <button type="submit" class="btn btn-success px-5 py-2 fw-bold">
                    <i class="fas fa-save"></i> حاضري خوندي کړئ
                </button>
            </div>

        </form>
    <?php else: ?>
        <!-- ⚡ که حاضري اخیستل شوي وي یوازې د زده کونکو لیست ښکاره کړه (پرته له بټنونو او فورم څخه) -->
        <div class="card shadow-sm opacity-75">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table attendance-table mb-0">
                        <thead>
                            <tr>
                                <th style="width:50px">#</th>
                                <th>د زده کونکي نوم</th>
                                <th>د پلار نوم</th>
                                <th style="width:80px">رول نمبر</th>
                                <th>ثبت شوی وضعیت</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $i = 1; foreach ($students as $s): 
                                $statusLabels = [
                                    'present' => '<span class="badge bg-success p-2"><i class="fas fa-check"></i> حاضر</span>',
                                    'absent'  => '<span class="badge bg-danger p-2"><i class="fas fa-times"></i> غایب</span>',
                                    'late'    => '<span class="badge bg-warning text-dark p-2"><i class="fas fa-clock"></i> ناوخته</span>',
                                    'leave'   => '<span class="badge bg-info p-2"><i class="fas fa-calendar-minus"></i> رخصتي</span>',
                                ];
                            ?>
                            <tr>
                                <td class="text-center text-muted"><?= $i++ ?></td>
                                <td><strong><?= htmlspecialchars($s['student_name']) ?></strong></td>
                                <td><small class="text-muted"><?= htmlspecialchars($s['father_name']) ?></small></td>
                                <td class="text-center"><span class="badge bg-secondary"><?= htmlspecialchars($s['roll_no'] ?? '-') ?></span></td>
                                <td class="text-center"><?= $statusLabels[$s['today_status']] ?? $s['today_status'] ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php endif; ?>

</div><!-- /container -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ✅ د حاضري بټن کلیک
document.querySelectorAll('.status-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const studentId = this.dataset.student;
        const status    = this.dataset.status;

        // hidden input اپډیټ
        if(document.getElementById('status-' + studentId)) {
            document.getElementById('status-' + studentId).value = status;
        }

        // د رنګ کلاسونه اپډیټ کړه
        const row = document.getElementById('row-' + studentId);
        if(row) {
            row.className = row.className.replace(/status-row-\w+/, '');
            row.classList.add('status-row-' + status);
        }

        // ټول بټنونه د دې زده کونکي لپاره reset کړه
        document.querySelectorAll('[data-student="' + studentId + '"]').forEach(b => {
            b.classList.remove('active');
            b.style.opacity = '0.5';
        });

        // دا بټن active کړه
        this.classList.add('active');
        this.style.opacity = '1';
    });
});

// ✅ ټول حاضر / ټول غایب
function setAll(status) {
    document.querySelectorAll('.status-btn[data-status="' + status + '"]').forEach(btn => {
        btn.click();
    });
}
</script>
</body>
</html>