<?php
session_start();
require_once __DIR__ . '/db.php';
if(isset($_POST['empsub1'])){
	$empname=trim($_POST['username3'] ?? '');
	$emppass=$_POST['password3'] ?? '';

  if ($empname === '' || $emppass === '') {
    echo("<script>alert('Invalid Username or Password. Try Again!');
          window.location.href = 'index.php';</script>");
    exit;
  }

  $stmt = mysqli_prepare($con, "SELECT eid, username, password FROM emptb WHERE username = ? LIMIT 1");
  mysqli_stmt_bind_param($stmt, "s", $empname);
  mysqli_stmt_execute($stmt);
  $result = mysqli_stmt_get_result($stmt);
  $row = $result ? mysqli_fetch_assoc($result) : null;
  mysqli_stmt_close($stmt);

	if($row && lms_maybe_upgrade_employee_password($con, (int)$row['eid'], $row['password'] ?? '', $emppass))
	{
    unset($_SESSION['pid'], $_SESSION['fname'], $_SESSION['lname'], $_SESSION['email'], $_SESSION['contact'], $_SESSION['admin_username'], $_SESSION['username']);
    session_regenerate_id(true);
		$_SESSION['eid'] = (int)$row['eid'];
		$_SESSION['empname'] = $row['username'];
    $_SESSION['user_role'] = 'employee';
		header("Location:emp-panel.php");
    exit;
	}
	else{
    // header("Location:error2.php");
    echo("<script>alert('Invalid Username or Password. Try Again!');
          window.location.href = 'index.php';</script>");
    exit;
  }
}
?>
