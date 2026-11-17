
<?php
session_start();
require_once 'database.php';
requireRole(1); // یوازې اډمین ته اجازه

header('Content-Type: application/json');

$class_id = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$section_id = isset($_GET['section_id']) ? (int)$_GET['section_id'] : 0;
$teacher_id = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;

if (!$class_id) {
    echo json_encode([]);
    exit;
}

try {
    // اساسي پوښتنه: د ټولګي او شبګې مطابق مضامین
    $query = "SELECT DISTINCT s.subject_id, s.subject_name
              FROM subject_assignment sa
              JOIN subjects s ON sa.subject_id = s.subject_id
              WHERE sa.class_id = ?";
    $params = [$class_id];

    // د شبګې فلټر (که وي)
    if ($section_id > 0) {
        $query .= " AND (sa.section_id = ? OR sa.section_id IS NULL)";
        $params[] = $section_id;
    } else {
        $query .= " AND sa.section_id IS NULL";
    }

    // که teacher_id ورکړل شوی وي، نو یوازې د هغه استاد مضامین راوړئ
    if ($teacher_id > 0) {
        $query .= " AND sa.staff_id = ?";
        $params[] = $teacher_id;
    }

    $query .= " ORDER BY s.subject_name";

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($subjects);
} catch (PDOException $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>