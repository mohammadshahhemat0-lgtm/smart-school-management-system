<?php 
include_once("database.php");

// ۱. د فلټرونو قیمتونه ترلاسه کول
$target_year  = isset($_GET['year']) ? $_GET['year'] : date('Y'); 
$target_month = isset($_GET['month']) ? $_GET['month'] : date('n'); 
$search_query = isset($_GET['search']) ? $_GET['search'] : ''; 

// ۲. پښتو میاشتې
$months_names = [
    1 => "وری (حمل)", 2 => "غويی (ثور)", 3 => "غبرګولی (جوزا)", 4 => "چنګاښ (سرطان)", 
    5 => "زمری (اسد)", 6 => "وږی (سنبله)", 7 => "تله (میزان)", 8 => "لړم (عقرب)", 
    9 => "لیندۍ (قوس)", 10 => "مرغومی (جدي)", 11 => "سلوغه (دلو)", 12 => "کب (حوت)"
];
?>

<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>د معاشونو مدیریت</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f8f9fa; }
        .status-badge { padding: 6px 14px; border-radius: 50px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
        .status-settled { background-color: #d1e7dd; color: #0f5132; border: 1px solid #badbcc; }
        .status-borrow-staff { background-color: #f8d7da; color: #842029; border: 1px solid #f5c2c7; }
        .status-borrow-office { background-color: #cfe2ff; color: #084298; border: 1px solid #b6d4fe; }
        .card-header { background: #212529 !important; color: white !important; }
        .bg-net { background: #212529; color: white; }
    </style>
</head>
<body>



<div class="container mt-4">
    
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body bg-white">
            <form action="" method="GET" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label small fw-bold">د کارمند لټون:</label>
                    <input type="text" name="search" class="form-control" placeholder="نوم یا ID..." value="<?= htmlspecialchars($search_query) ?>">
                </div>
             <div class="col-md-3">
    <label class="form-label small fw-bold">کال:</label>
    <select name="year" class="form-select">
        <?php 
        $current_solar_year = 1405; 
        for($y = $current_solar_year; $y >= $current_solar_year - 5; $y--): ?>
            <option value="<?= $y ?>" <?= ($target_year == $y) ? 'selected' : '' ?>><?= $y ?></option>
        <?php endfor; ?>
    </select>
</div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold">میاشت:</label>
                    <select name="month" class="form-select">
                        <?php foreach($months_names as $num => $name): ?>
                            <option value="<?= $num ?>" <?= ($target_month == $num) ? 'selected' : '' ?>><?= $name ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100 fw-bold">لټون <i class="fas fa-search"></i></button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div  class="card-header bg-primary  d-flex justify-content-between align-items-center py-3">
            <h5 class="mb-0 fw-bold">د معاشونو وضعیت</h5>  <a href="staff.php" class="btn btn-secondary">
    <i class="fas fa-arrow-right"></i> بیرته کارکوونکو ته
</a>

            <span class="badge bg-primary fs-6"><?= $months_names[$target_month] ?> - <?= $target_year ?></span>
        </div>
        <div class="card-body p-0 text-center">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>کارمند</th>
                        <th>اصلي معاش</th>
                        <th>مالي وضعیت</th>
                        <th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $sql = "SELECT s.staff_id, s.firstname, s.lastname, ss.gross_salary, 
                                   sal.net_salary, sal.amount_paid, sal.balance, sal.bouns,
                                   (SELECT COUNT(*) FROM attendance_staff att 
                                    WHERE att.staff_id = s.staff_id AND att.status = 'Absent' 
                                    AND YEAR(att.attendance_date) = :att_year AND MONTH(att.attendance_date) = :att_month) as total_absents
                            FROM staff s
                            LEFT JOIN staff_salary ss ON s.staff_id = ss.staff_id
                            LEFT JOIN salary_assign sal ON s.staff_id = sal.staff_id AND sal.salary_year = :salary_year AND sal.salary_month = :salary_month
                            WHERE 1=1";

                    if (!empty($search_query)) {
                        $sql .= " AND (s.firstname LIKE :search_firstname OR s.lastname LIKE :search_lastname OR s.staff_id LIKE :search_staff_id)";
                    }
                    
                    $stmt = $pdo->prepare($sql);
                    $params = [
                        'att_year' => $target_year,
                        'att_month' => $target_month,
                        'salary_year' => $target_year,
                        'salary_month' => $target_month
                    ];
                    if (!empty($search_query)) {
                        $params['search_firstname'] = "%$search_query%";
                        $params['search_lastname'] = "%$search_query%";
                        $params['search_staff_id'] = "%$search_query%";
                    }
                    $stmt->execute($params);

                    while ($row = $stmt->fetch()) {
                        $gross = $row['gross_salary'] ?? 0;
                        $fullName = $row['firstname'] . " " . $row['lastname'];
                        $currentBalance = (float)($row['balance'] ?? 0);
                        $is_assigned = ($row['net_salary'] !== null);
                        $cleanName = htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8');

                        echo "<tr>";
                        echo "<td>{$row['staff_id']}</td>";
                        echo "<td class='fw-bold'>$fullName</td>";
                        echo "<td>" . number_format($gross) . "</td>";
                        echo "<td>";
                        if (!$is_assigned) {
                            echo "<span class='text-muted small'>انتظار...</span>";
                        } else {
                            if ($currentBalance > 0) echo "<span class='status-badge status-borrow-office'>دفتر پوروړی: ".number_format($currentBalance)."</span>";
                            elseif ($currentBalance < 0) echo "<span class='status-badge status-borrow-staff'>کارمند پوروړی: ".number_format(abs($currentBalance))."</span>";
                            else echo "<span class='status-badge status-settled'><i class='fas fa-check-circle'></i> تصفیه شوی</span>";
                        }
                        echo "</td><td>";

                        if ($is_assigned && $currentBalance == 0) {
                            echo "<span class='text-success fw-bold'><i class='fas fa-check-double'></i> بشپړ شو</span>";
                        } else {
                            $btnText = (!$is_assigned) ? "معاش حواله" : "تصفیه کول";
                            $btnClass = (!$is_assigned) ? "btn-primary" : "btn-warning";
                            echo "<button class='btn $btnClass btn-sm fw-bold assign-btn' 
                                    data-id='{$row['staff_id']}' data-name='$cleanName' data-gross='$gross' 
                                    data-absents='{$row['total_absents']}' data-balance='$currentBalance' 
                                    data-bonus='".($row['bouns'] ?? 0)."' data-paid='".($row['amount_paid'] ?? 0)."'>
                                    $btnText
                                  </button>";
                        }
                        echo "</td></tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="assignModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered text-end" dir="rtl">
        <div class="modal-content shadow border-0">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">تصفیه او معاش حواله</h5>
                <button type="button" class="btn-close btn-close-white ms-5" data-bs-dismiss="modal"></button>
            </div>
            <form action="process_salary.php" method="POST">
                <div class="modal-body bg-light">
                    <input type="hidden" name="staff_id" id="m_id">
                    <input type="hidden" name="s_year" value="<?= $target_year ?>">
                    <input type="hidden" name="s_month" value="<?= $target_month ?>">
                    <input type="hidden" name="old_paid" id="m_old_paid">

                    <div class="mb-3">
                        <label class="small fw-bold">کارمند:</label>
                        <input type="text" id="m_name" class="form-control fw-bold bg-white" readonly>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="small fw-bold">اصلي معاش:</label>
                            <input type="text" id="m_gross_display" class="form-control" readonly>
                        </div>
                        <div class="col-6">
                            <label class="small fw-bold text-success">بونس:</label>
                            <input type="number" name="bouns" id="m_bonus" class="form-control border-success" oninput="reCalcNetSalary()">
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="small fw-bold text-danger">غیرحاضري (ورځې):</label>
                            <input type="text" id="m_absent_input" class="form-control text-danger fw-bold" readonly>
                        </div>
                        <div class="col-6">
                            <label class="small fw-bold text-danger">د غیرحاضرۍ کسر:</label>
                            <input type="text" id="m_absent_cut" class="form-control text-danger" readonly>
                        </div>
                    </div>

                    <div class="mb-3 p-3 bg-net rounded text-center shadow-sm">
                        <label class="small fw-bold d-block text-light">خالص معاش (Net Salary):</label>
                        <input type="number" name="net_salary" id="m_net_val" class="form-control text-center fs-3 fw-bold bg-white border-0" readonly>
                    </div>

                    <div class="row g-2">
                        <div class="col-6">
                            <label class="small fw-bold text-primary">اوسنۍ تادیه:</label>
                            <input type="number" name="amount_paid" id="m_new_payment" class="form-control border-primary fw-bold fs-5" oninput="calculateFinalBalance()" value="0">
                        </div>
                        <div class="col-6">
                            <label class="small fw-bold">پاتې بیلانس:</label>
                            <input type="number" name="balance" id="m_final_balance" class="form-control fw-bold bg-white text-center fs-5" readonly>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="submit" name="save_salary" class="btn btn-success w-100 fw-bold">ذخیره کړئ</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
let globalGross = 0;
let globalOldPaid = 0;
let globalBalance = 0;

document.addEventListener('DOMContentLoaded', function() {
    const buttons = document.querySelectorAll('.assign-btn');
    buttons.forEach(btn => {
        btn.addEventListener('click', function() {
            globalGross = parseFloat(this.getAttribute('data-gross'));
            globalOldPaid = parseFloat(this.getAttribute('data-paid'));
            globalBalance = parseFloat(this.getAttribute('data-balance'));

            document.getElementById('m_id').value = this.getAttribute('data-id');
            document.getElementById('m_name').value = this.getAttribute('data-name');
            document.getElementById('m_gross_display').value = globalGross;
            document.getElementById('m_bonus').value = this.getAttribute('data-bonus');
            document.getElementById('m_absent_input').value = this.getAttribute('data-absents');
            document.getElementById('m_old_paid').value = globalOldPaid;

            reCalcNetSalary(); 
            document.getElementById('m_new_payment').value = 0;
            calculateFinalBalance();

            new bootstrap.Modal(document.getElementById('assignModal')).show();
        });
    });
});

function reCalcNetSalary() {
    let bonus = parseFloat(document.getElementById('m_bonus').value) || 0;
    let absents = parseFloat(document.getElementById('m_absent_input').value) || 0;
    
    // FIXED: Calculate penalty based on 26 working days (not 30)
    let dailyRate = globalGross / 26;
    let penalty = Math.round(dailyRate * absents);
    
    document.getElementById('m_absent_cut').value = penalty;
    let net = Math.round(globalGross - penalty + bonus);
    document.getElementById('m_net_val').value = net;
    calculateFinalBalance();
}

function calculateFinalBalance() {
    let netSalary = parseFloat(document.getElementById('m_net_val').value) || 0;
    let newPay = parseFloat(document.getElementById('m_new_payment').value) || 0;
    let currentBal;

    if(globalOldPaid == 0) {
        currentBal = netSalary;
    } else {
        currentBal = globalBalance;
    }
    
    let finalBal = (currentBal < 0) ? (currentBal + newPay) : (currentBal - newPay);
    document.getElementById('m_final_balance').value = finalBal.toFixed(0);
}
</script>
</body>
</html>