
<?php
session_start();
require_once 'database.php';
requireRole(1);

$filter_class   = isset($_POST['class_id'])     ? (int)$_POST['class_id']     : (isset($_GET['class_id'])     ? (int)$_GET['class_id']     : 0);
$filter_section = isset($_POST['section_id'])   ? (int)$_POST['section_id']   : (isset($_GET['section_id'])   ? (int)$_GET['section_id']   : 0);
$filter_subject = isset($_POST['subject_id'])   ? (int)$_POST['subject_id']   : (isset($_GET['subject_id'])   ? (int)$_GET['subject_id']   : 0);
$academic_year  = isset($_POST['academic_year'])? trim($_POST['academic_year']): (isset($_GET['academic_year'])? trim($_GET['academic_year']): date('Y').'-'.(date('Y')+1));

// ========== امتحانونه - د teacher_grades.php سره سمون ==========
// د چهارنیم میاشتنۍ ازموینه (چهار نیمه میاشتنۍ - Midterm)
$stmt = $pdo->prepare("SELECT exam_id FROM exams WHERE exam_name='چهارنیم میاشتنۍ' AND academic_year=?");
$stmt->execute([$academic_year]);
$midterm_id = $stmt->fetchColumn();
if (!$midterm_id) {
    $pdo->prepare("INSERT INTO exams (exam_name,academic_year,total_marks) VALUES ('چهارنیم میاشتنۍ',?,40)")->execute([$academic_year]);
    $midterm_id = $pdo->lastInsertId();
}

// د کلنۍ ازموینه (سلنه - Final)
$stmt = $pdo->prepare("SELECT exam_id FROM exams WHERE exam_name='کلنۍ' AND academic_year=?");
$stmt->execute([$academic_year]);
$final_id = $stmt->fetchColumn();
if (!$final_id) {
    $pdo->prepare("INSERT INTO exams (exam_name,academic_year,total_marks) VALUES ('کلنۍ',?,60)")->execute([$academic_year]);
    $final_id = $pdo->lastInsertId();
}

$classes = $pdo->query("SELECT class_id, class_name FROM classes ORDER BY class_name")->fetchAll();
$sections_by_class = [];
foreach ($pdo->query("SELECT section_id, section_name, class_id FROM sections")->fetchAll() as $sec) {
    $sections_by_class[$sec['class_id']][] = $sec;
}

// ========== د ټاکل شوي ټولګي مضامین ترلاسه کول ==========
$subjects = [];
if ($filter_class) {
    $stmt = $pdo->prepare("SELECT subject_id, subject_name FROM subjects WHERE class_id = ? ORDER BY subject_name");
    $stmt->execute([$filter_class]);
    $subjects = $stmt->fetchAll();
}

$students = [];
if ($filter_class) {
    // د زده کوونکو معلومات د دواړو ازموینو نمرو سره
    $query = "SELECT s.student_id, s.roll_no, u.full_name, s.father_name, c.class_name, sec.section_name
              FROM student s
              JOIN users u ON s.user_id = u.users_id
              LEFT JOIN classes c ON s.class_id = c.class_id
              LEFT JOIN sections sec ON s.section_id = sec.section_id
              WHERE s.class_id = ?";
    $params = [$filter_class];
    if ($filter_section) { 
        $query .= " AND s.section_id = ?"; 
        $params[] = $filter_section; 
    }
    $query .= " ORDER BY s.roll_no";
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $students_data = $stmt->fetchAll();
    
    // د هر زده کوونکي لپاره نمرې ترلاسه کول
    foreach ($students_data as &$student) {
        $student['midterm_entered'] = false;
        $student['final_entered'] = false;
        $student['midterm_marks'] = 0;
        $student['final_marks'] = 0;
        
        // د چهارنیم میاشتنۍ نمرې چیک کول
        $stmt = $pdo->prepare("SELECT COUNT(*) as count, COALESCE(SUM(obtained_marks), 0) as total_marks 
                               FROM student_marks 
                               WHERE student_id = ? AND exam_id = ?");
        $stmt->execute([$student['student_id'], $midterm_id]);
        $midterm_result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($midterm_result && $midterm_result['count'] > 0) {
            $student['midterm_entered'] = true;
            $student['midterm_marks'] = (float)$midterm_result['total_marks'];
        }
        
        // د کلنۍ نمرې چیک کول
        $stmt = $pdo->prepare("SELECT COUNT(*) as count, COALESCE(SUM(obtained_marks), 0) as total_marks 
                               FROM student_marks 
                               WHERE student_id = ? AND exam_id = ?");
        $stmt->execute([$student['student_id'], $final_id]);
        $final_result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($final_result && $final_result['count'] > 0) {
            $student['final_entered'] = true;
            $student['final_marks'] = (float)$final_result['total_marks'];
        }
        
        // که د مضمون فلټر فعال وي، د هغه مضمون لپاره نمرې چیک کول
        if ($filter_subject > 0) {
            // د چهارنیم میاشتنۍ لپاره د ځانګړي مضمون نمرې
            $stmt = $pdo->prepare("SELECT COUNT(*) as count, COALESCE(obtained_marks, 0) as total_marks 
                                   FROM student_marks 
                                   WHERE student_id = ? AND exam_id = ? AND subject_id = ?");
            $stmt->execute([$student['student_id'], $midterm_id, $filter_subject]);
            $midterm_result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($midterm_result && $midterm_result['count'] > 0) {
                $student['midterm_entered'] = true;
                $student['midterm_marks'] = (float)$midterm_result['total_marks'];
            } else {
                $student['midterm_entered'] = false;
                $student['midterm_marks'] = 0;
            }
            
            // د کلنۍ لپاره د ځانګړي مضمون نمرې
            $stmt = $pdo->prepare("SELECT COUNT(*) as count, COALESCE(obtained_marks, 0) as total_marks 
                                   FROM student_marks 
                                   WHERE student_id = ? AND exam_id = ? AND subject_id = ?");
            $stmt->execute([$student['student_id'], $final_id, $filter_subject]);
            $final_result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($final_result && $final_result['count'] > 0) {
                $student['final_entered'] = true;
                $student['final_marks'] = (float)$final_result['total_marks'];
            } else {
                $student['final_entered'] = false;
                $student['final_marks'] = 0;
            }
        }
    }
    $students = $students_data;
}

function getGrade($pct) {
    if ($pct >= 90) return ['A+','#10b981','#d1fae5','#065f46'];
    if ($pct >= 80) return ['A', '#3b82f6','#dbeafe','#1e40af'];
    if ($pct >= 70) return ['B', '#6366f1','#e0e7ff','#3730a3'];
    if ($pct >= 60) return ['C', '#f59e0b','#fef3c7','#92400e'];
    if ($pct >= 50) return ['D', '#f97316','#ffedd5','#9a3412'];
    return ['F','#ef4444','#fee2e2','#7f1d1d'];
}

// آماره / Stats
$total_students = count($students);
$pass_count = 0; 
$fail_count = 0;
$total_obtained = 0;
$marks_entered_count = 0;
$midterm_entered_count = 0;
$final_entered_count = 0;

foreach ($students as $s) {
    $mid = (float)($s['midterm_marks'] ?? 0);
    $fin = (float)($s['final_marks'] ?? 0);
    $t = $mid + $fin;
    
    if ($s['midterm_entered'] && $s['final_entered']) {
        $marks_entered_count++;
    }
    if ($s['midterm_entered']) {
        $midterm_entered_count++;
    }
    if ($s['final_entered']) {
        $final_entered_count++;
    }
    
    if ($t >= 50) $pass_count++; else $fail_count++;
    $total_obtained += $t;
}
$avg = $total_students > 0 ? round($total_obtained / $total_students, 1) : 0;
$pass_rate = $total_students > 0 ? round($pass_count / $total_students * 100) : 0;

// Get subject name for filter display
$filter_subject_name = '';
if ($filter_subject > 0) {
    $stmt = $pdo->prepare("SELECT subject_name FROM subjects WHERE subject_id = ?");
    $stmt->execute([$filter_subject]);
    $filter_subject_name = $stmt->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>د نمرو لیدنه | مدیریت سیستم</title>
<link href="https://fonts.googleapis.com/css2?family=Noto+Naskh+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root {
    --navy:  #0f2a4a;
    --navy2: #1a3d6b;
    --blue:  #2563eb;
    --teal:  #0891b2;
    --teal-l:#22d3ee;
    --bg:    #f0f4f8;
    --card:  #ffffff;
    --border:#dde3ec;
    --text:  #1e293b;
    --muted: #64748b;
    --green: #059669;
    --red:   #dc2626;
    --shadow:0 4px 24px rgba(15,42,74,.10);
    --shadow2:0 2px 8px rgba(15,42,74,.07);
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Noto Naskh Arabic',serif;background:var(--bg);color:var(--text);direction:rtl;}

/* NAVBAR */
.navbar{background:linear-gradient(135deg,var(--navy),var(--navy2));padding:0 2rem;height:64px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:100;box-shadow:0 2px 16px rgba(0,0,0,.25);}
.navbar-brand{display:flex;align-items:center;gap:.6rem;color:white;font-size:1.15rem;font-weight:700;text-decoration:none;}
.navbar-brand .dot{width:8px;height:8px;background:var(--teal-l);border-radius:50%;display:inline-block;}
.navbar-actions{display:flex;gap:.5rem;align-items:center;}
.btn-nav{padding:.4rem 1rem;border-radius:8px;font-family:inherit;font-size:.82rem;font-weight:600;cursor:pointer;border:none;text-decoration:none;display:inline-flex;align-items:center;gap:.4rem;transition:all .18s;}
.btn-nav-ghost{background:rgba(255,255,255,.1);color:rgba(255,255,255,.9);}
.btn-nav-ghost:hover{background:rgba(255,255,255,.2);}
.btn-nav-danger{background:#dc2626;color:white;}
.btn-nav-danger:hover{background:#b91c1c;}

/* PAGE HEADER */
.page-header{background:linear-gradient(135deg,var(--navy) 0%,var(--navy2) 60%,var(--teal) 100%);padding:2.5rem 2rem 2rem;color:white;position:relative;overflow:hidden;}
.page-header::after{content:'';position:absolute;inset:0;background:url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.03'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");}
.page-header-inner{position:relative;z-index:1;max-width:1400px;margin:0 auto;}
.page-title{font-size:1.6rem;font-weight:700;margin-bottom:.35rem;}
.page-subtitle{color:rgba(255,255,255,.65);font-size:.9rem;}
.page-actions{margin-top:1.2rem;display:flex;flex-wrap:wrap;gap:.5rem;}

/* BUTTONS */
.btn{display:inline-flex;align-items:center;gap:.4rem;padding:.5rem 1.1rem;border-radius:8px;font-family:inherit;font-size:.85rem;font-weight:600;cursor:pointer;border:none;text-decoration:none;transition:all .18s;white-space:nowrap;}
.btn-primary{background:var(--blue);color:white;}
.btn-primary:hover{background:#1d4ed8;transform:translateY(-1px);box-shadow:0 4px 12px rgba(37,99,235,.35);}
.btn-secondary{background:white;color:var(--navy);border:1.5px solid var(--border);}
.btn-secondary:hover{background:var(--bg);}
.btn-success{background:var(--green);color:white;}
.btn-success:hover{background:#047857;}
.btn-outline-white{background:rgba(255,255,255,.15);color:white;border:1.5px solid rgba(255,255,255,.35);}
.btn-outline-white:hover{background:rgba(255,255,255,.25);}
.btn:disabled{opacity:.5;cursor:default;pointer-events:none;}
.btn-print{background:#475569;color:white;}
.btn-print:hover{background:#334155;}
.btn-warning{background:#f59e0b;color:white;}
.btn-warning:hover{background:#d97706;}

/* CONTAINER */
.container{max-width:1400px;margin:0 auto;padding:2rem;}

/* ALERTS */
.alert{display:flex;align-items:center;gap:.75rem;padding:.9rem 1.2rem;border-radius:10px;font-size:.9rem;font-weight:500;margin-bottom:1.25rem;}
.alert-info{background:#e0f2fe;color:#0c4a6e;border:1px solid #7dd3fc;}
.alert-warning{background:#fef9c3;color:#713f12;border:1px solid #fde047;}
.alert-success{background:#d1fae5;color:#065f46;border:1px solid #6ee7b7;}

/* STAT CARDS */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem;margin-bottom:1.5rem;}
.stat-card{background:var(--card);border-radius:14px;padding:1.2rem 1.4rem;box-shadow:var(--shadow2);border:1px solid var(--border);display:flex;align-items:center;gap:1rem;}
.stat-icon{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.3rem;flex-shrink:0;}
.stat-icon-blue{background:#dbeafe;}
.stat-icon-green{background:#d1fae5;}
.stat-icon-red{background:#fee2e2;}
.stat-icon-yellow{background:#fef3c7;}
.stat-icon-purple{background:#ede9fe;}
.stat-icon-indigo{background:#e0e7ff;}
.stat-icon-cyan{background:#cffafe;}
.stat-value{font-size:1.6rem;font-weight:800;color:var(--navy);line-height:1;}
.stat-label{font-size:.75rem;color:var(--muted);font-weight:600;margin-top:.25rem;}

/* FILTER CARD */
.filter-card{background:var(--card);border-radius:16px;padding:1.5rem;box-shadow:var(--shadow2);border:1px solid var(--border);margin-bottom:1.5rem;}
.filter-card-title{font-size:.8rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.06em;margin-bottom:1rem;padding-bottom:.6rem;border-bottom:1px solid var(--border);}
.filter-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem;align-items:end;}
.form-group label{display:block;font-size:.8rem;font-weight:600;color:var(--muted);margin-bottom:.4rem;}
.form-control{width:100%;padding:.55rem .85rem;border:1.5px solid var(--border);border-radius:9px;font-family:inherit;font-size:.88rem;color:var(--text);background:white;transition:border-color .15s,box-shadow .15s;appearance:none;-webkit-appearance:none;}
.form-control:focus{outline:none;border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.15);}
select.form-control{background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%2364748b'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:left .6rem center;background-size:16px;padding-left:2rem;}
.filter-actions{display:flex;gap:.5rem;}

/* TABLE CARD */
.table-card{background:var(--card);border-radius:16px;box-shadow:var(--shadow);border:1px solid var(--border);overflow:hidden;}
.table-card-header{display:flex;align-items:center;justify-content:space-between;padding:1.1rem 1.5rem;background:linear-gradient(135deg,var(--navy),var(--navy2));color:white;flex-wrap:wrap;gap:.5rem;}
.table-card-title{font-size:1rem;font-weight:700;display:flex;align-items:center;gap:.5rem;}
.student-count{background:rgba(255,255,255,.2);padding:.25rem .7rem;border-radius:20px;font-size:.78rem;font-weight:600;}
.filter-tag{background:rgba(255,255,255,.2);padding:.2rem .8rem;border-radius:12px;font-size:.75rem;font-weight:500;}

/* TABLE */
.table-wrapper{overflow-x:auto;}
table{width:100%;border-collapse:collapse;font-size:.875rem;}
thead th{background:#f8fafc;color:var(--muted);font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;padding:.75rem 1rem;border-bottom:2px solid var(--border);white-space:nowrap;text-align:right;}
thead th:first-child{width:50px;text-align:center;}
tbody tr{border-bottom:1px solid #f1f5f9;transition:background .12s;}
tbody tr:hover{background:#f8faff;}
tbody tr:last-child{border-bottom:none;}
td{padding:.85rem 1rem;vertical-align:middle;}
td:first-child{text-align:center;color:var(--muted);font-size:.8rem;font-weight:600;}

.student-name{font-weight:600;color:var(--text);}
.roll-tag{display:inline-block;background:#e0e7ff;color:#3730a3;font-size:.7rem;font-weight:700;padding:.1rem .45rem;border-radius:6px;margin-right:.3rem;}
.father-name{color:var(--muted);font-size:.82rem;}
.class-badge{background:#f0f9ff;color:#0369a1;border:1px solid #bae6fd;padding:.25rem .6rem;border-radius:20px;font-size:.78rem;font-weight:600;white-space:nowrap;}

/* MARKS CELLS */
.marks-cell{text-align:center;}
.marks-val{font-size:.95rem;font-weight:700;color:var(--navy);}
.marks-out{font-size:.72rem;color:var(--muted);}
.marks-not-entered{color:#94a3b8;font-size:.8rem;font-weight:600;}
.marks-entered{color:#059669;font-size:.8rem;font-weight:600;}

/* TOTAL */
.total-cell{text-align:center;}
.total-val{font-size:1.05rem;font-weight:800;color:var(--navy);}

/* PERCENT BAR */
.percent-wrap{min-width:100px;}
.percent-num{font-size:.82rem;font-weight:700;color:var(--text);margin-bottom:.25rem;}
.bar-bg{background:#e2e8f0;border-radius:4px;height:6px;overflow:hidden;}
.bar-fill{height:6px;border-radius:4px;transition:width .4s;}

/* GRADE */
.grade-badge{display:inline-block;width:36px;height:36px;line-height:36px;text-align:center;border-radius:50%;font-weight:800;font-size:.85rem;color:white;}

/* STATUS */
.status-badge{display:inline-flex;align-items:center;gap:.3rem;padding:.3rem .8rem;border-radius:20px;font-size:.8rem;font-weight:700;}
.pass{background:#d1fae5;color:#065f46;}
.fail{background:#fee2e2;color:#7f1d1d;}
.pending{background:#fef3c7;color:#92400e;}

/* TABLE FOOTER */
.table-footer{padding:1rem 1.5rem;background:#f8fafc;border-top:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;}
.summary-text{font-size:.82rem;color:var(--muted);}

/* EMPTY */
.empty-state{text-align:center;padding:3.5rem 2rem;color:var(--muted);}
.empty-icon{font-size:3rem;margin-bottom:1rem;opacity:.4;}
.empty-title{font-size:1rem;font-weight:600;color:var(--text);margin-bottom:.4rem;}
.empty-text{font-size:.85rem;}

/* Status indicator */
.status-indicator{display:inline-flex;align-items:center;gap:.4rem;padding:.2rem .6rem;border-radius:12px;font-size:.7rem;font-weight:700;}
.status-complete{background:#d1fae5;color:#065f46;}
.status-incomplete{background:#fee2e2;color:#7f1d1d;}
.status-partial{background:#fef3c7;color:#92400e;}

/* PRINT */
@media print {
    .navbar,.page-header,.filter-card,.no-print{display:none!important;}
    body{background:white;}
    .table-card{box-shadow:none;border:1px solid #ccc;}
    .stats-grid{display:none;}
    .container{padding:0;}
    .table-card-header{background:#333!important;-webkit-print-color-adjust:exact;}
}
@media (max-width:768px){.container{padding:1rem;}.filter-grid{grid-template-columns:1fr 1fr;}.stats-grid{grid-template-columns:1fr 1fr;}}
</style>
</head>
<body>

<!-- NAVBAR -->
<nav class="navbar">
    <a class="navbar-brand" href="admin_dashboard.php">
        <span class="dot"></span>اډمین پینل
    </a>
    <div class="navbar-actions">
        <a href="marks_entry.php" class="btn-nav btn-nav-ghost">✏️ نمرې ثبتول</a>
        <a href="admin_dashboard.php" class="btn-nav btn-nav-ghost">🏠 پینل</a>
        <a href="logout.php" class="btn-nav btn-nav-danger">⏏ وتل</a>
    </div>
</nav>

<!-- PAGE HEADER -->
<div class="page-header">
    <div class="page-header-inner">
        <div class="page-title">📊 د نمرو لیدنه</div>
        <div class="page-subtitle">د ټولو زده کونکو د نمرو، درجې او حالت لیدنه</div>
        <div class="page-actions">
            <a href="admin_dashboard.php" class="btn btn-outline-white">🏠 بیرته پینل ته</a>
            <a href="marks_entry.php" class="btn btn-outline-white">✏️ نمرې ثبتولو ته</a>
            <?php if ($filter_class > 0): ?>
                <form method="POST" action="marks_entry.php" style="display:inline;">
                    <input type="hidden" name="class_id"      value="<?=$filter_class?>">
                    <input type="hidden" name="section_id"    value="<?=$filter_section?>">
                    <input type="hidden" name="academic_year" value="<?=htmlspecialchars($academic_year)?>">
                    <button type="submit" class="btn btn-success">✏️ نمرې ثبتول</button>
                </form>
                <button onclick="window.print()" class="btn btn-print no-print">🖨️ چاپ</button>
            <?php else: ?>
                <button class="btn btn-success" disabled>✏️ نمرې ثبتول</button>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="container">

    <!-- STATS (if data loaded) -->
    <?php if ($filter_class && !empty($students)): ?>
    <div class="stats-grid no-print">
        <div class="stat-card">
            <div class="stat-icon stat-icon-blue">👥</div>
            <div>
                <div class="stat-value"><?=$total_students?></div>
                <div class="stat-label">ټول زده کوونکي</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon stat-icon-green">✅</div>
            <div>
                <div class="stat-value"><?=$pass_count?></div>
                <div class="stat-label">کامیاب (<?=$pass_rate?>%)</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon stat-icon-red">❌</div>
            <div>
                <div class="stat-value"><?=$fail_count?></div>
                <div class="stat-label">ناکام</div>
            </div>
        </div>
       
       
        <?php if ($filter_subject > 0 && $filter_subject_name): ?>
        <div class="stat-card">
            <div class="stat-icon stat-icon-indigo">📚</div>
            <div>
                <div class="stat-value" style="font-size:1.2rem;"><?=htmlspecialchars($filter_subject_name)?></div>
                <div class="stat-label">د مضمون فلټر</div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- FILTER -->
    <div class="filter-card no-print">
        <div class="filter-card-title">🔎 فلټر</div>
        <form method="POST" id="filterForm">
            <div class="filter-grid">
                <div class="form-group">
                    <label>ټولګی</label>
                    <select name="class_id" id="classSelect" class="form-control" required>
                        <option value="">-- ټولګی وټاکئ --</option>
                        <?php foreach($classes as $c): ?>
                            <option value="<?=$c['class_id']?>" <?=($filter_class==$c['class_id'])?'selected':''?>>
                                <?=htmlspecialchars($c['class_name'])?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>شعبه</label>
                    <select name="section_id" id="sectionSelect" class="form-control">
                        <option value="">-- لومړی ټولګی وټاکئ --</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>مضمون</label>
                    <select name="subject_id" id="subjectSelect" class="form-control">
                        <option value="">-- ټول مضامین --</option>
                        <?php foreach($subjects as $sub): ?>
                            <option value="<?=$sub['subject_id']?>" <?=($filter_subject==$sub['subject_id'])?'selected':''?>>
                                <?=htmlspecialchars($sub['subject_name'])?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>تعلیمي کال</label>
                    <input type="text" name="academic_year" class="form-control"
                           value="<?=htmlspecialchars($academic_year)?>" required>
                </div>
                <div class="form-group">
                    <label>&nbsp;</label>
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary">🔎 فلټر</button>
                        <a href="marks_view.php" class="btn btn-secondary">✕ پاکول</a>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- TABLE -->
    <?php if ($filter_class && !empty($students)): ?>
        <div class="table-card">
            <div class="table-card-header">
                <div class="table-card-title">
                    📋 د نمرو لیست
                    <span class="student-count"><?=$total_students?> زده کوونکي</span>
                    <?php if ($filter_subject > 0 && $filter_subject_name): ?>
                        <span class="filter-tag">📚 <?=htmlspecialchars($filter_subject_name)?></span>
                    <?php endif; ?>
                </div>
                <div style="color:rgba(255,255,255,.7);font-size:.82rem;">
                    تعلیمي کال: <?=htmlspecialchars($academic_year)?>
                </div>
            </div>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>بشپړ نوم</th>
                            <th>د پلار نوم</th>
                            <th>ټولګی / شعبه</th>
                            <th style="text-align:center">چهارنیم میاشتنۍ <small>/۴۰</small></th>
                            <th style="text-align:center">کلنۍ <small>/۶۰</small></th>
                            <th style="text-align:center">ټولټال</th>
                            <th>فیصدي</th>
                            <th style="text-align:center">درجه</th>
                            <th>حالت</th>
                            <th>وضعیت</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $cnt=1; foreach($students as $s):
                            $mid  = (float)($s['midterm_marks'] ?? 0);
                            $fin  = (float)($s['final_marks']   ?? 0);
                            $total= $mid + $fin;
                            // Ensure total doesn't exceed 100
                            if ($total > 100) $total = 100;
                            [$grade, $gradeColor, $gradeBg, $gradeText] = getGrade($total);
                            $pass = $total >= 50;
                            $barColor = $pass ? '#10b981' : '#ef4444';
                            
                            // Determine status
                            $mid_entered = $s['midterm_entered'] ?? false;
                            $final_entered = $s['final_entered'] ?? false;
                            
                            if ($mid_entered && $final_entered) {
                                $status_text = '✅ بشپړ';
                                $status_class = 'status-complete';
                            } elseif ($mid_entered || $final_entered) {
                                $status_text = '⏳ برخه';
                                $status_class = 'status-partial';
                            } else {
                                $status_text = '❌ نه دی ثبت';
                                $status_class = 'status-incomplete';
                            }
                        ?>
                        <tr>
                            <td><?=$cnt++?></td>
                            <td>
                                <div class="student-name">
                                    <span class="roll-tag"><?=$s['roll_no']?></span>
                                    <?=htmlspecialchars($s['full_name'])?>
                                </div>
                            </td>
                            <td class="father-name"><?=htmlspecialchars($s['father_name'])?></td>
                            <td>
                                <span class="class-badge">
                                    <?=htmlspecialchars($s['class_name'])?>
                                    <?php if ($s['section_name']): ?>– <?=htmlspecialchars($s['section_name'])?><?php endif; ?>
                                </span>
                            </td>
                            <td class="marks-cell">
                                <?php if ($mid_entered): ?>
                                    <div class="marks-val"><?=number_format($mid, 1)?></div>
                                    <div class="marks-out">/ ۴۰</div>
                                <?php else: ?>
                                    <div class="marks-not-entered">—</div>
                                    <div class="marks-out">نه دی ثبت</div>
                                <?php endif; ?>
                            </td>
                            <td class="marks-cell">
                                <?php if ($final_entered): ?>
                                    <div class="marks-val"><?=number_format($fin, 1)?></div>
                                    <div class="marks-out">/ ۶۰</div>
                                <?php else: ?>
                                    <div class="marks-not-entered">—</div>
                                    <div class="marks-out">نه دی ثبت</div>
                                <?php endif; ?>
                            </td>
                            <td class="total-cell">
                                <?php if ($mid_entered || $final_entered): ?>
                                    <div class="total-val"><?=number_format($total, 1)?></div>
                                <?php else: ?>
                                    <div class="marks-not-entered">—</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($mid_entered || $final_entered): ?>
                                    <div class="percent-wrap">
                                        <div class="percent-num"><?=number_format($total, 1)?>%</div>
                                        <div class="bar-bg">
                                            <div class="bar-fill" style="width:<?=min($total,100)?>%;background:<?=$barColor?>;"></div>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="marks-not-entered">—</div>
                                <?php endif; ?>
                            </td>
                            <td class="marks-cell">
                                <?php if ($mid_entered || $final_entered): ?>
                                    <span class="grade-badge" style="background:<?=$gradeColor?>"><?=$grade?></span>
                                <?php else: ?>
                                    <span class="grade-badge" style="background:#94a3b8;">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($mid_entered || $final_entered): ?>
                                    <span class="status-badge <?=$pass?'pass':'fail'?>">
                                        <?=$pass ? '✓ کامیاب' : '✗ ناکام'?>
                                    </span>
                                <?php else: ?>
                                    <span class="status-badge pending">
                                        ⏳ انتظار
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status-indicator <?=$status_class?>">
                                    <?=$status_text?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="table-footer">
                <div class="summary-text">
                    ټول: <?=$total_students?> | کامیاب: <?=$pass_count?> | ناکام: <?=$fail_count?> | اوسط: <?=$avg?>% | 
                    چهارنیم میاشتنۍ ثبت: <?=$midterm_entered_count?>/<?=$total_students?> | 
                    کلنۍ ثبت: <?=$final_entered_count?>/<?=$total_students?>
                    <?php if ($filter_subject > 0 && $filter_subject_name): ?>
                        | مضمون: <?=htmlspecialchars($filter_subject_name)?>
                    <?php endif; ?>
                </div>
                <button onclick="window.print()" class="btn btn-print no-print">🖨️ چاپ / PDF</button>
            </div>
        </div>

    <?php elseif($filter_class): ?>
        <div class="table-card">
            <div class="empty-state">
                <div class="empty-icon">📭</div>
                <div class="empty-title">د نمرو معلومات نشته</div>
                <div class="empty-text">د دې ټولګي لپاره هیڅ نمرې ثبت شوي ندي یا زده کوونکي نشته.</div>
            </div>
        </div>
    <?php else: ?>
        <div class="table-card">
            <div class="empty-state">
                <div class="empty-icon">📊</div>
                <div class="empty-title">د کتلو لپاره ټولګی وټاکئ</div>
                <div class="empty-text">د پورتنۍ فلټر له لارې ټولګی، شعبه او تعلیمي کال وټاکئ.</div>
            </div>
        </div>
    <?php endif; ?>

</div>

<script>
const sectionsByClass = <?php echo json_encode($sections_by_class); ?>;
const classSelect   = document.getElementById('classSelect');
const sectionSelect = document.getElementById('sectionSelect');
const subjectSelect = document.getElementById('subjectSelect');
let currentSection  = <?php echo (int)$filter_section; ?>;

function updateSections() {
    const classId = classSelect.value;
    sectionSelect.innerHTML = '<option value="">-- شعبه انتخاب کړئ --</option>';
    if (classId && sectionsByClass[classId]) {
        sectionsByClass[classId].forEach(sec => {
            const opt = document.createElement('option');
            opt.value = sec.section_id;
            opt.textContent = sec.section_name;
            if (currentSection == sec.section_id) opt.selected = true;
            sectionSelect.appendChild(opt);
        });
    }
}

// Auto-submit when class changes
classSelect.addEventListener('change', function() { 
    currentSection = 0; 
    updateSections();
    document.getElementById('filterForm').submit();
});

// Auto-submit when section changes
sectionSelect.addEventListener('change', function() {
    document.getElementById('filterForm').submit();
});

// Auto-submit when subject changes
if (subjectSelect) {
    subjectSelect.addEventListener('change', function() {
        document.getElementById('filterForm').submit();
    });
}

updateSections();
</script>
</body>
</html>