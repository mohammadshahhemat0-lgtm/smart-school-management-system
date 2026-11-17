
<?php
// subject_assignment.php
session_start();
require_once 'database.php';

// =============================================
// FETCH DATA FROM YOUR DATABASE TABLES
// =============================================

// Get all classes
$classesStmt = $pdo->query("SELECT class_id, class_name FROM classes ORDER BY class_name");
$classes = $classesStmt->fetchAll(PDO::FETCH_ASSOC);

// Get all sections with class info
$sectionsStmt = $pdo->query("
    SELECT s.section_id, s.section_name, s.class_id, c.class_name 
    FROM sections s 
    JOIN classes c ON s.class_id = c.class_id 
    ORDER BY c.class_name, s.section_name
");
$sections = $sectionsStmt->fetchAll(PDO::FETCH_ASSOC);

// Get all teachers
$teachersStmt = $pdo->query("SELECT teacher_id, teacher_name FROM teachers ORDER BY teacher_name");
$teachers = $teachersStmt->fetchAll(PDO::FETCH_ASSOC);

// Get all subjects
$subjectsStmt = $pdo->query("SELECT subject_id, subject_name FROM subjects ORDER BY subject_name");
$subjects = $subjectsStmt->fetchAll(PDO::FETCH_ASSOC);

// Get all days
$daysStmt = $pdo->query("SELECT day_id, day_name FROM days ORDER BY day_id");
$days = $daysStmt->fetchAll(PDO::FETCH_ASSOC);

// =============================================
// GET FILTER PARAMETERS
// =============================================
$filter_class = isset($_GET['class_id']) ? (int)$_GET['class_id'] : null;
$filter_section = isset($_GET['section_id']) ? (int)$_GET['section_id'] : null;
$filter_day = isset($_GET['day_id']) ? (int)$_GET['day_id'] : null;

// =============================================
// FETCH TIMETABLE DATA
// =============================================
function getTimetableData($pdo, $class_id = null, $section_id = null, $day_id = null) {
    try {
        $sql = "
            SELECT 
                t.timetable_id,
                t.class_id,
                t.section_id,
                t.teacher_id,
                t.subject_id,
                t.day_id,
                t.slot_id,
                t.start_time,
                t.end_time,
                t.academic_year,
                c.class_name,
                s.section_name,
                d.day_name,
                sub.subject_name,
                teach.teacher_name
            FROM timetable t
            INNER JOIN classes c ON t.class_id = c.class_id
            INNER JOIN sections s ON t.section_id = s.section_id
            INNER JOIN days d ON t.day_id = d.day_id
            LEFT JOIN subjects sub ON t.subject_id = sub.subject_id
            LEFT JOIN teachers teach ON t.teacher_id = teach.teacher_id
            WHERE t.academic_year = '1404'
        ";
        
        $params = [];
        
        if ($class_id) {
            $sql .= " AND t.class_id = ?";
            $params[] = $class_id;
        }
        
        if ($section_id) {
            $sql .= " AND t.section_id = ?";
            $params[] = $section_id;
        }
        
        if ($day_id) {
            $sql .= " AND t.day_id = ?";
            $params[] = $day_id;
        }
        
        $sql .= " ORDER BY c.class_name, s.section_name, t.day_id, t.slot_id";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

// Get timetable data
$timetableData = getTimetableData($pdo, $filter_class, $filter_section, $filter_day);

// Organize data by class and section
function organizeTimetableData($data) {
    $organized = [];
    
    foreach ($data as $row) {
        $key = $row['class_id'] . '_' . $row['section_id'];
        
        if (!isset($organized[$key])) {
            $organized[$key] = [
                'class_id' => $row['class_id'],
                'class_name' => $row['class_name'],
                'section_id' => $row['section_id'],
                'section_name' => $row['section_name'],
                'entries' => []
            ];
        }
        
        $organized[$key]['entries'][] = $row;
    }
    
    return $organized;
}

$organizedData = organizeTimetableData($timetableData);

// =============================================
// HANDLE AJAX REQUESTS
// =============================================
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    // Add new subject
    if ($_POST['action'] === 'add_subject') {
        $subject_name = trim($_POST['subject_name']);
        
        if (empty($subject_name)) {
            echo json_encode([
                'success' => false,
                'message' => 'لطفاً د مضمون نوم وليکئ'
            ]);
            exit;
        }
        
        try {
            // Check if subject already exists
            $checkStmt = $pdo->prepare("SELECT subject_id FROM subjects WHERE subject_name = ?");
            $checkStmt->execute([$subject_name]);
            $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);
            
            if ($existing) {
                echo json_encode([
                    'success' => false,
                    'message' => 'دا مضمون دمخه شتون لري'
                ]);
                exit;
            }
            
            // Insert new subject
            $insertStmt = $pdo->prepare("INSERT INTO subjects (subject_name) VALUES (?)");
            $insertStmt->execute([$subject_name]);
            $subject_id = $pdo->lastInsertId();
            
            echo json_encode([
                'success' => true,
                'message' => 'مضمون اضافه شو',
                'subject_id' => $subject_id,
                'subject_name' => $subject_name
            ]);
            
        } catch (PDOException $e) {
            echo json_encode([
                'success' => false,
                'message' => 'Database error: ' . $e->getMessage()
            ]);
        }
        exit;
    }
    
    // Add new teacher
    if ($_POST['action'] === 'add_teacher') {
        $teacher_name = trim($_POST['teacher_name']);
        
        if (empty($teacher_name)) {
            echo json_encode([
                'success' => false,
                'message' => 'لطفاً د ښوونکي نوم وليکئ'
            ]);
            exit;
        }
        
        try {
            // Check if teacher already exists
            $checkStmt = $pdo->prepare("SELECT teacher_id FROM teachers WHERE teacher_name = ?");
            $checkStmt->execute([$teacher_name]);
            $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);
            
            if ($existing) {
                echo json_encode([
                    'success' => false,
                    'message' => 'دا ښوونکی دمخه شتون لري'
                ]);
                exit;
            }
            
            // Insert new teacher
            $insertStmt = $pdo->prepare("INSERT INTO teachers (teacher_name) VALUES (?)");
            $insertStmt->execute([$teacher_name]);
            $teacher_id = $pdo->lastInsertId();
            
            echo json_encode([
                'success' => true,
                'message' => 'ښوونکی اضافه شو',
                'teacher_id' => $teacher_id,
                'teacher_name' => $teacher_name
            ]);
            
        } catch (PDOException $e) {
            echo json_encode([
                'success' => false,
                'message' => 'Database error: ' . $e->getMessage()
            ]);
        }
        exit;
    }
    
    // Save/Update timetable entry
    if ($_POST['action'] === 'save_timetable') {
        $class_id = (int)$_POST['class_id'];
        $section_id = (int)$_POST['section_id'];
        $teacher_id = !empty($_POST['teacher_id']) ? (int)$_POST['teacher_id'] : null;
        $subject_id = !empty($_POST['subject_id']) ? (int)$_POST['subject_id'] : null;
        $day_id = (int)$_POST['day_id'];
        $slot_id = (int)$_POST['slot_id'];
        $start_time = !empty($_POST['start_time']) ? $_POST['start_time'] : null;
        $end_time = !empty($_POST['end_time']) ? $_POST['end_time'] : null;
        $academic_year = '1404';
        
        try {
            // Check if entry exists
            $checkStmt = $pdo->prepare("
                SELECT timetable_id 
                FROM timetable 
                WHERE class_id = ? 
                  AND section_id = ? 
                  AND day_id = ? 
                  AND slot_id = ? 
                  AND academic_year = ?
            ");
            $checkStmt->execute([$class_id, $section_id, $day_id, $slot_id, $academic_year]);
            $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);
            
            if ($existing) {
                // Update existing entry
                $updateStmt = $pdo->prepare("
                    UPDATE timetable 
                    SET teacher_id = ?,
                        subject_id = ?,
                        start_time = ?,
                        end_time = ?
                    WHERE timetable_id = ?
                ");
                $updateStmt->execute([
                    $teacher_id,
                    $subject_id,
                    $start_time,
                    $end_time,
                    $existing['timetable_id']
                ]);
                $message = "تایمټېبل تازه شو";
                $timetable_id = $existing['timetable_id'];
            } else {
                // Insert new entry
                $insertStmt = $pdo->prepare("
                    INSERT INTO timetable (
                        class_id, 
                        section_id, 
                        teacher_id, 
                        subject_id, 
                        day_id, 
                        slot_id, 
                        start_time, 
                        end_time, 
                        academic_year
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $insertStmt->execute([
                    $class_id,
                    $section_id,
                    $teacher_id,
                    $subject_id,
                    $day_id,
                    $slot_id,
                    $start_time,
                    $end_time,
                    $academic_year
                ]);
                $timetable_id = $pdo->lastInsertId();
                $message = "تایمټېبل اضافه شو";
            }
            
            echo json_encode([
                'success' => true,
                'message' => $message,
                'timetable_id' => $timetable_id
            ]);
            
        } catch (PDOException $e) {
            echo json_encode([
                'success' => false,
                'message' => 'Database error: ' . $e->getMessage()
            ]);
        }
        exit;
    }
    
    // Delete timetable entry
    if ($_POST['action'] === 'delete_timetable') {
        $timetable_id = (int)$_POST['timetable_id'];
        
        try {
            $deleteStmt = $pdo->prepare("DELETE FROM timetable WHERE timetable_id = ?");
            $deleteStmt->execute([$timetable_id]);
            
            echo json_encode([
                'success' => true,
                'message' => 'تایمټېبل حذف شو'
            ]);
        } catch (PDOException $e) {
            echo json_encode([
                'success' => false,
                'message' => 'Database error: ' . $e->getMessage()
            ]);
        }
        exit;
    }
    
    // Get sections by class for dynamic dropdown
    if ($_POST['action'] === 'get_sections') {
        $class_id = (int)$_POST['class_id'];
        
        try {
            $stmt = $pdo->prepare("
                SELECT section_id, section_name 
                FROM sections 
                WHERE class_id = ? 
                ORDER BY section_name
            ");
            $stmt->execute([$class_id]);
            $sections = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'success' => true,
                'sections' => $sections
            ]);
        } catch (PDOException $e) {
            echo json_encode([
                'success' => false,
                'message' => $e->getMessage()
            ]);
        }
        exit;
    }
}

// =============================================
// HELPER FUNCTIONS
// =============================================
function getTimeSlot($slotId) {
    $times = [
        1 => ['start' => '07:30', 'end' => '08:15'],
        2 => ['start' => '08:20', 'end' => '09:05'],
        3 => ['start' => '09:10', 'end' => '09:55'],
        4 => ['start' => '10:00', 'end' => '10:45'],
        5 => ['start' => '10:50', 'end' => '11:35'],
        6 => ['start' => '11:40', 'end' => '12:25'],
        7 => ['start' => '12:30', 'end' => '13:15']
    ];
    return $times[$slotId] ?? ['start' => '--:--', 'end' => '--:--'];
}
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت مضمونونه - د ښوونځي تایمټېبل</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root {
            --primary: #1a237e;
            --secondary: #0d47a1;
            --success: #2e7d32;
            --danger: #c62828;
            --warning: #e65100;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Arial, sans-serif;
            background: #e8eaf6;
            padding: 20px;
        }

        .main-container {
            max-width: 100%;
            background: white;
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
            padding: 20px;
        }

        .header-section {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 20px 25px;
            border-radius: 8px 8px 0 0;
            margin: -20px -20px 20px -20px;
        }

        .header-section h1 {
            font-size: 24px;
            font-weight: 700;
            margin: 0;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
        }

        .header-section .subtitle {
            font-size: 14px;
            opacity: 0.9;
            margin-top: 5px;
        }

        .controls-section {
            background: white;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
        }

        .filter-group {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
        }

        .filter-group select {
            padding: 8px 15px;
            border: 2px solid #ddd;
            border-radius: 8px;
            min-width: 150px;
            background: white;
        }

        .filter-group select:focus {
            border-color: var(--primary);
            outline: none;
        }

        .btn-custom {
            padding: 8px 20px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }

        .btn-custom:hover {
            transform: translateY(-2px);
        }

        .btn-success-custom {
            background: linear-gradient(135deg, var(--success), #1b5e20);
            color: white;
        }

        .btn-danger-custom {
            background: linear-gradient(135deg, var(--danger), #b71c1c);
            color: white;
        }

        .btn-warning-custom {
            background: linear-gradient(135deg, #f57c00, #e65100);
            color: white;
        }

        .btn-primary-custom {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
        }

        .btn-reset-custom {
            background: #757575;
            color: white;
        }

        .btn-info-custom {
            background: linear-gradient(135deg, #0288d1, #01579b);
            color: white;
        }

        .assignment-card {
            background: white;
            border-radius: 8px;
            border: 1px solid #e0e0e0;
            margin-bottom: 20px;
            overflow: hidden;
        }

        .assignment-card-header {
            background: linear-gradient(135deg, #3949ab, #1a237e);
            color: white;
            padding: 12px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            cursor: pointer;
        }

        .assignment-card-header h5 {
            margin: 0;
            font-weight: 600;
        }

        .assignment-card-body {
            padding: 15px;
            overflow-x: auto;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .assignment-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            min-width: 900px;
        }

        .assignment-table th {
            background: #f5f5f5;
            padding: 10px 8px;
            text-align: center;
            font-weight: 600;
            border: 1px solid #e0e0e0;
        }

        .assignment-table td {
            padding: 8px 6px;
            text-align: center;
            border: 1px solid #e0e0e0;
            vertical-align: middle;
        }

        .assignment-table select {
            width: 100%;
            padding: 5px 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 12px;
            background: white;
        }

        .assignment-table select:focus {
            border-color: var(--primary);
            outline: none;
        }

        .assignment-table .day-col {
            background: #e8f5e9;
            font-weight: 600;
            min-width: 80px;
        }

        .assignment-table .slot-col {
            background: #fff3e0;
            font-weight: 600;
            min-width: 60px;
        }

        .time-input {
            width: 75px;
            padding: 4px 6px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 11px;
            text-align: center;
        }

        .time-input:focus {
            border-color: var(--primary);
            outline: none;
        }

        .btn-sm {
            padding: 4px 10px;
            font-size: 11px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .btn-sm:hover {
            transform: scale(1.05);
        }

        .btn-save {
            background: #4caf50;
            color: white;
        }

        .btn-delete {
            background: #f44336;
            color: white;
        }

        .status-badge {
            display: inline-block;
            padding: 3px 12px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }

        .status-assigned {
            background: #c8e6c9;
            color: #1b5e20;
        }

        .status-empty {
            background: #ffcdd2;
            color: #b71c1c;
        }

        .has-data {
            background: #e8f5e9 !important;
        }

        .empty-state {
            text-align: center;
            padding: 60px;
            color: #999;
        }

        .empty-state i {
            font-size: 60px;
            display: block;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .toast-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
        }

        .toast {
            background: white;
            border-radius: 8px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.15);
            padding: 15px 20px;
            margin-bottom: 10px;
            min-width: 300px;
            border-right: 4px solid var(--success);
            animation: slideIn 0.3s ease;
        }

        .toast.error {
            border-right-color: var(--danger);
        }

        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        .stat-badge {
            display: inline-block;
            background: rgba(255,255,255,0.15);
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 11px;
            margin-top: 3px;
        }

        /* Modal Styles */
        .modal-content {
            border-radius: 12px;
            border: none;
        }

        .modal-header {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            border-radius: 12px 12px 0 0;
            padding: 15px 20px;
        }

        .modal-header .btn-close {
            filter: brightness(0) invert(1);
        }

        .modal-body {
            padding: 25px;
        }

        .modal-footer {
            border-top: 1px solid #eee;
            padding: 15px 20px;
        }

        .form-label {
            font-weight: 600;
            color: var(--primary);
        }

        .form-control {
            border-radius: 8px;
            border: 2px solid #ddd;
            padding: 10px 15px;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(26, 35, 126, 0.1);
        }

        @media (max-width: 768px) {
            .controls-section {
                flex-direction: column;
            }
            
            .filter-group {
                flex-direction: column;
                width: 100%;
            }
            
            .filter-group select {
                width: 100%;
            }
            
            .header-section h1 {
                font-size: 18px;
                flex-direction: column;
            }
        }
    </style>
</head>
<body>

<div class="toast-container" id="toastContainer"></div>

<!-- Add Subject Modal -->
<div class="modal fade" id="addSubjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-plus-circle"></i> اضافه کول نوی مضمون</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="addSubjectForm">
                    <div class="mb-3">
                        <label class="form-label"><i class="bi bi-book"></i> د مضمون نوم</label>
                        <input type="text" class="form-control" id="newSubjectName" 
                               placeholder="لکه: کمپیوټر ساینس" required>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">لغوه کول</button>
                <button type="button" class="btn btn-primary" id="saveSubjectBtn">
                    <i class="bi bi-check-circle"></i> خوندي کول
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Add Teacher Modal -->
<div class="modal fade" id="addTeacherModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-plus-circle"></i> اضافه کول نوی ښوونکی</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="addTeacherForm">
                    <div class="mb-3">
                        <label class="form-label"><i class="bi bi-person"></i> د ښوونکي نوم</label>
                        <input type="text" class="form-control" id="newTeacherName" 
                               placeholder="لکه: احمد رحمانی" required>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">لغوه کول</button>
                <button type="button" class="btn btn-primary" id="saveTeacherBtn">
                    <i class="bi bi-check-circle"></i> خوندي کول
                </button>
            </div>
        </div>
    </div>
</div>

<div class="main-container">
    <!-- Header -->
    <div class="header-section">
        <h1>
            <span>
                <i class="bi bi-journal-bookmark-fill"></i> مدیریت مضمونونه
                <div class="subtitle">د تعلیمي کال ۱۴۰۴ - د ټولو ټولګیو لپاره د مضمونونو ټاکنه</div>
                <div class="stat-badge">
                    <i class="bi bi-layers"></i> تعداد: <?= count($sections) ?> شعبې
                </div>
            </span>
            <span class="badge bg-light text-dark">
                <i class="bi bi-clock"></i> ۷ ساعتونه
            </span>
        </h1>
    </div>

    <!-- Filters -->
    <div class="controls-section">
        <div class="filter-group">
            <label><i class="bi bi-funnel"></i> فلتر:</label>
            
            <select id="filterClass" onchange="filterTimetable()">
                <option value="">ټول ټولګي</option>
                <?php foreach ($classes as $class): ?>
                    <option value="<?= $class['class_id'] ?>" 
                        <?= ($filter_class == $class['class_id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($class['class_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <select id="filterSection" onchange="filterTimetable()">
                <option value="">ټولې شعبې</option>
                <?php foreach ($sections as $section): ?>
                    <option value="<?= $section['section_id'] ?>" 
                        <?= ($filter_section == $section['section_id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($section['class_name']) ?> - <?= htmlspecialchars($section['section_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <select id="filterDay" onchange="filterTimetable()">
                <option value="">ټولې ورځې</option>
                <?php foreach ($days as $day): ?>
                    <option value="<?= $day['day_id'] ?>" 
                        <?= ($filter_day == $day['day_id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($day['day_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <button class="btn-custom btn-primary-custom" onclick="filterTimetable()">
                <i class="bi bi-search"></i> فلتر
            </button>
            <button class="btn-custom btn-reset-custom" onclick="resetFilters()">
                <i class="bi bi-x-circle"></i> بیا تنظیم
            </button>
        </div>
        
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <button class="btn-custom btn-info-custom" onclick="openAddSubjectModal()">
                <i class="bi bi-plus-circle"></i> نوی مضمون
            </button>
            <button class="btn-custom btn-info-custom" onclick="openAddTeacherModal()">
                <i class="bi bi-plus-circle"></i> نوی ښوونکی
            </button>
            <button class="btn-custom btn-success-custom" onclick="location.reload()">
                <i class="bi bi-arrow-clockwise"></i> تازه کول
            </button>
            <a href="timetable_management.php" class="btn-custom btn-warning-custom">
                <i class="bi bi-calendar2-week"></i> مهالویش
            </a>
        </div>
    </div>

    <!-- Timetable Assignments -->
    <div id="assignmentsContainer">
        <?php if (empty($organizedData)): ?>
            <div class="empty-state">
                <i class="bi bi-inbox"></i>
                <h4>هیچ تایمټېبل نه دی ټاکل شوی</h4>
                <p>لطفاً د هر ټولګي او شعبي لپاره مضمونونه وټاکئ</p>
            </div>
        <?php else: ?>
            <?php foreach ($organizedData as $key => $group): ?>
                <div class="assignment-card" data-class="<?= $group['class_id'] ?>" data-section="<?= $group['section_id'] ?>">
                    <div class="assignment-card-header" onclick="toggleCard(this)">
                        <h5>
                            <i class="bi bi-building"></i> 
                            <?= htmlspecialchars($group['class_name']) ?> - 
                            <?= htmlspecialchars($group['section_name']) ?>
                            <span class="badge bg-light text-dark ms-2">
                                <?= count($group['entries']) ?> مضمونونه
                            </span>
                        </h5>
                        <i class="bi bi-chevron-down"></i>
                    </div>
                    <div class="assignment-card-body">
                        <div class="table-responsive">
                            <table class="assignment-table">
                                <thead>
                                    <tr>
                                        <th style="width:10%;">ورځ</th>
                                        <th style="width:8%;">ساعت</th>
                                        <th style="width:15%;">وخت</th>
                                        <th style="width:22%;">مضمون</th>
                                        <th style="width:22%;">ښوونکی</th>
                                        <th style="width:10%;">حالت</th>
                                        <th style="width:13%;">عملیات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($group['entries'] as $entry): 
                                        $hasData = !empty($entry['subject_id']);
                                        $time = getTimeSlot($entry['slot_id']);
                                    ?>
                                        <tr id="row_<?= $entry['timetable_id'] ?>" class="<?= $hasData ? 'has-data' : '' ?>">
                                            <td class="day-col">
                                                <?= htmlspecialchars($entry['day_name']) ?>
                                                <input type="hidden" class="day-id" value="<?= $entry['day_id'] ?>">
                                                <input type="hidden" class="class-id" value="<?= $entry['class_id'] ?>">
                                                <input type="hidden" class="section-id" value="<?= $entry['section_id'] ?>">
                                            </td>
                                            <td class="slot-col">
                                                <?= $entry['slot_id'] ?>
                                                <input type="hidden" class="slot-id" value="<?= $entry['slot_id'] ?>">
                                            </td>
                                            <td>
                                                <input type="time" class="time-input start-time" 
                                                       value="<?= $entry['start_time'] ?: $time['start'] ?>">
                                                -
                                                <input type="time" class="time-input end-time" 
                                                       value="<?= $entry['end_time'] ?: $time['end'] ?>">
                                            </td>
                                            <td>
                                                <select class="form-select form-select-sm subject-select">
                                                    <option value="">-- انتخاب --</option>
                                                    <?php foreach ($subjects as $subject): ?>
                                                        <option value="<?= $subject['subject_id'] ?>" 
                                                            <?= ($entry['subject_id'] == $subject['subject_id']) ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($subject['subject_name']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td>
                                                <select class="form-select form-select-sm teacher-select">
                                                    <option value="">-- انتخاب --</option>
                                                    <?php foreach ($teachers as $teacher): ?>
                                                        <option value="<?= $teacher['teacher_id'] ?>" 
                                                            <?= ($entry['teacher_id'] == $teacher['teacher_id']) ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($teacher['teacher_name']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td>
                                                <span class="status-badge <?= $hasData ? 'status-assigned' : 'status-empty' ?>">
                                                    <?= $hasData ? '✅ ټاکل شوی' : '❌ خالي' ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div style="display:flex;gap:3px;justify-content:center;flex-wrap:wrap;">
                                                    <button class="btn-sm btn-save" 
                                                            onclick="saveTimetable(this, <?= $entry['timetable_id'] ?>)">
                                                        <i class="bi bi-check-circle"></i> خوندي
                                                    </button>
                                                    <?php if ($hasData): ?>
                                                        <button class="btn-sm btn-delete" 
                                                                onclick="deleteTimetable(<?= $entry['timetable_id'] ?>)">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// =============================================
// TOAST NOTIFICATION
// =============================================
function showToast(message, type = 'success') {
    const container = document.getElementById('toastContainer');
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.innerHTML = `
        <div style="display:flex;align-items:center;gap:10px;">
            <span style="font-size:20px;">${type === 'success' ? '✅' : '❌'}</span>
            <span>${message}</span>
            <button onclick="this.parentElement.parentElement.remove()" 
                    style="background:none;border:none;font-size:18px;cursor:pointer;margin-right:auto;">✕</button>
        </div>
    `;
    container.appendChild(toast);
    setTimeout(() => {
        if (toast.parentElement) toast.remove();
    }, 5000);
}

// =============================================
// MODAL FUNCTIONS
// =============================================
let subjectModal, teacherModal;

document.addEventListener('DOMContentLoaded', function() {
    subjectModal = new bootstrap.Modal(document.getElementById('addSubjectModal'));
    teacherModal = new bootstrap.Modal(document.getElementById('addTeacherModal'));
    
    // Expand all cards
    const headers = document.querySelectorAll('.assignment-card-header');
    headers.forEach(header => {
        const body = header.nextElementSibling;
        body.style.display = 'block';
    });
});

function openAddSubjectModal() {
    document.getElementById('newSubjectName').value = '';
    subjectModal.show();
}

function openAddTeacherModal() {
    document.getElementById('newTeacherName').value = '';
    teacherModal.show();
}

// =============================================
// ADD SUBJECT
// =============================================
document.getElementById('saveSubjectBtn').addEventListener('click', function() {
    const subjectName = document.getElementById('newSubjectName').value.trim();
    
    if (!subjectName) {
        showToast('لطفاً د مضمون نوم وليکئ', 'error');
        return;
    }
    
    const btn = this;
    const originalText = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i>';
    btn.disabled = true;
    
    const formData = new FormData();
    formData.append('action', 'add_subject');
    formData.append('subject_name', subjectName);
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        btn.innerHTML = originalText;
        btn.disabled = false;
        
        if (data.success) {
            showToast(data.message, 'success');
            subjectModal.hide();
            
            // Add new subject to all subject dropdowns
            const subjectSelects = document.querySelectorAll('.subject-select');
            subjectSelects.forEach(select => {
                const option = document.createElement('option');
                option.value = data.subject_id;
                option.textContent = data.subject_name;
                option.selected = true;
                select.appendChild(option);
            });
            
            // Refresh page after a moment
            setTimeout(() => location.reload(), 1000);
        } else {
            showToast(data.message, 'error');
        }
    })
    .catch(error => {
        btn.innerHTML = originalText;
        btn.disabled = false;
        showToast('Error: ' + error.message, 'error');
    });
});

// =============================================
// ADD TEACHER
// =============================================
document.getElementById('saveTeacherBtn').addEventListener('click', function() {
    const teacherName = document.getElementById('newTeacherName').value.trim();
    
    if (!teacherName) {
        showToast('لطفاً د ښوونکي نوم وليکئ', 'error');
        return;
    }
    
    const btn = this;
    const originalText = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i>';
    btn.disabled = true;
    
    const formData = new FormData();
    formData.append('action', 'add_teacher');
    formData.append('teacher_name', teacherName);
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        btn.innerHTML = originalText;
        btn.disabled = false;
        
        if (data.success) {
            showToast(data.message, 'success');
            teacherModal.hide();
            
            // Add new teacher to all teacher dropdowns
            const teacherSelects = document.querySelectorAll('.teacher-select');
            teacherSelects.forEach(select => {
                const option = document.createElement('option');
                option.value = data.teacher_id;
                option.textContent = data.teacher_name;
                option.selected = true;
                select.appendChild(option);
            });
            
            // Refresh page after a moment
            setTimeout(() => location.reload(), 1000);
        } else {
            showToast(data.message, 'error');
        }
    })
    .catch(error => {
        btn.innerHTML = originalText;
        btn.disabled = false;
        showToast('Error: ' + error.message, 'error');
    });
});

// =============================================
// TOGGLE CARD
// =============================================
function toggleCard(header) {
    const body = header.nextElementSibling;
    const icon = header.querySelector('.bi-chevron-down, .bi-chevron-up');
    if (body.style.display === 'none' || body.style.display === '') {
        body.style.display = 'block';
        icon.className = 'bi bi-chevron-down';
    } else {
        body.style.display = 'none';
        icon.className = 'bi bi-chevron-up';
    }
}

// =============================================
// SAVE TIMETABLE
// =============================================
function saveTimetable(btn, timetableId) {
    const row = btn.closest('tr');
    const classId = row.querySelector('.class-id').value;
    const sectionId = row.querySelector('.section-id').value;
    const dayId = row.querySelector('.day-id').value;
    const slotId = row.querySelector('.slot-id').value;
    const subjectId = row.querySelector('.subject-select').value;
    const teacherId = row.querySelector('.teacher-select').value;
    const startTime = row.querySelector('.start-time').value;
    const endTime = row.querySelector('.end-time').value;
    
    // Validate
    if (!subjectId) {
        showToast('لطفاً مضمون انتخاب کړئ', 'error');
        return;
    }
    
    // Show loading
    const originalText = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i>';
    btn.disabled = true;
    
    const formData = new FormData();
    formData.append('action', 'save_timetable');
    formData.append('class_id', classId);
    formData.append('section_id', sectionId);
    formData.append('teacher_id', teacherId);
    formData.append('subject_id', subjectId);
    formData.append('day_id', dayId);
    formData.append('slot_id', slotId);
    formData.append('start_time', startTime);
    formData.append('end_time', endTime);
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        btn.innerHTML = originalText;
        btn.disabled = false;
        
        if (data.success) {
            showToast(data.message, 'success');
            row.classList.add('has-data');
            
            // Update status badge
            const statusBadge = row.querySelector('.status-badge');
            statusBadge.className = 'status-badge status-assigned';
            statusBadge.innerHTML = '✅ ټاکل شوی';
            
            // Add delete button if not exists
            const actionDiv = row.querySelector('div[style*="display:flex"]');
            if (!actionDiv.querySelector('.btn-delete')) {
                const deleteBtn = document.createElement('button');
                deleteBtn.className = 'btn-sm btn-delete';
                deleteBtn.innerHTML = '<i class="bi bi-trash"></i>';
                deleteBtn.onclick = function() { deleteTimetable(timetableId); };
                actionDiv.appendChild(deleteBtn);
            }
            
            // Update timetable_id if new
            if (data.timetable_id) {
                row.id = 'row_' + data.timetable_id;
            }
        } else {
            showToast(data.message, 'error');
        }
    })
    .catch(error => {
        btn.innerHTML = originalText;
        btn.disabled = false;
        showToast('Error: ' + error.message, 'error');
    });
}

// =============================================
// DELETE TIMETABLE
// =============================================
function deleteTimetable(timetableId) {
    if (!confirm('آیا تاسو د دې تایمټېبل حذف کول غواړئ؟')) return;
    
    const formData = new FormData();
    formData.append('action', 'delete_timetable');
    formData.append('timetable_id', timetableId);
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showToast(data.message, 'success');
            const row = document.getElementById('row_' + timetableId);
            if (row) {
                row.querySelector('.subject-select').value = '';
                row.querySelector('.teacher-select').value = '';
                row.classList.remove('has-data');
                
                // Update status badge
                const statusBadge = row.querySelector('.status-badge');
                statusBadge.className = 'status-badge status-empty';
                statusBadge.innerHTML = '❌ خالي';
                
                // Remove delete button
                const deleteBtn = row.querySelector('.btn-delete');
                if (deleteBtn) deleteBtn.remove();
            }
        } else {
            showToast(data.message, 'error');
        }
    })
    .catch(error => {
        showToast('Error: ' + error.message, 'error');
    });
}

// =============================================
// FILTER TIMETABLE
// =============================================
function filterTimetable() {
    const classId = document.getElementById('filterClass').value;
    const sectionId = document.getElementById('filterSection').value;
    const dayId = document.getElementById('filterDay').value;
    
    let url = window.location.pathname + '?';
    if (classId) url += 'class_id=' + classId + '&';
    if (sectionId) url += 'section_id=' + sectionId + '&';
    if (dayId) url += 'day_id=' + dayId + '&';
    
    url = url.replace(/[&?]$/, '');
    window.location.href = url;
}

function resetFilters() {
    window.location.href = window.location.pathname;
}
</script>

</body>
</html>