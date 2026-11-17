
```php
<?php
// ================================================================
// FILE: attendance_policy.php
// Smart School Management System
// Attendance Policy Management
// ================================================================

session_start();

require_once 'database.php';


// ================================================================
// یوازې Admin ته اجازه
// ================================================================

if (!isset($_SESSION['role_id']) || (int)$_SESSION['role_id'] !== 1) {
    header('Location: final_login.php');
    exit;
}


// ================================================================
// Variables
// ================================================================

$message = '';
$error = '';


// ================================================================
// CSRF Token
// ================================================================

if (empty($_SESSION['attendance_policy_csrf'])) {
    $_SESSION['attendance_policy_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['attendance_policy_csrf'];


// ================================================================
// د اکاډمیک کلونو راوړل
// ================================================================

try {

    $stmt = $pdo->query("
        SELECT id, year_name
        FROM academic_year
        ORDER BY year_name DESC
    ");

    $academicYears = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $academicYears = [];

    $error = 'د اکاډمیک کلونو ترلاسه کولو کې ستونزه: ' . $e->getMessage();
}


// ================================================================
// Save / Update / Delete
// ================================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ============================================================
    // CSRF Validation
    // ============================================================

    $postedToken = isset($_POST['csrf_token'])
        ? (string)$_POST['csrf_token']
        : '';

    if (
        empty($postedToken) ||
        !hash_equals($csrfToken, $postedToken)
    ) {

        $error = 'امنیتي غوښتنه معتبره نه ده. مهرباني وکړئ پاڼه بیا تازه کړئ.';

    } else {


        // ========================================================
        // DELETE POLICY
        // ========================================================

        if (isset($_POST['delete_policy'])) {

            $policy_id = isset($_POST['policy_id'])
                ? (int)$_POST['policy_id']
                : 0;


            if ($policy_id <= 0) {

                $error = 'د حذف لپاره معتبر Policy ID موجود نه دی.';

            } else {

                try {

                    // Check policy exists
                    $checkStmt = $pdo->prepare("
                        SELECT id
                        FROM attendance_policy
                        WHERE id = ?
                        LIMIT 1
                    ");

                    $checkStmt->execute([
                        $policy_id
                    ]);

                    $policy = $checkStmt->fetch(PDO::FETCH_ASSOC);


                    if (!$policy) {

                        $error = 'دغه د حاضریو پالیسي پیدا نه شوه.';

                    } else {

                        // Delete
                        $deleteStmt = $pdo->prepare("
                            DELETE FROM attendance_policy
                            WHERE id = ?
                        ");

                        $deleteStmt->execute([
                            $policy_id
                        ]);


                        if ($deleteStmt->rowCount() > 0) {

                            $message = 'د حاضریو پالیسي په بریالیتوب سره حذف شوه.';

                        } else {

                            $error = 'پالیسي حذف نه شوه.';
                        }
                    }

                } catch (PDOException $e) {

                    $error = 'د پالیسي حذف کولو کې ستونزه: ' . $e->getMessage();
                }
            }
        }


        // ========================================================
        // SAVE / UPDATE POLICY
        // ========================================================

        elseif (isset($_POST['save_policy'])) {

            $academic_year_id = isset($_POST['academic_year_id'])
                ? (int)$_POST['academic_year_id']
                : 0;


            $max_absent_days = isset($_POST['max_absent_days'])
                ? (int)$_POST['max_absent_days']
                : -1;


            $policy_id = isset($_POST['policy_id'])
                ? (int)$_POST['policy_id']
                : 0;


            // ====================================================
            // Validation
            // ====================================================

            if ($academic_year_id <= 0) {

                $error = 'مهرباني وکړئ یو معتبر اکاډمیک کال وټاکئ.';

            } elseif ($max_absent_days < 0) {

                $error = 'د غیر حاضریو شمېر باید صفر یا له صفر څخه زیات وي.';

            } else {

                try {


                    // =================================================
                    // UPDATE
                    // =================================================

                    if ($policy_id > 0) {

                        // Check policy
                        $checkPolicyStmt = $pdo->prepare("
                            SELECT id
                            FROM attendance_policy
                            WHERE id = ?
                            LIMIT 1
                        ");

                        $checkPolicyStmt->execute([
                            $policy_id
                        ]);

                        $existingPolicy = $checkPolicyStmt->fetch(PDO::FETCH_ASSOC);


                        if (!$existingPolicy) {

                            $error = 'هغه پالیسي چې تاسو یې تازه کول غواړئ پیدا نه شوه.';

                        } else {

                            // Check duplicate academic year
                            $duplicateStmt = $pdo->prepare("
                                SELECT id
                                FROM attendance_policy
                                WHERE academic_year_id = ?
                                AND id != ?
                                LIMIT 1
                            ");

                            $duplicateStmt->execute([
                                $academic_year_id,
                                $policy_id
                            ]);

                            $duplicatePolicy = $duplicateStmt->fetch(PDO::FETCH_ASSOC);


                            if ($duplicatePolicy) {

                                $error = 'د دې اکاډمیک کال لپاره لا دمخه یوه پالیسي موجوده ده.';

                            } else {

                                $updateStmt = $pdo->prepare("
                                    UPDATE attendance_policy
                                    SET
                                        academic_year_id = ?,
                                        max_absent_days = ?
                                    WHERE id = ?
                                ");

                                $updateStmt->execute([
                                    $academic_year_id,
                                    $max_absent_days,
                                    $policy_id
                                ]);


                                $message = 'د حاضریو پالیسي په بریالیتوب سره تازه شوه.';
                            }
                        }

                    }


                    // =================================================
                    // INSERT NEW POLICY
                    // =================================================

                    else {

                        // Check existing policy for academic year
                        $checkStmt = $pdo->prepare("
                            SELECT id
                            FROM attendance_policy
                            WHERE academic_year_id = ?
                            LIMIT 1
                        ");

                        $checkStmt->execute([
                            $academic_year_id
                        ]);

                        $existingPolicy = $checkStmt->fetch(PDO::FETCH_ASSOC);


                        if ($existingPolicy) {

                            $error = 'د دې اکاډمیک کال لپاره لا دمخه یوه پالیسي موجوده ده. د Update icon وکاروئ.';

                        } else {

                            $insertStmt = $pdo->prepare("
                                INSERT INTO attendance_policy
                                (
                                    academic_year_id,
                                    max_absent_days
                                )
                                VALUES (?, ?)
                            ");

                            $insertStmt->execute([
                                $academic_year_id,
                                $max_absent_days
                            ]);


                            $message = 'د حاضریو پالیسي په بریالیتوب سره خوندي شوه.';
                        }
                    }

                } catch (PDOException $e) {

                    $error = 'د پالیسي خوندي کولو کې ستونزه: ' . $e->getMessage();
                }
            }
        }
    }
}


// ================================================================
// د attendance_policy table columns معلومول
// ================================================================

$hasUpdatedAt = false;

try {

    $columnsStmt = $pdo->query("
        DESCRIBE attendance_policy
    ");

    $policyColumns = $columnsStmt->fetchAll(PDO::FETCH_ASSOC);


    foreach ($policyColumns as $column) {

        if ($column['Field'] === 'updated_at') {

            $hasUpdatedAt = true;

            break;
        }
    }

} catch (PDOException $e) {

    $policyColumns = [];

    if (empty($error)) {

        $error = 'د attendance_policy جدول د معلوماتو ترلاسه کولو کې ستونزه: ' . $e->getMessage();
    }
}


// ================================================================
// د اوسنیو پالیسیو راوړل
// ================================================================

try {

    $updatedAtSelect = $hasUpdatedAt
        ? 'p.updated_at'
        : 'NULL AS updated_at';


    $stmt = $pdo->query("
        SELECT
            p.id,
            p.academic_year_id,
            p.max_absent_days,
            $updatedAtSelect,
            a.year_name AS academic_year_name

        FROM attendance_policy p

        INNER JOIN academic_year a
            ON p.academic_year_id = a.id

        ORDER BY a.year_name DESC
    ");


    $policies = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $policies = [];

    if (empty($error)) {

        $error = 'د حاضریو پالیسیو ترلاسه کولو کې ستونزه: ' . $e->getMessage();
    }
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

    <title>د حاضریو پالیسي</title>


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
            font-family: Arial, sans-serif;
        }


        .page-title {
            font-weight: bold;
        }


        .policy-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
        }


        .card-header {
            font-weight: bold;
        }


        .table-responsive {
            overflow-x: auto;
        }


        .action-buttons {
            display: flex;
            gap: 6px;
            justify-content: center;
            align-items: center;
        }


        .action-buttons .btn {
            width: 38px;
            height: 34px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0;
        }


        .edit-mode {
            border: 2px solid #ffc107;
        }


    </style>

</head>


<body>


<div class="container mt-4 mb-5">


    <!-- =========================================================
         Header
    ========================================================== -->

    <div class="d-flex justify-content-between align-items-center mb-4">

        <div>

            <h2 class="page-title">

                <i class="fas fa-cogs text-primary"></i>

                د حاضریو پالیسي

            </h2>


            <p class="text-muted mb-0">

                د هر اکاډمیک کال لپاره د غیر حاضریو اعظمي حد وټاکئ.

            </p>

        </div>


        <a
            href="admin_dashboard.php"
            class="btn btn-secondary"
        >

            <i class="fas fa-arrow-right"></i>

            بیرته

        </a>

    </div>


    <!-- =========================================================
         Success Message
    ========================================================== -->

    <?php if (!empty($message)): ?>

        <div class="alert alert-success alert-dismissible fade show">

            <i class="fas fa-check-circle"></i>

            <?= htmlspecialchars(
                $message,
                ENT_QUOTES,
                'UTF-8'
            ) ?>


            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
            ></button>

        </div>

    <?php endif; ?>


    <!-- =========================================================
         Error Message
    ========================================================== -->

    <?php if (!empty($error)): ?>

        <div class="alert alert-danger alert-dismissible fade show">

            <i class="fas fa-exclamation-circle"></i>

            <?= htmlspecialchars(
                $error,
                ENT_QUOTES,
                'UTF-8'
            ) ?>


            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
            ></button>

        </div>

    <?php endif; ?>


    <!-- =========================================================
         Policy Form
    ========================================================== -->

    <div
        class="card policy-card mb-4"
        id="policyFormCard"
    >

        <div class="card-header bg-primary text-white">

            <i class="fas fa-sliders-h"></i>

            د غیر حاضریو اعظمي حد ټاکل

        </div>


        <div class="card-body">


            <form
                method="POST"
                id="policyForm"
            >


                <!-- CSRF Token -->

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(
                        $csrfToken,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                >


                <!-- Policy ID -->

                <input
                    type="hidden"
                    name="policy_id"
                    id="policy_id"
                    value=""
                >


                <div class="row g-3">


                    <!-- Academic Year -->

                    <div class="col-md-5">

                        <label
                            for="academic_year_id"
                            class="form-label"
                        >

                            اکاډمیک کال

                            <span class="text-danger">*</span>

                        </label>


                        <select
                            name="academic_year_id"
                            id="academic_year_id"
                            class="form-select"
                            required
                        >

                            <option value="">

                                -- اکاډمیک کال غوره کړئ --

                            </option>


                            <?php foreach ($academicYears as $ay): ?>

                                <option
                                    value="<?= (int)$ay['id'] ?>"
                                >

                                    <?= htmlspecialchars(
                                        $ay['year_name'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>

                                </option>

                            <?php endforeach; ?>


                        </select>

                    </div>


                    <!-- Max Absent Days -->

                    <div class="col-md-4">

                        <label
                            for="max_absent_days"
                            class="form-label"
                        >

                            د غیر حاضریو اعظمي شمېر

                            <span class="text-danger">*</span>

                        </label>


                        <input
                            type="number"
                            name="max_absent_days"
                            id="max_absent_days"
                            class="form-control"
                            min="0"
                            placeholder="مثلاً: 40"
                            required
                        >

                    </div>


                    <!-- Save / Update Button -->

                    <div
                        class="col-md-3 d-flex align-items-end"
                    >

                        <button
                            type="submit"
                            name="save_policy"
                            id="saveButton"
                            class="btn btn-primary w-100"
                        >

                            <i class="fas fa-save"></i>

                            خوندي کول

                        </button>

                    </div>


                </div>


                <!-- Cancel Edit -->

                <div
                    id="cancelEditBox"
                    class="mt-3 d-none"
                >

                    <button
                        type="button"
                        class="btn btn-secondary"
                        onclick="cancelEdit()"
                    >

                        <i class="fas fa-times"></i>

                        د Update حالت لغوه کول

                    </button>

                </div>


            </form>

        </div>

    </div>


    <!-- =========================================================
         Current Policies
    ========================================================== -->

    <div class="card policy-card">


        <div class="card-header bg-white">

            <i class="fas fa-list"></i>

            اوسني د حاضریو قوانین

        </div>


        <div class="card-body">


            <?php if (!empty($policies)): ?>


                <div class="table-responsive">


                    <table
                        class="table table-bordered table-hover align-middle text-center"
                    >


                        <thead class="table-light">

                            <tr>

                                <th>#</th>

                                <th>اکاډمیک کال</th>

                                <th>د غیر حاضریو اعظمي حد</th>

                                <th>وروستی تازه کول</th>

                                <th>Action</th>

                            </tr>

                        </thead>


                        <tbody>


                            <?php foreach ($policies as $index => $policy): ?>


                                <tr>


                                    <!-- Number -->

                                    <td>

                                        <?= $index + 1 ?>

                                    </td>


                                    <!-- Academic Year -->

                                    <td>

                                        <?= htmlspecialchars(
                                            $policy['academic_year_name'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>

                                    </td>


                                    <!-- Max Absent Days -->

                                    <td>

                                        <span class="badge bg-danger fs-6">

                                            <?= (int)$policy['max_absent_days'] ?>

                                            ورځې

                                        </span>

                                    </td>


                                    <!-- Updated At -->

                                    <td>

                                        <?php if (!empty($policy['updated_at'])): ?>

                                            <?= htmlspecialchars(
                                                $policy['updated_at'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>

                                        <?php else: ?>

                                            <span class="text-muted">

                                                ثبت نه دی

                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <!-- =================================================
                                         ACTION ICONS
                                    ================================================== -->

                                    <td>

                                        <div class="action-buttons">


                                            <!-- UPDATE ICON -->

                                            <button
                                                type="button"
                                                class="btn btn-warning btn-sm"
                                                title="Update"
                                                aria-label="Update"
                                                onclick="editPolicy(
                                                    <?= (int)$policy['id'] ?>,
                                                    <?= (int)$policy['academic_year_id'] ?>,
                                                    <?= (int)$policy['max_absent_days'] ?>
                                                )"
                                            >

                                                <i class="fas fa-edit"></i>

                                            </button>


                                            <!-- DELETE ICON -->

                                            <form
                                                method="POST"
                                                style="display:inline;"
                                                onsubmit="return confirm(
                                                    'ایا تاسو ډاډه یاست چې دا د حاضریو پالیسي حذف کول غواړئ؟'
                                                );"
                                            >


                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= htmlspecialchars(
                                                        $csrfToken,
                                                        ENT_QUOTES,
                                                        'UTF-8'
                                                    ) ?>"
                                                >


                                                <input
                                                    type="hidden"
                                                    name="policy_id"
                                                    value="<?= (int)$policy['id'] ?>"
                                                >


                                                <button
                                                    type="submit"
                                                    name="delete_policy"
                                                    class="btn btn-danger btn-sm"
                                                    title="Delete"
                                                    aria-label="Delete"
                                                >

                                                    <i class="fas fa-trash"></i>

                                                </button>


                                            </form>


                                        </div>

                                    </td>


                                </tr>


                            <?php endforeach; ?>


                        </tbody>


                    </table>

                </div>


            <?php else: ?>


                <div class="text-center text-muted p-4">


                    <i class="fas fa-info-circle fa-2x mb-2"></i>


                    <p class="mb-0">

                        تر اوسه د هیڅ اکاډمیک کال لپاره د حاضریو پالیسي نه ده ټاکل شوې.

                    </p>


                </div>


            <?php endif; ?>


        </div>

    </div>


</div>


<!-- =============================================================
     Bootstrap JS
============================================================== -->

<script
    src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js"
></script>


<script>


    // ============================================================
    // Edit Policy
    // ============================================================

    function editPolicy(
        policyId,
        academicYearId,
        maxAbsentDays
    ) {

        // Policy ID
        document.getElementById('policy_id').value = policyId;


        // Academic Year
        document.getElementById('academic_year_id').value =
            academicYearId;


        // Maximum Absent Days
        document.getElementById('max_absent_days').value =
            maxAbsentDays;


        // Change save button
        const saveButton =
            document.getElementById('saveButton');


        saveButton.innerHTML =
            '<i class="fas fa-save"></i> Update کول';


        saveButton.classList.remove('btn-primary');

        saveButton.classList.add('btn-warning');


        // Show cancel button
        document
            .getElementById('cancelEditBox')
            .classList.remove('d-none');


        // Add edit mode
        document
            .getElementById('policyFormCard')
            .classList.add('edit-mode');


        // Scroll to form
        document
            .getElementById('policyForm')
            .scrollIntoView({
                behavior: 'smooth',
                block: 'center'
            });

    }


    // ============================================================
    // Cancel Edit
    // ============================================================

    function cancelEdit() {

        document.getElementById('policy_id').value = '';

        document.getElementById('academic_year_id').value = '';

        document.getElementById('max_absent_days').value = '';


        const saveButton =
            document.getElementById('saveButton');


        saveButton.innerHTML =
            '<i class="fas fa-save"></i> خوندي کول';


        saveButton.classList.remove('btn-warning');

        saveButton.classList.add('btn-primary');


        document
            .getElementById('cancelEditBox')
            .classList.add('d-none');


        document
            .getElementById('policyFormCard')
            .classList.remove('edit-mode');

    }


</script>


</body>

</html>
```
