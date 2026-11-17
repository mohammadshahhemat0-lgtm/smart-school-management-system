
<?php
session_start();
require_once 'database.php';
requireRole(1); // یوازې اډمین

$error   = '';
$staff_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($staff_id === 0) {
    header('Location: staff.php');
    exit();
}

// د کارکوونکي اوسني معلومات (معاش هم)
$stmt = $pdo->prepare("
    SELECT s.*, u.username, ss.gross_salary, ss.currency
    FROM staff s
    LEFT JOIN users u         ON s.staff_id = u.staff_id
    LEFT JOIN staff_salary ss ON s.staff_id = ss.staff_id
    WHERE s.staff_id = ?
");
$stmt->execute([$staff_id]);
$staff = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$staff) {
    header('Location: staff.php');
    exit();
}

$currencies = ['AFN', 'USD', 'EUR', 'INR', 'PKR'];

// ========== د فورم سپارل ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_staff'])) {

    $firstname    = trim($_POST['firstname']);
    $lastname     = trim($_POST['lastname']);
    $father_name  = trim($_POST['father_name']);
    $birth_year   = !empty($_POST['birth_year']) ? trim($_POST['birth_year']) : null; // ← (int) لرې شو
    $position     = trim($_POST['position']);
    $education    = trim($_POST['education']);
    $gender       = $_POST['gender'];
    $phone        = trim($_POST['phone']);
    $email        = trim($_POST['email']) ?: null;
    $address      = trim($_POST['address']);
    $hire_date    = $_POST['hire_date'];
    $staff_type   = $_POST['staff_type'];
    $username     = trim($_POST['username']);
    $new_password = trim($_POST['new_password']);
    $gross_salary = !empty($_POST['gross_salary']) ? (float)$_POST['gross_salary'] : 0;
    $currency     = !empty($_POST['currency'])     ? trim($_POST['currency'])       : 'AFN';

    try {
        $pdo->beginTransaction();

        // 1. staff تازه کول
        $stmt = $pdo->prepare("UPDATE staff SET
            firstname=?, lastname=?, father_name=?, birth_year=?,
            position=?, education=?, gender=?, phone=?, email=?,
            address=?, hire_date=?, staff_type=?
            WHERE staff_id=?");
        $stmt->execute([$firstname, $lastname, $father_name, $birth_year,
                        $position, $education, $gender, $phone, $email,
                        $address, $hire_date, $staff_type, $staff_id]);

        // 2. رول
        $role_id = ($staff_type === 'admin') ? 1 : (($staff_type === 'teacher') ? 2 : 3);

        // 3. users تازه کول
        if (!empty($new_password)) {
            $hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET username=?, password=?, role_id=? WHERE staff_id=?")
                ->execute([$username, $hashed, $role_id, $staff_id]);
        } else {
            $pdo->prepare("UPDATE users SET username=?, role_id=? WHERE staff_id=?")
                ->execute([$username, $role_id, $staff_id]);
        }

        // 4. معاش — INSERT یا UPDATE
        $chkSal = $pdo->prepare("SELECT staff_id FROM staff_salary WHERE staff_id=?");
        $chkSal->execute([$staff_id]);

        if ($chkSal->rowCount() > 0) {
            // موجود ریکارډ تازه کول
            if ($gross_salary > 0) {
                $pdo->prepare("UPDATE staff_salary SET gross_salary=?, currency=? WHERE staff_id=?")
                    ->execute([$gross_salary, $currency, $staff_id]);
            } else {
                // صفر = ریکارډ حذف کول (اختیاري)
                $pdo->prepare("DELETE FROM staff_salary WHERE staff_id=?")->execute([$staff_id]);
            }
        } else {
            // نوی ریکارډ
            if ($gross_salary > 0) {
                $pdo->prepare("INSERT INTO staff_salary (staff_id, gross_salary, currency) VALUES (?,?,?)")
                    ->execute([$staff_id, $gross_salary, $currency]);
            }
        }

        $pdo->commit();

        $_SESSION['flash_message'] = "کارکوونکی بریالیتوب سره تازه شو!";
        $_SESSION['flash_type']    = "success";
        header("Location: staff.php");
        exit();

    } catch (PDOException $e) {
        $pdo->rollBack();
        $error = "تېروتنه: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>د کارکوونکي سمول</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background:#f4f6f9; font-family:'Poppins',sans-serif; }
        .card { border-radius:15px; box-shadow:0 5px 15px rgba(0,0,0,.08); }
        .btn-primary      { background:#1e3c72; border:none; }
        .btn-primary:hover{ background:#2a5298; }
        .btn-back { background:#ffc107; color:#1e3c72; border:none; padding:8px 20px; border-radius:30px; font-weight:500; }
        .btn-back:hover { background:#e0a800; color:#1e3c72; }
        .required:after { content:"*"; color:red; margin-right:5px; }
        .page-header { background:linear-gradient(135deg,#667eea,#764ba2); padding:20px 25px; border-radius:20px; color:white; margin-bottom:25px; }
        .salary-section { background:#f0f7ff; border:1px solid #b6d4fe; border-radius:10px; padding:15px; margin-top:10px; }
    </style>
</head>
<body>
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <a class="navbar-brand" href="admin_dashboard.php">
            <i class="fas fa-school"></i> د ښوونځي مدیریت - اډمین
        </a>
        <div class="d-flex align-items-center gap-3">
            <span class="text-white"><i class="fas fa-user"></i> <?= htmlspecialchars($_SESSION['username']) ?></span>
            <a href="logout.php" class="btn btn-danger btn-sm">وتل</a>
        </div>
    </div>
</nav>

<div class="container mt-4">
    <div class="page-header d-flex justify-content-between align-items-center">
        <div>
            <h2><i class="fas fa-user-edit"></i> د کارکوونکي سمول</h2>
            <p class="mb-0 opacity-75">
                د <?= htmlspecialchars($staff['firstname'] . ' ' . $staff['lastname']) ?> معلومات تازه کړئ
            </p>
        </div>
        <a href="staff.php" class="btn-back"><i class="fas fa-arrow-right"></i> بیرته لیست ته</a>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header bg-primary text-white">
            <i class="fas fa-info-circle"></i> د کارکوونکي معلومات
        </div>
        <div class="card-body">
            <form method="POST">
                <div class="row g-3">

                    <!-- شخصي معلومات -->
                    <div class="col-md-6">
                        <label class="required">نوم</label>
                        <input type="text" name="firstname" class="form-control"
                               value="<?= htmlspecialchars($staff['firstname']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="required">تخلص</label>
                        <input type="text" name="lastname" class="form-control"
                               value="<?= htmlspecialchars($staff['lastname']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="required">د پلار نوم</label>
                        <input type="text" name="father_name" class="form-control"
                               value="<?= htmlspecialchars($staff['father_name']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label>د زوکړې کال</label>
                        <input type="text" name="birth_year" class="form-control"
                               value="<?= htmlspecialchars($staff['birth_year'] ?? '') ?>"
                               placeholder="بېلګه: 1370">
                        <small class="text-muted">شمېره ولیکئ، لکه 1370</small>
                    </div>
                    <div class="col-md-6">
                        <label class="required">وظیفه</label>
                        <input type="text" name="position" class="form-control"
                               value="<?= htmlspecialchars($staff['position']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label>تحصیلات</label>
                        <input type="text" name="education" class="form-control"
                               value="<?= htmlspecialchars($staff['education'] ?? '') ?>"
                               placeholder="لیسانس، ماستر، لېسه...">
                    </div>
                    <div class="col-md-6">
                        <label>جنس</label>
                        <select name="gender" class="form-select">
                            <option value="Male"   <?= $staff['gender']==='Male'   ? 'selected':'' ?>>نارینه</option>
                            <option value="Female" <?= $staff['gender']==='Female' ? 'selected':'' ?>>ښځینه</option>
                            <option value="Other"  <?= $staff['gender']==='Other'  ? 'selected':'' ?>>نور</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="required">تلیفون</label>
                        <input type="text" name="phone" class="form-control"
                               value="<?= htmlspecialchars($staff['phone']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label>ایمیل</label>
                        <input type="email" name="email" class="form-control"
                               value="<?= htmlspecialchars($staff['email'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="required">پته</label>
                        <input type="text" name="address" class="form-control"
                               value="<?= htmlspecialchars($staff['address']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label>د ګمارنې نیټه</label>
                        <input type="date" name="hire_date" class="form-control"
                               value="<?= htmlspecialchars($staff['hire_date'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="required">د کارکوونکي ډول</label>
                        <select name="staff_type" class="form-select" required>
                            <option value="teacher" <?= $staff['staff_type']==='teacher' ? 'selected':'' ?>>استاد</option>
                            <option value="admin"   <?= $staff['staff_type']==='admin'   ? 'selected':'' ?>>اډمین</option>
                            <option value="staff"   <?= $staff['staff_type']==='staff'   ? 'selected':'' ?>>کارمند</option>
                        </select>
                    </div>

                    <!-- یوزر معلومات -->
                    <div class="col-md-6">
                        <label class="required">کارن نوم</label>
                        <input type="text" name="username" class="form-control"
                               value="<?= htmlspecialchars($staff['username'] ?? '') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label>نوی پاسورډ <small class="text-muted">(اختیاري)</small></label>
                        <input type="text" name="new_password" class="form-control"
                               placeholder="خالي پرېږدئ = نه بدلول">
                        <small class="text-muted">که نوی پاسورډ غواړئ، دلته یې ولیکئ</small>
                    </div>

                    <!-- ===== معاش ===== -->
                    <div class="col-12">
                        <div class="salary-section">
                            <h6 class="text-primary fw-bold mb-3">
                                <i class="fas fa-money-bill-wave"></i> د اساسي معاش معلومات
                            </h6>
                            <div class="row g-3">
                                <div class="col-md-8">
                                    <label>اساسي معاش (Gross Salary)</label>
                                    <input type="number" name="gross_salary" class="form-control"
                                           step="0.01" min="0"
                                           value="<?= htmlspecialchars($staff['gross_salary'] ?? '') ?>"
                                           placeholder="0.00">
                                    <small class="text-muted">که صفر ولیکئ، معاش به لرې شي</small>
                                </div>
                                <div class="col-md-4">
                                    <label>اسعار</label>
                                    <select name="currency" class="form-select">
                                        <?php foreach ($currencies as $cur): ?>
                                            <option value="<?= $cur ?>"
                                                <?= ($staff['currency'] ?? 'AFN') === $cur ? 'selected' : '' ?>>
                                                <?= $cur ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                </div><!-- /row -->

                <div class="mt-4 text-center">
                    <button type="submit" name="edit_staff" class="btn btn-primary px-4">
                        <i class="fas fa-save"></i> تازه کول
                    </button>
                    <a href="staff.php" class="btn btn-secondary ms-2">
                        <i class="fas fa-times"></i> لغوه کول
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>