```php
<?php
// ================================================================
// FILE: attendance_annual_report.php
// Smart School Management System
// Annual Student Attendance Report
// ================================================================

session_start();

require_once 'database.php';

// ================================================================
// ADMIN ACCESS
// ================================================================

if (!isset($_SESSION['role_id']) || (int)$_SESSION['role_id'] !== 1) {
    header('Location: final_login.php');
    exit;
}

// ================================================================
// VARIABLES
// ================================================================

$error = '';

$academicYears = [];
$classes = [];
$sections = [];
$reportRows = [];

$selectedAcademicYear = isset($_GET['academic_year_id'])
    ? (int)$_GET['academic_year_id']
    : 0;

$selectedClass = isset($_GET['class_id'])
    ? (int)$_GET['class_id']
    : 0;

$selectedSection = isset($_GET['section_id'])
    ? (int)$_GET['section_id']
    : 0;

$search = isset($_GET['search'])
    ? trim($_GET['search'])
    : '';

$maxAbsentDays = 0;

$selectedYearName = '';

$academicStart = null;
$academicEnd = null;

$dateFrom = '';
$dateTo = '';

// ================================================================
// HELPER
// ================================================================

function h($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// ================================================================
// LOAD ACADEMIC YEARS
// ================================================================

try {

    $stmt = $pdo->query("
        SELECT
            id,
            year_name,
            start_date,
            end_date
        FROM academic_year
        ORDER BY start_date DESC, id DESC
    ");

    $academicYears = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $error = 'د اکاډمیک کلونو په ترلاسه کولو کې ستونزه: '
        . $e->getMessage();
}

// ================================================================
// GET SELECTED ACADEMIC YEAR
// ================================================================

if (
    empty($error) &&
    $selectedAcademicYear > 0
) {

    foreach ($academicYears as $year) {

        if (
            (int)$year['id'] ===
            $selectedAcademicYear
        ) {

            $selectedYearName =
                $year['year_name'];

            if (
                !empty($year['start_date']) &&
                !empty($year['end_date'])
            ) {

                try {

                    $academicStart =
                        new DateTime(
                            $year['start_date']
                        );

                    $academicEnd =
                        new DateTime(
                            $year['end_date']
                        );

                    $dateFrom =
                        $academicStart->format(
                            'Y-m-d'
                        );

                    $dateTo =
                        $academicEnd->format(
                            'Y-m-d'
                        );

                } catch (Exception $e) {

                    $error =
                        'د اکاډمیک کال د نېټو په لوستلو کې ستونزه: '
                        . $e->getMessage();
                }
            }

            break;
        }
    }

    if (
        $selectedYearName === '' &&
        empty($error)
    ) {

        $error =
            'ټاکل شوی اکاډمیک کال ونه موندل شو.';
    }
}

// ================================================================
// VALIDATE ACADEMIC DATE RANGE
// ================================================================

if (
    empty($error) &&
    $selectedAcademicYear > 0
) {

    if (
        $academicStart === null ||
        $academicEnd === null
    ) {

        $error =
            'د ټاکل شوي اکاډمیک کال start_date او end_date موجود نه دي.';
    }

    if (
        empty($error) &&
        $academicStart > $academicEnd
    ) {

        $error =
            'د اکاډمیک کال د پیل نېټه باید د پای نېټې څخه مخکې وي.';
    }
}

// ================================================================
// LOAD ATTENDANCE POLICY
// ================================================================

if (
    empty($error) &&
    $selectedAcademicYear > 0
) {

    try {

        $policyStmt = $pdo->prepare("
            SELECT
                max_absent_days
            FROM attendance_policy
            WHERE academic_year_id = ?
            LIMIT 1
        ");

        $policyStmt->execute([
            $selectedAcademicYear
        ]);

        $policy =
            $policyStmt->fetch(
                PDO::FETCH_ASSOC
            );

        if ($policy) {

            $maxAbsentDays =
                (int)$policy['max_absent_days'];

        } else {

            $maxAbsentDays = 0;
        }

    } catch (PDOException $e) {

        $error =
            'د حاضري Policy ترلاسه کولو کې ستونزه: '
            . $e->getMessage();
    }
}

// ================================================================
// LOAD CLASSES
// ================================================================

try {

    $stmt = $pdo->query("
        SELECT
            class_id AS id,
            class_name AS name
        FROM classes
        ORDER BY class_name ASC
    ");

    $classes =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (PDOException $e) {

    $classes = [];
}

// ================================================================
// LOAD SECTIONS
// ================================================================

try {

    $stmt = $pdo->query("
        SELECT
            section_id AS id,
            section_name AS name
        FROM sections
        ORDER BY section_name ASC
    ");

    $sections =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (PDOException $e) {

    $sections = [];
}

// ================================================================
// LOAD ANNUAL REPORT
// ================================================================

if (
    empty($error) &&
    $selectedAcademicYear > 0 &&
    $academicStart !== null &&
    $academicEnd !== null
) {

    try {

        // ========================================================
        // STUDENT FILTERS
        // ========================================================

        $studentWhere = [];

        $studentParams = [];

        // --------------------------------------------------------
        // CLASS FILTER
        // --------------------------------------------------------

        if ($selectedClass > 0) {

            $studentWhere[] =
                's.class_id = ?';

            $studentParams[] =
                $selectedClass;
        }

        // --------------------------------------------------------
        // SECTION FILTER
        // --------------------------------------------------------

        if ($selectedSection > 0) {

            $studentWhere[] =
                's.section_id = ?';

            $studentParams[] =
                $selectedSection;
        }

        // --------------------------------------------------------
        // SEARCH FILTER
        // --------------------------------------------------------

        if ($search !== '') {

            $studentWhere[] = "
                (
                    s.student_name LIKE ?
                    OR s.first_name LIKE ?
                    OR s.last_name LIKE ?
                )
            ";

            $searchValue =
                '%' . $search . '%';

            $studentParams[] =
                $searchValue;

            $studentParams[] =
                $searchValue;

            $studentParams[] =
                $searchValue;
        }

        // ========================================================
        // STUDENT WHERE SQL
        // ========================================================

        $studentWhereSql = '';

        if (!empty($studentWhere)) {

            $studentWhereSql =
                'WHERE ' .
                implode(
                    ' AND ',
                    $studentWhere
                );
        }

        // ========================================================
        // STUDENT NAME
        // ========================================================

        $studentNameSql = "

            CASE

                WHEN COALESCE(
                    s.student_name,
                    ''
                ) <> ''

                THEN s.student_name

                ELSE TRIM(
                    CONCAT(
                        COALESCE(
                            s.first_name,
                            ''
                        ),
                        ' ',
                        COALESCE(
                            s.last_name,
                            ''
                        )
                    )
                )

            END

        ";

        // ========================================================
        // MAIN QUERY
        // ========================================================
        //
        // IMPORTANT:
        //
        // We calculate the whole academic year's attendance
        // in one query.
        //
        // This avoids executing one query per student.
        //
        // ========================================================

        $sql = "

            SELECT

                s.student_id AS student_id,

                $studentNameSql AS student_name,

                c.class_name AS class_name,

                sec.section_name AS section_name,

                COALESCE(
                    SUM(
                        CASE
                            WHEN LOWER(
                                TRIM(a.status)
                            ) IN (
                                'present',
                                'p',
                                'حاضر',
                                'حاضری'
                            )
                            THEN 1
                            ELSE 0
                        END
                    ),
                    0
                ) AS present_days,

                COALESCE(
                    SUM(
                        CASE
                            WHEN LOWER(
                                TRIM(a.status)
                            ) IN (
                                'absent',
                                'a',
                                'غیر حاضر',
                                'غیرحاضر',
                                'غیابت'
                            )
                            THEN 1
                            ELSE 0
                        END
                    ),
                    0
                ) AS absent_days,

                COALESCE(
                    SUM(
                        CASE
                            WHEN LOWER(
                                TRIM(a.status)
                            ) IN (
                                'late',
                                'l',
                                'ناوخته',
                                'ناوخته حاضر'
                            )
                            THEN 1
                            ELSE 0
                        END
                    ),
                    0
                ) AS late_days,

                COALESCE(
                    SUM(
                        CASE
                            WHEN LOWER(
                                TRIM(a.status)
                            ) IN (
                                'leave',
                                'رخصت',
                                'اجازه'
                            )
                            THEN 1
                            ELSE 0
                        END
                    ),
                    0
                ) AS leave_days,

                COUNT(
                    a.student_id
                ) AS total_days

            FROM student s

            LEFT JOIN classes c
                ON s.class_id = c.class_id

            LEFT JOIN sections sec
                ON s.section_id = sec.section_id

            LEFT JOIN attendance_student a
                ON a.student_id = s.student_id

                AND a.attendance_date
                BETWEEN ? AND ?

            $studentWhereSql

            GROUP BY

                s.student_id,
                student_name,
                c.class_name,
                sec.section_name

            ORDER BY
                student_name ASC

        ";

        // ========================================================
        // QUERY PARAMETERS
        // ========================================================

        $params = [

            $academicStart->format(
                'Y-m-d'
            ),

            $academicEnd->format(
                'Y-m-d'
            )

        ];

        foreach (
            $studentParams
            as $param
        ) {

            $params[] =
                $param;
        }

        // ========================================================
        // EXECUTE
        // ========================================================

        $stmt =
            $pdo->prepare($sql);

        $stmt->execute(
            $params
        );

        $rows =
            $stmt->fetchAll(
                PDO::FETCH_ASSOC
            );

        // ========================================================
        // BUILD REPORT ROWS
        // ========================================================

        foreach ($rows as $row) {

            $present =
                (int)$row['present_days'];

            $absent =
                (int)$row['absent_days'];

            $late =
                (int)$row['late_days'];

            $leave =
                (int)$row['leave_days'];

            $totalDays =
                $present +
                $absent +
                $late +
                $leave;

            // ====================================================
            // ATTENDANCE POSITIVE DAYS
            // ====================================================
            //
            // Present + Late
            //
            // ====================================================

            $attendancePositiveDays =
                $present +
                $late;

            // ====================================================
            // ATTENDANCE PERCENTAGE
            // ====================================================

            $attendancePercentage = 0;

            if ($totalDays > 0) {

                $attendancePercentage =
                    round(
                        (
                            $attendancePositiveDays
                            /
                            $totalDays
                        ) * 100,
                        2
                    );
            }

            // ====================================================
            // RESULT
            // ====================================================

            if ($maxAbsentDays > 0) {

                if (
                    $absent >
                    $maxAbsentDays
                ) {

                    $result =
                        'ناکام';

                    $resultClass =
                        'danger';

                } else {

                    $result =
                        'بریالی';

                    $resultClass =
                        'success';
                }

            } else {

                $result =
                    'Policy نشته';

                $resultClass =
                    'secondary';
            }

            // ====================================================
            // ADD ROW
            // ====================================================

            $reportRows[] = [

                'student_id' =>
                    (int)$row['student_id'],

                'student_name' =>
                    $row['student_name'],

                'class_name' =>
                    $row['class_name'] ?? '-',

                'section_name' =>
                    $row['section_name'] ?? '-',

                'present_days' =>
                    $present,

                'absent_days' =>
                    $absent,

                'late_days' =>
                    $late,

                'leave_days' =>
                    $leave,

                'total_days' =>
                    $totalDays,

                'attendance_percentage' =>
                    $attendancePercentage,

                'academic_year_absent_days' =>
                    $absent,

                'status' =>
                    $result,

                'status_class' =>
                    $resultClass
            ];
        }

    } catch (PDOException $e) {

        $error =
            'د کلني حاضري راپور په جوړولو کې ستونزه: '
            . $e->getMessage();

    } catch (Exception $e) {

        $error =
            'د کلني حاضري راپور په جوړولو کې ستونزه: '
            . $e->getMessage();
    }
}

// ================================================================
// STATISTICS
// ================================================================

$totalStudents =
    count($reportRows);

$totalPassed = 0;

$totalFailed = 0;

$totalPolicyMissing = 0;

$totalPresent = 0;

$totalAbsent = 0;

$totalLate = 0;

$totalLeave = 0;

$totalAttendanceDays = 0;

foreach (
    $reportRows
    as $row
) {

    $totalPresent +=
        (int)$row['present_days'];

    $totalAbsent +=
        (int)$row['absent_days'];

    $totalLate +=
        (int)$row['late_days'];

    $totalLeave +=
        (int)$row['leave_days'];

    $totalAttendanceDays +=
        (int)$row['total_days'];

    if (
        $row['status'] ===
        'بریالی'
    ) {

        $totalPassed++;

    } elseif (
        $row['status'] ===
        'ناکام'
    ) {

        $totalFailed++;

    } else {

        $totalPolicyMissing++;
    }
}

// ================================================================
// OVERALL ATTENDANCE PERCENTAGE
// ================================================================

$overallAttendancePercentage = 0;

if (
    $totalAttendanceDays > 0
) {

    $overallAttendancePercentage =
        round(
            (
                (
                    $totalPresent +
                    $totalLate
                )
                /
                $totalAttendanceDays
            ) * 100,
            2
        );
}

// ================================================================
// CSV EXPORT
// ================================================================

if (
    isset($_GET['export']) &&
    $_GET['export'] === 'csv' &&
    !empty($reportRows)
) {

    header(
        'Content-Type: text/csv; charset=utf-8'
    );

    header(
        'Content-Disposition: attachment; filename="attendance_annual_report.csv"'
    );

    header(
        'Pragma: no-cache'
    );

    header(
        'Expires: 0'
    );

    $output =
        fopen(
            'php://output',
            'w'
        );

    // UTF-8 BOM for Excel

    fputs(
        $output,
        "\xEF\xBB\xBF"
    );

    // CSV Header

    fputcsv(
        $output,
        [

            'شماره',

            'د زده کوونکي نمبر',

            'نوم',

            'ټولګی',

            'برخه',

            'حاضر',

            'غیر حاضر',

            'ناوخته',

            'رخصت',

            'ټولې ثبت شوې ورځې',

            'د کال غیر حاضري',

            'حاضري فیصدي',

            'اعظمي غیر حاضري',

            'پایله'
        ]
    );

    $number = 1;

    foreach (
        $reportRows
        as $row
    ) {

        fputcsv(
            $output,
            [

                $number++,

                $row['student_id'],

                $row['student_name'],

                $row['class_name'],

                $row['section_name'],

                $row['present_days'],

                $row['absent_days'],

                $row['late_days'],

                $row['leave_days'],

                $row['total_days'],

                $row['academic_year_absent_days'],

                $row['attendance_percentage'] . '%',

                $maxAbsentDays > 0
                    ? $maxAbsentDays
                    : '-',

                $row['status']
            ]
        );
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

    <title>
        د زده‌کوونکو کلنی حاضري راپور
    </title>

    <!-- Bootstrap RTL -->

    <link
        href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.rtl.min.css"
        rel="stylesheet"
    >

    <!-- Font Awesome -->

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"
    >

    <style>

        body {

            background: #f5f7fb;

            font-family:
                Arial,
                Tahoma,
                sans-serif;
        }

        .page-title {

            font-weight: 700;
        }

        .main-card {

            border: none;

            border-radius: 14px;

            box-shadow:
                0 4px 18px
                rgba(0, 0, 0, .08);
        }

        .stat-card {

            border: none;

            border-radius: 14px;

            box-shadow:
                0 4px 15px
                rgba(0, 0, 0, .07);

            height: 100%;
        }

        .stat-number {

            font-size: 28px;

            font-weight: bold;
        }

        .table th {

            white-space: nowrap;

            vertical-align: middle;
        }

        .table td {

            vertical-align: middle;
        }

        .result-badge {

            min-width: 90px;

            display: inline-block;
        }

        .report-info {

            border-radius: 12px;
        }

        .percentage-good {

            color: #198754;

            font-weight: bold;
        }

        .percentage-warning {

            color: #fd7e14;

            font-weight: bold;
        }

        .percentage-danger {

            color: #dc3545;

            font-weight: bold;
        }

        .student-name {

            font-weight: 600;
        }

        @media print {

            body {

                background: white !important;
            }

            .no-print {

                display: none !important;
            }

            .main-card,
            .stat-card {

                box-shadow: none !important;

                border: 1px solid #ddd;
            }

            .table {

                font-size: 12px;
            }

            .print-title {

                display: block !important;
            }

        }

        .print-title {

            display: none;

            text-align: center;

            margin-bottom: 20px;
        }

    </style>

</head>

<body>

<div class="container-fluid px-3 px-md-4 mt-4 mb-5">

    <!-- ========================================================
         HEADER
    ========================================================= -->

    <div
        class="d-flex justify-content-between align-items-center mb-4 no-print"
    >

        <div>

            <h2 class="page-title mb-1">

                <i
                    class="fas fa-calendar-check text-primary"
                ></i>

                د زده‌کوونکو کلنی حاضري راپور

            </h2>

            <p class="text-muted mb-0">

                د ټول اکاډمیک کال د زده‌کوونکو د حاضري تفصیلي راپور

            </p>

        </div>

        <div>

            <a
                href="admin_dashboard.php"
                class="btn btn-secondary"
            >

                <i class="fas fa-arrow-right"></i>

                بیرته

            </a>

        </div>

    </div>

    <!-- ========================================================
         PRINT TITLE
    ========================================================= -->

    <div class="print-title">

        <h2>
            د زده‌کوونکو کلنی حاضري راپور
        </h2>

        <?php if ($selectedYearName !== ''): ?>

            <p>

                <strong>
                    اکاډمیک کال:
                </strong>

                <?= h($selectedYearName) ?>

                <br>

                <strong>
                    موده:
                </strong>

                <?= h($dateFrom) ?>

                -
                <?= h($dateTo) ?>

            </p>

        <?php endif; ?>

    </div>

    <!-- ========================================================
         ERROR
    ========================================================= -->

    <?php if (!empty($error)): ?>

        <div class="alert alert-danger">

            <i class="fas fa-exclamation-circle"></i>

            <?= h($error) ?>

        </div>

    <?php endif; ?>

    <!-- ========================================================
         FILTER
    ========================================================= -->

    <div class="card main-card mb-4 no-print">

        <div class="card-header bg-primary text-white">

            <i class="fas fa-filter"></i>

            د کلني راپور فلټر

        </div>

        <div class="card-body">

            <form method="GET">

                <div class="row g-3 align-items-end">

                    <!-- Academic Year -->

                    <div class="col-md-3">

                        <label class="form-label">

                            اکاډمیک کال

                            <span class="text-danger">
                                *
                            </span>

                        </label>

                        <select
                            name="academic_year_id"
                            class="form-select"
                            required
                        >

                            <option value="">

                                -- اکاډمیک کال انتخاب کړئ --

                            </option>

                            <?php foreach (
                                $academicYears
                                as $year
                            ): ?>

                                <option
                                    value="<?= (int)$year['id'] ?>"
                                    <?= (
                                        $selectedAcademicYear ===
                                        (int)$year['id']
                                    )
                                        ? 'selected'
                                        : ''
                                    ?>
                                >

                                    <?= h(
                                        $year['year_name']
                                    ) ?>

                                    <?php if (
                                        !empty($year['start_date']) &&
                                        !empty($year['end_date'])
                                    ): ?>

                                        -
                                        <?= h(
                                            $year['start_date']
                                        ) ?>

                                        تر

                                        <?= h(
                                            $year['end_date']
                                        ) ?>

                                    <?php endif; ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- Class -->

                    <div class="col-md-2">

                        <label class="form-label">

                            ټولګی

                        </label>

                        <select
                            name="class_id"
                            class="form-select"
                        >

                            <option value="">

                                ټول ټولګي

                            </option>

                            <?php foreach (
                                $classes
                                as $class
                            ): ?>

                                <option
                                    value="<?= (int)$class['id'] ?>"
                                    <?= (
                                        $selectedClass ===
                                        (int)$class['id']
                                    )
                                        ? 'selected'
                                        : ''
                                    ?>
                                >

                                    <?= h(
                                        $class['name']
                                    ) ?>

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
                            class="form-select"
                        >

                            <option value="">

                                ټولې برخې

                            </option>

                            <?php foreach (
                                $sections
                                as $section
                            ): ?>

                                <option
                                    value="<?= (int)$section['id'] ?>"
                                    <?= (
                                        $selectedSection ===
                                        (int)$section['id']
                                    )
                                        ? 'selected'
                                        : ''
                                    ?>
                                >

                                    <?= h(
                                        $section['name']
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- Search -->

                    <div class="col-md-3">

                        <label class="form-label">

                            د زده‌کوونکي لټون

                        </label>

                        <input
                            type="text"
                            name="search"
                            class="form-control"
                            value="<?= h($search) ?>"
                            placeholder="د زده‌کوونکي نوم..."
                        >

                    </div>

                    <!-- Submit -->

                    <div class="col-md-2">

                        <button
                            type="submit"
                            class="btn btn-primary w-100"
                        >

                            <i class="fas fa-search"></i>

                            راپور وګورئ

                        </button>

                    </div>

                </div>

            </form>

        </div>

    </div>

    <!-- ========================================================
         ACADEMIC YEAR INFO
    ========================================================= -->

    <?php if (
        $selectedAcademicYear > 0 &&
        empty($error)
    ): ?>

        <div
            class="alert alert-info report-info"
        >

            <div class="row">

                <div class="col-md-4">

                    <strong>

                        <i class="fas fa-calendar"></i>

                        اکاډمیک کال:

                    </strong>

                    <?= h(
                        $selectedYearName
                    ) ?>

                </div>

                <div class="col-md-4">

                    <strong>

                        <i class="fas fa-calendar-day"></i>

                        د راپور موده:

                    </strong>

                    <?= h($dateFrom) ?>

                    تر

                    <?= h($dateTo) ?>

                </div>

                <div class="col-md-4">

                    <strong>

                        <i class="fas fa-user-times"></i>

                        اعظمي غیرحاضري:

                    </strong>

                    <?php if (
                        $maxAbsentDays > 0
                    ): ?>

                        <?= (int)$maxAbsentDays ?>

                        ورځې

                    <?php else: ?>

                        Policy نه ده ټاکل شوې

                    <?php endif; ?>

                </div>

            </div>

        </div>

    <?php endif; ?>

    <!-- ========================================================
         STATISTICS
    ========================================================= -->

    <?php if (
        $selectedAcademicYear > 0 &&
        empty($error)
    ): ?>

        <div class="row g-3 mb-4">

            <!-- Total Students -->

            <div class="col-md-2 col-6">

                <div class="card stat-card">

                    <div class="card-body text-center">

                        <i
                            class="fas fa-users fa-2x text-primary mb-2"
                        ></i>

                        <div class="stat-number">

                            <?= $totalStudents ?>

                        </div>

                        <div class="text-muted">

                            ټول زده‌کوونکي

                        </div>

                    </div>

                </div>

            </div>

            <!-- Passed -->

            <div class="col-md-2 col-6">

                <div class="card stat-card">

                    <div class="card-body text-center">

                        <i
                            class="fas fa-check-circle fa-2x text-success mb-2"
                        ></i>

                        <div
                            class="stat-number text-success"
                        >

                            <?= $totalPassed ?>

                        </div>

                        <div class="text-muted">

                            بریالي

                        </div>

                    </div>

                </div>

            </div>

            <!-- Failed -->

            <div class="col-md-2 col-6">

                <div class="card stat-card">

                    <div class="card-body text-center">

                        <i
                            class="fas fa-times-circle fa-2x text-danger mb-2"
                        ></i>

                        <div
                            class="stat-number text-danger"
                        >

                            <?= $totalFailed ?>

                        </div>

                        <div class="text-muted">

                            ناکام

                        </div>

                    </div>

                </div>

            </div>

            <!-- Total Absent -->

            <div class="col-md-2 col-6">

                <div class="card stat-card">

                    <div class="card-body text-center">

                        <i
                            class="fas fa-user-times fa-2x text-warning mb-2"
                        ></i>

                        <div
                            class="stat-number text-warning"
                        >

                            <?= $totalAbsent ?>

                        </div>

                        <div class="text-muted">

                            ټولې غیرحاضرۍ

                        </div>

                    </div>

                </div>

            </div>

            <!-- Overall Percentage -->

            <div class="col-md-2 col-6">

                <div class="card stat-card">

                    <div class="card-body text-center">

                        <i
                            class="fas fa-chart-line fa-2x text-info mb-2"
                        ></i>

                        <div
                            class="stat-number text-info"
                        >

                            <?= number_format(
                                $overallAttendancePercentage,
                                2
                            ) ?>%

                        </div>

                        <div class="text-muted">

                            عمومي حاضري

                        </div>

                    </div>

                </div>

            </div>

            <!-- Max Absent -->

            <div class="col-md-2 col-6">

                <div class="card stat-card">

                    <div class="card-body text-center">

                        <i
                            class="fas fa-ban fa-2x text-secondary mb-2"
                        ></i>

                        <div
                            class="stat-number text-secondary"
                        >

                            <?= $maxAbsentDays > 0
                                ? (int)$maxAbsentDays
                                : '-'
                            ?>

                        </div>

                        <div class="text-muted">

                            اعظمي غیرحاضري

                        </div>

                    </div>

                </div>

            </div>

        </div>

    <?php endif; ?>

    <!-- ========================================================
         REPORT TABLE
    ========================================================= -->

    <?php if (
        $selectedAcademicYear > 0 &&
        empty($error)
    ): ?>

        <div class="card main-card">

            <div
                class="card-header bg-white d-flex justify-content-between align-items-center"
            >

                <div>

                    <strong>

                        <i
                            class="fas fa-table text-primary"
                        ></i>

                        د زده‌کوونکو کلنی حاضري راپور

                    </strong>

                </div>

                <div class="no-print">

                    <?php if (
                        !empty($reportRows)
                    ): ?>

                        <a
                            href="?<?= h(
                                http_build_query(
                                    array_merge(
                                        $_GET,
                                        [
                                            'export' => 'csv'
                                        ]
                                    )
                                )
                            ) ?>"
                            class="btn btn-success btn-sm"
                        >

                            <i
                                class="fas fa-file-excel"
                            ></i>

                            Excel / CSV

                        </a>

                        <button
                            type="button"
                            class="btn btn-outline-dark btn-sm"
                            onclick="window.print()"
                        >

                            <i
                                class="fas fa-print"
                            ></i>

                            چاپ

                        </button>

                    <?php endif; ?>

                </div>

            </div>

            <div class="card-body">

                <?php if (
                    !empty($reportRows)
                ): ?>

                    <div class="table-responsive">

                        <table
                            class="table table-bordered table-hover text-center align-middle"
                        >

                            <thead class="table-dark">

                                <tr>

                                    <th>
                                        #
                                    </th>

                                    <th>
                                        د زده‌کوونکي نمبر
                                    </th>

                                    <th>
                                        زده‌کوونکی
                                    </th>

                                    <th>
                                        ټولګی
                                    </th>

                                    <th>
                                        برخه
                                    </th>

                                    <th>
                                        حاضر
                                    </th>

                                    <th>
                                        غیر حاضر
                                    </th>

                                    <th>
                                        ناوخته
                                    </th>

                                    <th>
                                        رخصت
                                    </th>

                                    <th>
                                        ټولې ثبت شوې ورځې
                                    </th>

                                    <th>
                                        د کال غیرحاضري
                                    </th>

                                    <th>
                                        حاضري %
                                    </th>

                                    <th>
                                        اعظمي غیرحاضري
                                    </th>

                                    <th>
                                        پایله
                                    </th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php
                                $number = 1;
                                ?>

                                <?php foreach (
                                    $reportRows
                                    as $row
                                ): ?>

                                    <tr>

                                        <!-- Number -->

                                        <td>

                                            <?= $number++ ?>

                                        </td>

                                        <!-- Student ID -->

                                        <td>

                                            <?= (int)$row[
                                                'student_id'
                                            ] ?>

                                        </td>

                                        <!-- Student Name -->

                                        <td
                                            class="text-start"
                                        >

                                            <span
                                                class="student-name"
                                            >

                                                <?= h(
                                                    $row[
                                                        'student_name'
                                                    ]
                                                ) ?>

                                            </span>

                                        </td>

                                        <!-- Class -->

                                        <td>

                                            <?= h(
                                                $row[
                                                    'class_name'
                                                ]
                                            ) ?>

                                        </td>

                                        <!-- Section -->

                                        <td>

                                            <?= h(
                                                $row[
                                                    'section_name'
                                                ]
                                            ) ?>

                                        </td>

                                        <!-- Present -->

                                        <td>

                                            <span
                                                class="badge bg-success"
                                            >

                                                <?= (int)$row[
                                                    'present_days'
                                                ] ?>

                                            </span>

                                        </td>

                                        <!-- Absent -->

                                        <td>

                                            <span
                                                class="badge bg-danger"
                                            >

                                                <?= (int)$row[
                                                    'absent_days'
                                                ] ?>

                                            </span>

                                        </td>

                                        <!-- Late -->

                                        <td>

                                            <span
                                                class="badge bg-warning text-dark"
                                            >

                                                <?= (int)$row[
                                                    'late_days'
                                                ] ?>

                                            </span>

                                        </td>

                                        <!-- Leave -->

                                        <td>

                                            <span
                                                class="badge bg-info"
                                            >

                                                <?= (int)$row[
                                                    'leave_days'
                                                ] ?>

                                            </span>

                                        </td>

                                        <!-- Total Days -->

                                        <td>

                                            <strong>

                                                <?= (int)$row[
                                                    'total_days'
                                                ] ?>

                                            </strong>

                                        </td>

                                        <!-- Academic Year Absent -->

                                        <td>

                                            <span
                                                class="badge bg-danger"
                                            >

                                                <?= (int)$row[
                                                    'academic_year_absent_days'
                                                ] ?>

                                            </span>

                                        </td>

                                        <!-- Percentage -->

                                        <td>

                                            <?php

                                            $percentage =
                                                (float)$row[
                                                    'attendance_percentage'
                                                ];

                                            if (
                                                $percentage >= 80
                                            ) {

                                                $percentageClass =
                                                    'percentage-good';

                                            } elseif (
                                                $percentage >= 60
                                            ) {

                                                $percentageClass =
                                                    'percentage-warning';

                                            } else {

                                                $percentageClass =
                                                    'percentage-danger';
                                            }

                                            ?>

                                            <span
                                                class="<?= h(
                                                    $percentageClass
                                                ) ?>"
                                            >

                                                <?= number_format(
                                                    $percentage,
                                                    2
                                                ) ?>%

                                            </span>

                                        </td>

                                        <!-- Max Absent -->

                                        <td>

                                            <?php if (
                                                $maxAbsentDays > 0
                                            ): ?>

                                                <?= (int)$maxAbsentDays ?>

                                                ورځې

                                            <?php else: ?>

                                                -

                                            <?php endif; ?>

                                        </td>

                                        <!-- Result -->

                                        <td>

                                            <?php if (
                                                $row['status'] ===
                                                'بریالی'
                                            ): ?>

                                                <span
                                                    class="badge bg-success result-badge"
                                                >

                                                    <i
                                                        class="fas fa-check"
                                                    ></i>

                                                    بریالی

                                                </span>

                                            <?php elseif (
                                                $row['status'] ===
                                                'ناکام'
                                            ): ?>

                                                <span
                                                    class="badge bg-danger result-badge"
                                                >

                                                    <i
                                                        class="fas fa-times"
                                                    ></i>

                                                    ناکام

                                                </span>

                                            <?php else: ?>

                                                <span
                                                    class="badge bg-secondary result-badge"
                                                >

                                                    <i
                                                        class="fas fa-minus"
                                                    ></i>

                                                    Policy نشته

                                                </span>

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                    <!-- ==================================================
                         REPORT FOOTER SUMMARY
                    =================================================== -->

                    <div class="row mt-4 no-print">

                        <div class="col-md-12">

                            <div class="alert alert-light border">

                                <div class="row text-center">

                                    <div class="col-md-3">

                                        <strong>
                                            حاضر:
                                        </strong>

                                        <span
                                            class="text-success"
                                        >

                                            <?= $totalPresent ?>

                                        </span>

                                    </div>

                                    <div class="col-md-3">

                                        <strong>
                                            غیر حاضر:
                                        </strong>

                                        <span
                                            class="text-danger"
                                        >

                                            <?= $totalAbsent ?>

                                        </span>

                                    </div>

                                    <div class="col-md-3">

                                        <strong>
                                            ناوخته:
                                        </strong>

                                        <span
                                            class="text-warning"
                                        >

                                            <?= $totalLate ?>

                                        </span>

                                    </div>

                                    <div class="col-md-3">

                                        <strong>
                                            رخصت:
                                        </strong>

                                        <span
                                            class="text-info"
                                        >

                                            <?= $totalLeave ?>

                                        </span>

                                    </div>

                                </div>

                            </div>

                        </div>

                    </div>

                <?php else: ?>

                    <div
                        class="text-center text-muted py-5"
                    >

                        <i
                            class="fas fa-calendar-xmark fa-3x mb-3"
                        ></i>

                        <h5>

                            د دې اکاډمیک کال لپاره
                            د حاضري معلومات پیدا نه شول.

                        </h5>

                        <p class="mb-0">

                            ډاډ ترلاسه کړئ چې
                            د زده‌کوونکو حاضري ثبت شوې ده.

                        </p>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    <?php else: ?>

        <?php if (
            empty($error)
        ): ?>

            <div class="card main-card">

                <div
                    class="card-body text-center py-5"
                >

                    <i
                        class="fas fa-chart-line fa-3x text-primary mb-3"
                    ></i>

                    <h4>

                        د کلني حاضري راپور

                    </h4>

                    <p class="text-muted mb-0">

                        لومړی اکاډمیک کال انتخاب کړئ،
                        بیا د راپور تڼۍ کېکاږئ.

                    </p>

                </div>

            </div>

        <?php endif; ?>

    <?php endif; ?>

</div>

<!-- Bootstrap JS -->

<script
    src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js"
></script>

</body>

</html>
```

