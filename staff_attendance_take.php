
<?php
session_start();
require_once 'database.php';
requireRole(1);

function gregorian_to_jalali($gy, $gm, $gd) {
    $g_d_m = array(0,31,59,90,120,151,181,212,243,273,304,334);
    if($gy > 1600){ $jy = 979; $gy -= 1600; } else { $jy = 0; $gy -= 621; }
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = (365 * $gy) + (int)(($gy2+3)/4) - (int)(($gy2+99)/100) + (int)(($gy2+399)/400) - 80 + $gd + $g_d_m[$gm-1];
    $jy += 33 * (int)($days/12053); $days %= 12053;
    $jy += 4 * (int)($days/1461);   $days %= 1461;
    if($days > 365){ $jy += (int)(($days-1)/365); $days = ($days-1)%365; }
    if($days < 186){ $jm = 1+(int)($days/31); $jd = 1+($days%31); }
    else { $jm = 7+(int)(($days-186)/30); $jd = 1+(($days-186)%30); }
    return array($jy, $jm, $jd);
}

// ===== د نیټې مدیریت =====
date_default_timezone_set('Asia/Kabul');

// د جلالي نېټه د ډیټابیس لپاره (لکه څنګه چې د view فایل کې ده)
list($jy, $jm, $jd) = gregorian_to_jalali(date('Y'), date('m'), date('d'));
$jalali_date = sprintf('%04d-%02d-%02d', $jy, $jm, $jd);

// د ښودلو لپاره جلالي نېټه په فارمټ شوې بڼه
$months = [
    1=>'وری', 2=>'غویی', 3=>'غبرګولی', 4=>'چنګاښ',
    5=>'زمری', 6=>'وږی', 7=>'تله', 8=>'لړم',
    9=>'لیندۍ', 10=>'مرغومی', 11=>'سلواغه', 12=>'کب'
];
$todayFormatted = $jd . ' ' . $months[$jm] . ' ' . $jy;

$message = '';
$error = '';

$staffList = $pdo->query("SELECT staff_id, firstname, lastname FROM staff ORDER BY firstname")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['attendance'])) {
    $attendance_data = $_POST['attendance'];
    $remarks_data    = $_POST['remarks'] ?? [];
    try {
        $pdo->beginTransaction();
        // اوس جلالي نېټه کاروو
        $delete = $pdo->prepare("DELETE FROM attendance_staff WHERE attendance_date = ?");
        $delete->execute([$jalali_date]);

        $stmt = $pdo->prepare("INSERT INTO attendance_staff (staff_id, attendance_date, status, remarks) VALUES (?, ?, ?, ?)");
        foreach ($attendance_data as $staff_id => $status) {
            if (!empty($status)) {
                $remark = isset($remarks_data[$staff_id]) ? trim($remarks_data[$staff_id]) : '';
                $stmt->execute([$staff_id, $jalali_date, $status, $remark]); // جلالي
            }
        }
        $pdo->commit();
        $message = "د نن ورځې د کارکوونکو حاضري په بریالیتوب سره ثبت شوه.";
    } catch (PDOException $e) {
        $pdo->rollBack();
        $error = "تېروتنه: " . $e->getMessage();
    }
}

// د موجوده حاضري راوړل د جلالي نېټې سره
$existing_attendance = [];
$existing_remarks    = [];
$stmt = $pdo->prepare("SELECT staff_id, status, remarks FROM attendance_staff WHERE attendance_date = ?");
$stmt->execute([$jalali_date]);
while ($row = $stmt->fetch()) {
    $existing_attendance[$row['staff_id']] = $row['status'];
    $existing_remarks[$row['staff_id']]    = $row['remarks'];
}

$totalStaff   = count($staffList);
$presentCount = count(array_filter($existing_attendance, fn($s) => $s === 'Present'));
$absentCount  = count(array_filter($existing_attendance, fn($s) => $s === 'Absent'));
$leaveCount   = count(array_filter($existing_attendance, fn($s) => $s === 'Leave'));
$lateCount    = count(array_filter($existing_attendance, fn($s) => $s === 'Late'));
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>د کارکوونکو حاضري ثبتول</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #1a2e5a; --primary-light: #2550a8; --accent: #f0a500;
            --success: #1db87e; --danger: #e05260; --warning: #f59e0b;
            --info: #3b9ede; --bg: #eef1f7; --card-bg: #ffffff;
            --text: #1e2d45; --muted: #7a869a; --border: #dde3ed;
            --radius: 14px; --shadow: 0 4px 24px rgba(26,46,90,0.10);
        }
        * { box-sizing: border-box; }
        body { background:var(--bg); font-family:'Poppins','Segoe UI',sans-serif; color:var(--text); min-height:100vh; }
        .topnav { background:var(--primary); padding:0 28px; height:62px; display:flex; align-items:center; justify-content:space-between; box-shadow:0 2px 12px rgba(26,46,90,0.18); position:sticky; top:0; z-index:100; }
        .topnav .brand { font-size:1.1rem; font-weight:600; color:#fff; text-decoration:none; display:flex; align-items:center; gap:10px; }
        .topnav .brand i { color:var(--accent); font-size:1.3rem; }
        .topnav .nav-right { display:flex; align-items:center; gap:14px; }
        .user-pill { background:rgba(255,255,255,0.12); border-radius:40px; padding:5px 14px; color:#fff; font-size:.82rem; display:flex; align-items:center; gap:7px; }
        .btn-logout { background:var(--danger); color:#fff; border:none; border-radius:8px; padding:6px 16px; font-size:.82rem; cursor:pointer; text-decoration:none; transition:background .2s; }
        .btn-logout:hover { background:#c0392b; color:#fff; }
        .page-header { background:linear-gradient(135deg,var(--primary) 0%,var(--primary-light) 100%); padding:36px 36px 28px; color:#fff; position:relative; overflow:hidden; }
        .page-header::after { content:'\f0c0'; font-family:'Font Awesome 6 Free'; font-weight:900; position:absolute; right:-10px; top:-10px; font-size:9rem; opacity:.05; }
        .page-header h1 { font-size:1.6rem; font-weight:700; margin:0 0 4px; }
        .date-badge { display:inline-flex; align-items:center; gap:7px; background:rgba(255,255,255,0.15); border-radius:20px; padding:5px 14px; font-size:.82rem; }
        .stats-row { display:flex; gap:16px; padding:20px 28px 0; flex-wrap:wrap; }
        .stat-card { background:var(--card-bg); border-radius:var(--radius); padding:16px 22px; flex:1; min-width:130px; box-shadow:var(--shadow); display:flex; align-items:center; gap:14px; border-bottom:4px solid transparent; }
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
        .stat-num  { font-size:1.5rem; font-weight:700; line-height:1; }
        .stat-label{ font-size:.72rem; color:var(--muted); margin-top:2px; }
        .content-wrap { padding:24px 28px 40px; }
        .alert-custom { border-radius:var(--radius); border:none; padding:14px 20px; display:flex; align-items:center; gap:12px; margin-bottom:20px; font-size:.9rem; }
        .alert-success-custom { background:#e0f7ef; color:#0d6b4f; }
        .alert-danger-custom  { background:#fde8ea; color:#a01c2b; }
        .table-card { background:var(--card-bg); border-radius:var(--radius); box-shadow:var(--shadow); overflow:hidden; }
        .table-card-header { background:var(--primary); color:#fff; padding:16px 24px; font-size:.95rem; font-weight:600; display:flex; align-items:center; gap:10px; }
        .table-card-header .search-wrap { margin-right:auto; position:relative; }
        .table-card-header input[type="text"] { background:rgba(255,255,255,0.15); border:1px solid rgba(255,255,255,0.25); border-radius:8px; color:#fff; padding:6px 14px 6px 36px; font-size:.82rem; outline:none; width:200px; transition:background .2s; }
        .table-card-header input[type="text"]::placeholder { color:rgba(255,255,255,0.6); }
        .search-icon { position:absolute; right:10px; top:50%; transform:translateY(-50%); color:rgba(255,255,255,0.7); font-size:.85rem; }
        .mark-all-row { display:flex; gap:10px; padding:14px 24px; background:#f8fafd; border-bottom:1px solid var(--border); flex-wrap:wrap; align-items:center; }
        .mark-all-row span { font-size:.82rem; color:var(--muted); margin-left:6px; }
        .btn-mark { border:none; border-radius:8px; padding:6px 16px; font-size:.8rem; font-weight:500; cursor:pointer; transition:transform .1s, opacity .2s; }
        .btn-mark:active { transform:scale(.96); }
        .btn-mark.present { background:#e0f7ef; color:#0d6b4f; }
        .btn-mark.absent  { background:#fde8ea; color:#a01c2b; }
        .btn-mark.leave   { background:#e2f2fd; color:#1a6fa8; }
        .btn-mark.late    { background:#fef3e2; color:#8a5d00; }
        .att-table { width:100%; border-collapse:collapse; }
        .att-table thead th { background:#f2f5fb; color:var(--muted); font-size:.78rem; font-weight:600; text-transform:uppercase; letter-spacing:.06em; padding:12px 20px; border-bottom:1px solid var(--border); text-align:right; }
        .att-table tbody tr { border-bottom:1px solid var(--border); transition:background .15s; }
        .att-table tbody tr:last-child { border-bottom:none; }
        .att-table tbody tr:hover { background:#f8fafd; }
        .att-table td { padding:13px 20px; vertical-align:middle; }
        .row-num { width:34px; height:34px; border-radius:50%; background:#eef1f7; color:var(--muted); font-size:.78rem; font-weight:600; display:inline-flex; align-items:center; justify-content:center; }
        .staff-name { display:flex; align-items:center; gap:12px; }
        .avatar { width:38px; height:38px; border-radius:50%; background:linear-gradient(135deg,var(--primary),var(--primary-light)); color:#fff; font-size:.85rem; font-weight:600; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
        .staff-fullname { font-size:.9rem; font-weight:500; }
        .status-checkbox-group { display:flex; gap:12px; flex-wrap:wrap; align-items:center; }
        .status-checkbox-group .form-check { margin:0; padding-right:0; }
        .status-checkbox-group .form-check-input { width:18px; height:18px; margin-left:6px; cursor:pointer; border-radius:4px; border:2px solid var(--border); transition:all 0.2s; margin-right:0; }
        .status-checkbox-group .form-check-input:checked[value="Present"] { border-color:var(--success); background-color:var(--success); }
        .status-checkbox-group .form-check-input:checked[value="Absent"]  { border-color:var(--danger);  background-color:var(--danger);  }
        .status-checkbox-group .form-check-input:checked[value="Late"]    { border-color:var(--warning); background-color:var(--warning); }
        .status-checkbox-group .form-check-input:checked[value="Leave"]   { border-color:var(--info);    background-color:var(--info);    }
        .status-checkbox-group .form-check-label { font-size:.82rem; font-weight:500; cursor:pointer; padding-right:5px; user-select:none; }
        .status-dot { display:inline-block; width:8px; height:8px; border-radius:50%; margin-left:5px; }
        .present-dot { background:var(--success); }
        .absent-dot  { background:var(--danger); }
        .late-dot    { background:var(--warning); }
        .leave-dot   { background:var(--info); }
        tr.row-present { background:#f0fdf8 !important; }
        tr.row-absent  { background:#fff4f5 !important; }
        tr.row-late    { background:#fffbf0 !important; }
        tr.row-leave   { background:#f0f8ff !important; }
        .remark-inp { border:1.5px solid var(--border); border-radius:9px; padding:8px 12px; font-size:.83rem; color:var(--text); background:#fff; width:100%; outline:none; transition:border-color .2s, box-shadow .2s; min-width:120px; }
        .remark-inp:focus { border-color:var(--primary-light); box-shadow:0 0 0 3px rgba(37,80,168,.12); }
        .att-row.hidden { display:none; }
        .form-footer { display:flex; justify-content:center; gap:16px; padding:24px; border-top:1px solid var(--border); flex-wrap:wrap; }
        .btn-save { background:linear-gradient(135deg,var(--primary) 0%,var(--primary-light) 100%); color:#fff; border:none; border-radius:10px; padding:12px 36px; font-size:.95rem; font-weight:600; cursor:pointer; display:flex; align-items:center; gap:9px; box-shadow:0 4px 16px rgba(37,80,168,.3); transition:transform .15s, box-shadow .15s; }
        .btn-save:hover { transform:translateY(-2px); box-shadow:0 6px 20px rgba(37,80,168,.38); }
        .btn-view { background:#fff; color:var(--primary); border:1.5px solid var(--primary); border-radius:10px; padding:12px 28px; font-size:.95rem; font-weight:500; text-decoration:none; display:flex; align-items:center; gap:9px; transition:background .2s, color .2s; }
        .btn-view:hover { background:var(--primary); color:#fff; }
        .prog-bar-wrap { padding:0 28px 20px; }
        .prog-label { display:flex; justify-content:space-between; font-size:.78rem; color:var(--muted); margin-bottom:6px; }
        .prog-bar-bg { height:8px; background:var(--border); border-radius:20px; overflow:hidden; }
        .prog-bar-fill { height:100%; border-radius:20px; background:linear-gradient(90deg,var(--success),#48d9a4); transition:width .5s; }
        @media(max-width:768px){ .topnav{padding:0 16px;} .page-header{padding:24px 20px 20px;} .stats-row{padding:16px 16px 0;gap:10px;} .stat-card{padding:12px 14px;} .content-wrap{padding:16px 14px 30px;} }
    </style>
</head>
<body>

<nav class="topnav">
    <a class="brand" href="admin_dashboard.php"><i class="fas fa-graduation-cap"></i><span>اډمین پینل</span></a>
    <a href="staff.php" class="btn btn-secondary"><i class="fas fa-arrow-right"></i> بیرته کارکوونکو ته</a>
    <div class="nav-right">
        <div class="user-pill"><i class="fas fa-user-circle"></i><?php echo htmlspecialchars($_SESSION['username']); ?></div>
        <a href="logout.php" class="btn-logout"><i class="fas fa-sign-out-alt"></i> وتل</a>
    </div>
</nav>

<div class="page-header">
    <h1><i class="fas fa-clipboard-check" style="color:var(--accent);margin-left:10px;"></i> د کارکوونکو حاضري ثبتول</h1>
    <div class="date-badge mt-2"><i class="fas fa-calendar-day"></i><?php echo $todayFormatted; ?></div>
</div>

<div class="stats-row">
    <div class="stat-card s-total">
        <div class="stat-icon"><i class="fas fa-users"></i></div>
        <div><div class="stat-num"><?php echo $totalStaff; ?></div><div class="stat-label">ټول کارکوونکي</div></div>
    </div>
    <div class="stat-card s-present">
        <div class="stat-icon"><i class="fas fa-user-check"></i></div>
        <div><div class="stat-num" id="cnt-present"><?php echo $presentCount; ?></div><div class="stat-label">حاضر</div></div>
    </div>
    <div class="stat-card s-absent">
        <div class="stat-icon"><i class="fas fa-user-times"></i></div>
        <div><div class="stat-num" id="cnt-absent"><?php echo $absentCount; ?></div><div class="stat-label">غائب</div></div>
    </div>
    <div class="stat-card s-leave">
        <div class="stat-icon"><i class="fas fa-umbrella-beach"></i></div>
        <div><div class="stat-num" id="cnt-leave"><?php echo $leaveCount; ?></div><div class="stat-label">رخصت</div></div>
    </div>
    <div class="stat-card s-late">
        <div class="stat-icon"><i class="fas fa-user-clock"></i></div>
        <div><div class="stat-num" id="cnt-late"><?php echo $lateCount; ?></div><div class="stat-label">ناروغه</div></div>
    </div>
</div>

<?php if($totalStaff > 0): ?>
<div class="prog-bar-wrap mt-3">
    <div class="prog-label">
        <span>د ثبت وضعیت</span>
        <span><?php echo count($existing_attendance); ?> / <?php echo $totalStaff; ?></span>
    </div>
    <div class="prog-bar-bg">
        <div class="prog-bar-fill" style="width:<?php echo ($totalStaff > 0 ? (count($existing_attendance)/$totalStaff*100) : 0); ?>%"></div>
    </div>
</div>
<?php endif; ?>

<div class="content-wrap">
    <?php if($message): ?>
    <div class="alert-custom alert-success-custom"><i class="fas fa-check-circle fa-lg"></i><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>
    <?php if($error): ?>
    <div class="alert-custom alert-danger-custom"><i class="fas fa-exclamation-circle fa-lg"></i><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <div class="table-card">
        <div class="table-card-header">
            <i class="fas fa-edit"></i>
            <span>د نن ورځې حاضري</span>
            <div class="search-wrap">
                <i class="fas fa-search search-icon"></i>
                <input type="text" id="staffSearch" placeholder="د کارکوونکي لټون...">
            </div>
        </div>

        <div class="mark-all-row">
            <span>ټول:</span>
            <button type="button" class="btn-mark present" onclick="markAll('Present')"><i class="fas fa-check"></i> حاضر</button>
            <button type="button" class="btn-mark absent"  onclick="markAll('Absent')"><i class="fas fa-times"></i> غائب</button>
            <button type="button" class="btn-mark late"    onclick="markAll('Late')"><i class="fas fa-clock"></i> ناروغه</button>
            <button type="button" class="btn-mark leave"   onclick="markAll('Leave')"><i class="fas fa-umbrella-beach"></i> رخصت</button>
            <button type="button" class="btn-mark" style="background:#eef1f7;color:#7a869a;" onclick="markAll('')"><i class="fas fa-undo"></i> نه غوره شوی</button>
        </div>

        <form method="POST" id="attendanceForm">
            <table class="att-table">
                <thead>
                    <tr><th style="width:52px;">#</th><th>نوم او تخلص</th><th style="min-width:280px;">حالت</th><th>یادښت (اختیاري)</th></tr>
                </thead>
                <tbody id="staffTable">
                <?php $counter = 1; foreach($staffList as $staff):
                    $sid = $staff['staff_id'];
                    $currentStatus = $existing_attendance[$sid] ?? '';
                    $currentRemark = $existing_remarks[$sid] ?? '';
                    $initials = mb_substr($staff['firstname'],0,1) . mb_substr($staff['lastname'],0,1);
                    $rowClass = $currentStatus ? 'row-' . strtolower($currentStatus) : '';
                ?>
                <tr class="att-row <?php echo $rowClass; ?>" data-name="<?php echo strtolower($staff['firstname'].' '.$staff['lastname']); ?>" id="row-<?php echo $sid; ?>">
                    <td><span class="row-num"><?php echo $counter++; ?></span></td>
                    <td>
                        <div class="staff-name">
                            <div class="avatar"><?php echo htmlspecialchars($initials); ?></div>
                            <span class="staff-fullname"><?php echo htmlspecialchars($staff['firstname'].' '.$staff['lastname']); ?></span>
                        </div>
                    </td>
                    <td>
                        <div class="status-checkbox-group" id="group-<?php echo $sid; ?>">
                            <input type="hidden" name="attendance[<?php echo $sid; ?>]" id="status-<?php echo $sid; ?>" value="<?php echo $currentStatus; ?>">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" value="Present" id="present_<?php echo $sid; ?>" <?php echo ($currentStatus=='Present')?'checked':''; ?> onchange="updateStatus(<?php echo $sid; ?>,'Present')">
                                <label class="form-check-label" for="present_<?php echo $sid; ?>"><span class="status-dot present-dot"></span> حاضر</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" value="Absent" id="absent_<?php echo $sid; ?>" <?php echo ($currentStatus=='Absent')?'checked':''; ?> onchange="updateStatus(<?php echo $sid; ?>,'Absent')">
                                <label class="form-check-label" for="absent_<?php echo $sid; ?>"><span class="status-dot absent-dot"></span> غائب</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" value="Late" id="late_<?php echo $sid; ?>" <?php echo ($currentStatus=='Late')?'checked':''; ?> onchange="updateStatus(<?php echo $sid; ?>,'Late')">
                                <label class="form-check-label" for="late_<?php echo $sid; ?>"><span class="status-dot late-dot"></span> ناروغه</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" value="Leave" id="leave_<?php echo $sid; ?>" <?php echo ($currentStatus=='Leave')?'checked':''; ?> onchange="updateStatus(<?php echo $sid; ?>,'Leave')">
                                <label class="form-check-label" for="leave_<?php echo $sid; ?>"><span class="status-dot leave-dot"></span> رخصت</label>
                            </div>
                        </div>
                    </td>
                    <td>
                        <input type="text" name="remarks[<?php echo $sid; ?>]" class="remark-inp" placeholder="یادښت ولیکئ..." value="<?php echo htmlspecialchars($currentRemark); ?>">
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <div class="form-footer">
                <button type="submit" class="btn-save"><i class="fas fa-save"></i> حاضري ثبت کړئ</button>
                <a href="staff_attendance_view.php" class="btn-view"><i class="fas fa-history"></i> د تیرو ورځو حاضري</a>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function updateStatus(staffId, status) {
    const group = document.getElementById('group-' + staffId);
    const checkboxes = group.querySelectorAll('input[type="checkbox"]');
    const hiddenInput = document.getElementById('status-' + staffId);
    const row = document.getElementById('row-' + staffId);
    checkboxes.forEach(cb => { if(cb.value !== status) cb.checked = false; });
    const checked = document.getElementById(status.toLowerCase() + '_' + staffId);
    if(checked && checked.checked) {
        hiddenInput.value = status;
        row.className = 'att-row row-' + status.toLowerCase();
    } else {
        hiddenInput.value = '';
        row.className = 'att-row';
    }
    updateCounts();
}
function markAll(status) {
    document.querySelectorAll('.att-row:not(.hidden)').forEach(row => {
        const staffId = row.id.replace('row-', '');
        if(status === '') {
            document.getElementById('group-' + staffId).querySelectorAll('input[type="checkbox"]').forEach(cb => cb.checked = false);
            document.getElementById('status-' + staffId).value = '';
            row.className = 'att-row';
        } else {
            const cb = document.getElementById(status.toLowerCase() + '_' + staffId);
            if(cb){ cb.checked = true; updateStatus(staffId, status); }
        }
    });
    updateCounts();
}
document.getElementById('staffSearch').addEventListener('input', function() {
    const q = this.value.toLowerCase();
    document.querySelectorAll('.att-row').forEach(row => {
        row.classList.toggle('hidden', !row.dataset.name.includes(q));
    });
});
function updateCounts() {
    let p=0,a=0,l=0,la=0;
    document.querySelectorAll('input[name^="attendance["]').forEach(input => {
        if(input.value==='Present') p++;
        else if(input.value==='Absent') a++;
        else if(input.value==='Leave') l++;
        else if(input.value==='Late') la++;
    });
    document.getElementById('cnt-present').textContent = p;
    document.getElementById('cnt-absent').textContent  = a;
    document.getElementById('cnt-leave').textContent   = l;
    document.getElementById('cnt-late').textContent    = la;
}
document.querySelectorAll('.status-checkbox-group').forEach(group => {
    group.querySelectorAll('input[type="checkbox"]').forEach(cb => {
        cb.addEventListener('change', function() {
            if(this.checked) {
                this.closest('.status-checkbox-group').querySelectorAll('input[type="checkbox"]').forEach(sib => { if(sib!==this) sib.checked=false; });
                const staffId = this.id.split('_')[1];
                updateStatus(staffId, this.value);
            } else {
                const staffId = this.id.split('_')[1];
                document.getElementById('status-' + staffId).value = '';
                document.getElementById('row-' + staffId).className = 'att-row';
                updateCounts();
            }
        });
    });
});
updateCounts();
</script>
</body>
</html>