
<?php
session_start();
require_once 'database.php';
date_default_timezone_set('Asia/Kabul');

if (!isset($_SESSION['user_id']) && !isset($_SESSION['users_id'])) { 
    header('Location: final_login.php'); 
    exit(); 
}
if (!isset($_SESSION['role_id']) || $_SESSION['role_id'] != 1) {     
    header('Location: final_login.php'); 
    exit(); 
}

// Handle delete request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $message_id = (int)$_POST['message_id'];
    
    $stmt = $pdo->prepare("DELETE FROM student_messages WHERE message_id = ?");
    if ($stmt->execute([$message_id])) {
        $success = 'پیغام په بریالیتوب سره ړنګ شو.';
    } else {
        $error = 'د پیغام په ړنګولو کې تېروتنه رامنځته شوه.';
    }
}

// Handle mark as read
if (isset($_GET['mark_read']) && is_numeric($_GET['mark_read'])) {
    $message_id = (int)$_GET['mark_read'];
    $stmt = $pdo->prepare("UPDATE student_messages SET is_read = 1 WHERE message_id = ? AND is_read = 0");
    $stmt->execute([$message_id]);
    header('Location: admin_view_messages.php');
    exit();
}

// Get filter parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status = isset($_GET['status']) ? $_GET['status'] : '';

// First, get student table columns to find the name column
try {
    $checkStmt = $pdo->query("SHOW COLUMNS FROM student");
    $studentColumns = $checkStmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $studentColumns = ['student_id'];
}

// Determine the name column
$nameColumn = 'student_id'; // fallback
$possibleNameColumns = ['full_name', 'name', 'student_name', 'fullname', 'username', 'first_name'];

foreach ($possibleNameColumns as $col) {
    if (in_array($col, $studentColumns)) {
        $nameColumn = $col;
        break;
    }
}

// If first_name and last_name exist separately
if ($nameColumn === 'student_id' && in_array('first_name', $studentColumns) && in_array('last_name', $studentColumns)) {
    $nameColumn = "CONCAT(first_name, ' ', last_name)";
} elseif ($nameColumn === 'student_id' && in_array('first_name', $studentColumns)) {
    $nameColumn = 'first_name';
}

// If user table has the name (sometimes student table joins with users)
if ($nameColumn === 'student_id') {
    // Try to get from users table via user_id
    try {
        $checkUserStmt = $pdo->query("SHOW COLUMNS FROM users");
        $userColumns = $checkUserStmt->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('full_name', $userColumns)) {
            // We'll join with users table
            $useUsersTable = true;
        } else {
            $useUsersTable = false;
        }
    } catch (PDOException $e) {
        $useUsersTable = false;
    }
} else {
    $useUsersTable = false;
}

// Build query with filters
$where = [];
$params = [];

if (!empty($search)) {
    if ($useUsersTable) {
        $where[] = "(sm.subject LIKE ? OR sm.message LIKE ? OR u.full_name LIKE ? OR sm.student_id LIKE ?)";
    } else {
        $where[] = "(sm.subject LIKE ? OR sm.message LIKE ? OR s.$nameColumn LIKE ? OR sm.student_id LIKE ?)";
    }
    $searchParam = '%' . $search . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
}

if ($status === 'read') {
    $where[] = "sm.is_read = 1";
} elseif ($status === 'unread') {
    $where[] = "sm.is_read = 0";
}

$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Get unread count for badge
$countStmt = $pdo->query("SELECT COUNT(*) FROM student_messages WHERE is_read = 0");
$unreadCount = $countStmt->fetchColumn();

// Build the SQL query based on table structure
if ($useUsersTable) {
    // Join with users table
    $sql = "SELECT sm.*, s.student_id, s.class_id, u.full_name as student_name, c.class_name 
            FROM student_messages sm
            LEFT JOIN student s ON sm.student_id = s.student_id
            LEFT JOIN users u ON s.user_id = u.users_id
            LEFT JOIN classes c ON s.class_id = c.class_id
            $whereClause
            ORDER BY sm.is_read ASC, sm.created_at DESC";
} else {
    // Use student table directly
    if ($nameColumn !== 'student_id') {
        $sql = "SELECT sm.*, s.$nameColumn as student_name, s.class_id, c.class_name 
                FROM student_messages sm
                LEFT JOIN student s ON sm.student_id = s.student_id
                LEFT JOIN classes c ON s.class_id = c.class_id
                $whereClause
                ORDER BY sm.is_read ASC, sm.created_at DESC";
    } else {
        // Fallback: just get student_id
        $sql = "SELECT sm.*, s.student_id, s.class_id, c.class_name 
                FROM student_messages sm
                LEFT JOIN student s ON sm.student_id = s.student_id
                LEFT JOIN classes c ON s.class_id = c.class_id
                $whereClause
                ORDER BY sm.is_read ASC, sm.created_at DESC";
    }
}
        
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Afghan date function
function getAfghanDate($date = null) {
    if ($date === null) $date = date('Y-m-d');
    $timestamp = strtotime($date);
    $gregorian = explode('-', date('Y-m-d', $timestamp));
    $year = $gregorian[0]; $month = $gregorian[1]; $day = $gregorian[2];
    $months   = ['1'=>'وری','2'=>'غویی','3'=>'غبرګولی','4'=>'چنګاښ','5'=>'زمری','6'=>'وږی','7'=>'تله','8'=>'لړم','9'=>'لیندۍ','10'=>'مرغومی','11'=>'سلواغه','12'=>'کب'];
    $solar_year = $year - 621;
    $month_name = $months[(int)$month] ?? $month;
    return [
        'solar_year' => $solar_year,
        'month_name' => $month_name,
        'solar_day' => $day,
        'shamsi_short' => sprintf("%04d/%02d/%02d", $solar_year, $month, $day),
    ];
}
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>د زده کوونکو پیغامونه | اډمین</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --teal: #0d9488; --teal-dark: #0f766e;
            --ink: #0f172a; --body: #334155; --muted: #64748b;
            --border: #e2e8f0; --surface: #ffffff; --bg: #f1f5f9;
            --radius: 16px; --radius-sm: 10px;
            --shadow: 0 2px 12px rgba(15,23,42,.07);
            --font: 'Vazirmatn', sans-serif;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { background: var(--bg); font-family: var(--font); color: var(--body); min-height: 100vh; }
        .topbar { background: var(--ink); padding: 0 24px; height: 60px; display: flex; align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 100; }
        .topbar-brand { display: flex; align-items: center; gap: 10px; color: #fff; font-size: .9rem; font-weight: 600; text-decoration: none; }
        .topbar-brand .brand-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--teal); }
        .topbar-end { display: flex; align-items: center; gap: 12px; }
        .btn-back { display: inline-flex; align-items: center; gap: 6px; background: rgba(255,255,255,.08); color: rgba(255,255,255,.85); border-radius: 30px; padding: 6px 16px; font-size: .8rem; text-decoration: none; transition: background .2s; }
        .btn-back:hover { background: rgba(255,255,255,.16); color: #fff; }
        .page { max-width: 1140px; margin: 0 auto; padding: 28px 20px 48px; }
        .page-header { background: var(--surface); border-radius: var(--radius); padding: 20px 24px; margin-bottom: 24px; box-shadow: var(--shadow); }
        .page-header h4 { margin: 0; font-weight: 700; color: var(--ink); }
        .stat-badge { background: linear-gradient(135deg, #f59e0b, #d97706); color: #fff; padding: 4px 14px; border-radius: 20px; font-size: .8rem; font-weight: 600; margin-right: 10px; }
        .filter-bar { background: var(--surface); border-radius: var(--radius); padding: 16px 20px; margin-bottom: 20px; box-shadow: var(--shadow); }
        .message-card { background: var(--surface); border-radius: var(--radius); padding: 20px; margin-bottom: 16px; box-shadow: var(--shadow); transition: all .3s; border-right: 4px solid transparent; }
        .message-card:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,0.08); }
        .message-card.unread { border-right-color: #f59e0b; background: #fffbeb; }
        .message-card.read { border-right-color: #22c55e; }
        .message-header { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px; margin-bottom: 8px; }
        .message-subject { font-size: 1.05rem; font-weight: 700; color: var(--ink); }
        .message-student { font-size: .9rem; color: var(--body); }
        .message-student i { color: var(--teal); margin-left: 5px; }
        .message-meta { font-size: .8rem; color: var(--muted); }
        .message-body { margin: 10px 0; padding: 12px 16px; background: #f8fafc; border-radius: var(--radius-sm); color: var(--body); line-height: 1.8; }
        .message-actions { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 10px; }
        .btn-sm { border-radius: 8px; padding: 5px 14px; font-size: .8rem; }
        .btn-mark-read { background: #22c55e; color: #fff; border: none; }
        .btn-mark-read:hover { background: #16a34a; color: #fff; }
        .btn-delete { background: #ef4444; color: #fff; border: none; }
        .btn-delete:hover { background: #dc2626; color: #fff; }
        .badge-status { padding: 3px 12px; border-radius: 20px; font-size: .75rem; font-weight: 600; }
        .badge-unread { background: #f59e0b; color: #fff; }
        .badge-read { background: #22c55e; color: #fff; }
        .empty-state { text-align: center; padding: 60px 20px; color: var(--muted); }
        .empty-state i { font-size: 4rem; margin-bottom: 20px; color: #dce1e8; }
        .student-id-badge { background: #eef2f7; padding: 2px 10px; border-radius: 12px; font-size: .75rem; color: var(--muted); }
        .delete-form { display: inline-block; }
        @media (max-width: 600px) { .page { padding: 16px 12px 40px; } .message-header { flex-direction: column; } }
    </style>
</head>
<body>

<header class="topbar">
    <a href="#" class="topbar-brand">
        <span class="brand-dot"></span>
        <i class="fas fa-user-shield" style="color:var(--teal)"></i>
        اډمین پورټل
    </a>
    <div class="topbar-end">
        <a href="admin_dashboard.php" class="btn-back"><i class="fas fa-arrow-right"></i> بیرته ډشبورډ ته</a>
    </div>
</header>

<div class="page">
    <!-- Page Header -->
    <div class="page-header">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h4>
                    <i class="fas fa-inbox text-primary me-2"></i>
                    د زده کوونکو پیغامونه
                    <span class="stat-badge">
                        <i class="fas fa-circle me-1" style="font-size: 8px;"></i>
                        <?php echo $unreadCount; ?> نالوستل شوي
                    </span>
                </h4>
            </div>
        </div>
    </div>

    <!-- Alerts -->
    <?php if (isset($success)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i> <?php echo htmlspecialchars($success); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if (isset($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i> <?php echo htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Filter Bar -->
    <div class="filter-bar">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-bold text-muted">لټون</label>
                <div class="input-group">
                    <input type="text" name="search" class="form-control" placeholder="سرلیک، پیغام، یا د زده کوونکي نوم..." value="<?php echo htmlspecialchars($search); ?>">
                    <button class="btn btn-outline-secondary" type="submit"><i class="fas fa-search"></i></button>
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold text-muted">حالت</label>
                <select name="status" class="form-select">
                    <option value="">ټول</option>
                    <option value="unread" <?php echo $status === 'unread' ? 'selected' : ''; ?>>نالوستل شوي</option>
                    <option value="read" <?php echo $status === 'read' ? 'selected' : ''; ?>>لوستل شوي</option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100"><i class="fas fa-filter me-1"></i> فلتر</button>
            </div>
            <div class="col-md-2">
                <a href="admin_view_messages.php" class="btn btn-secondary w-100"><i class="fas fa-undo me-1"></i> ری سيټ</a>
            </div>
        </form>
    </div>

    <!-- Messages List -->
    <?php if (count($messages) > 0): ?>
        <?php foreach ($messages as $msg): ?>
            <div class="message-card <?php echo $msg['is_read'] == 1 ? 'read' : 'unread'; ?>">
                <div class="message-header">
                    <div class="flex-grow-1">
                        <div class="message-subject">
                            <?php echo htmlspecialchars($msg['subject']); ?>
                            <?php if ($msg['is_read'] == 0): ?>
                                <span class="badge-status badge-unread">
                                    <i class="fas fa-circle me-1" style="font-size: 6px;"></i> نالوستل شوی
                                </span>
                            <?php else: ?>
                                <span class="badge-status badge-read">
                                    <i class="fas fa-check me-1"></i> لوستل شوی
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="message-student">
                            <i class="fas fa-user-graduate"></i>
                            <?php 
                            // Display student name if available, otherwise show student_id
                            if (isset($msg['student_name']) && !empty($msg['student_name'])) {
                                echo htmlspecialchars($msg['student_name']);
                            } else {
                                echo 'زده کوونکی #' . htmlspecialchars($msg['student_id']);
                            }
                            ?>
                            <span class="student-id-badge">ID: <?php echo htmlspecialchars($msg['student_id']); ?></span>
                            <?php if ($msg['class_name']): ?>
                                <span class="text-muted">| ټولګی: <?php echo htmlspecialchars($msg['class_name']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="message-meta text-nowrap">
                        <i class="far fa-clock"></i>
                        <?php 
                        $date = new DateTime($msg['created_at']);
                        echo $date->format('Y-m-d H:i'); 
                        ?>
                    </div>
                </div>

                <div class="message-body">
                    <?php echo nl2br(htmlspecialchars($msg['message'])); ?>
                </div>

                <div class="message-actions">
                    <?php if ($msg['is_read'] == 0): ?>
                        <a href="?mark_read=<?php echo $msg['message_id']; ?>" class="btn btn-sm btn-mark-read">
                            <i class="fas fa-check me-1"></i> د لوستلو په توګه نښه کړئ
                        </a>
                    <?php endif; ?>
                    
                    <form method="POST" class="delete-form" onsubmit="return confirm('آیا تاسو ډاډه یاست چې غواړئ دا پیغام وړنګوئ؟');">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="message_id" value="<?php echo $msg['message_id']; ?>">
                        <button type="submit" class="btn btn-sm btn-delete">
                            <i class="fas fa-trash-alt me-1"></i> ړنګول
                        </button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-inbox"></i>
            <h5>هیڅ پیغام نشته</h5>
            <p class="text-muted">تر اوسه پورې هیڅ زده کوونکي پیغام نه دی لېږلی.</p>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>