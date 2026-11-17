<?php
session_start();
require_once 'database.php';
requireRole(1);

if (!isset($_GET['fee_id'])) {
    echo "<div class='alert alert-danger'>ناقص غوښتنه</div>";
    exit;
}

$fee_id = (int)$_GET['fee_id'];

// Get fee information first to display student details
$fee_stmt = $pdo->prepare("
    SELECT f.*, s.roll_no, u.full_name, c.class_name, sec.section_name
    FROM fees f
    JOIN student s ON f.student_id = s.student_id
    JOIN users u ON s.user_id = u.users_id
    LEFT JOIN classes c ON f.class_id = c.class_id
    LEFT JOIN sections sec ON f.section_id = sec.section_id
    WHERE f.fee_id = ?
");
$fee_stmt->execute([$fee_id]);
$fee_info = $fee_stmt->fetch(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("SELECT * FROM fees_payment WHERE fee_id = ? ORDER BY payment_date DESC");
$stmt->execute([$fee_id]);
$payments = $stmt->fetchAll();

// Calculate totals
$total_paid = 0;
foreach ($payments as $p) {
    $total_paid += $p['amount_paid'];
}
$total_fee = $fee_info ? (float)$fee_info['fee_amount'] : 0;
$balance = $total_fee - $total_paid;

if (count($payments) == 0) {
    echo "<div class='alert alert-info'>هیڅ تادیه نه ده ثبت شوې.</div>";
    exit;
}
?>
<?php if ($fee_info): ?>
<div class="card mb-3">
    <div class="card-header bg-light">
        <h6 class="mb-0">
            <strong>زده کوونکی:</strong> <?= htmlspecialchars($fee_info['full_name']) ?> (رول: <?= htmlspecialchars($fee_info['roll_no']) ?>)<br>
            <strong>ټولګی:</strong> <?= htmlspecialchars($fee_info['class_name'] ?? 'نشته') ?> - 
            <strong>شعبه:</strong> <?= htmlspecialchars($fee_info['section_name'] ?? 'نشته') ?><br>
            <strong>میاشتنی فیس:</strong> <?= number_format((float)$fee_info['monthly_fee'], 2) ?> AFN
            <?php if ((float)$fee_info['monthly_discount'] > 0): ?>
                <span class="text-success">(تخفیف: <?= number_format((float)$fee_info['monthly_discount'], 2) ?> AFN)</span>
            <?php endif; ?>
        </h6>
    </div>
    <div class="card-body">
        <div class="row mb-3">
            <div class="col-md-4">
                <strong>ټول کلنی فیس:</strong> <?= number_format($total_fee, 2) ?> AFN
            </div>
            <div class="col-md-4">
                <strong>ټول تادیه شوی:</strong> <?= number_format($total_paid, 2) ?> AFN
            </div>
            <div class="col-md-4">
                <strong>پاتې بیلانس:</strong> 
                <span class="<?= $balance <= 0 ? 'text-success' : 'text-danger' ?>">
                    <?= number_format($balance, 2) ?> AFN
                </span>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="table-responsive">
    <table class="table table-bordered table-striped">
        <thead class="table-dark">
            <tr>
                <th>#</th>
                <th>میاشت</th>
                <th>نیټه</th>
                <th>مقدار (AFN)</th>
            </tr>
        </thead>
        <tbody>
            <?php $i = 1; foreach($payments as $p): ?>
                <?php
                // Extract month name from remarks - FIXED: Removes hyphens/dashes
                $month_display = 'نامعلومه';
                if (!empty($p['remarks'])) {
                    // Try to find the month name after "میاشت:"
                    if (preg_match('/میاشت:\s*([^-]+)/u', $p['remarks'], $matches)) {
                        $month_display = trim($matches[1]);
                    } 
                    // Alternative method if the first pattern fails
                    elseif (strpos($p['remarks'], 'میاشت:') !== false) {
                        $parts = explode('میاشت:', $p['remarks']);
                        if (isset($parts[1])) {
                            $month_part = trim($parts[1]);
                            // Remove anything after a dash or space-dash
                            $month_part = preg_replace('/[\s-]+.*$/', '', $month_part);
                            if (!empty($month_part)) {
                                $month_display = $month_part;
                            }
                        }
                    }
                }
                ?>
                <tr>
                    <td><?= $i++ ?></td>
                    <td><strong><?= htmlspecialchars($month_display) ?></strong></td>
                    <td><?= htmlspecialchars($p['payment_date']) ?></td>
                    <td class="text-success"><?= number_format($p['amount_paid'], 2) ?> AFN</td>                   
                </tr>
            <?php endforeach; ?>
        </tbody>
      
    </table>
</div>