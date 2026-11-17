
<?php
session_start();
require_once 'database.php';
requireRole(1);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $student_id = (int)$_POST['student_id'];
    $full_name = trim($_POST['full_name']);
    $father_name = trim($_POST['father_name']);
    $grand_father_name = trim($_POST['grand_father_name'] ?? '');
    $roll_no = trim($_POST['roll_no']);
    $class_id = (int)$_POST['class_id'];
    $section_id = (int)$_POST['section_id'];
    $parent_phone = trim($_POST['parent_phone']);
    $is_active = $_POST['is_active'];
    $new_password = trim($_POST['new_password']);
    $date_of_birth = trim($_POST['date_of_birth'] ?? ''); // شمسي فورمټ

    // که ستاسو کالم DATE وي، نو شمسي په میلادي بدل کړئ:
    // $date_of_birth_mysql = convertJalaliToGregorian($date_of_birth);
    // او بیا په کوئري کې $date_of_birth_mysql وکاروئ.
    // که VARCHAR وي، نو هماغسې $date_of_birth وساتئ.

    try {
        $pdo->beginTransaction();

        // student جدول تازه کول (د date_of_birth سره)
        $stmt = $pdo->prepare("UPDATE student SET 
            class_id = ?, section_id = ?, roll_no = ?, 
            father_name = ?, grand_father_name = ?, parent_phone = ?,
            date_of_birth = ?
            WHERE student_id = ?");
        $stmt->execute([
            $class_id, 
            $section_id, 
            $roll_no, 
            $father_name, 
            $grand_father_name, 
            $parent_phone,
            $date_of_birth,   // دلته نیټه اضافه شوه
            $student_id
        ]);

        // د user_id موندل
        $user_stmt = $pdo->prepare("SELECT user_id FROM student WHERE student_id = ?");
        $user_stmt->execute([$student_id]);
        $user_id = $user_stmt->fetchColumn();

        if ($user_id) {
            if (!empty($new_password)) {
                $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $updateUser = $pdo->prepare("UPDATE users SET full_name = ?, password = ?, is_active = ? WHERE users_id = ?");
                $updateUser->execute([$full_name, $hashed, $is_active, $user_id]);
            } else {
                $updateUser = $pdo->prepare("UPDATE users SET full_name = ?, is_active = ? WHERE users_id = ?");
                $updateUser->execute([$full_name, $is_active, $user_id]);
            }
        }

        $pdo->commit();
        $_SESSION['success'] = "زده کوونکی په بریالیتوب سره تازه شو.";
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "تېروتنه: " . $e->getMessage();
    }
    header('Location: students.php');
    exit();
}
?>