
<?php
session_start();
session_destroy();
header('Location:final_login.php');
exit();
?>