<?php
session_start();
require_once 'database.php';
requireRole(1);

$classes = $pdo->query("SELECT class_id, class_name FROM classes ORDER BY class_name")->fetchAll();
$sections_by_class = [];
$sections = $pdo->query("SELECT section_id, section_name, class_id FROM sections ORDER BY class_id, section_name")->fetchAll();
foreach ($sections as $sec) {
    $sections_by_class[$sec['class_id']][] = $sec;
}

// ========== حذف ==========
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $student_id = (int)$_GET['delete'];
    try {
        $pdo->beginTransaction();
        $user_stmt = $pdo->prepare("SELECT user_id FROM student WHERE student_id = ?");
        $user_stmt->execute([$student_id]);
        $user_id = $user_stmt->fetchColumn();
        $pdo->prepare("DELETE FROM student WHERE student_id = ?")->execute([$student_id]);
        if ($user_id) $pdo->prepare("DELETE FROM users WHERE users_id = ?")->execute([$user_id]);
        $pdo->commit();
        $_SESSION['success'] = "زده کوونکی حذف شو.";
    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "حذف ناکام: " . $e->getMessage();
    }
    header('Location: students.php');
    exit();
}

$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// ========== د پاڼې شمېره ==========
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// ========== د ټول ریکارډونو شمېر ==========
if ($search != '') {
    $count_stmt = $pdo->prepare(
        "SELECT COUNT(*) 
         FROM student s
         JOIN users u ON s.user_id = u.users_id
         LEFT JOIN classes c ON s.class_id = c.class_id
         LEFT JOIN sections sec ON s.section_id = sec.section_id
         WHERE u.full_name LIKE ? OR s.roll_no LIKE ? OR c.class_name LIKE ? OR sec.section_name LIKE ?"
    );
    $count_stmt->execute(["%$search%", "%$search%", "%$search%", "%$search%"]);
} else {
    $count_stmt = $pdo->query("SELECT COUNT(*) FROM student");
}
$total_records = $count_stmt->fetchColumn();
$total_pages = ceil($total_records / $limit);

// ========== لټون او د پاڼې معلومات ==========
if ($search != '') {
    $stmt = $pdo->prepare(
        "SELECT s.student_id, s.roll_no, s.parent_phone, s.father_name, s.grand_father_name,
                s.class_id, s.section_id, u.users_id, u.username, u.full_name, u.is_active,
                c.class_name, sec.section_name, s.date_of_birth
         FROM student s
         JOIN users u ON s.user_id = u.users_id
         LEFT JOIN classes c ON s.class_id = c.class_id
         LEFT JOIN sections sec ON s.section_id = sec.section_id
         WHERE u.full_name LIKE ? OR s.roll_no LIKE ? OR c.class_name LIKE ? OR sec.section_name LIKE ?
         ORDER BY s.student_id DESC
         LIMIT ? OFFSET ?"
    );
    $stmt->bindValue(1, "%$search%", PDO::PARAM_STR);
    $stmt->bindValue(2, "%$search%", PDO::PARAM_STR);
    $stmt->bindValue(3, "%$search%", PDO::PARAM_STR);
    $stmt->bindValue(4, "%$search%", PDO::PARAM_STR);
    $stmt->bindValue(5, $limit, PDO::PARAM_INT);
    $stmt->bindValue(6, $offset, PDO::PARAM_INT);
    $stmt->execute();
} else {
    $stmt = $pdo->prepare(
        "SELECT s.student_id, s.roll_no, s.parent_phone, s.father_name, s.grand_father_name,
                s.class_id, s.section_id, u.users_id, u.username, u.full_name, u.is_active,
                c.class_name, sec.section_name, s.date_of_birth
         FROM student s
         JOIN users u ON s.user_id = u.users_id
         LEFT JOIN classes c ON s.class_id = c.class_id
         LEFT JOIN sections sec ON s.section_id = sec.section_id
         ORDER BY s.student_id DESC
         LIMIT ? OFFSET ?"
    );
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->bindValue(2, $offset, PDO::PARAM_INT);
    $stmt->execute();
}

$students = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>زده کونکي | اډمین</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- شمسي نیټه پیکر -->
    <link href="https://cdn.jsdelivr.net/npm/jalali-datepicker@latest/dist/css/jalali-datepicker.min.css" rel="stylesheet">
    <style>
        /* ---------- ستاسو اوسنی CSS (بدون بدلون) ---------- */
        * { box-sizing: border-box; }
        body { background: #f4f6f9; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 0; padding: 0; overflow-x: hidden; }

        .right-sidebar {
            position: fixed; right: 0; top: 0; width: 260px; height: 100vh;
            background: linear-gradient(180deg, #1e3c72, #0f2b4f);
            color: white; z-index: 1000; transition: 0.3s ease;
            overflow-y: auto; box-shadow: -2px 0 10px rgba(0,0,0,0.1);
        }
        .right-sidebar.collapsed { right: -260px; }
        .sidebar-header { padding: 20px; text-align: center; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .sidebar-header h3 { font-size: 1.2rem; margin-top: 10px; font-weight: 600; }
        .sidebar-menu { padding: 15px 0; }
        .menu-item {
            padding: 12px 20px; cursor: pointer; transition: 0.2s;
            display: flex; align-items: center; gap: 12px; color: rgba(255,255,255,0.8);
            text-decoration: none;
        }
        .menu-item:hover, .menu-item.active { background: rgba(255,255,255,0.1); color: white; }
        .menu-item i { width: 25px; font-size: 1.1rem; text-align: center; }
        .has-submenu { flex-direction: column; align-items: stretch; padding: 0; }
        .submenu-title { padding: 12px 20px; display: flex; align-items: center; gap: 12px; cursor: pointer; }
        .submenu-title .toggle-icon { margin-right: auto; margin-left: 0; transition: 0.3s; }
        .has-submenu.open .toggle-icon { transform: rotate(180deg); }
        .submenu { list-style: none; padding: 0; margin: 0; display: none; background: rgba(0,0,0,0.15); }
        .has-submenu.open .submenu { display: block; }
        .submenu li a { color: #ccc; text-decoration: none; font-size: 0.9rem; display: flex; align-items: center; gap: 10px; padding: 10px 40px; transition: 0.2s; }
        .submenu li a:hover { color: white; background: rgba(255,255,255,0.05); }

        .main-content { margin-right: 260px; transition: 0.3s; padding: 15px; }
        .main-content.expanded { margin-right: 0; }
        .topbar {
            background: white; border-radius: 20px; padding: 12px 20px;
            margin-bottom: 20px; display: flex; justify-content: space-between;
            align-items: center; flex-wrap: wrap; gap: 10px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        .toggle-sidebar-btn {
            background: #1e3c72; color: white; border: none;
            padding: 8px 18px; border-radius: 30px; font-size: 0.9rem;
        }
        .page-header {
            background: linear-gradient(135deg, #667eea, #764ba2);
            padding: 20px 25px; border-radius: 20px; color: white;
            margin-bottom: 25px; display: flex;
            justify-content: space-between; align-items: center;
            flex-wrap: wrap; gap: 15px;
        }
        .btn-back {
            background: #ffc107; color: #1e3c72; border: none;
            padding: 8px 20px; border-radius: 30px; font-weight: 500;
            display: inline-flex; align-items: center; gap: 8px;
            text-decoration: none;
        }
        .btn-add {
            background: linear-gradient(135deg, #43e97b, #38f9d7);
            border: none; padding: 10px 25px; border-radius: 50px;
            color: #1e3c72; font-weight: 600;
            display: inline-flex; align-items: center; gap: 8px;
            cursor: pointer;
        }
        .main-card {
            background: white; border-radius: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08); overflow: hidden;
        }
        .table-responsive-custom { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .student-table { min-width: 700px; width: 100%; }
        .student-table thead th {
            background: #1e3c72; color: white;
            white-space: nowrap; padding: 12px 8px; font-size: 0.85rem;
        }
        .student-table tbody td {
            padding: 10px 8px; vertical-align: middle;
            font-size: 0.85rem; word-break: break-word;
        }
        .badge-active   { background: #00b894; color: white; padding: 4px 12px; border-radius: 30px; font-size: 0.75rem; display: inline-block; }
        .badge-inactive { background: #d63031; color: white; padding: 4px 12px; border-radius: 30px; font-size: 0.75rem; }
        .action-btns { display: flex; flex-wrap: wrap; gap: 5px; }
        .action-btns .btn { padding: 4px 10px; font-size: 0.75rem; white-space: nowrap; }
        .modal-dialog { margin: 1rem; }
        @media (min-width: 576px) { .modal-dialog { max-width: 500px; margin: 1.75rem auto; } }
        @media (min-width: 992px) { .modal-dialog.modal-lg { max-width: 800px; } }
        .search-form { display: flex; gap: 10px; flex-wrap: wrap; }
        .search-form input { flex: 1; min-width: 150px; }

        .pagination-container {
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            border-top: 1px solid #e9ecef;
        }
        .pagination-info { color: #6c757d; font-size: 0.9rem; }
        .pagination { margin: 0; gap: 5px; }
        .pagination .page-link {
            border-radius: 8px;
            padding: 8px 14px;
            color: #1e3c72;
            border: 1px solid #dee2e6;
            transition: 0.2s;
        }
        .pagination .page-link:hover { background: #e9ecef; border-color: #dee2e6; color: #1e3c72; }
        .pagination .page-item.active .page-link {
            background: #1e3c72;
            border-color: #1e3c72;
            color: white;
        }
        .pagination .page-item.disabled .page-link { color: #adb5bd; pointer-events: none; }
        .input-group .toggle-password { border-radius: 0 8px 8px 0; border-left: none; }
        .input-group .toggle-password:hover { background: #e9ecef; }

        @media (max-width: 992px) {
            .main-content { margin-right: 0; }
            .right-sidebar { right: -260px; }
            .right-sidebar.active { right: 0; }
        }
        @media (max-width: 768px) {
            .main-content { padding: 10px; }
            .page-header { flex-direction: column; align-items: stretch; text-align: center; }
            .page-header div:last-child { display: flex; justify-content: center; gap: 10px; flex-wrap: wrap; }
            .topbar { flex-direction: column; text-align: center; }
            .btn-back, .btn-add { justify-content: center; }
            .student-table thead th, .student-table tbody td { font-size: 0.75rem; padding: 6px 4px; }
            .action-btns .btn { padding: 3px 6px; font-size: 0.7rem; }
            .pagination-container { flex-direction: column; align-items: center; }
            .pagination-info { text-align: center; }
        }
        @media (max-width: 480px) {
            .student-table { min-width: 600px; }
            .page-header h2 { font-size: 1.3rem; }
            .pagination .page-link { padding: 6px 10px; font-size: 0.8rem; }
        }
    </style>
</head>
<body>

<!-- ========== سایډبار ========== -->
<div class="right-sidebar" id="sidebar">
    <div class="sidebar-header">
        <i class="fas fa-school fa-2x"></i>
        <h3>د ښوونځي مدیریت</h3>
    </div>
    <div class="sidebar-menu">
        <a href="admin_dashboard.php" class="menu-item">
            <i class="fas fa-tachometer-alt"></i>
            <span>ډشبورډ</span>
        </a>
        <a href="students.php" class="menu-item active">
            <i class="fas fa-user-graduate"></i>
            <span>ټول زده کونکي</span>
        </a>
        <a href="attendance_take.php" class="menu-item">
            <i class="fas fa-calendar-check"></i>
            <span>حاضري</span>
        </a>
        <a href="student_fees.php" class="menu-item">
            <i class="fas fa-money-bill-wave"></i>
            <span>فیسونه</span>
        </a>
        <a href="marks_entry.php" class="menu-item">
            <i class="fas fa-file-signature"></i>
            <span>امتحان مدیریت</span>
        </a>
        <a href="manage_classes.php" class="menu-item">
            <i class="fas fa-chalkboard"></i>
            <span>ټولګي</span>
        </a>
        
        <div class="menu-item has-submenu" id="studentSubMenu">
            <div class="submenu-title">
                <i class="fas fa-ellipsis-h"></i>
                <span>نور معلومات</span> 
                <i class="fas fa-chevron-down toggle-icon"></i>
            </div>
            <ul class="submenu">
                <li><a href="ai_dashboard.php"><i class="fas fa-robot"></i>دزده کونکو تخلیل</a></li>
            </ul>
        </div>
    </div>
</div>

<!-- ========== اصلي مینځپانګه ========== -->
<div class="main-content" id="mainContent">
    <div class="topbar">
        <button class="toggle-sidebar-btn" id="toggleSidebar">
            <i class="fas fa-bars"></i> مینو
        </button>
        <div><strong>ادمین مدیر</strong><br><small>مدیریت سیسټم</small></div>
    </div>

    <div class="page-header">
        <div>
            <h2><i class="fas fa-users"></i> د زده کونکو لیست</h2>
            <p class="mb-0 opacity-75">مدیریت، لټون، اضافه، سمول او حذف</p>
        </div>
        <div>
            <a href="admin_dashboard.php" class="btn-back">
                <i class="fas fa-arrow-left"></i> بیرته ډشبورډ
            </a>
            <button class="btn-add" data-bs-toggle="modal" data-bs-target="#addModal">
                <i class="fas fa-plus"></i> نوی زده کوونکی
            </button>
        </div>
    </div>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success mt-2"><?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger mt-2"><?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
    <?php endif; ?>

    <!-- ========== لټون ========== -->
    <div class="main-card p-3 my-3">
        <form method="GET" class="search-form">
            <input type="text" name="search" class="form-control"
                   placeholder="لټون په نوم، رول نمبر، ټولګی  "
                   value="<?= htmlspecialchars($search) ?>">
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-search"></i> لټون
            </button>
            <?php if ($search): ?>
                <a href="students.php" class="btn btn-secondary">
                    <i class="fas fa-times"></i> پاکول
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- ========== جدول ========== -->
    <div class="main-card p-0">
        <div class="table-responsive-custom">
            <table class="table student-table mb-0">
                <thead>
                    <tr>
                        <th>رول نمبر</th>
                        <th>نوم</th>
                        <th>کارن نوم</th>
                        <th>پلار نوم</th>
                        <th>نیکه نوم</th>
                        <th>ټولګی</th>
                        <th>شعبه</th>
                        <th>د زیږون نیټه (شمسي)</th> <!-- د ښودلو لپاره -->
                        <th>حالت</th>
                        <th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($students) === 0): ?>
                        <tr><td colspan="10" class="text-center py-4">هیڅ زده کوونکی نشته</td></tr>
                    <?php else: ?>
                        <?php $c = $offset + 1; foreach ($students as $s): ?>
                        <tr>
                            <td><?= htmlspecialchars($s['roll_no']) ?></td>
                            <td><?= htmlspecialchars($s['full_name']) ?></td>
                            <td><?= htmlspecialchars($s['username']) ?></td>
                            <td><?= htmlspecialchars($s['father_name']) ?></td>
                            <td><?= htmlspecialchars($s['grand_father_name']) ?></td>
                            <td><?= htmlspecialchars($s['class_name'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($s['section_name'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($s['date_of_birth'] ?? '-') ?></td>
                            <td>
                                <?= ($s['is_active'] === 'yes')
                                    ? '<span class="badge-active">فعال</span>'
                                    : '<span class="badge-inactive">غیر فعال</span>' ?>
                            </td>
                            <td class="action-btns">
                                <button class="btn btn-sm btn-warning edit-btn"
                                    data-id="<?= $s['student_id'] ?>"
                                    data-name="<?= htmlspecialchars($s['full_name']) ?>"
                                    data-username="<?= htmlspecialchars($s['username']) ?>"
                                    data-father="<?= htmlspecialchars($s['father_name']) ?>"
                                    data-grandfather="<?= htmlspecialchars($s['grand_father_name']) ?>"
                                    data-roll="<?= htmlspecialchars($s['roll_no']) ?>"
                                    data-class="<?= $s['class_id'] ?>"
                                    data-section="<?= $s['section_id'] ?>"
                                    data-phone="<?= htmlspecialchars($s['parent_phone']) ?>"
                                    data-active="<?= $s['is_active'] ?>"
                                    data-dob="<?= htmlspecialchars($s['date_of_birth'] ?? '') ?>"
                                    data-bs-toggle="modal" data-bs-target="#editModal">
                                    <i class="fas fa-edit"></i> سمول
                                </button>
                                <button class="btn btn-sm btn-danger delete-btn"
                                    data-id="<?= $s['student_id'] ?>"
                                    data-name="<?= htmlspecialchars($s['full_name']) ?>">
                                    <i class="fas fa-trash"></i> حذف
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- ========== د پاڼې جوړونه ========== -->
        <?php if ($total_records > $limit): ?>
        <div class="pagination-container">
            <div class="pagination-info">
                <span>
                    ښودل شوي <strong><?= $offset + 1 ?></strong> 
                    څخه تر <strong><?= min($offset + $limit, $total_records) ?></strong> 
                    د ټول <strong><?= $total_records ?></strong> ریکارډونو څخه
                </span>
            </div>
            <nav aria-label="د پاڼو لارښود">
                <ul class="pagination">
                    <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    </li>
                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    if ($start_page > 1) {
                        echo '<li class="page-item"><a class="page-link" href="?' . http_build_query(array_merge($_GET, ['page' => 1])) . '">1</a></li>';
                        if ($start_page > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                    }
                    for ($i = $start_page; $i <= $end_page; $i++) {
                        $active = ($i == $page) ? 'active' : '';
                        echo '<li class="page-item ' . $active . '">';
                        echo '<a class="page-link" href="?' . http_build_query(array_merge($_GET, ['page' => $i])) . '">' . $i . '</a>';
                        echo '</li>';
                    }
                    if ($end_page < $total_pages) {
                        if ($end_page < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        echo '<li class="page-item"><a class="page-link" href="?' . http_build_query(array_merge($_GET, ['page' => $total_pages])) . '">' . $total_pages . '</a></li>';
                    }
                    ?>
                    <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ========== د اضافه کولو مودال ========== -->
<div class="modal fade" id="addModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5>نوی زده کوونکی</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="add_student.php" method="POST">
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-md-6"><label>نوم</label><input type="text" name="firstname" class="form-control" required></div>
                        <div class="col-md-6"><label>تخلص</label><input type="text" name="lastname" class="form-control" required></div>
                        <div class="col-md-6"><label>کارن نوم (اختیاري)</label><input type="text" name="username" class="form-control" placeholder="خالي = اتوماتیک"></div>
                        <div class="col-md-6"><label>د پلار نوم</label><input type="text" name="father_name" class="form-control" required></div>
                        <div class="col-md-6"><label>د نیکه نوم</label><input type="text" name="grand_father_name" class="form-control"></div>
                        <div class="col-md-6">
                            <label>پاسورډ</label>
                            <div class="input-group">
                                <input type="password" name="password" id="addPassword" class="form-control" required>
                                <button type="button" class="btn btn-outline-secondary toggle-password" data-target="addPassword">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-6"><label>رول نمبر</label><input type="text" name="roll_no" class="form-control" required></div>
                        <div class="col-md-6">
                            <label>ټولګی</label>
                            <select name="class_id" id="addClass" class="form-control" required>
                                <option value="">-- ټولګی --</option>
                                <?php foreach ($classes as $cl): ?>
                                    <option value="<?= $cl['class_id'] ?>"><?= htmlspecialchars($cl['class_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label>شعبه</label>
                            <select name="section_id" id="addSection" class="form-control" required>
                                <option value="">-- شعبه --</option>
                            </select>
                        </div>
                        <div class="col-md-6"><label>تلیفون</label><input type="text" name="phone" class="form-control"></div>
                        <div class="col-md-6"><label>د پلار تلیفون</label><input type="text" name="parent_phone" class="form-control"></div>
                        <div class="col-md-6">
                            <label>جنسیت</label>
                            <select name="gender" class="form-control">
                                <option value="Male">نارینه</option>
                                <option value="Female">ښځینه</option>
                            </select>
                        </div>
                        <!-- د شمسي نیټې ساحه -->
                        <div class="col-md-6">
                            <label>د زوکړې نیټه (شمسي)</label>
                            <input type="text" name="date_of_birth" id="addDob" class="form-control" placeholder="۱۴۰۳/۰۱/۰۱" autocomplete="off">
                        </div>
                        <div class="col-12"><label>پته</label><textarea name="address" class="form-control"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">ثبت</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ========== د سمولو مودال ========== -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5>سمول</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="edit_student.php" method="POST">
                <input type="hidden" name="student_id" id="editId">
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-md-6"><label>بشپړ نوم</label><input type="text" name="full_name" id="editName" class="form-control" required></div>
                        <div class="col-md-6"><label>کارن نوم</label><input type="text" name="username" id="editUsername" class="form-control" required></div>
                        <div class="col-md-6"><label>د پلار نوم</label><input type="text" name="father_name" id="editFather" class="form-control" required></div>
                        <div class="col-md-6"><label>د نیکه نوم</label><input type="text" name="grand_father_name" id="editGrandfather" class="form-control"></div>
                        <div class="col-md-6"><label>رول نمبر</label><input type="text" name="roll_no" id="editRoll" class="form-control" required></div>
                        <div class="col-md-6">
                            <label>ټولګی</label>
                            <select name="class_id" id="editClass" class="form-control" required>
                                <?php foreach ($classes as $cl): ?>
                                    <option value="<?= $cl['class_id'] ?>"><?= htmlspecialchars($cl['class_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label>شعبه</label>
                            <select name="section_id" id="editSection" class="form-control" required>
                                <option value="">-- شعبه --</option>
                            </select>
                        </div>
                        <div class="col-md-6"><label>د مور/پلار تلیفون</label><input type="text" name="parent_phone" id="editPhone" class="form-control"></div>
                        <div class="col-md-6">
                            <label>حالت</label>
                            <select name="is_active" id="editActive" class="form-control">
                                <option value="yes">فعال</option>
                                <option value="no">غیر فعال</option>
                            </select>
                        </div>
                        <!-- د شمسي نیټې ساحه (سمول) -->
                        <div class="col-md-6">
                            <label>د زوکړې نیټه (شمسي)</label>
                            <input type="text" name="date_of_birth" id="editDob" class="form-control" placeholder="۱۴۰۳/۰۱/۰۱" autocomplete="off">
                        </div>
                        <div class="col-12">
                            <label>نوی پاسورډ (خالي پرېږدئ که نه غواړئ بدل شي)</label>
                            <div class="input-group">
                                <input type="password" name="new_password" id="editPassword" class="form-control">
                                <button type="button" class="btn btn-outline-secondary toggle-password" data-target="editPassword">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-warning">تازه کول</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ========== د حذف تاییدي مودال ========== -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5><i class="fas fa-trash"></i> حذف تاییدول</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>ایا تاسو ډاډه یاست چې <strong id="deleteStudentName"></strong> حذف کړئ؟</p>
                <p class="text-danger"><small>دا عملیه بیرته نه شي کیدی.</small></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">لغوه</button>
                <a href="#" id="confirmDeleteBtn" class="btn btn-danger">حذف</a>
            </div>
        </div>
    </div>
</div>

<!-- ========== کتابتونونه او سکریپټ ========== -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jalali-datepicker@latest/dist/js/jalali-datepicker.min.js"></script>

<script>
    const sectionsByClass = <?php echo json_encode($sections_by_class); ?>;

    // ========== د شعبې بارول (اضافه) ==========
    document.getElementById('addClass')?.addEventListener('change', function () {
        populateSections(this.value, 'addSection', null);
    });

    // ========== د شعبې بارول (سمول) ==========
    document.getElementById('editClass')?.addEventListener('change', function () {
        populateSections(this.value, 'editSection', null);
    });

    function populateSections(classId, selectId, selectedId) {
        const sel = document.getElementById(selectId);
        sel.innerHTML = '<option value="">-- شعبه --</option>';
        if (classId && sectionsByClass[classId]) {
            sectionsByClass[classId].forEach(sec => {
                const opt = document.createElement('option');
                opt.value = sec.section_id;
                opt.textContent = sec.section_name;
                if (selectedId && sec.section_id == selectedId) opt.selected = true;
                sel.appendChild(opt);
            });
        }
    }

    // ========== د سمولو مودال ډکول ==========
    document.querySelectorAll('.edit-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('editId').value          = this.dataset.id;
            document.getElementById('editName').value        = this.dataset.name;
            document.getElementById('editUsername').value    = this.dataset.username;
            document.getElementById('editFather').value      = this.dataset.father;
            document.getElementById('editGrandfather').value = this.dataset.grandfather;
            document.getElementById('editRoll').value        = this.dataset.roll;
            document.getElementById('editPhone').value       = this.dataset.phone;
            document.getElementById('editActive').value      = this.dataset.active;
            document.getElementById('editDob').value         = this.dataset.dob || ''; // شمسي نیټه

            const classId   = this.dataset.class;
            const sectionId = this.dataset.section;
            document.getElementById('editClass').value = classId;
            populateSections(classId, 'editSection', sectionId);
        });
    });

    // ========== د حذف مودال ==========
    document.querySelectorAll('.delete-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const id   = this.dataset.id;
            const name = this.dataset.name;
            document.getElementById('deleteStudentName').textContent = name;
            document.getElementById('confirmDeleteBtn').href = 'students.php?delete=' + id;
            new bootstrap.Modal(document.getElementById('deleteModal')).show();
        });
    });

    // ========== د پاسورډ hide/show ==========
    document.querySelectorAll('.toggle-password').forEach(btn => {
        btn.addEventListener('click', function() {
            const targetId = this.dataset.target;
            const input = document.getElementById(targetId);
            const icon = this.querySelector('i');
            if (input) {
                if (input.type === 'password') {
                    input.type = 'text';
                    icon.classList.remove('fa-eye');
                    icon.classList.add('fa-eye-slash');
                } else {
                    input.type = 'password';
                    icon.classList.remove('fa-eye-slash');
                    icon.classList.add('fa-eye');
                }
            }
        });
    });

    // ========== سایډبار ==========
    const sidebar     = document.getElementById('sidebar');
    const mainContent = document.getElementById('mainContent');

    document.getElementById('toggleSidebar').addEventListener('click', () => {
        if (window.innerWidth <= 992) {
            sidebar.classList.toggle('active');
        } else {
            sidebar.classList.toggle('collapsed');
            mainContent.classList.toggle('expanded');
        }
    });

    document.addEventListener('click', (e) => {
        if (window.innerWidth <= 992
            && !sidebar.contains(e.target)
            && !document.getElementById('toggleSidebar').contains(e.target)) {
            sidebar.classList.remove('active');
        }
    });

    // ========== د سب مینو پرانیستل / تړل ==========
    document.getElementById('studentSubMenu')?.addEventListener('click', function(e) {
        this.classList.toggle('open');
    });

    // ========== شمسي نیټه پیکر پیلول ==========
    document.addEventListener('DOMContentLoaded', function() {
        // د اضافه کولو مودال کې
        const addDob = document.getElementById('addDob');
        if (addDob) {
            jalaliDatepicker.startWatch({
                id: 'addDob',
                time: false,
                autoShow: true,
                format: 'yyyy/mm/dd',
                minDate: '1300/01/01',
                maxDate: '1500/12/29',
                separator: '/'
            });
        }

        // د سمولو مودال کې
        const editDob = document.getElementById('editDob');
        if (editDob) {
            jalaliDatepicker.startWatch({
                id: 'editDob',
                time: false,
                autoShow: true,
                format: 'yyyy/mm/dd',
                minDate: '1300/01/01',
                maxDate: '1500/12/29',
                separator: '/'
            });
        }

        // که مودال په متحرک ډول خلاص شي، بیا پیکر بیا پیل کړئ
        document.getElementById('addModal')?.addEventListener('shown.bs.modal', function () {
            if (addDob) jalaliDatepicker.startWatch({ id: 'addDob' });
        });
        document.getElementById('editModal')?.addEventListener('shown.bs.modal', function () {
            if (editDob) jalaliDatepicker.startWatch({ id: 'editDob' });
        });
    });
</script>
</body>
</html>