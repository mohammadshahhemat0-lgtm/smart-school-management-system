
<?php
session_start();
require_once 'database.php';
requireLogin();

if($_SESSION['role_id'] != 1) {
    header('Location: index.php');
    exit();
}

// ============================================================
// د AJAX غوښتنو ځوابول (د ټولګي له مخې سېکشنونه لېږدوي)
// ============================================================
if (isset($_GET['get_sections_by_class'])) {
    header('Content-Type: application/json');
    $class_id = (int)$_GET['get_sections_by_class'];

    if ($class_id <= 0) {
        echo json_encode([]);
        exit();
    }

    $stmt = $pdo->prepare("SELECT section_id, section_name FROM sections WHERE class_id = ? ORDER BY section_name");
    $stmt->execute([$class_id]);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit();
}

$message = "";
$messageClass = "";
$searched_students = [];
$search_performed = false;

// ============================================================
// د ننوتونکو ارزښتونو پاکول/تایید لپاره کوچنۍ مرستندویه فعالیتونه
// ============================================================
function clean_text($value) {
    return trim(strip_tags((string)$value));
}

function is_valid_academic_year($value) {
    // یوازې اعداد، یا اعداد سره "-" تر منځ (مثلاً 1405 یا 1405-1406) منل کیږي
    return (bool)preg_match('/^[0-9]{2,4}(-[0-9]{2,4})?$/', $value);
}

// ============================================================
// ۱. کله چې اډمین غواړي د ټولګي د زده کونکو لیست او حالت وګوري
// ============================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['view_students'])) {
    $old_class_id      = (int)($_POST['old_class_id'] ?? 0);
    $old_section_id    = (int)($_POST['old_section_id'] ?? 0);
    $old_academic_year = clean_text($_POST['old_academic_year'] ?? '');

    if ($old_class_id <= 0 || $old_section_id <= 0 || $old_academic_year === '') {
        $message = "مهرباني وکړئ ټولګی، سېکشن او تعلیمي کال بشپړ غوره کړئ.";
        $messageClass = "alert-warning";
    } else {
        $stmt = $pdo->prepare("SELECT student_id, remarks FROM enrollment WHERE class_id = ? AND section_id = ? AND academic_year = ? AND status = 'Active' ORDER BY student_id");
        $stmt->execute([$old_class_id, $old_section_id, $old_academic_year]);
        $searched_students = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $search_performed = true;
    }
}

// ============================================================
// ۲. کله چې اډمین د ترفیع پروسه تایید او پیل کړي
// ============================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['start_promotion'])) {

    $old_class_id      = (int)($_POST['old_class_id'] ?? 0);
    $old_section_id    = (int)($_POST['old_section_id'] ?? 0);
    $old_academic_year = clean_text($_POST['old_academic_year'] ?? '');

    $new_class_id      = (int)($_POST['new_class_id'] ?? 0);
    $new_section_id    = (int)($_POST['new_section_id'] ?? 0);
    $new_academic_year = clean_text($_POST['new_academic_year'] ?? '');

    $today_date        = date('Y-m-d');

    // ---------- د ننوتلو ارزښتونو بشپړ تایید ----------
    if ($old_class_id <= 0 || $old_section_id <= 0 || $old_academic_year === '') {
        $message = "د پخواني ټولګي، سېکشن یا تعلیمي کال معلومات بشپړ ندي.";
        $messageClass = "alert-warning";
    } elseif ($new_class_id <= 0 || $new_section_id <= 0 || $new_academic_year === '') {
        $message = "د نوي ټولګي، سېکشن یا تعلیمي کال معلومات بشپړ ندي.";
        $messageClass = "alert-warning";
    } elseif (!is_valid_academic_year($new_academic_year)) {
        $message = "نوی تعلیمي کال باید یوازې شمېرو سره ولیکل شي (مثلاً 1405 یا 1405-1406).";
        $messageClass = "alert-warning";
    } elseif ($old_class_id == $new_class_id && $old_section_id == $new_section_id && $old_academic_year == $new_academic_year) {
        $message = "نوی ټولګی/سېکشن/کال باید له زاړو معلوماتو سره توپیر ولري.";
        $messageClass = "alert-warning";
    } else {

        try {
            $pdo->beginTransaction();

            // یوازې کامیاب زده کونکي (نه ناکام، نه محروم)
            $stmt = $pdo->prepare("
                SELECT student_id FROM enrollment 
                WHERE class_id = ? AND section_id = ? AND academic_year = ? AND status = 'Active' 
                AND (remarks IS NULL OR remarks = '' OR (LOWER(remarks) NOT LIKE '%ناکام%' AND LOWER(remarks) NOT LIKE '%محروم%'))
            ");
            $stmt->execute([$old_class_id, $old_section_id, $old_academic_year]);
            $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($students)) {

                $updateStmt = $pdo->prepare("UPDATE enrollment SET status = 'Promoted', remarks = 'بل ټولګي ته ترفیع شو' WHERE student_id = ? AND class_id = ? AND section_id = ? AND academic_year = ? AND status = 'Active'");

                // مخکې له دې چې نوی ریکارډ دننه کړو، باید ډاډ ترلاسه کړو چې دا زده کونکی دمخه په همدغه نوي ټولګي/سېکشن/کال کې نه وي ثبت شوی (تکراري ننوتنه مخه نیسي)
                $checkDupStmt  = $pdo->prepare("SELECT COUNT(*) FROM enrollment WHERE student_id = ? AND class_id = ? AND section_id = ? AND academic_year = ?");
                $insertStmt    = $pdo->prepare("INSERT INTO enrollment (student_id, class_id, section_id, academic_year, enrollment_date, status, remarks) VALUES (?, ?, ?, ?, ?, 'Active', 'له تېر کال څخه کامیاب شوی')");

                $promoted_count = 0;
                $skipped_count  = 0;

                foreach ($students as $student) {
                    $student_id = (int)$student['student_id'];

                    // تکراري کیدنه وڅارئ
                    $checkDupStmt->execute([$student_id, $new_class_id, $new_section_id, $new_academic_year]);
                    $already_exists = (int)$checkDupStmt->fetchColumn() > 0;

                    if ($already_exists) {
                        $skipped_count++;
                        continue;
                    }

                    $updateStmt->execute([$student_id, $old_class_id, $old_section_id, $old_academic_year]);
                    $insertStmt->execute([$student_id, $new_class_id, $new_section_id, $new_academic_year, $today_date]);
                    $promoted_count++;
                }

                $pdo->commit();

                if ($promoted_count > 0) {
                    $message = "$promoted_count زده کونکي په بریالیتوب سره نوي ټولګي ته ترفیع شول.";
                    if ($skipped_count > 0) {
                        $message .= " ($skipped_count تنه دمخه په نوي ټولګي کې ثبت شوي ول، له همدې امله پرې نښوول شول).";
                    }
                    $messageClass = "alert-success";
                    $search_performed = false; // لیست ریفریش کړه
                } else {
                    $message = "ټول کامیاب زده کونکي دمخه په نښه شوي نوي ټولګي کې ثبت شوي دي. هیڅ نوی ریکارډ ونه جوړیدل.";
                    $messageClass = "alert-info";
                }

            } else {
                $pdo->rollBack();
                $message = "په نښه شوي ټولګي او تعلیمي کال کې هیڅ داسې فعال زده کونکی پیدا نشو چې کامیاب وي.";
                $messageClass = "alert-warning";
            }

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = "تېروتنه رامنځته شوه: " . $e->getMessage();
            $messageClass = "alert-danger";
        }
    }
}

// ============================================================
// د ټولګیو لیست
// ============================================================
$classes = $pdo->query("SELECT * FROM classes ORDER BY class_name")->fetchAll(PDO::FETCH_ASSOC);

// تعلیمي کلونه له enrollment + exams + student_marks درې واړو جدولونو څخه راټولیږي
$years_query = $pdo->query("
    SELECT DISTINCT academic_year FROM (
        SELECT academic_year FROM enrollment WHERE academic_year IS NOT NULL AND academic_year != ''
        UNION
        SELECT academic_year FROM exams WHERE academic_year IS NOT NULL AND academic_year != ''
        UNION
        SELECT academic_year FROM student_marks WHERE academic_year IS NOT NULL AND academic_year != ''
    ) AS all_years
    ORDER BY academic_year DESC
");
$academic_years = $years_query->fetchAll(PDO::FETCH_ASSOC);

// د فورمې ارزښتونه بیرته ډکول (که POST وي) ترڅو کاروونکي ته اسانتیا پیدا شي
$old_class_id_val      = isset($_POST['old_class_id']) ? (int)$_POST['old_class_id'] : '';
$old_section_id_val    = isset($_POST['old_section_id']) ? (int)$_POST['old_section_id'] : '';
$old_academic_year_val = $_POST['old_academic_year'] ?? '';
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>د زده کونکو ترفیع او د ټولګیو بدلول</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f4f6f9; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; padding: 30px; }
        .card { border-radius: 15px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); border: none; }
        .card-header { background: #1e3c72; color: white; border-radius: 15px 15px 0 0 !important; font-weight: bold; }
        .btn-promote { background: #1e3c72; color: white; border-radius: 30px; padding: 10px 25px; }
        .btn-promote:hover { background: #0f2b4f; color: white; }
        .btn-promote:disabled { background: #9aa5b1; cursor: not-allowed; }
        .btn-view { background: #0f2b4f; color: white; border-radius: 30px; }
        .status-badge { padding: 4px 10px; border-radius: 20px; font-size: 0.85rem; }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-11">

            <a href="admin_dashboard.php" class="btn btn-outline-secondary mb-3"><i class="fas fa-arrow-right"></i> ډشبورډ ته بېرته تګ</a>

            <?php if(!empty($message)): ?>
                <div class="alert <?php echo htmlspecialchars($messageClass); ?> alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header text-center py-3">
                    <h4 class="mb-0"><i class="fas fa-user-graduate"></i> نوي ټولګي ته د زده کونکو ډله ییزه ترفیع (Promotion)</h4>
                </div>
                <div class="card-body p-4">
                    <form action="" method="POST" id="promoteForm">

                        <div class="row">
                            <div class="col-md-6 border-start">
                                <h5 class="text-danger mb-3"><i class="fas fa-history"></i> ۱. د پخواني ټولګي انتخاب او برېښول</h5>

                                <div class="mb-3">
                                    <label class="form-label">له کوم ټولګي څخه؟</label>
                                    <select name="old_class_id" id="old_class_id" class="form-select" required>
                                        <option value="">ټولګی غوره کړئ...</option>
                                        <?php foreach($classes as $c): ?>
                                            <option value="<?php echo (int)$c['class_id']; ?>" <?php echo ($old_class_id_val == $c['class_id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['class_name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">سېکشن (شعبه)</label>
                                    <select name="old_section_id" id="old_section_id" class="form-select" required>
                                        <option value="">لومړی ټولګی وټاکئ...</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">تعلیمي کال (د ډیټابیس څخه)</label>
                                    <select name="old_academic_year" class="form-select" required>
                                        <option value="">تعلیمي کال غوره کړئ...</option>
                                        <?php foreach($academic_years as $year): ?>
                                            <option value="<?php echo htmlspecialchars($year['academic_year']); ?>" <?php echo ($old_academic_year_val == $year['academic_year']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($year['academic_year']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <button type="submit" name="view_students" class="btn btn-view w-100 py-2 mb-3">
                                    <i class="fas fa-eye"></i> د دې ټولګي د زده کونکو لیست او برخلیک وښیه
                                </button>
                            </div>

                            <div class="col-md-6">
                                <h5 class="text-success mb-3"><i class="fas fa-arrow-alt-circle-left"></i> ۲. هدف (نوی ټولګی)</h5>

                                <div class="mb-3">
                                    <label class="form-label">کوم نوي ټولګي ته؟</label>
                                    <select name="new_class_id" id="new_class_id" class="form-select" required>
                                        <option value="">نوی ټولګی غوره کړئ...</option>
                                        <?php foreach($classes as $c): ?>
                                            <option value="<?php echo (int)$c['class_id']; ?>"><?php echo htmlspecialchars($c['class_name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">نوی سېکشن (شعبه)</label>
                                    <select name="new_section_id" id="new_section_id" class="form-select" required>
                                        <option value="">لومړی نوی ټولګی وټاکئ...</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">نوی تعلیمي کال</label>
                                    <input type="text" name="new_academic_year" class="form-control" placeholder="مثلاً: 1405" pattern="[0-9]{2,4}(-[0-9]{2,4})?" title="یوازې شمېرې (مثلاً 1405 یا 1405-1406)" required>
                                </div>
                            </div>
                        </div>

                        <?php if($search_performed): ?>
                            <div class="mt-4 border p-3 rounded bg-white">
                                <h6 class="text-primary border-bottom pb-2"><i class="fas fa-list-ol"></i> په دغه ټولګي کې د شته زده کونکو اوسنی حالت:</h6>
                                <div class="table-responsive" style="max-height: 250px; overflow-y: auto;">
                                    <table class="table table-sm table-bordered table-striped align-middle mb-0">
                                        <thead class="table-dark">
                                            <tr>
                                                <th>د زده کونکي آیډي (ID)</th>
                                                <th>ملاحظات (د marks_entry.php څخه راغلي حالت)</th>
                                                <th>برخلیک</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach($searched_students as $st): ?>
                                                <tr>
                                                    <td><strong><?php echo (int)$st['student_id']; ?></strong></td>
                                                    <td><?php echo htmlspecialchars($st['remarks'] ?: 'خالي / نوی ثبت نام (کامیاب)'); ?></td>
                                                    <td>
                                                        <?php
                                                        if (!empty($st['remarks']) && (mb_strpos($st['remarks'], 'ناکام') !== false || mb_strpos($st['remarks'], 'محروم') !== false)) {
                                                            echo '<span class="badge bg-danger status-badge"><i class="fas fa-times-circle"></i> نه ترفیع کیږي (پاتې دی)</span>';
                                                        } else {
                                                            echo '<span class="badge bg-success status-badge"><i class="fas fa-check-circle"></i> ترفیع کیږي (کامیاب)</span>';
                                                        }
                                                        ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <?php if(empty($searched_students)): ?>
                                                <tr><td colspan="3" class="text-center text-muted py-3">په دې ټولګي او شعبه کې هیڅ فعال زده کونکی پیدا نشو.</td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        <?php endif; ?>

                        <hr>

                        <div class="text-center mt-4">
                            <button type="submit" name="start_promotion" class="btn btn-promote btn-lg" onclick="return confirm('ایا تاسو ډاډه یاست چې له پورته لیست څخه یوازې کامیاب زده کونکي نوي ټولګي ته لیږدئ؟');">
                                <i class="fas fa-sync-alt"></i> د کامیابو کسانو د ترفیع پروسه پیل کړه
                            </button>
                        </div>

                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function loadSections(classSelectId, sectionSelectId, preSelectedSectionId = null) {
    const classSelect = document.getElementById(classSelectId);
    const sectionSelect = document.getElementById(sectionSelectId);

    function fetchSections(classId, callback) {
        if (!classId) {
            sectionSelect.innerHTML = '<option value="">لومړی ټولګی وټاکئ...</option>';
            return;
        }
        sectionSelect.innerHTML = '<option value="">بارګیري کیږي...</option>';
        fetch(`promote_students.php?get_sections_by_class=${encodeURIComponent(classId)}`)
            .then(response => {
                if (!response.ok) throw new Error('Network response was not ok');
                return response.json();
            })
            .then(data => {
                sectionSelect.innerHTML = '<option value="">سېکشن غوره کړئ...</option>';
                data.forEach(sec => {
                    const option = document.createElement('option');
                    option.value = sec.section_id;
                    option.textContent = sec.section_name;
                    if (preSelectedSectionId && sec.section_id == preSelectedSectionId) {
                        option.selected = true;
                    }
                    sectionSelect.appendChild(option);
                });
                if (callback) callback();
            })
            .catch(() => {
                sectionSelect.innerHTML = '<option value="">د سېکشنونو راوړلو کې تېروتنه</option>';
            });
    }

    classSelect.addEventListener('change', function() {
        fetchSections(this.value);
    });

    if (classSelect.value) {
        fetchSections(classSelect.value, preSelectedSectionId);
    }
}

const oldSecId = "<?php echo $old_section_id_val !== '' ? (int)$old_section_id_val : ''; ?>";
loadSections('old_class_id', 'old_section_id', oldSecId);
loadSections('new_class_id', 'new_section_id');

// د "start_promotion" ډبل-کلیک مخه نیول (د تکراري ترفیع مخنیوي لپاره)
document.getElementById('promoteForm').addEventListener('submit', function(e) {
    const clickedButton = e.submitter;
    if (clickedButton && clickedButton.name === 'start_promotion') {
        setTimeout(() => { clickedButton.disabled = true; }, 10);
    }
});
</script>
</body>
</html>