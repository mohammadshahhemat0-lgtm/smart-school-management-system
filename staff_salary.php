
<?php
session_start();
require_once 'database.php';
requireRole(1);
$message='';$type='';
if($_POST && isset($_POST['update_salary'])){
    $sid=$_POST['staff_id'];
    $sal=$_POST['gross_salary'];
    $cur=$_POST['currency'];
    $chk=$pdo->prepare("SELECT salary_setup_id FROM staff_salary WHERE staff_id=?");
    $chk->execute([$sid]);
    if($chk->fetch()){
        $up=$pdo->prepare("UPDATE staff_salary SET gross_salary=?, currency=? WHERE staff_id=?");
        $up->execute([$sal,$cur,$sid]);
        $message="تازه شو!";
    }else{
        $ins=$pdo->prepare("INSERT INTO staff_salary (staff_id,gross_salary,currency) VALUES (?,?,?)");
        $ins->execute([$sid,$sal,$cur]);
        $message="اضافه شو!";
    }
    $type="success";
}
$list=$pdo->query("SELECT s.staff_id,s.firstname,s.lastname,s.position,COALESCE(ss.gross_salary,0) as salary,COALESCE(ss.currency,'AFN') as currency FROM staff s LEFT JOIN staff_salary ss ON s.staff_id=ss.staff_id ORDER BY s.staff_id")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"><title>معاش</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body>
<nav class="navbar navbar-dark bg-dark"><div class="container-fluid"><a class="navbar-brand" href="admin_dashboard.php">اډمین</a><a href="logout.php" class="btn btn-danger btn-sm">وتل</a></div></nav>
<div class="container mt-4"><div class="card"><div class="card-header bg-primary text-white">د کارکوونکو معاش</div><div class="card-body">
<?php if($message) echo "<div class='alert alert-$type'>$message</div>"; ?>
<table class="table table-bordered"><thead class="table-dark"><tr><th>ID</th><th>نوم</th><th>دنده</th><th>معاش</th><th>عملیات</th></tr></thead><tbody>
<?php foreach($list as $s){ ?>
<tr><td><?=$s['staff_id']?></td><td><?=htmlspecialchars($s['firstname'].' '.$s['lastname'])?></td><td><?=htmlspecialchars($s['position'])?></td><td><?=number_format($s['salary'])?> <?=$s['currency']?></td>
<td><button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#m" data-id="<?=$s['staff_id']?>" data-name="<?=htmlspecialchars($s['firstname'].' '.$s['lastname'])?>" data-sal="<?=$s['salary']?>" data-cur="<?=$s['currency']?>">سمول</button></td></tr>
<?php } ?>
</tbody></table></div></div></div>
<div class="modal fade" id="m" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><div class="modal-header bg-primary text-white"><h5>معاش ټاکل</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<form method="POST"><div class="modal-body"><input type="hidden" name="staff_id" id="sid"><div class="mb-3"><label>کارکوونکی</label><input type="text" id="sname" class="form-control" readonly></div>
<div class="mb-3"><label>معاش</label><input type="number" name="gross_salary" id="sal" class="form-control" required></div>
<div class="mb-3"><label>واحد</label><select name="currency" id="cur" class="form-select"><option value="AFN">افغاني</option><option value="USD">ډالر</option><option value="EUR">یورو</option></select></div></div>
<div class="modal-footer"><button type="submit" name="update_salary" class="btn btn-primary">خوندي کول</button><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">تړل</button></div></form></div></div></div>
<script>
var m=document.getElementById('m');
m.addEventListener('show.bs.modal',function(e){
 var b=e.relatedTarget;
 document.getElementById('sid').value=b.getAttribute('data-id');
 document.getElementById('sname').value=b.getAttribute('data-name');
 document.getElementById('sal').value=b.getAttribute('data-sal');
 document.getElementById('cur').value=b.getAttribute('data-cur')||'AFN';
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>