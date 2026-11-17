
<?php
session_start();
require_once 'database.php';
requireRole(2); // role_id 2 د استاد لپاره

$staff_id = $_SESSION['staff_id'];
$error = '';
$success = '';

// د استاد مضامین او اړوند ټولګي
$subjects = $pdo->prepare("SELECT ts.subject_id, s.subject_name, ts.class_id, c.class_name, ts.section_id, sec.section_name
                           FROM teacher_subjects ts
                           JOIN subjects s ON ts.subject_id = s.subject_id
                           JOIN classes c ON ts.class_id = c.class_id
                           LEFT JOIN sections sec ON ts.section_id = sec.section_id
                           WHERE ts.teacher_id = ?");
$subjects->execute([$staff_id]);
$subjects = $subjects->fetchAll();

// د ټولو امتحانونو لیست
$exams = $pdo->query("SELECT exam_id, exam_name, total_marks, academic_year FROM exam ORDER BY exam_id")->fetchAll();

// د نمرې ثبتول
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_mark'])) {
    $student_id = (int)$_POST['student_id'];
    $exam_id = (int)$_POST['exam_id'];
    $subject_id = (int)$_POST['subject_id'];
    $marks_obtained = (float)$_POST['marks_obtained'];
    $entered_by = $_SESSION['users_id'];

    // د امتحان ټول نمرې ترلاسه کول
    $exam_info = $pdo->prepare("SELECT total_marks FROM exam WHERE exam_id = ?");
    $exam_info->execute([$exam_id]);
    $total_marks = $exam_info->fetchColumn();

    if ($marks_obtained > $total_marks) {
        $error = "نمرې د ټولو نمرو څخه زیاتې دي ($total_marks).";
    } else {
        // وګورئ چې مخکې نمرې ثبت شوي؟
        $check = $pdo->prepare("SELECT mark_id FROM exam_marks WHERE student_id = ? AND exam_id = ? AND subject_id = ?");
        $check->execute([$student_id, $exam_id, $subject_id]);
        if ($check->fetch()) {
            $error = "د دې زده کونکي لپاره د دې امتحان او مضمون نمرې دمخه ثبت شوي. که وغواړئ سم یې کړئ.";
        } else {
            // درجه بندي
            $percentage = ($marks_obtained / $total_marks) * 100;
            if ($percentage >= 90) $grade = 'A+';
            elseif ($percentage >= 80) $grade = 'A';
            elseif ($percentage >= 70) $grade = 'B';
            elseif ($percentage >= 60) $grade = 'C';
            elseif ($percentage >= 50) $grade = 'D';
            else $grade = 'F';

            try {
                $stmt = $pdo->prepare("INSERT INTO exam_marks (student_id, exam_id, subject_id, marks_obtained, total_marks, grade, entered_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$student_id, $exam_id, $subject_id, $marks_obtained, $total_marks, $grade, $entered_by]);
                $success = "نمرې په بریالیتوب سره ثبت شول.";
            } catch (PDOException $e) {
                $error = "تېروتنه: " . $e->getMessage();
            }
        }
    }
}

// د فلټر لپاره: ټولګی او مضمون
$filter_subject = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : 0;
$filter_class = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;

// د زده کونکو لیست (یوازې د استاد د ټولګیو زده کونکي)
$students = [];
if ($filter_class) {
    $stmt = $pdo->prepare("SELECT s.student_id, s.roll_no, u.full_name 
                           FROM student s 
                           JOIN users u ON s.user_id = u.users_id 
                           WHERE s.class_id = ? 
                           ORDER BY s.roll_no");
    $stmt->execute([$filter_class]);
    $students = $stmt->fetchAll();
}

// د استاد لپاره د هغه د مضامینو لیست (د فلټر ډراپ‌داون لپاره)
$teacher_subject_list = $pdo->prepare("SELECT ts.subject_id, s.subject_name, ts.class_id, c.class_name
                                       FROM teacher_subjects ts
                                       JOIN subjects s ON ts.subject_id = s.subject_id
                                       JOIN classes c ON ts.class_id = c.class_id
                                       WHERE ts.teacher_id = ?");
$teacher_subject_list->execute([$staff_id]);
$teacher_subject_list = $teacher_subject_list->fetchAll();

// د استاد لخوا ثبت شوي نمرې
$my_marks = $pdo->prepare("SELECT em.*, s.roll_no, u.full_name, sub.subject_name, e.exam_name
                           FROM exam_marks em
                           JOIN student s ON em.student_id = s.student_id
                           JOIN users u ON s.user_id = u.users_id
                           JOIN subjects sub ON em.subject_id = sub.subject_id
                           JOIN exam e ON em.exam_id = e.exam_id
                           WHERE em.entered_by = ?
                           ORDER BY em.mark_id DESC");
$my_marks->execute([$_SESSION['users_id']]);
$my_marks = $my_marks->fetchAll();
?>
<!DOCTYPE html>
<html lang="ps">
<head>
    <meta charset="UTF-8">
    <title>د استاد نمرې</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <a class="navbar-brand" href="teacher_dashboard.php">استاد پینل</a>
        <a href="logout.php" class="btn btn-danger btn-sm">وتل</a>
    </div>
</nav>
<div class="container mt-4">
    <h2>د نمرې ثبتول</h2>
    <?php if($error): ?>
        <div class="alert alert-danger"><?=htmlspecialchars($error)?></div>
    <?php endif; ?>
    <?php if($success): ?>
        <div class="alert alert-success"><?=htmlspecialchars($success)?></div>
    <?php endif; ?>

    <div class="card mb-4">
        <div class="card-header bg-primary text-white">نوی نمرې ثبت کړئ</div>
        <div class="card-body">
            <form method="POST">
                <div class="row g-2">
                    <div class="col-md-3">
                        <label>مضمون</label>
                        <select name="subject_id" id="subjectSelect" class="form-control" required>
                            <option value="">-- انتخاب --</option>
                            <?php foreach($teacher_subject_list as $ts): ?>
                                <option value="<?=$ts['subject_id']?>" data-class="<?=$ts['class_id']?>"><?=$ts['subject_name']?> (ټولګی: <?=$ts['class_name']?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label>امتحان</label>
                        <select name="exam_id" class="form-control" required>
                            <?php foreach($exams as $e): ?>
                                <option value="<?=$e['exam_id']?>"><?=$e['exam_name']?> (<?=$e['total_marks']?> نمرې)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label>زده کوونکی</label>
                        <select name="student_id" id="studentSelect" class="form-control" required>
                            <option value="">لومړی مضمون وټاکئ</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label>ترلاسه شوې نمرې</label>
                        <input type="number" step="0.01" name="marks_obtained" class="form-control" required>
                    </div>
                    <div class="col-12 mt-3">
                        <button type="submit" name="add_mark" class="btn btn-primary">ثبت کړئ</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- دمخه ثبت شوي نمرې -->
    <div class="card">
        <div class="card-header bg-info text-white">ستاسو ثبت شوي نمرې</div>
        <div class="card-body">
            <table class="table table-bordered">
                <thead class="table-light">
                    <tr><th>زده کوونکی</th><th>رول نمبر</th><th>مضمون</th><th>امتحان</th><th>نمرې</th><th>درجه</th><th>نیټه</th></tr>
                </thead>
                <tbody>
                    <?php foreach($my_marks as $m): ?>
                    <tr>
                        <td><?=htmlspecialchars($m['full_name'])?>–
                        <td><?=$m['roll_no']?>–
                        <td><?=$m['subject_name']?>–
                        <td><?=$m['exam_name']?>–
                        <td><?=$m['marks_obtained']?>/<?=$m['total_marks']?>–
                        <td><?=$m['grade']?>–
                        <td><?=date('Y-m-d', strtotime($m['created_at']??$m['mark_id']))?>–
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
// د مضامینو او زده کونکو تړاو
const teacherSubjects = <?php 
    $data = [];
    foreach($teacher_subject_list as $ts) {
        $data[$ts['subject_id']] = $ts['class_id'];
    }
    echo json_encode($data);
?>;

const studentsData = <?php 
    $students_list = [];
    if($filter_class) {
        $slist = $pdo->prepare("SELECT student_id, full_name, roll_no FROM student s JOIN users u ON s.user_id=u.users_id WHERE class_id=?");
        $slist->execute([$filter_class]);
        $students_list = $slist->fetchAll();
    }
    echo json_encode($students_list);
?>;

const subjectSelect = document.getElementById('subjectSelect');
const studentSelect = document.getElementById('studentSelect');

subjectSelect.addEventListener('change', function() {
    const subjectId = this.value;
    const classId = teacherSubjects[subjectId];
    if(classId) {
        // دلته باید د ټولګي له مخې زده کونکي راوړو – د سادګۍ لپاره فورم بیا بار کړئ
        window.location.href = 'teacher_marks.php?class_id=' + classId + '&subject_id=' + subjectId;
    }
});
</script>
</body>
</html>
