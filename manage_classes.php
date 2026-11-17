
<?php
session_start();
require_once 'database.php';
requireRole(1); // یوازې اډمین

$error = '';
$success = '';

// ===== CSRF token =====
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
function checkCsrf() {
    if (!isset($_SESSION['csrf_token']) || !isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        return false;
    }
    return true;
}

// د نوي ټولګي او شبګو اضافه کول
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_class_with_sections'])) {
    if (!checkCsrf()) {
        $error = "ستاسو ناستہ پای ته رسیدلې وه. مهرباني وکړئ بیا هڅه وکړئ.";
    } else {
        $class_name = trim($_POST['class_name']);
        $sections_input = trim($_POST['sections']);

        if (empty($class_name)) {
            $error = "د ټولګي نوم ضروري دی.";
        } else {
            try {
                // مخکې له دې چې ترانزیکشن پیل شي، یوشانتوب وګورئ
                $check = $pdo->prepare("SELECT COUNT(*) FROM classes WHERE class_name = ?");
                $check->execute([$class_name]);
                if ($check->fetchColumn() > 0) {
                    $error = "دغه ټولګی مخکې له مخکې شتون لري.";
                } else {
                    $pdo->beginTransaction();
                    // ټولګی اضافه کړئ
                    $stmt = $pdo->prepare("INSERT INTO classes (class_name) VALUES (?)");
                    $stmt->execute([$class_name]);
                    $class_id = $pdo->lastInsertId();

                    // شبګې اضافه کړئ (که ورکړل شوي وي)
                    if (!empty($sections_input)) {
                        $sections = preg_split('/[\s,]+/', $sections_input, -1, PREG_SPLIT_NO_EMPTY);
                        $sections = array_unique(array_map('trim', $sections));
                        $stmt2 = $pdo->prepare("INSERT INTO sections (section_name, class_id) VALUES (?, ?)");
                        foreach ($sections as $section_name) {
                            if ($section_name !== '') {
                                $stmt2->execute([$section_name, $class_id]);
                            }
                        }
                    }
                    $pdo->commit();
                    $success = "ټولګی او د هغه شعبې په بریالیتوب سره اضافه شول.";
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("manage_classes.php - add_class_with_sections error: " . $e->getMessage());
                $error = "تېروتنه سمه کړۍ. بیا کوشش وکړئ.";
            }
        }
    }
}

// د ټولګي نوم سمول
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_class'])) {
    if (!checkCsrf()) {
        $error = "ستاسو ناستہ پای ته رسیدلې وه. مهرباني وکړئ بیا هڅه وکړئ.";
    } else {
        $class_id = (int)$_POST['class_id'];
        $new_name = trim($_POST['new_name']);
        if (empty($new_name)) {
            $error = "د ټولګي نوم ضروري دی.";
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE classes SET class_name = ? WHERE class_id = ?");
                $stmt->execute([$new_name, $class_id]);
                $success = "د ټولګي نوم تازه شو.";
            } catch (PDOException $e) {
                error_log("manage_classes.php - edit_class error: " . $e->getMessage());
                $error = "تېروتنه سمه کړه. بیا کوشش وکړئ.";
            }
        }
    }
}

// د ټولګي حذف کول (اړونده شبګې به هم له منځه ځي ځکه چې foreign key cascade لري)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_class'])) {
    if (!checkCsrf()) {
        $_SESSION['flash_error'] = "ستاسو ناستہ پای ته رسیدلې وه. مهرباني وکړئ بیا هڅه وکړئ.";
    } else {
        $class_id = (int)$_POST['class_id'];
        try {
            $pdo->prepare("DELETE FROM classes WHERE class_id = ?")->execute([$class_id]);
            $_SESSION['flash_success'] = "ټولګی حذف شو.";
        } catch (PDOException $e) {
            error_log("manage_classes.php - delete_class error: " . $e->getMessage());
            $_SESSION['flash_error'] = "تېروتنه سمه کړي. بیا کوشش وکړئ.";
        }
    }
    header("Location: manage_classes.php");
    exit();
}

// د یوې شبګې اضافه کول (د موجود ټولګي لپاره)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_single_section'])) {
    if (!checkCsrf()) {
        $error = "ستاسو ناستہ پای ته رسیدلې وه. مهرباني وکړئ بیا هڅه وکړئ.";
    } else {
        $section_name = trim($_POST['section_name']);
        $class_id = (int)$_POST['class_id'];
        if (empty($section_name) || $class_id <= 0) {
            $error = "د شعبې نوم ضروري دی.";
        } else {
            try {
                // ولاړ شئ چې ټولګی شتون لري
                $check_class = $pdo->prepare("SELECT COUNT(*) FROM classes WHERE class_id = ?");
                $check_class->execute([$class_id]);
                if ($check_class->fetchColumn() == 0) {
                    $error = "دغه ټولګی شتون نه لري.";
                } else {
                    // ولاړ شئ چې دا شبګه مخکې له مخکې د دغه ټولګي لپاره شتون نه لري
                    $check_sec = $pdo->prepare("SELECT COUNT(*) FROM sections WHERE section_name = ? AND class_id = ?");
                    $check_sec->execute([$section_name, $class_id]);
                    if ($check_sec->fetchColumn() > 0) {
                        $error = "دغه شعبه مخکې له مخکې د دغه ټولګي لپاره شتون لري.";
                    } else {
                        $pdo->prepare("INSERT INTO sections (section_name, class_id) VALUES (?, ?)")->execute([$section_name, $class_id]);
                        $success = "شعبه اضافه شوه.";
                    }
                }
            } catch (PDOException $e) {
                error_log("manage_classes.php - add_single_section error: " . $e->getMessage());
                // موقتي: د اډمین لپاره دقیق تېروتنه ښکاره کول ترڅو لامل پیدا شي
                $error = "تېروتنه سمه کړه: " . htmlspecialchars($e->getMessage());
            }
        }
    }
}

// د شبګې حذف کول
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_section'])) {
    if (!checkCsrf()) {
        $_SESSION['flash_error'] = "ستاسو ناستہ پای ته رسیدلې وه. مهرباني وکړئ بیا هڅه وکړئ.";
    } else {
        $section_id = (int)$_POST['section_id'];
        try {
            $pdo->prepare("DELETE FROM sections WHERE section_id = ?")->execute([$section_id]);
            $_SESSION['flash_success'] = "شعبه حذف شوه.";
        } catch (PDOException $e) {
            error_log("manage_classes.php - delete_section error: " . $e->getMessage());
            $_SESSION['flash_error'] = "تېروتنه سمه کړه. بیا کوشش وکړئ.";
        }
    }
    header("Location: manage_classes.php");
    exit();
}

// د فلش پیغامونو لوستل (له ریډایرکټ وروسته)
if (isset($_SESSION['flash_success'])) {
    $success = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}
if (isset($_SESSION['flash_error'])) {
    $error = $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

// د ټولو ټولګیو او شبګو راوړل
$classes = $pdo->query("SELECT class_id, class_name FROM classes ORDER BY class_name")->fetchAll();
$sections_by_class = [];
$sections = $pdo->query("SELECT section_id, section_name, class_id FROM sections ORDER BY class_id, section_name")->fetchAll();
foreach ($sections as $sec) {
    $sections_by_class[$sec['class_id']][] = $sec;
}
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>د ټولګیو او شعبو مدیریت</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body{background:#f4f6f9;}
        .card{border-radius:15px;margin-bottom:20px;}
        .btn-primary{background:#1e3c72;border:none;}
        .btn-primary:hover{background:#2a5298;}
    </style>
</head>
<body>
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <div>
            <a class="navbar-brand d-inline-block me-3" href="admin_dashboard.php">اډمین پینل</a>
            <a href="students.php" class="btn btn-info btn-sm text-white me-2">
                <i class="fas fa-users"></i> زده‌کوونکي
            </a>
        </div>
        <a href="logout.php" class="btn btn-danger btn-sm">وتل</a>
    </div>
</nav>
<div class="container mt-4">
    <h2><i class="fas fa-building"></i> د ټولګیو اوشعبو مدیریت</h2>
    <a href="admin_dashboard.php" class="btn btn-secondary mb-3">بیرته</a>

    <?php if($error): ?>
        <div class="alert alert-danger"><?=htmlspecialchars($error)?></div>
    <?php endif; ?>
    <?php if($success): ?>
        <div class="alert alert-success"><?=htmlspecialchars($success)?></div>
    <?php endif; ?>

    <!-- فورم: نوی ټولګی او شبګې -->
    <div class="card">
        <div class="card-header bg-primary text-white">نوی ټولګی او د هغه شعبې
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>">
                <div class="mb-3">
                    <label class="form-label">د ټولګي نوم</label>
                    <input type="text" name="class_name" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">شعبې (د شعبو، ځای یا نوي کرښې سره جلا کړئ)</label>
                    <textarea name="sections" class="form-control" rows="3" placeholder="بېلګه: A, B, C"></textarea>
                    <small class="text-muted">که وغواړئ، یو یا څو شعبې اضافه کړئ.</small>
                </div>
                <button type="submit" name="add_class_with_sections" class="btn btn-primary">اضافه کول</button>
            </form>
        </div>
    </div>

    <!-- د ټولو ټولګیو لیست -->
    <div class="card mt-4">
        <div class="card-header bg-info text-white">د ټولګیو لیست</div>
        <div class="card-body">
            <?php foreach($classes as $class): ?>
                <div class="border rounded p-2 mb-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <strong><i class="fas fa-school"></i> <?=htmlspecialchars($class['class_name'])?></strong>
                        <div>
                            <button class="btn btn-sm btn-warning edit-class-btn"
                                data-id="<?=$class['class_id']?>"
                                data-name="<?=htmlspecialchars($class['class_name'])?>"
                                data-bs-toggle="modal" data-bs-target="#editClassModal">
                                سمول
                            </button>
                            <button type="button" class="btn btn-sm btn-danger delete-class-btn"
                                data-id="<?=$class['class_id']?>"
                                data-name="<?=htmlspecialchars($class['class_name'])?>"
                                data-bs-toggle="modal" data-bs-target="#deleteClassModal">
                                حذف
                            </button>
                        </div>
                    </div>
                    <div class="mt-2">
                        <?php
                        $secs = $sections_by_class[$class['class_id']] ?? [];
                        if(count($secs) > 0): ?>
                            <strong>شعبې:</strong>
                            <?php foreach($secs as $sec): ?>
                                <span class="badge bg-secondary p-2 me-1">
                                    <?=htmlspecialchars($sec['section_name'])?>
                                    <button type="button" class="btn btn-link btn-sm text-white p-0 ms-1 delete-section-btn"
                                        data-id="<?=$sec['section_id']?>"
                                        data-name="<?=htmlspecialchars($sec['section_name'])?>"
                                        data-bs-toggle="modal" data-bs-target="#deleteSectionModal">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </span>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <span class="text-muted">هیڅ شعبه نشته.</span>
                        <?php endif; ?>
                    </div>
                    <form method="POST" class="mt-2 row g-2">
                        <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>">
                        <input type="hidden" name="class_id" value="<?=$class['class_id']?>">
                        <div class="col-auto"><input type="text" name="section_name" class="form-control form-control-sm" placeholder="نوې شعبه" required></div>
                        <div class="col-auto"><button type="submit" name="add_single_section" class="btn btn-sm btn-success">اضافه</button></div>
                    </form>
                </div>
            <?php endforeach; ?>
            <?php if(count($classes)==0): ?>
                <div class="alert alert-warning">هیڅ ټولګی نشته. مهرباني وکړئ پورته فورم کې نوی ټولګی اضافه کړئ.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- مودال د ټولګي نوم سمولو لپاره -->
<div class="modal fade" id="editClassModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5>د ټولګي نوم سمول</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>">
                <input type="hidden" name="class_id" id="edit_class_id">
                <div class="modal-body">
                    <label class="form-label">نوی نوم</label>
                    <input type="text" name="new_name" id="edit_class_name" class="form-control" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">لغوه کول</button>
                    <button type="submit" name="edit_class" class="btn btn-warning">تازه کول</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- مودال د ټولګي حذف لپاره -->
<div class="modal fade" id="deleteClassModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5>د ټولګي حذف</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>">
                <input type="hidden" name="class_id" id="delete_class_id">
                <div class="modal-body">
                    <p>ایا تاسو ډاډه یاست چې غواړئ ټولګی "<span id="delete_class_name"></span>" حذف کړئ؟</p>
                    <p class="text-danger">دغه عمل به ټولې اړونده شعبې هم حذف کړي او بیرته نشي کیدلی.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">لغوه کول</button>
                    <button type="submit" name="delete_class" class="btn btn-danger">حذف کول</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- مودال د شبګې حذف لپاره -->
<div class="modal fade" id="deleteSectionModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5>د شعبې حذف</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>">
                <input type="hidden" name="section_id" id="delete_section_id">
                <div class="modal-body">
                    <p>ایا تاسو ډاډه یاست چې غواړئ شعبه "<span id="delete_section_name"></span>" حذف کړئ؟</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">لغوه کول</button>
                    <button type="submit" name="delete_section" class="btn btn-danger">حذف کول</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.querySelectorAll('.edit-class-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('edit_class_id').value = this.dataset.id;
            document.getElementById('edit_class_name').value = this.dataset.name;
        });
    });

    document.querySelectorAll('.delete-class-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('delete_class_id').value = this.dataset.id;
            document.getElementById('delete_class_name').textContent = this.dataset.name;
        });
    });

    document.querySelectorAll('.delete-section-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('delete_section_id').value = this.dataset.id;
            document.getElementById('delete_section_name').textContent = this.dataset.name;
        });
    });
</script>
</body>
</html>