
<?php
session_start();
require_once 'database.php';
requireRole(1); // یوازې اډمین

$error = '';
$success = '';

// ==================== د ټولګي اضافه کول ====================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_class'])) {
    $class_name = trim($_POST['class_name']);
    if($class_name) {
        try {
            $check = $pdo->prepare("SELECT COUNT(*) FROM classes WHERE class_name = ?");
            $check->execute([$class_name]);
            if($check->fetchColumn() > 0) {
                $error = "دا ټولګی دمخه شتون لري!";
            } else {
                $pdo->prepare("INSERT INTO classes (class_name) VALUES (?)")->execute([$class_name]);
                $_SESSION['success'] = "ټولګی اضافه شو!";
                header("Location: assign_teacher_subject.php");
                exit();
            }
        } catch(PDOException $e) {
            $error = "تېروتنه: " . $e->getMessage();
        }
    } else {
        $error = "مهرباني وکړئ د ټولګي نوم وليکئ!";
    }
}

// ==================== د شبغي اضافه کول ====================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_section'])) {
    $section_name = trim($_POST['section_name']);
    $class_id = (int)$_POST['class_id'];
    if($section_name && $class_id) {
        try {
            // مخکې له دې چې اضافه شي، وګورئ چې دا شبغه د دې ټولګي لپاره دمخه شتون لري که نه
            $check = $pdo->prepare("SELECT COUNT(*) FROM sections WHERE section_name = ? AND class_id = ?");
            $check->execute([$section_name, $class_id]);
            if($check->fetchColumn() > 0) {
                $error = "دا شبغه د دې ټولګي لپاره دمخه شتون لري!";
            } else {
                $pdo->prepare("INSERT INTO sections (section_name, class_id) VALUES (?, ?)")->execute([$section_name, $class_id]);
                $_SESSION['success'] = "شبغه اضافه شوه!";
                header("Location: assign_teacher_subject.php");
                exit();
            }
        } catch(PDOException $e) {
            $error = "تېروتنه: " . $e->getMessage();
        }
    } else {
        $error = "مهرباني وکړئ د شبغي نوم او ټولګی وټاکئ!";
    }
}

// ==================== د مضمون اضافه کول ====================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_subject'])) {
    $subject_name = trim($_POST['subject_name']);
    $class_id = !empty($_POST['class_id']) ? (int)$_POST['class_id'] : null;

    if(empty($subject_name)) {
        $error = "مهرباني وکړئ د مضمون نوم وليکئ!";
    } elseif(!$class_id) {
        $error = "مهرباني وکړئ ټولګی وټاکئ!";
    } else {
        try {
            $check = $pdo->prepare("SELECT COUNT(*) FROM subjects WHERE subject_name = ? AND class_id = ?");
            $check->execute([$subject_name, $class_id]);

            if($check->fetchColumn() > 0) {
                $error = "دا مضمون د دې ټولګي لپاره دمخه شتون لري!";
            } else {
                $stmt = $pdo->prepare("INSERT INTO subjects (subject_name, class_id) VALUES (?, ?)");
                $stmt->execute([$subject_name, $class_id]);

                $class_stmt = $pdo->prepare("SELECT class_name FROM classes WHERE class_id = ?");
                $class_stmt->execute([$class_id]);
                $class = $class_stmt->fetch();

                $_SESSION['success'] = "مضمون د " . $class['class_name'] . " لپاره اضافه شو!";
                header("Location: assign_teacher_subject.php");
                exit();
            }
        } catch(PDOException $e) {
            $error = "تېروتنه: " . $e->getMessage();
        }
    }
}

// ==================== د مضمون حذف کول ====================
if (isset($_GET['delete_subject']) && is_numeric($_GET['delete_subject'])) {
    $id = (int)$_GET['delete_subject'];
    try {
        $pdo->prepare("DELETE FROM subjects WHERE subject_id = ?")->execute([$id]);
        $_SESSION['success'] = "مضمون حذف شو!";
    } catch(PDOException $e) {
        $_SESSION['error'] = "حذف کول ناکام شو: " . $e->getMessage();
    }
    header("Location: assign_teacher_subject.php");
    exit();
}

// ==================== د تخصیص پروسه ====================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'assign') {
    $staff_id = (int)$_POST['staff_id'];
    $subject_id = (int)$_POST['subject_id'];
    $class_id = (int)$_POST['class_id'];
    $section_id = !empty($_POST['section_id']) ? (int)$_POST['section_id'] : null;

    if($staff_id == 0 || $subject_id == 0 || $class_id == 0) {
        $error = "مهرباني وکړئ استاد، ټولګی او مضمون وټاکئ!";
    } else {
        if($section_id === null) {
            $check = $pdo->prepare("SELECT COUNT(*) FROM subject_assignment WHERE staff_id = ? AND subject_id = ? AND class_id = ? AND section_id IS NULL");
            $check->execute([$staff_id, $subject_id, $class_id]);
        } else {
            $check = $pdo->prepare("SELECT COUNT(*) FROM subject_assignment WHERE staff_id = ? AND subject_id = ? AND class_id = ? AND section_id = ?");
            $check->execute([$staff_id, $subject_id, $class_id, $section_id]);
        }

        if($check->fetchColumn() > 0) {
            $error = "دا تخصیص دمخه شتون لري!";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO subject_assignment (staff_id, subject_id, class_id, section_id) VALUES (?, ?, ?, ?)");
                $stmt->execute([$staff_id, $subject_id, $class_id, $section_id]);
                $_SESSION['success'] = "مضمون په بریالیتوب سره استاد ته وټاکل شو!";
                header("Location: assign_teacher_subject.php");
                exit();
            } catch (PDOException $e) {
                $error = "تېروتنه: " . $e->getMessage();
            }
        }
    }
}

// ==================== د تخصیص حذفول ====================
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    try {
        $pdo->prepare("DELETE FROM subject_assignment WHERE assignment_id = ?")->execute([$id]);
        $_SESSION['success'] = "تخصیص حذف شو!";
    } catch(PDOException $e) {
        $_SESSION['error'] = "حذف کول ناکام شو: " . $e->getMessage();
    }
    header("Location: assign_teacher_subject.php");
    exit();
}

// ==================== د سیشن پیغامونه (له ریډایرکټ وروسته) ====================
if(isset($_SESSION['success'])) {
    $success = $_SESSION['success'];
    unset($_SESSION['success']);
}
if(isset($_SESSION['error'])) {
    $error = $_SESSION['error'];
    unset($_SESSION['error']);
}

// ==================== د ډیټا راوړل ====================
$classes = $pdo->query("SELECT class_id, class_name FROM classes ORDER BY class_id")->fetchAll();

// د هر ټولګي لپاره مضامین
$subjects_by_class = [];
foreach($classes as $class) {
    $stmt = $pdo->prepare("SELECT subject_id, subject_name FROM subjects WHERE class_id = ? ORDER BY subject_name");
    $stmt->execute([$class['class_id']]);
    $subjects_by_class[$class['class_id']] = $stmt->fetchAll();
}

// استادان - له قبل اضافه شوي استادان راوړل
$teachers = $pdo->query("SELECT staff_id, firstname, lastname, phone FROM staff WHERE staff_type = 'teacher' ORDER BY firstname")->fetchAll();

// شبغې
$sections_by_class = [];
$sections_data = $pdo->query("SELECT section_id, section_name, class_id FROM sections ORDER BY class_id, section_name")->fetchAll();
foreach($sections_data as $sec) {
    $sections_by_class[$sec['class_id']][] = $sec;
}

// تخصیص شوي
$assigned = $pdo->query("
    SELECT sa.assignment_id,
           CONCAT(st.firstname, ' ', st.lastname) as teacher_name,
           c.class_name,
           s.subject_name,
           sec.section_name
    FROM subject_assignment sa
    LEFT JOIN staff st ON sa.staff_id = st.staff_id
    LEFT JOIN classes c ON sa.class_id = c.class_id
    LEFT JOIN subjects s ON sa.subject_id = s.subject_id
    LEFT JOIN sections sec ON sa.section_id = sec.section_id
    ORDER BY c.class_name, st.firstname
")->fetchAll();
?>

<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>استاد ته مضمون ټاکل | اډمین</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
        }

        .navbar {
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .nav-tabs .nav-link {
            color: #1e3c72;
            font-weight: 500;
            border: none;
            padding: 12px 20px;
            transition: all 0.3s ease;
        }

        .nav-tabs .nav-link:hover {
            background: rgba(30, 60, 114, 0.1);
            border-radius: 10px 10px 0 0;
        }

        .nav-tabs .nav-link.active {
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            color: white;
            border-radius: 10px 10px 0 0;
        }

        .btn-primary {
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            border: none;
            padding: 10px 25px;
            transition: transform 0.2s ease;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #2a5298 0%, #1e3c72 100%);
            transform: translateY(-2px);
        }

        .card {
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            margin-bottom: 25px;
            border: none;
            overflow: hidden;
        }

        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-weight: bold;
            padding: 15px 20px;
        }

        .card-header.bg-primary {
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%) !important;
        }

        .card-header.bg-info {
            background: linear-gradient(135deg, #36d1dc 0%, #5b86e5 100%) !important;
        }

        .assigned-table th {
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            color: white;
            text-align: center;
            padding: 12px;
        }

        .assigned-table td {
            text-align: center;
            vertical-align: middle;
            padding: 10px;
        }

        .assigned-table tr:hover {
            background: rgba(102, 126, 234, 0.05);
        }

        .required:after {
            content: "*";
            color: red;
            margin-right: 5px;
        }

        .form-label {
            font-weight: 600;
            margin-bottom: 8px;
            color: #333;
        }

        .form-control, .form-select {
            border-radius: 8px;
            border: 1px solid #ddd;
            padding: 10px 12px;
            transition: all 0.3s ease;
        }

        .form-control:focus, .form-select:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }

        /* د هر ټولګي لپاره جلا جدول سټایل */
        .class-subjects-table {
            width: 100%;
            margin-bottom: 30px;
            border-collapse: separate;
            border-spacing: 0;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }

        .class-subjects-table thead tr {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .class-subjects-table thead th {
            padding: 15px;
            font-size: 16px;
            font-weight: bold;
            text-align: center;
            border: none;
        }

        .class-subjects-table tbody tr {
            transition: background 0.3s ease;
        }

        .class-subjects-table tbody tr:nth-child(even) {
            background: #f8f9fa;
        }

        .class-subjects-table tbody tr:hover {
            background: #e8f0fe;
        }

        .class-subjects-table tbody td {
            padding: 12px 15px;
            text-align: center;
            border-bottom: 1px solid #e0e0e0;
        }

        .class-title {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            color: white;
            padding: 12px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: inline-block;
        }

        .badge-subject {
            background: #1e3c72;
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
        }

        .alert {
            border-radius: 10px;
            border: none;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .tab-pane {
            animation: fadeIn 0.5s ease;
        }

        .teacher-info {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            padding: 10px 15px;
            border-radius: 10px;
            margin-bottom: 15px;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-dark bg-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="admin_dashboard.php">
                <i class="fas fa-school"></i> د ښوونځي مدیریت - اډمین
            </a>
            <div class="d-flex">
                <span class="text-white me-3">
                    <i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['username']); ?>
                </span>
                <a href="logout.php" class="btn btn-danger btn-sm">
                    <i class="fas fa-sign-out-alt"></i> وتل
                </a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2 class="mb-3 text-white">
            <i class="fas fa-chalkboard-user"></i> استاد ته مضمون ټاکل
        </h2>
        <a href="staff.php" class="btn btn-light mb-3">
            <i class="fas fa-arrow-right"></i> بیرته کارونکي لېست
        </a>

        <?php if($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if($success): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- ټبونه -->
        <ul class="nav nav-tabs" id="myTab" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#assign" type="button">
                    <i class="fas fa-link"></i> تخصیص
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#classes" type="button">
                    <i class="fas fa-building"></i> ټولګي
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#sections" type="button">
                    <i class="fas fa-layer-group"></i> شبغې
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#subjects" type="button">
                    <i class="fas fa-book"></i> مضامین
                </button>
            </li>
        </ul>

        <div class="tab-content pt-3">
            <!-- ټب 1: تخصیص -->
            <div class="tab-pane fade show active" id="assign">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <i class="fas fa-plus-circle"></i> نوی تخصیص - استاد ته مضمون ټاکل
                    </div>
                    <div class="card-body">
                        <!-- د استادانو شمېر او معلومات -->
                        <div class="teacher-info mb-3">
                            <i class="fas fa-users"></i>
                            د سیسټم استادان: <strong><?php echo count($teachers); ?></strong> استادان شتون لري
                        </div>

                        <form method="POST">
                            <input type="hidden" name="action" value="assign">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label required">استاد</label>
                                    <select name="staff_id" class="form-select" required>
                                        <option value="">-- استاد انتخاب کړئ --</option>
                                        <?php if(count($teachers) > 0): ?>
                                            <?php foreach($teachers as $t): ?>
                                                <option value="<?php echo $t['staff_id']; ?>">
                                                    <?php echo htmlspecialchars($t['firstname'].' '.$t['lastname']); ?>
                                                    (<?php echo htmlspecialchars($t['phone']); ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <option value="" disabled>هیڅ استاد نشته</option>
                                        <?php endif; ?>
                                    </select>
                                    <?php if(count($teachers) == 0): ?>
                                        <small class="text-danger">په سیسټم کې هیڅ استاد نشته. لطفاً لومړی استاد اضافه کړئ.</small>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label required">ټولګی</label>
                                    <select name="class_id" id="class_select_assign" class="form-select" required>
                                        <option value="">-- ټولګی انتخاب کړئ --</option>
                                        <?php foreach($classes as $c): ?>
                                            <option value="<?php echo $c['class_id']; ?>">
                                                <?php echo htmlspecialchars($c['class_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">شبغه</label>
                                    <select name="section_id" id="section_select_assign" class="form-select">
                                        <option value="">-- ټول --</option>
                                    </select>
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label required">مضمون</label>
                                    <select name="subject_id" id="subject_select_assign" class="form-select" required>
                                        <option value="">-- لومړی ټولګی وټاکئ --</option>
                                    </select>
                                </div>
                                <div class="col-12 mt-3">
                                    <button type="submit" class="btn btn-primary" <?php echo count($teachers) == 0 ? 'disabled' : ''; ?>>
                                        <i class="fas fa-save"></i> تخصیص کړئ
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card mt-3">
                    <div class="card-header bg-info text-white">
                        <i class="fas fa-list"></i> تخصیص شوي مضامین
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover assigned-table">
                                <thead>
                                    <tr>
                                        <th>استاد</th>
                                        <th>ټولګی</th>
                                        <th>شبغه</th>
                                        <th>مضمون</th>
                                        <th>عملیات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(count($assigned) > 0): ?>
                                        <?php foreach($assigned as $a): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($a['teacher_name']); ?></td>
                                            <td><?php echo htmlspecialchars($a['class_name']); ?></td>
                                            <td><?php echo htmlspecialchars($a['section_name'] ?? 'ټول'); ?></td>
                                            <td><?php echo htmlspecialchars($a['subject_name']); ?></td>
                                            <td>
                                                <a href="?delete=<?php echo $a['assignment_id']; ?>"
                                                   class="btn btn-sm btn-danger"
                                                   onclick="return confirm('آیا تاسو د حذف کولو ډاډ لرئ؟')">
                                                    <i class="fas fa-trash"></i> حذف
                                                </a>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="5" class="text-center">
                                                <i class="fas fa-info-circle"></i> هیڅ تخصیص نشته
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ټب 2: ټولګي -->
            <div class="tab-pane fade" id="classes">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <i class="fas fa-plus"></i> نوی ټولګی
                    </div>
                    <div class="card-body">
                        <form method="POST" class="row g-2">
                            <div class="col-md-6">
                                <input type="text" name="class_name" class="form-control"
                                       placeholder="د ټولګي نوم (مثال: لومړی ټولګی)" required>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" name="add_class" class="btn btn-primary">
                                    <i class="fas fa-save"></i> اضافه کړئ
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card mt-3">
                    <div class="card-header bg-info text-white">
                        <i class="fas fa-list"></i> د ټولګیو لیست
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead class="table-light">
                                    <tr>
                                        <th>شماره</th>
                                        <th>نوم</th>
                                        <th>د مضامینو شمیر</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(count($classes) > 0): ?>
                                        <?php foreach($classes as $c): ?>
                                        <tr>
                                            <td><?php echo $c['class_id']; ?></td>
                                            <td><?php echo htmlspecialchars($c['class_name']); ?></td>
                                            <td>
                                                <?php
                                                $count = count($subjects_by_class[$c['class_id']] ?? []);
                                                echo "<span class='badge bg-primary'>" . $count . " مضامین</span>";
                                                ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="3" class="text-center text-muted">
                                                <i class="fas fa-info-circle"></i> هیڅ ټولګی نشته
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ټب 3: شبغې -->
            <div class="tab-pane fade" id="sections">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <i class="fas fa-plus"></i> نوې شبغه
                    </div>
                    <div class="card-body">
                        <form method="POST" class="row g-2">
                            <div class="col-md-4">
                                <input type="text" name="section_name" class="form-control"
                                       placeholder="د شبغي نوم (مثال: الف, ب)" required>
                            </div>
                            <div class="col-md-4">
                                <select name="class_id" class="form-select" required>
                                    <option value="">ټولګی انتخاب کړئ</option>
                                    <?php foreach($classes as $c): ?>
                                        <option value="<?php echo $c['class_id']; ?>">
                                            <?php echo htmlspecialchars($c['class_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" name="add_section" class="btn btn-primary">
                                    <i class="fas fa-save"></i> اضافه کړئ
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                <div class="card mt-3">
                    <div class="card-header bg-info text-white">
                        <i class="fas fa-list"></i> د شبغو لیست
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead class="table-light">
                                    <tr><th>شبغه</th><th>ټولګی</th></tr>
                                </thead>
                                <tbody>
                                    <?php if(count($sections_data) > 0): ?>
                                        <?php
                                        // د ټولګي نوم ترلاسه کولو لپاره لیست
                                        $class_names = [];
                                        foreach($classes as $c) { $class_names[$c['class_id']] = $c['class_name']; }
                                        ?>
                                        <?php foreach($sections_data as $s): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($s['section_name']); ?></td>
                                            <td><?php echo htmlspecialchars($class_names[$s['class_id']] ?? $s['class_id']); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="2" class="text-center text-muted">
                                                <i class="fas fa-info-circle"></i> هیڅ شبغه نشته
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ټب 4: مضامین - د هر ټولګي لپاره جلا جلا جدولونه -->
            <div class="tab-pane fade" id="subjects">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <i class="fas fa-plus"></i> نوی مضمون
                    </div>
                    <div class="card-body">
                        <form method="POST" class="row g-2">
                            <div class="col-md-4">
                                <input type="text" name="subject_name" class="form-control"
                                       placeholder="د مضمون نوم" required>
                            </div>
                            <div class="col-md-4">
                                <select name="class_id" class="form-select" required>
                                    <option value="">-- ټولګی انتخاب کړئ --</option>
                                    <?php foreach($classes as $c): ?>
                                        <option value="<?php echo $c['class_id']; ?>">
                                            <?php echo htmlspecialchars($c['class_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">مضمون به د دې ټولګي لپاره اضافه شي</small>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" name="add_subject" class="btn btn-primary">
                                    <i class="fas fa-save"></i> اضافه کړئ
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card mt-3">
                    <div class="card-header bg-info text-white">
                        <i class="fas fa-table"></i> د مضامینو لیست - د هر ټولګي لپاره جلا جدول
                    </div>
                    <div class="card-body">
                        <?php if(count($classes) > 0): ?>
                            <?php foreach($classes as $c): ?>
                                <h3 class="class-title">
                                    <i class="fas fa-graduation-cap"></i>
                                    <?php echo htmlspecialchars($c['class_name']); ?>
                                    <small class="badge-subject ms-2">
                                        <i class="fas fa-book"></i>
                                        <?php echo count($subjects_by_class[$c['class_id']] ?? []); ?> مضامین
                                    </small>
                                </h3>

                                <table class="class-subjects-table">
                                    <thead>
                                        <tr>
                                            <th style="width: 10%">#</th>
                                            <th style="width: 70%">د مضمون نوم</th>
                                            <th style="width: 20%">عملیات</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $subjects = $subjects_by_class[$c['class_id']] ?? [];
                                        if(count($subjects) > 0):
                                            $counter = 1;
                                            foreach($subjects as $sub):
                                        ?>
                                            <tr>
                                                <td><?php echo $counter++; ?></td>
                                                <td class="text-center">
                                                    <i class="fas fa-book text-primary me-2"></i>
                                                    <?php echo htmlspecialchars($sub['subject_name']); ?>
                                                </td>
                                                <td>
                                                    <a href="?delete_subject=<?php echo $sub['subject_id']; ?>"
                                                       class="btn btn-sm btn-danger"
                                                       onclick="return confirm('آیا تاسو د دې مضمون د حذف کولو ډاډ لرئ؟')">
                                                        <i class="fas fa-trash"></i> حذف
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php
                                            endforeach;
                                        else:
                                        ?>
                                            <tr>
                                                <td colspan="3" class="text-center text-muted">
                                                    <i class="fas fa-info-circle"></i>
                                                    د دې ټولګي لپاره هیڅ مضمون نشته. مهرباني وکړئ پورته فورم څخه مضمون اضافه کړئ.
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                                <br><br>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-center text-muted">
                                <i class="fas fa-info-circle"></i> هیڅ ټولګی نشته. لطفاً لومړی ټولګی اضافه کړئ.
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // د شبغو ډیټا
        const sectionsData = <?php echo json_encode($sections_by_class, JSON_UNESCAPED_UNICODE); ?>;

        // د مضامینو ډیټا د ټولګي له مخې
        const subjectsByClass = <?php
            $data = [];
            foreach($subjects_by_class as $class_id => $subs) {
                $data[$class_id] = [];
                foreach($subs as $sub) {
                    $data[$class_id][] = ['subject_id' => $sub['subject_id'], 'subject_name' => $sub['subject_name']];
                }
            }
            echo json_encode($data, JSON_UNESCAPED_UNICODE);
        ?>;

        const classSelect = document.getElementById('class_select_assign');
        const subjectSelect = document.getElementById('subject_select_assign');
        const sectionSelect = document.getElementById('section_select_assign');

        function updateSubjects(classId) {
            if(subjectSelect) {
                if(classId && subjectsByClass[classId] && subjectsByClass[classId].length > 0) {
                    subjectSelect.innerHTML = '<option value="">-- مضمون وټاکئ --</option>';
                    subjectsByClass[classId].forEach(sub => {
                        const option = document.createElement('option');
                        option.value = sub.subject_id;
                        option.textContent = sub.subject_name;
                        subjectSelect.appendChild(option);
                    });
                } else {
                    subjectSelect.innerHTML = '<option value="">-- د دې ټولګي لپاره هېڅ مضمون نشته --</option>';
                }
            }
        }

        function updateSections(classId) {
            if(sectionSelect) {
                sectionSelect.innerHTML = '<option value="">-- ټول --</option>';
                if(classId && sectionsData[classId]) {
                    sectionsData[classId].forEach(section => {
                        const option = document.createElement('option');
                        option.value = section.section_id;
                        option.textContent = section.section_name;
                        sectionSelect.appendChild(option);
                    });
                }
            }
        }

        if(classSelect) {
            classSelect.addEventListener('change', function() {
                updateSubjects(this.value);
                updateSections(this.value);
            });

            if(classSelect.value) {
                updateSubjects(classSelect.value);
                updateSections(classSelect.value);
            }
        }
    </script>
</body>
</html>