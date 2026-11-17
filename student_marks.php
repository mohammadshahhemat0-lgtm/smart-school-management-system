
<?php
session_start();
require_once 'database.php';
requireRole(1);

$error = '';
$success = '';

// د ټولو ټولګیو راوړل
$classes = $pdo->query("SELECT class_id, class_name FROM classes ORDER BY class_name")->fetchAll();

// د شبګو راوړل (د JSON لپاره)
$sections_by_class = [];
$sections = $pdo->query("SELECT section_id, section_name, class_id FROM sections")->fetchAll();
foreach ($sections as $sec) {
    $sections_by_class[$sec['class_id']][] = $sec;
}

// د فلټر ارزښتونه
$filter_class = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$filter_section = isset($_GET['section_id']) ? (int)$_GET['section_id'] : 0;
$academic_year = isset($_GET['academic_year']) ? trim($_GET['academic_year']) : date('Y') . '-' . (date('Y')+1);

// د دوه امتحانونو ID راوړل (چهار نیمه او سلنه)
$midterm = $pdo->prepare("SELECT exam_id FROM exams WHERE exam_name = 'چهار نیمه' AND academic_year = ?");
$midterm->execute([$academic_year]);
$midterm_id = $midterm->fetchColumn();

$final = $pdo->prepare("SELECT exam_id FROM exams WHERE exam_name = 'سلنه' AND academic_year = ?");
$final->execute([$academic_year]);
$final_id = $final->fetchColumn();

// د زده کونکو لیست (د ټاکل شوي ټولګي او شبګي له مخې)
$students = [];
if ($filter_class > 0) {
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

// د نمرې ثبتول (POST)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_marks'])) {
    $midterm_marks = $_POST['midterm'] ?? [];
    $final_marks = $_POST['final'] ?? [];

    try {
        $pdo->beginTransaction();
        // د هر زده کونکي لپاره نمرې تازه کول (د مخکینۍ حذف او بیا داخلول)
        foreach ($students as $student) {
            $student_id = $student['student_id'];
            // د midterm لپاره
            if (isset($midterm_marks[$student_id]) && $midterm_marks[$student_id] !== '') {
                // موجوده نمره حذف کړئ که وي
                $pdo->prepare("DELETE FROM student_marks WHERE student_id = ? AND exam_id = ?")->execute([$student_id, $midterm_id]);
                // نوی نمره داخل کړئ
                $marks = (float)$midterm_marks[$student_id];
                if ($marks >= 0 && $marks <= 40) {
                    $pdo->prepare("INSERT INTO student_marks (student_id, exam_id, marks_obtained, entered_by) VALUES (?, ?, ?, ?)")->execute([$student_id, $midterm_id, $marks, $_SESSION['users_id']]);
                }
            }
            // د final لپاره
            if (isset($final_marks[$student_id]) && $final_marks[$student_id] !== '') {
                $pdo->prepare("DELETE FROM student_marks WHERE student_id = ? AND exam_id = ?")->execute([$student_id, $final_id]);
                $marks = (float)$final_marks[$student_id];
                if ($marks >= 0 && $marks <= 60) {
                    $pdo->prepare("INSERT INTO student_marks (student_id, exam_id, marks_obtained, entered_by) VALUES (?, ?, ?, ?)")->execute([$student_id, $final_id, $marks, $_SESSION['users_id']]);
                }
            }
        }
        $pdo->commit();
        $success = "نمرې په بریالیتوب سره ثبت شوې.";
    } catch (PDOException $e) {
        $pdo->rollBack();
        $error = "تېروتنه: " . $e->getMessage();
    }
}

// د موجوده نمرې راوړل (د فورم ډکولو لپاره)
$existing_marks = [];
if ($filter_class > 0 && $midterm_id && $final_id) {
    $stmt = $pdo->prepare("SELECT student_id, exam_id, marks_obtained FROM student_marks WHERE exam_id IN (?, ?)");
    $stmt->execute([$midterm_id, $final_id]);
    while ($row = $stmt->fetch()) {
        $existing_marks[$row['student_id']][$row['exam_id']] = $row['marks_obtained'];
    }
}
?>
<!DOCTYPE html>
<html lang="ps">
<head>
    <meta charset="UTF-8">
    <title>د نمرې ورکول | اډمین</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body{background:#f4f6f9;font-family:'Poppins',sans-serif;}
        .card{border-radius:20px;}
        .btn-primary{background:#1e3c72;}
        .table th{background:#1e3c72;color:white;}
        .marks-input{width:100px;text-align:center;}
    </style>
</head>
<body>
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <a class="navbar-brand" href="admin_dashboard.php">اډمین پینل</a>
        <a href="logout.php" class="btn btn-danger btn-sm">وتل</a>
    </div>
</nav>

<div class="container mt-4">
    <h2><i class="fas fa-pen-alt"></i> د نمرې ورکول (۴۰ نمرې / ۶۰ نمرې)</h2>
    <a href="admin_dashboard.php" class="btn btn-secondary mb-3">بیرته</a>

    <?php if($error): ?>
        <div class="alert alert-danger"><?=htmlspecialchars($error)?></div>
    <?php endif; ?>
    <?php if($success): ?>
        <div class="alert alert-success"><?=htmlspecialchars($success)?></div>
    <?php endif; ?>

    <!-- د فلټر فورم -->
    <div class="card p-3 mb-4">
        <form method="GET" class="row g-2">
            <div class="col-md-3">
                <label>ټولګی</label>
                <select name="class_id" id="classSelect" class="form-control" required>
                    <option value="">-- انتخاب --</option>
                    <?php foreach($classes as $c): ?>
                        <option value="<?=$c['class_id']?>" <?=($filter_class==$c['class_id'])?'selected':''?>><?=$c['class_name']?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label>شعبه</label>
                <select name="section_id" id="sectionSelect" class="form-control">
                    <option value="">-- لومړی ټولګی وټاکئ --</option>
                </select>
            </div>
            <div class="col-md-3">
                <label>تعلیمي کال</label>
                <input type="text" name="academic_year" class="form-control" value="<?=htmlspecialchars($academic_year)?>" required>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-primary">ښکاره کړئ</button>
                <?php if($filter_class): ?>
                    <a href="marks_entry.php" class="btn btn-secondary ms-2">پاکول</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <?php if($filter_class > 0 && count($students) > 0): ?>
        <div class="card">
            <div class="card-header bg-primary text-white">د نمرې ثبتول</div>
            <div class="card-body p-0">
                <form method="POST">
                    <div class="table-responsive">
                        <table class="table table-bordered mb-0">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>بشپړ نوم</th>
                                    <th>د پلار نوم</th>
                                    <th>ټولګی</th>
                                    <th>شعبه</th>
                                    <th>چهار نیمه (۴۰ نمرې)</th>
                                    <th>سلنه (۶۰ نمرې)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $cnt=1; foreach($students as $s): ?>
                                <tr>
                                    <td><?=$cnt++?>–
                                    <td><?=htmlspecialchars($s['full_name'])?> (رول: <?=$s['roll_no']?>)–
                                    <td><?=htmlspecialchars($s['father_name'])?>–
                                    <td><?=htmlspecialchars($s['class_name'])?>–
                                    <td><?=htmlspecialchars($s['section_name'])?>–
                                    <td>
                                        <input type="number" step="0.5" name="midterm[<?=$s['student_id']?>]" class="form-control marks-input" placeholder="نمرې" value="<?=isset($existing_marks[$s['student_id']][$midterm_id]) ? $existing_marks[$s['student_id']][$midterm_id] : ''?>" min="0" max="40">
                                     –
                                    <td>
                                        <input type="number" step="0.5" name="final[<?=$s['student_id']?>]" class="form-control marks-input" placeholder="نمرې" value="<?=isset($existing_marks[$s['student_id']][$final_id]) ? $existing_marks[$s['student_id']][$final_id] : ''?>" min="0" max="60">
                                     –
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="text-center p-3">
                        <button type="submit" name="save_marks" class="btn btn-primary">نمرې ثبت کړئ</button>
                    </div>
                </form>
            </div>
        </div>
    <?php elseif($filter_class > 0 && count($students)==0): ?>
        <div class="alert alert-warning">د دې ټولګي او شبګي لپاره هیڅ زده کوونکی نشته.</div>
    <?php else: ?>
        <div class="alert alert-info">مهرباني وکړئ لومړی ټولګی او شبګه وټاکئ.</div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// د شبګو ډاټا د PHP څخه JSON ته
const sectionsByClass = <?php echo json_encode($sections_by_class); ?>;
const classSelect = document.getElementById('classSelect');
const sectionSelect = document.getElementById('sectionSelect');
const currentSection = <?php echo $filter_section; ?>;

function updateSections() {
    const classId = classSelect.value;
    sectionSelect.innerHTML = '<option value="">-- لومړی ټولګی وټاکئ --</option>';
    if (classId && sectionsByClass[classId]) {
        sectionsByClass[classId].forEach(sec => {
            const option = document.createElement('option');
            option.value = sec.section_id;
            option.textContent = sec.section_name;
            if (currentSection == sec.section_id) option.selected = true;
            sectionSelect.appendChild(option);
        });
    }
}
classSelect.addEventListener('change', updateSections);
updateSections();
</script>
</body>
</html>