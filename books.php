
<?php
session_start();
require_once 'database.php';
requireRole(1);

// د کتاب حذف کول
if(isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $book_id = $_GET['delete'];
    $check = $pdo->prepare("SELECT COUNT(*) FROM book_issue WHERE book_id = ? AND status = 'issued'");
    $check->execute([$book_id]);
    if($check->fetchColumn() > 0) {
        $error = "دا کتاب اخیستل شوی دی، نشي حذف کیدای!";
    } else {
        $pdo->prepare("DELETE FROM books WHERE book_id = ?")->execute([$book_id]);
        $success = "کتاب بریالیتوب سره حذف شو!";
    }
}

// د کتاب اضافه کول
if(isset($_POST['add_book'])) {
    $title    = trim($_POST['title']);
    $author   = trim($_POST['author']);
    $quantity = (int)$_POST['quantity'];
    $stmt = $pdo->prepare("INSERT INTO books (title, author, quantity, available_quantity) VALUES (?, ?, ?, ?)");
    $stmt->execute([$title, $author, $quantity, $quantity]);
    $success = "کتاب بریالیتوب سره اضافه شو!";
}

// د کتاب سمول
if(isset($_POST['edit_book'])) {
    $book_id  = (int)$_POST['book_id'];
    $title    = trim($_POST['title']);
    $author   = trim($_POST['author']);
    $quantity = (int)$_POST['quantity'];
    $stmt = $pdo->prepare("UPDATE books SET title = ?, author = ?, quantity = ?, available_quantity = ? WHERE book_id = ?");
    $stmt->execute([$title, $author, $quantity, $quantity, $book_id]);
    $success = "کتاب بریالیتوب سره سم شو!";
}

// د کتاب اخیستل
if(isset($_POST['issue_book'])) {
    $book_id     = (int)$_POST['book_id'];
    $student_id  = (int)$_POST['student_id'];
    $issue_date  = $_POST['issue_date'];
    $return_date = $_POST['return_date'];
    $book = $pdo->prepare("SELECT available_quantity FROM books WHERE book_id = ?");
    $book->execute([$book_id]);
    $available = $book->fetchColumn();
    if($available > 0) {
        $stmt = $pdo->prepare("INSERT INTO book_issue (book_id, student_id, issue_date, return_date, status) VALUES (?, ?, ?, ?, 'issued')");
        $stmt->execute([$book_id, $student_id, $issue_date, $return_date]);
        $pdo->prepare("UPDATE books SET available_quantity = available_quantity - 1 WHERE book_id = ?")->execute([$book_id]);
        $success = "کتاب بریالیتوب سره اخیستل شو!";
    } else {
        $error = "دا کتاب اوس مهال موجود نه دی!";
    }
}

// د کتاب راګرځول
if(isset($_GET['return']) && is_numeric($_GET['return'])) {
    $issue_id = (int)$_GET['return'];
    $pdo->prepare("UPDATE book_issue SET status = 'returned' WHERE issue_id = ?")->execute([$issue_id]);
    $book = $pdo->prepare("SELECT book_id FROM book_issue WHERE issue_id = ?");
    $book->execute([$issue_id]);
    $book_id = $book->fetchColumn();
    $pdo->prepare("UPDATE books SET available_quantity = available_quantity + 1 WHERE book_id = ?")->execute([$book_id]);
    $success = "کتاب بریالیتوب سره راګرځول شو!";
}

// ډاټا
$books          = $pdo->query("SELECT * FROM books ORDER BY book_id DESC")->fetchAll();
$issued_books   = $pdo->query("
    SELECT bi.*, b.title, s.roll_no
    FROM book_issue bi
    JOIN books b   ON bi.book_id   = b.book_id
    JOIN student s ON bi.student_id = s.student_id
    WHERE bi.status = 'issued'
    ORDER BY bi.issue_date DESC
")->fetchAll();
$available_books= $pdo->query("SELECT * FROM books WHERE available_quantity > 0 ORDER BY title")->fetchAll();
$total_books    = $pdo->query("SELECT SUM(quantity) FROM books")->fetchColumn() ?: 0;
$total_issued   = $pdo->query("SELECT COUNT(*) FROM book_issue WHERE status = 'issued'")->fetchColumn() ?: 0;
$total_titles   = $pdo->query("SELECT COUNT(*) FROM books")->fetchColumn() ?: 0;
$overdue        = $pdo->query("SELECT COUNT(*) FROM book_issue WHERE status='issued' AND return_date < CURDATE()")->fetchColumn() ?: 0;

// ✅ ټولګي او شعبې د cascade dropdown لپاره
$classes  = $pdo->query("SELECT class_id, class_name FROM classes ORDER BY class_name")->fetchAll();
$sections = $pdo->query("SELECT section_id, section_name, class_id FROM sections ORDER BY class_id, section_name")->fetchAll();
$sections_by_class = [];
foreach ($sections as $sec) {
    $sections_by_class[$sec['class_id']][] = $sec;
}
// ✅ ټول زده کونکي (class_id, section_id سره) د JS لپاره
$all_students = $pdo->query("
    SELECT st.student_id, st.roll_no, st.class_id, st.section_id,
           COALESCE(u.full_name, st.father_name) AS student_name
    FROM student st
    LEFT JOIN users u ON u.users_id = st.user_id
    ORDER BY st.class_id, st.section_id, st.roll_no
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>کتابتون | د نورالقلم لیسه</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Naskh+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-deep:    #0a1628;
            --bg-card:    #0f2040;
            --bg-hover:   #162850;
            --border:     #1e3a6e;
            --gold:       #d4a017;
            --gold-light: #f0c040;
            --teal:       #2dd4bf;
            --red:        #f87171;
            --green:      #4ade80;
            --blue:       #60a5fa;
            --text-main:  #e6edf3;
            --text-muted: #7da3c8;
            --radius:     14px;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            background: linear-gradient(145deg, #061020 0%, #0a1e40 50%, #0d2550 100%);
            color: var(--text-main);
            font-family: 'Noto Naskh Arabic', 'Segoe UI', sans-serif;
            min-height: 100vh;
        }

        /* ===== NAVBAR ===== */
        .top-nav {
            background: var(--bg-card);
            border-bottom: 1px solid var(--border);
            padding: 14px 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky; top: 0; z-index: 200;
        }
        .nav-brand {
            display: flex; align-items: center; gap: 12px;
            text-decoration: none;
        }
        .nav-brand .icon-wrap {
            width: 40px; height: 40px;
            background: linear-gradient(135deg, var(--gold), #b8860b);
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 18px; color: #fff;
        }
        .nav-brand span {
            font-size: 17px; font-weight: 700;
            color: var(--text-main); letter-spacing: 0.3px;
        }
        .nav-right { display: flex; align-items: center; gap: 10px; }
        .nav-user {
            background: var(--bg-hover);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 6px 14px;
            font-size: 14px; color: var(--text-muted);
        }
        .btn-logout {
            background: rgba(248,113,113,0.15);
            border: 1px solid rgba(248,113,113,0.3);
            color: var(--red);
            border-radius: 8px;
            padding: 6px 14px;
            font-size: 14px;
            text-decoration: none;
            transition: all 0.2s;
        }
        .btn-logout:hover { background: var(--red); color: #fff; }

        /* ===== PAGE HEADER ===== */
        .page-hero {
            background: linear-gradient(135deg, #1a2035 0%, #0d1117 60%);
            border-bottom: 1px solid var(--border);
            padding: 32px 28px 28px;
            position: relative; overflow: hidden;
        }
        .page-hero::before {
            content: '\f02d';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            position: absolute;
            left: -20px; top: -20px;
            font-size: 180px;
            color: rgba(212,160,23,0.04);
            line-height: 1;
        }
        .page-hero h1 {
            font-size: 26px; font-weight: 700;
            color: var(--gold-light);
            margin-bottom: 4px;
        }
        .page-hero p { color: var(--text-muted); font-size: 14px; }

        /* ===== ALERTS ===== */
        .alert-custom {
            border-radius: var(--radius);
            border: none;
            padding: 14px 18px;
            font-size: 14px;
            display: flex; align-items: center; gap: 10px;
            margin: 20px 28px 0;
            animation: slideDown 0.3s ease;
        }
        @keyframes slideDown {
            from { opacity:0; transform: translateY(-10px); }
            to   { opacity:1; transform: translateY(0); }
        }
        .alert-success-c { background: rgba(74,222,128,0.12); color: var(--green); border: 1px solid rgba(74,222,128,0.25); }
        .alert-danger-c  { background: rgba(248,113,113,0.12); color: var(--red);   border: 1px solid rgba(248,113,113,0.25); }

        /* ===== STAT CARDS ===== */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            padding: 24px 28px 0;
        }
        @media(max-width:768px) { .stats-grid { grid-template-columns: repeat(2,1fr); } }
        .stat-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 20px;
            display: flex; align-items: center; gap: 16px;
            transition: transform 0.2s, border-color 0.2s;
        }
        .stat-card:hover { transform: translateY(-3px); border-color: var(--gold); }
        .stat-icon {
            width: 52px; height: 52px; border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            font-size: 22px; flex-shrink: 0;
        }
        .si-gold  { background: rgba(212,160,23,0.15);  color: var(--gold); }
        .si-teal  { background: rgba(45,212,191,0.15);  color: var(--teal); }
        .si-blue  { background: rgba(96,165,250,0.15);  color: var(--blue); }
        .si-red   { background: rgba(248,113,113,0.15); color: var(--red);  }
        .stat-info { flex: 1; min-width: 0; }
        .stat-num  { font-size: 28px; font-weight: 700; line-height: 1; }
        .stat-lbl  { font-size: 13px; color: var(--text-muted); margin-top: 4px; }

        /* ===== MAIN LAYOUT ===== */
        .main-wrap { padding: 24px 28px; display: flex; flex-direction: column; gap: 24px; }

        /* ===== SECTION CARDS ===== */
        .sec-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            overflow: hidden;
        }
        .sec-head {
            padding: 16px 22px;
            border-bottom: 1px solid var(--border);
            display: flex; align-items: center; gap: 10px;
            font-size: 15px; font-weight: 600;
        }
        .sec-head .head-icon {
            width: 32px; height: 32px; border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
            font-size: 14px;
        }
        .hi-green { background: rgba(74,222,128,0.15);  color: var(--green); }
        .hi-teal  { background: rgba(45,212,191,0.15);  color: var(--teal);  }
        .hi-blue  { background: rgba(96,165,250,0.15);  color: var(--blue);  }
        .hi-gold  { background: rgba(212,160,23,0.15);  color: var(--gold);  }
        .sec-body { padding: 20px 22px; }

        /* ===== FORMS ===== */
        .form-control, .form-select {
            background: var(--bg-deep) !important;
            border: 1px solid var(--border) !important;
            color: var(--text-main) !important;
            border-radius: 9px !important;
            padding: 10px 14px !important;
            font-size: 14px !important;
            font-family: inherit !important;
            transition: border-color 0.2s !important;
        }
        .form-control:focus, .form-select:focus {
            border-color: var(--gold) !important;
            box-shadow: 0 0 0 3px rgba(212,160,23,0.15) !important;
        }
        .form-control::placeholder { color: var(--text-muted) !important; }
        .form-select option { background: var(--bg-card); }

        .btn-add {
            background: linear-gradient(135deg, var(--gold), #b8860b);
            color: #fff; border: none;
            border-radius: 9px; padding: 10px 20px;
            font-size: 14px; font-weight: 600;
            font-family: inherit;
            cursor: pointer; transition: all 0.2s;
            white-space: nowrap;
        }
        .btn-add:hover { opacity: 0.9; transform: translateY(-1px); }

        .btn-issue {
            background: linear-gradient(135deg, var(--teal), #0d9488);
            color: #fff; border: none;
            border-radius: 9px; padding: 10px 20px;
            font-size: 14px; font-weight: 600;
            font-family: inherit;
            cursor: pointer; transition: all 0.2s;
            white-space: nowrap;
        }
        .btn-issue:hover { opacity: 0.9; transform: translateY(-1px); }

        /* ===== TABLE ===== */
        .lib-table { width: 100%; border-collapse: collapse; }
        .lib-table thead th {
            background: var(--bg-hover);
            color: var(--text-muted);
            font-size: 12px; font-weight: 600;
            text-transform: uppercase; letter-spacing: 0.5px;
            padding: 12px 16px;
            border-bottom: 1px solid var(--border);
            white-space: nowrap;
        }
        .lib-table tbody td {
            padding: 13px 16px;
            border-bottom: 1px solid rgba(48,54,61,0.5);
            font-size: 14px;
            vertical-align: middle;
        }
        .lib-table tbody tr:last-child td { border-bottom: none; }
        .lib-table tbody tr { transition: background 0.15s; }
        .lib-table tbody tr:hover { background: var(--bg-hover); }

        /* badges */
        .badge-avail {
            background: rgba(74,222,128,0.15);
            color: var(--green);
            border: 1px solid rgba(74,222,128,0.25);
            border-radius: 6px; padding: 3px 10px;
            font-size: 12px; font-weight: 600;
        }
        .badge-issued {
            background: rgba(248,113,113,0.15);
            color: var(--red);
            border: 1px solid rgba(248,113,113,0.25);
            border-radius: 6px; padding: 3px 10px;
            font-size: 12px; font-weight: 600;
        }
        .badge-total {
            background: rgba(96,165,250,0.15);
            color: var(--blue);
            border: 1px solid rgba(96,165,250,0.25);
            border-radius: 6px; padding: 3px 10px;
            font-size: 12px; font-weight: 600;
        }
        .badge-overdue {
            background: rgba(248,113,113,0.15);
            color: var(--red);
            border: 1px solid rgba(248,113,113,0.3);
            border-radius: 6px; padding: 3px 8px;
            font-size: 11px;
        }

        /* action buttons */
        .btn-act {
            width: 32px; height: 32px;
            border-radius: 7px; border: none;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 13px; cursor: pointer;
            transition: all 0.2s; text-decoration: none;
        }
        .btn-edit-act  { background: rgba(212,160,23,0.15);  color: var(--gold); }
        .btn-del-act   { background: rgba(248,113,113,0.15); color: var(--red);  }
        .btn-ret-act   { background: rgba(74,222,128,0.15);  color: var(--green); }
        .btn-act:hover { filter: brightness(1.3); transform: scale(1.1); }

        /* ===== MODAL ===== */
        .modal-content {
            background: var(--bg-card) !important;
            border: 1px solid var(--border) !important;
            border-radius: var(--radius) !important;
            color: var(--text-main) !important;
        }
        .modal-header {
            border-bottom: 1px solid var(--border) !important;
            background: var(--bg-hover) !important;
        }
        .modal-footer { border-top: 1px solid var(--border) !important; }
        .modal-title  { color: var(--gold-light) !important; font-size: 15px !important; }
        .btn-close    { filter: invert(1) !important; }
        .form-label   { color: var(--text-muted); font-size: 13px; margin-bottom: 5px; }

        /* empty state */
        .empty-state {
            text-align: center; padding: 40px 20px;
            color: var(--text-muted);
        }
        .empty-state i { font-size: 40px; margin-bottom: 12px; opacity: 0.4; display: block; }

        /* overdue highlight */
        .overdue-row td { border-right: 3px solid var(--red); }

        /* search bar */
        .search-wrap { position: relative; }
        .search-wrap .search-icon {
            position: absolute; right: 14px; top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted); pointer-events: none;
        }
        .search-wrap input { padding-right: 40px !important; }
    </style>
</head>
<body>

<!-- ===== NAVBAR ===== -->
<nav class="top-nav">
    <a href="admin_dashboard.php" class="nav-brand">
        <div class="icon-wrap"><i class="fas fa-school"></i></div>
        <span>د نورالقلم لیسه — اډمین</span>
    </a>
    <div class="nav-right">
        <span class="nav-user"><i class="fas fa-user-shield me-1"></i><?= htmlspecialchars($_SESSION['username']) ?></span>
        <a href="logout.php" class="btn-logout"><i class="fas fa-sign-out-alt me-1"></i> وتل</a>
    </div>
</nav>

<!-- ===== PAGE HERO ===== -->
<div class="page-hero">
    <h1><i class="fas fa-book-open me-2"></i>د کتابتون مدیریت</h1>
    <p>د کتابونو اضافه کول، اخیستل، او راګرځول</p>
</div>

<!-- ===== ALERTS ===== -->
<?php if(isset($success)): ?>
<div class="alert-custom alert-success-c">
    <i class="fas fa-check-circle fa-lg"></i>
    <span><?= htmlspecialchars($success) ?></span>
    <button onclick="this.parentElement.remove()" style="margin-right:auto;background:none;border:none;color:inherit;cursor:pointer;font-size:16px;">&times;</button>
</div>
<?php endif; ?>
<?php if(isset($error)): ?>
<div class="alert-custom alert-danger-c">
    <i class="fas fa-exclamation-circle fa-lg"></i>
    <span><?= htmlspecialchars($error) ?></span>
    <button onclick="this.parentElement.remove()" style="margin-right:auto;background:none;border:none;color:inherit;cursor:pointer;font-size:16px;">&times;</button>
</div>
<?php endif; ?>

<!-- ===== STATS ===== -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon si-gold"><i class="fas fa-book"></i></div>
        <div class="stat-info">
            <div class="stat-num"><?= number_format($total_titles) ?></div>
            <div class="stat-lbl">د کتابونو ډولونه</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon si-teal"><i class="fas fa-layer-group"></i></div>
        <div class="stat-info">
            <div class="stat-num"><?= number_format($total_books) ?></div>
            <div class="stat-lbl">ټول جلدونه</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon si-blue"><i class="fas fa-hand-holding-heart"></i></div>
        <div class="stat-info">
            <div class="stat-num"><?= number_format($total_issued) ?></div>
            <div class="stat-lbl">اخیستل شوي</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon si-red"><i class="fas fa-clock"></i></div>
        <div class="stat-info">
            <div class="stat-num"><?= number_format($overdue) ?></div>
            <div class="stat-lbl">د موده تیر</div>
        </div>
    </div>
</div>

<!-- ===== MAIN CONTENT ===== -->
<div class="main-wrap">

    <!-- ➕ نوی کتاب اضافه کول -->
    <div class="sec-card">
        <div class="sec-head">
            <div class="head-icon hi-green"><i class="fas fa-plus"></i></div>
            نوی کتاب اضافه کول
        </div>
        <div class="sec-body">
            <form method="POST">
                <input type="hidden" name="add_book" value="1">
                <div class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label">د کتاب سرلیک</label>
                        <input type="text" name="title" class="form-control" placeholder="مثال: د پښتو ژبې ګرامر" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">لیکوال</label>
                        <input type="text" name="author" class="form-control" placeholder="د لیکوال نوم" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">شمیره (جلدونه)</label>
                        <input type="number" name="quantity" class="form-control" value="1" min="1" required>
                    </div>
                    <div class="col-md-1">
                        <button type="submit" class="btn-add w-100">
                            <i class="fas fa-save me-1"></i> ثبت
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- 📤 کتاب اخیستل -->
    <div class="sec-card">
        <div class="sec-head">
            <div class="head-icon hi-teal"><i class="fas fa-book-open"></i></div>
            کتاب اخیستل
        </div>
        <div class="sec-body">
            <form method="POST">
                <input type="hidden" name="issue_book" value="1">
                <div class="row g-3 align-items-end">
                    <!-- کتاب -->
                    <div class="col-md-3">
                        <label class="form-label">کتاب</label>
                        <select name="book_id" class="form-select" required>
                            <option value="">-- کتاب وټاکئ --</option>
                            <?php foreach($available_books as $b): ?>
                                <option value="<?= $b['book_id'] ?>">
                                    <?= htmlspecialchars($b['title']) ?> (موجود: <?= $b['available_quantity'] ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- ✅ ټولګی -->
                    <div class="col-md-2">
                        <label class="form-label">ټولګی</label>
                        <select id="issue_class" class="form-select">
                            <option value="">-- ټولګی --</option>
                            <?php foreach($classes as $c): ?>
                                <option value="<?= $c['class_id'] ?>"><?= htmlspecialchars($c['class_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- ✅ شعبه -->
                    <div class="col-md-2">
                        <label class="form-label">شعبه</label>
                        <select id="issue_section" class="form-select" disabled>
                            <option value="">-- لومړی ټولګی --</option>
                        </select>
                    </div>
                    <!-- ✅ زده کونکی -->
                    <div class="col-md-3">
                        <label class="form-label">زده کوونکی</label>
                        <select name="student_id" id="issue_student" class="form-select" required disabled>
                            <option value="">-- لومړی شعبه --</option>
                        </select>
                    </div>
                    <!-- نیټې -->
                    <div class="col-md-2">
                        <label class="form-label">د اخیستلو نیټه</label>
                        <input type="date" name="issue_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">د راګرځولو نیټه</label>
                        <input type="date" name="return_date" class="form-control" value="<?= date('Y-m-d', strtotime('+14 days')) ?>" required>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn-issue w-100">
                            <i class="fas fa-share me-1"></i> اخیستل
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- 📚 د کتابونو لیست -->
    <div class="sec-card">
        <div class="sec-head" style="justify-content:space-between;">
            <div style="display:flex;align-items:center;gap:10px;">
                <div class="head-icon hi-blue"><i class="fas fa-book"></i></div>
                د کتابونو لیست
                <span style="background:rgba(96,165,250,0.15);color:var(--blue);border-radius:6px;padding:2px 10px;font-size:12px;">
                    <?= count($books) ?> کتاب
                </span>
            </div>
            <div class="search-wrap" style="width:220px;">
                <input type="text" id="bookSearch" class="form-control" placeholder="لټون..." style="font-size:13px;">
                <i class="fas fa-search search-icon"></i>
            </div>
        </div>
        <div class="sec-body" style="padding:0;">
            <div style="overflow-x:auto;">
                <table class="lib-table" id="booksTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>سرلیک</th>
                            <th>لیکوال</th>
                            <th>ټول جلدونه</th>
                            <th>موجود</th>
                            <th>اخیستل شوي</th>
                            <th>عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($books)): ?>
                        <tr><td colspan="7">
                            <div class="empty-state">
                                <i class="fas fa-book-open"></i>
                                هیڅ کتاب ثبت نه دی
                            </div>
                        </td></tr>
                        <?php else: $i=1; foreach($books as $b):
                            $ic = $pdo->prepare("SELECT COUNT(*) FROM book_issue WHERE book_id = ? AND status = 'issued'");
                            $ic->execute([$b['book_id']]);
                            $issued_c = $ic->fetchColumn();
                        ?>
                        <tr>
                            <td style="color:var(--text-muted);font-size:13px;"><?= $i++ ?></td>
                            <td>
                                <div style="font-weight:600;"><?= htmlspecialchars($b['title']) ?></div>
                            </td>
                            <td style="color:var(--text-muted);"><?= htmlspecialchars($b['author']) ?></td>
                            <td><span class="badge-total"><?= $b['quantity'] ?></span></td>
                            <td><span class="badge-avail"><?= $b['available_quantity'] ?></span></td>
                            <td>
                                <?php if($issued_c > 0): ?>
                                    <span class="badge-issued"><?= $issued_c ?></span>
                                <?php else: ?>
                                    <span style="color:var(--text-muted);font-size:13px;">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display:flex;gap:6px;">
                                    <button class="btn-act btn-edit-act edit-book"
                                        data-id="<?= $b['book_id'] ?>"
                                        data-title="<?= htmlspecialchars($b['title']) ?>"
                                        data-author="<?= htmlspecialchars($b['author']) ?>"
                                        data-quantity="<?= $b['quantity'] ?>"
                                        title="سمول">
                                        <i class="fas fa-pen"></i>
                                    </button>
                                    <a href="?delete=<?= $b['book_id'] ?>"
                                       class="btn-act btn-del-act"
                                       onclick="return confirm('آیا د دې کتاب حذف کولو ډاډمن یاست؟')"
                                       title="حذف">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 📋 اخیستل شوي کتابونه -->
    <div class="sec-card">
        <div class="sec-head">
            <div class="head-icon hi-gold"><i class="fas fa-list-check"></i></div>
            اخیستل شوي کتابونه
            <span style="background:rgba(212,160,23,0.15);color:var(--gold);border-radius:6px;padding:2px 10px;font-size:12px;">
                <?= count($issued_books) ?> فعال
            </span>
        </div>
        <div style="overflow-x:auto;">
            <table class="lib-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>کتاب</th>
                        <th>زده کوونکی (رول نمبر)</th>
                        <th>د اخیستلو نیټه</th>
                        <th>د راګرځولو نیټه</th>
                        <th>وضعیت</th>
                        <th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($issued_books)): ?>
                    <tr><td colspan="7">
                        <div class="empty-state">
                            <i class="fas fa-check-double"></i>
                            اوس مهال هیڅ کتاب اخیستل شوی نه دی
                        </div>
                    </td></tr>
                    <?php else: $j=1; foreach($issued_books as $ib):
                        $isOverdue = strtotime($ib['return_date']) < time();
                    ?>
                    <tr class="<?= $isOverdue ? 'overdue-row' : '' ?>">
                        <td style="color:var(--text-muted);font-size:13px;"><?= $j++ ?></td>
                        <td><strong><?= htmlspecialchars($ib['title']) ?></strong></td>
                        <td>
                            <span style="background:rgba(96,165,250,0.1);color:var(--blue);border-radius:5px;padding:2px 8px;font-size:13px;">
                                <?= htmlspecialchars($ib['roll_no']) ?>
                            </span>
                        </td>
                        <td style="font-size:13px;color:var(--text-muted);"><?= $ib['issue_date'] ?></td>
                        <td style="font-size:13px;">
                            <span style="color:<?= $isOverdue ? 'var(--red)' : 'var(--text-muted)' ?>;">
                                <?= $ib['return_date'] ?>
                            </span>
                        </td>
                        <td>
                            <?php if($isOverdue): ?>
                                <span class="badge-overdue"><i class="fas fa-exclamation-triangle me-1"></i>د موده تیر</span>
                            <?php else: ?>
                                <span style="background:rgba(74,222,128,0.1);color:var(--green);border-radius:5px;padding:2px 8px;font-size:12px;">
                                    <i class="fas fa-circle me-1" style="font-size:8px;"></i>فعال
                                </span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="?return=<?= $ib['issue_id'] ?>"
                               class="btn-act btn-ret-act"
                               onclick="return confirm('کتاب راګرځول شوی؟')"
                               title="راګرځول" style="width:auto;padding:0 12px;gap:6px;">
                                <i class="fas fa-undo"></i>
                                <span style="font-size:12px;">راګرځول</span>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div><!-- /main-wrap -->

<!-- ===== EDIT MODAL ===== -->
<div class="modal fade" id="editBookModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-pen me-2"></i>کتاب سمول</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body" style="padding:22px;">
                    <input type="hidden" name="edit_book" value="1">
                    <input type="hidden" name="book_id"  id="edit_id">
                    <div class="mb-3">
                        <label class="form-label">سرلیک</label>
                        <input type="text" name="title" id="edit_title" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">لیکوال</label>
                        <input type="text" name="author" id="edit_author" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">شمیره (جلدونه)</label>
                        <input type="number" name="quantity" id="edit_quantity" class="form-control" min="1" required>
                    </div>
                </div>
                <div class="modal-footer" style="padding:14px 22px;">
                    <button type="button" class="btn-logout" data-bs-dismiss="modal" style="background:none;border:1px solid var(--border);color:var(--text-muted);border-radius:8px;padding:8px 18px;cursor:pointer;font-family:inherit;">لغوه</button>
                    <button type="submit" class="btn-add">
                        <i class="fas fa-save me-1"></i> خوندي کول
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ===== Edit modal =====
document.querySelectorAll('.edit-book').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('edit_id').value       = this.dataset.id;
        document.getElementById('edit_title').value    = this.dataset.title;
        document.getElementById('edit_author').value   = this.dataset.author;
        document.getElementById('edit_quantity').value = this.dataset.quantity;
        new bootstrap.Modal(document.getElementById('editBookModal')).show();
    });
});

// ===== Book search =====
document.getElementById('bookSearch').addEventListener('input', function() {
    const q = this.value.toLowerCase();
    document.querySelectorAll('#booksTable tbody tr').forEach(row => {
        row.style.display = row.innerText.toLowerCase().includes(q) ? '' : 'none';
    });
});

// ===== ✅ Cascade: ټولګي → شعبه → زده کونکي =====
const sectionsData = <?= json_encode($sections_by_class) ?>;
const studentsData  = <?= json_encode($all_students) ?>;

const issueClass   = document.getElementById('issue_class');
const issueSection = document.getElementById('issue_section');
const issueStudent = document.getElementById('issue_student');

// ټولګی بدل شو → شعبه ډکوه
issueClass.addEventListener('change', function() {
    const cid = this.value;

    // شعبه reset
    issueSection.innerHTML = '<option value="">-- شعبه وټاکئ --</option>';
    issueSection.disabled = true;

    // زده کونکی reset
    issueStudent.innerHTML = '<option value="">-- لومړی شعبه --</option>';
    issueStudent.disabled = true;

    if (cid && sectionsData[cid]) {
        sectionsData[cid].forEach(s => {
            const o = document.createElement('option');
            o.value = s.section_id;
            o.textContent = s.section_name;
            issueSection.appendChild(o);
        });
        issueSection.disabled = false;
    }
});

// شعبه بدل شو → زده کونکي ډکوه
issueSection.addEventListener('change', function() {
    const cid = issueClass.value;
    const sid = this.value;

    issueStudent.innerHTML = '<option value="">-- زده کوونکی وټاکئ --</option>';
    issueStudent.disabled = true;

    if (cid && sid) {
        const filtered = studentsData.filter(
            st => String(st.class_id) === String(cid) && String(st.section_id) === String(sid)
        );
        if (filtered.length === 0) {
            issueStudent.innerHTML = '<option value="">دې شعبې کې زده کونکی نشته</option>';
        } else {
            filtered.forEach(st => {
                const o = document.createElement('option');
                o.value = st.student_id;
                o.textContent = st.student_name + ' (' + st.roll_no + ')';
                issueStudent.appendChild(o);
            });
            issueStudent.disabled = false;
        }
    }
});

// ===== Auto-hide alerts =====
setTimeout(() => {
    document.querySelectorAll('.alert-custom').forEach(a => {
        a.style.transition = 'opacity 0.5s';
        a.style.opacity = '0';
        setTimeout(() => a.remove(), 500);
    });
}, 4000);
</script>
</body>
</html>