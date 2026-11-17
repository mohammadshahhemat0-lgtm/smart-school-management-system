<?php
session_start();
require_once 'database.php';

// ========== امنیتي چک ==========
if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit('اجازه نلرئ');
}
if (!isset($_GET['student_id'])) {
    http_response_code(400);
    exit('ناسم غوښتنه');
}

$student_id = (int)$_GET['student_id'];
if ($student_id <= 0) {
    exit('ناسم ID');
}

$user_role = $_SESSION['role_id'] ?? $_SESSION['role'] ?? null;
$is_admin  = ($user_role == 1);

// ========== د نګران امنیتي چک ==========
// نګران یوازې د خپلې شعبې زده‌کوونکي تاریخچه لیدلی شي
if (!$is_admin) {
    $g = $pdo->prepare("SELECT class_id, section_id FROM guardians WHERE user_id = ? AND is_active = 1");
    $g->execute([$_SESSION['user_id']]);
    $guardian = $g->fetch();

    if (!$guardian) {
        http_response_code(403);
        exit('<div class="alert alert-danger">اجازه نلرئ</div>');
    }

    // وګورئ چې دا زده‌کوونکی د نګران شعبې سره تړاو لري؟
    $chk = $pdo->prepare("
        SELECT student_id FROM student
        WHERE student_id = ?
          AND class_id   = ?
          AND section_id = ?
    ");
    $chk->execute([$student_id, $guardian['class_id'], $guardian['section_id']]);

    if (!$chk->fetch()) {
        http_response_code(403);
        exit('<div class="alert alert-danger">تاسو د دې زده‌کوونکي تاریخچه لیدلو اجازه نلرئ.</div>');
    }
}

// ========== د زده‌کوونکي نوم ==========
$nameStmt = $pdo->prepare("
    SELECT u.full_name, s.roll_no, c.class_name, sec.section_name
    FROM student s
    JOIN users u ON s.user_id = u.users_id
    JOIN classes c ON s.class_id = c.class_id
    LEFT JOIN sections sec ON s.section_id = sec.section_id
    WHERE s.student_id = ?
");
$nameStmt->execute([$student_id]);
$info = $nameStmt->fetch();

if (!$info) {
    exit('<div class="alert alert-warning">زده‌کوونکی ونه موندل شو.</div>');
}

// ========== د حاضري تاریخچه ==========
$stmt = $pdo->prepare("
    SELECT attendance_date, status
    FROM attendance_student
    WHERE student_id = ?
    ORDER BY attendance_date DESC
");
$stmt->execute([$student_id]);
$history = $stmt->fetchAll();

// ========== احصایې ==========
$counts = ['Present' => 0, 'Absent' => 0, 'Late' => 0, 'Leave' => 0];
foreach ($history as $h) {
    if (isset($counts[$h['status']])) $counts[$h['status']]++;
}
$total = count($history);
$pct   = ($total > 0) ? round(($counts['Present'] / $total) * 100, 1) : 0;

// د رنګ او متن د تضاد سمون
if ($pct >= 75) {
    $barColor = 'bg-success';
    $barText  = 'text-white';
} elseif ($pct >= 50) {
    $barColor = 'bg-warning';
    $barText  = 'text-dark';
} else {
    $barColor = 'bg-danger';
    $barText  = 'text-white';
}

$show_label_outside = ($pct < 8);
?>

<!-- د زده‌کوونکي معلومات -->
<div class="mb-3 p-3 bg-light rounded">
    <strong><i class="fas fa-user-graduate"></i> <?= htmlspecialchars($info['full_name']) ?></strong>
    <span class="badge bg-secondary ms-2"><?= htmlspecialchars($info['roll_no']) ?></span>
    <span class="badge bg-primary ms-1"><?= htmlspecialchars($info['class_name']) ?></span>
    <?php if ($info['section_name']): ?>
    <span class="badge bg-info ms-1"><?= htmlspecialchars($info['section_name']) ?></span>
    <?php endif; ?>
</div>

<!-- احصایې -->
<div class="row text-center mb-3 g-2">
    <div class="col-3">
        <div class="p-2 bg-success text-white rounded">
            <div class="fw-bold fs-5"><?= $counts['Present'] ?></div>
            <small>حاضر</small>
        </div>
    </div>
    <div class="col-3">
        <div class="p-2 bg-danger text-white rounded">
            <div class="fw-bold fs-5"><?= $counts['Absent'] ?></div>
            <small>غائب</small>
        </div>
    </div>
    <div class="col-3">
        <div class="p-2 bg-warning text-dark rounded">
            <div class="fw-bold fs-5"><?= $counts['Late'] ?></div>
            <small>ناوخته</small>
        </div>
    </div>
    <div class="col-3">
        <div class="p-2 bg-info text-dark rounded">
            <div class="fw-bold fs-5"><?= $counts['Leave'] ?></div>
            <small>رخصت</small>
        </div>
    </div>
</div>

<!-- فیصدي -->
<div class="mb-3">
    <div class="d-flex justify-content-between mb-1">
        <small>د حاضرۍ فیصدي</small>
        <small><strong><?= $pct ?>%<?php if ($show_label_outside): ?> <span class="text-muted">(۰٪ یا ډیر لږ)</span><?php endif; ?></strong></small>
    </div>
    <div class="progress" style="height:22px; background-color:#e9ecef;">
        <div class="progress-bar <?= $barColor ?> <?= $barText ?>"
             role="progressbar"
             style="width:<?= max($pct, 2) ?>%; transition: width .4s ease;"
             aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100">
            <?php if (!$show_label_outside): ?>
                <?= $pct ?>%
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (empty($history)): ?>
    <div class="alert alert-secondary text-center">
        <i class="fas fa-inbox"></i> د دې زده‌کوونکي لپاره هیڅ ریکارډ نشته.
    </div>
<?php else: ?>
<!-- تاریخچه جدول (د ورځې کالم لرې شوی) -->
<div class="table-responsive" style="max-height:350px; overflow-y:auto;">
    <table class="table table-sm table-bordered align-middle mb-2">
        <thead class="table-dark sticky-top">
            <tr>
                <th>#</th>
                <th>نیټه (شمسي)</th>
                <th>حالت</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $badges = [
                'Present' => ['bg-success',           '✅ حاضر'],
                'Absent'  => ['bg-danger',            '❌ غائب'],
                'Late'    => ['bg-warning text-dark', '⏰ ناوخته'],
                'Leave'   => ['bg-info text-dark',    '📋 رخصت'],
            ];
            $i = 1;
            foreach ($history as $h):
                $b = $badges[$h['status']] ?? ['bg-secondary', $h['status']];
                $rowCls = ($h['status'] == 'Absent') ? 'table-danger' : '';
            ?>
            <tr class="<?= $rowCls ?>">
                <td class="text-muted"><?= $i++ ?></td>
                <td><?= htmlspecialchars($h['attendance_date']) ?></td>
                <td><span class="badge <?= $b[0] ?>"><?= $b[1] ?></span></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<small class="text-muted">ټول ریکارډونه: <?= $total ?></small>
<?php endif; ?>