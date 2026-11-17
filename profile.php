<?php
session_start();
require_once 'database.php';
requireLogin();

// یوازې استاد (role_id = 2) ته اجازه ورکړئ
if(!isset($_SESSION['role_id']) || $_SESSION['role_id'] != 2) {
    header('Location: index.php');
    exit();
}

$staff_id = $_SESSION['staff_id'];
$error = '';
$security_error = '';
$security_success = '';

// ============================================================
// د استاد بشپړ معلومات ترلاسه کول
// ============================================================
try {
    $stmt = $pdo->prepare("
        SELECT 
            u.users_id,
            u.username,
            u.full_name,
            u.is_active,
            u.password,
            s.staff_id,
            s.firstname,
            s.lastname,
            s.father_name,
            s.birth_year,
            s.position,
            s.education,
            s.gender,
            s.photo,
            s.phone,
            s.email,
            s.address,
            s.hire_date,
            s.staff_type,
            r.role_name
        FROM staff s
        LEFT JOIN users u ON s.staff_id = u.staff_id
        LEFT JOIN roles r ON u.role_id = r.role_id
        WHERE s.staff_id = ?
    ");
    $stmt->execute([$staff_id]);
    $teacher = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$teacher) {
        $error = "د استاد معلومات ونه موندل شول.";
    }

    // د لاګین تاریخچه
    $login_history = [];
    if ($teacher && !empty($teacher['users_id'])) {
        $stmt = $pdo->prepare("
            SELECT 
                login_log_id,
                login_time,
                users_id
            FROM login_log
            WHERE users_id = ?
            ORDER BY login_time DESC
            LIMIT 5
        ");
        $stmt->execute([$teacher['users_id']]);
        $login_history = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    $error = "د معلوماتو په راوړلو کې ستونزه: " . $e->getMessage();
    error_log("Profile Error: " . $e->getMessage());
}

// ============================================================
// د کارن نوم او پټنوم بدلولو پروسه (یوځای)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_security'])) {
    $current_password = $_POST['current_password'] ?? '';
    $new_username = trim($_POST['new_username'] ?? '');
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    $errors = [];
    $updates_made = false;
    
    // 1. اوسنی پټنوم باید ډک وي
    if (empty($current_password)) {
        $errors[] = "مهرباني وکړئ خپل اوسنی پټنوم وليکئ.";
    }
    
    // 2. لږ تر لږه یو بدلون باید غوښتل شوی وي
    if (empty($new_username) && empty($new_password)) {
        $errors[] = "مهرباني وکړئ لږ تر لږه کارن نوم یا پټنوم بدل کړئ.";
    }
    
    // 3. د کارن نوم تایید
    if (!empty($new_username) && strlen($new_username) < 3) {
        $errors[] = "کارن نوم باید لږ تر لږه 3 توري ولري.";
    }
    
    // 4. د پټنوم تایید
    if (!empty($new_password)) {
        if (strlen($new_password) < 6) {
            $errors[] = "پټنوم باید لږ تر لږه 6 توري ولري.";
        } elseif ($new_password !== $confirm_password) {
            $errors[] = "نوی پټنوم او تایید سره سمون نه لري.";
        }
    }
    
    // 5. که تېروتنه نشته، نو اوسنی پټنوم تایید کړئ
    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("SELECT password FROM users WHERE users_id = ?");
            $stmt->execute([$teacher['users_id']]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $password_valid = false;
            if (password_verify($current_password, $user['password'])) {
                $password_valid = true;
            } elseif (md5($current_password) === $user['password']) {
                $password_valid = true;
            } elseif ($current_password === $user['password']) {
                $password_valid = true;
            }
            
            if (!$password_valid) {
                $errors[] = "اوسنی پټنوم سم نه دی.";
            } else {
                // تازه کول پیل کړئ
                $pdo->beginTransaction();
                
                // د کارن نوم تازه کول
                if (!empty($new_username)) {
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND users_id != ?");
                    $stmt->execute([$new_username, $teacher['users_id']]);
                    if ($stmt->fetchColumn() > 0) {
                        $errors[] = "دغه کارن نوم دمخه شتون لري.";
                    } else {
                        $stmt = $pdo->prepare("UPDATE users SET username = ? WHERE users_id = ?");
                        $stmt->execute([$new_username, $teacher['users_id']]);
                        $_SESSION['username'] = $new_username;
                        $updates_made = true;
                    }
                }
                
                // د پټنوم تازه کول
                if (!empty($new_password) && empty($errors)) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE users_id = ?");
                    $stmt->execute([$hashed_password, $teacher['users_id']]);
                    $updates_made = true;
                }
                
                if (empty($errors) && $updates_made) {
                    $pdo->commit();
                    $security_success = "امنیتي ترتیبات په بریالیتوب سره تازه شول.";
                } elseif (empty($errors) && !$updates_made) {
                    $errors[] = "هیڅ بدلون نه دی شوی.";
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = "د تازه کولو په وخت کې ستونزه: " . $e->getMessage();
            error_log("Security Update Error: " . $e->getMessage());
        }
    }
    
    if (!empty($errors)) {
        $security_error = implode("<br>", $errors);
    }
}

// د افغانستان نیټه
date_default_timezone_set('Asia/Kabul');

$full_name = '';
if (!empty($teacher['firstname']) && !empty($teacher['lastname'])) {
    $full_name = $teacher['firstname'] . ' ' . $teacher['lastname'];
} elseif (!empty($teacher['full_name'])) {
    $full_name = $teacher['full_name'];
} else {
    $full_name = $_SESSION['username'] ?? 'استاد';
}

$profile_image = '';
if (!empty($teacher['photo']) && file_exists('uploads/' . $teacher['photo'])) {
    $profile_image = $teacher['photo'];
}

$age = '';
if (!empty($teacher['birth_year'])) {
    $age = date('Y') - $teacher['birth_year'];
}

$experience_years = '';
if (!empty($teacher['hire_date'])) {
    $join_date = new DateTime($teacher['hire_date']);
    $today = new DateTime();
    $experience_years = $join_date->diff($today)->y;
}

$phone = $teacher['phone'] ?? '';
$email = $teacher['email'] ?? '';
$address = $teacher['address'] ?? '';

$gender_display = '';
if (!empty($teacher['gender'])) {
    if ($teacher['gender'] == 'Male') {
        $gender_display = 'نارینه';
    } elseif ($teacher['gender'] == 'Female') {
        $gender_display = 'ښځینه';
    } else {
        $gender_display = 'نور';
    }
}

$login_history = $login_history ?? [];
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>د استاد پروفایل | مدیریت سیستم</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Pashto:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #1e3c72;
            --primary-light: #2a5298;
            --success: #059669;
            --danger: #dc2626;
            --warning: #d97706;
            --info: #2563eb;
            --border-radius: 16px;
            --shadow: 0 8px 30px rgba(0,0,0,0.08);
            --shadow-hover: 0 12px 40px rgba(0,0,0,0.12);
        }

        * {
            font-family: 'Noto Pashto', 'Segoe UI', Tahoma, sans-serif;
        }

        body {
            background: #f0f2f5;
            direction: rtl;
            min-height: 100vh;
        }

        .navbar {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            padding: 0 2rem;
            height: 70px;
            box-shadow: 0 2px 20px rgba(30,60,114,0.3);
        }
        .navbar-brand {
            font-weight: 700;
            color: white !important;
            font-size: 1.2rem;
        }
        .navbar-brand i {
            color: #60a5fa;
        }
        .btn-logout {
            background: rgba(255,255,255,0.15);
            color: white;
            border: none;
            padding: 8px 20px;
            border-radius: 10px;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-block;
        }
        .btn-logout:hover {
            background: rgba(255,255,255,0.25);
            color: white;
            transform: translateY(-2px);
        }

        .profile-header {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            padding: 2.5rem 2rem 2rem;
            border-radius: 0 0 30px 30px;
            color: white;
            position: relative;
            overflow: hidden;
            margin-bottom: 2rem;
        }
        .profile-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -20%;
            width: 70%;
            height: 200%;
            background: rgba(255,255,255,0.05);
            transform: rotate(15deg);
            border-radius: 50%;
        }
        .profile-header::after {
            content: '';
            position: absolute;
            bottom: -30%;
            left: -10%;
            width: 50%;
            height: 150%;
            background: rgba(255,255,255,0.03);
            transform: rotate(-20deg);
            border-radius: 50%;
        }
        .profile-header-content {
            position: relative;
            z-index: 1;
            display: flex;
            align-items: center;
            gap: 2rem;
            flex-wrap: wrap;
        }
        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            border: 4px solid rgba(255,255,255,0.3);
            background: rgba(255,255,255,0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3.5rem;
            color: white;
            flex-shrink: 0;
            overflow: hidden;
        }
        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .profile-info h1 {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.3rem;
        }
        .profile-info .role-badge {
            background: rgba(255,255,255,0.2);
            padding: 4px 16px;
            border-radius: 20px;
            font-size: 0.85rem;
            display: inline-block;
        }
        .profile-info .staff-id {
            color: rgba(255,255,255,0.7);
            font-size: 0.9rem;
        }
        .profile-stats {
            display: flex;
            gap: 2rem;
            margin-top: 1rem;
            flex-wrap: wrap;
        }
        .profile-stats .stat-item {
            text-align: center;
        }
        .profile-stats .stat-number {
            font-size: 1.5rem;
            font-weight: 700;
        }
        .profile-stats .stat-label {
            font-size: 0.8rem;
            opacity: 0.8;
        }
        .profile-actions {
            position: relative;
            z-index: 1;
            display: flex;
            gap: 0.8rem;
            margin-right: auto;
            flex-wrap: wrap;
        }
        .profile-actions .btn {
            border-radius: 12px;
            padding: 10px 24px;
            font-weight: 600;
            transition: all 0.3s;
            border: none;
        }
        .profile-actions .btn-outline-light:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.2);
        }
        .profile-actions .btn-light {
            color: var(--primary);
        }
        .profile-actions .btn-light:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.2);
        }

        .card {
            border: none;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            transition: all 0.3s;
            margin-bottom: 1.5rem;
            overflow: hidden;
        }
        .card:hover {
            box-shadow: var(--shadow-hover);
        }
        .card-header {
            background: white;
            border-bottom: 2px solid #f0f2f5;
            padding: 1rem 1.5rem;
            font-weight: 700;
            font-size: 1.05rem;
            color: var(--primary);
        }
        .card-header i {
            margin-left: 0.5rem;
            color: var(--primary-light);
        }
        .card-body {
            padding: 1.5rem;
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            padding: 0.7rem 0;
            border-bottom: 1px solid #f0f2f5;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        .info-item:last-child {
            border-bottom: none;
        }
        .info-label {
            color: #6b7280;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .info-label i {
            width: 20px;
            color: var(--primary-light);
        }
        .info-value {
            font-weight: 600;
            color: #1e293b;
        }

        .login-item {
            display: flex;
            justify-content: space-between;
            padding: 0.6rem 0;
            border-bottom: 1px solid #f0f2f5;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        .login-item:last-child {
            border-bottom: none;
        }
        .login-time {
            font-weight: 600;
            color: var(--primary);
        }

        .empty-state {
            text-align: center;
            padding: 2rem;
            color: #6b7280;
        }
        .empty-state i {
            font-size: 3rem;
            opacity: 0.3;
            margin-bottom: 1rem;
        }

        /* ===== امنیتي فورم ===== */
        .security-form {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: var(--border-radius);
            margin-top: 0.5rem;
        }
        .security-form .form-control {
            border-radius: 10px;
            border: 1.5px solid #e5e7eb;
            padding: 0.7rem 1rem;
            font-family: 'Noto Pashto', 'Segoe UI', Tahoma, sans-serif;
        }
        .security-form .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(30,60,114,0.1);
        }
        .security-form .btn-primary {
            background: var(--primary);
            border: none;
            padding: 0.7rem 2rem;
            border-radius: 10px;
            font-weight: 600;
        }
        .security-form .btn-primary:hover {
            background: var(--primary-light);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(30,60,114,0.3);
        }
        .security-form .btn-secondary {
            border-radius: 10px;
            padding: 0.7rem 2rem;
            font-weight: 600;
        }
        .security-form hr {
            margin: 1.5rem 0;
            border-top: 2px dashed #dee2e6;
        }
        .security-form .section-title {
            font-size: 0.95rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 1rem;
        }
        .security-form .section-title i {
            margin-left: 0.5rem;
        }

        /* ===== د پټنوم ښودلو تڼۍ ===== */
        .password-toggle {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #6c757d;
            cursor: pointer;
            font-size: 1.1rem;
            padding: 0;
            z-index: 10;
        }
        .password-toggle:hover {
            color: var(--primary);
        }
        .password-input-group {
            position: relative;
        }

        @media (max-width: 768px) {
            .profile-header-content {
                flex-direction: column;
                text-align: center;
            }
            .profile-actions {
                margin-right: 0;
                justify-content: center;
            }
            .profile-stats {
                justify-content: center;
            }
            .profile-avatar {
                width: 80px;
                height: 80px;
                font-size: 2.5rem;
            }
            .profile-info h1 {
                font-size: 1.5rem;
            }
            .info-item {
                flex-direction: column;
                align-items: flex-start;
            }
        }

        .alert-custom {
            border-radius: var(--border-radius);
            padding: 1rem 1.5rem;
            border: none;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .fade-in {
            animation: fadeInUp 0.6s ease forwards;
        }
        .delay-1 { animation-delay: 0.1s; }
        .delay-2 { animation-delay: 0.2s; }
        .delay-3 { animation-delay: 0.3s; }
        .delay-4 { animation-delay: 0.4s; }

        @media print {
            .navbar, .profile-actions, .btn, .no-print, .security-form {
                display: none !important;
            }
            .card {
                box-shadow: none !important;
                border: 1px solid #ddd !important;
            }
            .profile-header {
                background: #1e3c72 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>

<nav class="navbar">
    <div class="container-fluid">
        <a class="navbar-brand" href="teacher_dashboard.php">
            <i class="fas fa-chalkboard-teacher me-2"></i> د استاد پورټل
        </a>
        <div class="d-flex align-items-center gap-3">
            <span class="text-light d-none d-sm-block">
                <i class="fas fa-user-circle me-1"></i>
                <?php echo htmlspecialchars($full_name); ?>
            </span>
            <a href="teacher_dashboard.php" class="btn-logout">
                <i class="fas fa-arrow-right me-1"></i> ډشبورډ
            </a>
            <a href="logout.php" class="btn-logout">
                <i class="fas fa-sign-out-alt me-1"></i> وتل
            </a>
        </div>
    </div>
</nav>

<div class="profile-header">
    <div class="container">
        <div class="profile-header-content">
            <div class="profile-avatar">
                <?php if (!empty($profile_image) && file_exists('uploads/' . $profile_image)): ?>
                    <img src="uploads/<?php echo htmlspecialchars($profile_image); ?>" alt="Profile">
                <?php else: ?>
                    <i class="fas fa-user"></i>
                <?php endif; ?>
            </div>
            <div class="profile-info">
                <h1><?php echo htmlspecialchars($full_name); ?></h1>
                <div>
                    <span class="staff-id me-2">
                        <i class="fas fa-id-card me-1"></i>
                        ID: <?php echo htmlspecialchars($staff_id); ?>
                    </span>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="container">

    <?php if ($error): ?>
        <div class="alert alert-danger alert-custom fade-in">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <?php if ($security_success): ?>
        <div class="alert alert-success alert-custom fade-in">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo htmlspecialchars($security_success); ?>
        </div>
    <?php endif; ?>
    <?php if ($security_error): ?>
        <div class="alert alert-danger alert-custom fade-in">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <?php echo htmlspecialchars($security_error); ?>
        </div>
    <?php endif; ?>

    <?php if ($teacher): ?>

    <div class="row g-4">
        <!-- ===== شخصي معلومات ===== -->
        <div class="col-lg-6 fade-in delay-2">
            <div class="card">
                <div class="card-header">
                    <i class="fas fa-user"></i> شخصي معلومات
                </div>
                <div class="card-body">
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-user"></i> نوم</span>
                        <span class="info-value"><?php echo htmlspecialchars($teacher['firstname'] ?? ''); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-user"></i> تخلص</span>
                        <span class="info-value"><?php echo htmlspecialchars($teacher['lastname'] ?? ''); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-user-friends"></i> د پلار نوم</span>
                        <span class="info-value"><?php echo htmlspecialchars($teacher['father_name'] ?? '—'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-venus-mars"></i> جنس</span>
                        <span class="info-value"><?php echo htmlspecialchars($gender_display ?: '—'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-calendar-alt"></i> د زیږون کال</span>
                        <span class="info-value"><?php echo $teacher['birth_year'] ?? '—'; ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-graduation-cap"></i> تحصیلات</span>
                        <span class="info-value"><?php echo htmlspecialchars($teacher['education'] ?? '—'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-briefcase"></i> دنده</span>
                        <span class="info-value"><?php echo htmlspecialchars($teacher['position'] ?? '—'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-envelope"></i> بریښنالیک</span>
                        <span class="info-value"><?php echo htmlspecialchars($email ?: '—'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-phone"></i> تلیفون</span>
                        <span class="info-value"><?php echo htmlspecialchars($phone ?: '—'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-map-marker-alt"></i> پته</span>
                        <span class="info-value"><?php echo htmlspecialchars($address ?: '—'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-calendar-check"></i> د دندې نیټه</span>
                        <span class="info-value">
                            <?php 
                            if (!empty($teacher['hire_date'])) {
                                echo date('Y/m/d', strtotime($teacher['hire_date']));
                            } else {
                                echo '—';
                            }
                            ?>
                        </span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-tag"></i> د دندې ډول</span>
                        <span class="info-value"><?php echo htmlspecialchars($teacher['staff_type'] ?? '—'); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===== امنیتي معلومات او ترتیبات ===== -->
        <div class="col-lg-6 fade-in delay-3">
            <!-- امنیتي معلومات -->
            <div class="card">
                <div class="card-header">
                    <i class="fas fa-shield-alt"></i> امنیتي معلومات
                </div>
                <div class="card-body">
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-user"></i> کارن نوم</span>
                        <span class="info-value"><?php echo htmlspecialchars($teacher['username'] ?? '—'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-envelope"></i> بریښنالیک</span>
                        <span class="info-value"><?php echo htmlspecialchars($email ?: '—'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-user-tag"></i> رول</span>
                        <span class="info-value">
                            <span class="badge bg-primary"><?php echo htmlspecialchars($teacher['role_name'] ?? 'استاد'); ?></span>
                        </span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-circle"></i> حالت</span>
                        <span class="info-value">
                            <?php 
                            $is_active = $teacher['is_active'] ?? 'yes';
                            if ($is_active == 'yes'): ?>
                                <span class="badge bg-success">فعال</span>
                            <?php else: ?>
                                <span class="badge bg-danger">غیر فعال</span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-clock"></i> وروستی فعالیت</span>
                        <span class="info-value">
                            <?php 
                            if (!empty($login_history[0]['login_time'])) {
                                echo date('Y/m/d H:i', strtotime($login_history[0]['login_time']));
                            } else {
                                echo '—';
                            }
                            ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- ===== د کارن نوم او پټنوم بدلول (یو فورم - یوه تڼۍ) ===== -->
            <div class="card fade-in delay-4">
                <div class="card-header">
                    <i class="fas fa-user-cog"></i> امنیتي ترتیبات
                </div>
                <div class="card-body">
                    <form method="POST" action="" class="security-form">

                        <!-- نوی کارن نوم -->
                        <div class="section-title">
                            <i class="fas fa-user-edit"></i> کارن نوم بدلول
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">
                                <i class="fas fa-user me-1"></i> نوی کارن نوم
                            </label>
                            <input type="text" name="new_username" class="form-control" 
                                   placeholder="نوی کارن نوم دلته وليکئ (که نه غواړئ خالي پرېږدئ)" minlength="3">
                            <small class="text-muted">که نه غواړئ بدل کړئ، خالي پرېږدئ</small>
                        </div>

                        <hr>

                        <!-- نوی پټنوم -->
                        <div class="section-title">
                            <i class="fas fa-key"></i> پټنوم بدلول
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">
                                <i class="fas fa-lock me-1"></i> نوی پټنوم
                            </label>
                            <div class="password-input-group">
                                <input type="password" name="new_password" id="new_password" class="form-control" 
                                       placeholder="نوی پټنوم دلته وليکئ (که نه غواړئ خالي پرېږدئ)" minlength="6">
                                <button type="button" class="password-toggle" onclick="togglePassword('new_password', this)">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <small class="text-muted">که نه غواړئ بدل کړئ، خالي پرېږدئ | پټنوم باید لږ تر لږه 6 توري ولري</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">
                                <i class="fas fa-check-circle me-1"></i> نوی پټنوم تایید کړئ
                            </label>
                            <div class="password-input-group">
                                <input type="password" name="confirm_password" id="confirm_password" class="form-control" 
                                       placeholder="نوی پټنوم بیا وليکئ">
                                <button type="button" class="password-toggle" onclick="togglePassword('confirm_password', this)">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <hr>

                        <!-- د تایید لپاره اوسنی پټنوم (اړین) -->
                        <div class="section-title">
                            <i class="fas fa-shield-alt"></i> د تایید لپاره
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold text-danger">
                                <i class="fas fa-lock me-1"></i> اوسنی پټنوم <span class="text-danger">*</span>
                            </label>
                            <div class="password-input-group">
                                <input type="password" name="current_password" id="current_password" class="form-control" 
                                       placeholder="خپل اوسنی پټنوم وليکئ" required>
                                <button type="button" class="password-toggle" onclick="togglePassword('current_password', this)">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <small class="text-danger">د کارن نوم یا پټنوم بدلولو لپاره اوسنی پټنوم اړین دی</small>
                        </div>

                        <!-- یوه تڼۍ -->
                        <div class="d-flex gap-2">
                            <button type="submit" name="update_security" class="btn btn-primary btn-lg w-100">
                                <i class="fas fa-save me-2"></i> امنیتي ترتیبات تازه کړئ
                            </button>
                        </div>
                        <div class="mt-2">
                            <button type="reset" class="btn btn-secondary w-100">
                                <i class="fas fa-undo me-1"></i> ټول پاک کړئ
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>



    <?php else: ?>
        <div class="alert alert-warning alert-custom">
            <i class="fas fa-exclamation-triangle me-2"></i>
            د استاد معلومات ونه موندل شول. مهرباني وکړئ له مدیر سره اړیکه ونیسئ.
        </div>
    <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
function togglePassword(inputId, btn) {
    var input = document.getElementById(inputId);
    var icon = btn.querySelector('i');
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
</script>

</body>
</html>