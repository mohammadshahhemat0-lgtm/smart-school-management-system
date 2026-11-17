
<?php
session_start();
require_once 'database.php';
requireLogin();

if($_SESSION['role_id'] != 1) {
    header('Location: final_login.php');
    exit();
}

// ============================================================
// د افغانستان د شمسي نیټې تابع
// ============================================================
function getAfghanDate($date = null) {
    if ($date === null) {
        $date = date('Y-m-d');
    }
    $timestamp = strtotime($date);
    $gregorian = explode('-', date('Y-m-d', $timestamp));
    $year = (int)$gregorian[0];
    $month = (int)$gregorian[1];
    $day = (int)$gregorian[2];

    $months = [
        1 => 'وری', 2 => 'غویی', 3 => 'غبرګولی', 4 => 'چنګاښ',
        5 => 'زمری', 6 => 'وږی', 7 => 'تله', 8 => 'لړم',
        9 => 'لیندۍ', 10 => 'مرغومی', 11 => 'سلواغه', 12 => 'کب'
    ];

    $solar_year = $year - 621;
    $solar_month = $month;
    $solar_day = $day;
    $month_name = $months[(int)$solar_month] ?? $solar_month;
    $shamsi_short = sprintf("%04d/%02d/%02d", $solar_year, $solar_month, $solar_day);
    $shamsi_year_month = sprintf("%04d/%02d", $solar_year, $solar_month);

    return [
        'gregorian'    => date('Y-m-d', $timestamp),
        'solar_year'   => $solar_year,
        'solar_month'  => $solar_month,
        'solar_day'    => $solar_day,
        'month_name'   => $month_name,
        'shamsi_short' => $shamsi_short,
        'shamsi_year_month' => $shamsi_year_month,
    ];
}

// ============================================================
// News & Events CRUD Functions
// ============================================================

/**
 * Generate a URL-friendly slug from a Pashto/English title
 */
function generateSlug($title) {
    $slug = preg_replace('/[^\p{L}\p{N}\s\-]/u', '', $title);
    $slug = preg_replace('/[\s\-]+/', '-', $slug);
    $slug = trim($slug, '-');
    $slug = strtolower($slug);
    if (empty($slug)) {
        $slug = 'post-' . uniqid();
    }
    return $slug;
}

/**
 * Handle file upload for featured image
 */
function uploadFeaturedImage($file) {
    if ($file['error'] !== UPLOAD_ERR_OK) return null;

    $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    if (!in_array($file['type'], $allowed)) return null;

    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = 'news_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $uploadDir = 'uploads/news/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

    $dest = $uploadDir . $filename;
    if (move_uploaded_file($file['tmp_name'], $dest)) {
        return $dest;
    }
    return null;
}

/**
 * Insert a new news/event
 */
function createNewsEvent($pdo, $data) {
    $slug = generateSlug($data['title']);
    $origSlug = $slug;
    $counter = 1;
    while ($pdo->prepare("SELECT id FROM news_events WHERE slug = ?")->execute([$slug]) && $pdo->prepare("SELECT id FROM news_events WHERE slug = ?")->fetch()) {
        $slug = $origSlug . '-' . $counter++;
    }

    $sql = "INSERT INTO news_events 
            (title, title_en, slug, category, type, featured_image, excerpt, content, content_en,
             event_date, event_end_date, event_location, event_location_en,
             is_featured, is_published, created_by, created_at, published_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)";
    $stmt = $pdo->prepare($sql);

    $published_at = $data['is_published'] ? date('Y-m-d H:i:s') : null;

    return $stmt->execute([
        $data['title'],
        $data['title_en'],
        $slug,
        $data['category'],
        $data['type'],
        $data['featured_image'] ?? null,
        $data['excerpt'],
        $data['content'],
        $data['content_en'],
        $data['event_date'] ?: null,
        $data['event_end_date'] ?: null,
        $data['event_location'],
        $data['event_location_en'],
        (int)$data['is_featured'],
        (int)$data['is_published'],
        (int)$_SESSION['user_id'],
        $published_at
    ]);
}

/**
 * Update an existing news/event
 */
function updateNewsEvent($pdo, $id, $data) {
    $fields = [];
    $params = [];

    foreach (['title', 'title_en', 'category', 'type', 'excerpt', 'content', 'content_en',
              'event_location', 'event_location_en', 'is_featured', 'is_published'] as $field) {
        if (isset($data[$field])) {
            $fields[] = "$field = ?";
            $params[] = $data[$field];
        }
    }
    if (isset($data['featured_image'])) {
        $fields[] = "featured_image = ?";
        $params[] = $data['featured_image'];
    }
    if (isset($data['event_date'])) {
        $fields[] = "event_date = ?";
        $params[] = $data['event_date'] ?: null;
    }
    if (isset($data['event_end_date'])) {
        $fields[] = "event_end_date = ?";
        $params[] = $data['event_end_date'] ?: null;
    }
    if (isset($data['is_published']) && $data['is_published'] == 1) {
        $fields[] = "published_at = NOW()";
    }

    if (empty($fields)) return false;

    $fields[] = "updated_at = NOW()";
    $params[] = $id;

    $sql = "UPDATE news_events SET " . implode(', ', $fields) . " WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    return $stmt->execute($params);
}

/**
 * Delete a news/event (also remove image)
 */
function deleteNewsEvent($pdo, $id) {
    $stmt = $pdo->prepare("SELECT featured_image FROM news_events WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row && $row['featured_image'] && file_exists($row['featured_image'])) {
        unlink($row['featured_image']);
    }
    $stmt = $pdo->prepare("DELETE FROM news_events WHERE id = ?");
    return $stmt->execute([$id]);
}

/**
 * Get a single news/event by ID
 */
function getNewsEvent($pdo, $id) {
    $stmt = $pdo->prepare("SELECT * FROM news_events WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Get list with filters and pagination (FIXED)
 */
function getNewsEvents($pdo, $filters = [], $page = 1, $perPage = 15) {
    $where = [];
    $params = [];

    if (!empty($filters['category'])) {
        $where[] = "category = ?";
        $params[] = $filters['category'];
    }
    if (!empty($filters['type'])) {
        $where[] = "type = ?";
        $params[] = $filters['type'];
    }
    if (isset($filters['is_published']) && $filters['is_published'] !== '') {
        $where[] = "is_published = ?";
        $params[] = (int)$filters['is_published'];
    }
    if (!empty($filters['search'])) {
        $where[] = "(title LIKE ? OR title_en LIKE ?)";
        $params[] = '%' . $filters['search'] . '%';
        $params[] = '%' . $filters['search'] . '%';
    }

    $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    // شمېرل (ټول)
    $countSql = "SELECT COUNT(*) FROM news_events $whereClause";
    $stmt = $pdo->prepare($countSql);
    $stmt->execute($params);
    $total = $stmt->fetchColumn();

    $offset = ($page - 1) * $perPage;
    $sql = "SELECT * FROM news_events $whereClause ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $stmt = $pdo->prepare($sql);

    // د WHERE پارامېترونه (د تار په توګه)
    $index = 1;
    foreach ($params as $param) {
        $stmt->bindValue($index++, $param);
    }
    // LIMIT او OFFSET – د عدد په توګه وتړئ
    $stmt->bindValue($index++, $perPage, PDO::PARAM_INT);
    $stmt->bindValue($index++, $offset, PDO::PARAM_INT);

    $stmt->execute();
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    return [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'perPage' => $perPage,
        'totalPages' => ceil($total / $perPage)
    ];
}
// ============================================================
// Handle POST actions (Add, Edit, Delete)
// ============================================================
$actionMessage = '';
$actionError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'add') {
        $featured = null;
        if (isset($_FILES['featured_image']) && $_FILES['featured_image']['error'] === UPLOAD_ERR_OK) {
            $featured = uploadFeaturedImage($_FILES['featured_image']);
        }

        $data = [
            'title' => $_POST['title'],
            'title_en' => $_POST['title_en'] ?? '',
            'category' => $_POST['category'],
            'type' => $_POST['type'],
            'featured_image' => $featured,
            'excerpt' => $_POST['excerpt'] ?? '',
            'content' => $_POST['content'] ?? '',
            'content_en' => $_POST['content_en'] ?? '',
            'event_date' => $_POST['event_date'] ?: null,
            'event_end_date' => $_POST['event_end_date'] ?: null,
            'event_location' => $_POST['event_location'] ?? '',
            'event_location_en' => $_POST['event_location_en'] ?? '',
            'is_featured' => isset($_POST['is_featured']) ? 1 : 0,
            'is_published' => isset($_POST['is_published']) ? 1 : 0,
        ];

        if (createNewsEvent($pdo, $data)) {
            $actionMessage = 'خبر / پېښه په بریالیتوب سره اضافه شوه.';
        } else {
            $actionError = 'د اضافه کولو په وخت کې تېروتنه رامنځته شوه.';
        }
    } elseif ($action === 'edit') {
        $id = (int)$_POST['id'];
        $existing = getNewsEvent($pdo, $id);
        if (!$existing) {
            $actionError = 'مطلب پیدا نشو.';
        } else {
            $featured = $existing['featured_image'];
            if (isset($_FILES['featured_image']) && $_FILES['featured_image']['error'] === UPLOAD_ERR_OK) {
                $newImage = uploadFeaturedImage($_FILES['featured_image']);
                if ($newImage) {
                    if ($existing['featured_image'] && file_exists($existing['featured_image'])) {
                        unlink($existing['featured_image']);
                    }
                    $featured = $newImage;
                }
            }

            $data = [
                'title' => $_POST['title'],
                'title_en' => $_POST['title_en'] ?? '',
                'category' => $_POST['category'],
                'type' => $_POST['type'],
                'featured_image' => $featured,
                'excerpt' => $_POST['excerpt'] ?? '',
                'content' => $_POST['content'] ?? '',
                'content_en' => $_POST['content_en'] ?? '',
                'event_date' => $_POST['event_date'] ?: null,
                'event_end_date' => $_POST['event_end_date'] ?: null,
                'event_location' => $_POST['event_location'] ?? '',
                'event_location_en' => $_POST['event_location_en'] ?? '',
                'is_featured' => isset($_POST['is_featured']) ? 1 : 0,
                'is_published' => isset($_POST['is_published']) ? 1 : 0,
            ];

            if (updateNewsEvent($pdo, $id, $data)) {
                $actionMessage = 'مطلب په بریالیتوب سره تازه شو.';
            } else {
                $actionError = 'د تازه کولو په وخت کې تېروتنه رامنځته شوه.';
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        if (deleteNewsEvent($pdo, $id)) {
            $actionMessage = 'مطلب په بریالیتوب سره ړنګ شو.';
        } else {
            $actionError = 'د ړنګولو په وخت کې تېروتنه رامنځته شوه.';
        }
    }
}

// ============================================================
// Get dashboard data (only if not in news section)
// ============================================================
$dashboardData = null;
if (!isset($_GET['section']) || $_GET['section'] !== 'news') {
    function getDashboardData($pdo) {
        // attendance_student.attendance_date د attendance take فایل له مخې
        // د MySQL/Gregorian نېټې په بڼه (Y-m-d) ثبتېږي.
        // نو باید هماغه بڼه وکاروو، نه ناسم Shamsi تبدیل.
        $today_date = date('Y-m-d');

        $totalStudents = $pdo->query("SELECT COUNT(*) FROM student")->fetchColumn();
        $totalStaff    = $pdo->query("SELECT COUNT(*) FROM staff")->fetchColumn();
        $totalBooks    = $pdo->query("SELECT SUM(quantity) FROM books")->fetchColumn();
        $totalClasses  = $pdo->query("SELECT COUNT(*) FROM classes")->fetchColumn();

        // د حاضري حالتونه د ثبت په فایل کې Present/Absent/Late/Leave دي.
        // LOWER(TRIM()) د لویو او کوچنیو تورو توپیر له منځه وړي.
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM attendance_student
            WHERE attendance_date = ?
              AND LOWER(TRIM(status)) = 'present'
        ");
        $stmt->execute([$today_date]);
        $presentToday = (int)$stmt->fetchColumn();

        $query = "SELECT c.class_name, COUNT(s.student_id) as count 
                  FROM classes c 
                  LEFT JOIN student s ON c.class_id = s.class_id 
                  GROUP BY c.class_id";
        $studentsByClass = [];
        $stmt = $pdo->query($query);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $studentsByClass[$row['class_name']] = (int)$row['count'];
        }
        if (empty($studentsByClass)) $studentsByClass = ['هیڅ ټولګی نشته' => 0];

        $stmt = $pdo->prepare("
            SELECT LOWER(TRIM(status)) AS normalized_status, COUNT(*) AS count
            FROM attendance_student
            WHERE attendance_date = ?
            GROUP BY LOWER(TRIM(status))
        ");
        $stmt->execute([$today_date]);

        $attendanceStatus = [
            'present' => 0,
            'absent'  => 0,
            'late'    => 0,
            'leave'   => 0
        ];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $key = $row['normalized_status'];
            if (array_key_exists($key, $attendanceStatus)) {
                $attendanceStatus[$key] = (int)$row['count'];
            }
        }

        $recentActivities = $pdo->query("SELECT action_performed, action_timestamp FROM activity_log ORDER BY action_timestamp DESC LIMIT 5")->fetchAll();

        return [
            'totalStudents'   => $totalStudents,
            'totalStaff'      => $totalStaff,
            'totalBooks'      => $totalBooks,
            'totalClasses'    => $totalClasses,
            'presentToday'    => $presentToday,
            'studentsByClass' => $studentsByClass,
            'attendanceStatus'=> $attendanceStatus,
            'recentActivities'=> $recentActivities
        ];
    }
    $dashboardData = getDashboardData($pdo);
}

// ============================================================
// Handle filters for news listing
// ============================================================
$filters = [];
if (isset($_GET['category']) && $_GET['category'] !== '') $filters['category'] = $_GET['category'];
if (isset($_GET['type']) && $_GET['type'] !== '') $filters['type'] = $_GET['type'];
if (isset($_GET['is_published']) && $_GET['is_published'] !== '') $filters['is_published'] = (int)$_GET['is_published'];
if (isset($_GET['search']) && $_GET['search'] !== '') $filters['search'] = trim($_GET['search']);

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 15;
$newsList = null;
if (isset($_GET['section']) && $_GET['section'] === 'news') {
    $newsList = getNewsEvents($pdo, $filters, $page, $perPage);
}

// ============================================================
// Get unread messages count for badge
// ============================================================
$unreadStmt = $pdo->query("SELECT COUNT(*) FROM student_messages WHERE is_read = 0");
$unreadCount = $unreadStmt->fetchColumn();
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title>اډمین ډشبورډ | د ښوونځي مدیریت</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Naskh+Arabic:wght@400;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* ========== Existing styles ========== */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { background: #eef2f7; font-family: 'Noto Naskh Arabic', 'Poppins', sans-serif; direction: rtl; }
        .right-sidebar { position: fixed; right: 0; top: 0; width: 270px; height: 100vh; background: linear-gradient(180deg, #1a2f5e 0%, #0d1b3e 100%); color: white; z-index: 1000; transition: right 0.3s ease; overflow-y: auto; box-shadow: -3px 0 15px rgba(0,0,0,0.15); }
        .right-sidebar.collapsed { right: -270px; }
        .sidebar-header { padding: 25px 20px 20px; text-align: center; border-bottom: 1px solid rgba(255,255,255,0.1); background: rgba(255,255,255,0.05); }
        .sidebar-header .school-icon { width: 65px; height: 65px; background: linear-gradient(135deg, #ffc107, #ff8f00); border-radius: 18px; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px; font-size: 28px; box-shadow: 0 4px 15px rgba(255,193,7,0.3); }
        .sidebar-header h3 { font-size: 1rem; font-weight: 700; margin: 0 0 4px; color: #fff; }
        .sidebar-header p { font-size: 0.75rem; color: rgba(255,255,255,0.55); margin: 0; }
        .sidebar-menu { padding: 12px 0; }
        .menu-section-label { font-size: 0.65rem; text-transform: uppercase; letter-spacing: 1px; color: rgba(255,255,255,0.35); padding: 14px 20px 6px; font-weight: 600; }
        .menu-item { padding: 0; cursor: pointer; border-right: 3px solid transparent; transition: all 0.2s; }
        .menu-item > .menu-link { display: flex; align-items: center; padding: 11px 20px; color: rgba(255,255,255,0.8); text-decoration: none; width: 100%; gap: 12px; transition: all 0.2s; }
        .menu-item > .menu-link:hover, .menu-item.active > .menu-link { color: #fff; background: rgba(255,255,255,0.1); }
        .menu-item.active { border-right-color: #ffc107; }
        .menu-item > .menu-link .menu-icon { width: 34px; height: 34px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 14px; flex-shrink: 0; background: rgba(255,255,255,0.08); }
        .menu-item.active > .menu-link .menu-icon { background: #ffc107; color: #1a2f5e; }
        .menu-item > .menu-link .menu-label { flex: 1; font-size: 0.88rem; }
        .toggle-icon { font-size: 0.7rem; color: rgba(255,255,255,0.4); transition: transform 0.3s; }
        .menu-item.open .toggle-icon { transform: rotate(180deg); }
        .submenu { list-style: none; padding: 4px 0 4px 0; margin: 0; display: none; background: rgba(0,0,0,0.15); }
        .menu-item.open .submenu { display: block; }
        .submenu li a { display: flex; align-items: center; gap: 8px; padding: 9px 20px 9px 14px; color: rgba(255,255,255,0.6); text-decoration: none; font-size: 0.82rem; transition: all 0.2s; border-right: 2px solid transparent; }
        .submenu li a::before { content: ''; width: 5px; height: 5px; border-radius: 50%; background: rgba(255,255,255,0.3); flex-shrink: 0; }
        .submenu li a:hover { color: #fff; background: rgba(255,255,255,0.06); border-right-color: #ffc107; }
        .submenu li a:hover::before { background: #ffc107; }
        .main-content { margin-right: 270px; transition: margin-right 0.3s ease; min-height: 100vh; padding: 20px 24px; }
        .main-content.expanded { margin-right: 0; }
        .topbar { background: white; border-radius: 16px; padding: 14px 22px; margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 12px rgba(0,0,0,0.06); }
        .topbar-right { display: flex; align-items: center; gap: 14px; }
        .page-breadcrumb { font-size: 0.8rem; color: #8a9bb0; }
        .page-breadcrumb span { color: #1a2f5e; font-weight: 600; }
        .user-info-block { display: flex; align-items: center; gap: 10px; }
        .user-avatar { width: 40px; height: 40px; background: linear-gradient(135deg, #667eea, #764ba2); border-radius: 12px; display: flex; align-items: center; justify-content: center; color: white; font-size: 16px; }
        .user-meta strong { font-size: 0.85rem; display: block; color: #1a2f5e; }
        .user-meta small { font-size: 0.72rem; color: #8a9bb0; }
        .logout-btn { border-radius: 10px; padding: 9px 16px; background: linear-gradient(135deg, #f5576c, #c0392b); color: white; text-decoration: none; font-size: 0.82rem; display: flex; align-items: center; gap: 6px; transition: opacity 0.2s; }
        .logout-btn:hover { opacity: 0.88; color: white; }
        /* Notification badge in topbar */
        .notif-btn { border-radius: 12px; padding: 8px 14px; background: #f1f5f9; color: #1a2f5e; text-decoration: none; display: flex; align-items: center; gap: 6px; font-size: 0.85rem; transition: all 0.2s; border: 1px solid transparent; position: relative; }
        .notif-btn:hover { background: #e2e8f0; color: #1a2f5e; }
        .notif-badge { position: absolute; top: -6px; right: -6px; background: #ef4444; color: white; border-radius: 50%; font-size: 0.6rem; padding: 2px 6px; min-width: 18px; text-align: center; font-weight: 700; border: 2px solid white; }
        .stat-card { background: white; border-radius: 18px; padding: 22px; box-shadow: 0 3px 14px rgba(0,0,0,0.07); transition: transform 0.25s, box-shadow 0.25s; height: 100%; display: flex; justify-content: space-between; align-items: center; border: 1px solid rgba(0,0,0,0.04); }
        .stat-card:hover { transform: translateY(-4px); box-shadow: 0 8px 24px rgba(0,0,0,0.1); }
        .stat-info small { font-size: 0.78rem; color: #8a9bb0; display: block; margin-bottom: 4px; }
        .stat-info h3 { font-size: 1.8rem; font-weight: 700; color: #1a2f5e; line-height: 1; }
        .stat-icon { width: 56px; height: 56px; border-radius: 16px; display: flex; align-items: center; justify-content: center; font-size: 22px; color: white; flex-shrink: 0; }
        .bg-grad-blue   { background: linear-gradient(135deg,#667eea,#764ba2); }
        .bg-grad-red    { background: linear-gradient(135deg,#f5576c,#c0392b); }
        .bg-grad-teal   { background: linear-gradient(135deg,#43e97b,#38f9d7); }
        .bg-grad-orange { background: linear-gradient(135deg,#fa8231,#ffc107); }
        .chart-card { background: white; border-radius: 18px; padding: 22px; box-shadow: 0 3px 14px rgba(0,0,0,0.07); height: 100%; border: 1px solid rgba(0,0,0,0.04); }
        .chart-title { font-size: 0.95rem; font-weight: 700; margin-bottom: 18px; color: #1a2f5e; display: flex; align-items: center; gap: 10px; }
        .chart-title::before { content: ''; width: 4px; height: 18px; background: linear-gradient(180deg,#ffc107,#fa8231); border-radius: 4px; flex-shrink: 0; }
        .activity-table th { font-size: 0.8rem; color: #8a9bb0; font-weight: 600; border-bottom: 1px solid #eef2f7; padding: 10px 14px; }
        .activity-table td { font-size: 0.83rem; color: #2d3a4e; padding: 10px 14px; vertical-align: middle; }
        .activity-table tbody tr:hover { background: #f8fafc; }
        .sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.45); z-index: 999; }

        /* ========== News management custom styles ========== */
        .news-image-thumb { width: 60px; height: 60px; object-fit: cover; border-radius: 6px; background: #f0f0f0; }
        .table-actions .btn { margin: 0 2px; }
        .filter-form .form-control, .filter-form .form-select { font-size: 0.85rem; }
        .pagination .page-link { font-size: 0.8rem; }
        .modal-lg { max-width: 800px; }
        .form-label { font-weight: 600; font-size: 0.9rem; }
        .ck-editor__editable { min-height: 200px; }
        @media (max-width: 992px) {
            .right-sidebar { right: -270px; }
            .right-sidebar.mobile-open { right: 0; }
            .sidebar-overlay.visible { display: block; }
            .main-content { margin-right: 0; }
        }
        @media (max-width: 576px) {
            .main-content { padding: 14px; }
            .stat-info h3 { font-size: 1.4rem; }
            .topbar { flex-wrap: wrap; gap: 10px; }
        }
    </style>
</head>
<body>

<!-- Overlay for mobile -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- ========== RIGHT SIDEBAR ========== -->
<div class="right-sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="school-icon"><i class="fas fa-school"></i></div>
        <h3>د ښوونځی مدیریت</h3>
        <p>پرمختللی سیسټم</p>
    </div>

    <div class="sidebar-menu">
        <div class="menu-section-label">اصلي مینو</div>

        <!-- Dashboard -->
        <div class="menu-item <?php echo (!isset($_GET['section']) || $_GET['section'] !== 'news') ? 'active' : ''; ?>" id="menu-dashboard">
            <a href="admin_dashboard.php" class="menu-link">
                <span class="menu-icon"><i class="fas fa-tachometer-alt"></i></span>
                <span class="menu-label">ډشبورډ</span>
            </a>
        </div>

        <!-- Students -->
        <div class="menu-item has-submenu" id="menu-students">
            <a href="students.php" class="menu-link" id="studentsMenuLink">
                <span class="menu-icon"><i class="fas fa-user-graduate"></i></span>
                <span class="menu-label">زده کونکي</span>
                <i class="fas fa-chevron-down toggle-icon" id="studentToggleIcon"></i>
            </a>
            <ul class="submenu">
                <li><a href="promote_students.php">د ټولګیو ترفیع</a></li>
            </ul>
        </div>

        <!-- Staff -->
        <div class="menu-item has-submenu" id="menu-staff">
            <a href="staff.php" class="menu-link" id="staffMenuLink">
                <span class="menu-icon"><i class="fas fa-chalkboard-user"></i></span>
                <span class="menu-label">کارکوونکي</span>
                <i class="fas fa-chevron-down toggle-icon" id="staffToggleIcon"></i>
            </a>
            <ul class="submenu">
                <li><a href="staff.php">ټول کارکوونکي</a></li>
                <li><a href="staff_attendance_take.php">حاضري</a></li>
                <li><a href="salary_management.php">معاشونه</a></li>
                <li><a href="assign_teacher_subject.php">استاد ته مضمون ټاکل</a></li>
            </ul>
        </div>

        <!-- Books -->
        <div class="menu-item" id="menu-books">
            <a href="books.php" class="menu-link">
                <span class="menu-icon"><i class="fas fa-book"></i></span>
                <span class="menu-label">کتابتون</span>
            </a>
        </div>

        <!-- ====== NEW: Student Messages Menu ====== -->
        <div class="menu-item" id="menu-student-messages">
            <a href="admin_view_messages.php" class="menu-link">
                <span class="menu-icon"><i class="fas fa-inbox"></i></span>
                <span class="menu-label">د زده کوونکو پیغامونه</span>
                <?php if ($unreadCount > 0): ?>
                <span class="badge bg-danger rounded-pill" style="font-size: 0.7rem; margin-right: auto; padding: 4px 10px;">
                    <?php echo $unreadCount; ?>
                </span>
                <?php endif; ?>
            </a>
        </div>

        <!-- Reports -->
        <div class="menu-item" id="menu-reports">
            <a href="reports.php" class="menu-link">
                <span class="menu-icon"><i class="fas fa-chart-line"></i></span>
                <span class="menu-label">رپوټونه</span>
            </a>
        </div>

        <!-- ====== NEW: Attendance Policy (Admin Only) ====== -->
        <div class="menu-item" id="menu-attendance-policy">
            <a href="attendance_policy.php" class="menu-link">
                <span class="menu-icon"><i class="fas fa-cogs"></i></span>
                <span class="menu-label">د حاضریو پالیسي</span>
            </a>
        </div>

        <!-- ====== NEW: Attendance Report ====== -->
        <div class="menu-item" id="menu-attendance-report">
            <a href="attendance_report.php" class="menu-link">
                <span class="menu-icon"><i class="fas fa-clipboard-list"></i></span>
                <span class="menu-label">د حاضریو راپور</span>
            </a>
        </div>

        <!-- Settings -->
        <div class="menu-item" id="menu-settings">
            <a href="settings.php" class="menu-link">
                <span class="menu-icon"><i class="fas fa-cog"></i></span>
                <span class="menu-label">تنظیمات</span>
            </a>
        </div>

        <!-- ====== مالی برخه – اوس له آیکون سره ====== -->
        <div class="menu-item" id="menu-finance">
            <a href="finance.php" class="menu-link">
                <span class="menu-icon"><i class="fas fa-coins"></i></span>
                <span class="menu-label">مالی برخه</span>
            </a>
        </div>
    </div>
</div>

<!-- ========== MAIN CONTENT ========== -->
<div class="main-content" id="mainContent">

    <!-- Topbar -->
    <div class="topbar">
        <div class="topbar-right">
            <div class="user-info-block">
                <div class="user-avatar"><i class="fas fa-user"></i></div>
                <div class="user-meta">
                    <strong>ادمین مدیر</strong>
                    <small>مدیریت سیسټم</small>
                </div>
            </div>
            
            <!-- ====== NEW: Notification Badge in Topbar ====== -->
            <a href="admin_view_messages.php?status=unread" class="notif-btn" title="نالوستل شوي پیغامونه">
                <i class="fas fa-envelope"></i>
                <?php if ($unreadCount > 0): ?>
                <span class="notif-badge"><?php echo $unreadCount; ?></span>
                <?php endif; ?>
            </a>
            
            <a href="logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> وتل</a>
        </div>
        <div class="page-breadcrumb">
            <?php if (isset($_GET['section']) && $_GET['section'] === 'news'): ?>
                کور / <span>خبرونه او پیښې</span>
            <?php else: ?>
                کور / <span>ډشبورډ</span>
            <?php endif; ?>
        </div>
    </div>

    <!-- =================================================== -->
    <!-- ========== NEWS & EVENTS MANAGEMENT SECTION ========= -->
    <!-- =================================================== -->
    <?php if (isset($_GET['section']) && $_GET['section'] === 'news'): ?>
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                    <h4 class="mb-0"><i class="fas fa-newspaper text-primary me-2"></i>د خبرونو او پیښو مدیریت</h4>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newsModal" id="addNewsBtn">
                        <i class="fas fa-plus me-1"></i> نوی مطلب
                    </button>
                </div>

                <!-- Alerts -->
                <?php if ($actionMessage): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i> <?php echo htmlspecialchars($actionMessage); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                <?php if ($actionError): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i> <?php echo htmlspecialchars($actionError); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Filter Bar -->
                <div class="card shadow-sm mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3 align-items-end filter-form">
                            <input type="hidden" name="section" value="news">
                            <div class="col-md-2">
                                <label class="form-label">کټګوري</label>
                                <select name="category" class="form-select">
                                    <option value="">ټول</option>
                                    <option value="علمي" <?php echo (isset($_GET['category']) && $_GET['category'] == 'علمي') ? 'selected' : ''; ?>>علمي</option>
                                    <option value="کلتوري" <?php echo (isset($_GET['category']) && $_GET['category'] == 'کلتوري') ? 'selected' : ''; ?>>کلتوري</option>
                                    <option value="ورزشي" <?php echo (isset($_GET['category']) && $_GET['category'] == 'ورزشي') ? 'selected' : ''; ?>>ورزشي</option>
                                    <option value="تعلیمي" <?php echo (isset($_GET['category']) && $_GET['category'] == 'تعلیمي') ? 'selected' : ''; ?>>تعلیمي</option>
                                    <option value="ساینس" <?php echo (isset($_GET['category']) && $_GET['category'] == 'ساینس') ? 'selected' : ''; ?>>ساینس</option>
                                    <option value="عمومي" <?php echo (isset($_GET['category']) && $_GET['category'] == 'عمومي') ? 'selected' : ''; ?>>عمومي</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">ډول</label>
                                <select name="type" class="form-select">
                                    <option value="">ټول</option>
                                    <option value="news" <?php echo (isset($_GET['type']) && $_GET['type'] == 'news') ? 'selected' : ''; ?>>خبر</option>
                                    <option value="event" <?php echo (isset($_GET['type']) && $_GET['type'] == 'event') ? 'selected' : ''; ?>>پېښه</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">خپریدنه</label>
                                <select name="is_published" class="form-select">
                                    <option value="">ټول</option>
                                    <option value="1" <?php echo (isset($_GET['is_published']) && $_GET['is_published'] == '1') ? 'selected' : ''; ?>>خپور شوی</option>
                                    <option value="0" <?php echo (isset($_GET['is_published']) && $_GET['is_published'] == '0') ? 'selected' : ''; ?>>مسوده</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">لټون</label>
                                <div class="input-group">
                                    <input type="text" name="search" class="form-control" placeholder="سرلیک و لټوه..." value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                                    <button class="btn btn-outline-secondary" type="submit"><i class="fas fa-search"></i></button>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <a href="?section=news" class="btn btn-secondary w-100"><i class="fas fa-undo me-1"></i> ری سيټ</a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- News Table -->
                <div class="card shadow-sm">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>#</th>
                                        <th>انځور</th>
                                        <th>سرلیک (پښتو)</th>
                                        <th>کټګوري</th>
                                        <th>ډول</th>
                                        <th>خپور</th>
                                        <th>نېټه</th>
                                        <th>عملیات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($newsList && count($newsList['items']) > 0): ?>
                                        <?php foreach ($newsList['items'] as $idx => $item): ?>
                                            <tr>
                                                <td><?php echo (($page - 1) * $perPage) + $idx + 1; ?></td>
                                                <td>
                                                    <?php if ($item['featured_image']): ?>
                                                        <img src="<?php echo htmlspecialchars($item['featured_image']); ?>" class="news-image-thumb" alt="Featured">
                                                    <?php else: ?>
                                                        <span class="text-muted">نه</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo htmlspecialchars($item['title']); ?></td>
                                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($item['category']); ?></span></td>
                                                <td>
                                                    <?php if ($item['type'] == 'news'): ?>
                                                        <span class="badge bg-info">خبر</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-warning text-dark">پېښه</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($item['is_published']): ?>
                                                        <span class="badge bg-success"><i class="fas fa-check-circle"></i> هو</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary"><i class="fas fa-times-circle"></i> نه</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo date('Y-m-d', strtotime($item['created_at'])); ?></td>
                                                <td class="table-actions">
                                                    <button class="btn btn-sm btn-outline-primary edit-btn" data-id="<?php echo $item['id']; ?>" data-bs-toggle="modal" data-bs-target="#newsModal">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <button class="btn btn-sm btn-outline-danger delete-btn" data-id="<?php echo $item['id']; ?>" data-title="<?php echo htmlspecialchars($item['title']); ?>" data-bs-toggle="modal" data-bs-target="#deleteModal">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="8" class="text-center text-muted py-4">هیڅ مطلب نشته</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <?php if ($newsList && $newsList['totalPages'] > 1): ?>
                        <div class="card-footer d-flex justify-content-between align-items-center">
                            <div>
                                <span class="text-muted small">ټول <?php echo $newsList['total']; ?> مطلبونه</span>
                            </div>
                            <nav>
                                <ul class="pagination pagination-sm mb-0">
                                    <?php for ($i = 1; $i <= $newsList['totalPages']; $i++): ?>
                                        <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                            <a class="page-link" href="?section=news&page=<?php echo $i; ?><?php echo isset($_GET['category']) ? '&category='.urlencode($_GET['category']) : ''; ?><?php echo isset($_GET['type']) ? '&type='.urlencode($_GET['type']) : ''; ?><?php echo isset($_GET['is_published']) ? '&is_published='.urlencode($_GET['is_published']) : ''; ?><?php echo isset($_GET['search']) ? '&search='.urlencode($_GET['search']) : ''; ?>">
                                                <?php echo $i; ?>
                                            </a>
                                        </li>
                                    <?php endfor; ?>
                                </ul>
                            </nav>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ========== ADD/EDIT MODAL ========== -->
        <div class="modal fade" id="newsModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <form method="POST" enctype="multipart/form-data" id="newsForm">
                        <input type="hidden" name="action" id="formAction" value="add">
                        <input type="hidden" name="id" id="editId" value="">
                        <div class="modal-header">
                            <h5 class="modal-title" id="modalTitle">نوی مطلب اضافه کول</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">سرلیک (پښتو) <span class="text-danger">*</span></label>
                                    <input type="text" name="title" id="editTitle" class="form-control" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">سرلیک (انګلیسي)</label>
                                    <input type="text" name="title_en" id="editTitleEn" class="form-control">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">کټګوري <span class="text-danger">*</span></label>
                                    <select name="category" id="editCategory" class="form-select" required>
                                        <option value="علمي">علمي</option>
                                        <option value="کلتوري">کلتوري</option>
                                        <option value="ورزشي">ورزشي</option>
                                        <option value="تعلیمي">تعلیمي</option>
                                        <option value="ساینس">ساینس</option>
                                        <option value="عمومي">عمومي</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">ډول <span class="text-danger">*</span></label>
                                    <select name="type" id="editType" class="form-select" required>
                                        <option value="news">خبر</option>
                                        <option value="event">پېښه</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">انځور (اختیاري)</label>
                                    <input type="file" name="featured_image" id="editImage" class="form-control" accept="image/*">
                                    <div id="currentImagePreview" class="mt-2" style="display:none;">
                                        <img src="" id="currentImageImg" style="max-width:100px; border-radius:6px; border:1px solid #ddd; padding:4px;">
                                        <small class="text-muted d-block">اوسنی انځور</small>
                                    </div>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">لنډیز (اختیاري)</label>
                                    <textarea name="excerpt" id="editExcerpt" class="form-control" rows="2"></textarea>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">متن (پښتو)</label>
                                    <textarea name="content" id="editContent" class="form-control" rows="5"></textarea>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">متن (انګلیسي)</label>
                                    <textarea name="content_en" id="editContentEn" class="form-control" rows="5"></textarea>
                                </div>
                                <!-- Event fields -->
                                <div class="col-md-4">
                                    <label class="form-label">د پېښې نېټه</label>
                                    <input type="date" name="event_date" id="editEventDate" class="form-control">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">د پای نېټه</label>
                                    <input type="date" name="event_end_date" id="editEventEndDate" class="form-control">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">ځای (پښتو)</label>
                                    <input type="text" name="event_location" id="editEventLocation" class="form-control">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">ځای (انګلیسي)</label>
                                    <input type="text" name="event_location_en" id="editEventLocationEn" class="form-control">
                                </div>
                                <div class="col-md-6">
                                    <div class="form-check form-switch mt-3">
                                        <input class="form-check-input" type="checkbox" name="is_featured" id="editIsFeatured" value="1">
                                        <label class="form-check-label" for="editIsFeatured">ځانګړی (Featured)</label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-check form-switch mt-3">
                                        <input class="form-check-input" type="checkbox" name="is_published" id="editIsPublished" value="1" checked>
                                        <label class="form-check-label" for="editIsPublished">خپور شوی (Published)</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">تړل</button>
                            <button type="submit" class="btn btn-primary" id="submitBtn">خوندي کول</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- ========== DELETE CONFIRMATION MODAL ========== -->
        <div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-sm modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" id="deleteId" value="">
                        <div class="modal-header bg-danger text-white">
                            <h5 class="modal-title">تایید ړنګول</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <p>آیا تاسو ډاډه یاست چې غواړئ <strong id="deleteTitle"></strong> وړنګوئ؟</p>
                            <p class="text-danger small">دا عمل نه بدلیدونکی دی.</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">نه</button>
                            <button type="submit" class="btn btn-danger">هو، ړنګ کړه</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

    <?php else: ?>
        <!-- =================================================== -->
        <!-- ========== DASHBOARD (original content) =========== -->
        <!-- =================================================== -->
        <?php if ($dashboardData): ?>
            <!-- Stats Row -->
            <div class="row g-3 mb-4">
                <div class="col-xl-3 col-sm-6">
                    <div class="stat-card">
                        <div class="stat-info">
                            <small>ټول زده کونکي</small>
                            <h3><?php echo number_format($dashboardData['totalStudents']); ?></h3>
                        </div>
                        <div class="stat-icon bg-grad-blue"><i class="fas fa-user-graduate"></i></div>
                    </div>
                </div>
                <div class="col-xl-3 col-sm-6">
                    <div class="stat-card">
                        <div class="stat-info">
                            <small>کارکوونکي</small>
                            <h3><?php echo number_format($dashboardData['totalStaff']); ?></h3>
                        </div>
                        <div class="stat-icon bg-grad-red"><i class="fas fa-chalkboard-user"></i></div>
                    </div>
                </div>
                <div class="col-xl-3 col-sm-6">
                    <div class="stat-card">
                        <div class="stat-info">
                            <small>کتابونه</small>
                            <h3><?php echo number_format($dashboardData['totalBooks']); ?></h3>
                        </div>
                        <div class="stat-icon bg-grad-teal"><i class="fas fa-book"></i></div>
                    </div>
                </div>
                <div class="col-xl-3 col-sm-6">
                    <div class="stat-card">
                        <div class="stat-dark">
                            <small>نن ورځ حاضر زده کوونکي</small>
                            <br>
                            <h3><?php echo number_format($dashboardData['presentToday']); ?></h3>
                        </div>
                        <div class="stat-icon" style="background-color:lightgreen"><i class="fas fa-calendar-check"></i></div>
                    </div>
                </div>
            </div>

            <!-- Charts Row 1 -->
            <div class="row g-3 mb-4">
                <div class="col-xl-7">
                    <div class="chart-card">
                        <div class="chart-title">د ټولګیو له مخې زده کونکي</div>
                        <canvas id="studentsByClassChart" height="220"></canvas>
                    </div>
                </div>
                <div class="col-xl-5">
                    <div class="chart-card">
                        <div class="chart-title">نن ورځ حاضري</div>
                        <canvas id="attendanceChart" height="220"></canvas>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>

</div><!-- /main-content -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ========== SIDEBAR TOGGLE ==========
const sidebar         = document.getElementById('sidebar');
const mainContent     = document.getElementById('mainContent');
const overlay         = document.getElementById('sidebarOverlay');

// ========== SUBMENU TOGGLES ==========
function setupSubmenu(toggleId, menuId) {
    const icon = document.getElementById(toggleId);
    const menu = document.getElementById(menuId);
    if (!icon || !menu) return;
    icon.addEventListener('click', e => {
        e.preventDefault();
        e.stopPropagation();
        menu.classList.toggle('open');
    });
}

setupSubmenu('studentToggleIcon', 'menu-students');
setupSubmenu('staffToggleIcon',   'menu-staff');

// Auto-open submenu if current page matches
(function () {
    const path = window.location.pathname.split('/').pop();
    const studentPages = ['students.php', 'promote_students.php'];
    const staffPages   = ['staff.php', 'staff_attendance_take.php', 'salary_management.php', 'assign_teacher_subject.php'];
    const attendancePages = ['attendance_policy.php', 'attendance_report.php'];

    if (studentPages.includes(path)) document.getElementById('menu-students')?.classList.add('open');
    if (staffPages.includes(path))   document.getElementById('menu-staff')?.classList.add('open');
    if (attendancePages.includes(path)) {
        if (path === 'attendance_policy.php') {
            document.getElementById('menu-attendance-policy')?.classList.add('active');
        } else if (path === 'attendance_report.php') {
            document.getElementById('menu-attendance-report')?.classList.add('active');
        }
    }
    if (path === 'finance.php') {
        document.getElementById('menu-finance')?.classList.add('active');
    }
})();

// ========== CHARTS (only if dashboard visible) ==========
<?php if (!isset($_GET['section']) || $_GET['section'] !== 'news'): ?>
const studentsByClassCanvas = document.getElementById('studentsByClassChart');
if (studentsByClassCanvas && typeof Chart !== 'undefined') {
new Chart(studentsByClassCanvas, {
    type: 'bar',
    data: {
        labels: <?php echo json_encode(array_keys($dashboardData['studentsByClass'])); ?>,
        datasets: [{
            label: 'زده کونکي',
            data: <?php echo json_encode(array_values($dashboardData['studentsByClass'])); ?>,
            backgroundColor: 'rgba(49, 0, 228, 0.36)',
            borderRadius: 8,
            borderSkipped: false
        }]
    },
    options: {
        responsive: true,
        plugins: { legend: { display: false } },
        scales: {
            x: { grid: { display: false }, ticks: { font: { size: 11 } } },
            y: { grid: { color: '#eef2f7' }, ticks: { stepSize: 1, font: { size: 11 } } }
        }
    }
});
}

const attendanceCanvas = document.getElementById('attendanceChart');
if (attendanceCanvas && typeof Chart !== 'undefined') {
new Chart(attendanceCanvas, {
    type: 'doughnut',
    data: {
        labels: ['حاضر', 'غائب', 'ناوخته', 'رخصت'],
        datasets: [{
            data: [
                <?php echo (int)$dashboardData['attendanceStatus']['present']; ?>,
                <?php echo (int)$dashboardData['attendanceStatus']['absent']; ?>,
                <?php echo (int)$dashboardData['attendanceStatus']['late']; ?>,
                <?php echo (int)$dashboardData['attendanceStatus']['leave']; ?>
            ],
            backgroundColor: ['#58d482','#f5576c','#ffc107','#f8ff23'],
            borderWidth: 2,
            borderColor: '#fff'
        }]
    },
    options: {
        responsive: true,
        cutout: '65%',
        plugins: {
            legend: {
                position: 'bottom',
                labels: { font: { size: 12 }, padding: 14 }
            }
        }
    }
});
}
<?php endif; ?>

// ========== NEWS MODAL LOGIC ==========
document.addEventListener('DOMContentLoaded', function () {
    const newsModal = document.getElementById('newsModal');
    const form = document.getElementById('newsForm');
    const formAction = document.getElementById('formAction');
    const editId = document.getElementById('editId');
    const modalTitle = document.getElementById('modalTitle');
    const submitBtn = document.getElementById('submitBtn');

    // Add button
    const addNewsBtn = document.getElementById('addNewsBtn');
    if (addNewsBtn && form && formAction && editId && modalTitle && submitBtn) {
    addNewsBtn.addEventListener('click', function () {
        formAction.value = 'add';
        editId.value = '';
        modalTitle.textContent = 'نوی مطلب اضافه کول';
        submitBtn.textContent = 'خوندي کول';
        form.reset();
        document.getElementById('currentImagePreview').style.display = 'none';
        // Set default type/published
        document.getElementById('editIsPublished').checked = true;
        document.getElementById('editIsFeatured').checked = false;
    });

    }

    // Edit buttons (dynamically attached)
    document.querySelectorAll('.edit-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const id = this.dataset.id;
            // Fetch data via AJAX
            fetch('get_news_event.php?id=' + id)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        alert('Error: ' + data.error);
                        return;
                    }
                    formAction.value = 'edit';
                    editId.value = data.id;
                    modalTitle.textContent = 'مطلب سمول';
                    submitBtn.textContent = 'تازه کول';

                    document.getElementById('editTitle').value = data.title;
                    document.getElementById('editTitleEn').value = data.title_en || '';
                    document.getElementById('editCategory').value = data.category;
                    document.getElementById('editType').value = data.type;
                    document.getElementById('editExcerpt').value = data.excerpt || '';
                    document.getElementById('editContent').value = data.content || '';
                    document.getElementById('editContentEn').value = data.content_en || '';
                    document.getElementById('editEventDate').value = data.event_date || '';
                    document.getElementById('editEventEndDate').value = data.event_end_date || '';
                    document.getElementById('editEventLocation').value = data.event_location || '';
                    document.getElementById('editEventLocationEn').value = data.event_location_en || '';
                    document.getElementById('editIsFeatured').checked = data.is_featured == 1;
                    document.getElementById('editIsPublished').checked = data.is_published == 1;

                    // Image preview
                    const previewDiv = document.getElementById('currentImagePreview');
                    const img = document.getElementById('currentImageImg');
                    if (data.featured_image) {
                        img.src = data.featured_image;
                        previewDiv.style.display = 'block';
                    } else {
                        previewDiv.style.display = 'none';
                    }
                })
                .catch(err => alert('د معلوماتو راوړلو کې تېروتنه: ' + err));
        });
    });

    // Delete confirmation
    document.querySelectorAll('.delete-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('deleteId').value = this.dataset.id;
            document.getElementById('deleteTitle').textContent = this.dataset.title;
        });
    });

    // Reset form when modal is hidden (to clear validation)
    if (newsModal && form) {
        newsModal.addEventListener('hidden.bs.modal', function () {
            form.reset();
            const preview = document.getElementById('currentImagePreview');
            if (preview) preview.style.display = 'none';
        });
    }
});
</script>

</body>
</html>