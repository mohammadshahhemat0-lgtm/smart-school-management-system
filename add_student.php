
<?php
session_start();
require_once 'database.php';

requireRole(1);

/**
 * پښتو/فارسي عددونه په انګلیسي عددونو بدلوي.
 */
function normalizeDigits(string $value): string
{
    return strtr($value, [
        '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4',
        '۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
        '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'
    ]);
}

/**
 * میلادي نېټه په هجري شمسي نېټه بدلوي.
 * د هجري شمسي نېټې د اعتبار د بیا کتنې لپاره کارول کېږي.
 */
function gregorianToJalali(int $gy, int $gm, int $gd): array
{
    $gDaysInMonth = [
        0, 31,
        ((($gy % 4 === 0) && ($gy % 100 !== 0)) || ($gy % 400 === 0)) ? 29 : 28,
        31, 30, 31, 30, 31, 31, 30, 31, 30, 31
    ];

    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = 355666 + (365 * $gy)
        + intdiv($gy2 + 3, 4)
        - intdiv($gy2 + 99, 100)
        + intdiv($gy2 + 399, 400)
        + $gd;

    for ($i = 0; $i < $gm; $i++) {
        $days += $gDaysInMonth[$i];
    }

    $jy = -1595 + 33 * intdiv($days, 12053);
    $days %= 12053;
    $jy += 4 * intdiv($days, 1461);
    $days %= 1461;

    if ($days > 365) {
        $jy += intdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }

    if ($days < 186) {
        $jm = 1 + intdiv($days, 31);
        $jd = 1 + ($days % 31);
    } else {
        $jm = 7 + intdiv($days - 186, 30);
        $jd = 1 + (($days - 186) % 30);
    }

    return [$jy, $jm, $jd];
}

/**
 * هجري شمسي نېټه میلادي DATE بڼې ته اړوي.
 * پایله د ډیټابېس لپاره YYYY-MM-DD وي.
 */
function jalaliToGregorian(int $jy, int $jm, int $jd): string
{
    $jy += 1595;

    $days = -355668
        + (365 * $jy)
        + intdiv($jy, 33) * 8
        + intdiv(($jy % 33) + 3, 4)
        + $jd;

    if ($jm < 7) {
        $days += ($jm - 1) * 31;
    } else {
        $days += (($jm - 7) * 30) + 186;
    }

    $gy = 400 * intdiv($days, 146097);
    $days %= 146097;

    if ($days > 36524) {
        $gy += 100 * intdiv(--$days, 36524);
        $days %= 36524;
        if ($days >= 365) {
            $days++;
        }
    }

    $gy += 4 * intdiv($days, 1461);
    $days %= 1461;

    if ($days > 365) {
        $gy += intdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }

    $gd = $days + 1;
    $gDaysInMonth = [
        0, 31,
        ((($gy % 4 === 0) && ($gy % 100 !== 0)) || ($gy % 400 === 0)) ? 29 : 28,
        31, 30, 31, 30, 31, 31, 30, 31, 30, 31
    ];

    for ($gm = 1; $gm <= 12 && $gd > $gDaysInMonth[$gm]; $gm++) {
        $gd -= $gDaysInMonth[$gm];
    }

    return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
}

/**
 * هجري شمسي نېټه اعتبارسنجوي او د میلادي نېټې په بڼه یې بېرته ورکوي.
 */
function validateAndConvertJalaliDate(string $input): ?string
{
    $input = normalizeDigits(trim($input));

    if ($input === '') {
        return null;
    }

    if (!preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $input, $matches)) {
        throw new InvalidArgumentException(
            'د زوکړې نېټه په دې بڼه ولیکئ: ۱۴۰۰/۰۵/۱۵'
        );
    }

    $jy = (int)$matches[1];
    $jm = (int)$matches[2];
    $jd = (int)$matches[3];

    if ($jy < 1200 || $jy > 1600 || $jm < 1 || $jm > 12 || $jd < 1 || $jd > 31) {
        throw new InvalidArgumentException('د هجري شمسي زوکړې نېټه له ټاکلو حدودو بهر ده.');
    }

    // لومړنی حد: د میاشتو ورځې
    $maxDay = ($jm <= 6) ? 31 : (($jm <= 11) ? 30 : 30);
    if ($jd > $maxDay) {
        throw new InvalidArgumentException('په ټاکل شوې هجري شمسي میاشت کې دا ورځ نشته.');
    }

    $gregorian = jalaliToGregorian($jy, $jm, $jd);

    // Round-trip کتنه د ناممکنو نېټو، په ځانګړي ډول د کب ۳۰، د ردولو لپاره.
    [$gy, $gm, $gd] = array_map('intval', explode('-', $gregorian));
    [$checkYear, $checkMonth, $checkDay] = gregorianToJalali($gy, $gm, $gd);

    if ($checkYear !== $jy || $checkMonth !== $jm || $checkDay !== $jd) {
        throw new InvalidArgumentException('دا هجري شمسي نېټه معتبره نه ده. کال، میاشت او ورځ بیا وګورئ.');
    }

    return $gregorian;
}

// ========== د POST منطق (هماغسې پاتې، هیڅ تغیر نه دی راغلی) ==========
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $firstname = trim($_POST['firstname']);
    $lastname = trim($_POST['lastname']);
    $father_name = trim($_POST['father_name']);
    $grand_father_name = trim($_POST['grand_father_name'] ?? '');
    $full_name = $firstname . ' ' . $lastname;
    $password = $_POST['password'];
    $roll_no = trim($_POST['roll_no']);
    $class_id = (int)$_POST['class_id'];
    $section_id = (int)$_POST['section_id'];
    $phone = trim($_POST['phone'] ?? '');
    $parent_phone = trim($_POST['parent_phone'] ?? '');
    $gender = $_POST['gender'] ?? 'Male';
    $jalali_date_of_birth = trim($_POST['date_of_birth'] ?? '');
    $date_of_birth = null;
    $address = trim($_POST['address'] ?? '');
    $admission_date = date('Y-m-d');
    $custom_username = trim($_POST['username'] ?? '');

    // اعتبار سنجي
    $errors = [];
    if(empty($firstname)) $errors[] = "نوم ضروري دی";
    if(empty($lastname)) $errors[] = "تخلص ضروري دی";
    if(empty($father_name)) $errors[] = "د پلار نوم ضروري دی";
    if(empty($password)) $errors[] = "پاسورډ ضروري دی";
    if(empty($roll_no)) $errors[] = "رول نمبر ضروري دی";
    if($class_id == 0) $errors[] = "ټولګی ضروري دی";
    if($section_id == 0) $errors[] = "شعبه ضروري ده";
    // د هجري شمسي زوکړې نېټه اعتبارسنجول او میلادي DATE ته اړول
    try {
        $date_of_birth = validateAndConvertJalaliDate($jalali_date_of_birth);
    } catch (InvalidArgumentException $dateError) {
        $errors[] = $dateError->getMessage();
    }

    if(count($errors) > 0) {
        $_SESSION['error'] = implode(", ", $errors);
        header('Location: students.php');
        exit();
    }

    try {
        $pdo->beginTransaction();

        // کارن نوم معلومول
        if (!empty($custom_username)) {
            $username = $custom_username;
            $check = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND role_id = 3");
            $check->execute([$username]);
            if($check->fetchColumn() > 0) {
                throw new Exception("دې کارن نوم سره کارونکی دمخه شتون لري. بل نوم وکاروئ.");
            }
        } else {
            $base = strtolower(preg_replace('/[^a-z0-9]/', '_', $firstname . '_' . $lastname . '_' . $father_name));
            $username = $base;
            $counter = 1;
            $check = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND role_id = 3");
            while(true) {
                $check->execute([$username]);
                if($check->fetchColumn() == 0) break;
                $username = $base . $counter++;
            }
        }

        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (username, full_name, password, role_id, is_active) VALUES (?, ?, ?, 3, 'yes')");
        $stmt->execute([$username, $full_name, $hashed]);
        $user_id = $pdo->lastInsertId();

        $stmt2 = $pdo->prepare("INSERT INTO student (user_id, class_id, section_id, parent_phone, father_name, grand_father_name, phone, gender, date_of_birth, address, admission_date, roll_no) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt2->execute([
            $user_id, 
            $class_id, 
            $section_id, 
            $parent_phone, 
            $father_name, 
            $grand_father_name,
            $phone, 
            $gender, 
            $date_of_birth, 
            $address, 
            $admission_date, 
            $roll_no
        ]);

        $pdo->commit();
        $_SESSION['success'] = "زده کوونکی اضافه شو! کارن نوم: $username";
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = $e->getMessage();
    }
    header('Location: students.php');
    exit();
}
// ========== د POST منطق پای ==========

// ========== د GET لپاره: ښکلی او ځواب ویونکی فورم ==========
// د ټولګیو او شعبو را ایستل (یوازې د فورم د ښودلو لپاره)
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>نوی زده کوونکی | اډمین</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            font-family: 'Poppins', sans-serif;
            min-height: 100vh;
            padding: 20px;
        }
        .form-container {
            max-width: 1000px;
            margin: 0 auto;
        }
        .card {
            border-radius: 30px;
            border: none;
            overflow: hidden;
            box-shadow: 0 20px 40px rgba(0,0,0,0.2);
        }
        .card-header {
            background: linear-gradient(135deg, #1e3c72, #0f2b4f);
            color: white;
            padding: 25px 30px;
            border-bottom: none;
        }
        .card-header h2 {
            margin: 0;
            font-weight: 600;
        }
        .card-header p {
            margin: 8px 0 0;
            opacity: 0.8;
        }
        .card-body {
            padding: 30px;
            background: #fff;
        }
        .form-label {
            font-weight: 500;
            color: #1e3c72;
            margin-bottom: 5px;
        }
        .form-control, .form-select {
            border-radius: 15px;
            padding: 10px 15px;
            border: 1px solid #e0e0e0;
            transition: 0.2s;
        }
        .form-control:focus, .form-select:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102,126,234,0.25);
        }
        .btn-submit {
            background: linear-gradient(135deg, #43e97b, #38f9d7);
            border: none;
            padding: 12px 30px;
            border-radius: 40px;
            font-weight: 600;
            color: #1e3c72;
            font-size: 1.1rem;
            width: 100%;
            transition: transform 0.2s;
        }
        .btn-submit:hover {
            transform: translateY(-2px);
            background: linear-gradient(135deg, #38f9d7, #43e97b);
        }
        .btn-back {
            background: #ffc107;
            color: #1e3c72;
            border: none;
            padding: 8px 20px;
            border-radius: 40px;
            text-decoration: none;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn-back:hover {
            background: #e0a800;
            color: #1e3c72;
        }
        @media (max-width: 768px) {
            body { padding: 10px; }
            .card-body { padding: 20px; }
            .card-header { padding: 20px; }
            .btn-submit { font-size: 1rem; }
        }
        @media (max-width: 576px) {
            .card-header h2 { font-size: 1.5rem; }
        }
    </style>
</head>
<body>
<div class="form-container">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h2><i class="fas fa-user-plus"></i> نوی زده کوونکی</h2>
                <p>لاندې فورم په بشپړه توګه ډک کړئ</p>
            </div>
            <a href="students.php" class="btn-back"><i class="fas fa-arrow-left"></i> بیرته لیست ته</a>
        </div>
        <div class="card-body">
            <form method="POST" action="" id="studentForm">
                <div class="row g-4">
                    <div class="col-md-6">
                        <label class="form-label"><i class="fas fa-user"></i> نوم</label>
                        <input type="text" name="firstname" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label"><i class="fas fa-user"></i> تخلص</label>
                        <input type="text" name="lastname" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label"><i class="fas fa-male"></i> د پلار نوم</label>
                        <input type="text" name="father_name" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label"><i class="fas fa-male"></i> د نیکه نوم</label>
                        <input type="text" name="grand_father_name" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label"><i class="fas fa-user-circle"></i> کارن نوم (اختیاري)</label>
                        <input type="text" name="username" class="form-control" placeholder="خالي = اتوماتیک">
                        <small class="text-muted">که خالي پرېږدئ، اتوماتیک جوړیږي</small>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label"><i class="fas fa-lock"></i> پاسورډ</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label"><i class="fas fa-hashtag"></i> رول نمبر</label>
                        <input type="text" name="roll_no" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label"><i class="fas fa-chalkboard"></i> ټولګی</label>
                        <select name="class_id" id="class_id" class="form-select" required>
                            <option value="">-- ټولګی وټاکئ --</option>
                            <?php foreach($classes as $c): ?>
                                <option value="<?=$c['class_id']?>"><?=htmlspecialchars($c['class_name'])?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label"><i class="fas fa-layer-group"></i> شعبه</label>
                        <select name="section_id" id="section_id" class="form-select" required>
                            <option value="">-- لومړی ټولګی وټاکئ --</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label"><i class="fas fa-phone"></i> د زده کوونکي تلیفون</label>
                        <input type="text" name="phone" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label"><i class="fas fa-phone-alt"></i> د مور/پلار تلیفون</label>
                        <input type="text" name="parent_phone" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label"><i class="fas fa-venus-mars"></i> جنسیت</label>
                        <select name="gender" class="form-select">
                            <option value="Male">نارینه</option>
                            <option value="Female">ښځینه</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label"><i class="fas fa-calendar-alt"></i> د زوکړې نیټه</label>
                        <input type="text" name="date_of_birth" class="form-control" placeholder="۱۴۰۰/۰۵/۱۵" inputmode="numeric" pattern="[0-9۰-۹٠-٩]{4}[/-][0-9۰-۹٠-٩]{1,2}[/-][0-9۰-۹٠-٩]{1,2}">
                        <small class="text-muted">هجري شمسي نېټه ولیکئ، لکه ۱۴۰۰/۰۵/۱۵ یا 1400/05/15</small>
                    </div>
                    <div class="col-12">
                        <label class="form-label"><i class="fas fa-map-marker-alt"></i> پته</label>
                        <textarea name="address" class="form-control" rows="3"></textarea>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn-submit"><i class="fas fa-save"></i> ثبتول</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // د ټولګي او شعبې متحرک اړیکه
    const sectionsData = <?php echo json_encode($sections_by_class); ?>;
    const classSelect = document.getElementById('class_id');
    const sectionSelect = document.getElementById('section_id');

    function updateSections() {
        const classId = classSelect.value;
        sectionSelect.innerHTML = '<option value="">-- شعبه وټاکئ --</option>';
        if (classId && sectionsData[classId]) {
            sectionsData[classId].forEach(sec => {
                const option = document.createElement('option');
                option.value = sec.section_id;
                option.textContent = sec.section_name;
                sectionSelect.appendChild(option);
            });
        }
    }
    classSelect.addEventListener('change', updateSections);
    // که چیرې مخکې له مخه ټولګی ټاکل شوی وي (لکه د تېروتنې وروسته) نو اجرا کړه
    if (classSelect.value) updateSections();
</script>
</body>
</html>