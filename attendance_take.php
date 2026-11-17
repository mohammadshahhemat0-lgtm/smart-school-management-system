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
    
    // ساده شمسی بدلون (تقریبا)
    $solar_year = $year - 621;
    $solar_month = $month;
    $solar_day = $day;
    $month_name = $months[(int)$solar_month] ?? $solar_month;
    
    // د شمسي نیټه په بڼه YYYY/MM/DD (د صفر سره)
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
        'shamsi_short' => $shamsi_short,   // ✅ نوې کلید
    ];
}

$afghan_date = getAfghanDate();

// ========== د نن ورځې شمسي نیټه ==========
$today = $afghan_date['shamsi_short'];   // اوس شمسي ده

$is_admin = false;
$guardian_class_id = null;
$guardian_section_id = null;
$guardian_name_display = '';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$col_check = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
$role_column = in_array('role_id', $col_check) ? 'role_id' : (in_array('role', $col_check) ? 'role' : null);
if (!$role_column) {
    die("د رول ساحه (role_id یا role) د users جدول کې نشته.");
}

$user_role = $_SESSION['role_id'] ?? $_SESSION['role'] ?? null;

if ($user_role == 1) {
    $is_admin = true;
} else {
    // Check if guardians table exists
    try {
        $pdo->query("SELECT 1 FROM guardians LIMIT 1");
        $guardians_table_exists = true;
    } catch (PDOException $e) {
        $guardians_table_exists = false;
    }
    
    if ($guardians_table_exists) {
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
                <h4><i class='fas fa-ban'></i> اجازه نلرئ</h4>
                <p>تاسو د حاضري ثبتولو اجازه نلرئ.</p>
                <a href='login.php' class='btn btn-primary'>بیرته ننوتل</a>
            </div></body></html>");
        }

        $guardian_class_id = $guardian['class_id'];
        $guardian_section_id = $guardian['section_id'];
        $guardian_name_display = $guardian['full_name'];
    }
}

$message = '';
$error = '';
$warning = '';

$classes = $pdo->query("SELECT class_id, class_name FROM classes ORDER BY class_name")->fetchAll();

$sections_raw = $pdo->query("SELECT section_id, section_name, class_id FROM sections ORDER BY class_id, section_name")->fetchAll();
$sections_by_class = [];
foreach ($sections_raw as $sec) {
    $sections_by_class[$sec['class_id']][] = $sec;
}

if ($is_admin) {
    $selected_class = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
    $selected_section = isset($_GET['section_id']) ? (int)$_GET['section_id'] : 0;
} else {
    $selected_class = $guardian_class_id;
    $selected_section = $guardian_section_id;
}

$just_saved = (isset($_GET['saved']) && $_GET['saved'] == 1);
if ($just_saved) {
    $message = "✅ د نن ورځې حاضري په بریالیتوب سره ثبت شوه!";
}

$students = [];
$existing_attendance_exists = false;

if ($selected_class > 0) {
    $has_sections = !empty($sections_by_class[$selected_class]);

    if ($has_sections && $selected_section == 0) {
        $error = "مهرباني وکړئ لومړی یوه شعبه وټاکئ، ځکه چې دې ټولګي کې ډیرې شعبې شتون لري.";
    } else {
        $q = "SELECT s.student_id, s.roll_no, u.full_name
              FROM student s
              JOIN users u ON s.user_id = u.users_id
              WHERE s.class_id = ?";
        $p = [$selected_class];

        if ($selected_section > 0) {
            $q .= " AND s.section_id = ?";
            $p[] = $selected_section;
        } else {
            $q .= " AND (s.section_id IS NULL OR s.section_id = 0)";
        }
        $q .= " ORDER BY s.roll_no";

        $stmt = $pdo->prepare($q);
        $stmt->execute($p);
        $students = $stmt->fetchAll();

        // Check if attendance exists - using attendance_student table (اوس $today شمسي ده)
        $cq = "SELECT COUNT(*) FROM attendance_student WHERE attendance_date = ? AND class_id = ?";
        $cp = [$today, $selected_class];
        if ($selected_section > 0) {
            $cq .= " AND section_id = ?";
            $cp[] = $selected_section;
        } else {
            $cq .= " AND (section_id IS NULL OR section_id = 0)";
        }
        $cs = $pdo->prepare($cq);
        $cs->execute($cp);
        $existing_attendance_exists = $cs->fetchColumn() > 0;

        if ($existing_attendance_exists && !$just_saved) {
            $warning = "⚠️ د نن ورځې حاضري دمخه ثبت شوې ده! که بیا ثبت کړئ، پخوانۍ به ځایناستی شي.";
        }
    }
}

// Handle POST submission - FIXED for attendance_student table
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['attendance'])) {
    $post_class = (int)$_POST['class_id'];
    $post_section = isset($_POST['section_id']) ? (int)$_POST['section_id'] : 0;
    $confirm_ow = isset($_POST['confirm_overwrite']);
    $att_data = $_POST['attendance'];

    if (!$is_admin) {
        if ($post_class != $guardian_class_id || $post_section != $guardian_section_id) {
            $error = "⛔ تاسو یوازې د خپلې شعبې حاضري ثبتولی شئ!";
        }
    }

    if (empty($error)) {
        if ($post_class == 0) {
            $error = "مهرباني وکړئ لومړی ټولګی وټاکئ.";
        } elseif (!empty($sections_by_class[$post_class]) && $post_section == 0 && $is_admin) {
            $error = "مهرباني وکړئ لومړی یوه شعبه وټاکئ.";
        } else {
            $filled = array_filter($att_data, fn($v) => !empty($v));
            if (empty($filled)) {
                $error = "مهرباني وکړئ لومړی د زده‌کوونکو حالت وټاکئ.";
            } else {
                try {
                    $pdo->beginTransaction();

                    // FIRST: Delete existing attendance for this class/section/date (اوس $today شمسي ده)
                    $dq = "DELETE FROM attendance_student WHERE attendance_date = ? AND class_id = ?";
                    $dp = [$today, $post_class];
                    if ($post_section > 0) {
                        $dq .= " AND section_id = ?";
                        $dp[] = $post_section;
                    } else {
                        $dq .= " AND (section_id IS NULL OR section_id = 0)";
                    }
                    $delete_stmt = $pdo->prepare($dq);
                    $delete_stmt->execute($dp);

                    // SECOND: Insert new attendance records (شمسي $today کارول کیږي)
                    $ins = $pdo->prepare("INSERT INTO attendance_student (student_id, class_id, section_id, attendance_date, status) VALUES (?, ?, ?, ?, ?)");
                    $valid_statuses = ['Present', 'Absent', 'Late', 'Leave'];
                    $insert_count = 0;
                    
                    foreach ($att_data as $sid => $status) {
                        if (in_array($status, $valid_statuses)) {
                            $final_sec = ($post_section > 0) ? $post_section : null;
                            $ins->execute([(int)$sid, $post_class, $final_sec, $today, $status]);
                            $insert_count++;
                        }
                    }

                    $pdo->commit();
                    
                    if ($insert_count > 0) {
                        header("Location: attendance_take.php?class_id={$post_class}&section_id={$post_section}&saved=1");
                        exit;
                    } else {
                        $error = "هیڅ ریکارډ ثبت نشو.";
                    }

                } catch (PDOException $e) {
                    $pdo->rollBack();
                    if ($e->errorInfo[1] == 1062) {
                        $error = "تېروتنه: د نن ورځې حاضري دمخه ثبت شوې ده. مهرباني وکړئ تازه کړئ.";
                    } else {
                        $error = "د ډیټابیس تېروتنه: " . $e->getMessage();
                    }
                }
            }
        }
    }

    $selected_class = $post_class;
    $selected_section = $post_section;
}

// Get existing attendance for display - using attendance_student table (اوس $today شمسي ده)
$existing_attendance = [];
if ($selected_class > 0 && empty($error)) {
    try {
        $eq = "SELECT student_id, status FROM attendance_student WHERE attendance_date = ? AND class_id = ?";
        $ep = [$today, $selected_class];
        if ($selected_section > 0) {
            $eq .= " AND section_id = ?";
            $ep[] = $selected_section;
        } else {
            $eq .= " AND (section_id IS NULL OR section_id = 0)";
        }
        $es = $pdo->prepare($eq);
        $es->execute($ep);
        while ($row = $es->fetch()) {
            $existing_attendance[$row['student_id']] = $row['status'];
        }
    } catch (PDOException $e) {
        $error = "د attendance_student جدول نشته. مهرباني وکړئ لومړی جدول جوړ کړئ.";
    }
}

$guardian_class_name = '';
$guardian_section_name = '';
if (!$is_admin && $guardian_class_id) {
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
    <title>د نن ورځې حاضري | افغانستان</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f4f6f9; font-family: 'Segoe UI', 'Tahoma', 'Arial', sans-serif; }
        .card { border-radius: 16px; box-shadow: 0 4px 15px rgba(0,0,0,0.07); border: none; }
        .navbar-brand { font-weight: bold; }
        .table thead th { background: #1e3c72; color: white; vertical-align: middle; }
        .table tbody tr { transition: background 0.2s; }
        .guardian-info { background: #e8f4fd; border-right: 4px solid #1e3c72; border-radius: 10px; padding: 12px 18px; margin-bottom: 20px; }
        .warning-box { background: #fff8e1; border-left: 5px solid #ffc107; border-radius: 8px; padding: 12px 16px; }
        .counter-badge { font-size: 15px; font-weight: bold; }

        /* ========== د افغانستان بیرغ رنګونه ========== */
        .afghan-header {
            background: linear-gradient(135deg, #000000, #da251d, #007a36);
            color: white;
            padding: 10px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
        }
        .afghan-header h4 {
            margin: 0;
            font-weight: 600;
        }
        .afghan-header small {
            opacity: 0.9;
        }

        .att-radio-group {
            display: flex;
            gap: 6px;
            flex-wrap: nowrap;
        }
        .att-radio-group input[type="radio"] {
            display: none;
        }
        .att-radio-group label {
            cursor: pointer;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            border: 2px solid #dee2e6;
            background: #fff;
            color: #555;
            transition: all 0.18s;
            white-space: nowrap;
            user-select: none;
        }
        .att-radio-group label:hover {
            transform: scale(1.06);
            box-shadow: 0 2px 8px rgba(0,0,0,0.12);
        }

        .att-radio-group input[value="Present"]:checked + label {
            background: #28a745;
            border-color: #28a745;
            color: #fff;
            box-shadow: 0 2px 10px rgba(40,167,69,0.35);
        }
        .att-radio-group input[value="Absent"]:checked + label {
            background: #dc3545;
            border-color: #dc3545;
            color: #fff;
            box-shadow: 0 2px 10px rgba(220,53,69,0.35);
        }
        .att-radio-group input[value="Late"]:checked + label {
            background: #ffc107;
            border-color: #ffc107;
            color: #333;
            box-shadow: 0 2px 10px rgba(255,193,7,0.35);
        }
        .att-radio-group input[value="Leave"]:checked + label {
            background: #17a2b8;
            border-color: #17a2b8;
            color: #fff;
            box-shadow: 0 2px 10px rgba(23,162,184,0.35);
        }

        tr.row-present { background: #d4edda !important; }
        tr.row-absent  { background: #f8d7da !important; }
        tr.row-late    { background: #fff3cd !important; }
        tr.row-leave   { background: #d1ecf1 !important; }

        /* د افغانستان نقشه آیکون */
        .afghan-icon {
            color: #da251d;
        }
    </style>
</head>
<body>

<nav class="navbar navbar-dark bg-dark mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="admin_dashboard.php">
            <i class="fas fa-school me-2"></i>  د ښوونځي مدیریت 
        </a>
        <div>
            <a href="students.php" class="btn btn-success btn-sm me-2">
                <i class="fas fa-user-graduate"></i> زده‌کوونکو لیست
            </a>
            <?php if ($is_admin): ?>
                <a href="guardians_mange.php" class="btn btn-warning btn-sm me-2">
                    <i class="fas fa-user-shield"></i> نګران
                </a>
                <a href="attendance_view.php" class="btn btn-info btn-sm me-2">
                    <i class="fas fa-eye"></i> لیدنه
                </a>
            <?php endif; ?>
            <a href="logout.php" class="btn btn-danger btn-sm">
                <i class="fas fa-sign-out-alt"></i> وتل
            </a>
        </div>
    </div>
</nav>

<div class="container">
    <!-- د افغانستان بیرغ سره سرلیک -->
    <div class="afghan-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h4>
                    <i class="fas fa-flag afghan-icon"></i> 
                     د ښوونځي مدیریت
                </h4>
                <small>
                    <i class="fas fa-calendar-alt"></i> 
                    <?= $afghan_date['full_date'] ?> 
                    <span class="mx-2">|</span>
                    <i class="fas fa-clock"></i>
                    <?= date('h:i A') ?>
                </small>
            </div>
            
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="mb-0"><i class="fas fa-calendar-check text-primary"></i> د نن ورځې حاضري</h3>
            <small class="text-muted">
                <i class="fas fa-calendar"></i> 
                <?= $afghan_date['full_date'] ?>
            </small>
        </div>
        <a href="admin_dashboard.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-home"></i> ډشبورډ
        </a>
    </div>

    <?php if (!$is_admin && $guardian_class_id): ?>
    <div class="guardian-info mb-3">
        <i class="fas fa-user-shield text-primary"></i>
        <strong>نګران:</strong> <?= htmlspecialchars($guardian_name_display) ?> |
        <strong>ټولګی:</strong> <?= htmlspecialchars($guardian_class_name) ?> |
        <strong>شعبه:</strong> <?= htmlspecialchars($guardian_section_name) ?>
        <br><small class="text-muted">تاسو یوازې د خپلې شعبې حاضري ثبتولی شئ.</small>
    </div>
    <?php endif; ?>

    <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle"></i> <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($warning): ?>
        <div class="warning-box mb-3">
            <i class="fas fa-exclamation-triangle text-warning"></i> <?= htmlspecialchars($warning) ?>
        </div>
    <?php endif; ?>

    <?php if ($is_admin): ?>
    <div class="card p-3 mb-4">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label fw-bold">ټولګی</label>
                <select name="class_id" id="classSelect" class="form-select" onchange="this.form.submit()">
                    <option value="">-- ټولګی وټاکئ --</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= $c['class_id'] ?>" <?= ($selected_class == $c['class_id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['class_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold">شعبه</label>
                <select name="section_id" id="sectionSelect" class="form-select">
                    <option value="">-- شعبه وټاکئ --</option>
                    <?php if ($selected_class && !empty($sections_by_class[$selected_class])): ?>
                        <?php foreach ($sections_by_class[$selected_class] as $sec): ?>
                            <option value="<?= $sec['section_id'] ?>" <?= ($selected_section == $sec['section_id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($sec['section_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="fas fa-search"></i> ښکاره کړئ
                </button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($selected_class > 0 && empty($error)): ?>
    <div class="card p-3">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0">
                <i class="fas fa-users text-primary"></i>
                ټول زده‌کوونکي:
                <span class="badge bg-primary counter-badge"><?= count($students) ?></span>
            </h5>
            <?php if (count($students) > 0): ?>
            <div>
                <button type="button" class="btn btn-success btn-sm me-1" onclick="markAll('Present')">
                    <i class="fas fa-check-double"></i> ټول حاضر
                </button>
                <button type="button" class="btn btn-danger btn-sm" onclick="markAll('Absent')">
                    <i class="fas fa-times"></i> ټول غائب
                </button>
                <button type="button" class="btn btn-warning btn-sm" onclick="markAll('Late')">
                    <i class="fas fa-clock"></i> ټول ناوخته
                </button>
            </div>
            <?php endif; ?>
        </div>

        <form method="POST" id="attendanceForm">
            <input type="hidden" name="class_id"   value="<?= $selected_class ?>">
            <input type="hidden" name="section_id" value="<?= $selected_section ?>">

            <?php if ($existing_attendance_exists && !$just_saved): ?>
            <div class="mb-3 form-check">
                <input type="checkbox" class="form-check-input" id="confirmOverwrite" name="confirm_overwrite" value="1">
                <label class="form-check-label text-danger" for="confirmOverwrite">
                    <i class="fas fa-exclamation-triangle"></i>
                    زه پوهیږم چې دمخه حاضري شتون لري — غواړم بدله یې کړم
                </label>
            </div>
            <?php else: ?>
            <input type="hidden" name="confirm_overwrite" value="1">
            <?php endif; ?>

            <?php if (count($students) > 0): ?>
            <div class="table-responsive">
                <table class="table table-bordered align-middle">
                    <thead>
                        <tr>
                            <th style="width:50px">#</th>
                            <th>رول نمبر</th>
                            <th>د زده‌کوونکي نوم</th>
                            <th>حالت</th>
                        </tr>
                    </thead>
                    <tbody id="studentsTable">
                        <?php $i = 1; foreach ($students as $s):
                            $sid = $s['student_id'];
                            $cur = $existing_attendance[$sid] ?? '';
                            $rowClass = $cur ? 'row-' . strtolower($cur) : '';
                        ?>
                        <tr id="row-<?= $sid ?>" class="<?= $rowClass ?>">
                            <td class="text-center text-muted"><?= $i++ ?></td>
                            <td><span class="badge bg-secondary"><?= htmlspecialchars($s['roll_no']) ?></span></td>
                            <td><?= htmlspecialchars($s['full_name']) ?></td>
                            <td>
                                <div class="att-radio-group">
                                    <input type="radio"
                                           name="attendance[<?= $sid ?>]"
                                           id="p_<?= $sid ?>"
                                           value="Present"
                                           <?= ($cur == 'Present') ? 'checked' : '' ?>
                                           onchange="colorRow(<?= $sid ?>, 'Present')">
                                    <label for="p_<?= $sid ?>">✅ حاضر</label>

                                    <input type="radio"
                                           name="attendance[<?= $sid ?>]"
                                           id="a_<?= $sid ?>"
                                           value="Absent"
                                           <?= ($cur == 'Absent') ? 'checked' : '' ?>
                                           onchange="colorRow(<?= $sid ?>, 'Absent')">
                                    <label for="a_<?= $sid ?>">❌ غائب</label>

                                    <input type="radio"
                                           name="attendance[<?= $sid ?>]"
                                           id="l_<?= $sid ?>"
                                           value="Late"
                                           <?= ($cur == 'Late') ? 'checked' : '' ?>
                                           onchange="colorRow(<?= $sid ?>, 'Late')">
                                    <label for="l_<?= $sid ?>">⏰ ناوخته</label>

                                    <input type="radio"
                                           name="attendance[<?= $sid ?>]"
                                           id="lv_<?= $sid ?>"
                                           value="Leave"
                                           <?= ($cur == 'Leave') ? 'checked' : '' ?>
                                           onchange="colorRow(<?= $sid ?>, 'Leave')">
                                    <label for="lv_<?= $sid ?>">📋 رخصت</label>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="row text-center mt-2 mb-3">
                <div class="col"><span class="badge bg-success fs-6" id="cnt-present">0</span> حاضر</div>
                <div class="col"><span class="badge bg-danger fs-6" id="cnt-absent">0</span> غائب</div>
                <div class="col"><span class="badge bg-warning text-dark fs-6" id="cnt-late">0</span> ناوخته</div>
                <div class="col"><span class="badge bg-info fs-6" id="cnt-leave">0</span> رخصت</div>
            </div>

            <div class="text-center">
                <button type="submit" class="btn btn-primary btn-lg px-5" onclick="return validateForm()">
                    <i class="fas fa-save"></i> حاضري ثبت کړئ
                </button>
            </div>

            <?php else: ?>
            <div class="alert alert-warning text-center">
                <i class="fas fa-info-circle"></i> د دې ټولګي او شعبې لپاره هیڅ زده‌کوونکی نشته.
            </div>
            <?php endif; ?>
        </form>
    </div>

    <?php elseif ($selected_class == 0): ?>
    <div class="alert alert-info text-center">
        <i class="fas fa-arrow-up"></i> مهرباني وکړئ لومړی ټولګی وټاکئ.
    </div>
    <?php endif; ?>

    <!-- د افغانستان فوټر -->
    <div class="text-center mt-4 pt-3 border-top">
        <small class="text-muted">
            <i class="fas fa-flag afghan-icon"></i>
             د ښوونځي مدیریت سیسټم
        </small>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
const sectionsData = <?= json_encode($sections_by_class) ?>;

const classSelect = document.getElementById('classSelect');
const sectionSelect = document.getElementById('sectionSelect');
if (classSelect && sectionSelect) {
    classSelect.addEventListener('change', function () {
        const cid = this.value;
        sectionSelect.innerHTML = '<option value="">-- شعبه وټاکئ --</option>';
        if (cid && sectionsData[cid]) {
            sectionsData[cid].forEach(sec => {
                const opt = document.createElement('option');
                opt.value = sec.section_id;
                opt.textContent = sec.section_name;
                sectionSelect.appendChild(opt);
            });
        }
    });
}

function colorRow(sid, status) {
    const row = document.getElementById('row-' + sid);
    row.className = '';
    const map = { Present: 'row-present', Absent: 'row-absent', Late: 'row-late', Leave: 'row-leave' };
    if (map[status]) row.classList.add(map[status]);
    updateStats();
}

function markAll(status) {
    document.querySelectorAll(`input[type="radio"][value="${status}"]`).forEach(radio => {
        radio.checked = true;
        const sid = radio.name.match(/\d+/)[0];
        colorRow(sid, status);
    });
    updateStats();
}

function updateStats() {
    let p = 0, a = 0, l = 0, lv = 0;
    document.querySelectorAll('input[type="radio"]:checked').forEach(r => {
        if (r.name.startsWith('attendance[')) {
            if (r.value == 'Present') p++;
            else if (r.value == 'Absent')  a++;
            else if (r.value == 'Late')    l++;
            else if (r.value == 'Leave')   lv++;
        }
    });
    document.getElementById('cnt-present').textContent = p;
    document.getElementById('cnt-absent').textContent  = a;
    document.getElementById('cnt-late').textContent    = l;
    document.getElementById('cnt-leave').textContent   = lv;
}

function validateForm() {
    const chk = document.getElementById('confirmOverwrite');
    if (chk && !chk.checked) {
        alert("مهرباني وکړئ د تایید بکس وټاکئ ترڅو پخوانۍ حاضري بدله شي.");
        return false;
    }
    
    const groups = {};
    document.querySelectorAll('input[type="radio"][name^="attendance["]').forEach(r => {
        groups[r.name] = groups[r.name] || false;
        if (r.checked) groups[r.name] = true;
    });
    for (const name in groups) {
        if (!groups[name]) {
            alert("مهرباني وکړئ د ټولو زده‌کوونکو حالت وټاکئ!");
            document.querySelector(`input[name="${name}"]`).focus();
            return false;
        }
    }
    return true;
}

updateStats();
</script>
</body>
</html>