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

function jalali_to_gregorian_date($jalali_date) {
    if (empty($jalali_date)) return '';
    list($jy, $jm, $jd) = explode('-', $jalali_date);
    list($gy, $gm, $gd) = jalali_to_gregorian((int)$jy, (int)$jm, (int)$jd);
    return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
}

function gregorian_to_jalali_date($gregorian_date) {
    if (empty($gregorian_date)) return '';
    list($gy, $gm, $gd) = explode('-', $gregorian_date);
    list($jy, $jm, $jd) = gregorian_to_jalali((int)$gy, (int)$gm, (int)$gd);
    return sprintf('%04d-%02d-%02d', $jy, $jm, $jd);
}

// Get current Afghan date
list($jy, $jm, $jd) = gregorian_to_jalali(date('Y'), date('m'), date('d'));
$current_jalali_date = sprintf('%04d-%02d-%02d', $jy, $jm, $jd);

// Afghan months names
$months_names = [
    1 => "وری",
    2 => "غویی",
    3 => "غبرګولی",
    4 => "چنګاښ",
    5 => "زمری",
    6 => "وږی",
    7 => "تله",
    8 => "لړم",
    9 => "لیندۍ",
    10 => "مرغومی",
    11 => "سلواغه",
    12 => "کب"
];

// د فلټر پیرامیټرې (now in Jalali format)
$start_date_jalali = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$end_date_jalali = isset($_GET['end_date']) ? $_GET['end_date'] : '';
$type = isset($_GET['type']) ? $_GET['type'] : ''; // income, expense, fee, salary

// Convert Jalali dates to Gregorian for database queries
$start_date = !empty($start_date_jalali) ? jalali_to_gregorian_date($start_date_jalali) : '';
$end_date = !empty($end_date_jalali) ? jalali_to_gregorian_date($end_date_jalali) : '';

// د عوایدو آرشيف (لاسي عواید)
$query_income = "SELECT income_id as id, title, amount, income_date as date, source, description, 'manual_income' as record_type, 'لاسي عواید' as type_name FROM income_archive WHERE 1=1";
$params_income = [];
if ($start_date) {
    $query_income .= " AND DATE(income_date) >= ?";
    $params_income[] = $start_date;
}
if ($end_date) {
    $query_income .= " AND DATE(income_date) <= ?";
    $params_income[] = $end_date;
}

// د فیس تادیاتو آرشيف
$query_fees = "SELECT payment_id as id, CONCAT('د فیس تادیه - ', u.full_name) as title, amount_paid as amount, payment_date as date, 
                CONCAT('ټولګی: ', c.class_name, ' | شبګه: ', sec.section_name) as source,
                CONCAT('رول نمبر: ', s.roll_no) as description,
                'fee' as record_type, 'د فیس تادیه' as type_name
                FROM fees_payment_archive fp
                JOIN fees f ON fp.fee_id = f.fee_id
                JOIN student s ON f.student_id = s.student_id
                JOIN users u ON s.user_id = u.users_id
                JOIN classes c ON s.class_id = c.class_id
                JOIN sections sec ON s.section_id = sec.section_id
                WHERE 1=1";
$params_fees = [];
if ($start_date) {
    $query_fees .= " AND DATE(payment_date) >= ?";
    $params_fees[] = $start_date;
}
if ($end_date) {
    $query_fees .= " AND DATE(payment_date) <= ?";
    $params_fees[] = $end_date;
}

// د لګښتونو آرشيف (لاسي لګښتونه)
$query_expense = "SELECT expense_id as id, description as title, amount, expense_date as date, '' as source, '' as description_text, 'manual_expense' as record_type, 'لاسي لګښت' as type_name FROM expenses_archive WHERE 1=1";
$params_expense = [];
if ($start_date) {
    $query_expense .= " AND DATE(expense_date) >= ?";
    $params_expense[] = $start_date;
}
if ($end_date) {
    $query_expense .= " AND DATE(expense_date) <= ?";
    $params_expense[] = $end_date;
}

// د معاشونو آرشيف (تادیه شوي استاد معاشونه)
$query_salary = "SELECT ask_id as id, CONCAT('معاش - ', st.firstname, ' ', st.lastname) as title, ask_amount as amount, ask_date as date, 
                '' as source, '' as description_text, 'salary' as record_type, 'د استاد معاش' as type_name
                FROM salary_asking_archive sa
                JOIN staff st ON sa.staff_id = st.staff_id
                WHERE sa.status = 'Paid'";
$params_salary = [];
if ($start_date) {
    $query_salary .= " AND DATE(ask_date) >= ?";
    $params_salary[] = $start_date;
}
if ($end_date) {
    $query_salary .= " AND DATE(ask_date) <= ?";
    $params_salary[] = $end_date;
}

// د ډول له مخې فلټر
$all_records = [];
if ($type == '' || $type == 'manual_income') {
    $stmt = $pdo->prepare($query_income);
    $stmt->execute($params_income);
    $records = $stmt->fetchAll();
    foreach ($records as &$r) {
        $r['date'] = gregorian_to_jalali_date($r['date']);
    }
    $all_records = array_merge($all_records, $records);
}
if ($type == '' || $type == 'fee') {
    $stmt = $pdo->prepare($query_fees);
    $stmt->execute($params_fees);
    $records = $stmt->fetchAll();
    foreach ($records as &$r) {
        $r['date'] = gregorian_to_jalali_date($r['date']);
    }
    $all_records = array_merge($all_records, $records);
}
if ($type == '' || $type == 'manual_expense') {
    $stmt = $pdo->prepare($query_expense);
    $stmt->execute($params_expense);
    $records = $stmt->fetchAll();
    foreach ($records as &$r) {
        $r['date'] = gregorian_to_jalali_date($r['date']);
    }
    $all_records = array_merge($all_records, $records);
}
if ($type == '' || $type == 'salary') {
    $stmt = $pdo->prepare($query_salary);
    $stmt->execute($params_salary);
    $records = $stmt->fetchAll();
    foreach ($records as &$r) {
        $r['date'] = gregorian_to_jalali_date($r['date']);
    }
    $all_records = array_merge($all_records, $records);
}

// د نیټې له مخې ترتیب
usort($all_records, function($a, $b) {
    return strcmp($b['date'], $a['date']);
});

// ټولټال محاسبه
$total_amount = array_sum(array_column($all_records, 'amount'));

// Function to generate Jalali month options for select
function getJalaliMonthOptions($selected = '') {
    global $months_names;
    $options = '';
    for ($i = 1; $i <= 12; $i++) {
        $selected_attr = ($selected == $i) ? 'selected' : '';
        $options .= "<option value='$i' $selected_attr>" . $months_names[$i] . "</option>";
    }
    return $options;
}
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مالي راپورونه | اډمین</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body{background:#f4f6f9;font-family:'Poppins',sans-serif;}
        .card{border-radius:20px;box-shadow:0 8px 20px rgba(0,0,0,0.1);}
        .btn-primary{background:#1e3c72;border:none;}
        .btn-primary:hover{background:#2a5298;}
        .table th{background:#1e3c72;color:white;}
        .badge-income{background:#28a745;}
        .badge-fee{background:#17a2b8;}
        .badge-expense{background:#dc3545;}
        .badge-salary{background:#ffc107;color:#212529;}
        .date-label{font-weight:bold;color:#1e3c72;}
        .date-select-group {
            display: flex;
            gap: 5px;
            align-items: center;
        }
        .date-select-group select {
            flex: 1;
        }
        .date-separator {
            padding: 0 5px;
            font-weight: bold;
            color: #1e3c72;
        }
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
    <h2><i class="fas fa-history"></i> مالي راپورونه (آرشيف)</h2>
    <a href="finance.php" class="btn btn-secondary mb-3">بیرته مالي مدیریت ته</a>

    <!-- د فلټر فورم with Afghan Calendar Date Inputs -->
    <div class="card p-3 mb-4">
        <form method="GET" class="row g-3">
            <!-- Start Date - Afghan Calendar -->
            <div class="col-md-3">
                <label class="form-label date-label">
                    <i class="fas fa-calendar-start"></i> له نیټې (د افغانستان تقویم)
                </label>
                <?php
                // Parse start date if exists
                $start_year = '';
                $start_month = '';
                $start_day = '';
                if (!empty($start_date_jalali)) {
                    list($start_year, $start_month, $start_day) = explode('-', $start_date_jalali);
                }
                ?>
                <div class="date-select-group">
                    <select name="start_year" class="form-select" style="flex:2;">
                        <option value="">کال</option>
                        <?php for($y = 1390; $y <= 1410; $y++): ?>
                            <option value="<?= $y ?>" <?= ($start_year == $y) ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                    <span class="date-separator">/</span>
                    <select name="start_month" class="form-select" style="flex:1.5;">
                        <option value="">میاشت</option>
                        <?php for($m = 1; $m <= 12; $m++): ?>
                            <option value="<?= sprintf('%02d', $m) ?>" <?= ($start_month == sprintf('%02d', $m)) ? 'selected' : '' ?>>
                                <?= $months_names[$m] ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                    <span class="date-separator">/</span>
                    <select name="start_day" class="form-select" style="flex:1;">
                        <option value="">ورځ</option>
                        <?php for($d = 1; $d <= 31; $d++): ?>
                            <option value="<?= sprintf('%02d', $d) ?>" <?= ($start_day == sprintf('%02d', $d)) ? 'selected' : '' ?>><?= $d ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <input type="hidden" name="start_date" value="<?= htmlspecialchars($start_date_jalali) ?>">
            </div>

            <!-- End Date - Afghan Calendar -->
            <div class="col-md-3">
                <label class="form-label date-label">
                    <i class="fas fa-calendar-end"></i> تر نیټې (د افغانستان تقویم)
                </label>
                <?php
                // Parse end date if exists
                $end_year = '';
                $end_month = '';
                $end_day = '';
                if (!empty($end_date_jalali)) {
                    list($end_year, $end_month, $end_day) = explode('-', $end_date_jalali);
                }
                ?>
                <div class="date-select-group">
                    <select name="end_year" class="form-select" style="flex:2;">
                        <option value="">کال</option>
                        <?php for($y = 1390; $y <= 1410; $y++): ?>
                            <option value="<?= $y ?>" <?= ($end_year == $y) ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                    <span class="date-separator">/</span>
                    <select name="end_month" class="form-select" style="flex:1.5;">
                        <option value="">میاشت</option>
                        <?php for($m = 1; $m <= 12; $m++): ?>
                            <option value="<?= sprintf('%02d', $m) ?>" <?= ($end_month == sprintf('%02d', $m)) ? 'selected' : '' ?>>
                                <?= $months_names[$m] ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                    <span class="date-separator">/</span>
                    <select name="end_day" class="form-select" style="flex:1;">
                        <option value="">ورځ</option>
                        <?php for($d = 1; $d <= 31; $d++): ?>
                            <option value="<?= sprintf('%02d', $d) ?>" <?= ($end_day == sprintf('%02d', $d)) ? 'selected' : '' ?>><?= $d ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <input type="hidden" name="end_date" value="<?= htmlspecialchars($end_date_jalali) ?>">
            </div>

            <div class="col-md-3">
                <label class="form-label date-label">
                    <i class="fas fa-tag"></i> ډول
                </label>
                <select name="type" class="form-control">
                    <option value="">ټول</option>
                    <option value="manual_income" <?=($type=='manual_income')?'selected':''?>>لاسي عواید</option>
                    <option value="fee" <?=($type=='fee')?'selected':''?>>د فیس تادیات</option>
                    <option value="manual_expense" <?=($type=='manual_expense')?'selected':''?>>لاسي لګښتونه</option>
                    <option value="salary" <?=($type=='salary')?'selected':''?>>د استاد معاشونه</option>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-search"></i> فلټر
                </button>
                <a href="finance_reports.php" class="btn btn-secondary ms-2">
                    <i class="fas fa-times"></i> پاکول
                </a>
            </div>
        </form>
        
        <!-- Current date display -->
        <div class="row mt-3">
            <div class="col-12">
                <small class="text-muted">
                    <i class="fas fa-calendar-alt"></i> 
                    اوسنۍ افغانستان نیټه: 
                    <strong><?= $jd . ' ' . $months_names[$jm] . ' ' . $jy ?></strong>
                    (<?= $current_jalali_date ?>)
                </small>
            </div>
        </div>
    </div>

    <!-- د ټولټال کارډ -->
    <div class="card mb-4 bg-light">
        <div class="card-body text-center">
            <h4>ټولټال (د فلټر له مخې): <strong><?=number_format($total_amount)?> AFN</strong></h4>
            <?php if ($start_date_jalali && $end_date_jalali): ?>
                <small class="text-muted">
                    له <?= $start_date_jalali ?> څخه تر <?= $end_date_jalali ?> پورې
                </small>
            <?php endif; ?>
        </div>
    </div>

    <!-- د ریکارډونو جدول -->
    <div class="card">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <span><i class="fas fa-list"></i> د آرشيف ریکارډونه</span>
            <span class="badge bg-light text-dark">
                <i class="fas fa-file"></i> <?= count($all_records) ?> ریکارډونه
            </span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>سرلیک / شرح</th>
                            <th>مقدار (AFN)</th>
                            <th>نیټه (د افغانستان تقویم)</th>
                            <th>سرچینه / تفصیل</th>
                            <th>ډول</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(count($all_records) > 0): ?>
                            <?php $counter = 1; ?>
                            <?php foreach($all_records as $r): ?>
                            <tr>
                                <td><?=$counter++?></td>
                                <td><?=htmlspecialchars($r['title'])?></td>
                                <td><?=number_format($r['amount'])?></td>
                                <td dir="ltr" style="text-align: center;">
                                    <span class="badge bg-light text-dark border">
                                        <?=htmlspecialchars($r['date'])?>
                                    </span>
                                </td>
                                <td>
                                    <?php if(isset($r['source']) && $r['source']): ?>
                                        <?=htmlspecialchars($r['source'])?>
                                    <?php elseif(isset($r['description']) && $r['description']): ?>
                                        <?=htmlspecialchars($r['description'])?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge 
                                        <?php 
                                        if($r['record_type'] == 'manual_income') echo 'badge-income';
                                        elseif($r['record_type'] == 'fee') echo 'badge-fee';
                                        elseif($r['record_type'] == 'manual_expense') echo 'badge-expense';
                                        else echo 'badge-salary';
                                        ?>">
                                        <?=$r['type_name']?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center py-4">
                                    <i class="fas fa-inbox fa-2x d-block text-muted mb-2"></i>
                                    هیڅ آرشيف ریکارډ ونه موندل شو.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Footer -->
    <div class="mt-3 text-center">
        <small class="text-muted">
            <i class="fas fa-info-circle"></i> 
            ټول ریکارډونه د افغانستان (جلالي) تقویم له مخې ښودل شوي
        </small>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// When any of the date selects change, update the hidden input
document.addEventListener('DOMContentLoaded', function() {
    // Update start date hidden input
    const startYear = document.querySelector('select[name="start_year"]');
    const startMonth = document.querySelector('select[name="start_month"]');
    const startDay = document.querySelector('select[name="start_day"]');
    const startHidden = document.querySelector('input[name="start_date"]');
    
    function updateStartDate() {
        const year = startYear.value;
        const month = startMonth.value;
        const day = startDay.value;
        if (year && month && day) {
            startHidden.value = year + '-' + month + '-' + day;
        } else {
            startHidden.value = '';
        }
    }
    
    startYear.addEventListener('change', updateStartDate);
    startMonth.addEventListener('change', updateStartDate);
    startDay.addEventListener('change', updateStartDate);
    
    // Update end date hidden input
    const endYear = document.querySelector('select[name="end_year"]');
    const endMonth = document.querySelector('select[name="end_month"]');
    const endDay = document.querySelector('select[name="end_day"]');
    const endHidden = document.querySelector('input[name="end_date"]');
    
    function updateEndDate() {
        const year = endYear.value;
        const month = endMonth.value;
        const day = endDay.value;
        if (year && month && day) {
            endHidden.value = year + '-' + month + '-' + day;
        } else {
            endHidden.value = '';
        }
    }
    
    endYear.addEventListener('change', updateEndDate);
    endMonth.addEventListener('change', updateEndDate);
    endDay.addEventListener('change', updateEndDate);
});
</script>
</body>
</html>