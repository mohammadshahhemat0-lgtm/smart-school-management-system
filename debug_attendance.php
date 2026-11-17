
<?php
session_start();
require_once 'database.php';

header('Content-Type: text/html; charset=utf-8');

// ── د لاګین چک ──────────────────────────────────────────────────────────
$user_id = $_SESSION['user_id'] ?? $_SESSION['users_id'] ?? null;

if (!$user_id) {
    die("❌ لومړی login وکړئ بیا دا پاڼه خلاص کړئ.");
}

// ── د student_id موندل ──────────────────────────────────────────────────
$stmt = $pdo->prepare("SELECT student_id FROM student WHERE user_id = ?");
$stmt->execute([$user_id]);
$student = $stmt->fetch();

if (!$student) {
    die("❌ زده کوونکی ونه موندل شو.");
}

$student_id = $student['student_id'];

echo "<h2>🔍 د ډیټابیس د حاضرۍ ډیبګ — student_id: $student_id</h2>";
echo "<hr>";

// ── ټول ریکارډونه وګوروو ──────────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT attendance_date, status, LENGTH(status) as len, HEX(status) as hex_val
    FROM attendance_student
    WHERE student_id = ?
    ORDER BY attendance_date DESC
    LIMIT 30
");
$stmt->execute([$student_id]);
$rows = $stmt->fetchAll();

echo "<h3>📋 وروستي ۳۰ ریکارډونه:</h3>";
echo "<table border='1' cellpadding='8' style='border-collapse:collapse; font-family:monospace;'>";
echo "<tr style='background:#eee'><th>نیټه</th><th>Status (ریښتینی)</th><th>اوږدوالی</th><th>HEX</th></tr>";

foreach ($rows as $row) {
    $st = $row['status'];
    $bg = '#fff';
    if ($st === 'Present' || $st === 'حاضر') $bg = '#d4edda';
    elseif ($st === 'Absent' || $st === 'غایب' || $st === 'غائب') $bg = '#f8d7da';
    elseif ($st === 'Leave' || $st === 'رخصت') $bg = '#fff3cd';
    
    echo "<tr style='background:$bg'>";
    echo "<td>{$row['attendance_date']}</td>";
    echo "<td><strong>" . htmlspecialchars($st) . "</strong></td>";
    echo "<td>{$row['len']}</td>";
    echo "<td style='font-size:11px'>{$row['hex_val']}</td>";
    echo "</tr>";
}
echo "</table>";

// ── د ګروپ شوو ارزښتونو لنډیز ──────────────────────────────────────────
echo "<br><h3>📊 د ټولو ډولونو لنډیز:</h3>";
$stmt = $pdo->prepare("
    SELECT status, COUNT(*) as cnt, HEX(status) as hex_val
    FROM attendance_student
    WHERE student_id = ?
    GROUP BY status
    ORDER BY cnt DESC
");
$stmt->execute([$student_id]);
$summary = $stmt->fetchAll();

echo "<table border='1' cellpadding='8' style='border-collapse:collapse; font-family:monospace;'>";
echo "<tr style='background:#eee'><th>Status</th><th>شمېر</th><th>HEX</th></tr>";
foreach ($summary as $row) {
    echo "<tr>";
    echo "<td><strong>" . htmlspecialchars($row['status']) . "</strong></td>";
    echo "<td>{$row['cnt']}</td>";
    echo "<td style='font-size:11px'>{$row['hex_val']}</td>";
    echo "</tr>";
}
echo "</table>";

// ── د نیټې فارمیټ چک ──────────────────────────────────────────────────
echo "<br><h3>📅 د نیټې فارمیټ چک:</h3>";
$stmt = $pdo->prepare("
    SELECT DISTINCT attendance_date
    FROM attendance_student
    WHERE student_id = ?
    ORDER BY attendance_date DESC
    LIMIT 5
");
$stmt->execute([$student_id]);
$dates = $stmt->fetchAll(PDO::FETCH_COLUMN);

echo "<ul>";
foreach ($dates as $d) {
    echo "<li><code>$d</code> (اوږدوالی: " . strlen($d) . ")</li>";
}
echo "</ul>";

echo "<br><h3>✅ پایله:</h3>";
echo "<p>اوس د پورته HEX ارزښتونه راته وښایئ — دقیق اصلاح به وکړم.</p>";
?>