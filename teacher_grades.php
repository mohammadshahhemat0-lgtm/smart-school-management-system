<?php
// teacher_grades.php
// د ښوونځي مدیریت سیستم - د نمرو ثبتولو مسلکي پورټل (د ډله ایز ثبتولو سره)
session_start();
require_once 'database.php';

// ۱. د کارونکي د رول تایید او پالیسي (استاد = ۲)
if (!isset($_SESSION['role_id']) || (int)$_SESSION['role_id'] !== 2 || !isset($_SESSION['staff_id'])) {
    header('Location: index.php');
    exit();
}

$staff_id = (int)$_SESSION['staff_id'];
$error = '';
$success = '';

// ۲. د CSRF ټوکن تولیدول د امنیت لپاره
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ==================== د استاد د ټاکل شویو مضامینو او ټولګیو راوړل ====================
$subjects = [];
try {
    $stmt = $pdo->prepare("SELECT DISTINCT 
                                s.subject_id, 
                                s.subject_name, 
                                c.class_id, 
                                c.class_name 
                           FROM subject_assignment sa
                           INNER JOIN subjects s ON sa.subject_id = s.subject_id
                           INNER JOIN classes c ON sa.class_id = c.class_id
                           WHERE sa.staff_id = :staff_id
                           ORDER BY c.class_name, s.subject_name");
    $stmt->execute(['staff_id' => $staff_id]);
    $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($subjects)) {
        $error = "تاسو ته تر اوسه کوم مضمون یا ټولګی نه دی ټاکل شوی. له مدیر سره اړیکه ونیسئ.";
    }
} catch (PDOException $e) {
    $error = "د مضامینو په راوړلو کې تخنیکي ستونزه ده.";
    error_log("DB Error in subjects: " . $e->getMessage());
}

// ==================== د ټولو برخو راوړل (د JS لپاره) ====================
$all_sections = [];
try {
    $stmt = $pdo->query("SELECT section_id, section_name, class_id FROM sections ORDER BY class_id, section_name");
    $all_sections = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Sections fetch error: " . $e->getMessage());
}

// ==================== د فورم پیرامیټرې ====================
$selected_class_id = isset($_POST['class_id']) ? (int)$_POST['class_id'] : 0;
$selected_subject_id = isset($_POST['subject_id']) ? (int)$_POST['subject_id'] : 0;
$selected_section_id = isset($_POST['section_id']) ? (int)$_POST['section_id'] : 0;
$academic_year = isset($_POST['academic_year']) ? trim($_POST['academic_year']) : date('Y') . '-' . (date('Y') + 1);
$exam_type = isset($_POST['exam_type']) ? $_POST['exam_type'] : '';

// ==================== د زده کوونکو لیست ====================
$students = [];
if ($selected_class_id > 0 && $selected_subject_id > 0) {
    try {
        $sql = "SELECT s.student_id, s.roll_no, u.full_name, s.father_name 
                FROM student s 
                JOIN users u ON s.user_id = u.users_id 
                WHERE s.class_id = ?";
        $params = [$selected_class_id];
        if ($selected_section_id > 0) {
            $sql .= " AND s.section_id = ?";
            $params[] = $selected_section_id;
        }
        $sql .= " ORDER BY s.roll_no ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $error = "د زده کوونکو په راوړلو کې ستونزه.";
        error_log("Students fetch error: " . $e->getMessage());
    }
}

// ==================== موجوده نمرې ترلاسه کول ====================
$existing_marks = [];
if ($selected_class_id > 0 && $selected_subject_id > 0 && !empty($exam_type)) {
    try {
        $exam_stmt = $pdo->prepare("SELECT exam_id, total_marks FROM exams WHERE exam_name = ? AND academic_year = ?");
        $exam_stmt->execute([$exam_type, $academic_year]);
        $exam_data = $exam_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($exam_data) {
            $exam_id = $exam_data['exam_id'];
            $total_marks = $exam_data['total_marks'];
            
            $stmt = $pdo->prepare("SELECT student_id, obtained_marks 
                                   FROM student_marks 
                                   WHERE subject_id = ? AND class_id = ? AND exam_id = ? AND academic_year = ?");
            $stmt->execute([$selected_subject_id, $selected_class_id, $exam_id, $academic_year]);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $existing_marks[$row['student_id']] = $row['obtained_marks'];
            }
        }
    } catch (PDOException $e) {
        error_log("Existing marks fetch error: " . $e->getMessage());
    }
}

// ==================== د ډله ایز نمرې ثبتول ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'bulk_add_marks') {
    
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = "امنیتي ټوکن تایید نشو. مهرباني وکړئ فورمه بیا نوي (Refresh) کړئ.";
    } else {
        $class_id = isset($_POST['class_id']) ? (int)$_POST['class_id'] : 0;
        $subject_id = isset($_POST['subject_id']) ? (int)$_POST['subject_id'] : 0;
        $section_id = isset($_POST['section_id']) ? (int)$_POST['section_id'] : 0;
        $exam_type = isset($_POST['exam_type']) ? $_POST['exam_type'] : '';
        $academic_year = isset($_POST['academic_year']) ? trim($_POST['academic_year']) : '';
        $marks_data = isset($_POST['marks']) ? $_POST['marks'] : [];
        
        if (empty($class_id) || empty($subject_id) || empty($exam_type) || empty($academic_year) || empty($marks_data)) {
            $error = "مهرباني وکړئ ټول معلومات ډک کړئ.";
        } else {
            try {
                $pdo->beginTransaction();
                
                $exam_stmt = $pdo->prepare("SELECT exam_id, total_marks FROM exams WHERE exam_name = ? AND academic_year = ?");
                $exam_stmt->execute([$exam_type, $academic_year]);
                $exam_data = $exam_stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($exam_data) {
                    $exam_id = $exam_data['exam_id'];
                    $total_marks = $exam_data['total_marks'];
                } else {
                    $total_marks = ($exam_type === 'چهارنیم میاشتنۍ') ? 40 : 60;
                    $insert_exam = $pdo->prepare("INSERT INTO exams (exam_name, academic_year, total_marks) VALUES (?, ?, ?)");
                    $insert_exam->execute([$exam_type, $academic_year, $total_marks]);
                    $exam_id = $pdo->lastInsertId();
                }
                
                $success_count = 0;
                $error_count = 0;
                
                foreach ($marks_data as $student_id => $marks_obtained) {
                    $student_id = (int)$student_id;
                    $marks_obtained = trim($marks_obtained);
                    
                    if ($marks_obtained === '') {
                        continue;
                    }
                    
                    $marks_obtained = (float)$marks_obtained;
                    
                    if ($marks_obtained < 0 || $marks_obtained > $total_marks) {
                        $error_count++;
                        continue;
                    }
                    
                    // د زده کوونکي برخه (section) ترلاسه کول
                    $section_stmt = $pdo->prepare("SELECT section_id FROM student WHERE student_id = ?");
                    $section_stmt->execute([$student_id]);
                    $section_id_from_db = $section_stmt->fetchColumn();
                    
                    $check_stmt = $pdo->prepare("SELECT mark_id FROM student_marks 
                                                 WHERE student_id = ? AND subject_id = ? AND exam_id = ?");
                    $check_stmt->execute([$student_id, $subject_id, $exam_id]);
                    $exists = $check_stmt->fetchColumn();
                    
                    if ($exists) {
                        $update_stmt = $pdo->prepare("UPDATE student_marks 
                                                      SET obtained_marks = ?, total_marks = ?, academic_year = ? 
                                                      WHERE student_id = ? AND subject_id = ? AND exam_id = ?");
                        $update_stmt->execute([$marks_obtained, $total_marks, $academic_year, $student_id, $subject_id, $exam_id]);
                    } else {
                        $insert_stmt = $pdo->prepare("INSERT INTO student_marks 
                                                      (student_id, exam_id, class_id, section_id, subject_id, obtained_marks, total_marks, academic_year) 
                                                      VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                        $insert_stmt->execute([
                            $student_id, 
                            $exam_id, 
                            $class_id, 
                            $section_id_from_db, 
                            $subject_id, 
                            $marks_obtained, 
                            $total_marks, 
                            $academic_year
                        ]);
                    }
                    $success_count++;
                }
                
                $pdo->commit();
                
                if ($success_count > 0) {
                    $success = "د $success_count زده کوونکو نمرې په بریالیتوب سره ثبت شوې.";
                    if ($error_count > 0) {
                        $success .= " ($error_count نمرې نامعتبرې وې او ثبت نشوې.)";
                    }
                } else {
                    $error = "هیڅ نمرې ثبت نشوې. مهرباني وکړئ سمې نمرې داخل کړئ.";
                }
                
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error =  "تېروتنه:یوخل دزده کوونکونمرې شته   ";
                error_log("Bulk Insert Error: " . $e->getMessage());
            }
        }
    }
}

// ==================== د تاریخچې راوړل ====================
$history_marks = [];
try {
    $history_stmt = $pdo->prepare("SELECT 
                                        sm.mark_id, 
                                        sm.obtained_marks, 
                                        sm.total_marks, 
                                        sm.exam_id,
                                        sm.academic_year,
                                        s.roll_no, 
                                        c.class_name, 
                                        u.full_name, 
                                        sub.subject_name
                                   FROM student_marks sm
                                   JOIN student s ON sm.student_id = s.student_id
                                   JOIN classes c ON sm.class_id = c.class_id
                                   JOIN users u ON s.user_id = u.users_id
                                   JOIN subjects sub ON sm.subject_id = sub.subject_id
                                   WHERE sm.class_id IN (
                                       SELECT class_id FROM subject_assignment WHERE staff_id = ?
                                   )
                                   ORDER BY sm.mark_id DESC LIMIT 30");
    $history_stmt->execute([$staff_id]);
    $history_marks = $history_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("History fetch error: " . $e->getMessage());
}

// د نمرې درجه بندي فنکشن
function getGrade($marks, $total) {
    if ($total == 0) return ['N/A', '#94a3b8'];
    $pct = ($marks / $total) * 100;
    if ($pct >= 90) return ['A+', '#10b981'];
    if ($pct >= 80) return ['A', '#3b82f6'];
    if ($pct >= 70) return ['B', '#6366f1'];
    if ($pct >= 60) return ['C', '#f59e0b'];
    if ($pct >= 50) return ['D', '#f97316'];
    return ['F', '#ef4444'];
}
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>د استاد پورټل - د نمرو مدیریت (ډله ایز)</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Noto+Pashto:wght@400;500;700&display=swap');
        body { background-color: #f4f6f9; font-family: 'Noto Pashto', 'Segoe UI', Tahoma, sans-serif; }
        .gradient-card { border: none; border-radius: 15px; box-shadow: 0 8px 20px rgba(0,0,0,0.06); background: #ffffff; }
        .form-label { font-weight: 600; color: #2c3e66; }
        .table thead th { background-color: #f8f9fa; font-weight: 600; color: #495057; white-space: nowrap; }
        .dir-ltr { direction: ltr; }
        .marks-input { width: 100px; text-align: center; }
        .grade-badge { display: inline-block; padding: 2px 10px; border-radius: 20px; color: white; font-weight: 600; font-size: 0.85rem; }
        .student-row:hover { background-color: #f8f9fa; }
        .bulk-actions { background: #f8f9fa; padding: 15px; border-radius: 10px; margin-bottom: 15px; }
        .status-badge { padding: 3px 12px; border-radius: 20px; font-size: 0.8rem; font-weight: 600; }
        .status-entered { background: #d1fae5; color: #065f46; }
        .status-not-entered { background: #fee2e2; color: #7f1d1d; }
    </style>
</head>
<body>

<nav class="navbar navbar-dark bg-dark sticky-top shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="teacher_dashboard.php">
            <i class="fas fa-chalkboard-user me-2"></i> د ښوونځي مدیریت سیسټم <span class="badge bg-info fs-6 ms-2">استاد</span>
        </a>
        <div class="d-flex align-items-center">
            <span class="text-light me-3 d-none d-sm-inline"><i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($_SESSION['username'] ?? 'استاد'); ?></span>
            <a href="logout.php" class="btn btn-danger btn-sm px-3"><i class="fas fa-sign-out-alt"></i> وتل</a>
        </div>
    </div>
</nav>

<div class="container mt-4 mb-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h2 class="fw-bold text-dark fs-3"><i class="fas fa-pen-ruler text-primary me-2"></i> د نمرو ثبتولو پورټل (ډله ایز)</h2>
            <small class="text-muted">د ټولو زده کوونکو لپاره په یوځل کې نمرې ثبت کړئ</small>
        </div>
        <a href="teacher_dashboard.php" class="btn btn-outline-secondary px-4"><i class="fas fa-arrow-right me-1"></i> بیرته داشبورډ</a>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger border-0 shadow-sm d-flex align-items-center" role="alert">
            <i class="fas fa-exclamation-triangle fs-4 me-3"></i> <div><?php echo htmlspecialchars($error); ?></div>
        </div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success border-0 shadow-sm d-flex align-items-center" role="alert">
            <i class="fas fa-check-circle fs-4 me-3"></i> <div><?php echo htmlspecialchars($success); ?></div>
        </div>
    <?php endif; ?>

    <!-- د فلټر فورمه -->
    <div class="card gradient-card mb-4">
        <div class="card-header bg-primary text-white py-3 fw-bold fs-5">
            <i class="fas fa-filter me-2"></i> د مضمون او ټولګي انتخاب
        </div>
        <div class="card-body p-4">
            <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" id="filterForm">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label"><i class="fas fa-book-open me-1"></i> مضمون او ټولګی</label>
                        <select name="subject_id" id="subject_select" class="form-select form-select-lg" required>
                            <option value="">--- انتخاب کړئ ---</option>
                            <?php foreach ($subjects as $sub): ?>
                                <option value="<?php echo $sub['subject_id']; ?>" data-class-id="<?php echo $sub['class_id']; ?>"
                                    <?php echo ($selected_subject_id == $sub['subject_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($sub['class_name'] . ' - ' . $sub['subject_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="hidden" name="class_id" id="class_id_hidden" value="<?php echo $selected_class_id; ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label"><i class="fas fa-layer-group me-1"></i> برخه</label>
                        <select name="section_id" id="section_select" class="form-select form-select-lg">
                            <option value="">ټولې برخې</option>
                            <!-- د JS له لارې به ډک شي -->
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label"><i class="fas fa-calendar-alt me-1"></i> ازموینه</label>
                        <select name="exam_type" id="exam_type" class="form-select form-select-lg" required>
                            <option value="">--- انتخاب کړئ ---</option>
                            <option value="چهارنیم میاشتنۍ" <?php echo ($exam_type == 'چهارنیم میاشتنۍ') ? 'selected' : ''; ?>>چهارنیم میاشتنۍ (۴۰ نمرې)</option>
                            <option value="کلنۍ" <?php echo ($exam_type == 'کلنۍ') ? 'selected' : ''; ?>>کلنۍ / سلنه (۶۰ نمرې)</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label"><i class="fas fa-business-time me-1"></i> تعلیمي کال</label>
                        <input type="text" name="academic_year" class="form-control form-control-lg text-center" 
                               value="<?php echo htmlspecialchars($academic_year); ?>" placeholder="مثلا: ۱۴۰۳-۱۴۰۴" required>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary btn-lg w-100">
                            <i class="fas fa-search me-2"></i> وښایه
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- د زده کوونکو لیست او د نمرې ثبتولو فورمه -->
    <?php if (!empty($students) && $selected_class_id > 0 && $selected_subject_id > 0 && !empty($exam_type)): ?>
        <div class="card gradient-card">
            <div class="card-header bg-success text-white py-3 fw-bold fs-5 d-flex justify-content-between align-items-center">
                <span><i class="fas fa-users me-2"></i> د زده کوونکو لیست - <?php echo count($students); ?> تنه</span>
                <span class="badge bg-light text-dark fs-6">
                    <i class="fas fa-info-circle me-1"></i> 
                    <?php echo ($exam_type == 'چهارنیم میاشتنۍ') ? 'چهارنیم میاشتنۍ (۴۰ نمرې)' : 'کلنۍ (۶۰ نمرې)'; ?>
                </span>
            </div>
            <div class="card-body p-0">
                <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" id="marksForm">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="bulk_add_marks">
                    <input type="hidden" name="class_id" value="<?php echo $selected_class_id; ?>">
                    <input type="hidden" name="subject_id" value="<?php echo $selected_subject_id; ?>">
                    <input type="hidden" name="section_id" value="<?php echo $selected_section_id; ?>">
                    <input type="hidden" name="exam_type" value="<?php echo htmlspecialchars($exam_type); ?>">
                    <input type="hidden" name="academic_year" value="<?php echo htmlspecialchars($academic_year); ?>">

                    <div class="bulk-actions">
                        <div class="row align-items-center">
                            <div class="col-md-6">
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="fillAllMarks(0)">
                                    <i class="fas fa-undo me-1"></i> ټول ۰ کړئ
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="fillAllMarks(20)">
                                    <i class="fas fa-edit me-1"></i> ټول ۲۰ کړئ
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="fillAllMarks(30)">
                                    <i class="fas fa-edit me-1"></i> ټول ۳۰ کړئ
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="fillAllMarks(40)">
                                    <i class="fas fa-edit me-1"></i> ټول ۴۰ کړئ
                                </button>
                                <?php if ($exam_type == 'کلنۍ'): ?>
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="fillAllMarks(50)">
                                    <i class="fas fa-edit me-1"></i> ټول ۵۰ کړئ
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="fillAllMarks(60)">
                                    <i class="fas fa-edit me-1"></i> ټول ۶۰ کړئ
                                </button>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-6 text-md-end">
                                <button type="submit" class="btn btn-success btn-lg px-5">
                                    <i class="fas fa-save me-2"></i> ټولې نمرې ثبت کړئ
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th style="width: 50px;">#</th>
                                    <th>د نومبر شمېره</th>
                                    <th>بشپړ نوم</th>
                                    <th>د پلار نوم</th>
                                    <th style="text-align: center; min-width: 150px;">
                                        نمرې 
                                        <small class="text-muted">
                                            / <?php echo ($exam_type == 'چهارنیم میاشتنۍ') ? '۴۰' : '۶۰'; ?>
                                        </small>
                                    </th>
                                    <th style="text-align: center;">درجه</th>
                                    <th style="text-align: center;">وضعیت</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $counter = 1;
                                $total_marks = ($exam_type == 'چهارنیم میاشتنۍ') ? 40 : 60;
                                foreach ($students as $student):
                                    $student_id = $student['student_id'];
                                    $existing_mark = isset($existing_marks[$student_id]) ? $existing_marks[$student_id] : '';
                                    $grade_info = ($existing_mark !== '') ? getGrade($existing_mark, $total_marks) : ['N/A', '#94a3b8'];
                                    $has_marks = ($existing_mark !== '');
                                ?>
                                <tr class="student-row">
                                    <td><?php echo $counter++; ?></td>
                                    <td><strong><?php echo htmlspecialchars($student['roll_no']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($student['full_name']); ?></td>
                                    <td><?php echo htmlspecialchars($student['father_name']); ?></td>
                                    <td style="text-align: center;">
                                        <input type="number" step="0.5" min="0" max="<?php echo $total_marks; ?>"
                                               name="marks[<?php echo $student_id; ?>]"
                                               class="form-control marks-input d-inline-block"
                                               value="<?php echo $existing_mark; ?>"
                                               placeholder="نمره"
                                               onchange="updateRow(this, <?php echo $total_marks; ?>, <?php echo $student_id; ?>)">
                                    </td>
                                    <td style="text-align: center;">
                                        <span class="grade-badge" style="background: <?php echo $grade_info[1]; ?>;">
                                            <?php echo $grade_info[0]; ?>
                                        </span>
                                    </td>
                                    <td style="text-align: center;">
                                        <span class="status-badge <?php echo $has_marks ? 'status-entered' : 'status-not-entered'; ?>">
                                            <?php echo $has_marks ? '✅ ثبت شوی' : '❌ نه دی ثبت'; ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="card-footer bg-light py-3 d-flex justify-content-between align-items-center flex-wrap">
                        <div>
                            <span class="text-muted"><i class="fas fa-info-circle me-1"></i> ټول: <?php echo count($students); ?> زده کوونکي</span>
                            <span class="text-muted ms-3"><i class="fas fa-check-circle text-success me-1"></i> ثبت شوي: 
                                <?php 
                                $entered_count = 0;
                                foreach ($students as $s) {
                                    if (isset($existing_marks[$s['student_id']]) && $existing_marks[$s['student_id']] !== '') {
                                        $entered_count++;
                                    }
                                }
                                echo $entered_count;
                                ?>
                            </span>
                        </div>
                        <div>
                            <button type="submit" class="btn btn-success btn-lg px-5">
                                <i class="fas fa-save me-2"></i> ټولې نمرې ثبت کړئ
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    <?php elseif ($selected_class_id > 0 && $selected_subject_id > 0 && empty($students)): ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle me-2"></i>
            د دې ټولګي/برخې لپاره هیڅ زده کوونکی نشته.
        </div>
    <?php elseif ($selected_class_id > 0 && $selected_subject_id > 0 && empty($exam_type)): ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i>
            مهرباني وکړئ د ازموینې ډول وټاکئ او بیا یې وښایه.
        </div>
    <?php endif; ?>

    <!-- د تاریخچې جدول -->
    <div class="card border-0 shadow-sm mt-4">
        <div class="card-header bg-dark text-white py-3 fw-bold">
            <i class="fas fa-history me-2"></i> وروستۍ ۳۰ ثبت شوې نمرې
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-4">زده کوونکی</th>
                            <th>ټولګی</th>
                            <th>مضمون</th>
                            <th>نمرې</th>
                            <th>تعلیمي کال</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($history_marks) > 0): ?>
                            <?php foreach ($history_marks as $h): ?>
                            <tr>
                                <td class="ps-4 fw-bold"><?php echo htmlspecialchars($h['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($h['class_name']); ?></td>
                                <td><?php echo htmlspecialchars($h['subject_name']); ?></td>
                                <td class="fw-bold text-success font-monospace"><?php echo number_format($h['obtained_marks'], 2) . ' / ' . $h['total_marks']; ?></td>
                                <td><?php echo htmlspecialchars($h['academic_year']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="6" class="text-center py-4 text-muted">تر اوسه هیڅ نمرې نشته.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    // د ټولو برخو ډاټا (د PHP څخه)
    const allSections = <?php echo json_encode($all_sections); ?>;
    const selectedSection = <?php echo $selected_section_id; ?>;

    // د مضمون انتخاب بدلون - د کلاس ID او برخې تازه کول
    document.getElementById('subject_select').addEventListener('change', function() {
        const classId = this.options[this.selectedIndex].getAttribute('data-class-id');
        document.getElementById('class_id_hidden').value = classId || '';
        
        // د برخې ډراپ‌ډاون تازه کول
        const sectionSelect = document.getElementById('section_select');
        sectionSelect.innerHTML = '<option value="">ټولې برخې</option>';
        
        if (classId) {
            // د دې ټولګي پورې اړوند برخې فلټر کړئ
            const sections = allSections.filter(s => s.class_id == classId);
            sections.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.section_id;
                opt.textContent = s.section_name;
                if (selectedSection == s.section_id) {
                    opt.selected = true;
                }
                sectionSelect.appendChild(opt);
            });
        }
    });

    // د پاڼې د باریدو سره سم د برخې انتخاب تنظیم کړئ (که مخکې ټاکل شوی وي)
    document.addEventListener('DOMContentLoaded', function() {
        const subjectSelect = document.getElementById('subject_select');
        // که مخکې مضمون ټاکل شوی وي، نو د هغه کلاس پورې برخې وښایئ
        if (subjectSelect.value) {
            const event = new Event('change');
            subjectSelect.dispatchEvent(event);
        }
    });

    // د ټولو نمرې یو شان کول
    function fillAllMarks(value) {
        const inputs = document.querySelectorAll('input[name^="marks["]');
        inputs.forEach(input => {
            input.value = value;
            const event = new Event('change');
            input.dispatchEvent(event);
        });
    }

    // د نمرې داخلولو سره سم درجه او وضعیت تازه کول
    function updateRow(input, totalMarks, studentId) {
        const value = parseFloat(input.value);
        const row = input.closest('tr');
        const gradeCell = row.querySelector('.grade-badge');
        const statusCell = row.querySelector('.status-badge');
        
        if (isNaN(value) || value < 0) {
            gradeCell.textContent = 'N/A';
            gradeCell.style.background = '#94a3b8';
            statusCell.textContent = '❌ نه دی ثبت';
            statusCell.className = 'status-badge status-not-entered';
            return;
        }
        
        if (value > totalMarks) {
            input.value = totalMarks;
            alert('نمرې نشي کولی د ' + totalMarks + ' څخه زیاتې وي!');
            return;
        }
        
        const percentage = (value / totalMarks) * 100;
        let grade, color;
        if (percentage >= 90) { grade = 'A+'; color = '#10b981'; }
        else if (percentage >= 80) { grade = 'A'; color = '#3b82f6'; }
        else if (percentage >= 70) { grade = 'B'; color = '#6366f1'; }
        else if (percentage >= 60) { grade = 'C'; color = '#f59e0b'; }
        else if (percentage >= 50) { grade = 'D'; color = '#f97316'; }
        else { grade = 'F'; color = '#ef4444'; }
        
        gradeCell.textContent = grade;
        gradeCell.style.background = color;
        
        if (value >= 0) {
            statusCell.textContent = '✅ ثبت شوی';
            statusCell.className = 'status-badge status-entered';
        } else {
            statusCell.textContent = '❌ نه دی ثبت';
            statusCell.className = 'status-badge status-not-entered';
        }
    }

    // مخکې له دې چې فورمه وسپارل شي، ټول خالي ساحې پاکې کړئ
    document.getElementById('marksForm')?.addEventListener('submit', function(e) {
        const inputs = document.querySelectorAll('input[name^="marks["]');
        let hasValidMarks = false;
        
        inputs.forEach(input => {
            if (input.value.trim() !== '' && !isNaN(input.value) && parseFloat(input.value) >= 0) {
                hasValidMarks = true;
            }
        });
        
        if (!hasValidMarks) {
            e.preventDefault();
            alert('مهرباني وکړئ لږ تر لږه د یو زده کوونکي لپاره نمرې داخل کړئ.');
        }
    });

    // د پاڼې د باریدو سره سم د موجوده نمرې درجه بندي
    document.addEventListener('DOMContentLoaded', function() {
        const inputs = document.querySelectorAll('input[name^="marks["]');
        const totalMarks = <?php echo ($exam_type == 'چهارنیم میاشتنۍ') ? 40 : 60; ?>;
        inputs.forEach(input => {
            if (input.value !== '' && !isNaN(input.value)) {
                const row = input.closest('tr');
                const gradeCell = row.querySelector('.grade-badge');
                const value = parseFloat(input.value);
                const percentage = (value / totalMarks) * 100;
                let grade, color;
                if (percentage >= 90) { grade = 'A+'; color = '#10b981'; }
                else if (percentage >= 80) { grade = 'A'; color = '#3b82f6'; }
                else if (percentage >= 70) { grade = 'B'; color = '#6366f1'; }
                else if (percentage >= 60) { grade = 'C'; color = '#f59e0b'; }
                else if (percentage >= 50) { grade = 'D'; color = '#f97316'; }
                else { grade = 'F'; color = '#ef4444'; }
                gradeCell.textContent = grade;
                gradeCell.style.background = color;
            }
        });
    });
</script>

</body>
</html>