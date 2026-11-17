
<?php
// ================================================================
// FILE: attendance_report.php
// Smart School Management System
// Attendance Report
// ================================================================

session_start();

require_once 'database.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// ================================================================
// Helper Function
// ================================================================

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}


// ================================================================
// Access Control
// Admin = role_id 1
// Supervisor Teacher = role_id 2
// ================================================================

if (!isset($_SESSION['role_id']) || !in_array((int)$_SESSION['role_id'], [1, 2], true)) {
    header('Location: final_login.php');
    exit;
}


$isSupervisor = false;
$teacherClassId = 0;
$teacherSectionId = 0;

$error = '';
$reportData = null;


// ================================================================
// Get Student Table Columns
// ================================================================

$studentColumns = [];

try {
    $stmt = $pdo->query("DESCRIBE student");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $column) {
        $studentColumns[] = $column['Field'];
    }
} catch (PDOException $e) {
    die('د student جدول لوستلو کې ستونزه: ' . e($e->getMessage()));
}


// ================================================================
// Detect Student ID Column
// ================================================================

if (in_array('student_id', $studentColumns, true)) {
    $studentIdColumn = 'student_id';
} elseif (in_array('id', $studentColumns, true)) {
    $studentIdColumn = 'id';
} else {
    die('د student جدول کې student_id یا id کالم ونه موندل شو.');
}


// ================================================================
// Detect Class Column
// ================================================================

if (in_array('class_id', $studentColumns, true)) {
    $studentClassColumn = 'class_id';
} elseif (in_array('class', $studentColumns, true)) {
    $studentClassColumn = 'class';
} else {
    $studentClassColumn = null;
}


// ================================================================
// Detect Section Column
// ================================================================

if (in_array('section_id', $studentColumns, true)) {
    $studentSectionColumn = 'section_id';
} elseif (in_array('section', $studentColumns, true)) {
    $studentSectionColumn = 'section';
} else {
    $studentSectionColumn = null;
}


// ================================================================
// Detect Student Name
// First check student table
// ================================================================

$studentNameExpression = null;
$studentJoinUsers = false;

if (in_array('full_name', $studentColumns, true)) {

    $studentNameExpression = "s.full_name";

} elseif (in_array('student_name', $studentColumns, true)) {

    $studentNameExpression = "s.student_name";

} elseif (in_array('name', $studentColumns, true)) {

    $studentNameExpression = "s.name";

} else {

    // ============================================================
    // Check users table
    // ============================================================

    $userColumns = [];

    try {

        $stmt = $pdo->query("DESCRIBE users");

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $column) {
            $userColumns[] = $column['Field'];
        }

    } catch (PDOException $e) {

        $userColumns = [];

    }


    if (in_array('user_id', $studentColumns, true)) {

        if (in_array('full_name', $userColumns, true)) {

            if (in_array('users_id', $userColumns, true)) {

                $studentJoinUsers = true;

                $studentNameExpression = "u.full_name";

                $userJoinCondition = "s.user_id = u.users_id";

            } elseif (in_array('user_id', $userColumns, true)) {

                $studentJoinUsers = true;

                $studentNameExpression = "u.full_name";

                $userJoinCondition = "s.user_id = u.user_id";
            }

        } elseif (in_array('name', $userColumns, true)) {

            if (in_array('users_id', $userColumns, true)) {

                $studentJoinUsers = true;

                $studentNameExpression = "u.name";

                $userJoinCondition = "s.user_id = u.users_id";

            } elseif (in_array('user_id', $userColumns, true)) {

                $studentJoinUsers = true;

                $studentNameExpression = "u.name";

                $userJoinCondition = "s.user_id = u.user_id";
            }

        } elseif (
            in_array('first_name', $userColumns, true) &&
            in_array('last_name', $userColumns, true)
        ) {

            if (in_array('users_id', $userColumns, true)) {

                $studentJoinUsers = true;

                $studentNameExpression = "CONCAT(u.first_name, ' ', u.last_name)";

                $userJoinCondition = "s.user_id = u.users_id";

            } elseif (in_array('user_id', $userColumns, true)) {

                $studentJoinUsers = true;

                $studentNameExpression = "CONCAT(u.first_name, ' ', u.last_name)";

                $userJoinCondition = "s.user_id = u.user_id";
            }
        }
    }
}


// ================================================================
// If Name Column Not Found
// ================================================================

if ($studentNameExpression === null) {

    die(
        'د زده کوونکي د نوم کالم ونه موندل شو. ' .
        'student جدول کې موجود کالمونه: ' .
        e(implode(', ', $studentColumns))
    );
}


// ================================================================
// Supervisor Access
// ================================================================

if ((int)$_SESSION['role_id'] === 2) {

    $staffId = $_SESSION['staff_id'] ?? null;


    // Try to get staff_id from users table
    if (!$staffId && isset($_SESSION['user_id'])) {

        try {

            $stmt = $pdo->prepare("
                SELECT staff_id
                FROM users
                WHERE users_id = ?
                AND staff_id IS NOT NULL
                LIMIT 1
            ");

            $stmt->execute([$_SESSION['user_id']]);

            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($row && !empty($row['staff_id'])) {

                $staffId = (int)$row['staff_id'];

                $_SESSION['staff_id'] = $staffId;
            }

        } catch (PDOException $e) {
            // Ignore here
        }
    }


    // Get Supervisor Scope
    if ($staffId) {

        try {

            $stmt = $pdo->prepare("
                SELECT class_id, section_id
                FROM supervisor_scope
                WHERE teacher_id = ?
                LIMIT 1
            ");

            $stmt->execute([$staffId]);

            $teacherData = $stmt->fetch(PDO::FETCH_ASSOC);


            if ($teacherData) {

                $isSupervisor = true;

                $teacherClassId = (int)$teacherData['class_id'];

                $teacherSectionId = (int)$teacherData['section_id'];
            }

        } catch (PDOException $e) {

            $error = 'د Supervisor معلوماتو ترلاسه کولو کې ستونزه: ' . $e->getMessage();
        }
    }


    if (!$isSupervisor) {

        ?>
        <!DOCTYPE html>
        <html lang="ps" dir="rtl">

        <head>

            <meta charset="UTF-8">

            <meta name="viewport" content="width=device-width, initial-scale=1.0">

            <title>لاسرسی نه شته</title>

            <link
                href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.rtl.min.css"
                rel="stylesheet"
            >

            <link
                rel="stylesheet"
                href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"
            >

        </head>

        <body>

            <div class="container mt-5">

                <div class="alert alert-danger text-center p-5">

                    <i class="fas fa-lock fa-3x mb-3"></i>

                    <h3>لاسرسی نه شته!</h3>

                    <p>
                        تاسو د حاضریو راپور لیدلو اجازه نلرئ.
                    </p>

                    <a
                        href="teacher_dashboard.php"
                        class="btn btn-primary"
                    >
                        بیرته ډشبورډ ته
                    </a>

                </div>

            </div>

        </body>

        </html>
        <?php

        exit;
    }
}


// ================================================================
// Filters
// ================================================================

$filters = [

    'academic_year_id' =>
        isset($_GET['academic_year_id'])
        ? (int)$_GET['academic_year_id']
        : 0,

    'month' =>
        isset($_GET['month'])
        ? (int)$_GET['month']
        : 0,

    'class_id' =>
        isset($_GET['class_id'])
        ? (int)$_GET['class_id']
        : 0,

    'section_id' =>
        isset($_GET['section_id'])
        ? (int)$_GET['section_id']
        : 0,

    'student_id' =>
        isset($_GET['student_id'])
        ? (int)$_GET['student_id']
        : 0
];


// ================================================================
// Force Supervisor Scope
// ================================================================

if ((int)$_SESSION['role_id'] === 2 && $isSupervisor) {

    $filters['class_id'] = $teacherClassId;

    $filters['section_id'] = $teacherSectionId;
}


// ================================================================
// Academic Years
// ================================================================

try {

    $academicYears = $pdo->query("
        SELECT id, year_name
        FROM academic_year
        ORDER BY year_name DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $academicYears = [];
}


// ================================================================
// Classes
// ================================================================

$classes = [];

try {

    $classes = $pdo->query("
        SELECT class_id AS id, class_name AS name
        FROM classes
        ORDER BY class_name
    ")->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    try {

        $classes = $pdo->query("
            SELECT id, name
            FROM classes
            ORDER BY name
        ")->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e2) {

        $classes = [];
    }
}


// ================================================================
// Sections
// ================================================================

$sections = [];

try {

    $sections = $pdo->query("
        SELECT section_id AS id, section_name AS name
        FROM sections
        ORDER BY section_name
    ")->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    try {

        $sections = $pdo->query("
            SELECT id, name
            FROM sections
            ORDER BY name
        ")->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e2) {

        $sections = [];
    }
}


// ================================================================
// Student List For Filter
// ================================================================

$students = [];

if (
    $filters['class_id'] > 0 &&
    $filters['section_id'] > 0 &&
    $studentClassColumn !== null &&
    $studentSectionColumn !== null
) {

    try {

        $joinUsersSql = '';

        if ($studentJoinUsers) {

            $joinUsersSql = "
                LEFT JOIN users u
                ON $userJoinCondition
            ";
        }


        $sql = "
            SELECT
                s.$studentIdColumn AS id,
                $studentNameExpression AS name
            FROM student s
            $joinUsersSql
            WHERE s.$studentClassColumn = ?
            AND s.$studentSectionColumn = ?
            ORDER BY name
        ";


        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            $filters['class_id'],
            $filters['section_id']
        ]);

        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {

        $error = 'د زده کوونکو ترلاسه کولو کې ستونزه: ' . $e->getMessage();
    }
}


// ================================================================
// Generate Report
// ================================================================

if (
    $filters['academic_year_id'] > 0 &&
    $filters['month'] >= 1 &&
    $filters['month'] <= 12
) {

    try {

        // ========================================================
        // Get Academic Year
        // ========================================================

        $yearStmt = $pdo->prepare("
            SELECT start_date, end_date
            FROM academic_year
            WHERE id = ?
            LIMIT 1
        ");

        $yearStmt->execute([
            $filters['academic_year_id']
        ]);

        $yearRow = $yearStmt->fetch(PDO::FETCH_ASSOC);


        if (!$yearRow) {

            throw new Exception('اکاډمیک کال ونه موندل شو.');
        }


        $academicStart = new DateTime($yearRow['start_date']);

        $academicEnd = new DateTime($yearRow['end_date']);


        // ========================================================
        // Correct Month Year Calculation
        // ========================================================

        $selectedMonth = $filters['month'];

        $startYear = (int)$academicStart->format('Y');

        $endYear = (int)$academicEnd->format('Y');

        $startMonth = (int)$academicStart->format('m');


        if (
            $startYear !== $endYear &&
            $selectedMonth < $startMonth
        ) {

            $targetYear = $endYear;

        } else {

            $targetYear = $startYear;
        }


        $monthStart = new DateTime(
            sprintf(
                '%04d-%02d-01',
                $targetYear,
                $selectedMonth
            )
        );


        $monthEnd = clone $monthStart;

        $monthEnd->modify('last day of this month');


        // Limit to Academic Year

        if ($monthStart < $academicStart) {

            $monthStart = clone $academicStart;
        }


        if ($monthEnd > $academicEnd) {

            $monthEnd = clone $academicEnd;
        }


        $dateFrom = $monthStart->format('Y-m-d');

        $dateTo = $monthEnd->format('Y-m-d');


        // ========================================================
        // Attendance Policy
        // ========================================================

        $maxAbsent = 20;

        try {

            $policyStmt = $pdo->prepare("
                SELECT max_absent_days
                FROM attendance_policy
                WHERE academic_year_id = ?
                LIMIT 1
            ");

            $policyStmt->execute([
                $filters['academic_year_id']
            ]);

            $policyRow = $policyStmt->fetch(PDO::FETCH_ASSOC);


            if ($policyRow && $policyRow['max_absent_days'] !== null) {

                $maxAbsent = (int)$policyRow['max_absent_days'];
            }

        } catch (PDOException $e) {

            // Default remains 20
        }


        // ========================================================
        // Build Student Filters
        // ========================================================

        $studentWhere = [];

        $studentParams = [];


        if (
            $filters['class_id'] > 0 &&
            $studentClassColumn !== null
        ) {

            $studentWhere[] = "s.$studentClassColumn = ?";

            $studentParams[] = $filters['class_id'];
        }


        if (
            $filters['section_id'] > 0 &&
            $studentSectionColumn !== null
        ) {

            $studentWhere[] = "s.$studentSectionColumn = ?";

            $studentParams[] = $filters['section_id'];
        }


        if ($filters['student_id'] > 0) {

            $studentWhere[] = "s.$studentIdColumn = ?";

            $studentParams[] = $filters['student_id'];
        }


        $studentWhereSql = '';

        if (!empty($studentWhere)) {

            $studentWhereSql =
                'WHERE ' . implode(' AND ', $studentWhere);
        }


        // ========================================================
        // Users Join
        // ========================================================

        $joinUsersSql = '';

        if ($studentJoinUsers) {

            $joinUsersSql = "
                LEFT JOIN users u
                ON $userJoinCondition
            ";
        }


        // ========================================================
        // Main Attendance Report Query
        // ========================================================

        $sql = "

            SELECT

                s.$studentIdColumn AS student_id,

                $studentNameExpression AS student_name,

                c.class_name AS class_name,

                sec.section_name AS section_name,


                COALESCE(SUM(
                    CASE
                        WHEN a.status = 'present'
                        THEN 1
                        ELSE 0
                    END
                ), 0) AS present_days,


                COALESCE(SUM(
                    CASE
                        WHEN a.status = 'absent'
                        THEN 1
                        ELSE 0
                    END
                ), 0) AS absent_days,


                COALESCE(SUM(
                    CASE
                        WHEN a.status = 'late'
                        THEN 1
                        ELSE 0
                    END
                ), 0) AS late_days,


                COALESCE(SUM(
                    CASE
                        WHEN a.status = 'leave'
                        THEN 1
                        ELSE 0
                    END
                ), 0) AS leave_days,


                COUNT(a.student_id) AS total_days


            FROM student s


            $joinUsersSql


            LEFT JOIN classes c
                ON s.$studentClassColumn = c.class_id


            LEFT JOIN sections sec
                ON s.$studentSectionColumn = sec.section_id


            LEFT JOIN attendance_student a
                ON a.student_id = s.$studentIdColumn
                AND a.attendance_date BETWEEN ? AND ?


            $studentWhereSql


            GROUP BY
                s.$studentIdColumn,
                student_name,
                c.class_name,
                sec.section_name


            ORDER BY student_name ASC

        ";


        // Date parameters first because they appear first
        $params = [
            $dateFrom,
            $dateTo
        ];


        foreach ($studentParams as $param) {

            $params[] = $param;
        }


        $stmt = $pdo->prepare($sql);

        $stmt->execute($params);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);


        // ========================================================
        // Get Total Academic Year Absences
        // ========================================================

        foreach ($rows as &$row) {

            $absentStmt = $pdo->prepare("

                SELECT COUNT(*)

                FROM attendance_student

                WHERE student_id = ?

                AND status = 'absent'

                AND attendance_date BETWEEN ? AND ?

            ");


            $absentStmt->execute([

                $row['student_id'],

                $academicStart->format('Y-m-d'),

                $academicEnd->format('Y-m-d')

            ]);


            $academicYearAbsentDays =
                (int)$absentStmt->fetchColumn();


            $totalAttendanceDays =
                (int)$row['present_days']
                +
                (int)$row['absent_days']
                +
                (int)$row['late_days']
                +
                (int)$row['leave_days'];


            // Late counts as present for attendance percentage

            $attendancePositiveDays =
                (int)$row['present_days']
                +
                (int)$row['late_days'];


            $row['attendance_percentage'] =
                $totalAttendanceDays > 0
                ? round(
                    ($attendancePositiveDays / $totalAttendanceDays) * 100,
                    2
                )
                : 0;


            $row['academic_year_absent_days'] =
                $academicYearAbsentDays;


            $row['status'] =
                $academicYearAbsentDays <= $maxAbsent
                ? 'مستحق'
                : 'ناکام (د حاضریو له امله)';
        }

        unset($row);


        // ========================================================
        // Summary
        // ========================================================

        $summary = [

            'total_students' => count($rows),

            'total_present' =>
                array_sum(
                    array_column($rows, 'present_days')
                ),

            'total_absent' =>
                array_sum(
                    array_column($rows, 'absent_days')
                ),

            'total_late' =>
                array_sum(
                    array_column($rows, 'late_days')
                ),

            'total_leave' =>
                array_sum(
                    array_column($rows, 'leave_days')
                ),

            'eligible' =>
                count(
                    array_filter(
                        $rows,
                        function ($row) {
                            return $row['status'] === 'مستحق';
                        }
                    )
                ),

            'failed' =>
                count(
                    array_filter(
                        $rows,
                        function ($row) {
                            return $row['status'] === 'ناکام (د حاضریو له امله)';
                        }
                    )
                )
        ];


        $reportData = [

            'rows' => $rows,

            'summary' => $summary,

            'max_absent' => $maxAbsent,

            'date_from' => $dateFrom,

            'date_to' => $dateTo
        ];


    } catch (Exception $e) {

        $error = 'خطا: ' . $e->getMessage();
    }
}


// ================================================================
// CSV Export
// ================================================================

if (
    isset($_GET['export']) &&
    $_GET['export'] === 'csv' &&
    $reportData
) {

    header('Content-Type: text/csv; charset=utf-8');

    header(
        'Content-Disposition: attachment; filename="attendance_report.csv"'
    );


    $output = fopen('php://output', 'w');


    fputs($output, "\xEF\xBB\xBF");


    fputcsv($output, [

        'شماره',

        'د زده کوونکي نمبر',

        'نوم',

        'ټولګی',

        'برخه',

        'حاضر',

        'غائب',

        'ناوخته',

        'رخصت',

        'د کال غیر حاضري',

        'فیصدي',

        'وضعیت'
    ]);


    $number = 1;


    foreach ($reportData['rows'] as $row) {

        fputcsv($output, [

            $number++,

            $row['student_id'],

            $row['student_name'],

            $row['class_name'],

            $row['section_name'],

            $row['present_days'],

            $row['absent_days'],

            $row['late_days'],

            $row['leave_days'],

            $row['academic_year_absent_days'],

            $row['attendance_percentage'] . '%',

            $row['status']
        ]);
    }


    fclose($output);

    exit;
}

?>

<!DOCTYPE html>

<html lang="ps" dir="rtl">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>د حاضریو راپور</title>


    <link
        href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.rtl.min.css"
        rel="stylesheet"
    >


    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"
    >


    <style>

        body {
            background: #f5f7fb;
        }

        .filter-section {

            background: #ffffff;

            padding: 20px;

            border-radius: 12px;

            box-shadow:
                0 2px 10px rgba(0, 0, 0, 0.08);

            margin-bottom: 20px;
        }


        .summary-card {

            background: #ffffff;

            border-radius: 12px;

            padding: 18px;

            text-align: center;

            border: 1px solid #e9ecef;

            height: 100%;
        }


        .summary-card .number {

            font-size: 2rem;

            font-weight: bold;
        }


        .summary-card .label {

            color: #6c757d;

            margin-top: 5px;
        }


        .status-badge {

            padding: 6px 12px;

            border-radius: 20px;

            font-size: 0.85rem;
        }


        .table-responsive {

            background: white;

            padding: 15px;

            border-radius: 12px;

            box-shadow:
                0 2px 10px rgba(0, 0, 0, 0.05);
        }


        @media print {

            .no-print {

                display: none !important;
            }

            body {

                background: white;
            }
        }

    </style>

</head>


<body>


<div class="container-fluid p-4">


    <div class="d-flex justify-content-between align-items-center mb-4">

        <div>

            <h2>

                <i class="fas fa-clipboard-list text-primary"></i>

                د حاضریو راپور

            </h2>

        </div>


        <div class="no-print">

            <?php if ((int)$_SESSION['role_id'] === 1): ?>

                <a
                    href="admin_dashboard.php"
                    class="btn btn-secondary"
                >
                    <i class="fas fa-arrow-right"></i>
                    بیرته
                </a>

            <?php else: ?>

                <a
                    href="teacher_dashboard.php"
                    class="btn btn-secondary"
                >
                    <i class="fas fa-arrow-right"></i>
                    بیرته
                </a>

            <?php endif; ?>

        </div>

    </div>


    <?php if ((int)$_SESSION['role_id'] === 2 && $isSupervisor): ?>

        <div class="alert alert-info">

            <i class="fas fa-user-check"></i>

            تاسو یوازې د خپل ټاکل شوي ټولګي او برخې راپور لیدلی شئ.

        </div>

    <?php endif; ?>


    <!-- Error -->

    <?php if ($error): ?>

        <div class="alert alert-danger">

            <?= e($error) ?>

        </div>

    <?php endif; ?>


    <!-- Filters -->

    <div class="filter-section no-print">

        <form method="GET" class="row g-3 align-items-end">


            <!-- Academic Year -->

            <div class="col-md-2">

                <label class="form-label">

                    اکاډمیک کال

                    <span class="text-danger">*</span>

                </label>


                <select
                    name="academic_year_id"
                    class="form-select"
                    required
                >

                    <option value="">

                        -- غوره کړئ --

                    </option>


                    <?php foreach ($academicYears as $academicYear): ?>

                        <option
                            value="<?= (int)$academicYear['id'] ?>"
                            <?= $filters['academic_year_id'] == $academicYear['id'] ? 'selected' : '' ?>
                        >

                            <?= e($academicYear['year_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- Month -->

            <div class="col-md-2">

                <label class="form-label">

                    میاشت

                    <span class="text-danger">*</span>

                </label>


                <select
                    name="month"
                    class="form-select"
                    required
                >

                    <option value="">

                        -- غوره کړئ --

                    </option>


                    <?php for ($month = 1; $month <= 12; $month++): ?>

                        <option
                            value="<?= $month ?>"
                            <?= $filters['month'] == $month ? 'selected' : '' ?>
                        >

                            <?= date('F', mktime(0, 0, 0, $month, 1)) ?>

                        </option>

                    <?php endfor; ?>

                </select>

            </div>


            <?php if ((int)$_SESSION['role_id'] === 1): ?>


                <!-- Class -->

                <div class="col-md-2">

                    <label class="form-label">

                        ټولګی

                    </label>


                    <select
                        name="class_id"
                        id="class_id"
                        class="form-select"
                    >

                        <option value="">

                            ټول

                        </option>


                        <?php foreach ($classes as $class): ?>

                            <option
                                value="<?= (int)$class['id'] ?>"
                                <?= $filters['class_id'] == $class['id'] ? 'selected' : '' ?>
                            >

                                <?= e($class['name']) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- Section -->

                <div class="col-md-2">

                    <label class="form-label">

                        برخه

                    </label>


                    <select
                        name="section_id"
                        id="section_id"
                        class="form-select"
                    >

                        <option value="">

                            ټول

                        </option>


                        <?php foreach ($sections as $section): ?>

                            <option
                                value="<?= (int)$section['id'] ?>"
                                <?= $filters['section_id'] == $section['id'] ? 'selected' : '' ?>
                            >

                                <?= e($section['name']) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


            <?php endif; ?>


            <!-- Student -->

            <div class="col-md-2">

                <label class="form-label">

                    زده کوونکی

                </label>


                <select
                    name="student_id"
                    id="student_id"
                    class="form-select"
                >

                    <option value="">

                        ټول

                    </option>


                    <?php foreach ($students as $student): ?>

                        <option
                            value="<?= (int)$student['id'] ?>"
                            <?= $filters['student_id'] == $student['id'] ? 'selected' : '' ?>
                        >

                            <?= e($student['name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- Search -->

            <div class="col-md-2">

                <button
                    type="submit"
                    class="btn btn-primary w-100"
                >

                    <i class="fas fa-search"></i>

                    لټون

                </button>

            </div>


        </form>


        <?php if ($reportData): ?>

            <div class="mt-3">

                <a
                    href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>"
                    class="btn btn-success"
                >

                    <i class="fas fa-file-excel"></i>

                    Excel ته صادرول

                </a>

            </div>

        <?php endif; ?>


    </div>


    <!-- Report -->

    <?php if ($reportData): ?>


        <!-- Summary -->

        <div class="row g-3 mb-4">


            <div class="col-md-2 col-6">

                <div class="summary-card">

                    <div class="number">

                        <?= $reportData['summary']['total_students'] ?>

                    </div>

                    <div class="label">

                        ټول زده کوونکي

                    </div>

                </div>

            </div>


            <div class="col-md-2 col-6">

                <div class="summary-card">

                    <div class="number text-success">

                        <?= $reportData['summary']['total_present'] ?>

                    </div>

                    <div class="label">

                        حاضر

                    </div>

                </div>

            </div>


            <div class="col-md-2 col-6">

                <div class="summary-card">

                    <div class="number text-danger">

                        <?= $reportData['summary']['total_absent'] ?>

                    </div>

                    <div class="label">

                        غیر حاضر

                    </div>

                </div>

            </div>


            <div class="col-md-2 col-6">

                <div class="summary-card">

                    <div class="number text-success">

                        <?= $reportData['summary']['eligible'] ?>

                    </div>

                    <div class="label">

                        مستحق

                    </div>

                </div>

            </div>


            <div class="col-md-2 col-6">

                <div class="summary-card">

                    <div class="number text-danger">

                        <?= $reportData['summary']['failed'] ?>

                    </div>

                    <div class="label">

                        ناکام

                    </div>

                </div>

            </div>


            <div class="col-md-2 col-6">

                <div class="summary-card">

                    <div class="number text-warning">

                        <?= $reportData['max_absent'] ?>

                    </div>

                    <div class="label">

                        اعظمي غیر حاضري

                    </div>

                </div>

            </div>


        </div>


        <!-- Report Table -->

        <div
            class="table-responsive"
            id="reportContent"
        >

            <div class="mb-3">

                <h4>

                    د حاضریو راپور

                </h4>


                <p class="mb-0">

                    له:

                    <?= e($reportData['date_from']) ?>

                    تر:

                    <?= e($reportData['date_to']) ?>

                </p>

            </div>


            <table
                class="table table-bordered table-striped table-hover"
                id="reportTable"
            >

                <thead class="table-dark">

                    <tr>

                        <th>#</th>

                        <th>شماره</th>

                        <th>نوم</th>

                        <th>ټولګی</th>

                        <th>برخه</th>

                        <th>حاضر</th>

                        <th>غائب</th>

                        <th>ناوخته</th>

                        <th>رخصت</th>

                        <th>د کال غیر حاضري</th>

                        <th>فیصدي</th>

                        <th>وضعیت</th>

                    </tr>

                </thead>


                <tbody>


                    <?php $number = 1; ?>


                    <?php foreach ($reportData['rows'] as $row): ?>


                        <tr>

                            <td>

                                <?= $number++ ?>

                            </td>


                            <td>

                                <?= e($row['student_id']) ?>

                            </td>


                            <td>

                                <?= e($row['student_name']) ?>

                            </td>


                            <td>

                                <?= e($row['class_name'] ?? '-') ?>

                            </td>


                            <td>

                                <?= e($row['section_name'] ?? '-') ?>

                            </td>


                            <td class="text-success">

                                <?= (int)$row['present_days'] ?>

                            </td>


                            <td class="text-danger">

                                <?= (int)$row['absent_days'] ?>

                            </td>


                            <td>

                                <?= (int)$row['late_days'] ?>

                            </td>


                            <td>

                                <?= (int)$row['leave_days'] ?>

                            </td>


                            <td>

                                <?= (int)$row['academic_year_absent_days'] ?>

                            </td>


                            <td>

                                <?= e($row['attendance_percentage']) ?>%

                            </td>


                            <td>

                                <?php if ($row['status'] === 'مستحق'): ?>

                                    <span class="badge bg-success status-badge">

                                        <?= e($row['status']) ?>

                                    </span>

                                <?php else: ?>

                                    <span class="badge bg-danger status-badge">

                                        <?= e($row['status']) ?>

                                    </span>

                                <?php endif; ?>

                            </td>

                        </tr>


                    <?php endforeach; ?>


                </tbody>

            </table>


        </div>


        <!-- Print PDF -->

        <div class="mt-3 no-print">

            <button
                onclick="window.print()"
                class="btn btn-secondary"
            >

                <i class="fas fa-print"></i>

                چاپ

            </button>


            <button
                onclick="exportPDF()"
                class="btn btn-danger"
            >

                <i class="fas fa-file-pdf"></i>

                PDF

            </button>

        </div>


    <?php elseif (
        $_SERVER['REQUEST_METHOD'] === 'GET'
        &&
        (
            $filters['academic_year_id'] > 0
            ||
            $filters['month'] > 0
        )
    ): ?>


        <div class="alert alert-warning">

            د غوره شویو فلټرونو لپاره معلومات ونه موندل شول.

        </div>


    <?php else: ?>


        <div class="alert alert-secondary">

            مهرباني وکړئ اکاډمیک کال او میاشت وټاکئ او بیا لټون وکړئ.

        </div>


    <?php endif; ?>


</div>


<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>


<script>

document.addEventListener('DOMContentLoaded', function () {

    const classSelect = document.getElementById('class_id');

    const sectionSelect = document.getElementById('section_id');

    const studentSelect = document.getElementById('student_id');


    if (classSelect && sectionSelect && studentSelect) {

        function loadStudents() {

            const classId = classSelect.value;

            const sectionId = sectionSelect.value;


            if (classId && sectionId) {

                fetch(
                    'get_students.php?class_id=' +
                    encodeURIComponent(classId) +
                    '&section_id=' +
                    encodeURIComponent(sectionId)
                )

                .then(function (response) {

                    if (!response.ok) {
                        throw new Error('Network response error');
                    }

                    return response.json();
                })

                .then(function (data) {

                    studentSelect.innerHTML =
                        '<option value="">ټول</option>';


                    data.forEach(function (student) {

                        const option =
                            document.createElement('option');


                        option.value =
                            student.id;


                        option.textContent =
                            student.name;


                        studentSelect.appendChild(option);
                    });
                })

                .catch(function (error) {

                    console.error(
                        'Error loading students:',
                        error
                    );
                });

            } else {

                studentSelect.innerHTML =
                    '<option value="">ټول</option>';
            }
        }


        classSelect.addEventListener(
            'change',
            loadStudents
        );


        sectionSelect.addEventListener(
            'change',
            loadStudents
        );
    }

});


function exportPDF() {

    const element =
        document.getElementById('reportContent');


    const options = {

        margin: 0.3,

        filename: 'attendance_report.pdf',

        image: {

            type: 'jpeg',

            quality: 0.98
        },

        html2canvas: {

            scale: 2
        },

        jsPDF: {

            unit: 'in',

            format: 'a4',

            orientation: 'landscape'
        }
    };


    html2pdf()

        .set(options)

        .from(element)

        .save();
}

</script>


</body>

</html>