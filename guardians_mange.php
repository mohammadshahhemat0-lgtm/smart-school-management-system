<?php
session_start();
require_once 'database.php';

// ========== امنیتي چک ==========
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_role = $_SESSION['role_id'] ?? $_SESSION['role'] ?? null;
if ($user_role != 1) {
    die("
    <!DOCTYPE html><html lang='ps'><head><meta charset='UTF-8'>
    <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'>
    </head><body class='d-flex justify-content-center align-items-center vh-100'>
    <div class='alert alert-danger text-center p-5'>
        <h4>⛔ اجازه نلرئ</h4>
        <p>یوازې اډمن دې پاڼې ته لاسرسی لري.</p>
        <a href='login.php' class='btn btn-primary'>بیرته</a>
    </div></body></html>");
}

// ========== شمسي نیټه او وخت ==========
function gregorianToShamsi($gregorian) {
    // $gregorian: 'Y-m-d' or 'Y-m-d H:i:s'
    list($g_y, $g_m, $g_d) = explode('-', substr($gregorian, 0, 10));
    $g_y = (int)$g_y; $g_m = (int)$g_m; $g_d = (int)$g_d;

    $g_days_in_month = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    $j_days_in_month = [31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29];

    $gy = $g_y - 1600;
    $gm = $g_m - 1;
    $gd = $g_d - 1;

    $g_day_no = 365 * $gy + (int)(($gy + 3) / 4) - (int)(($gy + 99) / 100) + (int)(($gy + 399) / 400);

    for ($i = 0; $i < $gm; ++$i) {
        $g_day_no += $g_days_in_month[$i];
    }
    if ($gm > 1 && (($g_y % 4 == 0 && $g_y % 100 != 0) || ($g_y % 400 == 0))) {
        $g_day_no++;
    }
    $g_day_no += $gd;

    $j_day_no = $g_day_no - 79;

    $j_np = (int)($j_day_no / 12053);
    $j_day_no %= 12053;

    $jy = 979 + 33 * $j_np + 4 * (int)($j_day_no / 1461);
    $j_day_no %= 1461;

    if ($j_day_no >= 366) {
        $jy += (int)(($j_day_no - 1) / 365);
        $j_day_no = ($j_day_no - 1) % 365;
    }

    for ($i = 0; $i < 11 && $j_day_no >= $j_days_in_month[$i]; ++$i) {
        $j_day_no -= $j_days_in_month[$i];
    }
    $jm = $i + 1;
    $jd = $j_day_no + 1;

    return sprintf("%04d/%02d/%02d", $jy, $jm, $jd);
}

function getShamsiNow() {
    // د اوسني وخت شمسي بڼه: "YYYY/MM/DD HH:MM:SS"
    $gregorian = date('Y-m-d H:i:s');
    $datePart = gregorianToShamsi($gregorian);
    $timePart = date('H:i:s');
    return $datePart . ' ' . $timePart;
}
// =================================================

$message = '';
$error   = '';

// ========== د رول کالم معلومول ==========
$columns = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
$role_column = null;
if (in_array('role_id', $columns)) $role_column = 'role_id';
elseif (in_array('role', $columns))  $role_column = 'role';
else die("د users جدول کې د رول ساحه نشته.");

// ========== د ښوونکي رول ID معلومول ==========
$teacher_role_value = 2;
$roles_exists = $pdo->query("SHOW TABLES LIKE 'roles'")->rowCount() > 0;
if ($roles_exists) {
    $rc = $pdo->query("SELECT role_id FROM roles WHERE role_name LIKE '%teacher%' OR role_name LIKE '%استاد%' LIMIT 1")->fetch();
    if ($rc) $teacher_role_value = $rc['role_id'];
}

// ========== د staff_id موندل د user_id له مخې ==========
function getStaffIdByUserId($pdo, $user_id) {
    $stmt = $pdo->prepare("SELECT staff_id FROM users WHERE users_id = ? AND staff_id IS NOT NULL LIMIT 1");
    $stmt->execute([$user_id]);
    $row = $stmt->fetch();
    return $row ? (int)$row['staff_id'] : null;
}

// ========== supervisor_scope sync فنکشنونه ==========
function addToSupervisorScope($pdo, $user_id, $class_id, $section_id, $admin_id) {
    $staff_id = getStaffIdByUserId($pdo, $user_id);
    if (!$staff_id) return;

    $pdo->prepare("DELETE FROM supervisor_scope WHERE teacher_id = ? AND class_id = ? AND section_id = ?")
        ->execute([$staff_id, $class_id, $section_id]);

    $pdo->prepare("
        INSERT INTO supervisor_scope (teacher_id, class_id, section_id, assigned_by, created_at)
        VALUES (?, ?, ?, ?, ?)
    ")->execute([$staff_id, $class_id, $section_id, $admin_id, getShamsiNow()]);
}

function removeFromSupervisorScope($pdo, $user_id, $class_id = null, $section_id = null) {
    $staff_id = getStaffIdByUserId($pdo, $user_id);
    if (!$staff_id) return;

    if ($class_id && $section_id) {
        $pdo->prepare("DELETE FROM supervisor_scope WHERE teacher_id = ? AND class_id = ? AND section_id = ?")
            ->execute([$staff_id, $class_id, $section_id]);
    } else {
        $pdo->prepare("DELETE FROM supervisor_scope WHERE teacher_id = ?")
            ->execute([$staff_id]);
    }
}

// ========== فعال نګرانو لیست ==========
$active_guardians = $pdo->query("
    SELECT g.guardian_id, g.class_id, g.section_id, g.assigned_at, g.user_id,
           u.full_name AS guardian_name, u.username,
           c.class_name, sec.section_name
    FROM guardians g
    JOIN users u    ON g.user_id    = u.users_id
    JOIN classes c  ON g.class_id   = c.class_id
    LEFT JOIN sections sec ON g.section_id = sec.section_id
    WHERE g.is_active = 1
    ORDER BY c.class_name, sec.section_name
")->fetchAll();

// ========== هغه استادان چې لا نګران نه دي ==========
$avail_stmt = $pdo->prepare("
    SELECT u.users_id, u.full_name, u.username
    FROM users u
    WHERE u.$role_column = ?
      AND u.users_id NOT IN (
          SELECT user_id FROM guardians WHERE is_active = 1
      )
    ORDER BY u.full_name
");
$avail_stmt->execute([$teacher_role_value]);
$available_teachers = $avail_stmt->fetchAll();

// ========== ټولګي او شعبې ==========
$classes  = $pdo->query("SELECT class_id, class_name FROM classes ORDER BY class_name")->fetchAll();
$sections = $pdo->query("SELECT section_id, section_name, class_id FROM sections ORDER BY class_id, section_name")->fetchAll();
$sections_by_class = [];
foreach ($sections as $sec) {
    $sections_by_class[$sec['class_id']][] = $sec;
}

// ========== نوی نګران ټاکل ==========
if ($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['action'] ?? '') == 'assign') {
    $user_id    = (int)$_POST['user_id'];
    $class_id   = (int)$_POST['class_id'];
    $section_id = (int)$_POST['section_id'];
    $admin_id   = (int)$_SESSION['user_id'];

    if (!$user_id || !$class_id || !$section_id) {
        $error = "ټول ساحې ډکې کړئ.";
    } else {
        try {
            $pdo->beginTransaction();

            // آیا دې شعبې ته دمخه فعال نګران شتون لري؟
            $chk = $pdo->prepare("SELECT guardian_id FROM guardians WHERE class_id = ? AND section_id = ? AND is_active = 1");
            $chk->execute([$class_id, $section_id]);
            if ($chk->fetch()) {
                throw new Exception("دې شعبې ته دمخه یو فعال نګران شتون لري.");
            }

            $now = getShamsiNow();

            $chk2 = $pdo->prepare("
                SELECT guardian_id FROM guardians 
                WHERE user_id = ? AND class_id = ? AND section_id = ?
            ");
            $chk2->execute([$user_id, $class_id, $section_id]);
            $existing = $chk2->fetch();

            if ($existing) {
                $pdo->prepare("
                    UPDATE guardians
                    SET assigned_by = ?, assigned_at = ?, is_active = 1,
                        deactivated_at = NULL, deactivated_by = NULL
                    WHERE guardian_id = ?
                ")->execute([$admin_id, $now, $existing['guardian_id']]);

                $pdo->prepare("
                    INSERT INTO guardians_log
                        (guardian_id, user_id, class_id, section_id, action, performed_by, performed_at, notes)
                    VALUES (?, ?, ?, ?, 'ASSIGN', ?, ?, 'بیا فعالول')
                ")->execute([$existing['guardian_id'], $user_id, $class_id, $section_id, $admin_id, $now]);

                addToSupervisorScope($pdo, $user_id, $class_id, $section_id, $admin_id);

            } else {
                $chk3 = $pdo->prepare("SELECT guardian_id FROM guardians WHERE user_id = ? AND is_active = 0 LIMIT 1");
                $chk3->execute([$user_id]);
                $old_inactive = $chk3->fetch();

                if ($old_inactive) {
                    $pdo->prepare("
                        UPDATE guardians
                        SET class_id = ?, section_id = ?, assigned_by = ?,
                            assigned_at = ?, is_active = 1,
                            deactivated_at = NULL, deactivated_by = NULL
                        WHERE guardian_id = ?
                    ")->execute([$class_id, $section_id, $admin_id, $now, $old_inactive['guardian_id']]);

                    $pdo->prepare("
                        INSERT INTO guardians_log
                            (guardian_id, user_id, class_id, section_id, action, performed_by, performed_at, notes)
                        VALUES (?, ?, ?, ?, 'ASSIGN', ?, ?, 'بیا فعالول (نوې شعبه)')
                    ")->execute([$old_inactive['guardian_id'], $user_id, $class_id, $section_id, $admin_id, $now]);

                } else {
                    $pdo->prepare("
                        INSERT INTO guardians (user_id, class_id, section_id, assigned_by, assigned_at, is_active)
                        VALUES (?, ?, ?, ?, ?, 1)
                    ")->execute([$user_id, $class_id, $section_id, $admin_id, $now]);

                    $new_id = $pdo->lastInsertId();
                    $pdo->prepare("
                        INSERT INTO guardians_log
                            (guardian_id, user_id, class_id, section_id, action, performed_by, performed_at, notes)
                        VALUES (?, ?, ?, ?, 'ASSIGN', ?, ?, 'نوی نګران')
                    ")->execute([$new_id, $user_id, $class_id, $section_id, $admin_id, $now]);
                }

                addToSupervisorScope($pdo, $user_id, $class_id, $section_id, $admin_id);
            }

            $pdo->commit();
            header("Location: guardians_mange.php?msg=1");
            exit;

        } catch (Exception $e) {
            $pdo->rollBack();
            $error = $e->getMessage();
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = "د ډیټابیس تېروتنه: " . $e->getMessage();
        }
    }
}

// ========== د نګران انتقال ==========
if ($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['action'] ?? '') == 'transfer') {
    $guardian_id    = (int)$_POST['guardian_id'];
    $new_class_id   = (int)$_POST['new_class_id'];
    $new_section_id = (int)$_POST['new_section_id'];
    $admin_id       = (int)$_SESSION['user_id'];

    if (!$new_class_id || !$new_section_id) {
        $error = "مهرباني وکړئ نوی ټولګی او شعبه وټاکئ.";
    } else {
        try {
            $pdo->beginTransaction();

            $get = $pdo->prepare("SELECT user_id, class_id, section_id FROM guardians WHERE guardian_id = ? AND is_active = 1");
            $get->execute([$guardian_id]);
            $old = $get->fetch();
            if (!$old) throw new Exception("فعال نګران ونه موندل شو.");

            $now = getShamsiNow();

            // که نوې شعبې ته بل نګران وي، غیر فعال یې کړئ
            $chk = $pdo->prepare("SELECT guardian_id, user_id FROM guardians WHERE class_id = ? AND section_id = ? AND is_active = 1 AND guardian_id != ?");
            $chk->execute([$new_class_id, $new_section_id, $guardian_id]);
            $other = $chk->fetch();
            if ($other) {
                $pdo->prepare("UPDATE guardians SET is_active = 0, deactivated_at = ?, deactivated_by = ? WHERE guardian_id = ?")
                    ->execute([$now, $admin_id, $other['guardian_id']]);
                $pdo->prepare("INSERT INTO guardians_log (guardian_id, user_id, class_id, section_id, action, performed_by, performed_at, notes) VALUES (?, ?, ?, ?, 'DEACTIVATE', ?, ?, 'د انتقال پر مهال غیر فعال شو')")
                    ->execute([$other['guardian_id'], $other['user_id'], $new_class_id, $new_section_id, $admin_id, $now]);

                removeFromSupervisorScope($pdo, $other['user_id'], $new_class_id, $new_section_id);
            }

            // د پخوانی ټولګي supervisor_scope ړنګ کړه
            removeFromSupervisorScope($pdo, $old['user_id'], $old['class_id'], $old['section_id']);

            // نګران انتقال
            $pdo->prepare("
                UPDATE guardians
                SET class_id = ?, section_id = ?, assigned_by = ?,
                    assigned_at = ?, is_active = 1,
                    deactivated_at = NULL, deactivated_by = NULL
                WHERE guardian_id = ?
            ")->execute([$new_class_id, $new_section_id, $admin_id, $now, $guardian_id]);

            $pdo->prepare("
                INSERT INTO guardians_log
                    (guardian_id, user_id, class_id, section_id, action,
                     old_class_id, old_section_id, new_class_id, new_section_id, performed_by, performed_at, notes)
                VALUES (?, ?, ?, ?, 'TRANSFER', ?, ?, ?, ?, ?, ?, 'انتقال شوی')
            ")->execute([
                $guardian_id, $old['user_id'], $new_class_id, $new_section_id,
                $old['class_id'], $old['section_id'], $new_class_id, $new_section_id, $admin_id, $now
            ]);

            // نوي ټولګي supervisor_scope ته اضافه کړه
            addToSupervisorScope($pdo, $old['user_id'], $new_class_id, $new_section_id, $admin_id);

            $pdo->commit();
            header("Location: guardians_mange.php?msg=3");
            exit;

        } catch (Exception $e) {
            $pdo->rollBack();
            $error = $e->getMessage();
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = "د ډیټابیس تېروتنه: " . $e->getMessage();
        }
    }
}

// ========== د نګران دنده ختمول ==========
if (isset($_GET['deactivate_id'])) {
    $guardian_id = (int)$_GET['deactivate_id'];
    $admin_id    = (int)$_SESSION['user_id'];

    try {
        $pdo->beginTransaction();

        $get = $pdo->prepare("SELECT user_id, class_id, section_id FROM guardians WHERE guardian_id = ? AND is_active = 1");
        $get->execute([$guardian_id]);
        $g = $get->fetch();
        if (!$g) throw new Exception("فعال نګران ونه موندل شو.");

        $now = getShamsiNow();

        $pdo->prepare("
            UPDATE guardians 
            SET is_active = 0, deactivated_at = ?, deactivated_by = ? 
            WHERE guardian_id = ?
        ")->execute([$now, $admin_id, $guardian_id]);

        $pdo->prepare("
            INSERT INTO guardians_log 
                (guardian_id, user_id, class_id, section_id, action, performed_by, performed_at, notes) 
            VALUES (?, ?, ?, ?, 'DEACTIVATE', ?, ?, 'دنده ختمه شوه')
        ")->execute([$guardian_id, $g['user_id'], $g['class_id'], $g['section_id'], $admin_id, $now]);

        removeFromSupervisorScope($pdo, $g['user_id'], $g['class_id'], $g['section_id']);

        $pdo->commit();
        header("Location: guardians_mange.php?msg=4");
        exit;

    } catch (Exception $e) {
        $pdo->rollBack();
        header("Location: guardians_mange.php?error=" . urlencode($e->getMessage()));
        exit;
    } catch (PDOException $e) {
        $pdo->rollBack();
        header("Location: guardians_mange.php?error=" . urlencode("د ډیټابیس تېروتنه: " . $e->getMessage()));
        exit;
    }
}

// ========== پیغامونه ==========
$msgs = [1 => "✅ نګران وټاکل شو.", 3 => "✅ نګران انتقال شو.", 4 => "✅ د نګران دنده ختمه شوه."];
if (isset($_GET['msg']) && isset($msgs[(int)$_GET['msg']])) {
    $message = $msgs[(int)$_GET['msg']];
}
if (isset($_GET['error'])) $error = htmlspecialchars($_GET['error']);

// ========== تاریخچه ==========
$logs = $pdo->query("
    SELECT l.*, u.full_name AS tname, adm.full_name AS aname,
           c1.class_name AS oc, sec1.section_name AS os,
           c2.class_name AS nc, sec2.section_name AS ns
    FROM guardians_log l
    JOIN users u    ON l.user_id       = u.users_id
    JOIN users adm  ON l.performed_by  = adm.users_id
    LEFT JOIN classes  c1   ON l.old_class_id   = c1.class_id
    LEFT JOIN sections sec1 ON l.old_section_id = sec1.section_id
    LEFT JOIN classes  c2   ON l.new_class_id   = c2.class_id
    LEFT JOIN sections sec2 ON l.new_section_id = sec2.section_id
    ORDER BY l.performed_at DESC
    LIMIT 50
")->fetchAll();

// ========== د supervisor_scope sync چک (د موجوده نګرانو لپاره) ==========
foreach ($active_guardians as $ag) {
    $staff_id = getStaffIdByUserId($pdo, $ag['user_id']);
    if ($staff_id) {
        $chk = $pdo->prepare("SELECT id FROM supervisor_scope WHERE teacher_id = ? AND class_id = ? AND section_id = ?");
        $chk->execute([$staff_id, $ag['class_id'], $ag['section_id']]);
        if (!$chk->fetch()) {
            try {
                $pdo->prepare("
                    INSERT INTO supervisor_scope (teacher_id, class_id, section_id, assigned_by, created_at)
                    VALUES (?, ?, ?, ?, ?)
                ")->execute([$staff_id, $ag['class_id'], $ag['section_id'], $_SESSION['user_id'], getShamsiNow()]);
            } catch (PDOException $e) {
                // duplicate entry ignore
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>د نګرانو مدیریت</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f4f6f9; font-family: 'Segoe UI', sans-serif; }
        .card { border-radius: 16px; box-shadow: 0 4px 15px rgba(0,0,0,0.07); border: none; }
        .table thead th { background: #1e3c72; color: white; vertical-align: middle; }
        .table tbody tr:hover { background: #f0f4ff; }
        .section-badge { background: #e8f4fd; color: #1e3c72; padding: 3px 10px; border-radius: 20px; font-size: 13px; }
        .action-badge { font-size: 12px; }
        .sync-ok   { color: #27ae60; font-size: 11px; }
        .sync-warn { color: #e67e22; font-size: 11px; }
    </style>
</head>
<body>

<nav class="navbar navbar-dark bg-dark mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="admin_dashboard.php">
            <i class="fas fa-school me-2"></i>د ښوونځي مدیریت
        </a>
        <div>
            <a href="attendance_take.php" class="btn btn-success btn-sm me-2">
                <i class="fas fa-calendar-check"></i> حاضري ثبت
            </a>
            <a href="attendance_view.php" class="btn btn-info btn-sm me-2">
                <i class="fas fa-eye"></i> حاضري لیدنه
            </a>
            <a href="logout.php" class="btn btn-danger btn-sm">
                <i class="fas fa-sign-out-alt"></i> وتل
            </a>
        </div>
    </div>
</nav>

<div class="container">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3><i class="fas fa-user-shield text-primary"></i> د شعبو نګران مدیریت</h3>
        <a href="admin_dashboard.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-home"></i> ډشبورډ
        </a>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- نوی نګران ټاکل -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <i class="fas fa-user-plus"></i> نوی نګران وټاکئ
        </div>
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="action" value="assign">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-bold">استاد</label>
                        <select name="user_id" class="form-select" required>
                            <option value="">-- استاد وټاکئ --</option>
                            <?php foreach ($available_teachers as $u): ?>
                                <option value="<?= $u['users_id'] ?>">
                                    <?= htmlspecialchars($u['full_name'] . ' (' . $u['username'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (empty($available_teachers)): ?>
                            <small class="text-danger">
                                <i class="fas fa-info-circle"></i> ټول استادان دمخه نګران دي.
                            </small>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold">ټولګی</label>
                        <select name="class_id" id="assign_class" class="form-select" required>
                            <option value="">-- ټولګی --</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?= $c['class_id'] ?>">
                                    <?= htmlspecialchars($c['class_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold">شعبه</label>
                        <select name="section_id" id="assign_section" class="form-select" required>
                            <option value="">-- لومړی ټولګی وټاکئ --</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-success w-100">
                            <i class="fas fa-check"></i> ټاکل
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- فعال نګران لیست -->
    <div class="card mb-4">
        <div class="card-header bg-dark text-white">
            <i class="fas fa-users"></i> فعال نګران
            <span class="badge bg-warning text-dark ms-2"><?= count($active_guardians) ?></span>
        </div>
        <div class="card-body table-responsive">
            <table class="table table-bordered align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>نوم</th>
                        <th>ټولګی</th>
                        <th>شعبه</th>
                        <th>ټاکل شوی نیټه (شمسي)</th>
                        <!-- <th>Scope</th> -->
                        <th>عمل</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($active_guardians)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">
                            <i class="fas fa-inbox fa-2x d-block mb-2"></i>
                            فعال نګران نشته
                        </td></tr>
                    <?php else: ?>
                        <?php $i = 1; foreach ($active_guardians as $g):
                            $staff_id_chk = getStaffIdByUserId($pdo, $g['user_id']);
                            $scope_ok = false;
                            if ($staff_id_chk) {
                                $sc = $pdo->prepare("SELECT id FROM supervisor_scope WHERE teacher_id = ? AND class_id = ? AND section_id = ?");
                                $sc->execute([$staff_id_chk, $g['class_id'], $g['section_id']]);
                                $scope_ok = (bool)$sc->fetch();
                            }
                        ?>
                        <tr>
                            <td class="text-muted"><?= $i++ ?></td>
                            <td>
                                <i class="fas fa-user-tie text-primary"></i>
                                <?= htmlspecialchars($g['guardian_name']) ?>
                                <br><small class="text-muted"><?= htmlspecialchars($g['username']) ?></small>
                            </td>
                            <td><?= htmlspecialchars($g['class_name']) ?></td>
                            <td>
                                <span class="section-badge">
                                    <?= htmlspecialchars($g['section_name'] ?? '-') ?>
                                </span>
                            </td>
                            <td><small><?= htmlspecialchars($g['assigned_at'] ?? '-') ?></small></td>
                            <!-- <td> -->
                                <?php if ($scope_ok): ?>
                                    <!-- <span class="sync-ok"><i class="fas fa-check-circle"></i> Synced</span> -->
                                <?php else: ?>
                                    <!-- <span class="sync-warn"><i class="fas fa-exclamation-triangle"></i> Pending</span> -->
                                <?php endif; ?>
                            <!-- </td> -->
                            <td>
                                <form method="POST" class="d-inline"
                                      onsubmit="return confirm('انتقال تایید کړئ؟')">
                                    <input type="hidden" name="action"      value="transfer">
                                    <input type="hidden" name="guardian_id" value="<?= $g['guardian_id'] ?>">
                                    <select name="new_class_id"
                                            class="form-select form-select-sm d-inline w-auto transfer-class"
                                            required>
                                        <option value="">ټولګی</option>
                                        <?php foreach ($classes as $c): ?>
                                            <option value="<?= $c['class_id'] ?>">
                                                <?= htmlspecialchars($c['class_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <select name="new_section_id"
                                            class="form-select form-select-sm d-inline w-auto transfer-section"
                                            required>
                                        <option value="">شعبه</option>
                                    </select>
                                    <button type="submit" class="btn btn-warning btn-sm">
                                        <i class="fas fa-exchange-alt"></i> انتقال
                                    </button>
                                </form>

                                <a href="?deactivate_id=<?= $g['guardian_id'] ?>"
                                   class="btn btn-danger btn-sm"
                                   onclick="return confirm('د نګران دنده ختمه کړئ؟')">
                                    <i class="fas fa-user-slash"></i> ختمول
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- تاریخچه -->
    <div class="card mb-4">
        <div class="card-header bg-info text-white">
            <i class="fas fa-history"></i> د بدلونونو تاریخچه
            <span class="badge bg-white text-dark ms-2"><?= count($logs) ?></span>
        </div>
        <div class="card-body table-responsive">
            <table class="table table-sm table-striped align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>نیټه (شمسي)</th>
                        <th>نګران</th>
                        <th>عمل</th>
                        <th>پخوانی</th>
                        <th>نوی</th>
                        <th>ترسره کوونکی</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr><td colspan="6" class="text-center text-muted">تاریخچه نشته</td></tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log):
                            $action_badges = [
                                'ASSIGN'     => ['bg-success', 'ټاکل'],
                                'TRANSFER'   => ['bg-warning text-dark', 'انتقال'],
                                'DEACTIVATE' => ['bg-danger', 'ختمول'],
                            ];
                            $ab = $action_badges[$log['action']] ?? ['bg-secondary', $log['action']];
                        ?>
                        <tr>
                            <td><small><?= htmlspecialchars($log['performed_at'] ?? '-') ?></small></td>
                            <td><?= htmlspecialchars($log['tname']) ?></td>
                            <td><span class="badge <?= $ab[0] ?> action-badge"><?= $ab[1] ?></span></td>
                            <td><small><?= htmlspecialchars(($log['oc'] ?? '-') . ' / ' . ($log['os'] ?? '-')) ?></small></td>
                            <td><small><?= htmlspecialchars(($log['nc'] ?? '-') . ' / ' . ($log['ns'] ?? '-')) ?></small></td>
                            <td><small><?= htmlspecialchars($log['aname']) ?></small></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
const sectionsData = <?= json_encode($sections_by_class) ?>;

function updateSections(classSelId, secSelId, defaultText) {
    const cls = document.getElementById(classSelId);
    const sec = document.getElementById(secSelId);
    if (!cls || !sec) return;
    cls.addEventListener('change', function () {
        const cid = this.value;
        sec.innerHTML = '<option value="">' + defaultText + '</option>';
        if (cid && sectionsData[cid]) {
            sectionsData[cid].forEach(s => {
                const o = document.createElement('option');
                o.value = s.section_id;
                o.textContent = s.section_name;
                sec.appendChild(o);
            });
        }
    });
}
updateSections('assign_class', 'assign_section', '-- شعبه وټاکئ --');

document.querySelectorAll('form').forEach(form => {
    const cls = form.querySelector('.transfer-class');
    const sec = form.querySelector('.transfer-section');
    if (!cls || !sec) return;
    cls.addEventListener('change', function () {
        const cid = this.value;
        sec.innerHTML = '<option value="">شعبه</option>';
        if (cid && sectionsData[cid]) {
            sectionsData[cid].forEach(s => {
                const o = document.createElement('option');
                o.value = s.section_id;
                o.textContent = s.section_name;
                sec.appendChild(o);
            });
        }
    });
});
</script>
</body>
</html>