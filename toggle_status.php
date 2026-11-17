
<?php
session_start();
require_once 'database.php';

// یوازې اډمین ته اجازه
if (!isset($_SESSION['role_id']) || $_SESSION['role_id'] != 1) {
    header('Location: final_login.php');
    exit();
}

if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $userId = $_GET['id'];
    
    // اوسنی is_active ارزښت ترلاسه کړئ
    $stmt = $pdo->prepare("SELECT is_active FROM users WHERE users_id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    
    if ($user) {
        // بدل کړئ: که 1 وي نو 0، که 0 وي نو 1
        $newStatus = ($user['is_active'] == 1) ? 0 : 1;
        $update = $pdo->prepare("UPDATE users SET is_active = ? WHERE users_id = ?");
        $update->execute([$newStatus, $userId]);
        
        // بیرته پخوانۍ پاڼې ته
        header('Location: ' . $_SERVER['HTTP_REFERER']);
        exit();
    } else {
        echo "کارونکی ونه موندل شو.";
    }
} else {
    echo "غلط غوښتنه.";
}
?>