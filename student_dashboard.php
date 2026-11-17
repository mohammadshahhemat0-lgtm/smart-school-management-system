
<?php
session_start();
require_once 'database.php';
date_default_timezone_set('Asia/Kabul');

function getAfghanDate($date = null) {
    if ($date === null) $date = date('Y-m-d');
    $timestamp = strtotime($date);
    $gregorian = explode('-', date('Y-m-d', $timestamp));
    $year = $gregorian[0]; $month = $gregorian[1]; $day = $gregorian[2];
    $months   = ['1'=>'وری','2'=>'غویی','3'=>'غبرګولی','4'=>'چنګاښ','5'=>'زمری','6'=>'وږی','7'=>'تله','8'=>'لړم','9'=>'لیندۍ','10'=>'مرغومی','11'=>'سلواغه','12'=>'کب'];
    $weekdays = ['Saturday'=>'شنبه','Sunday'=>'یکشنبه','Monday'=>'دوشنبه','Tuesday'=>'سه‌شنبه','Wednesday'=>'چهارشنبه','Thursday'=>'پنجشنبه','Friday'=>'جمعه'];
    $weekday    = $weekdays[date('l', $timestamp)];
    $solar_year = $year - 621;
    $month_name = $months[(int)$month] ?? $month;
    $shamsi_short = sprintf("%04d/%02d/%02d", $solar_year, $month, $day);
    return [
        'gregorian'    => date('Y-m-d', $timestamp),
        'solar_year'   => $solar_year,
        'solar_month'  => $month,
        'solar_day'    => $day,
        'month_name'   => $month_name,
        'weekday'      => $weekday,
        'full_date'    => "{$weekday}، {$day} {$month_name} {$solar_year}",
        'short_date'   => "{$day}/{$month}/{$solar_year}",
        'shamsi_short' => $shamsi_short,
    ];
}

$afghan_date  = getAfghanDate();
$today_greg   = date('Y-m-d');
$today_shamsi = $afghan_date['shamsi_short'];

if (!isset($_SESSION['user_id']) && !isset($_SESSION['users_id'])) { header('Location: final_login.php'); exit(); }
if (!isset($_SESSION['role_id']) || $_SESSION['role_id'] != 3)     { header('Location: final_login.php'); exit(); }

$user_id = $_SESSION['user_id'] ?? $_SESSION['users_id'];

$stmt = $pdo->prepare("
    SELECT s.*, u.full_name, u.username, c.class_name, sec.section_name AS section
    FROM   student s
    JOIN   users u ON s.user_id = u.users_id
    LEFT JOIN classes  c   ON s.class_id   = c.class_id
    LEFT JOIN sections sec ON s.section_id = sec.section_id
    WHERE  s.user_id = ?
");
$stmt->execute([$user_id]);
$student = $stmt->fetch();

if (!$student) { session_destroy(); header('Location: final_login.php?error=student_not_found'); exit(); }

$student_id             = $student['student_id'];
$_SESSION['student_id'] = $student_id;
$class_name      = (!empty($student['class_name'])) ? $student['class_name'] : 'ټولګی نه دی ټاکل شوی';
$section_display = (!empty($student['section']))    ? $student['section']    : 'نه ده ټاکل شوې';
$roll_no         = $student['roll_no'] ?? '—';

// =========================================================================
// ① د حاضرۍ لنډیز — Present/Absent/Leave (انګلیسي) سم شمیرل
// =========================================================================
$att_stmt = $pdo->prepare("
    SELECT
        SUM(CASE WHEN TRIM(status) = 'Present' THEN 1 ELSE 0 END) AS present_days,
        SUM(CASE WHEN TRIM(status) = 'Absent'  THEN 1 ELSE 0 END) AS absent_days,
        SUM(CASE WHEN TRIM(status) = 'Leave'   THEN 1 ELSE 0 END) AS leave_days,
        COUNT(*) AS total_days
    FROM attendance_student
    WHERE student_id = ?
");
$att_stmt->execute([$student_id]);
$attRow = $att_stmt->fetch();

$present_count = (int)($attRow['present_days'] ?? 0);
$absent_count  = (int)($attRow['absent_days']  ?? 0);
$leave_count   = (int)($attRow['leave_days']   ?? 0);
$total_att     = (int)($attRow['total_days']   ?? 0);
$att_pct       = $total_att > 0 ? round(($present_count / $total_att) * 100, 1) : 0;

// =========================================================================
// ② نن ورځ حاضري — ګریګورین (2026-06-17) او شمسي (1405/06/27) دواړه
// =========================================================================
$stmt = $pdo->prepare("
    SELECT TRIM(status)
    FROM   attendance_student
    WHERE  student_id = ?
      AND  (attendance_date = ? OR attendance_date = ?)
    LIMIT 1
");
$stmt->execute([$student_id, $today_greg, $today_shamsi]);
$today_raw = $stmt->fetchColumn();

if ($today_raw === false) {
    $today_status = false;
} elseif ($today_raw === 'Present') {
    $today_status = 'Present';
} elseif ($today_raw === 'Absent') {
    $today_status = 'Absent';
} else {
    $today_status = 'Leave';
}

if ($today_status === false) {
    $todayLabel = 'تاسو نن ورځ حاضري نه ده اخستل شوې';
    $todayIcon  = 'fa-clock';
    $todaySub   = 'مهرباني وکړئ خپل استاد سره اړیکه ونیسئ';
} elseif ($today_status === 'Present') {
    $todayLabel = 'تاسو نن ورځ حاضر یاست ✅';
    $todayIcon  = 'fa-check-circle';
    $todaySub   = 'ستاسو حاضري ثبت شوې ده';
} elseif ($today_status === 'Absent') {
    $todayLabel = 'تاسو نن ورځ غائب یاست ❌';
    $todayIcon  = 'fa-times-circle';
    $todaySub   = 'مهرباني وکړئ خپل استاد سره اړیکه ونیسئ';
} else {
    $todayLabel = 'تاسو نن ورځ رخصت یاست 📋';
    $todayIcon  = 'fa-umbrella-beach';
    $todaySub   = 'ستاسو رخصت ثبت شوې ده';
}

// =========================================================================
// ③ د نمرو اوسط
// =========================================================================
$stmt = $pdo->prepare("
    SELECT sm.subject_id, s.subject_name,
           SUM(CAST(sm.obtained_marks AS DECIMAL(10,2))) AS sum_obtained,
           SUM(CAST(sm.total_marks    AS DECIMAL(10,2))) AS sum_total
    FROM   student_marks sm
    JOIN   subjects s ON sm.subject_id = s.subject_id
    WHERE  sm.student_id = ?
      AND  CAST(sm.total_marks AS DECIMAL(10,2)) > 0
    GROUP BY sm.subject_id, s.subject_name
    ORDER BY s.subject_name
");
$stmt->execute([$student_id]);
$subjects_avg = $stmt->fetchAll();

$total_obtained = 0; $total_possible = 0;
foreach ($subjects_avg as $sub) {
    $total_obtained += (float)$sub['sum_obtained'];
    $total_possible += (float)$sub['sum_total'];
}
$overall_pct = ($total_possible > 0) ? min(100, round(($total_obtained / $total_possible) * 100, 1)) : 0;

// ── وروستۍ ۵ نمرې ──────────────────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT sm.*, s.subject_name, e.exam_name
    FROM   student_marks sm
    JOIN   subjects s ON sm.subject_id = s.subject_id
    JOIN   exams    e ON sm.exam_id    = e.exam_id
    WHERE  sm.student_id = ?
    ORDER BY sm.created_at DESC LIMIT 5
");
$stmt->execute([$student_id]);
$recent_grades = $stmt->fetchAll();

// ── AI تحلیل ───────────────────────────────────────────────────────────
$stmt = $pdo->prepare("SELECT analysis_text, updated_at FROM student_ai_analysis WHERE student_id = ?");
$stmt->execute([$student_id]);
$ai_analysis = $stmt->fetch();

function gradeColor(float $pct): string {
    if ($pct >= 80) return '#22c55e';
    if ($pct >= 60) return '#3b82f6';
    if ($pct >= 40) return '#f59e0b';
    return '#ef4444';
}
function gradeLabel(float $pct): string {
    if ($pct >= 80) return 'ممتاز';
    if ($pct >= 60) return 'ښه';
    if ($pct >= 40) return 'منځني';
    return 'کمزور';
}
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>زما ډشبورډ | <?php echo htmlspecialchars($student['full_name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --teal: #0d9488; --teal-dark: #0f766e; --teal-light: #ccfbf1;
            --ink: #0f172a; --body: #334155; --muted: #64748b;
            --border: #e2e8f0; --surface: #ffffff; --bg: #f1f5f9;
            --radius: 16px; --radius-sm: 10px;
            --shadow: 0 2px 12px rgba(15,23,42,.07);
            --shadow-md: 0 6px 24px rgba(15,23,42,.11);
            --font: 'Vazirmatn', sans-serif;
        }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { background: var(--bg); font-family: var(--font); color: var(--body); min-height: 100vh; }
        .topbar { background: var(--ink); padding: 0 24px; height: 60px; display: flex; align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 100; }
        .topbar-brand { display: flex; align-items: center; gap: 10px; color: #fff; font-size: .9rem; font-weight: 600; text-decoration: none; }
        .topbar-brand .brand-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--teal); }
        .topbar-end { display: flex; align-items: center; gap: 12px; }
        .user-chip { display: flex; align-items: center; gap: 8px; background: rgba(255,255,255,.08); border-radius: 30px; padding: 5px 14px 5px 8px; color: rgba(255,255,255,.85); font-size: .8rem; }
        .user-chip .avatar { width: 28px; height: 28px; border-radius: 50%; background: var(--teal); display: flex; align-items: center; justify-content: center; font-size: .75rem; font-weight: 700; color: #fff; flex-shrink: 0; }
        .btn-msg-admin { display: inline-flex; align-items: center; gap: 6px; background: rgba(255,255,255,.08); color: rgba(255,255,255,.85); border-radius: 30px; padding: 6px 16px; font-size: .8rem; text-decoration: none; transition: background .2s; }
        .btn-msg-admin:hover { background: rgba(255,255,255,.16); color: #fff; }
        .btn-logout { display: inline-flex; align-items: center; gap: 6px; background: rgba(239,68,68,.15); color: #fca5a5; border: 1px solid rgba(239,68,68,.25); border-radius: 30px; padding: 5px 14px; font-size: .78rem; font-weight: 500; text-decoration: none; transition: background .2s; }
        .btn-logout:hover { background: rgba(239,68,68,.28); color: #fca5a5; }
        .page { max-width: 1140px; margin: 0 auto; padding: 28px 20px 48px; }
        .hero { background: linear-gradient(135deg, var(--teal-dark) 0%, #0d9488 55%, #14b8a6 100%); border-radius: var(--radius); padding: 28px 32px; color: #fff; margin-bottom: 28px; position: relative; overflow: hidden; }
        .hero::after { content: '\f501'; font-family: 'Font Awesome 6 Free'; font-weight: 900; position: absolute; left: 28px; top: 50%; transform: translateY(-50%); font-size: 7rem; color: rgba(255,255,255,.07); pointer-events: none; }
        .hero-greeting { font-size: 1.5rem; font-weight: 700; margin-bottom: 6px; }
        .hero-meta { display: flex; flex-wrap: wrap; gap: 16px; font-size: .82rem; color: rgba(255,255,255,.8); margin-bottom: 18px; }
        .hero-meta span { display: flex; align-items: center; gap: 5px; }
        .today-badge { display: inline-flex; align-items: center; gap: 8px; background: rgba(255,255,255,.15); backdrop-filter: blur(6px); border: 1px solid rgba(255,255,255,.2); border-radius: 30px; padding: 7px 18px; font-size: .82rem; font-weight: 500; color: #fff; }
        .today-badge .dot { width: 9px; height: 9px; border-radius: 50%; background: currentColor; }
        .today-sub { font-size: .7rem; opacity: .7; }
        .strip-warn { margin-top: 14px; background: rgba(245,158,11,.18); border-right: 3px solid #f59e0b; border-radius: var(--radius-sm); padding: 10px 14px; font-size: .8rem; color: #fef3c7; display: flex; align-items: center; gap: 8px; }
        .strip-info { margin-top: 10px; background: rgba(20,132,20,.12); border-right: 3px solid rgba(255,255,255,.4); border-radius: var(--radius-sm); padding: 10px 14px; font-size: .8rem; color: rgba(255,255,255,.8); display: flex; align-items: center; gap: 8px; }
        .stats-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 28px; }
        .stat-card { background: var(--surface); border-radius: var(--radius); padding: 20px; box-shadow: var(--shadow); display: flex; flex-direction: column; align-items: center; text-align: center; transition: transform .25s, box-shadow .25s; position: relative; overflow: hidden; }
        .stat-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-md); }
        .stat-card .sc-icon { width: 52px; height: 52px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; margin-bottom: 12px; }
        .stat-card .sc-value { font-size: 1.8rem; font-weight: 700; color: var(--ink); line-height: 1; margin-bottom: 4px; }
        .stat-card .sc-label { font-size: .75rem; color: var(--muted); font-weight: 500; }
        .sc-green .sc-icon { background: #dcfce7; color: #16a34a; }
        .sc-red   .sc-icon { background: #fee2e2; color: #dc2626; }
        .sc-amber .sc-icon { background: #fef9c3; color: #ca8a04; }
        .sc-teal  .sc-icon { background: var(--teal-light); color: var(--teal-dark); }
        .sc-bar-track { position: absolute; bottom: 0; left: 0; right: 0; height: 3px; background: var(--border); }
        .sc-bar-fill  { height: 100%; border-radius: 0 0 2px 2px; transition: width .8s ease; }
        .sec-title { font-size: .72rem; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; color: var(--muted); margin-bottom: 14px; display: flex; align-items: center; gap: 8px; }
        .sec-title::after { content: ''; flex: 1; height: 1px; background: var(--border); }
        .panel { background: var(--surface); border-radius: var(--radius); box-shadow: var(--shadow); overflow: hidden; }
        .panel-head { padding: 16px 20px; border-bottom: 1px solid var(--border); display: flex; align-items: center; gap: 10px; font-size: .875rem; font-weight: 600; color: var(--ink); }
        .panel-head .ph-icon { width: 32px; height: 32px; border-radius: 9px; display: flex; align-items: center; justify-content: center; font-size: .85rem; }
        .sub-table { width: 100%; border-collapse: collapse; }
        .sub-table th { font-size: .7rem; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: .05em; padding: 8px 12px; border-bottom: 1px solid var(--border); text-align: right; }
        .sub-table td { padding: 10px 12px; font-size: .835rem; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        .sub-table tr:last-child td { border-bottom: none; }
        .sub-table tr:hover td { background: #f8fafc; }
        .prog-wrap { display: flex; align-items: center; gap: 8px; }
        .prog-track { flex: 1; height: 6px; background: var(--border); border-radius: 3px; overflow: hidden; }
        .prog-fill  { height: 100%; border-radius: 3px; transition: width .7s ease; }
        .prog-label { font-size: .72rem; font-weight: 600; white-space: nowrap; }
        .grade-pill { display: inline-flex; align-items: center; padding: 2px 10px; border-radius: 20px; font-size: .7rem; font-weight: 600; }
        .ai-card { background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); border-radius: var(--radius); padding: 24px; color: #fff; position: relative; overflow: hidden; }
        .ai-card::before { content: ''; position: absolute; width: 220px; height: 220px; border-radius: 50%; background: radial-gradient(circle, rgba(13,148,136,.35), transparent 70%); top: -60px; left: -60px; pointer-events: none; }
        .ai-badge { display: inline-flex; align-items: center; gap: 6px; background: rgba(13,148,136,.2); border: 1px solid rgba(13,148,136,.3); border-radius: 20px; padding: 3px 12px; font-size: .7rem; font-weight: 600; color: #5eead4; margin-bottom: 12px; }
        .ai-text  { font-size: .875rem; line-height: 1.8; color: rgba(255,255,255,.85); }
        .ai-footer{ margin-top: 12px; font-size: .7rem; color: rgba(255,255,255,.35); display: flex; align-items: center; gap: 5px; }
        .empty-state { text-align: center; padding: 32px 20px; color: var(--muted); font-size: .83rem; }
        .empty-state i { font-size: 2rem; margin-bottom: 10px; display: block; opacity: .4; }
        @media (max-width: 900px) { .stats-row { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 600px) { .page { padding: 16px 12px 40px; } .hero { padding: 20px 18px; } .hero-greeting { font-size: 1.2rem; } .stats-row { grid-template-columns: repeat(2, 1fr); gap: 10px; } .topbar { padding: 0 14px; } }
    </style>
</head>
<body>

<header class="topbar">
    <a href="#" class="topbar-brand">
        <span class="brand-dot"></span>
        <i class="fas fa-user-graduate" style="color:var(--teal)"></i>
        د زده کوونکي پورټل
    </a>
    <div class="topbar-end">
        <div class="user-chip">
            <div class="avatar"><?php echo mb_substr($student['full_name'], 0, 1); ?></div>
            <?php echo htmlspecialchars($student['username']); ?>
        </div>
        <!-- NEW: Message Admin menu link -->
        <a href="message_admin.php" class="btn-msg-admin"><i class="fas fa-envelope"></i> اډمین ته پیغام</a>
        <a href="logout.php" class="btn-logout"><i class="fas fa-sign-out-alt"></i> وتل</a>
    </div>
</header>

<div class="page">

    <!-- HERO -->
    <div class="hero">
        <div class="hero-greeting">سلام, <?php echo htmlspecialchars($student['full_name']); ?>! 👋</div>
        <div class="hero-meta">
            <span><i class="fas fa-chalkboard"></i> ټولګی: <strong><?php echo htmlspecialchars($class_name); ?></strong></span>
            <span><i class="fas fa-layer-group"></i> شعبه: <strong><?php echo htmlspecialchars($section_display); ?></strong></span>
            <span><i class="fas fa-hashtag"></i> رول نمبر: <strong><?php echo htmlspecialchars($roll_no); ?></strong></span>
            <span><i class="fas fa-calendar-day"></i> <?php echo $afghan_date['full_date']; ?></span>
        </div>
        <div class="today-badge">
            <span class="dot"></span>
            <i class="fas <?php echo $todayIcon; ?>"></i>
            <?php echo $todayLabel; ?>
            <span class="today-sub">(<?php echo $todaySub; ?>)</span>
        </div>
        <?php if ($class_name === 'ټولګی نه دی ټاکل شوی'): ?>
        <div class="strip-warn"><i class="fas fa-exclamation-triangle"></i> ستاسو لپاره ټولګی نه دی ټاکل شوی — له اډمین سره اړیکه ونیسئ.</div>
        <?php endif; ?>
        <?php if ($today_status === false): ?>
        <div class="strip-info"><i class="fas fa-info-circle"></i> نن ورځ د حاضرۍ ثبت نه دی شوی.</div>
        <?php endif; ?>
    </div>

    <!-- STATS -->
    <p class="sec-title"><i class="fas fa-chart-bar" style="color:var(--teal)"></i> د حاضرۍ لنډیز</p>
    <div class="stats-row">
        <div class="stat-card sc-green">
            <div class="sc-icon"><i class="fas fa-check-circle"></i></div>
            <div class="sc-value"><?php echo $present_count; ?></div>
            <div class="sc-label">ټول حاضر ورځې</div>
            <div class="sc-bar-track"><div class="sc-bar-fill" style="width:<?php echo $total_att>0?round($present_count/$total_att*100):0 ?>%;background:#22c55e"></div></div>
        </div>
        <div class="stat-card sc-red">
            <div class="sc-icon"><i class="fas fa-times-circle"></i></div>
            <div class="sc-value"><?php echo $absent_count; ?></div>
            <div class="sc-label">ټول غائب ورځې</div>
            <div class="sc-bar-track"><div class="sc-bar-fill" style="width:<?php echo $total_att>0?round($absent_count/$total_att*100):0 ?>%;background:#ef4444"></div></div>
        </div>
        <div class="stat-card sc-amber">
            <div class="sc-icon"><i class="fas fa-umbrella-beach"></i></div>
            <div class="sc-value"><?php echo $leave_count; ?></div>
            <div class="sc-label">ټول رخصت ورځې</div>
            <div class="sc-bar-track"><div class="sc-bar-fill" style="width:<?php echo $total_att>0?round($leave_count/$total_att*100):0 ?>%;background:#f59e0b"></div></div>
        </div>
        <div class="stat-card sc-teal">
            <div class="sc-icon"><i class="fas fa-percent"></i></div>
            <div class="sc-value"><?php echo $att_pct; ?>%</div>
            <div class="sc-label">د حاضرۍ فیصدي</div>
            <div class="sc-bar-track"><div class="sc-bar-fill" style="width:<?php echo $att_pct ?>%;background:var(--teal)"></div></div>
        </div>
    </div>

    <!-- AI ANALYSIS -->
    <?php if ($ai_analysis && !empty($ai_analysis['analysis_text'])): ?>
    <p class="sec-title"><i class="fas fa-robot" style="color:var(--teal)"></i> د AI پیغام</p>
    <div class="ai-card" style="margin-bottom:28px">
        <div class="ai-badge"><i class="fas fa-sparkles"></i> د AI لخوا جوړ شوی</div>
        <div class="ai-text"><?php echo nl2br(htmlspecialchars($ai_analysis['analysis_text'])); ?></div>
        <?php if (!empty($ai_analysis['updated_at'])): ?>
        <div class="ai-footer"><i class="fas fa-clock"></i> وروستی ځل: <?php echo $afghan_date['full_date']; ?></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- GRADES -->
    <div class="row g-4" style="margin-bottom:28px">
        <div class="col-lg-6">
            <p class="sec-title"><i class="fas fa-book-open" style="color:var(--teal)"></i> د مضامینو اوسط نمرې</p>
            <div class="panel">
                <div class="panel-head"><div class="ph-icon" style="background:var(--teal-light);color:var(--teal-dark)"><i class="fas fa-chart-pie"></i></div> د هر مضمون حال</div>
                <div style="padding:0">
                    <?php if (count($subjects_avg) > 0): ?>
                    <table class="sub-table">
                        <thead><tr><th>مضمون</th><th>نمرې</th><th>سلنه</th></tr></thead>
                        <tbody>
                        <?php foreach ($subjects_avg as $sub):
                            $so  = (float)$sub['sum_obtained'];
                            $st2 = (float)$sub['sum_total'];
                            $pct = ($st2 > 0) ? min(100, round(($so/$st2)*100, 1)) : 0;
                            $clr = gradeColor($pct); $lbl = gradeLabel($pct);
                        ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($sub['subject_name']); ?></strong></td>
                            <td style="color:var(--muted);font-size:.8rem"><?php echo round($so,1) ?> / <?php echo round($st2,1) ?></td>
                            <td>
                                <div class="prog-wrap">
                                    <div class="prog-track"><div class="prog-fill" style="width:<?php echo $pct ?>%;background:<?php echo $clr ?>"></div></div>
                                    <span class="prog-label" style="color:<?php echo $clr ?>"><?php echo $pct ?>%</span>
                                    <span class="grade-pill" style="background:<?php echo $clr ?>18;color:<?php echo $clr ?>"><?php echo $lbl ?></span>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state"><i class="fas fa-inbox"></i> تر اوسه د نمرو ثبت نه دی شوی.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <p class="sec-title"><i class="fas fa-history" style="color:var(--teal)"></i> وروستۍ نمرې</p>
            <div class="panel">
                <div class="panel-head"><div class="ph-icon" style="background:#ede9fe;color:#7c3aed"><i class="fas fa-list-check"></i></div> وروستي ۵ ثبت شوي نمرې</div>
                <div style="padding:0">
                    <?php if (count($recent_grades) > 0): ?>
                    <table class="sub-table">
                        <thead><tr><th>مضمون</th><th>امتحان</th><th>نمرې</th><th>سلنه</th></tr></thead>
                        <tbody>
                        <?php foreach ($recent_grades as $g):
                            $tm = (float)$g['total_marks']; $om = (float)$g['obtained_marks'];
                            $p  = ($tm > 0) ? min(100, round(($om/$tm)*100, 1)) : 0;
                            $clr = gradeColor($p);
                        ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($g['subject_name']); ?></strong></td>
                            <td style="font-size:.78rem;color:var(--muted)"><?php echo htmlspecialchars($g['exam_name']); ?></td>
                            <td style="font-size:.82rem"><strong><?php echo $om; ?></strong> <span style="color:var(--muted)">/ <?php echo $tm; ?></span></td>
                            <td><span class="grade-pill" style="background:<?php echo $clr ?>18;color:<?php echo $clr ?>"><?php echo $p; ?>%</span></td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state"><i class="fas fa-inbox"></i> هیڅ نمرې ثبت شوي نه دي.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

</div>
</body>
</html>