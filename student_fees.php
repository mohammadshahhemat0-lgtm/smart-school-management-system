<?php
session_start();
require_once 'database.php';
requireRole(1);

// ========== Afghan Calendar Functions ==========
function gregorian_to_jalali($gy, $gm, $gd)
{
    $g_d_m = array(0,31,59,90,120,151,181,212,243,273,304,334);
    if($gy > 1600){
        $jy = 979;
        $gy -= 1600;
    } else {
        $jy = 0;
        $gy -= 621;
    }

    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = (365 * $gy) +
            (int)(($gy2 + 3) / 4) -
            (int)(($gy2 + 99) / 100) +
            (int)(($gy2 + 399) / 400) -
            80 +
            $gd +
            $g_d_m[$gm - 1];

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

function jalali_to_gregorian($jy, $jm, $jd)
{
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

// Get current Afghan date
list($jy, $jm, $jd) = gregorian_to_jalali(date('Y'), date('m'), date('d'));
$current_jalali_date = sprintf('%04d-%02d-%02d', $jy, $jm, $jd);

$error = '';
$success = '';

// ========== CSRF Token ==========
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function verifyCsrf() {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die('د امنیت خطا: غیر مجاز غوښتنه!');
    }
}

$classes  = $pdo->query("SELECT class_id, class_name, monthly_fee FROM classes ORDER BY
    FIELD(class_name, 'امادګی','لومړی','دوهم','دریم','څلورم','پنځم','شپږم','اووم','اتم','نهم','لسم','یوولسم','دولسم')")->fetchAll();
$sections = $pdo->query("SELECT section_id, section_name, class_id FROM sections ORDER BY class_id, section_name")->fetchAll();

// ========== نوی فیس اضافه کول ==========
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_fee'])) {
    verifyCsrf();
    $student_id       = (int)$_POST['student_id'];
    $class_id         = (int)$_POST['class_id'];
    $section_id       = (int)$_POST['section_id'];
    $academic_year    = trim($_POST['academic_year']);
    $monthly_fee      = (float)$_POST['monthly_fee'];
    $monthly_discount = isset($_POST['monthly_discount']) ? abs((float)$_POST['monthly_discount']) : 0;
    $discount_reason  = isset($_POST['discount_reason']) ? trim($_POST['discount_reason']) : '';

    if ($monthly_discount > $monthly_fee) {
        $error = "تخفیف د میاشتني فیس څخه زیات کیدای نشي.";
    } elseif ($student_id <= 0 || $class_id <= 0 || $section_id <= 0 || empty($academic_year) || $monthly_fee <= 0) {
        $error = "مهرباني وکړئ ټول اړین ساحې ډک کړئ.";
    } else {
        $dup = $pdo->prepare("SELECT COUNT(*) FROM fees WHERE student_id = ? AND academic_year = ?");
        $dup->execute([$student_id, $academic_year]);
        if ($dup->fetchColumn() > 0) {
            $error = "⚠️ د دې زده کوونکي فیس د «{$academic_year}» تعلیمي کال لپاره مخکې ثبت شوی دی.";
        } else {
            // Fixed: Calculate monthly amount after discount
            $monthly_after_discount = $monthly_fee - $monthly_discount;
            $fee_amount = $monthly_after_discount * 12;
            $payment_status = 'Pending';
            try {
                $stmt = $pdo->prepare("INSERT INTO fees (student_id, class_id, section_id, academic_year, monthly_fee, fee_amount, payment_status, monthly_discount, discount_reason)
                                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$student_id, $class_id, $section_id, $academic_year, $monthly_fee, $fee_amount, $payment_status, $monthly_discount, $discount_reason]);
                $success = "✅ فیس ریکارډ اضافه شو.";
            } catch (PDOException $e) {
                $error = "تېروتنه: " . $e->getMessage();
            }
        }
    }
}

// ========== فیس سمول ==========
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_fee'])) {
    verifyCsrf();
    $fee_id           = (int)$_POST['fee_id'];
    $monthly_fee      = (float)$_POST['monthly_fee'];
    $academic_year    = trim($_POST['academic_year']);
    $monthly_discount = isset($_POST['monthly_discount']) ? abs((float)$_POST['monthly_discount']) : 0;
    $discount_reason  = isset($_POST['discount_reason']) ? trim($_POST['discount_reason']) : '';

    if ($monthly_discount > $monthly_fee) {
        $error = "تخفیف د میاشتني فیس څخه زیات کیدای نشي.";
    } elseif ($fee_id <= 0 || $monthly_fee <= 0 || empty($academic_year)) {
        $error = "مهرباني وکړئ ټول اړین ساحې ډک کړئ.";
    } else {
        // Fixed: Calculate monthly amount after discount
        $monthly_after_discount = $monthly_fee - $monthly_discount;
        $fee_amount = $monthly_after_discount * 12;
        try {
            $pdo->prepare("UPDATE fees SET monthly_fee=?, academic_year=?, fee_amount=?, monthly_discount=?, discount_reason=? WHERE fee_id=?")
                ->execute([$monthly_fee, $academic_year, $fee_amount, $monthly_discount, $discount_reason, $fee_id]);
            $success = "✅ فیس ریکارډ سم شو.";
        } catch (PDOException $e) {
            $error = "تېروتنه: " . $e->getMessage();
        }
    }
}

// ========== تادیه ثبتول (FIXED: Using Afghan calendar date) ==========
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_payment'])) {
    verifyCsrf();
    $fee_id         = (int)$_POST['fee_id'];
    $amount_paid    = (float)$_POST['amount_paid'];
    $payment_date   = trim($_POST['payment_date']); // This is now in Jalali format
    $month          = trim($_POST['month'] ?? '');
    $remarks_text   = trim($_POST['remarks'] ?? '');

    if ($fee_id <= 0 || $amount_paid <= 0 || empty($payment_date) || empty($month)) {
        $error = "مهرباني وکړئ ټول اړین ساحې ډک کړئ.";
    } else {
        $remarks = "میاشت: $month" . ($remarks_text ? " - $remarks_text" : '');

        $dup_stmt = $pdo->prepare("SELECT COUNT(*) FROM fees_payment WHERE fee_id = ? AND remarks LIKE ?");
        $dup_stmt->execute([$fee_id, "میاشت: $month%"]);
        if ($dup_stmt->fetchColumn() > 0) {
            $error = "⚠️ د «{$month}» میاشتې فیس مخکې ثبت شوی دی! دوه ځله ثبتول روا نه دي.";
        } else {
            $fee_stmt = $pdo->prepare("SELECT fee_amount FROM fees WHERE fee_id = ?");
            $fee_stmt->execute([$fee_id]);
            $fee_row = $fee_stmt->fetch(PDO::FETCH_ASSOC);

            if (!$fee_row) {
                $error = "د فیس ریکارډ شتون نلري.";
            } else {
                try {
                    $pdo->beginTransaction();

                    $paid_stmt = $pdo->prepare("SELECT COALESCE(SUM(amount_paid), 0) FROM fees_payment WHERE fee_id = ?");
                    $paid_stmt->execute([$fee_id]);
                    $total_paid    = (float)$paid_stmt->fetchColumn();
                    $total_fee     = (float)$fee_row['fee_amount'];
                    $new_total_paid = $total_paid + $amount_paid;
                    $balance       = $total_fee - $new_total_paid;

                    // Store payment date in Jalali format (as string)
                    $pdo->prepare("INSERT INTO fees_payment (fee_id, amount_paid, payment_date, balance, remarks)
                                   VALUES (?, ?, ?, ?, ?)")
                        ->execute([$fee_id, $amount_paid, $payment_date, $balance, $remarks]);

                    if ($balance <= 0)            $status = 'Paid';
                    elseif ($new_total_paid > 0)  $status = 'Partial';
                    else                           $status = 'Pending';

                    $pdo->prepare("UPDATE fees SET payment_status = ? WHERE fee_id = ?")->execute([$status, $fee_id]);
                    $pdo->commit();
                    $success = "✅ د «{$month}» میاشتې تادیه ثبت شوه. پاتې بیلانس: " . number_format($balance, 2) . " AFN";
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    $error = "تېروتنه: " . $e->getMessage();
                }
            }
        }
    }
}

// ========== حذف کول ==========
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_fee'])) {
    verifyCsrf();
    $del_id = (int)$_POST['delete_fee'];
    if ($del_id > 0) {
        try {
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM fees_payment WHERE fee_id = ?")->execute([$del_id]);
            $pdo->prepare("DELETE FROM fees WHERE fee_id = ?")->execute([$del_id]);
            $pdo->commit();
            $success = "✅ ریکارډ حذف شو.";
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = "تېروتنه: " . $e->getMessage();
        }
    }
}

// ========== فلټر ==========
$filter_class = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;

// ټول زده کونکي د JSON لپاره
$all_students      = $pdo->query("SELECT s.student_id, s.roll_no, u.full_name, s.class_id
    FROM student s JOIN users u ON s.user_id = u.users_id ORDER BY s.class_id, s.roll_no")->fetchAll();
$students_by_class = [];
foreach ($all_students as $st) {
    $students_by_class[$st['class_id']][] = $st;
}

// ========== د زده کونکو او فیسونو لیست ==========
$students_data = [];
try {
    if ($filter_class > 0) {
        $stmt = $pdo->prepare("
            SELECT s.student_id, s.roll_no, s.father_name, u.full_name,
                   c.class_name, sec.section_name, c.monthly_fee AS default_fee,
                   f.fee_id, f.academic_year, f.monthly_fee, f.fee_amount,
                   f.payment_status, f.monthly_discount, f.discount_reason
            FROM student s
            JOIN users u ON s.user_id = u.users_id
            LEFT JOIN classes c ON s.class_id = c.class_id
            LEFT JOIN sections sec ON s.section_id = sec.section_id
            LEFT JOIN fees f ON f.fee_id = (
                SELECT fee_id FROM fees f2
                WHERE f2.student_id = s.student_id
                ORDER BY f2.fee_id DESC LIMIT 1
            )
            WHERE s.class_id = ?
            ORDER BY s.roll_no
        ");
        $stmt->execute([$filter_class]);
    } else {
        $stmt = $pdo->query("
            SELECT s.student_id, s.roll_no, s.father_name, u.full_name,
                   c.class_name, sec.section_name, c.monthly_fee AS default_fee,
                   f.fee_id, f.academic_year, f.monthly_fee, f.fee_amount,
                   f.payment_status, f.monthly_discount, f.discount_reason
            FROM student s
            JOIN users u ON s.user_id = u.users_id
            LEFT JOIN classes c ON s.class_id = c.class_id
            LEFT JOIN sections sec ON s.section_id = sec.section_id
            LEFT JOIN fees f ON f.fee_id = (
                SELECT fee_id FROM fees f2
                WHERE f2.student_id = s.student_id
                ORDER BY f2.fee_id DESC LIMIT 1
            )
            ORDER BY s.class_id, s.roll_no
        ");
    }
    $students_data = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "تېروتنه: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>د زده کونکو فیسونه</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Segoe UI', Tahoma, sans-serif; background: #f4f6fa; }
        .btn-back {
            display: inline-block;
            background: linear-gradient(135deg, #2f6fb2, #1e4a76);
            color: white; font-size: 16px; font-weight: bold;
            padding: 10px 30px; border-radius: 50px; text-decoration: none;
            box-shadow: 0 6px 14px rgba(0,0,0,0.2); transition: 0.3s ease;
        }
        .btn-back:hover {
            background: linear-gradient(135deg, #1e4a76, #0f2e4a);
            transform: scale(1.02); box-shadow: 0 10px 22px rgba(0,0,0,0.3); color: white;
        }
        .table-responsive { overflow-x: auto; }
        .table th, .table td { vertical-align: middle; white-space: nowrap; }
    </style>
</head>
<body>

<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <a class="navbar-brand" href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> اډمین پینل</a>
        <a href="logout.php" class="btn btn-danger btn-sm"><i class="fas fa-sign-out-alt"></i> وتل</a>
    </div>
</nav>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2><i class="fas fa-coins"></i> د زده کونکو فیسونه</h2>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?= htmlspecialchars($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- فلټر -->
    <div class="card shadow-sm p-3 mb-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label">ټولګی</label>
                <select name="class_id" class="form-select">
                    <option value="">ټول ټولګي</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= $c['class_id'] ?>"
                            <?= ($filter_class == $c['class_id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['class_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-filter"></i> فلټر</button>
                <a href="student_fees.php" class="btn btn-secondary"><i class="fas fa-times"></i> پاکول</a>
            </div>
        </form>
    </div>

    <div class="text-center mb-3">
        <a href="students.php" class="btn-back">🔙 بیرته د زده کوونکو لیست ته</a>
    </div>

    <!-- جدول -->
    <div class="card shadow-sm">
        <div class="card-header bg-primary text-white">
            <i class="fas fa-list"></i> د فیسونو لیست
            <span class="badge bg-light text-dark ms-2"><?= count($students_data) ?> زده کوونکي</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-hover mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>#</th>
                            <th>زده کوونکی</th>
                            <th>ټولګی</th>
                            <th>شعبه</th>
                            <th>میاشتنی فیس</th>
                            <th>تخفیف</th>
                            <th>ټول فیس (کلنی)</th>
                            <th>حالت</th>
                            <th>عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($students_data) > 0): ?>
                            <?php $i = 1; foreach ($students_data as $st): ?>
                            <tr>
                                <td><?= $i++ ?></td>
                                <td>
                                    <?= htmlspecialchars($st['full_name']) ?>
                                    <small class="text-muted">(<?= htmlspecialchars($st['roll_no']) ?>)</small>
                                </td>
                                <td><?= htmlspecialchars($st['class_name'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($st['section_name'] ?? '-') ?></td>
                                <td>
                                    <?php 
                                    $original_fee = (float)($st['monthly_fee'] ?? $st['default_fee'] ?? 0);
                                    $discount_amount = (float)($st['monthly_discount'] ?? 0);
                                    $after_discount = $original_fee - $discount_amount;
                                    ?>
                                    <small class="text-muted">اصلي: <?= number_format($original_fee, 2) ?></small><br>
                                    <strong class="text-success">له تخفیف وروسته: <?= number_format($after_discount, 2) ?></strong>
                                </td>
                                <td>
                                    <?= number_format($discount_amount, 2) ?>
                                    <?php if ($discount_amount > 0 && !empty($st['discount_reason'])): ?>
                                        <br><small class="text-muted"><?= htmlspecialchars($st['discount_reason']) ?></small>
                                    <?php endif; ?>
                                 </td>
                                <td>
                                    <strong><?= number_format((float)($st['fee_amount'] ?? 0), 2) ?></strong> AFN
                                    <?php if ($discount_amount > 0): ?>
                                        <br><small class="text-success">(له تخفیف وروسته)</small>
                                    <?php endif; ?>
                                 </td>
                                <td>
                                    <?php
                                    if (!$st['fee_id'])
                                        echo '<span class="badge bg-secondary">نه راجستر</span>';
                                    elseif ($st['payment_status'] == 'Paid')
                                        echo '<span class="badge bg-success"><i class="fas fa-check"></i> پورې شوی</span>';
                                    elseif ($st['payment_status'] == 'Partial')
                                        echo '<span class="badge bg-warning text-dark"><i class="fas fa-adjust"></i> برخه پورې</span>';
                                    else
                                        echo '<span class="badge bg-success"><i class="fas fa-clock"></i> راجسټر</span>';
                                    ?>
                                 </td>
                                <td>
                                    <?php if ($st['fee_id']): ?>
                                        <button class="btn btn-sm btn-warning edit-fee"
                                            title="سمول"
                                            data-id="<?= $st['fee_id'] ?>"
                                            data-monthly="<?= (float)$st['monthly_fee'] ?>"
                                            data-year="<?= htmlspecialchars($st['academic_year']) ?>"
                                            data-discount="<?= (float)$st['monthly_discount'] ?>"
                                            data-reason="<?= htmlspecialchars($st['discount_reason'] ?? '') ?>"
                                            data-name="<?= htmlspecialchars($st['full_name']) ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>

                                        <button class="btn btn-sm btn-danger delete-fee-btn" title="حذف"
                                            data-id="<?= $st['fee_id'] ?>"
                                            data-name="<?= htmlspecialchars($st['full_name']) ?>">
                                            <i class="fas fa-trash"></i>
                                        </button>

                                        <button class="btn btn-sm btn-success pay-fee" title="تادیه"
                                            data-id="<?= $st['fee_id'] ?>"
                                            data-name="<?= htmlspecialchars($st['full_name']) ?>"
                                            data-total="<?= (float)$st['fee_amount'] ?>">
                                            <i class="fas fa-money-bill"></i>
                                        </button>

                                        <button class="btn btn-sm btn-info view-history" title="تاریخچه"
                                            data-student-id="<?= $st['student_id'] ?>"
                                            data-name="<?= htmlspecialchars($st['full_name']) ?>">
                                            <i class="fas fa-history"></i>
                                        </button>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-primary add-fee"
                                            data-id="<?= $st['student_id'] ?>"
                                            data-name="<?= htmlspecialchars($st['full_name']) ?>">
                                            <i class="fas fa-plus"></i> نوی فیس
                                        </button>
                                    <?php endif; ?>
                                 </td>
                             </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                             <tr>
                                <td colspan="9" class="text-center py-4 text-muted">
                                    <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                                    هیڅ زده کوونکی نشته یا ټولګی ونه موندل شو.
                                </td>
                             </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- حذف فورم -->
<form id="deleteForm" method="POST" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
    <input type="hidden" name="delete_fee" id="delete_fee_id">
</form>

<!-- مودال: نوی فیس -->
<div class="modal fade" id="addFeeModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5><i class="fas fa-plus-circle"></i> نوی فیس ریکارډ</h5>
                <button type="button" class="btn-close ms-5 btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">ټولګی <span class="text-danger">*</span></label>
                            <select name="class_id" id="modal_class" class="form-select" required>
                                <option value="">-- ټولګی انتخاب کړئ --</option>
                                <?php foreach ($classes as $c): ?>
                                    <option value="<?= $c['class_id'] ?>" data-fee="<?= $c['monthly_fee'] ?>">
                                        <?= htmlspecialchars($c['class_name']) ?>
                                    </option>
                                <?php endforeach; ?>    
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">زده کوونکی <span class="text-danger">*</span></label>
                            <select name="student_id" id="modal_student" class="form-select" required>
                                <option value="">-- لومړی ټولګی وټاکئ --</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">شعبه <span class="text-danger">*</span></label>
                            <select name="section_id" id="modal_section" class="form-select" required>
                                <option value="">-- لومړی ټولګی وټاکئ --</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">تعلیمي کال <span class="text-danger">*</span></label>
                            <input type="text" name="academic_year" class="form-control"
                                   value="<?= $jy . '-' . ($jy + 1) ?>"
                                   placeholder="مثال: 1403-1404" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">میاشتنی فیس (AFN) <span class="text-danger">*</span></label>
                            <input type="number" name="monthly_fee" id="modal_fee"
                                   class="form-control" min="1" step="0.01" required>
                            <small class="text-muted">د ټولګي معیاري فیس پخپله ډکیږي</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">تخفیف (AFN)</label>
                            <input type="number" name="monthly_discount" class="form-control" value="0" min="0" step="0.01">
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">د تخفیف سبب</label>
                            <input type="text" name="discount_reason" class="form-control"
                                   placeholder="که تخفیف وي سبب یې ولیکئ">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">لغوه</button>
                    <button type="submit" name="add_fee" class="btn btn-primary">
                        <i class="fas fa-save"></i> ثبت
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- مودال: سمول -->
<div class="modal fade" id="editFeeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5><i class="fas fa-edit"></i> د فیس ریکارډ سمول</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="fee_id" id="edit_fee_id">
                <div class="modal-body">
                    <div class="alert alert-info py-2">
                        <strong>زده کوونکی:</strong> <span id="edit_name"></span>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">تعلیمي کال <span class="text-danger">*</span></label>
                        <input type="text" name="academic_year" id="edit_year" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">میاشتنی فیس (AFN) <span class="text-danger">*</span></label>
                        <input type="number" name="monthly_fee" id="edit_monthly" class="form-control" min="1" step="0.01" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">تخفیف (AFN)</label>
                        <input type="number" name="monthly_discount" id="edit_discount" class="form-control" min="0" step="0.01">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">د تخفیف سبب</label>
                        <input type="text" name="discount_reason" id="edit_reason" class="form-control">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">لغوه</button>
                    <button type="submit" name="edit_fee" class="btn btn-warning">
                        <i class="fas fa-sync-alt"></i> تازه کول
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- مودال: تادیه (FIXED: Afghan calendar date) -->
<div class="modal fade" id="paymentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5><i class="fas fa-money-bill-wave"></i> تادیه ثبت کړئ</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="paymentForm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="fee_id" id="pay_fee_id">
                <div class="modal-body">
                    <div class="alert alert-info py-2">
                        <strong>زده کوونکی:</strong> <span id="pay_name"></span><br>
                        <strong>ټول کلنی فیس:</strong> <span id="pay_total"></span> AFN
                    </div>
                    <div class="mb-3">
                        <label class="form-label">میاشت <span class="text-danger">*</span></label>
                        <select name="month" id="pay_month" class="form-select" required>
                            <option value="">-- میاشت انتخاب کړئ --</option>
                            <option value="حمل">حمل (1)</option>
                            <option value="ثور">ثور (2)</option>
                            <option value="جوزا">جوزا (3)</option>
                            <option value="سرطان">سرطان (4)</option>
                            <option value="اسد">اسد (5)</option>
                            <option value="سنبله">سنبله (6)</option>
                            <option value="میزان">میزان (7)</option>
                            <option value="عقرب">عقرب (8)</option>
                            <option value="قوس">قوس (9)</option>
                            <option value="جدي">جدي (10)</option>
                            <option value="دلوا">دلوا (11)</option>
                            <option value="حوت">حوت (12)</option>
                        </select>
                        <div id="month_warning" class="alert alert-warning mt-2 py-2 d-none">
                            <i class="fas fa-exclamation-triangle"></i>
                            <span id="month_warning_text"></span>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">مقدار (AFN) <span class="text-danger">*</span></label>
                        <input type="number" name="amount_paid" id="pay_amount"
                               class="form-control" min="1" step="0.01" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">نیټه (د افغانستان تقویم) <span class="text-danger">*</span></label>
                        <input type="date" name="payment_date" class="form-control"
                               value="<?= $current_jalali_date ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">یادښت</label>
                        <textarea name="remarks" class="form-control" rows="2"
                                  placeholder="اضافي یادښت (اختیاري)"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">لغوه</button>
                    <button type="submit" name="add_payment" id="submitPaymentBtn" class="btn btn-success">
                        <i class="fas fa-check-circle"></i> تادیه ثبت کړئ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- مودال: تاریخچه (د تعلیمي کال ډراپ-ډاون سره) -->
<div class="modal fade" id="historyModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5><i class="fas fa-history"></i> د تادیاتو تاریخچه: <span id="history_student_name"></span></h5>
                <button type="button" class="btn-close btn-close-white ms-5" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3 row">
                    <label class="col-sm-2 col-form-label">تعلیمي کال:</label>
                    <div class="col-sm-6">
                        <select id="history_academic_year" class="form-select">
                            <option value="">-- یو کال وټاکئ --</option>
                        </select>
                    </div>
                </div>
                <div id="history_content">
                    <div class="text-center p-4">
                        <i class="fas fa-spinner fa-spin fa-2x"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
const studentsByClass = <?php echo json_encode($students_by_class, JSON_UNESCAPED_UNICODE); ?>;
const sectionsByClass = <?php
    $sec_map = [];
    foreach ($sections as $sec) {
        $sec_map[$sec['class_id']][] = [
            'section_id'   => $sec['section_id'],
            'section_name' => $sec['section_name']
        ];
    }
    echo json_encode($sec_map, JSON_UNESCAPED_UNICODE);
?>;
let monthCheckPending = false;

document.addEventListener('DOMContentLoaded', function () {

    document.getElementById('modal_class').addEventListener('change', function () {
        const classId    = this.value;
        const studentSel = document.getElementById('modal_student');
        const sectionSel = document.getElementById('modal_section');
        const feeInput   = document.getElementById('modal_fee');

        studentSel.innerHTML = '<option value="">-- زده کوونکی انتخاب کړئ --</option>';
        if (classId && studentsByClass[classId]) {
            studentsByClass[classId].forEach(function (s) {
                const opt = document.createElement('option');
                opt.value       = s.student_id;
                opt.textContent = s.full_name + ' (رول: ' + s.roll_no + ')';
                studentSel.appendChild(opt);
            });
        }

        sectionSel.innerHTML = '<option value="">-- شعبه انتخاب کړئ --</option>';
        if (classId && sectionsByClass[classId]) {
            sectionsByClass[classId].forEach(function (sec) {
                const opt = document.createElement('option');
                opt.value       = sec.section_id;
                opt.textContent = sec.section_name;
                sectionSel.appendChild(opt);
            });
        }

        const selected = this.options[this.selectedIndex];
        feeInput.value = selected ? (selected.getAttribute('data-fee') || '') : '';
    });

    document.querySelectorAll('.add-fee').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const studentId = this.dataset.id;
            let found = false;

            Object.entries(studentsByClass).forEach(function ([classId, students]) {
                if (found) return;
                students.forEach(function (s) {
                    if (s.student_id == studentId && !found) {
                        const classSelect = document.getElementById('modal_class');
                        classSelect.value = classId;
                        classSelect.dispatchEvent(new Event('change'));
                        setTimeout(function () {
                            document.getElementById('modal_student').value = studentId;
                        }, 200);
                        found = true;
                    }
                });
            });

            new bootstrap.Modal(document.getElementById('addFeeModal')).show();
        });
    });

    document.querySelectorAll('.edit-fee').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit_fee_id').value = this.dataset.id;
            document.getElementById('edit_year').value    = this.dataset.year;
            document.getElementById('edit_monthly').value = this.dataset.monthly;
            document.getElementById('edit_discount').value = this.dataset.discount || 0;
            document.getElementById('edit_reason').value  = this.dataset.reason || '';
            document.getElementById('edit_name').textContent = this.dataset.name;
            new bootstrap.Modal(document.getElementById('editFeeModal')).show();
        });
    });

    document.querySelectorAll('.delete-fee-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const name = this.dataset.name;
            if (confirm('⚠️ ایا غواړئ د «' + name + '» فیس ریکارډ او ټولې تادیې حذف کړئ؟\nدا کار بیرته نه شي اخیستل کیدای!')) {
                document.getElementById('delete_fee_id').value = this.dataset.id;
                document.getElementById('deleteForm').submit();
            }
        });
    });

    document.querySelectorAll('.pay-fee').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('pay_fee_id').value = this.dataset.id;
            document.getElementById('pay_name').textContent = this.dataset.name;
            document.getElementById('pay_total').textContent = parseFloat(this.dataset.total).toLocaleString();
            document.getElementById('pay_month').value = '';
            document.getElementById('pay_month').classList.remove('is-invalid', 'is-valid');
            document.getElementById('month_warning').classList.add('d-none');
            document.getElementById('pay_amount').disabled = false;
            document.getElementById('submitPaymentBtn').disabled = false;
            new bootstrap.Modal(document.getElementById('paymentModal')).show();
        });
    });

    document.getElementById('pay_month').addEventListener('change', function () {
        const month = this.value;
        const feeId = document.getElementById('pay_fee_id').value;
        const warning = document.getElementById('month_warning');
        const warningText = document.getElementById('month_warning_text');
        const amountInput = document.getElementById('pay_amount');
        const submitBtn   = document.getElementById('submitPaymentBtn');

        if (!month || !feeId) return;

        if (monthCheckPending) return;
        monthCheckPending = true;

        fetch('check_month_payment.php?fee_id=' + encodeURIComponent(feeId) + '&month=' + encodeURIComponent(month))
            .then(function (r) {
                if (!r.ok) throw new Error('server error');
                return r.json();
            })
            .then(function (data) {
                if (data.exists) {
                    warning.classList.remove('d-none');
                    warningText.textContent = '⚠️ د «' + month + '» میاشتې فیس مخکې ثبت شوی دی!';
                    document.getElementById('pay_month').classList.add('is-invalid');
                    amountInput.disabled = true;
                    submitBtn.disabled   = true;
                } else {
                    warning.classList.add('d-none');
                    document.getElementById('pay_month').classList.remove('is-invalid');
                    document.getElementById('pay_month').classList.add('is-valid');
                    amountInput.disabled = false;
                    submitBtn.disabled   = false;
                }
            })
            .catch(function () {
                warning.classList.add('d-none');
                amountInput.disabled = false;
                submitBtn.disabled   = false;
            })
            .finally(function () { monthCheckPending = false; });
    });

    document.querySelectorAll('.view-history').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const studentId = this.dataset.studentId;
            const studentName = this.dataset.name;
            document.getElementById('history_student_name').textContent = studentName;

            const yearSelect = document.getElementById('history_academic_year');
            yearSelect.innerHTML = '<option value="">-- یو کال وټاکئ --</option>';
            document.getElementById('history_content').innerHTML =
                '<div class="text-center p-4"><i class="fas fa-spinner fa-spin fa-2x"></i><br>بارول...</div>';

            fetch('get_student_fees_years.php?student_id=' + encodeURIComponent(studentId))
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    if (data.error) {
                        document.getElementById('history_content').innerHTML =
                            '<div class="alert alert-danger">' + data.error + '</div>';
                        return;
                    }
                    if (data.length === 0) {
                        document.getElementById('history_content').innerHTML =
                            '<div class="alert alert-warning">د دې زده کوونکي لپاره هیڅ فیس ریکارډ نشته.</div>';
                        return;
                    }
                    data.forEach(function (item) {
                        const option = document.createElement('option');
                        option.value = item.fee_id;
                        option.textContent = item.academic_year;
                        yearSelect.appendChild(option);
                    });
                    if (data.length > 0) {
                        yearSelect.value = data[0].fee_id;
                        loadPaymentsForFeeId(data[0].fee_id);
                    }
                })
                .catch(function (err) {
                    console.error(err);
                    document.getElementById('history_content').innerHTML =
                        '<div class="alert alert-danger">تېروتنه: د معلوماتو راوړلو کې ستونزه.</div>';
                });

            yearSelect.onchange = function () {
                const feeId = this.value;
                if (feeId) {
                    loadPaymentsForFeeId(feeId);
                } else {
                    document.getElementById('history_content').innerHTML = '';
                }
            };

            function loadPaymentsForFeeId(feeId) {
                document.getElementById('history_content').innerHTML =
                    '<div class="text-center p-4"><i class="fas fa-spinner fa-spin fa-2x"></i><br>بارول...</div>';
                fetch('get_payments.php?fee_id=' + encodeURIComponent(feeId))
                    .then(function (r) { return r.text(); })
                    .then(function (html) {
                        document.getElementById('history_content').innerHTML = html;
                    })
                    .catch(function () {
                        document.getElementById('history_content').innerHTML =
                            '<div class="alert alert-danger">⚠️ تاریخچه ترلاسه نشوه. مهربانه صفحه تازه کړئ.</div>';
                    });
            }

            new bootstrap.Modal(document.getElementById('historyModal')).show();
        });
    });

});
</script>
</body>
</html>