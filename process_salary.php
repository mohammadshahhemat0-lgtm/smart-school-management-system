<?php
include_once("database.php");

if (isset($_POST['save_salary'])) {
    $staff_id    = $_POST['staff_id'];
    $s_year      = $_POST['s_year'];
    $s_month     = $_POST['s_month'];
    $new_payment = (float)$_POST['amount_paid']; 
    $old_paid    = (float)$_POST['old_paid'];    
    $balance     = (float)$_POST['balance'];
    $bonus       = (float)$_POST['bouns'];
    $net_salary  = (float)$_POST['net_salary'];

    $check = $pdo->prepare("SELECT salary_id, balance FROM salary_assign WHERE staff_id = ? AND salary_year = ? AND salary_month = ?");
    $check->execute([$staff_id, $s_year, $s_month]);
    $existing = $check->fetch();

    if ($existing) {
        $current_db_balance = (float)$existing['balance'];
        
        // که بیلانس منفي وي (کارمند پوروړی وي)، تادیه مه زیاتوه
        if ($current_db_balance < 0) {
            $final_paid = $old_paid; 
        } else {
            $final_paid = $old_paid + $new_payment;
        }

        // اپډیټ: net_salary هم اپډیټ کړئ که چیرې غیرحاضري بدله شوې وي
        $sql = "UPDATE salary_assign SET net_salary = ?, amount_paid = ?, balance = ?, bouns = ? WHERE staff_id = ? AND salary_year = ? AND salary_month = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$net_salary, $final_paid, $balance, $bonus, $staff_id, $s_year, $s_month]);
    } else {
        // نوی ثبت
        $sql = "INSERT INTO salary_assign (staff_id, salary_year, salary_month, net_salary, amount_paid, balance, bouns) VALUES (?,?,?,?,?,?,?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$staff_id, $s_year, $s_month, $net_salary, $new_payment, $balance, $bonus]);
    }

    header("Location: salary_management.php?year=$s_year&month=$s_month&success=1");
    exit();
}
?>