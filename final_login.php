<?php

error_reporting(E_ALL);

ini_set('display_errors', 1);

// Session cookie settings must be before session_start()

session_set_cookie_params([

    'lifetime' => 0,

    'path' => '/',

    'secure' => false,

    'httponly' => true,

    'samesite' => 'Lax'

]);

session_start();

require_once 'database.php';

$error = '';

/*

|--------------------------------------------------------------------------

| Restore role information for existing sessions

|--------------------------------------------------------------------------

|

| If user_id exists in session but role_id is missing, get role information

| again from the database. This fixes old sessions created before role_id

| was stored in the session.

|

*/

if (isset($_SESSION['user_id'])) {

    try {

        // If role_id is missing, retrieve it from database

        if (!isset($_SESSION['role_id'])) {

            $stmt = $pdo->prepare("

                SELECT 

                    u.users_id,

                    u.username,

                    u.role_id,

                    u.staff_id,

                    u.student_id,

                    r.role_name

                FROM users u

                JOIN roles r ON u.role_id = r.role_id

                WHERE u.users_id = ?

                LIMIT 1

            ");

            $stmt->execute([$_SESSION['user_id']]);

            $sessionUser = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($sessionUser) {

                $_SESSION['user_id'] = $sessionUser['users_id'];

                $_SESSION['users_id'] = $sessionUser['users_id'];

                $_SESSION['username'] = $sessionUser['username'];

                $_SESSION['role_id'] = $sessionUser['role_id'];

                $_SESSION['role_name'] = $sessionUser['role_name'];

                $_SESSION['staff_id'] = $sessionUser['staff_id'] ?? null;

                $_SESSION['student_id'] = $sessionUser['student_id'] ?? null;

            } else {

                // User no longer exists in database

                $_SESSION = [];

                if (ini_get("session.use_cookies")) {

                    $params = session_get_cookie_params();

                    setcookie(

                        session_name(),

                        '',

                        time() - 42000,

                        $params["path"],

                        $params["domain"] ?? '',

                        $params["secure"],

                        $params["httponly"]

                    );

                }

                session_destroy();

                header('Location: final_login.php');

                exit();

            }

        }

        /*

        |--------------------------------------------------------------------------

        | Redirect logged-in user according to role

        |--------------------------------------------------------------------------

        */

        if (isset($_SESSION['role_id'])) {

            $roleId = (int) $_SESSION['role_id'];

            if ($roleId === 1) {

                header('Location: admin_dashboard.php');

                exit();

            }

            if ($roleId === 2) {

                header('Location: teacher_dashboard.php');

                exit();

            }

            if ($roleId === 3) {

                header('Location: student_dashboard.php');

                exit();

            }

        }

    } catch (PDOException $e) {

        error_log("Session role restore error: " . $e->getMessage());

        // If session is invalid, clear it

        $_SESSION = [];

        if (ini_get("session.use_cookies")) {

            $params = session_get_cookie_params();

            setcookie(

                session_name(),

                '',

                time() - 42000,

                $params["path"],

                $params["domain"] ?? '',

                $params["secure"],

                $params["httponly"]

            );

        }

        session_destroy();

        header('Location: final_login.php');

        exit();

    }

}

/*

|--------------------------------------------------------------------------

| CSRF Token

|--------------------------------------------------------------------------

*/

if (empty($_SESSION['csrf_token'])) {

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

}

/*

|--------------------------------------------------------------------------

| Add required columns if they do not exist

|--------------------------------------------------------------------------

*/

try {

    $cols = [

        'status' => "ENUM('active','inactive') DEFAULT 'active'",

        'failed_attempts' => "INT DEFAULT 0",

        'lock_until' => "DATETIME DEFAULT NULL"

    ];

    foreach ($cols as $col => $def) {

        $chk = $pdo->query("SHOW COLUMNS FROM users LIKE '$col'");

        if ($chk->rowCount() == 0) {

            $pdo->exec("ALTER TABLE users ADD COLUMN $col $def");

            if ($col === 'status') {

                $pdo->exec("UPDATE users SET status = 'active' WHERE status IS NULL");

            }

        }

    }

} catch (PDOException $e) {

    error_log("DB Schema update error: " . $e->getMessage());

}

/*

|--------------------------------------------------------------------------

| IP Rate Limiting

|--------------------------------------------------------------------------

*/

$clientIP = $_SERVER['HTTP_X_FORWARDED_FOR']

    ?? $_SERVER['REMOTE_ADDR']

    ?? 'unknown';

$ipKey = 'ip_attempts_' . md5($clientIP);

$ipBlocked = false;

if (!isset($_SESSION[$ipKey])) {

    $_SESSION[$ipKey] = [

        'count' => 0,

        'until' => 0

    ];

}

if ($_SESSION[$ipKey]['until'] > time()) {

    $ipBlocked = true;

    $ipRemaining = ceil(

        ($_SESSION[$ipKey]['until'] - time()) / 60

    );

}

/*

|--------------------------------------------------------------------------

| POST Login Processing

|--------------------------------------------------------------------------

*/

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    /*

    |--------------------------------------------------------------------------

    | CSRF Check

    |--------------------------------------------------------------------------

    */

    if (

        empty($_POST['csrf_token']) ||

        empty($_SESSION['csrf_token']) ||

        !hash_equals(

            $_SESSION['csrf_token'],

            $_POST['csrf_token']

        )

    ) {

        $error = "د امنیت ستونزه! مهرباني وکړئ بیا هڅه وکړئ.";

    }

    /*

    |--------------------------------------------------------------------------

    | Honeypot Check

    |--------------------------------------------------------------------------

    */

    elseif (!empty($_POST['website'])) {

        $error = '';

        sleep(2);

    }

    /*

    |--------------------------------------------------------------------------

    | IP Block Check

    |--------------------------------------------------------------------------

    */

    elseif ($ipBlocked) {

        $error = "ستاسو IP د $ipRemaining دقیقو لپاره بلاک شوی. مهرباني وکړئ وروسته هڅه وکړئ.";

    }

    else {

        $username = trim($_POST['username'] ?? '');

        $password = $_POST['password'] ?? '';

        $roleId = isset($_POST['role_id']) ? (int) $_POST['role_id'] : 0;

        /*

        |--------------------------------------------------------------------------

        | Validate Input

        |--------------------------------------------------------------------------

        */

        if (empty($username) || empty($password)) {

            $error = "مهرباني وکړئ کارن نوم او پاسورډ دواړه داخل کړئ!";

        }

        elseif (strlen($username) > 100 || strlen($password) > 255) {

            $error = "د داخل شوي معلوماتو اندازه ډیره لویه ده!";

        }

        elseif (!in_array($roleId, [1, 2, 3], true)) {

            $error = "مهرباني وکړئ د حساب سم رول انتخاب کړئ.";

        }

        else {

            /*

            |--------------------------------------------------------------------------

            | Find User

            |--------------------------------------------------------------------------

            */

            $stmt = $pdo->prepare("

                SELECT 

                    u.*,

                    r.role_name

                FROM users u

                JOIN roles r ON u.role_id = r.role_id

                WHERE u.username = ?
                  AND u.role_id = ?
                LIMIT 1

            ");

            $stmt->execute([$username, $roleId]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            /*

            |--------------------------------------------------------------------------

            | User Not Found

            |--------------------------------------------------------------------------

            */

            if (!$user) {

                // Timing attack protection

                password_verify(

                    $password,

                    '$2y$12$invalid_hash_to_prevent_timing_attack'

                );

                $_SESSION[$ipKey]['count']++;

                $error = "کارن نوم یا پاسورډ غلط دی!";

            }

            else {

                /*

                |--------------------------------------------------------------------------

                | Account Status

                |--------------------------------------------------------------------------

                */

                $statusVal = strtolower(

                    (string)($user['status'] ?? 'active')

                );

                if ($statusVal !== 'active') {

                    $error = "ستاسو حساب غیر فعال دی. مهرباني وکړئ له مدیر سره اړیکه ونیسئ.";

                }

                /*

                |--------------------------------------------------------------------------

                | Account Lock

                |--------------------------------------------------------------------------

                */

                elseif (

                    !empty($user['lock_until']) &&

                    strtotime($user['lock_until']) > time()

                ) {

                    $remaining = ceil(

                        (strtotime($user['lock_until']) - time()) / 60

                    );

                    $error = "حساب د $remaining دقیقو لپاره بلاک شوی. مهرباني وکړئ وروسته هڅه وکړئ.";

                }

                else {

                    /*

                    |--------------------------------------------------------------------------

                    | Reset Expired Lock

                    |--------------------------------------------------------------------------

                    */

                    if (

                        !empty($user['lock_until']) &&

                        strtotime($user['lock_until']) <= time()

                    ) {

                        $pdo->prepare("

                            UPDATE users

                            SET failed_attempts = 0,

                                lock_until = NULL

                            WHERE users_id = ?

                        ")->execute([

                            $user['users_id']

                        ]);

                        $user['failed_attempts'] = 0;

                    }

                    /*

                    |--------------------------------------------------------------------------

                    | Verify Password

                    |--------------------------------------------------------------------------

                    */

                    if (

                        password_verify(

                            $password,

                            $user['password']

                        )

                    ) {

                        /*

                        |--------------------------------------------------------------------------

                        | Successful Login

                        |--------------------------------------------------------------------------

                        */

                        try {

                            $pdo->prepare("

                                UPDATE users

                                SET failed_attempts = 0,

                                    lock_until = NULL,

                                    last_login = NOW()

                                WHERE users_id = ?

                            ")->execute([

                                $user['users_id']

                            ]);

                        } catch (PDOException $e) {

                            // If last_login column does not exist

                            $pdo->prepare("

                                UPDATE users

                                SET failed_attempts = 0,

                                    lock_until = NULL

                                WHERE users_id = ?

                            ")->execute([

                                $user['users_id']

                            ]);

                        }

                        /*

                        |--------------------------------------------------------------------------

                        | Regenerate Session ID

                        |--------------------------------------------------------------------------

                        */

                        session_regenerate_id(true);

                        unset($_SESSION[$ipKey]);

                        /*

                        |--------------------------------------------------------------------------

                        | Store User Information

                        |--------------------------------------------------------------------------

                        */

                        $_SESSION['user_id'] = $user['users_id'];

                        $_SESSION['users_id'] = $user['users_id'];

                        $_SESSION['username'] = $user['username'];

                        // IMPORTANT: role_id is stored here

                        $_SESSION['role_id'] = (int)$user['role_id'];

                        $_SESSION['role_name'] = $user['role_name'];

                        $_SESSION['staff_id'] =

                            $user['staff_id'] ?? null;

                        $_SESSION['student_id'] =

                            $user['student_id'] ?? null;

                        $_SESSION['login_time'] = time();

                        $_SESSION['user_ip'] = $clientIP;

                        /*

                        |--------------------------------------------------------------------------

                        | Generate New CSRF Token

                        |--------------------------------------------------------------------------

                        */

                        $_SESSION['csrf_token'] =

                            bin2hex(random_bytes(32));

                        /*

                        |--------------------------------------------------------------------------

                        | Redirect According To Role

                        |--------------------------------------------------------------------------

                        */

                        $roleName = strtolower(

                            trim((string)$user['role_name'])

                        );

                        if ($roleName === 'admin') {

                            header('Location: admin_dashboard.php');

                            exit();

                        }

                        elseif ($roleName === 'teacher') {

                            header('Location: teacher_dashboard.php');

                            exit();

                        }

                        elseif ($roleName === 'student') {

                            header('Location: student_dashboard.php');

                            exit();

                        }

                        else {

                            $error = "ستاسو د حساب رول ناسم دی. مهرباني وکړئ له مدیر سره اړیکه ونیسئ.";

                        }

                    }

                    /*

                    |--------------------------------------------------------------------------

                    | Failed Password

                    |--------------------------------------------------------------------------

                    */

                    else {

                        $newAttempts =

                            (int)($user['failed_attempts'] ?? 0) + 1;

                        $_SESSION[$ipKey]['count']++;

                        $lockUntil = null;

                        /*

                        |--------------------------------------------------------------------------

                        | Lock Account After 5 Failed Attempts

                        |--------------------------------------------------------------------------

                        */

                        if ($newAttempts >= 5) {

                            $lockUntil =

                                date(

                                    'Y-m-d H:i:s',

                                    strtotime('+15 minutes')

                                );

                        }

                        /*

                        |--------------------------------------------------------------------------

                        | Block IP After 10 Attempts

                        |--------------------------------------------------------------------------

                        */

                        if ($_SESSION[$ipKey]['count'] >= 10) {

                            $_SESSION[$ipKey]['until'] =

                                strtotime('+30 minutes');

                        }

                        /*

                        |--------------------------------------------------------------------------

                        | Save Failed Attempts

                        |--------------------------------------------------------------------------

                        */

                        $pdo->prepare("

                            UPDATE users

                            SET failed_attempts = ?,

                                lock_until = ?

                            WHERE users_id = ?

                        ")->execute([

                            $newAttempts,

                            $lockUntil,

                            $user['users_id']

                        ]);

                        if ($newAttempts >= 5) {

                            $error =

                                "تاسو ۵ ځله غلط پاسورډ داخل کړی. حساب د ۱۵ دقیقو لپاره بلاک شو.";

                        } else {

                            $left = 5 - $newAttempts;

                            $error =

                                "پاسورډ غلط دی! پاتې هڅې: $left";

                        }

                    }

                }

            }

        }

    }

    /*

    |--------------------------------------------------------------------------

    | Regenerate CSRF Token After POST

    |--------------------------------------------------------------------------

    */

    $_SESSION['csrf_token'] =

        bin2hex(random_bytes(32));

}

/*

|--------------------------------------------------------------------------

| Security Headers

|--------------------------------------------------------------------------

*/

header("X-Frame-Options: DENY");

header("X-Content-Type-Options: nosniff");

header("X-XSS-Protection: 1; mode=block");

header("Referrer-Policy: no-referrer");

header(

    "Content-Security-Policy: default-src 'self'; " .

    "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; " .

    "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://fonts.googleapis.com; " .

    "font-src 'self' https://cdnjs.cloudflare.com https://fonts.gstatic.com;"

);

?>

<!DOCTYPE html>

<html lang="ps" dir="rtl">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>ننوتل | د نورالقلم خصوصی عالی لیسه</title>

    <link

        href="https://fonts.googleapis.com/css2?family=Noto+Naskh+Arabic:wght@400;500;600;700&display=swap"

        rel="stylesheet"

    >

    <link

        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"

        rel="stylesheet"

    >

    <link

        rel="stylesheet"

        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"

    >

    <style>

        *, *::before, *::after {

            box-sizing: border-box;

            margin: 0;

            padding: 0;

        }

        body {

            min-height: 100vh;

            display: flex;

            align-items: center;

            justify-content: center;

            font-family:

                'Noto Naskh Arabic',

                'Segoe UI',

                Tahoma,

                sans-serif;

            padding: 20px;

            position: relative;

            overflow: hidden;

            background-image:

                url('https://images.unsplash.com/photo-1580582932707-520aed937b7b?w=1920&q=80&auto=format&fit=crop');

            background-size: cover;

            background-position: center center;

            background-repeat: no-repeat;

        }

        body::before {

            content: '';

            position: fixed;

            inset: 0;

            background:

                linear-gradient(

                    135deg,

                    rgba(10, 30, 70, 0.72) 0%,

                    rgba(5, 20, 50, 0.60) 50%,

                    rgba(10, 40, 80, 0.68) 100%

                );

            z-index: 0;

        }

        .login-wrap {

            position: relative;

            z-index: 10;

            width: 100%;

            max-width: 450px;

            animation:

                cardIn

                0.65s

                cubic-bezier(0.22, 1, 0.36, 1)

                both;

        }

        @keyframes cardIn {

            from {

                opacity: 0;

                transform: translateY(32px) scale(0.96);

            }

            to {

                opacity: 1;

                transform: translateY(0) scale(1);

            }

        }

        .login-card {

            background: #ffffff;

            border-radius: 24px;

            padding: 42px 40px 36px;

            box-shadow:

                0 24px 64px rgba(0, 0, 0, 0.35),

                0 8px 24px rgba(0, 0, 0, 0.18),

                0 0 0 1px rgba(255, 255, 255, 0.9);

        }

        .school-header {

            text-align: center;

            margin-bottom: 30px;

            padding-bottom: 24px;

            border-bottom: 2px solid #f0f4ff;

            position: relative;

        }

        .logo-ring {

            width: 80px;

            height: 80px;

            margin: 0 auto 16px;

            border-radius: 50%;

            background:

                linear-gradient(

                    145deg,

                    #1e40af,

                    #3b82f6

                );

            display: flex;

            align-items: center;

            justify-content: center;

            box-shadow:

                0 8px 24px rgba(59, 130, 246, 0.4),

                0 0 0 6px rgba(59, 130, 246, 0.1);

        }

        .logo-ring i {

            font-size: 32px;

            color: #ffffff;

        }

        .school-title {

            font-size: 19px;

            font-weight: 700;

            color: #1e293b;

            line-height: 1.45;

            margin-bottom: 4px;

        }

        .school-subtitle {

            font-size: 13px;

            color: #64748b;

            font-weight: 500;

        }

        .login-title {

            font-size: 15px;

            font-weight: 700;

            color: #1e40af;

            margin-bottom: 20px;

            display: flex;

            align-items: center;

            gap: 8px;

        }

        .login-title::after {

            content: '';

            flex: 1;

            height: 1.5px;

            background:

                linear-gradient(

                    to left,

                    transparent,

                    #dbeafe

                );

        }

        .error-box {

            background: #fff5f5;

            border: 1px solid #fecaca;

            border-right: 4px solid #ef4444;

            border-radius: 12px;

            padding: 12px 15px;

            margin-bottom: 20px;

            display: flex;

            align-items: center;

            gap: 10px;

            color: #b91c1c;

            font-size: 13.5px;

            font-weight: 500;

            animation:

                shakeX

                0.4s

                ease;

        }

        .error-box i {

            font-size: 16px;

            color: #ef4444;

            flex-shrink: 0;

        }

        @keyframes shakeX {

            0%, 100% {

                transform: translateX(0);

            }

            20% {

                transform: translateX(-5px);

            }

            40% {

                transform: translateX(5px);

            }

            60% {

                transform: translateX(-3px);

            }

            80% {

                transform: translateX(3px);

            }

        }

        .field-group {

            margin-bottom: 18px;

        }

        .field-label {

            display: flex;

            align-items: center;

            gap: 7px;

            font-size: 13px;

            font-weight: 600;

            color: #374151;

            margin-bottom: 7px;

        }

        .field-label i {

            font-size: 12px;

            color: #3b82f6;

            width: 16px;

            text-align: center;

        }

        .input-wrap {

            position: relative;

        }

        .form-input {

            width: 100%;

            background: #f8fafc;

            border: 1.5px solid #e2e8f0;

            border-radius: 12px;

            padding: 12px 16px;

            color: #1e293b;

            font-size: 14.5px;

            font-family: inherit;

            transition:

                border-color 0.2s,

                box-shadow 0.2s,

                *background* 0.2s;

            outline: none;

        }

        .form-input::placeholder {

            color: #a8b5c4;

            font-size: 13.5px;

        }

        .form-input:focus {

            border-color: #3b82f6;

            background: #fff;

            box-shadow:

                0 0 0 3px rgba(59, 130, 246, 0.15);

        }

        .form-input.pw-field {

            padding-left: 44px;

        }

        .eye-btn {

            position: absolute;

            left: 14px;

            top: 50%;

            transform: translateY(-50%);

            background: none;

            border: none;

            padding: 4px;

            color: #94a3b8;

            cursor: pointer;

            font-size: 14px;

            transition: color 0.2s;

            line-height: 1;

        }

        .eye-btn:hover {

            color: #3b82f6;

        }

        .btn-login {

            width: 100%;

            background:

                linear-gradient(

                    135deg,

                    #1d4ed8 0%,

                    #3b82f6 100%

                );

            border: none;

            border-radius: 12px;

            color: #fff;

            padding: 13px 20px;

            font-size: 16px;

            font-weight: 700;

            font-family: inherit;

            cursor: pointer;

            margin-top: 6px;

            display: flex;

            align-items: center;

            justify-content: center;

            gap: 10px;

            transition:

                transform 0.2s,

                box-shadow 0.2s;

            box-shadow:

                0 4px 16px rgba(59, 130, 246, 0.45);

            letter-spacing: 0.3px;

        }

        .btn-login:hover {

            transform: translateY(-2px);

            box-shadow:

                0 8px 24px rgba(59, 130, 246, 0.55);

        }

        .btn-login:active {

            transform: translateY(0);

            box-shadow:

                0 2px 8px rgba(59, 130, 246, 0.3);

        }

        .security-row {

            display: flex;

            align-items: center;

            justify-content: center;

            gap: 6px;

            margin-top: 22px;

            padding-top: 18px;

            border-top: 1px solid #f1f5f9;

            color: #94a3b8;

            font-size: 12px;

        }

        .security-row i {

            color: #22c55e;

            font-size: 12px;

        }

        .hp-field {

            opacity: 0;

            position: absolute;

            top: -9999px;

            left: -9999px;

        }

        @media (max-width: 480px) {

            .login-card {

                padding: 30px 22px 26px;

                border-radius: 20px;

            }

            .logo-ring {

                width: 66px;

                height: 66px;

            }

            .logo-ring i {

                font-size: 26px;

            }

            .school-title {

                font-size: 16px;

            }

            .btn-login {

                font-size: 15px;

                padding: 12px;

            }

        }

    </style>

</head>

<body>

    <div class="login-wrap">

        <div class="login-card">

            <div class="school-header">

                <div class="logo-ring">

                    <i class="fas fa-school"></i>

                </div>

                <div class="school-title">

                    د نورالقلم خصوصی عالی لیسه

                </div>

                <div class="school-subtitle">

                    د مدیریت سیسټم &nbsp;·&nbsp; Management System

                </div>

            </div>

            <div class="login-title">

                <i

                    class="fas fa-right-to-bracket"

                    style="font-size:14px;"

                ></i>

                حساب ته ننوتل

            </div>

            <?php if ($error): ?>

                <div

                    class="error-box"

                    role="alert"

                    aria-live="assertive"

                >

                    <i class="fas fa-circle-exclamation"></i>

                    <span>

                        <?php

                        echo htmlspecialchars(

                            $error,

                            ENT_QUOTES,

                            'UTF-8'

                        );

                        ?>

                    </span>

                </div>

            <?php endif; ?>

            <form

                method="POST"

                action=""

                autocomplete="off"

                novalidate

            >

                <input

                    type="hidden"

                    name="csrf_token"

                    value="<?php

                    echo htmlspecialchars(

                        $_SESSION['csrf_token'],

                        ENT_QUOTES,

                        'UTF-8'

                    );

                    ?>"

                >

                <input

                    type="text"

                    name="website"

                    class="hp-field"

                    tabindex="-1"

                    autocomplete="off"

                    aria-hidden="true"

                >

                <div class="field-group">
                    <label class="field-label" for="role_id">
                        <i class="fas fa-users"></i>
                        د حساب ډول
                    </label>
                    <select
                        name="role_id"
                        id="role_id"
                        class="form-input"
                        required
                    >
                        <option value="">خپل رول انتخاب کړئ</option>
                        <option value="1" <?php echo (($_POST['role_id'] ?? '') === '1') ? 'selected' : ''; ?>>اډمین</option>
                        <option value="2" <?php echo (($_POST['role_id'] ?? '') === '2') ? 'selected' : ''; ?>>استاد</option>
                        <option value="3" <?php echo (($_POST['role_id'] ?? '') === '3') ? 'selected' : ''; ?>>زده‌کوونکی</option>
                    </select>
                </div>

                <div class="field-group">

                    <label

                        class="field-label"

                        for="username"

                    >

                        <i class="fas fa-user-graduate"></i>

                        کارن نوم

                    </label>

                    <input

                        type="text"

                        id="username"

                        name="username"

                        class="form-input"

                        placeholder="خپل کارن نوم دننه کړئ"

                        autocomplete="off"

                        spellcheck="false"

                        maxlength="100"

                        required

                        autofocus

                    >

                </div>

                <div class="field-group">

                    <label

                        class="field-label"

                        for="password"

                    >

                        <i class="fas fa-key"></i>

                        پاسورډ

                    </label>

                    <div class="input-wrap">

                        <input

                            type="password"

                            id="password"

                            name="password"

                            class="form-input pw-field"

                            placeholder="خپل پاسورډ دننه کړئ"

                            autocomplete="current-password"

                            maxlength="255"

                            required

                        >

                        <button

                            type="button"

                            class="eye-btn"

                            id="togglePw"

                            aria-label="د پاسورډ ښکاره کول"

                        >

                            <i

                                class="far fa-eye-slash"

                                id="eyeIcon"

                            ></i>

                        </button>

                    </div>

                </div>

                <button

                    type="submit"

                    class="btn-login"

                    id="loginBtn"

                >

                    <i class="fas fa-arrow-right-to-bracket"></i>

                    <span>ننوتل</span>

                </button>

            </form>

            <div class="security-row">

                <i class="fas fa-shield-halved"></i>

                <span>

                    محفوظ اتصال &nbsp;·&nbsp; Secure Connection

                </span>

            </div>

        </div>

    </div>

    <script>

        // Password show / hide

        const togglePw =

            document.getElementById('togglePw');

        const pwInput =

            document.getElementById('password');

        const eyeIcon =

            document.getElementById('eyeIcon');

        togglePw\.addEventListener('click', () => {

            const hide =

                pwInput.type === 'password';

            pwInput.type =

                hide ? 'text' : 'password';

            eyeIcon.classList.toggle(

                'fa-eye-slash',

                !hide

            );

            eyeIcon.classList.toggle(

                'fa-eye',

                hide

            );

        });

        // Prevent double submission

        document

            .querySelector('form')

            .addEventListener('submit', () => {

                const btn =

                    document.getElementById('loginBtn');

                btn.disabled = true;

                btn.innerHTML =

                    '<i class="fas fa-spinner fa-spin"></i> ' +

                    '<span>ننوتل...</span>';

            });

    </script>

</body>

</html>