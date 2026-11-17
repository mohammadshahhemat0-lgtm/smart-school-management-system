<?php
session_start();
require_once 'database.php';
requireRole(1);

header('Content-Type: application/json');

if (!isset($_GET['student_id']) || !is_numeric($_GET['student_id'])) {
    echo json_encode([]);
    exit;
}

$student_id = (int)$_GET['student_id'];

try {
    $stmt = $pdo->prepare("
        SELECT fee_id, academic_year 
        FROM fees 
        WHERE student_id = ? 
        ORDER BY academic_year DESC
    ");
    $stmt->execute([$student_id]);
    $years = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($years);
} catch (PDOException $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>