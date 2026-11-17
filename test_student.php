
<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once 'database.php';
requireRole(1);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // ========== د POST ډاټا ترلاسه کول ==========
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $full_name = isset($_POST['full_name']) ? trim($_POST['full_name']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $roll_no = isset($_POST['roll_no']) ? trim($_POST['roll_no']) : '';
    $class_name = isset($_POST['class']) ? trim($_POST['class']) : '';
    $section = isset($_POST['section']) ? trim($_POST['section']) : '';
    $full_class = $class_name . ' ' . $section;
    
    $father_name = isset($_POST['father_name']) ? trim($_POST['father_name']) : '';
    $grand_father_name = isset($_POST['grand_father_name']) ? trim($_POST['grand_father_name']) : '';
    $phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';
    $parent_phone = isset($_POST['parent_phone']) ? trim($_POST['parent_phone']) : '';
    $gender = isset($_POST['gender']) ? $_POST['gender'] : 'Male';
    $date_of_birth = isset($_POST['date_of_birth']) ? $_POST['date_of_birth'] : null;
    $tazkra_no = isset($_POST['tazkra_no']) ? trim($_POST['tazkra_no']) : '';
    $habitat = isset($_POST['habitat']) ? trim($_POST['habitat']) : '';
    $native_language = isset($_POST['native_language']) ? trim($_POST['native_language']) : '';
    $address = isset($_POST['address']) ? trim($_POST['address']) : '';
    $admission_date = date('Y-m-d');
    
    // ========== د فورم ډاټا چک کول ==========
    $errors = [];
    if(empty($username)) $errors[] = "کارن نوم ضروري دی";
    if(empty($full_name)) $errors[] = "بشپړ نوم ضروري دی";
    if(empty($password)) $errors[] = "پاسورډ ضروري دی";
    if(empty($roll_no)) $errors[] = "رول نمبر ضروري دی";
    if(empty($class_name)) $errors[] = "ټولګی ضروري دی";
    if(empty($section)) $errors[] = "شعبه ضروري ده";
    
    if(count($errors) > 0) {
        $_SESSION['error'] = implode(", ", $errors);
        header('Location: students.php');
        exit();
    }
    
    try {
        $pdo->beginTransaction();
        
        // وګورئ چې کارن نوم له مخکې شتون لري؟
        $check = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
        $check->execute([$username]);
        if($check->fetchColumn() > 0) {
            throw new Exception("دې کارن نوم سره کارونکی دمخه شتون لري");
        }
        
        // 1. users جدول ته داخلول
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (username, full_name, password, role_id, is_active) VALUES (?, ?, ?, 3, 'yes')");
        $stmt->execute([$username, $full_name, $hashed]);
        $user_id = $pdo->lastInsertId();
        
        if(!$user_id) {
            throw new Exception("user_id ترلاسه نشو");
        }
        
        // ============================================================
        // 2. student جدول ته داخلول - د کالمونو په دقیق ترتیب سره
        // جدول: student_id | user_id | class | section | parent_phone | father_name | grand_father_name | phone | habitat | native_language | gender | date_of_birth | tazkra_no | photo | address | admission_date | roll_no
        // ============================================================
        
        $stmt2 = $pdo->prepare("INSERT INTO student (
            user_id, 
            class, 
            section, 
            parent_phone, 
            father_name, 
            grand_father_name, 
            phone, 
            habitat, 
            native_language, 
            gender, 
            date_of_birth, 
            tazkra_no, 
            photo, 
            address, 
            admission_date, 
            roll_no
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $stmt2->execute([
            $user_id,           // user_id
            $full_class,        // class
            $section,           // section
            $parent_phone,      // parent_phone
            $father_name,       // father_name
            $grand_father_name, // grand_father_name
            $phone,             // phone
            $habitat,           // habitat
            $native_language,   // native_language
            $gender,            // gender
            $date_of_birth,     // date_of_birth
            $tazkra_no,         // tazkra_no
            '',                 // photo (خالي)
            $address,           // address
            $admission_date,    // admission_date
            $roll_no            // roll_no
        ]);
        
        $student_id = $pdo->lastInsertId();
        
        if(!$student_id) {
            throw new Exception("student_id ترلاسه نشو");
        }
        
        $pdo->commit();
        $_SESSION['success'] = "زده کوونکی په بریالیتوب سره اضافه شو! (رول نمبر: $roll_no)";
        
    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "د ډیټابیس تېروتنه: " . $e->getMessage();
        error_log("Add student PDO Error: " . $e->getMessage());
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = $e->getMessage();
        error_log("Add student Error: " . $e->getMessage());
    }
    
    header('Location: students.php');
    exit();
} else {
    header('Location: students.php');
    exit();
}
?>