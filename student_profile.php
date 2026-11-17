
<?php
session_start();
require_once 'database.php';
requireRole(1);

if (!isset($_GET['id'])) { header('Location: students.php'); exit(); }
$student_id = $_GET['id'];
$stmt = $pdo->prepare("SELECT s.*, u.full_name, u.username, u.created_at, u.is_active FROM student s JOIN users u ON s.user_id = u.users_id WHERE s.student_id = ?");
$stmt->execute([$student_id]);
$student = $stmt->fetch();
if (!$student) { header('Location: students.php'); exit(); }

$class_parts = explode(' ', $student['class']);
$class_name = $class_parts[0] ?? '';
$section_name = $class_parts[1] ?? '';
?>
<!DOCTYPE html>
<html lang="ps">
<head><meta charset="UTF-8"><title>د زده کونکي سوانح</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><style>@media print{.no-print{display:none;}}</style></head>
<body>
<nav class="navbar navbar-dark bg-dark no-print"><div class="container-fluid"><a class="navbar-brand" href="admin_dashboard.php">د ښوونځي مدیریت</a><button onclick="window.print()" class="btn btn-secondary btn-sm me-2">چاپ</button><a href="students.php" class="btn btn-info btn-sm">بیرته</a></div></nav>
<div class="container mt-4"><div class="card"><div class="card-header bg-primary text-white"><h4>د زده کونکي سوانح</h4></div><div class="card-body"><table class="table table-bordered">
    <tr><th>بشپړ نوم</th><td><?php echo htmlspecialchars($student['full_name']); ?></td></tr>
    <tr><th>کارن نوم</th><td><?php echo htmlspecialchars($student['username']); ?></td></tr>
    <tr><th>رول نمبر</th><td><?php echo htmlspecialchars($student['roll_no']); ?></td></tr>
    <tr><th>ټولګی</th><td><?php echo htmlspecialchars($class_name); ?></td></tr>
    <tr><th>شعبه</th><td><?php echo htmlspecialchars($section_name); ?></td></tr>
    <tr><th>د مور/پلار تلیفون</th><td><?php echo htmlspecialchars($student['parent_phone']); ?></td></tr>
    <tr><th>د ثبت نیټه</th><td><?php echo $student['created_at']; ?></td></tr>
    <tr><th>حالت</th><td><?php echo ($student['is_active'] == 'yes') ? 'فعال' : 'غیر فعال'; ?></td></tr>
</table></div></div></div>
</body>
</html>