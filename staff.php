<?php
session_start();
require_once 'database.php';
requireRole(1); // یوازې اډمین

// ============================================================
// د جلالي (هجري شمسي) نیټې تایید او اوسنۍ نیټه
// ============================================================

function gregorian_to_jalali($g_y, $g_m, $g_d) {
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

// د نن ورځې جلالي نیټه
list($today_jy, $today_jm, $today_jd) = gregorian_to_jalali(date('Y'), date('m'), date('d'));
$today_jalali = sprintf("%04d-%02d-%02d", $today_jy, $today_jm, $today_jd);

// ============================================================

$message = '';
$messageType = '';

// CSRF ټوکن
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// د سشن فلش پیغام
if (isset($_SESSION['flash_message'])) {
    $message     = $_SESSION['flash_message'];
    $messageType = $_SESSION['flash_type'];
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
}

// د ?msg=updated پیغام
if (!$message && isset($_GET['msg']) && $_GET['msg'] === 'updated') {
    $message     = "کارکوونکی په بریالیتوب سره تازه شو!";
    $messageType = "success";
}

// ========== د نوي کارکوونکي اضافه کول ==========
if (isset($_POST['add_staff'])) {

    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message     = "تېروتنه: د فورم نیټه پای ته رسیدلې، بیا کوشش وکړئ!";
        $messageType = "danger";
    } else {
        $firstname    = trim($_POST['firstname']);
        $lastname     = trim($_POST['lastname']);
        $father_name  = trim($_POST['father_name']);
        $birth_year   = !empty($_POST['birth_year'])  ? trim($_POST['birth_year'])  : null;
        $position     = trim($_POST['position']);
        $education    = !empty($_POST['education'])   ? trim($_POST['education'])   : '';
        $gender       = $_POST['gender'];
        $phone        = trim($_POST['phone']);
        $email        = !empty($_POST['email'])       ? trim($_POST['email'])       : null;
        $address      = trim($_POST['address']);
        
        $hire_date = trim($_POST['hire_date']);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hire_date)) {
            $hire_date = $today_jalali;
        }
        list($j_y, $j_m, $j_d) = explode('-', $hire_date);
        if ($j_y < 1300 || $j_y > 1500 || $j_m < 1 || $j_m > 12 || $j_d < 1 || $j_d > 31) {
            $hire_date = $today_jalali;
        }
        
        $staff_type   = $_POST['staff_type'];
        $username     = trim($_POST['username']);
        $gross_salary = !empty($_POST['gross_salary']) ? (float)$_POST['gross_salary'] : 0;
        $currency     = !empty($_POST['currency'])    ? trim($_POST['currency'])    : 'AFN';

        $plain_password = !empty($_POST['password']) ? $_POST['password'] : '123456';
        $password       = password_hash($plain_password, PASSWORD_DEFAULT);

        $check_username = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
        $check_username->execute([$username]);
        if ($check_username->fetchColumn() > 0) {
            $message     = "تېروتنه: کارن نوم '{$username}' دمخه شتون لري!";
            $messageType = "danger";
        } else {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("INSERT INTO staff
                    (firstname, lastname, father_name, birth_year, position, education,
                     gender, phone, email, address, hire_date, staff_type)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
                $stmt->execute([$firstname, $lastname, $father_name, $birth_year,
                                $position, $education, $gender, $phone, $email,
                                $address, $hire_date, $staff_type]);
                $staff_id = $pdo->lastInsertId();

                $role_id = ($staff_type === 'admin') ? 1 : (($staff_type === 'teacher') ? 2 : 3);

                $stmt = $pdo->prepare("INSERT INTO users
                    (role_id, staff_id, username, password, is_active)
                    VALUES (?,?,?,?,'yes')");
                $stmt->execute([$role_id, $staff_id, $username, $password]);

                if ($gross_salary > 0) {
                    $stmt = $pdo->prepare("INSERT INTO staff_salary (staff_id, gross_salary, currency) VALUES (?,?,?)");
                    $stmt->execute([$staff_id, $gross_salary, $currency]);
                }

                $pdo->commit();

                $message = "کارکوونکی بریالیتوب سره اضافه شو!";
                if ($plain_password === '123456') {
                    $message .= " (ډیفالټ پاسورډ: 123456)";
                }
                if ($gross_salary > 0) {
                    $message .= " | اساسي معاش: " . number_format($gross_salary, 2) . " " . $currency;
                }
                $messageType = "success";

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            } catch (PDOException $e) {
                $pdo->rollBack();
                $message     = "تېروتنه: د ډیټابیس عملیه ناکامه شوه! " . $e->getMessage();
                $messageType = "danger";
            }
        }
    }
}

// ========== د کارکوونکي حذف کول (بشپړ اصلاح شوی - د بهرنیو کلیو چک بندول) ==========
if (isset($_GET['delete_id']) && isset($_GET['csrf_token'])) {
    if ($_GET['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['flash_message'] = "تېروتنه: نامعتبر غوښتنه!";
        $_SESSION['flash_type']    = "danger";
    } else {
        $del_id = (int)$_GET['delete_id'];
        try {
            // د بهرنیو کلیو چک بندول
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");

            // ټول هغه جدولونه چې د staff_id ستنه لري
            $tables_with_staff_id = [
                'staff_salary', 'salary_assign', 'salary_payments', 'payroll', 'salary',
                'subject_assignment', 'teacher_subjects', 'assign_teacher_subject',
                'staff_attendance', 'attendance_staff', 'attendance', 'teacher_attendance',
                'teacher_assignments', 'staff_leave'
            ];

            // د هر جدول څخه حذف کول
            foreach ($tables_with_staff_id as $table) {
                try {
                    $check = $pdo->query("SHOW TABLES LIKE '$table'");
                    if ($check->rowCount() > 0) {
                        $col_check = $pdo->query("SHOW COLUMNS FROM `$table` LIKE 'staff_id'");
                        if ($col_check->rowCount() > 0) {
                            $stmt = $pdo->prepare("DELETE FROM `$table` WHERE staff_id = ?");
                            $stmt->execute([$del_id]);
                        }
                    }
                } catch (PDOException $e) {
                    continue;
                }
            }

            // د users جدول څخه حذف کول (که د staff_id پورې تړلی وي)
            $stmt = $pdo->prepare("DELETE FROM users WHERE staff_id = ?");
            $stmt->execute([$del_id]);

            // خود staff حذف کول
            $stmt = $pdo->prepare("DELETE FROM staff WHERE staff_id = ?");
            $stmt->execute([$del_id]);

            // د بهرنیو کلیو چک بیا فعالول
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

            $_SESSION['flash_message'] = "کارکوونکی بریالیتوب سره حذف شو!";
            $_SESSION['flash_type']    = "success";

        } catch (PDOException $e) {
            // د بهرنیو کلیو چک بیا فعالول
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
            $err = $e->getMessage();
            $_SESSION['flash_message'] = "تېروتنه: حذف ناکام شو! " . $err;
            $_SESSION['flash_type'] = "danger";
        }
    }
    header("Location: staff.php");
    exit();
}

// ========== د کارکوونکو لیست ==========
$staffList = $pdo->query("
    SELECT s.*, u.username, u.role_id, ss.gross_salary, ss.currency
    FROM staff s
    LEFT JOIN users u        ON s.staff_id = u.staff_id
    LEFT JOIN staff_salary ss ON s.staff_id = ss.staff_id
    ORDER BY s.staff_id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$currencies = ['AFN', 'USD', 'EUR', 'INR', 'PKR'];
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>د کارکوونکو مدیریت</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background:#f4f6f9; font-family:'Poppins',sans-serif; }
        .page-header { background:linear-gradient(135deg,#667eea,#764ba2); padding:20px 25px; border-radius:20px; color:white; margin-bottom:25px; }
        .btn-back    { background:#ffc107; color:#1e3c72; border:none; padding:8px 20px; border-radius:30px; font-weight:500; margin-right:10px; }
        .btn-back:hover { background:#e0a800; color:#1e3c72; }
        .btn-add     { background:linear-gradient(135deg,#43e97b,#38f9d7); border:none; padding:10px 25px; border-radius:50px; color:#1e3c72; font-weight:600; }
        .card        { border-radius:15px; box-shadow:0 5px 15px rgba(0,0,0,0.08); }
        .table th    { background:#1e3c72; color:white; }

        .right-sidebar { position:fixed; right:0; top:0; width:260px; height:100vh; background:linear-gradient(180deg,#1e3c72,#0f2b4f); color:white; z-index:1000; transition:.3s; overflow-y:auto; }
        .right-sidebar.collapsed { right:-260px; }
        .sidebar-header { padding:20px; text-align:center; border-bottom:1px solid rgba(255,255,255,.1); }
        .sidebar-menu   { padding:15px 0; }
        .menu-item      { padding:12px 20px; cursor:pointer; transition:.2s; }
        .menu-item:hover{ background:rgba(255,255,255,.1); }
        .menu-item i    { width:30px; }
        .main-content   { margin-right:260px; transition:.3s; padding:20px; }
        .main-content.expanded { margin-right:0; }
        .topbar         { background:white; border-radius:20px; padding:12px 20px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:center; }
        .toggle-sidebar-btn { background:#1e3c72; color:white; border:none; padding:8px 15px; border-radius:30px; }
        @media (max-width:992px){
            .right-sidebar{right:-260px;}
            .right-sidebar.active{right:0;}
            .main-content{margin-right:0;}
        }

        .required:after       { content:"*"; color:red; margin-right:5px; }
        .badge-admin          { background:#dc3545; padding:5px 10px; border-radius:20px; color:white; font-size:12px; }
        .badge-teacher        { background:#28a745; padding:5px 10px; border-radius:20px; color:white; font-size:12px; }
        .badge-staff          { background:#17a2b8; padding:5px 10px; border-radius:20px; color:white; font-size:12px; }
        .salary-badge         { background:#ffc107; color:#212529; padding:2px 8px; border-radius:12px; font-size:11px; font-weight:bold; }

        .modal-dialog { max-width:600px !important; margin:1.75rem auto; }
        @media (max-width:576px){ .modal-dialog{ max-width:95% !important; margin:.5rem auto; } }
        .modal-body   { max-height:75vh; overflow-y:auto; padding:15px; }
        .form-control, .form-select { font-size:.85rem; padding:6px 10px; }
        .form-label   { font-size:.8rem; margin-bottom:3px; }
        .modal-footer { padding:10px; }

        .jalali-date-input {
            direction: ltr;
            text-align: center;
            font-family: 'Courier New', monospace;
            letter-spacing: 1px;
        }
        .jalali-note {
            font-size: 10px;
            color: #6c757d;
        }
        .date-jalali {
            font-family: 'Courier New', monospace;
            direction: ltr;
            text-align: center;
            font-weight: 500;
            background: #f8f9fa;
            padding: 2px 8px;
            border-radius: 4px;
            display: inline-block;
        }

        /* د پاسورډ toggle تڼۍ */
        .toggle-password {
            cursor: pointer;
            border-radius: 0 4px 4px 0;
            border-left: none;
        }
        .toggle-password:hover {
            background: #e9ecef;
        }
        .input-group .form-control {
            border-radius: 4px 0 0 4px;
        }
    </style>
</head>
<body>

<!-- Sidebar -->
<div class="right-sidebar" id="sidebar">
    <div class="sidebar-header">
        <i class="fas fa-school fa-2x"></i>
        <h3>د ښوونځی مدیریت</h3>
    </div>
    <div class="sidebar-menu">
        <div class="menu-item active" data-link="staff">      <i class="fas fa-chalkboard-user"></i> <span>کارکوونکي</span></div>
        <div class="menu-item" data-link="attendance">        <i class="fas fa-user-check"></i>      <span>حاضري</span></div>
        <div class="menu-item" data-link="salary">            <i class="fas fa-money-bill-wave"></i> <span>معاشونه</span></div>
        <div class="menu-item" data-link="assign">            <i class="fas fa-chalkboard"></i>      <span>استاد ته مضمون ټاکل</span></div>
    </div>
</div>

<!-- Main Content -->
<div class="main-content" id="mainContent">
    <div class="topbar">
        <button class="toggle-sidebar-btn" id="toggleSidebar"><i class="fas fa-bars"></i> مینو</button>
        <div><strong>ادمین مدیر</strong><br><small>مدیریت سیسټم</small></div>
    </div>

    <div class="page-header d-flex justify-content-between align-items-center">
        <div>
            <h2><i class="fas fa-chalkboard-user"></i> د کارکوونکو لیست</h2>
            <p class="mb-0 opacity-75">مدیریت، اضافه، سمول او حذف</p>
        </div>
        <div>
            <a href="admin_dashboard.php" class="btn-back"><i class="fas fa-arrow-right"></i> بیرته ډشبورډ</a>
            <button class="btn-add" data-bs-toggle="modal" data-bs-target="#addStaffModal">
                <i class="fas fa-plus"></i> نوی کارکوونکی
            </button>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
            <i class="fas <?= $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- جدول -->
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>نوم</th>
                            <th>تخلص</th>
                            <th>دنده</th>
                            <th>تلیفون</th>
                            <th>کارن نوم</th>
                            <th>رول</th>
                            <th>د ګمارنې نیټه <small>(جلالي)</small></th>
                            <th>اساسي معاش</th>
                            <th>عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (count($staffList) > 0): ?>
                        <?php foreach ($staffList as $s): 
                            $hire_date_display = !empty($s['hire_date']) ? htmlspecialchars($s['hire_date']) : '-';
                        ?>
                        <tr>
                            <td><?= $s['staff_id'] ?></td>
                            <td><?= htmlspecialchars($s['firstname']) ?></td>
                            <td><?= htmlspecialchars($s['lastname'])  ?></td>
                            <td><?= htmlspecialchars($s['position'])  ?></td>
                            <td><?= htmlspecialchars($s['phone'])     ?></td>
                            <td><?= htmlspecialchars($s['username'] ?? '-') ?></td>
                            <td>
                                <?php
                                if     ($s['role_id'] == 1) echo '<span class="badge-admin">اډمین</span>';
                                elseif ($s['role_id'] == 2) echo '<span class="badge-teacher">استاد</span>';
                                else                         echo '<span class="badge-staff">کارمند</span>';
                                ?>
                            </td>
                            <td>
                                <span class="date-jalali"><?= $hire_date_display ?></span>
                            </td>
                            <td>
                                <?php if (!empty($s['gross_salary']) && $s['gross_salary'] > 0): ?>
                                    <span class="salary-badge">
                                        <?= number_format($s['gross_salary'], 2) ?>
                                        <?= htmlspecialchars($s['currency'] ?? 'AFN') ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted small">نه دی ټاکل شوی</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="edit_staff.php?id=<?= $s['staff_id'] ?>"
                                   class="btn btn-warning btn-sm">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <a href="?delete_id=<?= $s['staff_id'] ?>&csrf_token=<?= $_SESSION['csrf_token'] ?>"
                                   class="btn btn-danger btn-sm"
                                   onclick="return confirm('آیا د حذف کولو ډاډ لرئ؟')">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="10" class="text-center text-muted py-3">هیڅ کارکوونکی نشته</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div><!-- /main-content -->

<!-- ===== د اضافه کولو Modal ===== -->
<div class="modal fade" id="addStaffModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white py-2">
                <h5 class="modal-title"><i class="fas fa-user-plus"></i> نوی کارکوونکی</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="addStaffForm">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <div class="modal-body">
                    <div class="row g-2">
                        <!-- شخصي معلومات -->
                        <div class="col-md-6">
                            <label class="required small">نوم</label>
                            <input type="text" name="firstname" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="required small">تخلص</label>
                            <input type="text" name="lastname" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="required small">د پلار نوم</label>
                            <input type="text" name="father_name" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="small">د زوکړې کال</label>
                            <input type="text" name="birth_year" class="form-control form-control-sm" placeholder="بېلګه: 1370">
                        </div>
                        <div class="col-md-6">
                            <label class="required small">وظیفه</label>
                            <input type="text" name="position" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="small">تحصیلات</label>
                            <input type="text" name="education" class="form-control form-control-sm" placeholder="لیسانس، ماستر">
                        </div>
                        <div class="col-md-6">
                            <label class="small">جنس</label>
                            <select name="gender" class="form-select form-select-sm">
                                <option value="Male">نارینه</option>
                                <option value="Female">ښځینه</option>
                                <option value="Other">نور</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="required small">تلیفون</label>
                            <input type="text" name="phone" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="small">ایمیل</label>
                            <input type="email" name="email" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label class="required small">پته</label>
                            <input type="text" name="address" class="form-control form-control-sm" required>
                        </div>

                        <div class="col-md-6">
                            <label class="small">د ګمارنې نیټه <span class="text-muted">(جلالي)</span></label>
                            <input type="text" name="hire_date" class="form-control form-control-sm jalali-date-input"
                                   placeholder="۱۴۰۳-۰۱-۰۱" value="<?= $today_jalali ?>"
                                   pattern="\d{4}-\d{2}-\d{2}" title="فارمټ: ۱۴۰۳-۰۱-۰۱" required>
                            <small class="jalali-note">فارمټ: <strong>سال-میاشت-ورځ</strong> (مثال: ۱۴۰۳-۰۱-۰۱)</small>
                        </div>

                        <div class="col-md-6">
                            <label class="required small">ډول</label>
                            <select name="staff_type" class="form-select form-select-sm" required>
                                <option value="teacher">استاد</option>
                                <option value="admin">اډمین</option>
                                <option value="staff">کارمند</option>
                            </select>
                        </div>

                        <!-- یوزر -->
                        <div class="col-md-6">
                            <label class="required small">کارن نوم</label>
                            <input type="text" name="username" class="form-control form-control-sm" required>
                        </div>

                        <!-- پاسورډ سره toggle تڼۍ -->
                        <div class="col-md-6">
                            <label class="small">پاسورډ</label>
                            <div class="input-group input-group-sm">
                                <input type="password" name="password" id="passwordField"
                                       class="form-control form-control-sm"
                                       placeholder="خالي = 123456">
                                <button type="button" class="btn btn-outline-secondary toggle-password"
                                        onclick="togglePasswordVisibility()">
                                    <i class="fas fa-eye" id="passwordToggleIcon"></i>
                                </button>
                            </div>
                        </div>

                        <!-- معاش -->
                        <div class="col-12 mt-1">
                            <div class="border-top pt-2">
                                <label class="fw-bold small text-primary">
                                    <i class="fas fa-money-bill-wave"></i> د اساسي معاش معلومات
                                </label>
                            </div>
                        </div>
                        <div class="col-md-8">
                            <label class="small">اساسي معاش (Gross Salary)</label>
                            <input type="number" name="gross_salary" class="form-control form-control-sm"
                                   step="0.01" min="0" placeholder="0.00">
                            <small class="text-muted" style="font-size:10px;">که نه غواړئ، خالي پرېږدئ</small>
                        </div>
                        <div class="col-md-4">
                            <label class="small">اسعار</label>
                            <select name="currency" class="form-select form-select-sm">
                                <?php foreach ($currencies as $cur): ?>
                                    <option value="<?= $cur ?>" <?= $cur === 'AFN' ? 'selected' : '' ?>>
                                        <?= $cur ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="alert alert-info mt-2 py-1 px-2 mb-0" style="font-size:11px;">
                        <i class="fas fa-info-circle"></i> که پاسورډ خالي پرېږدئ، 123456 به وي
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">تړل</button>
                    <button type="submit" name="add_staff" class="btn btn-primary btn-sm">
                        <i class="fas fa-save"></i> خوندي کول
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Sidebar toggle
    const sidebar     = document.getElementById('sidebar');
    const mainContent = document.getElementById('mainContent');
    document.getElementById('toggleSidebar').addEventListener('click', () => {
        if (window.innerWidth <= 992) {
            sidebar.classList.toggle('active');
        } else {
            sidebar.classList.toggle('collapsed');
            mainContent.classList.toggle('expanded');
        }
    });

    // Sidebar links
    document.querySelectorAll('.menu-item[data-link]').forEach(item => {
        item.addEventListener('click', () => {
            const link = item.dataset.link;
            const pages = {
                staff:      'staff.php',
                attendance: 'staff_attendance_take.php',
                salary:     'salary_management.php',
                assign:     'assign_teacher_subject.php'
            };
            if (pages[link]) window.location.href = pages[link];
        });
    });

    // د modal بندیدو وروسته فورم خالي کول
    document.getElementById('addStaffModal').addEventListener('hidden.bs.modal', function () {
        document.getElementById('addStaffForm').reset();
        document.querySelector('input[name="hire_date"]').value = '<?= $today_jalali ?>';
        // پاسورډ فیلډ بیا پټ حالت ته راګرځول
        const passwordField = document.getElementById('passwordField');
        if (passwordField) {
            passwordField.type = 'password';
        }
        const icon = document.getElementById('passwordToggleIcon');
        if (icon) {
            icon.className = 'fas fa-eye';
        }
    });

    // د پاسورډ toggle فنکشن
    function togglePasswordVisibility() {
        const passwordField = document.getElementById('passwordField');
        const icon = document.getElementById('passwordToggleIcon');
        if (passwordField.type === 'password') {
            passwordField.type = 'text';
            icon.className = 'fas fa-eye-slash';
        } else {
            passwordField.type = 'password';
            icon.className = 'fas fa-eye';
        }
    }
</script>
</body>
</html>