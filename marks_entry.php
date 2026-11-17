
<?php
session_start();
require_once 'database.php';
requireRole(1);

$error = '';
$success = '';

// ========== د ټولګیو، شبګو لیست ==========
$classes = $pdo->query("SELECT class_id, class_name FROM classes ORDER BY class_name")->fetchAll();

$sections_by_class = [];
$sections_data = $pdo->query("SELECT section_id, section_name, class_id FROM sections")->fetchAll();
foreach ($sections_data as $sec) {
    $sections_by_class[$sec['class_id']][] = $sec;
}

// ========== د فورم پیرامیټرې ==========
$filter_class    = isset($_POST['class_id'])     ? (int)$_POST['class_id']          : (isset($_GET['class_id'])     ? (int)$_GET['class_id']          : 0);
$filter_section  = isset($_POST['section_id'])   ? (int)$_POST['section_id']         : (isset($_GET['section_id'])   ? (int)$_GET['section_id']         : 0);
$academic_year   = isset($_POST['academic_year']) ? trim($_POST['academic_year'])      : (isset($_GET['academic_year']) ? trim($_GET['academic_year'])      : date('Y').'-'.(date('Y')+1));
$selected_subject = isset($_POST['subject_id'])   ? (int)$_POST['subject_id']         : (isset($_GET['subject_id'])   ? (int)$_GET['subject_id']         : 0);

if (isset($_GET['success']) && $_GET['success'] == 1) {
    $success = "نمرې په بریالیتوب سره ثبت او تازه شوې.";
}

// ========== امتحانونه - د teacher_grades.php سره سمون ==========
$midterm_id = null;
$final_id   = null;

$stmt = $pdo->prepare("SELECT exam_id FROM exams WHERE exam_name = 'چهارنیم میاشتنۍ' AND academic_year = ?");
$stmt->execute([$academic_year]);
$midterm_id = $stmt->fetchColumn();
if (!$midterm_id) {
    $pdo->prepare("INSERT INTO exams (exam_name, academic_year, total_marks) VALUES ('چهارنیم میاشتنۍ', ?, 40)")->execute([$academic_year]);
    $midterm_id = $pdo->lastInsertId();
}

$stmt = $pdo->prepare("SELECT exam_id FROM exams WHERE exam_name = 'کلنۍ' AND academic_year = ?");
$stmt->execute([$academic_year]);
$final_id = $stmt->fetchColumn();
if (!$final_id) {
    $pdo->prepare("INSERT INTO exams (exam_name, academic_year, total_marks) VALUES ('کلنۍ', ?, 60)")->execute([$academic_year]);
    $final_id = $pdo->lastInsertId();
}

// ========== د زده کونکو لیست ==========
$students = [];
if ($filter_class > 0 && $selected_subject > 0) {
    $query = "SELECT s.student_id, s.roll_no, u.full_name, s.father_name, c.class_name, sec.section_name
              FROM student s
              JOIN users u ON s.user_id = u.users_id
              LEFT JOIN classes c ON s.class_id = c.class_id
              LEFT JOIN sections sec ON s.section_id = sec.section_id
              WHERE s.class_id = ?";
    $params = [$filter_class];
    if ($filter_section > 0) {
        $query .= " AND s.section_id = ?";
        $params[] = $filter_section;
    }
    $query .= " ORDER BY s.roll_no";
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $students = $stmt->fetchAll();
}

// ========== نمرې ثبتول او مسلکي اپډیټ (د زوړ انډیکس له محدودیت سره عیار شوی) ==========
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_marks'])) {
    $midterm_marks = $_POST['midterm'] ?? [];
    $final_marks   = $_POST['final']   ?? [];

    try {
        $pdo->beginTransaction();
        foreach ($students as $student) {
            $student_id = $student['student_id'];
            $sec_id = $filter_section > 0 ? $filter_section : null;
            
            // د چهارنیم میاشتنۍ (Midterm) نمرو خوندي کول
            if (isset($midterm_marks[$student_id]) && $midterm_marks[$student_id] !== '') {
                $marks = (float)$midterm_marks[$student_id];
                if ($marks >= 0 && $marks <= 40) {
                    
                    $check = $pdo->prepare("SELECT COUNT(*) FROM student_marks WHERE student_id = ? AND exam_id = ?");
                    $check->execute([$student_id, $midterm_id]);
                    $exists = $check->fetchColumn();

                    if ($exists > 0) {
                        $update = $pdo->prepare("UPDATE student_marks SET obtained_marks = ?, subject_id = ?, class_id = ?, section_id = ?, academic_year = ? WHERE student_id = ? AND exam_id = ?");
                        $update->execute([$marks, $selected_subject, $filter_class, $sec_id, $academic_year, $student_id, $midterm_id]);
                    } else {
                        $insert = $pdo->prepare("INSERT INTO student_marks (student_id, exam_id, subject_id, class_id, section_id, obtained_marks, total_marks, academic_year) VALUES (?, ?, ?, ?, ?, ?, 40, ?)");
                        $insert->execute([$student_id, $midterm_id, $selected_subject, $filter_class, $sec_id, $marks, $academic_year]);
                    }
                }
            }
            
            // د کلنۍ (Final) نمرو خوندي کول
            if (isset($final_marks[$student_id]) && $final_marks[$student_id] !== '') {
                $marks = (float)$final_marks[$student_id];
                if ($marks >= 0 && $marks <= 60) {
                    
                    $check = $pdo->prepare("SELECT COUNT(*) FROM student_marks WHERE student_id = ? AND exam_id = ?");
                    $check->execute([$student_id, $final_id]);
                    $exists = $check->fetchColumn();

                    if ($exists > 0) {
                        $update = $pdo->prepare("UPDATE student_marks SET obtained_marks = ?, subject_id = ?, class_id = ?, section_id = ?, academic_year = ? WHERE student_id = ? AND exam_id = ?");
                        $update->execute([$marks, $selected_subject, $filter_class, $sec_id, $academic_year, $student_id, $final_id]);
                    } else {
                        $insert = $pdo->prepare("INSERT INTO student_marks (student_id, exam_id, subject_id, class_id, section_id, obtained_marks, total_marks, academic_year) VALUES (?, ?, ?, ?, ?, ?, 60, ?)");
                        $insert->execute([$student_id, $final_id, $selected_subject, $filter_class, $sec_id, $marks, $academic_year]);
                    }
                }
            }
        }
        $pdo->commit();
        $redirect_params = http_build_query(['class_id'=>$filter_class,'section_id'=>$filter_section,'academic_year'=>$academic_year,'subject_id'=>$selected_subject,'success'=>1]);
        header("Location: marks_entry.php?$redirect_params");
        exit;
    } catch (PDOException $e) {
        $pdo->rollBack();
        $error = "تېروتنه: " . $e->getMessage();
    }
}

// ========== موجوده نمرې (د فارم دننه د ښودلو لپاره) ==========
$existing_marks = [];
if ($filter_class > 0 && $selected_subject > 0) {
    $stmt = $pdo->prepare("SELECT student_id, exam_id, obtained_marks FROM student_marks WHERE exam_id IN (?,?) AND subject_id=? AND class_id=? AND academic_year=?");
    $stmt->execute([$midterm_id, $final_id, $selected_subject, $filter_class, $academic_year]);
    while ($row = $stmt->fetch()) {
        $existing_marks[$row['student_id']][$row['exam_id']] = $row['obtained_marks'];
    }
}

function getGrade($pct) {
    if ($pct >= 90) return ['A+','#10b981'];
    if ($pct >= 80) return ['A', '#3b82f6'];
    if ($pct >= 70) return ['B', '#6366f1'];
    if ($pct >= 60) return ['C', '#f59e0b'];
    if ($pct >= 50) return ['D', '#f97316'];
    return ['F','#ef4444'];
}
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>د نمرې ثبتول | مدیریت سیستم</title>
<link href="https://fonts.googleapis.com/css2?family=Noto+Naskh+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root {
    --navy:   #0f2a4a;
    --navy2:  #1a3d6b;
    --blue:   #2563eb;
    --blue-l: #3b82f6;
    --teal:   #0891b2;
    --teal-l: #22d3ee;
    --bg:     #f0f4f8;
    --card:   #ffffff;
    --border: #dde3ec;
    --text:   #1e293b;
    --muted:  #64748b;
    --green:  #059669;
    --red:    #dc2626;
    --shadow: 0 4px 24px rgba(15,42,74,.10);
    --shadow2: 0 2px 8px rgba(15,42,74,.07);
}
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body {
    font-family: 'Noto Naskh Arabic', serif;
    background: var(--bg);
    color: var(--text);
    min-height: 100vh;
    direction: rtl;
}

/* ===== NAVBAR ===== */
.navbar {
    background: linear-gradient(135deg, var(--navy) 0%, var(--navy2) 100%);
    padding: 0 2rem;
    height: 64px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    position: sticky;
    top: 0;
    z-index: 100;
    box-shadow: 0 2px 16px rgba(0,0,0,.25);
}
.navbar-brand {
    display: flex;
    align-items: center;
    gap: .6rem;
    color: white;
    font-size: 1.15rem;
    font-weight: 700;
    text-decoration: none;
    letter-spacing: -.01em;
}
.navbar-brand .dot {
    width: 8px; height: 8px;
    background: var(--teal-l);
    border-radius: 50%;
    display: inline-block;
}
.navbar-actions { display: flex; gap: .5rem; align-items: center; }
.btn-nav {
    padding: .4rem 1rem;
    border-radius: 8px;
    font-family: inherit;
    font-size: .82rem;
    font-weight: 600;
    cursor: pointer;
    border: none;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    transition: all .18s;
}
.btn-nav-ghost { background: rgba(255,255,255,.1); color: rgba(255,255,255,.9); }
.btn-nav-ghost:hover { background: rgba(255,255,255,.2); }
.btn-nav-danger { background: #dc2626; color: white; }
.btn-nav-danger:hover { background: #b91c1c; }

/* ===== PAGE HEADER ===== */
.page-header {
    background: linear-gradient(135deg, var(--navy) 0%, var(--navy2) 60%, var(--teal) 100%);
    padding: 2.5rem 2rem 2rem;
    color: white;
    position: relative;
    overflow: hidden;
}
.page-header::after {
    content: '';
    position: absolute;
    inset: 0;
    background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.03'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
}
.page-header-inner { position: relative; z-index: 1; max-width: 1400px; margin: 0 auto; }
.page-title { font-size: 1.6rem; font-weight: 700; margin-bottom: .35rem; }
.page-subtitle { color: rgba(255,255,255,.65); font-size: .9rem; }
.page-actions { margin-top: 1.2rem; display: flex; flex-wrap: wrap; gap: .5rem; }

/* ===== BUTTONS ===== */
.btn {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    padding: .5rem 1.1rem;
    border-radius: 8px;
    font-family: inherit;
    font-size: .85rem;
    font-weight: 600;
    cursor: pointer;
    border: none;
    text-decoration: none;
    transition: all .18s;
    white-space: nowrap;
}
.btn-primary { background: var(--blue); color: white; }
.btn-primary:hover { background: #1d4ed8; transform: translateY(-1px); box-shadow: 0 4px 12px rgba(37,99,235,.35); }
.btn-secondary { background: white; color: var(--navy); border: 1.5px solid var(--border); }
.btn-secondary:hover { background: var(--bg); }
.btn-teal { background: var(--teal); color: white; }
.btn-teal:hover { background: #0e7490; }
.btn-success { background: var(--green); color: white; }
.btn-success:hover { background: #047857; }
.btn-outline-white { background: rgba(255,255,255,.15); color: white; border: 1.5px solid rgba(255,255,255,.35); }
.btn-outline-white:hover { background: rgba(255,255,255,.25); }
.btn-lg { padding: .7rem 1.6rem; font-size: .95rem; border-radius: 10px; }
.btn:disabled { opacity: .5; cursor: default; pointer-events: none; }

/* ===== CONTAINER ===== */
.container { max-width: 1400px; margin: 0 auto; padding: 2rem; }

/* ===== ALERTS ===== */
.alert {
    display: flex;
    align-items: center;
    gap: .75rem;
    padding: .9rem 1.2rem;
    border-radius: 10px;
    font-size: .9rem;
    font-weight: 500;
    margin-bottom: 1.25rem;
}
.alert-success { background: #d1fae5; color: #065f46; border: 1px solid #6ee7b7; }
.alert-danger   { background: #fee2e2; color: #7f1d1d; border: 1px solid #fca5a5; }
.alert-info     { background: #e0f2fe; color: #0c4a6e; border: 1px solid #7dd3fc; }
.alert-warning  { background: #fef9c3; color: #713f12; border: 1px solid #fde047; }
.alert-icon { font-size: 1.1rem; flex-shrink: 0; }

/* ===== FILTER CARD ===== */
.filter-card {
    background: var(--card);
    border-radius: 16px;
    padding: 1.5rem;
    box-shadow: var(--shadow2);
    border: 1px solid var(--border);
    margin-bottom: 1.5rem;
}
.filter-card-title {
    font-size: .8rem;
    font-weight: 700;
    color: var(--muted);
    text-transform: uppercase;
    letter-spacing: .06em;
    margin-bottom: 1rem;
    padding-bottom: .6rem;
    border-bottom: 1px solid var(--border);
}
.filter-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 1rem;
    align-items: end;
}
.form-group label {
    display: block;
    font-size: .8rem;
    font-weight: 600;
    color: var(--muted);
    margin-bottom: .4rem;
}
.form-control {
    width: 100%;
    padding: .55rem .85rem;
    border: 1.5px solid var(--border);
    border-radius: 9px;
    font-family: inherit;
    font-size: .88rem;
    color: var(--text);
    background: white;
    transition: border-color .15s, box-shadow .15s;
    appearance: none;
    -webkit-appearance: none;
}
.form-control:focus {
    outline: none;
    border-color: var(--blue-l);
    box-shadow: 0 0 0 3px rgba(59,130,246,.15);
}
select.form-control {
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%2364748b'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: left .6rem center;
    background-size: 16px;
    padding-left: 2rem;
}
.filter-actions { display: flex; gap: .5rem; }

/* ===== TABLE CARD ===== */
.table-card {
    background: var(--card);
    border-radius: 16px;
    box-shadow: var(--shadow);
    border: 1px solid var(--border);
    overflow: hidden;
}
.table-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 1.1rem 1.5rem;
    background: linear-gradient(135deg, var(--navy), var(--navy2));
    color: white;
}
.table-card-title {
    font-size: 1rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: .5rem;
}
.student-count {
    background: rgba(255,255,255,.2);
    padding: .25rem .7rem;
    border-radius: 20px;
    font-size: .78rem;
    font-weight: 600;
}

/* ===== TABLE ===== */
.table-wrapper { overflow-x: auto; }
table {
    width: 100%;
    border-collapse: collapse;
    font-size: .875rem;
}
thead th {
    background: #f8fafc;
    color: var(--muted);
    font-size: .75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .05em;
    padding: .75rem 1rem;
    border-bottom: 2px solid var(--border);
    white-space: nowrap;
    text-align: right;
}
thead th:first-child { width: 50px; text-align: center; }
tbody tr {
    border-bottom: 1px solid #f1f5f9;
    transition: background .12s;
}
tbody tr:hover { background: #f8faff; }
tbody tr:last-child { border-bottom: none; }
td {
    padding: .8rem 1rem;
    vertical-align: middle;
}
td:first-child { text-align: center; color: var(--muted); font-size: .8rem; font-weight: 600; }

/* ===== STUDENT CELL ===== */
.student-name { font-weight: 600; color: var(--text); font-size: .9rem; }
.roll-tag {
    display: inline-block;
    background: #e0e7ff;
    color: #3730a3;
    font-size: .7rem;
    font-weight: 700;
    padding: .1rem .45rem;
    border-radius: 6px;
    margin-right: .3rem;
}
.father-name { color: var(--muted); font-size: .82rem; }

/* ===== CLASS/SECTION BADGE ===== */
.class-badge {
    background: #f0f9ff;
    color: #0369a1;
    border: 1px solid #bae6fd;
    padding: .25rem .6rem;
    border-radius: 20px;
    font-size: .78rem;
    font-weight: 600;
    white-space: nowrap;
}

/* ===== MARKS INPUT ===== */
.marks-wrap { display: flex; align-items: center; gap: .4rem; }
.marks-input {
    width: 84px;
    padding: .45rem .6rem;
    border: 2px solid var(--border);
    border-radius: 8px;
    font-family: inherit;
    font-size: .88rem;
    font-weight: 600;
    text-align: center;
    color: var(--text);
    transition: border-color .15s, box-shadow .15s;
    background: white;
}
.marks-input:focus {
    outline: none;
    border-color: var(--blue-l);
    box-shadow: 0 0 0 3px rgba(59,130,246,.15);
}
.marks-max {
    font-size: .72rem;
    color: var(--muted);
    font-weight: 600;
    white-space: nowrap;
}

/* ===== TOTAL DISPLAY ===== */
.total-display {
    font-size: 1.05rem;
    font-weight: 700;
    color: var(--navy);
    min-width: 40px;
    text-align: center;
}

/* ===== GRADE BADGE ===== */
.grade-badge {
    display: inline-block;
    width: 36px;
    height: 36px;
    line-height: 36px;
    text-align: center;
    border-radius: 50%;
    font-weight: 800;
    font-size: .85rem;
    color: white;
}

/* ===== PASS/FAIL ===== */
.status-badge {
    display: inline-flex;
    align-items: center;
    gap: .3rem;
    padding: .3rem .8rem;
    border-radius: 20px;
    font-size: .8rem;
    font-weight: 700;
}
.pass  { background: #d1fae5; color: #065f46; }
.fail  { background: #fee2e2; color: #7f1d1d; }

/* ===== TABLE FOOTER ===== */
.table-footer {
    padding: 1.2rem 1.5rem;
    background: #f8fafc;
    border-top: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 1rem;
}
.save-hint {
    font-size: .8rem;
    color: var(--muted);
    display: flex;
    align-items: center;
    gap: .4rem;
}

/* ===== EMPTY STATE ===== */
.empty-state {
    text-align: center;
    padding: 3.5rem 2rem;
    color: var(--muted);
}
.empty-icon { font-size: 3rem; margin-bottom: 1rem; opacity: .4; }
.empty-title { font-size: 1rem; font-weight: 600; color: var(--text); margin-bottom: .4rem; }
.empty-text { font-size: .85rem; }

/* ===== RESPONSIVE ===== */
@media (max-width: 768px) {
    .container { padding: 1rem; }
    .filter-grid { grid-template-columns: 1fr 1fr; }
    .page-header { padding: 1.5rem 1rem; }
}
</style>
</head>
<body>

<nav class="navbar">
    <a class="navbar-brand" href="admin_dashboard.php">
        <span class="dot"></span>
        اډمین پینل
    </a>
    <div class="navbar-actions">
        <a href="students.php"   class="btn-nav btn-nav-ghost">👥 زده کونکي</a>
        <a href="marks_view.php" class="btn-nav btn-nav-ghost">👁 لیدنه</a>
        <a href="logout.php"     class="btn-nav btn-nav-danger">⏏ وتل</a>
    </div>
</nav>

<div class="page-header">
    <div class="page-header-inner">
        <div class="page-title">✏️ د نمرو ثبتول</div>
        <div class="page-subtitle">چهارنیم میاشتنۍ (۴۰) + کلنۍ (۶۰) = ټولټال ۱۰۰ نمرې</div>
        <div class="page-actions">
            <a href="students.php" class="btn btn-outline-white">👥 زده کونکو لیست</a>
            <a href="marks_view.php" class="btn btn-outline-white">📊 د نمرو لیدنه</a>
            <?php if ($filter_class > 0 && $selected_subject > 0): ?>
                <form method="POST" action="marks_view.php" style="display:inline;">
                    <input type="hidden" name="class_id"      value="<?=$filter_class?>">
                    <input type="hidden" name="section_id"    value="<?=$filter_section?>">
                    <input type="hidden" name="academic_year" value="<?=htmlspecialchars($academic_year)?>">
                    <button type="submit" class="btn btn-teal">📋 ټولې نمرې وګورئ</button>
                </form>
            <?php else: ?>
                <button class="btn btn-teal" disabled>📋 ټولې نمرې وګورئ</button>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="container">

    <?php if ($error): ?>
        <div class="alert alert-danger"><span class="alert-icon">⚠️</span><?=htmlspecialchars($error)?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success"><span class="alert-icon">✅</span><?=htmlspecialchars($success)?></div>
    <?php endif; ?>

    <div class="filter-card">
        <div class="filter-card-title">🔎 د فلټر پیرامیټرې</div>
        <form method="POST">
            <div class="filter-grid">
                <div class="form-group">
                    <label>ټولګی</label>
                    <select name="class_id" id="classSelect" class="form-control" required>
                        <option value="">-- انتخاب کړئ --</option>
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
                    <label>تعلیمي کال</label>
                    <input type="text" name="academic_year" class="form-control"
                           value="<?=htmlspecialchars($academic_year)?>" required placeholder="1403-1404">
                </div>
                <div class="form-group">
                    <label>مضمون</label>
                    <select name="subject_id" id="subjectSelect" class="form-control" required>
                        <option value="">-- لومړی ټولګی وټاکئ --</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>&nbsp;</label>
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary">🔎 فلټر</button>
                        <a href="marks_entry.php" class="btn btn-secondary">✕ پاکول</a>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <?php if ($filter_class > 0 && $selected_subject > 0 && count($students) > 0): ?>
        <div class="table-card">
            <div class="table-card-header">
                <div class="table-card-title">
                    📝 د نمرو ثبتول
                    <span class="student-count"><?=count($students)?> زده کوونکي</span>
                </div>
            </div>
            <form method="POST">
                <input type="hidden" name="class_id"      value="<?=$filter_class?>">
                <input type="hidden" name="section_id"    value="<?=$filter_section?>">
                <input type="hidden" name="academic_year" value="<?=htmlspecialchars($academic_year)?>">
                <input type="hidden" name="subject_id"    value="<?=$selected_subject?>">
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>بشپړ نوم</th>
                                <th>د پلار نوم</th>
                                <th>ټولګی / شعبه</th>
                                <th>چهارنیم میاشتنۍ <small style="opacity:.7">/۴۰</small></th>
                                <th>کلنۍ <small style="opacity:.7">/۶۰</small></th>
                                <th>ټولټال</th>
                                <th>درجه</th>
                                <th>حالت</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $cnt = 1; foreach ($students as $s):
                                $mid_val = $existing_marks[$s['student_id']][$midterm_id] ?? 0;
                                $fin_val = $existing_marks[$s['student_id']][$final_id]   ?? 0;
                                $total   = $mid_val + $fin_val;
                                [$grade, $gradeColor] = getGrade($total);
                                $pass    = $total >= 50;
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
                                <td>
                                    <div class="marks-wrap">
                                        <input type="number" step="0.5" min="0" max="40"
                                               name="midterm[<?=$s['student_id']?>]"
                                               class="marks-input"
                                               value="<?=$mid_val?>"
                                               placeholder="۰">
                                        <span class="marks-max">/ ۴۰</span>
                                    </div>
                                </td>
                                <td>
                                    <div class="marks-wrap">
                                        <input type="number" step="0.5" min="0" max="60"
                                               name="final[<?=$s['student_id']?>]"
                                               class="marks-input"
                                               value="<?=$fin_val?>"
                                               placeholder="۰">
                                        <span class="marks-max">/ ۶۰</span>
                                    </div>
                                </td>
                                <td>
                                    <div class="total-display"><?=$total?></div>
                                </td>
                                <td>
                                    <span class="grade-badge" style="background:<?=$gradeColor?>"><?=$grade?></span>
                                </td>
                                <td>
                                    <span class="status-badge <?=$pass?'pass':'fail'?>">
                                        <?=$pass ? '✓ کامیاب' : '✗ ناکام'?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="table-footer">
                    <div class="save-hint">
                        💡 د ثبت کولو نه وروسته نمرې سمدستي تازه کیږي.
                    </div>
                    <button type="submit" name="save_marks" class="btn btn-success btn-lg">
                        💾 نمرې ثبت کړئ
                    </button>
                </div>
            </form>
        </div>

    <?php elseif ($filter_class > 0 && $selected_subject > 0 && count($students) === 0): ?>
        <div class="table-card">
            <div class="empty-state">
                <div class="empty-icon">🔍</div>
                <div class="empty-title">هیڅ زده کوونکی و نه موندل شو</div>
                <div class="empty-text">د دې ټولګي او شبګي لپاره هیڅ زده کوونکی نشته.</div>
            </div>
        </div>
    <?php elseif ($filter_class > 0 && $selected_subject == 0): ?>
        <div class="alert alert-info"><span class="alert-icon">ℹ️</span>مهرباني وکړئ لومړی مضمون وټاکئ.</div>
    <?php else: ?>
        <div class="table-card">
            <div class="empty-state">
                <div class="empty-icon">📚</div>
                <div class="empty-title">د نمرو ثبتولو لپاره فلټر وکاروئ</div>
                <div class="empty-text">ټولګی، شعبه، تعلیمي کال او مضمون وټاکئ.</div>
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
let currentSubject  = <?php echo (int)$selected_subject; ?>;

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

function updateSubjects() {
    const classId   = classSelect.value;
    const sectionId = sectionSelect.value;
    if (!classId) return;
    subjectSelect.innerHTML = '<option value="">⏳ بارول کیږي…</option>';
    fetch('get_subjects.php?class_id=' + classId + '&section_id=' + sectionId + '&teacher_id=0')
        .then(r => r.json())
        .then(data => {
            if (data.error) { subjectSelect.innerHTML = '<option value="">⚠️ خطا</option>'; return; }
            subjectSelect.innerHTML = '<option value="">-- مضمون انتخاب کړئ --</option>';
            data.forEach(sub => {
                const opt = document.createElement('option');
                opt.value = sub.subject_id;
                opt.textContent = sub.subject_name;
                if (sub.subject_id == currentSubject) opt.selected = true;
                subjectSelect.appendChild(opt);
            });
        })
        .catch(() => { subjectSelect.innerHTML = '<option value="">⚠️ خطا</option>'; });
}

classSelect.addEventListener('change', () => {
    currentSection = 0;
    currentSubject = 0;
    updateSections();
    subjectSelect.innerHTML = '<option value="">-- لومړی ټولګی وټاکئ --</option>';
});
sectionSelect.addEventListener('change', updateSubjects);
updateSections();
updateSubjects();
</script>
</body>
</html>