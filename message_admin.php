
<?php
session_start();
require_once 'database.php';
date_default_timezone_set('Asia/Kabul');

if (!isset($_SESSION['user_id']) && !isset($_SESSION['users_id'])) { 
    header('Location: final_login.php'); 
    exit(); 
}
if (!isset($_SESSION['role_id']) || $_SESSION['role_id'] != 3) {     
    header('Location: final_login.php'); 
    exit(); 
}

$user_id = $_SESSION['user_id'] ?? $_SESSION['users_id'];

// Get student info
$stmt = $pdo->prepare("
    SELECT s.*, u.full_name, u.username, c.class_name, sec.section_name AS section
    FROM   student s
    JOIN   users u ON s.user_id = u.users_id
    LEFT JOIN classes  c   ON s.class_id   = c.class_id
    LEFT JOIN sections sec ON s.section_id = sec.section_id
    WHERE  s.user_id = ?
");
$stmt->execute([$user_id]);
$student = $stmt->fetch();

if (!$student) { 
    session_destroy(); 
    header('Location: final_login.php?error=student_not_found'); 
    exit(); 
}

$student_id = $student['student_id'];
$_SESSION['student_id'] = $student_id;

$message = '';
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subject = trim($_POST['subject'] ?? '');
    $message_text = trim($_POST['message'] ?? '');
    
    // Validate inputs
    if (empty($subject)) {
        $error = 'مهرباني وکړئ سرلیک داخل کړئ.';
    } elseif (empty($message_text)) {
        $error = 'مهرباني وکړئ پیغام داخل کړئ.';
    } elseif (strlen($subject) > 150) {
        $error = 'سرلیک باید له ۱۵۰ تورو کم وي.';
    } else {
        // Insert message using prepared statement
        $sql = "INSERT INTO student_messages (student_id, subject, message, is_read, created_at) 
                VALUES (?, ?, ?, 0, NOW())";
        $stmt = $pdo->prepare($sql);
        
        try {
            $stmt->execute([$student_id, $subject, $message_text]);
            $message = 'پیغام په بریالیتوب سره واستول شو.';
        } catch (PDOException $e) {
            $error = 'د پیغام په لېږلو کې تېروتنه رامنځته شوه.';
        }
    }
}

// Get Afghan date
function getAfghanDate($date = null) {
    if ($date === null) $date = date('Y-m-d');
    $timestamp = strtotime($date);
    $gregorian = explode('-', date('Y-m-d', $timestamp));
    $year = $gregorian[0]; $month = $gregorian[1]; $day = $gregorian[2];
    $months   = ['1'=>'وری','2'=>'غویی','3'=>'غبرګولی','4'=>'چنګاښ','5'=>'زمری','6'=>'وږی','7'=>'تله','8'=>'لړم','9'=>'لیندۍ','10'=>'مرغومی','11'=>'سلواغه','12'=>'کب'];
    $weekdays = ['Saturday'=>'شنبه','Sunday'=>'یکشنبه','Monday'=>'دوشنبه','Tuesday'=>'سه‌شنبه','Wednesday'=>'چهارشنبه','Thursday'=>'پنجشنبه','Friday'=>'جمعه'];
    $weekday    = $weekdays[date('l', $timestamp)];
    $solar_year = $year - 621;
    $month_name = $months[(int)$month] ?? $month;
    $shamsi_short = sprintf("%04d/%02d/%02d", $solar_year, $month, $day);
    return [
        'gregorian'    => date('Y-m-d', $timestamp),
        'solar_year'   => $solar_year,
        'solar_month'  => $month,
        'solar_day'    => $day,
        'month_name'   => $month_name,
        'weekday'      => $weekday,
        'full_date'    => "{$weekday}، {$day} {$month_name} {$solar_year}",
        'short_date'   => "{$day}/{$month}/{$solar_year}",
        'shamsi_short' => $shamsi_short,
    ];
}

$afghan_date = getAfghanDate();
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>پیغام اډمین ته | د ښوونکي مدیریت</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --teal: #0d9488; --teal-dark: #0f766e; --teal-light: #ccfbf1;
            --ink: #0f172a; --body: #334155; --muted: #64748b;
            --border: #e2e8f0; --surface: #ffffff; --bg: #f1f5f9;
            --radius: 16px; --radius-sm: 10px;
            --shadow: 0 2px 12px rgba(15,23,42,.07);
            --shadow-md: 0 6px 24px rgba(15,23,42,.11);
            --font: 'Vazirmatn', sans-serif;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { background: var(--bg); font-family: var(--font); color: var(--body); min-height: 100vh; }
        .topbar { background: var(--ink); padding: 0 24px; height: 60px; display: flex; align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 100; }
        .topbar-brand { display: flex; align-items: center; gap: 10px; color: #fff; font-size: .9rem; font-weight: 600; text-decoration: none; }
        .topbar-brand .brand-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--teal); }
        .topbar-end { display: flex; align-items: center; gap: 12px; }
        .user-chip { display: flex; align-items: center; gap: 8px; background: rgba(255,255,255,.08); border-radius: 30px; padding: 5px 14px 5px 8px; color: rgba(255,255,255,.85); font-size: .8rem; }
        .user-chip .avatar { width: 28px; height: 28px; border-radius: 50%; background: var(--teal); display: flex; align-items: center; justify-content: center; font-size: .75rem; font-weight: 700; color: #fff; flex-shrink: 0; }
        .btn-back { display: inline-flex; align-items: center; gap: 6px; background: rgba(255,255,255,.08); color: rgba(255,255,255,.85); border-radius: 30px; padding: 6px 16px; font-size: .8rem; text-decoration: none; transition: background .2s; }
        .btn-back:hover { background: rgba(255,255,255,.16); color: #fff; }
        .page { max-width: 800px; margin: 0 auto; padding: 28px 20px 48px; }
        .card { background: var(--surface); border-radius: var(--radius); box-shadow: var(--shadow); overflow: hidden; border: none; }
        .card-header { background: linear-gradient(135deg, var(--teal-dark) 0%, #0d9488 55%, #14b8a6 100%); color: #fff; padding: 24px 28px; border: none; }
        .card-header h4 { margin: 0; font-weight: 700; font-size: 1.3rem; }
        .card-header .subtitle { opacity: 0.85; font-size: 0.85rem; margin-top: 4px; }
        .card-body { padding: 28px; }
        .student-info { background: #f8fafc; padding: 15px 20px; border-radius: var(--radius-sm); margin-bottom: 24px; border-right: 4px solid var(--teal); display: flex; flex-wrap: wrap; gap: 16px; align-items: center; }
        .student-info .label { font-size: .75rem; color: var(--muted); font-weight: 500; }
        .student-info .value { font-weight: 600; color: var(--ink); }
        .form-label { font-weight: 600; font-size: 0.9rem; color: var(--ink); }
        .form-control { border-radius: var(--radius-sm); border: 1px solid var(--border); padding: 12px 16px; font-size: .9rem; transition: border-color .2s; }
        .form-control:focus { border-color: var(--teal); box-shadow: 0 0 0 3px rgba(13,148,136,.15); }
        textarea.form-control { min-height: 150px; resize: vertical; }
        .btn-send { background: linear-gradient(135deg, var(--teal-dark), var(--teal)); color: #fff; padding: 12px 32px; border: none; border-radius: var(--radius-sm); font-weight: 600; font-size: .95rem; transition: all .3s; }
        .btn-send:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(13,148,136,.3); color: #fff; }
        .btn-send:disabled { opacity: .6; cursor: not-allowed; }
        .alert { border-radius: var(--radius-sm); font-size: .9rem; }
        .note-box { background: #f8fafc; border-radius: var(--radius-sm); padding: 14px 18px; color: var(--muted); font-size: .82rem; border: 1px dashed var(--border); }
        .note-box i { color: var(--teal); margin-left: 8px; }
        .char-count { font-size: .75rem; color: var(--muted); text-align: left; margin-top: 4px; }
        @media (max-width: 600px) { .page { padding: 16px 12px 40px; } .card-body { padding: 20px; } .card-header { padding: 18px 20px; } }
    </style>
</head>
<body>

<header class="topbar">
    <a href="#" class="topbar-brand">
        <span class="brand-dot"></span>
        <i class="fas fa-user-graduate" style="color:var(--teal)"></i>
        د زده کوونکي پورټل
    </a>
    <div class="topbar-end">
        <div class="user-chip">
            <div class="avatar"><?php echo mb_substr($student['full_name'], 0, 1); ?></div>
            <?php echo htmlspecialchars($student['username']); ?>
        </div>
        <a href="student_dashboard.php" class="btn-back"><i class="fas fa-arrow-right"></i> بیرته</a>
    </div>
</header>

<div class="page">
    <div class="card">
        <div class="card-header">
            <h4><i class="fas fa-envelope me-2"></i>پیغام اډمین ته</h4>
            <div class="subtitle">خپل نظر، پوښتنه یا ستونزه دلته ولیکئ</div>
        </div>
        <div class="card-body">
            <!-- Student Info -->
            <div class="student-info">
                <div>
                    <div class="label">نوم</div>
                    <div class="value"><?php echo htmlspecialchars($student['full_name']); ?></div>
                </div>
                <div>
                    <div class="label">د زده کوونکي ID</div>
                    <div class="value"><?php echo htmlspecialchars($student_id); ?></div>
                </div>
                <div>
                    <div class="label">ټولګی</div>
                    <div class="value"><?php echo htmlspecialchars($student['class_name'] ?? 'نه دی ټاکل شوی'); ?></div>
                </div>
                <div>
                    <div class="label">نېټه</div>
                    <div class="value"><?php echo $afghan_date['full_date']; ?></div>
                </div>
            </div>

            <!-- Success/Error Messages -->
            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i> <?php echo htmlspecialchars($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i> <?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Message Form -->
            <form method="POST" action="" id="messageForm">
                <div class="mb-3">
                    <label for="subject" class="form-label">
                        <i class="fas fa-tag me-1"></i> سرلیک <span class="text-danger">*</span>
                    </label>
                    <input type="text" class="form-control" id="subject" name="subject" 
                           placeholder="د پیغام لنډ سرلیک دلته ولیکئ..." 
                           value="<?php echo htmlspecialchars($_POST['subject'] ?? ''); ?>"
                           required maxlength="150">
                    <div class="char-count"><span id="subjectCount">0</span>/150</div>
                </div>

                <div class="mb-3">
                    <label for="message" class="form-label">
                        <i class="fas fa-comment-dots me-1"></i> پیغام <span class="text-danger">*</span>
                    </label>
                    <textarea class="form-control" id="message" name="message" 
                              rows="6" required 
                              placeholder="خپل پیغام دلته ولیکئ..."><?php echo htmlspecialchars($_POST['message'] ?? ''); ?></textarea>
                    <div class="char-count"><span id="messageCount">0</span> توري</div>
                </div>

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                    <div class="note-box">
                        <i class="fas fa-info-circle"></i>
                        ستاسو پیغام به اډمین ته واستول شي او ژر تر ژره به وګورل شي
                    </div>
                    <button type="submit" class="btn btn-send" id="submitBtn">
                        <i class="fas fa-paper-plane me-2"></i> پیغام واستوئ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Character counter for subject
    const subjectInput = document.getElementById('subject');
    const subjectCount = document.getElementById('subjectCount');
    subjectInput.addEventListener('input', function() {
        subjectCount.textContent = this.value.length;
        if (this.value.length > 150) {
            subjectCount.style.color = '#ef4444';
        } else {
            subjectCount.style.color = '';
        }
    });
    // Initial count
    subjectCount.textContent = subjectInput.value.length;

    // Character counter for message
    const messageInput = document.getElementById('message');
    const messageCount = document.getElementById('messageCount');
    messageInput.addEventListener('input', function() {
        messageCount.textContent = this.value.length;
    });
    messageCount.textContent = messageInput.value.length;

    // Auto-dismiss alerts after 5 seconds
    setTimeout(function() {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(function(alert) {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);

    // Disable double submit
    const form = document.getElementById('messageForm');
    const submitBtn = document.getElementById('submitBtn');
    form.addEventListener('submit', function() {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> لیږل کیږي...';
    });
});
</script>
</body>
</html>